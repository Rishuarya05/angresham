<?php
/**
 * AngResham — Create account (name + email + password; phone optional).
 * New email  → account is created and the customer is logged in immediately; confirming the email is optional.
 * Email that only belongs to earlier GUEST orders → the customer must open the emailed link first,
 * so nobody can see someone else's past orders just by typing their email.
 */
require_once __DIR__ . '/../config/config.php';

$next = safe_next((string)($_GET['next'] ?? $_POST['next'] ?? ''), 'profile/');
if (is_logged_in()) { redirect($next); }

$name  = trim((string)($_POST['full_name'] ?? ''));
$email = normalize_email((string)($_POST['email'] ?? ''));
$phone = preg_replace('/\D/', '', (string)($_POST['phone'] ?? ''));
$errors = []; $sentTo = ''; $devLink = ''; $phoneNote = '';
// "We've emailed you a link" is shown after a redirect (Post/Redirect/Get), so a refresh never re-sends the form
// (or another email).
if ($_SERVER['REQUEST_METHOD'] !== 'POST' && !empty($_SESSION['register_sent'])) {
    $sentTo  = (string)($_SESSION['register_sent']['to'] ?? '');
    $devLink = (string)($_SESSION['register_sent']['dev'] ?? '');
}
unset($_SESSION['register_sent']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $password = (string)($_POST['password'] ?? '');
    $confirm  = (string)($_POST['password_confirm'] ?? '');

    if (!verify_csrf($_POST['csrf'] ?? '')) { $errors[] = 'Your session expired. Please try again.'; }
    if ($name === '' || mb_strlen($name) > 150) { $errors[] = 'Please enter your name.'; }
    if ($ep = email_problem($email)) { $errors[] = $ep; }
    if ($phone !== '' && strlen($phone) !== 10) { $errors[] = 'Mobile number should be 10 digits (or leave it empty).'; }
    if ($p = password_problem($password)) { $errors[] = $p; }
    if ($password !== $confirm) { $errors[] = 'The two passwords don\'t match.'; }
    if (trim((string)($_POST['website'] ?? '')) !== '') { $errors[] = 'We couldn\'t create your account right now. Please try again.'; }   // bot trap (hidden field)
    if (!$errors && ($wait = rate_limit_hit('register', client_ip(), 10, 3600))) { $errors[] = 'Too many new accounts from this connection. Please try again in ' . wait_text($wait) . '.'; }

    $existing = !$errors ? user_by_email($email) : null;
    if ($existing && !empty($existing['password_hash'])) {
        $errors[] = 'exists'; // rendered with Log in / Reset password links below
    }

    if (!$errors) {
        $hash = password_hash($password, PASSWORD_DEFAULT);
        try {
            if ($existing) {
                // Earlier guest orders use this email. Don't touch that record yet: the new password travels
                // inside the emailed link and is applied only when the inbox owner opens it.
                $devLink = dev_link_notice(send_verification_email($existing, $hash), 'confirmation link');
                $sentTo  = $email;
            } else {
                db()->beginTransaction();
                db()->prepare("INSERT INTO users (full_name, email, password_hash, status) VALUES (?, ?, ?, 'active')")
                    ->execute([$name, $email, $hash]);
                $userId = (int)db()->lastInsertId();

                // Phone is optional. Attach it only if no other customer record already uses it.
                if ($phone !== '') {
                    $owner = db()->prepare("SELECT id FROM users WHERE phone = ? LIMIT 1");
                    $owner->execute([$phone]);
                    if (!$owner->fetchColumn()) {
                        db()->prepare("UPDATE users SET phone = ? WHERE id = ?")->execute([$phone, $userId]);
                    } else {
                        $phoneNote = 'This mobile number is linked to earlier orders, so we didn\'t add it automatically. Contact us and we\'ll link those orders to your account.';
                    }
                }
                db()->commit();

                $user = db()->query("SELECT * FROM users WHERE id = " . $userId)->fetch();
                login_user($user);
                // Confirmation is optional now — it helps secure the account and is offered again on the profile page.
                $sent = send_verification_email($user);
                $_SESSION['flash'] = 'Welcome to AngResham, ' . strtok($name, ' ') . '! Your account is ready.'
                    . ($phoneNote ? ' ' . $phoneNote : '');
                $_SESSION['flash_html'] = dev_link_notice($sent, 'email confirmation link');
                redirect($next);
            }
        } catch (Throwable $e) {
            if (db()->inTransaction()) { db()->rollBack(); }
            // Two people submitting the same email at the same moment ends here (unique email).
            $errors[] = 'We couldn\'t create your account right now. Please try again.';
        }
        if ($sentTo !== '' && !$errors) {
            $_SESSION['register_sent'] = ['to' => $sentTo, 'dev' => $devLink];
            redirect('profile/register.php' . ($next !== 'profile/' ? '?next=' . rawurlencode($next) : ''));
        }
    }
}

$page_title     = 'Create Account — AngResham';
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
    <div class="container" style="max-width:440px;">
        <?php if ($sentTo !== ''): ?>
            <div class="auth-welcome">
                <h1>Welcome back to AngResham</h1>
                <p>You've ordered with us before — one quick step to protect those orders</p>
            </div>
            <div class="auth-card auth-sent">
                <div class="sent-ico" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="5" width="18" height="14" rx="2"/><path d="m3 7 9 6 9-6"/></svg>
                </div>
                <p><b><?= e($sentTo) ?></b> has earlier orders with us. To make sure only you can see them, we've emailed you a link — open it and your account (with your new password) will be ready. The link is valid for 48 hours.</p>
                <p class="auth-hint">Can't find it? Check your Spam or Promotions folder, or <a href="<?= url('profile/register.php') ?>">fill in the form again</a> to get a new link.</p>
                <?= $devLink ?>
                <a class="btn btn-outline btn-block" href="<?= url('legal/contact.php') ?>">Need help? Contact us</a>
            </div>
        <?php else: ?>
            <div class="auth-welcome">
                <h1>Create account</h1>
                <p>Join AngResham to save your favourites and track orders</p>
            </div>

            <div class="auth-card">
                <?php foreach ($errors as $err): ?>
                    <?php if ($err === 'exists'): ?>
                        <div class="auth-error">
                            <b>You already have an account with <?= e($email) ?>.</b> Log in with your password — or reset it if you've forgotten it.
                            <div class="auth-error-actions">
                                <a class="btn btn-primary btn-sm" href="<?= url('profile/login.php?email=' . rawurlencode($email) . ($next !== 'profile/' ? '&next=' . rawurlencode($next) : '')) ?>">Log in</a>
                                <a class="btn btn-outline btn-sm" href="<?= url('profile/forgot-password.php?email=' . rawurlencode($email)) ?>">Reset password</a>
                            </div>
                        </div>
                    <?php else: ?>
                        <p class="auth-error"><?= e($err) ?></p>
                    <?php endif; ?>
                <?php endforeach; ?>
                <form class="auth-form" method="post" novalidate>
                    <div aria-hidden="true" style="position:absolute;left:-9999px;width:1px;height:1px;overflow:hidden;"><label>Leave this empty<input name="website" tabindex="-1" autocomplete="off"></label></div>
                    <?= csrf_field() ?>
                    <input type="hidden" name="next" value="<?= e($next) ?>">
                    <div class="field">
                        <label for="regName">Full name <span class="req">*</span></label>
                        <input type="text" class="form-input" name="full_name" id="regName" value="<?= e($name) ?>" placeholder="Your name" autocomplete="name" maxlength="150" required>
                    </div>
                    <div class="field">
                        <label for="regEmail">Email <span class="req">*</span></label>
                        <div class="input-wrap has-icon">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="5" width="18" height="14" rx="2"/><path d="m3 7 9 6 9-6"/></svg>
                            <input type="email" class="form-input" name="email" id="regEmail" value="<?= e($email) ?>" placeholder="you@gmail.com" autocomplete="email" required>
                        </div>
                        <p class="form-hint">Use this email to log in. You'll be signed in straight away.</p>
                    </div>
                    <div class="field">
                        <label for="regPhone">Mobile number <small>(optional, for delivery updates)</small></label>
                        <div class="phone-input">
                            <span class="cc"><span class="flag">IN</span> +91</span>
                            <input type="tel" class="phone-num" name="phone" id="regPhone" value="<?= e($phone) ?>" inputmode="numeric" maxlength="10" placeholder="10-digit mobile number" autocomplete="tel-national">
                        </div>
                    </div>
                    <div class="field">
                        <label for="regPassword">Password <span class="req">*</span></label>
                        <div class="input-wrap has-icon pw-wrap">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7"><rect x="5" y="11" width="14" height="10" rx="2"/><path d="M8 11V8a4 4 0 0 1 8 0v3"/></svg>
                            <input type="password" class="form-input" name="password" id="regPassword" placeholder="At least <?= PASSWORD_MIN ?> characters" autocomplete="new-password" minlength="<?= PASSWORD_MIN ?>" required data-strength>
                            <button type="button" class="pw-toggle" data-toggle-pw aria-label="Show password">Show</button>
                        </div>
                        <div class="pw-meter" aria-hidden="true"><span></span></div>
                    </div>
                    <div class="field">
                        <label for="regConfirm">Confirm password <span class="req">*</span></label>
                        <div class="input-wrap has-icon pw-wrap">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7"><rect x="5" y="11" width="14" height="10" rx="2"/><path d="M8 11V8a4 4 0 0 1 8 0v3"/></svg>
                            <input type="password" class="form-input" name="password_confirm" id="regConfirm" placeholder="Type it again" autocomplete="new-password" required data-match="regPassword">
                        </div>
                    </div>
                    <button type="submit" class="btn btn-primary btn-block">Create account</button>
                </form>

                <p class="auth-alt">Already have an account? <a href="<?= url('profile/login.php' . ($next !== 'profile/' ? '?next=' . rawurlencode($next) : '')) ?>">Log in</a></p>
                <p class="auth-terms">By creating an account, you agree to our
                    <a href="<?= url('legal/terms-conditions.php') ?>">Terms &amp; Conditions</a> and
                    <a href="<?= url('legal/privacy-policy.php') ?>">Privacy Policy</a>.
                </p>
            </div>
        <?php endif; ?>
    </div>
</section>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
