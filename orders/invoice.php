<?php
/** AngResham — Printable invoice: a GST "Tax Invoice" when GSTIN, HSN codes and rates are set, else a plain "Invoice" (see includes/gst.php) (customer who owns the order, or an admin). Save as PDF from the print dialog. */
require_once __DIR__ . '/../config/config.php';

$num  = strtoupper(trim((string)($_GET['order'] ?? '')));
$stmt = db()->prepare(
    "SELECT o.*, u.full_name AS customer_name, u.email AS customer_email,
            a.full_name AS ship_name, a.phone AS ship_phone, a.address_line1, a.address_line2, a.city, a.state, a.pincode,
            c.code AS coupon_code
       FROM orders o JOIN users u ON u.id = o.user_id
       LEFT JOIN addresses a ON a.id = o.address_id
       LEFT JOIN coupons c ON c.id = o.coupon_id
      WHERE o.order_number = ? LIMIT 1"
);
$stmt->execute([$num]);
$order = $stmt->fetch();

if (!$order || !(can_view_order($order) || is_admin())) {
    $nf_title   = 'Invoice not available';
    $nf_message = 'Log in to the account that placed this order to download its invoice.';
    include ROOT_PATH . '/includes/not-found.php';
    exit;
}
if (order_called_off($order)) {
    $nf_title   = 'No invoice for this order';
    $nf_message = 'This order was cancelled before it was delivered, so no invoice was issued.';
    include ROOT_PATH . '/includes/not-found.php';
    exit;
}
if (!invoice_available($order)) {
    $nf_title   = 'Invoice not ready yet';
    $nf_message = 'An invoice is issued once the order is confirmed.';
    include ROOT_PATH . '/includes/not-found.php';
    exit;
}

$invoiceNo = ensure_invoice_number((int)$order['id']);          // orders from before the series existed get theirs now
if ($invoiceNo !== '' && empty($order['invoice_date'])) {
    $d = db()->prepare("SELECT invoice_date FROM orders WHERE id = ?");
    $d->execute([$order['id']]);
    $order['invoice_date'] = $d->fetchColumn();
}
$items = db()->prepare("SELECT * FROM order_items WHERE order_id = ? ORDER BY id");
$items->execute([$order['id']]);
$items = $items->fetchAll();
$payment = order_main_payment((int)$order['id']) ?: [];
$gst     = order_gst($order, $items);
$tax     = $gst['tax_invoice'];
$m       = $tax ? fn($v) => CURRENCY . ' ' . number_format((float)$v, 2) : 'money';     // a tax invoice shows paise

$brand    = get_setting('site_name', 'AngResham');
$seller   = trim((string)get_setting('legal_business_name', '')) ?: $brand;
$sellerAd = trim((string)get_setting('business_address', ''));
$gstin    = trim((string)get_setting('gstin', ''));
$support  = get_setting('support_email', '');
$mrpTotal = 0.0; $sellTotal = 0.0;
foreach ($items as $i) { $mrpTotal += (float)$i['mrp'] * (int)$i['quantity']; $sellTotal += (float)$i['total_price']; }
$productDiscount = max(0, $mrpTotal - $sellTotal);
$couponDiscount  = max(0, (float)$order['discount_amount'] - $productDiscount);
$isCod = ($payment['payment_gateway'] ?? '') === 'cod';
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1, minimum-scale=1, maximum-scale=1, user-scalable=no, viewport-fit=cover">
    <script src="<?= asset('js/no-zoom.js') ?>" defer></script>
<meta name="robots" content="noindex">
<title>Invoice <?= e($order['order_number']) ?> — <?= e($seller) ?></title>
<link href="https://fonts.googleapis.com/css2?family=Cormorant+Garamond:ital,wght@0,500;0,600;1,500&family=Jost:wght@400;500;600&display=swap" rel="stylesheet">
<style>
    * { box-sizing: border-box; margin: 0; padding: 0; }
    body { font-family: 'Jost', Arial, sans-serif; color: #33161C; background: #F5ECDD; font-size: 13.5px; line-height: 1.55; padding: 24px 12px; }
    .sheet { max-width: 820px; margin: 0 auto; background: #fff; border-radius: 16px; overflow: hidden; box-shadow: 0 20px 50px rgba(110,17,36,.12); }
    .top { background: #6E1124; color: #fff; padding: 26px 32px; display: flex; justify-content: space-between; align-items: flex-end; gap: 16px; flex-wrap: wrap; }
    .brand { font-family: 'Cormorant Garamond', Georgia, serif; font-size: 34px; line-height: 1; }
    .brand em { color: #D9BE82; }
    .tag { font-size: 10px; letter-spacing: .32em; text-transform: uppercase; color: #D9BE82; margin-top: 6px; }
    .doc { text-align: right; }
    .doc h1 { font-family: 'Cormorant Garamond', Georgia, serif; font-weight: 500; font-size: 26px; letter-spacing: .04em; }
    .doc p { color: #F3E3D8; font-size: 12.5px; }
    .gold { height: 4px; background: linear-gradient(90deg, #B76E79, #C2A05A, #B76E79); }
    .body { padding: 28px 32px 32px; }
    .cols { display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 22px; margin-bottom: 24px; }
    .cols h3 { font-size: 10.5px; letter-spacing: .22em; text-transform: uppercase; color: #B76E79; margin-bottom: 6px; }
    table { width: 100%; border-collapse: collapse; }
    th { text-align: left; font-size: 11px; letter-spacing: .1em; text-transform: uppercase; color: #8A6E72; border-bottom: 2px solid #ECDFCD; padding: 8px 6px; }
    td { padding: 10px 6px; border-bottom: 1px solid #F1E6D6; vertical-align: top; }
    .num { text-align: right; white-space: nowrap; }
    .muted { color: #8A6E72; }
    .totals { margin-left: auto; width: min(320px, 100%); margin-top: 16px; }
    .totals div { display: flex; justify-content: space-between; padding: 5px 0; }
    .totals .grand { border-top: 2px solid #6E1124; margin-top: 6px; padding-top: 10px; font-weight: 600; color: #6E1124; font-size: 16px; }
    .green { color: #1E874B; }
    .foot { margin-top: 26px; padding-top: 16px; border-top: 1px dashed #E9DCC6; font-size: 12px; color: #8A6E72; }
    .actions { max-width: 820px; margin: 0 auto 14px; display: flex; gap: 10px; justify-content: flex-end; }
    .actions button, .actions a { font: inherit; font-weight: 600; font-size: 13px; padding: 10px 18px; border-radius: 999px; border: 0; cursor: pointer; text-decoration: none; }
    .actions button { background: #6E1124; color: #fff; }
    .actions a { background: #fff; color: #6E1124; border: 1px solid #E9DCC6; }
    @media print {
        body { background: #fff; padding: 0; }
        .sheet { box-shadow: none; border-radius: 0; }
        .actions { display: none; }
        .top, .gold { -webkit-print-color-adjust: exact; print-color-adjust: exact; }
    }
</style>
</head>
<body>
<div class="actions">
    <a href="<?= url('orders/order-details.php?order=' . urlencode($order['order_number'])) ?>">← Back to order</a>
    <button type="button" onclick="window.print()">Print / Save as PDF</button>
</div>
<div class="sheet">
    <div class="top">
        <div>
            <div class="brand">Ang<em>Resham</em></div>
            <div class="tag">Weaving Elegance</div>
        </div>
        <div class="doc">
            <h1><?= $tax ? 'Tax Invoice' : 'Invoice' ?></h1>
            <p>Invoice no. <?= e($invoiceNo !== '' ? $invoiceNo : 'INV-' . $order['order_number']) ?></p>
            <p>Date <?= e(date('d M Y', strtotime(($order['invoice_date'] ?? '') ?: $order['placed_at']))) ?></p>
        </div>
    </div>
    <div class="gold"></div>
    <div class="body">
        <div class="cols">
            <div>
                <h3>Sold by</h3>
                <b><?= e($seller) ?></b><br>
                <?php if ($sellerAd !== ''): ?><?= nl2br(e($sellerAd)) ?><br><?php endif; ?>
                <?php if ($gstin !== ''): ?>GSTIN: <?= e($gstin) ?><br><?php endif; ?>
                <?php if ($support): ?><span class="muted"><?= e($support) ?></span><?php endif; ?>
            </div>
            <div>
                <h3>Billed &amp; shipped to</h3>
                <b><?= e($order['ship_name'] ?: $order['customer_name']) ?></b><br>
                <?= e($order['address_line1']) ?><?= !empty($order['address_line2']) ? ', ' . e($order['address_line2']) : '' ?><br>
                <?= e($order['city']) ?>, <?= e($order['state']) ?> — <?= e($order['pincode']) ?><br>
                <span class="muted">Phone <?= e($order['ship_phone']) ?></span>
                <?php if ($tax): ?><br>Place of supply: <?= e($order['state']) ?> (<?= e(gst_state_code((string)$order['state'])) ?>)<?php endif; ?>
            </div>
            <div>
                <h3>Order</h3>
                <?= e($order['order_number']) ?><br>
                Payment: <?= $isCod ? 'Cash on Delivery' : 'Online (Razorpay)' ?><br>
                Status: <?= e(ucfirst($order['payment_status'])) ?>
                <?php if (!empty($payment['razorpay_payment_id'])): ?><br><span class="muted">Ref <?= e($payment['razorpay_payment_id']) ?></span><?php endif; ?>
            </div>
        </div>

        <table>
            <thead><tr><th>Item</th><th class="num">Qty</th><th class="num">MRP</th><th class="num">Price</th><?php if ($tax): ?><th class="num">Taxable</th><th class="num">GST</th><?php endif; ?><th class="num">Amount</th></tr></thead>
            <tbody>
            <?php foreach ($items as $i): ?>
                <tr>
                    <td><?= e($i['product_name']) ?><?php if (!empty($i['product_sku'])): ?><br><span class="muted">SKU <?= e($i['product_sku']) ?></span><?php endif; ?><?php if ($tax): ?><br><span class="muted">HSN <?= e($i['hsn_code']) ?></span><?php endif; ?></td>
                    <td class="num"><?= (int)$i['quantity'] ?></td>
                    <td class="num muted"><?= money($i['mrp']) ?></td>
                    <td class="num"><?= money($i['selling_price']) ?></td>
                    <?php if ($tax): $gl = $gst['lines'][(int)$i['id']]; ?><td class="num"><?= $m($gl['taxable']) ?></td><td class="num"><?= $m($gl['tax']) ?><br><span class="muted"><?= e(rtrim(rtrim(number_format($gl['rate'], 2), '0'), '.')) ?>%</span></td><?php endif; ?>
                    <td class="num"><?= money($i['total_price']) ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>

        <div class="totals">
            <div><span class="muted">Total MRP</span><span><?= money($mrpTotal) ?></span></div>
            <?php if ($productDiscount > 0): ?><div><span class="muted">Discount on MRP</span><span class="green">− <?= money($productDiscount) ?></span></div><?php endif; ?>
            <?php if ($couponDiscount > 0.009): ?><div><span class="muted">Promo<?= $order['coupon_code'] ? ' (' . e($order['coupon_code']) . ')' : '' ?></span><span class="green">− <?= money($couponDiscount) ?></span></div><?php endif; ?>
            <div><span class="muted">Shipping</span><span><?= (float)$order['shipping_charge'] > 0 ? money($order['shipping_charge']) : 'FREE' ?></span></div>
            <?php if ($tax): ?>
                <div><span class="muted">Taxable value</span><span><?= $m($gst['taxable']) ?></span></div>
                <?php if ($gst['intra']): ?><div><span class="muted">CGST</span><span><?= $m($gst['cgst']) ?></span></div><div><span class="muted">SGST / UTGST</span><span><?= $m($gst['sgst']) ?></span></div>
                <?php else: ?><div><span class="muted">IGST</span><span><?= $m($gst['igst']) ?></span></div><?php endif; ?>
            <?php endif; ?>
            <div class="grand"><span><?= $isCod && $order['payment_status'] !== 'paid' ? 'Amount payable' : 'Total paid' ?></span><span><?= money($order['total_amount']) ?></span></div>
        </div>

        <div class="foot">
            <?php if ($tax): ?>GST is included in the prices; the taxable value and tax above cover the sarees after any promo discount, plus shipping. Tax is not payable under reverse charge.
            <?php else: ?>Prices are inclusive of all taxes.<?php endif; ?> This is a computer-generated invoice and does not require a signature.
            Thank you for choosing <?= e($brand) ?> — grace in every drape.
        </div>
    </div>
</div>
</body>
</html>
