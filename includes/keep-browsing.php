<?php
/**
 * AngResham — shown under "nothing found" on a listing or the search page, so it is never a dead end:
 * the categories that have sarees, then four sarees to carry on with. Expects nothing.
 */
if (!defined('ROOT_PATH')) { http_response_code(404); exit; }
$kb_picks = fetch_products("WHERE p.status = 'active' AND p.stock_quantity > 0 ORDER BY p.is_featured DESC, p.created_at DESC, p.id DESC", [], 4);
$kb_cats  = array_slice(array_filter(category_counts()), 0, 8, true);
if ($kb_cats): ?>
<nav class="kb-cats" aria-label="Browse by category">
    <?php foreach ($kb_cats as $kb_slug => $kb_n): ?>
        <a class="chip" href="<?= e(url(category_path((string)$kb_slug))) ?>"><?= e(active_categories()[$kb_slug] ?? $kb_slug) ?> <small><?= (int)$kb_n ?></small></a>
    <?php endforeach; ?>
</nav>
<?php endif; ?>
<?php if ($kb_picks): ?>
<div class="kb-head"><span class="lx-eyebrow">Meanwhile</span><h3>You may <em>love</em> these</h3></div>
<div class="product-grid">
    <?php foreach ($kb_picks as $p) { include __DIR__ . '/product-card.php'; } ?>
</div>
<?php endif;
unset($kb_picks, $kb_cats, $kb_slug, $kb_n);
