<?php
/** AngResham — Order Tracking Page */
require_once __DIR__ . '/../config/config.php';

$q       = strtoupper(trim($_GET['order'] ?? $_GET['q'] ?? ''));
$phoneIn = preg_replace('/\D/', '', $_GET['phone'] ?? '');
$phoneIn = strlen($phoneIn) > 10 ? substr($phoneIn, -10) : $phoneIn;
$order = null; $items = []; $shipment = null; $events = []; $notFound = false; $needPhone = false; $trackWait = 0;
$me = current_user();

$orderSelect = "SELECT o.*, u.full_name AS customer_name, u.phone AS customer_phone FROM orders o
                  JOIN users u ON u.id = o.user_id";

if ($q !== '') {
    if (preg_match('/^\d{10}$/', $q)) {
        // Phone-only lookup is allowed only for the logged-in owner of that number.
        if ($me && $me['phone'] === $q) {
            $stmt = db()->prepare($orderSelect . " WHERE o.user_id = ? ORDER BY o.id DESC LIMIT 1");
            $stmt->execute([$me['id']]);
            $order = $stmt->fetch() ?: null;
            $notFound = !$order;
        } else {
            $needPhone = true;
            $q = '';
        }
    } else {
        $stmt = db()->prepare($orderSelect . " WHERE o.order_number = ? LIMIT 1");
        $stmt->execute([$q]);
        $cand = $stmt->fetch() ?: null;
        if ($cand && can_view_order($cand)) {
            $order = $cand;
        } elseif ($phoneIn === '') {
            // Never reveal whether an order number exists without the matching phone.
            $needPhone = true;
        } elseif (($trackWait = rate_limit_wait('track-page', client_ip(), 20, 600)) > 0) {
            $notFound = true;   // too many wrong guesses from this address
        } elseif ($cand && substr(preg_replace('/\D/', '', (string)$cand['customer_phone']), -10) === $phoneIn) {
            $order = $cand;
            remember_order((string)$cand['order_number']);   // proved once: this browser may now view / cancel it
        } else {
            rate_limit_hit('track-page', client_ip(), 20, 600);   // only wrong guesses count
            $notFound = true;
        }
    }

    if ($order) {
        $it = db()->prepare("SELECT * FROM order_items WHERE order_id = ?");
        $it->execute([$order['id']]);
        $items = $it->fetchAll();

        $sh = db()->prepare("SELECT * FROM shipments WHERE order_id = ? ORDER BY id DESC LIMIT 1");
        $sh->execute([$order['id']]);
        $shipment = $sh->fetch();

        if ($shipment) {
            $ev = db()->prepare("SELECT * FROM tracking_events WHERE shipment_id = ? ORDER BY event_time DESC, id DESC");
            $ev->execute([$shipment['id']]);
            $events = $ev->fetchAll();
        }
    } else {
        $notFound = true;
    }
}

$shipStatus = $shipment['status'] ?? 'pending';
$timeline = $order ? order_timeline($order['order_status'], $shipStatus, $order['payment_status']) : [];

$page_title     = 'Track your order — AngResham';
$page_css       = [url('orders/track-order.css')];
$active_nav     = 'orders';
$header_variant = 'back';
require_once __DIR__ . '/../includes/header.php';

/* ---- presentation helpers (mapping only — no data logic) ---- */
$fmt = function ($dt, $f = 'd M, h:i A') {
    return (!empty($dt) && $dt !== '0000-00-00 00:00:00' && strtotime($dt)) ? date($f, strtotime($dt)) : '';
};

$payMap = [
    'unpaid' => ['Unpaid', 'warn'], 'paid' => ['Paid', 'ok'], 'failed' => ['Failed', 'bad'],
    'refunded' => ['Refunded', 'muted'], 'partial_refund' => ['Partial refund', 'warn'],
];
$shipMap = [
    'pending' => ['Pending', 'muted'], 'pickup_scheduled' => ['Pickup scheduled', 'warn'],
    'picked_up' => ['Picked up', 'info'], 'in_transit' => ['In transit', 'info'],
    'out_for_delivery' => ['Out for delivery', 'info'], 'delivered' => ['Delivered', 'ok'],
    'cancelled' => ['Cancelled', 'bad'], 'rto' => ['RTO', 'bad'], 'returned' => ['Returned', 'muted'],
];

/* Canonical per-step copy + icons for the 8-step timeline */
$icoBag    = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linejoin="round"><path d="M6 8h12l-1 12H7L6 8Z"/><path d="M9 8V6.5a3 3 0 0 1 6 0V8"/></svg>';
$icoCheckC = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="9"/><path d="m8.5 12 2.5 2.5 4.5-5"/></svg>';
$icoBox    = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linejoin="round"><path d="M3 7.5 12 3l9 4.5v9L12 21 3 16.5v-9Z"/><path d="M3 7.5 12 12l9-4.5M12 12v9"/></svg>';
$icoClock  = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/></svg>';
$icoTruck  = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linejoin="round"><path d="M1 6h13v10H1zM14 9h4l3 3v4h-7"/><circle cx="5.5" cy="18" r="1.6"/><circle cx="17.5" cy="18" r="1.6"/></svg>';
$icoNav    = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linejoin="round"><path d="M3 11 21 3l-8 18-2.4-7.6L3 11Z"/></svg>';
$icoPin    = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><path d="M20 10c0 6-8 12-8 12s-8-6-8-12a8 8 0 0 1 16 0Z"/><circle cx="12" cy="10" r="2.6"/></svg>';
$icoDelivered = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linejoin="round"><path d="M4 11 12 4l8 7"/><path d="M6 10v9h12v-9"/><path d="m9.5 14 2 2 3.5-3.5"/></svg>';

$stepMeta = [
    'Order Placed'     => ['desc' => 'Your order has been placed successfully.', 'icon' => $icoBag,    'time' => $order['placed_at'] ?? null],
    'Order Confirmed'  => ['desc' => 'Your order has been confirmed.',            'icon' => $icoCheckC, 'time' => null],
    'Packed'           => ['desc' => 'Your order has been packed.',               'icon' => $icoBox,    'time' => null],
    'Pickup Scheduled' => ['desc' => 'Pickup scheduled by courier partner.',      'icon' => $icoClock,  'time' => $shipment['pickup_scheduled_at'] ?? null],
    'Shipped'          => ['desc' => 'Your order is on the way.',                 'icon' => $icoTruck,  'time' => $shipment['shipped_at'] ?? null],
    'In Transit'       => ['desc' => 'Your order is in transit.',                 'icon' => $icoNav,    'time' => null],
    'Out for Delivery' => ['desc' => 'Your order is out for delivery.',           'icon' => $icoPin,    'time' => null],
    'Delivered'        => ['desc' => 'Your order has been delivered. Thank you!', 'icon' => $icoDelivered, 'time' => $order['delivered_at'] ?? ($shipment['delivered_at'] ?? null)],
];

$icoCopy  = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linejoin="round"><rect x="9" y="9" width="12" height="12" rx="2"/><path d="M5 15V5a2 2 0 0 1 2-2h8"/></svg>';
$icoCal   = '<svg class="pre" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="5" width="18" height="16" rx="2"/><path d="M3 9h18M8 3v4M16 3v4"/></svg>';
$icoCheck = '<svg class="tl-check" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="m5 12 5 5 9-11"/></svg>';

$ph_title   = 'Track your';
$ph_accent  = 'Order';
$ph_eyebrow = 'From our loom to your door';
$ph_sub     = 'Enter your Order ID and the phone number used for the order.';
$ph_icon    = $icoPin;
$ph_crumbs  = ['Track Order' => null];
$ph_petals  = false;
include __DIR__ . '/../includes/page-hero.php';
?>

<section class="section" style="padding-top:22px;">
    <div class="container" style="max-width:900px;">

        <!-- Lookup form (params/action preserved) -->
        <form class="to-form" method="get" action="<?= url('orders/track-order.php') ?>">
            <label class="to-fieldwrap" aria-label="Order ID">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.2-3.2"/></svg>
                <input type="text" name="order" value="<?= e($q) ?>" placeholder="Order ID (e.g. AR260127-1A2B3)" required>
            </label>
            <?php if (!$me): ?>
            <label class="to-fieldwrap" aria-label="Phone number used for the order">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="M6.6 10.8a15 15 0 0 0 6.6 6.6l2.2-2.2a1 1 0 0 1 1-.24 11 11 0 0 0 3.5.56 1 1 0 0 1 1 1V20a1 1 0 0 1-1 1A17 17 0 0 1 3 4a1 1 0 0 1 1-1h3.5a1 1 0 0 1 1 1 11 11 0 0 0 .56 3.5 1 1 0 0 1-.24 1Z"/></svg>
                <input type="tel" name="phone" value="<?= e($phoneIn) ?>" inputmode="numeric" maxlength="10" placeholder="Phone number used for the order">
            </label>
            <?php endif; ?>
            <button type="submit" class="btn btn-primary">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.2-3.2"/></svg>
                Track order
            </button>
        </form>
        <p class="to-hint">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="9"/><path d="M12 11v5M12 8h.01"/></svg>
            <?= $me ? 'Enter your Order ID, or your registered phone number to see your latest order.' : 'For your privacy, enter both the Order ID and the phone number used for the order.' ?>
        </p>

        <?php if ($needPhone): ?>
            <div class="to-results">
                <div class="panel">
                    <div class="empty-state" style="padding:30px 16px;">
                        <h3>Verify it's you</h3>
                        <p>Please enter your Order ID <b>and</b> the phone number used for the order<?= $me ? '' : ' — or log in to see all your orders' ?>.</p>
                        <?php if (!$me): ?><a class="btn btn-outline btn-sm" href="<?= url('profile/login.php?next=orders/my-orders.php') ?>">Log in to My Orders</a><?php endif; ?>
                    </div>
                </div>
            </div>

        <?php elseif ($notFound): ?>
            <div class="to-results">
                <div class="panel">
                    <div class="empty-state" style="padding:36px 16px;">
                        <div class="emoji" aria-hidden="true"><svg viewBox="0 0 24 24" width="46" height="46" fill="none" stroke="currentColor" stroke-width="1.4" stroke-linecap="round" stroke-linejoin="round"><path d="M21 8 12 3 3 8v8l9 5 9-5V8Z"/><path d="m3 8 9 5 9-5M12 13v8"/><path d="m7.5 5.5 9 5"/></svg></div>
                        <h3>No order found</h3>
                        <?php if ($trackWait > 0): ?>
                        <p>Too many tries from this connection. Please wait <?= e(wait_text($trackWait)) ?> and try again.</p>
                        <?php else: ?>
                        <p>We couldn't find an order matching that Order ID and phone number. Please check both and try again.</p>
                        <?php endif; ?>
                    </div>
                </div>
            </div>

        <?php elseif ($order): ?>
            <?php
            [$osLabel, $osClass] = order_status_label($order['order_status']);
            [$payLabel, $payClass] = $payMap[$order['payment_status']] ?? [ucfirst($order['payment_status']), 'info'];
            [$shLabel, $shClass]   = $shipMap[$shipStatus] ?? [ucwords(str_replace('_', ' ', $shipStatus)), 'info'];
            $isDelivered = $order['order_status'] === 'delivered';
            $placedAt = $fmt($order['placed_at'] ?? null, 'd M Y, h:i A');
            $itemCount = count($items);
            ?>
            <div class="to-results">

                <!-- Order details -->
                <div class="panel">
                    <div class="to-phead">
                        <div class="panel-title">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linejoin="round"><path d="M9 3h6l1 3H8l1-3Z"/><rect x="5" y="6" width="14" height="15" rx="2"/><path d="M9 12h6M9 16h4"/></svg>
                            Order details
                        </div>
                        <span class="pill <?= $osClass ?>">
                            <?php if ($isDelivered): ?><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="m5 12 5 5 9-11"/></svg><?php endif; ?>
                            <?= e($osLabel) ?>
                        </span>
                    </div>

                    <div class="to-grid">
                        <!-- Left: order info -->
                        <div class="to-col">
                            <div class="to-field">
                                <span class="lbl">Order ID</span>
                                <span class="val">
                                    <?= e($order['order_number']) ?>
                                    <button type="button" class="copy-btn" data-copy="<?= e($order['order_number']) ?>" aria-label="Copy Order ID"><?= $icoCopy ?></button>
                                </span>
                            </div>
                            <?php if ($placedAt): ?>
                            <div class="to-field">
                                <span class="lbl">Order date</span>
                                <span class="val"><?= $icoCal ?><?= e($placedAt) ?></span>
                            </div>
                            <?php endif; ?>
                            <?php if (!empty($order['customer_name'])): ?>
                            <div class="to-field">
                                <span class="lbl">Customer name</span>
                                <span class="val"><?= e($order['customer_name']) ?></span>
                            </div>
                            <?php endif; ?>
                            <?php if (!empty($order['customer_phone'])): ?>
                            <div class="to-field">
                                <span class="lbl">Phone number</span>
                                <span class="val"><?= e(mask_phone($order['customer_phone'])) ?></span>
                            </div>
                            <?php endif; ?>
                        </div>

                        <!-- Middle: items -->
                        <div class="to-col mid">
                            <div class="to-items">
                                <?php foreach (array_slice($items, 0, 2) as $it):
                                    $unit = (float)$it['selling_price'] > 0
                                        ? (float)$it['selling_price']
                                        : ((int)$it['quantity'] > 0 ? (float)$it['total_price'] / (int)$it['quantity'] : (float)$it['total_price']);
                                ?>
                                    <div class="oi-row">
                                        <img src="<?= e(image_url($it['product_image'], $it['product_name'])) ?>" alt="">
                                        <div class="oi-info">
                                            <span class="oi-name"><?= e($it['product_name']) ?></span>
                                            <span class="oi-meta"><?= money($unit) ?> × <?= (int)$it['quantity'] ?></span>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                            <?php if ($itemCount > 2): ?>
                                <details class="to-more">
                                    <summary>View all items (<?= $itemCount ?>)
                                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="m6 9 6 6 6-6"/></svg>
                                    </summary>
                                    <div class="to-items">
                                        <?php foreach (array_slice($items, 2) as $it):
                                            $unit = (float)$it['selling_price'] > 0
                                                ? (float)$it['selling_price']
                                                : ((int)$it['quantity'] > 0 ? (float)$it['total_price'] / (int)$it['quantity'] : (float)$it['total_price']);
                                        ?>
                                            <div class="oi-row">
                                                <img src="<?= e(image_url($it['product_image'], $it['product_name'])) ?>" alt="">
                                                <div class="oi-info">
                                                    <span class="oi-name"><?= e($it['product_name']) ?></span>
                                                    <span class="oi-meta"><?= money($unit) ?> × <?= (int)$it['quantity'] ?></span>
                                                </div>
                                            </div>
                                        <?php endforeach; ?>
                                    </div>
                                </details>
                            <?php endif; ?>
                        </div>

                        <!-- Right: statuses + total -->
                        <div class="to-col right">
                            <div class="to-srow">
                                <span class="lbl">Payment status</span>
                                <span class="pill <?= $payClass ?>"><?= e($payLabel) ?></span>
                            </div>
                            <div class="to-srow">
                                <span class="lbl">Order status</span>
                                <span class="pill <?= $osClass ?>"><?= e($osLabel) ?></span>
                            </div>
                            <div class="to-srow">
                                <span class="lbl">Shipment status</span>
                                <span class="pill <?= $shClass ?>"><?= e($shLabel) ?></span>
                            </div>
                            <div class="to-total">
                                <span class="lbl">Total amount</span>
                                <span class="val"><?= money($order['total_amount']) ?></span>
                                <span class="note">(Inclusive of all taxes)</span>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Shipment information -->
                <?php if ($shipment && (!empty($shipment['courier_name']) || !empty($shipment['awb_code']) || !empty($shipment['tracking_url']))): ?>
                <div class="panel">
                    <div class="panel-title">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linejoin="round"><path d="M1 6h13v10H1zM14 9h4l3 3v4h-7"/><circle cx="5.5" cy="18" r="1.6"/><circle cx="17.5" cy="18" r="1.6"/></svg>
                        Shipment information
                    </div>
                    <div class="ship-grid">
                        <?php if (!empty($shipment['courier_name'])): ?>
                        <div class="to-field">
                            <span class="lbl">Courier partner</span>
                            <span class="val"><?= e($shipment['courier_name']) ?></span>
                        </div>
                        <?php endif; ?>
                        <?php if (!empty($shipment['awb_code'])): ?>
                        <div class="to-field">
                            <span class="lbl">AWB number</span>
                            <span class="val">
                                <?= e($shipment['awb_code']) ?>
                                <button type="button" class="copy-btn" data-copy="<?= e($shipment['awb_code']) ?>" aria-label="Copy AWB number"><?= $icoCopy ?></button>
                            </span>
                        </div>
                        <?php endif; ?>
                        <?php if (!empty($shipment['tracking_url'])): ?>
                        <div class="to-field">
                            <span class="lbl">Tracking link</span>
                            <a class="to-track-link" href="<?= e($shipment['tracking_url']) ?>" target="_blank" rel="noopener">
                                Track on <?= e($shipment['courier_name'] ?: 'courier') ?>
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M7 17 17 7M9 7h8v8"/></svg>
                            </a>
                        </div>
                        <?php endif; ?>
                    </div>
                </div>
                <?php endif; ?>

                <!-- Order tracking timeline -->
                <div class="panel">
                    <?php if (in_array($order['order_status'], ['cancelled', 'returned', 'refunded'], true)): ?>
                        <div class="panel-title">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><circle cx="6" cy="19" r="2"/><circle cx="18" cy="5" r="2"/><path d="M8 19h6a4 4 0 0 0 0-8H8a4 4 0 0 1 0-8h4"/></svg>
                            Order tracking
                        </div>
                        <p class="to-cancelled">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="9"/><path d="M15 9l-6 6M9 9l6 6"/></svg>
                            This order is <strong>&nbsp;<?= e($osLabel) ?></strong>.
                        </p>
                    <?php else: ?>
                        <?php
                        $lastUpdated = $order['updated_at'] ?? null;
                        if ($shipment && !empty($shipment['updated_at'])) { $lastUpdated = $shipment['updated_at']; }
                        if (!empty($events) && !empty($events[0]['event_time'])) { $lastUpdated = $events[0]['event_time']; }
                        $lastUpdatedStr = $fmt($lastUpdated, 'd M Y, h:i A');
                        ?>
                        <div class="to-tl-head">
                            <div class="panel-title">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><circle cx="6" cy="19" r="2"/><circle cx="18" cy="5" r="2"/><path d="M8 19h6a4 4 0 0 0 0-8H8a4 4 0 0 1 0-8h4"/></svg>
                                Order tracking
                            </div>
                            <?php if ($lastUpdatedStr): ?>
                                <span class="to-updated">
                                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="M3 12a9 9 0 1 0 3-6.7L3 8"/><path d="M3 3v5h5"/></svg>
                                    Last updated: <?= e($lastUpdatedStr) ?>
                                </span>
                            <?php endif; ?>
                        </div>
                        <div class="timeline">
                            <?php foreach ($timeline as $step):
                                $meta = $stepMeta[$step['label']] ?? ['desc' => '', 'icon' => $icoCheckC, 'time' => null];
                                $stepTime = $fmt($meta['time'] ?? null);
                            ?>
                                <div class="tl-step<?= $step['done'] ? ' done' : '' ?><?= $step['current'] ? ' current' : '' ?>">
                                    <span class="tl-ico"><?= $meta['icon'] ?></span>
                                    <div class="tl-body">
                                        <div class="tl-title"><?= e($step['label']) ?></div>
                                        <?php if (!empty($meta['desc'])): ?><div class="tl-desc"><?= e($meta['desc']) ?></div><?php endif; ?>
                                    </div>
                                    <span class="tl-end">
                                        <?php if ($stepTime): ?><span class="tl-time"><?= e($stepTime) ?></span><?php endif; ?>
                                        <?php if ($step['done']): ?><?= $icoCheck ?><?php endif; ?>
                                    </span>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>

                <?php
                // Cancel: the owner / the browser that placed it, or this browser after proving it above
                $cancelBack  = 'orders/track-order.php?order=' . rawurlencode($order['order_number']);
                include ROOT_PATH . '/includes/cancel-box.php';
                ?>

                <!-- Need help -->
                <div class="to-help">
                    <div class="to-help-txt">
                        <span class="ic"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="M4 14v-2a8 8 0 0 1 16 0v2"/><rect x="2.5" y="13" width="4" height="7" rx="1.5"/><rect x="17.5" y="13" width="4" height="7" rx="1.5"/><path d="M20 19v.5a3 3 0 0 1-3 3h-3"/></svg></span>
                        <div>
                            <strong>Need help?</strong>
                            <span>Our support team is here to assist you.</span>
                        </div>
                    </div>
                    <?= wa_help_link('Hello AngResham, I need help with my order ' . $order['order_number'] . '.', 'Chat on WhatsApp', 'btn btn-wa', 'Contact us', '<svg viewBox="0 0 24 24" fill="currentColor"><path d="M12 2a10 10 0 0 0-8.5 15.3L2 22l4.8-1.5A10 10 0 1 0 12 2Zm5.4 14.1c-.2.6-1.3 1.2-1.8 1.2-.5.1-1 .1-1.7-.1-.4-.1-.9-.3-1.6-.6-2.8-1.2-4.6-4-4.7-4.2-.1-.2-1.1-1.5-1.1-2.8s.7-2 .9-2.2c.2-.3.5-.3.7-.3h.5c.2 0 .4 0 .6.5l.8 1.9c.1.2.1.3 0 .5l-.4.6c-.2.2-.3.4-.1.7.5.8 1 1.3 1.7 1.8.3.2.5.2.7 0l.7-.8c.2-.2.3-.2.6-.1l1.8.9c.2.1.4.2.4.3.1.2.1.7-.1 1.3Z"/></svg>') ?>
                </div>

            </div>

            <script<?= csp_nonce_attr() ?>>
            (function () {
                document.querySelectorAll('.copy-btn[data-copy]').forEach(function (btn) {
                    btn.addEventListener('click', function () {
                        var text = btn.getAttribute('data-copy') || '';
                        var done = function () {
                            btn.classList.add('copied');
                            setTimeout(function () { btn.classList.remove('copied'); }, 1400);
                        };
                        if (navigator.clipboard && navigator.clipboard.writeText) {
                            navigator.clipboard.writeText(text).then(done).catch(function () {});
                        } else {
                            var ta = document.createElement('textarea');
                            ta.value = text; document.body.appendChild(ta); ta.select();
                            try { document.execCommand('copy'); done(); } catch (e) {}
                            document.body.removeChild(ta);
                        }
                    });
                });
            })();
            </script>
        <?php endif; ?>
    </div>
</section>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
