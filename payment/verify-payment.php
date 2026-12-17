<?php
/** AngResham — Verify a Razorpay payment (signature + Razorpay's own answer) and confirm the order. */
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

$orderId = (int)$payment['order_id'];
$getOrder = function () use ($orderId) {
    $s = db()->prepare("SELECT * FROM orders WHERE id = ?");
    $s->execute([$orderId]);
    return $s->fetch();
};

if (!rzp_verify_payment_signature($rzpOrderId, $rzpPaymentId, $rzpSignature)) {
    // Only the customer's own browser may mark their unpaid order as failed — never a stranger who knows an id
    $order = $getOrder();
    if ($order && can_view_order($order) && !in_array($payment['status'], ['captured', 'refunded'], true)) {
        db()->prepare("UPDATE payments SET status = 'failed', failed_at = NOW() WHERE id = ?")->execute([$payment['id']]);
        db()->prepare("UPDATE orders SET payment_status = 'failed' WHERE id = ? AND payment_status = 'unpaid'")->execute([$orderId]);
    }
    json_out(['success' => false, 'message' => 'Payment verification failed.'], 400);
}

$state = rzp_confirm_payment($rzpPaymentId, $rzpOrderId);     // captures it if it is only authorised
if ($state === 'failed') {
    log_activity('payment_refused', 'order', $orderId, 'Razorpay says payment ' . $rzpPaymentId . ' is not paid', 'system');
    json_out(['success' => false, 'message' => 'Razorpay could not confirm this payment.'], 400);
}
if ($state === 'unknown') {
    // The signature is genuine but Razorpay didn't answer: confirm the order, and leave a note to double-check.
    log_activity('payment_unchecked', 'order', $orderId, 'Razorpay didn\'t answer the capture check for ' . $rzpPaymentId . ' — check that it shows "captured" in the Razorpay dashboard before shipping', 'system');
}

// finalize_paid_order() (includes/automation.php) is shared with the Razorpay webhook, so whichever arrives first
// does the work exactly once: payment captured, order confirmed, stock taken, bag emptied, promo redeemed, emails
// sent, courier booked — or, if the last piece is gone, order cancelled and money sent back.
try {
    finalize_paid_order($orderId, $rzpPaymentId, $rzpSignature, 'customer', (int)$payment['id']);
} catch (Throwable $e) {
    log_activity('automation_error', 'order', $orderId, 'Confirming the payment failed: ' . $e->getMessage());
    json_out(['success' => false, 'message' => 'Order update failed after payment.'], 500);
}

$order = $getOrder();
remember_order((string)$order['order_number']);
$kept = $order['order_status'] !== 'cancelled' && $order['order_status'] !== 'refunded';
if ($kept) { unset($_SESSION['coupon_code']); }
json_out([
    'success'   => true,
    'confirmed' => $kept,      // false = sold out meanwhile, money is going back (the result page explains)
    'message'   => $kept ? 'Payment verified.' : 'This saree was just sold. Your money is being returned.',
]);
