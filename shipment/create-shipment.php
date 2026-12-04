<?php
/** AngResham — Create a Shiprocket shipment for a confirmed order (admin). */
require_once __DIR__ . '/../config/config.php';
require_once ROOT_PATH . '/includes/auth.php';
require_once ROOT_PATH . '/includes/shiprocket.php';

require_admin();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') { json_out(['success' => false, 'message' => 'Method not allowed.'], 405); }
if (!verify_csrf($_POST['csrf'] ?? '')) { json_out(['success' => false, 'message' => 'Session expired — please reload the page.'], 419); }

$orderId = (int)($_POST['order_id'] ?? 0);
if ($orderId <= 0) { json_out(['success' => false, 'message' => 'Invalid order.'], 400); }

// Order must be confirmed/paid before shipping
$o = db()->prepare("SELECT order_status, payment_status FROM orders WHERE id = ?");
$o->execute([$orderId]);
$order = $o->fetch();
if (!$order) { json_out(['success' => false, 'message' => 'Order not found.'], 404); }
$gw = db()->prepare("SELECT payment_gateway FROM payments WHERE order_id = ? ORDER BY id DESC LIMIT 1");
$gw->execute([$orderId]);
if (in_array($order['order_status'], ['cancelled', 'refunded', 'refund_requested', 'returned'], true)) {
    json_out(['success' => false, 'message' => 'This order was cancelled or refunded — nothing to ship.'], 409);
}
if ($gw->fetchColumn() !== 'cod' && $order['payment_status'] !== 'paid') {
    json_out(['success' => false, 'message' => 'This online order hasn\'t been paid yet — wait for the payment before shipping.'], 409);
}

try {
    $shipmentId = create_shipment_for_order($orderId);
    if ($shipmentId) {
        db()->prepare("UPDATE orders SET order_status = IF(order_status IN ('pending','confirmed','processing'),'processing',order_status) WHERE id = ?")
            ->execute([$orderId]);
        log_activity('shipment_created', 'order', $orderId, sr_active() ? 'Courier booked on Shiprocket' : 'Manual shipment created', 'admin');
        json_out(['success' => true, 'shipment_id' => $shipmentId, 'configured' => sr_active()]);
    }
    json_out(['success' => false, 'message' => sr_active() ? 'Shiprocket could not create the shipment.' : 'A manual shipment already exists or order has no items.']);
} catch (Throwable $e) {
    json_out(['success' => false, 'message' => 'Shipment creation failed.'], 500);
}
