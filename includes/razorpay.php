<?php
/**
 * AngResham — Razorpay helper (cURL based, no external SDK required).
 * Secret key never leaves the server.
 */
if (!defined('ROOT_PATH')) { require_once __DIR__ . '/../config/config.php'; }

function rzp_config(): array {
    static $cfg = null;
    if ($cfg === null) { $cfg = require ROOT_PATH . '/config/razorpay-config.php'; }
    return $cfg;
}

/**
 * Call the Razorpay REST API with HTTP Basic auth.
 * @return array [int $httpCode, array|null $json, string $rawError]
 */
function rzp_api(string $method, string $path, array $body = []): array {
    $cfg = rzp_config();
    $ch  = curl_init('https://api.razorpay.com/v1/' . ltrim($path, '/'));

    $opts = [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_USERPWD        => $cfg['key_id'] . ':' . $cfg['key_secret'],
        CURLOPT_HTTPHEADER     => ['Content-Type: application/json'],
        CURLOPT_CUSTOMREQUEST  => strtoupper($method),
        CURLOPT_TIMEOUT        => 30,
    ];
    if ($body && strtoupper($method) !== 'GET') {
        $opts[CURLOPT_POSTFIELDS] = json_encode($body);
    }
    curl_setopt_array($ch, $opts);

    $raw  = curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $err  = curl_error($ch);
    curl_close($ch);

    $json = $raw !== false ? json_decode($raw, true) : null;
    return [$code, $json, $err];
}

/** Create a Razorpay order. Amount is in paise (integer). */
function rzp_create_order(int $amountPaise, string $receipt, array $notes = []): array {
    return rzp_api('POST', 'orders', [
        'amount'   => $amountPaise,
        'currency' => rzp_config()['currency'] ?? 'INR',
        'receipt'  => $receipt,
        'notes'    => $notes,
    ]);
}

/** Verify the checkout signature: HMAC_SHA256(order_id|payment_id, key_secret). */
function rzp_verify_payment_signature(string $orderId, string $paymentId, string $signature): bool {
    $expected = hash_hmac('sha256', $orderId . '|' . $paymentId, rzp_config()['key_secret']);
    return hash_equals($expected, $signature);
}

/** Verify a webhook payload signature against the configured webhook secret. */
function rzp_verify_webhook_signature(string $rawBody, string $signature): bool {
    $secret = rzp_config()['webhook_secret'] ?? '';
    if ($secret === '') { return false; }
    $expected = hash_hmac('sha256', $rawBody, $secret);
    return hash_equals($expected, $signature);
}
