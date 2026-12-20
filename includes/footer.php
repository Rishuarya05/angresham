<?php
/**
 * AngResham — Closing layout: newsletter, footer, bottom nav, WhatsApp, back-to-top, scripts.
 * A page may define before including: $page_js (array of URLs), $wa_message.
 */
if (!defined('ROOT_PATH')) { require_once __DIR__ . '/../config/config.php'; }
$page_js    = $page_js ?? [];
$active_nav = $active_nav ?? ($_SESSION['__active_nav'] ?? '');

// The newsletter band ("The AngResham Circle") is shown on the homepage only;
// a page can still opt in with $show_newsletter = true before including the footer.
$show_newsletter = $show_newsletter ?? in_array('page-home', preg_split('/\s+/', (string)($body_class ?? '')), true);
$nl_flash = $show_newsletter ? ($_SESSION['newsletter_flash'] ?? null) : null;
if ($show_newsletter) { unset($_SESSION['newsletter_flash']); }

$socials = [];
foreach ([
    'instagram_url' => ['Instagram', '<rect x="3" y="3" width="18" height="18" rx="5"/><circle cx="12" cy="12" r="4"/><circle cx="17.5" cy="6.5" r="1" fill="currentColor"/>'],
    'facebook_url'  => ['Facebook', '<path d="M14 8h3V4h-3a4 4 0 0 0-4 4v3H7v4h3v6h4v-6h3l1-4h-4V8.5a.5.5 0 0 1 .5-.5Z"/>'],
    'youtube_url'   => ['YouTube', '<rect x="2" y="5" width="20" height="14" rx="4"/><path d="m10 9 5 3-5 3z" fill="currentColor"/>'],
    'pinterest_url' => ['Pinterest', '<circle cx="12" cy="12" r="9"/><path d="M11 8.5c3-1 5 .8 4.5 3.2-.4 2-2.3 3.1-3.8 2.3M11.5 10 9 20"/>'],
] as $key => [$label, $path]) {
    $href = trim((string)get_setting($key, ''));
    if ($href !== '' && preg_match('#^https://#i', $href)) { $socials[] = [$label, $href, $path]; }
}
$supportEmail = get_setting('support_email', '');
$onlinePay    = razorpay_ready();
?>
</main><!-- /.site-main -->

<?php if ($show_newsletter): ?>
<!-- Newsletter: "Join the AngResham Circle" (homepage only) -->
<section class="circle" id="circle">
    <?= lx_mandala('circle-mandala') ?>
    <div class="container circle-inner">
        <div class="circle-copy">
            <span class="lx-eyebrow">The AngResham Circle</span>
            <h2 class="circle-title" data-split-reveal>First look at every <em>new weave</em></h2>
            <p>Private previews of festive and bridal edits, styling notes and early access — a few thoughtful letters, never a flood.</p>
        </div>
        <form class="circle-form" method="post" action="<?= url('newsletter/subscribe.php') ?>" data-newsletter novalidate>
            <?= csrf_field() ?>
            <input type="hidden" name="source" value="footer">
            <label class="sr-only" for="circleEmail">Email address</label>
            <input class="circle-hp" type="text" name="website" tabindex="-1" autocomplete="off" aria-hidden="true">
            <div class="circle-field">
                <input id="circleEmail" type="email" name="email" placeholder="Your email address" autocomplete="email" required>
                <button class="btn btn-gold" type="submit">Join</button>
            </div>
            <p class="circle-msg<?= $nl_flash ? ' ' . e($nl_flash[0]) : '' ?>" role="status" aria-live="polite"><?= $nl_flash ? e($nl_flash[1]) : 'Unsubscribe in one click, anytime.' ?></p>
        </form>
    </div>
</section>
<?php endif; ?>

<div class="lx-border" aria-hidden="true"></div>
<footer class="site-footer">
    <div class="lx-footer-watermark" aria-hidden="true">AngResham</div>
    <div class="container">
        <div class="footer-top">
            <a class="brand" href="<?= admin_setup_open() && APP_ENV !== 'production' ? url('admin/setup.php') : url('') ?>"><span class="mark">Ang<span class="accent">Resham</span></span></a>
            <?php if ($socials || whatsapp_configured()): ?>
                <div class="ft-social">
                    <?php if (whatsapp_configured()): // the help number from Admin → Settings → Website ?>
                        <a class="ft-social-wa" href="<?= e(whatsapp_link('Hello AngResham, I need help.')) ?>" target="_blank" rel="noopener" aria-label="Chat with AngResham on WhatsApp" title="Chat on WhatsApp"><?= wa_icon_svg('') ?></a>
                    <?php endif; ?>
                    <?php foreach ($socials as [$label, $href, $path]): ?>
                        <a href="<?= e($href) ?>" target="_blank" rel="noopener me" aria-label="AngResham on <?= e($label) ?>">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><?= $path ?></svg>
                        </a>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
        <div class="footer-grid">
            <div class="footer-intro">
                <p style="margin-top:8px;max-width:34ch;">Handpicked premium sarees woven for every celebration — grace in every drape.</p>
                <?= wa_help_link('Hello AngResham, I need help with saree shopping.', 'Chat on WhatsApp', 'ft-wa', 'Contact us', wa_icon_svg('')) ?>
                <?php if ($supportEmail): ?><a href="mailto:<?= e($supportEmail) ?>"><?= e($supportEmail) ?></a><?php endif; ?>
            </div>
            <div class="footer-col">
                <button type="button" class="footer-col-head" aria-expanded="false">
                    Shop
                    <svg class="facc-chevron" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m6 9 6 6 6-6"/></svg>
                </button>
                <div class="footer-col-body">
                    <a href="<?= url('products/') ?>">All Sarees</a>
                    <a href="<?= url('products/?sort=latest') ?>">New Arrivals</a>
                    <?php foreach (shop_links([['Silk Sarees', 'silk-sarees', 'silk'], ['Banarasi', 'banarasi-sarees', 'banarasi'], ['Wedding', 'wedding-sarees', 'wedding']], 3) as $ft_l => $ft_p): ?><a href="<?= url($ft_p) ?>"><?= e($ft_l) ?></a>
                    <?php endforeach; ?>
                </div>
            </div>
            <div class="footer-col">
                <button type="button" class="footer-col-head" aria-expanded="false">
                    Help
                    <svg class="facc-chevron" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m6 9 6 6 6-6"/></svg>
                </button>
                <div class="footer-col-body">
                    <a href="<?= url('orders/track-order.php') ?>">Track Order</a>
                    <a href="<?= url('legal/faq.php') ?>">FAQs</a>
                    <a href="<?= url('legal/shipping-policy.php') ?>">Shipping Policy</a>
                    <a href="<?= url('legal/return-refund-policy.php') ?>">Cancellation &amp; Returns</a>
                    <a href="<?= url('legal/contact.php') ?>">Contact Us</a>
                    <?php if (whatsapp_configured()): // number comes from Admin → Settings → Website ?>
                        <a class="ft-wa" href="<?= e(whatsapp_link('Hello AngResham, I need help.')) ?>" target="_blank" rel="noopener">
                            <?= wa_icon_svg('') ?> WhatsApp Help
                        </a>
                    <?php endif; ?>
                </div>
            </div>
            <div class="footer-col">
                <button type="button" class="footer-col-head" aria-expanded="false">
                    Company
                    <svg class="facc-chevron" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m6 9 6 6 6-6"/></svg>
                </button>
                <div class="footer-col-body">
                    <a href="<?= url('legal/about.php') ?>">Our Story</a>
                    <a href="<?= url('legal/privacy-policy.php') ?>">Privacy Policy</a>
                    <a href="<?= url('legal/terms-conditions.php') ?>">Terms &amp; Conditions</a>
                    <a href="<?= url('legal/cookie-policy.php') ?>">Cookie Policy</a>
                    <button type="button" class="ft-cookie-btn" data-cookie-settings>Cookie settings</button>
                </div>
            </div>
        </div>
        <div class="ft-pay" aria-label="Payment options">
            <span class="ft-pay-label">We accept</span>
            <span class="pay-chip">UPI</span><span class="pay-chip">Visa</span><span class="pay-chip">Mastercard</span><span class="pay-chip">RuPay</span><span class="pay-chip">Net Banking</span><span class="pay-chip">Wallets</span><span class="pay-chip">EMI</span>
        </div>
        <div class="footer-bottom">
            © <?= date('Y') ?> AngResham. All rights reserved.<?= $onlinePay ? ' · Secure payments by Razorpay' : '' ?>
        </div>
    </div>
</footer>

<?php include __DIR__ . '/whatsapp-button.php'; ?>
<?php include __DIR__ . '/install-button.php'; ?>
<?php include __DIR__ . '/cookie-consent.php'; ?>

<!-- Bottom mobile navigation -->
<nav class="bottom-nav" aria-label="Primary">
    <a href="<?= url('') ?>" class="<?= $active_nav === 'home' ? 'active' : '' ?>">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linejoin="round"><path d="M4 11 12 4l8 7"/><path d="M6 10v9h12v-9"/></svg>
        Home
    </a>
    <a href="<?= url('products/') ?>" class="<?= $active_nav === 'shop' ? 'active' : '' ?>">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7"><rect x="4" y="4" width="7" height="7" rx="1.5"/><rect x="13" y="4" width="7" height="7" rx="1.5"/><rect x="4" y="13" width="7" height="7" rx="1.5"/><rect x="13" y="13" width="7" height="7" rx="1.5"/></svg>
        Categories
    </a>
    <a href="<?= url('wishlist/') ?>" class="<?= $active_nav === 'wishlist' ? 'active' : '' ?>">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linejoin="round"><path d="M12 20.5s-7.5-4.6-9.3-9.1C1.5 8.2 3.4 4.5 7 4.5c2.1 0 3.6 1.1 5 3 1.4-1.9 2.9-3 5-3 3.6 0 5.5 3.7 4.3 6.9-1.8 4.5-9.3 9.1-9.3 9.1Z"/></svg>
        <span class="nav-badge wishlist-count">0</span>
        Wishlist
    </a>
    <a href="<?= url('cart/') ?>" class="<?= $active_nav === 'cart' ? 'active' : '' ?>">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linejoin="round"><path d="M6 8h12l-1 12H7L6 8Z"/><path d="M9 8V6.5a3 3 0 0 1 6 0V8"/></svg>
        <span class="nav-badge cart-count">0</span>
        Cart
    </a>
    <a href="<?= url('profile/') ?>" class="<?= $active_nav === 'account' ? 'active' : '' ?>">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round"><circle cx="12" cy="8" r="3.4"/><path d="M5.5 19a6.5 6.5 0 0 1 13 0"/></svg>
        Profile
    </a>
</nav>

<script src="<?= asset('js/cookie-consent.js') ?>"></script>
<script src="<?= asset('js/main.js') ?>"></script>
<script src="<?= asset('js/lux.js') ?>"></script>
<script src="<?= asset('js/commerce.js') ?>"></script>
<script src="<?= asset('js/couture.js') ?>"></script>
<script src="<?= asset('js/install.js') ?>"></script>
<script<?= csp_nonce_attr() ?>>/* store automation heartbeat — see cron/tick.php */(function(){try{var k="ag_tick",n=Date.now();if(n-(+localStorage.getItem(k)||0)>6e5&&navigator.sendBeacon){localStorage.setItem(k,n);navigator.sendBeacon((window.AG_BASE||"")+"/cron/tick.php");}}catch(e){}})();</script>
<?php foreach ($page_js as $js): ?>
    <script src="<?= e(with_version($js)) ?>"></script>
<?php endforeach; ?>
</body>
</html>
