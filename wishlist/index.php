<?php
/** AngResham — Wishlist Page (DB for logged-in, localStorage for guests) */
require_once __DIR__ . '/../config/config.php';

$user = current_user();
$items = [];
if ($user) {
    $items = fetch_products(
        "INNER JOIN wishlist w ON w.product_id = p.id
         WHERE w.user_id = ? AND p.status IN ('active','out_of_stock')
         ORDER BY w.created_at DESC",
        [$user['id']]
    );
}
$card_context = 'wishlist';

$page_title = 'My Wishlist — AngResham';
$page_css   = [url('wishlist/wishlist.css')];
$page_js    = [url('wishlist/wishlist.js')];
$active_nav = 'wishlist';
$header_variant = 'back';
require_once __DIR__ . '/../includes/header.php';
?>

<?php
$ph_title   = 'My';
$ph_accent  = 'Wishlist';
$ph_eyebrow = 'Saved with love';
$ph_sub     = 'Sarees you love and saved';
$ph_badge   = '<span class="tag-count wishlist-count-text">0</span>';
$ph_icon    = '<svg viewBox="0 0 24 24" fill="currentColor"><path d="M12 20.5s-7.5-4.6-9.3-9.1C1.5 8.2 3.4 4.5 7 4.5c2.1 0 3.6 1.1 5 3 1.4-1.9 2.9-3 5-3 3.6 0 5.5 3.7 4.3 6.9-1.8 4.5-9.3 9.1-9.3 9.1Z"/></svg>';
$ph_crumbs  = ['Wishlist' => null];
include __DIR__ . '/../includes/page-hero.php';
?>
<section class="section wishlist-page" style="padding-top:22px;">
    <div class="container">

        <!-- Select toggle -->
        <div class="page-head-row" style="justify-content:flex-end;">
            <button type="button" class="btn btn-outline btn-sm wl-select" id="wlSelectToggle" aria-pressed="false">
                <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="m9 11 3 3 8-8"/><path d="M20 12v6a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2h9"/></svg>
                Select
            </button>
        </div>

        <!-- Empty state -->
        <div class="empty-ornate wishlist-empty <?= ($user && $items) ? 'hide' : ($user ? '' : 'hide') ?>" id="wishlistEmpty">
            <div class="art" aria-hidden="true">
                <svg viewBox="0 0 96 96" fill="none">
                    <path d="M14 44h68v34a4 4 0 0 1-4 4H18a4 4 0 0 1-4-4V44Z" fill="var(--soft-pink)" stroke="currentColor" stroke-width="2.4"/>
                    <path d="M10 34h76v12H10z" fill="var(--cream-2)" stroke="currentColor" stroke-width="2.4"/>
                    <path d="M48 34v48" stroke="currentColor" stroke-width="2.4"/>
                    <path d="M48 30c2.6-6.4 12.4-6 12.4 1.4 0 4.4-6.4 8.2-12.4 12-6-3.8-12.4-7.6-12.4-12C35.6 24 45.4 23.6 48 30Z" fill="currentColor" stroke="currentColor" stroke-width="2" stroke-linejoin="round"/>
                    <path d="M22 22l2.2 4.6L29 29l-4.6 2.4L22 36l-2.4-4.6L15 29l4.6-2.4L22 22Z" fill="var(--gold-soft)"/>
                    <circle cx="76" cy="24" r="2.6" fill="var(--gold-soft)"/>
                    <circle cx="82" cy="60" r="2.2" fill="var(--gold-soft)"/>
                </svg>
            </div>
            <h3>Your wishlist is empty</h3>
            <p>Looks like you haven't added any sarees yet.</p>
            <a href="<?= url('products/') ?>" class="btn btn-primary">Explore sarees</a>
        </div>

        <!-- Grid -->
        <div id="wishlistGrid" data-auth="<?= $user ? '1' : '0' ?>">
            <?php if ($user && $items): ?>
                <div class="product-grid">
                    <?php foreach ($items as $p) { include __DIR__ . '/../includes/product-card.php'; } ?>
                </div>
            <?php endif; ?>
        </div>

        <!-- Loading hint for guests -->
        <div class="empty-ornate hide" id="wishlistLoading"><p>Loading your wishlist…</p></div>
    </div>
</section>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
