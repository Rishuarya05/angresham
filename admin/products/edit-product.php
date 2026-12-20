<?php
/** AngResham — Admin: Edit Product */
require_once __DIR__ . '/../../config/config.php';
require_once ROOT_PATH . '/includes/auth.php';
require_admin();
require_once __DIR__ . '/_lib.php';

$id = (int)($_GET['id'] ?? $_POST['id'] ?? 0);
$load = function () use ($id) { $s = db()->prepare("SELECT * FROM products WHERE id = ?"); $s->execute([$id]); return $s->fetch(); };
$p = $id > 0 ? $load() : null;
if (!$p) {
    $admin_title = 'Product not found'; $admin_active = 'products';
    require_once ROOT_PATH . '/includes/admin-header.php';
    echo '<div class="panel empty-panel">' . aico('alert', 28) . '<h3>That product doesn\'t exist</h3><p>It may have been deleted.</p><a class="btn btn-primary" href="' . e(url('admin/products/manage-products.php')) . '">Back to products</a></div>';
    require_once ROOT_PATH . '/includes/admin-footer.php'; exit;
}

$errors = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf($_POST['csrf'] ?? '')) {
        $errors[] = 'Your session expired — please try again.';
    } else {
        try {
            [$errors, , $notes] = product_save_from_post($id);
            if (!$errors) {
                $msg = 'Changes saved.';
                if (!empty($_POST['img_op'])) { $msg = product_image_op($id, (string)$_POST['img_op']) . ' ' . $msg; }
                $_SESSION['admin_flash'] = ['ok', trim($msg . ' ' . implode(' ', $notes))];
                redirect('admin/products/edit-product.php?id=' . $id);
            }
        } catch (Throwable $e) {
            $errors[] = 'Could not save: ' . $e->getMessage();
        }
    }
}

$v = product_form_values($p);
$categories = db()->query("SELECT id, name, status FROM categories ORDER BY status = 'active' DESC, sort_order, id")->fetchAll();
$images = db()->prepare("SELECT * FROM product_images WHERE product_id = ? ORDER BY is_primary DESC, sort_order, id");
$images->execute([$id]); $images = $images->fetchAll();
$isEdit = true;

$visible = in_array($p['status'], ['active', 'out_of_stock'], true);
$admin_title      = $p['name'];
$admin_active     = 'products';
$admin_subtitle   = ($p['sku'] ? 'SKU ' . $p['sku'] . ' · ' : '') . 'Last updated ' . date('d M Y, h:i A', strtotime($p['updated_at']));
$admin_breadcrumb = [['Dashboard', url('admin/dashboard.php')], ['Products', url('admin/products/manage-products.php')], ['Edit', null]];
$admin_actions    = '<a class="btn btn-outline" target="_blank" rel="noopener" href="' . e(url(product_path($id))) . '">' . aico('external', 16) . ' ' . ($visible ? 'View on store' : 'Preview') . '</a>'
                  . '<a class="btn btn-outline" href="' . e(url('admin/products/add-product.php')) . '">' . aico('plus', 16) . ' Add another</a>';
$admin_help = [
    ['image', 'Add photos, remove one with ×, or click <b>Make main</b> to change the cover.'],
    ['external', '<b>View on store</b> / <b>Preview</b> opens the product page — hidden sarees are visible only to you.'],
    ['search', 'Add <b>Search keywords</b>: whoever searches for one sees this saree first.'],
    ['check', 'Raising stock from 0 puts it back on sale and emails "Notify me" customers.'],
];
require_once ROOT_PATH . '/includes/admin-header.php';
foreach ($errors as $er): ?><div class="alert bad"><?= e($er) ?></div><?php endforeach;
require __DIR__ . '/_form.php';
require_once ROOT_PATH . '/includes/admin-footer.php';
