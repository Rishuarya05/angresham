<?php
/**
 * AngResham — invoice numbers and the GST split (loaded by config.php).
 * Prices on the store include tax. Once a GSTIN is saved and every line has an HSN code and a rate
 * (on the saree, or the store default in Settings → Website → Invoice details) the invoice is a
 * "Tax Invoice" with CGST + SGST or IGST worked out of those prices; otherwise it is a plain "Invoice".
 */
if (!defined('ROOT_PATH')) { http_response_code(404); exit; }

/** GST state codes (first two digits of a GSTIN). */
const GST_STATES = [
    'jammu and kashmir' => '01', 'himachal pradesh' => '02', 'punjab' => '03', 'chandigarh' => '04', 'uttarakhand' => '05', 'haryana' => '06',
    'delhi' => '07', 'rajasthan' => '08', 'uttar pradesh' => '09', 'bihar' => '10', 'sikkim' => '11', 'arunachal pradesh' => '12', 'nagaland' => '13',
    'manipur' => '14', 'mizoram' => '15', 'tripura' => '16', 'meghalaya' => '17', 'assam' => '18', 'west bengal' => '19', 'jharkhand' => '20',
    'odisha' => '21', 'chhattisgarh' => '22', 'madhya pradesh' => '23', 'gujarat' => '24', 'dadra and nagar haveli and daman and diu' => '26',
    'maharashtra' => '27', 'karnataka' => '29', 'goa' => '30', 'lakshadweep' => '31', 'kerala' => '32', 'tamil nadu' => '33', 'puducherry' => '34',
    'andaman and nicobar islands' => '35', 'telangana' => '36', 'andhra pradesh' => '37', 'ladakh' => '38',
];

function gst_state_code(string $state): string {
    $s = preg_replace('/\s+/', ' ', trim(str_replace('&', ' and ', strtolower($state))));
    $alias = [
        'orissa' => 'odisha', 'pondicherry' => 'puducherry', 'uttaranchal' => 'uttarakhand',
        'new delhi' => 'delhi', 'delhi ncr' => 'delhi', 'nct of delhi' => 'delhi',
        'daman and diu' => 'dadra and nagar haveli and daman and diu', 'dadra and nagar haveli' => 'dadra and nagar haveli and daman and diu',
    ];
    return GST_STATES[$alias[$s] ?? $s] ?? '';
}

/** Is this shaped like a real GSTIN (15 characters, known state code)? */
function gstin_valid(string $g): bool {
    return (bool)preg_match('/^(\d{2})[A-Z]{5}\d{4}[A-Z][A-Z0-9]Z[A-Z0-9]$/', $g, $m) && in_array($m[1], GST_STATES, true);
}

function gst_default_hsn(): string {
    $h = trim((string)get_setting('gst_default_hsn', ''));
    return preg_match('/^\d{4,8}$/', $h) ? $h : '';
}

function gst_default_rate(): ?float {
    $r = trim((string)get_setting('gst_default_rate', ''));
    return is_numeric($r) ? (float)$r : null;
}

/** Financial year of a date, "2026-27" (April to March). */
function financial_year(?int $ts = null): string {
    $ts = $ts ?? time();
    $y  = (int)date('Y', $ts) - ((int)date('n', $ts) < 4 ? 1 : 0);
    return $y . '-' . substr((string)($y + 1), -2);
}

/** Copy each saree's HSN code and GST rate onto the order lines when it is sold, so later changes don't alter old invoices. */
function order_tax_snapshot(int $orderId): void {
    if (!db_has_column('order_items', 'hsn_code') || !db_has_column('products', 'hsn_code')) { return; }
    db()->prepare(
        "UPDATE order_items oi LEFT JOIN products p ON p.id = oi.product_id
            SET oi.hsn_code = COALESCE(oi.hsn_code, NULLIF(p.hsn_code, ''), ?),
                oi.gst_rate = COALESCE(oi.gst_rate, p.gst_rate, ?)
          WHERE oi.order_id = ?"
    )->execute([gst_default_hsn() ?: null, gst_default_rate(), $orderId]);
}

/**
 * The order's invoice number, e.g. AR/2026-27/00001 — given out once, in one unbroken series per financial
 * year, when the order is confirmed. '' when the database still needs its update.
 */
function ensure_invoice_number(int $orderId): string {
    if (!db_has_column('orders', 'invoice_number') || !db_has_table('invoice_counters')) { return ''; }
    $own = !db()->inTransaction();
    if ($own) { db()->beginTransaction(); }
    try {
        $s = db()->prepare("SELECT invoice_number FROM orders WHERE id = ? FOR UPDATE");
        $s->execute([$orderId]);
        $num = $s->fetchColumn();
        if ($num === null) {
            $fy = financial_year();
            db()->prepare("INSERT INTO invoice_counters (fy, last_no) VALUES (?, LAST_INSERT_ID(1)) ON DUPLICATE KEY UPDATE last_no = LAST_INSERT_ID(last_no + 1)")->execute([$fy]);
            $n   = (int)db()->query("SELECT LAST_INSERT_ID()")->fetchColumn();
            $num = 'AR/' . $fy . '/' . str_pad((string)$n, 5, '0', STR_PAD_LEFT);
            db()->prepare("UPDATE orders SET invoice_number = ?, invoice_date = NOW() WHERE id = ?")->execute([$num, $orderId]);
        }
        if ($own) { db()->commit(); }
        return (string)$num;
    } catch (Throwable $e) {
        if (!$own) { throw $e; }
        if (db()->inTransaction()) { db()->rollBack(); }
        return '';
    }
}

/**
 * GST inside the order's prices. $order needs total_amount and `state` (ship to); $items are its order_items rows.
 * The promo discount and the shipping charge are shared over the lines by value.
 * 'missing' says why it can't be a tax invoice; 'lines' = [order item id => gross, taxable, rate, hsn, tax].
 */
function order_gst(array $order, array $items): array {
    $gstin = strtoupper(trim((string)get_setting('gstin', '')));
    $out   = ['tax_invoice' => false, 'intra' => false, 'lines' => [], 'taxable' => 0.0, 'cgst' => 0.0, 'sgst' => 0.0, 'igst' => 0.0, 'tax' => 0.0, 'missing' => ''];
    if (!gstin_valid($gstin)) { $out['missing'] = $gstin === '' ? 'no GSTIN saved' : 'the saved GSTIN is not valid'; return $out; }
    foreach ($items as $i) {
        if (($i['gst_rate'] ?? null) === null || trim((string)($i['hsn_code'] ?? '')) === '') { $out['missing'] = 'an HSN code or GST rate is missing'; return $out; }
    }
    $ship = gst_state_code((string)($order['state'] ?? ''));
    if ($ship === '' || !$items) { $out['missing'] = 'the delivery state is not recognised'; return $out; }
    $out['tax_invoice'] = true;
    $out['intra'] = $ship === substr($gstin, 0, 2);

    $sell   = array_sum(array_map(fn($i) => (float)$i['total_price'], $items));
    $target = (float)$order['total_amount'];            // what the customer paid: sarees − promo + shipping
    $left   = round($target, 2);
    $last   = count($items) - 1;
    foreach (array_values($items) as $k => $i) {
        $gross   = $k === $last ? $left : round($sell > 0 ? $target * (float)$i['total_price'] / $sell : 0, 2);
        $left    = round($left - $gross, 2);
        $rate    = (float)$i['gst_rate'];
        $taxable = round($gross * 100 / (100 + $rate), 2);
        $tax     = round($gross - $taxable, 2);
        $out['lines'][(int)$i['id']] = ['gross' => $gross, 'taxable' => $taxable, 'rate' => $rate, 'hsn' => (string)$i['hsn_code'], 'tax' => $tax];
        $out['taxable'] += $taxable;
        $out['tax']     += $tax;
        if ($out['intra']) { $c = round($tax / 2, 2); $out['cgst'] += $c; $out['sgst'] += round($tax - $c, 2); }
        else               { $out['igst'] += $tax; }
    }
    foreach (['taxable', 'cgst', 'sgst', 'igst', 'tax'] as $k) { $out[$k] = round($out[$k], 2); }
    return $out;
}

/** Work out and store the tax inside an order (orders.tax_amount), for reports. */
function store_order_tax(int $orderId): void {
    $o = db()->prepare("SELECT o.*, a.state FROM orders o LEFT JOIN addresses a ON a.id = o.address_id WHERE o.id = ?");
    $o->execute([$orderId]);
    if (!($order = $o->fetch())) { return; }
    $i = db()->prepare("SELECT * FROM order_items WHERE order_id = ? ORDER BY id");
    $i->execute([$orderId]);
    db()->prepare("UPDATE orders SET tax_amount = ? WHERE id = ?")->execute([order_gst($order, $i->fetchAll())['tax'], $orderId]);
}
