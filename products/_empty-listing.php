<?php
/** AngResham — listing with nothing in it (shared by index.php + filter-products.php): says why, then offers sarees to carry on with. */
if (!defined('ROOT_PATH')) { require_once __DIR__ . '/../config/config.php'; }
$el_cat  = active_categories()[trim(is_string($_GET['category'] ?? null) ? $_GET['category'] : '')] ?? '';
$el_more = (bool)array_filter(array_intersect_key($_GET, array_flip(['fabric', 'color', 'occasion', 'min', 'max'])), fn($v) => trim((string)$v) !== '');
$el_new  = $el_cat !== '' && !$el_more;   // a category still waiting for its first saree, no filters chosen
?>
<div class="empty-ornate kb-empty">
    <div class="art">
        <svg viewBox="0 18 96 34" fill="none" stroke="currentColor" stroke-width="1.4" stroke-linejoin="round" aria-hidden="true">
            <path d="M48 20c3 9 3 15 0 24-3-9-3-15 0-24Z" fill="currentColor" stroke="none" opacity=".5"/>
            <path d="M48 46c-6-4-9-10-9-18 6 3 9 9 9 18Zm0 0c6-4 9-10 9-18-6 3-9 9-9 18Z" fill="currentColor" stroke="none" opacity=".7"/>
            <path d="M49 48C39 46 32 41 27 33c9-1 17 4 22 15Zm-2 0c10-2 17-7 22-15-9-1-17 4-22 15Z" fill="currentColor" stroke="none"/>
        </svg>
    </div>
    <h3><?= $el_new ? e($el_cat) . ' is being woven' : 'No sarees match this choice' ?></h3>
    <p><?= $el_new ? 'New pieces for this collection are on their way.' : 'Try fewer filters, or pick a collection below.' ?></p>
    <a href="<?= e(url('products/')) ?>" class="btn btn-primary"><?= $el_new ? 'See all sarees' : 'Clear all filters' ?></a>
</div>
<?php include ROOT_PATH . '/includes/keep-browsing.php'; unset($el_cat, $el_more, $el_new);
