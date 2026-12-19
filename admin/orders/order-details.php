<?php
/** AngResham — Admin: Order details + actions */
require_once __DIR__ . '/../../config/config.php';
require_once ROOT_PATH . '/includes/auth.php';
require_once ROOT_PATH . '/includes/admin-orders.php';
require_admin();

$id = (int)($_GET['id'] ?? 0);

// "I've checked it in Razorpay" for a payment confirmed while Razorpay wasn't answering
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'payment_checked') {
    if (!verify_csrf($_POST['csrf'] ?? '')) {
        $_SESSION['admin_flash'] = ['bad', 'Your session expired — please try again.'];
    } else {
        log_activity('payment_checked', 'order', $id, 'Admin confirmed the payment shows "captured" in Razorpay', 'admin:' . (current_admin()['email'] ?? ''));
        $_SESSION['admin_flash'] = ['ok', 'Noted — this order can be shipped now.'];
    }
    redirect('admin/orders/order-details.php?id=' . $id);
}

$stmt = db()->prepare(
    "SELECT o.*, u.full_name AS customer_name, u.phone AS customer_phone, u.email AS customer_email, u.id AS customer_id,
            a.full_name AS ship_name, a.phone AS ship_phone, a.address_line1, a.address_line2, a.city, a.state, a.pincode,
            c.code AS coupon_code
       FROM orders o JOIN users u ON u.id = o.user_id
       LEFT JOIN addresses a ON a.id = o.address_id
       LEFT JOIN coupons c ON c.id = o.coupon_id
      WHERE o.id = ? LIMIT 1"
);
$stmt->execute([$id]);
$order = $stmt->fetch();

if (!$order) {
    $admin_title = 'Order not found'; $admin_active = 'orders';
    require_once ROOT_PATH . '/includes/admin-header.php';
    echo '<div class="panel empty-panel">' . aico('orders', 28) . '<h3>That order doesn\'t exist</h3><a class="btn btn-primary" href="' . e(url('admin/orders/manage-orders.php')) . '">Back to orders</a></div>';
    require_once ROOT_PATH . '/includes/admin-footer.php'; exit;
}

$items = db()->prepare("SELECT * FROM order_items WHERE order_id = ?"); $items->execute([$id]); $items = $items->fetchAll();
$payment = order_main_payment($id);
$refundLeft = $payment && $payment['payment_gateway'] === 'razorpay' && !empty($payment['razorpay_payment_id']) ? payment_refundable($payment) : 0.0;
$shipment = db()->prepare("SELECT * FROM shipments WHERE order_id = ? ORDER BY id DESC LIMIT 1"); $shipment->execute([$id]); $shipment = $shipment->fetch();
$refund = db()->prepare("SELECT * FROM refund_requests WHERE order_id = ? ORDER BY id DESC LIMIT 1"); $refund->execute([$id]); $refund = $refund->fetch();
[$osLabel, $osClass] = order_status_label($order['order_status']);
$isCod   = ($payment['payment_gateway'] ?? '') === 'cod';
$final   = in_array($order['order_status'], ORDER_FINAL_STATUSES, true);
$canShip = !$final && ($isCod || order_paid($order));
$statusOptions = ['pending' => 'Pending', 'confirmed' => 'Confirmed', 'processing' => 'Packed', 'shipped' => 'Shipped', 'delivered' => 'Delivered', 'cancelled' => 'Cancelled', 'returned' => 'Returned'];
$payBadge = ['paid' => 'ok', 'unpaid' => 'warn', 'failed' => 'bad', 'refunded' => 'muted', 'partial_refund' => 'muted'][$order['payment_status']] ?? 'muted';
$custWa = substr(preg_replace('/\D/', '', (string)($order['ship_phone'] ?: $order['customer_phone'])), -10);

// Free one-tap "shipping update" on WhatsApp: opens a chat with the customer and a ready-written message
// (courier, tracking number, tracking link). The admin just presses Send — no WhatsApp API or fees.
$waShipUrl = '';
if (strlen($custWa) === 10 && $shipment && !order_called_off($order)
    && (trim((string)$shipment['awb_code']) !== '' || trim((string)$shipment['tracking_url']) !== '')) {
    $firstName = trim(strtok((string)($order['ship_name'] ?: $order['customer_name']), ' ') ?: '');
    $delivered = $order['order_status'] === 'delivered' || $shipment['status'] === 'delivered';
    $lines = ['Hello' . ($firstName !== '' ? ' ' . $firstName : '') . ' 🌸',
              $delivered ? 'Your AngResham order ' . $order['order_number'] . ' has been delivered. We hope you love your saree!'
                         : 'Good news: your AngResham order ' . $order['order_number'] . ' is on its way.'];
    if (!$delivered) {
        if (trim((string)$shipment['courier_name']) !== '') { $lines[] = 'Courier: ' . trim($shipment['courier_name']); }
        if (trim((string)$shipment['awb_code']) !== '')     { $lines[] = 'Tracking number: ' . trim($shipment['awb_code']); }
        $trackLink = preg_match('#^https://#i', trim((string)$shipment['tracking_url'])) ? trim($shipment['tracking_url'])
                   : abs_url('orders/track-order.php?order=' . rawurlencode($order['order_number']));
        $lines[] = 'Track it here: ' . $trackLink;
    }
    $lines[] = 'Thank you for shopping with us!';
    $waShipUrl = 'https://wa.me/91' . $custWa . '?text=' . rawurlencode(implode("\n", $lines));
}

// Progress steps
$steps = ['confirmed' => 'Confirmed', 'processing' => 'Packed', 'shipped' => 'Shipped', 'delivered' => 'Delivered'];
$rank  = ['pending' => 0, 'confirmed' => 1, 'processing' => 2, 'shipped' => 3, 'delivered' => 4, 'return_requested' => 4, 'returned' => 4, 'refund_requested' => 1, 'refunded' => 4, 'cancelled' => 0][$order['order_status']] ?? 0;

$admin_title      = 'Order ' . $order['order_number'];
$admin_active     = 'orders';
$admin_subtitle   = 'Placed ' . date('d M Y, h:i A', strtotime($order['placed_at'])) . ' · ' . count($items) . ' item' . (count($items) === 1 ? '' : 's');
$admin_breadcrumb = [['Dashboard', url('admin/dashboard.php')], ['Orders', url('admin/orders/manage-orders.php')], [$order['order_number'], null]];
$admin_actions    = (invoice_available($order)
                        ? '<a class="btn btn-outline" target="_blank" rel="noopener" href="' . e(url('orders/invoice.php?order=' . rawurlencode($order['order_number']))) . '">' . aico('invoice', 16) . ' Invoice</a>' : '')
                  . (strlen($custWa) === 10 ? '<a class="btn btn-outline" target="_blank" rel="noopener" href="https://wa.me/91' . e($custWa) . '?text=' . rawurlencode('Hello ' . $order['customer_name'] . ', regarding your AngResham order ' . $order['order_number'] . ':') . '">' . aico('whatsapp', 16) . ' WhatsApp</a>' : '')
                  . ($waShipUrl !== '' ? '<a class="btn btn-outline" target="_blank" rel="noopener" href="' . e($waShipUrl) . '" title="Opens WhatsApp with the tracking details written for you — just press Send">' . aico('whatsapp', 16) . ' Send ' . ($order['order_status'] === 'delivered' ? 'delivery' : 'shipping') . ' update</a>' : '');
require_once ROOT_PATH . '/includes/admin-header.php';
?>
<?php if (!$isCod && order_paid($order) && order_payment_unchecked($id)): ?>
<div class="alert warn"><?= aico('alert', 18) ?>
    <span><b>Check this payment in Razorpay before shipping.</b> Razorpay didn't answer when this order was paid, so it was confirmed on the payment signature alone
    (payment <b><?= e((string)($payment['razorpay_payment_id'] ?? '')) ?></b>). The courier isn't booked automatically until it's confirmed — the store re-checks every few minutes.</span>
    <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="payment_checked">
        <button class="btn btn-outline btn-sm" data-confirm="You've seen this payment as &quot;captured&quot; in your Razorpay dashboard?">It's captured</button></form>
</div>
<?php endif; ?>
<div class="order-hero panel">
    <div class="oh-top">
        <span class="badge <?= $osClass ?> lg"><?= e($osLabel) ?></span>
        <span class="badge <?= $payBadge ?> lg"><?= $isCod ? 'COD · ' : 'Online · ' ?><?= e(ucwords(str_replace('_', ' ', $order['payment_status']))) ?></span>
        <span class="oh-total"><?= money($order['total_amount']) ?></span>
    </div>
    <?php if (!in_array($order['order_status'], ['cancelled', 'refunded', 'refund_requested'], true)): ?>
        <ol class="order-steps">
            <?php $i = 0; foreach ($steps as $k => $lbl): $i++; ?>
                <li class="<?= $rank >= $i ? 'done' : '' ?><?= $rank === $i ? ' current' : '' ?>"><span><?= $rank >= $i ? aico('check', 14) : $i ?></span><?= e($lbl) ?></li>
            <?php endforeach; ?>
        </ol>
    <?php endif; ?>
    <?php
    // The one obvious next action, as a single button
    $nextStep = match ($order['order_status']) {
        'confirmed'  => ['Mark packed', 'processing', 'Pack the saree, print its slip, then mark it packed.'],
        'processing' => $shipment ? ['Mark shipped', 'shipped', 'Handed to the courier? Add the tracking number on the shipment page, or mark it shipped now.']
                                  : ['Create shipment', 'ship', 'Book the courier (or create a manual shipment to add the AWB).'],
        'shipped'    => ['Mark delivered', 'delivered', 'Delivered? ' . ($isCod ? 'The COD payment is marked collected and ' : '') . 'a review request goes out in a few days.'],
        default      => null,
    };
    ?>
    <?php if ($nextStep): ?>
        <div class="next-hero">
            <div class="nh-text"><b>Next step: <?= e($nextStep[0]) ?></b><small><?= e($nextStep[2]) ?></small></div>
            <a class="btn btn-outline btn-sm" target="_blank" rel="noopener" href="<?= url('admin/orders/print.php?type=slip&ids[]=' . $id) ?>"><?= aico('invoice', 15) ?> Packing slip</a>
            <form method="post" action="<?= url('admin/orders/bulk.php') ?>"<?= $nextStep[1] === 'delivered' ? ' data-confirm="Mark this order delivered? The customer is emailed."' : '' ?>>
                <?= csrf_field() ?><input type="hidden" name="ids[]" value="<?= $id ?>"><input type="hidden" name="action" value="<?= e($nextStep[1]) ?>">
                <input type="hidden" name="back" value="">
                <input type="hidden" name="return_to" value="order">
                <button class="btn btn-primary"><?= aico('arrow', 16) ?> <?= e($nextStep[0]) ?></button>
            </form>
        </div>
    <?php elseif ($order['order_status'] === 'pending'): ?>
        <div class="next-hero"><div class="nh-text"><b>Waiting for the customer to pay online</b><small>A reminder goes out after an hour; unpaid orders are released automatically.</small></div></div>
    <?php endif; ?>
</div>

<div class="form-2col">
    <div class="col-left">
        <div class="panel flush">
            <div class="panel-head padded"><h3><?= aico('products') ?> Items</h3></div>
            <div class="table-wrap"><table class="data">
                <thead><tr><th>Saree</th><th>Qty</th><th>Price</th><th class="t-right">Total</th></tr></thead>
                <tbody>
                <?php foreach ($items as $it): ?>
                    <tr>
                        <td><div class="cell-prod"><img class="prod-thumb" src="<?= e(image_url($it['product_image'], $it['product_name'])) ?>" alt="">
                            <span><b><?= e($it['product_name']) ?></b><small><?= e($it['product_sku'] ?: '') ?><?= $it['product_id'] ? '' : ' · product since deleted' ?></small></span></div></td>
                        <td>× <?= (int)$it['quantity'] ?></td>
                        <td><?= money($it['selling_price']) ?></td>
                        <td class="t-right"><b><?= money($it['total_price']) ?></b></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table></div>
            <dl class="totals">
                <div><dt>Subtotal</dt><dd><?= money($order['subtotal']) ?></dd></div>
                <?php if ((float)$order['discount_amount'] > 0): ?><div><dt>Discount<?= $order['coupon_code'] ? ' (' . e($order['coupon_code']) . ')' : '' ?></dt><dd>− <?= money($order['discount_amount']) ?></dd></div><?php endif; ?>
                <div><dt>Shipping</dt><dd><?= (float)$order['shipping_charge'] > 0 ? money($order['shipping_charge']) : 'Free' ?></dd></div>
                <div class="grand"><dt>Total</dt><dd><?= money($order['total_amount']) ?></dd></div>
            </dl>
        </div>

        <?php if ($order['customer_note']): ?>
            <div class="panel note-panel"><div class="panel-head"><h3><?= aico('enquiries') ?> Customer's note</h3></div><p><?= nl2br(e($order['customer_note'])) ?></p></div>
        <?php endif; ?>

        <form class="panel" method="post" action="<?= url('admin/orders/update-order-status.php') ?>">
            <?= csrf_field() ?><input type="hidden" name="order_id" value="<?= $id ?>"><input type="hidden" name="save_note" value="1">
            <div class="panel-head"><h3><?= aico('lock') ?> Private note</h3><span class="ph-count">Only admins see this</span></div>
            <textarea class="note-input" name="admin_note" rows="3" placeholder="e.g. Customer asked for gift wrapping"><?= e($order['admin_note'] ?? '') ?></textarea>
            <div class="form-actions" style="margin-top:10px;"><button class="btn btn-outline btn-sm">Save note</button></div>
        </form>

        <?php
        $history = [];
        try {
            $h = db()->prepare("SELECT * FROM activity_log WHERE ref_type = 'order' AND ref_id = ? ORDER BY id DESC LIMIT 40");
            $h->execute([$id]);
            $history = $h->fetchAll();
        } catch (Throwable $e) { $history = []; }
        $who = ['system' => 'Automatic', 'webhook' => 'Courier / gateway', 'admin' => 'Admin', 'customer' => 'Customer'];
        ?>
        <div class="panel">
            <div class="panel-head"><h3><?= aico('clock') ?> History</h3><span class="ph-count">Every step, automatic or by hand</span></div>
            <?php if (!$history): ?>
                <p class="muted-text">Placed <?= e(date('d M Y, h:i A', strtotime($order['placed_at']))) ?>. Later steps will be listed here.</p>
            <?php else: ?>
                <ol class="timeline">
                    <?php foreach ($history as $ev): ?>
                        <li><b><?= e((string)$ev['message']) ?></b><small><?= e(date('d M Y, h:i A', strtotime($ev['created_at']))) ?> · <?= e($who[$ev['actor']] ?? ucfirst($ev['actor'])) ?></small></li>
                    <?php endforeach; ?>
                </ol>
            <?php endif; ?>
        </div>
    </div>

    <div class="col-right">
        <div class="panel">
            <div class="panel-head"><h3><?= aico('refresh') ?> Update status</h3></div>
            <?php if ($final): ?>
                <p class="muted-text">This order is <b><?= e(strtolower($osLabel)) ?></b> — that's final, so the status is locked.</p>
            <?php else: ?>
                <form method="post" action="<?= url('admin/orders/update-order-status.php') ?>" class="status-form">
                    <?= csrf_field() ?><input type="hidden" name="order_id" value="<?= $id ?>">
                    <select name="status" class="admin-select">
                        <?php foreach ($statusOptions as $k => $lbl):
                            $blocked = in_array($k, ['shipped', 'delivered'], true) && !$canShip; ?>
                            <option value="<?= $k ?>" <?= $order['order_status'] === $k ? 'selected' : '' ?> <?= $blocked ? 'disabled' : '' ?>><?= $lbl ?><?= $blocked ? ' — awaiting payment' : '' ?></option>
                        <?php endforeach; ?>
                    </select>
                    <button class="btn btn-primary" data-final-confirm>Update</button>
                </form>
                <p class="hint">Shipped, delivered and cancelled send the customer an email.</p>
            <?php endif; ?>
        </div>

        <div class="panel">
            <div class="panel-head"><h3><?= aico('user') ?> Customer</h3><a class="btn btn-ghost btn-sm" href="<?= url('admin/customers/customer-details.php?id=' . (int)$order['customer_id']) ?>">Profile →</a></div>
            <div class="kv-list">
                <div><small>Name</small><b><?= e($order['customer_name']) ?></b></div>
                <div><small>Phone</small><b><?= e($order['customer_phone'] ?: '—') ?></b></div>
                <div><small>Email</small><b><?= $order['customer_email'] ? '<a href="mailto:' . e($order['customer_email']) . '">' . e($order['customer_email']) . '</a>' : '—' ?></b></div>
            </div>
            <div class="addr-block">
                <small>Ship to</small>
                <p><b><?= e($order['ship_name'] ?: $order['customer_name']) ?></b> · <?= e($order['ship_phone'] ?: $order['customer_phone']) ?><br>
                <?= e(trim(($order['address_line1'] ?? '') . ' ' . ($order['address_line2'] ?? ''))) ?><br>
                <?= e($order['city']) ?>, <?= e($order['state']) ?> — <?= e($order['pincode']) ?></p>
            </div>
        </div>

        <div class="panel">
            <div class="panel-head"><h3><?= aico('payments') ?> Payment</h3></div>
            <div class="kv-list">
                <div><small>Method</small><b><?= $isCod ? 'Cash on Delivery' : 'Razorpay (online)' ?></b></div>
                <div><small>Status</small><b><span class="badge <?= $payBadge ?>"><?= e(ucwords(str_replace('_', ' ', $order['payment_status']))) ?></span></b></div>
                <?php if (!empty($payment['razorpay_payment_id'])): ?><div><small>Payment ID</small><b class="mono"><?= e($payment['razorpay_payment_id']) ?></b></div><?php endif; ?>
                <?php if (!empty($payment['paid_at'])): ?><div><small>Paid</small><b><?= e(date('d M Y, h:i A', strtotime($payment['paid_at']))) ?></b></div><?php endif; ?>
            </div>
            <?php if ($isCod && $order['payment_status'] !== 'paid' && !$final): ?><p class="hint">Marked paid automatically when you set the order to Delivered.</p><?php endif; ?>
            <?php if ($refund): [$rl, $rc] = return_status_label($refund['status']); ?>
                <p class="hint">Refund: <span class="badge <?= $rc ?>"><?= e($rl) ?></span> <?= money($refund['refund_amount']) ?> · <a href="<?= url('admin/returns/index.php?filter=all') ?>">Returns &amp; Refunds →</a></p>
            <?php endif; ?>
            <?php if ($refundLeft > 0): ?>
                <div class="refund-row">
                    <label>₹ <input type="number" id="refundAmt" min="1" max="<?= e((string)$refundLeft) ?>" step="0.01" value="<?= e(rtrim(rtrim(number_format($refundLeft, 2, '.', ''), '0'), '.')) ?>" aria-label="Refund amount"></label>
                    <button class="btn btn-outline btn-sm" id="refundBtn" data-order="<?= $id ?>">Refund via Razorpay</button>
                </div>
                <p class="hint"><?= $order['payment_status'] === 'partial_refund' ? e(money_exact($refundLeft)) . ' of this payment is left to refund.' : 'Change the amount to refund only a part.' ?></p>
            <?php endif; ?>
        </div>

        <div class="panel">
            <div class="panel-head"><h3><?= aico('shipments') ?> Shipment</h3><?php if ($shipment): ?><a class="btn btn-ghost btn-sm" href="<?= url('admin/shipments/shipment-details.php?id=' . (int)$shipment['id']) ?>">Manage →</a><?php endif; ?></div>
            <?php if ($shipment): ?>
                <div class="kv-list">
                    <div><small>Status</small><b><?= e(ucwords(str_replace('_', ' ', $shipment['status']))) ?></b></div>
                    <div><small>Courier</small><b><?= e($shipment['courier_name'] ?: '—') ?></b></div>
                    <div><small>AWB</small><b class="mono"><?= e($shipment['awb_code'] ?: '—') ?></b></div>
                    <div><small>Mode</small><b><?= $shipment['shipping_provider'] === 'shiprocket' ? 'Shiprocket' : 'Manual' ?></b></div>
                </div>
                <?php if ($shipment['tracking_url']): ?><a class="btn btn-outline btn-sm" target="_blank" rel="noopener" href="<?= e($shipment['tracking_url']) ?>" style="margin-top:10px;"><?= aico('external', 14) ?> Tracking link</a><?php endif; ?>
            <?php elseif ($canShip): ?>
                <p class="muted-text">Not shipped yet.</p>
                <button class="btn btn-gold btn-sm" id="createShipmentBtn" data-order="<?= $id ?>"><?= aico('shipments', 15) ?> Create shipment</button>
            <?php else: ?>
                <p class="muted-text"><?= $final ? 'Nothing to ship.' : 'Waiting for the online payment before this can ship.' ?></p>
            <?php endif; ?>
        </div>
    </div>
</div>

<script<?= csp_nonce_attr() ?>>
document.addEventListener('DOMContentLoaded', function () {
    function wire(btn, url, okMsg, busy, idle, ask) {
        if (!btn) return;
        btn.addEventListener('click', function () {
            (ask ? AGAdmin.confirm(ask, true) : Promise.resolve(true)).then(function (ok) {
                if (!ok) return;
                btn.disabled = true; btn.textContent = busy;
                var amt = btn.id === 'refundBtn' && document.getElementById('refundAmt');
                AGAdmin.post(url, amt ? { order_id: btn.getAttribute('data-order'), amount: amt.value } : { order_id: btn.getAttribute('data-order') })
                    .then(function (r) { AGAdmin.toast(r.success ? okMsg : (r.message || 'Something went wrong'), r.success ? '' : 'bad'); if (r.success) setTimeout(function () { location.reload(); }, 900); else { btn.disabled = false; btn.textContent = idle; } })
                    .catch(function () { AGAdmin.toast('Network error', 'bad'); btn.disabled = false; btn.textContent = idle; });
            });
        });
    }
    wire(document.getElementById('createShipmentBtn'), '/shipment/create-shipment.php', 'Shipment created.', 'Creating…', 'Create shipment');
    wire(document.getElementById('refundBtn'), '/payment/refund.php', 'Refund initiated.', 'Processing…', 'Refund via Razorpay', 'Send this amount back to the customer\'s original payment method?');
});
</script>
<?php require_once ROOT_PATH . '/includes/admin-footer.php'; ?>
