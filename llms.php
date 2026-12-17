<?php
/** AngResham — /llms.txt: a short factual summary of the store for AI assistants (served via .htaccess). */
require_once __DIR__ . '/config/config.php';
header('Content-Type: text/plain; charset=UTF-8');
$biz  = business_info();
$free = (int)get_setting('free_shipping_above', 1499);
$ship = (int)get_setting('shipping_charge', 79);
$p    = db()->query("SELECT COUNT(*) AS n, MIN(selling_price) AS lo, MAX(selling_price) AS hi FROM products WHERE status = 'active'")->fetch();
$cats = db()->query("SELECT name, slug FROM categories WHERE status = 'active' ORDER BY sort_order, id")->fetchAll();

echo '# ' . $biz['brand'] . "\n\n";
echo '> ' . $biz['brand'] . " is an Indian online store for sarees. Prices are in Indian rupees and include all taxes. Delivery within India.\n\n";
echo "## Facts\n\n";
if ((int)$p['n'] > 0) { echo '- Sarees available now: ' . (int)$p['n'] . ', from ₹' . number_format((float)$p['lo']) . ' to ₹' . number_format((float)$p['hi']) . "\n"; }
echo '- Shipping: ₹' . number_format($ship) . ', free on orders of ₹' . number_format($free) . " or more\n";
echo '- Payment: ' . (cod_enabled() ? 'online or Cash on Delivery' : 'online only (UPI, cards, net banking); no Cash on Delivery') . "\n";
echo '- Returns and exchanges: see the policy page below' . "\n";
if ($biz['email'] !== '') { echo '- Contact: ' . $biz['email'] . ($biz['phone'] !== '' ? ', ' . $biz['phone'] : '') . "\n"; }
echo "\n## Shop\n\n- [All sarees](" . abs_url('products/') . ")\n";
foreach ($cats as $c) { echo '- [' . str_replace(['[', ']'], '', $c['name']) . '](' . abs_url('products/?category=' . rawurlencode($c['slug'])) . ")\n"; }
echo "\n## Help and policies\n\n";
foreach (['legal/faq.php' => 'Frequently asked questions', 'legal/shipping-policy.php' => 'Shipping policy', 'legal/return-refund-policy.php' => 'Cancellation, return and refund policy',
          'legal/about.php' => 'About us', 'legal/contact.php' => 'Contact', 'legal/privacy-policy.php' => 'Privacy policy', 'legal/terms-conditions.php' => 'Terms and conditions'] as $u => $t) {
    echo '- [' . $t . '](' . abs_url($u) . ")\n";
}
