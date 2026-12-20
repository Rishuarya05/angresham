<?php
/** AngResham — Admin: download the catalogue (or ticked sarees) as CSV. The same columns can be re-imported. */
require_once __DIR__ . '/../../config/config.php';
require_once ROOT_PATH . '/includes/auth.php';
require_admin();

$ids = array_values(array_unique(array_filter(array_map('intval', (array)($_REQUEST['ids'] ?? [])))));
$sql = "SELECT p.*, c.name AS category FROM products p LEFT JOIN categories c ON c.id = p.category_id"
     . ($ids ? ' WHERE p.id IN (' . implode(',', $ids) . ')' : '') . ' ORDER BY p.id';
header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename="angresham-products-' . date('Y-m-d') . '.csv"');
$out = fopen('php://output', 'w');
fwrite($out, "\xEF\xBB\xBF");
fputcsv($out, ['sku', 'name', 'category', 'selling_price', 'mrp', 'stock', 'status', 'featured', 'fabric', 'color', 'occasion', 'keywords', 'id']);
$n = 0;
foreach (db()->query($sql) as $p) {
    $n++;
    fputcsv($out, [$p['sku'], $p['name'], $p['category'], $p['selling_price'], $p['mrp'], $p['stock_quantity'], $p['status'], $p['is_featured'] ? 'yes' : 'no', $p['fabric'], $p['color'], $p['occasion'], $p['keywords'] ?? '', $p['id']]);
}
fclose($out);
log_activity('bulk', 'store', null, "Exported {$n} products to CSV", 'admin');
