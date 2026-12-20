<?php
/**
 * AngResham — Google Merchant Center product feed (served as /feed/google.xml through .htaccess).
 * Add this address in Merchant Center → Products → Feeds → "Scheduled fetch" for free listings
 * and Shopping. Only live sarees with a real photo are listed (Google rejects placeholder images).
 */
require_once __DIR__ . '/config/config.php';
header('Content-Type: application/xml; charset=UTF-8');
header('X-Robots-Tag: noindex');

$x     = fn($v) => htmlspecialchars(trim(preg_replace('/\s+/', ' ', strip_tags((string)$v))), ENT_XML1 | ENT_QUOTES, 'UTF-8');
$abs   = fn(string $p) => preg_match('#^https?://#', $p) ? $p : abs_url(image_rel_path($p));
$brand = business_info()['brand'];

$rows = fetch_products("WHERE p.status IN ('active','out_of_stock') ORDER BY p.id DESC", [], 5000);
$imgs = db()->prepare("SELECT image_url FROM product_images WHERE product_id = ? AND status = 'active' ORDER BY is_primary DESC, sort_order, id LIMIT 10");

echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
echo '<rss version="2.0" xmlns:g="http://base.google.com/ns/1.0"><channel>' . "\n";
echo '<title>' . $x($brand) . ' sarees</title><link>' . $x(abs_url('')) . '</link><description>' . $x($brand . ' product feed') . '</description>' . "\n";

foreach ($rows as $p) {
    $imgs->execute([(int)$p['id']]);
    $photos = array_values(array_filter(array_map('photo_or_none', $imgs->fetchAll(PDO::FETCH_COLUMN))));
    if (!$photos) { continue; }
    $inStock = $p['status'] === 'active' && (int)$p['stock_quantity'] > 0;
    $mrp     = (float)$p['mrp'];
    $sell    = (float)$p['selling_price'];
    $desc    = trim(strip_tags((string)($p['description'] ?: $p['short_description'] ?: $p['name'])));

    echo "<item>\n";
    echo '  <g:id>' . $x($p['sku'] ?: 'AR-' . $p['id']) . "</g:id>\n";
    echo '  <g:title>' . $x(mb_substr((string)$p['name'], 0, 150)) . "</g:title>\n";
    echo '  <g:description>' . $x(mb_substr($desc, 0, 5000)) . "</g:description>\n";
    echo '  <g:link>' . $x(abs_url(product_path((int)$p['id'], $p['slug']))) . "</g:link>\n";
    echo '  <g:image_link>' . $x($abs($photos[0])) . "</g:image_link>\n";
    foreach (array_slice($photos, 1) as $more) { echo '  <g:additional_image_link>' . $x($abs($more)) . "</g:additional_image_link>\n"; }
    if ($mrp > $sell + 0.009) {
        echo '  <g:price>' . number_format($mrp, 2, '.', '') . " INR</g:price>\n";
        echo '  <g:sale_price>' . number_format($sell, 2, '.', '') . " INR</g:sale_price>\n";
    } else {
        echo '  <g:price>' . number_format($sell, 2, '.', '') . " INR</g:price>\n";
    }
    echo '  <g:availability>' . ($inStock ? 'in_stock' : 'out_of_stock') . "</g:availability>\n";
    echo '  <g:condition>new</g:condition>' . "\n";
    echo '  <g:brand>' . $x($brand) . "</g:brand>\n";
    echo '  <g:identifier_exists>no</g:identifier_exists>' . "\n";
    echo '  <g:google_product_category>' . $x('Apparel & Accessories > Clothing > Traditional & Ceremonial Clothing > Saris & Lehengas') . "</g:google_product_category>\n";
    if (!empty($p['category_name'])) { echo '  <g:product_type>' . $x('Sarees > ' . $p['category_name']) . "</g:product_type>\n"; }
    echo '  <g:gender>female</g:gender>' . "\n";
    echo '  <g:age_group>adult</g:age_group>' . "\n";
    if (!empty($p['color']))  { echo '  <g:color>' . $x($p['color']) . "</g:color>\n"; }
    if (!empty($p['fabric'])) { echo '  <g:material>' . $x($p['fabric']) . "</g:material>\n"; }
    echo "</item>\n";
}
echo "</channel></rss>\n";
