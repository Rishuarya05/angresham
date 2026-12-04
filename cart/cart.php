<?php
/** AngResham — Cart data endpoint.
 *  Returns JSON { count, html, summary }.
 *  Logged-in: from DB. Guest: from posted `items` JSON ([{id,qty}]).
 */
require_once __DIR__ . '/../config/config.php';

// preview=1 (mini-cart drawer) prices the browser's copy directly, so it is current even while the
// add-to-cart sync for logged-in customers is still in flight. Prices still come from the database.
$pairs = (is_logged_in() && empty($_POST['preview']))
    ? db_cart_pairs()
    : parse_guest_cart($_POST['items'] ?? $_GET['items'] ?? '[]');

$cart = compute_cart($pairs);
// The checkout summary includes the session's promo code; the cart page shows pre-coupon totals.
$withCoupon = !empty($_POST['with_coupon']);
if ($withCoupon) { $cart = cart_with_coupon($cart); }

ob_start();
foreach ($cart['items'] as $it) { include __DIR__ . '/../includes/cart-item.php'; }
$html = ob_get_clean();

$summary = [
    'subtotal'   => money($cart['subtotal']),
    'discount'   => money($cart['discount']),
    'shipping'   => $cart['shipping'] > 0 ? money($cart['shipping']) : 'FREE',
    'total'      => money($cart['total']),
    'count'      => $cart['count'],
    'free_above' => money($cart['free_above']),
    'free_left'  => max(0, $cart['free_above'] - $cart['payable']),
    'payable'    => $cart['payable'],
];
if ($withCoupon) {
    $summary['coupon_code']     = $cart['coupon_code'];
    $summary['coupon_discount'] = $cart['coupon_discount'] > 0 ? money($cart['coupon_discount']) : '';
    $summary['coupon_message']  = $cart['coupon_message'];
}

// Compact items for checkout summary
$compact = [];
foreach ($cart['items'] as $it) {
    if ($it['eff_qty'] <= 0) { continue; }
    $compact[] = [
        'id'    => $it['id'],
        'name'  => $it['name'],
        'image' => $it['image'],
        'qty'   => $it['eff_qty'],
        'line'  => money($it['line_total']),
    ];
}

json_out(['count' => $cart['count'], 'html' => $html, 'items' => $compact, 'summary' => $summary]);
