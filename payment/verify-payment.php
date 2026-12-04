<?php
/** AngResham — Verify Razorpay payment signature and confirm the order. */
require_once __DIR__ . '/../config/config.php';
require_once ROOT_PATH . '/includes/razorpay.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') { json_out(['success' => false, 'message' => 'Method not allowed.'], 405); }

$rzpOrderId   = trim($_POST['razorpay_order_id'] ?? '');
$rzpPaymentId = trim($_POST['razorpay_payment_id'] ?? '');
$rzpSignature = trim($_POST['razorpay_signature'] ?? '');

if ($rzpOrderId === '' || $rzpPaymentId === '' || $rzpSignature === '') {
    json_out(['success' => false, 'message' => 'Missing payment parameters.'], 400);
}

// Find the payment + order by razorpay_order_id
$stmt = db()->prepare("SELECT * FROM payments WHERE razorpay_order_id = ? ORDER BY id DESC LIMIT 1");
$stmt->execute([$rzpOrderId]);
$payment = $stmt->fetch();
if (!$payment) { json_out(['success' => false, 'message' => 'Payment record not found.'], 404); }
if ($payment['status'] === 'captured') { json_out(['success' => true, 'message' => 'Payment already verified.']); }

$orderId = (int)$payment['order_id'];
$valid   = rzp_verify_payment_signature($rzpOrderId, $rzpPaymentId, $rzpSignature);

if (!$valid) {
    db()->prepare("UPDATE payments SET status = 'failed', razorpay_payment_id = ?, razorpay_signature = ?, failed_at = NOW() WHERE id = ?")
        ->execute([$rzpPaymentId, $rzpSignature, $payment['id']]);
    db()->prepare("UPDATE orders SET payment_status = 'failed' WHERE id = ?")->execute([$orderId]);
    json_out(['success' => false, 'message' => 'Payment verification failed.'], 400);
}

// Valid — confirm the order. finalize_paid_order() (includes/automation.php) is shared with the
// Razorpay webhook, so whichever arrives first does the work exactly once: payment captured, order
// confirmed, stock taken, bag emptied, promo redeemed, emails sent, courier booked, low-stock check.
try {
    finalize_paid_order($orderId, $rzpPaymentId, $rzpSignature, 'customer');
    unset($_SESSION['coupon_code']);
    $num = db()->prepare("SELECT order_number FROM orders WHERE id = ?");
    $num->execute([$orderId]);
    if ($n = $num->fetchColumn()) { remember_order($n); }
} catch (Throwable $e) {
    json_out(['success' => false, 'message' => 'Order update failed after payment.'], 500);
}

json_out(['success' => true, 'message' => 'Payment verified.']);
