<?php
/*
 * Package 5: QR payment + proof upload  (FR-22, FR-23, FR-24, FR-26 re-upload, FR-27)
 * URL: pages/payment.php?order_id=5
 */
require_once __DIR__ . '/../includes/init.php';
require_once __DIR__ . '/../includes/payment.php';
header('Cache-Control: no-store');
require_login();
if (is_admin()) redirect('admin/index.php');

$uid     = (int) current_user()['user_id'];
$orderId = filter_var($_GET['order_id'] ?? 0, FILTER_VALIDATE_INT) ?: 0;
$error   = '';

payment_expire_overdue(); // FR-27

$order = payment_order($orderId, $uid);
if (!$order) {
    http_response_code(404);
    exit('Order not found.');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // If the file is bigger than PHP's post_max_size, PHP drops the whole form (including the CSRF token)
    if (empty($_POST) && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
        $error = 'The file is too large. Maximum size is 5 MB.';
    } else {
        csrf_verify();
        try {
            $paymentId = payment_submit_proof($orderId, $uid, $_FILES['proof'] ?? [], (is_string($_POST['reference_no'] ?? null) ? $_POST['reference_no'] : ''));
            payment_email_proof_received($paymentId);              // customer + admin emails
            redirect('pages/payment.php?order_id=' . $orderId . '&submitted=1'); // PRG: refresh won't resubmit
        } catch (DomainException $ex) {
            $error = $ex->getMessage();
        } catch (Throwable $ex) {
            error_log('Payment upload: ' . $ex->getMessage());
            $error = 'We could not save your payment proof. Please try again.';
        }
    }
    $order = payment_order($orderId, $uid); // reload status
}

$items     = payment_order_items($orderId);
$history   = payment_history($orderId);
$latest    = $history[0] ?? null;
$canUpload = payment_can_upload($order, $latest);
$deadline  = payment_deadline($order);
$subtotal  = array_sum(array_map(fn($i) => (float) $i['line_total'], $items));

$pageTitle   = 'Payment ' . $order['order_code'];
$pageStyles  = ['assets/css/cart.css', 'assets/css/payment.css'];
$pageScripts = ['assets/js/payment.js'];
require __DIR__ . '/../includes/header.php';
?>
<section class="container section checkout-wrap payment-page">
    <h1>Payment</h1>
    <ol class="checkout-steps" aria-label="Checkout progress">
        <?php foreach (['Cart review', 'Account', 'Delivery', 'Review order', 'Payment'] as $i => $label): ?>
            <li <?= $i === 4 ? 'aria-current="step"' : '' ?>><?= $i + 1 ?>. <?= e($label) ?></li>
        <?php endforeach; ?>
    </ol>

    <?php if (isset($_GET['submitted']) && $latest && $latest['status'] === 'submitted'): ?>
        <div class="alert alert-success" role="status">
            <strong>Payment proof uploaded!</strong> Our team will verify it soon and email you the result.
            You can follow the status on your <a href="<?= e(url('pages/receipt.php?order_id=' . $orderId)) ?>">transaction details</a> page.
        </div>
    <?php endif; ?>
    <?php if ($error): ?><p class="alert alert-error" role="alert"><?= e($error) ?></p><?php endif; ?>

    <div class="payment-grid">
        <!-- Order summary -->
        <div class="cart-panel">
            <h2>Order <?= e($order['order_code']) ?></h2>
            <p>Status: <?= payment_badge($order['status']) ?></p>
            <ul class="checkout-order-list">
                <?php foreach ($items as $it): ?>
                    <li><span><?= e($it['name']) ?> · <?= e($it['size_label']) ?> × <?= (int) $it['quantity'] ?></span><strong><?= format_rm($it['line_total']) ?></strong></li>
                <?php endforeach; ?>
            </ul>
            <dl class="checkout-totals">
                <dt>Subtotal</dt><dd><?= format_rm($subtotal) ?></dd>
                <dt>Delivery fee</dt><dd><?= format_rm($order['delivery_fee']) ?></dd>
                <dt>Amount to pay</dt><dd><strong class="pay-amount"><?= format_rm($order['total_amount']) ?></strong></dd>
            </dl>
        </div>

        <!-- QR + upload -->
        <div class="cart-panel">
            <?php if ($order['status'] === 'cancelled'): ?>
                <h2>Order cancelled</h2>
                <p>This order was cancelled because no payment proof was received within <?= PAYMENT_DEADLINE_HRS ?> hours. Please place a new order.</p>
                <a class="btn btn-primary" href="<?= e(url('pages/shop.php')) ?>">Back to shop</a>

            <?php elseif ($canUpload): ?>
                <?php if ($latest && $latest['status'] === 'rejected'): ?>
                    <div class="alert alert-error" role="alert">
                        <strong>Your previous proof was rejected.</strong><br>
                        Reason: <?= e($latest['reject_reason'] ?: 'Not stated') ?><br>
                        Please upload a new, clear proof of payment.
                    </div>
                <?php else: ?>
                    <p class="pay-deadline">Pay before <strong><?= e($deadline->format('d M Y, g:i a')) ?></strong>
                        <span id="pay-countdown" data-deadline="<?= $deadline->getTimestamp() ?>"></span></p>
                <?php endif; ?>

                <h2>1. Scan &amp; pay</h2>
                <figure class="qr-box">
                    <img src="<?= e(payment_qr_url()) ?>" alt="DuitNow QR code for Rokunin Apparel" width="240" height="279">
                    <figcaption>Scan with any Malaysian banking or e-wallet app and pay exactly
                        <strong><?= format_rm($order['total_amount']) ?></strong>.<br>
                        Put <strong><?= e($order['order_code']) ?></strong> in the payment reference / recipient note.</figcaption>
                </figure>

                <h2>2. Upload your proof</h2>
                <form method="post" enctype="multipart/form-data" class="checkout-form" id="payment-form" novalidate>
                    <?= csrf_field() ?>
                    <input type="hidden" name="MAX_FILE_SIZE" value="<?= PAYMENT_MAX_BYTES ?>">
                    <div class="form-group">
                        <label for="proof">Payment proof * <small>(JPG, PNG or PDF, max 5 MB)</small></label>
                        <input type="file" id="proof" name="proof" accept=".jpg,.jpeg,.png,.pdf,image/jpeg,image/png,application/pdf" required aria-describedby="proof-error">
                        <p class="field-error" id="proof-error" aria-live="polite"></p>
                        <div id="proof-preview" class="proof-preview" hidden></div>
                    </div>
                    <div class="form-group">
                        <label for="reference_no">Transaction reference no. *</label>
                        <input type="text" id="reference_no" name="reference_no" maxlength="30" required
                               pattern="[A-Za-z0-9]{4,30}" autocomplete="off" aria-describedby="ref-help ref-error"
                               value="<?= e(is_string($_POST['reference_no'] ?? null) ? $_POST['reference_no'] : '') ?>">
                        <small id="ref-help">4–30 letters or digits, as shown on your bank receipt.</small>
                        <p class="field-error" id="ref-error" aria-live="polite"></p>
                    </div>
                    <button class="btn btn-primary btn-block" type="submit" id="pay-submit">Submit Payment Proof</button>
                </form>

            <?php else: ?>
                <h2>Payment received</h2>
                <p><?= payment_badge($latest['status'] ?? $order['status']) ?></p>
                <p>Reference no.: <strong><?= e($latest['reference_no'] ?? '-') ?></strong></p>
                <p><?= payment_is_paid($order)
                        ? 'Your payment has been verified. Thank you!'
                        : 'We are checking your payment. You will receive an email once it is verified.' ?></p>
                <a class="btn btn-primary" href="<?= e(url('pages/receipt.php?order_id=' . $orderId)) ?>">
                    <?= payment_is_paid($order) ? 'View receipt' : 'View transaction details' ?></a>
            <?php endif; ?>
        </div>
    </div>

    <?php if ($history): ?>
        <div class="cart-panel payment-history">
            <h2>Payment attempts</h2>
            <div class="table-wrap">
                <table class="data-table">
                    <thead><tr><th>Submitted</th><th>Reference no.</th><th>Status</th><th>Remarks</th></tr></thead>
                    <tbody>
                    <?php foreach ($history as $p): ?>
                        <tr>
                            <td><?= e(date('d M Y, g:i a', strtotime($p['created_at']))) ?></td>
                            <td><?= e($p['reference_no']) ?></td>
                            <td><?= payment_badge($p['status']) ?></td>
                            <td><?= e($p['reject_reason'] ?? '') ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    <?php endif; ?>

    <p><a href="<?= e(url('pages/orders.php')) ?>">← My orders</a></p>
</section>
<?php require __DIR__ . '/../includes/footer.php'; ?>
