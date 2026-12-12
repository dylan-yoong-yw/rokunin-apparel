<?php
/*
 * Package 5: Show an uploaded payment proof.
 * The uploads/ folder is blocked to browsers (.htaccess), so files are sent through this page
 * only to the customer who owns the order or to an administrator (NFR-11, NFR-27).
 * URL: pages/payment_proof.php?payment_id=3     (Package 6 can link here from the admin panel)
 */
require_once __DIR__ . '/../includes/init.php';
require_once __DIR__ . '/../includes/payment.php';
require_login();

$paymentId = filter_var($_GET['payment_id'] ?? 0, FILTER_VALIDATE_INT) ?: 0;
$s = db()->prepare('SELECT p.proof_path, o.user_id FROM payment p JOIN orders o ON o.order_id = p.order_id WHERE p.payment_id = ?');
$s->execute([$paymentId]);
$row = $s->fetch();

if (!$row || (!is_admin() && (int) $row['user_id'] !== (int) current_user()['user_id'])) {
    http_response_code(404);
    exit('File not found.');
}

// Only allow files inside uploads/payments (stops ../ path tricks)
$base = realpath(PAYMENT_UPLOAD_DIR);
$file = realpath(__DIR__ . '/../' . $row['proof_path']);
if ($base === false || $file === false || strpos($file, $base . DIRECTORY_SEPARATOR) !== 0 || !is_file($file)) {
    http_response_code(404);
    exit('File not found.');
}

$types = ['jpg' => 'image/jpeg', 'png' => 'image/png', 'pdf' => 'application/pdf'];
$ext   = strtolower(pathinfo($file, PATHINFO_EXTENSION));

header('Content-Type: ' . ($types[$ext] ?? 'application/octet-stream'));
header('Content-Length: ' . filesize($file));
header('Content-Disposition: inline; filename="payment-proof-' . $paymentId . '.' . $ext . '"');
header('Cache-Control: private, no-store');
header('X-Content-Type-Options: nosniff');
header("Content-Security-Policy: default-src 'none'; img-src 'self'; style-src 'unsafe-inline'");
readfile($file);
