<?php
/** AngResham — Admin: Customers */
require_once __DIR__ . '/../../config/config.php';
require_once ROOT_PATH . '/includes/auth.php';
require_admin();

$admin_title = 'Customers';
$admin_active = 'customers';
$admin_breadcrumb = [['Dashboard', url('admin/dashboard.php')], ['Customers', null]];
$admin_subtitle = 'Everyone who has registered or ordered from your store.';
$admin_help = [
    ['customers', 'Open a customer to see their orders, addresses and contact details.'],
    ['lock', 'Block a customer from their profile page — they can no longer log in.'],
];
require_once ROOT_PATH . '/includes/admin-header.php';

$q = trim($_GET['q'] ?? '');
$where = ''; $params = [];
if ($q !== '') { $where = "WHERE u.full_name LIKE ? OR u.phone LIKE ? OR u.email LIKE ?"; $like = "%$q%"; $params = [$like,$like,$like]; }
$sql = "SELECT u.*,
               (SELECT COUNT(*) FROM orders o WHERE o.user_id=u.id) AS order_count,
               (SELECT COALESCE(SUM(total_amount),0) FROM orders o WHERE o.user_id=u.id AND o.order_status NOT IN ('cancelled','refunded','refund_requested')) AS total_spent
        FROM users u $where ORDER BY u.id DESC";
$stmt = db()->prepare($sql); $stmt->execute($params);
$customers = $stmt->fetchAll();
?>
<div class="panel">
    <form class="toolbar" method="get">
        <label class="admin-search">
            <?= aico('search', 17) ?>
            <input type="search" name="q" value="<?= e($q) ?>" placeholder="Search name, phone, email…">
        </label>
        <button class="btn btn-primary btn-sm">Search</button>
        <?php if ($q !== ''): ?><a class="btn btn-outline btn-sm" href="<?= url('admin/customers/manage-customers.php') ?>">Clear</a><?php endif; ?>
    </form>
</div>
<div class="panel flush">
    <div class="table-wrap"><table class="data">
        <thead><tr><th>Customer</th><th>Phone</th><th>Email</th><th>Orders</th><th>Spent</th><th>Joined</th><th></th></tr></thead>
        <tbody>
        <?php if (!$customers): ?><tr><td colspan="7" class="empty-cell">No customers found.</td></tr>
        <?php else: foreach ($customers as $c): ?>
            <tr>
                <td><a class="link-strong" href="<?= url('admin/customers/customer-details.php?id='.(int)$c['id']) ?>"><?= e($c['full_name'] ?: '(no name)') ?></a><?= $c['status'] === 'blocked' ? ' <span class="badge bad no-dot">Blocked</span>' : '' ?><?= empty($c['password_hash']) ? ' <span class="badge muted no-dot">Guest</span>' : '' ?></td>
                <td><?= e($c['phone'] ?: '—') ?></td>
                <td><small><?= e($c['email'] ?: '—') ?></small></td>
                <td><?= (int)$c['order_count'] ?></td>
                <td><?= money($c['total_spent']) ?></td>
                <td><small><?= date('d M Y', strtotime($c['created_at'])) ?></small></td>
                <td><a class="btn btn-outline btn-sm" href="<?= url('admin/customers/customer-details.php?id='.(int)$c['id']) ?>">Open</a></td>
            </tr>
        <?php endforeach; endif; ?>
        </tbody>
    </table></div>
</div>
<?php require_once ROOT_PATH . '/includes/admin-footer.php'; ?>
