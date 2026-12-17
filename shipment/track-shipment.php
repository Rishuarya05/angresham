<?php
/**
 * AngResham — Refresh + return shipment tracking for an order. Only for an admin, the customer who placed the
 * order, or someone who knows the order number AND its phone number (like Track Order).
 */
require_once __DIR__ . '/../config/config.php';
require_once ROOT_PATH . '/includes/shiprocket.php';

$orderId  = (int)($_GET['order_id'] ?? $_POST['order_id'] ?? 0);
$orderNum = trim($_GET['order'] ?? $_POST['order'] ?? '');

if ($orderId <= 0 && $orderNum !== '') {
    $s = db()->prepare("SELECT id FROM orders WHERE order_number = ? LIMIT 1");
    $s->execute([$orderNum]);
    $orderId = (int)$s->fetchColumn();
}
$os = db()->prepare("SELECT o.*, a.phone FROM orders o LEFT JOIN addresses a ON a.id = o.address_id WHERE o.id = ?");
$os->execute([$orderId]);
$trOrder = $os->fetch();
$trPhone = substr(preg_replace('/\D/', '', (string)($_POST['phone'] ?? $_GET['phone'] ?? '')), -10);
$mayTrack = $trOrder && (is_admin() || can_view_order($trOrder)
    || ($orderNum !== '' && $orderNum === $trOrder['order_number'] && strlen($trPhone) === 10 && $trPhone === substr(preg_replace('/\D/', '', (string)$trOrder['phone']), -10)
        && !rate_limit_hit('track', client_ip(), 20, 600)));
if (!$mayTrack) { json_out(['success' => false, 'message' => 'Order not found.'], 404); }

$sh = db()->prepare("SELECT * FROM shipments WHERE order_id = ? ORDER BY id DESC LIMIT 1");
$sh->execute([$orderId]);
$shipment = $sh->fetch();
if (!$shipment) { json_out(['success' => true, 'has_shipment' => false, 'status' => 'pending', 'events' => []]); }

// Live refresh from Shiprocket when configured + AWB available (same code the scheduler uses)
// (customers: at most every 15 minutes per parcel)
if (sr_active() && !empty($shipment['awb_code']) && (is_admin() || strtotime((string)$shipment['updated_at']) < time() - 900)) {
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
