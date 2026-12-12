<?php
require_once __DIR__ . '/../../includes/init.php';
require_admin();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') { http_response_code(405); exit('POST required.'); }
csrf_verify();

$id = (int)($_POST['product_id'] ?? 0);
if ($id <= 0) redirect('admin/products/index.php');

$pdo = db();
try {
    $stmt = $pdo->prepare('SELECT COUNT(*) FROM order_item WHERE product_id = ?');
    $stmt->execute([$id]);
    $ordered = (int)$stmt->fetchColumn() > 0;

    if ($ordered) {
        $pdo->prepare('UPDATE product SET is_active = 0 WHERE product_id = ?')->execute([$id]);
    } else {
        $pdo->prepare('DELETE FROM product WHERE product_id = ?')->execute([$id]);
    }
} catch (Throwable $ex) {
    error_log($ex->getMessage());
}

redirect('admin/products/index.php');