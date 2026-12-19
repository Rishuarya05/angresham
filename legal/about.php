<?php
/** AngResham — Our Story (linked as "Our Story" in the menu and footer). */
require_once __DIR__ . '/../config/config.php';

$page_title     = 'Our Story — AngResham, Sarees from Bhagalpur';
$page_desc      = 'AngResham is the saree house of Yasir Linen Fabrics, Bhagalpur, Bihar — handpicked Bhagalpuri linen, tussar silk and festive sarees, shipped across India.';
$page_css       = [url('legal/about.css')];
$active_nav     = '';
$header_variant = 'title';
$header_title   = 'Our Story';
require_once ROOT_PATH . '/includes/header.php';

$ph_title   = 'Our';
$ph_accent  = 'Story';
$ph_eyebrow = 'The art of tradition';
$ph_sub     = 'Woven with elegance — from the textile heart of Bhagalpur';
$ph_crumbs  = ['Our Story' => null];
$ph_icon    = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><path d="M4 4c5 0 8 3 8 8 0-5 3-8 8-8"/><path d="M4 12c5 0 8 3 8 8 0-5 3-8 8-8"/></svg>';
include ROOT_PATH . '/includes/page-hero.php';

$ic = [
    'linen'  => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><path d="M3 6h18M3 10h18M3 14h18M3 18h18"/><path d="M7 4v16M12 4v16M17 4v16" opacity=".55"/></svg>',
    'silk'   => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><path d="M4 18c3-8 6-12 8-12s5 4 8 12"/><path d="M7 18c2-5 3.5-7.5 5-7.5S15 13 17 18"/><circle cx="12" cy="4" r="1.2"/></svg>',
    'suit'   => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><path d="M8 3h8l4 4-3 2v12H7V9L4 7z"/><path d="M8 3l4 5 4-5"/></svg>',
    'heart'  => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linejoin="round"><path d="M12 20.5s-7.5-4.6-9.3-9.1C1.5 8.2 3.4 4.5 7 4.5c2.1 0 3.6 1.1 5 3 1.4-1.9 2.9-3 5-3 3.6 0 5.5 3.7 4.3 6.9-1.8 4.5-9.3 9.1-9.3 9.1Z"/></svg>',
    'globe'  => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round"><circle cx="12" cy="12" r="9"/><path d="M3 12h18M12 3c2.8 3 2.8 15 0 18M12 3c-2.8 3-2.8 15 0 18"/></svg>',
    'pin'    => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><path d="M12 21s-7-6.2-7-11.5A7 7 0 0 1 19 9.5C19 14.8 12 21 12 21Z"/><circle cx="12" cy="9.5" r="2.5"/></svg>',
];
?>

<!-- ============ Welcome ============ -->
<section class="section story-intro">
    <div class="container">
        <div class="story-grid">
            <div class="story-copy">
                <span class="lx-eyebrow">Our Story</span>
                <h2 data-split-reveal>The Art of Tradition, <em>Woven with Elegance</em></h2>
                <p class="story-lead">Welcome to <b>AngResham</b> — the saree house of <b>Yasir Linen Fabrics</b>, where tradition meets timeless elegance.</p>
                <p>Yasir Linen Fabrics is a manufacturer and supplier based in the textile-rich city of Bhagalpur, Bihar. AngResham is our online home for sarees: Bhagalpuri linen, tussar silk and sarees for every celebration, chosen by hand and sent straight to you. Our journey is inspired by the rich textile heritage of Bhagalpur and our passion for bringing traditional Indian fabrics closer to people who appreciate quality, beauty, and craftsmanship.</p>
                <p>We believe that every fabric tells a story. From the delicate texture of linen to the graceful charm of tussar silk, every AngResham saree is carefully selected to bring elegance to the moments that matter.</p>
                <span class="story-place"><?= $ic['pin'] ?> Bhagalpur, Bihar · AngResham by Yasir Linen Fabrics</span>
            </div>
            <figure class="story-quote" data-inview>
                <?= lx_mandala('story-mandala') ?>
                <span class="sq-mark" aria-hidden="true">“</span>
                <blockquote>Every fabric tells a story.</blockquote>
                <figcaption>From the delicate texture of linen to the graceful charm of tussar silk.</figcaption>
                <div class="zari"><i></i></div>
            </figure>
        </div>
    </div>
</section>

<!-- ============ Our Journey ============ -->
<section class="section story-journey">
    <div class="container">
        <div class="story-band" data-inview>
            <div class="sb-head">
                <span class="lx-eyebrow">Where it began</span>
                <h2 data-split-reveal>Our <em>Journey</em></h2>
            </div>
            <div class="sb-body">
                <p>At Yasir Linen Fabrics, our journey began with a simple vision — to make beautiful, quality sarees and fabrics accessible to customers who value traditional textiles and timeless designs.</p>
                <p>As a manufacturer and supplier, we work to bring together the beauty of traditional Indian fabrics and the preferences of today's customers. AngResham brings that work online, whether you are choosing a saree for everyday wear, festive occasions or a wedding.</p>
            </div>
        </div>
    </div>
</section>

<!-- ============ What We Offer ============ -->
<section class="section story-offer">
    <div class="container">
        <div class="section-head">
            <span class="lx-eyebrow">Our collections</span>
            <h2 data-split-reveal>What We <em>Offer</em></h2>
            <div class="zari"><i></i></div>
        </div>
        <div class="offer-grid">
            <article class="offer-card" data-inview>
                <span class="oc-num">01</span>
                <span class="oc-ic"><?= $ic['linen'] ?></span>
                <h3>Bhagalpuri Linen Sarees</h3>
                <p>Light, breathable sarees with beautiful textures and timeless appeal.</p>
            </article>
            <article class="offer-card" data-inview>
                <span class="oc-num">02</span>
                <span class="oc-ic"><?= $ic['silk'] ?></span>
                <h3>Tussar Silk Sarees</h3>
                <p>Bhagalpur's famous silk, known for its natural sheen and graceful drape.</p>
            </article>
            <article class="offer-card" data-inview>
                <span class="oc-num">03</span>
                <span class="oc-ic"><?= $ic['suit'] ?></span>
                <h3>Sarees for Every Occasion</h3>
                <p>Festive, party and bridal sarees, chosen piece by piece for the days you will remember.</p>
            </article>
        </div>
    </div>
</section>

<!-- ============ Promise & Vision ============ -->
<section class="section story-pv">
    <div class="container">
        <div class="pv-grid">
            <article class="pv-card" data-inview>
                <span class="pv-ic"><?= $ic['heart'] ?></span>
                <span class="lx-eyebrow">What you can count on</span>
                <h2>Our <em>Promise</em></h2>
                <p>At AngResham, we believe in building lasting relationships through quality products, customer satisfaction, and trust.</p>
                <p>Every customer is an important part of our journey. We are committed to offering beautiful sarees that celebrate Indian textile traditions while helping you create your own unique style.</p>
            </article>
            <article class="pv-card pv-dark" data-inview>
                <?= lx_mandala('pv-mandala') ?>
                <span class="pv-ic"><?= $ic['globe'] ?></span>
                <span class="lx-eyebrow">Where we are headed</span>
                <h2>Our <em>Vision</em></h2>
                <p>Our vision is to share the beauty of Bhagalpur's textile heritage with customers across India and beyond, making AngResham a trusted destination for elegant, traditional sarees.</p>
            </article>
        </div>
    </div>
</section>

<!-- ============ Signature ============ -->
<section class="story-sign">
    <div class="container">
        <div class="ss-inner" data-inview>
            <span class="ss-brand">AngResham · by Yasir Linen Fabrics</span>
            <p class="ss-line" data-split-reveal>Tradition in Every Thread, <em>Elegance in Every Drape.</em></p>
            <div class="ss-ctas">
                <a class="btn btn-gold" href="<?= url('products/') ?>">Explore the collection</a>
                <a class="btn ss-ghost" href="<?= url('legal/contact.php') ?>">Contact us</a>
            </div>
        </div>
    </div>
</section>

<?php require_once ROOT_PATH . '/includes/footer.php'; ?>
