<?php
/** AngResham — Admin logout */
require_once __DIR__ . '/../config/config.php';
// Only our own "Log out" links (logout_url()) carry the session's token, so another site can't sign anyone out.
if (!verify_csrf((string)($_GET['t'] ?? ''))) { redirect('admin/dashboard.php'); }
unset($_SESSION['admin_id'], $_SESSION['admin_seen'], $_SESSION['admin_mark']);
redirect('admin/login.php');
