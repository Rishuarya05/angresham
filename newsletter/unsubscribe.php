<?php
/** AngResham — One-click newsletter unsubscribe from the link in every letter. */
require_once __DIR__ . '/../config/config.php';

$token = (string)($_GET['token'] ?? '');
$done  = false;
if (preg_match('/^[a-f0-9]{32}$/', $token)) {
    $s = db()->prepare("UPDATE newsletter_subscribers SET status = 'unsubscribed', unsubscribed_at = NOW() WHERE unsubscribe_token = ?");
    $s->execute([$token]);
    $done = $s->rowCount() > 0 || (bool)db()->query("SELECT 1 FROM newsletter_subscribers WHERE unsubscribe_token = " . db()->quote($token))->fetchColumn();
}

$page_title     = 'Newsletter — AngResham';
$page_css       = [url('checkout/checkout.css')];
$page_noindex   = true;
$header_variant = 'back';
require_once __DIR__ . '/../includes/header.php';
?>
<section class="section">
    <div class="container" style="max-width:520px;">
        <div class="order-result">
            <div class="result-badge <?= $done ? 'ok' : 'fail' ?>"><?= $done ? '✓' : '!' ?></div>
            <h1><?= $done ? 'You\'ve been unsubscribed' : 'Link not recognised' ?></h1>
            <p class="lead"><?= $done ? 'We won\'t send you any more newsletters. You\'re always welcome back in the Circle.' : 'This unsubscribe link is invalid. Reply to any of our emails and we\'ll take you off the list.' ?></p>
            <div class="result-actions"><a class="btn btn-primary" href="<?= url('') ?>">Back to AngResham</a></div>
        </div>
    </div>
</section>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
