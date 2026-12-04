<?php
/** AngResham — Re-send the (optional) email confirmation link for the logged-in customer. */
require_once __DIR__ . '/../config/config.php';
require_once ROOT_PATH . '/includes/auth.php';
require_login('profile/');

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !verify_csrf($_POST['csrf'] ?? '')) { redirect('profile/'); }

$user = current_user();
if (!$user || !empty($user['email_verified_at']) || empty($user['email'])) {
    $_SESSION['flash'] = 'Your email is already confirmed.';
} elseif (token_recently_sent((int)$user['id'], 'verify_email', 60)) {
    $_SESSION['flash'] = 'We just sent a link — please wait a minute before asking for another.';
} else {
    $sent = send_verification_email($user);
    $_SESSION['flash'] = 'We\'ve sent a confirmation link to ' . $user['email'] . '. It\'s valid for 48 hours.';
    $_SESSION['flash_html'] = dev_link_notice($sent, 'confirmation link');
}
redirect('profile/');
