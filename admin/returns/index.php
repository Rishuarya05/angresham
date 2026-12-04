<?php
/** AngResham — Admin: return & refund requests (customer returns and refunds owed on cancelled prepaid orders). */
require_once __DIR__ . '/../../config/config.php';
require_once ROOT_PATH . '/includes/auth.php';
require_admin();

$filter = in_array($_GET['filter'] ?? '', ['open', 'refunded', 'rejected', 'all'], true) ? $_GET['filter'] : 'open';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && verify_csrf($_POST['csrf'] ?? '')) {
    $id   = (int)($_POST['id'] ?? 0);
    $do   = $_POST['do'] ?? '';
    $note = trim((string)($_POST['admin_note'] ?? ''));
    $s = db()->prepare("SELECT rr.*, o.order_status FROM refund_requests rr JOIN orders o ON o.id = rr.order_id WHERE rr.id = ?");
    $s->execute([$id]);
    if ($req = $s->fetch()) {
        $orderId = (int)$req['order_id'];
        $setNote = $note !== '' ? $note : $req['admin_note'];
        if (in_array($do, ['approve', 'reject', 'refunded'], true)) {
            log_activity('return', 'order', $orderId, ['approve' => 'Return approved', 'reject' => 'Return declined', 'refunded' => 'Refund marked as sent'][$do] . ($note !== '' ? ' — ' . $note : ''), 'admin');
        }
        if ($do === 'approve') {
            db()->prepare("UPDATE refund_requests SET status = 'approved', admin_note = ? WHERE id = ?")->execute([$setNote, $id]);
            send_order_status_email($orderId, 'Your return has been approved',
                '<p>We\'ve approved your return. Our courier partner will contact you to arrange a pickup. Once the saree reaches us and passes a quick check, your refund will be processed.</p>'
                . ($note !== '' ? '<p><b>Note:</b> ' . nl2br(e($note)) . '</p>' : ''));
        } elseif ($do === 'reject') {
            db()->prepare("UPDATE refund_requests SET status = 'rejected', admin_note = ?, processed_at = NOW() WHERE id = ?")->execute([$setNote, $id]);
            if ($req['order_status'] === 'return_requested') {
                db()->prepare("UPDATE orders SET order_status = 'delivered' WHERE id = ?")->execute([$orderId]);
            }
            send_order_status_email($orderId, 'About your return request',
                '<p>We\'re sorry — we couldn\'t accept this return.</p>' . ($note !== '' ? '<p><b>Reason:</b> ' . nl2br(e($note)) . '</p>' : '') . '<p>Reply to this email if you\'d like to discuss it.</p>');
        } elseif ($do === 'refunded') {
            db()->beginTransaction();
            db()->prepare("UPDATE refund_requests SET status = 'refunded', admin_note = ?, processed_at = NOW() WHERE id = ?")->execute([$setNote, $id]);
            db()->prepare("UPDATE orders SET order_status = 'refunded', payment_status = IF(payment_status = 'paid', 'refunded', payment_status) WHERE id = ?")->execute([$orderId]);
            db()->commit();
            // A returned saree comes back to the shelf. (Cancelled orders were restocked when cancelled,
            // and orders already marked "Returned" were restocked then — so only delivered ones here.)
            if (in_array($req['order_status'], ['delivered', 'return_requested'], true)) { restock_order($orderId); }
            send_order_status_email($orderId, 'Your refund has been processed',
                '<p>Your refund of <b>' . e(money($req['refund_amount'])) . '</b> has been processed. Bank and UPI refunds usually show within 5–7 working days.</p>');
        }
    }
    redirect('admin/returns/index.php?filter=' . $filter);
}

$where = match ($filter) {
    'refunded' => "WHERE rr.status = 'refunded'",
    'rejected' => "WHERE rr.status IN ('rejected','cancelled')",
    'all'      => '',
    default    => "WHERE rr.status IN ('requested','approved','processing')",
};
$rows = db()->query(
    "SELECT rr.*, o.order_number, o.order_status, o.payment_status, o.total_amount, u.full_name, u.email, u.phone,
            (SELECT payment_gateway FROM payments p WHERE p.order_id = o.id ORDER BY p.id DESC LIMIT 1) AS gateway
       FROM refund_requests rr JOIN orders o ON o.id = rr.order_id JOIN users u ON u.id = rr.user_id
       $where ORDER BY rr.status = 'requested' DESC, rr.id DESC LIMIT 300"
)->fetchAll();
$counts = db()->query("SELECT status, COUNT(*) FROM refund_requests GROUP BY status")->fetchAll(PDO::FETCH_KEY_PAIR);
$openCount = (int)($counts['requested'] ?? 0) + (int)($counts['approved'] ?? 0) + (int)($counts['processing'] ?? 0);

$admin_title      = 'Returns & Refunds';
$admin_active     = 'returns';
$admin_breadcrumb = [['Dashboard', url('admin/dashboard.php')], ['Returns & Refunds', null]];
$admin_subtitle   = 'Approve returns, then mark them refunded once the money has gone back. Online payments can be refunded from the order page.';
$admin_help = [
    ['check', '<b>Approve</b> a return → send the money → <b>Mark refunded</b>. The saree goes back into stock automatically.'],
    ['payments', 'Paid online? Use <b>Refund via Razorpay</b> on the order page — the request closes itself.'],
    ['enquiries', 'Add a note before deciding — it is included in the email to the customer.'],
];
require_once ROOT_PATH . '/includes/admin-header.php';
?>
<div class="panel">
    <div class="enq-tabs">
        <?php foreach (['open' => ['Open', $openCount], 'refunded' => ['Refunded', (int)($counts['refunded'] ?? 0)],
                        'rejected' => ['Declined', (int)($counts['rejected'] ?? 0) + (int)($counts['cancelled'] ?? 0)], 'all' => ['All', array_sum($counts)]] as $k => [$label, $n]): ?>
            <a class="enq-tab <?= $filter === $k ? 'active' : '' ?>" href="<?= url('admin/returns/index.php?filter=' . $k) ?>"><?= $label ?> <span><?= $n ?></span></a>
        <?php endforeach; ?>
    </div>
</div>

<?php if (!$rows): ?>
    <div class="panel"><p class="empty-cell" style="padding:28px;text-align:center;">No requests here.</p></div>
<?php else: foreach ($rows as $r): [$lbl, $cls] = return_status_label($r['status']); $cod = $r['gateway'] === 'cod'; ?>
    <div class="panel enq-card <?= $r['status'] === 'requested' ? 'is-new' : '' ?>">
        <div class="enq-head">
            <div>
                <b><a href="<?= url('admin/orders/order-details.php?id=' . (int)$r['order_id']) ?>"><?= e($r['order_number']) ?></a></b> · <?= e($r['reason']) ?>
                <span class="enq-meta">
                    <?= e($r['full_name']) ?> · <?= e($r['phone'] ?: '') ?><?= $r['email'] ? ' · ' . e($r['email']) : '' ?>
                    · <?= $cod ? 'Cash on Delivery' : 'Paid online' ?> · Refund <?= money($r['refund_amount']) ?>
                    · <?= e(date('d M Y', strtotime($r['requested_at']))) ?>
                </span>
            </div>
            <span class="badge <?= $cls ?>"><?= e($lbl) ?></span>
        </div>
        <?php if ($r['description']): ?><p class="enq-body"><?= nl2br(e($r['description'])) ?></p><?php endif; ?>
        <?php if (in_array($r['status'], ['requested', 'approved', 'processing'], true)): ?>
            <form method="post" class="enq-actions">
                <?= csrf_field() ?>
                <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
                <input name="admin_note" value="<?= e($r['admin_note'] ?? '') ?>" placeholder="Note to customer (optional)" style="flex:1 1 240px;padding:8px 12px;border:1px solid #E9DCC6;border-radius:10px;">
                <?php if ($r['status'] === 'requested'): ?><button class="btn btn-sm btn-primary" name="do" value="approve">Approve</button><?php endif; ?>
                <button class="btn btn-sm btn-outline" name="do" value="refunded" data-confirm="Mark as refunded? Do this after the money has been sent back<?= $cod ? ' (bank transfer / UPI)' : ' — for online payments use the Refund button on the order page first' ?>.">Mark refunded</button>
                <button class="btn btn-sm btn-outline" style="color:#C0384B" name="do" value="reject">Decline</button>
                <?php if (!$cod): ?><a class="btn btn-sm btn-outline" href="<?= url('admin/orders/order-details.php?id=' . (int)$r['order_id']) ?>">Refund via Razorpay →</a><?php endif; ?>
            </form>
        <?php elseif ($r['admin_note']): ?>
            <p class="enq-body"><small><b>Note:</b> <?= e($r['admin_note']) ?></small></p>
        <?php endif; ?>
    </div>
<?php endforeach; endif; ?>
<?php require_once ROOT_PATH . '/includes/admin-footer.php'; ?>
