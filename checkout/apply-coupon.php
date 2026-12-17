<?php
/** AngResham — Apply / remove a promo code for this session (AJAX). Validated against the live cart. */
require_once __DIR__ . '/../config/config.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') { json_out(['success' => false, 'message' => 'Method not allowed.'], 405); }
if (!verify_csrf($_POST['csrf'] ?? '')) { json_out(['success' => false, 'message' => 'Session expired. Please refresh.'], 419); }

if (($_POST['action'] ?? '') === 'remove') {
    unset($_SESSION['coupon_code']);
    json_out(['success' => true, 'removed' => true, 'message' => 'Promo code removed.']);
}

if ($wait = rate_limit_hit('coupon', client_ip(), 30, 600)) {      // codes can't be guessed endlessly
    json_out(['success' => false, 'message' => 'Too many codes tried. Please wait ' . wait_text($wait) . '.'], 429);
}

$pairs = is_logged_in() ? db_cart_pairs() : parse_guest_cart($_POST['items'] ?? '[]');
$cart  = compute_cart($pairs);
if ($cart['payable'] <= 0) {
    json_out(['success' => false, 'message' => 'Add a saree to your cart before applying a code.'], 422);
}

$res = coupon_evaluate((string)($_POST['code'] ?? ''), (float)$cart['payable']);
if (!$res['ok']) {
    json_out(['success' => false, 'message' => $res['message']], 422);
}

$_SESSION['coupon_code'] = $res['coupon']['code'];
json_out([
    'success'  => true,
    'code'     => $res['coupon']['code'],
    'discount' => money($res['discount']),
    'message'  => $res['message'],
]);
