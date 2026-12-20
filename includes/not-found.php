<?php
/**
 * AngResham — Branded "not found" page. Set $nf_title / $nf_message (optional) before including.
 * Sends HTTP 404 and renders the full storefront shell.
 */
if (!defined('ROOT_PATH')) { require_once __DIR__ . '/../config/config.php'; }

$nf_title   = $nf_title ?? 'This page has wandered off';
$nf_message = $nf_message ?? 'The page you were looking for has moved, sold out, or never existed. Let us help you find something beautiful instead.';

if (!headers_sent()) { http_response_code(404); }
$page_title     = $nf_title . ' — AngResham';
$page_css       = [];
$header_variant = 'back';
$active_nav     = '';
require ROOT_PATH . '/includes/header.php';
?>
<section class="lx-phero nf-hero">
    <canvas class="lx-petals" data-density="0.6" aria-hidden="true"></canvas>
    <?= lx_mandala('lx-phero-mandala') ?>
    <div class="container lx-phero-inner">
        <span class="nf-code" aria-hidden="true">4<span><?= lx_lotus('nf-lotus') ?></span>4</span>
        <span class="lx-eyebrow">Lost in the weave</span>
        <h1 class="lx-phero-title"><?= e($nf_title) ?></h1>
        <p class="lx-phero-sub"><?= e($nf_message) ?></p>
        <div class="zari"><i></i></div>
        <div class="nf-actions">
            <a class="btn btn-primary btn-lux" href="<?= url('products/') ?>">Explore Sarees</a>
            <a class="btn btn-outline" href="<?= url('') ?>">Back to Home</a>
        </div>
        <form class="nf-search" action="<?= url('search/') ?>" method="get" role="search">
            <input type="search" name="q" placeholder="Search for silk, Banarasi, wedding…" aria-label="Search sarees" data-type-hints>
            <button class="btn btn-primary btn-sm" type="submit">Search</button>
        </form>
    </div>
</section>
<?php require ROOT_PATH . '/includes/footer.php'; ?>
