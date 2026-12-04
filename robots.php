<?php
/** AngResham — robots.txt (served via .htaccess rewrite so the sitemap URL is always absolute). */
require_once __DIR__ . '/config/config.php';
header('Content-Type: text/plain; charset=UTF-8');
$base = rtrim(url(''), '/');
$private = ['admin/', 'cart/', 'checkout/', 'payment/', 'profile/', 'orders/', 'wishlist/', 'shipment/', 'config/', 'includes/', 'database/', 'logs/'];
echo "User-agent: *\n";
foreach ($private as $p) { echo 'Disallow: ' . $base . '/' . $p . "\n"; }
echo 'Disallow: ' . $base . "/search/?\n";
echo "\nSitemap: " . abs_url('sitemap.xml') . "\n";
