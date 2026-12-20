<?php
/** AngResham — Search Page */
require_once __DIR__ . '/../config/config.php';

$q = trim($_GET['q'] ?? '');
$results = $q !== '' ? search_products($q) : [];

$popular = $q === '' ? search_popular_terms() : [];   // only ones that find something

$page_title     = ($q !== '' ? 'Search: ' . $q : 'Search') . ' — AngResham';
$page_css       = [url('products/product.css'), url('search/search.css')];
$page_js        = [url('search/search.js')];
$active_nav     = 'shop';
$header_variant = 'back';
$body_class     = 'page-search';
require_once __DIR__ . '/../includes/header.php';

$ph_title   = $q !== '' ? 'Results for' : 'Find your';
$ph_accent  = $q !== '' ? '“' . $q . '”' : 'Drape';
$ph_eyebrow = 'Search the collection';
$ph_crumbs  = ['Search' => null];
$ph_compact = true;
include __DIR__ . '/../includes/page-hero.php';
?>

<section class="section search-page" style="padding-top:20px;">
    <div class="container">

        <!-- Search field + button -->
        <div class="search-row">
            <form class="search-field-lg" id="searchForm" action="<?= url('search/') ?>" method="get" role="search">
                <svg class="s-ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.2-3.2"/></svg>
                <input type="search" id="searchInput" name="q" value="<?= e($q) ?>" placeholder="Search for sarees, color, fabric, occasion…" aria-label="Search for sarees" autocomplete="off" data-type-hints <?= $q === '' ? 'autofocus' : '' ?>>
                <button type="button" id="clearSearch" class="s-clear <?= $q === '' ? 'hide' : '' ?>" aria-label="Clear search">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M6 6l12 12M18 6 6 18"/></svg>
                </button>
            </form>
            <button class="btn btn-primary search-go" id="searchGo" type="button">Search</button>
        </div>

        <!-- Suggestions (hidden once results show) -->
        <div id="suggestions" class="<?= $q !== '' ? 'hide' : '' ?>">
            <div class="suggest-block" id="recentBlock" style="display:none;">
                <div class="suggest-head">
                    <h2>
                        <span class="sh-ico"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/></svg></span>
                        Recent Searches
                    </h2>
                    <button type="button" id="clearRecent" class="link-btn">Clear all</button>
                </div>
                <div class="chip-wrap" id="recentChips"></div>
            </div>
            <?php if ($popular): ?><div class="suggest-block">
                <div class="suggest-head">
                    <h2>
                        <span class="sh-ico flame"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linejoin="round"><path d="M12 2.5c2.4 3 4.5 5.4 4.5 8.9a4.5 4.5 0 0 1-9 0c0-1.4.5-2.5 1.3-3.5.5 1.8 1.4 2.6 2.2 2.9-.5-3 .3-5.6 1-8.2Z"/></svg></span>
                        Popular Searches
                    </h2>
                </div>
                <div class="chip-wrap">
                    <?php foreach ($popular as $term): ?>
                        <button type="button" class="chip" data-term="<?= e($term) ?>">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.2-3.2"/></svg>
                            <?= e($term) ?>
                        </button>
                    <?php endforeach; ?>
                </div>
            </div><?php endif; ?>
        </div>

        <!-- Results header: query summary, product count, filter link -->
        <div id="searchState">
            <?php if ($q !== '' && $results): ?>
                <div class="results-head">
                    <div class="results-meta">
                        <p class="results-for">Showing results for “<span><?= e($q) ?></span>”</p>
                        <p class="results-count"><span id="resultCount"><?= count($results) ?></span> Products Found</p>
                    </div>
                    <a class="btn btn-ghost btn-sm filter-btn" href="<?= url('products/') ?>">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="M3 5h18l-7 8v5l-4 2v-7L3 5Z"/></svg>
                        Filter
                    </a>
                </div>
            <?php endif; ?>
        </div>

        <!-- Results -->
        <h2 class="sr-only">Search results</h2>
        <div id="searchResults">
            <?php if ($q !== ''): ?>
                <?php if ($results): $card_stock = true; ?>
                    <div class="product-grid">
                        <?php foreach ($results as $p) { include __DIR__ . '/../includes/product-card.php'; } ?>
                    </div>
                <?php else: ?>
                    <?php include __DIR__ . '/_empty-search.php'; ?>
                <?php endif; ?>
            <?php endif; ?>
        </div>
    </div>
</section>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
