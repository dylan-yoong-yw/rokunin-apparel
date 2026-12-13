<?php
/*
 * Size Guide page (SRS FR-11, FR-13)
 * Shows the jersey size chart, how to measure, and a size finder
 * that recommends a size from a chest measurement without reloading the page.
 */
require_once __DIR__ . '/../includes/init.php';

// Reference measurements (cm), used only when the database has no real
// measurements yet. Replace them by filling chest_cm / length_cm in product_size.
$referenceMeasurements = [
    'S'   => ['chest' => 96.5,  'length' => 68.5],
    'M'   => ['chest' => 101.5, 'length' => 71.0],
    'L'   => ['chest' => 106.5, 'length' => 73.5],
    'XL'  => ['chest' => 112.0, 'length' => 76.0],
    '2XL' => ['chest' => 117.0, 'length' => 78.5],
    '3XL' => ['chest' => 122.0, 'length' => 81.0],
    '4XL' => ['chest' => 127.0, 'length' => 83.5],
    '5XL' => ['chest' => 132.0, 'length' => 86.0],
];
$sizeOrder = array_keys($referenceMeasurements);

// All jerseys share the same sizes, so read one row per size label.
// MAX() picks a real measurement if any product has one filled in.
$rows = db()->query(
    'SELECT size_label,
            MAX(surcharge) AS surcharge,
            MAX(chest_cm)  AS chest_cm,
            MAX(length_cm) AS length_cm
       FROM product_size ps
       JOIN product p ON p.product_id = ps.product_id
      WHERE p.is_active = 1
      GROUP BY size_label'
)->fetchAll();

$sizes = [];
$usesReference = false;
foreach ($rows as $row) {
    $label = strtoupper(trim((string) $row['size_label']));
    $reference = $referenceMeasurements[$label] ?? null;

    $chest  = $row['chest_cm']  !== null ? (float) $row['chest_cm']  : ($reference['chest']  ?? null);
    $length = $row['length_cm'] !== null ? (float) $row['length_cm'] : ($reference['length'] ?? null);
    if ($row['chest_cm'] === null && $reference !== null) {
        $usesReference = true;
    }

    $sizes[] = [
        'label'     => $label,
        'surcharge' => (float) $row['surcharge'],
        'chest'     => $chest,
        'length'    => $length,
    ];
}

// Show sizes in the normal order: S, M, L ... 5XL
usort($sizes, function ($a, $b) use ($sizeOrder) {
    $posA = array_search($a['label'], $sizeOrder, true);
    $posB = array_search($b['label'], $sizeOrder, true);
    return ($posA === false ? 99 : $posA) <=> ($posB === false ? 99 : $posB);
});

$pageTitle   = 'Size Guide';
$pageStyles  = ['assets/css/catalogue.css', 'assets/css/pages.css'];
$pageScripts = ['assets/js/pages.js'];
require __DIR__ . '/../includes/header.php';
?>

<section class="container section info-page">
    <h1>Size Guide</h1>
    <p class="page-intro">All Rokunin jerseys (Roundneck, Polo, short and long sleeve) use the same unisex sizes.
        Measure a jersey that fits you well and compare it with the chart below.</p>

    <div class="info-grid">
        <!-- Size chart -->
        <div class="info-card">
            <h2>Size chart</h2>
            <?php if (empty($sizes)): ?>
                <p>Size information is not available yet.</p>
            <?php else: ?>
                <div class="table-wrap">
                    <table class="size-chart-table">
                        <thead>
                            <tr>
                                <th>Size</th>
                                <th>Chest (cm)</th>
                                <th>Length (cm)</th>
                                <th>Extra charge</th>
                            </tr>
                        </thead>
                        <tbody>
                        <?php foreach ($sizes as $size): ?>
                            <tr data-size-row="<?= e($size['label']) ?>">
                                <td><strong><?= e($size['label']) ?></strong></td>
                                <td><?= $size['chest'] !== null ? e(number_format($size['chest'], 1)) : '–' ?></td>
                                <td><?= $size['length'] !== null ? e(number_format($size['length'], 1)) : '–' ?></td>
                                <td><?= $size['surcharge'] > 0 ? '+' . e(format_rm($size['surcharge'])) : 'None' ?></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <?php if ($usesReference): ?>
                    <p class="muted small-note">Measurements are standard reference values and may vary by about ±2 cm.</p>
                <?php endif; ?>
            <?php endif; ?>
        </div>

        <!-- Size finder (FR-13) -->
        <div class="info-card">
            <h2>Find my size</h2>
            <p>Enter your chest measurement and we'll suggest a size.</p>

            <!-- Sizes for the JavaScript size finder -->
            <script type="application/json" id="size-data"><?= json_encode(array_map(
                fn($s) => ['label' => $s['label'], 'chest' => $s['chest']],
                $sizes
            ), JSON_HEX_TAG | JSON_HEX_AMP) ?></script>

            <form id="size-finder" class="form" novalidate>
                <div class="form-group">
                    <label for="chest-cm">Chest (cm)</label>
                    <input type="number" id="chest-cm" min="70" max="160" step="0.5" placeholder="e.g. 104" inputmode="decimal">
                    <p class="field-error" id="chest-error" hidden></p>
                </div>
                <button type="submit" class="btn btn-primary">Recommend a size</button>
            </form>
            <p class="size-result" id="size-result" aria-live="polite"></p>
        </div>
    </div>

    <!-- How to measure -->
    <div class="info-card">
        <h2>How to measure</h2>
        <ol class="measure-steps">
            <li><strong>Chest:</strong> lay a jersey that fits you flat, measure straight across from armpit to armpit, then multiply by 2.</li>
            <li><strong>Length:</strong> measure from the highest point of the shoulder (next to the collar) straight down to the bottom hem.</li>
            <li><strong>Between two sizes?</strong> Choose the bigger size for a relaxed fit, or the smaller one for a sporty fit.</li>
        </ol>
        <a class="btn btn-secondary" href="<?= url('pages/shop.php') ?>">Back to Shop</a>
    </div>
</section>

<?php require __DIR__ . '/../includes/footer.php'; ?>