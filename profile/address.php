<?php
/** AngResham — Manage addresses */
require_once __DIR__ . '/../config/config.php';
require_once ROOT_PATH . '/includes/auth.php';
require_login('profile/address.php');
$user = current_user();
$uid  = (int)$user['id'];

// Every POST ends in a redirect back here (Post/Redirect/Get), so a refresh never re-sends the form.
$flash = (string)($_SESSION['address_flash'] ?? '');
unset($_SESSION['address_flash']);
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $flash = '';
    $action = $_POST['action'] ?? '';
    if (!verify_csrf($_POST['csrf'] ?? '')) {
        $flash = 'Session expired. Please try again.';
    } elseif ($action === 'add') {
        $name = trim($_POST['full_name'] ?? '');
        $phone = preg_replace('/\D/', '', $_POST['phone'] ?? '');
        $line = trim($_POST['address_line1'] ?? '');
        $city = trim($_POST['city'] ?? '');
        $state = trim($_POST['state'] ?? '');
        $pin = preg_replace('/\D/', '', $_POST['pincode'] ?? '');
        if ($name && strlen($phone) === 10 && $line && $city && $state && strlen($pin) === 6) {
            $isFirst = (int)db()->query("SELECT COUNT(*) FROM addresses WHERE user_id = $uid")->fetchColumn() === 0;
            db()->prepare("INSERT INTO addresses (user_id, full_name, phone, address_line1, city, state, pincode, is_default) VALUES (?,?,?,?,?,?,?,?)")
                ->execute([$uid, $name, $phone, $line, $city, $state, $pin, $isFirst ? 1 : 0]);
            $flash = 'Address added.';
        } else {
            $flash = 'Please fill all fields correctly (10-digit phone, 6-digit pincode).';
        }
    } elseif ($action === 'delete') {
        db()->prepare("DELETE FROM addresses WHERE id = ? AND user_id = ?")->execute([(int)$_POST['id'], $uid]);
        $flash = 'Address removed.';
    } elseif ($action === 'set_default') {
        db()->prepare("UPDATE addresses SET is_default = 0 WHERE user_id = ?")->execute([$uid]);
        db()->prepare("UPDATE addresses SET is_default = 1 WHERE id = ? AND user_id = ?")->execute([(int)$_POST['id'], $uid]);
        $flash = 'Default address updated.';
    }
    $_SESSION['address_flash'] = $flash;
    redirect('profile/address.php');
}

$addr = db()->prepare("SELECT * FROM addresses WHERE user_id = ? AND status='active' ORDER BY is_default DESC, id DESC");
$addr->execute([$uid]);
$addresses = $addr->fetchAll();

$page_title = 'My Addresses — AngResham';
$page_css       = [url('profile/profile.css'), url('checkout/checkout.css')];
$active_nav     = 'account';
$header_variant = 'title';
$header_title   = 'My Addresses';
require_once __DIR__ . '/../includes/header.php';

$ph_title   = 'My';
$ph_accent  = 'Addresses';
$ph_eyebrow = 'Where we deliver';
$ph_sub     = 'Manage the places your sarees travel to';
$ph_icon    = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="M12 21s7-5 7-11a7 7 0 0 0-14 0c0 6 7 11 7 11Z"/><circle cx="12" cy="10" r="2.4"/></svg>';
$ph_crumbs  = ['Profile' => url('profile/'), 'Addresses' => null];
include __DIR__ . '/../includes/page-hero.php';
?>
<section class="section" style="padding-top:18px;">
    <div class="container" style="max-width:640px;">
        <?php if ($flash): ?><p class="demo-otp" style="background:var(--soft-pink)"><?= e($flash) ?></p><?php endif; ?>

        <?php foreach ($addresses as $a): ?>
            <div class="addr-card">
                <?php if ($a['is_default']): ?><span class="default-tag">DEFAULT</span><?php endif; ?>
                <p><strong><?= e($a['full_name']) ?></strong> · <?= e($a['phone']) ?><br>
                <?= e($a['address_line1']) ?><br><?= e($a['city']) ?>, <?= e($a['state']) ?> — <?= e($a['pincode']) ?></p>
                <div class="order-row-foot" style="display:flex;gap:10px;margin-top:10px;">
                    <?php if (!$a['is_default']): ?>
                    <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="set_default"><input type="hidden" name="id" value="<?= (int)$a['id'] ?>"><button class="btn btn-outline btn-sm">Set Default</button></form>
                    <?php endif; ?>
                    <form method="post" onsubmit="return confirm('Remove this address?')"><?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int)$a['id'] ?>"><button class="btn btn-outline btn-sm">Remove</button></form>
                </div>
            </div>
        <?php endforeach; ?>

        <div class="addr-new">
            <h3 class="addr-new-title"><svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 21s-7-6.2-7-11.5A7 7 0 0 1 19 9.5C19 14.8 12 21 12 21Z"/><path d="M12 7v5M9.5 9.5h5"/></svg> Add a new address</h3>
            <form method="post" class="addr-form">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="add">
                <div class="field"><label for="naName">Full name <span class="req">*</span></label><input id="naName" class="form-input" name="full_name" autocomplete="name" value="<?= e($user['full_name']) ?>" required></div>
                <div class="field"><label for="naPhone">Phone <span class="req">*</span></label><input id="naPhone" class="form-input" type="tel" name="phone" maxlength="10" inputmode="numeric" autocomplete="tel-national" value="<?= e($user['phone']) ?>" required></div>
                <div class="field"><label for="naLine">Address <span class="req">*</span></label><input id="naLine" class="form-input" name="address_line1" autocomplete="street-address" placeholder="House no., street, area, landmark" required></div>
                <div class="field-grid-2">
                    <div class="field"><label for="naCity">City <span class="req">*</span></label><input id="naCity" class="form-input" name="city" autocomplete="address-level2" required></div>
                    <div class="field"><label for="naPin">Pincode <span class="req">*</span></label><input id="naPin" class="form-input" name="pincode" maxlength="6" inputmode="numeric" autocomplete="postal-code" required></div>
                </div>
                <div class="field"><label for="naState">State <span class="req">*</span></label><input id="naState" class="form-input" name="state" autocomplete="address-level1" required></div>
                <button class="btn btn-primary btn-block mt-2">Save address</button>
            </form>
        </div>
    </div>
</section>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
