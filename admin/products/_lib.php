<?php
/**
 * AngResham — shared product save logic for Add / Edit product (admin).
 * Included by add-product.php and edit-product.php; never served on its own.
 */
if (!defined('ROOT_PATH')) { http_response_code(404); exit; }

const PRODUCT_STATUSES = ['active' => 'Live on store', 'draft' => 'Draft (hidden)', 'inactive' => 'Hidden', 'out_of_stock' => 'Sold out (visible)'];

/** Field values from POST, falling back to $base (the product row when editing). */
function product_form_values(array $base = []): array {
    $keys = ['name','category_id','sku','short_description','description','fabric','color','blouse_color','saree_length',
             'occasion','care_instructions','keywords','mrp','selling_price','stock_quantity','status','hsn_code','gst_rate'];
    $v = [];
    foreach ($keys as $k) { $v[$k] = (string)($_POST[$k] ?? ($base[$k] ?? '')); }
    $v['blouse_piece_available'] = $_SERVER['REQUEST_METHOD'] === 'POST' ? isset($_POST['blouse_piece_available']) : (int)($base['blouse_piece_available'] ?? 1) === 1;
    $v['is_featured']            = $_SERVER['REQUEST_METHOD'] === 'POST' ? isset($_POST['is_featured']) : (int)($base['is_featured'] ?? 0) === 1;
    if ($v['status'] === '') { $v['status'] = 'active'; }
    return $v;
}

/**
 * Validate + insert/update a product from POST. Returns [errors[], product id, notes[]].
 */
function product_save_from_post(int $id = 0): array {
    $errors = []; $notes = [];
    $v = product_form_values();
    $name = trim($v['name']);
    $sell = (float)$v['selling_price'];
    $mrp  = (float)$v['mrp'];
    $stock = max(0, (int)$v['stock_quantity']);
    if ($name === '') { $errors[] = 'Give the saree a name.'; }
    if ($sell <= 0)   { $errors[] = 'Enter a selling price above ₹0.'; }
    if ($mrp > 0 && $mrp < $sell) { $errors[] = 'MRP can\'t be lower than the selling price (leave MRP empty if there\'s no discount).'; }
    // Category: required once the store has any (a saree without one only shows under "All Sarees")
    $cat = null; $catRow = null;
    if ($v['category_id'] !== '' && (int)$v['category_id'] > 0) {
        $s = db()->prepare("SELECT id, name, status FROM categories WHERE id = ?");
        $s->execute([(int)$v['category_id']]);
        $catRow = $s->fetch() ?: null;
        if ($catRow) { $cat = (int)$catRow['id']; } else { $errors[] = 'That category no longer exists — pick another one.'; }
    } elseif ((int)db()->query("SELECT COUNT(*) FROM categories")->fetchColumn() > 0) {
        $errors[] = 'Choose a category for this saree — without one it never shows on a category page, only under All Sarees.';
    }
    $sku = trim($v['sku']);
    if ($sku !== '') {
        $d = db()->prepare("SELECT 1 FROM products WHERE sku = ? AND id <> ? LIMIT 1");
        $d->execute([$sku, $id]);
        if ($d->fetchColumn()) { $errors[] = "Another product already uses SKU {$sku}."; }
    }
    $hsn  = preg_replace('/\D/', '', $v['hsn_code']);
    $rate = trim($v['gst_rate']);
    if ($hsn !== '' && (strlen($hsn) < 4 || strlen($hsn) > 8)) { $errors[] = 'An HSN code has 4 to 8 digits (leave it empty to use the store\'s usual code).'; }
    if ($rate !== '' && (!is_numeric($rate) || (float)$rate < 0 || (float)$rate > 40)) { $errors[] = 'The GST rate must be a percentage between 0 and 40 (or empty).'; }
    if ($errors) { return [$errors, $id, $notes]; }

    $status = array_key_exists($v['status'], PRODUCT_STATUSES) ? $v['status'] : 'active';
    $synced = stock_status_for($stock, $status);
    if ($synced !== $status) {
        $notes[] = $synced === 'out_of_stock' ? 'Stock is 0, so it shows as "Sold out" with a Notify-me button.' : 'Stock was added, so it\'s back on sale.';
        $status = $synced;
    }
    if ($catRow && $catRow['status'] !== 'active') {
        $notes[] = "The category “{$catRow['name']}” is hidden, so customers can't open it yet — switch it on in Categories.";
    }
    if ($status === 'draft' || $status === 'inactive') {
        $notes[] = 'This saree is ' . ($status === 'draft' ? 'a draft' : 'hidden') . ', so it is not on the store yet — set Status to "Live on store" to show it.';
    }
    $vals = [
        $cat, $name, $sku ?: null,
        trim($v['short_description']) ?: null, trim($v['description']) ?: null,
        trim($v['fabric']) ?: null, trim($v['color']) ?: null, trim($v['blouse_color']) ?: null,
        preg_match('/\d+(?:\.\d+)?/', $v['saree_length'], $len) ? $len[0] : null,   // "6.3 m" → "6.3" (the store adds " m")
        $v['blouse_piece_available'] ? 1 : 0,
        trim($v['occasion']) ?: null, trim($v['care_instructions']) ?: null,
        $mrp > 0 ? $mrp : $sell, $sell, $stock, $status, $v['is_featured'] ? 1 : 0,
    ];
    if ($id > 0) {
        $vals[] = $id;
        db()->prepare(
            "UPDATE products SET category_id=?, name=?, sku=?, short_description=?, description=?, fabric=?, color=?, blouse_color=?,
                    saree_length=?, blouse_piece_available=?, occasion=?, care_instructions=?, mrp=?, selling_price=?,
                    stock_quantity=?, status=?, is_featured=? WHERE id=?"
        )->execute($vals);
    } else {
        array_splice($vals, 2, 0, [unique_slug($name, 'products')]);
        db()->prepare(
            "INSERT INTO products (category_id, name, slug, sku, short_description, description, fabric, color, blouse_color,
                    saree_length, blouse_piece_available, occasion, care_instructions, mrp, selling_price, stock_quantity, status, is_featured)
             VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)"
        )->execute($vals);
        $id = (int)db()->lastInsertId();
    }

    if (isset($_POST['hsn_code']) && db_has_column('products', 'hsn_code')) {
        db()->prepare("UPDATE products SET hsn_code = ?, gst_rate = ? WHERE id = ?")->execute([$hsn ?: null, $rate === '' ? null : (float)$rate, $id]);
    }

    if (isset($_POST['keywords']) && db_has_column('products', 'keywords')) {
        db()->prepare("UPDATE products SET keywords = ? WHERE id = ?")->execute([implode(', ', clean_keywords((string)$_POST['keywords'])) ?: null, $id]);
    }

    // Photos
    if (!empty($_FILES['images']['name'][0])) {
        $existing = (int)db()->query("SELECT COUNT(*) FROM product_images WHERE product_id = " . (int)$id)->fetchColumn();
        $primary  = (int)($_POST['primary_index'] ?? -1);
        if ($existing === 0 && $primary < 0) { $primary = 0; }
        $n = save_product_images($id, $_FILES['images'], $primary, $existing, $skipped);
        if ($n) { $notes[] = $n . ' photo' . ($n === 1 ? '' : 's') . ' added.'; }
        if ($skipped) { $notes[] = 'Skipped: ' . implode(', ', $skipped) . '.'; }
    }

    if ($stock > 0 && ($alerted = send_stock_alerts($id))) {
        $notes[] = 'Back-in-stock email sent to ' . $alerted . ' waiting customer' . ($alerted === 1 ? '' : 's') . '.';
    }
    return [[], $id, $notes];
}

/** Keywords already used on sarees, most used first (offered as one-tap suggestions in the form). */
function product_known_keywords(int $max = 12): array {
    if (!db_has_column('products', 'keywords')) { return []; }
    $n = []; $label = [];
    foreach (db()->query("SELECT keywords FROM products WHERE keywords IS NOT NULL AND keywords <> ''")->fetchAll(PDO::FETCH_COLUMN) as $row) {
        foreach (clean_keywords((string)$row) as $k) { $l = mb_strtolower($k); $n[$l] = ($n[$l] ?? 0) + 1; $label[$l] ??= $k; }
    }
    arsort($n);
    return array_values(array_map(fn($l) => $label[$l], array_slice(array_map('strval', array_keys($n)), 0, $max)));
}

/** Remove one photo or make it the main one (edit page). */
function product_image_op(int $productId, string $op): string {
    if (!preg_match('/^(delete|primary):(\d+)$/', $op, $m)) { return ''; }
    $iid = (int)$m[2];
    $s = db()->prepare("SELECT image_url FROM product_images WHERE id = ? AND product_id = ?");
    $s->execute([$iid, $productId]);
    $url = $s->fetchColumn();
    if ($url === false) { return ''; }
    if ($m[1] === 'delete') {
        delete_product_photo($url);   // kept if a past order shows it
        db()->prepare("DELETE FROM product_images WHERE id = ?")->execute([$iid]);
        $hasPrimary = (int)db()->query("SELECT COUNT(*) FROM product_images WHERE product_id = $productId AND is_primary = 1")->fetchColumn();
        if (!$hasPrimary) { db()->query("UPDATE product_images SET is_primary = 1 WHERE product_id = $productId ORDER BY sort_order, id LIMIT 1"); }
        return 'Photo removed.';
    }
    db()->prepare("UPDATE product_images SET is_primary = IF(id = ?, 1, 0) WHERE product_id = ?")->execute([$iid, $productId]);
    return 'Main photo updated.';
}
