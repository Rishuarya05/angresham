<?php
/** AngResham — Pincode serviceability check (used by product delivery checker). */
require_once __DIR__ . '/../config/config.php';
require_once ROOT_PATH . '/includes/shiprocket.php';

$pincode = preg_replace('/\D/', '', $_GET['pincode'] ?? $_POST['pincode'] ?? '');
if (strlen($pincode) !== 6) {
    json_out(['serviceable' => false, 'message' => 'Please enter a valid 6-digit pincode.']);
}

$cfg = sr_config();
$pickup = $cfg['pickup_pincode'] ?? '';

// Shiprocket isn't connected yet, so we genuinely can't verify this pincode — say so instead of promising delivery.
if (!sr_active() || $pickup === '') {
    json_out([
        'serviceable' => null,
        'status'      => 'unverified',
        'message'     => 'We ship across India. Delivery to ' . $pincode . ' will be confirmed when you place your order.',
    ]);
}

// One answer per pincode is kept for a day, and one visitor can't use up the courier's API
$cacheFile = ROOT_PATH . '/logs/limits/pin-' . $pincode . '.json';
$cached = is_file($cacheFile) && filemtime($cacheFile) > time() - 86400 ? json_decode((string)@file_get_contents($cacheFile), true) : null;
if (is_array($cached) && isset($cached['serviceable'])) { json_out($cached); }
if ($wait = rate_limit_hit('pincode', client_ip(), 30, 600)) {
    json_out(['serviceable' => null, 'message' => 'Too many pincodes checked. Please wait ' . wait_text($wait) . '.'], 429);
}
$answer = function (array $a) use ($cacheFile): void { @file_put_contents($cacheFile, json_encode($a), LOCK_EX); json_out($a); };

[$code, $resp] = sr_serviceability($pickup, $pincode, $cfg['default_weight'], false);
$couriers = $resp['data']['available_courier_companies'] ?? [];

if ($code === 200 && !empty($couriers)) {
    $eta = $couriers[0]['estimated_delivery_days'] ?? '4-7';
    $answer(['serviceable' => true, 'message' => 'Delivery available to ' . $pincode . ' · approx ' . $eta . ' days.']);
}

if ($code === 200) { $answer(['serviceable' => false, 'message' => 'Sorry, delivery is currently unavailable for ' . $pincode . '.']); }
json_out(['serviceable' => null, 'message' => 'We couldn\'t check this pincode right now. Delivery to ' . $pincode . ' will be confirmed when you place your order.']);
