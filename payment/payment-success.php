<?php
/** AngResham — Order / Payment success */
require_once __DIR__ . '/../config/config.php';

$num = trim($_GET['order'] ?? '');
$order = null;
if ($num !== '') {
    $stmt = db()->prepare(
        "SELECT o.*, a.full_name, a.phone, a.address_line1, a.city, a.state, a.pincode
           FROM orders o LEFT JOIN addresses a ON a.id = o.address_id
          WHERE o.order_number = ? LIMIT 1"
    );
    $stmt->execute([$num]);
    $order = $stmt->fetch() ?: null;
    // Only the customer who placed the order (same login or same browser session) sees its details.
    if ($order && !can_view_order($order)) { $order = null; }
}

$items = [];
$payment = null;
if ($order) {
    $it = db()->prepare("SELECT * FROM order_items WHERE order_id = ?");
    $it->execute([$order['id']]);
    $items = $it->fetchAll();
    $pm = db()->prepare("SELECT * FROM payments WHERE order_id = ? ORDER BY id DESC LIMIT 1");
    $pm->execute([$order['id']]);
    $payment = $pm->fetch();
}

$isCod = $payment && $payment['payment_gateway'] === 'cod';

$page_title = 'Order Confirmed — AngResham';
$page_css   = [url('cart/cart.css'), url('checkout/checkout.css')];
$active_nav = '';
require_once __DIR__ . '/../includes/header.php';
?>
<section class="section">
    <div class="container">
        <?php if (!$order): ?>
            <div class="order-result">
                <div class="result-badge ok" data-celebrate>✓</div>
                <h1>Thank <em style="color:var(--rose-gold);font-weight:400;">you!</em></h1>
                <p class="lead">Your order has been received. For your privacy, order details are shown only to the customer who placed it — log in, or track it with your Order ID and phone number.</p>
                <div class="result-actions">
                    <a class="btn btn-primary" href="<?= url('orders/track-order.php') ?>">Track Order</a>
                    <a class="btn btn-outline" href="<?= url('') ?>">Continue Shopping</a>
                </div>
            </div>
        <?php else: ?>
            <div class="order-result">
                <div class="result-badge ok" data-celebrate>✓</div>
                <span class="lx-eyebrow" style="justify-content:center;display:flex;">Thank you for choosing AngResham</span>
                <h1>Order <em style="color:var(--rose-gold);font-weight:400;">Confirmed</em></h1>
                <p class="lead"><?= $isCod ? 'Your Cash on Delivery order is placed.' : 'Your payment was successful.' ?></p>
                <span class="order-num">Order <?= e($order['order_number']) ?></span>

                <div class="order-card">
                    <h3>Order Summary</h3>
                    <?php foreach ($items as $it): ?>
                        <div class="co-line" style="margin-bottom:10px;">
                            <img src="<?= e(image_url($it['product_image'], $it['product_name'])) ?>" alt="">
                            <span class="nm"><b><?= e($it['product_name']) ?></b><small>Qty <?= (int)$it['quantity'] ?></small></span>
                            <span class="lt"><?= money($it['total_price']) ?></span>
                        </div>
                    <?php endforeach; ?>
                    <div class="sum-row"><span>Subtotal</span><span><?= money($order['subtotal']) ?></span></div>
                    <div class="sum-row discount"><span>Discount</span><span>− <?= money($order['discount_amount']) ?></span></div>
                    <div class="sum-row"><span>Shipping</span><span><?= $order['shipping_charge'] > 0 ? money($order['shipping_charge']) : 'FREE' ?></span></div>
                    <div class="sum-row total"><span>Total <?= $isCod ? '(Pay on delivery)' : 'Paid' ?></span><span><?= money($order['total_amount']) ?></span></div>
                </div>

                <div class="order-card">
                    <h3>Delivery Address</h3>
                    <p class="addr">
                        <strong><?= e($order['full_name']) ?></strong> · <?= e($order['phone']) ?><br>
                        <?= e($order['address_line1']) ?><br>
                        <?= e($order['city']) ?>, <?= e($order['state']) ?> — <?= e($order['pincode']) ?>
                    </p>
                </div>

                <div class="result-actions">
                    <a class="btn btn-primary" href="<?= url('orders/track-order.php?order=' . urlencode($order['order_number'])) ?>">Track Order</a>
                    <a class="btn btn-outline" href="<?= url('') ?>">Continue Shopping</a>
                </div>
                <p class="mt-2">
                    <?= wa_help_link('Hello AngResham, I just placed order ' . $order['order_number'] . '. I need some help.', 'Need help? Chat on WhatsApp', '', 'Need help? Contact us', '', 'color:var(--rose-gold);font-size:13.5px;') ?>
                </p>
                <p class="mt-2" style="font-size:13px;color:var(--muted);">Changed your mind? You can
                    <a href="<?= url('orders/track-order.php?order=' . urlencode($order['order_number'])) ?>#cancel" style="color:var(--maroon);font-weight:600;text-decoration:underline;">cancel this order</a> any time before it ships.</p>
            </div>
        <?php endif; ?>
    </div>
</section>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
