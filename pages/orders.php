<?php
/*
 * Package 5: My Orders – list of the customer's orders with payment status (FR-21)
 * Links to payment, transaction details and receipt for each order.
 */
require_once __DIR__ . '/../includes/init.php';
require_once __DIR__ . '/../includes/payment.php';
header('Cache-Control: no-store');
require_login();
if (is_admin()) redirect('admin/index.php');

payment_expire_overdue();
$uid = (int) current_user()['user_id'];
$s = db()->prepare('SELECT o.order_id, o.order_code, o.status, o.total_amount, o.created_at,
                           (SELECT p.status FROM payment p WHERE p.order_id = o.order_id ORDER BY p.payment_id DESC LIMIT 1) AS pay_status
                    FROM orders o WHERE o.user_id = ? ORDER BY o.created_at DESC');
$s->execute([$uid]);
$orders = $s->fetchAll();

$pageTitle  = 'My Orders';
$pageStyles = ['assets/css/cart.css', 'assets/css/payment.css'];
require __DIR__ . '/../includes/header.php';
?>
<section class="container section checkout-wrap">
    <h1>My Orders</h1>
    <?php if (!$orders): ?>
        <div class="cart-panel"><p>You have no orders yet.</p><a class="btn btn-primary" href="<?= e(url('pages/shop.php')) ?>">Start shopping</a></div>
    <?php else: ?>
        <div class="cart-panel table-wrap">
            <table class="data-table">
                <thead><tr><th>Order ID</th><th>Date</th><th class="num">Total</th><th>Status</th><th>Action</th></tr></thead>
                <tbody>
                <?php foreach ($orders as $o):
                    $latest = $o['pay_status'] ? ['status' => $o['pay_status']] : null; ?>
                    <tr>
                        <td><?= e($o['order_code']) ?></td>
                        <td><?= e(date('d M Y', strtotime($o['created_at']))) ?></td>
                        <td class="num"><?= format_rm($o['total_amount']) ?></td>
                        <td><?= payment_badge($o['status']) ?>
                            <?php if ($o['pay_status'] === 'rejected' && payment_can_upload($o, $latest)): ?>
                                <br><small class="text-bad">Payment rejected – please re-upload</small><?php endif; ?></td>
                        <td class="order-actions">
                            <?php if (payment_can_upload($o, $latest)): ?>
                                <a class="btn btn-primary btn-sm" href="<?= e(url('pages/payment.php?order_id=' . $o['order_id'])) ?>">Pay now</a>
                            <?php endif; ?>
                            <a class="btn btn-secondary btn-sm" href="<?= e(url('pages/receipt.php?order_id=' . $o['order_id'])) ?>">
                                <?= payment_is_paid($o) ? 'Receipt' : 'Details' ?></a>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>
<?php require __DIR__ . '/../includes/footer.php'; ?>
