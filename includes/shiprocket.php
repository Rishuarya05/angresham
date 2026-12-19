<?php
/**
 * AngResham — Shiprocket helper (cURL based).
 * Auth token is cached in the settings table to avoid re-login each call.
 * Credentials live server-side only and are never exposed to the frontend.
 */
if (!defined('ROOT_PATH')) { require_once __DIR__ . '/../config/config.php'; }

function sr_config(): array {
    static $cfg = null;
    if ($cfg === null) { $cfg = require ROOT_PATH . '/config/shiprocket-config.php'; }
    return $cfg;
}

/** True when real credentials have been configured (not the placeholders). */
function sr_configured(): bool {
    $c = sr_config();
    return $c['email'] !== 'YOUR_SHIPROCKET_EMAIL'
        && $c['password'] !== 'YOUR_SHIPROCKET_PASSWORD'
        && $c['email'] !== '' && $c['password'] !== '';
}

/** Shiprocket in use: credentials set AND switched on in Admin → Settings → Shipping. Otherwise shipments run in manual mode. */
function sr_active(): bool {
    return sr_configured() && get_setting('shiprocket_enabled', 'true') !== 'false';
}

/** Low-level Shiprocket API call. @return [int $code, array|null $json, string $err] */
function sr_api(string $method, string $path, array $body = [], ?string $token = null): array {
    $cfg = sr_config();
    $ch  = curl_init(rtrim($cfg['base_url'], '/') . '/' . ltrim($path, '/'));

    $headers = ['Content-Type: application/json'];
    if ($token) { $headers[] = 'Authorization: Bearer ' . $token; }

    $opts = [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER     => $headers,
        CURLOPT_CUSTOMREQUEST  => strtoupper($method),
        CURLOPT_TIMEOUT        => 30,
    ];
    if ($body && strtoupper($method) !== 'GET') { $opts[CURLOPT_POSTFIELDS] = json_encode($body); }
    if ($body && strtoupper($method) === 'GET')  { /* caller appends query string */ }
    curl_setopt_array($ch, $opts);

    $raw  = curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $err  = curl_error($ch);
    curl_close($ch);

    return [$code, $raw !== false ? json_decode($raw, true) : null, $err];
}

/** Get a valid auth token, refreshing via /auth/login when needed. */
function sr_token(): ?string {
    $token  = get_setting('shiprocket_token', '');
    $expiry = (int)get_setting('shiprocket_token_expiry', '0');
    if ($token && $expiry > time() + 3600) { return $token; }

    $cfg = sr_config();
    [$code, $resp] = sr_api('POST', 'auth/login', ['email' => $cfg['email'], 'password' => $cfg['password']]);
    if ($code === 200 && !empty($resp['token'])) {
        set_setting('shiprocket_token', $resp['token'], 'text', 'shipping');
        set_setting('shiprocket_token_expiry', (string)(time() + 9 * 24 * 3600), 'number', 'shipping');
        return $resp['token'];
    }
    return null;
}

/** Check courier serviceability between two pincodes. */
function sr_serviceability(string $pickupPin, string $deliveryPin, float $weight, bool $cod): array {
    $token = sr_token();
    if (!$token) { return [0, null, 'auth failed']; }
    $qs = http_build_query([
        'pickup_postcode'   => $pickupPin,
        'delivery_postcode' => $deliveryPin,
        'weight'            => $weight,
        'cod'               => $cod ? 1 : 0,
    ]);
    return sr_api('GET', 'courier/serviceability/?' . $qs, [], $token);
}

/**
 * Can a courier deliver to this pincode? true / false, or null when we can't tell (Shiprocket not
 * connected, or no answer) — callers then let the order through. Shares the one-day answer cache
 * with shipment/check-serviceability.php, so checkout rarely calls Shiprocket at all.
 */
function sr_pincode_serviceable(string $pincode): ?bool {
    $pincode = preg_replace('/\D/', '', $pincode);
    $cfg = sr_config();
    if (strlen($pincode) !== 6 || !sr_active() || ($cfg['pickup_pincode'] ?? '') === '') { return null; }
    $cacheFile = ROOT_PATH . '/logs/limits/pin-' . $pincode . '.json';
    $cached = is_file($cacheFile) && filemtime($cacheFile) > time() - 86400 ? json_decode((string)@file_get_contents($cacheFile), true) : null;
    if (is_array($cached) && array_key_exists('serviceable', $cached) && $cached['serviceable'] !== null) { return (bool)$cached['serviceable']; }
    try {
        [$code, $resp] = sr_serviceability((string)$cfg['pickup_pincode'], $pincode, (float)$cfg['default_weight'], false);
    } catch (Throwable $e) { return null; }
    if ($code !== 200) { return null; }
    $ok = !empty($resp['data']['available_courier_companies']);
    @file_put_contents($cacheFile, json_encode(['serviceable' => $ok, 'message' => $ok ? 'Delivery available to ' . $pincode . '.' : 'Sorry, delivery is currently unavailable for ' . $pincode . '.']), LOCK_EX);
    return $ok;
}

/**
 * Create a Shiprocket order + shipment for a confirmed local order and persist
 * shipment details. Returns the shipments row id, or null on failure.
 */
function create_shipment_for_order(int $orderId): ?int {
    // Skip if a shipment already exists
    $exists = db()->prepare("SELECT id FROM shipments WHERE order_id = ? LIMIT 1");
    $exists->execute([$orderId]);
    if ($exists->fetchColumn()) { return null; }

    // Gather order + address + items
    $o = db()->prepare(
        "SELECT o.*, a.full_name, a.phone, a.address_line1, a.address_line2, a.city, a.state, a.pincode, a.country
           FROM orders o JOIN addresses a ON a.id = o.address_id WHERE o.id = ? LIMIT 1"
    );
    $o->execute([$orderId]);
    $order = $o->fetch();
    if (!$order) { return null; }

    $it = db()->prepare("SELECT * FROM order_items WHERE order_id = ?");
    $it->execute([$orderId]);
    $items = $it->fetchAll();
    if (!$items) { return null; }

    // Determine COD vs prepaid
    $pm = db()->prepare("SELECT payment_gateway FROM payments WHERE order_id = ? ORDER BY id DESC LIMIT 1");
    $pm->execute([$orderId]);
    $isCod = $pm->fetchColumn() === 'cod';

    // If not configured, create a local 'manual' shipment placeholder so the
    // pipeline (admin / tracking) still works during development.
    if (!sr_active()) {
        $ins = db()->prepare(
            "INSERT INTO shipments (order_id, shipping_provider, status) VALUES (?, 'manual', 'pending')"
        );
        $ins->execute([$orderId]);
        return (int)db()->lastInsertId();
    }

    $token = sr_token();
    if (!$token) { return null; }
    $cfg = sr_config();

    $nameParts = preg_split('/\s+/', trim($order['full_name']), 2);
    $payload = [
        'order_id'            => $order['order_number'],
        'order_date'          => date('Y-m-d H:i', strtotime($order['placed_at'] ?: 'now')),
        'pickup_location'     => $cfg['pickup_location'],
        'billing_customer_name' => $nameParts[0],
        'billing_last_name'   => $nameParts[1] ?? '',
        'billing_address'     => trim($order['address_line1'] . ' ' . $order['address_line2']),
        'billing_city'        => $order['city'],
        'billing_pincode'     => $order['pincode'],
        'billing_state'       => $order['state'],
        'billing_country'     => $order['country'] ?: 'India',
        'billing_email'       => 'orders@angresham.com',
        'billing_phone'       => $order['phone'],
        'shipping_is_billing' => true,
        'order_items'         => array_map(fn($i) => [
            'name'         => $i['product_name'],
            'sku'          => $i['product_sku'] ?: ('AR-' . $i['product_id']),
            'units'        => (int)$i['quantity'],
            'selling_price'=> (float)$i['selling_price'],
        ], $items),
        'payment_method'      => $isCod ? 'COD' : 'Prepaid',
        'sub_total'           => (float)$order['total_amount'],
        'length'              => $cfg['default_length'],
        'breadth'             => $cfg['default_breadth'],
        'height'              => $cfg['default_height'],
        'weight'              => $cfg['default_weight'],
    ];

    [$code, $resp] = sr_api('POST', 'orders/create/adhoc', $payload, $token);
    if ($code !== 200 || empty($resp['order_id'])) { return null; }

    $ins = db()->prepare(
        "INSERT INTO shipments (order_id, shipping_provider, shiprocket_order_id, shiprocket_shipment_id, status)
         VALUES (?, 'shiprocket', ?, ?, 'pending')"
    );
    $ins->execute([$orderId, (string)$resp['order_id'], (string)($resp['shipment_id'] ?? '')]);
    $shipmentRowId = (int)db()->lastInsertId();

    // Attempt AWB assignment to obtain courier + AWB
    if (!empty($resp['shipment_id'])) {
        [$ac, $ar] = sr_api('POST', 'courier/assign/awb', ['shipment_id' => $resp['shipment_id']], $token);
        $awbData = $ar['response']['data'] ?? null;
        if ($awbData && !empty($awbData['awb_code'])) {
            db()->prepare(
                "UPDATE shipments SET awb_code = ?, courier_name = ?, tracking_url = ?, status = 'pickup_scheduled', pickup_scheduled_at = NOW() WHERE id = ?"
            )->execute([
                $awbData['awb_code'],
                $awbData['courier_name'] ?? '',
                'https://shiprocket.co/tracking/' . $awbData['awb_code'],
                $shipmentRowId,
            ]);
            db()->prepare("INSERT INTO tracking_events (shipment_id, status, message, event_time) VALUES (?, 'AWB Assigned', ?, NOW())")
                ->execute([$shipmentRowId, 'AWB ' . $awbData['awb_code'] . ' assigned (' . ($awbData['courier_name'] ?? '') . ')']);
        }
    }

    return $shipmentRowId;
}

/** Map a Shiprocket status string to our shipments.status enum. */
function sr_map_status(string $s): string {
    $s = strtolower($s);
    $map = [
        'pickup scheduled' => 'pickup_scheduled', 'pickup generated' => 'pickup_scheduled',
        'picked up' => 'picked_up', 'in transit' => 'in_transit', 'shipped' => 'in_transit',
        'out for delivery' => 'out_for_delivery', 'delivered' => 'delivered',
        'cancelled' => 'cancelled', 'canceled' => 'cancelled',
        'rto' => 'rto', 'rto initiated' => 'rto', 'rto delivered' => 'rto',
        'returned' => 'returned',
    ];
    foreach ($map as $needle => $val) { if (strpos($s, $needle) !== false) { return $val; } }
    return 'in_transit';
}
