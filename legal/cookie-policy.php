<?php $legal_title = 'Cookie Policy'; $legal_updated = '17 December 2026'; require __DIR__ . '/_header.php'; ?>
<p>This policy explains the cookies and similar browser storage that <strong><?= e($bizName) ?></strong> ("AngResham", "we", "us") uses on this website, why we use them and how you can control them. It works together with our <a href="<?= url('legal/privacy-policy.php') ?>">Privacy Policy</a> and is written in line with India's Digital Personal Data Protection Act, 2023.</p>

<h2>The short version</h2>
<ul>
    <li>We use only a handful of <strong>necessary</strong> cookies and browser storage: to keep you signed in, hold your bag and wishlist and keep checkout and payment secure.</li>
    <li>With your permission, we also use <strong>preference</strong> storage to remember the sarees you recently viewed and your recent searches.</li>
    <li>We do <strong>not</strong> use advertising cookies, analytics trackers or social media pixels, and we never sell your data.</li>
</ul>
<p><button type="button" class="btn btn-outline cc-open-btn" data-cookie-settings>Change my cookie settings</button></p>

<h2>What are cookies and browser storage?</h2>
<p>Cookies are small text files a website saves in your browser so it can recognise you between pages and visits. "Local storage" and "session storage" are similar spaces in your browser where a website can keep small pieces of information. That information stays on your device: it is not sent to us unless a page needs it, such as when you check out. In this policy, "cookies" covers all of them.</p>

<h2>Necessary cookies (always on)</h2>
<p>The website cannot work properly without these, so they don't need your consent. They are never used for advertising.</p>
<ul>
    <li><strong><?= e(session_name()) ?></strong> (cookie, ends when you close your browser): keeps you signed in, remembers the promo code you applied and protects forms against forgery (CSRF). It is HttpOnly, so scripts can't read it, and on our live site it is only sent over the encrypted (HTTPS) connection.</li>
    <li><strong>ag_consent</strong> (cookie, 6 months): remembers the cookie choice you made on this banner, so we don't ask on every page.</li>
    <li><strong>ag_cart</strong> and <strong>ag_wishlist</strong> (local storage, until you clear them): your bag and wishlist. If you are signed in they are also saved to your account.</li>
    <li><strong>ag_mirror</strong> (local storage): a marker that keeps your bag and wishlist in step with your account after you sign in or out.</li>
    <li><strong>ag_intro</strong> (session storage, ends when you close the tab): remembers that the welcome animation has already played during this visit.</li>
    <li><strong>ag_tick</strong> (local storage): the time this browser last nudged our store's background tasks (order and stock updates), so it happens at most once every 10 minutes.</li>
    <li><strong>App files</strong> (browser cache): if you install the AngResham app, pictures, styles and the offline page are saved so the app opens fast. Prices, your bag and orders are always loaded fresh.</li>
</ul>

<h2>Preference cookies (only with your consent)</h2>
<p>These make shopping a little easier. They stay on your device and are only saved if you choose "Accept all" or switch on "Preferences".</p>
<ul>
    <li><strong>ag_viewed</strong> (local storage, until you clear it): the last 12 sarees you looked at, for the "Recently viewed" row.</li>
    <li><strong>ag_recent_searches</strong> (local storage, until you clear it): your last 8 searches, shown as suggestions in the search box.</li>
</ul>
<p>If you choose "Necessary only", or switch Preferences off later, we stop saving these and delete what was already saved.</p>

<h2>Third-party services</h2>
<ul>
    <li><strong>Razorpay</strong>: when you pay online, Razorpay's secure payment window opens and may set its own cookies to process your payment and prevent fraud. These are necessary for payment and are covered by <a href="https://razorpay.com/privacy/" target="_blank" rel="noopener">Razorpay's privacy policy</a>.</li>
    <li><strong>Fonts</strong>: our typefaces are stored on our own server, so no font service receives your visit.</li>
    <li>Links to WhatsApp, Instagram, Facebook, YouTube or Pinterest take you to those sites, which use their own cookies under their own policies. We don't load their trackers on our pages.</li>
</ul>

<h2>Store staff</h2>
<p>People who sign in to the store's admin panel also get an <strong>ag_admdev</strong> cookie (12 months) that recognises a known device, so we can email them when their account is used on a new one. Customers never receive it.</p>

<h2>How to manage your choices</h2>
<ul>
    <li>Use <a href="#" data-cookie-settings>Cookie settings</a> (also at the bottom of every page) to change your choice at any time.</li>
    <li>You can also delete or block cookies and site data in your browser's settings. Blocking necessary cookies will stop sign-in and checkout from working, and clearing site data will empty a guest bag and wishlist.</li>
</ul>

<h2>Changes to this policy</h2>
<p>If we ever add a new kind of cookie, we'll update this page and ask for your choice again before using it. The date at the top shows the latest version.</p>

<h2>Contact</h2>
<p>Questions about cookies or your data? Write to <a href="mailto:<?= e($biz['grievance_email'] ?: $biz['email']) ?>"><?= e($biz['grievance_email'] ?: $biz['email']) ?></a> or use our <a href="<?= url('legal/contact.php') ?>">Contact page</a>.</p>
<?php require __DIR__ . '/_footer.php'; ?>
