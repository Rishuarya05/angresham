<?php
/** AngResham — Admin: Customer profile (orders, addresses, block / unblock). */
require_once __DIR__ . '/../../config/config.php';
require_once ROOT_PATH . '/includes/auth.php';
require_admin();

$id = (int)($_GET['id'] ?? $_POST['id'] ?? 0);
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $id > 0 && verify_csrf($_POST['csrf'] ?? '')) {
    $to = ($_POST['do'] ?? '') === 'block' ? 'blocked' : 'active';
    db()->prepare("UPDATE users SET status = ? WHERE id = ? AND status <> 'deleted'")->execute([$to, $id]);
    $_SESSION['admin_flash'] = ['ok', $to === 'blocked' ? 'Customer blocked — they can no longer log in.' : 'Customer unblocked — they can log in again.'];
    redirect('admin/customers/customer-details.php?id=' . $id);
}

$st = db()->prepare("SELECT * FROM users WHERE id = ?"); $st->execute([$id]); $u = $st->fetch();
$admin_active = 'customers';
if (!$u) {
    $admin_title = 'Customer not found';
    require_once ROOT_PATH . '/includes/admin-header.php';
    echo '<div class="panel empty-panel">' . aico('customers', 28) . '<h3>That customer doesn\'t exist</h3><a class="btn btn-primary" href="' . e(url('admin/customers/manage-customers.php')) . '">Back to customers</a></div>';
    require_once ROOT_PATH . '/includes/admin-footer.php'; exit;
}
$orders = db()->prepare("SELECT * FROM orders WHERE user_id = ? ORDER BY id DESC"); $orders->execute([$id]); $orders = $orders->fetchAll();
$addr = db()->prepare("SELECT * FROM addresses WHERE user_id = ? ORDER BY is_default DESC, id DESC"); $addr->execute([$id]); $addresses = $addr->fetchAll();
$spent = array_sum(array_map(fn($o) => in_array($o['order_status'], ['cancelled', 'refunded', 'refund_requested'], true) ? 0 : (float)$o['total_amount'], $orders));
$hasAccount = !empty($u['password_hash']);

$admin_title      = $u['full_name'] ?: 'Customer';
$admin_subtitle   = ($hasAccount ? 'Registered customer' : 'Guest checkout (no password yet)') . ' · joined ' . date('d M Y', strtotime($u['created_at']));
$admin_breadcrumb = [['Dashboard', url('admin/dashboard.php')], ['Customers', url('admin/customers/manage-customers.php')], [$u['full_name'] ?: 'Customer', null]];
require_once ROOT_PATH . '/includes/admin-header.php';
$blocked = $u['status'] === 'blocked';
?>
<div class="stat-grid compact">
    <div class="stat-card t-maroon"><div class="sc-ic"><?= aico('orders', 20) ?></div><div class="sc-val"><?= count($orders) ?></div><div class="sc-label">Orders</div></div>
    <div class="stat-card t-green"><div class="sc-ic"><?= aico('rupee', 20) ?></div><div class="sc-val"><?= money($spent) ?></div><div class="sc-label">Total spent</div></div>
    <div class="stat-card t-gold"><div class="sc-ic"><?= aico('clock', 20) ?></div><div class="sc-val sm"><?= $u['last_login_at'] ? e(date('d M Y', strtotime($u['last_login_at']))) : '—' ?></div><div class="sc-label">Last login</div></div>
</div>

<div class="form-2col">
    <div class="col-left">
        <div class="panel flush">
            <div class="panel-head padded"><h3><?= aico('orders') ?> Orders</h3><span class="ph-count"><?= count($orders) ?></span></div>
            <div class="table-wrap"><table class="data">
                <thead><tr><th>Order</th><th>Amount</th><th>Status</th><th>Date</th></tr></thead>
                <tbody>
                <?php if (!$orders): ?><tr><td colspan="4" class="empty-cell">No orders yet.</td></tr>
                <?php else: foreach ($orders as $o): [$l, $c] = order_status_label($o['order_status']); ?>
                    <tr><td><a class="link-strong" href="<?= url('admin/orders/order-details.php?id=' . (int)$o['id']) ?>"><?= e($o['order_number']) ?></a></td>
                        <td><?= money($o['total_amount']) ?></td><td><span class="badge <?= $c ?>"><?= e($l) ?></span></td>
                        <td><small><?= date('d M Y', strtotime($o['placed_at'])) ?></small></td></tr>
                <?php endforeach; endif; ?>
                </tbody>
            </table></div>
        </div>
    </div>
    <div class="col-right">
        <div class="panel">
            <div class="panel-head"><h3><?= aico('user') ?> Contact</h3><span class="badge <?= $blocked ? 'bad' : 'ok' ?>"><?= $blocked ? 'Blocked' : 'Active' ?></span></div>
            <div class="kv-list">
                <div><small>Phone</small><b><?= e($u['phone'] ?: '—') ?></b></div>
                <div><small>Email</small><b><?= $u['email'] ? '<a href="mailto:' . e($u['email']) . '">' . e($u['email']) . '</a>' : '—' ?></b></div>
                <div><small>Email confirmed</small><b><?= $u['email_verified_at'] ? 'Yes' : 'Not yet' ?></b></div>
            </div>
            <form method="post" style="margin-top:14px;" data-confirm="<?= $blocked ? 'Unblock this customer?' : 'Block this customer? They will be logged out and can\'t log in.' ?>">
                <?= csrf_field() ?><input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="do" value="<?= $blocked ? 'unblock' : 'block' ?>">
                <button class="btn <?= $blocked ? 'btn-outline' : 'btn-danger' ?> btn-sm"><?= aico($blocked ? 'check' : 'lock', 15) ?> <?= $blocked ? 'Unblock customer' : 'Block customer' ?></button>
            </form>
        </div>
        <div class="panel">
            <div class="panel-head"><h3><?= aico('shipments') ?> Addresses</h3></div>
            <?php if (!$addresses): ?><p class="muted-text">No saved addresses.</p><?php endif; ?>
            <?php foreach ($addresses as $a): ?>
                <div class="addr-block"><p><b><?= e($a['full_name']) ?></b> · <?= e($a['phone']) ?> <?= $a['is_default'] ? '<span class="badge muted no-dot">Default</span>' : '' ?><br>
                    <?= e(trim($a['address_line1'] . ' ' . ($a['address_line2'] ?? ''))) ?><br><?= e($a['city']) ?>, <?= e($a['state']) ?> — <?= e($a['pincode']) ?></p></div>
            <?php endforeach; ?>
        </div>
    </div>
</div>
<?php require_once ROOT_PATH . '/includes/admin-footer.php'; ?>
