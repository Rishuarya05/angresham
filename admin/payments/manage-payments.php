<?php
/** AngResham — Admin: Manage Payments */
require_once __DIR__ . '/../../config/config.php';
require_once ROOT_PATH . '/includes/auth.php';
require_admin();

$admin_title = 'Payments';
$admin_subtitle = 'Online payments and Cash on Delivery. COD shows as paid once the order is delivered.';
$admin_active = 'payments';
$admin_breadcrumb = [['Dashboard', url('admin/dashboard.php')], ['Payments', null]];
$admin_help = [
    ['payments', 'Cash on Delivery shows as paid automatically once the order is delivered.'],
    ['returns', 'Refunds are handled from the order page or Returns &amp; refunds.'],
];
require_once ROOT_PATH . '/includes/admin-header.php';

$filter = $_GET['filter'] ?? '';
$where = []; $params = [];
switch ($filter) {
    case 'paid':     $where[] = "p.status = 'captured'"; break;
    case 'failed':   $where[] = "p.status = 'failed'"; break;
    case 'pending':  $where[] = "p.status IN ('created','pending','authorized')"; break;
    case 'refunded': $where[] = "p.status = 'refunded'"; break;
    case 'cod':      $where[] = "p.payment_gateway = 'cod'"; break;
}
$sql = "SELECT p.*, o.order_number, u.full_name
        FROM payments p JOIN orders o ON o.id=p.order_id JOIN users u ON u.id=o.user_id";
if ($where) { $sql .= ' WHERE ' . implode(' AND ', $where); }
$sql .= ' ORDER BY p.id DESC';
$stmt = db()->prepare($sql); $stmt->execute($params);
$payments = $stmt->fetchAll();

$c1 = fn($sql) => (int)db()->query($sql)->fetchColumn();
$cards = [
    ['All payments', $c1("SELECT COUNT(*) FROM payments"),                                             't-blue',   ''],
    ['Paid',         $c1("SELECT COUNT(*) FROM payments WHERE status='captured'"),                      't-green',  'paid'],
    ['Pending',      $c1("SELECT COUNT(*) FROM payments WHERE status IN ('created','pending','authorized')"), 't-amber', 'pending'],
    ['Failed',       $c1("SELECT COUNT(*) FROM payments WHERE status='failed'"),                        't-red',    'failed'],
    ['Refunded',     $c1("SELECT COUNT(*) FROM payments WHERE status='refunded'"),                      't-purple', 'refunded'],
    ['COD',          $c1("SELECT COUNT(*) FROM payments WHERE payment_gateway='cod'"),                  't-blue',   'cod'],
];

$filters = ['' => 'All', 'paid'=>'Paid','failed'=>'Failed','pending'=>'Pending','refunded'=>'Refunded','cod'=>'COD'];
// Razorpay reference columns only matter once online payments exist
$showRzp  = online_payment_enabled() || $c1("SELECT COUNT(*) FROM payments WHERE razorpay_order_id IS NOT NULL AND razorpay_order_id <> ''") > 0;
$cols     = $showRzp ? 9 : 7;
$badgeFor = fn($s) => ['captured'=>'ok','failed'=>'bad','refunded'=>'purple','pending'=>'warn','created'=>'warn','authorized'=>'info'][$s] ?? 'muted';
?>
<div class="stat-grid">
    <?php foreach ($cards as [$label, $val, $tint, $fk]): ?>
        <a class="stat-card <?= $tint ?>" href="<?= url('admin/payments/manage-payments.php?filter='.$fk) ?>">
            <div class="sc-ic"><?= aico('payments', 20) ?></div>
            <div class="sc-val"><?= (int)$val ?></div>
            <div class="sc-label"><?= e($label) ?></div>
        </a>
    <?php endforeach; ?>
</div>

<div class="panel">
    <div class="tabs">
        <?php foreach ($filters as $key => $label): ?>
            <a class="filter-pill <?= $filter===$key?'active':'' ?>" href="<?= url('admin/payments/manage-payments.php?filter='.$key) ?>"><?= e($label) ?></a>
        <?php endforeach; ?>
    </div>
</div>
<div class="panel flush">
    <div class="table-wrap"><table class="data">
        <thead><tr><th>Order ID</th><th>Customer</th><th>Method</th><?php if ($showRzp): ?><th>Razorpay order</th><th>Razorpay payment</th><?php endif; ?><th>Amount</th><th>Status</th><th>Date</th><th>Action</th></tr></thead>
        <tbody>
        <?php if (!$payments): ?>
            <tr><td colspan="<?= $cols ?>" class="empty-cell">No payments found.</td></tr>
        <?php else: foreach ($payments as $p): ?>
            <tr>
                <td><b><?= e($p['order_number']) ?></b></td>
                <td><?= e($p['full_name']) ?></td>
                <td><span class="badge <?= $p['payment_gateway']==='cod'?'muted':'info' ?> no-dot"><?= strtoupper($p['payment_gateway']) ?></span></td>
                <?php if ($showRzp): ?>
                <td><small><?= e($p['razorpay_order_id'] ?: '—') ?></small></td>
                <td><small><?= e($p['razorpay_payment_id'] ?: '—') ?></small></td>
                <?php endif; ?>
                <td><?= money($p['amount']) ?></td>
                <td><span class="badge <?= $badgeFor($p['status']) ?>"><?= ucfirst($p['status']) ?></span></td>
                <td><small><?= date('d M Y', strtotime($p['created_at'])) ?></small></td>
                <td><a class="btn btn-outline btn-sm" href="<?= url('admin/payments/payment-details.php?id='.(int)$p['id']) ?>">Open</a></td>
            </tr>
        <?php endforeach; endif; ?>
        </tbody>
    </table></div>
    <?php if ($payments): ?>
        <div class="pagination" style="padding:14px 18px;"><span class="pg-info">Showing <?= count($payments) ?> payment<?= count($payments)===1?'':'s' ?></span></div>
    <?php endif; ?>
</div>
<?php require_once ROOT_PATH . '/includes/admin-footer.php'; ?>
