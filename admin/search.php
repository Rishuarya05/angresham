<?php
/** AngResham — Admin: live search for the command palette (orders, sarees, customers, categories, promo codes). */
require_once __DIR__ . '/../config/config.php';
require_once ROOT_PATH . '/includes/auth.php';
if (!is_admin()) { json_out(['results' => []], 401); }

$q = trim((string)($_GET['q'] ?? ''));
if (mb_strlen($q) < 2) { json_out(['results' => []]); }
$like = '%' . $q . '%';
$out = [];
$run = function (string $sql, array $params) { $s = db()->prepare($sql); $s->execute($params); return $s->fetchAll(); };

foreach ($run("SELECT o.id, o.order_number, o.order_status, o.total_amount, u.full_name, u.phone
                 FROM orders o JOIN users u ON u.id = o.user_id
                WHERE o.order_number LIKE ? OR u.full_name LIKE ? OR u.phone LIKE ? OR u.email LIKE ?
                ORDER BY o.id DESC LIMIT 6", [$like, $like, $like, $like]) as $o) {
    $out[] = ['group' => 'Orders', 'icon' => 'orders', 'title' => $o['order_number'] . ' · ' . $o['full_name'],
              'sub' => order_status_label($o['order_status'])[0] . ' · ' . money($o['total_amount']) . ' · ' . $o['phone'],
              'url' => url('admin/orders/order-details.php?id=' . (int)$o['id'])];
}
$kw = db_has_column('products', 'keywords') ? ' OR p.keywords LIKE ?' : '';
foreach ($run("SELECT p.id, p.name, p.sku, p.stock_quantity, p.status, p.selling_price FROM products p
                WHERE p.name LIKE ? OR p.sku LIKE ? OR p.color LIKE ? OR p.fabric LIKE ?$kw
                ORDER BY p.id DESC LIMIT 6", array_fill(0, $kw ? 5 : 4, $like)) as $p) {
    $state = ['active' => 'Live', 'draft' => 'Draft', 'inactive' => 'Hidden', 'out_of_stock' => 'Sold out'][$p['status']] ?? $p['status'];
    $out[] = ['group' => 'Sarees', 'icon' => 'products', 'title' => $p['name'],
              'sub' => trim(($p['sku'] ? $p['sku'] . ' · ' : '') . money($p['selling_price']) . ' · ' . (int)$p['stock_quantity'] . ' in stock · ' . $state),
              'url' => url('admin/products/edit-product.php?id=' . (int)$p['id'])];
}
foreach ($run("SELECT id, full_name, phone, email FROM users WHERE full_name LIKE ? OR phone LIKE ? OR email LIKE ? ORDER BY id DESC LIMIT 5", [$like, $like, $like]) as $u) {
    $out[] = ['group' => 'Customers', 'icon' => 'customers', 'title' => $u['full_name'] ?: '(no name)',
              'sub' => trim(($u['phone'] ?: '') . ($u['email'] ? ' · ' . $u['email'] : ''), ' ·'),
              'url' => url('admin/customers/customer-details.php?id=' . (int)$u['id'])];
}
foreach ($run("SELECT id, name, status FROM categories WHERE name LIKE ? ORDER BY sort_order LIMIT 4", [$like]) as $c) {
    $out[] = ['group' => 'Categories', 'icon' => 'categories', 'title' => $c['name'], 'sub' => $c['status'] === 'active' ? 'On store' : 'Hidden',
              'url' => url('admin/categories/manage-categories.php?edit=' . (int)$c['id'])];
}
foreach ($run("SELECT id, code, title FROM coupons WHERE code LIKE ? OR title LIKE ? ORDER BY id DESC LIMIT 4", [$like, $like]) as $c) {
    $out[] = ['group' => 'Promo codes', 'icon' => 'coupons', 'title' => $c['code'], 'sub' => $c['title'],
              'url' => url('admin/coupons/index.php?edit=' . (int)$c['id'])];
}
json_out(['results' => $out]);
