<?php
/*
 * Package 5: Download the receipt as a PDF
 * URL: pages/receipt_pdf.php?order_id=5   (add &view=1 to open in the browser instead of downloading)
 */
require_once __DIR__ . '/../includes/init.php';
require_once __DIR__ . '/../includes/receipt_pdf.php';
require_login();

$orderId = filter_var($_GET['order_id'] ?? 0, FILTER_VALIDATE_INT) ?: 0;
$order   = payment_order($orderId, is_admin() ? null : (int) current_user()['user_id']);
if (!$order) {
    http_response_code(404);
    exit('Order not found.');
}

$pdf  = receipt_pdf_string($orderId);
$name = (payment_is_paid($order) ? 'Receipt-' : 'Transaction-') . $order['order_code'] . '.pdf';

header('Content-Type: application/pdf');
header('Content-Length: ' . strlen($pdf));
header('Content-Disposition: ' . (isset($_GET['view']) ? 'inline' : 'attachment') . '; filename="' . $name . '"');
header('Cache-Control: private, no-store');
header('X-Content-Type-Options: nosniff');
echo $pdf;
