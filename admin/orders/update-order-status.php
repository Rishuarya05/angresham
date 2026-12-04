<?php
/** AngResham — Admin: change an order's status, or save its private note. Rules live in includes/admin-orders.php. */
require_once __DIR__ . '/../../config/config.php';
require_once ROOT_PATH . '/includes/auth.php';
require_once ROOT_PATH . '/includes/admin-orders.php';
require_admin();

$orderId = (int)($_POST['order_id'] ?? 0);
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $orderId > 0) {
    if (!verify_csrf($_POST['csrf'] ?? '')) {
        $_SESSION['admin_flash'] = ['bad', 'Your session expired — please try again.'];
    } elseif (isset($_POST['save_note'])) {
        db()->prepare("UPDATE orders SET admin_note = ? WHERE id = ?")->execute([trim((string)($_POST['admin_note'] ?? '')) ?: null, $orderId]);
        $_SESSION['admin_flash'] = ['ok', 'Private note saved.'];
    } else {
        [$ok, $msg] = admin_change_order_status($orderId, (string)($_POST['status'] ?? ''));
        if ($msg !== '') { $_SESSION['admin_flash'] = [$ok ? 'ok' : 'bad', $msg]; }
    }
}
redirect('admin/orders/order-details.php?id=' . $orderId);
