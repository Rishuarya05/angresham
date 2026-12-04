<?php
/**
 * AngResham — Demo catalogue seeder.
 *
 *   php database/seed-demo.php            add the 24 demo sarees, or bring existing ones up to date — safe to run again
 *   php database/seed-demo.php --remove   remove every demo saree (the photo files are kept)
 *
 * Every demo saree shows a real photo from assets/images/sarees/ and has an SKU starting with DEMO-
 * so it can be told apart from real stock. Re-running refreshes the details and photo of demo sarees
 * that already exist (their stock and status are left alone) and repoints old test-order lines at the photo.
 * Categories receive a photo only when they have none of their own (or still show the old generated artwork).
 */
if (PHP_SAPI !== 'cli') { http_response_code(403); exit('Run from the command line.'); }
$_SERVER['DOCUMENT_ROOT'] = $_SERVER['DOCUMENT_ROOT'] ?? '';
require_once __DIR__ . '/../config/config.php';

$REL     = 'assets/images/sarees';
$OLD_REL = 'assets/images/demo';   // generated SVG artwork used by earlier versions of this seeder

/* --------------------------------------------------------------------------
 * Catalogue — [category slug, name, fabric, colour, occasion, mrp, price, stock, featured, photo, short]
 * ------------------------------------------------------------------------ */
$catalogue = [
    ['silk-sarees', 'Magenta Silk Saree with Zari Border', 'Soft Silk', 'Magenta', 'Festive', 8999, 7499, 6, 1, 'magenta-silk-zari-border.jpg', 'Rich magenta soft silk framed by a wide gold zari border, styled with a matching embroidered blouse.'],
    ['silk-sarees', 'Mango Yellow Kanjivaram Silk Saree', 'Kanjivaram Silk', 'Mango Yellow & Pink', 'Festive', 18999, 15499, 5, 0, 'mango-yellow-kanjivaram-silk.jpg', 'Classic Kanjivaram in mango yellow with broad pink and green zari borders and a contrast pallu.'],
    ['silk-sarees', 'Teal & Navy Half-and-Half Silk Saree', 'Art Silk', 'Teal & Navy', 'Party', 6999, 5499, 9, 0, 'teal-navy-half-half-silk.jpg', 'A teal-and-navy half-and-half silk saree edged with a gold embroidered border and tassels.'],
    ['silk-sarees', 'Plum Silk Saree with Sequin Border', 'Soft Silk', 'Plum', 'Festive', 6499, 4999, 3, 0, 'plum-silk-sequin-border.jpg', 'Deep plum silk with a shimmering gold sequin border, styled with an ivory embroidered blouse.'],
    ['cotton-sarees', 'Red Chanderi Buti Saree', 'Chanderi Silk Cotton', 'Red', 'Festive', 3499, 2799, 14, 0, 'red-chanderi-buti.jpg', 'Sheer red Chanderi scattered with tiny gold buti and finished with a slim zari border.'],
    ['cotton-sarees', 'Ivory Kasavu Saree', 'Kasavu Cotton', 'Ivory & Gold', 'Puja', 3999, 3199, 10, 0, 'ivory-kasavu.jpg', 'Ivory Kerala-style kasavu with a gold zari border and pallu — timeless for festivals and puja.'],
    ['cotton-sarees', 'Handloom Cotton Checks Saree', 'Handloom Cotton', 'Red, Orange & Black', 'Daily', 2499, 1899, 0, 0, 'handloom-cotton-checks.jpg', 'Bold red, orange and black checks on breathable handloom cotton.'],
    ['banarasi-sarees', 'Rose Pink Banarasi Katan Silk Saree', 'Katan Silk', 'Rose Pink', 'Wedding', 19999, 16499, 4, 1, 'rose-pink-banarasi-katan-silk.jpg', 'Rose pink katan silk woven all over with gold zari motifs and a rich Banarasi pallu.'],
    ['banarasi-sarees', 'Lilac Banarasi Tissue Silk Saree', 'Tissue Silk', 'Lilac', 'Festive', 9999, 8299, 7, 0, 'lilac-banarasi-tissue-silk.jpg', 'Luminous lilac tissue silk with a soft gold zari weave and a shimmering pallu.'],
    ['banarasi-sarees', 'Teal Banarasi Satin Silk Saree', 'Satin Silk', 'Teal', 'Festive', 11999, 9999, 6, 1, 'teal-banarasi-satin-silk.jpg', 'Liquid teal satin silk with a fine Banarasi zari border.'],
    ['banarasi-sarees', 'Mauve Tissue Silk Saree with Lace Border', 'Tissue Silk', 'Mauve', 'Party', 7999, 6499, 8, 0, 'mauve-tissue-silk-lace-border.jpg', 'Mauve tissue silk with a delicate scalloped lace border, styled with a sleeveless blouse.'],
    ['wedding-sarees', 'Pastel Gold Bridal Kanjivaram Saree', 'Kanjivaram Silk', 'Pastel Gold & Sea Green', 'Wedding', 32999, 27999, 2, 1, 'pastel-gold-bridal-kanjivaram.jpg', 'A bridal Kanjivaram in pastel gold and sea green, woven with pink and teal zari borders.'],
    ['wedding-sarees', 'Dusty Rose Embroidered Silk Saree', 'Silk', 'Dusty Rose', 'Wedding', 24999, 20999, 3, 1, 'dusty-rose-embroidered-silk.jpg', 'Dusty rose silk with heavy gold embroidery on the border, pallu and blouse.'],
    ['wedding-sarees', 'Crimson Floral Embroidered Saree', 'Silk Georgette', 'Crimson Red', 'Wedding', 15999, 12999, 6, 0, 'crimson-floral-embroidered.jpg', 'Crimson silk georgette with floral thread embroidery along the border and pallu.'],
    ['wedding-sarees', 'Lavender Floral Embroidered Net Saree', 'Net', 'Lavender', 'Reception', 18999, 15999, 4, 0, 'lavender-floral-embroidered-net.jpg', 'Lavender net covered in floral embroidery and sequins — made for receptions and sangeet nights.'],
    ['party-wear', 'Black Satin Saree with Embellished Belt', 'Satin', 'Black', 'Cocktail', 8999, 6999, 9, 1, 'black-satin-embellished-belt.jpg', 'Glossy black satin cinched with a silver embellished belt, styled with a sleeveless blouse.'],
    ['party-wear', 'Blush Ombre Satin Saree', 'Satin Silk', 'Ivory to Blush Pink', 'Party', 7499, 5999, 11, 0, 'blush-ombre-satin.jpg', 'Satin that fades from ivory to blush pink, edged with an embellished border.'],
    ['party-wear', 'Powder Blue Sequinned Saree', 'Georgette', 'Powder Blue', 'Party', 8499, 6799, 7, 0, 'powder-blue-sequinned.jpg', 'Powder blue georgette covered in tonal sequins, styled with a sequinned strappy blouse.'],
    ['party-wear', 'Mint Saree with Pearl Fringe Sleeves', 'Georgette', 'Mint Green', 'Cocktail', 9499, 7499, 5, 0, 'mint-pearl-fringe.jpg', 'Mint georgette with a pearl-embellished blouse and cascading pearl-fringe sleeves.'],
    ['party-wear', 'Lilac Net Saree with Sequin Border', 'Net', 'Lilac', 'Party', 5999, 4799, 10, 0, 'lilac-net-sequin-border.jpg', 'Soft lilac net with a fine sequin border and a lightly embellished blouse.'],
    ['party-wear', 'Sage Green Embroidered Georgette Saree', 'Georgette', 'Sage Green', 'Festive', 7999, 6299, 8, 0, 'sage-green-georgette-embroidered.jpg', 'Sage green georgette with an embroidered border, styled with a full-sleeve embroidered blouse.'],
    ['daily-wear', 'Multicolour Patchwork Print Saree', 'Cotton Silk', 'Pink, Orange & Green', 'Daily', 2999, 2299, 18, 0, 'multicolour-patchwork-print.jpg', 'Bright patchwork blocks of pink, orange and green with a striped pallu — colour for every day.'],
    ['daily-wear', 'Lemon & Grey Half-and-Half Saree', 'Georgette', 'Lemon Yellow & Grey', 'Office', 3999, 3199, 15, 0, 'lemon-grey-half-half.jpg', 'A lemon-and-grey half-and-half georgette with an embroidered grey border.'],
    ['daily-wear', 'Lilac & Peach Ombre Chiffon Saree', 'Chiffon', 'Lilac to Peach', 'Daily', 3499, 2799, 16, 0, 'lilac-peach-ombre-chiffon.jpg', 'Feather-light chiffon shading from lilac to peach — easy to drape, easy to wear.'],
];
$categoryPhoto = [
    'silk-sarees'     => 'mango-yellow-kanjivaram-silk.jpg',
    'cotton-sarees'   => 'ivory-kasavu.jpg',
    'banarasi-sarees' => 'rose-pink-banarasi-katan-silk.jpg',
    'wedding-sarees'  => 'pastel-gold-bridal-kanjivaram.jpg',
    'party-wear'      => 'black-satin-embellished-belt.jpg',
    'daily-wear'      => 'multicolour-patchwork-print.jpg',
];

/* --------------------------------------------------------------------------
 * Remove
 * ------------------------------------------------------------------------ */
if (in_array('--remove', $argv, true)) {
    $ids = db()->query("SELECT id FROM products WHERE sku LIKE 'DEMO-%'")->fetchAll(PDO::FETCH_COLUMN);
    $blocked = [];
    foreach ($ids as $pid) {
        $used = db()->prepare("SELECT COUNT(*) FROM order_items WHERE product_id = ?");
        $used->execute([$pid]);
        if ((int)$used->fetchColumn() > 0) { $blocked[] = $pid; continue; } // keep products that real orders refer to
        db()->prepare("DELETE FROM products WHERE id = ?")->execute([$pid]); // images, reviews, alerts cascade
    }
    db()->exec("UPDATE categories SET image_url = NULL WHERE image_url LIKE '$REL/%' OR image_url LIKE '$OLD_REL/%'");
    echo 'Removed ' . (count($ids) - count($blocked)) . ' demo sarees.' . ($blocked ? ' Kept ' . count($blocked) . ' that appear in orders (set them inactive in Admin instead).' : '') . "\n";
    exit;
}

/* --------------------------------------------------------------------------
 * Seed / refresh
 * ------------------------------------------------------------------------ */
$missing = array_filter(array_column($catalogue, 9), fn($f) => !is_file(ROOT_PATH . "/$REL/$f"));
if ($missing) { exit("Missing photos in $REL/: " . implode(', ', $missing) . "\n"); }

$catIds = db()->query("SELECT slug, id FROM categories")->fetchAll(PDO::FETCH_KEY_PAIR);
$care = [
    'silk'   => 'Dry clean only. Store folded in a muslin cloth and refold every few months to protect the zari.',
    'cotton' => 'Gentle hand wash in cold water separately; dry in shade. Starch lightly for a crisp drape.',
    'sheer'  => 'Dry clean recommended. Steam iron on low heat; store on a padded hanger.',
];
$added = 0; $updated = 0;
$find = db()->prepare("SELECT id FROM products WHERE sku = ?");
$ins  = db()->prepare(
    "INSERT INTO products (category_id, name, slug, sku, short_description, description, fabric, color, blouse_color, saree_length,
                           blouse_piece_available, occasion, care_instructions, mrp, selling_price, stock_quantity, status, is_featured, created_at)
     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1, ?, ?, ?, ?, ?, ?, ?, NOW() - INTERVAL ? HOUR)"
);
$upd  = db()->prepare(
    "UPDATE products SET category_id = ?, name = ?, slug = ?, short_description = ?, description = ?, fabric = ?, color = ?, blouse_color = ?,
                         saree_length = ?, occasion = ?, care_instructions = ?, mrp = ?, selling_price = ?, is_featured = ?
      WHERE id = ?"
);
$dropImgs = db()->prepare("DELETE FROM product_images WHERE product_id = ? AND (image_url LIKE '$REL/%' OR image_url LIKE '$OLD_REL/%')");
$demote   = db()->prepare("UPDATE product_images SET is_primary = 0 WHERE product_id = ?");
$img      = db()->prepare("INSERT INTO product_images (product_id, image_url, alt_text, is_primary, sort_order) VALUES (?, ?, ?, 1, 0)");
// test orders keep a snapshot of the image URL (with the site's base path in front) — point it at the photo
$snap     = db()->prepare(
    "UPDATE order_items SET product_image = CONCAT(SUBSTRING_INDEX(product_image, '$OLD_REL/', 1), ?)
      WHERE product_id = ? AND product_image LIKE '%$OLD_REL/%'"
);

foreach ($catalogue as $i => [$catSlug, $name, $fabric, $colour, $occasion, $mrp, $price, $stock, $featured, $photo, $short]) {
    $n   = $i + 1;
    $sku = sprintf('DEMO-%03d', $n);
    $kind = preg_match('/cotton|kasavu|khadi|linen/i', $fabric) ? 'cotton' : (preg_match('/organza|chiffon|georgette|net/i', $fabric) ? 'sheer' : 'silk');
    $desc = $short . "\n\n"
          . "Crafted in {$fabric} in " . strtolower($colour) . ", this saree is chosen for its drape, finish and the quiet luxury it brings to "
          . strtolower($occasion) . " occasions. It comes with an unstitched blouse piece; the styled blouse in the photo is shown for reference.\n\n"
          . "Saree length: 5.5 m · Blouse piece: 0.8 m · Each piece is quality-checked before dispatch.";

    $find->execute([$sku]);
    $pid = (int)$find->fetchColumn();

    db()->beginTransaction();
    if ($pid) {
        $upd->execute([
            $catIds[$catSlug] ?? null, $name, unique_slug($name, 'products', $pid), $short, $desc, $fabric, $colour,
            'As pictured', '5.50', $occasion, $care[$kind], $mrp, $price, $featured, $pid,
        ]);
        $updated++;
    } else {
        $ins->execute([
            $catIds[$catSlug] ?? null, $name, unique_slug($name, 'products'), $sku, $short, $desc, $fabric, $colour,
            'As pictured', '5.50', $occasion, $care[$kind], $mrp, $price, $stock, $stock > 0 ? 'active' : 'out_of_stock', $featured, $n * 7,
        ]);
        $pid = (int)db()->lastInsertId();
        $added++;
    }
    $dropImgs->execute([$pid]);
    $demote->execute([$pid]);
    $img->execute([$pid, "$REL/$photo", $name]);
    $snap->execute(["$REL/$photo", $pid]);
    db()->commit();
}

// Category photos (only where the category has none, or still shows the old generated artwork)
$cat = db()->prepare("UPDATE categories SET image_url = ? WHERE slug = ? AND (image_url IS NULL OR image_url = '' OR image_url LIKE '$OLD_REL/%')");
foreach ($categoryPhoto as $slug => $photo) { $cat->execute(["$REL/$photo", $slug]); }

echo "Demo catalogue ready: $added added, $updated refreshed. Photos are in $REL/\n";
