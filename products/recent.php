<?php
/** AngResham — Recently viewed (AJAX): product cards for ids remembered in this browser, in the given order. */
require_once __DIR__ . '/../config/config.php';

$ids = array_slice(array_values(array_unique(array_filter(array_map('intval', explode(',', (string)($_GET['ids'] ?? '')))))), 0, 12);
$products = array_values(array_filter(products_by_ids($ids), fn($p) => in_array($p['status'], ['active', 'out_of_stock'], true)));

ob_start();
foreach ($products as $p) { include __DIR__ . '/../includes/product-card.php'; }
json_out(['count' => count($products), 'html' => ob_get_clean()]);
