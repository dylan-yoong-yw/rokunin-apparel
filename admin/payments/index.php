<?php
require_once __DIR__ . '/../../includes/init.php';
require_admin();
require_once __DIR__ . '/../../includes/payment.php';

$pdo = db();

$filter = $_GET['status'] ?? '';
if (!in_array($filter, ['submitted', 'verified', 'rejected'], true)) $filter = '';

$where  = $filter !== '' ? 'WHERE p.status = ?' : '';
$params = $filter !== '' ? [$filter] : [];

$stmt = $pdo->prepare(
    "SELECT p.payment_id, p.order_id, p.reference_no, p.status, p.created_at,
            o.order_code, o.total_amount,
            u.full_name, u.email
       FROM payment p
       JOIN orders o ON o.order_id = p.order_id
       JOIN users u ON u.user_id = o.user_id
       $where
      ORDER BY CASE WHEN p.status = 'submitted' THEN 0 ELSE 1 END, p.payment_id DESC
      LIMIT 200"
);
$stmt->execute($params);
$payments = $stmt->fetchAll();

$pageTitle = 'Payments';
require __DIR__ . '/../includes/header.php';
?>

<div class="admin-page-header"><h1>Payments</h1></div>

<form method="get" class="admin-filter">
    <label>
        Status
        <select name="status">
            <option value="">All</option>
            <option value="submitted" <?= $filter === 'submitted' ? 'selected' : '' ?>>Awaiting verification</option>
            <option value="verified"  <?= $filter === 'verified'  ? 'selected' : '' ?>>Verified</option>
            <option value="rejected"  <?= $filter === 'rejected'  ? 'selected' : '' ?>>Rejected</option>
        </select>
    </label>
    <button type="submit" class="btn btn-primary">Filter</button>
    <?php if ($filter !== ''): ?>
        <a class="btn btn-secondary" href="<?= url('admin/payments/index.php') ?>">Clear</a>
    <?php endif; ?>
</form>

<?php if (empty($payments)): ?>
    <p>No payments match this filter.</p>
<?php else: ?>
    <div class="table-wrap">
        <table class="data-table">
            <thead>
                <tr>
                    <th>#</th><th>Order</th><th>Customer</th><th>Reference</th>
                    <th class="num">Amount</th><th>Payment status</th><th>Submitted</th><th></th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($payments as $p): ?>
                <tr>
                    <td><?= (int)$p['payment_id'] ?></td>
                    <td><a href="<?= url('admin/orders/view.php?id=' . (int)$p['order_id']) ?>"><?= e($p['order_code']) ?></a></td>
                    <td><?= e($p['full_name']) ?><br><small><?= e($p['email']) ?></small></td>
                    <td><?= e($p['reference_no']) ?></td>
                    <td class="num"><?= format_rm($p['total_amount']) ?></td>
                    <td><?= payment_badge($p['status']) ?></td>
                    <td><?= e(date('d M Y, g:i a', strtotime($p['created_at']))) ?></td>
                    <td>
                        <a class="btn btn-secondary btn-sm"
                           href="<?= url('admin/payments/view.php?id=' . (int)$p['payment_id']) ?>">Review</a>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
<?php endif; ?>

<?php require __DIR__ . '/../includes/footer.php'; ?>