<?php
/** AngResham — Refresh + return shipment tracking for an order. */
require_once __DIR__ . '/../config/config.php';
require_once ROOT_PATH . '/includes/shiprocket.php';

$orderId  = (int)($_GET['order_id'] ?? $_POST['order_id'] ?? 0);
$orderNum = trim($_GET['order'] ?? $_POST['order'] ?? '');

if ($orderId <= 0 && $orderNum !== '') {
    $s = db()->prepare("SELECT id FROM orders WHERE order_number = ? LIMIT 1");
    $s->execute([$orderNum]);
    $orderId = (int)$s->fetchColumn();
}
if ($orderId <= 0) { json_out(['success' => false, 'message' => 'Order not found.'], 404); }

$sh = db()->prepare("SELECT * FROM shipments WHERE order_id = ? ORDER BY id DESC LIMIT 1");
$sh->execute([$orderId]);
$shipment = $sh->fetch();
if (!$shipment) { json_out(['success' => true, 'has_shipment' => false, 'status' => 'pending', 'events' => []]); }

// Live refresh from Shiprocket when configured + AWB available (same code the scheduler uses)
if (sr_active() && !empty($shipment['awb_code'])) {
    if (sr_sync_tracking($shipment, is_admin() ? 'admin' : 'system') !== null) {
        $sh->execute([$orderId]); $shipment = $sh->fetch();
    }
}

// Return stored events
$ev = db()->prepare("SELECT status, location, message, event_time FROM tracking_events WHERE shipment_id = ? ORDER BY event_time DESC, id DESC");
$ev->execute([$shipment['id']]);

json_out([
    'success'      => true,
    'has_shipment' => true,
    'status'       => $shipment['status'],
    'courier_name' => $shipment['courier_name'],
    'awb_code'     => $shipment['awb_code'],
    'tracking_url' => $shipment['tracking_url'],
    'events'       => $ev->fetchAll(),
]);
