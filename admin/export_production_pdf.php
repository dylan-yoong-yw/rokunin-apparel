<?php
/*
 * Package 7: Downloadable Batch Production Summary (PDF)
 * Aggregates confirmed & in-production jerseys by design and size (FR-30).
 */
require_once __DIR__ . '/../includes/init.php';
require_admin();
require_once __DIR__ . '/../includes/simple_pdf.php';

$pdo = db();

$rows = $pdo->query(
    "SELECT pr.name AS design_name,
            ps.size_label,
            ps.chest_cm,
            ps.length_cm,
            COALESCE(SUM(oi.quantity), 0) AS total_jerseys
     FROM order_item oi
     JOIN orders o ON o.order_id = oi.order_id
     JOIN product pr ON pr.product_id = oi.product_id
     JOIN product_size ps ON ps.size_id = oi.size_id
     WHERE o.status IN ('confirmed', 'in_production')
     GROUP BY pr.product_id, pr.name, ps.size_id, ps.size_label, ps.chest_cm, ps.length_cm
     ORDER BY pr.name ASC, ps.size_id ASC"
)->fetchAll();

$orderCount = (int) $pdo->query(
    "SELECT COUNT(*) FROM orders WHERE status IN ('confirmed', 'in_production')"
)->fetchColumn();

$user = current_user();
$meta = sprintf(
    'Scope: Confirmed & In-Production Orders (%d orders)  |  Generated: %s by %s',
    $orderCount,
    date('d M Y, g:i A'),
    $user['full_name'] ?? 'Admin'
);

$pdf = new RokuninSimplePdf('BATCH PRODUCTION SUMMARY', 'Manufacturer Cutting & Sublimation Sheet', $meta);

$tableRows = [];
$totalUnits = 0;
foreach ($rows as $r) {
    $qty = (int) $r['total_jerseys'];
    $totalUnits += $qty;
    $dims = ($r['chest_cm'] && $r['length_cm'])
        ? number_format((float) $r['chest_cm'], 1) . ' cm x ' . number_format((float) $r['length_cm'], 1) . ' cm'
        : 'Standard Spec';
    $tableRows[] = [
        $r['design_name'],
        $r['size_label'],
        $dims,
        (string) $qty,
    ];
}

$pdf->addSummaryBox([
    ['label' => 'BATCH QUEUE ORDERS', 'value' => (string) $orderCount],
    ['label' => 'DESIGN / SIZE LINES', 'value' => (string) count($rows)],
    ['label' => 'TOTAL JERSEYS TO PRODUCE', 'value' => $totalUnits . ' pcs'],
]);

// Total width = 770 pt
$headers    = ['Jersey Design', 'Size', 'Garment Spec (Chest x Length)', 'Quantity (pcs)'];
$widths     = [310, 110, 220, 130];
$alignments = ['L', 'L', 'L', 'R'];
$totalRow   = ['TOTAL BATCH QUANTITY', '', '', $totalUnits . ' pcs'];

$pdf->addTable($headers, $widths, $alignments, $tableRows, $totalRow);
$pdf->outputDownload('Rokunin_Batch_Production_' . date('Ymd') . '.pdf');