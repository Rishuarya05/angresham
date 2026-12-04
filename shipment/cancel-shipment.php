<?php
/** AngResham — Cancel a Shiprocket shipment (admin). */
require_once __DIR__ . '/../config/config.php';
require_once ROOT_PATH . '/includes/auth.php';
require_once ROOT_PATH . '/includes/shiprocket.php';

require_admin();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') { json_out(['success' => false, 'message' => 'Method not allowed.'], 405); }
if (!verify_csrf($_POST['csrf'] ?? '')) { json_out(['success' => false, 'message' => 'Session expired — please reload the page.'], 419); }

$shipmentRowId = (int)($_POST['shipment_id'] ?? 0);
if ($shipmentRowId <= 0) { json_out(['success' => false, 'message' => 'Invalid shipment.'], 400); }

$s = db()->prepare("SELECT * FROM shipments WHERE id = ? LIMIT 1");
$s->execute([$shipmentRowId]);
$shipment = $s->fetch();
if (!$shipment) { json_out(['success' => false, 'message' => 'Shipment not found.'], 404); }

if (sr_active() && !empty($shipment['shiprocket_order_id'])) {
    $token = sr_token();
    if ($token) {
        sr_api('POST', 'orders/cancel', ['ids' => [(int)$shipment['shiprocket_order_id']]], $token);
    }
}

db()->prepare("UPDATE shipments SET status = 'cancelled' WHERE id = ?")->execute([$shipmentRowId]);
db()->prepare("INSERT INTO tracking_events (shipment_id, status, message, event_time) VALUES (?, 'Cancelled', 'Shipment cancelled', NOW())")
    ->execute([$shipmentRowId]);

json_out(['success' => true]);
