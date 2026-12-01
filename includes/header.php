<?php
/*
 * Shared header for customer-facing pages.
 * Before including this file, a page can set:
 *   $pageTitle  = 'Shop';                        (text in the browser tab)
 *   $pageStyles = ['assets/css/shop.css'];       (extra CSS files for that page)
 */
$pageTitle  = $pageTitle ?? 'Rokunin Apparel';
$pageStyles = $pageStyles ?? [];
$user       = current_user();

// Count items in the cart for the badge (Package 4 stores the cart in $_SESSION['cart'])
$cartCount = 0;
foreach ($_SESSION['cart'] ?? [] as $item) {
    $cartCount += (int) ($item['qty'] ?? 0);
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="<?= e(csrf_token()) ?>">
    <title><?= e($pageTitle) ?> | Rokunin Apparel</title>
    <link rel="stylesheet" href="<?= url('assets/css/style.css') ?>">
    <?php foreach ($pageStyles as $css): ?>
        <link rel="stylesheet" href="<?= url($css) ?>">
    <?php endforeach; ?>
</head>
<body>

<header class="site-header">
    <div class="container header-inner">
        <a class="logo" href="<?= url('index.php') ?>">ROKUNIN <span>APPAREL</span></a>

        <button class="nav-toggle" type="button" aria-label="Open menu" aria-expanded="false">&#9776;</button>

        <nav class="main-nav" aria-label="Main">
            <a href="<?= url('index.php') ?>">Home</a>
            <a href="<?= url('pages/shop.php') ?>">Shop</a>
            <a href="<?= url('pages/size-guide.php') ?>">Size Guide</a>
            <a href="<?= url('pages/reviews.php') ?>">Reviews</a>
            <a href="<?= url('pages/bulk-order.php') ?>">Bulk Orders</a>
            <a href="<?= url('pages/contact.php') ?>">Contact</a>
        </nav>

        <div class="header-actions">
            <a class="cart-link" href="<?= url('pages/cart.php') ?>">
                Cart <span class="cart-badge" id="cart-badge"><?= $cartCount ?></span>
            </a>

            <?php if ($user === null): ?>
                <a href="<?= url('pages/login.php') ?>">Login</a>
            <?php elseif ($user['role'] === 'admin'): ?>
                <a href="<?= url('admin/index.php') ?>">Admin</a>
                <a href="<?= url('pages/logout.php') ?>">Logout</a>
            <?php else: ?>
                <a href="<?= url('pages/dashboard.php') ?>">My Account</a>
                <a href="<?= url('pages/logout.php') ?>">Logout</a>
            <?php endif; ?>
        </div>
    </div>
</header>

<main class="site-main">