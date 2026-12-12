<?php
require_once __DIR__ . '/../../includes/init.php';
require_admin();

$pdo = db();
$customers = $pdo->query(
    "SELECT user_id, full_name, email, phone, institution, created_at
       FROM users
      WHERE role = 'customer'
      ORDER BY user_id DESC"
)->fetchAll();

$pageTitle = 'Customers';
require __DIR__ . '/../includes/header.php';
?>

<div class="admin-page-header">
    <h1>Customer accounts</h1>
</div>

<p><?= count($customers) ?> registered customer<?= count($customers) === 1 ? '' : 's' ?>.</p>

<?php if (empty($customers)): ?>
    <p>No customer accounts yet.</p>
<?php else: ?>
    <div class="table-wrap">
        <table class="data-table">
            <thead>
                <tr>
                    <th>#</th><th>Name</th><th>Email</th><th>Phone</th>
                    <th>Institution</th><th>Registered</th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($customers as $c): ?>
                <tr>
                    <td><?= (int)$c['user_id'] ?></td>
                    <td><?= e($c['full_name']) ?></td>
                    <td><a href="mailto:<?= e($c['email']) ?>"><?= e($c['email']) ?></a></td>
                    <td><?= e($c['phone']) ?></td>
                    <td><?= e($c['institution'] ?? '—') ?></td>
                    <td><?= e(date('d M Y', strtotime($c['created_at']))) ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
<?php endif; ?>

<?php require __DIR__ . '/../includes/footer.php'; ?>