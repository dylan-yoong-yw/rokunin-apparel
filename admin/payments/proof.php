<?php
require_once __DIR__ . '/../../includes/init.php';
require_admin();

$id = (int)($_GET['id'] ?? 0);
if ($id <= 0) { http_response_code(404); exit('Not found.'); }

$stmt = db()->prepare('SELECT proof_path FROM payment WHERE payment_id = ?');
$stmt->execute([$id]);
$path = $stmt->fetchColumn();
if (!$path) { http_response_code(404); exit('Not found.'); }

$path = ltrim($path, '/');
if (strpos($path, '..') !== false || strpos($path, 'uploads/payments/') !== 0) {
    http_response_code(403); exit('Forbidden.');
}
$absolute = __DIR__ . '/../../' . $path;
$real     = realpath($absolute);
$expected = realpath(__DIR__ . '/../../uploads/payments');
if ($real === false || $expected === false
    || strpos($real, $expected . DIRECTORY_SEPARATOR) !== 0
    || !is_file($real)) {
    http_response_code(404); exit('File not found.');
}

$ext  = strtolower(pathinfo($real, PATHINFO_EXTENSION));
$mime = ['jpg'=>'image/jpeg','jpeg'=>'image/jpeg','png'=>'image/png','pdf'=>'application/pdf'][$ext]
        ?? 'application/octet-stream';

header('Content-Type: ' . $mime);
header('Content-Length: ' . filesize($real));
header('Content-Disposition: inline; filename="proof-' . $id . '.' . $ext . '"');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: private, no-store');
readfile($real);
exit;