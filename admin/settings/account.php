<?php
/** AngResham — Admin: My account (name, login email, password). */
require_once __DIR__ . '/../../config/config.php';
require_once ROOT_PATH . '/includes/auth.php';
require_admin();

$me = current_admin();
$errors = []; $flash = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['do'] ?? '') === 'store_login') {
    if (!verify_csrf($_POST['csrf'] ?? '')) {
        $_SESSION['admin_flash'] = ['bad', 'Your session expired — please try again.'];
    } else {
        $on = !empty($_POST['admin_store_login']);
        set_setting('admin_store_login', $on ? '1' : '0', 'boolean', 'security');
        log_activity('setting', 'store', null, 'Admin sign-in from the store login page turned ' . ($on ? 'on' : 'off'), 'admin');
        $_SESSION['admin_flash'] = ['ok', $on ? 'You can now sign in to the admin panel from the store\'s login page.' : 'Store login page sign-in turned off — use the admin login page.'];
    }
    redirect('admin/settings/account.php');
} elseif ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['do'] ?? '') === 'two_step') {
    if (!verify_csrf($_POST['csrf'] ?? '')) {
        $_SESSION['admin_flash'] = ['bad', 'Your session expired — please try again.'];
    } else {
        $on = !empty($_POST['admin_2fa']);
        set_setting('admin_2fa', $on ? 'true' : 'false', 'boolean', 'security');
        log_activity('setting', 'store', null, 'Email sign-in codes for new browsers turned ' . ($on ? 'on' : 'off'), 'admin');
        $_SESSION['admin_flash'] = $on ? ['ok', 'A new browser now needs a code from your email to sign in.'] : ['warn', 'Sign-in codes turned off — a password alone now opens the admin panel on any browser.'];
    }
    redirect('admin/settings/account.php');
} elseif ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf($_POST['csrf'] ?? '')) {
        $errors[] = 'Your session expired — please try again.';
    } else {
        $row = db()->prepare("SELECT * FROM admin_users WHERE id = ?");
        $row->execute([(int)$me['id']]);
        $row = $row->fetch();
        $current = (string)($_POST['current_password'] ?? '');
        if (!$row || !password_verify($current, $row['password_hash'])) {
            $errors[] = 'Your current password is not correct.';
        } else {
            $name  = trim($_POST['full_name'] ?? '');
            $email = strtolower(trim($_POST['email'] ?? ''));
            $new   = (string)($_POST['new_password'] ?? '');
            $again = (string)($_POST['confirm_password'] ?? '');
            if ($name === '') { $errors[] = 'Please enter your name.'; }
            if (!filter_var($email, FILTER_VALIDATE_EMAIL)) { $errors[] = 'Please enter a valid login email.'; }
            elseif (strcasecmp($email, (string)$row['email']) !== 0 && ($ep = email_problem($email))) { $errors[] = $ep; }   // strict only when changing it
            else {
                $dup = db()->prepare("SELECT 1 FROM admin_users WHERE email = ? AND id <> ?");
                $dup->execute([$email, (int)$row['id']]);
                if ($dup->fetchColumn()) { $errors[] = 'Another admin already uses that email.'; }
            }
            if ($new !== '') {
                if (strlen($new) < 8) { $errors[] = 'The new password needs at least 8 characters.'; }
                elseif ($new !== $again) { $errors[] = 'The two new passwords don\'t match.'; }
                elseif (in_array(strtolower($new), ['admin123', 'password', '12345678', 'angresham'], true)) { $errors[] = 'Please choose a less guessable password.'; }
            }
            if (!$errors) {
                db()->prepare("UPDATE admin_users SET full_name = ?, email = ? WHERE id = ?")->execute([$name, $email, (int)$row['id']]);
                if ($new !== '') {
                    db()->prepare("UPDATE admin_users SET password_hash = ? WHERE id = ?")->execute([password_hash($new, PASSWORD_DEFAULT), (int)$row['id']]);
                    session_regenerate_id(true);
                    // this browser stays signed in (others are signed out), and the one-time setup page closes for good
                    $h = db()->prepare("SELECT password_hash FROM admin_users WHERE id = ?");
                    $h->execute([(int)$row['id']]);
                    $_SESSION['admin_mark'] = admin_session_mark((string)$h->fetchColumn());
                    if (admin_setup_open()) { set_setting('admin_setup_done', date('Y-m-d H:i:s'), 'text', 'security'); }
                }
                redirect('admin/settings/account.php?saved=' . ($new !== '' ? 'pw' : '1'));
            }
        }
    }
}
if (($_GET['saved'] ?? '') === 'pw') { $flash = 'Account updated — use your new password next time you log in.'; }
elseif (isset($_GET['saved']))       { $flash = 'Account details updated.'; }

$usingDefault = password_verify('admin123', (string)db()->query("SELECT password_hash FROM admin_users WHERE id = " . (int)$me['id'])->fetchColumn());

$admin_title    = 'Settings';
$admin_active   = 'settings';
$admin_subtitle = 'Your admin login details.';
$admin_breadcrumb = [['Dashboard', url('admin/dashboard.php')], ['Settings', url('admin/settings/website-settings.php')], ['My account', null]];
require_once ROOT_PATH . '/includes/admin-header.php';
require ROOT_PATH . '/admin/settings/_nav.php';
?>
<?php if ($flash): ?><div class="alert ok"><?= e($flash) ?></div><?php endif; ?>
<?php foreach ($errors as $er): ?><div class="alert bad"><?= e($er) ?></div><?php endforeach; ?>
<?php if ($usingDefault): ?>
    <div class="alert warn"><b>You're still using the default password.</b>&nbsp;Anyone who knows it can open this panel — set your own below before the store goes live.</div>
<?php endif; ?>
<form method="post" class="panel" autocomplete="off">
    <?= csrf_field() ?>
    <div class="panel-head"><h3>Login details</h3><span class="ph-count">Last login: <?= $me['last_login_at'] ? e(date('d M Y, h:i A', strtotime($me['last_login_at']))) : '—' ?></span></div>
    <div class="form-grid">
        <div class="form-field"><label>Your name</label><input name="full_name" value="<?= e($_POST['full_name'] ?? $me['full_name']) ?>" required></div>
        <div class="form-field"><label>Login email</label><input type="email" name="email" value="<?= e($_POST['email'] ?? $me['email']) ?>" required></div>
        <div class="form-field"><label>New password</label><input type="password" name="new_password" minlength="8" autocomplete="new-password" placeholder="Leave empty to keep the current one"></div>
        <div class="form-field"><label>Confirm new password</label><input type="password" name="confirm_password" autocomplete="new-password"></div>
        <div class="form-field full"><label>Current password <span class="req">*</span></label><input type="password" name="current_password" required autocomplete="current-password"><small class="hint">Needed to confirm any change.</small></div>
    </div>
    <div class="form-actions" style="margin-top:16px;"><button class="btn btn-primary">Save account</button></div>
</form>
<form method="post" class="panel" style="margin-top:18px;">
    <?= csrf_field() ?>
    <input type="hidden" name="do" value="store_login">
    <div class="panel-head"><h3>Sign in from the store</h3></div>
    <div class="setting-row">
        <div class="sr-text"><b>Open the admin panel from the website's login page</b><span>Type your admin login email and password into the customer login page (Account → Log in) and you go straight to this panel. Customers logging in there are not affected. Wrong guesses count toward the same 5-try lockout as the admin login page.</span></div>
        <label class="switch"><input type="checkbox" name="admin_store_login" <?= admin_store_login_enabled() ? 'checked' : '' ?> data-auto-submit><span class="slider"></span></label>
    </div>
    <noscript><div class="form-actions"><button class="btn btn-primary">Save</button></div></noscript>
</form>
<form method="post" class="panel" style="margin-top:18px;">
    <?= csrf_field() ?>
    <input type="hidden" name="do" value="two_step">
    <div class="panel-head"><h3>Two-step sign-in</h3></div>
    <div class="setting-row">
        <div class="sr-text"><b>Ask for a code from my email on a new browser</b><span>When someone signs in with the right password on a phone or computer that hasn't been used before, a 6-digit code is emailed to the admin and must be typed in. A stolen password alone then can't open your store. Browsers you've already used don't ask.<?php if (!mail_ready()): ?> <b style="color:#A3610F">Email isn't set up yet (Settings → Email), so codes can't be sent — until then the new-browser alert is all you get.</b><?php endif; ?></span></div>
        <label class="switch"><input type="checkbox" name="admin_2fa" <?= admin_2fa_enabled() ? 'checked' : '' ?> data-auto-submit><span class="slider"></span></label>
    </div>
    <noscript><div class="form-actions"><button class="btn btn-primary">Save</button></div></noscript>
</form>
<?php require_once ROOT_PATH . '/includes/admin-footer.php'; ?>
