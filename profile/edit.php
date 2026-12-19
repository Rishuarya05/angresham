<?php
/** AngResham — Account settings: name, mobile, email (confirmed by link) and password. */
require_once __DIR__ . '/../config/config.php';
require_once ROOT_PATH . '/includes/auth.php';
require_login('profile/edit.php');

$user = current_user();
if (!$user) { redirect(logout_path('profile/logout.php')); }

$errors = []; $saved = ''; $devLink = '';
// A successful save redirects back here (Post/Redirect/Get) so a refresh never re-sends the form;
// errors stay on the posted page so the typed values aren't lost.
if (!empty($_SESSION['edit_saved'])) {
    $saved   = (string)($_SESSION['edit_saved']['msg'] ?? '');
    $devLink = (string)($_SESSION['edit_saved']['dev'] ?? '');
}
unset($_SESSION['edit_saved']);
$name  = $user['full_name'] ?? '';
$phone = $user['phone'] ?? '';
$email = $user['email'] ?? '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $saved = ''; $devLink = '';
    $action = $_POST['action'] ?? 'details';

    if (!verify_csrf($_POST['csrf'] ?? '')) {
        $errors[] = 'Your session expired. Please try again.';
    } elseif ($action === 'password') {
        $current = (string)($_POST['current_password'] ?? '');
        $new     = (string)($_POST['new_password'] ?? '');
        $confirm = (string)($_POST['new_password_confirm'] ?? '');
        if (empty($user['password_hash']) || !password_verify($current, $user['password_hash'])) {
            $errors[] = 'Your current password is not correct.';
        } elseif ($p = password_problem($new)) {
            $errors[] = $p;
        } elseif ($new !== $confirm) {
            $errors[] = 'The two new passwords don\'t match.';
        } else {
            $newHash = password_hash($new, PASSWORD_DEFAULT);
            db()->prepare("UPDATE users SET password_hash = ? WHERE id = ?")->execute([$newHash, $user['id']]);
            $_SESSION['user_mark'] = user_session_mark($newHash);   // this browser stays in; every other one is signed out
            // Any outstanding reset links stop working once the password is changed here.
            db()->prepare("UPDATE user_tokens SET used_at = NOW() WHERE user_id = ? AND purpose = 'reset_password' AND used_at IS NULL")->execute([$user['id']]);
            session_regenerate_id(true);
            $saved = 'Your password has been changed.';
        }
    } elseif ($action === 'delete_request') {
        if (rate_limit_hit('delete-request', (string)$user['id'], 1, 7 * 86400)) {
            $saved = 'We already have your request and are working on it.';
        } else {
            db()->prepare("INSERT INTO contact_messages (user_id, full_name, phone, email, message, ip_address) VALUES (?, ?, ?, ?, ?, ?)")
                ->execute([(int)$user['id'], (string)$user['full_name'], (string)($user['phone'] ?? ''), $user['email'], 'ACCOUNT DELETION REQUEST: please delete my account and personal details (customer #' . (int)$user['id'] . ').', client_ip()]);
            log_activity('delete_request', 'user', (int)$user['id'], 'Customer asked for their account to be deleted', 'customer');
            if (($to = store_notify_email()) !== '') {
                send_mail($to, 'AngResham', 'A customer wants their account deleted', mail_layout('Account deletion request',
                    '<p><b>' . e($user['full_name']) . '</b> (' . e((string)$user['email']) . ', customer #' . (int)$user['id'] . ') asked for their account and personal details to be deleted.</p><p>Finish any open order or refund first. Keep order and payment records for as long as the law requires.</p>',
                    'Open the customer', abs_url('admin/customers/customer-details.php?id=' . (int)$user['id'])));
            }
            $saved = 'We\'ve received your request. We\'ll delete your account and confirm by email.';
        }
    } else {
        $name     = trim((string)($_POST['full_name'] ?? ''));
        $phone    = preg_replace('/\D/', '', (string)($_POST['phone'] ?? ''));
        $newEmail = normalize_email((string)($_POST['email'] ?? ''));

        if ($name === '' || mb_strlen($name) > 150) { $errors[] = 'Please enter your name (up to 150 characters).'; }
        if ($phone !== '' && strlen($phone) !== 10) { $errors[] = 'Mobile number should be 10 digits.'; }
        // strict check only when the email is being changed — an older address never blocks saving other details
        if (strcasecmp($newEmail, (string)$user['email']) !== 0 && ($ep = email_problem($newEmail))) { $errors[] = $ep; }
        if (!$errors && $phone !== '') {
            $chk = db()->prepare("SELECT 1 FROM users WHERE phone = ? AND id <> ? LIMIT 1");
            $chk->execute([$phone, $user['id']]);
            if ($chk->fetchColumn()) { $errors[] = 'That mobile number is linked to another record. Contact us and we\'ll sort it out.'; }
        }
        $emailChanged = !$errors && strcasecmp($newEmail, (string)$user['email']) !== 0;
        if ($emailChanged) {
            $chk = db()->prepare("SELECT 1 FROM users WHERE email = ? AND id <> ? LIMIT 1");
            $chk->execute([$newEmail, $user['id']]);
            if ($chk->fetchColumn()) { $errors[] = 'That email is already linked to another account.'; }
        }
        if (!$errors) {
            db()->prepare("UPDATE users SET full_name = ?, phone = ? WHERE id = ?")
                ->execute([$name, $phone !== '' ? $phone : null, $user['id']]);
            $saved = 'Your details have been saved.';
            if ($emailChanged) {
                // The current email keeps working until the new one is confirmed from its inbox.
                $devLink = dev_link_notice(send_email_change_email($user, $newEmail), 'confirmation link');
                $saved  .= ' To switch your email to ' . $newEmail . ', open the confirmation link we just sent there.';
            }
        }
    }
    if ($saved !== '' && !$errors) {
        $_SESSION['edit_saved'] = ['msg' => $saved, 'dev' => $devLink];
        redirect('profile/edit.php');
    }
}

$page_title     = 'Account Settings — AngResham';
$page_css       = [url('profile/profile.css')];
$page_js        = [url('profile/profile.js')];
$active_nav     = 'account';
$header_variant = 'maroon';
require_once __DIR__ . '/../includes/header.php';

$ph_title   = 'Account';
$ph_accent  = 'Settings';
$ph_eyebrow = 'Your details';
$ph_sub     = 'Keep your name, email and password up to date';
$ph_icon    = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round"><circle cx="12" cy="8" r="3.4"/><path d="M5.5 19a6.5 6.5 0 0 1 13 0"/></svg>';
$ph_crumbs  = ['Profile' => url('profile/'), 'Account Settings' => null];
include __DIR__ . '/../includes/page-hero.php';
?>
<section class="section" style="padding-top:22px;">
    <div class="container" style="max-width:520px;">
        <?php if ($saved): ?><p class="auth-ok"><?= e($saved) ?></p><?php endif; ?>
        <?php foreach ($errors as $err): ?><p class="auth-error"><?= e($err) ?></p><?php endforeach; ?>
        <?= $devLink ?>

        <form class="panel auth-form" method="post" novalidate>
            <div class="panel-title">Personal details</div>
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="details">
            <div class="field">
                <label for="fName">Full name <span class="req">*</span></label>
                <input class="form-input" id="fName" name="full_name" value="<?= e($name) ?>" maxlength="150" required autocomplete="name">
            </div>
            <div class="field">
                <label for="fEmail">Email <span class="req">*</span></label>
                <div class="input-wrap has-icon">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="5" width="18" height="14" rx="2"/><path d="m3 7 9 6 9-6"/></svg>
                    <input class="form-input" id="fEmail" type="email" name="email" value="<?= e($email) ?>" maxlength="150" required autocomplete="email">
                </div>
                <p class="form-hint">Changing it? We'll email a confirmation link to the new address first.</p>
            </div>
            <div class="field">
                <label for="fPhone">Mobile number <small>(for delivery updates)</small></label>
                <div class="phone-input">
                    <span class="cc"><span class="flag">IN</span> +91</span>
                    <input type="tel" class="phone-num" id="fPhone" name="phone" value="<?= e($phone) ?>" inputmode="numeric" maxlength="10" placeholder="10-digit mobile number" autocomplete="tel-national">
                </div>
            </div>
            <button class="btn btn-primary btn-block" type="submit">Save details</button>
        </form>

        <form class="panel auth-form" method="post" novalidate>
            <div class="panel-title">Change password</div>
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="password">
            <div class="field">
                <label for="cpCurrent">Current password</label>
                <div class="input-wrap has-icon pw-wrap">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7"><rect x="5" y="11" width="14" height="10" rx="2"/><path d="M8 11V8a4 4 0 0 1 8 0v3"/></svg>
                    <input type="password" class="form-input" id="cpCurrent" name="current_password" autocomplete="current-password" required>
                    <button type="button" class="pw-toggle" data-toggle-pw aria-label="Show password">Show</button>
                </div>
            </div>
            <div class="field">
                <label for="cpNew">New password</label>
                <div class="input-wrap has-icon pw-wrap">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7"><rect x="5" y="11" width="14" height="10" rx="2"/><path d="M8 11V8a4 4 0 0 1 8 0v3"/></svg>
                    <input type="password" class="form-input" id="cpNew" name="new_password" placeholder="At least <?= PASSWORD_MIN ?> characters" autocomplete="new-password" required data-strength>
                </div>
                <div class="pw-meter" aria-hidden="true"><span></span></div>
            </div>
            <div class="field">
                <label for="cpConfirm">Confirm new password</label>
                <div class="input-wrap has-icon pw-wrap">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7"><rect x="5" y="11" width="14" height="10" rx="2"/><path d="M8 11V8a4 4 0 0 1 8 0v3"/></svg>
                    <input type="password" class="form-input" id="cpConfirm" name="new_password_confirm" autocomplete="new-password" required data-match="cpNew">
                </div>
            </div>
            <button class="btn btn-outline btn-block" type="submit">Change password</button>
            <p class="form-hint" style="justify-content:center;margin-top:10px;">Forgot it? <a href="<?= url('profile/forgot-password.php?email=' . rawurlencode((string)$user['email'])) ?>" style="color:var(--rose-gold);font-weight:600;">Reset by email</a></p>
        </form>

        <details class="panel" style="margin-top:16px;">
            <summary style="cursor:pointer;font-weight:600;color:var(--muted);font-size:13.5px;">Delete my account</summary>
            <form method="post" style="margin-top:12px;">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="delete_request">
                <p class="form-hint" style="display:block;margin-bottom:12px;">We'll delete your name, email, phone and addresses and confirm by email. Order and payment records stay for as long as the law requires.</p>
                <button class="btn btn-outline btn-block" type="submit">Ask us to delete my account</button>
            </form>
        </details>

        <p style="text-align:center;margin-top:16px;">
            <a class="link-btn" href="<?= url('profile/address.php') ?>">Manage saved addresses →</a>
        </p>
    </div>
</section>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
