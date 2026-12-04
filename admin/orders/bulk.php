<?php
/**
 * AngResham — Admin: act on many orders at once (from the Orders list).
 * Every order goes through the same rules as a single update (includes/admin-orders.php +
 * apply_shipment_status), so unpaid online orders are skipped, stock is handled, emails go out.
 */
require_once __DIR__ . '/../../config/config.php';
require_once ROOT_PATH . '/includes/auth.php';
require_once ROOT_PATH . '/includes/shiprocket.php';
require_admin();

$back = 'admin/orders/manage-orders.php' . (!empty($_POST['back']) && preg_match('#^\?[\w=&%.+-]*$#', $_POST['back']) ? $_POST['back'] : '');
// "Next step" on an order page returns to that order
if (($_POST['return_to'] ?? '') === 'order' && count((array)($_POST['ids'] ?? [])) === 1) {
    $back = 'admin/orders/order-details.php?id=' . (int)((array)$_POST['ids'])[0];
}
if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !verify_csrf($_POST['csrf'] ?? '')) {
    $_SESSION['admin_flash'] = ['bad', 'Your session expired — please try again.'];
    redirect($back);
}
$ids = array_values(array_unique(array_filter(array_map('intval', (array)($_POST['ids'] ?? [])))));
$action = (string)($_POST['action'] ?? '');
if (!$ids) { $_SESSION['admin_flash'] = ['warn', 'Tick at least one order first.']; redirect($back); }

$labels = ['processing' => 'marked Packed', 'shipped' => 'marked Shipped', 'delivered' => 'marked Delivered', 'cancelled' => 'cancelled', 'ship' => 'given a shipment'];
if (!isset($labels[$action])) { $_SESSION['admin_flash'] = ['bad', 'Unknown action.']; redirect($back); }

$ok = 0; $skipped = [];
$shipStmt = db()->prepare("SELECT * FROM shipments WHERE order_id = ? ORDER BY id DESC LIMIT 1");
foreach ($ids as $id) {
    $shipStmt->execute([$id]);
    $shipment = $shipStmt->fetch();
    if ($action === 'ship') {
        if ($shipment) { $skipped[] = "#{$id} already has one"; continue; }
        $o = db()->prepare("SELECT o.order_number, o.order_status, o.payment_status, (SELECT payment_gateway FROM payments p WHERE p.order_id = o.id ORDER BY p.id DESC LIMIT 1) gw FROM orders o WHERE o.id = ?");
        $o->execute([$id]); $row = $o->fetch();
        if (!$row || in_array($row['order_status'], ORDER_FINAL_STATUSES, true)) { $skipped[] = ($row['order_number'] ?? "#$id") . ' is closed'; continue; }
        if ($row['gw'] !== 'cod' && $row['payment_status'] !== 'paid') { $skipped[] = $row['order_number'] . ' not paid'; continue; }
        try {
            if (create_shipment_for_order($id)) {
                db()->prepare("UPDATE orders SET order_status = IF(order_status IN ('confirmed'),'processing',order_status) WHERE id = ?")->execute([$id]);
                $ok++;
            } else { $skipped[] = $row['order_number'] . ' (courier refused)'; }
        } catch (Throwable $e) { $skipped[] = $row['order_number'] . ' (' . $e->getMessage() . ')'; }
        continue;
    }
    // Shipped / delivered with a parcel on record → go through the parcel so the customer's timeline updates too.
    if ($shipment && in_array($action, ['shipped', 'delivered'], true)) {
        $o = db()->prepare("SELECT o.order_number, o.payment_status, (SELECT payment_gateway FROM payments p WHERE p.order_id = o.id ORDER BY p.id DESC LIMIT 1) gw, o.order_status FROM orders o WHERE o.id = ?");
        $o->execute([$id]); $row = $o->fetch();
        if (in_array($row['order_status'], ORDER_FINAL_STATUSES, true)) { $skipped[] = $row['order_number'] . ' is closed'; continue; }
        if ($row['gw'] !== 'cod' && $row['payment_status'] !== 'paid') { $skipped[] = $row['order_number'] . ' not paid'; continue; }
        apply_shipment_status($shipment, $action === 'shipped' ? 'in_transit' : 'delivered', null, 'Updated by the store', 'admin');
        $ok++;
        continue;
    }
    [$done, $msg] = admin_change_order_status($id, $action, true, 'admin', 'bulk');
    if ($done && $msg !== '') { $ok++; }
    elseif (!$done) { $skipped[] = preg_replace('/^Order /', '', $msg); }
}
log_activity('bulk', 'store', null, count($ids) . ' orders ' . $labels[$action] . " — {$ok} done" . ($skipped ? ', ' . count($skipped) . ' skipped' : ''), 'admin');
$msg = $ok . ' order' . ($ok === 1 ? '' : 's') . ' ' . $labels[$action] . '.';
if ($skipped) { $msg .= ' Skipped ' . count($skipped) . ': ' . implode('; ', array_slice($skipped, 0, 6)) . (count($skipped) > 6 ? '…' : '') . '.'; }
$_SESSION['admin_flash'] = [$ok ? 'ok' : 'warn', $msg];
redirect($back);
