<?php
/**
 * AngResham — Ornate page banner for storefront subpages (LUX layer).
 * Set before including (all optional except $ph_title):
 *   $ph_title    : main title text
 *   $ph_accent   : trailing word(s) shown in italic rose-gold (e.g. "Wishlist")
 *   $ph_eyebrow  : small caps line above the title
 *   $ph_sub      : subtitle line
 *   $ph_badge    : trusted raw HTML placed after the title (e.g. a live count chip)
 *   $ph_icon     : trusted raw SVG shown in a gold medallion
 *   $ph_crumbs   : [label => url|null] breadcrumb trail (Home is added automatically)
 *   $ph_compact  : bool — shorter banner for task pages (checkout, search, listing)
 *   $ph_petals   : bool — falling petals (default on; off on cart, checkout and order pages so nothing distracts there)
 * Variables are cleared after rendering so they never leak into the next include.
 */
if (!defined('ROOT_PATH')) { require_once __DIR__ . '/../config/config.php'; }

$ph_title   = $ph_title ?? '';
$ph_accent  = $ph_accent ?? '';
$ph_eyebrow = $ph_eyebrow ?? '';
$ph_sub     = $ph_sub ?? '';
$ph_badge   = $ph_badge ?? '';
$ph_icon    = $ph_icon ?? '';
$ph_crumbs  = $ph_crumbs ?? [];
$ph_compact = $ph_compact ?? false;
$ph_petals  = $ph_petals ?? true;
$ph_corner  = '<path d="M8 52c22 0 38-16 38-38M18 62c30 0 50-20 50-50M6 82c44 0 74-30 74-74"/>';
?>
<section class="lx-phero<?= $ph_compact ? ' lx-phero--compact' : '' ?>">
    <?php if ($ph_petals): ?><canvas class="lx-petals" data-density="<?= $ph_compact ? '0.35' : '0.6' ?>" aria-hidden="true"></canvas><?php endif; ?>
    <?= lx_mandala('lx-phero-mandala') ?>
    <svg class="lx-phero-corner tl" viewBox="0 0 100 100" fill="none" stroke="currentColor" stroke-width="1.2" aria-hidden="true"><?= $ph_corner ?></svg>
    <svg class="lx-phero-corner tr" viewBox="0 0 100 100" fill="none" stroke="currentColor" stroke-width="1.2" aria-hidden="true"><?= $ph_corner ?></svg>

    <?php
    if (empty($page_noindex) && http_response_code() !== 404) {        // the same trail for search engines
        $ph_list = [['@type' => 'ListItem', 'position' => 1, 'name' => 'Home', 'item' => abs_url('')]];
        foreach ($ph_crumbs as $ph_label => $ph_href) {
            $ph_item = ['@type' => 'ListItem', 'position' => count($ph_list) + 1, 'name' => html_entity_decode((string)$ph_label, ENT_QUOTES, 'UTF-8')];
            if ($ph_href) { $ph_item['item'] = preg_match('#^https?://#', (string)$ph_href) ? $ph_href : site_origin() . $ph_href; }
            $ph_list[] = $ph_item;
        }
        if (count($ph_list) > 1) {
            echo '<script type="application/ld+json"' . csp_nonce_attr() . '>' . json_encode(['@context' => 'https://schema.org', '@type' => 'BreadcrumbList', 'itemListElement' => $ph_list],
                JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) . '</script>';
        }
        unset($ph_list, $ph_item, $ph_label, $ph_href);
    }
    ?>
    <div class="container lx-phero-inner">
        <nav class="lx-crumbs" aria-label="Breadcrumb">
            <a href="<?= url('') ?>">Home</a>
            <?php foreach ($ph_crumbs as $label => $href): ?>
                <span class="sep" aria-hidden="true">✦</span>
                <?php if ($href): ?><a href="<?= e($href) ?>"><?= e($label) ?></a><?php else: ?><span aria-current="page"><?= e($label) ?></span><?php endif; ?>
            <?php endforeach; ?>
        </nav>

        <?php if ($ph_icon !== ''): ?>
            <span class="lx-phero-medal" aria-hidden="true"><?= $ph_icon ?></span>
        <?php endif; ?>

        <?php if ($ph_eyebrow !== ''): ?>
            <span class="lx-eyebrow"><?= e($ph_eyebrow) ?></span>
        <?php endif; ?>

        <h1 class="lx-phero-title">
            <?= e($ph_title) ?><?php if ($ph_accent !== ''): ?> <em><?= e($ph_accent) ?></em><?php endif; ?>
            <?= $ph_badge ?>
        </h1>

        <?php if ($ph_sub !== ''): ?>
            <p class="lx-phero-sub"><?= e($ph_sub) ?></p>
        <?php endif; ?>
        <div class="zari"><i></i></div>
    </div>
</section>
<?php
unset($ph_title, $ph_accent, $ph_eyebrow, $ph_sub, $ph_badge, $ph_icon, $ph_crumbs, $ph_compact, $ph_petals, $ph_corner);
