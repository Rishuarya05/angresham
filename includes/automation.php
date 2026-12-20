<?php
/**
 * AngResham — store automation.
 *
 * Event hooks (run the moment something happens):
 *   finalize_paid_order()   online payment confirmed (browser OR Razorpay webhook) → confirm, take stock,
 *                            empty cart, redeem promo, email, book courier, low-stock check
 *   on_order_placed()        COD order placed → book courier, low-stock check
 *   apply_shipment_status()  parcel moved (manual update, Shiprocket webhook, tracking sync, bulk) →
 *                            shipment + timeline + order status (shipped / delivered / returned)
 *   low_stock_check_order()  a sale pushed a saree to/below the low-stock line → one email to the store
 *
 * Scheduled jobs (run_automations(), every ~10 minutes via cron/tick.php or Task Scheduler → cron/run.php):
 *   cancel unpaid online orders · payment reminder · auto-deliver stale manual shipments ·
 *   review requests · abandoned-cart reminders · Shiprocket tracking sync · daily summary email
 *
 * Everything it does is written to activity_log (also used so no email is sent twice).
 * Switches live in Admin → Settings → Automation.
 */
require_once __DIR__ . '/admin-orders.php';

/* =========================================================================
 * Small helpers
 * ========================================================================= */

function log_activity(string $action, ?string $refType, ?int $refId, string $message = '', string $actor = 'system'): void {
    try {
        db()->prepare("INSERT INTO activity_log (actor, action, ref_type, ref_id, message) VALUES (?,?,?,?,?)")
            ->execute([$actor, $action, $refType, $refId, mb_substr($message, 0, 500)]);
    } catch (Throwable $e) { /* table missing on an old install — never break the request */ }
}

/** Has this action already been done for this record (optionally: since a moment)? */
function activity_done(string $action, string $refType, int $refId, ?string $since = null): bool {
    try {
        $sql = "SELECT 1 FROM activity_log WHERE action = ? AND ref_type = ? AND ref_id = ?" . ($since ? " AND created_at >= ?" : '') . " LIMIT 1";
        $s = db()->prepare($sql);
        $s->execute($since ? [$action, $refType, $refId, $since] : [$action, $refType, $refId]);
        return (bool)$s->fetchColumn();
    } catch (Throwable $e) { return false; }
}

function auto_on(string $key, bool $default = true): bool {
    return get_setting($key, $default ? 'true' : 'false') !== 'false';
}
function auto_num(string $key, int $default): int {
    return max(0, (int)get_setting($key, (string)$default));
}

/** Where store notifications go: the support email, else the first active admin. */
function store_notify_email(): string {
    $e = trim((string)get_setting('support_email', ''));
    if ($e !== '' && filter_var($e, FILTER_VALIDATE_EMAIL)) { return $e; }
    try { return (string)db()->query("SELECT email FROM admin_users WHERE status = 'active' ORDER BY id LIMIT 1")->fetchColumn(); }
    catch (Throwable $e) { return ''; }
}

function load_shiprocket(): void { require_once ROOT_PATH . '/includes/shiprocket.php'; }

/* =========================================================================
 * Event hooks
 * ========================================================================= */

/**
 * An online payment was confirmed (verify-payment.php, the Razorpay webhook or the payment check — whichever
 * arrives first). Idempotent: later callers find the order already paid and do nothing.
 *  - The sarees are locked and counted first. If someone else bought the last piece meanwhile, the order is
 *    cancelled and the money sent straight back, instead of selling a saree that isn't there.
 *  - Paid after the order was cancelled, or paid twice (two tabs): that payment is sent back too.
 * $paymentRowId = the payments row of this attempt (an order can have several). Returns true when this call did the work.
 */
function finalize_paid_order(int $orderId, ?string $rzpPaymentId = null, ?string $rzpSignature = null, string $actor = 'customer', ?int $paymentRowId = null): bool {
    $short = false; $late = false; $extra = false; $couponOver = null;
    db()->beginTransaction();
    try {
        // lock the order so the browser and the webhook can't both finalize
        $o = db()->prepare("SELECT * FROM orders WHERE id = ? FOR UPDATE");
        $o->execute([$orderId]);
        $order = $o->fetch();
        if (!$order) { db()->rollBack(); return false; }

        $s = db()->prepare("SELECT * FROM payments WHERE order_id = ? AND payment_gateway = 'razorpay' ORDER BY id DESC");
        $s->execute([$orderId]);
        $rows = $s->fetchAll();
        $row  = null;
        foreach ($rows as $r) {
            if ($paymentRowId ? (int)$r['id'] === $paymentRowId : $row === null) { $row = $r; }
        }

        if (in_array($order['payment_status'], ['paid', 'refunded', 'partial_refund'], true)) {
            $known = !$rzpPaymentId || array_filter($rows, fn($r) => $r['razorpay_payment_id'] === $rzpPaymentId && in_array($r['status'], ['captured', 'refunded'], true));
            if ($known || !$row) { db()->rollBack(); return false; }
            $extra = true;                               // a second, different payment for an order that is already paid
            if (in_array($row['status'], ['captured', 'refunded'], true)) {
                db()->prepare("INSERT INTO payments (order_id, payment_gateway, razorpay_order_id, amount, currency, payment_method, status) VALUES (?, 'razorpay', ?, ?, ?, 'razorpay', 'pending')")
                    ->execute([$orderId, $row['razorpay_order_id'], $row['amount'], $row['currency']]);
                $row['id'] = (int)db()->lastInsertId();
            }
        }
        if ($row) {
            db()->prepare("UPDATE payments SET status = 'captured', razorpay_payment_id = COALESCE(?, razorpay_payment_id),
                                  razorpay_signature = COALESCE(?, razorpay_signature), paid_at = COALESCE(paid_at, NOW()), failed_at = NULL WHERE id = ?")
                ->execute([$rzpPaymentId, $rzpSignature, (int)$row['id']]);
        }
        if (!$extra) {
            $late = $order['order_status'] === 'cancelled';
            if (!$late) {
                $need = db()->prepare("SELECT product_id, SUM(quantity) AS qty FROM order_items WHERE order_id = ? GROUP BY product_id ORDER BY product_id");
                $need->execute([$orderId]);
                $lock = db()->prepare("SELECT stock_quantity FROM products WHERE id = ? FOR UPDATE");
                foreach ($need->fetchAll() as $n) {
                    $lock->execute([(int)$n['product_id']]);
                    $have = $lock->fetchColumn();
                    $lock->closeCursor();
                    if ($have === false || (int)$have < (int)$n['qty']) { $short = true; }
                }
            }
            if ($late || $short) {
                db()->prepare("UPDATE orders SET payment_status = 'paid', order_status = 'cancelled', cancelled_at = COALESCE(cancelled_at, NOW()) WHERE id = ?")->execute([$orderId]);
                db()->prepare("UPDATE order_items SET item_status = 'cancelled' WHERE order_id = ?")->execute([$orderId]);
                db()->prepare("INSERT INTO refund_requests (order_id, user_id, payment_id, reason, refund_amount, status, requested_at) VALUES (?, ?, ?, ?, ?, 'approved', NOW())")
                    ->execute([$orderId, (int)$order['user_id'], $row ? (int)$row['id'] : null, $short ? 'Sold out before the payment arrived' : 'Paid after the order was cancelled', $order['total_amount']]);
            } else {
                db()->prepare("UPDATE orders SET payment_status = 'paid', order_status = IF(order_status = 'pending', 'confirmed', order_status) WHERE id = ?")->execute([$orderId]);
                db()->prepare("UPDATE order_items SET item_status = 'confirmed' WHERE order_id = ? AND item_status = 'pending'")->execute([$orderId]);
                reduce_stock_for_order($orderId);
                db()->prepare("DELETE FROM cart WHERE user_id = ?")->execute([(int)$order['user_id']]);
                if (!empty($order['coupon_id'])) {
                    // Counted under a row lock; two payments landing at the same moment can still pass a limited
                    // code's last use. The customer has paid, so the order stands; the extra use is logged.
                    $cp = db()->prepare("SELECT code, usage_limit, used_count FROM coupons WHERE id = ? FOR UPDATE");
                    $cp->execute([(int)$order['coupon_id']]);
                    $cpRow = $cp->fetch();
                    db()->prepare("UPDATE coupons SET used_count = used_count + 1 WHERE id = ?")->execute([(int)$order['coupon_id']]);
                    if ($cpRow && $cpRow['usage_limit'] !== null && (int)$cpRow['used_count'] >= (int)$cpRow['usage_limit']) {
                        $couponOver = $cpRow['code'];
                    }
                }
                ensure_invoice_number($orderId);
            }
        }
        db()->commit();
    } catch (Throwable $e) {
        if (db()->inTransaction()) { db()->rollBack(); }
        throw $e;
    }

    if ($extra) {
        log_activity('duplicate_payment', 'order', $orderId, 'Paid a second time — sending the extra payment back', 'system');
        auto_refund_payment((int)$row['id']);
        return false;
    }
    $by = ['webhook' => ' by Razorpay webhook', 'system' => ' by the payment check'][$actor] ?? '';
    log_activity('payment_confirmed', 'order', $orderId, 'Online payment confirmed' . $by, $actor);
    if ($couponOver) {
        log_activity('coupon_over_limit', 'order', $orderId, 'Promo code ' . $couponOver . ' went one use past its limit (two payments at the same moment) — the order was kept', 'system');
    }
    if ($late || $short) {
        log_activity($short ? 'sold_out_refund' : 'late_payment_refund', 'order', $orderId,
            $short ? 'The last piece was bought by someone else first — order cancelled, refund started' : 'Payment arrived after the order was cancelled — refund started', 'system');
        if ($short) {
            send_order_status_email($orderId, 'We\'re so sorry — your saree was just sold',
                '<p>Another customer bought the last piece moments before your payment reached us, so we couldn\'t keep it for you. Your order is cancelled and the full amount is being sent back to your original payment method.</p>');
        }
        if ($row) { auto_refund_payment((int)$row['id']); }
        return true;
    }
    try {
        store_order_tax($orderId);
        send_order_emails($orderId);
        low_stock_check_order($orderId);
        auto_book_shipment($orderId);
    } catch (Throwable $e) {
        log_activity('automation_error', 'order', $orderId, 'After-payment steps: ' . $e->getMessage());
    }
    return true;
}

/** How much of a captured payment hasn't been refunded yet. */
function payment_refundable(array $pay): float {
    if (($pay['status'] ?? '') !== 'captured') { return 0.0; }
    $done = 0.0;
    if (db_has_table('payment_refunds')) {
        $s = db()->prepare("SELECT COALESCE(SUM(amount), 0) FROM payment_refunds WHERE payment_id = ?");
        $s->execute([(int)$pay['id']]);
        $done = (float)$s->fetchColumn();
    }
    return max(0.0, round((float)$pay['amount'] - $done, 2));
}

/** The payment that counts for an order: the captured one, else a refunded one, else the latest try. */
function order_main_payment(int $orderId): ?array {
    $s = db()->prepare("SELECT * FROM payments WHERE order_id = ? ORDER BY (status = 'captured') DESC, (status = 'refunded') DESC, id DESC LIMIT 1");
    $s->execute([$orderId]);
    return $s->fetch() ?: null;
}

/**
 * Send everything that is left of a payment back through Razorpay, without waiting for the admin.
 * If Razorpay refuses, the store gets an email and the refund stays open in Returns & refunds.
 */
function auto_refund_payment(int $paymentRowId): bool {
    require_once ROOT_PATH . '/includes/razorpay.php';
    $s = db()->prepare("SELECT p.*, o.order_number FROM payments p JOIN orders o ON o.id = p.order_id WHERE p.id = ?");
    $s->execute([$paymentRowId]);
    $pay  = $s->fetch();
    $left = $pay ? payment_refundable($pay) : 0.0;
    if (!$pay || empty($pay['razorpay_payment_id']) || $left <= 0) { return false; }
    // Razorpay knows exactly how much of this payment is still with us
    [$c, $rp] = rzp_api('GET', 'payments/' . rawurlencode($pay['razorpay_payment_id']));
    if ($c === 200 && isset($rp['amount'])) { $left = min($left, max(0, ((int)$rp['amount'] - (int)($rp['amount_refunded'] ?? 0)) / 100)); }
    if ($left <= 0) { return false; }
    [$code, $resp, $err] = rzp_api('POST', 'payments/' . rawurlencode($pay['razorpay_payment_id']) . '/refund', ['amount' => (int)round($left * 100)]);
    if ($code === 200 && !empty($resp['id'])) {
        mark_order_refunded((int)$pay['order_id'], (string)$resp['id'], ($resp['amount'] ?? 0) / 100, false, 'system', $paymentRowId);
        return true;
    }
    $why = $resp['error']['description'] ?? ($err ?: 'no answer from Razorpay');
    log_activity('refund_failed', 'order', (int)$pay['order_id'], 'Automatic refund of ' . money($left) . ' failed: ' . $why, 'system');
    $to = store_notify_email();
    if ($to !== '') {
        send_mail($to, 'AngResham', 'ACTION NEEDED: refund ' . money($left) . ' for order ' . $pay['order_number'], mail_layout('A refund needs you',
            '<p>Order <b>' . e($pay['order_number']) . '</b> must be refunded (' . e(money($left)) . ', payment <b>' . e($pay['razorpay_payment_id']) . '</b>), but the automatic refund didn\'t go through.</p>'
            . '<p><b>Reason:</b> ' . e($why) . '</p><p>Refund it from the order page, or in your Razorpay dashboard.</p>',
            'Open the order', abs_url('admin/orders/order-details.php?id=' . (int)$pay['order_id'])));
    }
    return false;
}

/**
 * Money went back to the customer through Razorpay (admin "Refund" button, an automatic refund or the refund.processed
 * webhook). Counted once per refund id; several partial refunds add up. Once everything is back: closes open refund
 * requests and puts stock back when the saree never left (confirmed / packed) or is coming back on a return request.
 */
function mark_order_refunded(int $orderId, string $refundId, float $amount, bool $partial, string $actor = 'admin', ?int $paymentRowId = null): bool {
    $pay = null;
    if ($paymentRowId) {
        $p = db()->prepare("SELECT * FROM payments WHERE id = ? AND order_id = ?");
        $p->execute([$paymentRowId, $orderId]);
        $pay = $p->fetch() ?: null;
    }
    $pay = $pay ?: order_main_payment($orderId);
    if (!$pay || $pay['refund_id'] === $refundId) { return false; }
    if (db_has_table('payment_refunds')) {
        $ins = db()->prepare("INSERT IGNORE INTO payment_refunds (payment_id, refund_id, amount) VALUES (?, ?, ?)");
        $ins->execute([(int)$pay['id'], $refundId, $amount]);
        if ($ins->rowCount() === 0) { return false; }            // the webhook repeating what we already know
        $partial = payment_refundable(['status' => 'captured'] + $pay) > 0.009;
    }
    db()->prepare("UPDATE payments SET status = ?, refund_id = ? WHERE id = ?")->execute([$partial ? 'captured' : 'refunded', $refundId, (int)$pay['id']]);

    // An extra payment (the order was paid twice) goes back without touching the order itself
    $other = db()->prepare("SELECT 1 FROM payments WHERE order_id = ? AND id <> ? AND status = 'captured' LIMIT 1");
    $other->execute([$orderId, (int)$pay['id']]);
    if ($other->fetchColumn()) {
        send_order_status_email($orderId, 'We\'ve returned your extra payment',
            '<p>This order was paid twice. We\'ve sent the extra <b>' . e(money($amount)) . '</b> back to your original payment method — it usually shows within 5–7 working days. Your order itself isn\'t affected.</p>');
        log_activity('refund', 'order', $orderId, 'Extra payment refunded ' . money($amount), $actor);
        return true;
    }

    $o = db()->prepare("SELECT order_status FROM orders WHERE id = ?");
    $o->execute([$orderId]);
    $prev = (string)$o->fetchColumn();
    $open = db()->prepare("SELECT COUNT(*) FROM refund_requests WHERE order_id = ? AND status IN ('requested','approved','processing')");
    $open->execute([$orderId]);
    $hasOpen = (int)$open->fetchColumn() > 0;
    $restock = !$partial && order_holds_stock($orderId)
        && (in_array($prev, ['confirmed', 'processing'], true) || (in_array($prev, ['delivered', 'return_requested'], true) && $hasOpen));

    db()->prepare("UPDATE orders SET payment_status = ?, order_status = IF(?, order_status, 'refunded') WHERE id = ?")
        ->execute([$partial ? 'partial_refund' : 'refunded', $partial ? 1 : 0, $orderId]);
    if ($hasOpen) {
        db()->prepare("UPDATE refund_requests SET status = 'refunded', refund_amount = ?, processed_at = NOW() WHERE order_id = ? AND status IN ('requested','approved','processing')")
            ->execute([$amount, $orderId]);
    } else {
        db()->prepare("INSERT INTO refund_requests (order_id, user_id, payment_id, reason, refund_amount, status, processed_at)
                       SELECT id, user_id, ?, 'Refunded by store', ?, 'refunded', NOW() FROM orders WHERE id = ?")
            ->execute([(int)$pay['id'], $amount, $orderId]);
    }
    if ($restock) { restock_order($orderId); }
    send_order_status_email($orderId, 'Your refund has been processed',
        '<p>We\'ve refunded <b>' . e(money($amount)) . '</b> to your original payment method. Bank and UPI refunds usually show within 5–7 working days.</p>');
    log_activity('refund', 'order', $orderId, 'Refunded ' . money($amount) . ($partial ? ' (partial)' : '') . ($restock ? ' · stock put back' : ''), $actor);
    return true;
}

/* =========================================================================
 * Customer cancellation
 * ========================================================================= */

/** Reasons offered to the customer when they cancel. */
function cancel_reasons(): array {
    return ['Ordered by mistake', 'Want to change the saree / colour', 'Want to change the address or phone', 'Found a better price elsewhere', 'Delivery is taking too long', 'Other'];
}

/** A customer may cancel until the parcel has been picked up by the courier. */
function customer_can_cancel(array $order, $shipment = null): bool {
    if (!in_array($order['order_status'], ['pending', 'confirmed', 'processing'], true)) { return false; }
    $st = is_array($shipment) ? (string)$shipment['status'] : '';
    return $st === '' || in_array($st, ['pending', 'pickup_scheduled', 'cancelled'], true);
}

/** The owner pressed "Mark the store as live" (Launch checklist): destructive clean-up tools are locked from then on. */
function store_launched(): bool {
    return trim((string)get_setting('store_launched', '')) !== '';
}

/** The order was called off before it ever reached the customer (cancelled, or refunded without a delivery). */
function order_called_off(array $order): bool {
    $st = (string)($order['order_status'] ?? '');
    return $st === 'cancelled' || ($st === 'refunded' && empty($order['delivered_at']));
}

/** A tax invoice exists once the order is confirmed or paid — never for an order that was called off. */
function invoice_available(array $order): bool {
    if (order_called_off($order)) { return false; }
    return ($order['order_status'] ?? '') !== 'pending' || ($order['payment_status'] ?? '') === 'paid';
}

/** "Track order" only makes sense while there is (or was) a parcel on its way. */
function order_trackable(array $order): bool {
    return !order_called_off($order);
}

/**
 * Cancel an order on the customer's behalf: stock back (if it was held), refund queued for online
 * payments, courier booking cancelled, promo code use returned, customer + store emailed, logged.
 * Returns [bool ok, string message for the customer].
 */
function customer_cancel_order(int $orderId, string $reason): array {
    $o = db()->prepare("SELECT o.*, (SELECT payment_gateway FROM payments p WHERE p.order_id = o.id ORDER BY p.id DESC LIMIT 1) AS gateway FROM orders o WHERE o.id = ?");
    $o->execute([$orderId]);
    $order = $o->fetch();
    if (!$order) { return [false, 'We couldn\'t find that order.']; }
    $sh = db()->prepare("SELECT * FROM shipments WHERE order_id = ? ORDER BY id DESC LIMIT 1");
    $sh->execute([$orderId]);
    $shipment = $sh->fetch() ?: null;
    if ($order['order_status'] === 'cancelled') { return [true, 'This order is already cancelled.']; }
    if (!customer_can_cancel($order, $shipment)) {
        return [false, 'This order has already been handed to the courier, so it can\'t be cancelled now. Once it arrives you can request a return from this page.'];
    }
    $reason = in_array($reason, cancel_reasons(), true) ? $reason : 'Other';
    $isCod  = $order['gateway'] === 'cod';
    $paid   = order_paid($order);
    $back   = $paid ? order_refund_due($order) : 0.0;
    $couponCounted = !empty($order['coupon_id']) && ($isCod || $paid);

    [$ok, $msg] = admin_change_order_status($orderId, 'cancelled', true, 'customer', 'customer: ' . strtolower($reason));
    if (!$ok) { return [false, 'We couldn\'t cancel this order — please contact us and we\'ll sort it out.']; }

    // Courier booking: cancel it so nobody turns up for a pickup.
    if ($shipment && $shipment['status'] !== 'cancelled') {
        load_shiprocket();
        if (sr_active() && !empty($shipment['shiprocket_order_id']) && ($token = sr_token())) {
            try { sr_api('POST', 'orders/cancel', ['ids' => [(int)$shipment['shiprocket_order_id']]], $token); } catch (Throwable $e) {}
        }
        db()->prepare("UPDATE shipments SET status = 'cancelled' WHERE id = ?")->execute([(int)$shipment['id']]);
        db()->prepare("INSERT INTO tracking_events (shipment_id, status, message, event_time) VALUES (?, 'Cancelled', 'Order cancelled by the customer', NOW())")->execute([(int)$shipment['id']]);
    }
    if ($couponCounted) {
        db()->prepare("UPDATE coupons SET used_count = GREATEST(used_count - 1, 0) WHERE id = ?")->execute([(int)$order['coupon_id']]);
    }
    db()->prepare("UPDATE orders SET admin_note = CONCAT(COALESCE(admin_note, ''), IF(admin_note IS NULL OR admin_note = '', '', '\n'), ?) WHERE id = ?")
        ->execute(['Cancelled by customer on ' . date('d M Y, h:i A') . ' — ' . $reason, $orderId]);

    // Paid online: send the money back straight away (our policy promises the refund starts within a working day).
    // If Razorpay refuses, auto_refund_payment() emails the store and the refund stays open in Returns & Refunds.
    $refunded = false;
    if ($paid && !$isCod) {
        $pay = order_main_payment($orderId);
        if ($pay && $pay['payment_gateway'] === 'razorpay' && $pay['status'] === 'captured') {
            try { $refunded = auto_refund_payment((int)$pay['id']); } catch (Throwable $e) {
                log_activity('refund_failed', 'order', $orderId, 'Automatic refund after cancel failed: ' . $e->getMessage(), 'system');
            }
        }
    }

    $to = store_notify_email();
    if ($to !== '') {
        send_mail($to, 'AngResham', 'Order ' . $order['order_number'] . ' cancelled by the customer', mail_layout(
            'Order cancelled by the customer',
            '<p>Order <b>' . e($order['order_number']) . '</b> (' . e(money($order['total_amount'])) . ') was cancelled by the customer.</p><p><b>Reason:</b> ' . e($reason) . '</p>'
            . ($paid && !$isCod
                ? ($refunded ? '<p>The online payment (' . e(money($back)) . ') was refunded automatically through Razorpay.</p>'
                             : '<p style="color:#A3610F"><b>A refund is waiting</b> in Returns &amp; Refunds — the automatic refund didn\'t go through, please refund it there.</p>')
                : '<p>Nothing to refund. Stock has been put back.</p>'),
            'Open the order', abs_url('admin/orders/order-details.php?id=' . $orderId)));
    }

    if ($paid && !$isCod) {
        return [true, 'Your order has been cancelled. Your refund of ' . money($back) . ' will go back to your original payment method — it usually shows within 5–7 working days.'];
    }
    if ($isCod) { return [true, 'Your order has been cancelled. Nothing to pay — it was Cash on Delivery.']; }
    return [true, 'Your order has been cancelled. You haven\'t been charged.'];
}

/** A COD order was just placed (stock already reserved). */
function on_order_placed(int $orderId, bool $isCod): void {
    // Never let an automation hiccup turn a saved order into a "could not place your order" error.
    try {
        log_activity('order_placed', 'order', $orderId, $isCod ? 'Cash on Delivery order placed' : 'Order placed — waiting for online payment', 'customer');
        if ($isCod) {
            low_stock_check_order($orderId);
            auto_book_shipment($orderId);
        }
    } catch (Throwable $e) {
        log_activity('automation_error', 'order', $orderId, 'After-order steps: ' . $e->getMessage());
    }
}

/**
 * The order was confirmed on Razorpay's signature alone because Razorpay didn't answer the capture
 * check (verify-payment.php logs 'payment_unchecked'). True until the payment check job, a webhook
 * or the admin has seen the money as captured ('payment_checked').
 */
function order_payment_unchecked(int $orderId): bool {
    try {
        $s = db()->prepare("SELECT action FROM activity_log WHERE ref_type = 'order' AND ref_id = ? AND action IN ('payment_unchecked', 'payment_checked') ORDER BY id DESC LIMIT 1");
        $s->execute([$orderId]);
        return $s->fetchColumn() === 'payment_unchecked';
    } catch (Throwable $e) { return false; }
}

/** Book the courier automatically when Shiprocket is connected and the switch is on. */
function auto_book_shipment(int $orderId): ?int {
    load_shiprocket();
    if (!auto_on('auto_book_shipment') || !sr_active()) { return null; }
    if (order_payment_unchecked($orderId)) {
        log_activity('shipment_held', 'order', $orderId, 'Courier not booked automatically: confirm the payment shows "captured" in Razorpay first', 'system');
        return null;
    }
    try {
        $id = create_shipment_for_order($orderId);
        if ($id) {
            db()->prepare("UPDATE orders SET order_status = IF(order_status IN ('confirmed'),'processing',order_status) WHERE id = ?")->execute([$orderId]);
            log_activity('shipment_booked', 'order', $orderId, 'Courier booked automatically on Shiprocket', 'system');
        }
        return $id;
    } catch (Throwable $e) {
        log_activity('shipment_failed', 'order', $orderId, 'Automatic courier booking failed: ' . $e->getMessage(), 'system');
        return null;
    }
}

/**
 * After a sale: email the store once when a saree drops to (or below) the low-stock line,
 * and again if it sells out. Restocking re-arms the alert.
 */
function low_stock_check_order(int $orderId): void {
    if (!auto_on('auto_low_stock_email')) { return; }
    $thr = auto_num('low_stock_threshold', 3);
    $s = db()->prepare(
        "SELECT p.id, p.name, p.sku, p.stock_quantity, SUM(oi.quantity) AS sold
           FROM order_items oi JOIN products p ON p.id = oi.product_id
          WHERE oi.order_id = ? GROUP BY p.id"
    );
    $s->execute([$orderId]);
    $hits = [];
    foreach ($s->fetchAll() as $p) {
        $now = (int)$p['stock_quantity']; $before = $now + (int)$p['sold'];
        $soldOut  = $now <= 0 && $before > 0;
        $crossed  = $now <= $thr && $before > $thr;
        if ($soldOut || $crossed) { $hits[] = $p + ['sold_out' => $soldOut]; }
    }
    if (!$hits) { return; }
    $to = store_notify_email();
    $rows = '';
    foreach ($hits as $p) {
        $rows .= '<tr><td style="padding:8px 0;border-bottom:1px solid #ECDFCD;">' . e($p['name']) . ($p['sku'] ? ' <span style="color:#8A6E72">(' . e($p['sku']) . ')</span>' : '') . '</td>'
               . '<td style="padding:8px 0;border-bottom:1px solid #ECDFCD;text-align:right;font-weight:bold;color:' . ($p['sold_out'] ? '#B3324A' : '#A3610F') . '">'
               . ($p['sold_out'] ? 'Sold out' : (int)$p['stock_quantity'] . ' left') . '</td></tr>';
        log_activity($p['sold_out'] ? 'sold_out' : 'low_stock', 'product', (int)$p['id'], $p['name'] . ($p['sold_out'] ? ' sold out' : ' down to ' . (int)$p['stock_quantity']), 'system');
    }
    if ($to !== '') {
        $html = mail_layout('Time to restock', '<p>These sarees are running low after a recent order:</p><table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="font-size:14px;margin:12px 0;">' . $rows . '</table>'
            . '<p style="font-size:13px;color:#8A6E72;">Customers who tapped "Notify me" are emailed automatically when you add stock.</p>',
            'Update stock', abs_url('admin/products/manage-products.php?filter=low'));
        send_mail($to, 'AngResham', 'Low stock: ' . count($hits) . ' saree' . (count($hits) === 1 ? '' : 's') . ' need restocking', $html);
    }
}

/**
 * A parcel changed state. Updates the shipment, adds a timeline entry for the customer,
 * and moves the order: picked up / in transit / out for delivery → Shipped,
 * delivered → Delivered (COD becomes paid), RTO / returned → Returned (stock back, refund queued if prepaid).
 * Returns a short note for the admin.
 */
function apply_shipment_status(array $shipment, string $status, ?string $location = null, ?string $message = null, string $actor = 'admin', ?string $eventTime = null, bool $addEvent = true): string {
    $labels = ['pending' => 'Packed, awaiting pickup', 'pickup_scheduled' => 'Pickup scheduled', 'picked_up' => 'Picked up', 'in_transit' => 'In transit',
               'out_for_delivery' => 'Out for delivery', 'delivered' => 'Delivered', 'rto' => 'Returning to store (RTO)', 'returned' => 'Returned to store', 'cancelled' => 'Shipment cancelled'];
    if (!isset($labels[$status])) { $status = 'in_transit'; }
    $moving = in_array($status, ['picked_up', 'in_transit', 'out_for_delivery', 'delivered'], true);
    db()->prepare("UPDATE shipments SET status = ?,
                     shipped_at   = IF(? AND shipped_at IS NULL, NOW(), shipped_at),
                     delivered_at = IF(? = 'delivered', COALESCE(delivered_at, NOW()), delivered_at)
                   WHERE id = ?")->execute([$status, $moving ? 1 : 0, $status, (int)$shipment['id']]);
    if ($addEvent && ($status !== $shipment['status'] || $message || $location)) {
        db()->prepare("INSERT INTO tracking_events (shipment_id, status, location, message, event_time) VALUES (?,?,?,?,?)")
            ->execute([(int)$shipment['id'], $labels[$status], $location ?: null, $message ?: null, $eventTime ?: date('Y-m-d H:i:s')]);
    }
    if ($status === $shipment['status']) { return ''; }

    $orderId = (int)$shipment['order_id'];
    $cur = db()->prepare("SELECT order_status FROM orders WHERE id = ?");
    $cur->execute([$orderId]);
    $os = (string)$cur->fetchColumn();
    $rank = ['pending' => 0, 'confirmed' => 1, 'processing' => 2, 'shipped' => 3, 'delivered' => 4];
    $target = null;
    if (in_array($status, ['picked_up', 'in_transit', 'out_for_delivery'], true)) { $target = 'shipped'; }
    elseif ($status === 'delivered') { $target = 'delivered'; }
    elseif (in_array($status, ['rto', 'returned'], true) && $os !== 'delivered') { $target = 'returned'; }
    if (!$target) { return ''; }
    if (isset($rank[$target]) && isset($rank[$os]) && $rank[$os] >= $rank[$target]) { return ''; }
    [, $msg] = admin_change_order_status($orderId, $target, true, $actor, 'courier: ' . strtolower($labels[$status]));
    return $msg;
}

/** Pull the latest tracking from Shiprocket for one shipment and apply it. Returns the mapped status or null. */
function sr_sync_tracking(array $shipment, string $actor = 'system'): ?string {
    load_shiprocket();
    if (!sr_active() || empty($shipment['awb_code'])) { return null; }
    $token = sr_token();
    if (!$token) { return null; }
    [, $resp] = sr_api('GET', 'courier/track/awb/' . urlencode($shipment['awb_code']), [], $token);
    $track = $resp['tracking_data'] ?? null;
    if (!$track) { return null; }
    $current = $track['shipment_track'][0]['current_status'] ?? '';
    $courier = $track['shipment_track'][0]['courier_name'] ?? '';
    if ($courier !== '') { db()->prepare("UPDATE shipments SET courier_name = COALESCE(NULLIF(courier_name,''), ?) WHERE id = ?")->execute([$courier, (int)$shipment['id']]); }
    $activities = $track['shipment_track_activities'] ?? [];
    if ($activities) {
        db()->prepare("DELETE FROM tracking_events WHERE shipment_id = ?")->execute([(int)$shipment['id']]);
        $ev = db()->prepare("INSERT INTO tracking_events (shipment_id, status, location, message, event_time) VALUES (?,?,?,?,?)");
        foreach ($activities as $a) {
            $ev->execute([(int)$shipment['id'], $a['status'] ?? ($a['activity'] ?? 'Update'), $a['location'] ?? null, $a['activity'] ?? '', $a['date'] ?? date('Y-m-d H:i:s')]);
        }
    }
    db()->prepare("UPDATE shipments SET updated_at = NOW() WHERE id = ?")->execute([(int)$shipment['id']]);
    if ($current === '') { return null; }
    $mapped = sr_map_status($current);
    apply_shipment_status($shipment, $mapped, null, null, $actor, null, false);
    return $mapped;
}

/* =========================================================================
 * Scheduled jobs
 * ========================================================================= */

/**
 * Run every job that is due. Safe to call often: it runs at most every 10 minutes
 * (unless $force) and never twice at the same time. Returns [job => result text].
 */
function run_automations(bool $force = false): array {
    $last = (int)get_setting('automation_last_run', '0');
    if (!$force && time() - $last < 600) { return ['skipped' => 'ran ' . (time() - $last) . 's ago']; }

    $lockFile = ROOT_PATH . '/logs/automation.lock';
    if (!is_dir(dirname($lockFile))) { @mkdir(dirname($lockFile), 0775, true); }
    $fh = @fopen($lockFile, 'c');
    if (!$fh || !flock($fh, LOCK_EX | LOCK_NB)) { return ['skipped' => 'already running']; }
    set_setting('automation_last_run', (string)time(), 'number', 'automation');
    @set_time_limit(120);

    // Remember the public address so emails sent from the command line link correctly.
    if (PHP_SAPI !== 'cli' && (APP_ENV !== 'production' || configured_origin() !== '')) { @file_put_contents(ROOT_PATH . '/logs/site-url.txt', abs_url('')); }

    $jobs = [
        'Missed payments found'     => 'auto_job_payment_check',
        'Unpaid orders cancelled'   => 'auto_job_cancel_unpaid',
        'Payment reminders'         => 'auto_job_payment_reminders',
        'Parcels auto-delivered'    => 'auto_job_auto_deliver',
        'Tracking updates'          => 'auto_job_tracking_sync',
        'Review requests'           => 'auto_job_review_requests',
        'Cart reminders'            => 'auto_job_cart_reminders',
        'Daily summary'             => 'auto_job_daily_digest',
        'Housekeeping'              => 'auto_job_housekeeping',
        'Nightly backup'            => 'auto_job_backup',
        'Photo safety copy'         => 'auto_job_photo_copy',        // includes/uploads.php
    ];
    $out = [];
    foreach ($jobs as $label => $fn) {
        try { $out[$label] = $fn(); }
        catch (Throwable $e) { $out[$label] = 'error: ' . $e->getMessage(); log_activity('automation_error', 'store', null, $label . ': ' . $e->getMessage()); }
    }
    set_setting('automation_last_result', json_encode($out), 'json', 'automation');
    flock($fh, LOCK_UN); fclose($fh);
    return $out;
}

/** Ask Razorpay about recent unpaid orders, in case the customer paid but the tab closed and the webhook never came. */
function auto_job_payment_check(): int {
    require_once ROOT_PATH . '/includes/razorpay.php';
    if (!razorpay_ready()) { return 0; }
    $ids = db()->query(
        "SELECT o.id FROM orders o WHERE o.order_status = 'pending' AND o.payment_status IN ('unpaid','failed')
            AND o.placed_at < NOW() - INTERVAL 5 MINUTE AND o.placed_at > NOW() - INTERVAL 7 DAY
            AND EXISTS (SELECT 1 FROM payments p WHERE p.order_id = o.id AND p.razorpay_order_id IS NOT NULL)
          ORDER BY o.id DESC LIMIT 15"
    )->fetchAll(PDO::FETCH_COLUMN);
    $n = 0;
    foreach ($ids as $id) { if (rzp_reconcile_order((int)$id)) { $n++; } }

    // Orders confirmed while Razorpay wasn't answering: ask again until we know the money really arrived.
    try {
        $open = db()->query(
            "SELECT a.ref_id FROM activity_log a WHERE a.action = 'payment_unchecked' AND a.ref_type = 'order'
                AND a.created_at > NOW() - INTERVAL 7 DAY GROUP BY a.ref_id ORDER BY a.ref_id DESC LIMIT 15"
        )->fetchAll(PDO::FETCH_COLUMN);
    } catch (Throwable $e) { $open = []; }
    foreach ($open as $oid) {
        $oid = (int)$oid;
        if (!order_payment_unchecked($oid)) { continue; }
        $p = db()->prepare("SELECT razorpay_payment_id, razorpay_order_id FROM payments WHERE order_id = ? AND status = 'captured' AND razorpay_payment_id IS NOT NULL ORDER BY id DESC LIMIT 1");
        $p->execute([$oid]);
        if (!($pay = $p->fetch())) { continue; }
        $state = rzp_confirm_payment((string)$pay['razorpay_payment_id'], (string)$pay['razorpay_order_id']);
        if ($state === 'captured') {
            log_activity('payment_checked', 'order', $oid, 'Razorpay confirms the payment is captured', 'system');
            auto_book_shipment($oid);
        } elseif ($state === 'failed' && !activity_done('payment_check_failed', 'order', $oid)) {
            log_activity('payment_check_failed', 'order', $oid, 'Razorpay says this payment was NOT captured — do not ship', 'system');
            $to = store_notify_email();
            if ($to !== '') {
                $num = (string)db()->query("SELECT order_number FROM orders WHERE id = " . $oid)->fetchColumn();
                send_mail($to, 'AngResham', 'DO NOT SHIP: payment for order ' . $num . ' was not captured', mail_layout('Payment not received',
                    '<p>Order <b>' . e($num) . '</b> was confirmed while Razorpay wasn\'t answering, but Razorpay now says the money was <b>not</b> captured.</p><p>Check it in your Razorpay dashboard and cancel the order if nothing arrived.</p>',
                    'Open the order', abs_url('admin/orders/order-details.php?id=' . $oid)));
            }
        }
    }
    return $n;
}

/** Online orders whose payment never completed: remind once after an hour, release after N hours. */
function auto_job_cancel_unpaid(): int {
    $hours = auto_num('auto_cancel_unpaid_hours', 24);
    if ($hours <= 0) { return 0; }
    $rows = db()->query(
        "SELECT o.id, o.order_number, u.full_name, u.email FROM orders o JOIN users u ON u.id = o.user_id
          WHERE o.order_status = 'pending' AND o.payment_status IN ('unpaid','failed')
            AND o.placed_at < NOW() - INTERVAL {$hours} HOUR
            AND EXISTS (SELECT 1 FROM payments p WHERE p.order_id = o.id AND p.payment_gateway = 'razorpay')
          LIMIT 50"
    )->fetchAll();
    $n = 0;
    if ($rows) { require_once ROOT_PATH . '/includes/razorpay.php'; }
    foreach ($rows as $r) {
        if (razorpay_ready() && rzp_reconcile_order((int)$r['id'])) { continue; }     // it was paid after all
        [$ok] = admin_change_order_status((int)$r['id'], 'cancelled', false, 'system', "payment not completed in {$hours}h");
        if (!$ok) { continue; }
        $n++;
        if ($r['email']) {
            send_mail($r['email'], (string)$r['full_name'], 'We released order ' . $r['order_number'] . ' — AngResham', mail_layout(
                'Your order was released',
                '<p>Hello ' . e($r['full_name']) . ',</p><p>We didn\'t receive the payment for order <b>' . e($r['order_number']) . '</b>, so we\'ve released it — you haven\'t been charged.</p><p>If you still love those sarees, you can order them again any time.</p>',
                'Shop again', abs_url('products/')));
        }
    }
    return $n;
}

function auto_job_payment_reminders(): int {
    if (!auto_on('auto_payment_reminder')) { return 0; }
    $hours = auto_num('auto_cancel_unpaid_hours', 24);
    $rows = db()->query(
        "SELECT o.id, o.order_number, o.total_amount, u.full_name, u.email FROM orders o JOIN users u ON u.id = o.user_id
          WHERE o.order_status = 'pending' AND o.payment_status IN ('unpaid','failed')
            AND o.placed_at < NOW() - INTERVAL 1 HOUR AND o.placed_at > NOW() - INTERVAL 3 DAY
            AND u.email IS NOT NULL AND u.email <> ''
            AND EXISTS (SELECT 1 FROM payments p WHERE p.order_id = o.id AND p.payment_gateway = 'razorpay')
          LIMIT 50"
    )->fetchAll();
    $n = 0;
    foreach ($rows as $r) {
        if (activity_done('payment_reminder', 'order', (int)$r['id'])) { continue; }
        send_mail($r['email'], (string)$r['full_name'], 'Your sarees are waiting — complete order ' . $r['order_number'], mail_layout(
            'Your sarees are still waiting',
            '<p>Hello ' . e($r['full_name']) . ',</p><p>It looks like the payment for order <b>' . e($r['order_number']) . '</b> (' . e(money($r['total_amount'])) . ') didn\'t go through.</p>'
            . '<p>Your bag is saved — complete checkout' . ($hours > 0 ? ' within ' . $hours . ' hours of ordering' : '') . ' to keep these sarees.' . (cod_enabled() ? ' Cash on Delivery is available too.' : '') . '</p>',
            'Complete my order', abs_url('checkout/')));
        log_activity('payment_reminder', 'order', (int)$r['id'], 'Payment reminder emailed');
        $n++;
    }
    return $n;
}

/** Manual-mode parcels with no update for N days → mark delivered (off by default). */
function auto_job_auto_deliver(): int {
    $days = auto_num('auto_deliver_days', 0);
    if ($days <= 0) { return 0; }
    $rows = db()->query(
        "SELECT sh.* FROM shipments sh JOIN orders o ON o.id = sh.order_id
          WHERE o.order_status = 'shipped' AND sh.shipping_provider = 'manual'
            AND sh.status IN ('picked_up','in_transit','out_for_delivery','pickup_scheduled','pending')
            AND COALESCE(sh.shipped_at, sh.updated_at) < NOW() - INTERVAL {$days} DAY
          LIMIT 50"
    )->fetchAll();
    foreach ($rows as $sh) {
        apply_shipment_status($sh, 'delivered', null, 'Marked delivered automatically ' . $days . ' days after dispatch', 'system');
    }
    return count($rows);
}

function auto_job_tracking_sync(): int {
    load_shiprocket();
    if (!auto_on('auto_tracking_sync') || !sr_active()) { return 0; }
    $rows = db()->query(
        "SELECT * FROM shipments WHERE awb_code IS NOT NULL AND awb_code <> ''
            AND status IN ('pending','pickup_scheduled','picked_up','in_transit','out_for_delivery')
            AND updated_at < NOW() - INTERVAL 3 HOUR ORDER BY updated_at LIMIT 25"
    )->fetchAll();
    $n = 0;
    foreach ($rows as $sh) { if (sr_sync_tracking($sh, 'system') !== null) { $n++; } }
    return $n;
}


/* ---------------------------------------------------------------------------
 * Reminder emails (bag reminders, review requests) can be switched off by the customer with the
 * one-click link at the bottom of each one. Kept in activity_log as 'reminders_off' (never pruned).
 * ------------------------------------------------------------------------- */

function reminders_off(int $userId): bool {
    return activity_done('reminders_off', 'user', $userId);
}

function reminders_off_url(int $userId): string {
    return abs_url('profile/reminders-off.php?u=' . $userId . '&t=' . app_sign('reminders-off|' . $userId));
}

/** Small grey line added under a reminder email. */
function reminders_footer(int $userId): string {
    return '<p style="margin-top:22px;font-size:12px;color:#8A6E72;">Don\'t want reminders like this? <a href="' . e(reminders_off_url($userId)) . '" style="color:#8A6E72;">Stop these emails</a> — order and delivery updates still reach you.</p>';
}

/** "How's your saree?" N days after delivery, once per order, only for items not yet reviewed. */
function auto_job_review_requests(): int {
    $days = auto_num('auto_review_request_days', 3);
    if ($days <= 0) { return 0; }
    $orders = db()->query(
        "SELECT o.id, o.order_number, o.user_id, u.full_name, u.email FROM orders o JOIN users u ON u.id = o.user_id
          WHERE o.order_status = 'delivered' AND o.delivered_at < NOW() - INTERVAL {$days} DAY AND o.delivered_at > NOW() - INTERVAL 30 DAY
            AND u.email IS NOT NULL AND u.email <> '' AND u.status = 'active'
          LIMIT 50"
    )->fetchAll();
    $n = 0;
    foreach ($orders as $o) {
        if (activity_done('review_request', 'order', (int)$o['id'])) { continue; }
        if (reminders_off((int)$o['user_id'])) { log_activity('review_request', 'order', (int)$o['id'], 'Customer turned reminders off — no email'); continue; }
        $it = db()->prepare(
            "SELECT DISTINCT oi.product_id, oi.product_name FROM order_items oi
              WHERE oi.order_id = ? AND oi.product_id IS NOT NULL
                AND NOT EXISTS (SELECT 1 FROM product_reviews r WHERE r.product_id = oi.product_id AND r.user_id = ?)"
        );
        $it->execute([(int)$o['id'], (int)$o['user_id']]);
        $items = $it->fetchAll();
        if ($items) {
            $links = '';
            foreach ($items as $i) {
                $links .= '<p style="margin:8px 0;"><a href="' . e(abs_url(product_path((int)$i['product_id']) . '#write-review')) . '" style="color:#6E1124;font-weight:bold;">★ Review ' . e($i['product_name']) . '</a></p>';
            }
            send_mail($o['email'], (string)$o['full_name'], 'How is your saree? — AngResham', mail_layout(
                'How is your saree?',
                '<p>Hello ' . e($o['full_name']) . ',</p><p>We hope order <b>' . e($o['order_number']) . '</b> arrived beautifully. A few words from you help other shoppers choose — it takes less than a minute.</p>' . $links . reminders_footer((int)$o['user_id']),
                'Write a review', abs_url(product_path((int)$items[0]['product_id']) . '#write-review')));
            $n++;
        }
        log_activity('review_request', 'order', (int)$o['id'], $items ? 'Review request emailed' : 'Already reviewed — no email');
    }
    return $n;
}

/** Logged-in shoppers who left sarees in their bag: one gentle reminder per bag. */
function auto_job_cart_reminders(): int {
    $hours = auto_num('auto_cart_reminder_hours', 24);
    if ($hours <= 0) { return 0; }
    $users = db()->query(
        "SELECT u.id, u.full_name, u.email, MAX(c.updated_at) AS last_touch
           FROM cart c JOIN users u ON u.id = c.user_id
          WHERE c.status = 'active' AND u.email IS NOT NULL AND u.email <> '' AND u.status = 'active'
          GROUP BY u.id
         HAVING last_touch < NOW() - INTERVAL {$hours} HOUR AND last_touch > NOW() - INTERVAL 7 DAY
          LIMIT 50"
    )->fetchAll();
    $n = 0;
    foreach ($users as $u) {
        if (activity_done('cart_reminder', 'user', (int)$u['id'], $u['last_touch']) || reminders_off((int)$u['id'])) { continue; }
        $recent = db()->prepare("SELECT 1 FROM orders WHERE user_id = ? AND placed_at > ? LIMIT 1");
        $recent->execute([(int)$u['id'], $u['last_touch']]);
        if ($recent->fetchColumn()) { continue; }
        $it = db()->prepare(
            "SELECT p.name, p.selling_price, c.quantity FROM cart c JOIN products p ON p.id = c.product_id
              WHERE c.user_id = ? AND c.status = 'active' AND p.status = 'active' AND p.stock_quantity > 0 LIMIT 6"
        );
        $it->execute([(int)$u['id']]);
        $items = $it->fetchAll();
        if (!$items) { continue; }
        $rows = '';
        foreach ($items as $i) {
            $rows .= '<tr><td style="padding:8px 0;border-bottom:1px solid #ECDFCD;">' . e($i['name']) . ($i['quantity'] > 1 ? ' × ' . (int)$i['quantity'] : '') . '</td><td style="padding:8px 0;border-bottom:1px solid #ECDFCD;text-align:right;">' . e(money($i['selling_price'])) . '</td></tr>';
        }
        send_mail($u['email'], (string)$u['full_name'], 'You left something beautiful in your bag', mail_layout(
            'Still thinking it over?',
            '<p>Hello ' . e($u['full_name']) . ',</p><p>These sarees are waiting in your bag. Handloom pieces are made in small numbers, so they may not stay for long.</p>'
            . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="font-size:14px;margin:12px 0;">' . $rows . '</table>' . reminders_footer((int)$u['id']),
            'Return to my bag', abs_url('cart/')));
        log_activity('cart_reminder', 'user', (int)$u['id'], 'Bag reminder emailed (' . count($items) . ' item' . (count($items) === 1 ? '' : 's') . ')');
        $n++;
    }
    return $n;
}

/** Once a night (after 2 AM): a full gzipped database backup into logs/backups/, keeping the last 7. */
function auto_job_backup(): string {
    if (!auto_on('auto_backup')) { return 'off'; }
    if ((int)date('G') < 2) { return 'waits for 2 AM'; }
    $key = (int)date('Ymd');
    if (activity_done('auto_backup', 'store', $key)) { return 'done today'; }
    require_once ROOT_PATH . '/includes/backup.php';
    @set_time_limit(300);
    try {
        $name = db_backup_to_file();
        set_setting('last_auto_backup_at', date('Y-m-d H:i:s'), 'text', 'launch');
        log_activity('auto_backup', 'store', $key, 'Automatic backup saved: ' . $name);
        return $name;
    } catch (Throwable $e) {
        log_activity('auto_backup', 'store', $key, 'Automatic backup FAILED: ' . $e->getMessage());   // tried once today; the morning summary shows it
        return 'failed: ' . $e->getMessage();
    }
}

/**
 * Once a day: keep the server tidy so storage never fills up silently.
 *  - log files over 5 MB are trimmed to their newest 1 MB
 *  - used / expired email links (user_tokens) older than 30 days are deleted
 *  - old failed-login lock files are removed
 *  - activity log entries older than 12 months are pruned (order history included — the orders themselves stay)
 */
function auto_job_housekeeping(): string {
    $key = (int)date('Ymd');
    if (activity_done('housekeeping', 'store', $key)) { return 'done today'; }
    $notes = [];
    foreach (glob(ROOT_PATH . '/logs/*.log') ?: [] as $f) {
        if (filesize($f) > 5 * 1048576) {
            $fh = fopen($f, 'rb'); fseek($fh, -1048576, SEEK_END); $tail = stream_get_contents($fh); fclose($fh);
            file_put_contents($f, "[trimmed " . date('Y-m-d H:i') . "]\n" . substr($tail, (int)strpos($tail, "\n") + 1), LOCK_EX);
            $notes[] = basename($f) . ' trimmed';
        }
    }
    foreach (glob(ROOT_PATH . '/logs/limits/*.json') ?: [] as $f) { if (filemtime($f) < time() - 2 * 86400) { @unlink($f); } }
    foreach (glob(ROOT_PATH . '/logs/admin-login-*.json') ?: [] as $f) { if (filemtime($f) < time() - 86400) { @unlink($f); } }
    try { $n = db()->exec("DELETE FROM user_tokens WHERE (used_at IS NOT NULL OR expires_at < NOW()) AND created_at < NOW() - INTERVAL 30 DAY"); if ($n) { $notes[] = "$n old email links"; } } catch (Throwable $e) {}
    $n = db()->exec("DELETE FROM activity_log WHERE created_at < NOW() - INTERVAL 12 MONTH AND action NOT IN ('reminders_off')");   // a customer's opt-out is kept
    if ($n) { $notes[] = "$n old activity entries"; }
    log_activity('housekeeping', 'store', $key, $notes ? 'Tidied: ' . implode(', ', $notes) : 'Nothing to tidy');
    return $notes ? implode(', ', $notes) : 'nothing to tidy';
}

/** One morning email (after 9 AM) with what happened yesterday and what needs doing today. */
function auto_job_daily_digest(): string {
    if (!auto_on('auto_daily_digest') || (int)date('G') < 9) { return 'not due'; }
    $key = (int)date('Ymd');
    if (activity_done('daily_digest', 'store', $key)) { return 'sent today'; }
    $to = store_notify_email();
    if ($to === '') { return 'no store email'; }
    $q = fn($sql) => db()->query($sql)->fetchColumn();
    $counted = "order_status IN ('confirmed','processing','shipped','delivered','return_requested')";
    $yOrders = (int)$q("SELECT COUNT(*) FROM orders WHERE $counted AND DATE(placed_at) = CURDATE() - INTERVAL 1 DAY");
    $yRev    = (float)$q("SELECT COALESCE(SUM(total_amount),0) FROM orders WHERE $counted AND DATE(placed_at) = CURDATE() - INTERVAL 1 DAY");
    $toShip  = (int)$q("SELECT COUNT(*) FROM orders o WHERE o.order_status IN ('confirmed','processing') AND NOT EXISTS (SELECT 1 FROM shipments s WHERE s.order_id = o.id)");
    $inTransit = (int)$q("SELECT COUNT(*) FROM orders WHERE order_status = 'shipped'");
    $returns = (int)$q("SELECT COUNT(*) FROM refund_requests WHERE status IN ('requested','approved')");
    $reviews = (int)$q("SELECT COUNT(*) FROM product_reviews WHERE status = 'pending'");
    $enq     = (int)$q("SELECT COUNT(*) FROM contact_messages WHERE status = 'new'");
    $thr     = auto_num('low_stock_threshold', 3);
    $low     = db()->query("SELECT name, stock_quantity FROM products WHERE status IN ('active','out_of_stock') AND stock_quantity <= $thr ORDER BY stock_quantity, name LIMIT 10")->fetchAll();
    $line = fn($label, $val, $hot = false) => '<tr><td style="padding:9px 0;border-bottom:1px solid #ECDFCD;">' . $label . '</td><td style="padding:9px 0;border-bottom:1px solid #ECDFCD;text-align:right;font-weight:bold;color:' . ($hot ? '#6E1124' : '#33161C') . '">' . $val . '</td></tr>';
    $body = '<p>Good morning! Here is your store at a glance.</p>'
          . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="font-size:14px;margin:12px 0;">'
          . $line('Yesterday\'s orders', $yOrders . ' · ' . e(money($yRev)))
          . $line('Waiting to ship', (string)$toShip, $toShip > 0)
          . $line('On the way to customers', (string)$inTransit)
          . $line('Returns &amp; refunds to handle', (string)$returns, $returns > 0)
          . $line('Reviews to approve', (string)$reviews, $reviews > 0)
          . $line('New enquiries', (string)$enq, $enq > 0)
          . '</table>';
    if ($low) {
        $body .= '<p style="margin-top:18px;"><b>Low on stock</b></p><p style="font-size:13.5px;color:#33161C;">';
        foreach ($low as $p) { $body .= e($p['name']) . ' — ' . ((int)$p['stock_quantity'] > 0 ? (int)$p['stock_quantity'] . ' left' : '<b style="color:#B3324A">sold out</b>') . '<br>'; }
        $body .= '</p>';
    }
    send_mail($to, 'AngResham', 'Your AngResham morning summary — ' . date('d M'), mail_layout('Good morning', $body, 'Open the dashboard', abs_url('admin/dashboard.php')));
    log_activity('daily_digest', 'store', $key, "Summary emailed: {$toShip} to ship, {$returns} returns, {$reviews} reviews");
    return 'sent';
}
