<?php
require_once __DIR__ . '/../includes/init.php';

$pageTitle = 'Shop';
$pageStyles = ['assets/css/catalogue.css'];
$pageScripts = ['assets/js/catalogue.js'];

$search = $_GET['q'] ?? '';
$categoryParam = $_GET['category'] ?? '';
$inputError = '';

if (!is_string($search)) {
    $search = '';
    $inputError = 'Enter a valid search term.';
} else {
    $search = trim($search);
    if (preg_match('/^.{0,100}$/us', $search) !== 1) {
        $search = '';
        $inputError = 'Search terms are limited to 100 characters.';
    }
}

$categoryId = null;
if ($categoryParam !== '') {
    $validatedCategory = filter_var($categoryParam, FILTER_VALIDATE_INT, [
        'options' => ['min_range' => 1],
    ]);
    if ($validatedCategory === false) {
        http_response_code(400);
        $inputError = 'Choose a valid product category.';
    } else {
        $categoryId = $validatedCategory;
    }
}

$pdo = db();
$categories = $pdo->query(
    'SELECT category_id, name
       FROM category
      WHERE is_active = 1
      ORDER BY sort_order, name'
)->fetchAll();

$selectedCategory = null;
$categoryMissing = false;
if ($categoryId !== null) {
    foreach ($categories as $category) {
        if ((int) $category['category_id'] === $categoryId) {
            $selectedCategory = $category;
            break;
        }
    }
    if ($selectedCategory === null) {
        http_response_code(404);
        $categoryMissing = true;
        if ($inputError === '') {
            $inputError = 'That category is not available.';
        }
    }
}

$products = [];
if (!$categoryMissing) {
    $conditions = ['p.is_active = 1'];
    $parameters = [];
    if ($categoryId !== null) {
        $conditions[] = 'p.category_id = ?';
        $parameters[] = $categoryId;
    }
    if ($search !== '') {
        // Escape LIKE wildcards using '!' so literal '%', '_' or '!' match safely on any MySQL mode.
        $escapedTerm = str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $search);
        $term = '%' . $escapedTerm . '%';
        $conditions[] = "(p.name LIKE ? ESCAPE '!' OR p.design_lore LIKE ? ESCAPE '!' OR p.fabric_spec LIKE ? ESCAPE '!' OR c.name LIKE ? ESCAPE '!')";
        array_push($parameters, $term, $term, $term, $term);
    }

    $statement = $pdo->prepare(
        'SELECT p.product_id, p.name, p.base_price, c.name AS category_name,
                (SELECT i.image_path
                   FROM product_image i
                  WHERE i.product_id = p.product_id
                  ORDER BY i.sort_order, i.image_id
                  LIMIT 1) AS image_path,
                (SELECT AVG(r.rating)
                   FROM review r
                  WHERE r.product_id = p.product_id AND r.is_visible = 1) AS average_rating,
                (SELECT COUNT(*)
                   FROM review r
                  WHERE r.product_id = p.product_id AND r.is_visible = 1) AS review_count
           FROM product p
           LEFT JOIN category c ON c.category_id = p.category_id
          WHERE ' . implode(' AND ', $conditions) . '
          ORDER BY p.product_id'
    );
    $statement->execute($parameters);
    $products = $statement->fetchAll();
}

require __DIR__ . '/../includes/header.php';
?>

<section class="container section catalogue-page"
         data-catalogue-shop
         data-shop-url="<?= e(url('pages/shop.php')) ?>"
         data-active-category="<?= $selectedCategory !== null ? (int) $selectedCategory['category_id'] : '' ?>">
    <h1>Shop the Collection</h1>
    <p>Explore our Japanese-inspired jersey designs.</p>

    <p class="alert alert-error<?= $inputError === '' ? ' is-hidden' : '' ?>"
       id="catalogue-error"
       role="alert"><?= e($inputError) ?></p>

    <form class="catalogue-search"
          id="catalogue-search-form"
          method="get"
          action="<?= url('pages/shop.php') ?>"
          role="search">
        <input type="hidden"
               id="catalogue-category-input"
               name="category"
               value="<?= $selectedCategory !== null ? (int) $selectedCategory['category_id'] : '' ?>">
        <label for="catalogue-query">Search products</label>
        <div class="catalogue-search-row">
            <input id="catalogue-query"
                   type="search"
                   name="q"
                   maxlength="100"
                   value="<?= e($search) ?>"
                   placeholder="Search designs, stories or fabrics"
                   autocomplete="off">
            <button class="btn btn-primary" type="submit">Search</button>
        </div>
    </form>

    <nav class="category-list catalogue-categories" id="catalogue-categories" aria-label="Product categories">
        <a class="category-chip<?= $categoryId === null ? ' is-selected' : '' ?>"
           href="<?= url('pages/shop.php' . ($search !== '' ? '?q=' . rawurlencode($search) : '')) ?>"
           data-category-id=""
           <?= $categoryId === null ? 'aria-current="page"' : '' ?>>All products</a>
        <?php foreach ($categories as $category): ?>
            <?php
            $categoryUrl = 'pages/shop.php?category=' . (int) $category['category_id'];
            if ($search !== '') {
                $categoryUrl .= '&q=' . rawurlencode($search);
            }
            $isSelected = (int) $category['category_id'] === $categoryId;
            ?>
            <a class="category-chip<?= $isSelected ? ' is-selected' : '' ?>"
               href="<?= url($categoryUrl) ?>"
               data-category-id="<?= (int) $category['category_id'] ?>"
               <?= $isSelected ? 'aria-current="page"' : '' ?>><?= e($category['name']) ?></a>
        <?php endforeach; ?>
    </nav>

    <p class="catalogue-result-context" id="catalogue-status" aria-live="polite">
        <?php if (!$categoryMissing && ($search !== '' || $selectedCategory !== null)): ?>
            <?php if ($selectedCategory !== null): ?>
                Category: <strong><?= e($selectedCategory['name']) ?></strong>
            <?php endif; ?>
            <?php if ($search !== ''): ?>
                <?= $selectedCategory !== null ? ' &middot; ' : '' ?>Search: <strong><?= e($search) ?></strong>
            <?php endif; ?>
            &middot; <?= count($products) ?> product<?= count($products) === 1 ? '' : 's' ?>
            &middot; <a class="catalogue-clear-link" href="<?= url('pages/shop.php') ?>" data-clear-filters>Clear filters</a>
        <?php elseif (!$categoryMissing): ?>
            Showing <?= count($products) ?> product<?= count($products) === 1 ? '' : 's' ?>
        <?php endif; ?>
    </p>

    <div id="catalogue-results">
        <?php if ($categoryMissing): ?>
            <div class="catalogue-empty">
                <p>Browse all available jersey designs instead.</p>
                <a class="btn btn-primary" href="<?= url('pages/shop.php') ?>">View All Products</a>
            </div>
        <?php elseif (empty($products)): ?>
            <p class="catalogue-empty" role="status">No products match your search. Try another term or category.</p>
        <?php else: ?>
            <div class="product-grid">
                <?php foreach ($products as $product): ?>
                    <?php
                    $imagePath = $product['image_path'] ?: 'assets/images/placeholder.svg';
                    if (strpos($imagePath, '..') !== false || preg_match('#^[a-z]+:#i', $imagePath)) {
                        $imagePath = 'assets/images/placeholder.svg';
                    }
                    $reviewCount = (int) $product['review_count'];
                    ?>
                    <article class="product-card">
                        <a class="catalogue-card-image"
                           href="<?= url('pages/product.php?id=' . (int) $product['product_id']) ?>"
                           aria-label="View <?= e($product['name']) ?>">
                            <img src="<?= e(url($imagePath)) ?>"
                                 alt="<?= e($product['name']) ?> jersey design" loading="lazy">
                        </a>
                        <div class="product-card-body">
                            <?php if ($product['category_name'] !== null): ?>
                                <span class="catalogue-card-category"><?= e($product['category_name']) ?></span>
                            <?php endif; ?>
                            <h2><?= e($product['name']) ?></h2>
                            <p class="price">From <?= format_rm($product['base_price']) ?></p>
                            <?php if ($reviewCount > 0): ?>
                                <p class="catalogue-card-rating" aria-label="<?= number_format((float) $product['average_rating'], 1) ?> out of 5 from <?= $reviewCount ?> reviews">
                                    <span class="rating-star" aria-hidden="true">&#9733;</span>
                                    <?= number_format((float) $product['average_rating'], 1) ?>/5
                                    <span class="muted">(<?= $reviewCount ?> review<?= $reviewCount === 1 ? '' : 's' ?>)</span>
                                </p>
                            <?php else: ?>
                                <p class="catalogue-card-rating muted">No reviews yet</p>
                            <?php endif; ?>
                            <a class="btn btn-primary"
                               href="<?= url('pages/product.php?id=' . (int) $product['product_id']) ?>">View Design</a>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
</section>

<?php require __DIR__ . '/../includes/footer.php'; ?>
