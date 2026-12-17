<?php
/**
 * AngResham — Auth guards
 * Include AFTER config.php where a page needs a logged-in user or admin.
 */

if (!defined('ROOT_PATH')) {
    require_once __DIR__ . '/../config/config.php';
}
require_once __DIR__ . '/admin-ui.php';   // admin icon helper aico() — pages use it before the admin header loads

/** Require a logged-in storefront user, else redirect to login. */
function require_login(string $redirectBack = ''): void {
    if (!is_logged_in()) {
        $next = $redirectBack !== '' ? '?next=' . rawurlencode($redirectBack) : '';
        redirect('profile/login.php' . $next);
    }
}

/** Require a logged-in admin, else redirect to admin login. */
function require_admin(): void {
    if (!is_admin()) {
        redirect('admin/login.php');
    }
}

/* ---- Admin sign-in (shared by admin/login.php and the store's profile/login.php) ---- */

/** Can admins sign in with their admin email + password on the store's login page? (Admin → Settings → My account) */
function admin_store_login_enabled(): bool {
    return get_setting('admin_store_login', '1') === '1';
}

function admin_login_lock_file(): string {
    $ipKey = hash('sha256', ($_SERVER['REMOTE_ADDR'] ?? 'cli') . '|admin-login');
    return ROOT_PATH . '/logs/admin-login-' . substr($ipKey, 0, 24) . '.json';
}

/** Wrong admin-password guesses from this IP in the last 15 minutes (kept on disk, so clearing cookies doesn't reset it). */
function admin_login_attempts(): array {
    $f = admin_login_lock_file();
    $attempts = is_file($f) ? (json_decode((string)@file_get_contents($f), true) ?: []) : [];
    return array_values(array_filter($attempts, fn($t) => $t > time() - 900));
}

/** Seconds until this IP may try an admin password again (0 = allowed). 5 misses → 15 minute wait. */
function admin_login_wait(): int {
    $a = admin_login_attempts();
    return count($a) >= 5 ? max(1, min($a) + 900 - time()) : 0;
}

/** Record a wrong admin password; returns how many tries are left. */
function admin_login_failed(): int {
    $a = admin_login_attempts();
    $a[] = time();
    $f = admin_login_lock_file();
    if (!is_dir(dirname($f))) { @mkdir(dirname($f), 0775, true); }
    @file_put_contents($f, json_encode($a));
    return max(0, 5 - count($a));
}

function admin_by_email(string $email): ?array {
    $stmt = db()->prepare("SELECT * FROM admin_users WHERE email = ? AND status = 'active' LIMIT 1");
    $stmt->execute([strtolower(trim($email))]);
    return $stmt->fetch() ?: null;
}

/** Start an admin session (independent of any storefront login in the same browser). */
function login_admin(array $admin, string $via = 'admin'): void {
    @unlink(admin_login_lock_file());
    session_regenerate_id(true);
    $_SESSION['admin_id']   = (int)$admin['id'];
    $_SESSION['admin_seen'] = time();
    $_SESSION['admin_mark'] = admin_session_mark((string)$admin['password_hash']);
    unset($_SESSION['admin_idle']);
    admin_device_check($admin);
    db()->prepare("UPDATE admin_users SET last_login_at = NOW() WHERE id = ?")->execute([$admin['id']]);
    if ($via === 'store') { log_activity('admin_login', 'admin', (int)$admin['id'], $admin['email'] . ' signed in from the store login page', 'admin'); }
}

/**
 * Remembers the browsers each admin signs in from; a sign-in from a new one is logged and emailed to that admin.
 * (The very first browser is only remembered.) Only hashes are stored, in the setting `admin_devices`.
 */
function admin_device_check(array $admin): void {
    try {
        $all   = json_decode((string)get_setting('admin_devices', ''), true);
        $all   = is_array($all) ? $all : [];
        $id    = (string)(int)$admin['id'];
        $known = array_values((array)($all[$id] ?? []));
        $token = (string)($_COOKIE['ag_admdev'] ?? '');
        if (preg_match('/^[a-f0-9]{48}$/', $token) && in_array(hash('sha256', $token), $known, true)) { return; }
        $token = bin2hex(random_bytes(24));
        setcookie('ag_admdev', $token, ['expires' => time() + 31536000, 'path' => '/', 'secure' => APP_HTTPS, 'httponly' => true, 'samesite' => 'Lax']);
        $all[$id] = array_slice(array_merge($known, [hash('sha256', $token)]), -20);
        set_setting('admin_devices', json_encode($all), 'json', 'security');
        if (!$known) { return; }
        log_activity('admin_login', 'admin', (int)$admin['id'], 'Signed in from a new browser (IP ' . client_ip() . ')', 'admin');
        send_mail((string)$admin['email'], (string)$admin['full_name'], 'New sign-in to your AngResham admin panel', mail_layout(
            'New admin sign-in',
            '<p>Your admin account was just opened from a browser we haven\'t seen before.</p><p><b>When:</b> ' . e(date('d M Y, h:i A')) . '<br><b>IP address:</b> ' . e(client_ip())
            . '<br><b>Browser:</b> ' . e(mb_substr((string)($_SERVER['HTTP_USER_AGENT'] ?? 'unknown'), 0, 180)) . '</p><p>If this was you, there is nothing to do. If not, change your admin password now — that signs everyone else out.</p>',
            'Change my password', abs_url('admin/settings/account.php')));
    } catch (Throwable $e) { /* never block a sign-in */ }
}

/** Fetch the current admin record. */
function current_admin(): ?array {
    if (!is_admin()) {
        return null;
    }
    static $admin = false;
    if ($admin === false) {
        $stmt = db()->prepare("SELECT * FROM admin_users WHERE id = ? AND status = 'active' LIMIT 1");
        $stmt->execute([$_SESSION['admin_id']]);
        $admin = $stmt->fetch() ?: null;
    }
    return $admin;
}
