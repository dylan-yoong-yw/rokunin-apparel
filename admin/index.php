<?php
require_once __DIR__ . '/../includes/init.php';
require_admin();
require_once __DIR__ . '/../includes/payment.php';

$pdo = db();

$stats = [
    'products' => (int) $pdo->query('SELECT COUNT(*) FROM product WHERE is_active = 1')->fetchColumn(),
    'orders'   => (int) $pdo->query('SELECT COUNT(*) FROM orders')->fetchColumn(),
    'pending'  => (int) $pdo->query("SELECT COUNT(*) FROM orders WHERE status = 'payment_submitted'")->fetchColumn(),
    'users'    => (int) $pdo->query("SELECT COUNT(*) FROM users WHERE role = 'customer'")->fetchColumn(),
];

$recentOrders = $pdo->query(
    'SELECT o.order_id, o.order_code, o.total_amount, o.status, o.created_at, u.full_name
       FROM orders o
       JOIN users u ON u.user_id = o.user_id
      ORDER BY o.order_id DESC
      LIMIT 8'
)->fetchAll();

$pageTitle   = 'Dashboard';
$pageScripts = $pageScripts ?? [];
require __DIR__ . '/includes/header.php';
?>

<h1>Dashboard</h1>
<p>Welcome back, <strong><?= e(current_user()['full_name']) ?></strong>.</p>

<div class="admin-cards">
    <a class="admin-card" href="<?= url('admin/products/index.php') ?>">
        <span class="admin-card-num"><?= $stats['products'] ?></span>
        <span>Active products</span>
    </a>
    <a class="admin-card" href="<?= url('admin/orders/index.php') ?>">
        <span class="admin-card-num"><?= $stats['orders'] ?></span>
        <span>Total orders</span>
    </a>
    <a class="admin-card" href="<?= url('admin/payments/index.php') ?>">
        <span class="admin-card-num"><?= $stats['pending'] ?></span>
        <span>Payments awaiting verification</span>
    </a>
    <a class="admin-card" href="<?= url('admin/users/index.php') ?>">
        <span class="admin-card-num"><?= $stats['users'] ?></span>
        <span>Customer accounts</span>
    </a>
</div>

<h2>Recent orders</h2>
<?php if (!$recentOrders): ?>
    <p>No orders yet.</p>
<?php else: ?>
    <div class="table-wrap">
        <table class="data-table">
            <thead>
                <tr>
                    <th>Order</th><th>Customer</th><th>Total</th>
                    <th>Status</th><th>Placed</th><th></th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($recentOrders as $o): ?>
                <tr>
                    <td><?= e($o['order_code']) ?></td>
                    <td><?= e($o['full_name']) ?></td>
                    <td class="num"><?= format_rm($o['total_amount']) ?></td>
                    <td><?= payment_badge($o['status']) ?></td>
                    <td><?= e(date('d M Y, g:i a', strtotime($o['created_at']))) ?></td>
                    <td>
                        <a class="btn btn-secondary btn-sm"
                           href="<?= url('admin/orders/view.php?id=' . (int) $o['order_id']) ?>">
                            Open
                        </a>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
<?php endif; ?>

<?php require __DIR__ . '/includes/footer.php'; ?>
