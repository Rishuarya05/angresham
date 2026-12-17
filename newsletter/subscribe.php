<?php
/** AngResham — Newsletter sign-up (AJAX from the footer, or a plain form POST without JavaScript). */
require_once __DIR__ . '/../config/config.php';

$isAjax = ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'XMLHttpRequest';
$reply = function (bool $ok, string $msg, int $code = 200) use ($isAjax) {
    if ($isAjax) { json_out(['success' => $ok, 'message' => $msg], $code); }
    $_SESSION['newsletter_flash'] = [$ok ? 'ok' : 'bad', $msg];
    $back = $_SERVER['HTTP_REFERER'] ?? '';
    $host = $_SERVER['HTTP_HOST'] ?? '';
    // Only bounce back to our own pages.
    if ($back !== '' && parse_url($back, PHP_URL_HOST) === parse_url('http://' . $host, PHP_URL_HOST)) {
        header('Location: ' . $back . '#circle');
        exit;
    }
    redirect('#circle');
};

if ($_SERVER['REQUEST_METHOD'] !== 'POST') { $reply(false, 'Method not allowed.', 405); }
if (!verify_csrf($_POST['csrf'] ?? '')) { $reply(false, 'Your session expired — please refresh and try again.', 419); }
if (trim((string)($_POST['website'] ?? '')) !== '') { $reply(true, 'Thank you for joining the AngResham Circle.'); } // bot trap

$email = normalize_email((string)($_POST['email'] ?? ''));
if ($ep = email_problem($email)) {
    $reply(false, $ep, 422);
}

$row = db()->prepare("SELECT * FROM newsletter_subscribers WHERE email = ? LIMIT 1");
$row->execute([$email]);
$existing = $row->fetch();

if ($existing && $existing['status'] === 'subscribed') {
    $reply(true, 'You\'re already in the AngResham Circle — thank you!');
}

if ($wait = rate_limit_hit('newsletter', client_ip(), 10, 3600)) { $reply(false, 'Too many sign-ups from this connection. Please try again in ' . wait_text($wait) . '.', 429); }

$token = $existing['unsubscribe_token'] ?? bin2hex(random_bytes(16));
if ($existing) {
    db()->prepare("UPDATE newsletter_subscribers SET status = 'subscribed', unsubscribed_at = NULL WHERE id = ?")->execute([$existing['id']]);
} else {
    db()->prepare("INSERT INTO newsletter_subscribers (email, user_id, unsubscribe_token, source) VALUES (?, ?, ?, ?)")
        ->execute([$email, is_logged_in() ? (int)$_SESSION['user_id'] : null, $token, mb_substr((string)($_POST['source'] ?? 'footer'), 0, 50)]);
}

send_mail($email, '', 'Welcome to the AngResham Circle', mail_layout(
    'Welcome to the Circle',
    '<p>Thank you for joining us. You\'ll be among the first to see new weaves, festive edits and private previews — a few thoughtful letters, never a flood.</p>'
    . '<p style="font-size:12px;color:#8A6E72;">Changed your mind? <a href="' . e(abs_url('newsletter/unsubscribe.php?token=' . $token)) . '" style="color:#B76E79;">Unsubscribe in one click</a>.</p>',
    'Explore new arrivals', abs_url('products/')
));

$reply(true, 'Welcome to the AngResham Circle ✦ Look out for our first letter.');
