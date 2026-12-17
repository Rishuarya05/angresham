<?php
/**
 * AngResham — Create (or re-use) the Razorpay order for a local order, return details to the checkout.
 * One Razorpay order is kept per attempt: while it is unpaid and the amount hasn't changed it is used again,
 * and a new one gets its own payments row. So a payment made in another tab can always be matched.
 */
require_once __DIR__ . '/../config/config.php';
require_once ROOT_PATH . '/includes/razorpay.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') { json_out(['success' => false, 'message' => 'Method not allowed.'], 405); }

$orderId = (int)($_POST['order_id'] ?? 0);
if ($orderId <= 0) { json_out(['success' => false, 'message' => 'Invalid order.'], 400); }

$stmt = db()->prepare("SELECT * FROM orders WHERE id = ? LIMIT 1");
$stmt->execute([$orderId]);
$order = $stmt->fetch();
if (!$order || !can_view_order($order)) { json_out(['success' => false, 'message' => 'Order not found.'], 404); }
if (!verify_csrf_request()) { json_out(['success' => false, 'message' => 'Your session expired. Please refresh the page.'], 419); }
if (in_array($order['payment_status'], ['paid', 'refunded', 'partial_refund'], true)) { json_out(['success' => false, 'message' => 'Order already paid.'], 409); }
if ($order['order_status'] !== 'pending') { json_out(['success' => false, 'message' => 'This order was cancelled. Please place it again from your bag.'], 409); }

$amountPaise = (int)round((float)$order['total_amount'] * 100);
if ($amountPaise < 100) { json_out(['success' => false, 'message' => 'Invalid amount.'], 400); }

// Is everything still there? Pieces another customer is paying for right now (last 10 minutes) count as taken,
// so two people are very rarely asked to pay for the same last saree.
$items = db()->prepare(
    "SELECT oi.product_id, oi.product_name, SUM(oi.quantity) AS qty, MAX(p.stock_quantity) AS stock, MAX(p.status) AS status
       FROM order_items oi LEFT JOIN products p ON p.id = oi.product_id WHERE oi.order_id = ? GROUP BY oi.product_id, oi.product_name"
);
$items->execute([$orderId]);
$held = db()->prepare(
    "SELECT COALESCE(SUM(oi.quantity), 0) FROM order_items oi JOIN orders o ON o.id = oi.order_id
      WHERE oi.product_id = ? AND o.id <> ? AND o.user_id <> ? AND o.order_status = 'pending' AND o.payment_status = 'unpaid'
        AND EXISTS (SELECT 1 FROM payments p WHERE p.order_id = o.id AND p.razorpay_order_id IS NOT NULL AND p.status = 'pending' AND p.updated_at > NOW() - INTERVAL 10 MINUTE)"
);
foreach ($items->fetchAll() as $it) {
    $stock = $it['stock'] === null || !in_array($it['status'], ['active', 'out_of_stock'], true) ? 0 : (int)$it['stock'];
    if ($stock < (int)$it['qty']) {
        json_out(['success' => false, 'message' => '“' . $it['product_name'] . '” has just sold out. Please remove it from your bag and try again.'], 409);
    }
    $held->execute([(int)$it['product_id'], $orderId, (int)$order['user_id']]);
    if ($stock - (int)$held->fetchColumn() < (int)$it['qty']) {
        json_out(['success' => false, 'message' => 'Another customer is paying for “' . $it['product_name'] . '” at this moment. Please try again in a few minutes — if they don\'t finish, it\'s yours.'], 409);
    }
}

// The promo code may have been used up by this customer's other order in the meantime
if (!empty($order['coupon_id'])) {
    $c = db()->prepare("SELECT * FROM coupons WHERE id = ?");
    $c->execute([(int)$order['coupon_id']]);
    if (($coupon = $c->fetch()) && ($why = coupon_customer_problem($coupon, order_customer_keys($orderId), $orderId))) {
        json_out(['success' => false, 'message' => $why . ' Please go back to checkout and place the order again.'], 409);
    }
}

$payStmt = db()->prepare("SELECT * FROM payments WHERE order_id = ? ORDER BY id DESC LIMIT 1");
$payStmt->execute([$orderId]);
$payment    = $payStmt->fetch();
$rzpOrderId = '';

if ($payment && !empty($payment['razorpay_order_id']) && abs((float)$payment['amount'] - (float)$order['total_amount']) < 0.005) {
    [$code, $resp] = rzp_api('GET', 'orders/' . rawurlencode($payment['razorpay_order_id']));
    if ($code === 200 && ($resp['status'] ?? '') === 'paid') {
        // Paid in another tab: confirm it instead of asking for the money again
        rzp_reconcile_order($orderId, 'customer');
        json_out(['success' => false, 'already_paid' => true, 'message' => 'This order is already paid.',
                  'redirect' => url('payment/payment-success.php?order=' . urlencode($order['order_number']))], 409);
    }
    if ($code === 200 && (int)($resp['amount'] ?? 0) === $amountPaise) {
        $rzpOrderId = $payment['razorpay_order_id'];
        db()->prepare("UPDATE payments SET status = 'pending', failed_at = NULL, updated_at = NOW() WHERE id = ?")->execute([(int)$payment['id']]);
    }
}

if ($rzpOrderId === '') {
    [$code, $resp, $err] = rzp_create_order($amountPaise, $order['order_number'], [
        'order_number' => $order['order_number'],
        'order_id'     => (string)$orderId,
    ]);
    if ($code !== 200 || empty($resp['id'])) {
        $msg = $resp['error']['description'] ?? ($err ?: 'Could not create payment order.');
        json_out(['success' => false, 'message' => $msg, 'gateway_status' => $code], 502);
    }
    $rzpOrderId = $resp['id'];
    if ($payment && empty($payment['razorpay_order_id'])) {
        db()->prepare("UPDATE payments SET razorpay_order_id = ?, status = 'pending', amount = ? WHERE id = ?")
            ->execute([$rzpOrderId, $order['total_amount'], (int)$payment['id']]);
    } else {
        db()->prepare("INSERT INTO payments (order_id, payment_gateway, razorpay_order_id, amount, currency, payment_method, status)
                       VALUES (?, 'razorpay', ?, ?, 'INR', 'razorpay', 'pending')")
            ->execute([$orderId, $rzpOrderId, $order['total_amount']]);
    }
}
db()->prepare("UPDATE orders SET payment_status = 'unpaid' WHERE id = ? AND payment_status = 'failed'")->execute([$orderId]);

json_out([
    'success'           => true,
    'razorpay_order_id' => $rzpOrderId,
    'amount'            => $amountPaise,
    'currency'          => 'INR',
    'key_id'            => rzp_config()['key_id'],
    'order_number'      => $order['order_number'],
]);
