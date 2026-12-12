<?php
require_once __DIR__ . '/../../includes/init.php';
require_admin();
require_once __DIR__ . '/../../includes/payment.php';

$pdo = db();
$id  = (int)($_GET['id'] ?? 0);
if ($id <= 0) redirect('admin/orders/index.php');

$order = payment_order($id);
if (!$order) { http_response_code(404); exit('Order not found.'); }

$items    = payment_order_items($id);
$payments = payment_history($id);

$message = ''; $error = '';
$editableStatuses = ['confirmed', 'in_production', 'ready', 'completed', 'cancelled'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    $newStatus = (string)($_POST['status'] ?? '');
    $tracking  = trim((string)($_POST['tracking_no'] ?? ''));

    if (!in_array($newStatus, $editableStatuses, true)) {
        $error = 'Please choose a valid status.';
    } elseif ($order['delivery_method'] === 'courier' && $newStatus === 'ready' && $tracking === '') {
        $error = 'Courier orders need a tracking number before being marked ready.';
    } else {
        try {
            $pdo->prepare('UPDATE orders SET status = ?, tracking_no = ? WHERE order_id = ?')
                ->execute([$newStatus, $tracking ?: null, $id]);
            $message = 'Order updated.';
            $order    = payment_order($id);
            $payments = payment_history($id);
        } catch (Throwable $ex) {
            error_log($ex->getMessage());
            $error = 'Could not update the order.';
        }
    }
}

$pageTitle = 'Order ' . $order['order_code'];
require __DIR__ . '/../includes/header.php';
?>

<div class="admin-page-header">
    <h1>Order <?= e($order['order_code']) ?></h1>
    <a class="btn btn-secondary" href="<?= url('admin/orders/index.php') ?>">← All orders</a>
</div>

<?php if ($message): ?><div class="alert alert-success"><?= e($message) ?></div><?php endif; ?>
<?php if ($error): ?><div class="alert alert-error"><?= e($error) ?></div><?php endif; ?>

<div class="detail-grid">
    <div>
        <div class="detail-panel">
            <h2>Items</h2>
            <table class="data-table">
                <thead><tr><th>Product</th><th>Size</th><th class="num">Qty</th><th class="num">Unit</th><th class="num">Amount</th></tr></thead>
                <tbody>
                <?php $subtotal = 0; foreach ($items as $it): $subtotal += (float)$it['line_total']; ?>
                    <tr>
                        <td><?= e($it['name']) ?></td>
                        <td><?= e($it['size_label']) ?></td>
                        <td class="num"><?= (int)$it['quantity'] ?></td>
                        <td class="num"><?= format_rm($it['unit_price']) ?></td>
                        <td class="num"><?= format_rm($it['line_total']) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
                <tfoot>
                    <tr><td colspan="4" class="num">Subtotal</td><td class="num"><?= format_rm($subtotal) ?></td></tr>
                    <?php if ((float)$order['delivery_fee'] > 0): ?>
                        <tr><td colspan="4" class="num">Delivery fee</td><td class="num"><?= format_rm($order['delivery_fee']) ?></td></tr>
                    <?php endif; ?>
                    <tr class="receipt-total">
                        <td colspan="4" class="num"><strong>Total</strong></td>
                        <td class="num"><strong><?= format_rm($order['total_amount']) ?></strong></td>
                    </tr>
                </tfoot>
            </table>
        </div>

        <div class="detail-panel">
            <h2>Payments</h2>
            <?php if (empty($payments)): ?>
                <p>No payment proof uploaded yet.</p>
            <?php else: ?>
                <table class="data-table">
                    <thead><tr><th>#</th><th>Reference</th><th>Status</th><th>Submitted</th><th></th></tr></thead>
                    <tbody>
                    <?php foreach ($payments as $p): ?>
                        <tr>
                            <td><?= (int)$p['payment_id'] ?></td>
                            <td><?= e($p['reference_no']) ?></td>
                            <td><?= payment_badge($p['status']) ?></td>
                            <td><?= e(date('d M Y, g:i a', strtotime($p['created_at']))) ?></td>
                            <td>
                                <a class="btn btn-secondary btn-sm"
                                   href="<?= url('admin/payments/view.php?id=' . (int)$p['payment_id']) ?>">Open</a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
        </div>
    </div>

    <div>
        <div class="detail-panel">
            <h2>Customer</h2>
            <dl>
                <dt>Name</dt><dd><?= e($order['full_name']) ?></dd>
                <dt>Email</dt><dd><a href="mailto:<?= e($order['email']) ?>"><?= e($order['email']) ?></a></dd>
                <dt>Phone</dt><dd><?= e($order['phone']) ?></dd>
            </dl>
        </div>

        <div class="detail-panel">
            <h2>Delivery</h2>
            <dl>
                <dt>Method</dt><dd><?= $order['delivery_method'] === 'courier' ? 'Courier' : 'Campus meet-up' ?></dd>
                <?php if ($order['delivery_method'] === 'courier'): ?>
                    <dt>Address</dt><dd><?= nl2br(e($order['delivery_address'] ?? '—')) ?></dd>
                    <?php if ($order['tracking_no']): ?>
                        <dt>Tracking</dt><dd><?= e($order['tracking_no']) ?></dd>
                    <?php endif; ?>
                <?php else: ?>
                    <dt>Location</dt><dd><?= e($order['slot_location'] ?? '—') ?></dd>
                    <dt>Time</dt><dd><?= $order['slot_time'] ? e(date('d M Y, g:i a', strtotime($order['slot_time']))) : '—' ?></dd>
                <?php endif; ?>
            </dl>
        </div>

        <div class="detail-panel">
            <h2>Update status</h2>
            <form method="post">
                <?= csrf_field() ?>
                <div class="form-row">
                    <label for="status">Order status</label>
                    <select id="status" name="status" required>
                        <?php if (!in_array($order['status'], $editableStatuses, true)): ?>
                            <option selected disabled>
                                <?= e(payment_status_label($order['status'])[0]) ?> (current)
                            </option>
                        <?php endif; ?>
                        <?php foreach ($editableStatuses as $s): ?>
                            <option value="<?= e($s) ?>" <?= $order['status'] === $s ? 'selected' : '' ?>>
                                <?= e(payment_status_label($s)[0]) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <?php if ($order['delivery_method'] === 'courier'): ?>
                    <div class="form-row">
                        <label for="tracking_no">Tracking number</label>
                        <input type="text" id="tracking_no" name="tracking_no" maxlength="50"
                               value="<?= e($order['tracking_no'] ?? '') ?>">
                    </div>
                <?php endif; ?>
                <button type="submit" class="btn btn-primary">Save</button>
            </form>
            <p class="hint" style="margin-top:.75rem">Current: <?= payment_badge($order['status']) ?></p>
        </div>
    </div>
</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>