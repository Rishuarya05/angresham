<?php
/** AngResham — Product Details */
require_once __DIR__ . '/../config/config.php';

// Reached as /saree/<slug> (rewrite in .htaccess) or the older ?id=12
$slugIn = is_string($_GET['slug'] ?? null) ? strtolower(trim($_GET['slug'])) : '';
if ($slugIn !== '') {
    $rows = fetch_products('WHERE p.slug = ?', [$slugIn], 1);
} else {
    $rows = fetch_products('WHERE p.id = ?', [(int)($_GET['id'] ?? 0)], 1);
}
$product = $rows[0] ?? null;
$id = $product ? (int)$product['id'] : 0;
$productPath = $product ? product_path($id, (string)$product['slug']) : '';
// An old ?id= link to a live saree moves permanently to its readable address (search engines follow it)
if ($product && $slugIn === '' && $_SERVER['REQUEST_METHOD'] === 'GET' && str_starts_with($productPath, 'saree/')
    && in_array($product['status'], ['active', 'out_of_stock'], true)) {
    redirect_permanent($productPath);
}
$page_canonical = $product ? abs_url($productPath) : null;

// Hidden / draft sarees: customers get "not found"; a logged-in admin gets a preview.
$adminPreview = $product && !in_array($product['status'], ['active', 'out_of_stock'], true) && is_admin();
if ($adminPreview) { $page_noindex = true; }
if (!$product || (!in_array($product['status'], ['active', 'out_of_stock'], true) && !$adminPreview)) {
    $nf_title   = 'Saree not found';
    $nf_message = 'This saree may have been sold out for good or removed from our collection.';
    include ROOT_PATH . '/includes/not-found.php';
    exit;
}

$imgStmt = db()->prepare("SELECT image_url, alt_text FROM product_images WHERE product_id = ? AND status='active' ORDER BY is_primary DESC, sort_order, id");
$imgStmt->execute([$id]);
$images = array_values(array_filter($imgStmt->fetchAll(), fn($im) => photo_available($im['image_url'])));   // a lost file is left out
if (!$images) { $images = [['image_url' => '', 'alt_text' => $product['name']]]; }

$similar = fetch_products('WHERE p.category_id = ? AND p.id <> ? AND p.status = "active" ORDER BY p.is_featured DESC, p.created_at DESC',
    [$product['category_id'], $id], 4);

$pct   = discount_pct($product['mrp'], $product['selling_price']);
$save  = max(0, (float)$product['mrp'] - (float)$product['selling_price']);
$stock = (int)$product['stock_quantity'];
$out   = $product['status'] === 'out_of_stock' || $stock <= 0;
$currentUrl = abs_url($productPath);
$waMsg = "Hello AngResham, I am interested in this saree:\n"
       . "Product Name: {$product['name']}\n"
       . "Price: " . money($product['selling_price']) . "\n"
       . "Product Link: {$currentUrl}\n"
       . "Please share more details.";

// ---- Reviews ----
$rating     = product_rating($product);
$reviews    = $rating['count'] > 0 ? approved_reviews($id) : [];
$breakdown  = $rating['count'] > 0 ? rating_breakdown($id) : [];
$me         = current_user();
$canReview  = (bool)$me && !$adminPreview;   // any signed-in customer may review (admin approves before it shows)
$myReview   = $me ? user_review((int)$me['id'], $id) : null;
$rvPhotos   = review_photos_for(array_merge(array_column($reviews, 'id'), $myReview ? [(int)$myReview['id']] : []));   // [review id => photos]
$myPhotos   = $myReview ? ($rvPhotos[(int)$myReview['id']] ?? []) : [];
$reviewFlash = $_SESSION['review_flash'] ?? null;
unset($_SESSION['review_flash']);

// ---- Store policies for the details accordions ----
$freeShipAbove = (int)get_setting('free_shipping_above', 1499);
$shipCharge    = (int)get_setting('shipping_charge', 79);
$returnDays    = return_window_days();

// ---- Back-in-stock alert state ----
$alertEmail = $me['email'] ?? '';
$alertFlash = $_SESSION['alert_flash'] ?? null;
unset($_SESSION['alert_flash']);

// ---- Share / SEO ----
$firstImg   = trim((string)($images[0]['image_url'] ?? ''));
$photoAbs   = $firstImg === '' ? '' : (preg_match('#^https?://#', $firstImg) ? $firstImg : abs_url(image_rel_path($firstImg)));
$shareJpg   = share_photo($firstImg);      // wide JPEG that WhatsApp, Facebook … show in full
$page_image = $shareJpg !== null ? abs_url($shareJpg) : $photoAbs;
if ($shareJpg !== null) { $page_image_size = [SHARE_W, SHARE_H, 'image/jpeg']; }
$page_image_alt = product_alt($product);
$page_type  = 'product';
$shareText  = $product['name'] . ' — ' . money($product['selling_price']) . ' at ' . business_info()['brand'];
$jsonLd = [
    '@context' => 'https://schema.org',
    '@type'    => 'Product',
    'name'     => $product['name'],
    'sku'      => $product['sku'] ?: ('AR-' . $id),
    'description' => trim(strip_tags((string)($product['short_description'] ?: $product['description'] ?: $product['name']))),
    'brand'    => ['@type' => 'Brand', 'name' => business_info()['brand']],
    'offers'   => [
        '@type'         => 'Offer',
        'priceCurrency' => 'INR',
        'price'         => number_format((float)$product['selling_price'], 2, '.', ''),
        'availability'  => $out ? 'https://schema.org/OutOfStock' : 'https://schema.org/InStock',
        'url'           => abs_url($productPath),
        'itemCondition' => 'https://schema.org/NewCondition',
        'seller'        => ['@type' => 'Organization', 'name' => business_info()['brand']],
        'shippingDetails' => [
            '@type'        => 'OfferShippingDetails',
            'shippingRate' => ['@type' => 'MonetaryAmount', 'currency' => 'INR', 'value' => (float)$product['selling_price'] >= $freeShipAbove ? 0 : $shipCharge],
            'shippingDestination' => ['@type' => 'DefinedRegion', 'addressCountry' => 'IN'],
            // Same promise as the Shipping Policy: packed in 1–2 business days, delivered in 3–8
            'deliveryTime' => [
                '@type'        => 'ShippingDeliveryTime',
                'handlingTime' => ['@type' => 'QuantitativeValue', 'minValue' => 1, 'maxValue' => 2, 'unitCode' => 'DAY'],
                'transitTime'  => ['@type' => 'QuantitativeValue', 'minValue' => 3, 'maxValue' => 8, 'unitCode' => 'DAY'],
            ],
        ],
        // Returns as in the Cancellation, Return & Refund Policy (window from Settings)
        'hasMerchantReturnPolicy' => $returnDays > 0 ? [
            '@type'                => 'MerchantReturnPolicy',
            'applicableCountry'    => 'IN',
            'returnPolicyCategory' => 'https://schema.org/MerchantReturnFiniteReturnWindow',
            'merchantReturnDays'   => $returnDays,
            'returnMethod'         => 'https://schema.org/ReturnByMail',
            'merchantReturnLink'   => abs_url('legal/return-refund-policy.php'),
        ] : [
            '@type'                => 'MerchantReturnPolicy',
            'applicableCountry'    => 'IN',
            'returnPolicyCategory' => 'https://schema.org/MerchantReturnNotPermitted',
        ],
    ],
];
// Real reviews only (never generated), as individual entries next to the average
foreach (array_slice($reviews, 0, 5) as $rv) {
    $jsonLd['review'][] = array_filter([
        '@type'         => 'Review',
        'reviewRating'  => ['@type' => 'Rating', 'ratingValue' => (int)$rv['rating'], 'bestRating' => 5],
        'author'        => ['@type' => 'Person', 'name' => $rv['display_name'] ?: 'AngResham customer'],
        'datePublished' => date('Y-m-d', strtotime((string)$rv['created_at'])),
        'name'          => trim((string)($rv['title'] ?? '')) ?: null,
        'reviewBody'    => trim((string)($rv['body'] ?? '')) ?: null,
    ], fn($v) => $v !== null);
}
if (!empty($product['fabric'])) { $jsonLd['material'] = $product['fabric']; }
if (!empty($product['color']))  { $jsonLd['color'] = $product['color']; }
if (strcasecmp(trim((string)get_setting('country_of_origin', 'India')), 'India') === 0) { $jsonLd['countryOfOrigin'] = ['@type' => 'Country', 'name' => 'India']; }
if ($photoAbs !== '') { $jsonLd['image'] = [$photoAbs]; }
if ($rating['count'] > 0) {
    $jsonLd['aggregateRating'] = ['@type' => 'AggregateRating', 'ratingValue' => $rating['stars'], 'reviewCount' => $rating['count']];
}
$page_jsonld = $jsonLd;

$page_title     = $product['name'] . ' — AngResham';
// Search-result description: the saree's own short text, filled out to a useful snippet length (~150 chars)
$page_desc = trim(preg_replace('/\s+/', ' ', (string)$product['short_description']));
if ($page_desc === '') { $page_desc = 'Buy the ' . $product['name'] . ' online at AngResham.'; }
if (mb_strlen($page_desc) < 110) {
    $kind = trim(implode(' ', array_filter([(string)$product['color'], (string)$product['fabric']])));
    $page_desc = rtrim($page_desc, '. ') . '. ' . ($kind !== '' ? ucfirst($kind) . ' saree for ' : 'Saree for ')
               . money($product['selling_price']) . ' — secure online payment and delivery across India.';
}
$page_desc = mb_strimwidth($page_desc, 0, 160, '…');
$page_css       = [url('products/product.css')];
$page_js        = [url('products/product.js'), url('products/review-photos.js')];
$active_nav     = 'shop';
$header_variant = 'back';
require_once __DIR__ . '/../includes/header.php';

$facts = [];
if (!empty($product['fabric']))       { $facts['Fabric'] = $product['fabric']; }
if (!empty($product['color']))        { $facts['Colour'] = $product['color']; }
if (!empty($product['saree_length'])) { $facts['Length'] = rtrim(rtrim((string)$product['saree_length'], '0'), '.') . ' m'; }
$facts['Blouse piece'] = ((int)$product['blouse_piece_available'] === 1) ? 'Included' : 'Not included';
if (!empty($product['occasion']))     { $facts['Occasion'] = $product['occasion']; }
if (($origin = trim((string)get_setting('country_of_origin', 'India'))) !== '') { $facts['Country of origin'] = $origin; }
$descParas = array_values(array_filter(array_map('trim', preg_split('/\n\s*\n/', (string)($product['description'] ?? '')))));
$intro     = trim((string)($product['short_description'] ?? ''));
// The one-line intro is already shown above the details; do not repeat it as the first description paragraph.
if ($descParas && $intro !== '' && strcasecmp(trim($descParas[0]), $intro) === 0) { array_shift($descParas); }
$bag = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M6 8h12l-1 12H7L6 8Z"/><path d="M9 8V6.5a3 3 0 0 1 6 0V8"/></svg>';
$heart = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round"><path d="M12 20.5s-7.5-4.6-9.3-9.1C1.5 8.2 3.4 4.5 7 4.5c2.1 0 3.6 1.1 5 3 1.4-1.9 2.9-3 5-3 3.6 0 5.5 3.7 4.3 6.9-1.8 4.5-9.3 9.1-9.3 9.1Z"/></svg>';
$shareIco = '<svg viewBox="0 0 24 24" width="19" height="19" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="17.5" cy="5" r="2.6"/><circle cx="6.5" cy="12" r="2.6"/><circle cx="17.5" cy="19" r="2.6"/><path d="m8.8 10.6 6.4-4.1M8.8 13.4l6.4 4.1"/></svg>';
$mainImg = image_url($images[0]['image_url'], $product['name'], $id);
?>

<section class="pd-page">
    <div class="container">
        <?php if ($adminPreview): ?>
            <p class="pd-preview-note">Admin preview — this saree is <b><?= e($product['status'] === 'draft' ? 'a draft' : 'hidden') ?></b>, so customers can't see it.
                <a href="<?= url('admin/products/edit-product.php?id=' . (int)$product['id']) ?>">Edit in admin →</a></p>
        <?php endif; ?>
        <nav class="lx-crumbs pd-crumbs" aria-label="Breadcrumb">
            <a href="<?= url('') ?>">Home</a><span class="sep" aria-hidden="true">✦</span>
            <a href="<?= url('products/') ?>">Sarees</a>
            <?php if (!empty($product['category_slug'])): ?>
                <span class="sep" aria-hidden="true">✦</span><a href="<?= url(category_path((string)$product['category_slug'])) ?>"><?= e($product['category_name']) ?></a>
            <?php endif; ?>
            <span class="sep" aria-hidden="true">✦</span><span aria-current="page"><?= e($product['name']) ?></span>
        </nav>

        <!-- data-share-… : what every "Share" button inside sends (assets/js/commerce.js) -->
        <div class="pd-grid" data-share-url="<?= e($currentUrl) ?>" data-share-title="<?= e($product['name']) ?>" data-share-text="<?= e($shareText) ?>"
             data-share-price="<?= e(money($product['selling_price'])) ?>" data-share-thumb="<?= e($mainImg) ?>" data-share-photo="<?= e($photoAbs) ?>">
            <!-- ============ Gallery (fits the screen; thumbnails beside it on desktop) ============ -->
            <div class="pd-gallery<?= count($images) > 1 ? ' has-thumbs' : '' ?>">
                <?php if (count($images) > 1): ?>
                <div class="pd-thumbs" role="list">
                    <?php foreach ($images as $i => $im): $full = image_url($im['image_url'], $product['name'], $id); ?>
                        <button class="pd-thumb <?= $i === 0 ? 'active' : '' ?>" data-full="<?= e($full) ?>" type="button" role="listitem" aria-label="View image <?= $i + 1 ?>">
                            <img src="<?= e($full) ?>"<?= photo_srcset($im['image_url'], '96px') ?> alt="<?= e($im['alt_text'] ?: product_alt($product)) ?>" loading="lazy" decoding="async">
                        </button>
                    <?php endforeach; ?>
                </div>
                <?php endif; ?>
                <div class="pd-main">
                    <img id="pdMainImage" src="<?= e($mainImg) ?>" alt="<?= e(product_alt($product)) ?>" fetchpriority="high">
                    <?php if (count($images) > 1): ?>
                        <!-- phones: swipeable strip of every photo (hidden on desktop, which uses the thumbnails) -->
                        <div class="pd-slides" data-pd-slides>
                            <?php foreach ($images as $i => $im): ?>
                                <div class="pd-slide"><img src="<?= e(image_url($im['image_url'], $product['name'], $id)) ?>" alt="<?= e(($im['alt_text'] ?: product_alt($product)) . ' — photo ' . ($i + 1)) ?>" draggable="false"<?= $i ? ' loading="lazy"' : ' fetchpriority="high"' ?>></div>
                            <?php endforeach; ?>
                        </div>
                        <div class="pd-dots" aria-hidden="true"><?php foreach ($images as $i => $im): ?><i<?= $i === 0 ? ' class="on"' : '' ?>></i><?php endforeach; ?></div>
                    <?php endif; ?>
                    <?php if ($pct > 0): ?><span class="pd-badge"><?= $pct ?>% off</span><?php endif; ?>
                    <button class="pd-wish wish-btn" type="button" data-wish="<?= $id ?>" data-id="<?= $id ?>" aria-label="Add to wishlist"><?= str_replace('<svg ', '<svg class="ic-heart" ', $heart) ?></button>
                    <button class="pd-share" type="button" data-share aria-label="Share this saree" title="Share"><?= $shareIco ?></button>
                    <span class="pd-counter">1/<?= count($images) ?></span>
                </div>
            </div>

            <!-- ============ Buying panel ============ -->
            <div class="pd-info">
                <div class="pd-topline">
                    <?php if (!empty($product['category_name'])): ?><span class="pd-cat"><?= e($product['category_name']) ?></span><?php endif; ?>
                    <button class="pd-share-link" type="button" data-share><?= $shareIco ?> Share</button>
                </div>
                <h1 class="pd-title"><?= e($product['name']) ?></h1>
                <div class="pd-rating">
                    <?php if ($rating['count'] > 0): ?>
                        <?= stars_html($rating['stars'], 'stars stars-sm') ?>
                        <b><?= number_format($rating['stars'], 1) ?></b>
                        <a href="#reviews"><?= $rating['count'] ?> review<?= $rating['count'] === 1 ? '' : 's' ?></a>
                    <?php else: ?>
                        <span>Handpicked for AngResham</span><span class="dot">·</span><a href="#reviews">No reviews yet</a>
                    <?php endif; ?>
                </div>

                <div class="pd-price">
                    <span class="now"><?= money($product['selling_price']) ?></span>
                    <?php if ($pct > 0): ?>
                        <s class="mrp"><?= money($product['mrp']) ?></s>
                        <span class="off"><?= $pct ?>% off</span>
                    <?php endif; ?>
                </div>
                <p class="pd-tax">Inclusive of all taxes<?= $save > 0 ? ' · You save ' . money($save) : '' ?></p>

                <?php if ($intro !== ''): ?><p class="pd-intro"><?= e($intro) ?></p><?php endif; ?>

                <dl class="pd-facts">
                    <?php foreach ($facts as $k => $v): ?>
                        <div><dt><?= e($k) ?></dt><dd><?= e($v) ?></dd></div>
                    <?php endforeach; ?>
                </dl>

                <p class="pd-stock <?= $out ? 'out' : ($stock <= 5 ? 'low' : 'in') ?>">
                    <?= $out ? 'Currently out of stock' : ($stock <= 5 ? 'In stock — only ' . $stock . ' left' : 'In stock, ready to ship') ?>
                </p>

                <!-- Purchase -->
                <?php if ($out): ?>
                    <form class="notify-box" method="post" action="<?= url('products/notify-me.php') ?>" id="notify">
                        <?= csrf_field() ?>
                        <input type="hidden" name="product_id" value="<?= $id ?>">
                        <div aria-hidden="true" style="position:absolute;left:-9999px;width:1px;height:1px;overflow:hidden;"><label>Leave this empty<input name="website" tabindex="-1" autocomplete="off"></label></div>
                        <h2><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="M18 8a6 6 0 0 0-12 0c0 7-3 9-3 9h18s-3-2-3-9"/><path d="M13.7 21a2 2 0 0 1-3.4 0"/></svg> Notify me when it's back</h2>
                        <?php if ($alertFlash): ?><p class="notify-msg <?= e($alertFlash[0]) ?>"><?= e($alertFlash[1]) ?></p><?php endif; ?>
                        <div class="pd-inline">
                            <input type="email" name="email" value="<?= e($alertEmail) ?>" placeholder="Your email" required autocomplete="email">
                            <button class="btn btn-primary" type="submit">Notify me</button>
                        </div>
                        <p class="notify-hint">We'll email you once, as soon as it's back.</p>
                    </form>
                    <div class="pd-buy"><button class="btn btn-ghost pd-wish-wide" type="button" data-wish="<?= $id ?>" data-id="<?= $id ?>"><?= $heart ?> Save to Wishlist</button></div>
                <?php else: ?>
                    <div class="pd-buy" id="pdBuy">
                        <div class="pd-buy-row">
                            <button class="btn btn-primary pd-add" type="button" data-add-cart="<?= $id ?>"><?= $bag ?> Add to Bag</button>
                            <button class="pd-wish-sq wish-btn" type="button" data-wish="<?= $id ?>" data-id="<?= $id ?>" aria-label="Save to wishlist"><?= str_replace('<svg ', '<svg class="ic-heart" ', $heart) ?></button>
                        </div>
                        <button class="btn btn-gold pd-buynow" type="button" data-buy-now="<?= $id ?>">Buy Now</button>
                    </div>
                <?php endif; ?>
                <p class="pd-ask">Questions about this saree? <?= wa_help_link($waMsg, 'Ask us on WhatsApp', '', 'Ask us') ?></p>

                <!-- Delivery (one compact row) -->
                <div class="pd-delivery">
                    <div class="pd-inline">
                        <label for="pincodeInput" class="pd-deliv-ico" title="Check delivery"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linejoin="round"><path d="M1 6h13v10H1zM14 9h4l3 3v4h-7"/><circle cx="5.5" cy="18" r="1.6"/><circle cx="17.5" cy="18" r="1.6"/></svg></label>
                        <input type="text" id="pincodeInput" inputmode="numeric" maxlength="6" placeholder="Enter pincode to check delivery">
                        <button class="btn btn-outline btn-sm" id="pinCheck" type="button">Check</button>
                    </div>
                    <p class="delivery-msg" id="deliveryMsg"></p>
                </div>

                <!-- Trust -->
                <ul class="pd-trust">
                    <li><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linejoin="round"><path d="M12 2 4 5v6c0 5 3.5 8 8 11 4.5-3 8-6 8-11V5z"/><path d="m9 12 2 2 4-4"/></svg>Quality checked</li>
                    <li><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6"><rect x="2" y="6" width="15" height="12" rx="2"/><path d="M17 10h3l2 3v3h-5"/></svg>Secure online payment</li>
                    <li><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><path d="M3 12a9 9 0 1 0 3-6.7L3 8"/><path d="M3 3v5h5"/></svg><?= $returnDays ?>-day returns</li>
                    <li><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linejoin="round"><path d="M1 6h13v10H1zM14 9h4l3 3v4h-7"/><circle cx="5.5" cy="18" r="1.6"/><circle cx="17.5" cy="18" r="1.6"/></svg>Free above <?= money($freeShipAbove) ?></li>
                </ul>

                <a class="pd-more" href="#details">Description, fabric &amp; care, shipping and returns
                    <svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="m6 9 6 6 6-6"/></svg>
                </a>
            </div>
        </div>

        <!-- ============ The details — one tab open at a time, so the page never turns into a wall of text ============ -->
        <section class="pd-section pd-details" id="details">
            <div class="pd-tabs" role="tablist" aria-label="Saree details">
                <button type="button" role="tab" id="tab-desc" aria-controls="panel-desc" aria-selected="true" class="active">Description</button>
                <button type="button" role="tab" id="tab-care" aria-controls="panel-care" aria-selected="false" tabindex="-1">Fabric &amp; care</button>
                <button type="button" role="tab" id="tab-ship" aria-controls="panel-ship" aria-selected="false" tabindex="-1">Shipping</button>
                <button type="button" role="tab" id="tab-ret" aria-controls="panel-ret" aria-selected="false" tabindex="-1">Returns</button>
            </div>

            <div class="pd-panel" role="tabpanel" id="panel-desc" aria-labelledby="tab-desc">
                <div class="pd-desc-grid">
                    <div class="pd-desc-text">
                        <?php if ($intro !== ''): ?><p class="pd-desc-lead"><?= e($intro) ?></p><?php endif; ?>
                        <?php foreach ($descParas as $para): ?><p><?= nl2br(e($para)) ?></p><?php endforeach; ?>
                        <?php if (!$descParas && $intro === ''): ?><p>Handpicked for AngResham for its weave, drape and finish.</p><?php endif; ?>
                    </div>
                    <dl class="pd-spec">
                        <dt>At a glance</dt>
                        <?php foreach ($facts as $k => $v): ?><div><dt><?= e($k) ?></dt><dd><?= e($v) ?></dd></div><?php endforeach; ?>
                        <?php if (!empty($product['sku'])): ?><div><dt>SKU</dt><dd><?= e($product['sku']) ?></dd></div><?php endif; ?>
                    </dl>
                </div>
            </div>
            <div class="pd-panel" role="tabpanel" id="panel-care" aria-labelledby="tab-care" hidden>
                <?php if (!empty($product['fabric'])): ?><p><b>Fabric:</b> <?= e($product['fabric']) ?><?= !empty($product['saree_length']) ? ' · ' . e(rtrim(rtrim((string)$product['saree_length'], '0'), '.')) . ' m saree' : '' ?><?= (int)$product['blouse_piece_available'] === 1 ? ' · with blouse piece' : '' ?></p><?php endif; ?>
                <p><?= e($product['care_instructions'] ?: 'We recommend dry cleaning for silk and zari sarees. Store folded in a muslin cloth, away from direct sunlight, and refold occasionally to protect the zari.') ?></p>
            </div>
            <div class="pd-panel" role="tabpanel" id="panel-ship" aria-labelledby="tab-ship" hidden>
                <p>Free shipping on orders above <?= money($freeShipAbove) ?>; a flat <?= money($shipCharge) ?> below that. All orders are prepaid — pay securely online with UPI, debit / credit cards, net banking, wallets, EMI and Pay Later.</p>
                <p>Every saree is quality-checked before dispatch, and you'll receive tracking details as soon as it ships.</p>
            </div>
            <div class="pd-panel" role="tabpanel" id="panel-ret" aria-labelledby="tab-ret" hidden>
                <p>Returns are accepted within <?= $returnDays ?> days of delivery for unused sarees with tags and the blouse piece intact. Request a return from <a href="<?= url('orders/my-orders.php') ?>">My Orders</a>.</p>
                <p><a href="<?= url('legal/return-refund-policy.php') ?>">Read the full return policy →</a></p>
            </div>
        </section>

        <!-- ============ Ratings & reviews ============ -->
        <section class="pd-section pd-reviews" id="reviews">
            <div class="section-head-row"><div><span class="lx-eyebrow">From our customers</span><h2>Ratings &amp; <em>Reviews</em></h2></div></div>
            <?php if ($reviewFlash): ?><p class="review-flash <?= e($reviewFlash[0]) ?>" role="status"><?= e($reviewFlash[1]) ?></p><?php endif; ?>
            <?php
            $rvStar = '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 17.27 18.18 21l-1.64-7.03L22 9.24l-7.19-.61L12 2 9.19 8.63 2 9.24l5.46 4.73L5.82 21z"/></svg>';
            $rvNext = rawurlencode($productPath . '#write-review');   // after signing in, the form opens by itself
            ?>

            <!-- The rating at a glance + the way in to writing one -->
            <div class="rv-board<?= $reviews ? '' : ' is-new' ?>">
                <?= lx_mandala('rv-mandala') ?>
                <?php if ($rating['count'] > 0): ?>
                    <div class="rv-score">
                        <b><?= number_format($rating['stars'], 1) ?></b>
                        <span><?= stars_html($rating['stars'], 'stars') ?><small><?= $rating['count'] ?> review<?= $rating['count'] === 1 ? '' : 's' ?></small></span>
                    </div>
                    <div class="rv-bars">
                        <?php foreach ($breakdown as $star => $n): $w = $rating['count'] ? round($n / $rating['count'] * 100) : 0; ?>
                            <div class="rv-bar"><span><?= $star ?> <?= $rvStar ?></span><i><b style="width:<?= $w ?>%"></b></i><em><?= $n ?></em></div>
                        <?php endforeach; ?>
                    </div>
                <?php else: ?>
                    <div class="rv-first">
                        <?= lx_lotus('rv-lotus') ?>
                        <?php if ($myReview): ?>
                        <div><h3>Thank you for your <em>review</em></h3>
                        <p>You can change your words, stars or photos at any time.</p></div>
                        <?php else: ?>
                        <div><h3>Be the first to <em>review</em></h3>
                        <p>How does the fabric feel? Is the colour true to the photos? Your words help someone else choose.</p></div>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>
                <div class="rv-cta" id="write-review">
                    <?php if (!$me): ?>
                        <?php if ($rating['count'] > 0): ?><p>Have this saree? Tell us about it.</p><?php endif; ?>
                        <a class="btn btn-gold" href="<?= url('profile/login.php?next=' . $rvNext) ?>">Log in to review</a>
                        <small>New here? <a href="<?= url('profile/register.php?next=' . $rvNext) ?>">Create an account</a></small>
                    <?php elseif (!$canReview): ?>
                        <p>Customers can review this saree once it is on the store.</p>
                    <?php else: ?>
                        <?php if ($myReview): ?>
                            <p class="rv-mine">Your review is <b><?= e($myReview['status'] === 'approved' ? 'published' : ($myReview['status'] === 'rejected' ? 'not published' : 'awaiting approval')) ?></b></p>
                        <?php elseif ($rating['count'] > 0): ?><p>Have this saree? Tell us about it.</p><?php endif; ?>
                        <button type="button" class="btn btn-gold" data-rv-open aria-controls="rvForm" aria-expanded="false"><?= $myReview ? 'Edit your review' : 'Write a review' ?></button>
                    <?php endif; ?>
                </div>
            </div>

            <?php if ($me && $canReview):
                $rvWords = [1 => 'Not for me', 2 => 'Could be better', 3 => 'It’s okay', 4 => 'Really nice', 5 => 'Loved it'];
                $cur     = (int)($myReview['rating'] ?? 0); ?>
            <noscript><style>.rv-sheet[hidden]{display:grid!important}</style></noscript>
            <div class="rv-sheet" id="rvForm"<?= ($reviewFlash[0] ?? '') === 'bad' ? '' : ' hidden' ?>>
                <figure class="rv-saree">
                    <span class="rv-arch"><img src="<?= e($mainImg) ?>" alt="" loading="lazy"></span>
                    <figcaption><small>You are reviewing</small><?= e($product['name']) ?></figcaption>
                </figure>
                <button type="button" class="rv-close" data-rv-close aria-label="Close the review form"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"><path d="M6 6l12 12M18 6 6 18"/></svg></button>
                <form method="post" action="<?= url('products/submit-review.php') ?>" class="rv-form" enctype="multipart/form-data">
                    <?= csrf_field() ?>
                    <input type="hidden" name="product_id" value="<?= $id ?>">
                    <div class="rv-rate">
                        <h3 id="rvRateLabel">How did it <em>feel?</em></h3>
                        <div class="rv-stars-input" role="radiogroup" aria-labelledby="rvRateLabel">
                            <?php for ($s = 5; $s >= 1; $s--): $nStars = $s . ' star' . ($s > 1 ? 's' : ''); ?>
                                <input type="radio" id="rvs<?= $s ?>" name="rating" value="<?= $s ?>" data-word="<?= e($rvWords[$s]) ?>" aria-label="<?= $nStars ?>" <?= $cur === $s ? 'checked' : '' ?> required>
                                <label for="rvs<?= $s ?>" title="<?= $nStars ?>"><?= $rvStar ?></label>
                            <?php endfor; ?>
                        </div>
                        <span class="rv-rate-word" data-rv-word aria-live="polite"><?= e($rvWords[$cur] ?? 'Tap a star') ?></span>
                    </div>
                    <label class="rv-field"><span>Your words</span>
                        <textarea name="body" rows="4" minlength="10" maxlength="3000" required placeholder="The fabric, the colour, the way it falls…"><?= e($myReview['body'] ?? '') ?></textarea></label>
                    <label class="rv-field"><span>Headline <small>optional</small></span>
                        <input name="title" maxlength="150" placeholder="Even prettier in person" value="<?= e($myReview['title'] ?? '') ?>"></label>
                    <?php if (review_photos_ready()): ?>
                    <div class="rv-photo-field" data-rv-photos data-max="<?= REVIEW_PHOTO_MAX ?>" data-have="<?= count($myPhotos) ?>">
                        <span class="rv-photo-label">Your photos <small>optional, up to <?= REVIEW_PHOTO_MAX ?></small></span>
                        <div class="rv-photo-grid">
                            <?php foreach ($myPhotos as $ph): ?>
                                <label class="rv-photo-old" title="Tick to remove this photo">
                                    <img src="<?= e(url($ph['path'])) ?>" alt="Your photo" loading="lazy">
                                    <input type="checkbox" name="remove_photos[]" value="<?= (int)$ph['id'] ?>"><span>Remove</span>
                                </label>
                            <?php endforeach; ?>
                            <label class="rv-photo-add"<?= count($myPhotos) >= REVIEW_PHOTO_MAX ? ' hidden' : '' ?>>
                                <input class="sr-only" type="file" name="photos[]" accept="image/jpeg,image/png,image/webp,image/*" multiple>
                                <svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="5" width="18" height="15" rx="2.5"/><circle cx="12" cy="12.5" r="3.5"/><path d="M8 5l1.5-2h5L16 5"/></svg>
                                <span>Add photo</span>
                            </label>
                        </div>
                        <small class="rv-photo-note" aria-live="polite"></small>
                    </div>
                    <?php endif; ?>
                    <div class="rv-send">
                        <button class="btn btn-primary btn-lux" type="submit"><?= $myReview ? 'Update review' : 'Share my review' ?></button>
                        <small>It appears once our team has read it.</small>
                    </div>
                </form>
            </div>
            <?php endif; ?>

            <?php if ($reviews): ?>
            <div class="rv-list<?= count($reviews) === 1 ? ' rv-list--one' : '' ?>">
                <?php foreach ($reviews as $r): ?>
                    <article class="rv-item">
                        <header class="rv-by">
                            <span class="rv-initial" aria-hidden="true"><?= e(mb_substr($r['display_name'], 0, 1)) ?></span>
                            <span><b><?= e($r['display_name']) ?></b><small><?= e(date('d M Y', strtotime($r['created_at']))) ?><?php if (!empty($r['order_id'])): ?> · <span class="rv-verified">✓ Verified buyer</span><?php endif; ?></small></span>
                            <?= stars_html((float)$r['rating'], 'stars stars-sm') ?>
                        </header>
                        <?php if (!empty($r['title'])): ?><h3 class="rv-title"><?= e($r['title']) ?></h3><?php endif; ?>
                        <p><?= nl2br(e($r['body'])) ?></p>
                        <?php if (!empty($rvPhotos[(int)$r['id']])): ?>
                            <div class="rv-photos" data-rv-gallery>
                                <?php foreach ($rvPhotos[(int)$r['id']] as $ph): ?>
                                    <a href="<?= e(url($ph['path'])) ?>" class="rv-photo" target="_blank" rel="noopener"><img src="<?= e(url($ph['path'])) ?>" alt="Photo from <?= e($r['display_name']) ?>'s review" loading="lazy"></a>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                    </article>
                <?php endforeach; ?>
            </div>
            <?php endif; ?>
        </section>

        <!-- ============ You may also like ============ -->
        <?php if ($similar): ?>
        <section class="pd-section">
            <div class="section-head-row">
                <div><span class="lx-eyebrow">From the same collection</span><h2>You may also <em>like</em></h2></div>
                <a class="link-more" href="<?= url(category_path((string)($product['category_slug'] ?? ''))) ?>">View all
                    <svg viewBox="0 0 24 24" width="15" height="15" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="m9 6 6 6-6 6"/></svg>
                </a>
            </div>
            <div class="pd-rail">
                <?php foreach ($similar as $p) { include __DIR__ . '/../includes/product-card.php'; } ?>
            </div>
        </section>
        <?php endif; ?>

        <!-- Recently viewed (filled from this browser's history by commerce.js) -->
        <section class="pd-section recent-block hide" data-recent data-current="<?= $id ?>">
            <div class="section-head-row"><div><span class="lx-eyebrow">Pick up where you left off</span><h2>Recently viewed</h2></div><?php include __DIR__ . '/../includes/rail-nav.php'; ?></div>
            <div class="recent-rail" data-recent-grid></div>
        </section>
    </div>
</section>

<!-- Purchase bar: always on phones; on desktop it slides in once the main buttons scroll away -->
<div class="sticky-bar pd-bar<?= $out ? ' is-out' : '' ?>" data-pd-bar>
    <img class="pb-thumb" src="<?= e($mainImg) ?>" alt="">
    <div class="sb-price">
        <span class="pb-name"><?= e($product['name']) ?></span>
        <span class="amt"><?= money($product['selling_price']) ?></span>
    </div>
    <?php if ($out): ?>
        <a class="btn btn-outline" href="#notify">Notify me</a>
    <?php else: ?>
        <button class="btn btn-outline pb-add" type="button" data-add-cart="<?= $id ?>"><?= $bag ?> Add to Bag</button>
        <button class="btn btn-primary pb-buy" type="button" data-buy-now="<?= $id ?>">Buy Now</button>
    <?php endif; ?>
</div>

<?php
$wa_message = $waMsg;
require_once __DIR__ . '/../includes/footer.php';
?>
