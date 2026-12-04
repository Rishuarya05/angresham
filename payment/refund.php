<?php
/** AngResham — Initiate a Razorpay refund (admin only). */
require_once __DIR__ . '/../config/config.php';
require_once ROOT_PATH . '/includes/auth.php';
require_once ROOT_PATH . '/includes/razorpay.php';

require_admin();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') { json_out(['success' => false, 'message' => 'Method not allowed.'], 405); }
if (!verify_csrf($_POST['csrf'] ?? '')) { json_out(['success' => false, 'message' => 'Session expired — please reload the page.'], 419); }

$orderId = (int)($_POST['order_id'] ?? 0);
$amount  = isset($_POST['amount']) ? (float)$_POST['amount'] : null; // optional partial
if ($orderId <= 0) { json_out(['success' => false, 'message' => 'Invalid order.'], 400); }

$s = db()->prepare("SELECT * FROM payments WHERE order_id = ? AND status = 'captured' ORDER BY id DESC LIMIT 1");
$s->execute([$orderId]);
$payment = $s->fetch();
if (!$payment || empty($payment['razorpay_payment_id'])) {
    json_out(['success' => false, 'message' => 'No captured online payment to refund.'], 400);
}

$body = [];
if ($amount !== null && $amount > 0) { $body['amount'] = (int)round($amount * 100); }

[$code, $resp, $err] = rzp_api('POST', 'payments/' . $payment['razorpay_payment_id'] . '/refund', $body);

if ($code !== 200 || empty($resp['id'])) {
    $msg = $resp['error']['description'] ?? ($err ?: 'Refund failed at gateway.');
    json_out(['success' => false, 'message' => $msg], 502);
}

// Mark refunded (full vs partial): closes open return/refund requests, puts stock back when due,
// emails the customer and logs it — shared with the refund.processed webhook (includes/automation.php).
$isPartial = $amount !== null && $amount > 0 && $amount < (float)$payment['amount'];
mark_order_refunded($orderId, (string)$resp['id'], ($resp['amount'] ?? 0) / 100, $isPartial, 'admin');

json_out(['success' => true, 'refund_id' => $resp['id']]);
