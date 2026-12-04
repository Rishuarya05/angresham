<?php
/** AngResham — Home Page */
require_once __DIR__ . '/../config/config.php';

// ---- Data ----
$cats = db()->query(
    "SELECT c.*, (SELECT COUNT(*) FROM products p WHERE p.category_id = c.id AND p.status IN ('active','out_of_stock')) AS product_count
       FROM categories c WHERE c.status = 'active' AND c.parent_id IS NULL ORDER BY c.sort_order, c.id"
)->fetchAll();

$arrivals = fetch_products("WHERE p.status='active' ORDER BY p.created_at DESC, p.id DESC", [], 8);

$best = fetch_products("WHERE p.status='active' AND p.is_featured=1 ORDER BY p.updated_at DESC", [], 8);
if (count($best) < 4) {
    $best = fetch_products("WHERE p.status='active' ORDER BY p.selling_price DESC", [], 8);
}

// Hero slider — active top banners (fall back to a single elegant slide)
$bannerLive  = "status='active' AND (starts_at IS NULL OR starts_at <= NOW()) AND (ends_at IS NULL OR ends_at > NOW())";
$heroBanners = db()->query("SELECT * FROM banners WHERE $bannerLive AND position='home_top' ORDER BY sort_order, id LIMIT 5")->fetchAll();
if (!$heroBanners) {
    $heroBanners = [[
        'title'    => 'Grace in Every Drape',
        'subtitle' => 'Handpicked sarees that celebrate tradition, elegance & you.',
        'image_url'=> '',
        'redirect_url' => url('products/'),
    ]];
}

$offer = db()->query("SELECT * FROM banners WHERE $bannerLive AND position='home_middle' ORDER BY sort_order, id LIMIT 1")->fetch();

// The offer band advertises a real, currently valid promo code (newest first) — never a hardcoded one.
$offerCoupon = db()->query(
    "SELECT * FROM coupons WHERE status='active' AND (starts_at IS NULL OR starts_at <= NOW()) AND (ends_at IS NULL OR ends_at > NOW())
        AND (usage_limit IS NULL OR used_count < usage_limit) ORDER BY id DESC LIMIT 1"
)->fetch();

$freeShipAbove = (int)get_setting('free_shipping_above', 1499);

// Weaving traditions (editorial section)
$weaves = [
    ['name' => 'Banarasi',    'region' => 'Varanasi · Uttar Pradesh',   'tone' => 'maroon',
     'text' => 'Mughal-inspired brocades woven with shimmering zari — the heirloom of North Indian weddings.'],
    ['name' => 'Kanjeevaram', 'region' => 'Kanchipuram · Tamil Nadu',   'tone' => 'plum',
     'text' => 'Rich mulberry silk with bold contrast borders, interlocked by hand to last a lifetime.'],
    ['name' => 'Chanderi',    'region' => 'Chanderi · Madhya Pradesh',  'tone' => 'rose',
     'text' => 'Sheer, feather-light weaves scattered with delicate buttis for graceful daytime elegance.'],
    ['name' => 'Paithani',    'region' => 'Paithan · Maharashtra',      'tone' => 'gold',
     'text' => 'Peacock and lotus motifs in lustrous silk, with a pallu that glows as it catches the light.'],
];

// Shop by occasion (uses the category photo as the tile background once one is uploaded)
$catBySlug = [];
foreach ($cats as $c) { $catBySlug[$c['slug']] = $c; }
$occasions = [
    ['Bridal',         'For the bride & her family',     'wedding-sarees',  'maroon'],
    ['Banarasi',       'Festive & wedding favourites',   'banarasi-sarees', 'gold'],
    ['Soirée',         'Cocktail & party evenings',      'party-wear',      'plum'],
    ['Heirloom Silks', 'Pure silks to pass down',        'silk-sarees',     'rose'],
    ['Everyday Grace', 'Breathable cottons for daily wear', 'daily-wear',   'sage'],
];

// Bridal trousseau collage — featured / wedding sarees
$bridal = [];
try {
    $bridal = fetch_products("WHERE p.status='active' AND (c.slug = 'wedding-sarees' OR p.is_featured = 1) ORDER BY p.is_featured DESC, p.created_at DESC", [], 3);
} catch (Throwable $e) { $bridal = []; }

// Words from our patrons — real, approved 4–5★ reviews only (section hidden when there are none)
$patrons = [];
try {
    $patrons = db()->query(
        "SELECT r.rating, r.title, r.body, u.full_name, p.name AS product_name, p.id AS product_id
           FROM product_reviews r JOIN users u ON u.id = r.user_id JOIN products p ON p.id = r.product_id
          WHERE r.status = 'approved' AND r.rating >= 4 ORDER BY r.created_at DESC LIMIT 8"
    )->fetchAll();
} catch (Throwable $e) { $patrons = []; }

$page_title    = 'AngResham — Grace in Every Drape | Premium Sarees';
$page_desc     = 'Shop handpicked premium sarees online — pure silk, Banarasi, Kanjeevaram, wedding, party and everyday sarees. Free shipping above ' . money($freeShipAbove) . ', Cash on Delivery and easy returns across India.';
// Tells Google who the store is and that it has a search box
$biz = business_info();
$page_jsonld = [
    '@context' => 'https://schema.org',
    '@graph'   => array_values(array_filter([
        ['@type' => 'OnlineStore', '@id' => abs_url('') . '#store', 'name' => $biz['brand'], 'legalName' => $biz['legal_name'] ?: null,
         'url' => abs_url(''), 'logo' => abs_url('assets/images/icon-512.png'), 'image' => abs_url('assets/images/og-default.png'),
         'email' => $biz['email'] ?: null, 'telephone' => $biz['phone'] ?: null,
         'address' => $biz['address'] ? ['@type' => 'PostalAddress', 'streetAddress' => $biz['address'], 'addressCountry' => 'IN'] : null,
         'sameAs' => array_values(array_filter([get_setting('instagram_url', ''), get_setting('facebook_url', ''), get_setting('youtube_url', ''), get_setting('pinterest_url', '')]))],
        ['@type' => 'WebSite', 'name' => $biz['brand'], 'url' => abs_url(''),
         'potentialAction' => ['@type' => 'SearchAction', 'target' => abs_url('search/') . '?q={search_term_string}', 'query-input' => 'required name=search_term_string']],
    ])),
];
// drop empty fields so Google doesn't see nulls
$page_jsonld['@graph'][0] = array_filter($page_jsonld['@graph'][0], fn($v) => $v !== null && $v !== []);
$page_css      = [asset('css/home.css')];
$body_class    = 'page-home';
$page_js       = [asset('js/home.js')];
$active_nav    = 'home';
$header_search = true;
require_once __DIR__ . '/../includes/header.php';
?>

<!-- Announcement strip -->
<div class="announce">
    <div class="announce-track">
        <?php /* 4 copies: desktop hides the shipping/COD lines (the utility bar above already says them), so the loop needs more length */
        for ($i = 0; $i < 4; $i++): ?>
            <span class="mobile-only">✦ Free shipping above <?= money($freeShipAbove) ?></span>
            <?php if (cod_enabled()): ?><span class="mobile-only">✦ Cash on Delivery available</span><?php endif; ?>
            <span>✦ Easy <?= (int)return_window_days() ?>-day returns</span>
            <span>✦ Handpicked premium sarees</span>
        <?php endfor; ?>
    </div>
</div>

<!-- Hero slider -->
<section class="hero2" aria-label="Featured" data-hero>
    <canvas class="lx-petals" aria-hidden="true"></canvas>
    <?= lx_mandala('hero-mandala') ?>
    <div class="hero-track">
        <?php foreach ($heroBanners as $i => $b):
            $hasImg = trim((string)($b['image_url'] ?? '')) !== '' && strpos((string)$b['image_url'], 'placeholder.php') === false;
            $himg = $hasImg ? image_url($b['image_url'], 'AngResham Saree', $i + 1) : '';
            $hlink = link_href($b['redirect_url'] ?? '');
        ?>
        <div class="hero-slide<?= $i === 0 ? ' active' : '' ?><?= $hasImg ? '' : ' hero-slide--art' ?>">
            <?php if ($hasImg): ?>
                <div class="hero-bg" style="background-image:url('<?= e($himg) ?>')"></div>
            <?php else: ?>
                <div class="hero-bg hero-art" aria-hidden="true"><?= lx_mandala('hero-art-mandala') ?></div>
            <?php endif; ?>
            <div class="hero-veil"></div>
            <div class="hero-inner">
                <div class="hero-copy">
                    <span class="hero-orn">
                        <svg viewBox="0 0 40 12" fill="none" stroke="currentColor" stroke-width="1.3"><path d="M0 6h12"/><path d="M28 6h12"/><path d="M20 2l3 4-3 4-3-4z" fill="currentColor" stroke="none"/></svg>
                        <span>The AngResham Edit</span>
                    </span>
                    <h1 class="hero-h1" data-split><?= e($b['title'] ?? 'Grace in Every Drape') ?></h1>
                    <p class="hero-sub"><?= e($b['subtitle'] ?? 'Handpicked sarees — from heirloom Banarasi silks to everyday handlooms.') ?></p>
                    <div class="hero-ctas">
                        <a href="<?= e($hlink) ?>" class="btn btn-primary btn-lux" data-magnetic>Shop Now
                            <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="m9 6 6 6-6 6"/></svg>
                        </a>
                        <a href="<?= url('products/?category=wedding-sarees') ?>" class="hero-link">The Wedding Edit</a>
                    </div>
                </div>
            </div>
        </div>
        <?php endforeach; ?>
    </div>
    <?php if (count($heroBanners) > 1): ?>
        <div class="hero-dots" role="tablist">
            <?php foreach ($heroBanners as $i => $b): ?>
                <button type="button" class="<?= $i === 0 ? 'active' : '' ?>" data-hero-dot="<?= $i ?>" aria-label="Slide <?= $i + 1 ?>"><i></i></button>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
    <div class="hero-scroll" aria-hidden="true"><span></span>Scroll</div>
</section>

<!-- Categories -->
<section class="section cat-section">
    <div class="container">
        <div class="section-head-row">
            <div>
                <span class="lx-eyebrow">Explore the collection</span>
                <h2 data-split-reveal>Shop by <em>Category</em></h2>
            </div>
            <a class="link-more" href="<?= url('products/') ?>">All sarees
                <svg viewBox="0 0 24 24" width="15" height="15" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="m9 6 6 6-6 6"/></svg>
            </a>
        </div>
        <div class="cat-rounds">
            <?php $tones = ['maroon', 'gold', 'plum', 'rose', 'sage', 'ivory'];
            foreach ($cats as $k => $c):
                $cimg  = trim((string)($c['image_url'] ?? ''));
                $count = (int)$c['product_count']; ?>
                <a class="cat-round reveal" href="<?= url('products/?category=' . rawurlencode($c['slug'])) ?>">
                    <span class="cr-ring">
                        <span class="cr-disc ca--<?= $tones[$k % count($tones)] ?><?= $cimg !== '' ? ' has-photo' : '' ?>">
                            <?php if ($cimg !== ''): ?>
                                <img src="<?= e(image_url($cimg, $c['name'], (int)$c['id'])) ?>" alt="" loading="lazy">
                            <?php else: ?>
                                <?= lx_mandala('ca-mandala') ?>
                                <span class="ca-initial" aria-hidden="true"><?= e(mb_substr($c['name'], 0, 1)) ?></span>
                            <?php endif; ?>
                        </span>
                    </span>
                    <span class="cr-name"><?= e($c['name']) ?></span>
                    <span class="cr-meta"><?= $count > 0 ? $count . ' saree' . ($count === 1 ? '' : 's') : 'Explore' ?></span>
                </a>
            <?php endforeach; ?>
        </div>
    </div>
</section>

<!-- Craft marquee -->
<div class="lx-marquee" aria-hidden="true">
    <div class="lx-marquee-track">
        <?php for ($i = 0; $i < 2; $i++): ?>
            <span>Banarasi</span><i>✦</i><span class="solid">Kanjeevaram</span><i>✦</i>
            <span>Chanderi</span><i>✦</i><span class="solid">Paithani</span><i>✦</i>
            <span>Organza</span><i>✦</i><span class="solid">Pure Silk</span><i>✦</i>
        <?php endfor; ?>
    </div>
</div>

<!-- New Arrivals -->
<section class="section">
    <div class="container">
        <div class="section-head-row">
            <div>
                <span class="lx-eyebrow">Fresh off the loom</span>
                <h2>New Arrivals</h2>
            </div>
            <a class="link-more" href="<?= url('products/') ?>">View All
                <svg viewBox="0 0 24 24" width="15" height="15" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="m9 6 6 6-6 6"/></svg>
            </a>
        </div>
        <?php if ($arrivals): ?>
            <div class="product-grid">
                <?php foreach ($arrivals as $p) { include __DIR__ . '/../includes/product-card.php'; } ?>
            </div>
        <?php else: ?>
            <div class="empty-state"><p>New sarees arriving soon.</p></div>
        <?php endif; ?>
    </div>
</section>

<!-- Shop by occasion — editorial mosaic -->
<section class="section occ-section">
    <div class="container">
        <div class="section-head">
            <span class="lx-eyebrow">Curated for every moment</span>
            <h2 data-split-reveal>Dressed for the <em>Occasion</em></h2>
            <div class="zari"><i></i></div>
        </div>
        <div class="occ-grid">
            <?php foreach ($occasions as $k => [$title, $caption, $slug, $tone]):
                $cimg = trim((string)($catBySlug[$slug]['image_url'] ?? '')); ?>
                <a class="occ-tile occ--<?= e($tone) ?><?= $cimg !== '' ? ' has-photo' : '' ?>" href="<?= url('products/?category=' . rawurlencode($slug)) ?>" data-curtain data-tilt>
                    <?php if ($cimg !== ''): ?>
                        <span class="occ-photo" style="background-image:url('<?= e(image_url($cimg, $title, $k + 20)) ?>')"></span>
                    <?php else: ?>
                        <?= lx_mandala('occ-mandala') ?>
                    <?php endif; ?>
                    <span class="occ-veil"></span>
                    <span class="occ-copy">
                        <span class="occ-num">0<?= $k + 1 ?></span>
                        <span class="occ-title"><?= e($title) ?></span>
                        <span class="occ-cap"><?= e($caption) ?></span>
                        <span class="occ-cta">Shop now <svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12h14M13 6l6 6-6 6"/></svg></span>
                    </span>
                </a>
            <?php endforeach; ?>
        </div>
    </div>
</section>

<!-- Offer banner -->
<section class="section-tight">
    <div class="container">
        <?php
        // Offer band copy: banner text (Admin → Banners → offer band) over the live promo code (Admin → Promo codes).
        $ocHead = $ocSub = '';
        if ($offerCoupon) {
            $ocHead = $offerCoupon['discount_type'] === 'percentage'
                ? 'Flat ' . rtrim(rtrim(number_format((float)$offerCoupon['discount_value'], 2), '0'), '.') . '% OFF'
                : money($offerCoupon['discount_value']) . ' OFF';
            $ocSub = (float)$offerCoupon['min_order_amount'] > 0 ? 'On orders above ' . money($offerCoupon['min_order_amount']) : 'On your order';
            if ((float)$offerCoupon['max_discount_amount'] > 0) { $ocSub .= ' · save up to ' . money($offerCoupon['max_discount_amount']); }
            if ($offerCoupon['ends_at']) { $ocSub .= ' · ends ' . date('d M', strtotime($offerCoupon['ends_at'])); }
        }
        $offerEyebrow = trim((string)($offer['title'] ?? '')) ?: ($offerCoupon ? 'Limited Time Offer' : 'Complimentary Shipping');
        $offerHead    = trim((string)($offer['subtitle'] ?? '')) ?: ($offerCoupon ? $ocHead : 'Free delivery above ' . money($freeShipAbove));
        $offerSub     = $offerCoupon ? $ocSub : (cod_enabled() ? 'Across India · Cash on Delivery available' : 'Across India · tracked to your door');
        $offerImg     = !empty($offer['image_url']) && strpos((string)$offer['image_url'], 'placeholder.php') === false;
        ?>
        <a class="offer2 reveal" href="<?= e(link_href($offer['redirect_url'] ?? '')) ?>">
            <?php if ($offerImg): ?>
                <span class="offer-photo" data-parallax="0.06" style="background-image:url('<?= e(image_url($offer['image_url'], 'Offer', 9)) ?>')"></span>
            <?php endif; ?>
            <span class="offer-sparkles" aria-hidden="true"></span>
            <?= lx_mandala('offer-mandala') ?>
            <svg class="corner tl" viewBox="0 0 100 100" fill="none" stroke="currentColor" stroke-width="1.2"><path d="M10 50c18 0 30-12 30-30M20 60c26 0 44-18 44-44M8 80c40 0 68-28 68-68"/></svg>
            <svg class="corner br" viewBox="0 0 100 100" fill="none" stroke="currentColor" stroke-width="1.2"><path d="M10 50c18 0 30-12 30-30M20 60c26 0 44-18 44-44M8 80c40 0 68-28 68-68"/></svg>
            <div class="offer-copy">
                <span class="offer-eyebrow"><?= e($offerEyebrow) ?></span>
                <div class="offer-h"><?= e($offerHead) ?></div>
                <span class="offer-sub"><?= e($offerSub) ?></span>
                <?php if ($offerCoupon): ?>
                <span class="code-pill" data-copy="<?= e($offerCoupon['code']) ?>" role="button" tabindex="0">Use Code: <?= e($offerCoupon['code']) ?>
                    <svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="1.8"><rect x="8" y="8" width="12" height="12" rx="2"/><path d="M16 8V5a1 1 0 0 0-1-1H5a1 1 0 0 0-1 1v10a1 1 0 0 0 1 1h3"/></svg>
                </span>
                <span class="tc">*T&amp;C Apply · Tap the code to copy</span>
                <?php endif; ?>
            </div>
        </a>
    </div>
</section>

<!-- Best Sellers -->
<section class="section">
    <div class="container">
        <div class="section-head-row">
            <div>
                <span class="lx-eyebrow">Most loved</span>
                <h2>Best Sellers</h2>
            </div>
            <a class="link-more" href="<?= url('products/?sort=best') ?>">View All
                <svg viewBox="0 0 24 24" width="15" height="15" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="m9 6 6 6-6 6"/></svg>
            </a>
        </div>
        <?php if ($best): ?>
            <div class="product-grid">
                <?php foreach ($best as $p) { include __DIR__ . '/../includes/product-card.php'; } ?>
            </div>
        <?php else: ?>
            <div class="empty-state"><p>Best sellers coming soon.</p></div>
        <?php endif; ?>
    </div>
</section>

<!-- The Bridal Trousseau — dark editorial chapter -->
<section class="bridal" aria-labelledby="bridalTitle">
    <?= lx_mandala('bridal-mandala') ?>
    <div class="container bridal-inner">
        <div class="bridal-copy">
            <span class="lx-eyebrow">The Bridal Trousseau</span>
            <h2 id="bridalTitle" class="bridal-title" data-split-reveal>For moments that become <em>heirlooms</em></h2>
            <p>Banarasi brocades, Kanjeevaram silks and zari-rich weaves — handpicked for the bride, her mother and every celebration in between.</p>
            <ul class="bridal-points">
                <li><span>✦</span> Rich zari &amp; handloom textures</li>
                <?php if (cod_enabled()): ?><li><span>✦</span> Cash on Delivery across India</li><?php endif; ?>
                <li><span>✦</span> Help choosing on WhatsApp or by email</li>
            </ul>
            <div class="bridal-ctas">
                <a class="btn btn-gold btn-lux" href="<?= url('products/?category=wedding-sarees') ?>" data-magnetic>Explore the Wedding Edit</a>
                <a class="hero-link bridal-link" href="<?= url('products/?category=banarasi-sarees') ?>">Banarasi collection</a>
            </div>
        </div>
        <div class="bridal-art">
            <?php if ($bridal): ?>
                <?php foreach ($bridal as $i => $bp): ?>
                    <a class="bridal-frame bf-<?= $i + 1 ?>" href="<?= url('products/product-details.php?id=' . (int)$bp['id']) ?>" data-curtain data-parallax="<?= [0.05, -0.04, 0.08][$i] ?>">
                        <img src="<?= e(image_url($bp['primary_image'] ?? '', $bp['name'], (int)$bp['id'])) ?>" alt="<?= e($bp['name']) ?>" loading="lazy">
                        <span class="bf-cap"><?= e($bp['name']) ?><b><?= money($bp['selling_price']) ?></b></span>
                    </a>
                <?php endforeach; ?>
            <?php else: ?>
                <div class="bridal-monogram" data-curtain>
                    <?= lx_mandala('bm-mandala') ?>
                    <span class="bm-mark">A<em>R</em></span>
                    <span class="bm-sub">Bridal · AngResham</span>
                </div>
            <?php endif; ?>
        </div>
    </div>
</section>

<!-- The Art of the Loom -->
<section class="section lx-loom">
    <div class="container">
        <div class="section-head">
            <span class="lx-eyebrow">Heritage weaves of India</span>
            <h2>The Art of the <em>Loom</em></h2>
            <div class="zari"><i></i></div>
        </div>
        <div class="loom-grid">
            <?php foreach ($weaves as $k => $w): ?>
                <a class="loom-card loom--<?= e($w['tone']) ?> reveal" href="<?= url('search/?q=' . rawurlencode($w['name'])) ?>">
                    <?= lx_mandala('loom-mandala') ?>
                    <span class="loom-num">0<?= $k + 1 ?></span>
                    <span class="loom-body">
                        <span class="loom-region"><?= e($w['region']) ?></span>
                        <span class="loom-name"><?= e($w['name']) ?></span>
                        <span class="loom-text"><?= e($w['text']) ?></span>
                        <span class="loom-cta">Explore
                            <svg viewBox="0 0 24 24" width="15" height="15" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12h14M13 6l6 6-6 6"/></svg>
                        </span>
                    </span>
                </a>
            <?php endforeach; ?>
        </div>
    </div>
</section>

<!-- From the loom to your door — the journey -->
<section class="section journey" data-inview>
    <div class="container">
        <div class="section-head">
            <span class="lx-eyebrow">Our promise</span>
            <h2 data-split-reveal>From the loom to your <em>door</em></h2>
            <div class="zari"><i></i></div>
        </div>
        <ol class="journey-steps">
            <li style="--s:0">
                <span class="js-ico"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><path d="M4 4c4 2 4 6 4 9s0 5-2 7c5 0 8-3 8-8 3 1 4 3 4 3s1-9-6-12c0 0-2 3-5 3 0-2-2-3-5-3 1 1 2 2 3 2"/></svg></span>
                <b>Handpicked</b><span>Each saree is chosen for its weave, drape and finish.</span>
            </li>
            <li style="--s:1">
                <span class="js-ico"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><path d="M12 2 4 5v6c0 5 3.5 8 8 11 4.5-3 8-6 8-11V5z"/><path d="m9 12 2 2 4-4"/></svg></span>
                <b>Quality checked</b><span>Inspected by hand before it is packed.</span>
            </li>
            <li style="--s:2">
                <span class="js-ico"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><path d="M3 8 12 3l9 5-9 5z"/><path d="M3 8v8l9 5 9-5V8M12 13v8"/></svg></span>
                <b>Wrapped with care</b><span>Folded and packed to arrive just as it left us.</span>
            </li>
            <li style="--s:3">
                <span class="js-ico"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><path d="M1 6h13v10H1zM14 9h4l3 3v4h-7"/><circle cx="5.5" cy="18" r="1.8"/><circle cx="17.5" cy="18" r="1.8"/></svg></span>
                <b>Delivered &amp; tracked</b><span>Shipped across India with tracking to your door.</span>
            </li>
        </ol>
    </div>
</section>

<?php if ($patrons): ?>
<!-- Words from our patrons — real approved reviews -->
<section class="section patrons">
    <div class="container">
        <div class="section-head">
            <span class="lx-eyebrow">Words from our patrons</span>
            <h2 data-split-reveal>Draped in <em>AngResham</em></h2>
            <div class="zari"><i></i></div>
        </div>
        <div class="patron-rail">
            <?php foreach ($patrons as $r): ?>
                <figure class="patron-card reveal">
                    <span class="patron-quote" aria-hidden="true">“</span>
                    <?= stars_html((float)$r['rating'], 'stars stars-sm') ?>
                    <?php if (!empty($r['title'])): ?><b class="patron-title"><?= e($r['title']) ?></b><?php endif; ?>
                    <blockquote><?= e(mb_strimwidth((string)$r['body'], 0, 220, '…')) ?></blockquote>
                    <figcaption>
                        <span><?= e(reviewer_name((string)$r['full_name'])) ?> · Verified buyer</span>
                        <a href="<?= url('products/product-details.php?id=' . (int)$r['product_id']) ?>"><?= e($r['product_name']) ?></a>
                    </figcaption>
                </figure>
            <?php endforeach; ?>
        </div>
    </div>
</section>
<?php endif; ?>

<!-- Recently viewed (filled from this browser's history by commerce.js) -->
<section class="section-tight recent-block hide" data-recent data-current="0">
    <div class="container">
        <div class="section-head-row">
            <div>
                <span class="lx-eyebrow">Pick up where you left off</span>
                <h2>Recently Viewed</h2>
            </div>
            <?php include __DIR__ . '/../includes/rail-nav.php'; ?>
        </div>
        <div class="recent-rail" data-recent-grid></div>
    </div>
</section>

<!-- Trust strip -->
<section class="section-tight">
    <div class="container">
        <div class="trust-strip">
            <div class="trust-item">
                <span class="t-ico"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linejoin="round"><path d="M1 6h13v10H1zM14 9h4l3 3v4h-7"/><circle cx="5.5" cy="18" r="1.8"/><circle cx="17.5" cy="18" r="1.8"/></svg></span>
                <span class="t-txt"><b>Free Shipping</b><span>On orders above <?= money($freeShipAbove) ?></span></span>
            </div>
            <div class="trust-item">
                <span class="t-ico"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><rect x="2" y="6" width="20" height="12" rx="2"/><circle cx="12" cy="12" r="2.6"/><path d="M6 10v4M18 10v4"/></svg></span>
                <?php if (cod_enabled()): ?><span class="t-txt"><b>Cash on Delivery</b><span>Pay when it arrives</span></span>
                <?php else: ?><span class="t-txt"><b>Handpicked</b><span>Chosen for weave &amp; drape</span></span><?php endif; ?>
            </div>
            <div class="trust-item">
                <span class="t-ico"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><path d="M3 12a9 9 0 1 0 3-6.7L3 8"/><path d="M3 3v5h5"/></svg></span>
                <span class="t-txt"><b>Easy Returns</b><span>Within <?= (int)return_window_days() ?> days of delivery</span></span>
            </div>
            <div class="trust-item">
                <span class="t-ico"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linejoin="round"><path d="M12 2 4 5v6c0 5 3.5 8 8 11 4.5-3 8-6 8-11V5z"/><path d="m9 12 2 2 4-4"/></svg></span>
                <span class="t-txt"><b>Secure Payments</b><span>100% Safe &amp; Secure</span></span>
            </div>
        </div>
    </div>
</section>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
