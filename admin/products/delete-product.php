<?php
/** AngResham — Admin: Delete product (+ its image files). */
require_once __DIR__ . '/../../config/config.php';
require_once ROOT_PATH . '/includes/auth.php';
require_admin();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && verify_csrf($_POST['csrf'] ?? '')) {
    $id = (int)($_POST['id'] ?? 0);
    if ($id > 0) {
        // Remove uploaded photo files (DB rows cascade on product delete) — except photos past orders still show
        $imgs = db()->prepare("SELECT image_url FROM product_images WHERE product_id = ?");
        $imgs->execute([$id]);
        foreach ($imgs->fetchAll(PDO::FETCH_COLUMN) as $u) { delete_product_photo($u); }
        drop_review_photo_files('r.product_id = ' . $id);   // customers' review photos (rows cascade)
        db()->prepare("DELETE FROM products WHERE id = ?")->execute([$id]);
    }
}
redirect('admin/products/manage-products.php');
