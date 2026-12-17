<?php
/** AngResham — Profile dashboard */
require_once __DIR__ . '/../config/config.php';
require_once ROOT_PATH . '/includes/auth.php';
require_login('profile/');

$user = current_user();
$initial = strtoupper(mb_substr($user['full_name'] ?: 'A', 0, 1));

$addr = db()->prepare("SELECT * FROM addresses WHERE user_id = ? AND status='active' ORDER BY is_default DESC, id DESC");
$addr->execute([$user['id']]);
$addresses = $addr->fetchAll();

$ordersCount = (int)db()->query("SELECT COUNT(*) FROM orders WHERE user_id = " . (int)$user['id'])->fetchColumn();

$cartCount = cart_count();
$wishCount = wishlist_count();
$addrCount = count($addresses);

$page_title = 'My Profile — AngResham';
$page_css   = [url('profile/profile.css')];
$active_nav    = 'account';
$header_variant = 'maroon';
require_once __DIR__ . '/../includes/header.php';
?>
<section class="section acct-page">
    <div class="container" style="max-width:640px;">
        <?php if (!empty($_SESSION['flash'])): ?>
            <p class="auth-ok"><?= e($_SESSION['flash']) ?></p>
            <?php unset($_SESSION['flash']); ?>
        <?php endif; ?>
        <?php if (!empty($_SESSION['flash_html'])): ?>
            <?= $_SESSION['flash_html'] /* built by dev_link_notice(), already escaped */ ?>
            <?php unset($_SESSION['flash_html']); ?>
        <?php endif; ?>
        <?php if (empty($user['email_verified_at']) && !empty($user['email'])): ?>
            <form class="verify-nudge" method="post" action="<?= url('profile/resend-verification.php') ?>">
                <?= csrf_field() ?>
                <span class="vn-ico" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="5" width="18" height="14" rx="2"/><path d="m3 7 9 6 9-6"/></svg></span>
                <span class="vn-txt"><b>Confirm your email</b> — it keeps your account secure and lets you reset your password if you ever forget it.</span>
                <button class="btn btn-outline btn-sm" type="submit">Send link</button>
            </form>
        <?php endif; ?>
        <div class="acct-hero">
            <?= lx_mandala("lx-acct-mandala") ?>
            <div class="acct-avatar"><?= e($initial) ?></div>
            <div class="acct-id">
                <h1><?= e($user['full_name'] ?: 'AngResham Customer') ?></h1>
                <?php if ($user['phone']): ?>
                    <p class="acct-contact">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="M6.6 10.8a15 15 0 0 0 6.6 6.6l2.2-2.2a1 1 0 0 1 1-.24 11 11 0 0 0 3.5.56 1 1 0 0 1 1 1V20a1 1 0 0 1-1 1A17 17 0 0 1 3 4a1 1 0 0 1 1-1h3.5a1 1 0 0 1 1 1 11 11 0 0 0 .56 3.5 1 1 0 0 1-.24 1Z"/></svg>
                        <span>+91 <?= e($user['phone']) ?></span>
                    </p>
                <?php endif; ?>
                <?php if ($user['email']): ?>
                    <p class="acct-contact">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="5" width="18" height="14" rx="2"/><path d="m3 7 9 6 9-6"/></svg>
                        <span><?= e($user['email']) ?></span>
                    </p>
                <?php endif; ?>
            </div>
        </div>

        <div class="panel acct-panel">
            <div class="panel-title">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round"><circle cx="12" cy="8" r="3.4"/><path d="M5.5 19a6.5 6.5 0 0 1 13 0"/></svg>
                My account
            </div>

            <a class="acct-row" href="<?= url('profile/address.php') ?>">
                <span class="ar-ico"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="M12 21s7-5 7-11a7 7 0 0 0-14 0c0 6 7 11 7 11Z"/><circle cx="12" cy="10" r="2.4"/></svg></span>
                <span class="ar-label">Saved addresses<small><?= $addrCount ?> saved</small></span>
                <svg class="ar-chev" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="m9 6 6 6-6 6"/></svg>
            </a>

            <a class="acct-row" href="<?= url('wishlist/') ?>">
                <span class="ar-ico"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linejoin="round"><path d="M12 20.5s-7.5-4.6-9.3-9.1C1.5 8.2 3.4 4.5 7 4.5c2.1 0 3.6 1.1 5 3 1.4-1.9 2.9-3 5-3 3.6 0 5.5 3.7 4.3 6.9-1.8 4.5-9.3 9.1-9.3 9.1Z"/></svg></span>
                <span class="ar-label">Wishlist<small><?= $wishCount ?> saved</small></span>
                <svg class="ar-chev" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="m9 6 6 6-6 6"/></svg>
            </a>

            <a class="acct-row" href="<?= url('cart/') ?>">
                <span class="ar-ico"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="M6 8h12l-1 12H7L6 8Z"/><path d="M9 8V6.5a3 3 0 0 1 6 0V8"/></svg></span>
                <span class="ar-label">My cart</span>
                <?php if ($cartCount > 0): ?><span class="ar-badge"><?= $cartCount ?></span><?php endif; ?>
                <svg class="ar-chev" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="m9 6 6 6-6 6"/></svg>
            </a>

            <a class="acct-row" href="<?= url('orders/my-orders.php') ?>">
                <span class="ar-ico"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linejoin="round"><path d="M5 4h14v16l-7-3-7 3z"/></svg></span>
                <span class="ar-label">My orders<small><?= $ordersCount ?> order<?= $ordersCount === 1 ? '' : 's' ?></small></span>
                <svg class="ar-chev" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="m9 6 6 6-6 6"/></svg>
            </a>
        </div>

        <div class="panel acct-panel">
            <div class="panel-title">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.7 1.7 0 0 0 .34 1.9l.05.05a2 2 0 1 1-2.83 2.83l-.05-.05a1.7 1.7 0 0 0-2.9 1.2V21a2 2 0 1 1-4 0v-.09A1.7 1.7 0 0 0 6 19.4l-.05.05a2 2 0 1 1-2.83-2.83l.05-.05A1.7 1.7 0 0 0 4.6 15H4.5a2 2 0 1 1 0-4h.09A1.7 1.7 0 0 0 6 8.6l-.05-.05a2 2 0 1 1 2.83-2.83L8.8 5.77A1.7 1.7 0 0 0 11 4.6V4.5a2 2 0 1 1 4 0v.09a1.7 1.7 0 0 0 2.9 1.2l.05-.05a2 2 0 1 1 2.83 2.83l-.05.05A1.7 1.7 0 0 0 22 11h.09"/></svg>
                Settings
            </div>

            <a class="acct-row" href="<?= url('profile/edit.php') ?>">
                <span class="ar-ico"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="3"/><path d="M12 3v2M12 19v2M4.2 4.2l1.4 1.4M18.4 18.4l1.4 1.4M3 12h2M19 12h2M4.2 19.8l1.4-1.4M18.4 5.6l1.4-1.4"/></svg></span>
                <span class="ar-label">Account settings<small>Edit your name &amp; email</small></span>
                <svg class="ar-chev" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="m9 6 6 6-6 6"/></svg>
            </a>

            <a class="acct-row danger" href="<?= url(logout_path('profile/logout.php')) ?>">
                <span class="ar-ico"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><path d="m16 17 5-5-5-5"/><path d="M21 12H9"/></svg></span>
                <span class="ar-label">Logout</span>
                <svg class="ar-chev" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="m9 6 6 6-6 6"/></svg>
            </a>
        </div>
    </div>
</section>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
