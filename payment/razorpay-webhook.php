<?php
/** AngResham — Razorpay webhook receiver.
 *  Handles: payment.captured, payment.failed, order.paid, refund.processed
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

function wh_find_payment_by_rzp_order(?string $rzpOrderId) {
    if (!$rzpOrderId) { return null; }
    $s = db()->prepare("SELECT * FROM payments WHERE razorpay_order_id = ? ORDER BY id DESC LIMIT 1");
    $s->execute([$rzpOrderId]);
    return $s->fetch();
}

try {
    switch ($type) {
        case 'payment.captured':
        case 'order.paid':
            $entity     = $event['payload']['payment']['entity'] ?? ($event['payload']['order']['entity'] ?? []);
            $rzpOrderId = $entity['order_id'] ?? ($entity['id'] ?? null);
            $paymentId  = $entity['id'] ?? null;
            $pay = wh_find_payment_by_rzp_order($rzpOrderId);
            if ($pay) {
                // Same steps as the browser confirmation (whichever arrives first wins): confirm, take stock,
                // empty the bag, redeem the promo, email customer + store, book courier, low-stock check.
                finalize_paid_order((int)$pay['order_id'], $paymentId, null, 'webhook');
            }
            break;

        case 'payment.failed':
            $entity     = $event['payload']['payment']['entity'] ?? [];
            $rzpOrderId = $entity['order_id'] ?? null;
            $pay = wh_find_payment_by_rzp_order($rzpOrderId);
            if ($pay) {
                db()->prepare("UPDATE payments SET status = 'failed', failed_at = NOW() WHERE id = ?")->execute([$pay['id']]);
                db()->prepare("UPDATE orders SET payment_status = 'failed' WHERE id = ? AND payment_status <> 'paid'")->execute([(int)$pay['order_id']]);
            }
            break;

        case 'refund.processed':
            $entity    = $event['payload']['refund']['entity'] ?? [];
            $paymentId = $entity['payment_id'] ?? null;
            $refundId  = $entity['id'] ?? null;
            if ($paymentId) {
                $s = db()->prepare("SELECT * FROM payments WHERE razorpay_payment_id = ? ORDER BY id DESC LIMIT 1");
                $s->execute([$paymentId]); $pay = $s->fetch();
                if ($pay) {
                    $amt = isset($entity['amount']) ? $entity['amount'] / 100 : (float)$pay['amount'];
                    mark_order_refunded((int)$pay['order_id'], (string)$refundId, $amt, $amt < (float)$pay['amount'], 'webhook');
                }
            }
            break;
    }
} catch (Throwable $e) {
    http_response_code(500);
    echo 'error';
    exit;
}

http_response_code(200);
echo 'ok';
