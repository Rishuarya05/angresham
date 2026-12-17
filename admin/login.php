<?php
/** AngResham — Admin login (CSRF-protected, slows down repeated wrong guesses per IP). */
require_once __DIR__ . '/../config/config.php';
require_once ROOT_PATH . '/includes/auth.php';

if (is_admin()) { redirect('admin/dashboard.php'); }
// A brand-new database has no admin yet: go to the one-time setup instead of a login nobody can pass.
if (admin_setup_open() && !(int)db()->query("SELECT COUNT(*) FROM admin_users")->fetchColumn()) { redirect('admin/setup.php'); }

/* per-IP throttle (shared with the store login page): 5 wrong attempts → wait 15 minutes */
$locked = admin_login_wait() > 0;

$error = !empty($_SESSION['admin_idle']) ? 'You were signed out after an hour without activity. Please sign in again.' : '';
unset($_SESSION['admin_idle']);
$email = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = trim($_POST['email'] ?? '');
    if ($wait = admin_login_wait()) {
        $error = 'Too many attempts. Please wait ' . max(1, (int)ceil($wait / 60)) . ' minutes and try again.';
    } elseif (!verify_csrf($_POST['csrf'] ?? '')) {
        $error = 'This page expired — please try again.';
    } else {
        $admin = admin_by_email($email);
        if ($admin && password_verify($_POST['password'] ?? '', $admin['password_hash'])) {
            login_admin($admin);
            redirect('admin/dashboard.php');
        }
        $left   = admin_login_failed();
        $locked = $left === 0;
        $error  = $left > 0 ? 'That email and password don\'t match.' . ($left <= 2 ? " {$left} attempt" . ($left === 1 ? '' : 's') . ' left.' : '')
                            : 'Too many attempts. Please wait 15 minutes and try again.';
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, minimum-scale=1, maximum-scale=1, user-scalable=no, viewport-fit=cover">
    <script src="<?= asset('js/no-zoom.js') ?>" defer></script>
    <meta name="robots" content="noindex, nofollow">
    <meta name="theme-color" content="#3A0812">
    <title>Admin sign in — AngResham</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Cormorant+Garamond:ital,wght@0,500;0,600;1,500&family=Jost:wght@300;400;500;600&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="<?= asset('css/main.css') ?>">
    <link rel="stylesheet" href="<?= asset('css/admin.css') ?>">
</head>
<body class="admin-login">
<main class="al-wrap">
    <section class="al-art" aria-hidden="true">
        <svg class="al-mandala" viewBox="0 0 200 200" fill="none" stroke="currentColor" stroke-width=".6">
            <?php for ($i = 0; $i < 12; $i++): ?><ellipse cx="100" cy="52" rx="16" ry="44" transform="rotate(<?= $i * 30 ?> 100 100)"/><?php endfor; ?>
            <circle cx="100" cy="100" r="22"/><circle cx="100" cy="100" r="60"/><circle cx="100" cy="100" r="92"/>
        </svg>
        <div class="al-art-copy">
            <span class="al-eyebrow">AngResham Atelier</span>
            <h2>Every saree you list<br><em>tells a story.</em></h2>
            <p>Manage your collection, orders and customers from one quiet, beautiful place.</p>
        </div>
    </section>

    <section class="al-form-side">
        <div class="al-card">
            <div class="al-brand">
                <svg viewBox="0 0 48 40" fill="currentColor" aria-hidden="true">
                    <path d="M24 37c-9 0-17-6-19-15 5 1 9 4 12 9-3-7-2-15 4-22 6 7 7 15 4 22 3-5 7-8 12-9-2 9-8 15-13 15z" opacity=".45"/>
                    <path d="M24 37c-5 0-9-5-9-13 0-6 3-12 9-17 6 5 9 11 9 17 0 8-4 13-9 13z"/>
                </svg>
                <span class="al-name">Ang<em>Resham</em></span>
                <span class="al-sub">Admin panel</span>
            </div>
            <h1>Welcome back</h1>
            <p class="al-lead">Sign in to look after your store.</p>

            <?php if ($error): ?><div class="alert bad" role="alert"><?= e($error) ?></div><?php endif; ?>
            <form method="post" novalidate>
                <?= csrf_field() ?>
                <div class="form-field"><label for="em">Email</label><input id="em" type="email" name="email" value="<?= e($email) ?>" autocomplete="username" required autofocus></div>
                <div class="form-field al-pass">
                    <label for="pw">Password</label>
                    <input id="pw" type="password" name="password" autocomplete="current-password" required>
                    <button type="button" class="al-eye" aria-label="Show password" onclick="var i=document.getElementById('pw');i.type=i.type==='password'?'text':'password';this.classList.toggle('on')">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round"><path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12z"/><circle cx="12" cy="12" r="3"/></svg>
                    </button>
                </div>
                <button class="btn btn-primary btn-block al-submit"<?= $locked ? ' disabled' : '' ?>>Sign in</button>
            </form>
            <a class="al-back" href="<?= url('') ?>">← Back to the store</a>
        </div>
    </section>
</main>
</body>
</html>
