<?php
/** AngResham — Forgot password: emails a single-use reset link (valid 60 minutes). */
require_once __DIR__ . '/../config/config.php';

$email = normalize_email((string)($_POST['email'] ?? $_GET['email'] ?? ''));
$done = false; $error = ''; $devLink = '';
// After a request we redirect back here (Post/Redirect/Get), so a refresh never re-sends the form
// (or another email).
if ($_SERVER['REQUEST_METHOD'] !== 'POST' && !empty($_SESSION['forgot_sent'])) {
    $done    = true;
    $email   = (string)($_SESSION['forgot_sent']['email'] ?? '');
    $devLink = (string)($_SESSION['forgot_sent']['dev'] ?? '');
}
unset($_SESSION['forgot_sent']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf($_POST['csrf'] ?? '')) {
        $error = 'Your session expired. Please try again.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = 'Please enter the email you use for AngResham.';
    } elseif ($wait = max(rate_limit_hit('forgot-ip', client_ip(), 10, 3600), rate_limit_hit('forgot-email', $email, 5, 3600))) {
        $error = 'You\'ve asked for several links already. Please wait ' . wait_text($wait) . ' and check your Spam folder meanwhile.';
    } else {
        $u = user_by_email($email);
        if ($u && $u['status'] === 'active' && !token_recently_sent((int)$u['id'], 'reset_password', 60)) {
            $devLink = dev_link_notice(send_password_reset_email($u), 'reset link');
        }
        $done = true; // same answer whether or not the email exists
        $_SESSION['forgot_sent'] = ['email' => $email, 'dev' => $devLink];
        redirect('profile/forgot-password.php');
    }
}

$page_title     = 'Forgot Password — AngResham';
$page_css       = [url('profile/profile.css')];
$active_nav     = 'account';
$header_variant = 'back';
require_once __DIR__ . '/../includes/header.php';

$ph_title   = 'Forgot';
$ph_accent  = 'Password';
$ph_eyebrow = 'We\'ll help you back in';
$ph_crumbs  = ['Login' => url('profile/login.php'), 'Forgot Password' => null];
$ph_compact = true;
include __DIR__ . '/../includes/page-hero.php';
?>
<section class="section auth-section">
    <div class="container" style="max-width:420px;">
        <div class="auth-card">
            <?php if ($done): ?>
                <div class="auth-sent">
                    <div class="sent-ico" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="5" width="18" height="14" rx="2"/><path d="m3 7 9 6 9-6"/></svg></div>
                    <p>If an account exists for <b><?= e($email) ?></b>, we've emailed a link to reset your password. It works once and expires in 60 minutes.</p>
                    <p class="auth-hint">Can't find it? Check your Spam or Promotions folder.</p>
                    <?= $devLink ?>
                    <a class="btn btn-outline btn-block" href="<?= url('profile/login.php?email=' . rawurlencode($email)) ?>">Back to login</a>
                </div>
            <?php else: ?>
                <p class="auth-intro">Enter the email you use for AngResham and we'll send you a link to choose a new password.</p>
                <?php if ($error): ?><p class="auth-error"><?= e($error) ?></p><?php endif; ?>
                <form class="auth-form" method="post" novalidate>
                    <?= csrf_field() ?>
                    <div class="field">
                        <label for="fpEmail">Email <span class="req">*</span></label>
                        <div class="input-wrap has-icon">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="5" width="18" height="14" rx="2"/><path d="m3 7 9 6 9-6"/></svg>
                            <input type="email" class="form-input" name="email" id="fpEmail" value="<?= e($email) ?>" placeholder="you@gmail.com" autocomplete="email" required autofocus>
                        </div>
                    </div>
                    <button type="submit" class="btn btn-primary btn-block">Send reset link</button>
                </form>
                <p class="auth-alt">Remembered it? <a href="<?= url('profile/login.php') ?>">Log in</a></p>
            <?php endif; ?>
        </div>
    </div>
</section>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
