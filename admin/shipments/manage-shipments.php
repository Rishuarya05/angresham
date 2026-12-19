<?php
/** AngResham — Admin: Manage Shipments */
require_once __DIR__ . '/../../config/config.php';
require_once ROOT_PATH . '/includes/auth.php';
require_admin();

$admin_title = 'Shipments';
require_once ROOT_PATH . '/includes/shiprocket.php';
$admin_subtitle = sr_active() ? 'Booked and tracked through Shiprocket.' : 'Manual mode — open a shipment to add the courier, AWB and tracking updates.';
$admin_active = 'shipments';
$srOn = sr_active();   // live tracking refresh only exists with Shiprocket
$admin_breadcrumb = [['Dashboard', url('admin/dashboard.php')], ['Shipments', null]];
$admin_help = [
    ['upload', 'Upload your courier\'s list to add tracking numbers and ship many orders at once.'],
    ['edit', 'Open a shipment to add the courier, AWB and progress updates — customers see them on Track Order.'],
    ['check', 'Tick parcels to mark them in transit, out for delivery or delivered together.'],
];
require_once ROOT_PATH . '/includes/admin-header.php';

$filter = $_GET['filter'] ?? '';
$where = []; $params = [];
$map = ['pickup'=>'pickup_scheduled','shipped'=>'in_transit','transit'=>'in_transit','ofd'=>'out_for_delivery','delivered'=>'delivered','rto'=>'rto','cancelled'=>'cancelled'];
if (isset($map[$filter])) { $where[] = 'sh.status = ?'; $params[] = $map[$filter]; }

$sql = "SELECT sh.*, o.order_number, u.full_name
        FROM shipments sh JOIN orders o ON o.id=sh.order_id JOIN users u ON u.id=o.user_id";
if ($where) { $sql .= ' WHERE ' . implode(' AND ', $where); }
$sql .= ' ORDER BY sh.id DESC';
$stmt = db()->prepare($sql); $stmt->execute($params);
$shipments = $stmt->fetchAll();

// Confirmed/paid orders without a shipment yet
$pending = db()->query(
    "SELECT o.id, o.order_number, u.full_name
       FROM orders o JOIN users u ON u.id=o.user_id
      WHERE o.order_status IN ('confirmed','processing')
        AND NOT EXISTS (SELECT 1 FROM shipments s WHERE s.order_id=o.id)
      ORDER BY o.id DESC LIMIT 20"
)->fetchAll();

$c1 = fn($sql) => (int)db()->query($sql)->fetchColumn();
$cards = [
    ['Total shipments',   $c1("SELECT COUNT(*) FROM shipments"),                                        't-blue',   ''],
    ['Pickup scheduled',  $c1("SELECT COUNT(*) FROM shipments WHERE status='pickup_scheduled'"),         't-amber',  'pickup'],
    ['In transit',        $c1("SELECT COUNT(*) FROM shipments WHERE status='in_transit'"),               't-blue',   'transit'],
    ['Out for delivery',  $c1("SELECT COUNT(*) FROM shipments WHERE status='out_for_delivery'"),         't-blue',   'ofd'],
    ['Delivered',         $c1("SELECT COUNT(*) FROM shipments WHERE status='delivered'"),                't-green',  'delivered'],
    ['RTO / cancelled',   $c1("SELECT COUNT(*) FROM shipments WHERE status IN ('rto','cancelled')"),     't-red',    'rto'],
];

$filters = ['' => 'All','pickup'=>'Pickup scheduled','transit'=>'In transit','ofd'=>'Out for delivery','delivered'=>'Delivered','rto'=>'RTO','cancelled'=>'Cancelled'];
$badgeFor = fn($s) => ['delivered'=>'ok','in_transit'=>'info','out_for_delivery'=>'info','pickup_scheduled'=>'warn','pending'=>'warn','rto'=>'bad','cancelled'=>'bad','returned'=>'bad'][$s] ?? 'muted';
?>
<div class="stat-grid">
    <?php foreach ($cards as [$label, $val, $tint, $fk]): ?>
        <a class="stat-card <?= $tint ?>" href="<?= url('admin/shipments/manage-shipments.php?filter='.$fk) ?>">
            <div class="sc-ic"><?= aico('shipments', 20) ?></div>
            <div class="sc-val"><?= (int)$val ?></div>
            <div class="sc-label"><?= e($label) ?></div>
        </a>
    <?php endforeach; ?>
</div>

<?php if ($pending): ?>
<div class="panel" style="border-color:var(--gold-soft);background:#fffaf0;">
    <div class="panel-head"><h3>Ready to ship <span class="ph-count">(<?= count($pending) ?>)</span></h3></div>
    <div class="table-wrap"><table class="data">
        <thead><tr><th>Order ID</th><th>Customer</th><th>Action</th></tr></thead>
        <tbody>
        <?php foreach ($pending as $o): ?>
            <tr><td><b><?= e($o['order_number']) ?></b></td><td><?= e($o['full_name']) ?></td>
            <td><button class="btn btn-gold btn-sm create-ship" data-order="<?= (int)$o['id'] ?>">Create shipment</button></td></tr>
        <?php endforeach; ?>
        </tbody>
    </table></div>
</div>
<?php endif; ?>

<form class="panel import-box" method="post" action="<?= url('admin/shipments/import-awb.php') ?>" enctype="multipart/form-data">
    <?= csrf_field() ?>
    <b><?= aico('upload', 16) ?> Add tracking numbers in bulk</b>
    <input type="file" name="csv" accept=".csv,text/csv" class="file-input" required>
    <button class="btn btn-primary btn-sm">Import courier CSV</button>
    <details><summary>File format</summary>
        <pre>order,courier,awb,tracking_url,status
AR261130-7168C,Delhivery,1234567890,https://www.delhivery.com/track/package/1234567890,in_transit

• order and awb are required; tracking_url and status are optional
• status: picked_up, in_transit (default), out_for_delivery, delivered, rto
• Each order gets its shipment, moves to Shipped / Delivered, and the customer is emailed
  — the same as updating them one by one.</pre>
    </details>
</form>

<div class="panel">
    <div class="tabs">
        <?php foreach ($filters as $key => $label): ?>
            <a class="filter-pill <?= $filter===$key?'active':'' ?>" href="<?= url('admin/shipments/manage-shipments.php?filter='.$key) ?>"><?= e($label) ?></a>
        <?php endforeach; ?>
    </div>
</div>
<form id="shipBulk" method="post" action="<?= url('admin/shipments/bulk.php') ?>"><?= csrf_field() ?><input type="hidden" name="back" value="<?= e(!empty($_SERVER['QUERY_STRING']) ? '?' . $_SERVER['QUERY_STRING'] : '') ?>"></form>
<div class="panel flush" data-bulk>
    <div class="table-wrap"><table class="data">
        <thead><tr><th class="sel"><input type="checkbox" class="bulk-check bulk-all" aria-label="Select all shipments"></th><th>Order ID</th><th>Customer</th><th>Courier</th><th>AWB</th><th>Status</th><th>Pickup</th><th>Created</th><th>Actions</th></tr></thead>
        <tbody>
        <?php if (!$shipments): ?>
            <tr><td colspan="9" class="empty-cell">No shipments yet.</td></tr>
        <?php else: foreach ($shipments as $s): ?>
            <tr>
                <td class="sel"><input type="checkbox" class="bulk-check" name="ids[]" value="<?= (int)$s['id'] ?>" form="shipBulk" aria-label="Select shipment"></td>
                <td><a class="link-strong" href="<?= url('admin/orders/order-details.php?id='.(int)$s['order_id']) ?>"><?= e($s['order_number']) ?></a></td>
                <td><?= e($s['full_name']) ?></td>
                <td><?= e($s['courier_name'] ?: '—') ?></td>
                <td><small><?= e($s['awb_code'] ?: '—') ?></small></td>
                <td><span class="badge <?= $badgeFor($s['status']) ?>"><?= e(ucwords(str_replace('_',' ',$s['status']))) ?></span></td>
                <td><?= $s['pickup_scheduled_at'] ? '<span class="badge ok">Scheduled</span>' : '<span class="badge muted">—</span>' ?></td>
                <td><small><?= date('d M Y', strtotime($s['created_at'])) ?></small></td>
                <td>
                    <div class="row-actions">
                        <a class="icon-action view" title="Manage" href="<?= url('admin/shipments/shipment-details.php?id='.(int)$s['id']) ?>"><?= aico('edit', 16) ?></a>
                        <?php if ($srOn): ?><button class="icon-action refresh-track" title="Refresh tracking" data-order="<?= (int)$s['order_id'] ?>"><?= aico('refresh', 16) ?></button><?php endif; ?>
                        <?php if ($s['tracking_url']): ?><a class="icon-action" title="Tracking" target="_blank" rel="noopener" href="<?= e($s['tracking_url']) ?>"><?= aico('external', 16) ?></a><?php endif; ?>
                    </div>
                </td>
            </tr>
        <?php endforeach; endif; ?>
        </tbody>
    </table></div>
    <?php if ($shipments): ?>
    <div class="bulk-bar" hidden>
        <span class="bb-count"><b data-bulk-count>0</b> selected</span>
        <button class="btn btn-sm" form="shipBulk" name="action" value="in_transit">In transit</button>
        <button class="btn btn-sm" form="shipBulk" name="action" value="out_for_delivery">Out for delivery</button>
        <button class="btn btn-sm btn-gold" form="shipBulk" name="action" value="delivered" data-confirm="Mark the selected parcels delivered? COD orders become paid and customers are emailed.">Delivered</button>
        <?php if ($srOn): ?>
        <span class="bb-sep"></span>
        <button class="btn btn-sm" form="shipBulk" name="action" value="refresh"><?= aico('refresh', 15) ?> Refresh tracking</button>
        <?php endif; ?>
        <button class="btn btn-sm bb-clear" type="button" data-bulk-clear>Clear</button>
    </div>
    <?php endif; ?>
</div>
<script<?= csp_nonce_attr() ?>>
document.addEventListener('DOMContentLoaded', function () {
    var BASE = (window.AG_BASE||'').replace(/\/$/,'');
    document.querySelectorAll('.create-ship').forEach(function (b) {
        b.addEventListener('click', function () {
            b.disabled = true; b.textContent = 'Creating…';
            AGAdmin.post('/shipment/create-shipment.php', { order_id: b.getAttribute('data-order') })
                .then(function (r) { AGAdmin.toast(r.success?'Shipment created.':(r.message||'Failed'), r.success?'':'bad'); if (r.success) setTimeout(function(){location.reload();},900); else { b.disabled=false; b.textContent='Create shipment'; } })
                .catch(function(){ AGAdmin.toast('Network error','bad'); b.disabled=false; b.textContent='Create shipment'; });
        });
    });
    document.querySelectorAll('.refresh-track').forEach(function (b) {
        b.addEventListener('click', function () {
            var was = b.innerHTML; b.textContent = '…';
            fetch(BASE + '/admin/shipments/refresh-tracking.php?order_id=' + b.getAttribute('data-order'), { headers: { 'X-Requested-With': 'XMLHttpRequest' } })
                .then(function(r){return r.json();})
                .then(function (r) { AGAdmin.toast(r.success ? 'Tracking refreshed.' : 'No live tracking.', r.success?'':'bad'); setTimeout(function(){location.reload();},800); })
                .catch(function(){ AGAdmin.toast('Network error','bad'); b.innerHTML=was; });
        });
    });
});
</script>
<?php require_once ROOT_PATH . '/includes/admin-footer.php'; ?>
