<?php
/** AngResham — Admin: Payment Details */
require_once __DIR__ . '/../../config/config.php';
require_once ROOT_PATH . '/includes/auth.php';
require_admin();

$id = (int)($_GET['id'] ?? 0);
$stmt = db()->prepare(
    "SELECT p.*, o.order_number, o.total_amount AS order_total, o.payment_status AS order_payment_status,
            u.full_name, u.phone, u.email
       FROM payments p JOIN orders o ON o.id=p.order_id JOIN users u ON u.id=o.user_id WHERE p.id = ? LIMIT 1"
);
$stmt->execute([$id]);
$p = $stmt->fetch();

$admin_title = 'Payment Details';
$admin_active = 'payments';
require_once ROOT_PATH . '/includes/admin-header.php';

if (!$p) {
    echo '<div class="alert bad">Payment not found.</div><a class="btn btn-primary" href="' . e(url('admin/payments/manage-payments.php')) . '">Back</a>';
    require_once ROOT_PATH . '/includes/admin-footer.php'; exit;
}
$badge = ['captured'=>'ok','failed'=>'bad','refunded'=>'muted','pending'=>'warn','created'=>'warn','authorized'=>'info'][$p['status']] ?? 'muted';
?>
<a class="btn btn-outline btn-sm" href="<?= url('admin/payments/manage-payments.php') ?>">← All Payments</a>
<div class="panel" style="margin-top:14px;">
    <div class="panel-head"><h3>Payment for <?= e($p['order_number']) ?></h3><span class="badge <?= $badge ?>"><?= ucfirst($p['status']) ?></span></div>
    <div class="form-grid">
        <div><small style="color:var(--muted)">Customer</small><br><b><?= e($p['full_name']) ?></b></div>
        <div><small style="color:var(--muted)">Phone</small><br><b><?= e($p['phone']) ?></b></div>
        <div><small style="color:var(--muted)">Gateway</small><br><b><?= strtoupper($p['payment_gateway']) ?></b></div>
        <div><small style="color:var(--muted)">Method</small><br><b><?= e($p['payment_method'] ?: '—') ?></b></div>
        <div><small style="color:var(--muted)">Amount</small><br><b><?= money($p['amount']) ?> <?= e($p['currency']) ?></b></div>
        <div><small style="color:var(--muted)">Order Total</small><br><b><?= money($p['order_total']) ?></b></div>
        <div><small style="color:var(--muted)">Razorpay Order ID</small><br><b><?= e($p['razorpay_order_id'] ?: '—') ?></b></div>
        <div><small style="color:var(--muted)">Razorpay Payment ID</small><br><b><?= e($p['razorpay_payment_id'] ?: '—') ?></b></div>
        <div><small style="color:var(--muted)">Refund ID</small><br><b><?= e($p['refund_id'] ?: '—') ?></b></div>
        <div><small style="color:var(--muted)">Paid At</small><br><b><?= $p['paid_at'] ? date('d M Y, h:i A', strtotime($p['paid_at'])) : '—' ?></b></div>
    </div>
</div>

<div class="panel">
    <div class="panel-head"><h3>Actions</h3></div>
    <div style="display:flex;gap:10px;flex-wrap:wrap;">
        <a class="btn btn-outline btn-sm" href="<?= url('admin/orders/order-details.php?id='.(int)$p['order_id']) ?>">View Order</a>
        <?php if ($p['payment_gateway'] === 'razorpay' && payment_refundable($p) > 0): ?>
            <button class="btn btn-outline btn-sm" id="refundBtn" data-order="<?= (int)$p['order_id'] ?>">Refund <?= e(money_exact(payment_refundable($p))) ?></button>
        <?php endif; ?>
    </div>
    <p style="color:var(--muted);font-size:12.5px;margin-top:10px;">Verify payment status is reconciled automatically via the Razorpay webhook (payment.captured / refund.processed).</p>
</div>
<script<?= csp_nonce_attr() ?>>
document.addEventListener('DOMContentLoaded', function () {
    var b = document.getElementById('refundBtn');
    if (b) b.addEventListener('click', function () {
        AGAdmin.confirm('Refund the full amount to the customer\'s original payment method?', true).then(function (ok) {
            if (!ok) return;
            b.disabled = true; b.textContent = 'Processing…';
            AGAdmin.post('/payment/refund.php', { order_id: b.getAttribute('data-order') })
                .then(function (r) { AGAdmin.toast(r.success?'Refund initiated.':(r.message||'Failed'), r.success?'':'bad'); if (r.success) setTimeout(function(){location.reload();},900); else { b.disabled=false; b.textContent='Initiate Refund'; } })
                .catch(function(){ AGAdmin.toast('Network error','bad'); b.disabled=false; b.textContent='Initiate Refund'; });
        });
    });
});
</script>
<?php require_once ROOT_PATH . '/includes/admin-footer.php'; ?>
