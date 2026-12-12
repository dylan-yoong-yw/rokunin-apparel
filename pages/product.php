<?php
require_once __DIR__ . '/../includes/init.php';

// Standard unisex jersey fallback measurements (cm) used only when chest_cm / length_cm
// have not yet been entered in product_size by an administrator (FR-11, FR-44).
$defaultMeasurements = [
    'XS'  => ['chest' => 91.0,  'length' => 66.0],
    'S'   => ['chest' => 96.5,  'length' => 68.5],
    'M'   => ['chest' => 101.5, 'length' => 71.0],
    'L'   => ['chest' => 106.5, 'length' => 73.5],
    'XL'  => ['chest' => 112.0, 'length' => 76.0],
    '2XL' => ['chest' => 117.0, 'length' => 78.5],
    '3XL' => ['chest' => 122.0, 'length' => 81.0],
];

$productId = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT, [
    'options' => ['min_range' => 1],
]);

$product = null;
$images = [];
$sizes = [];
$reviewSummary = ['average_rating' => null, 'review_count' => 0];
$reviews = [];
$usingEstimatedMeasurements = false;
$surchargeAmounts = [];

if ($productId === false) {
    http_response_code(404);
} else {
    $pdo = db();
    // Fetch even inactive products so we can block ordering and show "Sold Out" (FR-10).
    $statement = $pdo->prepare(
        'SELECT p.product_id, p.category_id, p.name, p.design_lore, p.base_price, p.fabric_spec,
                p.is_active, c.name AS category_name
           FROM product p
           LEFT JOIN category c ON c.category_id = p.category_id
          WHERE p.product_id = ?
          LIMIT 1'
    );
    $statement->execute([$productId]);
    $product = $statement->fetch();

    if (!$product) {
        http_response_code(404);
    } else {
        $imageStatement = $pdo->prepare(
            'SELECT image_path
               FROM product_image
              WHERE product_id = ?
              ORDER BY sort_order, image_id'
        );
        $imageStatement->execute([$productId]);
        $images = $imageStatement->fetchAll();

        $sizeStatement = $pdo->prepare(
            'SELECT size_id, size_label, surcharge, chest_cm, length_cm
               FROM product_size
              WHERE product_id = ?
              ORDER BY size_id'
        );
        $sizeStatement->execute([$productId]);
        $sizes = $sizeStatement->fetchAll();

        foreach ($sizes as $index => $size) {
            $labelKey = strtoupper(trim((string) $size['size_label']));
            if ($size['chest_cm'] === null && isset($defaultMeasurements[$labelKey])) {
                $sizes[$index]['display_chest_cm'] = $defaultMeasurements[$labelKey]['chest'];
                $usingEstimatedMeasurements = true;
            } else {
                $sizes[$index]['display_chest_cm'] = $size['chest_cm'] !== null ? (float) $size['chest_cm'] : null;
            }

            if ($size['length_cm'] === null && isset($defaultMeasurements[$labelKey])) {
                $sizes[$index]['display_length_cm'] = $defaultMeasurements[$labelKey]['length'];
                $usingEstimatedMeasurements = true;
            } else {
                $sizes[$index]['display_length_cm'] = $size['length_cm'] !== null ? (float) $size['length_cm'] : null;
            }

            if ((float) $size['surcharge'] > 0) {
                $surchargeAmounts[] = (float) $size['surcharge'];
            }
        }

        $reviewStatement = $pdo->prepare(
            'SELECT AVG(rating) AS average_rating, COUNT(*) AS review_count
               FROM review
              WHERE product_id = ? AND is_visible = 1'
        );
        $reviewStatement->execute([$productId]);
        $reviewSummary = $reviewStatement->fetch() ?: $reviewSummary;

        // Visible reviews for this design (FR-37, NFR-27: only show reviewer first name).
        $reviewListStatement = $pdo->prepare(
            'SELECT r.rating, r.comment, r.photo_path, r.created_at, u.full_name
               FROM review r
               JOIN users u ON u.user_id = r.user_id
              WHERE r.product_id = ? AND r.is_visible = 1
              ORDER BY r.created_at DESC
              LIMIT 10'
        );
        $reviewListStatement->execute([$productId]);
        $reviews = $reviewListStatement->fetchAll();
    }
}

$isActive = $product && (int) $product['is_active'] === 1;
$pageTitle = $product ? $product['name'] : 'Product Not Found';
$pageStyles = ['assets/css/catalogue.css'];
$pageScripts = $product ? ['assets/js/catalogue.js'] : [];

require __DIR__ . '/../includes/header.php';
?>

<section class="container section product-detail-page">
    <?php if (!$product): ?>
        <div class="catalogue-empty">
            <h1>Product not found</h1>
            <p>This design is unavailable or may have been removed.</p>
            <a class="btn btn-primary" href="<?= url('pages/shop.php') ?>">Back to Shop</a>
        </div>
    <?php else: ?>
        <nav class="product-breadcrumb" aria-label="Breadcrumb">
            <a href="<?= url('pages/shop.php') ?>">Shop</a>
            <?php if ($product['category_name'] !== null): ?>
                <span aria-hidden="true">/</span>
                <a href="<?= url('pages/shop.php?category=' . (int) $product['category_id']) ?>"><?= e($product['category_name']) ?></a>
            <?php endif; ?>
            <span aria-hidden="true">/</span>
            <span aria-current="page"><?= e($product['name']) ?></span>
        </nav>

        <div class="product-detail-layout">
            <div class="product-gallery">
                <?php
                $safeImages = [];
                foreach ($images as $img) {
                    $path = $img['image_path'];
                    if ($path !== '' && strpos($path, '..') === false && !preg_match('#^[a-z]+:#i', $path)) {
                        $safeImages[] = $path;
                    }
                }
                ?>
                <?php if (empty($safeImages)): ?>
                    <img class="product-main-image"
                         src="<?= e(url('assets/images/placeholder.svg')) ?>"
                         alt="<?= e($product['name']) ?> jersey design image coming soon">
                <?php else: ?>
                    <img class="product-main-image" id="product-main-image"
                         src="<?= e(url($safeImages[0])) ?>"
                         alt="<?= e($product['name']) ?> jersey design">
                    <?php if (count($safeImages) > 1): ?>
                        <div class="product-thumbnails" role="group" aria-label="Product images">
                            <?php foreach ($safeImages as $index => $imagePath): ?>
                                <button class="product-thumbnail<?= $index === 0 ? ' is-active' : '' ?>"
                                        type="button"
                                        data-image-src="<?= e(url($imagePath)) ?>"
                                        data-image-alt="<?= e($product['name'] . ' view ' . ($index + 1)) ?>"
                                        aria-label="Show product image <?= $index + 1 ?>"
                                        aria-pressed="<?= $index === 0 ? 'true' : 'false' ?>">
                                    <img src="<?= e(url($imagePath)) ?>" alt="" loading="lazy">
                                </button>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                <?php endif; ?>
            </div>

            <div class="product-detail-content">
                <div class="product-meta-row">
                    <?php if ($product['category_name'] !== null): ?>
                        <span class="catalogue-card-category"><?= e($product['category_name']) ?></span>
                    <?php endif; ?>
                    <?php if (!$isActive): ?>
                        <span class="status-badge status-sold-out">Sold Out</span>
                    <?php endif; ?>
                </div>

                <h1><?= e($product['name']) ?></h1>

                <div class="product-price-rating-row">
                    <p class="price product-detail-price"
                       id="product-price"
                       data-base-price="<?= e($product['base_price']) ?>"><?= format_rm($product['base_price']) ?></p>

                    <?php if ((int) $reviewSummary['review_count'] > 0): ?>
                        <a class="product-rating"
                           href="#customer-reviews"
                           aria-label="<?= number_format((float) $reviewSummary['average_rating'], 1) ?> out of 5 from <?= (int) $reviewSummary['review_count'] ?> reviews">
                            <span class="rating-star" aria-hidden="true">&#9733;</span>
                            <?= number_format((float) $reviewSummary['average_rating'], 1) ?>/5
                            <span class="muted">(<?= (int) $reviewSummary['review_count'] ?> review<?= (int) $reviewSummary['review_count'] === 1 ? '' : 's' ?>)</span>
                        </a>
                    <?php else: ?>
                        <a class="product-rating muted" href="#customer-reviews">No reviews yet</a>
                    <?php endif; ?>
                </div>

                <p class="product-price-note" id="product-price-note">
                    Base price <?= format_rm($product['base_price']) ?>. Final price includes any larger-size surcharge.
                </p>

                <h2>Design Story</h2>
                <p><?= $product['design_lore'] !== null && trim($product['design_lore']) !== ''
                    ? nl2br(e($product['design_lore']))
                    : 'Inspired by traditional Japanese artistry and modern campus streetwear, crafted exclusively by UNIMAS students for Rokunin Apparel.' ?></p>

                <h2>Fabric &amp; Print Specifications</h2>
                <p><?= $product['fabric_spec'] !== null && trim($product['fabric_spec']) !== ''
                    ? nl2br(e($product['fabric_spec']))
                    : 'Lightweight breathable polyester, moisture-wicking athletic weave, and durable full-sublimation print.' ?></p>

                <?php if (!$isActive): ?>
                    <div class="alert alert-error" role="status">
                        <strong>Sold Out:</strong> This jersey design is currently unavailable for ordering.
                    </div>
                <?php elseif (empty($sizes)): ?>
                    <p class="alert alert-error" role="status">Sizes are currently unavailable for this product.</p>
                <?php else: ?>
                    <!-- Add to Cart handoff form for Package 4 (Cart & Checkout) -->
                    <form class="product-cart-handoff"
                          id="product-cart-form"
                          method="post"
                          action="<?= url('pages/cart.php') ?>"
                          data-product-id="<?= (int) $product['product_id'] ?>"
                          novalidate>
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="add">
                        <input type="hidden" name="product_id" value="<?= (int) $product['product_id'] ?>">

                        <fieldset class="form-group size-fieldset">
                            <legend>Size <span class="required-mark" aria-hidden="true">*</span></legend>
                            <div class="size-options" role="radiogroup" aria-required="true">
                                <?php foreach ($sizes as $size): ?>
                                    <?php $surcharge = (float) $size['surcharge']; ?>
                                    <label class="size-option">
                                        <input type="radio"
                                               name="size_id"
                                               value="<?= (int) $size['size_id'] ?>"
                                               data-size-label="<?= e($size['size_label']) ?>"
                                               data-surcharge="<?= e($size['surcharge']) ?>"
                                               required>
                                        <span class="size-option-box">
                                            <span class="size-option-label"><?= e($size['size_label']) ?></span>
                                            <?php if ($surcharge > 0): ?>
                                                <span class="size-option-surcharge">+<?= format_rm($surcharge) ?></span>
                                            <?php endif; ?>
                                        </span>
                                    </label>
                                <?php endforeach; ?>
                            </div>
                            <p class="field-error is-hidden" id="size-error" role="alert"></p>
                        </fieldset>

                        <div class="size-guide-trigger-row">
                            <button class="size-guide-trigger"
                                    type="button"
                                    id="open-size-guide"
                                    aria-haspopup="dialog"
                                    aria-controls="size-guide-modal">
                                View Size Guide &rsaquo;
                            </button>
                        </div>

                        <div class="form-group">
                            <label for="product-qty">Quantity <span class="required-mark" aria-hidden="true">*</span></label>
                            <div class="qty-stepper">
                                <button class="qty-btn" type="button" id="qty-decrease" aria-label="Decrease quantity">&minus;</button>
                                <input id="product-qty"
                                       type="number"
                                       name="qty"
                                       value="1"
                                       min="1"
                                       max="20"
                                       step="1"
                                       inputmode="numeric"
                                       required>
                                <button class="qty-btn" type="button" id="qty-increase" aria-label="Increase quantity">+</button>
                            </div>
                            <p class="field-error is-hidden" id="qty-error" role="alert"></p>
                        </div>

                        <button class="btn btn-primary product-add-button" type="submit">Add to Cart</button>

                        <?php if (!empty($surchargeAmounts)): ?>
                            <p class="product-cart-note">
                                2XL and above: +<?= format_rm(min($surchargeAmounts)) ?> &ndash; <?= format_rm(max($surchargeAmounts)) ?> size surcharge.
                            </p>
                        <?php endif; ?>
                    </form>
                <?php endif; ?>
            </div>
        </div>

        <!-- Customer Reviews Section (FR-37) -->
        <section class="product-reviews-section" id="customer-reviews" aria-labelledby="reviews-heading">
            <div class="product-reviews-header">
                <h2 id="reviews-heading">Customer Reviews</h2>
                <a class="reviews-all-link" href="<?= url('pages/reviews.php') ?>">All Reviews &rsaquo;</a>
            </div>

            <?php if (empty($reviews)): ?>
                <p class="catalogue-empty">No customer reviews for this design yet. Verified buyers can leave a review after their order is completed.</p>
            <?php else: ?>
                <div class="review-list">
                    <?php foreach ($reviews as $review): ?>
                        <?php
                        $nameParts = preg_split('/\s+/', trim((string) $review['full_name']));
                        $firstName = $nameParts[0] ?? 'Customer';
                        $stars = max(1, min(5, (int) $review['rating']));
                        $dateText = date('d M Y', strtotime((string) $review['created_at']));
                        ?>
                        <article class="review-card">
                            <div class="review-card-top">
                                <div>
                                    <strong><?= e($firstName) ?></strong>
                                    <span class="verified-badge">Verified Buyer</span>
                                </div>
                                <time class="muted" datetime="<?= e($review['created_at']) ?>"><?= e($dateText) ?></time>
                            </div>
                            <p class="review-stars" aria-label="<?= $stars ?> out of 5 stars">
                                <?= str_repeat('&#9733;', $stars) . str_repeat('&#9734;', 5 - $stars) ?>
                                <span class="muted"><?= $stars ?>/5</span>
                            </p>
                            <p class="review-comment"><?= nl2br(e($review['comment'])) ?></p>
                        </article>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </section>

        <!-- Interactive Size Guide Modal Pop-up (UIR-11, FR-11, FR-12, FR-13) -->
        <dialog class="size-guide-modal" id="size-guide-modal" aria-labelledby="size-guide-title">
            <div class="size-guide-modal-header">
                <h2 id="size-guide-title">Interactive Size Guide</h2>
                <button class="modal-close-btn" type="button" id="close-size-guide" aria-label="Close size guide">&times;</button>
            </div>

            <p class="size-guide-intro">
                Measure around the fullest part of your chest and from the highest shoulder point to the hem.
            </p>

            <div class="table-wrap">
                <table class="size-guide-table">
                    <thead>
                        <tr>
                            <th scope="col">Size</th>
                            <th scope="col">Chest (cm / in)</th>
                            <th scope="col">Length (cm / in)</th>
                            <th scope="col">Surcharge</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($sizes as $size): ?>
                            <?php
                            $chestCm = $size['display_chest_cm'];
                            $lengthCm = $size['display_length_cm'];
                            $chestIn = $chestCm !== null ? number_format($chestCm / 2.54, 1) : null;
                            $lengthIn = $lengthCm !== null ? number_format($lengthCm / 2.54, 1) : null;
                            ?>
                            <tr data-size-row
                                data-size-id="<?= (int) $size['size_id'] ?>"
                                data-size-label="<?= e($size['size_label']) ?>"
                                data-chest-cm="<?= $chestCm !== null ? e(number_format($chestCm, 1, '.', '')) : '' ?>">
                                <th scope="row"><?= e($size['size_label']) ?></th>
                                <td><?= $chestCm !== null ? e(number_format($chestCm, 1) . ' cm / ' . $chestIn . ' in') : 'Not provided' ?></td>
                                <td><?= $lengthCm !== null ? e(number_format($lengthCm, 1) . ' cm / ' . $lengthIn . ' in') : 'Not provided' ?></td>
                                <td><?= (float) $size['surcharge'] > 0 ? '+' . format_rm($size['surcharge']) : 'None' ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <?php if ($usingEstimatedMeasurements): ?>
                <p class="muted size-guide-footnote">
                    Standard reference jersey measurements are shown until updated by the Rokunin Apparel team.
                </p>
            <?php endif; ?>

            <div class="size-recommender">
                <h3>Find Your Recommended Size</h3>
                <div class="size-recommender-row">
                    <div class="form-group">
                        <label for="chest-input">Your chest measurement</label>
                        <input id="chest-input"
                               type="number"
                               min="20"
                               max="200"
                               step="0.5"
                               placeholder="e.g. 100">
                    </div>
                    <div class="form-group">
                        <label for="chest-unit">Unit</label>
                        <select id="chest-unit">
                            <option value="cm">Centimetres (cm)</option>
                            <option value="in">Inches (in)</option>
                        </select>
                    </div>
                    <button class="btn btn-secondary" type="button" id="recommend-size-btn">Recommend</button>
                </div>
                <p class="size-recommender-output" id="size-recommender-output" aria-live="polite"></p>
            </div>
        </dialog>
    <?php endif; ?>
</section>

<?php require __DIR__ . '/../includes/footer.php'; ?>
