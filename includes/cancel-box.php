<?php
/**
 * AngResham — "Changed your mind?" card that lets a customer cancel their order.
 * Include with $order (orders row), $shipment (row|null|false) and $cancelBack (e.g. 'orders/order-details.php?order=…').
 * Optional: $cancelPhone — the phone the visitor proved on Track Order.
 */
$cbGateway = (string)db()->query("SELECT payment_gateway FROM payments WHERE order_id = " . (int)$order['id'] . " ORDER BY id DESC LIMIT 1")->fetchColumn();
$cbCan     = customer_can_cancel($order, $shipment ?: null);
$cbPaid    = $order['payment_status'] === 'paid' && $cbGateway !== 'cod';
$cbShipped = in_array($order['order_status'], ['shipped'], true) || ($shipment && in_array($shipment['status'], ['picked_up', 'in_transit', 'out_for_delivery'], true));
?>
<style>
.cancel-card { margin: 0 0 16px; padding: 18px 20px; border-radius: 18px; background: #fff; border: 1px solid #ECDFCD; box-shadow: 0 10px 26px -20px rgba(110,17,36,.35); }
.cancel-card summary { list-style: none; display: flex; align-items: center; gap: 12px; cursor: pointer; }
.cancel-card summary::-webkit-details-marker { display: none; }
.cancel-card .cc-ic { width: 40px; height: 40px; flex: 0 0 auto; border-radius: 12px; display: grid; place-items: center; background: #FCE8EB; color: #B3324A; }
.cancel-card .cc-txt { flex: 1; min-width: 0; }
.cancel-card .cc-txt b { display: block; font-size: 15px; color: #33161C; }
.cancel-card .cc-txt small { display: block; font-size: 13px; color: #8A6E72; margin-top: 2px; }
.cancel-card .cc-open { flex: 0 0 auto; padding: 9px 16px; border-radius: 999px; border: 1.5px solid #E6B0AA; color: #B3324A; font-weight: 600; font-size: 13px; background: #fff; }
.cancel-card[open] .cc-open { display: none; }
.cancel-card form { margin-top: 16px; padding-top: 16px; border-top: 1px dashed #ECDFCD; display: grid; gap: 12px; }
.cancel-card label { font-size: 12px; font-weight: 600; letter-spacing: .08em; text-transform: uppercase; color: #8F5A62; }
.cancel-card select { width: 100%; padding: 12px 14px; border-radius: 12px; border: 1px solid #E6DACA; background: #FFFDF9; font: inherit; font-size: 14px; }
.cancel-card .cc-money { padding: 12px 14px; border-radius: 12px; background: #FBF6EE; font-size: 13.5px; line-height: 1.55; color: #33161C; }
.cancel-card .cc-actions { display: flex; gap: 10px; flex-wrap: wrap; }
.cancel-card .cc-go { flex: 1 1 180px; padding: 13px 18px; border: 0; border-radius: 999px; background: #B3324A; color: #fff; font: inherit; font-weight: 600; font-size: 14px; cursor: pointer; }
.cancel-card .cc-go:hover { background: #962338; }
.cancel-card .cc-keep { flex: 1 1 140px; padding: 12px 18px; border-radius: 999px; border: 1.5px solid #D8C6AE; background: #fff; color: #6E1124; font: inherit; font-weight: 600; font-size: 14px; cursor: pointer; }
@media (max-width: 480px) {   /* phones: the button drops under the text instead of squeezing it */
    .cancel-card { padding: 16px; }
    .cancel-card summary { flex-wrap: wrap; }
    .cancel-card .cc-txt { flex: 1 1 calc(100% - 52px); }
    .cancel-card .cc-open { flex: 1 1 100%; text-align: center; }
}
.cancel-note { margin: 0 0 16px; padding: 14px 18px; border-radius: 16px; background: #FBF6EE; border: 1px solid #ECDFCD; font-size: 13.5px; color: #5A4330; line-height: 1.55; }
.cancel-flash { margin: 0 0 16px; padding: 14px 18px; border-radius: 16px; font-size: 14px; line-height: 1.55; }
.cancel-flash.ok { background: #E7F4EC; color: #1E6B45; border: 1px solid #C3E3CF; }
.cancel-flash.bad { background: #FDE9EC; color: #A02A3C; border: 1px solid #F2C8D0; }
</style>
<?php if (!empty($_SESSION['flash_type'])): ?>
    <p class="cancel-flash <?= $_SESSION['flash_type'] === 'ok' ? 'ok' : 'bad' ?>" role="status"><?= e((string)($_SESSION['flash'] ?? '')) ?></p>
    <?php unset($_SESSION['flash'], $_SESSION['flash_type']); ?>
<?php endif; ?>
<?php if ($cbCan): ?>
    <details class="cancel-card" id="cancel">
        <summary>
            <span class="cc-ic"><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round"><circle cx="12" cy="12" r="9"/><path d="M15 9l-6 6M9 9l6 6"/></svg></span>
            <span class="cc-txt"><b>Changed your mind?</b><small>You can cancel this order until it's handed to the courier.</small></span>
            <span class="cc-open">Cancel order</span>
        </summary>
        <form method="post" action="<?= url('orders/cancel-order.php') ?>" onsubmit="return confirm('Cancel order <?= e($order['order_number']) ?>? This can\'t be undone.')">
            <?= csrf_field() ?>
            <input type="hidden" name="order_id" value="<?= (int)$order['id'] ?>">
            <input type="hidden" name="back" value="<?= e($cancelBack) ?>">
            <?php if (!empty($cancelPhone)): ?><input type="hidden" name="phone" value="<?= e($cancelPhone) ?>"><?php endif; ?>
            <div>
                <label for="ccReason">Why are you cancelling?</label>
                <select id="ccReason" name="reason" required>
                    <?php foreach (cancel_reasons() as $r): ?><option><?= e($r) ?></option><?php endforeach; ?>
                </select>
            </div>
            <p class="cc-money">
                <?php if ($cbPaid): ?>
                    You paid <?= e(money($order['total_amount'])) ?> online. We'll refund it to your original payment method — it usually shows within <b>5–7 working days</b>.
                <?php elseif ($cbGateway === 'cod'): ?>
                    This is a Cash on Delivery order, so there's <b>nothing to pay or refund</b>.
                <?php else: ?>
                    Your payment hasn't gone through, so <b>you won't be charged</b>.
                <?php endif; ?>
                You'll get a confirmation by email.
            </p>
            <div class="cc-actions">
                <button type="submit" class="cc-go">Yes, cancel this order</button>
                <button type="button" class="cc-keep" onclick="this.closest('details').open = false">Keep my order</button>
            </div>
        </form>
    </details>
<?php elseif ($cbShipped): ?>
    <p class="cancel-note">Your order is already on its way, so it can't be cancelled now. Once it arrives you can request a return from <b>My Orders</b> within <?= (int)return_window_days() ?> days.</p>
<?php endif; ?>
<script>if (location.hash === '#cancel') { var cc = document.getElementById('cancel'); if (cc) { cc.open = true; cc.scrollIntoView({ block: 'center' }); } }</script>
