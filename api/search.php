<?php
/*
 * JSON search and category filter endpoint for pages/shop.php.
 * Called by assets/js/catalogue.js via apiRequest() so customers can search
 * and switch categories without reloading the entire page (Req #8 / LU4).
 */
require_once __DIR__ . '/../includes/init.php';

header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'error' => 'Method not allowed.']);
    exit;
}

$search = $_GET['q'] ?? '';
$categoryParam = $_GET['category'] ?? '';

if (!is_string($search)) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Enter a valid search term.']);
    exit;
}

$search = trim($search);
if (preg_match('/^.{0,100}$/us', $search) !== 1) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Search terms are limited to 100 characters.']);
    exit;
}

$categoryId = null;
if ($categoryParam !== '') {
    $validatedCategory = filter_var($categoryParam, FILTER_VALIDATE_INT, [
        'options' => ['min_range' => 1],
    ]);
    if ($validatedCategory === false) {
        http_response_code(400);
        echo json_encode(['ok' => false, 'error' => 'Choose a valid product category.']);
        exit;
    }
    $categoryId = $validatedCategory;
}

$pdo = db();
$selectedCategory = null;

if ($categoryId !== null) {
    $catStmt = $pdo->prepare(
        'SELECT category_id, name
           FROM category
          WHERE category_id = ? AND is_active = 1
          LIMIT 1'
    );
    $catStmt->execute([$categoryId]);
    $selectedCategory = $catStmt->fetch();

    if (!$selectedCategory) {
        http_response_code(404);
        echo json_encode(['ok' => false, 'error' => 'That category is not available.']);
        exit;
    }
}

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
$rows = $statement->fetchAll();

$products = [];
foreach ($rows as $row) {
    $imagePath = $row['image_path'] ?: 'assets/images/placeholder.svg';
    if (strpos($imagePath, '..') !== false || preg_match('#^[a-z]+:#i', $imagePath)) {
        $imagePath = 'assets/images/placeholder.svg';
    }

    $reviewCount = (int) $row['review_count'];
    $products[] = [
        'product_id'      => (int) $row['product_id'],
        'name'            => $row['name'],
        'category_name'   => $row['category_name'],
        'base_price'      => (float) $row['base_price'],
        'formatted_price' => format_rm($row['base_price']),
        'image_url'       => url($imagePath),
        'product_url'     => url('pages/product.php?id=' . (int) $row['product_id']),
        'average_rating'  => $reviewCount > 0 ? round((float) $row['average_rating'], 1) : null,
        'review_count'    => $reviewCount,
    ];
}

echo json_encode([
    'ok'       => true,
    'query'    => $search,
    'category' => $selectedCategory ? [
        'category_id' => (int) $selectedCategory['category_id'],
        'name'        => $selectedCategory['name'],
    ] : null,
    'count'    => count($products),
    'products' => $products,
]);
