<?php
/**
 * AngResham — AJAX endpoint for the listing.
 * page=1 (default): JSON {count, html (full grid or empty state), has_more, heading (page name + filter values, see listing_heading())}
 * page>1          : JSON {count, html (cards only, to append), has_more}
 */
require_once __DIR__ . '/../config/config.php';

[$tail, $params] = build_products_filter($_GET);
$page     = max(1, (int)($_GET['page'] ?? 1));
$total    = count_products($tail, $params);
$products = fetch_products($tail, $params, PRODUCTS_PER_PAGE, ($page - 1) * PRODUCTS_PER_PAGE);
$hasMore  = $total > $page * PRODUCTS_PER_PAGE;

ob_start();
$card_stock = true;
if ($page > 1) {
    foreach ($products as $p) { include __DIR__ . '/../includes/product-card.php'; }
} elseif ($products) {
    echo '<div class="product-grid">';
    foreach ($products as $p) { include __DIR__ . '/../includes/product-card.php'; }
    echo '</div>';
} else {
    include __DIR__ . '/_empty-listing.php';
}
$html = ob_get_clean();

json_out(['count' => $total, 'html' => $html, 'has_more' => $hasMore, 'page' => $page, 'heading' => listing_heading($_GET, $total)]);
