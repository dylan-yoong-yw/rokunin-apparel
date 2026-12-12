<?php
/*
 * Package 5: Transaction details + on-screen receipt (PDF version: receipt_pdf.php)
 * URL: pages/receipt.php?order_id=5   – the customer who owns the order, or any admin
 */
require_once __DIR__ . '/../includes/init.php';
require_once __DIR__ . '/../includes/payment.php';
require_once __DIR__ . '/../includes/receipt_pdf.php';
header('Cache-Control: no-store');
require_login();

payment_expire_overdue();
$orderId = filter_var($_GET['order_id'] ?? 0, FILTER_VALIDATE_INT) ?: 0;
$order   = payment_order($orderId, is_admin() ? null : (int) current_user()['user_id']); // NFR-11: own orders only
if (!$order) {
    http_response_code(404);
    exit('Order not found.');
}

$items    = payment_order_items($orderId);
$history  = payment_history($orderId);
$latest   = $history[0] ?? null;
$paid     = payment_is_paid($order);
$subtotal = array_sum(array_map(fn($i) => (float) $i['line_total'], $items));
$where    = $order['delivery_method'] === 'courier'
    ? $order['delivery_address']
    : trim(($order['slot_location'] ?? '') . ($order['slot_time'] ? ' – ' . date('d M Y, g:i a', strtotime($order['slot_time'])) : ''));

$pageTitle  = ($paid ? 'Receipt ' : 'Transaction ') . $order['order_code'];
$pageStyles = ['assets/css/cart.css', 'assets/css/payment.css'];
require __DIR__ . '/../includes/header.php';
?>
<section class="container section checkout-wrap">
    <div class="receipt-actions no-print">
        <a class="btn btn-secondary" href="<?= e(url(is_admin() ? 'admin/index.php' : 'pages/orders.php')) ?>">← Back</a>
        <button class="btn btn-secondary" type="button" onclick="window.print()">Print</button>
        <a class="btn btn-primary" href="<?= e(url('pages/receipt_pdf.php?order_id=' . $orderId)) ?>">Download PDF</a>
    </div>

    <article class="receipt cart-panel" aria-labelledby="receipt-title">
        <header class="receipt-head">
            <div>
                <p class="receipt-brand">ROKUNIN <span>APPAREL</span></p>
                <p class="receipt-sub">Wear the Spirit of Japan · hello@rokunin.example</p>
            </div>
            <div class="receipt-title-box">
                <h1 id="receipt-title"><?= $paid ? 'Official Receipt' : 'Transaction Details' ?></h1>
                <?php if ($paid): ?><span class="stamp stamp-paid">PAID</span>
                <?php elseif ($order['status'] === 'cancelled'): ?><span class="stamp stamp-bad">CANCELLED</span>
                <?php else: ?><span class="stamp stamp-wait">NOT YET VERIFIED</span><?php endif; ?>
            </div>
        </header>

        <div class="receipt-meta">
            <dl>
                <dt>Receipt no.</dt><dd><?= e(receipt_number($order)) ?></dd>
                <dt>Order ID</dt><dd><?= e($order['order_code']) ?></dd>
                <dt>Order date</dt><dd><?= e(date('d M Y, g:i a', strtotime($order['created_at']))) ?></dd>
                <dt>Status</dt><dd><?= payment_badge($order['status']) ?></dd>
            </dl>
            <dl>
                <dt>Customer</dt><dd><?= e($order['full_name']) ?></dd>
                <dt>Email</dt><dd><?= e($order['email']) ?></dd>
                <dt>Phone</dt><dd><?= e($order['phone']) ?></dd>
                <dt><?= $order['delivery_method'] === 'courier' ? 'Ship to' : 'Collection' ?></dt>
                <dd class="checkout-address"><?= e($where ?: '-') ?></dd>
            </dl>
        </div>

        <div class="table-wrap">
            <table class="data-table">
                <thead><tr><th>Item</th><th>Size</th><th class="num">Qty</th><th class="num hide-sm">Unit price</th><th class="num">Amount</th></tr></thead>
                <tbody>
                <?php foreach ($items as $it): ?>
                    <tr>
                        <td><?= e($it['name']) ?></td>
                        <td><?= e($it['size_label']) ?></td>
                        <td class="num"><?= (int) $it['quantity'] ?></td>
                        <td class="num hide-sm"><?= format_rm($it['unit_price']) ?></td>
                        <td class="num"><?= format_rm($it['line_total']) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
                <tfoot>
                    <tr><td colspan="3" class="num">Subtotal</td><td class="hide-sm"></td><td class="num"><?= format_rm($subtotal) ?></td></tr>
                    <tr><td colspan="3" class="num">Delivery fee</td><td class="hide-sm"></td><td class="num"><?= format_rm($order['delivery_fee']) ?></td></tr>
                    <tr class="receipt-total"><td colspan="3" class="num">Total</td><td class="hide-sm"></td><td class="num"><?= format_rm($order['total_amount']) ?></td></tr>
                </tfoot>
            </table>
        </div>

        <h2>Payment transactions</h2>
        <?php if (!$history): ?>
            <p>No payment has been submitted yet.</p>
        <?php else: ?>
            <div class="table-wrap">
                <table class="data-table">
                    <thead><tr><th>Submitted</th><th class="hide-sm">Method</th><th>Reference no.</th><th>Status</th><th class="hide-sm">Checked</th><th class="no-print">Proof</th></tr></thead>
                    <tbody>
                    <?php foreach ($history as $p): ?>
                        <tr>
                            <td><?= e(date('d M Y, g:i a', strtotime($p['created_at']))) ?></td>
                            <td class="hide-sm">DuitNow QR</td>
                            <td><?= e($p['reference_no']) ?></td>
                            <td><?= payment_badge($p['status']) ?>
                                <?php if ($p['reject_reason']): ?><br><small>Reason: <?= e($p['reject_reason']) ?></small><?php endif; ?></td>
                            <td class="hide-sm"><?= $p['verified_at'] ? e(date('d M Y, g:i a', strtotime($p['verified_at']))) : '–' ?></td>
                            <td class="no-print"><a href="<?= e(payment_proof_url((int) $p['payment_id'])) ?>" target="_blank" rel="noopener">View</a></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>

        <p class="receipt-note"><?= $paid
            ? 'Thank you for supporting Rokunin Apparel!'
            : 'This page becomes an official receipt once our team verifies your payment.' ?></p>
    </article>

    <?php if (!is_admin() && payment_can_upload($order, $latest)): ?>
        <p class="no-print"><a class="btn btn-primary" href="<?= e(url('pages/payment.php?order_id=' . $orderId)) ?>">
            <?= $latest ? 'Upload a new payment proof' : 'Pay now' ?></a></p>
    <?php endif; ?>
</section>
<?php require __DIR__ . '/../includes/footer.php'; ?>
