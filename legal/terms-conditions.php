<?php $legal_title = 'Terms & Conditions'; require __DIR__ . '/_header.php'; ?>
<p>These Terms &amp; Conditions apply to your use of this website and to every purchase from <strong><?= e($bizName) ?></strong>
<?php if ($biz['address']): ?>, <?= e(preg_replace('/\s*\n\s*/', ', ', $biz['address'])) ?><?php endif; ?>
<?php if ($biz['gstin']): ?> (GSTIN <?= e($biz['gstin']) ?>)<?php endif; ?>. By browsing or placing an order you agree to them. Please also read our <a href="<?= url('legal/privacy-policy.php') ?>">Privacy Policy</a>.</p>

<h2>Who can buy</h2>
<p>You must be 18 or older, or buy with a parent or guardian's consent, and give true, complete details. You are responsible for keeping your account password private and for activity under your account.</p>

<h2>Products, colours &amp; prices</h2>
<ul>
    <li>Prices are in Indian Rupees (₹) and <strong>include applicable GST</strong>. Shipping charges, if any, are shown at checkout before you pay.</li>
    <li>Many of our sarees are handwoven, so small irregularities in weave, motif or colour are a natural part of the craft, not a defect. Colours may look slightly different on your screen.</li>
    <li>If a price or description is shown in error, we may cancel the affected order and refund any amount paid in full.</li>
</ul>

<h2>Orders</h2>
<ul>
    <li>All orders are prepaid. An order is confirmed once the payment succeeds. You will receive a confirmation by email (if you gave one) and on the order page.</li>
    <li>We may refuse or cancel an order if the saree is no longer available, if delivery is not possible to your pincode, or if the order looks fraudulent. Any amount paid is refunded in full.</li>
</ul>

<h2>Cancelling an order</h2>
<p>You can cancel an order yourself — from <a href="<?= url('orders/track-order.php') ?>">Track Order</a> or My Orders — any time <strong>before it is handed to the courier</strong>, at no charge. Online payments are refunded to the original payment method. Once shipped, an order can no longer be cancelled, but you may return it under our <a href="<?= url('legal/return-refund-policy.php') ?>">Cancellation, Return &amp; Refund Policy</a>.</p>

<h2>Payment</h2>
<p>All orders are prepaid. Payments are processed securely by <strong>Razorpay</strong> — UPI, debit / credit cards, net banking, wallets, EMI and Pay Later. Cash on Delivery is not available.</p>

<h2>Shipping &amp; delivery</h2>
<p>We ship across India. Timelines and charges are explained in our <a href="<?= url('legal/shipping-policy.php') ?>">Shipping Policy</a>. Risk in the goods passes to you on delivery.</p>

<h2>Returns &amp; refunds</h2>
<p>Returns, exchanges and refunds are governed by our <a href="<?= url('legal/return-refund-policy.php') ?>">Cancellation, Return &amp; Refund Policy</a>.</p>

<h2>Reviews</h2>
<p>Anyone with an AngResham account can review a saree; reviews from customers who received it are marked "Verified buyer". Every review is checked before it appears. Reviews must be honest and respectful; we may decline reviews that are offensive, contain personal information or are unrelated to the product.</p>

<h2>Acceptable use</h2>
<p>Please don't misuse the website — for example by attempting to break its security, scraping it, placing fake orders or using someone else's details. We may suspend accounts that do.</p>

<h2>Intellectual property</h2>
<p>All photographs, text, designs and the AngResham name and logo belong to us and may not be copied or used without written permission.</p>

<h2>Limitation of liability</h2>
<p>To the extent permitted by law, our total liability for any order is limited to the amount you paid for it. We are not liable for indirect losses or for delays caused by events beyond our reasonable control (such as natural disasters, strikes or courier disruptions). Nothing here limits your rights under the Consumer Protection Act, 2019.</p>

<h2>Governing law &amp; disputes</h2>
<p>These terms are governed by the laws of India. Disputes are subject to the exclusive jurisdiction of the courts at <strong><?= e($biz['city'] ?: 'our registered place of business') ?></strong>. Please contact us first — most concerns are resolved quickly.</p>

<h2>Grievances &amp; contact</h2>
<p>For any question or complaint, write to <a href="mailto:<?= e($biz['email']) ?>"><?= e($biz['email']) ?></a><?php if ($biz['phone']): ?> or call <?= e($biz['phone']) ?><?php endif; ?>.
<?php if ($biz['grievance']): ?>Our Grievance Officer is <strong><?= e($biz['grievance']) ?></strong> (<a href="mailto:<?= e($biz['grievance_email']) ?>"><?= e($biz['grievance_email']) ?></a>). <?php endif; ?>
Complaints are acknowledged within 48 hours and resolved within one month.</p>

<h2>Changes</h2>
<p>We may update these terms; the version on this page at the time of your order applies to that order.</p>
<?php require __DIR__ . '/_footer.php'; ?>
