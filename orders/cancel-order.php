<?php
/**
 * AngResham — the customer cancels their own order (any time before the courier picks it up).
 * Allowed only through can_view_order(): the logged-in owner, the browser that placed it (guest
 * checkout), or a browser that proved it on Track Order with the order number + phone number
 * (track-order.php remembers the order then). A phone number alone is never enough here.
 * All the follow-up (stock, refund, courier, promo code, emails) is in customer_cancel_order().
 */
require_once __DIR__ . '/../config/config.php';

$back = (string)($_POST['back'] ?? '');
$back = preg_match('#^orders/(order-details|track-order)\.php\?[\w=&%.+-]*$#', $back) ? $back : 'orders/track-order.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !verify_csrf($_POST['csrf'] ?? '')) {
    $_SESSION['flash'] = 'Your session expired — please try again.';
    redirect($back);
}

if (rate_limit_hit('cancel', client_ip(), 10, 3600) > 0) {
    $_SESSION['flash'] = 'Too many tries — please wait a while and try again.';
    $_SESSION['flash_type'] = 'bad';
    redirect($back);
}

$orderId = (int)($_POST['order_id'] ?? 0);
$stmt = db()->prepare("SELECT * FROM orders WHERE id = ? LIMIT 1");
$stmt->execute([$orderId]);
$order = $stmt->fetch();

if (!$order || !can_view_order($order)) {
    $_SESSION['flash'] = 'We couldn\'t verify this order. Please log in, or open it from Track Order with your order number and phone number.';
    $_SESSION['flash_type'] = 'bad';
    redirect($back);
}

[$ok, $msg] = customer_cancel_order($orderId, (string)($_POST['reason'] ?? 'Other'));
$_SESSION['flash'] = $msg;
$_SESSION['flash_type'] = $ok ? 'ok' : 'bad';
redirect($back);
