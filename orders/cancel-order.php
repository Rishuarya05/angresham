<?php
/**
 * AngResham — the customer cancels their own order (any time before the courier picks it up).
 * Allowed for: the logged-in owner, the browser that placed it (guest checkout), or a visitor
 * who proved it on Track Order with the order number + the phone number used.
 * All the follow-up (stock, refund, courier, promo code, emails) is in customer_cancel_order().
 */
require_once __DIR__ . '/../config/config.php';

$back = (string)($_POST['back'] ?? '');
$back = preg_match('#^orders/(order-details|track-order)\.php\?[\w=&%.+-]*$#', $back) ? $back : 'orders/track-order.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !verify_csrf($_POST['csrf'] ?? '')) {
    $_SESSION['flash'] = 'Your session expired — please try again.';
    redirect($back);
}

$orderId = (int)($_POST['order_id'] ?? 0);
$stmt = db()->prepare("SELECT o.*, u.phone AS customer_phone FROM orders o JOIN users u ON u.id = o.user_id WHERE o.id = ? LIMIT 1");
$stmt->execute([$orderId]);
$order = $stmt->fetch();

$phone = substr(preg_replace('/\D/', '', (string)($_POST['phone'] ?? '')), -10);
$allowed = $order && (can_view_order($order)
    || (strlen($phone) === 10 && substr(preg_replace('/\D/', '', (string)$order['customer_phone']), -10) === $phone));

if (!$allowed) {
    $_SESSION['flash'] = 'We couldn\'t verify this order. Please log in, or open it from Track Order with your phone number.';
    redirect($back);
}

[$ok, $msg] = customer_cancel_order($orderId, (string)($_POST['reason'] ?? 'Other'));
$_SESSION['flash'] = $msg;
$_SESSION['flash_type'] = $ok ? 'ok' : 'bad';
remember_order($order['order_number']);   // keep showing it to this visitor
redirect($back);
