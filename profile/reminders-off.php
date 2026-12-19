<?php
/**
 * AngResham — One-click "stop these emails" from the link under bag reminders and review requests.
 * The link is signed (app_sign()), so nobody can switch reminders off for someone else.
 * Order, payment and delivery emails are not affected.
 */
require_once __DIR__ . '/../config/config.php';

$uid   = (int)($_GET['u'] ?? 0);
$token = (string)($_GET['t'] ?? '');
$valid = $uid > 0 && hash_equals(app_sign('reminders-off|' . $uid), $token);
if ($valid && !reminders_off($uid)) {
    log_activity('reminders_off', 'user', $uid, 'Customer turned off bag reminders and review requests (email link)', 'customer');
}

$page_title     = 'Email reminders — AngResham';
$page_css       = [url('checkout/checkout.css')];
$page_noindex   = true;
$header_variant = 'back';
require_once __DIR__ . '/../includes/header.php';
?>
<section class="section">
    <div class="container" style="max-width:520px;">
        <div class="order-result">
            <div class="result-badge <?= $valid ? 'ok' : 'fail' ?>"><?= $valid ? '✓' : '!' ?></div>
            <h1><?= $valid ? 'Reminders switched off' : 'Link not recognised' ?></h1>
            <p class="lead"><?= $valid
                ? 'We won\'t send you bag reminders or review requests any more. Emails about your orders, payments and deliveries will still reach you.'
                : 'This link is incomplete. Reply to any of our emails and we\'ll stop the reminders for you.' ?></p>
            <div class="result-actions"><a class="btn btn-primary" href="<?= url('') ?>">Back to AngResham</a></div>
        </div>
    </div>
</section>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
