<?php
require_once __DIR__ . '/../../includes/init.php';
require_admin();
require_once __DIR__ . '/../../includes/payment.php';

$pdo = db();
$id  = (int)($_GET['id'] ?? 0);
if ($id <= 0) redirect('admin/payments/index.php');

$stmt = $pdo->prepare(
    'SELECT p.*, o.order_code, o.total_amount, o.user_id,
            u.full_name, u.email,
            a.full_name AS verified_by_name
       FROM payment p
       JOIN orders o ON o.order_id = p.order_id
       JOIN users u ON u.user_id = o.user_id
       LEFT JOIN users a ON a.user_id = p.verified_by
      WHERE p.payment_id = ?'
);
$stmt->execute([$id]);
$payment = $stmt->fetch();
if (!$payment) { http_response_code(404); exit('Payment not found.'); }

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    $action = (string)($_POST['action'] ?? '');
    $reason = trim((string)($_POST['reject_reason'] ?? ''));

    if ($payment['status'] !== 'submitted') {
        $error = 'This payment has already been processed.';
    } elseif (!in_array($action, ['verify', 'reject'], true)) {
        $error = 'Unknown action.';
    } elseif ($action === 'reject' && ($reason === '' || mb_strlen($reason) > 255)) {
        $error = 'Please provide a reason for rejection (max 255 characters).';
    } else {
        try {
            $pdo->beginTransaction();

            if ($action === 'verify') {
                $pdo->prepare("UPDATE payment SET status = 'verified', verified_by = ?, verified_at = NOW() WHERE payment_id = ?")
                    ->execute([current_user()['user_id'], $id]);
                $pdo->prepare("UPDATE orders SET status = 'confirmed' WHERE order_id = ?")
                    ->execute([$payment['order_id']]);
            } else {
                $pdo->prepare("UPDATE payment SET status = 'rejected', reject_reason = ?, verified_by = ?, verified_at = NOW() WHERE payment_id = ?")
                    ->execute([$reason, current_user()['user_id'], $id]);
                $pdo->prepare("UPDATE orders SET status = 'pending_payment' WHERE order_id = ?")
                    ->execute([$payment['order_id']]);
            }

            $pdo->commit();

            try { payment_email_result($id); } catch (Throwable $ex) { error_log($ex->getMessage()); }

            redirect('admin/payments/index.php');
        } catch (Throwable $ex) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            error_log($ex->getMessage());
            $error = 'Could not process the payment.';
        }
    }
}

$pageTitle = 'Payment #' . $id;
require __DIR__ . '/../includes/header.php';
?>

<div class="admin-page-header">
    <h1>Payment #<?= (int)$payment['payment_id'] ?></h1>
    <a class="btn btn-secondary" href="<?= url('admin/payments/index.php') ?>">← All payments</a>
</div>

<?php if ($error): ?><div class="alert alert-error"><?= e($error) ?></div><?php endif; ?>

<div class="detail-grid">
    <div>
        <div class="detail-panel">
            <h2>Proof of payment</h2>
            <?php
            $proofUrl = url('admin/payments/proof.php?id=' . (int)$payment['payment_id']);
            $ext = strtolower(pathinfo($payment['proof_path'], PATHINFO_EXTENSION));
            ?>
            <div class="proof-preview-box">
                <?php if ($ext === 'pdf'): ?>
                    <iframe src="<?= e($proofUrl) ?>" title="Proof of payment"></iframe>
                <?php else: ?>
                    <img src="<?= e($proofUrl) ?>" alt="Proof of payment">
                <?php endif; ?>
                <p style="margin-top:.75rem">
                    <a class="btn btn-secondary btn-sm" href="<?= e($proofUrl) ?>" target="_blank" rel="noopener">Open in new tab</a>
                </p>
            </div>
        </div>

        <div class="detail-panel">
            <h2>Payment details</h2>
            <dl>
                <dt>Order</dt><dd><a href="<?= url('admin/orders/view.php?id=' . (int)$payment['order_id']) ?>"><?= e($payment['order_code']) ?></a></dd>
                <dt>Reference</dt><dd><?= e($payment['reference_no']) ?></dd>
                <dt>Amount</dt><dd><strong><?= format_rm($payment['total_amount']) ?></strong></dd>
                <dt>Status</dt><dd><?= payment_badge($payment['status']) ?></dd>
                <dt>Submitted</dt><dd><?= e(date('d M Y, g:i a', strtotime($payment['created_at']))) ?></dd>
                <?php if ($payment['verified_at']): ?>
                    <dt>Processed</dt><dd><?= e(date('d M Y, g:i a', strtotime($payment['verified_at']))) ?> by <?= e($payment['verified_by_name'] ?? '—') ?></dd>
                <?php endif; ?>
                <?php if ($payment['reject_reason']): ?>
                    <dt>Reject reason</dt><dd><?= e($payment['reject_reason']) ?></dd>
                <?php endif; ?>
            </dl>
        </div>
    </div>

    <div>
        <div class="detail-panel">
            <h2>Customer</h2>
            <dl>
                <dt>Name</dt><dd><?= e($payment['full_name']) ?></dd>
                <dt>Email</dt><dd><a href="mailto:<?= e($payment['email']) ?>"><?= e($payment['email']) ?></a></dd>
            </dl>
        </div>

        <?php if ($payment['status'] === 'submitted'): ?>
        <div class="detail-panel">
            <h2>Decide</h2>
            <form method="post" style="margin-bottom:1rem">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="verify">
                <button type="submit" class="btn btn-primary"
                        data-confirm="Verify this payment? The order will move to 'Confirmed' and a receipt will be emailed.">
                    ✓ Verify payment
                </button>
            </form>

            <form method="post">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="reject">
                <div class="form-row">
                    <label for="reject_reason">Reason for rejection (shown to customer) *</label>
                    <textarea id="reject_reason" name="reject_reason" rows="3" maxlength="255" required></textarea>
                </div>
                <button type="submit" class="btn btn-danger"
                        data-confirm="Reject this payment and ask the customer to re-upload?">
                    ✗ Reject payment
                </button>
            </form>
        </div>
        <?php else: ?>
        <div class="detail-panel">
            <h2>Already processed</h2>
            <p>This payment was already <strong><?= e($payment['status']) ?></strong> on
               <?= e(date('d M Y, g:i a', strtotime($payment['verified_at']))) ?>.</p>
        </div>
        <?php endif; ?>
    </div>
</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>