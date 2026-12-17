<?php
/** AngResham — Refund an online payment through Razorpay, in full or in part, as often as money is left (admin only). */
require_once __DIR__ . '/../config/config.php';
require_once ROOT_PATH . '/includes/auth.php';
require_once ROOT_PATH . '/includes/razorpay.php';

require_admin();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') { json_out(['success' => false, 'message' => 'Method not allowed.'], 405); }
if (!verify_csrf($_POST['csrf'] ?? '')) { json_out(['success' => false, 'message' => 'Session expired — please reload the page.'], 419); }

$orderId = (int)($_POST['order_id'] ?? 0);
if ($orderId <= 0) { json_out(['success' => false, 'message' => 'Invalid order.'], 400); }

$payment = order_main_payment($orderId);
$left    = $payment ? payment_refundable($payment) : 0.0;
if (!$payment || empty($payment['razorpay_payment_id']) || $left <= 0) {
    json_out(['success' => false, 'message' => 'No online payment left to refund.'], 400);
}

$typed  = trim((string)($_POST['amount'] ?? ''));
$amount = $typed === '' ? $left : round((float)str_replace(',', '', $typed), 2);
if ($amount < 1 || $amount > $left + 0.001) {
    json_out(['success' => false, 'message' => 'Enter an amount between ' . money(1) . ' and ' . money_exact($left) . ' (what is left of this payment).'], 422);
}

[$code, $resp, $err] = rzp_api('POST', 'payments/' . rawurlencode($payment['razorpay_payment_id']) . '/refund', ['amount' => (int)round($amount * 100)]);
if ($code !== 200 || empty($resp['id'])) {
    json_out(['success' => false, 'message' => $resp['error']['description'] ?? ($err ?: 'Refund failed at gateway.')], 502);
}

// Once everything is back: closes open return/refund requests and puts stock back when due. Emails the customer
// and logs it — shared with the refund.processed webhook (includes/automation.php).
mark_order_refunded($orderId, (string)$resp['id'], ($resp['amount'] ?? 0) / 100, $amount < $left - 0.009, 'admin', (int)$payment['id']);

json_out(['success' => true, 'refund_id' => $resp['id'], 'message' => money_exact($amount) . ' refunded.']);
