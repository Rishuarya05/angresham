<?php
/** AngResham — Admin: download orders as a CSV (ticked orders, or everything matching the current filter). */
require_once __DIR__ . '/../../config/config.php';
require_once ROOT_PATH . '/includes/auth.php';
require_admin();

$ids = array_values(array_unique(array_filter(array_map('intval', (array)($_REQUEST['ids'] ?? [])))));
$where = []; $params = [];
if ($ids) {
    $where[] = 'o.id IN (' . implode(',', $ids) . ')';
} else {
    $q = trim($_REQUEST['q'] ?? '');
    $status = $_REQUEST['status'] ?? '';
    if ($q !== '') { $where[] = '(o.order_number LIKE ? OR u.full_name LIKE ? OR u.phone LIKE ?)'; array_push($params, "%$q%", "%$q%", "%$q%"); }
    if ($status !== '') { $where[] = 'o.order_status = ?'; $params[] = $status; }
}
$sql = "SELECT o.*, u.full_name, u.phone, u.email, a.address_line1, a.address_line2, a.city, a.state, a.pincode,
               (SELECT payment_gateway FROM payments p WHERE p.order_id = o.id ORDER BY p.id DESC LIMIT 1) AS gateway,
               (SELECT courier_name FROM shipments s WHERE s.order_id = o.id ORDER BY s.id DESC LIMIT 1) AS courier,
               (SELECT awb_code FROM shipments s WHERE s.order_id = o.id ORDER BY s.id DESC LIMIT 1) AS awb,
               (SELECT GROUP_CONCAT(CONCAT(product_name, ' x', quantity) SEPARATOR '; ') FROM order_items i WHERE i.order_id = o.id) AS items
          FROM orders o JOIN users u ON u.id = o.user_id LEFT JOIN addresses a ON a.id = o.address_id"
     . ($where ? ' WHERE ' . implode(' AND ', $where) : '') . ' ORDER BY o.id DESC';
$st = db()->prepare($sql); $st->execute($params);

header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename="angresham-orders-' . date('Y-m-d') . '.csv"');
$out = fopen('php://output', 'w');
fwrite($out, "\xEF\xBB\xBF"); // Excel-friendly UTF-8
fputcsv($out, ['Order', 'Placed', 'Customer', 'Phone', 'Email', 'Address', 'City', 'State', 'Pincode', 'Items', 'Subtotal', 'Discount', 'Shipping', 'Total', 'Payment method', 'Payment status', 'Order status', 'Courier', 'AWB']);
$n = 0;
foreach ($st as $o) {
    $n++;
    // Neutralise spreadsheet formulas in customer-entered text.
    $safe = fn($v) => preg_match('/^[=+\-@]/', (string)$v) ? "'" . $v : (string)$v;
    fputcsv($out, [
        $o['order_number'], $o['placed_at'], $safe($o['full_name']), $o['phone'], $safe($o['email']),
        $safe(trim($o['address_line1'] . ' ' . $o['address_line2'])), $safe($o['city']), $safe($o['state']), $o['pincode'], $safe($o['items']),
        $o['subtotal'], $o['discount_amount'], $o['shipping_charge'], $o['total_amount'],
        $o['gateway'] === 'cod' ? 'COD' : 'Online', $o['payment_status'], $o['order_status'], $o['courier'], $o['awb'],
    ]);
}
fclose($out);
log_activity('bulk', 'store', null, "Exported {$n} orders to CSV", 'admin');
