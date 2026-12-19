<?php
/** AngResham — Admin: Website Settings (store identity, contact, invoice details, social links). */
require_once __DIR__ . '/../../config/config.php';
require_once ROOT_PATH . '/includes/auth.php';
require_admin();

$warn = [];
// Every save redirects back here with a one-time message (Post/Redirect/Get), so a refresh never re-sends the form.
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !verify_csrf($_POST['csrf'] ?? '')) {
    $_SESSION['admin_flash'] = ['bad', 'Your session expired — please try again.'];
    redirect('admin/settings/website-settings.php');
}
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    set_setting('site_name', trim($_POST['site_name'] ?? '') ?: 'AngResham');
    $wa = preg_replace('/\D/', '', $_POST['whatsapp_number'] ?? '');
    if ($wa !== '' && strlen(substr($wa, -10)) < 10) { $warn[] = 'The WhatsApp number needs 10 digits — it was not changed.'; }
    else { set_setting('whatsapp_number', $wa, 'text', 'contact'); }
    $mail = trim($_POST['support_email'] ?? '');
    if ($mail !== '' && !filter_var($mail, FILTER_VALIDATE_EMAIL)) { $warn[] = 'That support email doesn\'t look right — it was not changed.'; }
    else { set_setting('support_email', $mail, 'text', 'contact'); }
    set_setting('business_address', trim($_POST['business_address'] ?? ''), 'text', 'invoice');
    $gst = strtoupper(preg_replace('/\s+/', '', (string)($_POST['gstin'] ?? '')));
    if ($gst !== '' && !gstin_valid($gst)) { $warn[] = 'That GSTIN doesn\'t look right (15 characters, like 10ABCDE1234F1Z5) — it was not changed.'; }
    else { set_setting('gstin', $gst, 'text', 'invoice'); }
    $hsn = preg_replace('/\D/', '', (string)($_POST['gst_default_hsn'] ?? ''));
    if ($hsn !== '' && (strlen($hsn) < 4 || strlen($hsn) > 8)) { $warn[] = 'An HSN code has 4 to 8 digits — it was not changed.'; }
    else { set_setting('gst_default_hsn', $hsn, 'text', 'invoice'); }
    $rate = trim((string)($_POST['gst_default_rate'] ?? ''));
    if ($rate !== '' && (!is_numeric($rate) || (float)$rate < 0 || (float)$rate > 40)) { $warn[] = 'The GST rate must be a percentage between 0 and 40 — it was not changed.'; }
    else { set_setting('gst_default_rate', $rate === '' ? '' : (string)(float)$rate, 'text', 'invoice'); }
    set_setting('return_address', trim((string)($_POST['return_address'] ?? '')), 'text', 'legal');
    set_setting('country_of_origin', trim(mb_substr((string)($_POST['country_of_origin'] ?? ''), 0, 60)), 'text', 'legal');
    $su = trim((string)($_POST['site_url'] ?? ''));
    $so = $su === '' ? '' : clean_origin(preg_match('#^https?://#i', $su) ? $su : 'https://' . $su);
    if ($su !== '' && $so === '') { $warn[] = 'That website address doesn\'t look right — it was not changed.'; }
    else { set_setting('site_url', $so, 'text', 'general'); }
    // Google Search Console "HTML tag" verification: accept the whole <meta …> tag or just its code
    $gsc = trim((string)($_POST['google_site_verification'] ?? ''));
    if (preg_match('/content\s*=\s*["\']([^"\']+)["\']/i', $gsc, $gm)) { $gsc = $gm[1]; }
    if ($gsc !== '' && !preg_match('/^[A-Za-z0-9_-]{10,100}$/', $gsc)) { $warn[] = 'That Search Console code doesn\'t look right — paste the HTML tag Google shows you. It was not changed.'; }
    else { set_setting('google_site_verification', $gsc, 'text', 'general'); }
    // Business identity shown on Contact, Terms and Privacy (required for Indian e-commerce + Razorpay activation)
    set_setting('legal_business_name', trim($_POST['legal_business_name'] ?? ''), 'text', 'legal');
    $bp = preg_replace('/[^\d+ ]/', '', (string)($_POST['business_phone'] ?? ''));
    set_setting('business_phone', trim($bp), 'text', 'legal');
    set_setting('grievance_officer', trim($_POST['grievance_officer'] ?? ''), 'text', 'legal');
    $ge = trim($_POST['grievance_email'] ?? '');
    if ($ge !== '' && !filter_var($ge, FILTER_VALIDATE_EMAIL)) { $warn[] = 'The grievance email doesn\'t look right — it was not changed.'; }
    else { set_setting('grievance_email', $ge, 'text', 'legal'); }
    set_setting('jurisdiction_city', trim($_POST['jurisdiction_city'] ?? ''), 'text', 'legal');
    foreach (['instagram_url', 'facebook_url', 'youtube_url', 'pinterest_url'] as $k) {
        $v = trim($_POST[$k] ?? '');
        if ($v !== '' && !preg_match('#^https://#i', $v)) { $warn[] = ucfirst(strtok($k, '_')) . ' link must start with https:// — it was cleared.'; $v = ''; }
        set_setting($k, $v, 'text', 'social');
    }
    if (isset(image_presets()[$_POST['image_compression'] ?? ''])) { set_setting('image_compression', $_POST['image_compression'], 'text', 'media'); }
    $_SESSION['admin_flash'] = $warn ? ['warn', 'Website settings saved. ' . implode(' ', $warn)] : ['ok', 'Website settings saved.'];
    redirect('admin/settings/website-settings.php');
}

$admin_title    = 'Settings';
$admin_active   = 'settings';
$admin_subtitle = 'Your store name, contact details, invoice details and social links.';
$admin_breadcrumb = [['Dashboard', url('admin/dashboard.php')], ['Settings', null]];
require_once ROOT_PATH . '/includes/admin-header.php';
require ROOT_PATH . '/admin/settings/_nav.php';
$waSet = whatsapp_configured();
?>
<form method="post">
    <?= csrf_field() ?>
    <div class="panel">
        <div class="panel-head"><h3>Store &amp; contact</h3></div>
        <div class="form-grid">
            <div class="form-field"><label>Store name</label><input name="site_name" value="<?= e(get_setting('site_name', 'AngResham')) ?>"><small class="hint">Used on invoices and when the site is installed on a phone.</small></div>
            <div class="form-field"><label>Support email</label><input type="email" name="support_email" value="<?= e(get_setting('support_email', '')) ?>"><small class="hint">Footer, Contact page, invoices and the reply-to on store emails.</small></div>
            <div class="form-field"><label>WhatsApp number</label><input name="whatsapp_number" inputmode="numeric" value="<?= e(get_setting('whatsapp_number', '')) ?>" placeholder="10-digit mobile number">
                <small class="hint"><?= $waSet ? 'WhatsApp buttons are live on the store.' : 'WhatsApp buttons stay hidden until a real number is saved.' ?></small></div>
            <div class="form-field"><label>Website address</label><input name="site_url" value="<?= e(get_setting('site_url', '')) ?>" placeholder="https://www.yourdomain.com" inputmode="url">
                <small class="hint">Your real domain. Links in emails (password reset, orders) and on Google always use it. On the live site it fills itself in.</small></div>
            <div class="form-field"><label>Google Search Console code</label><input name="google_site_verification" value="<?= e(get_setting('google_site_verification', '')) ?>" placeholder='<meta name="google-site-verification" content="…">' autocomplete="off">
                <small class="hint">In Search Console choose <b>URL prefix</b> → <b>HTML tag</b>, paste the tag here, save, then press Verify. (A <b>Domain</b> property verified through your domain's DNS needs nothing here.)</small></div>
        </div>
    </div>

    <div class="panel">
        <div class="panel-head"><h3>Business &amp; legal details</h3><span class="ph-count">Shown on Contact, Terms and Privacy — required by Indian e-commerce rules and by Razorpay</span></div>
        <div class="form-grid">
            <div class="form-field"><label>Registered business name</label><input name="legal_business_name" value="<?= e(get_setting('legal_business_name', '')) ?>" placeholder="e.g. AngResham (Proprietor: Your Name)"><small class="hint">Exactly as on your GST / bank account.</small></div>
            <div class="form-field"><label>Customer care phone</label><input name="business_phone" value="<?= e(get_setting('business_phone', '')) ?>" placeholder="+91 98765 43210"></div>
            <div class="form-field"><label>Grievance officer — name</label><input name="grievance_officer" value="<?= e(get_setting('grievance_officer', '')) ?>" placeholder="Usually the owner"><small class="hint">Customers can escalate complaints to this person.</small></div>
            <div class="form-field"><label>Grievance officer — email</label><input type="email" name="grievance_email" value="<?= e(get_setting('grievance_email', '')) ?>" placeholder="Defaults to the support email"></div>
            <div class="form-field"><label>City for legal matters</label><input name="jurisdiction_city" value="<?= e(get_setting('jurisdiction_city', '')) ?>" placeholder="e.g. Varanasi"><small class="hint">Courts of this city handle disputes (Terms &amp; Conditions).</small></div>
            <div class="form-field"><label>Country of origin of the sarees</label><input name="country_of_origin" value="<?= e(get_setting('country_of_origin', 'India')) ?>" placeholder="India"><small class="hint">Shown on every product page (required by law).</small></div>
            <div class="form-field full"><label>Address for returns</label><textarea name="return_address" rows="3" placeholder="Empty = your business address below"><?= e((string)get_setting('return_address', '')) ?></textarea><small class="hint">Shown in the Cancellation, Return &amp; Refund Policy. Leave empty to use the business address.</small></div>
        </div>
    </div>

    <div class="panel">
        <div class="panel-head"><h3>Invoice details</h3></div>
        <div class="form-grid">
            <div class="form-field"><label>GSTIN</label><input name="gstin" value="<?= e(get_setting('gstin', '')) ?>" placeholder="Optional" maxlength="15"><small class="hint">With a GSTIN, an HSN code and a rate, invoices become GST tax invoices with CGST/SGST or IGST. Confirm the code and rate with your CA.</small></div>
            <div class="form-field"><label>Usual HSN code</label><input name="gst_default_hsn" value="<?= e(get_setting('gst_default_hsn', '')) ?>" placeholder="e.g. 5007 for silk" inputmode="numeric" maxlength="8"><small class="hint">Used for every saree that has no code of its own.</small></div>
            <div class="form-field"><label>Usual GST rate (%)</label><input name="gst_default_rate" value="<?= e(get_setting('gst_default_rate', '')) ?>" placeholder="Ask your CA" inputmode="decimal" maxlength="5"><small class="hint">Already included in your prices; customers don't pay extra.</small></div>
            <div class="form-field full"><label>Business address</label><textarea name="business_address" rows="3" placeholder="Registered / shop address printed on invoices"><?= e(get_setting('business_address', '')) ?></textarea></div>
        </div>
    </div>

    <div class="panel">
        <div class="panel-head"><h3>Social links</h3><span class="ph-count">Icons appear in the footer only for links you fill in</span></div>
        <div class="form-grid">
            <div class="form-field"><label>Instagram</label><input name="instagram_url" value="<?= e(get_setting('instagram_url', '')) ?>" placeholder="https://instagram.com/…"></div>
            <div class="form-field"><label>Facebook</label><input name="facebook_url" value="<?= e(get_setting('facebook_url', '')) ?>" placeholder="https://facebook.com/…"></div>
            <div class="form-field"><label>YouTube</label><input name="youtube_url" value="<?= e(get_setting('youtube_url', '')) ?>" placeholder="https://youtube.com/…"></div>
            <div class="form-field"><label>Pinterest</label><input name="pinterest_url" value="<?= e(get_setting('pinterest_url', '')) ?>" placeholder="https://pinterest.com/…"></div>
        </div>
    </div>
    <?php $curPreset = image_preset()['key']; $gdOk = function_exists('imagewebp'); ?>
    <details class="panel" id="photos"<?= $gdOk ? '' : ' open' ?>>
        <summary class="panel-head" style="cursor:pointer"><h3><?= aico('image') ?> Photo compression <span class="badge muted no-dot">Advanced</span></h3><span class="ph-count">Already set up — every upload is shrunk and saved as WebP. Open only to change the quality.</span></summary>
        <div class="preset-grid">
            <?php foreach (image_presets() as $pk => $pp): ?>
                <label class="preset-card<?= $pk === $curPreset ? ' is-on' : '' ?>">
                    <input type="radio" name="image_compression" value="<?= e($pk) ?>" <?= $pk === $curPreset ? 'checked' : '' ?>>
                    <b><?= e($pp['label']) ?></b>
                    <small><?= e($pp['hint']) ?></small>
                    <span class="pc-spec"><?= (int)$pp['max'] ?> px · quality <?= (int)$pp['q'] ?></span>
                </label>
            <?php endforeach; ?>
        </div>
        <p class="muted-text" style="margin-top:12px;">Applies to new uploads. Category circles are capped at <?= PHOTO_MAX_CATEGORY ?> px and banners at <?= PHOTO_MAX_BANNER ?> px.
            Photos uploaded earlier can be shrunk from <a href="<?= url('admin/settings/launch.php#storage') ?>">Launch checklist → Storage</a>.
            <?php if (!$gdOk): ?><br><b>Note:</b> this server's PHP has no image library (GD with WebP), so only the browser-side compression works — ask your host to enable the PHP <code>gd</code> extension.<?php endif; ?></p>
    </details>
    <script<?= csp_nonce_attr() ?>>if (location.hash === '#photos') { var ph = document.getElementById('photos'); if (ph) ph.open = true; }</script>
    <div class="form-actions"><button class="btn btn-primary">Save website settings</button></div>
</form>
<?php require_once ROOT_PATH . '/includes/admin-footer.php'; ?>
