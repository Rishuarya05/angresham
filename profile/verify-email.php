<?php
/** AngResham — Email confirmation link landing page (new account, or a changed email address). */
require_once __DIR__ . '/../config/config.php';

$raw      = (string)($_GET['token'] ?? '');
$isChange = !empty($_GET['change']);
$ok = false; $title = ''; $message = '';

$token = find_user_token($raw, $isChange ? 'change_email' : 'verify_email');

if (!$token) {
    $title   = 'This link has expired';
    $message = 'The link is invalid, has expired, or was already used. Log in to request a fresh one.';
} elseif ($isChange) {
    $newEmail = (string)$token['payload'];
    $taken = db()->prepare("SELECT 1 FROM users WHERE email = ? AND id <> ? LIMIT 1");
    $taken->execute([$newEmail, $token['user_id']]);
    if ($taken->fetchColumn()) {
        use_user_token((int)$token['id']);
        $title   = 'Email already in use';
        $message = $newEmail . ' is already linked to another AngResham account, so we kept your current email.';
    } else {
        db()->prepare("UPDATE users SET email = ?, email_verified_at = NOW() WHERE id = ?")->execute([$newEmail, $token['user_id']]);
        use_user_token((int)$token['id']);
        $ok      = true;
        $title   = 'Email updated';
        $message = 'Your account now uses ' . $newEmail . '. Use it next time you log in.';
    }
} else {
    db()->prepare("UPDATE users SET email_verified_at = COALESCE(email_verified_at, NOW()), status = 'active' WHERE id = ?")
        ->execute([$token['user_id']]);
    // Claiming an earlier guest record: the password chosen at sign-up is applied only now, after the inbox is proven.
    if (!empty($token['payload']) && str_starts_with((string)$token['payload'], '$')) {
        db()->prepare("UPDATE users SET password_hash = ? WHERE id = ?")->execute([$token['payload'], $token['user_id']]);
    }
    use_user_token((int)$token['id']);
    $user = db()->prepare("SELECT * FROM users WHERE id = ?");
    $user->execute([$token['user_id']]);
    if ($u = $user->fetch()) { login_user($u); }
    $ok      = true;
    $title   = 'Welcome to AngResham';
    $message = 'Your email is confirmed and you\'re now logged in.';
}

$page_title     = $title . ' — AngResham';
$page_css       = [url('profile/profile.css'), url('checkout/checkout.css')];
$active_nav     = 'account';
$header_variant = 'back';
require_once __DIR__ . '/../includes/header.php';
?>
<section class="section">
    <div class="container" style="max-width:520px;">
        <div class="order-result">
            <div class="result-badge <?= $ok ? 'ok' : 'fail' ?>"<?= $ok ? ' data-celebrate' : '' ?>><?= $ok ? '✓' : '!' ?></div>
            <h1><?= e($title) ?></h1>
            <p class="lead"><?= e($message) ?></p>
            <div class="result-actions">
                <?php if ($ok): ?>
                    <a class="btn btn-primary" href="<?= url('profile/') ?>">My Account</a>
                    <a class="btn btn-outline" href="<?= url('products/') ?>">Explore Sarees</a>
                <?php else: ?>
                    <a class="btn btn-primary" href="<?= url('profile/login.php') ?>">Go to Login</a>
                    <a class="btn btn-outline" href="<?= url('') ?>">Home</a>
                <?php endif; ?>
            </div>
        </div>
    </div>
</section>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
