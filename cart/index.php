<?php
/** AngResham — Cart Page */
require_once __DIR__ . '/../config/config.php';

$page_title = 'My Cart — AngResham';
$page_css   = [url('cart/cart.css')];
$page_js    = [url('cart/cart.js')];
$active_nav = 'cart';
$header_variant = 'back';
require_once __DIR__ . '/../includes/header.php';
?>

<?php
$ph_title   = 'My';
$ph_accent  = 'Cart';
$ph_eyebrow = 'Your selection';
$ph_sub     = 'Review your items and proceed to checkout';
$ph_badge   = '<span class="tag-count cart-count-text">0</span>';
$ph_icon    = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M6 8h12l-1 12H7L6 8Z"/><path d="M9 8V6.5a3 3 0 0 1 6 0V8"/></svg>';
$ph_crumbs  = ['Cart' => null];
$ph_petals  = false;
include __DIR__ . '/../includes/page-hero.php';
?>
<section class="section cart-page" style="padding-top:22px;">
    <div class="container">

        <!-- Empty state -->
        <div class="empty-ornate hide" id="cartEmpty">
            <div class="art" aria-hidden="true">
                <svg viewBox="0 0 96 96" fill="none">
                    <path d="M24 34h48l6 44a4 4 0 0 1-4 4.5H22A4 4 0 0 1 18 78l6-44Z" fill="var(--soft-pink)" stroke="currentColor" stroke-width="2.4" stroke-linejoin="round"/>
                    <path d="M36 34V26a12 12 0 0 1 24 0v8" stroke="currentColor" stroke-width="2.4" stroke-linecap="round"/>
                    <path d="M62 20l1.8 3.8L68 25.6l-4.2 1.8L62 31l-1.8-3.6L56 25.6l4.2-1.8L62 20Z" fill="var(--gold-soft)"/>
                    <circle cx="30" cy="22" r="2.4" fill="var(--gold-soft)"/>
                    <circle cx="76" cy="48" r="2.2" fill="var(--gold-soft)"/>
                </svg>
            </div>
            <h3>Your cart is empty</h3>
            <p>Add a few sarees you love and they'll appear here.</p>
            <a href="<?= url('products/') ?>" class="btn btn-primary">Shop sarees</a>
        </div>

        <div class="empty-ornate" id="cartLoading"><p>Loading your cart…</p></div>

        <!-- Cart layout -->
        <div class="cart-layout hide" id="cartLayout">
            <div class="cart-items" id="cartItems"></div>

            <aside class="cart-summary panel" id="cartSummary">
                <p class="note-pill free-ship-hint hide" id="freeShipHint"></p>
                <h3 class="panel-title summary-title">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="M20.6 12.6 12 21l-8-8V4h9l7.6 7.6a1.4 1.4 0 0 1 0 2Z"/><circle cx="8" cy="8" r="1.3" fill="currentColor"/></svg>
                    Price summary
                </h3>
                <div class="sum-row"><span>Subtotal</span><span id="sumSubtotal">—</span></div>
                <div class="sum-row"><span>Discount</span><span class="green" id="sumDiscount">—</span></div>
                <div class="sum-row"><span>Shipping charge</span><span id="sumShipping">—</span></div>
                <div class="sum-divider"></div>
                <div class="sum-total"><span class="lbl">Total amount</span><span class="val" id="sumTotal">—</span></div>

                <div class="savings-pill hide" id="savingsPill">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="M12 3l7 3v5c0 4.5-3 8.3-7 9.5C8 21.3 5 17.5 5 13V6l7-3Z"/><path d="m9 12 2 2 4-4"/></svg>
                    <span id="savingsText"></span>
                </div>

                <a href="<?= url('checkout/') ?>" class="btn btn-primary btn-block mt-2" id="checkoutBtn">Proceed to checkout →</a>
                <a href="<?= url('products/') ?>" class="btn btn-outline btn-block mt-1">← Continue shopping</a>

                <div class="cart-trust">
                    <span><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7"><rect x="5" y="11" width="14" height="10" rx="2"/><path d="M8 11V8a4 4 0 0 1 8 0v3"/></svg> Secure payment</span>
                    <span><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="M3 12a9 9 0 1 0 3-6.7"/><path d="M3 4v5h5"/></svg> Easy returns</span>
                    <span><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="M12 3l7 3v5c0 4.5-3 8.3-7 9.5C8 21.3 5 17.5 5 13V6l7-3Z"/></svg> 100% authentic</span>
                </div>
            </aside>

            <!-- Phones: total + checkout always within thumb reach (hidden on desktop, where the summary is sticky) -->
            <div class="sticky-bar cart-bar" id="cartBar">
                <div class="sb-price">
                    <span class="amt" id="sumTotalBar">—</span>
                    <a class="lbl" href="#cartSummary" style="color:var(--maroon)">View price details ⌄</a>
                </div>
                <a href="<?= url('checkout/') ?>" class="btn btn-primary">Checkout <span aria-hidden="true">→</span></a>
            </div>
        </div>
    </div>
</section>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
