<?php
/** AngResham — Admin: move many parcels at once (manual mode) or refresh their tracking (Shiprocket). */
require_once __DIR__ . '/../../config/config.php';
require_once ROOT_PATH . '/includes/auth.php';
require_admin();

$back = 'admin/shipments/manage-shipments.php' . (!empty($_POST['back']) && preg_match('#^\?[\w=&%.+-]*$#', $_POST['back']) ? $_POST['back'] : '');
if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !verify_csrf($_POST['csrf'] ?? '')) {
    $_SESSION['admin_flash'] = ['bad', 'Your session expired — please try again.'];
    redirect($back);
}
$ids = array_values(array_unique(array_filter(array_map('intval', (array)($_POST['ids'] ?? [])))));
$action = (string)($_POST['action'] ?? '');
if (!$ids) { $_SESSION['admin_flash'] = ['warn', 'Tick at least one shipment first.']; redirect($back); }
$rows = db()->query("SELECT * FROM shipments WHERE id IN (" . implode(',', $ids) . ")")->fetchAll();
$n = 0;
if ($action === 'refresh') {
    foreach ($rows as $sh) { if (sr_sync_tracking($sh, 'admin') !== null) { $n++; } }
    $msg = $n ? "Tracking refreshed for {$n} parcel" . ($n === 1 ? '' : 's') . '.' : 'No live tracking available (Shiprocket isn\'t connected or the parcels have no AWB yet).';
} elseif (in_array($action, ['in_transit', 'out_for_delivery', 'delivered'], true)) {
    foreach ($rows as $sh) {
        if (in_array($sh['status'], ['delivered', 'rto', 'returned', 'cancelled'], true)) { continue; }
        apply_shipment_status($sh, $action, null, null, 'admin');
        $n++;
    }
    $msg = "{$n} parcel" . ($n === 1 ? '' : 's') . ' marked ' . str_replace('_', ' ', $action) . ' — orders and customers updated.';
} else {
    $_SESSION['admin_flash'] = ['bad', 'Unknown action.']; redirect($back);
}
log_activity('bulk', 'store', null, 'Shipments: ' . $msg, 'admin');
$_SESSION['admin_flash'] = [$n ? 'ok' : 'warn', $msg];
redirect($back);
