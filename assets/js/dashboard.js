/* =========================================================
   Rokunin Apparel - Package 7 JavaScript
   Live AJAX filtering (Daily/Weekly/Monthly/All) & Chart.js
   ========================================================= */

document.addEventListener('DOMContentLoaded', function () {
    const root = document.getElementById('admin-dashboard');
    if (!root) return;

    const periodButtons  = root.querySelectorAll('.dash-period-btn');
    const statusSelect   = document.getElementById('dash-status-filter');
    const loadingPill    = document.getElementById('dash-loading');
    const errorBox       = document.getElementById('dash-error');
    const txPdfBtn       = document.getElementById('btn-export-tx-pdf');

    let currentPeriod = 'monthly';
    let currentStatus = statusSelect ? statusSelect.value : 'verified_all';

    // Rokunin brand palette for Chart.js
    const NAVY        = '#1F3864';
    const NAVY_SOFT   = 'rgba(31, 56, 100, 0.18)';
    const ORANGE      = '#BF5710';
    const TEAL        = '#1e7a3c';
    const GOLD        = '#d9822b';
    const SLATE       = '#5a6f94';
    const RED         = '#b3261e';

    const STATUS_COLORS = {
        pending_payment:   '#8a3d07',
        payment_submitted: '#d9822b',
        confirmed:         '#1F3864',
        in_production:     '#4f6d9a',
        ready:             '#2b7a78',
        completed:         '#155d2e',
        cancelled:         '#b3261e',
    };

    // Chart instances
    let trendChart      = null;
    let designSizeChart = null;
    let deliveryChart   = null;
    let statusChart     = null;

    function setLoading(isLoading, text) {
        if (!loadingPill) return;
        loadingPill.textContent = text;
        loadingPill.style.opacity = isLoading ? '0.85' : '1';
    }

    function showError(msg) {
        if (!errorBox) return;
        errorBox.textContent = msg;
        errorBox.hidden = !msg;
    }

    function updatePdfLinks() {
        if (!txPdfBtn) return;
        const basePdf = root.dataset.txPdfUrl;
        const params = new URLSearchParams({
            period: currentPeriod,
            status: currentStatus,
        });
        txPdfBtn.href = basePdf + '?' + params.toString();
    }

    function updateKpis(data) {
        const kpis = data.kpis;
        document.getElementById('kpi-period-badge').textContent  = data.period_label;
        document.getElementById('kpi-total-orders').textContent  = String(kpis.total_orders);
        document.getElementById('kpi-jerseys-sold').textContent  = String(kpis.confirmed_jerseys);
        document.getElementById('kpi-gross-revenue').textContent = kpis.formatted_revenue;
        document.getElementById('kpi-pending-verify').textContent = String(kpis.pending_verifications);

        const benchEl = document.getElementById('kpi-benchmark-note');
        if (benchEl) {
            if (data.period === 'monthly') {
                const pct = Math.min(999, Math.round((kpis.gross_revenue / 400) * 100));
                benchEl.textContent = pct + '% of RM400 target';
            } else {
                benchEl.textContent = data.period_label;
            }
        }
    }

    function renderTrendChart(trend) {
        const canvas = document.getElementById('chart-revenue-trend');
        if (!canvas || typeof Chart === 'undefined') return;

        const labels  = trend.labels.length ? trend.labels : ['No verified sales'];
        const revenue = trend.revenue.length ? trend.revenue : [0];
        const orders  = trend.orders.length ? trend.orders : [0];

        if (trendChart) {
            trendChart.data.labels = labels;
            trendChart.data.datasets[0].data = revenue;
            trendChart.data.datasets[1].data = orders;
            trendChart.update();
            return;
        }

        trendChart = new Chart(canvas, {
            type: 'bar',
            data: {
                labels: labels,
                datasets: [
                    {
                        label: 'Gross Revenue (RM)',
                        data: revenue,
                        backgroundColor: NAVY,
                        borderRadius: 5,
                        yAxisID: 'y',
                    },
                    {
                        label: 'Orders',
                        data: orders,
                        type: 'line',
                        borderColor: ORANGE,
                        backgroundColor: ORANGE,
                        tension: 0.25,
                        yAxisID: 'y1',
                    }
                ]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                interaction: { mode: 'index', intersect: false },
                scales: {
                    y: {
                        beginAtZero: true,
                        title: { display: true, text: 'Revenue (RM)' }
                    },
                    y1: {
                        beginAtZero: true,
                        position: 'right',
                        grid: { drawOnChartArea: false },
                        ticks: { precision: 0 },
                        title: { display: true, text: 'Orders' }
                    }
                }
            }
        });
    }

    function renderDesignSizeChart(designSize) {
        const canvas = document.getElementById('chart-design-size');
        if (!canvas || typeof Chart === 'undefined') return;

        const palette = [NAVY, ORANGE, TEAL, GOLD, SLATE];
        const labels = designSize.sizes.length ? designSize.sizes : ['S', 'M', 'L', 'XL', '2XL'];
        const datasets = designSize.datasets.length
            ? designSize.datasets.map((ds, idx) => ({
                label: ds.label,
                data: ds.data,
                backgroundColor: palette[idx % palette.length],
                borderRadius: 4,
            }))
            : [{
                label: 'No confirmed units',
                data: labels.map(() => 0),
                backgroundColor: NAVY_SOFT,
            }];

        if (designSizeChart) {
            designSizeChart.data.labels = labels;
            designSizeChart.data.datasets = datasets;
            designSizeChart.update();
            return;
        }

        designSizeChart = new Chart(canvas, {
            type: 'bar',
            data: { labels: labels, datasets: datasets },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                scales: {
                    y: {
                        beginAtZero: true,
                        ticks: { precision: 0 },
                        title: { display: true, text: 'Jerseys Sold' }
                    }
                }
            }
        });
    }

    function renderDeliveryChart(delivery) {
        const canvas = document.getElementById('chart-delivery-split');
        if (!canvas || typeof Chart === 'undefined') return;

        if (deliveryChart) {
            deliveryChart.data.labels = delivery.labels;
            deliveryChart.data.datasets[0].data = delivery.counts;
            deliveryChart.update();
            return;
        }

        deliveryChart = new Chart(canvas, {
            type: 'doughnut',
            data: {
                labels: delivery.labels,
                datasets: [{
                    data: delivery.counts,
                    backgroundColor: [NAVY, ORANGE],
                    borderWidth: 2,
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: { position: 'bottom' }
                }
            }
        });
    }

    function renderStatusChart(statusData) {
        const canvas = document.getElementById('chart-order-status');
        if (!canvas || typeof Chart === 'undefined') return;

        const labels = statusData.labels.length ? statusData.labels : ['No Orders'];
        const counts = statusData.counts.length ? statusData.counts : [0];
        const colors = statusData.keys.length
            ? statusData.keys.map(k => STATUS_COLORS[k] || SLATE)
            : ['#d9dce3'];

        if (statusChart) {
            statusChart.data.labels = labels;
            statusChart.data.datasets[0].data = counts;
            statusChart.data.datasets[0].backgroundColor = colors;
            statusChart.update();
            return;
        }

        statusChart = new Chart(canvas, {
            type: 'doughnut',
            data: {
                labels: labels,
                datasets: [{
                    data: counts,
                    backgroundColor: colors,
                    borderWidth: 2,
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: { position: 'bottom' }
                }
            }
        });
    }

    function renderTransactionTable(txData, periodLabel) {
        const tbody   = document.getElementById('tx-report-body');
        const totalEl = document.getElementById('tx-report-total');
        const sumEl   = document.getElementById('tx-table-summary');
        if (!tbody) return;

        if (sumEl) {
            sumEl.textContent = periodLabel + ' · ' + txData.count + ' matching order' + (txData.count === 1 ? '' : 's');
        }
        if (totalEl) {
            totalEl.textContent = txData.formatted_total;
        }

        if (!txData.rows.length) {
            tbody.innerHTML = '<tr><td colspan="8">No transactions match the selected timeframe and status.</td></tr>';
            return;
        }

        tbody.innerHTML = txData.rows.map(row => {
            return (
                '<tr>' +
                    '<td><a href="' + escapeHtml(row.view_url) + '"><strong>' + escapeHtml(row.order_code) + '</strong></a></td>' +
                    '<td>' + escapeHtml(row.customer_name) + '<br><small class="muted">' + escapeHtml(row.institution) + '</small></td>' +
                    '<td>' + escapeHtml(row.items_summary) + '</td>' +
                    '<td>' + escapeHtml(row.delivery_label) + '</td>' +
                    '<td><code>' + escapeHtml(row.reference_no) + '</code></td>' +
                    '<td><span class="status-badge badge-' + escapeHtml(row.status_tone) + '">' + escapeHtml(row.status_label) + '</span></td>' +
                    '<td>' + escapeHtml(row.created_at) + '</td>' +
                    '<td class="num"><strong>' + escapeHtml(row.formatted_total) + '</strong></td>' +
                '</tr>'
            );
        }).join('');
    }

    function renderProductionTable(prodData) {
        const tbody   = document.getElementById('prod-summary-body');
        const totalEl = document.getElementById('prod-summary-total');
        if (!tbody) return;

        if (totalEl) {
            totalEl.textContent = String(prodData.total_units);
        }

        if (!prodData.rows.length) {
            tbody.innerHTML = '<tr><td colspan="4">No confirmed or in-production jerseys currently queued.</td></tr>';
            return;
        }

        tbody.innerHTML = prodData.rows.map(row => {
            return (
                '<tr>' +
                    '<td><strong>' + escapeHtml(row.design_name) + '</strong></td>' +
                    '<td>' + escapeHtml(row.size_label) + '</td>' +
                    '<td>' + escapeHtml(row.dimensions) + '</td>' +
                    '<td class="num"><strong>' + escapeHtml(String(row.total_jerseys)) + '</strong></td>' +
                '</tr>'
            );
        }).join('');
    }

    async function loadDashboard() {
        setLoading(true, 'Refreshing live data…');
        showError('');
        updatePdfLinks();

        const params = new URLSearchParams({
            period: currentPeriod,
            status: currentStatus,
        });

        try {
            const data = await apiRequest(root.dataset.apiUrl + '?' + params.toString());
            if (!data || !data.ok) {
                throw new Error((data && data.error) || 'Could not load dashboard metrics.');
            }

            updateKpis(data);
            renderTrendChart(data.charts.trend);
            renderDesignSizeChart(data.charts.design_size);
            renderDeliveryChart(data.charts.delivery);
            renderStatusChart(data.charts.status);
            renderTransactionTable(data.transactions, data.period_label);
            renderProductionTable(data.production);

            const nowStr = new Date().toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' });
            setLoading(false, 'Updated ' + nowStr);
        } catch (err) {
            showError(err.message || 'Unable to fetch analytics data.');
            setLoading(false, 'Update failed');
        }
    }

    periodButtons.forEach(btn => {
        btn.addEventListener('click', function () {
            currentPeriod = btn.dataset.period || 'monthly';
            periodButtons.forEach(b => {
                const active = b === btn;
                b.classList.toggle('is-active', active);
                b.setAttribute('aria-pressed', String(active));
            });
            loadDashboard();
        });
    });

    if (statusSelect) {
        statusSelect.addEventListener('change', function () {
            currentStatus = statusSelect.value;
            loadDashboard();
        });
    }

    // Initial load
    loadDashboard();
});