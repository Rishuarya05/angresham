<?php
/** AngResham — /llms.txt (short factual summary) and /llms-full.txt (?full=1: whole catalogue + policies) for AI assistants, served via .htaccess. */
require_once __DIR__ . '/config/config.php';
header('Content-Type: text/plain; charset=UTF-8');
$biz  = business_info();
$free = (int)get_setting('free_shipping_above', 1499);
$ship = (int)get_setting('shipping_charge', 79);
$p    = db()->query("SELECT COUNT(*) AS n, MIN(selling_price) AS lo, MAX(selling_price) AS hi FROM products WHERE status = 'active'")->fetch();
$cats = stocked_categories(db()->query("SELECT name, slug FROM categories WHERE status = 'active' ORDER BY sort_order, id")->fetchAll());

echo '# ' . $biz['brand'] . "\n\n";
echo '> ' . $biz['brand'] . " is an Indian online store for sarees. Prices are in Indian rupees and include all taxes. Delivery within India.\n\n";
echo "## Facts\n\n";
if ((int)$p['n'] > 0) { echo '- Sarees available now: ' . (int)$p['n'] . ', from ₹' . number_format((float)$p['lo']) . ' to ₹' . number_format((float)$p['hi']) . "\n"; }
echo '- Shipping: ₹' . number_format($ship) . ', free on orders of ₹' . number_format($free) . " or more\n";
echo '- Payment: ' . (cod_enabled() ? 'online or Cash on Delivery' : 'online only (UPI, cards, net banking); no Cash on Delivery') . "\n";
echo '- Returns and exchanges: see the policy page below' . "\n";
if ($biz['email'] !== '') { echo '- Contact: ' . $biz['email'] . ($biz['phone'] !== '' ? ', ' . $biz['phone'] : '') . "\n"; }
echo "\n## Shop\n\n- [All sarees](" . abs_url('products/') . ")\n";
foreach ($cats as $c) { echo '- [' . str_replace(['[', ']'], '', $c['name']) . '](' . abs_url(category_path((string)$c['slug'])) . ")\n"; }
echo "\n## Help and policies\n\n";
foreach (['legal/faq.php' => 'Frequently asked questions', 'legal/shipping-policy.php' => 'Shipping policy', 'legal/return-refund-policy.php' => 'Cancellation, return and refund policy',
          'legal/about.php' => 'About us', 'legal/contact.php' => 'Contact', 'legal/privacy-policy.php' => 'Privacy policy', 'legal/terms-conditions.php' => 'Terms and conditions', 'legal/cookie-policy.php' => 'Cookie policy'] as $u => $t) {
    echo '- [' . $t . '](' . abs_url($u) . ")\n";
}

// ---- /llms-full.txt: the whole catalogue and the key policies as plain text, for AI assistants ----
if (!empty($_GET['full'])) {
    echo "\n## Catalogue\n\n";
    foreach (fetch_products("WHERE p.status IN ('active','out_of_stock') ORDER BY p.category_id, p.id DESC", [], 2000) as $s) {
        $bits = array_filter([
            $s['category_name'] ?? '',
            $s['fabric'] ? 'fabric: ' . $s['fabric'] : '',
            $s['color'] ? 'colour: ' . $s['color'] : '',
            $s['occasion'] ? 'occasion: ' . $s['occasion'] : '',
            !empty($s['saree_length']) ? 'length: ' . rtrim(rtrim((string)$s['saree_length'], '0'), '.') . ' m' : '',
            (int)($s['blouse_piece_available'] ?? 0) === 1 ? 'blouse piece included' : '',
            '₹' . number_format((float)$s['selling_price']) . ((float)$s['mrp'] > (float)$s['selling_price'] ? ' (MRP ₹' . number_format((float)$s['mrp']) . ')' : ''),
            ($s['status'] === 'active' && (int)$s['stock_quantity'] > 0) ? 'in stock' : 'sold out',
        ]);
        echo '### [' . str_replace(['[', ']'], '', $s['name']) . '](' . abs_url(product_path((int)$s['id'], $s['slug'])) . ")\n";
        echo implode(' · ', $bits) . "\n";
        $d = trim(preg_replace('/\s+/', ' ', strip_tags((string)($s['description'] ?: $s['short_description']))));
        if ($d !== '') { echo mb_strimwidth($d, 0, 600, '…') . "\n"; }
        echo "\n";
    }
    echo "## Policies in short\n\n";
    echo '- Orders are packed within 1–2 business days; delivery takes about 3–5 business days to metro cities and 5–8 elsewhere in India.' . "\n";
    echo '- Orders can be cancelled until they are handed to the courier; online payments are refunded automatically to the original method (usually 5–7 working days).' . "\n";
    echo '- Returns / exchanges: within ' . (int)return_window_days() . ' days of delivery, on the terms in the policy: ' . abs_url('legal/return-refund-policy.php') . "\n";
    echo '- Prices are in Indian rupees and include taxes.' . "\n";
    if ($biz['legal_name'] !== '') { echo '- Seller: ' . $biz['legal_name'] . ($biz['address'] !== '' ? ', ' . preg_replace('/\s*\n\s*/', ', ', $biz['address']) : '') . ($biz['gstin'] !== '' ? ' (GSTIN ' . $biz['gstin'] . ')' : '') . "\n"; }
} else {
    echo "\n## More\n\n- [Full catalogue as text](" . abs_url('llms-full.txt') . ")\n- [Product feed](" . abs_url('feed/google.xml') . ")\n";
}
