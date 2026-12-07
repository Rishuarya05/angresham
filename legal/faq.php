<?php
/** AngResham — Frequently asked questions (with FAQPage structured data for Google). */
require_once __DIR__ . '/../config/config.php';
$freeAbove = (int)get_setting('free_shipping_above', 1499);
$charge    = (int)get_setting('shipping_charge', 79);
$days      = return_window_days();
$faqs = [
    'Ordering & payment' => [
        ['Which payment methods do you accept?', 'We take prepaid orders only — pay securely online through Razorpay with UPI (Google Pay, PhonePe, Paytm and others), debit / credit cards, net banking, wallets, EMI and Pay Later. Cash on Delivery is not available.'],
        ['Do I need an account to order?', 'No. You can check out as a guest with your phone number. Creating an account lets you see all your orders in one place, save a wishlist and write reviews.'],
        ['Is it safe to pay online?', 'Yes. Payments are handled by Razorpay, a PCI-DSS compliant gateway. We never see or store your card number, CVV or UPI PIN.'],
        ['Can I use a promo code?', 'Yes — enter it in the "Promo code" box at checkout and the discount appears in your total before you pay.'],
    ],
    'Shipping & delivery' => [
        ['How much is shipping?', 'Shipping is free on orders above ' . money($freeAbove) . '. Below that, a flat ' . money($charge) . ' applies. The exact amount is always shown before you pay.'],
        ['How long does delivery take?', 'Orders are packed within 1–2 working days. Delivery usually takes 3–5 working days to metro cities and 5–8 working days elsewhere in India.'],
        ['How do I track my order?', 'Open Track Order and enter your order number with the phone number you used. You\'ll see every step, and the courier tracking link once it ships.'],
        ['Do you deliver to my pincode?', 'We ship across India. You can check your pincode on any product page before ordering.'],
    ],
    'Cancellations, returns & refunds' => [
        ['Can I cancel my order?', 'Yes — any time before it is handed to the courier. Open the order from Track Order or My Orders and tap "Cancel order". Online payments are refunded in full.'],
        ['What is your return policy?', 'We accept an exchange when the colour of the saree you received is completely different from the one you ordered, or when the fabric is defective' . ($days > 0 ? ' (let us know within ' . $days . ' days of delivery, from your order page)' : '') . '. Pack it securely in its original packaging and post it to the returns address on our Cancellation & Returns page; we pay or reimburse the return shipping. We can\'t accept returns for a change of mind.'],
        ['How long does an exchange take?', 'Once your return reaches us, we inspect it and process your exchange. Please allow at least 2 days from the day we receive it. We\'ll email you as soon as it has been processed.'],
        ['When will I get my refund?', 'Online payments are refunded to the original method — usually visible within 5–7 working days after approval. Cash-on-Delivery refunds are sent by bank transfer or UPI within 7 working days.'],
        ['My saree arrived damaged or defective — what do I do?', 'Please contact us, ideally with a few photos of the saree and its packaging, and we\'ll arrange a refund or an exchange for you.'],
    ],
    'Our sarees' => [
        ['Does the saree come with a blouse piece?', 'Most of our sarees include an unstitched blouse piece — it\'s mentioned in the details of each product ("Blouse piece: Included").'],
        ['Will the colour look exactly like the photo?', 'We photograph every saree in natural light, but screens differ, so the shade may vary slightly. Handwoven sarees can also show small, natural irregularities — part of their charm.'],
        ['How should I care for my saree?', 'Silk and zari sarees should be dry-cleaned. Store them folded in a muslin or cotton cloth, away from sunlight, and refold every few months to protect the zari. Care instructions are listed on each product.'],
        ['A saree I like is sold out. Will it come back?', 'Tap "Notify me" on the product page and we\'ll email you as soon as it\'s back in stock.'],
    ],
];
$jsonLd = ['@context' => 'https://schema.org', '@type' => 'FAQPage', 'mainEntity' => []];
foreach ($faqs as $items) { foreach ($items as [$q, $a]) { $jsonLd['mainEntity'][] = ['@type' => 'Question', 'name' => $q, 'acceptedAnswer' => ['@type' => 'Answer', 'text' => $a]]; } }
$page_jsonld = $jsonLd;
$page_desc   = 'Answers about ordering, payment, shipping, cancellation, returns, refunds and saree care at AngResham.';
$legal_title = 'Frequently Asked Questions';
$legal_sub   = 'Quick answers about orders, delivery, payments and returns';
require __DIR__ . '/_header.php';
?>
<style>
.faq-group h2 { margin-top: 26px; }
.faq-item { border-bottom: 1px solid var(--line); }
.faq-item summary { list-style: none; display: flex; justify-content: space-between; gap: 14px; padding: 14px 2px; cursor: pointer; font-weight: 500; font-size: 15px; color: var(--ink); }
.faq-item summary::-webkit-details-marker { display: none; }
.faq-item summary::after { content: "+"; color: var(--rose-gold); font-size: 20px; line-height: 1; transition: transform .25s; }
.faq-item[open] summary::after { transform: rotate(45deg); }
.faq-item p { margin: 0 0 14px; }
</style>
<p>Can't find your answer? <a href="<?= url('legal/contact.php') ?>">Contact us</a><?php if (whatsapp_configured()): ?> or <a href="<?= e(whatsapp_link('Hello AngResham, I need help.')) ?>" target="_blank" rel="noopener">chat with us on WhatsApp</a><?php endif; ?> — we usually reply within one working day.</p>
<?php foreach ($faqs as $group => $items): ?>
    <div class="faq-group">
        <h2><?= e($group) ?></h2>
        <?php foreach ($items as [$q, $a]): ?>
            <details class="faq-item"><summary><?= e($q) ?></summary><p><?= e($a) ?></p></details>
        <?php endforeach; ?>
    </div>
<?php endforeach; ?>
<?php require __DIR__ . '/_footer.php'; ?>
