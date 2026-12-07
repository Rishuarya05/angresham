<?php
$legal_title = 'Shipping Policy';
require __DIR__ . '/_header.php';
$freeAbove = (int)get_setting('free_shipping_above', 1499);
$charge    = (int)get_setting('shipping_charge', 79);
?>
<p>AngResham ships across India through <strong>Shiprocket</strong> and its trusted courier partners. Here's everything you need to know about delivery.</p>

<h2>Shipping Charges</h2>
<ul>
    <li><strong>FREE shipping</strong> on all orders above <?= money($freeAbove) ?>.</li>
    <li>A flat shipping charge of <?= money($charge) ?> applies on orders below <?= money($freeAbove) ?>.</li>
    <li>Charges, if any, are shown clearly at checkout before payment.</li>
</ul>

<h2>Order Processing</h2>
<p>Orders are processed and packed within <strong>1–2 business days</strong> after confirmation. You'll receive an order confirmation and, once shipped, tracking details.</p>

<h2>Delivery Timelines</h2>
<ul>
    <li>Metro cities: approximately <strong>3–5 business days</strong>.</li>
    <li>Other locations: approximately <strong>5–8 business days</strong>.</li>
    <li>Timelines are estimates and may vary due to courier, weather or regional factors.</li>
</ul>

<h2>Order Tracking</h2>
<p>Once your order ships, you can follow it live on our <a href="<?= url('orders/track-order.php') ?>">Track Order</a> page using your order number and the phone number you ordered with.</p>

<h2>Serviceability</h2>
<p>You can check delivery availability for your pincode on any product page before ordering. If your area is temporarily not serviceable, please reach out and we'll do our best to help.</p>

<h2>Payment</h2>
<p>All orders are prepaid — pay securely online with UPI, debit / credit cards, net banking, wallets, EMI and Pay Later. Cash on Delivery is not available.</p>

<h2>Need Help?</h2>
<p>For any shipping queries, contact us on <a href="<?= e(whatsapp_link('Hello AngResham, I have a question about shipping.')) ?>" target="_blank" rel="noopener">WhatsApp</a> or via our <a href="<?= url('legal/contact.php') ?>">Contact page</a>.</p>
<?php require __DIR__ . '/_footer.php'; ?>
