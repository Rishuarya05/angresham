<?php
/** AngResham — Product Listing ("All Sarees") with filters + sort */
require_once __DIR__ . '/../config/config.php';

// A link to a category the store doesn't have (an old / demo link like ?category=wedding-sarees, a renamed
// or hidden category) used to open "All Sarees" with nothing in it. Send it to the matching live category,
// else a search for its words, else All Sarees — other filters (price, sort…) are kept.
$askedCat = trim((string)($_GET['category'] ?? ''));
if ($askedCat !== '' && !isset(active_categories()[$askedCat])) {
    $real = resolve_category_slug($askedCat);
    if ($real !== null) {
        redirect('products/?' . http_build_query(array_merge($_GET, ['category' => $real])));
    }
    $rest = $_GET; unset($rest['category'], $rest['page']);
    $dest = shop_path($askedCat);
    if ($dest === 'products/' && $rest) { $dest .= '?' . http_build_query($rest); }
    redirect($dest);
}

// A plain category link ("products/?category=silk" and nothing else) moves to its readable address /sarees/silk/
$onPretty = (bool)preg_match('#/sarees/[^/]+/?$#', (string)strtok($_SERVER['REQUEST_URI'] ?? '', '?'));
if ($askedCat !== '' && !$onPretty && array_keys(array_filter($_GET, fn($v) => $v !== '')) === ['category']
    && str_starts_with(category_path($askedCat), 'sarees/')) {
    redirect_permanent(category_path($askedCat));
}

[$tail, $params] = build_products_filter($_GET);
$total    = count_products($tail, $params);
$products = fetch_products($tail, $params, PRODUCTS_PER_PAGE);
$hasMore  = $total > count($products);

$categories = db()->query("SELECT name, slug, description FROM categories WHERE status='active' ORDER BY sort_order, id")->fetchAll();
$heading    = listing_heading($_GET, $total);   // the page is called what the link that opened it said
$fabrics    = product_distinct('fabric');
$colors     = product_distinct('color');
$occasions  = product_distinct('occasion');

$activeCat   = $_GET['category'] ?? '';
$activeSort  = $_GET['sort'] ?? 'latest';
$catName = '';
$catDesc = '';
foreach ($categories as $c) { if ($c['slug'] === $activeCat) { $catName = $c['name']; $catDesc = trim(strip_tags((string)($c['description'] ?? ''))); } }


$sortLabels = ['latest' => 'Latest', 'price_low' => 'Price: Low to High', 'price_high' => 'Price: High to Low', 'best' => 'Best Selling'];

// Each category gets its own search-result description and one canonical address (filters / sort don't make new pages)
$page_desc      = $catName
    ? ($catDesc !== '' ? mb_strimwidth(preg_replace('/\s+/', ' ', $catDesc), 0, 155, '…') : 'Shop ' . $catName . ' at AngResham — handpicked sarees from Bhagalpur with secure online payment and delivery across India.')
    : 'Shop all AngResham sarees — Bhagalpuri linen, tussar silk, festive and bridal sarees, handpicked and delivered across India.';
$page_canonical = abs_url($catName ? category_path($activeCat) : 'products/');
$page_title    = $heading['name'] . ' — AngResham';
$page_css      = [url('products/product.css')];
$page_js       = [url('products/product.js')];
$active_nav    = 'shop';
$header_variant = 'title';
$header_title   = $heading['name'];
require_once __DIR__ . '/../includes/header.php';

$ph_title   = $heading['title'];
$ph_accent  = $heading['accent'];
$ph_eyebrow = 'The AngResham Collection';
$ph_sub     = $heading['sub'];
$ph_crumbs  = $heading['all'] ? ['Shop' => null] : ['Shop' => url('products/'), $heading['name'] => null];
$ph_compact = true;
include __DIR__ . '/../includes/page-hero.php';
?>

<!-- Filter tiles -->
<div class="filter-bar">
    <div class="container">
        <div class="filter-tiles">
            <button class="filter-tile" type="button" data-open-filters>
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6"><rect x="4" y="4" width="7" height="7" rx="1.5"/><rect x="13" y="4" width="7" height="7" rx="1.5"/><rect x="4" y="13" width="7" height="7" rx="1.5"/><rect x="13" y="13" width="7" height="7" rx="1.5"/></svg>
                <span class="ft-label">Category</span><span class="ft-value" data-tile="category"><?= e($heading['tiles']['category']) ?></span>
            </button>
            <button class="filter-tile" type="button" data-open-filters>
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linejoin="round"><path d="M3 8l9-5 9 5-9 5-9-5Z"/><path d="M3 12l9 5 9-5M3 16l9 5 9-5"/></svg>
                <span class="ft-label">Fabric</span><span class="ft-value" data-tile="fabric"><?= e($heading['tiles']['fabric']) ?></span>
            </button>
            <button class="filter-tile" type="button" data-open-filters>
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><circle cx="12" cy="12" r="8"/><circle cx="12" cy="9" r="1.4" fill="currentColor"/><circle cx="9" cy="13" r="1.4" fill="currentColor"/><circle cx="15" cy="13" r="1.4" fill="currentColor"/></svg>
                <span class="ft-label">Color</span><span class="ft-value" data-tile="color"><?= e($heading['tiles']['color']) ?></span>
            </button>
            <button class="filter-tile" type="button" data-open-filters>
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linejoin="round"><path d="M12 3l2.2 4.5L19 8l-3.5 3.4.8 4.9L12 14l-4.3 2.3.8-4.9L5 8l4.8-.5L12 3Z"/></svg>
                <span class="ft-label">Occasion</span><span class="ft-value" data-tile="occasion"><?= e($heading['tiles']['occasion']) ?></span>
            </button>
            <button class="filter-tile" type="button" data-open-filters>
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6"><path d="M12 2v20M8 6h6a3 3 0 0 1 0 6H8m0 0h8" stroke-linecap="round"/></svg>
                <span class="ft-label">Price</span><span class="ft-value" data-tile="price"><?= e($heading['tiles']['price']) ?></span>
            </button>
        </div>
    </div>
</div>

<!-- Sort bar -->
<div class="sort-strip">
    <div class="container">
        <div class="sort-bar">
            <span class="sort-label">Sort by</span>
            <?php foreach ($sortLabels as $key => $label): ?>
                <button type="button" class="sort-pill <?= $activeSort === $key ? 'active' : '' ?>" data-sort="<?= $key ?>"><?= e($label) ?></button>
            <?php endforeach; ?>
        </div>
    </div>
</div>

<section class="section" style="padding-top:16px;">
    <div class="container">
        <h2 class="sr-only">Sarees in this collection</h2>
        <p class="result-count"><span id="resultCount"><?= $total ?></span> sarees found</p>
        <div id="productGrid">
            <?php if ($products): $card_stock = true; ?>
                <div class="product-grid">
                    <?php foreach ($products as $p) { include __DIR__ . '/../includes/product-card.php'; } ?>
                </div>
            <?php else: ?>
                <?php include __DIR__ . '/_empty-listing.php'; ?>
            <?php endif; ?>
        </div>
        <div class="load-more-wrap">
            <button type="button" class="btn btn-outline load-more<?= $hasMore ? '' : ' hide' ?>" id="loadMore" data-page="1">
                Load more sarees
            </button>
        </div>
    </div>
</section>

<!-- Filter drawer -->
<div class="filter-overlay" id="filterOverlay"></div>
<aside class="filter-drawer" id="filterDrawer" aria-hidden="true">
    <form id="filterForm" method="get" action="<?= url('products/') ?>">
        <div class="drawer-head">
            <h3>Filters</h3>
            <button type="button" class="icon-btn" id="closeFilters" aria-label="Close">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M6 6l12 12M18 6 6 18"/></svg>
            </button>
        </div>
        <div class="drawer-body">
            <div class="field"><label>Category</label>
                <select class="form-select" name="category">
                    <option value="">All Categories</option>
                    <?php foreach ($categories as $c): if ($activeCat !== $c['slug'] && array_filter(category_counts()) && empty(category_counts()[$c['slug']])) { continue; }   // nothing in it yet ?>
                        <option value="<?= e($c['slug']) ?>" <?= $activeCat===$c['slug']?'selected':'' ?>><?= e($c['name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="field"><label>Fabric</label>
                <select class="form-select" name="fabric">
                    <option value="">All Fabrics</option>
                    <?php foreach ($fabrics as $f): ?><option value="<?= e($f) ?>" <?= ($_GET['fabric']??'')===$f?'selected':'' ?>><?= e($f) ?></option><?php endforeach; ?>
                </select>
            </div>
            <div class="field"><label>Color</label>
                <select class="form-select" name="color">
                    <option value="">All Colors</option>
                    <?php foreach ($colors as $col): ?><option value="<?= e($col) ?>" <?= ($_GET['color']??'')===$col?'selected':'' ?>><?= e($col) ?></option><?php endforeach; ?>
                </select>
            </div>
            <div class="field"><label>Occasion</label>
                <select class="form-select" name="occasion">
                    <option value="">All Occasions</option>
                    <?php foreach ($occasions as $o): ?><option value="<?= e($o) ?>" <?= ($_GET['occasion']??'')===$o?'selected':'' ?>><?= e($o) ?></option><?php endforeach; ?>
                </select>
            </div>
            <div class="field"><label>Price Range</label>
                <div class="field-grid-2">
                    <input class="form-input" type="number" name="min" placeholder="Min ₹" min="0" value="<?= e($_GET['min']??'') ?>">
                    <input class="form-input" type="number" name="max" placeholder="Max ₹" min="0" value="<?= e($_GET['max']??'') ?>">
                </div>
            </div>
            <input type="hidden" name="sort" id="filterSort" value="<?= e($activeSort) ?>">
        </div>
        <div class="drawer-foot">
            <a href="<?= url('products/') ?>" class="btn btn-outline btn-block">Clear</a>
            <button type="submit" class="btn btn-primary btn-block">Apply Filters</button>
        </div>
    </form>
</aside>

<!-- hidden sort select kept for JS state -->
<select id="sortSelect" class="hide" aria-hidden="true">
    <?php foreach ($sortLabels as $key => $label): ?>
        <option value="<?= $key ?>" <?= $activeSort===$key?'selected':'' ?>><?= e($label) ?></option>
    <?php endforeach; ?>
</select>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
