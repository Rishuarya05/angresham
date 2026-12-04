<?php
/**
 * AngResham — the one place an order's status changes (admin screens, bulk actions,
 * courier webhooks and the automation scheduler all come through here).
 *  - Cancelled / refunded / returned / refund-requested orders are final.
 *  - Online orders must be paid before they can ship.
 *  - Cancelling or returning puts stock back only if the order actually held it.
 *  - A delivered COD order is marked paid (the courier collected the cash).
 *  - A paid online order that is cancelled or comes back gets a refund entry in Returns & Refunds.
 * Returns [bool ok, string message].
 */

const ORDER_FINAL_STATUSES = ['cancelled', 'refunded', 'returned', 'refund_requested'];

function admin_change_order_status(int $orderId, string $status, bool $emailCustomer = true, string $actor = 'admin', string $why = ''): array {
    $allowed = ['pending', 'confirmed', 'processing', 'shipped', 'delivered', 'cancelled', 'returned'];
    if (!in_array($status, $allowed, true)) { return [false, 'Unknown status.']; }
    $o = db()->prepare(
        "SELECT o.*, (SELECT payment_gateway FROM payments p WHERE p.order_id = o.id ORDER BY p.id DESC LIMIT 1) AS gateway
           FROM orders o WHERE o.id = ?"
    );
    $o->execute([$orderId]);
    $order = $o->fetch();
    if (!$order) { return [false, 'Order not found.']; }
    $prev = $order['order_status'];
    if ($status === $prev) { return [true, '']; }
    if (in_array($prev, ORDER_FINAL_STATUSES, true)) {
        return [false, 'Order ' . $order['order_number'] . ' is ' . strtolower(order_status_label($prev)[0]) . ' — that\'s final, so its status can\'t be changed.'];
    }
    if (in_array($status, ['processing', 'shipped', 'delivered'], true) && $order['gateway'] !== 'cod' && $order['payment_status'] !== 'paid') {
        return [false, 'Order ' . $order['order_number'] . ' hasn\'t been paid online yet, so it can\'t be packed, shipped or delivered.'];
    }

    $heldStock  = order_holds_stock($orderId);
    $paidOnline = $order['payment_status'] === 'paid' && $order['gateway'] !== 'cod';
    db()->beginTransaction();
    try {
        $extra = '';
        if ($status === 'delivered') { $extra = ', delivered_at = COALESCE(delivered_at, NOW())'; }
        if ($status === 'cancelled') { $extra = ', cancelled_at = COALESCE(cancelled_at, NOW())'; }
        db()->prepare("UPDATE orders SET order_status = ?{$extra} WHERE id = ?")->execute([$status, $orderId]);
        $itemStatus = ['cancelled' => 'cancelled', 'delivered' => 'delivered', 'shipped' => 'shipped', 'returned' => 'returned'][$status] ?? 'confirmed';
        db()->prepare("UPDATE order_items SET item_status = ? WHERE order_id = ? AND item_status NOT IN ('cancelled','refunded')")->execute([$itemStatus, $orderId]);

        if ($status === 'delivered' && $order['gateway'] === 'cod' && $order['payment_status'] !== 'paid') {
            db()->prepare("UPDATE orders SET payment_status = 'paid' WHERE id = ?")->execute([$orderId]);
            db()->prepare("UPDATE payments SET status = 'captured', paid_at = COALESCE(paid_at, NOW()) WHERE order_id = ? AND payment_gateway = 'cod'")->execute([$orderId]);
        }
        if (in_array($status, ['cancelled', 'returned'], true) && $paidOnline) {
            $has = db()->prepare("SELECT 1 FROM refund_requests WHERE order_id = ? AND status IN ('requested','approved','processing') LIMIT 1");
            $has->execute([$orderId]);
            if (!$has->fetchColumn()) {
                $pay = db()->prepare("SELECT id FROM payments WHERE order_id = ? ORDER BY id DESC LIMIT 1");
                $pay->execute([$orderId]);
                db()->prepare("INSERT INTO refund_requests (order_id, user_id, payment_id, reason, refund_amount, status, requested_at) VALUES (?, ?, ?, ?, ?, 'approved', NOW())")
                    ->execute([$orderId, (int)$order['user_id'], $pay->fetchColumn() ?: null,
                               $status === 'returned' ? 'Parcel returned to store' : ($actor === 'customer' ? 'Cancelled by customer' : 'Order cancelled by store'), $order['total_amount']]);
            }
        }
        db()->commit();
    } catch (Throwable $e) {
        if (db()->inTransaction()) { db()->rollBack(); }
        return [false, 'Could not update order ' . $order['order_number'] . ': ' . $e->getMessage()];
    }

    $msg = 'Order ' . $order['order_number'] . ' marked ' . order_status_label($status)[0] . '.';
    if (in_array($status, ['cancelled', 'returned'], true) && $heldStock) { restock_order($orderId); $msg .= ' Stock put back.'; }
    if (in_array($status, ['cancelled', 'returned'], true) && $paidOnline) { $msg .= ' Refund queued in Returns & Refunds.'; }
    if ($status === 'delivered' && $order['gateway'] === 'cod' && $order['payment_status'] !== 'paid') { $msg .= ' COD payment marked collected.'; }

    $notes = [
        'shipped'   => ['Your order is on its way', '<p>Your sarees have been packed with care and handed to our courier. You can follow the journey from the link below.</p>'],
        'delivered' => ['Your order has been delivered', '<p>We hope you love your new saree! You can now review it on its product page — your words help other shoppers.</p>'],
        'cancelled' => ['Your order has been cancelled', '<p>Your order has been cancelled. If you paid online, any refund due will be processed to your original payment method.</p>'],
    ];
    if ($emailCustomer && isset($notes[$status])) { send_order_status_email($orderId, $notes[$status][0], $notes[$status][1]); $msg .= ' Customer emailed.'; }
    if (function_exists('log_activity')) {
        log_activity('order_status', 'order', $orderId, order_status_label($prev)[0] . ' → ' . order_status_label($status)[0] . ($why !== '' ? ' (' . $why . ')' : ''), $actor);
    }
    return [true, $msg];
}
