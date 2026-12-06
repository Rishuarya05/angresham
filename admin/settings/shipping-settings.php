<?php
/** AngResham — Admin: Shipping Settings */
require_once __DIR__ . '/../../config/config.php';
require_once ROOT_PATH . '/includes/auth.php';
require_once ROOT_PATH . '/includes/shiprocket.php';
require_admin();

// Every save redirects back here with a one-time message (Post/Redirect/Get), so a refresh never re-sends the form.
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf($_POST['csrf'] ?? '')) {
        $_SESSION['admin_flash'] = ['bad', 'Your session expired — please try again.'];
    } elseif (($_POST['action'] ?? '') === 'reset_token') {
        set_setting('shiprocket_token', '', 'text', 'shipping');
        set_setting('shiprocket_token_expiry', '0', 'number', 'shipping');
        $_SESSION['admin_flash'] = ['ok', 'Shiprocket sign-in token cleared. A fresh one is fetched on the next request.'];
    } else {
        $free   = max(0, (int)($_POST['free_shipping_above'] ?? 1499));
        $charge = max(0, (int)($_POST['shipping_charge'] ?? 79));
        set_setting('free_shipping_above', (string)$free, 'number', 'shipping');
        set_setting('shipping_charge', (string)$charge, 'number', 'shipping');
        set_setting('return_days', (string)max(0, min(60, (int)($_POST['return_days'] ?? 7))), 'number', 'shipping');
        set_setting('shiprocket_enabled', isset($_POST['shiprocket_enabled']) ? 'true' : 'false', 'boolean', 'shipping');
        $_SESSION['admin_flash'] = ['ok', 'Shipping settings saved — the store, cart and checkout use the new values right away.'];
    }
    redirect('admin/settings/shipping-settings.php');
}

$cfg = sr_config();
if (($whToken = (string)get_setting('shiprocket_webhook_token', '')) === '') {
    $whToken = bin2hex(random_bytes(16));
    set_setting('shiprocket_webhook_token', $whToken, 'text', 'shipping');
}
$admin_title    = 'Settings';
$admin_active   = 'settings';
$admin_subtitle = 'Delivery charges, returns and your courier connection.';
$admin_breadcrumb = [['Dashboard', url('admin/dashboard.php')], ['Settings', url('admin/settings/website-settings.php')], ['Shipping', null]];
require_once ROOT_PATH . '/includes/admin-header.php';
require ROOT_PATH . '/admin/settings/_nav.php';
?>
<form method="post" class="panel">
    <?= csrf_field() ?>
    <div class="panel-head"><h3>Delivery charges &amp; returns</h3></div>
    <div class="form-grid">
        <div class="form-field"><label>Free shipping above (₹)</label><input type="number" min="0" name="free_shipping_above" value="<?= e(get_setting('free_shipping_above', '1499')) ?>"><small class="hint">Shown in the top bar, cart, product pages and checkout.</small></div>
        <div class="form-field"><label>Shipping charge below that (₹)</label><input type="number" min="0" name="shipping_charge" value="<?= e(get_setting('shipping_charge', '79')) ?>"></div>
        <div class="form-field"><label>Return window (days after delivery)</label><input type="number" name="return_days" min="0" max="60" value="<?= e(get_setting('return_days', '7')) ?>"><small class="hint">0 turns customer return requests off.</small></div>
    </div>

    <div class="setting-row" style="margin-top:18px;">
        <div class="sr-text">
            <b>Book shipments through Shiprocket</b>
            <span>When off (or not configured) shipments are recorded in manual mode — you add the courier and AWB yourself.</span>
        </div>
        <span class="badge <?= sr_configured() ? 'ok' : 'warn' ?>"><?= sr_configured() ? 'Connected' : 'Not configured' ?></span>
        <label class="switch"><input type="checkbox" name="shiprocket_enabled" <?= get_setting('shiprocket_enabled', 'true') !== 'false' ? 'checked' : '' ?>><span class="slider"></span></label>
    </div>
    <div class="form-actions" style="margin-top:18px;"><button class="btn btn-primary">Save shipping settings</button></div>
</form>

<div class="panel">
    <div class="panel-head"><h3>Shiprocket connection</h3>
        <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="reset_token"><button class="btn btn-outline btn-sm">Reset sign-in token</button></form>
    </div>
    <p class="muted-text">Credentials are stored in <code>config/shiprocket-config.php</code> on the server.</p>
    <div class="kv-grid">
        <div><small>Pickup location</small><b><?= e($cfg['pickup_location'] ?: '—') ?></b></div>
        <div><small>Pickup pincode</small><b><?= e($cfg['pickup_pincode'] ?: '—') ?></b></div>
        <div><small>Mode in use</small><b><?= sr_active() ? 'Shiprocket' : 'Manual' ?></b></div>
    </div>
    <div style="margin-top:16px;">
        <p class="hint" style="margin-bottom:6px;"><b>Tracking webhook</b> — in Shiprocket → Settings → API → Webhooks, paste this URL and put the token in the <b>x-api-key</b> field. Without it, courier updates are refused.</p>
        <code class="code-block"><?= e(abs_url('shipment/shiprocket-webhook.php')) ?></code>
        <code class="code-block">x-api-key: <?= e($whToken) ?></code>
    </div>
</div>
<?php require_once ROOT_PATH . '/includes/admin-footer.php'; ?>
