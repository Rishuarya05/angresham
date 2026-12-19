<?php
$legal_title   = 'Cancellation, Return & Refund Policy';
$legal_updated = '8 December 2026';
require __DIR__ . '/_header.php';
$days = return_window_days();
$returnAddress = array_values(array_filter(array_map('trim', explode("\n", return_address()))));   // Settings → Website → Address for returns
?>
<p>Every AngResham saree is checked by hand before it leaves us. If something isn't right when it reaches you, here is exactly how cancellations, exchanges, returns and refunds work.</p>

<h2>Cancelling an order</h2>
<ul>
    <li>You can cancel <strong>any time before your order is handed to the courier</strong>: open the order from <a href="<?= url('orders/track-order.php') ?>">Track Order</a> or My Orders and tap <strong>Cancel order</strong>. No questions, no charges.</li>
    <li>The full amount is refunded to your original payment method. We start the refund within 1 working day; it usually reaches your account within <strong>5–7 working days</strong>, depending on your bank.</li>
    <li>Once the parcel has been picked up by the courier it can no longer be cancelled.</li>
    <li>We may cancel an order if a saree becomes unavailable or delivery isn't possible to your pincode; any payment is refunded in full.</li>
</ul>

<h2>When we accept an exchange</h2>
<p>Each saree is handwoven, so we accept an exchange only in these cases:</p>
<ul>
    <li><strong>Wrong colour:</strong> the colour of the saree you received is <strong>completely different</strong> from the one you ordered.</li>
    <li><strong>Defective fabric:</strong> the fabric you received has a defect.</li>
</ul>
<p>Small differences in shade caused by screen settings or photo lighting, and the natural irregularities of a handloom weave, are not treated as a different colour or a defect. We are unable to accept returns for a change of mind.</p>
<?php if ($days > 0): ?>
<p>Please let us know within <strong><?= (int)$days ?> days of delivery</strong>, from your order page (My Orders → the order → <strong>Request return</strong>) or through our <a href="<?= url('legal/contact.php') ?>">Contact page</a>.</p>
<?php else: ?>
<p>Please let us know as soon as you can through our <a href="<?= url('legal/contact.php') ?>">Contact page</a>.</p>
<?php endif; ?>

<h2>How to send your return</h2>
<ol>
    <li>Pack the saree securely in its <strong>original packaging</strong>, with its tags and blouse piece.</li>
    <li>Post it to our returns address:
        <address class="legal-address">
            <?php if ($returnAddress): foreach ($returnAddress as $line): ?><?= e($line) ?><br><?php endforeach; else: ?>Please <a href="<?= url('legal/contact.php') ?>">contact us</a> first and we'll send you the returns address.<?php endif; ?>
        </address>
    </li>
    <li>Keep the courier receipt and tracking number until your exchange is complete.</li>
</ol>
<p><strong>Return shipping is on us:</strong> we either pay the return shipping charges or reimburse them to you.</p>

<h2>Processing your exchange</h2>
<ul>
    <li>Once your return reaches us, we inspect the condition of the saree and then process your exchange.</li>
    <li>Please allow <strong>at least 2 days</strong> from the day we receive it for the exchange to be processed.</li>
    <li>We will <strong>email you</strong> as soon as your return has been processed.</li>
</ul>

<h2>Damaged or defective products</h2>
<p>If your saree arrives damaged or defective, please contact us using the details below, ideally with a few photos of the saree and its packaging. We will arrange a <strong>refund or an exchange</strong> for you.</p>

<h2>Refunds</h2>
<ul>
    <li>Refunds go back to your original payment method via Razorpay, usually visible within <strong>5–7 working days</strong> after approval.</li>
    <li>You'll get an email when your refund has been processed.</li>
</ul>

<h2>Contact us</h2>
<p>Write to <a href="mailto:<?= e($biz['email']) ?>"><?= e($biz['email']) ?></a><?php if ($biz['phone']): ?> or call <?= e($biz['phone']) ?><?php endif; ?><?php if (whatsapp_configured()): ?>, or message us on <a href="<?= e(whatsapp_link('Hello AngResham, I need help with a return or exchange.')) ?>" target="_blank" rel="noopener">WhatsApp</a><?php endif; ?>. We're happy to help.</p>
<?php require __DIR__ . '/_footer.php'; ?>
