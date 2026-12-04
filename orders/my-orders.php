<?php
/** AngResham — My Orders */
require_once __DIR__ . '/../config/config.php';
require_once ROOT_PATH . '/includes/auth.php';
require_login('orders/my-orders.php');
$uid = (int)current_user()['id'];

$stmt = db()->prepare(
    "SELECT o.*,
            (SELECT product_image FROM order_items WHERE order_id=o.id ORDER BY id LIMIT 1) AS first_image,
            (SELECT product_name  FROM order_items WHERE order_id=o.id ORDER BY id LIMIT 1) AS first_name,
            (SELECT COUNT(*)      FROM order_items WHERE order_id=o.id) AS item_count,
            (SELECT status        FROM shipments   WHERE order_id=o.id ORDER BY id DESC LIMIT 1) AS shipment_status,
            (SELECT payment_gateway FROM payments   WHERE order_id=o.id ORDER BY id DESC LIMIT 1) AS payment_gateway
       FROM orders o WHERE o.user_id = ? ORDER BY o.id DESC"
);
$stmt->execute([$uid]);
$orders = $stmt->fetchAll();

/** Payment pill: Paid (green) / COD (amber) / status fallback. */
function payment_pill(array $o): array {
    $status  = strtolower((string)$o['payment_status']);
    $gateway = strtolower((string)($o['payment_gateway'] ?? ''));
    if ($status === 'paid')                                   { return ['Paid', 'ok']; }
    if ($status === 'refunded' || $status === 'partial_refund') { return ['Refunded', 'info']; }
    if ($status === 'failed')                                 { return ['Failed', 'bad']; }
    if ($gateway === 'cod')                                   { return ['COD', 'warn']; }
    return ['Unpaid', 'warn'];
}

/** Shipment status pill class + label. */
function shipment_pill(?string $status): array {
    if (!$status) { return ['Not dispatched', 'muted']; }
    $label = ucwords(str_replace('_', ' ', $status));
    switch ($status) {
        case 'delivered':        return [$label, 'ok'];
        case 'out_for_delivery':
        case 'in_transit':
        case 'picked_up':        return [$label, 'info'];
        case 'pickup_scheduled': return [$label, 'warn'];
        case 'cancelled':
        case 'rto':
        case 'returned':         return [$label, 'bad'];
        default:                 return [$label, 'muted'];
    }
}

$page_title = 'My Orders — AngResham';
$page_css   = [url('orders/my-orders.css')];
$active_nav    = 'orders';
$header_variant = 'maroon';
require_once __DIR__ . '/../includes/header.php';

$ph_title   = 'My';
$ph_accent  = 'Orders';
$ph_eyebrow = 'Your purchases';
$ph_sub     = 'Track and manage your saree purchases';
$ph_icon    = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linejoin="round"><path d="M5 4h14v16l-7-3-7 3z"/></svg>';
$ph_crumbs  = ['Profile' => url('profile/'), 'Orders' => null];
include __DIR__ . '/../includes/page-hero.php';
?>
<section class="section orders-page">
    <div class="container" style="max-width:720px;">

        <?php if (!$orders): ?>
            <div class="empty-ornate">
                <div class="art">
                    <svg viewBox="0 0 96 96" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linejoin="round" stroke-linecap="round"><path d="M16 34 48 20l32 14-32 14-32-14Z"/><path d="M16 34v28l32 14 32-14V34"/><path d="M48 48v28"/><path d="M32 27l32 14"/></svg>
                </div>
                <h3>No orders yet</h3>
                <p>Your orders will appear here once you shop.</p>
                <a class="btn btn-primary" href="<?= url('products/') ?>">Explore sarees</a>
            </div>
        <?php else: ?>
            <?php foreach ($orders as $o):
                [$osLabel, $osClass]     = order_status_label($o['order_status']);
                [$payLabel, $payClass]   = payment_pill($o);
                [$shipLabel, $shipClass] = shipment_pill($o['shipment_status']);
                $extra = (int)$o['item_count'] - 1;
            ?>
                <div class="order-card">
                    <div class="oc-head">
                        <img class="oc-thumb" src="<?= e(image_url($o['first_image'], $o['first_name'] ?: 'Saree')) ?>" alt="">
                        <div class="oc-main">
                            <div class="oc-idrow">
                                <span class="oc-id">Order ID: #<?= e($o['order_number']) ?></span>
                                <span class="pill <?= $payClass ?>"><?= e($payLabel) ?></span>
                            </div>
                            <div class="oc-name"><?= e($o['first_name'] ?: 'Saree') ?><?= $extra > 0 ? ' +' . $extra . ' more' : '' ?></div>
                            <div class="oc-meta"><?= (int)$o['item_count'] ?> item<?= (int)$o['item_count'] === 1 ? '' : 's' ?> in this order</div>
                            <div class="oc-price"><?= money($o['total_amount']) ?></div>
                        </div>
                    </div>

                    <div class="oc-statusrow">
                        <div class="oc-stat">
                            <span class="k">Order status</span>
                            <span class="pill <?= $osClass ?>"><?= e($osLabel) ?></span>
                        </div>
                        <div class="oc-stat">
                            <span class="k">Shipment status</span>
                            <span class="pill <?= $shipClass ?>"><?= e($shipLabel) ?></span>
                        </div>
                    </div>

                    <div class="oc-foot">
                        <span class="oc-date">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="5" width="18" height="16" rx="2"/><path d="M8 3v4M16 3v4M3 10h18"/></svg>
                            Ordered on <?= date('d M Y', strtotime($o['placed_at'])) ?>
                        </span>
                        <div class="oc-cta">
                            <?php if (customer_can_cancel($o, $o['shipment_status'] ? ['status' => $o['shipment_status']] : null)): ?>
                                <a class="btn btn-ghost btn-sm" style="color:#B3324A;" href="<?= url('orders/order-details.php?order=' . urlencode($o['order_number'])) ?>#cancel">Cancel</a>
                            <?php endif; ?>
                            <a class="btn btn-ghost btn-sm" href="<?= url('orders/order-details.php?order=' . urlencode($o['order_number'])) ?>">View details</a>
                            <?php if (order_trackable($o)): ?>
                                <a class="btn btn-primary btn-sm" href="<?= url('orders/track-order.php?order=' . urlencode($o['order_number'])) ?>">Track order</a>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>

        <div class="help-banner">
            <div class="hb-txt">
                <strong>Need help with your order?</strong>
                <span>Chat with us on WhatsApp for quick support.</span>
            </div>
            <?= wa_help_link('Hello AngResham, I need help with my order.', 'Chat on WhatsApp', 'btn btn-wa btn-sm', 'Contact us', '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 2a10 10 0 0 0-8.6 15l-1.4 5 5.1-1.3A10 10 0 1 0 12 2Zm5.3 14.1c-.2.6-1.3 1.2-1.8 1.2-.5.1-1 .1-1.7-.1-.4-.1-.9-.3-1.6-.6-2.8-1.2-4.6-4-4.7-4.2-.1-.2-1.1-1.5-1.1-2.8 0-1.3.7-2 .9-2.3.2-.3.5-.3.7-.3h.5c.2 0 .4 0 .6.5.2.5.7 1.8.8 1.9.1.1.1.3 0 .5-.1.2-.2.4-.3.5-.2.2-.3.4-.2.6.1.2.6 1 1.4 1.7 1 .8 1.7 1.1 1.9 1.2.2.1.4.1.5-.1.1-.2.6-.7.8-.9.2-.2.3-.2.6-.1.2.1 1.5.7 1.7.9.2.1.4.2.5.3.1.2.1.7-.1 1.3Z"/></svg>') ?>
        </div>
    </div>
</section>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
