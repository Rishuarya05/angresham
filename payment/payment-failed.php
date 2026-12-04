<?php
/** AngResham — Payment failed */
require_once __DIR__ . '/../config/config.php';

$num = trim($_GET['order'] ?? '');

$page_title = 'Payment Failed — AngResham';
$page_css   = [url('checkout/checkout.css')];
require_once __DIR__ . '/../includes/header.php';
?>
<section class="section">
    <div class="container">
        <div class="order-result">
            <div class="result-badge fail">✕</div>
            <h1>Payment Failed</h1>
            <p class="lead">We couldn't confirm your payment. Don't worry — you haven't been charged, or any amount will be refunded automatically.</p>
            <?php if ($num !== ''): ?><span class="order-num">Order <?= e($num) ?></span><?php endif; ?>
            <div class="result-actions">
                <a class="btn btn-primary" href="<?= url('checkout/') ?>">Retry Payment</a>
                <a class="btn btn-outline" href="<?= url('cart/') ?>">Back to Cart</a>
            </div>
            <p class="mt-2">
                <?= wa_help_link('Hello AngResham, my payment failed for order ' . ($num ?: '') . '. Please help.', 'Need help? Chat on WhatsApp', '', 'Need help? Contact us', '', 'color:var(--rose-gold);font-size:13.5px;') ?>
            </p>
        </div>
    </div>
</section>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
