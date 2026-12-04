<?php
/** AngResham — Search-as-you-type suggestions (AJAX): top matches as compact JSON. */
require_once __DIR__ . '/../config/config.php';

$q = trim((string)($_GET['q'] ?? ''));
if (mb_strlen($q) < 2) { json_out(['items' => []]); }

$out = [];
foreach (array_slice(search_products($q), 0, 6) as $p) {
    $out[] = [
        'name'  => $p['name'],
        'price' => money($p['selling_price']),
        'mrp'   => (float)$p['mrp'] > (float)$p['selling_price'] ? money($p['mrp']) : '',
        'image' => image_url($p['primary_image'] ?? '', $p['name'], (int)$p['id']),
        'url'   => url('products/product-details.php?id=' . (int)$p['id']),
        'cat'   => $p['category_name'] ?? '',
    ];
}
json_out(['items' => $out, 'all' => url('search/?q=' . rawurlencode($q))]);
