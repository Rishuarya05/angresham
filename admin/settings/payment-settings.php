<?php
/** AngResham — Admin: Payment Settings (switches are honoured at checkout and in place-order). */
require_once __DIR__ . '/../../config/config.php';
require_once ROOT_PATH . '/includes/auth.php';
require_admin();

// Every save redirects back here with a one-time message (Post/Redirect/Get), so a refresh never re-sends the form.
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $wantOnline = isset($_POST['razorpay_enabled']);
    $wantCod    = isset($_POST['cod_enabled']);
    if (!verify_csrf($_POST['csrf'] ?? '')) {
        $_SESSION['admin_flash'] = ['bad', 'Your session expired — please try again.'];
    } elseif (!$wantCod && !($wantOnline && razorpay_ready())) {
        // Customers must always have at least one way to pay.
        $_SESSION['admin_flash'] = ['bad', razorpay_ready()
            ? 'Keep at least one payment method switched on — otherwise customers can\'t place orders.'
            : 'Cash on Delivery has to stay on until Razorpay keys are added — it\'s the only way customers can pay right now.'];
    } else {
        set_setting('razorpay_enabled', $wantOnline ? 'true' : 'false', 'boolean', 'payment');
        set_setting('cod_enabled', $wantCod ? 'true' : 'false', 'boolean', 'payment');
        $_SESSION['admin_flash'] = ['ok', 'Payment settings saved. Checkout now shows: '
               . implode(' and ', array_filter([online_payment_enabled() ? 'online payment' : '', cod_enabled() ? 'Cash on Delivery' : ''])) . '.'];
    }
    redirect('admin/settings/payment-settings.php');
}

$rzp     = require ROOT_PATH . '/config/razorpay-config.php';
$keysSet = razorpay_ready();
$isLive  = strpos((string)$rzp['key_id'], 'rzp_live') === 0;

$admin_title    = 'Settings';
$admin_active   = 'settings';
$admin_subtitle = 'Choose how customers can pay at checkout.';
$admin_breadcrumb = [['Dashboard', url('admin/dashboard.php')], ['Settings', url('admin/settings/website-settings.php')], ['Payment', null]];
require_once ROOT_PATH . '/includes/admin-header.php';
require ROOT_PATH . '/admin/settings/_nav.php';
?>
<form method="post" class="panel">
    <?= csrf_field() ?>
    <div class="panel-head"><h3>Payment methods</h3></div>

    <div class="setting-row">
        <div class="sr-text">
            <b>Razorpay online payment</b>
            <span>UPI, cards, net banking and wallets.
                <?php if (!$keysSet): ?><br><em class="sr-warn">Add your Razorpay keys in <code>config/razorpay-config.php</code> first — until then checkout shows online payment as "coming soon".</em><?php endif; ?>
            </span>
        </div>
        <span class="badge <?= $keysSet ? 'ok' : 'warn' ?>"><?= $keysSet ? ($isLive ? 'Live keys' : 'Test keys') : 'No keys yet' ?></span>
        <label class="switch"><input type="checkbox" name="razorpay_enabled" <?= get_setting('razorpay_enabled', 'true') !== 'false' ? 'checked' : '' ?>><span class="slider"></span></label>
    </div>

    <div class="setting-row">
        <div class="sr-text">
            <b>Cash on Delivery</b>
            <span>Customer pays the courier on delivery. Stock is reserved as soon as the order is placed.</span>
        </div>
        <span class="badge ok">Ready</span>
        <label class="switch"><input type="checkbox" name="cod_enabled" <?= cod_enabled() ? 'checked' : '' ?>><span class="slider"></span></label>
    </div>

    <div class="form-actions" style="margin-top:18px;"><button class="btn btn-primary">Save payment settings</button></div>
</form>

<div class="panel">
    <div class="panel-head"><h3>Razorpay keys</h3></div>
    <p class="muted-text">For security the keys live in <code>config/razorpay-config.php</code> on the server — never in the database or the browser.</p>
    <div class="kv-grid">
        <div><small>Key ID</small><b><?= e($keysSet ? $rzp['key_id'] : '—') ?></b></div>
        <div><small>Mode</small><b><?= $keysSet ? ($isLive ? 'Live' : 'Test') : '—' ?></b></div>
        <div><small>Checkout shows</small><b><?= e(implode(' + ', array_filter([online_payment_enabled() ? 'Online' : '', cod_enabled() ? 'COD' : ''])) ?: 'Nothing') ?></b></div>
    </div>
</div>
<?php require_once ROOT_PATH . '/includes/admin-footer.php'; ?>
