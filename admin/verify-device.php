<?php
/**
 * AngResham — Admin two-step sign-in: the 6-digit code emailed when an admin signs in from a new browser.
 * login_admin() (includes/auth.php) checks the password, emails the code and keeps it hashed in
 * $_SESSION['admin_pending'] for 10 minutes. 5 wrong codes end the attempt (and count toward the login lockout).
 */
require_once __DIR__ . '/../config/config.php';
require_once ROOT_PATH . '/includes/auth.php';

if (is_admin()) { redirect('admin/dashboard.php'); }

$p = $_SESSION['admin_pending'] ?? null;
$admin = null;
if (is_array($p)) {
    $st = db()->prepare("SELECT * FROM admin_users WHERE id = ? AND status = 'active' LIMIT 1");
    $st->execute([(int)$p['id']]);
    $admin = $st->fetch() ?: null;
    // the password changed meanwhile, or the code ran out → start again
    if (!$admin || !hash_equals((string)$p['mark'], admin_session_mark((string)$admin['password_hash'])) || time() > (int)$p['until']) {
        $admin = null;
    }
}
if (!$admin) {
    unset($_SESSION['admin_pending']);
    redirect('admin/login.php');
}

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = (string)($_POST['action'] ?? 'verify');
    if (!verify_csrf($_POST['csrf'] ?? '')) {
        $error = 'This page expired — please try again.';
    } elseif ($action === 'cancel') {
        unset($_SESSION['admin_pending']);
        redirect('admin/login.php');
    } elseif ($action === 'resend') {
        if (time() - (int)$p['sent'] < 60 || rate_limit_hit('admin-2fa-resend', client_ip(), 5, 3600) > 0) {
            $error = 'Please wait a minute before asking for another code.';
        } else {
            unset($_SESSION['admin_pending']);
            redirect(login_admin($admin, (string)$p['via']));   // emails a fresh code (or signs in if mail stopped working)
        }
    } else {
        $code = preg_replace('/\D/', '', (string)($_POST['code'] ?? ''));
        if ($code !== '' && hash_equals((string)$p['code'], hash('sha256', 'ag2fa|' . $code))) {
            admin_complete_login($admin, (string)$p['via'], true);
            redirect('admin/dashboard.php');
        }
        $_SESSION['admin_pending']['tries'] = (int)$p['tries'] + 1;
        admin_login_failed();
        if ($_SESSION['admin_pending']['tries'] >= 5) {
            unset($_SESSION['admin_pending']);
            log_activity('admin_2fa_failed', 'admin', (int)$admin['id'], 'Five wrong sign-in codes from IP ' . client_ip() . ' — attempt ended', 'admin');
            redirect('admin/login.php');
        }
        $left  = 5 - $_SESSION['admin_pending']['tries'];
        $error = 'That code isn\'t right. ' . $left . ' tr' . ($left === 1 ? 'y' : 'ies') . ' left.';
    }
}

$masked = preg_replace_callback('/^(.)(.*)(@.*)$/', fn($m) => $m[1] . str_repeat('•', max(2, strlen($m[2]))) . $m[3], (string)$admin['email']);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, minimum-scale=1, maximum-scale=1, user-scalable=no, viewport-fit=cover">
    <script src="<?= asset('js/no-zoom.js') ?>" defer></script>
    <script src="<?= asset('js/actions.js') ?>" defer></script>
    <meta name="robots" content="noindex, nofollow">
    <meta name="theme-color" content="#3A0812">
    <title>Enter your sign-in code — AngResham</title>
    <link rel="stylesheet" href="<?= asset('css/fonts.css') ?>">
    <link rel="stylesheet" href="<?= asset('css/main.css') ?>">
    <link rel="stylesheet" href="<?= asset('css/admin.css') ?>">
    <style>
        .al-code { font-size: 26px !important; letter-spacing: .4em; text-align: center; font-weight: 600; }
        .al-links { display: flex; justify-content: space-between; gap: 12px; margin-top: 14px; }
        .al-links button { background: none; border: 0; padding: 0; color: #8F5A62; font: inherit; font-size: 13px; text-decoration: underline; cursor: pointer; }
    </style>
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
            <h2>One more step,<br><em>just to be safe.</em></h2>
            <p>New browsers need a code from your email, so a stolen password alone can't open your store.</p>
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
            <h1>Check your email</h1>
            <p class="al-lead">This browser is new, so we sent a 6-digit code to <b><?= e($masked) ?></b>. It works for 10 minutes.</p>

            <?php if ($error): ?><div class="alert bad" role="alert"><?= e($error) ?></div><?php endif; ?>
            <form method="post" novalidate>
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="verify">
                <div class="form-field"><label for="code">Sign-in code</label>
                    <input id="code" class="al-code" type="text" name="code" inputmode="numeric" pattern="[0-9]*" maxlength="6" autocomplete="one-time-code" required autofocus></div>
                <button class="btn btn-primary btn-block al-submit">Sign in</button>
            </form>
            <div class="al-links">
                <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="resend"><button>Send a new code</button></form>
                <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="cancel"><button>Use a different account</button></form>
            </div>
            <a class="al-back" href="<?= url('') ?>">← Back to the store</a>
        </div>
    </section>
</main>
</body>
</html>
