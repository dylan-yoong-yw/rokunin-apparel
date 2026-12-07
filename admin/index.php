<?php
require_once __DIR__ . '/../includes/init.php';
require_admin(); // Admins only: must run before any HTML output.

$pageTitle = 'Admin Dashboard';
require __DIR__ . '/../includes/header.php';
?>
<section class="account-container">
    <h1>Admin Dashboard</h1>
    <p>Welcome, <?= e(current_user()['full_name']) ?>!</p>
    <p>This dashboard is being built in Package 7. Product and order management are coming in Package 6.</p>
    <p><a href="<?= url('index.php') ?>">Back to store</a></p>
</section>
<?php require __DIR__ . '/../includes/footer.php'; ?>
