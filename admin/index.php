<?php
require_once __DIR__ . '/../includes/init.php';
require_admin();
require_once __DIR__ . '/../includes/payment.php';

$pdo = db();

// Existing overview counts from starter admin/index.php
$stats = [
    'products' => (int) $pdo->query('SELECT COUNT(*) FROM product WHERE is_active = 1')->fetchColumn(),
    'orders'   => (int) $pdo->query('SELECT COUNT(*) FROM orders')->fetchColumn(),
    'pending'  => (int) $pdo->query("SELECT COUNT(*) FROM orders WHERE status = 'payment_submitted'")->fetchColumn(),
    'users'    => (int) $pdo->query("SELECT COUNT(*) FROM users WHERE role = 'customer'")->fetchColumn(),
];

// Existing recent orders quick-access list
$recentOrders = $pdo->query(
    'SELECT o.order_id, o.order_code, o.total_amount, o.status, o.created_at, u.full_name
       FROM orders o
       JOIN users u ON u.user_id = o.user_id
      ORDER BY o.order_id DESC
      LIMIT 8'
)->fetchAll();

$validStatuses = [
    'verified_all'      => 'All Verified / Paid',
    'all'               => 'All Order Statuses',
    'pending_payment'   => 'Pending Payment',
    'payment_submitted' => 'Payment Submitted',
    'confirmed'         => 'Confirmed',
    'in_production'     => 'In Production',
    'ready'             => 'Ready for Collection / Shipped',
    'completed'         => 'Completed',
    'cancelled'         => 'Cancelled',
];

$pageTitle   = 'Dashboard';
$pageScripts = ['assets/js/dashboard.js'];
require __DIR__ . '/includes/header.php';
?>

<link rel="stylesheet" href="https://www.w3schools.com/w3css/4/w3.css">
<link rel="stylesheet" href="<?= url('assets/css/dashboard.css') ?>">

<section class="dash-shell" id="admin-dashboard"
         data-api-url="api/dashboard_data.php"
         data-tx-pdf-url="<?= url('admin/export_transactions_pdf.php') ?>"
         data-prod-pdf-url="<?= url('admin/export_production_pdf.php') ?>">

    <!-- Page Header & PDF Export Actions -->
    <div class="admin-page-header">
        <div>
            <h1>Dashboard</h1>
            <p class="dash-subtitle">Welcome back, <strong><?= e(current_user()['full_name']) ?></strong>.</p>
        </div>
        <div class="dash-export-group no-print">
            <a id="btn-export-tx-pdf"
               class="btn btn-primary"
               href="<?= url('admin/export_transactions_pdf.php?period=monthly&status=verified_all') ?>">
                Download Transaction Report (PDF)
            </a>
            <a id="btn-export-prod-pdf"
               class="btn btn-secondary"
               href="<?= url('admin/export_production_pdf.php') ?>">
                Export Batch Production Sheet (PDF)
            </a>
        </div>
    </div>

    <!-- Existing Quick-Navigation Store Overview Cards -->
    <div class="admin-cards no-print">
        <a class="admin-card" href="<?= url('admin/products/index.php') ?>">
            <span class="admin-card-num"><?= $stats['products'] ?></span>
            <span>Active products</span>
        </a>
        <a class="admin-card" href="<?= url('admin/orders/index.php') ?>">
            <span class="admin-card-num"><?= $stats['orders'] ?></span>
            <span>All-time orders</span>
        </a>
        <a class="admin-card" href="<?= url('admin/payments/index.php') ?>">
            <span class="admin-card-num"><?= $stats['pending'] ?></span>
            <span>Payments awaiting verification</span>
        </a>
        <a class="admin-card" href="<?= url('admin/users/index.php') ?>">
            <span class="admin-card-num"><?= $stats['users'] ?></span>
            <span>Customer accounts</span>
        </a>
    </div>

    <!-- Live Analytics Filter Bar (Updates KPIs, Charts & Tables via fetch() without reload) -->
    <div class="admin-filter dash-filter-bar no-print" role="region" aria-label="Analytics timeframe and status filters">
        <div class="dash-period-group" role="group" aria-label="Time period filter">
            <span class="dash-filter-label">Analytics Period:</span>
            <button type="button" class="btn dash-period-btn" data-period="daily">Daily (Today)</button>
            <button type="button" class="btn dash-period-btn" data-period="weekly">Weekly</button>
            <button type="button" class="btn dash-period-btn is-active" data-period="monthly" aria-pressed="true">Monthly</button>
            <button type="button" class="btn dash-period-btn" data-period="all">All Time</button>
        </div>

        <label class="dash-status-select">
            Report Status Filter
            <select id="dash-status-filter">
                <?php foreach ($validStatuses as $val => $label): ?>
                    <option value="<?= e($val) ?>"><?= e($label) ?></option>
                <?php endforeach; ?>
            </select>
        </label>

        <span id="dash-loading" class="dash-status-pill" aria-live="polite">Loading live metrics…</span>
    </div>

    <div id="dash-error" class="alert alert-error" hidden></div>

    <!-- W3.CSS Analytics Adapted Period KPI Cards -->
    <div class="w3-row-padding dash-kpi-row">
        <div class="w3-quarter dash-kpi-col">
            <div class="w3-card w3-white w3-padding-16 dash-kpi-card dash-kpi-navy">
                <div class="dash-kpi-top">
                    <span class="dash-kpi-tag">PERIOD ORDERS</span>
                    <span id="kpi-period-badge" class="dash-kpi-period">This Month</span>
                </div>
                <div id="kpi-total-orders" class="dash-kpi-value">0</div>
                <div class="dash-kpi-label">Active Orders Placed</div>
            </div>
        </div>

        <div class="w3-quarter dash-kpi-col">
            <div class="w3-card w3-white w3-padding-16 dash-kpi-card dash-kpi-orange">
                <div class="dash-kpi-top">
                    <span class="dash-kpi-tag">JERSEYS SOLD</span>
                    <span class="dash-kpi-period">Verified</span>
                </div>
                <div id="kpi-jerseys-sold" class="dash-kpi-value">0</div>
                <div class="dash-kpi-label">Confirmed Units</div>
            </div>
        </div>

        <div class="w3-quarter dash-kpi-col">
            <div class="w3-card w3-white w3-padding-16 dash-kpi-card dash-kpi-green">
                <div class="dash-kpi-top">
                    <span class="dash-kpi-tag">GROSS REVENUE</span>
                    <span id="kpi-benchmark-note" class="dash-kpi-period">Target: RM400–470</span>
                </div>
                <div id="kpi-gross-revenue" class="dash-kpi-value">RM0.00</div>
                <div class="dash-kpi-label">Verified Sales Total</div>
            </div>
        </div>

        <div class="w3-quarter dash-kpi-col">
            <a class="w3-card w3-white w3-padding-16 dash-kpi-card dash-kpi-alert"
               href="<?= url('admin/payments/index.php') ?>"
               title="Review uploaded payment proofs">
                <div class="dash-kpi-top">
                    <span class="dash-kpi-tag">ACTION NEEDED</span>
                    <span class="dash-kpi-period">Verify &rarr;</span>
                </div>
                <div id="kpi-pending-verify" class="dash-kpi-value"><?= $stats['pending'] ?></div>
                <div class="dash-kpi-label">Awaiting Verification</div>
            </a>
        </div>
    </div>

    <!-- Row 1 Charts: Sales Trend & Fulfilment Split -->
    <div class="w3-row-padding dash-chart-row">
        <div class="w3-twothird dash-chart-col">
            <div class="w3-card w3-white dash-panel">
                <div class="dash-panel-head">
                    <h2>Revenue &amp; Order Trend</h2>
                    <span class="muted">Verified orders over selected timeframe</span>
                </div>
                <div class="dash-canvas-wrap">
                    <canvas id="chart-revenue-trend" aria-label="Revenue and order trend chart" role="img"></canvas>
                </div>
            </div>
        </div>

        <div class="w3-third dash-chart-col">
            <div class="w3-card w3-white dash-panel">
                <div class="dash-panel-head">
                    <h2>Fulfilment Method</h2>
                    <span class="muted">Campus meet-up vs. Courier</span>
                </div>
                <div class="dash-canvas-wrap dash-canvas-sm">
                    <canvas id="chart-delivery-split" aria-label="Delivery method breakdown chart" role="img"></canvas>
                </div>
            </div>
        </div>
    </div>

    <!-- Row 2 Charts: Jerseys by Design & Size & Order Status Breakdown -->
    <div class="w3-row-padding dash-chart-row">
        <div class="w3-twothird dash-chart-col">
            <div class="w3-card w3-white dash-panel">
                <div class="dash-panel-head">
                    <h2>Jerseys Sold by Design &amp; Size</h2>
                    <span class="muted">Confirmed unit demand per size</span>
                </div>
                <div class="dash-canvas-wrap">
                    <canvas id="chart-design-size" aria-label="Jerseys sold by design and size chart" role="img"></canvas>
                </div>
            </div>
        </div>

        <div class="w3-third dash-chart-col">
            <div class="w3-card w3-white dash-panel">
                <div class="dash-panel-head">
                    <h2>Order Status Breakdown</h2>
                    <span class="muted">Pipeline distribution</span>
                </div>
                <div class="dash-canvas-wrap dash-canvas-sm">
                    <canvas id="chart-order-status" aria-label="Order status distribution chart" role="img"></canvas>
                </div>
            </div>
        </div>
    </div>

    <!-- On-Screen Report 1: Transaction Summary -->
    <div class="w3-card w3-white dash-panel dash-table-panel">
        <div class="dash-panel-head">
            <div>
                <h2>Transaction Summary Report</h2>
                <p id="tx-table-summary" class="muted">Showing matching orders</p>
            </div>
            <button type="button" class="btn btn-secondary btn-sm no-print" onclick="window.print()">Print View</button>
        </div>

        <div class="table-wrap">
            <table class="data-table" id="tx-report-table">
                <thead>
                    <tr>
                        <th>Order ID</th>
                        <th>Customer</th>
                        <th>Items Ordered</th>
                        <th>Delivery</th>
                        <th>Payment Ref</th>
                        <th>Status</th>
                        <th>Date</th>
                        <th class="num">Total</th>
                    </tr>
                </thead>
                <tbody id="tx-report-body">
                    <tr><td colspan="8">Loading transactions…</td></tr>
                </tbody>
                <tfoot>
                    <tr class="receipt-total">
                        <td colspan="7">Filtered Report Total</td>
                        <td class="num" id="tx-report-total">RM0.00</td>
                    </tr>
                </tfoot>
            </table>
        </div>
    </div>

    <!-- On-Screen Report 2: Batch Production Summary (FR-30) -->
    <div class="w3-card w3-white dash-panel dash-table-panel">
        <div class="dash-panel-head">
            <div>
                <h2>Batch Production Summary (Confirmed &amp; In-Production Queue)</h2>
                <p class="muted">Aggregated jersey counts by design and size for manufacturer batch submission (FR-30)</p>
            </div>
            <a class="btn btn-primary btn-sm no-print" href="<?= url('admin/export_production_pdf.php') ?>">
                Download Production PDF
            </a>
        </div>

        <div class="table-wrap">
            <table class="data-table" id="prod-summary-table">
                <thead>
                    <tr>
                        <th>Jersey Design</th>
                        <th>Size</th>
                        <th>Chest / Length (cm)</th>
                        <th class="num">Total Units to Produce</th>
                    </tr>
                </thead>
                <tbody id="prod-summary-body">
                    <tr><td colspan="4">Loading production queue…</td></tr>
                </tbody>
                <tfoot>
                    <tr class="receipt-total">
                        <td colspan="3">Total Jerseys in Batch Queue</td>
                        <td class="num" id="prod-summary-total">0</td>
                    </tr>
                </tfoot>
            </table>
        </div>
    </div>

    <!-- Preserved Recent Orders Quick-Action Table -->
    <div class="w3-card w3-white dash-panel dash-table-panel no-print">
        <div class="dash-panel-head">
            <div>
                <h2>Recent Orders</h2>
                <p class="muted">Latest 8 orders placed across the store</p>
            </div>
            <a class="btn btn-secondary btn-sm" href="<?= url('admin/orders/index.php') ?>">View All Orders</a>
        </div>

        <?php if (!$recentOrders): ?>
            <p>No orders yet.</p>
        <?php else: ?>
            <div class="table-wrap">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>Order</th><th>Customer</th><th class="num">Total</th>
                            <th>Status</th><th>Placed</th><th></th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($recentOrders as $o): ?>
                        <tr>
                            <td><?= e($o['order_code']) ?></td>
                            <td><?= e($o['full_name']) ?></td>
                            <td class="num"><?= format_rm($o['total_amount']) ?></td>
                            <td><?= payment_badge($o['status']) ?></td>
                            <td><?= e(date('d M Y, g:i a', strtotime($o['created_at']))) ?></td>
                            <td>
                                <a class="btn btn-secondary btn-sm"
                                   href="<?= url('admin/orders/view.php?id=' . (int) $o['order_id']) ?>">
                                    Open
                                </a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</section>

<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.7/dist/chart.umd.min.js"></script>
<?php require __DIR__ . '/includes/footer.php'; ?>