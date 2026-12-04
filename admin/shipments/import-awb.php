<?php
/**
 * AngResham — Admin: add courier + AWB numbers for many orders from a CSV, and move them along.
 * Columns (first row = names): order, courier, awb, tracking_url (optional), status (optional, default in_transit)
 * Each row creates the manual shipment if missing, fills courier/AWB, and applies the parcel status
 * (so the order becomes Shipped/Delivered, the customer is emailed and sees the timeline).
 */
require_once __DIR__ . '/../../config/config.php';
require_once ROOT_PATH . '/includes/auth.php';
require_admin();

$back = 'admin/shipments/manage-shipments.php';
if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !verify_csrf($_POST['csrf'] ?? '')) {
    $_SESSION['admin_flash'] = ['bad', 'Your session expired — please try again.'];
    redirect($back);
}
$f = $_FILES['csv'] ?? null;
if (!$f || $f['error'] !== UPLOAD_ERR_OK || $f['size'] > 5 * 1024 * 1024) { $_SESSION['admin_flash'] = ['bad', 'Choose a CSV file to import.']; redirect($back); }
$fh = fopen($f['tmp_name'], 'r');
$head = array_map(fn($h) => strtolower(trim(preg_replace('/^\xEF\xBB\xBF/', '', (string)$h))), fgetcsv($fh) ?: []);
$col = array_flip($head);
foreach (['order_number' => 'order', 'order id' => 'order', 'awb_code' => 'awb', 'tracking number' => 'awb', 'courier_name' => 'courier'] as $alias => $k) {
    if (!isset($col[$k]) && isset($col[$alias])) { $col[$k] = $col[$alias]; }
}
if (!isset($col['order']) || !isset($col['awb'])) {
    $_SESSION['admin_flash'] = ['bad', 'The first row must name the columns: order, courier, awb (tracking_url and status are optional).'];
    redirect($back);
}
$statuses = ['picked_up', 'in_transit', 'out_for_delivery', 'delivered', 'rto'];
$findOrder = db()->prepare("SELECT o.id, o.order_number, o.order_status, o.payment_status, (SELECT payment_gateway FROM payments p WHERE p.order_id = o.id ORDER BY p.id DESC LIMIT 1) gw FROM orders o WHERE o.order_number = ?");
$findShip  = db()->prepare("SELECT * FROM shipments WHERE order_id = ? ORDER BY id DESC LIMIT 1");
$done = 0; $skipped = []; $line = 1;
while (($row = fgetcsv($fh)) !== false) {
    $line++;
    $g = fn($k) => isset($col[$k]) ? trim((string)($row[$col[$k]] ?? '')) : '';
    $num = strtoupper($g('order')); $awb = $g('awb');
    if ($num === '' && $awb === '') { continue; }
    $findOrder->execute([$num]);
    $o = $findOrder->fetch();
    if (!$o) { $skipped[] = ($num ?: "line $line") . ' not found'; continue; }
    if (in_array($o['order_status'], ORDER_FINAL_STATUSES, true)) { $skipped[] = $num . ' is closed'; continue; }
    if ($o['gw'] !== 'cod' && $o['payment_status'] !== 'paid') { $skipped[] = $num . ' not paid'; continue; }
    $status = strtolower(str_replace([' ', '-'], '_', $g('status'))) ?: 'in_transit';
    if (!in_array($status, $statuses, true)) { $skipped[] = "{$num}: unknown status"; continue; }
    $url = $g('tracking_url');
    if ($url !== '' && !preg_match('#^https?://#i', $url)) { $url = ''; }

    $findShip->execute([(int)$o['id']]);
    $sh = $findShip->fetch();
    if (!$sh) {
        db()->prepare("INSERT INTO shipments (order_id, shipping_provider, status) VALUES (?, 'manual', 'pending')")->execute([(int)$o['id']]);
        $findShip->execute([(int)$o['id']]);
        $sh = $findShip->fetch();
    }
    db()->prepare("UPDATE shipments SET courier_name = COALESCE(NULLIF(?, ''), courier_name), awb_code = COALESCE(NULLIF(?, ''), awb_code), tracking_url = COALESCE(NULLIF(?, ''), tracking_url) WHERE id = ?")
        ->execute([$g('courier'), $awb, $url, (int)$sh['id']]);
    apply_shipment_status($sh, $status, null, $g('courier') ? 'Handed to ' . $g('courier') . ($awb ? ' · AWB ' . $awb : '') : null, 'admin');
    $done++;
}
fclose($fh);
$msg = "{$done} shipment" . ($done === 1 ? '' : 's') . ' updated from the file — customers have been emailed and can track them.';
if ($skipped) { $msg .= ' Skipped ' . count($skipped) . ': ' . implode('; ', array_slice($skipped, 0, 8)) . (count($skipped) > 8 ? '…' : '') . '.'; }
log_activity('import', 'store', null, 'Courier CSV: ' . $msg, 'admin');
$_SESSION['admin_flash'] = [$skipped ? 'warn' : 'ok', $msg];
redirect($back);
