<?php
/** AngResham — Slide-out mobile navigation drawer. */
if (!defined('ROOT_PATH')) { require_once __DIR__ . '/../config/config.php'; }

$drawer_cats = [];
try {
    $drawer_cats = db()->query(
        "SELECT name, slug FROM categories WHERE status='active' AND parent_id IS NULL ORDER BY sort_order, id LIMIT 10"
    )->fetchAll();
} catch (Throwable $e) { /* categories not ready */ }
$logged = is_logged_in();
?>
<div class="drawer-overlay" data-drawer-close></div>
<aside class="drawer" id="navDrawer" aria-label="Menu" aria-hidden="true">
    <div class="drawer-head">
        <a href="<?= url('') ?>" style="color:#fff">
            <span class="mark" style="font-family:var(--font-display);font-size:24px;font-weight:600">Ang<span class="accent">Resham</span></span>
            <span class="tag">Weaving Elegance</span>
        </a>
        <button class="drawer-close" type="button" aria-label="Close menu" data-drawer-close>
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round"><path d="M6 6l12 12M18 6 6 18"/></svg>
        </button>
    </div>

    <div class="drawer-section">
        <a class="d-link" href="<?= url('') ?>">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linejoin="round"><path d="M4 11 12 4l8 7"/><path d="M6 10v9h12v-9"/></svg> Home
        </a>
        <a class="d-link" href="<?= url('products/') ?>">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7"><rect x="4" y="4" width="7" height="7" rx="1.5"/><rect x="13" y="4" width="7" height="7" rx="1.5"/><rect x="4" y="13" width="7" height="7" rx="1.5"/><rect x="13" y="13" width="7" height="7" rx="1.5"/></svg> All Sarees
        </a>
    </div>

    <?php if ($drawer_cats): ?>
    <div class="d-divider"></div>
    <div class="drawer-section">
        <h4>Shop by Category</h4>
        <?php foreach ($drawer_cats as $c): ?>
            <a class="d-link" href="<?= url('products/?category=' . e($c['slug'])) ?>">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.4" stroke-linejoin="round"><path d="M4 4c4 2 4 6 4 9s0 5-2 7c5 0 8-3 8-8 3 1 4 3 4 3s1-9-6-12c0 0-2 3-5 3 0-2-2-3-5-3 1 1 2 2 3 2"/></svg>
                <?= e($c['name']) ?>
            </a>
        <?php endforeach; ?>
    </div>
    <?php endif; ?>

    <div class="d-divider"></div>
    <div class="drawer-section">
        <h4>Account</h4>
        <a class="d-link" href="<?= url('wishlist/') ?>">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linejoin="round"><path d="M12 20.5s-7.5-4.6-9.3-9.1C1.5 8.2 3.4 4.5 7 4.5c2.1 0 3.6 1.1 5 3 1.4-1.9 2.9-3 5-3 3.6 0 5.5 3.7 4.3 6.9-1.8 4.5-9.3 9.1-9.3 9.1Z"/></svg> Wishlist
        </a>
        <a class="d-link" href="<?= url('cart/') ?>">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linejoin="round"><path d="M6 8h12l-1 12H7L6 8Z"/><path d="M9 8V6.5a3 3 0 0 1 6 0V8"/></svg> My Cart
        </a>
        <a class="d-link" href="<?= url('orders/my-orders.php') ?>">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linejoin="round"><path d="M5 4h14v16l-7-3-7 3z"/></svg> My Orders
        </a>
        <a class="d-link" href="<?= url('orders/track-order.php') ?>">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="M12 21s7-5 7-11a7 7 0 0 0-14 0c0 6 7 11 7 11Z"/><circle cx="12" cy="10" r="2.4"/></svg> Track Order
        </a>
        <a class="d-link" href="<?= url('profile/') ?>">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round"><circle cx="12" cy="8" r="3.4"/><path d="M5.5 19a6.5 6.5 0 0 1 13 0"/></svg> <?= $logged ? 'My Profile' : 'Login / Register' ?>
        </a>
    </div>
</aside>
