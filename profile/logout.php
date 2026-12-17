<?php
/** AngResham — Logout */
require_once __DIR__ . '/../config/config.php';
// Only our own "Log out" links (logout_url()) carry the session's token, so another site can't sign anyone out.
if (!verify_csrf((string)($_GET['t'] ?? ''))) { redirect('profile/'); }
$_SESSION = [];
if (ini_get('session.use_cookies')) {
    $p = session_get_cookie_params();
    setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'], $p['secure'], $p['httponly']);
}
session_destroy();
redirect('');
