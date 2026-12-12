<?php
require_once __DIR__ . '/../../includes/init.php';
require_admin();
require_once __DIR__ . '/../../includes/payment.php';

$pdo = db();

$validStatuses = ['pending_payment','payment_submitted','confirmed','in_production','ready','completed','cancelled'];
$statusFilter  = $_GET['status'] ?? '';
if (!in_array($statusFilter, $validStatuses, true)) $statusFilter = '';

$search = trim((string)($_GET['q'] ?? ''));
if (mb_strlen($search) > 100) $search = mb_substr($search, 0, 100);

$where = []; $params = [];
if ($statusFilter !== '') { $where[] = 'o.status = ?'; $params[] = $statusFilter; }
if ($search !== '') {
    $where[] = '(o.order_code LIKE ? OR u.full_name LIKE ? OR u.email LIKE ?)';
    $t = '%' . $search . '%';
    array_push($params, $t, $t, $t);
}
$whereSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';

$stmt = $pdo->prepare(
    "SELECT o.order_id, o.order_code, o.total_amount, o.status, o.created_at,
            u.full_name, u.email,
            (SELECT COUNT(*) FROM order_item oi WHERE oi.order_id = o.order_id) AS item_count
       FROM orders o
       JOIN users u ON u.user_id = o.user_id
       $whereSql
      ORDER BY o.order_id DESC
      LIMIT 200"
);
$stmt->execute($params);
$orders = $stmt->fetchAll();

$pageTitle = 'Orders';
require __DIR__ . '/../includes/header.php';
?>

<div class="admin-page-header"><h1>Orders</h1></div>

<form method="get" class="admin-filter">
    <label>
        Status
        <select name="status">
            <option value="">All statuses</option>
            <?php foreach ($validStatuses as $s): ?>
                <option value="<?= e($s) ?>" <?= $s === $statusFilter ? 'selected' : '' ?>>
                    <?= e(payment_status_label($s)[0]) ?>
                </option>
            <?php endforeach; ?>
        </select>
    </label>
    <label>
        Search
        <input type="text" name="q" value="<?= e($search) ?>" placeholder="Order code, name, email">
    </label>
    <button type="submit" class="btn btn-primary">Filter</button>
    <?php if ($statusFilter !== '' || $search !== ''): ?>
        <a class="btn btn-secondary" href="<?= url('admin/orders/index.php') ?>">Clear</a>
    <?php endif; ?>
</form>

<?php if (empty($orders)): ?>
    <p>No orders match your filter.</p>
<?php else: ?>
    <div class="table-wrap">
        <table class="data-table">
            <thead>
                <tr>
                    <th>Order</th><th>Customer</th><th class="num">Items</th>
                    <th class="num">Total</th><th>Status</th><th>Placed</th><th></th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($orders as $o): ?>
                <tr>
                    <td><?= e($o['order_code']) ?></td>
                    <td><?= e($o['full_name']) ?><br><small><?= e($o['email']) ?></small></td>
                    <td class="num"><?= (int)$o['item_count'] ?></td>
                    <td class="num"><?= format_rm($o['total_amount']) ?></td>
                    <td><?= payment_badge($o['status']) ?></td>
                    <td><?= e(date('d M Y, g:i a', strtotime($o['created_at']))) ?></td>
                    <td>
                        <a class="btn btn-secondary btn-sm"
                           href="<?= url('admin/orders/view.php?id=' . (int)$o['order_id']) ?>">View</a>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
<?php endif; ?>

<?php require __DIR__ . '/../includes/footer.php'; ?>