<?php
/** AngResham — Wishlist items endpoint.
 *  Returns JSON {count, html} of wishlist product cards.
 *  Logged-in: from DB. Guest: from ?ids=1,2,3 (localStorage).
 */
require_once __DIR__ . '/../config/config.php';

$user = current_user();
if ($user) {
    $items = fetch_products(
        "INNER JOIN wishlist w ON w.product_id = p.id
         WHERE w.user_id = ? AND p.status IN ('active','out_of_stock')
         ORDER BY w.created_at DESC",
        [$user['id']]
    );
} else {
    $ids = array_filter(array_map('intval', explode(',', $_GET['ids'] ?? '')));
    $items = products_by_ids($ids);
}

$card_context = 'wishlist';
ob_start();
if ($items) {
    echo '<div class="product-grid">';
    foreach ($items as $p) { include __DIR__ . '/../includes/product-card.php'; }
    echo '</div>';
}
$html = ob_get_clean();

json_out(['count' => count($items), 'html' => $html]);
