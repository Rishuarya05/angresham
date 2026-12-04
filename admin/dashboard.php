<?php
/** AngResham — Admin Dashboard */
require_once __DIR__ . '/../config/config.php';
$admin_title  = 'Dashboard';
$admin_active = 'dashboard';
$admin_hide_pagehead = true;
require_once ROOT_PATH . '/includes/admin-header.php';

$one = fn($sql) => db()->query($sql)->fetchColumn();
// "Counted" orders = real sales: confirmed onwards, not cancelled/refunded.
$counted = "o.order_status IN ('confirmed','processing','shipped','delivered','return_requested')";

$rev30   = (float)$one("SELECT COALESCE(SUM(total_amount),0) FROM orders o WHERE $counted AND o.placed_at >= NOW() - INTERVAL 30 DAY");
$revPrev = (float)$one("SELECT COALESCE(SUM(total_amount),0) FROM orders o WHERE $counted AND o.placed_at >= NOW() - INTERVAL 60 DAY AND o.placed_at < NOW() - INTERVAL 30 DAY");
$ord30   = (int)$one("SELECT COUNT(*) FROM orders o WHERE $counted AND o.placed_at >= NOW() - INTERVAL 30 DAY");
$ordPrev = (int)$one("SELECT COUNT(*) FROM orders o WHERE $counted AND o.placed_at >= NOW() - INTERVAL 60 DAY AND o.placed_at < NOW() - INTERVAL 30 DAY");
$aov     = $ord30 ? $rev30 / $ord30 : 0;
$custTotal = (int)$one("SELECT COUNT(*) FROM users WHERE status <> 'deleted'");
$cust30    = (int)$one("SELECT COUNT(*) FROM users WHERE created_at >= NOW() - INTERVAL 30 DAY");
$liveProducts = (int)$one("SELECT COUNT(*) FROM products WHERE status IN ('active','out_of_stock')");
$trend = function (float $now, float $before): array {
    if ($before <= 0) { return $now > 0 ? ['New', 'up'] : ['—', 'flat']; }
    $p = ($now - $before) / $before * 100;
    return [($p >= 0 ? '+' : '−') . number_format(abs($p), 0) . '%', $p > 0.5 ? 'up' : ($p < -0.5 ? 'down' : 'flat')];
};
[$revTrend, $revDir] = $trend($rev30, $revPrev);
[$ordTrend, $ordDir] = $trend($ord30, $ordPrev);

// Last 14 days of sales for the chart
$daily = db()->query("SELECT DATE(o.placed_at) d, SUM(total_amount) s, COUNT(*) n FROM orders o WHERE $counted AND o.placed_at >= CURDATE() - INTERVAL 13 DAY GROUP BY DATE(o.placed_at)")->fetchAll(PDO::FETCH_UNIQUE);
$days = [];
for ($i = 13; $i >= 0; $i--) {
    $d = date('Y-m-d', strtotime("-$i day"));
    $days[] = ['d' => $d, 's' => (float)($daily[$d]['s'] ?? 0), 'n' => (int)($daily[$d]['n'] ?? 0)];
}
$maxDay  = max(array_column($days, 's')) ?: 1;
$sum14   = array_sum(array_column($days, 's'));
$ord14   = array_sum(array_column($days, 'n'));

// Things that need the admin
$toShip      = (int)$one("SELECT COUNT(*) FROM orders o WHERE o.order_status IN ('confirmed','processing') AND NOT EXISTS (SELECT 1 FROM shipments s WHERE s.order_id = o.id)");
$awaitPay    = (int)$one("SELECT COUNT(*) FROM orders WHERE order_status = 'pending' AND payment_status IN ('unpaid','failed') AND placed_at >= NOW() - INTERVAL 2 DAY");
$thr         = max(1, auto_num('low_stock_threshold', 3));
$lowStock    = (int)$one("SELECT COUNT(*) FROM products WHERE stock_quantity BETWEEN 1 AND $thr AND status IN ('active','out_of_stock')");
$soldOut     = (int)$one("SELECT COUNT(*) FROM products WHERE stock_quantity <= 0 AND status IN ('active','out_of_stock')");
// Order flow — where every live order is right now, with the next thing to do
$flow = [
    ['clock',     'Awaiting payment', (int)$one("SELECT COUNT(*) FROM orders WHERE order_status = 'pending'"), 'Online orders not paid yet — released automatically if unpaid', 'admin/orders/manage-orders.php?status=pending', 'See orders'],
    ['products',  'To pack',          (int)$one("SELECT COUNT(*) FROM orders WHERE order_status = 'confirmed'"), 'Confirmed — pack them and print slips', 'admin/orders/manage-orders.php?status=to_pack', 'Pack &amp; print slips →'],
    ['shipments', 'Ready to ship',    (int)$one("SELECT COUNT(*) FROM orders WHERE order_status = 'processing'"), 'Packed — hand to the courier, add tracking', 'admin/orders/manage-orders.php?status=processing', 'Add tracking →'],
    ['orders',    'On the way',       (int)$one("SELECT COUNT(*) FROM orders WHERE order_status = 'shipped'"), 'With the courier', 'admin/orders/manage-orders.php?status=shipped', 'Mark delivered →'],
    ['check',     'Delivered · 7 days', (int)$one("SELECT COUNT(*) FROM orders WHERE order_status = 'delivered' AND delivered_at >= NOW() - INTERVAL 7 DAY"), 'Review requests go out automatically', 'admin/orders/manage-orders.php?status=delivered', 'View →'],
];
$quick = [
    ['add',      'Add a saree',            'Photos, price, stock',          'admin/products/add-product.php', false],
    ['invoice',  'Print packing slips',    'Everything waiting to ship',    'admin/orders/print.php?type=slip&scope=to_ship', true],
    ['upload',   'Import tracking numbers','Courier CSV → orders shipped',  'admin/shipments/manage-shipments.php#import', false],
    ['upload',   'Update stock & prices',  'From a spreadsheet',            'admin/products/manage-products.php?import=1', false],
    ['coupons',  'Create a promo code',    'Shows on the homepage too',     'admin/coupons/index.php', false],
    ['download', 'Export orders',          'CSV for Excel / Sheets',        'admin/orders/export.php', false],
];

$attention = [
    ['Orders to ship',        $toShip,         'shipments', 'admin/shipments/manage-shipments.php', 'Confirmed and waiting for a shipment'],
    ['Returns & refunds',     $openReturns,    'returns',   'admin/returns/index.php',              'Requests waiting for a decision'],
    ['Reviews to approve',    $pendingReviews, 'reviews',   'admin/reviews/index.php',              'Customers are waiting to see them'],
    ['New enquiries',         $newEnquiries,   'enquiries', 'admin/enquiries/index.php',            'Messages from the Contact page'],
    ['Low stock',             $lowStock,       'alert',     'admin/products/manage-products.php?filter=low', 'At or below ' . $thr . ' pieces'],
    ['Sold out',              $soldOut,        'products',  'admin/products/manage-products.php?filter=out', 'Showing "Notify me" on the store'],
    ['Awaiting online payment', $awaitPay,     'clock',     'admin/orders/manage-orders.php?status=pending', 'Placed in the last 2 days, not paid yet'],
];
$attentionOpen = array_filter($attention, fn($a) => $a[1] > 0);

$recent = db()->query(
    "SELECT o.id, o.order_number, o.total_amount, o.order_status, o.payment_status, o.placed_at, u.full_name,
            (SELECT payment_gateway FROM payments WHERE order_id = o.id ORDER BY id DESC LIMIT 1) AS gateway
       FROM orders o JOIN users u ON u.id = o.user_id ORDER BY o.id DESC LIMIT 7"
)->fetchAll();

$lowStockItems = db()->query(
    "SELECT p.id, p.name, p.stock_quantity,
            (SELECT image_url FROM product_images i WHERE i.product_id = p.id ORDER BY is_primary DESC, sort_order, id LIMIT 1) AS img
       FROM products p WHERE p.stock_quantity <= $thr AND p.status IN ('active','out_of_stock') ORDER BY p.stock_quantity ASC, p.id DESC LIMIT 6"
)->fetchAll();

$topSellers = db()->query(
    "SELECT oi.product_id, MAX(oi.product_name) AS name, SUM(oi.quantity) AS qty, SUM(oi.total_price) AS revenue,
            (SELECT image_url FROM product_images i WHERE i.product_id = oi.product_id ORDER BY is_primary DESC, sort_order, id LIMIT 1) AS img
       FROM order_items oi JOIN orders o ON o.id = oi.order_id
      WHERE $counted AND o.placed_at >= NOW() - INTERVAL 90 DAY
      GROUP BY oi.product_id ORDER BY qty DESC, revenue DESC LIMIT 5"
)->fetchAll();

$hour = (int)date('G');
$greet = $hour < 12 ? 'Good morning' : ($hour < 17 ? 'Good afternoon' : 'Good evening');
$firstName = explode(' ', trim($adminName))[0];
?>
<section class="dash-hero">
    <div>
        <span class="dh-eyebrow"><?= date('l, d F Y') ?></span>
        <h1><?= e($greet) ?>, <em><?= e($firstName) ?></em></h1>
        <p><?= $attentionOpen ? count($attentionOpen) . ' thing' . (count($attentionOpen) === 1 ? '' : 's') . ' need' . (count($attentionOpen) === 1 ? 's' : '') . ' your attention today.' : 'You\'re all caught up — nothing is waiting on you.' ?></p>
    </div>
    <div class="dh-actions">
        <a class="btn btn-gold" href="<?= url('admin/products/add-product.php') ?>"><?= aico('plus', 16) ?> Add saree</a>
        <a class="btn btn-glass" href="<?= url('admin/coupons/index.php') ?>"><?= aico('coupons', 16) ?> Promo code</a>
        <a class="btn btn-glass" href="<?= url('admin/banners/manage-banners.php') ?>"><?= aico('banners', 16) ?> Banner</a>
    </div>
</section>

<div class="flow-strip" aria-label="Order flow">
    <?php foreach ($flow as $i => [$fic, $flabel, $fn, $fhint, $fhref, $fcta]): $hot = $fn > 0 && in_array($i, [1, 2, 3], true); ?>
        <a class="flow-step<?= $hot ? ' hot' : '' ?>" href="<?= url($fhref) ?>">
            <span class="fs-top"><span class="fs-ic"><?= aico($fic, 17) ?></span><span class="fs-n"><?= $fn ?></span></span>
            <b><?= e($flabel) ?></b>
            <small><?= e($fhint) ?></small>
            <?php if ($fn > 0): ?><span class="fs-cta"><?= $fcta ?></span><?php endif; ?>
        </a>
    <?php endforeach; ?>
</div>

<div class="kpi-grid">
    <a class="kpi" href="<?= url('admin/payments/manage-payments.php') ?>">
        <span class="kpi-ic"><?= aico('rupee', 20) ?></span>
        <span class="kpi-label">Sales · last 30 days</span>
        <span class="kpi-val"><?= money($rev30) ?></span>
        <span class="kpi-trend <?= $revDir ?>"><?= e($revTrend) ?> <small>vs previous 30 days</small></span>
    </a>
    <a class="kpi" href="<?= url('admin/orders/manage-orders.php') ?>">
        <span class="kpi-ic"><?= aico('orders', 20) ?></span>
        <span class="kpi-label">Orders · last 30 days</span>
        <span class="kpi-val"><?= $ord30 ?></span>
        <span class="kpi-trend <?= $ordDir ?>"><?= e($ordTrend) ?> <small>vs previous 30 days</small></span>
    </a>
    <div class="kpi">
        <span class="kpi-ic"><?= aico('gift', 20) ?></span>
        <span class="kpi-label">Average order</span>
        <span class="kpi-val"><?= money($aov) ?></span>
        <span class="kpi-trend flat"><small>across the last 30 days</small></span>
    </div>
    <a class="kpi" href="<?= url('admin/customers/manage-customers.php') ?>">
        <span class="kpi-ic"><?= aico('customers', 20) ?></span>
        <span class="kpi-label">Customers</span>
        <span class="kpi-val"><?= $custTotal ?></span>
        <span class="kpi-trend <?= $cust30 ? 'up' : 'flat' ?>"><?= $cust30 ? '+' . $cust30 : '—' ?> <small>new this month · <?= $liveProducts ?> sarees live</small></span>
    </a>
</div>

<div class="dash-split">
    <section class="panel chart-panel">
        <div class="panel-head">
            <div><h3>Daily sales</h3><span class="ph-count">Last 14 days · <?= money($sum14) ?> from <?= $ord14 ?> order<?= $ord14 === 1 ? '' : 's' ?></span></div>
            <a class="btn btn-ghost btn-sm" href="<?= url('admin/orders/manage-orders.php') ?>">All orders <?= aico('arrow', 14) ?></a>
        </div>
        <?php if ($sum14 <= 0): ?>
            <div class="chart-empty"><?= aico('sparkle', 26) ?><p>No sales in the last 14 days yet. Confirmed orders will appear here day by day.</p></div>
        <?php endif; ?>
        <div class="bar-chart<?= $sum14 <= 0 ? ' is-empty' : '' ?>" role="img" aria-label="Daily sales for the last 14 days">
            <div class="bc-grid" aria-hidden="true"><?php if ($sum14 > 0): ?><span><?= money($maxDay) ?></span><span><?= money($maxDay / 2) ?></span><span>₹ 0</span><?php endif; ?></div>
            <div class="bc-bars">
                <?php foreach ($days as $i => $d): $h = $d['s'] > 0 ? max(3, round($d['s'] / $maxDay * 100)) : 0; ?>
                    <div class="bc-col" tabindex="0" data-tip="<?= e(date('D d M', strtotime($d['d']))) ?> · <?= e(money($d['s'])) ?> · <?= $d['n'] ?> order<?= $d['n'] === 1 ? '' : 's' ?>">
                        <span class="bc-bar" style="--h:<?= $h ?>"></span>
                        <span class="bc-x"><?= $i % 2 === 0 || $i === 13 ? e(date('d M', strtotime($d['d']))) : '' ?></span>
                    </div>
                <?php endforeach; ?>
            </div>
            <div class="bc-tip" hidden></div>
        </div>
        <table class="sr-only"><caption>Daily sales</caption><tr><th>Day</th><th>Sales</th><th>Orders</th></tr>
            <?php foreach ($days as $d): ?><tr><td><?= e($d['d']) ?></td><td><?= e(money($d['s'])) ?></td><td><?= $d['n'] ?></td></tr><?php endforeach; ?></table>
    </section>

    <section class="panel attention" id="attention">
        <div class="panel-head"><h3>Needs you</h3><span class="ph-count"><?= array_sum(array_column($attentionOpen, 1)) ?: 'All clear' ?></span></div>
        <ul class="att-list">
            <?php foreach ($attention as [$label, $n, $ic, $href, $hint]): ?>
                <li class="<?= $n > 0 ? 'on' : '' ?>">
                    <a href="<?= url($href) ?>">
                        <span class="att-ic"><?= aico($ic, 17) ?></span>
                        <span class="att-txt"><b><?= e($label) ?></b><small><?= e($hint) ?></small></span>
                        <span class="att-n"><?= $n > 0 ? $n : aico('check', 15) ?></span>
                    </a>
                </li>
            <?php endforeach; ?>
        </ul>
    </section>
</div>

<div class="dash-split">
    <section class="panel flush">
        <div class="panel-head padded"><h3>Recent orders</h3><a class="btn btn-ghost btn-sm" href="<?= url('admin/orders/manage-orders.php') ?>">View all <?= aico('arrow', 14) ?></a></div>
        <div class="table-wrap">
            <table class="data">
                <thead><tr><th>Order</th><th>Customer</th><th>Amount</th><th>Payment</th><th>Status</th></tr></thead>
                <tbody>
                <?php if (!$recent): ?>
                    <tr><td colspan="5" class="empty-cell"><?= aico('orders', 26) ?><br>No orders yet — they'll appear here the moment someone checks out.</td></tr>
                <?php else: foreach ($recent as $o):
                    [$osL, $osC] = order_status_label($o['order_status']);
                    $payC = $o['payment_status'] === 'paid' ? 'ok' : ($o['payment_status'] === 'failed' ? 'bad' : 'warn'); ?>
                    <tr>
                        <td><a class="link-strong" href="<?= url('admin/orders/order-details.php?id=' . (int)$o['id']) ?>"><?= e($o['order_number']) ?></a><br><small><?= date('d M, h:i A', strtotime($o['placed_at'])) ?></small></td>
                        <td><?= e($o['full_name']) ?></td>
                        <td><b><?= money($o['total_amount']) ?></b></td>
                        <td><span class="badge <?= $payC ?>"><?= $o['gateway'] === 'cod' ? 'COD · ' : '' ?><?= e(ucfirst($o['payment_status'])) ?></span></td>
                        <td><span class="badge <?= $osC ?>"><?= e($osL) ?></span></td>
                    </tr>
                <?php endforeach; endif; ?>
                </tbody>
            </table>
        </div>
    </section>

    <div class="dash-stack">
        <section class="panel">
            <div class="panel-head"><h3>Quick actions</h3><button type="button" class="btn btn-ghost btn-sm" data-cmd-open><?= aico('search', 14) ?> More <kbd>Ctrl K</kbd></button></div>
            <div class="quick-grid two">
                <?php foreach ($quick as [$qic, $qt, $qs, $qh, $qblank]): ?>
                    <a class="quick" href="<?= url($qh) ?>"<?= $qblank ? ' target="_blank" rel="noopener"' : '' ?>><span class="q-ic"><?= aico($qic, 18) ?></span><span><b><?= e($qt) ?></b><small><?= e($qs) ?></small></span></a>
                <?php endforeach; ?>
            </div>
        </section>
        <section class="panel">
            <div class="panel-head"><h3>Low stock</h3><a class="btn btn-ghost btn-sm" href="<?= url('admin/products/manage-products.php?filter=low') ?>">Manage <?= aico('arrow', 14) ?></a></div>
            <?php if (!$lowStockItems): ?>
                <p class="muted-text"><?= aico('check', 15) ?> Everything is well stocked.</p>
            <?php else: ?>
                <ul class="mini-list">
                    <?php foreach ($lowStockItems as $p): ?>
                        <li><a href="<?= url('admin/products/edit-product.php?id=' . (int)$p['id']) ?>">
                            <img src="<?= e(image_url($p['img'], $p['name'], (int)$p['id'])) ?>" alt="" loading="lazy">
                            <span><b><?= e($p['name']) ?></b><small><?= (int)$p['stock_quantity'] === 0 ? 'Sold out' : (int)$p['stock_quantity'] . ' left' ?></small></span>
                            <span class="badge <?= (int)$p['stock_quantity'] === 0 ? 'bad' : 'warn' ?>"><?= (int)$p['stock_quantity'] ?></span>
                        </a></li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </section>
        <section class="panel">
            <div class="panel-head"><h3>Best sellers</h3><span class="ph-count">Last 90 days</span></div>
            <?php if (!$topSellers): ?>
                <p class="muted-text">Your best-selling sarees will be ranked here once orders come in.</p>
            <?php else: ?>
                <ol class="mini-list ranked">
                    <?php foreach ($topSellers as $t): ?>
                        <li><a href="<?= $t['product_id'] ? url('admin/products/edit-product.php?id=' . (int)$t['product_id']) : '#' ?>">
                            <img src="<?= e(image_url($t['img'], $t['name'], (int)$t['product_id'])) ?>" alt="" loading="lazy">
                            <span><b><?= e($t['name']) ?></b><small><?= (int)$t['qty'] ?> sold · <?= money($t['revenue']) ?></small></span>
                        </a></li>
                    <?php endforeach; ?>
                </ol>
            <?php endif; ?>
        </section>
    </div>
</div>
<?php require_once ROOT_PATH . '/includes/admin-footer.php'; ?>
