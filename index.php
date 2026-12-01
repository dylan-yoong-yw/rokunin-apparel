<?php
require_once __DIR__ . '/includes/init.php';

$pageTitle = 'Home';

// ---------- Get data from the database (before any HTML) ----------
// Categories for the "Shop by Category" buttons
$categories = db()->query(
    'SELECT category_id, name
       FROM category
      WHERE is_active = 1
      ORDER BY sort_order, name'
)->fetchAll();

// 3 featured products, each with its first photo (if it has one)
$featured = db()->query(
    'SELECT p.product_id, p.name, p.base_price,
            (SELECT i.image_path
               FROM product_image i
              WHERE i.product_id = p.product_id
              ORDER BY i.sort_order
              LIMIT 1) AS image_path
       FROM product p
      WHERE p.is_active = 1
      ORDER BY p.product_id
      LIMIT 3'
)->fetchAll();

require __DIR__ . '/includes/header.php';
?>

<!-- ---------- Hero banner ---------- -->
<section class="hero">
    <div class="container">
        <p class="hero-kicker">Japanese-inspired jerseys from RM40</p>
        <h1>Wear the Spirit of Japan</h1>
        <p>Lightweight, breathable full-sublimation jerseys designed by UNIMAS students.</p>
        <a class="btn btn-primary" href="<?= url('pages/shop.php') ?>">Shop the Collection</a>
    </div>
</section>

<!-- ---------- Shop by category ---------- -->
<section class="container section">
    <h2>Shop by Category</h2>
    <div class="category-list">
        <?php foreach ($categories as $cat): ?>
            <a class="category-chip" href="<?= url('pages/shop.php?category=' . (int) $cat['category_id']) ?>">
                <?= e($cat['name']) ?>
            </a>
        <?php endforeach; ?>
    </div>
</section>

<!-- ---------- Featured products ---------- -->
<section class="container section">
    <h2>Featured Designs</h2>

    <?php if (empty($featured)): ?>
        <p>New designs are coming soon.</p>
    <?php else: ?>
        <div class="product-grid">
            <?php foreach ($featured as $p): ?>
                <article class="product-card">
                    <img src="<?= url($p['image_path'] ?: 'assets/images/placeholder.svg') ?>"
                         alt="<?= e($p['name']) ?>" loading="lazy">
                    <div class="product-card-body">
                        <h3><?= e($p['name']) ?></h3>
                        <p class="price"><?= format_rm($p['base_price']) ?></p>
                        <a class="btn btn-primary" href="<?= url('pages/product.php?id=' . (int) $p['product_id']) ?>">View Design</a>
                    </div>
                </article>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</section>

<?php require __DIR__ . '/includes/footer.php'; ?>