<?php
require_once __DIR__ . '/../../includes/init.php';
require_admin();

$pdo = db();
$products = $pdo->query(
    'SELECT p.product_id, p.name, p.base_price, p.is_active, c.name AS category_name,
            (SELECT COUNT(*) FROM product_size ps WHERE ps.product_id = p.product_id) AS size_count,
            (SELECT COUNT(*) FROM order_item oi WHERE oi.product_id = p.product_id) AS order_count
       FROM product p
       LEFT JOIN category c ON c.category_id = p.category_id
      ORDER BY p.product_id DESC'
)->fetchAll();

$pageTitle = 'Products';
require __DIR__ . '/../includes/header.php';
?>

<div class="admin-page-header">
    <h1>Products</h1>
    <a class="btn btn-primary" href="<?= url('admin/products/edit.php') ?>">+ Add product</a>
</div>

<?php if (empty($products)): ?>
    <p>No products yet. Click <strong>Add product</strong> to create your first one.</p>
<?php else: ?>
    <div class="table-wrap">
        <table class="data-table">
            <thead>
                <tr>
                    <th>#</th><th>Name</th><th>Category</th><th class="num">Price</th>
                    <th class="num">Sizes</th><th class="num">Orders</th><th>Status</th><th></th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($products as $p): ?>
                <tr>
                    <td><?= (int)$p['product_id'] ?></td>
                    <td><?= e($p['name']) ?></td>
                    <td><?= e($p['category_name'] ?? '—') ?></td>
                    <td class="num"><?= format_rm($p['base_price']) ?></td>
                    <td class="num"><?= (int)$p['size_count'] ?></td>
                    <td class="num"><?= (int)$p['order_count'] ?></td>
                    <td>
                        <?php if ($p['is_active']): ?>
                            <span class="status-badge badge-ok">Active</span>
                        <?php else: ?>
                            <span class="status-badge badge-warn">Hidden</span>
                        <?php endif; ?>
                    </td>
                    <td class="order-actions">
                        <a class="btn btn-secondary btn-sm"
                           href="<?= url('admin/products/edit.php?id=' . (int)$p['product_id']) ?>">Edit</a>
                        <form method="post" action="<?= url('admin/products/delete.php') ?>" style="display:inline">
                            <?= csrf_field() ?>
                            <input type="hidden" name="product_id" value="<?= (int)$p['product_id'] ?>">
                            <button type="submit" class="btn btn-danger btn-sm"
                                    data-confirm="Delete &quot;<?= e($p['name']) ?>&quot;? If it has orders, it will be hidden instead of removed.">
                                Delete
                            </button>
                        </form>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
<?php endif; ?>

<?php require __DIR__ . '/../includes/footer.php'; ?>