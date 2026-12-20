<?php
/** AngResham — Admin: Add Product */
require_once __DIR__ . '/../../config/config.php';
require_once ROOT_PATH . '/includes/auth.php';
require_admin();
require_once __DIR__ . '/_lib.php';

$errors = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf($_POST['csrf'] ?? '')) {
        $errors[] = 'Your session expired — please try again.';
    } else {
        try {
            [$errors, $newId, $notes] = product_save_from_post(0);
            if (!$errors) {
                $_SESSION['admin_flash'] = ['ok', 'Saree saved. ' . implode(' ', $notes)];
                redirect('admin/products/edit-product.php?id=' . $newId . '&created=1');
            }
        } catch (Throwable $e) {
            $errors[] = 'Could not save the product: ' . $e->getMessage();
        }
    }
}

$v = product_form_values();
$categories = db()->query("SELECT id, name, status FROM categories ORDER BY status = 'active' DESC, sort_order, id")->fetchAll();
$isEdit = false; $id = 0; $images = [];

$admin_title      = 'Add a saree';
$admin_active     = 'add';
$admin_subtitle   = 'Fill in the details, add photos and publish.';
$admin_breadcrumb = [['Dashboard', url('admin/dashboard.php')], ['Products', url('admin/products/manage-products.php')], ['Add', null]];
$admin_help = [
    ['image', 'Drop photos into <b>Photos</b>; click <b>Make main</b> to pick the cover photo.'],
    ['rupee', 'Put an MRP above the selling price to show a discount on the store.'],
    ['eye', 'Choose <b>Draft</b> to keep it hidden until you\'re ready.'],
    ['search', 'Add <b>Search keywords</b>: whoever searches for one sees this saree first.'],
    ['check', 'Stock 0 shows "Sold out" with a Notify-me button.'],
];
require_once ROOT_PATH . '/includes/admin-header.php';
foreach ($errors as $er): ?><div class="alert bad"><?= e($er) ?></div><?php endforeach;
require __DIR__ . '/_form.php';
require_once ROOT_PATH . '/includes/admin-footer.php';
