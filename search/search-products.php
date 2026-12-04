<?php
/** AngResham — AJAX search endpoint: returns JSON {count, html, query}. */
require_once __DIR__ . '/../config/config.php';

$q = trim($_GET['q'] ?? '');
$results = $q !== '' ? search_products($q) : [];

ob_start();
if ($q === '') {
    // empty handled client-side (suggestions shown)
} elseif ($results) {
    echo '<div class="product-grid">';
    foreach ($results as $p) { include __DIR__ . '/../includes/product-card.php'; }
    echo '</div>';
} else {
    include __DIR__ . '/_empty-search.php';
}
$html = ob_get_clean();

json_out(['count' => count($results), 'html' => $html, 'query' => $q]);
