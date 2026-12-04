<?php $legal_title = 'Cancellation, Return & Refund Policy'; require __DIR__ . '/_header.php'; $days = return_window_days(); ?>
<p>We want you to love every AngResham saree. If plans change or something isn't right, here is exactly how cancellations, returns and refunds work.</p>

<h2>Cancelling an order</h2>
<ul>
    <li>You can cancel <strong>any time before your order is handed to the courier</strong> — open the order from <a href="<?= url('orders/track-order.php') ?>">Track Order</a> or My Orders and tap <strong>Cancel order</strong>. No questions, no charges.</li>
    <li><strong>Cash on Delivery:</strong> nothing to pay or refund.</li>
    <li><strong>Paid online:</strong> the full amount is refunded to your original payment method. We start the refund within 1 working day; it usually reaches your account within <strong>5–7 working days</strong>, depending on your bank.</li>
    <li>Once the parcel has been picked up by the courier it can no longer be cancelled — but you can return it after delivery (below).</li>
    <li>We may cancel an order if a saree becomes unavailable or delivery isn't possible to your pincode; any payment is refunded in full.</li>
</ul>

<?php if ($days > 0): ?>
<h2>Return window</h2>
<p>You can request a return within <strong><?= (int)$days ?> days of delivery</strong>.</p>

<h2>What can be returned</h2>
<ul>
    <li>The saree must be unused, unwashed and undamaged, with all original tags, the blouse piece and the original packaging.</li>
    <li>Blouse pieces that have been cut or stitched, and sarees that have been altered, fall-pico'd or dry-cleaned, cannot be returned.</li>
    <li>Items marked "Final sale" cannot be returned unless they arrive damaged or wrong.</li>
</ul>

<h2>How to return</h2>
<ul>
    <li>Open your order (My Orders → the order) and choose <strong>Request return</strong>, with the reason. You can also reach us through our <a href="<?= url('legal/contact.php') ?>">Contact page</a>.</li>
    <li>Once approved, we arrange a pickup from your address. If pickup isn't available at your pincode, we will share the address to send it to and reimburse reasonable courier charges for damaged or wrong items.</li>
    <li>When the saree reaches us it gets a quick quality check (usually within 2 working days).</li>
</ul>
<?php else: ?>
<h2>Returns</h2>
<p>We currently don't accept returns for change of mind. Damaged, defective or wrong items are always replaced or refunded — see below.</p>
<?php endif; ?>

<h2>Refunds</h2>
<ul>
    <li><strong>Paid online:</strong> refunded to the original payment method via Razorpay — usually visible within <strong>5–7 working days</strong> after approval.</li>
    <li><strong>Cash on Delivery:</strong> refunded by bank transfer or UPI to the details you share with us, within 7 working days of approval.</li>
    <li>Shipping charges are refunded when the return is due to our error (damaged, defective or wrong item).</li>
    <li>You'll get an email at every step: request received, approved, and refund processed.</li>
</ul>

<h2>Damaged, defective or wrong item</h2>
<p>Please tell us within <strong>48 hours of delivery</strong>, with photos of the saree and the packaging. We'll arrange a free pickup and send a replacement or a full refund — your choice.</p>

<h2>Exchanges</h2>
<p>The quickest way to get a different saree is to return the eligible one for a refund and place a new order.</p>

<h2>Questions</h2>
<p>Write to <a href="mailto:<?= e($biz['email']) ?>"><?= e($biz['email']) ?></a><?php if ($biz['phone']): ?> or call <?= e($biz['phone']) ?><?php endif; ?>. We're happy to help.</p>
<?php require __DIR__ . '/_footer.php'; ?>
