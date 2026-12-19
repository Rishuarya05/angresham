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
    $ch  = curl_init(rtrim((string)($cfg['api_base'] ?? 'https://api.razorpay.com/v1'), '/') . '/' . ltrim($path, '/'));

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

/**
 * Ask Razorpay what really happened to a payment, and capture it if it is only authorised
 * (an authorised payment goes back to the customer after a few days unless it is captured).
 * Returns 'captured' | 'failed' (not paid, refunded, or for another Razorpay order) | 'unknown' (Razorpay didn't answer).
 */
function rzp_confirm_payment(string $paymentId, string $rzpOrderId): string {
    $path = 'payments/' . rawurlencode($paymentId);
    [$code, $p] = rzp_api('GET', $path);
    if ($code !== 200 || !is_array($p)) { return in_array($code, [400, 404], true) ? 'failed' : 'unknown'; }
    if (($p['order_id'] ?? '') !== $rzpOrderId) { return 'failed'; }
    // Belt and braces: the money Razorpay holds must be exactly what we asked for this Razorpay order.
    $want = db()->prepare("SELECT amount, order_id FROM payments WHERE razorpay_order_id = ? ORDER BY id DESC LIMIT 1");
    $want->execute([$rzpOrderId]);
    if (($w = $want->fetch()) && (int)round((float)$w['amount'] * 100) !== (int)($p['amount'] ?? -1)) {
        if (function_exists('log_activity')) {
            log_activity('payment_amount_mismatch', 'order', (int)$w['order_id'], 'Payment ' . $paymentId . ' is for ' . money(((int)($p['amount'] ?? 0)) / 100) . ' but the order needs ' . money((float)$w['amount']) . ' — not accepted', 'system');
        }
        return 'failed';
    }
    if (($p['status'] ?? '') === 'authorized') {
        rzp_api('POST', $path . '/capture', ['amount' => (int)$p['amount'], 'currency' => $p['currency'] ?? 'INR']);
        [$code, $p] = rzp_api('GET', $path);          // also right when another request captured it at the same moment
        if ($code !== 200 || !is_array($p) || ($p['status'] ?? '') === 'authorized') { return 'unknown'; }
    }
    return ($p['status'] ?? '') === 'captured' ? 'captured' : 'failed';
}

/**
 * Look for money that arrived for an unpaid order but never reached us (tab closed, webhook missed)
 * and confirm the order. Returns true when a payment was found.
 */
function rzp_reconcile_order(int $orderId, string $actor = 'system'): bool {
    $s = db()->prepare("SELECT id, razorpay_order_id FROM payments WHERE order_id = ? AND razorpay_order_id IS NOT NULL AND status NOT IN ('captured', 'refunded') ORDER BY id DESC");
    $s->execute([$orderId]);
    $found = false;
    foreach ($s->fetchAll() as $row) {
        [$code, $r] = rzp_api('GET', 'orders/' . rawurlencode($row['razorpay_order_id']) . '/payments');
        if ($code !== 200) { continue; }
        foreach ($r['items'] ?? [] as $p) {
            if (!in_array($p['status'] ?? '', ['captured', 'authorized'], true)) { continue; }
            if (rzp_confirm_payment((string)$p['id'], (string)$row['razorpay_order_id']) !== 'captured') { continue; }
            finalize_paid_order($orderId, (string)$p['id'], null, $actor, (int)$row['id']);
            $found = true;
        }
    }
    return $found;
}
