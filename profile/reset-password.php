<?php
/** AngResham — Choose a new password from an emailed reset link. */
require_once __DIR__ . '/../config/config.php';

$raw   = (string)($_GET['token'] ?? $_POST['token'] ?? '');
$token = find_user_token($raw, 'reset_password');
if (!$token) { redirect('profile/login.php?expired=1'); }

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $password = (string)($_POST['password'] ?? '');
    $confirm  = (string)($_POST['password_confirm'] ?? '');
    if (!verify_csrf($_POST['csrf'] ?? '')) {
        $error = 'Your session expired. Please try again.';
    } elseif ($p = password_problem($password)) {
        $error = $p;
    } elseif ($password !== $confirm) {
        $error = 'The two passwords don\'t match.';
    } else {
        // Opening the emailed link proves they own the inbox, so the email counts as confirmed too.
        db()->prepare("UPDATE users SET password_hash = ?, email_verified_at = COALESCE(email_verified_at, NOW()) WHERE id = ?")
            ->execute([password_hash($password, PASSWORD_DEFAULT), $token['user_id']]);
        use_user_token((int)$token['id']);
        $u = db()->prepare("SELECT * FROM users WHERE id = ?");
        $u->execute([$token['user_id']]);
        $user = $u->fetch();
        if ($user && $user['status'] === 'active') {
            login_user($user);
            $_SESSION['flash'] = 'Your password has been updated.';
            redirect('profile/');
        }
        redirect('profile/login.php?reset=1');
    }
}

$page_title     = 'Choose a New Password — AngResham';
$page_css       = [url('profile/profile.css')];
$page_js        = [url('profile/profile.js')];
$active_nav     = 'account';
$header_variant = 'back';
require_once __DIR__ . '/../includes/header.php';

$ph_title   = 'New';
$ph_accent  = 'Password';
$ph_eyebrow = 'Almost there';
$ph_crumbs  = ['Login' => url('profile/login.php'), 'Reset Password' => null];
$ph_compact = true;
include __DIR__ . '/../includes/page-hero.php';
?>
<section class="section auth-section">
    <div class="container" style="max-width:420px;">
        <div class="auth-card">
            <p class="auth-intro">Choose a new password for your AngResham account.</p>
            <?php if ($error): ?><p class="auth-error"><?= e($error) ?></p><?php endif; ?>
            <form class="auth-form" method="post" novalidate>
                <?= csrf_field() ?>
                <input type="hidden" name="token" value="<?= e($raw) ?>">
                <div class="field">
                    <label for="rpPassword">New password <span class="req">*</span></label>
                    <div class="input-wrap has-icon pw-wrap">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7"><rect x="5" y="11" width="14" height="10" rx="2"/><path d="M8 11V8a4 4 0 0 1 8 0v3"/></svg>
                        <input type="password" class="form-input" name="password" id="rpPassword" placeholder="At least <?= PASSWORD_MIN ?> characters" autocomplete="new-password" required autofocus data-strength>
                        <button type="button" class="pw-toggle" data-toggle-pw aria-label="Show password">Show</button>
                    </div>
                    <div class="pw-meter" aria-hidden="true"><span></span></div>
                </div>
                <div class="field">
                    <label for="rpConfirm">Confirm new password <span class="req">*</span></label>
                    <div class="input-wrap has-icon pw-wrap">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7"><rect x="5" y="11" width="14" height="10" rx="2"/><path d="M8 11V8a4 4 0 0 1 8 0v3"/></svg>
                        <input type="password" class="form-input" name="password_confirm" id="rpConfirm" placeholder="Type it again" autocomplete="new-password" required data-match="rpPassword">
                    </div>
                </div>
                <button type="submit" class="btn btn-primary btn-block">Save new password</button>
            </form>
        </div>
    </div>
</section>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
