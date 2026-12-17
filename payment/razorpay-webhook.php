<?php
/**
 * AngResham — Razorpay webhook receiver.
 * Razorpay dashboard → Webhooks: switch on payment.authorized, payment.captured, payment.failed, order.paid, refund.processed.
 */
require_once __DIR__ . '/../config/config.php';
require_once ROOT_PATH . '/includes/razorpay.php';

$raw       = file_get_contents('php://input');
$signature = $_SERVER['HTTP_X_RAZORPAY_SIGNATURE'] ?? '';

// Verify authenticity
if (!rzp_verify_webhook_signature($raw, $signature)) {
    http_response_code(400);
    echo 'invalid signature';
    exit;
}

$event = json_decode($raw, true);
$type  = $event['event'] ?? '';
$pay   = $event['payload']['payment']['entity'] ?? [];
$rzo   = $event['payload']['order']['entity'] ?? [];

/**
 * Our payments row for a Razorpay order. If that id isn't known (an attempt saved before every attempt had its
 * own row), the order number we gave Razorpay finds the order and the attempt gets a row now.
 */
function wh_payment_row(string $rzpOrderId, array $notes, string $receipt, int $paise): ?array {
    if ($rzpOrderId === '') { return null; }
    $find = function () use ($rzpOrderId) {
        $s = db()->prepare("SELECT * FROM payments WHERE razorpay_order_id = ? ORDER BY id DESC LIMIT 1");
        $s->execute([$rzpOrderId]);
        return $s->fetch() ?: null;
    };
    if ($row = $find()) { return $row; }
    $o = db()->prepare("SELECT id FROM orders WHERE order_number = ? LIMIT 1");
    $o->execute([(string)($notes['order_number'] ?? '') ?: $receipt]);
    if (!($orderId = (int)$o->fetchColumn())) { return null; }
    db()->prepare("INSERT INTO payments (order_id, payment_gateway, razorpay_order_id, amount, currency, payment_method, status) VALUES (?, 'razorpay', ?, ?, 'INR', 'razorpay', 'pending')")
        ->execute([$orderId, $rzpOrderId, $paise / 100]);
    return $find();
}

try {
    switch ($type) {
        case 'payment.authorized':
        case 'payment.captured':
        case 'order.paid':
            $rzpOrderId = (string)($pay['order_id'] ?? '');
            $paymentId  = (string)($pay['id'] ?? '');
            $row = $paymentId === '' ? null : wh_payment_row($rzpOrderId, (array)($rzo['notes'] ?? $pay['notes'] ?? []), (string)($rzo['receipt'] ?? ''), (int)($pay['amount'] ?? 0));
            if ($row) {
                $ok = ($pay['status'] ?? '') === 'captured' || rzp_confirm_payment($paymentId, $rzpOrderId) === 'captured';
                // Same steps as the browser confirmation (whichever arrives first wins): confirm, take stock,
                // empty the bag, redeem the promo, email customer + store, book courier, low-stock check.
                if ($ok) { finalize_paid_order((int)$row['order_id'], $paymentId, null, 'webhook', (int)$row['id']); }
            }
            break;

        case 'payment.failed':
            // One try failed. A later (or earlier) try may have worked, so never overwrite a payment that arrived.
            $s = db()->prepare("SELECT id, order_id FROM payments WHERE razorpay_order_id = ? AND status NOT IN ('captured', 'refunded') ORDER BY id DESC LIMIT 1");
            $s->execute([(string)($pay['order_id'] ?? '')]);
            if ($row = $s->fetch()) {
                db()->prepare("UPDATE payments SET status = 'failed', failed_at = NOW() WHERE id = ? AND status NOT IN ('captured', 'refunded')")->execute([$row['id']]);
                db()->prepare("UPDATE orders SET payment_status = 'failed' WHERE id = ? AND payment_status = 'unpaid'")->execute([(int)$row['order_id']]);
            }
            break;

        case 'refund.processed':
            $refund    = $event['payload']['refund']['entity'] ?? [];
            $paymentId = (string)($refund['payment_id'] ?? '');
            $refundId  = (string)($refund['id'] ?? '');
            if ($paymentId !== '' && $refundId !== '') {
                $s = db()->prepare("SELECT * FROM payments WHERE razorpay_payment_id = ? ORDER BY id DESC LIMIT 1");
                $s->execute([$paymentId]);
                if ($row = $s->fetch()) {
                    $amt = isset($refund['amount']) ? $refund['amount'] / 100 : (float)$row['amount'];
                    mark_order_refunded((int)$row['order_id'], $refundId, $amt, $amt < (float)$row['amount'], 'webhook', (int)$row['id']);
                }
            }
            break;
    }
} catch (Throwable $e) {
    error_log('Razorpay webhook ' . $type . ': ' . $e->getMessage());
    http_response_code(500);          // Razorpay sends it again later
    echo 'error';
    exit;
}

http_response_code(200);
echo 'ok';
