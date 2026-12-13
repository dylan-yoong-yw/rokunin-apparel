<?php
/*
 * Package 7: JSON Analytics Endpoint for Admin Dashboard
 * Provides KPI metrics, Chart.js datasets, Transaction Report rows,
 * and Batch Production Summary without page reload (LU4, FR-30, FR-32).
 */
require_once __DIR__ . '/../includes/init.php';
require_once __DIR__ . '/../includes/payment.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'error' => 'Method not allowed.']);
    exit;
}

// Server-side Role-Based Access Control (NFR-11)
$user = current_user();
if (!$user || ($user['role'] ?? '') !== 'admin') {
    http_response_code(403);
    echo json_encode(['ok' => false, 'error' => 'Administrator access required.']);
    exit;
}

$period = $_GET['period'] ?? 'monthly';
$validPeriods = ['daily', 'weekly', 'monthly', 'all'];
if (!in_array($period, $validPeriods, true)) {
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
    'daily'   => 'Today (' . date('d M Y') . ')',
    'weekly'  => 'This Week',
    'monthly' => date('F Y'),
    'all'     => 'All Time',
};

$pdo = db();

try {
    // 1. KPI Summary Cards (FR-32)
    $kpiStmt = $pdo->query(
        "SELECT
            COUNT(CASE WHEN o.status != 'cancelled' THEN 1 END) AS total_orders,
            COALESCE(SUM(CASE WHEN o.status IN ('confirmed','in_production','ready','completed') THEN o.total_amount ELSE 0 END), 0) AS gross_revenue
         FROM orders o
         WHERE $periodCondition"
    );
    $kpiRow = $kpiStmt->fetch();

    $jerseysStmt = $pdo->query(
        "SELECT COALESCE(SUM(oi.quantity), 0) AS confirmed_jerseys
         FROM order_item oi
         JOIN orders o ON o.order_id = oi.order_id
         WHERE o.status IN ('confirmed','in_production','ready','completed')
           AND $periodCondition"
    );
    $confirmedJerseys = (int) $jerseysStmt->fetchColumn();

    // Global count of payments waiting for admin verification
    $pendingVerify = (int) $pdo->query(
        "SELECT COUNT(*) FROM orders WHERE status = 'payment_submitted'"
    )->fetchColumn();

    // 2. Chart 1: Revenue & Order Trend
    if ($period === 'daily') {
        $bucketExpr = "DATE_FORMAT(o.created_at, '%H:00')";
    } elseif ($period === 'all') {
        $bucketExpr = "DATE_FORMAT(o.created_at, '%Y-%m')";
    } else {
        $bucketExpr = "DATE(o.created_at)";
    }

    $trendRows = $pdo->query(
        "SELECT $bucketExpr AS bucket,
                COUNT(o.order_id) AS order_count,
                COALESCE(SUM(o.total_amount), 0) AS revenue
         FROM orders o
         WHERE o.status IN ('confirmed','in_production','ready','completed')
           AND $periodCondition
         GROUP BY $bucketExpr
         ORDER BY bucket ASC"
    )->fetchAll();

    $trendLabels  = [];
    $trendRevenue = [];
    $trendOrders  = [];
    foreach ($trendRows as $r) {
        $label = $r['bucket'];
        if ($period === 'weekly' || $period === 'monthly') {
            $label = date('d M', strtotime($r['bucket']));
        }
        $trendLabels[]  = $label;
        $trendRevenue[] = round((float) $r['revenue'], 2);
        $trendOrders[]  = (int) $r['order_count'];
    }

    // 3. Chart 2: Jerseys Sold by Design & Size
    $designSizeRows = $pdo->query(
        "SELECT p.product_id,
                p.name AS design_name,
                ps.size_id,
                ps.size_label,
                COALESCE(SUM(oi.quantity), 0) AS total_qty
         FROM order_item oi
         JOIN orders o ON o.order_id = oi.order_id
         JOIN product p ON p.product_id = oi.product_id
         JOIN product_size ps ON ps.size_id = oi.size_id
         WHERE o.status IN ('confirmed','in_production','ready','completed')
           AND $periodCondition
         GROUP BY p.product_id, p.name, ps.size_id, ps.size_label
         ORDER BY p.product_id ASC, ps.size_id ASC"
    )->fetchAll();

    $sizeOrder = ['XS', 'S', 'M', 'L', 'XL', '2XL', '3XL'];
    $sizesPresent = [];
    $designsMap   = [];
    foreach ($designSizeRows as $r) {
        $dName = $r['design_name'];
        $sLbl  = $r['size_label'];
        $sizesPresent[$sLbl] = true;
        $designsMap[$dName][$sLbl] = (int) $r['total_qty'];
    }

    $orderedSizes = [];
    foreach ($sizeOrder as $s) {
        if (isset($sizesPresent[$s])) {
            $orderedSizes[] = $s;
            unset($sizesPresent[$s]);
        }
    }
    foreach (array_keys($sizesPresent) as $extraSize) {
        $orderedSizes[] = $extraSize;
    }

    $designDatasets = [];
    foreach ($designsMap as $designName => $qtyBySize) {
        $series = [];
        foreach ($orderedSizes as $s) {
            $series[] = $qtyBySize[$s] ?? 0;
        }
        $designDatasets[] = [
            'label' => $designName,
            'data'  => $series,
        ];
    }

    // 4. Chart 3: Fulfilment Method Split
    $deliveryRows = $pdo->query(
        "SELECT o.delivery_method, COUNT(*) AS total
         FROM orders o
         WHERE o.status != 'cancelled'
           AND $periodCondition
         GROUP BY o.delivery_method"
    )->fetchAll();

    $meetupCount  = 0;
    $courierCount = 0;
    foreach ($deliveryRows as $r) {
        if ($r['delivery_method'] === 'meetup') {
            $meetupCount = (int) $r['total'];
        } elseif ($r['delivery_method'] === 'courier') {
            $courierCount = (int) $r['total'];
        }
    }

    // 5. Chart 4: Order Status Distribution
    $statusRows = $pdo->query(
        "SELECT o.status, COUNT(*) AS total
         FROM orders o
         WHERE $periodCondition
         GROUP BY o.status"
    )->fetchAll();

    $statusLabels = [];
    $statusCounts = [];
    $statusKeys   = [];
    foreach ($statusRows as $r) {
        $statusKeys[]   = $r['status'];
        $statusLabels[] = payment_status_label($r['status'])[0];
        $statusCounts[] = (int) $r['total'];
    }

    // 6. Transaction Report Rows (filtered by period + status dropdown)
    $txConditions = [$periodCondition];
    $txParams     = [];
    if ($statusFilter === 'verified_all') {
        $txConditions[] = "o.status IN ('confirmed','in_production','ready','completed')";
    } elseif ($statusFilter !== 'all') {
        $txConditions[] = 'o.status = ?';
        $txParams[]     = $statusFilter;
    }
    $txWhereSql = implode(' AND ', $txConditions);

    $txStmt = $pdo->prepare(
        "SELECT o.order_id,
                o.order_code,
                o.delivery_method,
                o.delivery_fee,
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
         WHERE $txWhereSql
         GROUP BY o.order_id, o.order_code, o.delivery_method, o.delivery_fee,
                  o.total_amount, o.status, o.created_at, u.full_name, u.institution
         ORDER BY o.created_at DESC
         LIMIT 250"
    );
    $txStmt->execute($txParams);
    $txRows = $txStmt->fetchAll();

    $transactions = [];
    $txTotalSum   = 0.0;
    foreach ($txRows as $r) {
        $amt = (float) $r['total_amount'];
        $txTotalSum += $amt;
        [$sLabel, $sTone] = payment_status_label($r['status']);
        $transactions[] = [
            'order_id'        => (int) $r['order_id'],
            'order_code'      => $r['order_code'],
            'customer_name'   => $r['full_name'],
            'institution'     => $r['institution'] ?: '—',
            'items_summary'   => $r['items_summary'],
            'delivery_label'  => $r['delivery_method'] === 'meetup' ? 'Campus Meet-up' : 'Courier',
            'reference_no'    => $r['reference_no'] ?: '—',
            'status'          => $r['status'],
            'status_label'    => $sLabel,
            'status_tone'     => $sTone,
            'created_at'      => date('d M Y, g:i a', strtotime($r['created_at'])),
            'total_amount'    => $amt,
            'formatted_total' => format_rm($amt),
            'view_url'        => url('admin/orders/view.php?id=' . (int) $r['order_id']),
        ];
    }

    // 7. Batch Production Summary Queue (FR-30: confirmed & in_production orders)
    $prodRows = $pdo->query(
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

    $productionQueue = [];
    $productionTotal = 0;
    foreach ($prodRows as $r) {
        $qty = (int) $r['total_jerseys'];
        $productionTotal += $qty;
        $dims = ($r['chest_cm'] && $r['length_cm'])
            ? number_format((float) $r['chest_cm'], 1) . ' x ' . number_format((float) $r['length_cm'], 1) . ' cm'
            : 'Standard';
        $productionQueue[] = [
            'design_name'   => $r['design_name'],
            'size_label'    => $r['size_label'],
            'dimensions'    => $dims,
            'total_jerseys' => $qty,
        ];
    }

    $grossRev = round((float) $kpiRow['gross_revenue'], 2);

    echo json_encode([
        'ok'           => true,
        'period'       => $period,
        'period_label' => $periodLabel,
        'kpis'         => [
            'total_orders'          => (int) $kpiRow['total_orders'],
            'confirmed_jerseys'     => $confirmedJerseys,
            'gross_revenue'         => $grossRev,
            'formatted_revenue'     => format_rm($grossRev),
            'pending_verifications' => $pendingVerify,
        ],
        'charts' => [
            'trend' => [
                'labels'  => $trendLabels,
                'revenue' => $trendRevenue,
                'orders'  => $trendOrders,
            ],
            'design_size' => [
                'sizes'    => $orderedSizes,
                'datasets' => $designDatasets,
            ],
            'delivery' => [
                'labels' => ['UNIMAS Campus Meet-up', 'Local Courier'],
                'counts' => [$meetupCount, $courierCount],
            ],
            'status' => [
                'keys'   => $statusKeys,
                'labels' => $statusLabels,
                'counts' => $statusCounts,
            ],
        ],
        'transactions' => [
            'rows'            => $transactions,
            'count'           => count($transactions),
            'total_amount'    => round($txTotalSum, 2),
            'formatted_total' => format_rm($txTotalSum),
        ],
        'production' => [
            'rows'        => $productionQueue,
            'total_units' => $productionTotal,
        ],
    ], JSON_THROW_ON_ERROR);
} catch (Throwable $ex) {
    error_log($ex->getMessage());
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => 'Failed to load dashboard analytics.']);
}