<?php
/** AngResham — Customer return request (within the return window after delivery). */
require_once __DIR__ . '/../config/config.php';
require_once ROOT_PATH . '/includes/auth.php';
require_login('orders/my-orders.php');

$uid     = (int)$_SESSION['user_id'];
$orderId = (int)($_POST['order_id'] ?? 0);

$stmt = db()->prepare("SELECT * FROM orders WHERE id = ? AND user_id = ? LIMIT 1");
$stmt->execute([$orderId, $uid]);
$order = $stmt->fetch();
if (!$order) { redirect('orders/my-orders.php'); }
$back = 'orders/order-details.php?order=' . urlencode($order['order_number']);

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !verify_csrf($_POST['csrf'] ?? '')) { redirect($back); }

$reason = trim((string)($_POST['reason'] ?? ''));
$desc   = trim((string)($_POST['description'] ?? ''));
$open   = db()->prepare("SELECT 1 FROM refund_requests WHERE order_id = ? AND status NOT IN ('rejected','cancelled') LIMIT 1");
$open->execute([$orderId]);
$deliveredTs = !empty($order['delivered_at']) ? strtotime($order['delivered_at']) : 0;

if ($order['order_status'] !== 'delivered' || !$deliveredTs || time() > $deliveredTs + return_window_days() * 86400) {
    $_SESSION['flash'] = 'The return window for this order has closed. Please contact us if you need help.';
} elseif ($open->fetchColumn()) {
    $_SESSION['flash'] = 'A return request for this order is already being handled.';
} elseif (!in_array($reason, return_reasons(), true)) {
    $_SESSION['flash'] = 'Please choose a reason for the return.';
} else {
    $pay = db()->prepare("SELECT id FROM payments WHERE order_id = ? ORDER BY (status = 'captured') DESC, id DESC LIMIT 1");
    $pay->execute([$orderId]);
    db()->beginTransaction();
    db()->prepare(
        "INSERT INTO refund_requests (order_id, user_id, payment_id, reason, description, refund_amount, status)
         VALUES (?, ?, ?, ?, ?, ?, 'requested')"
    )->execute([$orderId, $uid, $pay->fetchColumn() ?: null, $reason, mb_substr($desc, 0, 2000) ?: null, $order['total_amount']]);
    db()->prepare("UPDATE orders SET order_status = 'return_requested' WHERE id = ?")->execute([$orderId]);
    db()->commit();

    send_order_status_email($orderId, 'We\'ve received your return request',
        '<p>Thank you for letting us know. Our team will review your request (reason: ' . e($reason) . ') and get back to you within 2 business days with pickup details.</p>');
    $store = get_setting('support_email', '');
    if (filter_var($store, FILTER_VALIDATE_EMAIL)) {
        send_mail($store, 'AngResham', 'Return requested — ' . $order['order_number'],
            mail_layout('Return requested', '<p>Order <b>' . e($order['order_number']) . '</b> · ' . e($reason) . '</p><p>' . nl2br(e($desc)) . '</p>',
                'Review in admin', abs_url('admin/returns/index.php')));
    }
    $_SESSION['flash'] = 'Your return request has been sent. We\'ll be in touch shortly.';
}
redirect($back);
