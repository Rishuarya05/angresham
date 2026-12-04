<?php
/** AngResham — Create a Razorpay order for a local order, return details to frontend. */
require_once __DIR__ . '/../config/config.php';
require_once ROOT_PATH . '/includes/razorpay.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') { json_out(['success' => false, 'message' => 'Method not allowed.'], 405); }

$orderId = (int)($_POST['order_id'] ?? 0);
if ($orderId <= 0) { json_out(['success' => false, 'message' => 'Invalid order.'], 400); }

// Load order + its payment record
$stmt = db()->prepare("SELECT * FROM orders WHERE id = ? LIMIT 1");
$stmt->execute([$orderId]);
$order = $stmt->fetch();
if (!$order || !can_view_order($order)) { json_out(['success' => false, 'message' => 'Order not found.'], 404); }
if (!verify_csrf_request()) { json_out(['success' => false, 'message' => 'Your session expired. Please refresh the page.'], 419); }
if ($order['payment_status'] === 'paid') { json_out(['success' => false, 'message' => 'Order already paid.'], 409); }

$payStmt = db()->prepare("SELECT * FROM payments WHERE order_id = ? ORDER BY id DESC LIMIT 1");
$payStmt->execute([$orderId]);
$payment = $payStmt->fetch();

$amountPaise = (int)round((float)$order['total_amount'] * 100);
if ($amountPaise < 100) { json_out(['success' => false, 'message' => 'Invalid amount.'], 400); }

// Create the gateway order
[$code, $resp, $err] = rzp_create_order($amountPaise, $order['order_number'], [
    'order_number' => $order['order_number'],
    'order_id'     => (string)$orderId,
]);

if ($code !== 200 || empty($resp['id'])) {
    $msg = $resp['error']['description'] ?? ($err ?: 'Could not create payment order.');
    json_out(['success' => false, 'message' => $msg, 'gateway_status' => $code], 502);
}

// Persist the razorpay_order_id
$rzpOrderId = $resp['id'];
if ($payment) {
    $u = db()->prepare("UPDATE payments SET razorpay_order_id = ?, status = 'pending', amount = ? WHERE id = ?");
    $u->execute([$rzpOrderId, $order['total_amount'], $payment['id']]);
} else {
    $i = db()->prepare("INSERT INTO payments (order_id, payment_gateway, razorpay_order_id, amount, currency, payment_method, status)
                        VALUES (?, 'razorpay', ?, ?, 'INR', 'razorpay', 'pending')");
    $i->execute([$orderId, $rzpOrderId, $order['total_amount']]);
}

json_out([
    'success'           => true,
    'razorpay_order_id' => $rzpOrderId,
    'amount'            => $amountPaise,
    'currency'          => $resp['currency'] ?? 'INR',
    'key_id'            => rzp_config()['key_id'],
    'order_number'      => $order['order_number'],
]);
