<?php
/** AngResham — Admin: change many products at once (from the Products list). */
require_once __DIR__ . '/../../config/config.php';
require_once ROOT_PATH . '/includes/auth.php';
require_admin();

$back = 'admin/products/manage-products.php' . (!empty($_POST['back']) && preg_match('#^\?[\w=&%.+-]*$#', $_POST['back']) ? $_POST['back'] : '');
if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !verify_csrf($_POST['csrf'] ?? '')) {
    $_SESSION['admin_flash'] = ['bad', 'Your session expired — please try again.'];
    redirect($back);
}
$ids = array_values(array_unique(array_filter(array_map('intval', (array)($_POST['ids'] ?? [])))));
$action = (string)($_POST['action'] ?? '');
if (!$ids) { $_SESSION['admin_flash'] = ['warn', 'Tick at least one saree first.']; redirect($back); }
$in = implode(',', $ids);
$rows = db()->query("SELECT id, name, status, stock_quantity, selling_price, mrp FROM products WHERE id IN ($in)")->fetchAll();
$n = count($rows); $msg = ''; $alerts = 0;

switch ($action) {
    case 'show':
        $up = db()->prepare("UPDATE products SET status = ? WHERE id = ?");
        foreach ($rows as $r) { $up->execute([stock_status_for((int)$r['stock_quantity'], 'active'), (int)$r['id']]); $alerts += send_stock_alerts((int)$r['id']); }
        $msg = "{$n} saree" . ($n === 1 ? '' : 's') . ' now live on the store.';
        break;
    case 'hide':
        db()->exec("UPDATE products SET status = 'inactive' WHERE id IN ($in)");
        $msg = "{$n} saree" . ($n === 1 ? '' : 's') . ' hidden from the store.';
        break;
    case 'feature':
    case 'unfeature':
        db()->exec("UPDATE products SET is_featured = " . ($action === 'feature' ? 1 : 0) . " WHERE id IN ($in)");
        $msg = "{$n} saree" . ($n === 1 ? '' : 's') . ($action === 'feature' ? ' added to' : ' removed from') . ' Best Sellers.';
        break;
    case 'set_stock':
    case 'add_stock':
        $qty = (int)($_POST['qty'] ?? 0);
        if ($action === 'set_stock' && $qty < 0) { $qty = 0; }
        $up = db()->prepare("UPDATE products SET stock_quantity = ?, status = ? WHERE id = ?");
        foreach ($rows as $r) {
            $new = max(0, $action === 'set_stock' ? $qty : (int)$r['stock_quantity'] + $qty);
            $up->execute([$new, stock_status_for($new, (string)$r['status']), (int)$r['id']]);
            if ($new > 0) { $alerts += send_stock_alerts((int)$r['id']); }
        }
        $msg = $action === 'set_stock' ? "Stock set to {$qty} for {$n} saree" . ($n === 1 ? '' : 's') . '.' : ($qty >= 0 ? "Added {$qty}" : 'Removed ' . abs($qty)) . " piece" . (abs($qty) === 1 ? '' : 's') . " to {$n} saree" . ($n === 1 ? '' : 's') . '.';
        break;
    case 'category':
        // "" = nothing picked (the dropdown's first option); "0" = deliberately "No category"
        if (trim((string)($_POST['category_id'] ?? '')) === '') { $_SESSION['admin_flash'] = ['bad', 'Pick the category to move them to first.']; redirect($back); }
        $cat = (int)$_POST['category_id'];
        $name = $cat ? (string)db()->query("SELECT name FROM categories WHERE id = $cat")->fetchColumn() : '';
        if ($cat && $name === '') { $_SESSION['admin_flash'] = ['bad', 'Pick a category.']; redirect($back); }
        db()->prepare("UPDATE products SET category_id = ? WHERE id IN ($in)")->execute([$cat ?: null]);
        $msg = "{$n} saree" . ($n === 1 ? '' : 's') . ' moved to ' . ($name ?: 'no category') . '.';
        break;
    case 'price':
        $pct = (float)($_POST['pct'] ?? 0);
        if ($pct == 0 || $pct < -90 || $pct > 200) { $_SESSION['admin_flash'] = ['bad', 'Enter a percentage between -90 and 200 (e.g. -10 for 10% off).']; redirect($back); }
        $up = db()->prepare("UPDATE products SET selling_price = ?, mrp = GREATEST(mrp, ?) WHERE id = ?");
        foreach ($rows as $r) {
            $new = max(1, round((float)$r['selling_price'] * (1 + $pct / 100)));
            $up->execute([$new, $new, (int)$r['id']]);
        }
        $msg = 'Selling price ' . ($pct > 0 ? 'raised' : 'lowered') . ' by ' . abs($pct) . "% on {$n} saree" . ($n === 1 ? '' : 's') . ' (rounded to the rupee; MRP kept at or above the new price).';
        break;
    case 'delete':
        foreach (db()->query("SELECT image_url FROM product_images WHERE product_id IN ($in)")->fetchAll(PDO::FETCH_COLUMN) as $u) {
            delete_product_photo($u);   // kept if a past order shows it
        }
        drop_review_photo_files("r.product_id IN ($in)");   // customers' review photos (rows cascade)
        db()->exec("DELETE FROM products WHERE id IN ($in)");
        $msg = "{$n} saree" . ($n === 1 ? '' : 's') . ' deleted. Past orders keep their details.';
        break;
    default:
        $_SESSION['admin_flash'] = ['bad', 'Unknown action.']; redirect($back);
}
if ($alerts) { $msg .= " Back-in-stock email sent to {$alerts} waiting customer" . ($alerts === 1 ? '' : 's') . '.'; }
log_activity('bulk', 'store', null, 'Products: ' . $msg, 'admin');
$_SESSION['admin_flash'] = ['ok', $msg];
redirect($back);
