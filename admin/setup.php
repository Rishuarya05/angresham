<?php
/**
 * AngResham — ONE-TIME admin setup (opened from the footer's "AngResham" link on a local copy, or /admin/ on a new site).
 * On a live server it asks for the code in logs/admin-setup-code.log, so only someone who can open the hosting
 * files can use it. Works until someone completes it once: that person chooses the admin
 * email + password, is signed in, and the page closes for good (setting `admin_setup_done`).
 * From then on admins sign in from the store's Login page (profile/login.php) or admin/login.php.
 */
require_once __DIR__ . '/../config/config.php';
require_once ROOT_PATH . '/includes/auth.php';

if (!admin_setup_open()) {
    redirect('profile/login.php');   // already set up — use the normal login
}

// Live server: prove access to the hosting files with a one-time code
$codeFile = ROOT_PATH . '/logs/admin-setup-code.log';
$needCode = APP_ENV === 'production';
$code     = '';
if ($needCode) {
    $code = is_file($codeFile) ? trim((string)@file_get_contents($codeFile)) : '';
    if (strlen($code) < 10) {
        $code = strtoupper(bin2hex(random_bytes(6)));
        if (!is_dir(dirname($codeFile))) { @mkdir(dirname($codeFile), 0775, true); }
        if (@file_put_contents($codeFile, $code) === false) { $code = ''; }
    }
}

$error = '';
$name = 'AngResham Admin';
$email = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $name  = trim((string)($_POST['full_name'] ?? '')) ?: 'AngResham Admin';
    $email = strtolower(trim((string)($_POST['email'] ?? '')));
    $pass  = (string)($_POST['password'] ?? '');
    $pass2 = (string)($_POST['password2'] ?? '');

    if (!verify_csrf($_POST['csrf'] ?? '')) {
        $error = 'This page expired — please try again.';
    } elseif ($needCode && ($wait = rate_limit_hit('admin-setup', client_ip(), 10, 3600))) {
        $error = 'Too many tries. Please wait ' . wait_text($wait) . '.';
    } elseif ($needCode && ($code === '' || !hash_equals($code, strtoupper(preg_replace('/\s+/', '', (string)($_POST['setup_code'] ?? '')))))) {
        $error = $code === '' ? 'The website can\'t write to its logs folder, so no setup code could be made. Allow writing to "logs" in your hosting file manager.'
                              : 'That setup code is not right. Open the file logs/admin-setup-code.log in your hosting file manager and copy the code from it.';
    } elseif ($ep = email_problem($email)) {
        $error = $ep;
    } elseif (mb_strlen($pass) < 8) {
        $error = 'Choose a password of at least 8 characters.';
    } elseif ($pass !== $pass2) {
        $error = 'The two passwords don\'t match.';
    } else {
        $pdo = db();
        try {
            $pdo->beginTransaction();
            // Claim the one-time setup atomically — if two people submit at once, only the first wins.
            $now   = date('Y-m-d H:i:s');
            $claim = $pdo->prepare("INSERT IGNORE INTO settings (setting_key, setting_value, setting_type, group_name, status) VALUES ('admin_setup_done', ?, 'text', 'security', 'active')");
            $claim->execute([$now]);
            $claimed = $claim->rowCount() === 1;
            if (!$claimed) {
                $c2 = $pdo->prepare("UPDATE settings SET setting_value = ? WHERE setting_key = 'admin_setup_done' AND (setting_value IS NULL OR setting_value = '')");
                $c2->execute([$now]);
                $claimed = $c2->rowCount() === 1;
            }
            if (!$claimed) {
                $pdo->rollBack();
                redirect('profile/login.php');
            }

            // The admin account: the one with this email if it exists, otherwise the main (first) admin, otherwise a new one.
            $find = $pdo->prepare("SELECT * FROM admin_users WHERE email = ? LIMIT 1");
            $find->execute([$email]);
            $target = $find->fetch() ?: $pdo->query("SELECT * FROM admin_users ORDER BY (role = 'super_admin') DESC, id ASC LIMIT 1")->fetch();
            $hash = password_hash($pass, PASSWORD_DEFAULT);
            if ($target) {
                $pdo->prepare("UPDATE admin_users SET full_name = ?, email = ?, password_hash = ?, role = 'super_admin', status = 'active' WHERE id = ?")
                    ->execute([$name, $email, $hash, (int)$target['id']]);
                $adminId = (int)$target['id'];
            } else {
                $pdo->prepare("INSERT INTO admin_users (full_name, email, phone, password_hash, role, status) VALUES (?, ?, NULL, ?, 'super_admin', 'active')")
                    ->execute([$name, $email, $hash]);
                $adminId = (int)$pdo->lastInsertId();
            }
            // From now on the admin signs in from the store's Login page
            $pdo->prepare("INSERT INTO settings (setting_key, setting_value, setting_type, group_name, status) VALUES ('admin_store_login', '1', 'boolean', 'security', 'active')
                           ON DUPLICATE KEY UPDATE setting_value = '1'")->execute();
            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) { $pdo->rollBack(); }
            error_log('AngResham admin setup failed: ' . $e->getMessage());
            $error = 'Could not save the admin account. Please try again.';
        }

        if ($error === '') {
            @unlink($codeFile);
            $cache = &settings_cache();
            $cache['admin_setup_done'] = $now;
            $cache['admin_store_login'] = '1';
            $st = $pdo->prepare("SELECT * FROM admin_users WHERE id = ?");
            $st->execute([$adminId]);
            login_admin($st->fetch());
            log_activity('admin_setup', 'admin', $adminId, 'Admin account set up from the one-time setup page (' . $email . ')', 'admin');
            $_SESSION['admin_flash'] = ['ok', 'Your admin account is ready. From now on, sign in from the store\'s Login page with ' . $email . ' and your new password.'];
            redirect('admin/dashboard.php');
        }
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
    <title>Set up your admin account — AngResham</title>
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
            <h2>Your store,<br><em>your keys.</em></h2>
            <p>Choose the email and password that will open the admin panel from now on.</p>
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
            <h1>Set up your admin account</h1>
            <p class="al-lead">This page works <b>only once</b>. After you save, it closes for good and you sign in from the store's <b>Login</b> page with these details.</p>

            <?php if ($error): ?><div class="alert bad" role="alert"><?= e($error) ?></div><?php endif; ?>
            <form method="post" novalidate>
                <?= csrf_field() ?>
                <?php if ($needCode): ?>
                    <div class="form-field"><label for="sc">Setup code</label><input id="sc" name="setup_code" value="<?= e($_POST['setup_code'] ?? '') ?>" autocomplete="off" required placeholder="12 letters and numbers">
                        <small class="hint">Proves this is your website: in your hosting file manager open <b>logs/admin-setup-code.log</b> and copy the code.</small></div>
                <?php endif; ?>
                <div class="form-field"><label for="nm">Your name</label><input id="nm" name="full_name" value="<?= e($name) ?>" autocomplete="name" maxlength="150"></div>
                <div class="form-field"><label for="em">Email (your Gmail)</label><input id="em" type="email" name="email" value="<?= e($email) ?>" autocomplete="username" required autofocus placeholder="you@gmail.com"></div>
                <div class="form-field al-pass">
                    <label for="pw">New password <small>(at least 8 characters)</small></label>
                    <input id="pw" type="password" name="password" autocomplete="new-password" minlength="8" required>
                    <button type="button" class="al-eye" aria-label="Show password" onclick="var i=document.getElementById('pw');i.type=i.type==='password'?'text':'password';this.classList.toggle('on')">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round"><path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12z"/><circle cx="12" cy="12" r="3"/></svg>
                    </button>
                </div>
                <div class="form-field al-pass">
                    <label for="pw2">Type the password again</label>
                    <input id="pw2" type="password" name="password2" autocomplete="new-password" minlength="8" required>
                    <button type="button" class="al-eye" aria-label="Show password" onclick="var i=document.getElementById('pw2');i.type=i.type==='password'?'text':'password';this.classList.toggle('on')">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round"><path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12z"/><circle cx="12" cy="12" r="3"/></svg>
                    </button>
                </div>
                <button class="btn btn-primary btn-block al-submit">Save &amp; open the admin panel</button>
            </form>
            <a class="al-back" href="<?= url('') ?>">← Back to the store</a>
        </div>
    </section>
</main>
</body>
</html>
