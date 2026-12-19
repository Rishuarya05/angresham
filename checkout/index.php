<?php
/** AngResham — Checkout Page */
require_once __DIR__ . '/../config/config.php';

$razorpay = require ROOT_PATH . '/config/razorpay-config.php';
$user = current_user();

// Prefill from logged-in user / most recent address
$prefill = ['full_name' => '', 'phone' => '', 'email' => '', 'address' => '', 'city' => '', 'state' => '', 'pincode' => ''];
if ($user) {
    $prefill['full_name'] = $user['full_name'];
    $prefill['phone']     = $user['phone'];
    $prefill['email']     = $user['email'];
    $addr = db()->prepare("SELECT * FROM addresses WHERE user_id = ? ORDER BY is_default DESC, id DESC LIMIT 1");
    $addr->execute([$user['id']]);
    if ($a = $addr->fetch()) {
        $prefill['address'] = trim($a['address_line1'] . ' ' . $a['address_line2']);
        $prefill['city'] = $a['city']; $prefill['state'] = $a['state']; $prefill['pincode'] = $a['pincode'];
        $prefill['full_name'] = $a['full_name']; $prefill['phone'] = $a['phone'];
    }
}

$states = ['Andhra Pradesh','Arunachal Pradesh','Assam','Bihar','Chhattisgarh','Delhi','Goa','Gujarat','Haryana','Himachal Pradesh','Jharkhand','Karnataka','Kerala','Madhya Pradesh','Maharashtra','Manipur','Meghalaya','Mizoram','Nagaland','Odisha','Punjab','Rajasthan','Sikkim','Tamil Nadu','Telangana','Tripura','Uttar Pradesh','Uttarakhand','West Bengal','Andaman & Nicobar','Chandigarh','Dadra & Nagar Haveli','Jammu & Kashmir','Ladakh','Lakshadweep','Puducherry'];
$freeAbove = (int)get_setting('free_shipping_above', 1499);

$page_title = 'Checkout — AngResham';
$page_css   = [url('checkout/checkout.css')];
$rzpReady   = online_payment_enabled();   // keys set + switched on in Settings
$codOn      = cod_enabled();
$appliedCoupon = $_SESSION['coupon_code'] ?? '';
$page_js    = $rzpReady
    ? ['https://checkout.razorpay.com/v1/checkout.js', url('checkout/checkout.js')]
    : [url('checkout/checkout.js')];
$active_nav = 'cart';
$header_variant = 'back';
$header_note    = 'Secure Checkout';
require_once __DIR__ . '/../includes/header.php';
?>
<script<?= csp_nonce_attr() ?>>window.AG_RZP_KEY = "<?= e($razorpay['key_id']) ?>";</script>
<?php
$ph_title   = 'Secure';
$ph_accent  = 'Checkout';
$ph_eyebrow = 'Almost yours';
$ph_icon    = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7"><rect x="5" y="11" width="14" height="10" rx="2"/><path d="M8 11V8a4 4 0 0 1 8 0v3"/></svg>';
$ph_crumbs  = ['Cart' => url('cart/'), 'Checkout' => null];
$ph_compact = true;
$ph_petals  = false;
include __DIR__ . '/../includes/page-hero.php';
?>

<section class="section" style="padding-top:18px;">
    <div class="container">

        <!-- Stepper -->
        <ol class="co-stepper" aria-label="Checkout steps" id="coStepper">
            <li class="active"><span class="dot">1</span><span class="lbl">Address</span></li>
            <li><span class="dot">2</span><span class="lbl">Payment</span></li>
            <li><span class="dot">3</span><span class="lbl">Review</span></li>
            <li><span class="dot">4</span><span class="lbl">Place Order</span></li>
        </ol>

        <div class="empty-state hide" id="coEmpty">
            <div class="emoji"><svg viewBox="0 0 24 24" width="46" height="46" fill="none" stroke="var(--maroon)" stroke-width="1.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 8h12l-1 12H7L6 8Z"/><path d="M9 8V6.5a3 3 0 0 1 6 0V8"/></svg></div><h3>Your cart is empty</h3>
            <p>Add sarees to your cart before checking out.</p>
            <a href="<?= url('products/') ?>" class="btn btn-primary">Shop Sarees</a>
        </div>

        <div class="checkout-layout has-sticky-bar" id="coLayout">
            <!-- LEFT: details + payment -->
            <div class="co-main">
                <form id="checkoutForm" novalidate>
                    <?= csrf_field() ?>
                    <div class="panel">
                        <div class="panel-title"><span class="step-num">1</span> Customer Details</div>
                        <div class="field">
                            <div class="input-wrap has-icon">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round"><circle cx="12" cy="8" r="3.4"/><path d="M5.5 19a6.5 6.5 0 0 1 13 0"/></svg>
                                <input class="form-input" type="text" name="full_name" placeholder="Full Name" value="<?= e($prefill['full_name']) ?>" required>
                            </div>
                        </div>
                        <div class="field">
                            <div class="input-wrap has-icon">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="M4 5c0 8 7 15 15 15l2-3-5-2-2 2c-3-1.5-5.5-4-7-7l2-2-2-5z"/></svg>
                                <input class="form-input" type="tel" name="phone" inputmode="numeric" maxlength="10" placeholder="Phone Number *" value="<?= e($prefill['phone']) ?>" required>
                            </div>
                        </div>
                        <div class="field">
                            <div class="input-wrap has-icon">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linejoin="round"><rect x="3" y="5" width="18" height="14" rx="2"/><path d="m3 7 9 6 9-6"/></svg>
                                <input class="form-input" type="email" name="email" placeholder="Email Address" value="<?= e($prefill['email']) ?>">
                            </div>
                        </div>
                        <div class="field">
                            <div class="input-wrap has-icon">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linejoin="round" style="top:14px"><path d="M12 21s7-5 7-11a7 7 0 0 0-14 0c0 6 7 11 7 11Z"/><circle cx="12" cy="10" r="2.4"/></svg>
                                <textarea class="form-textarea" name="address" rows="2" placeholder="Full Address *" style="padding-left:42px" required><?= e($prefill['address']) ?></textarea>
                            </div>
                        </div>
                        <div class="field">
                            <div class="input-wrap has-icon">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linejoin="round"><path d="M4 21V8l8-5 8 5v13M9 21v-6h6v6"/></svg>
                                <input class="form-input" type="text" name="city" placeholder="City *" value="<?= e($prefill['city']) ?>" required>
                            </div>
                        </div>
                        <div class="field-grid-2">
                            <div class="field" style="margin-bottom:0">
                                <select class="form-select" name="state" required>
                                    <option value="">State *</option>
                                    <?php foreach ($states as $s): ?>
                                        <option value="<?= e($s) ?>" <?= $prefill['state'] === $s ? 'selected' : '' ?>><?= e($s) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="field" style="margin-bottom:0">
                                <input class="form-input" type="text" name="pincode" inputmode="numeric" maxlength="6" placeholder="Pincode *" value="<?= e($prefill['pincode']) ?>" required>
                            </div>
                        </div>
                        <p class="form-hint"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linejoin="round"><path d="M12 2 4 5v6c0 5 3.5 8 8 11 4.5-3 8-6 8-11V5z"/></svg> Your data is safe and secure with us</p>
                    </div>

                    <div class="panel">
                        <div class="panel-title"><span class="step-num">2</span> Payment Method</div>
                        <?php if ($rzpReady): ?>
                        <label class="radio-card selected">
                            <input type="radio" name="payment_method" value="razorpay" checked>
                            <span>
                                <span class="rc-title">Razorpay Online Payment <span class="pill ok">Recommended</span></span>
                                <span class="rc-sub">UPI, debit / credit cards, net banking, wallets, EMI and Pay Later</span>
                                <span class="pay-logos">UPI · VISA · Mastercard · RuPay · Net Banking · Wallets · EMI</span>
                            </span>
                        </label>
                        <?php endif; ?>
                        <?php if ($codOn): ?>
                        <label class="radio-card<?= $rzpReady ? '' : ' selected' ?>"<?= $rzpReady ? ' style="margin-top:10px"' : '' ?>>
                            <input type="radio" name="payment_method" value="cod"<?= $rzpReady ? '' : ' checked' ?>>
                            <span>
                                <span class="rc-title">Cash on Delivery (COD)</span>
                                <span class="rc-sub">Pay in cash when your order is delivered</span>
                            </span>
                        </label>
                        <?php endif; ?>
                        <?php if (!$rzpReady && !$codOn): ?>
                        <p class="note-pill" style="background:#FDE9EC;color:#A02A3C"><span><b>Ordering is paused for a moment.</b> We're updating our payment options — please check back shortly or <a href="<?= url('legal/contact.php') ?>">contact us</a>.</span></p>
                        <?php endif; ?>
                        <div class="co-trust3">
                            <div><span class="ic"><svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linejoin="round" aria-hidden="true"><path d="M12 2 4 5v6c0 5 3.5 8 8 11 4.5-3 8-6 8-11V5z"/></svg></span>100% Secure Payments</div>
                            <div><span class="ic"><svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 12a9 9 0 1 0 3-6.7L3 8"/><path d="M3 3v5h5"/></svg></span>Easy <?= (int)return_window_days() ?>-day Returns</div>
                            <div><span class="ic"><svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 6 9 17l-5-5"/></svg></span>Quality Checked</div>
                        </div>
                    </div>

                    <p class="co-error hide" id="coError"></p>
                </form>
            </div>

            <!-- RIGHT: summary -->
            <aside class="co-side" id="coSummary">
                <div class="panel">
                    <div class="panel-title">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linejoin="round"><path d="M6 8h12l-1 12H7L6 8Z"/><path d="M9 8V6.5a3 3 0 0 1 6 0V8"/></svg>
                        Order Summary <span class="tag-count" id="coCount">0 Items</span>
                    </div>
                    <div class="co-items" id="coItems"><p class="co-loading">Loading…</p></div>
                    <div class="sum-divider"></div>
                    <div class="sum-row muted"><span>Subtotal</span><span id="sumSubtotal">—</span></div>
                    <div class="sum-row muted"><span>Shipping Charge</span><span id="sumShipping">—</span></div>
                    <div class="sum-row"><span>Discount</span><span class="green" id="sumDiscount">—</span></div>
                    <div class="sum-row hide" id="sumCouponRow"><span>Promo <b id="sumCouponCode"></b></span><span class="green" id="sumCoupon">—</span></div>
                    <div class="sum-divider"></div>
                    <div class="sum-total"><span class="lbl">Total Amount</span><span class="val" id="sumTotal">—</span></div>
                    <p class="co-tax">Inclusive of all taxes</p>
                    <p class="note-pill"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linejoin="round"><path d="M1 6h13v10H1zM14 9h4l3 3v4h-7"/><circle cx="5.5" cy="18" r="1.6"/><circle cx="17.5" cy="18" r="1.6"/></svg> Free shipping on orders above <?= money($freeAbove) ?></p>
                </div>

                <div class="panel">
                    <div class="panel-title"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linejoin="round"><path d="M20 12 12 4H4v8l8 8z"/><circle cx="8" cy="8" r="1.4"/></svg> Have a Promo Code?</div>
                    <div class="promo-row<?= $appliedCoupon !== '' ? ' hide' : '' ?>" id="promoForm">
                        <input class="form-input" type="text" id="promoInput" placeholder="Enter promo code" autocomplete="off" style="text-transform:uppercase">
                        <button class="btn btn-primary" type="button" id="promoApply">Apply</button>
                    </div>
                    <div class="promo-applied<?= $appliedCoupon === '' ? ' hide' : '' ?>" id="promoApplied">
                        <span class="pa-code">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M20 6 9 17l-5-5"/></svg>
                            <b id="promoAppliedCode"><?= e($appliedCoupon) ?></b> applied
                        </span>
                        <button type="button" class="link-btn" id="promoRemove">Remove</button>
                    </div>
                    <p class="promo-msg hide" id="promoMsg"></p>
                </div>

                <div class="panel">
                    <div class="panel-title">Why shop with AngResham?</div>
                    <ul class="why-list">
                        <?php if ($codOn): ?><li><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6"><rect x="2" y="6" width="15" height="12" rx="2"/><path d="M17 10h3l2 3v3h-5"/></svg> Cash on Delivery Available</li><?php endif; ?>
                        <li><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linejoin="round"><path d="M1 6h13v10H1zM14 9h4l3 3v4h-7"/><circle cx="5.5" cy="18" r="1.6"/><circle cx="17.5" cy="18" r="1.6"/></svg> Tracked Delivery Across India</li>
                        <li><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><path d="M3 8 12 3l9 5-9 5z"/><path d="M3 8v8l9 5 9-5V8M12 13v8"/></svg> Handpicked &amp; Packed With Care</li>
                    </ul>
                </div>

                <div class="panel co-trustfoot">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linejoin="round"><path d="M12 20.5s-7.5-4.6-9.3-9.1C1.5 8.2 3.4 4.5 7 4.5c2.1 0 3.6 1.1 5 3 1.4-1.9 2.9-3 5-3 3.6 0 5.5 3.7 4.3 6.9-1.8 4.5-9.3 9.1-9.3 9.1Z"/></svg>
                    <div><b>Questions before you order?</b><span>We're happy to help you choose — <?= wa_help_link('Hello AngResham, I have a question before placing my order.', 'chat on WhatsApp', '', 'contact us', '', 'color:var(--maroon);font-weight:600;text-decoration:underline') ?></span></div>
                </div>
            </aside>
        </div>
    </div>
</section>

<!-- Sticky Place Order bar -->
<div class="sticky-bar" id="coBar">
    <div class="sb-price">
        <span class="amt" id="sumTotalBar">—</span>
        <a class="lbl" href="#coSummary" style="color:var(--maroon)">View price details ⌄</a>
    </div>
    <button type="submit" form="checkoutForm" class="btn btn-primary" id="placeOrderBtn">
        Place Order
    </button>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
