<?php
/** AngResham — Order details (owner only) */
require_once __DIR__ . '/../config/config.php';
require_once ROOT_PATH . '/includes/auth.php';
require_login();
$uid = (int)current_user()['id'];

$num = trim($_GET['order'] ?? '');
$stmt = db()->prepare(
    "SELECT o.*, a.full_name, a.phone, a.address_line1, a.address_line2, a.city, a.state, a.pincode
       FROM orders o LEFT JOIN addresses a ON a.id = o.address_id
      WHERE o.order_number = ? AND o.user_id = ? LIMIT 1"
);
$stmt->execute([$num, $uid]);
$order = $stmt->fetch();

if (!$order) {
    $nf_title   = 'Order not found';
    $nf_message = 'We couldn\'t find that order in your account. Check My Orders for everything you\'ve placed.';
    include ROOT_PATH . '/includes/not-found.php';
    exit;
}

$page_title     = 'Order Details — AngResham';
$page_css       = [url('orders/orders.css'), url('checkout/checkout.css')];
$active_nav     = 'orders';
$header_variant = 'title';
$header_title   = 'Order Details';
require_once __DIR__ . '/../includes/header.php';

$it = db()->prepare("SELECT * FROM order_items WHERE order_id = ?");
$it->execute([$order['id']]);
$items = $it->fetchAll();

$pm = db()->prepare("SELECT * FROM payments WHERE order_id = ? ORDER BY id DESC LIMIT 1");
$pm->execute([$order['id']]);
$payment = $pm->fetch();

$sh = db()->prepare("SELECT * FROM shipments WHERE order_id = ? ORDER BY id DESC LIMIT 1");
$sh->execute([$order['id']]);
$shipment = $sh->fetch();

[$osLabel, $osClass] = order_status_label($order['order_status']);
$canCancel = in_array($order['order_status'], ['pending', 'confirmed', 'processing'], true);

// Returns: allowed within the return window after delivery, one open request at a time.
$rr = db()->prepare("SELECT * FROM refund_requests WHERE order_id = ? ORDER BY id DESC LIMIT 1");
$rr->execute([$order['id']]);
$returnReq   = $rr->fetch() ?: null;
$returnDays  = return_window_days();
$deliveredTs = !empty($order['delivered_at']) ? strtotime($order['delivered_at']) : 0;
$returnUntil = $deliveredTs ? $deliveredTs + $returnDays * 86400 : 0;
$canReturn   = $order['order_status'] === 'delivered' && $deliveredTs && time() <= $returnUntil
            && (!$returnReq || in_array($returnReq['status'], ['rejected', 'cancelled'], true));
$returnReasons = return_reasons();

// Cancel results are shown by the cancel card itself (with success / error colour)
$flash = empty($_SESSION['flash_type']) ? ($_SESSION['flash'] ?? '') : '';
if ($flash !== '') { unset($_SESSION['flash']); }

$ph_title   = 'Order';
$ph_accent  = 'Details';
$ph_eyebrow = 'Order ' . $order['order_number'];
$ph_crumbs  = ['My Orders' => url('orders/my-orders.php'), $order['order_number'] => null];
$ph_compact = true;
$ph_petals  = false;
include __DIR__ . '/../includes/page-hero.php';
?>
<section class="section" style="padding-top:18px;">
    <div class="container" style="max-width:680px;">
        <?php if ($flash): ?><p class="note-pill" style="margin-bottom:14px;"><?= e($flash) ?></p><?php endif; ?>
        <div class="track-card">
            <div class="track-head">
                <div><span class="tk-label">Order</span><h2 class="tk-num"><?= e($order['order_number']) ?></h2></div>
                <span class="status-chip <?= $osClass ?>"><?= e($osLabel) ?></span>
            </div>
            <div class="tk-meta">
                <div><span>Placed</span><strong><?= date('d M Y', strtotime($order['placed_at'])) ?></strong></div>
                <div><span>Payment</span><strong><?= ucfirst($order['payment_status']) ?> (<?= e($payment['payment_gateway'] ?? '—') ?>)</strong></div>
                <?php if ($shipment && $shipment['awb_code']): ?><div><span>AWB</span><strong><?= e($shipment['awb_code']) ?></strong></div><?php endif; ?>
            </div>
        </div>

        <?php $cancelBack = 'orders/order-details.php?order=' . rawurlencode($order['order_number']); include ROOT_PATH . '/includes/cancel-box.php'; ?>

        <div class="track-card">
            <h3 class="tk-section">Items</h3>
            <?php foreach ($items as $i): ?>
                <div class="co-line" style="margin-bottom:10px;">
                    <img src="<?= e(image_url($i['product_image'], $i['product_name'])) ?>" alt="">
                    <span class="nm"><b><?= e($i['product_name']) ?></b><small>Qty <?= (int)$i['quantity'] ?> · <?= money($i['selling_price']) ?></small></span>
                    <span class="lt"><?= money($i['total_price']) ?></span>
                </div>
            <?php endforeach; ?>
            <div class="sum-row"><span>Subtotal</span><span><?= money($order['subtotal']) ?></span></div>
            <?php if ((float)$order['discount_amount'] > 0): ?><div class="sum-row discount"><span>Discount</span><span>− <?= money($order['discount_amount']) ?></span></div><?php endif; ?>
            <div class="sum-row"><span>Shipping</span><span><?= $order['shipping_charge'] > 0 ? money($order['shipping_charge']) : 'FREE' ?></span></div>
            <div class="sum-row total"><span>Total</span><span><?= money($order['total_amount']) ?></span></div>
        </div>

        <div class="track-card">
            <h3 class="tk-section">Delivery Address</h3>
            <p class="addr"><strong><?= e($order['full_name']) ?></strong> · <?= e($order['phone']) ?><br>
            <?= e($order['address_line1']) ?><br><?= e($order['city']) ?>, <?= e($order['state']) ?> — <?= e($order['pincode']) ?></p>
        </div>

        <?php if ($returnReq && !in_array($returnReq['status'], ['cancelled'], true)): ?>
            <?php [$rrLabel, $rrClass] = return_status_label($returnReq['status']); ?>
            <div class="track-card">
                <h3 class="tk-section">Return / Refund</h3>
                <p class="rr-line"><span class="pill <?= $rrClass ?>"><?= e($rrLabel) ?></span> <span>Requested <?= e(date('d M Y', strtotime($returnReq['requested_at']))) ?> · <?= e($returnReq['reason']) ?></span></p>
                <?php if (!empty($returnReq['admin_note'])): ?><p class="rr-note"><b>Note from AngResham:</b> <?= nl2br(e($returnReq['admin_note'])) ?></p><?php endif; ?>
            </div>
        <?php endif; ?>

        <?php if ($canReturn): ?>
            <details class="track-card return-box" id="return">
                <summary>Need to return this order? <small>Available until <?= e(date('d M Y', $returnUntil)) ?></small></summary>
                <form method="post" action="<?= url('orders/request-return.php') ?>">
                    <?= csrf_field() ?>
                    <input type="hidden" name="order_id" value="<?= (int)$order['id'] ?>">
                    <div class="field">
                        <label for="rrReason">Reason <span class="req">*</span></label>
                        <select class="form-select" id="rrReason" name="reason" required>
                            <option value="">Choose a reason</option>
                            <?php foreach ($returnReasons as $r): ?><option><?= e($r) ?></option><?php endforeach; ?>
                        </select>
                    </div>
                    <div class="field">
                        <label for="rrDesc">Tell us more</label>
                        <textarea class="form-textarea" id="rrDesc" name="description" maxlength="2000" placeholder="What went wrong? Photos can be shared with our team after we contact you."></textarea>
                    </div>
                    <p class="form-hint">Sarees must be unused, with tags and the blouse piece intact. See our <a href="<?= url('legal/return-refund-policy.php') ?>" style="color:var(--rose-gold);font-weight:600;">return policy</a>.</p>
                    <button class="btn btn-primary btn-block" type="submit">Request return</button>
                </form>
            </details>
        <?php endif; ?>

        <div class="or-foot">
            <?php if (order_trackable($order)): ?>
                <a class="btn btn-primary btn-sm" href="<?= url('orders/track-order.php?order=' . urlencode($order['order_number'])) ?>">Track Order</a>
            <?php endif; ?>
            <?php if (invoice_available($order)): ?>
                <a class="btn btn-outline btn-sm" href="<?= url('orders/invoice.php?order=' . urlencode($order['order_number'])) ?>" target="_blank" rel="noopener">Invoice</a>
            <?php endif; ?>
            <?= wa_help_link('Hello AngResham, I need help with order ' . $order['order_number'] . '.', 'WhatsApp Help', 'btn btn-outline btn-sm', 'Get Help') ?>
            <?php if (customer_can_cancel($order, $shipment ?: null)): ?>
                <a class="btn btn-outline btn-sm" style="color:#B3324A;border-color:#E6B0AA;" href="#cancel" onclick="var d=document.getElementById('cancel');if(d){d.open=true;}">Cancel order</a>
            <?php endif; ?>
        </div>
    </div>
</section>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
