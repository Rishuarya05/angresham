<?php
/** AngResham — XML sitemap of public pages, categories and live products (served as /sitemap.xml). */
require_once __DIR__ . '/config/config.php';
header('Content-Type: application/xml; charset=UTF-8');

$urls = [
    ['', null, '1.0'],
    ['products/', null, '0.9'],
    ['legal/about.php', null, '0.4'],
    ['legal/contact.php', null, '0.4'],
    ['legal/faq.php', null, '0.4'],
    ['legal/shipping-policy.php', null, '0.3'],
    ['legal/return-refund-policy.php', null, '0.3'],
    ['legal/privacy-policy.php', null, '0.2'],
    ['legal/terms-conditions.php', null, '0.2'],
    ['legal/cookie-policy.php', null, '0.2'],
];
foreach (stocked_categories(db()->query("SELECT slug, updated_at FROM categories WHERE status = 'active' ORDER BY sort_order, id")->fetchAll()) as $c) {
    $urls[] = [category_path($c['slug']), $c['updated_at'], '0.8'];
}
foreach (db()->query("SELECT id, slug, updated_at FROM products WHERE status IN ('active','out_of_stock') ORDER BY id DESC LIMIT 5000") as $p) {
    $urls[] = [product_path((int)$p['id'], $p['slug']), $p['updated_at'], '0.7'];
}

echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
echo '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
foreach ($urls as [$path, $mod, $prio]) {
    echo '  <url><loc>' . htmlspecialchars(abs_url($path), ENT_XML1) . '</loc>';
    if ($mod) { echo '<lastmod>' . date('Y-m-d', strtotime($mod)) . '</lastmod>'; }
    echo '<priority>' . $prio . '</priority></url>' . "\n";
}
echo '</urlset>' . "\n";
