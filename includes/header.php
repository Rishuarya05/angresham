<?php
/**
 * AngResham — Page <head> + opening layout.
 * A page may define before including:
 *   $page_title, $page_desc, $page_css (array of URLs), $body_class, $active_nav
 */
if (!defined('ROOT_PATH')) {
    require_once __DIR__ . '/../config/config.php';
}
$page_title = $page_title ?? SITE_NAME . ' — ' . SITE_TAGLINE;
$page_desc  = $page_desc ?? 'AngResham — premium handpicked sarees. Silk, Banarasi, Wedding, Party & Daily wear.';
$page_css   = $page_css ?? [];
$body_class = $body_class ?? '';
$active_nav = $active_nav ?? '';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, minimum-scale=1, maximum-scale=1, user-scalable=no, viewport-fit=cover">
    <script src="<?= asset('js/no-zoom.js') ?>" defer></script>
    <script src="<?= asset('js/actions.js') ?>" defer></script>
    <meta name="theme-color" content="#FBF6EE">
    <meta name="description" content="<?= e($page_desc) ?>">
    <meta name="csrf" content="<?= e(csrf_token()) ?>">
    <script<?= csp_nonce_attr() ?>>/* attach the CSRF token to every same-site POST made by the store's scripts */(function(){var m=document.querySelector('meta[name="csrf"]');if(!m||!window.fetch)return;var tok=m.content,f=window.fetch;window.fetch=function(u,o){try{o=o||{};var meth=String(o.method||'GET').toUpperCase(),s=typeof u==='string'?u:(u&&u.url)||'';if(meth==='POST'&&(s.charAt(0)==='/'||s.indexOf(location.origin)===0)){var h=new Headers(o.headers||{});if(!h.has('X-CSRF-Token'))h.set('X-CSRF-Token',tok);o.headers=h;}}catch(e){}return f.call(this,u,o);};})();</script>
    <title><?= e($page_title) ?></title>
<?php
    // Share previews + canonical URL. Pages may set $page_image (absolute URL), $page_image_size ([width, height, type]),
    // $page_image_alt, $page_type, $page_jsonld, $page_noindex.
    $ag_reqPath   = strtok($_SERVER['REQUEST_URI'] ?? '/', '?');
    $ag_query     = [];
    foreach (['id', 'category', 'q'] as $k) { if (isset($_GET[$k]) && $_GET[$k] !== '') { $ag_query[$k] = $_GET[$k]; } }
    // Share image: the page's own photo, else the brand card (WhatsApp / Facebook can't show SVG images)
    if (empty($page_image) || preg_match('/\.svg(\?|$)/i', (string)$page_image)) { $page_image = abs_url('assets/images/og-default.png'); $page_image_size = [1200, 630, 'image/png']; }
    $ag_canonical = !empty($page_canonical) ? (string)$page_canonical   // pages with a readable address (products, categories) name it
        : site_origin() . $ag_reqPath . ($ag_query ? '?' . http_build_query($ag_query) : '');
    $ag_private   = (bool)preg_match('#/(cart|checkout|payment|profile|orders|wishlist)/#', $ag_reqPath) || !empty($page_noindex) || http_response_code() === 404;
?>
    <link rel="canonical" href="<?= e($ag_canonical) ?>">
<?php if ($ag_private): ?>
    <meta name="robots" content="noindex, follow">
<?php endif; ?>
<?php if (($ag_gsc = (string)get_setting('google_site_verification', '')) !== ''): ?>
    <meta name="google-site-verification" content="<?= e($ag_gsc) ?>">
<?php endif; ?>
    <meta property="og:site_name" content="AngResham">
    <meta property="og:type" content="<?= e($page_type ?? 'website') ?>">
    <meta property="og:title" content="<?= e($page_title) ?>">
    <meta property="og:description" content="<?= e($page_desc) ?>">
    <meta property="og:url" content="<?= e($ag_canonical) ?>">
<?php if (!empty($page_image)): ?>
    <meta property="og:image" content="<?= e($page_image) ?>">
<?php if (!empty($page_image_size)): /* with the size, the very first share already shows the picture */ ?>
    <meta property="og:image:width" content="<?= (int)$page_image_size[0] ?>">
    <meta property="og:image:height" content="<?= (int)$page_image_size[1] ?>">
    <meta property="og:image:type" content="<?= e($page_image_size[2]) ?>">
<?php endif; ?>
<?php if (!empty($page_image_alt)): ?>
    <meta property="og:image:alt" content="<?= e($page_image_alt) ?>">
<?php endif; ?>
    <meta name="twitter:card" content="summary_large_image">
    <meta name="twitter:image" content="<?= e($page_image) ?>">
<?php else: ?>
    <meta name="twitter:card" content="summary">
<?php endif; ?>
    <meta name="twitter:title" content="<?= e($page_title) ?>">
    <meta name="twitter:description" content="<?= e($page_desc) ?>">
    <link rel="icon" href="<?= asset('images/favicon.svg') ?>" type="image/svg+xml">
    <link rel="icon" href="<?= asset('images/icon-32.png') ?>" type="image/png" sizes="32x32">
    <link rel="apple-touch-icon" href="<?= asset('images/icon-180.png') ?>" sizes="180x180">
    <link rel="manifest" href="<?= url('manifest.php') ?>">
<?php if (!empty($page_jsonld)): ?>
    <script type="application/ld+json"<?= csp_nonce_attr() ?>><?= json_encode($page_jsonld, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?></script>
<?php endif; ?>

<?php if (!empty($page_preload_image)): ?>
    <link rel="preload" as="image" href="<?= e($page_preload_image) ?>" fetchpriority="high">
<?php endif; ?>
    <link rel="preload" href="<?= asset('fonts/jost-latin.woff2') ?>" as="font" type="font/woff2" crossorigin>
    <link rel="preload" href="<?= asset('fonts/cormorant-garamond-latin.woff2') ?>" as="font" type="font/woff2" crossorigin>
    <link rel="stylesheet" href="<?= asset('css/fonts.css') ?>">

    <?php /* Live site: the five global stylesheets arrive as two combined, minified files (css_bundle()).
             The order matters and stays the same: base → page CSS → lux → couture → mobile. */ ?>
    <?= css_bundle(['main.css', 'components.css']) ?>
    <?php foreach ($page_css as $css): ?>
        <link rel="stylesheet" href="<?= e(with_version($css)) ?>">
    <?php endforeach; ?>
    <?= css_bundle(['lux.css', 'couture.css', 'mobile.css']) ?>

    <script<?= csp_nonce_attr() ?>>
        document.documentElement.classList.add('js');
        window.AG_BASE = "<?= e(rtrim(BASE_URL, '/')) ?>";
        window.AG_HINTS = <?= json_encode(search_hint_words(), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?>;   // words the search box types by itself
        /* a photo that can't be loaded becomes the store's placeholder, never a broken-image icon */
        document.addEventListener('error', function (e) {
            var i = e.target;
            if (!i || i.tagName !== 'IMG' || (i.currentSrc || i.src).indexOf('/assets/uploads/') < 0) return;
            i.removeAttribute('srcset');
            i.src = window.AG_BASE + '/assets/images/placeholder.php?name=' + encodeURIComponent((i.alt || 'AngResham').split(' — ')[0]);
        }, true);
        try { if (sessionStorage.getItem('ag_intro')) { document.documentElement.classList.add('no-intro'); }<?= ($active_nav ?? '') !== 'home' ? " else { sessionStorage.setItem('ag_intro', '1'); }" : '' ?> } catch (e) {}
    </script>
</head>
<body class="<?= e($body_class) ?>"
      data-auth="<?= is_logged_in() ? '1' : '0' ?>"
      data-cart-count="<?= cart_count() ?>"
      data-wish-count="<?= wishlist_count() ?>"
<?php if (is_logged_in()): $ag_mirror = account_mirror(); ?>
      data-mirror-cart="<?= e(json_encode($ag_mirror['cart'])) ?>"
      data-mirror-wish="<?= e(json_encode($ag_mirror['wish'])) ?>"
<?php endif; ?>
      data-active="<?= e($active_nav) ?>">

<?php if (($active_nav ?? '') === 'home'): /* welcome curtain: only when a visit starts on the homepage, never in front of a product or checkout */ ?>
<div class="lx-intro" aria-hidden="true" data-tap-done>
    <div class="lx-intro-inner">
        <svg class="lx-intro-lotus" viewBox="0 0 48 30" fill="none" stroke="currentColor" stroke-width=".7" stroke-linejoin="round">
            <path d="M24 2c2.2 6.5 2.2 11 0 17-2.2-6-2.2-10.5 0-17Z"/>
            <path d="M24 19c-4.2-3-6.4-7.2-6.4-12.6 4.2 2 6.6 6.4 6.4 12.6Zm0 0c4.2-3 6.4-7.2 6.4-12.6-4.2 2-6.6 6.4-6.4 12.6Z"/>
            <path d="M24.2 20.5C18 19.4 13.8 16 10.6 10.6c6.4-1 11.6 2.4 13.6 9.9Zm-.4 0C30 19.4 34.2 16 37.4 10.6c-6.4-1-11.6 2.4-13.6 9.9Z"/>
        </svg>
        <div class="lx-intro-mark">Ang<em>Resham</em></div>
        <div class="lx-intro-line"><span></span></div>
        <div class="lx-intro-tag">Weaving Elegance</div>
    </div>
</div>
<?php endif; ?>

<?php include __DIR__ . '/navbar.php'; ?>

<main class="site-main">
