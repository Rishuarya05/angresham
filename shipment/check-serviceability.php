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

[$code, $resp] = sr_serviceability($pickup, $pincode, $cfg['default_weight'], false);
$couriers = $resp['data']['available_courier_companies'] ?? [];

if ($code === 200 && !empty($couriers)) {
    $eta = $couriers[0]['estimated_delivery_days'] ?? '4-7';
    json_out(['serviceable' => true, 'message' => 'Delivery available to ' . $pincode . ' · approx ' . $eta . ' days.']);
}

json_out(['serviceable' => false, 'message' => 'Sorry, delivery is currently unavailable for ' . $pincode . '.']);
