<?php
/*
 * Package 7: Downloadable Transaction Report (PDF)
 * Protected by admin session check (NFR-11) & parameterized SQL (NFR-14).
 */
require_once __DIR__ . '/../includes/init.php';
require_admin();
require_once __DIR__ . '/../includes/payment.php';
require_once __DIR__ . '/../includes/simple_pdf.php';

$period = $_GET['period'] ?? 'monthly';
if (!in_array($period, ['daily', 'weekly', 'monthly', 'all'], true)) {
    $period = 'monthly';
}

$statusFilter = $_GET['status'] ?? 'verified_all';
$validStatuses = [
    'verified_all', 'all', 'pending_payment', 'payment_submitted',
    'confirmed', 'in_production', 'ready', 'completed', 'cancelled'
];
if (!in_array($statusFilter, $validStatuses, true)) {
    $statusFilter = 'verified_all';
}

$periodCondition = match ($period) {
    'daily'   => 'DATE(o.created_at) = CURDATE()',
    'weekly'  => 'YEARWEEK(o.created_at, 1) = YEARWEEK(CURDATE(), 1)',
    'monthly' => 'YEAR(o.created_at) = YEAR(CURDATE()) AND MONTH(o.created_at) = MONTH(CURDATE())',
    'all'     => '1 = 1',
};

$periodLabel = match ($period) {
    'daily'   => 'Daily (' . date('d M Y') . ')',
    'weekly'  => 'Weekly (Current Week)',
    'monthly' => 'Monthly (' . date('F Y') . ')',
    'all'     => 'All Time',
};

$conditions = [$periodCondition];
$params     = [];
if ($statusFilter === 'verified_all') {
    $conditions[] = "o.status IN ('confirmed','in_production','ready','completed')";
    $statusTitle  = 'Verified / Paid Orders';
} elseif ($statusFilter !== 'all') {
    $conditions[] = 'o.status = ?';
    $params[]     = $statusFilter;
    $statusTitle  = payment_status_label($statusFilter)[0];
} else {
    $statusTitle  = 'All Statuses';
}

$whereSql = implode(' AND ', $conditions);
$pdo = db();

$stmt = $pdo->prepare(
    "SELECT o.order_code,
            o.delivery_method,
            o.total_amount,
            o.status,
            o.created_at,
            u.full_name,
            u.institution,
            MAX(pay.reference_no) AS reference_no,
            GROUP_CONCAT(CONCAT(pr.name, ' (', ps.size_label, ' x', oi.quantity, ')')
                         ORDER BY oi.item_id SEPARATOR ', ') AS items_summary
     FROM orders o
     JOIN users u ON u.user_id = o.user_id
     JOIN order_item oi ON oi.order_id = o.order_id
     JOIN product pr ON pr.product_id = oi.product_id
     JOIN product_size ps ON ps.size_id = oi.size_id
     LEFT JOIN payment pay ON pay.payment_id = (
         SELECT MAX(p2.payment_id)
         FROM payment p2
         WHERE p2.order_id = o.order_id AND p2.status = 'verified'
     )
     WHERE $whereSql
     GROUP BY o.order_id, o.order_code, o.delivery_method,
              o.total_amount, o.status, o.created_at, u.full_name, u.institution
     ORDER BY o.created_at DESC"
);
$stmt->execute($params);
$rows = $stmt->fetchAll();

$user = current_user();
$meta = sprintf(
    'Period: %s  |  Filter: %s  |  Generated: %s by %s',
    $periodLabel,
    $statusTitle,
    date('d M Y, g:i A'),
    $user['full_name'] ?? 'Admin'
);

$pdf = new RokuninSimplePdf('TRANSACTION SUMMARY REPORT', $periodLabel, $meta);

$tableRows = [];
$grandTotal = 0.0;
foreach ($rows as $r) {
    $amt = (float) $r['total_amount'];
    $grandTotal += $amt;
    $tableRows[] = [
        $r['order_code'],
        $r['full_name'] . ($r['institution'] ? ' (' . $r['institution'] . ')' : ''),
        $r['items_summary'],
        $r['delivery_method'] === 'meetup' ? 'Meet-up' : 'Courier',
        $r['reference_no'] ?: '-',
        payment_status_label($r['status'])[0],
        date('d/m/Y', strtotime($r['created_at'])),
        number_format($amt, 2),
    ];
}

$pdf->addSummaryBox([
    ['label' => 'REPORT TIMEFRAME', 'value' => $periodLabel],
    ['label' => 'STATUS SCOPE', 'value' => $statusTitle],
    ['label' => 'ORDERS INCLUDED', 'value' => (string) count($rows)],
    ['label' => 'TOTAL AMOUNT (RM)', 'value' => 'RM ' . number_format($grandTotal, 2)],
]);

// Total width = 770 pt (fits A4 Landscape 841.89 - 72 margins)
$headers    = ['Order ID', 'Customer', 'Items Ordered', 'Delivery', 'Payment Ref', 'Status', 'Date', 'Total (RM)'];
$widths     = [85, 130, 210, 62, 85, 78, 55, 65];
$alignments = ['L', 'L', 'L', 'L', 'L', 'L', 'L', 'R'];
$totalRow   = ['TOTAL', '', count($rows) . ' order(s)', '', '', '', '', 'RM ' . number_format($grandTotal, 2)];

$pdf->addTable($headers, $widths, $alignments, $tableRows, $totalRow);
$pdf->outputDownload('Rokunin_Transactions_' . $period . '_' . date('Ymd') . '.pdf');