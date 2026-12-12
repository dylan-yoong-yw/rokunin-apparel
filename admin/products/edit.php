<?php
require_once __DIR__ . '/../../includes/init.php';
require_admin();

$pdo       = db();
$id        = (int)($_GET['id'] ?? 0);
$isEdit    = $id > 0;
$error     = '';

$product = [
    'category_id' => '', 'name' => '', 'base_price' => '',
    'design_lore' => '', 'fabric_spec' => '', 'is_active' => 1,
];
$imagePaths = [];
$sizes      = [];
$displayImage = '';
$displaySurcharges = [];

$standardSizes = ['S', 'M', 'L', 'XL', '2XL', '3XL', '4XL', '5XL'];

if ($isEdit) {
    $stmt = $pdo->prepare('SELECT * FROM product WHERE product_id = ?');
    $stmt->execute([$id]);
    $found = $stmt->fetch();
    if (!$found) { http_response_code(404); exit('Product not found.'); }
    $product = $found;

    $stmt = $pdo->prepare('SELECT * FROM product_image WHERE product_id = ? ORDER BY sort_order, image_id');
    $stmt->execute([$id]);
    $imagePaths = $stmt->fetchAll();

    $stmt = $pdo->prepare('SELECT * FROM product_size WHERE product_id = ?');
    $stmt->execute([$id]);
    foreach ($stmt->fetchAll() as $s) $sizes[$s['size_label']] = $s;
}

$displayImage = $imagePaths[0]['image_path'] ?? '';
foreach ($standardSizes as $l) {
    $displaySurcharges[$l] = (float)($sizes[$l]['surcharge'] ?? 0);
}

$categories = $pdo->query('SELECT category_id, name FROM category ORDER BY sort_order, name')->fetchAll();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();

    $product['category_id'] = (int)($_POST['category_id'] ?? 0) ?: null;
    $product['name']        = trim((string)($_POST['name'] ?? ''));
    $product['base_price']  = trim((string)($_POST['base_price'] ?? ''));
    $product['design_lore'] = trim((string)($_POST['design_lore'] ?? ''));
    $product['fabric_spec'] = trim((string)($_POST['fabric_spec'] ?? ''));
    $product['is_active']   = isset($_POST['is_active']) ? 1 : 0;

    $newImagePath = trim((string)($_POST['image_path'] ?? ''));
    $displayImage = $newImagePath;

    foreach ($standardSizes as $l) {
        $displaySurcharges[$l] = (float)($_POST['surcharge_' . $l] ?? 0);
    }

    if ($product['name'] === '' || mb_strlen($product['name']) > 100) {
        $error = 'Name is required (max 100 characters).';
    } elseif ($product['category_id'] !== null && !$pdo->query('SELECT 1 FROM category WHERE category_id = ' . (int)$product['category_id'])->fetchColumn()) {
        $error = 'Please choose a valid category.';
    } elseif (!is_numeric($product['base_price']) || (float)$product['base_price'] < 0 || (float)$product['base_price'] > 999999.99) {
        $error = 'Base price must be a number between 0 and 999,999.99.';
    } elseif ($newImagePath !== '' && (strpos($newImagePath, '..') !== false || preg_match('#^[a-z]+:#i', $newImagePath))) {
        $error = 'Image path must be a relative path like assets/images/products/foo.jpg';
    }

    if (!$error) {
        try {
            $pdo->beginTransaction();

            if ($isEdit) {
                $pdo->prepare(
                    'UPDATE product SET category_id = ?, name = ?, base_price = ?, design_lore = ?, fabric_spec = ?, is_active = ? WHERE product_id = ?'
                )->execute([
                    $product['category_id'], $product['name'], $product['base_price'],
                    $product['design_lore'] ?: null, $product['fabric_spec'] ?: null,
                    $product['is_active'], $id,
                ]);
            } else {
                $pdo->prepare(
                    'INSERT INTO product (category_id, name, base_price, design_lore, fabric_spec, is_active) VALUES (?, ?, ?, ?, ?, ?)'
                )->execute([
                    $product['category_id'], $product['name'], $product['base_price'],
                    $product['design_lore'] ?: null, $product['fabric_spec'] ?: null,
                    $product['is_active'],
                ]);
                $id = (int)$pdo->lastInsertId();
                $isEdit = true;
            }

            if ($newImagePath !== '') {
                $pdo->prepare('DELETE FROM product_image WHERE product_id = ?')->execute([$id]);
                $pdo->prepare('INSERT INTO product_image (product_id, image_path, sort_order) VALUES (?, ?, 0)')
                    ->execute([$id, $newImagePath]);
            } elseif ($isEdit && !empty($imagePaths)) {
                $pdo->prepare('DELETE FROM product_image WHERE product_id = ?')->execute([$id]);
            }

            foreach ($standardSizes as $l) {
                $s = (float)($displaySurcharges[$l] ?? 0);
                if ($s < 0) $s = 0;
                if ($s > 999.99) $s = 999.99;
                if (isset($sizes[$l])) {
                    $pdo->prepare('UPDATE product_size SET surcharge = ? WHERE size_id = ?')
                        ->execute([$s, $sizes[$l]['size_id']]);
                } else {
                    $pdo->prepare('INSERT INTO product_size (product_id, size_label, surcharge) VALUES (?, ?, ?)')
                        ->execute([$id, $l, $s]);
                }
            }

            $pdo->commit();
            redirect('admin/products/index.php');
        } catch (Throwable $ex) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            error_log($ex->getMessage());
            $error = 'Could not save the product. Please try again.';
        }
    }
}

$pageTitle = $isEdit ? 'Edit product' : 'Add product';
require __DIR__ . '/../includes/header.php';
?>

<div class="admin-page-header">
    <h1><?= $isEdit ? 'Edit product' : 'Add product' ?></h1>
    <a class="btn btn-secondary" href="<?= url('admin/products/index.php') ?>">← Back to list</a>
</div>

<?php if ($error): ?><div class="alert alert-error"><?= e($error) ?></div><?php endif; ?>

<form method="post" class="admin-form">
    <?= csrf_field() ?>

    <div class="form-row">
        <label for="name">Product name *</label>
        <input type="text" id="name" name="name" required maxlength="100" value="<?= e($product['name']) ?>">
    </div>

    <div class="form-grid">
        <div class="form-row">
            <label for="category_id">Category</label>
            <select id="category_id" name="category_id">
                <option value="">— None —</option>
                <?php foreach ($categories as $c): ?>
                    <option value="<?= (int)$c['category_id'] ?>" <?= (int)$c['category_id'] === (int)$product['category_id'] ? 'selected' : '' ?>>
                        <?= e($c['name']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="form-row">
            <label for="base_price">Base price (RM) *</label>
            <input type="number" id="base_price" name="base_price" required
                   min="0" max="999999.99" step="0.01" value="<?= e($product['base_price']) ?>">
        </div>
    </div>

    <div class="form-row">
        <label for="image_path">Product image path</label>
        <input type="text" id="image_path" name="image_path"
               value="<?= e($displayImage) ?>"
               placeholder="assets/images/products/your_image.jpg">
        <p class="hint">Upload the file to <code>assets/images/products/</code> first, then paste the relative path here. Leave empty to use a placeholder.</p>
    </div>

    <div class="form-row">
        <label for="design_lore">Design story</label>
        <textarea id="design_lore" name="design_lore" rows="4"><?= e($product['design_lore'] ?? '') ?></textarea>
    </div>

    <div class="form-row">
        <label for="fabric_spec">Fabric &amp; fit</label>
        <textarea id="fabric_spec" name="fabric_spec" rows="3"><?= e($product['fabric_spec'] ?? '') ?></textarea>
    </div>

    <fieldset>
        <legend>Size surcharges (RM)</legend>
        <p class="hint" style="margin-top:0">Amount added on top of the base price per size. Set 0 for no surcharge.</p>
        <div class="size-edit-grid">
            <?php foreach ($standardSizes as $l): ?>
                <label>
                    <?= e($l) ?>
                    <input type="number" name="surcharge_<?= e($l) ?>"
                           min="0" max="999.99" step="0.01"
                           value="<?= e(number_format($displaySurcharges[$l], 2, '.', '')) ?>">
                </label>
            <?php endforeach; ?>
        </div>
    </fieldset>

    <div class="form-row">
        <label>
            <input type="checkbox" name="is_active" value="1" <?= $product['is_active'] ? 'checked' : '' ?>>
            Visible in the storefront
        </label>
    </div>

    <div class="form-actions">
        <button type="submit" class="btn btn-primary"><?= $isEdit ? 'Save changes' : 'Create product' ?></button>
        <a class="btn btn-secondary" href="<?= url('admin/products/index.php') ?>">Cancel</a>
    </div>
</form>

<?php require __DIR__ . '/../includes/footer.php'; ?>