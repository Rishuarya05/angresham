<?php
/** AngResham — Admin: Shipment details, tracking timeline, and manual updates (when Shiprocket isn't used). */
require_once __DIR__ . '/../../config/config.php';
require_once ROOT_PATH . '/includes/auth.php';
require_once ROOT_PATH . '/includes/admin-orders.php';
require_admin();

$id = (int)($_GET['id'] ?? $_POST['id'] ?? 0);
$load = function () use ($id) {
    $st = db()->prepare(
        "SELECT sh.*, o.order_number, o.id AS order_id, o.order_status, u.full_name
           FROM shipments sh JOIN orders o ON o.id = sh.order_id JOIN users u ON u.id = o.user_id WHERE sh.id = ? LIMIT 1"
    );
    $st->execute([$id]);
    return $st->fetch();
};
$s = $load();
$shipStatuses = ['pending' => 'Packed, awaiting pickup', 'picked_up' => 'Picked up', 'in_transit' => 'In transit', 'out_for_delivery' => 'Out for delivery', 'delivered' => 'Delivered', 'rto' => 'Returning to us (RTO)', 'returned' => 'Returned to us', 'cancelled' => 'Cancelled'];

if ($s && $_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf($_POST['csrf'] ?? '')) {
        $_SESSION['admin_flash'] = ['bad', 'Your session expired — please try again.'];
    } else {
        $courier = trim($_POST['courier_name'] ?? '');
        $awb     = trim($_POST['awb_code'] ?? '');
        $turl    = trim($_POST['tracking_url'] ?? '');
        $status  = array_key_exists($_POST['status'] ?? '', $shipStatuses) ? $_POST['status'] : $s['status'];
        $loc     = trim($_POST['location'] ?? '');
        $msgText = trim($_POST['message'] ?? '');
        if ($turl !== '' && !preg_match('#^https?://#i', $turl)) { $turl = ''; }
        db()->prepare("UPDATE shipments SET courier_name = ?, awb_code = ?, tracking_url = ? WHERE id = ?")
            ->execute([$courier ?: null, $awb ?: null, $turl ?: null, $id]);
        // Same rules as the courier webhook: timeline entry + order moves to Shipped / Delivered / Returned.
        $omsg = apply_shipment_status($s, $status, $loc ?: null, $msgText ?: null, 'admin');
        $_SESSION['admin_flash'] = ['ok', trim('Shipment updated — the customer sees this on Track Order. ' . $omsg)];
    }
    redirect('admin/shipments/shipment-details.php?id=' . $id);
}

$admin_title      = $s ? 'Shipment · ' . $s['order_number'] : 'Shipment not found';
$admin_active     = 'shipments';
$admin_breadcrumb = [['Dashboard', url('admin/dashboard.php')], ['Shipments', url('admin/shipments/manage-shipments.php')], [$s['order_number'] ?? 'Shipment', null]];
if ($s) {
    $admin_subtitle = ($s['shipping_provider'] === 'shiprocket' ? 'Booked through Shiprocket' : 'Manual shipment') . ' · for ' . $s['full_name'];
    $admin_actions  = '<a class="btn btn-outline" href="' . e(url('admin/orders/order-details.php?id=' . (int)$s['order_id'])) . '">' . aico('orders', 16) . ' View order</a>';
}
require_once ROOT_PATH . '/includes/admin-header.php';

if (!$s) {
    echo '<div class="panel empty-panel">' . aico('shipments', 28) . '<h3>That shipment doesn\'t exist</h3><a class="btn btn-primary" href="' . e(url('admin/shipments/manage-shipments.php')) . '">Back to shipments</a></div>';
    require_once ROOT_PATH . '/includes/admin-footer.php'; exit;
}
$events = db()->prepare("SELECT * FROM tracking_events WHERE shipment_id = ? ORDER BY event_time DESC, id DESC");
$events->execute([$id]); $events = $events->fetchAll();
$manual = $s['shipping_provider'] !== 'shiprocket';
?>
<div class="form-2col">
    <div class="col-left">
        <div class="panel">
            <div class="panel-head"><h3><?= aico('shipments') ?> Parcel</h3><span class="badge info"><?= e($shipStatuses[$s['status']] ?? ucwords(str_replace('_', ' ', $s['status']))) ?></span></div>
            <div class="kv-grid">
                <div><small>Courier</small><b><?= e($s['courier_name'] ?: '—') ?></b></div>
                <div><small>AWB / tracking no.</small><b class="mono"><?= e($s['awb_code'] ?: '—') ?></b></div>
                <div><small>Shipped</small><b><?= $s['shipped_at'] ? e(date('d M Y', strtotime($s['shipped_at']))) : '—' ?></b></div>
                <div><small>Delivered</small><b><?= $s['delivered_at'] ? e(date('d M Y', strtotime($s['delivered_at']))) : '—' ?></b></div>
                <?php if (!$manual): ?>
                    <div><small>Shiprocket order</small><b class="mono"><?= e($s['shiprocket_order_id'] ?: '—') ?></b></div>
                    <div><small>Shiprocket shipment</small><b class="mono"><?= e($s['shiprocket_shipment_id'] ?: '—') ?></b></div>
                <?php endif; ?>
            </div>
            <div class="form-actions" style="margin-top:14px;">
                <?php if (!$manual): ?><button class="btn btn-outline btn-sm" id="refreshBtn" data-order="<?= (int)$s['order_id'] ?>"><?= aico('refresh', 15) ?> Refresh from courier</button><?php endif; ?>
                <?php if ($s['tracking_url']): ?><a class="btn btn-outline btn-sm" target="_blank" rel="noopener" href="<?= e($s['tracking_url']) ?>"><?= aico('external', 15) ?> Tracking link</a><?php endif; ?>
            </div>
        </div>

        <div class="panel">
            <div class="panel-head"><h3><?= aico('clock') ?> Tracking timeline</h3><span class="ph-count">What the customer sees</span></div>
            <?php if ($events): ?>
                <ol class="timeline">
                    <?php foreach ($events as $ev): ?>
                        <li><b><?= e($ev['status']) ?></b><small><?= e(date('d M Y, h:i A', strtotime($ev['event_time']))) ?><?= $ev['location'] ? ' · ' . e($ev['location']) : '' ?></small><?php if ($ev['message']): ?><p><?= e($ev['message']) ?></p><?php endif; ?></li>
                    <?php endforeach; ?>
                </ol>
            <?php else: ?>
                <p class="muted-text"><?= $manual ? 'No updates yet — add the first one on the right when the courier picks it up.' : 'No tracking events yet. Use "Refresh from courier".' ?></p>
            <?php endif; ?>
        </div>
    </div>

    <div class="col-right">
        <form class="panel" method="post">
            <?= csrf_field() ?><input type="hidden" name="id" value="<?= $id ?>">
            <div class="panel-head"><h3><?= aico('edit') ?> <?= $manual ? 'Update shipment' : 'Correct details' ?></h3></div>
            <?php if ($manual): ?><p class="muted-text">Shiprocket isn't in use, so fill these in from your courier's receipt.</p><?php endif; ?>
            <div class="form-field"><label>Courier</label><input name="courier_name" value="<?= e($s['courier_name'] ?? '') ?>" placeholder="e.g. Delhivery, Blue Dart, India Post" list="dl-couriers"></div>
            <datalist id="dl-couriers"><?php foreach (['Delhivery', 'Blue Dart', 'DTDC', 'India Post', 'Ekart', 'Xpressbees', 'Shadowfax'] as $c): ?><option value="<?= $c ?>"><?php endforeach; ?></datalist>
            <div class="form-field" style="margin-top:12px;"><label>AWB / tracking number</label><input name="awb_code" value="<?= e($s['awb_code'] ?? '') ?>"></div>
            <div class="form-field" style="margin-top:12px;"><label>Tracking link</label><input name="tracking_url" value="<?= e($s['tracking_url'] ?? '') ?>" placeholder="https://…"></div>
            <div class="form-field" style="margin-top:12px;"><label>Status</label>
                <select name="status"><?php foreach ($shipStatuses as $k => $l): ?><option value="<?= $k ?>" <?= $s['status'] === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select>
                <small class="hint">Picked up / in transit marks the order Shipped; Delivered marks it Delivered (and COD as paid).</small></div>
            <div class="form-grid" style="margin-top:12px;">
                <div class="form-field"><label>Location</label><input name="location" placeholder="e.g. Varanasi hub"></div>
                <div class="form-field"><label>Update note</label><input name="message" placeholder="Optional"></div>
            </div>
            <div class="form-actions" style="margin-top:16px;"><button class="btn btn-primary"><?= aico('check', 16) ?> Save update</button></div>
        </form>
    </div>
</div>
<script<?= csp_nonce_attr() ?>>
document.addEventListener('DOMContentLoaded', function () {
    var BASE = (window.AG_BASE || '').replace(/\/$/, '');
    var b = document.getElementById('refreshBtn');
    if (b) b.addEventListener('click', function () {
        b.disabled = true; b.textContent = 'Refreshing…';
        fetch(BASE + '/admin/shipments/refresh-tracking.php?order_id=' + b.getAttribute('data-order'), { headers: { 'X-Requested-With': 'XMLHttpRequest' } })
            .then(function (r) { return r.json(); })
            .then(function (r) { AGAdmin.toast(r.success ? 'Tracking refreshed.' : 'No live tracking available.', r.success ? '' : 'bad'); setTimeout(function () { location.reload(); }, 800); })
            .catch(function () { AGAdmin.toast('Network error', 'bad'); b.disabled = false; b.textContent = 'Refresh from courier'; });
    });
});
</script>
<?php require_once ROOT_PATH . '/includes/admin-footer.php'; ?>
