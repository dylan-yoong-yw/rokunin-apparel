<?php
$pageTitle  = $pageTitle  ?? 'Admin';
$pageStyles = $pageStyles ?? [];
$user       = current_user();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="<?= e(csrf_token()) ?>">
    <title><?= e($pageTitle) ?> | Rokunin Admin</title>
    <link rel="stylesheet" href="<?= url('assets/css/style.css') ?>">
    <link rel="stylesheet" href="<?= url('assets/css/payment.css') ?>">
    <link rel="stylesheet" href="<?= url('assets/css/admin.css') ?>">
</head>
<body class="admin-body">

<header class="admin-header">
    <div class="container admin-header-inner">
        <a class="admin-logo" href="<?= url('admin/index.php') ?>">ROKUNIN <span>ADMIN</span></a>

        <nav class="admin-nav" aria-label="Admin">
            <a href="<?= url('admin/index.php') ?>">Dashboard</a>
            <a href="<?= url('admin/products/index.php') ?>">Products</a>
            <a href="<?= url('admin/orders/index.php') ?>">Orders</a>
            <a href="<?= url('admin/payments/index.php') ?>">Payments</a>
            <a href="<?= url('admin/users/index.php') ?>">Users</a>
        </nav>

        <div class="admin-user">
            <span class="admin-user-name"><?= e($user['full_name'] ?? '') ?></span>
            <a href="<?= url('index.php') ?>">View store</a>
            <a href="<?= url('admin/logout.php') ?>">Logout</a>
        </div>
    </div>
</header>

<main class="site-main container admin-main">