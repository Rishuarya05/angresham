<?php $legal_title = 'Privacy Policy'; require __DIR__ . '/_header.php'; ?>
<p>This policy explains how <strong><?= e($bizName) ?></strong> ("AngResham", "we", "us") collects, uses and protects your personal data when you visit this website or buy from us. It is written in line with India's Information Technology Act, 2000 and the Digital Personal Data Protection Act, 2023. By using the website you agree to this policy.</p>

<h2>What we collect</h2>
<ul>
    <li><strong>Contact details</strong> — your name, phone number and email address, given at checkout, sign-up or through the Contact form.</li>
    <li><strong>Delivery details</strong> — the shipping address and pincode needed to deliver your order.</li>
    <li><strong>Order details</strong> — the sarees you buy, amounts, payment method, order and return history, and any reviews you write.</li>
    <li><strong>Account details</strong> — if you create an account, your login email and a password stored only as a one-way encrypted hash (nobody, including us, can read it).</li>
    <li><strong>Technical details</strong> — IP address, browser and device type, collected automatically to keep the site secure and working.</li>
</ul>
<p>We <strong>never</strong> see or store your card number, CVV, UPI PIN or net-banking password — online payments are entered directly with our payment partner.</p>

<h2>Why we use it</h2>
<ul>
    <li>To process, ship and deliver your orders, and send order, shipping, cancellation and refund updates.</li>
    <li>To handle returns, refunds, reviews and customer support.</li>
    <li>To send service emails you would expect, such as a reminder about items left in your bag or a request to review a delivered order. Every such email has a one-click <em>Stop these emails</em> link, and you can also ask us to stop them at any time.</li>
    <li>To send our newsletter — only if you subscribed, and every email can be unsubscribed in one click.</li>
    <li>To prevent fraud, keep the website secure, and meet our legal, tax and accounting obligations.</li>
</ul>

<h2>Who we share it with</h2>
<p>We share only what each partner needs to do their job, and we <strong>never sell</strong> your personal data:</p>
<ul>
    <li><strong>Razorpay</strong> — to process online payments and refunds.</li>
    <li><strong>Shiprocket and its courier partners</strong> — your name, phone and address, to deliver and track your parcel.</li>
    <li><strong>Our email provider (Google Gmail)</strong> — to send order and account emails.</li>
    <li><strong>Our website hosting provider</strong> — which stores the website and its database securely.</li>
    <li><strong>Government or law-enforcement authorities</strong> — only when the law requires it.</li>
</ul>

<h2>Cookies &amp; browser storage</h2>
<p>We use one essential cookie to keep you signed in and keep checkout secure, and your bag and wishlist are saved in your own browser's storage so they are there when you come back. With your consent, we also remember the sarees you recently viewed and your recent searches. We do <strong>not</strong> use advertising or third-party tracking cookies. Our <a href="<?= url('legal/cookie-policy.php') ?>">Cookie Policy</a> lists each one, and you can change your choice at any time with <a href="#" data-cookie-settings>Cookie settings</a>.</p>

<h2>How long we keep it</h2>
<p>Order and invoice records are kept for as long as Indian tax and accounting laws require (currently up to 8 years). Account details are kept while your account is active. Contact-form messages and marketing preferences are deleted when no longer needed. When data is no longer required, we delete or anonymise it.</p>

<h2>How we protect it</h2>
<p>The website runs over an encrypted connection (HTTPS), passwords are stored only as hashes, access to the admin panel is limited and protected, and payments are handled by a PCI-DSS compliant payment gateway. No method is 100% secure, but if a breach ever affects your data we will inform you and the authorities as the law requires.</p>

<h2>Your rights</h2>
<ul>
    <li>Ask what personal data we hold about you, and get a copy.</li>
    <li>Correct or update it — most details can be changed from your account.</li>
    <li>Ask us to delete your account and data (we keep only what the law requires, such as invoices).</li>
    <li>Withdraw consent for optional messages such as the newsletter.</li>
    <li>Raise a complaint with our Grievance Officer (below), and, if unresolved, with the Data Protection Board of India.</li>
</ul>
<p>To use any of these rights, write to <a href="mailto:<?= e($biz['grievance_email'] ?: $biz['email']) ?>"><?= e($biz['grievance_email'] ?: $biz['email']) ?></a>. We may ask you to confirm your identity first. We acknowledge every request within 48 hours and complete it within 30 days; a deleted account cannot be restored.</p>

<h2>Children</h2>
<p>This website is meant for adults. If you are under 18, please use it with a parent or guardian's consent. We do not knowingly collect data from children.</p>

<h2>Grievance Officer</h2>
<p>
    <?php if ($biz['grievance']): ?><strong><?= e($biz['grievance']) ?></strong>, Grievance Officer<br><?php endif; ?>
    <?= e($bizName) ?><br>
    <?php if ($biz['address']): ?><?= nl2br(e($biz['address'])) ?><br><?php endif; ?>
    Email: <a href="mailto:<?= e($biz['grievance_email'] ?: $biz['email']) ?>"><?= e($biz['grievance_email'] ?: $biz['email']) ?></a><?php if ($biz['phone']): ?> · Phone: <?= e($biz['phone']) ?><?php endif; ?><br>
    We acknowledge complaints within 48 hours and resolve them within one month.
</p>

<h2>Changes to this policy</h2>
<p>We may update this policy from time to time. The date at the top shows the latest version; important changes will be highlighted on the website.</p>
<?php require __DIR__ . '/_footer.php'; ?>
