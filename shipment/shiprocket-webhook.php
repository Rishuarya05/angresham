<?php
/** AngResham — Shiprocket webhook: updates shipment + order status + timeline. */
require_once __DIR__ . '/../config/config.php';
require_once ROOT_PATH . '/includes/shiprocket.php';

$raw   = file_get_contents('php://input');
$event = json_decode($raw, true);

// Shiprocket doesn't accept webhook addresses containing its own name, so give it shipment/courier-update.php
// (which runs this file).
// Required: courier updates move orders (shipped / delivered / returned), so only Shiprocket — which
// sends the secret token shown in Admin → Settings → Shipping as "x-api-key" — may call this.
$expected = (string)get_setting('shiprocket_webhook_token', '');
$got      = (string)($_SERVER['HTTP_X_API_KEY'] ?? '');       // header only: a token in the address would end up in server logs
if ($expected === '' || !hash_equals($expected, $got)) { http_response_code(401); echo 'unauthorized'; exit; }

if (!is_array($event)) { http_response_code(400); echo 'bad payload'; exit; }

$awb        = $event['awb'] ?? ($event['awb_code'] ?? '');
$current    = $event['current_status'] ?? ($event['shipment_status'] ?? '');
$orderNum   = $event['order_id'] ?? ($event['channel_order_id'] ?? '');
$location   = $event['location'] ?? null;
$ts         = $event['current_timestamp'] ?? ($event['status_date'] ?? date('Y-m-d H:i:s'));

try {
    // Locate the shipment by AWB or order number
    $shipment = null;
    if ($awb !== '') {
        $s = db()->prepare("SELECT * FROM shipments WHERE awb_code = ? ORDER BY id DESC LIMIT 1");
        $s->execute([$awb]); $shipment = $s->fetch();
    }
    if (!$shipment && $orderNum !== '') {
        $s = db()->prepare("SELECT sh.* FROM shipments sh JOIN orders o ON o.id = sh.order_id WHERE o.order_number = ? ORDER BY sh.id DESC LIMIT 1");
        $s->execute([$orderNum]); $shipment = $s->fetch();
    }

    if ($shipment && $current !== '') {
        // One code path for every parcel update (includes/automation.php): shipment + customer timeline +
        // order status (shipped / delivered → COD paid / RTO → returned with stock back + refund queued) + emails.
        apply_shipment_status($shipment, sr_map_status($current), $location, $current, 'webhook', date('Y-m-d H:i:s', strtotime($ts) ?: time()));
    }
} catch (Throwable $e) {
    http_response_code(500); echo 'error'; exit;
}

http_response_code(200);
echo 'ok';
