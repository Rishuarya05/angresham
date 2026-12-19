<?php
/**
 * AngResham — Login (email + password).
 * Confirming the email is optional (offered on the profile page) so customers are never locked out
 * because a confirmation email was delayed, filtered as spam, or email delivery isn't set up yet.
 */
require_once __DIR__ . '/../config/config.php';
require_once ROOT_PATH . '/includes/auth.php';

$next  = safe_next((string)($_GET['next'] ?? $_POST['next'] ?? ''), 'profile/');
if (is_logged_in()) { redirect($next); }

$email = normalize_email((string)($_POST['email'] ?? $_GET['email'] ?? ''));
$error = ''; $notice = ''; $devLink = ''; $needsVerify = false;
$errorKind = ''; // 'no-account' | 'guest-only' | 'wrong-password' → rendered with the right next step

if (isset($_GET['reset']))   { $notice = 'Your password has been updated. Please log in.'; }
if (isset($_GET['expired'])) { $error  = 'That link has expired or was already used. Log in, or request a new link below.'; }
// "Resend link" redirects back here (Post/Redirect/Get) so a refresh never re-sends the form or another email.
if ($_SERVER['REQUEST_METHOD'] !== 'POST' && !empty($_SESSION['login_resend'])) {
    $r = $_SESSION['login_resend'];
    $notice = (string)($r['notice'] ?? ''); $error = (string)($r['error'] ?? ''); $devLink = (string)($r['dev'] ?? '');
    $needsVerify = true;
}
unset($_SESSION['login_resend']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? 'login';

    if (!verify_csrf($_POST['csrf'] ?? '')) {
        $error = 'Your session expired. Please try again.';
    } elseif ($action === 'resend') {
        $u = $email !== '' ? user_by_email($email) : null;
        if ($u && empty($u['email_verified_at']) && !empty($u['password_hash'])) {
            if (token_recently_sent((int)$u['id'], 'verify_email', 60)) {
                $error = 'We just sent a link — please wait a minute before asking for another.';
            } elseif ($wait = max(rate_limit_hit('resend-ip', client_ip(), 10, 3600), rate_limit_hit('resend', (string)$u['id'], 5, 3600))) {
                $error = 'You\'ve asked for several links already. Please wait ' . wait_text($wait) . '.';
            } else {
                $devLink = dev_link_notice(send_verification_email($u), 'confirmation link');
            }
        }
        if ($error === '') { $notice = 'If that account still needs confirming, we\'ve sent a new confirmation link to ' . $email . '.'; }
        $_SESSION['login_resend'] = ['notice' => $notice, 'error' => $error, 'dev' => $devLink];
        $q = http_build_query(array_filter(['email' => $email, 'next' => $next !== 'profile/' ? $next : '']));
        redirect('profile/login.php' . ($q !== '' ? '?' . $q : ''));
    } else {
        $password = (string)($_POST['password'] ?? '');
        if ($wait = login_locked($email)) {
            $error = 'Too many attempts. Please try again in ' . max(1, (int)ceil($wait / 60)) . ' minute(s), or reset your password.';
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL) || $password === '') {
            $error = 'Enter your email and password.';
        } elseif (($adm = admin_store_login_enabled() ? admin_by_email($email) : null) && ($adminWait = admin_login_wait())) {
            $error = 'Too many attempts. Please try again in ' . max(1, (int)ceil($adminWait / 60)) . ' minute(s).';
        } elseif ($adm && password_verify($password, $adm['password_hash'])) {
            // admin email + admin password → straight into the admin panel
            redirect(login_admin($adm, 'store'));   // dashboard, or the emailed-code page on a new browser
        } else {
            // a wrong admin password counts toward the admin lockout — unless it turns out to be this person's customer password
            $fail = function () use ($email, $adm) { login_failed($email); if ($adm) { admin_login_failed(); } };
            $u = user_by_email($email);
            if (!$u) {
                $fail();
                $errorKind = 'no-account';
                $error = 'We couldn\'t find an account for ' . $email . '. Check the spelling, or create an account.';
            } elseif (empty($u['password_hash'])) {
                $fail();
                $errorKind = 'guest-only';
                $error = 'You\'ve ordered with us as a guest using this email, but haven\'t set a password yet. Create your account with this email to set one — your earlier orders will be linked to it.';
            } elseif (!password_verify($password, $u['password_hash'])) {
                $fail();
                $errorKind = 'wrong-password';
                $error = 'That password isn\'t right for ' . $email . '. Please try again, or reset it.';
            } elseif ($u['status'] !== 'active') {
                $error = 'This account is not active. Please contact us for help.';
            } else {
                if (password_needs_rehash($u['password_hash'], PASSWORD_DEFAULT)) {
                    db()->prepare("UPDATE users SET password_hash = ? WHERE id = ?")->execute([password_hash($password, PASSWORD_DEFAULT), $u['id']]);
                }
                login_user($u);
                redirect($next);
            }
        }
    }
}

$page_title     = 'Login — AngResham';
$page_css       = [url('profile/profile.css')];
$page_js        = [url('profile/profile.js')];
$active_nav     = 'account';
$header_variant = 'back';
require_once __DIR__ . '/../includes/header.php';
?>
<div class="auth-hero">
    <canvas class="lx-petals" data-density="0.5" aria-hidden="true"></canvas>
    <?= lx_mandala("lx-phero-mandala") ?>
    <svg class="corner tl" viewBox="0 0 100 100" fill="none" stroke="currentColor" stroke-width="1.4" aria-hidden="true"><path d="M8 52c22 0 38-16 38-38M18 62c30 0 50-20 50-50M6 82c44 0 74-30 74-74"/></svg>
    <svg class="corner tr" viewBox="0 0 100 100" fill="none" stroke="currentColor" stroke-width="1.4" aria-hidden="true"><path d="M8 52c22 0 38-16 38-38M18 62c30 0 50-20 50-50M6 82c44 0 74-30 74-74"/></svg>
    <span class="orn"><?= lx_lotus() ?></span>
    <p class="tagline">Elegance woven with tradition</p>
</div>

<section class="section auth-section">
    <div class="container" style="max-width:420px;">
        <div class="auth-welcome">
            <h1>Welcome back</h1>
            <p>Log in to continue to AngResham</p>
        </div>

        <div class="auth-card">
            <?php if ($notice): ?><p class="auth-ok"><?= e($notice) ?></p><?php endif; ?>
            <?php if ($error): ?>
                <div class="auth-error" role="alert">
                    <?= e($error) ?>
                    <?php if ($errorKind === 'no-account' || $errorKind === 'guest-only'): ?>
                        <div class="auth-error-actions">
                            <a class="btn btn-primary btn-sm" href="<?= url('profile/register.php' . ($next !== 'profile/' ? '?next=' . rawurlencode($next) : '')) ?>">Create account</a>
                        </div>
                    <?php elseif ($errorKind === 'wrong-password'): ?>
                        <div class="auth-error-actions">
                            <a class="btn btn-outline btn-sm" href="<?= url('profile/forgot-password.php?email=' . rawurlencode($email)) ?>">Reset password</a>
                        </div>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
            <?= $devLink ?>

            <form class="auth-form" method="post" novalidate>
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="login">
                <input type="hidden" name="next" value="<?= e($next) ?>">
                <div class="field">
                    <label for="loginEmail">Email <span class="req">*</span></label>
                    <div class="input-wrap has-icon">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="5" width="18" height="14" rx="2"/><path d="m3 7 9 6 9-6"/></svg>
                        <input type="email" class="form-input" name="email" id="loginEmail" value="<?= e($email) ?>" placeholder="you@gmail.com" autocomplete="email" required <?= $email === '' ? 'autofocus' : '' ?>>
                    </div>
                </div>
                <div class="field">
                    <div class="label-row">
                        <label for="loginPassword">Password <span class="req">*</span></label>
                        <a class="link-btn" href="<?= url('profile/forgot-password.php' . ($email !== '' ? '?email=' . rawurlencode($email) : '')) ?>">Forgot password?</a>
                    </div>
                    <div class="input-wrap has-icon pw-wrap">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7"><rect x="5" y="11" width="14" height="10" rx="2"/><path d="M8 11V8a4 4 0 0 1 8 0v3"/></svg>
                        <input type="password" class="form-input" name="password" id="loginPassword" placeholder="Your password" autocomplete="current-password" required <?= $email !== '' ? 'autofocus' : '' ?>>
                        <button type="button" class="pw-toggle" data-toggle-pw aria-label="Show password">Show</button>
                    </div>
                </div>
                <button type="submit" class="btn btn-primary btn-block">Log in</button>
            </form>

            <?php if ($needsVerify && $email !== ''): ?>
                <form method="post" class="auth-resend">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="resend">
                    <input type="hidden" name="email" value="<?= e($email) ?>">
                    <input type="hidden" name="next" value="<?= e($next) ?>">
                    <span>Didn't get the confirmation email?</span>
                    <button type="submit" class="link-btn">Resend link</button>
                </form>
            <?php endif; ?>

            <p class="auth-alt">New to AngResham? <a href="<?= url('profile/register.php' . ($next !== 'profile/' ? '?next=' . rawurlencode($next) : '')) ?>">Create an account</a></p>

            <p class="auth-terms">By continuing, you agree to our
                <a href="<?= url('legal/terms-conditions.php') ?>">Terms &amp; Conditions</a> and
                <a href="<?= url('legal/privacy-policy.php') ?>">Privacy Policy</a>.
            </p>
            <div class="note-pill auth-secure">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linejoin="round"><path d="M12 2 4 5v6c0 5 3.5 8 8 11 4.5-3 8-6 8-11V5z"/><path d="m9 12 2 2 4-4"/></svg>
                Your data is safe and secure with us
            </div>
        </div>
    </div>
</section>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
