<?php
/** AngResham — Admin: Orders (pipeline tabs, one-click next step, bulk actions) */
require_once __DIR__ . '/../../config/config.php';
require_once ROOT_PATH . '/includes/auth.php';
require_admin();

$q      = trim($_GET['q'] ?? '');
$status = (string)($_GET['status'] ?? '');

// Pipeline tabs: what each one shows (order_status values)
$pipe = [
    ''          => ['All', null],
    'pending'   => ['Awaiting payment', ['pending']],
    'to_pack'   => ['To pack', ['confirmed']],
    'processing'=> ['Ready to ship', ['processing']],
    'shipped'   => ['On the way', ['shipped']],
    'delivered' => ['Delivered', ['delivered', 'return_requested']],
    'closed'    => ['Cancelled & returns', ['cancelled', 'returned', 'refund_requested', 'refunded']],
];
// old links like ?status=confirmed still work
$legacy = ['confirmed' => 'to_pack', 'cancelled' => 'closed', 'returned' => 'closed', 'refunded' => 'closed', 'refund_requested' => 'closed'];
if (isset($legacy[$status])) { $status = $legacy[$status]; }
if (!isset($pipe[$status])) { $status = ''; }

$where = []; $params = [];
if ($q !== '') {
    $where[] = '(o.order_number LIKE ? OR u.full_name LIKE ? OR u.phone LIKE ? OR u.email LIKE ?)';
    $like = "%$q%"; array_push($params, $like, $like, $like, $like);
}
if ($pipe[$status][1]) { $where[] = "o.order_status IN ('" . implode("','", $pipe[$status][1]) . "')"; }

$sql = "SELECT o.*, u.full_name, u.phone,
               (SELECT payment_gateway FROM payments WHERE order_id=o.id ORDER BY id DESC LIMIT 1) AS gateway,
               (SELECT status FROM shipments WHERE order_id=o.id ORDER BY id DESC LIMIT 1) AS shipment_status,
               (SELECT COUNT(*) FROM order_items WHERE order_id=o.id) AS item_count
        FROM orders o JOIN users u ON u.id=o.user_id";
if ($where) { $sql .= ' WHERE ' . implode(' AND ', $where); }
$sql .= ' ORDER BY o.id DESC';
$stmt = db()->prepare($sql); $stmt->execute($params);
$orders = $stmt->fetchAll();

$byStatus = db()->query("SELECT order_status, COUNT(*) FROM orders GROUP BY order_status")->fetchAll(PDO::FETCH_KEY_PAIR);
$countFor = function ($key) use ($pipe, $byStatus) {
    if ($pipe[$key][1] === null) { return array_sum($byStatus); }
    return array_sum(array_map(fn($s) => (int)($byStatus[$s] ?? 0), $pipe[$key][1]));
};
$shipBadge = fn($s) => ['delivered'=>'ok','in_transit'=>'info','out_for_delivery'=>'info','picked_up'=>'info','pickup_scheduled'=>'warn','pending'=>'warn','rto'=>'bad','cancelled'=>'bad','returned'=>'bad'][$s] ?? 'muted';

/** The one obvious next action for an order: [label, bulk action, hint] or null. */
function order_next_step(array $o): ?array {
    $paid = $o['gateway'] === 'cod' || $o['payment_status'] === 'paid';
    switch ($o['order_status']) {
        case 'confirmed':  return ['Mark packed', 'processing', 'Pack it, then print the slip'];
        case 'processing': return $o['shipment_status'] ? ['Mark shipped', 'shipped', 'Handed to the courier'] : ['Create shipment', 'ship', 'Book the courier / add tracking'];
        case 'shipped':    return ['Mark delivered', 'delivered', 'COD becomes paid automatically'];
        default:           return null;
    }
}

$admin_title      = 'Orders';
$admin_active     = 'orders';
$admin_subtitle   = 'Work left to right: pack → ship → deliver. Tick orders to do many at once.';
$admin_breadcrumb = [['Dashboard', url('admin/dashboard.php')], ['Orders', null]];
$admin_actions    = '<a class="btn btn-gold" target="_blank" rel="noopener" href="' . url('admin/orders/print.php?type=slip&scope=to_ship') . '">' . aico('invoice', 16) . ' Print slips to pack</a>'
                  . '<a class="btn btn-outline" href="' . url('admin/orders/export.php?' . http_build_query(['q' => $q, 'status' => $status])) . '">' . aico('download', 16) . ' Export CSV</a>';
$admin_help = [
    ['check', 'Use the <b>Next step</b> button on a row to move one order along — packed → shipped → delivered.'],
    ['orders', 'Tick several orders to <b>create shipments, mark packed / shipped / delivered, print packing slips or invoices</b> in one go.'],
    ['invoice', '<b>Print slips to pack</b> prints a packing slip for every confirmed order — one page each, COD amount to collect shown.'],
    ['shipments', 'Got a tracking list from your courier? Upload it on <a href="' . url('admin/shipments/manage-shipments.php#import') . '">Shipments</a> to ship many orders at once.'],
    ['automation', 'Unpaid online orders are released automatically, and delivered COD orders are marked paid.'],
];
require_once ROOT_PATH . '/includes/admin-header.php';
?>
<nav class="pipe-tabs" aria-label="Order stages">
    <?php $i = 0; foreach ($pipe as $key => [$label]): $n = $countFor($key); ?>
        <?php if ($i === 2 || $i === 3 || $i === 4 || $i === 5): ?><span class="pt-arrow" aria-hidden="true">→</span><?php endif; ?>
        <a class="<?= $status === $key ? 'active' : '' ?><?= in_array($key, ['to_pack', 'processing'], true) && $n > 0 ? ' hot' : '' ?>" href="<?= url('admin/orders/manage-orders.php?' . http_build_query(array_filter(['q' => $q, 'status' => $key]))) ?>"><?= e($label) ?> <span><?= $n ?></span></a>
    <?php $i++; endforeach; ?>
</nav>

<div class="panel toolbar-panel">
    <form class="toolbar" method="get">
        <label class="admin-search"><?= aico('search', 17) ?>
            <input type="search" name="q" value="<?= e($q) ?>" placeholder="Search order number, customer name, phone or email…">
        </label>
        <?php if ($status !== ''): ?><input type="hidden" name="status" value="<?= e($status) ?>"><?php endif; ?>
        <button class="btn btn-primary btn-sm" type="submit">Search</button>
        <?php if ($q !== '' || $status !== ''): ?><a class="btn btn-ghost btn-sm" href="<?= url('admin/orders/manage-orders.php') ?>">Clear</a><?php endif; ?>
    </form>
</div>

<form id="bulkForm" method="post" action="<?= url('admin/orders/bulk.php') ?>"><?= csrf_field() ?><input type="hidden" name="back" value="<?= e(!empty($_SERVER['QUERY_STRING']) ? '?' . $_SERVER['QUERY_STRING'] : '') ?>"></form>
<div class="panel flush" data-bulk>
    <?php if ($orders): ?><div class="bulk-hint"><?= aico('check', 15) ?> Tick orders to pack, ship, print slips or export them together · shift-click ticks a range</div><?php endif; ?>
    <div class="table-wrap">
        <table class="data">
            <thead><tr><th class="sel"><input type="checkbox" class="bulk-check bulk-all" aria-label="Select all orders"></th><th>Order</th><th>Customer</th><th>Amount</th><th>Payment</th><th>Status</th><th>Shipment</th><th>Next step</th></tr></thead>
            <tbody>
            <?php if (!$orders): ?>
                <tr><td colspan="8" class="empty-cell"><?= aico('orders', 26) ?><br><?= $q !== '' || $status !== '' ? 'No orders match.' : 'No orders yet — they\'ll appear here the moment someone checks out.' ?></td></tr>
            <?php else: foreach ($orders as $o):
                [$osLabel, $osClass] = order_status_label($o['order_status']);
                $payClass = $o['payment_status'] === 'paid' ? 'ok' : ($o['payment_status'] === 'failed' ? 'bad' : 'warn');
                $shipTxt  = $o['shipment_status'] ? ucwords(str_replace('_', ' ', $o['shipment_status'])) : '—';
                $next = order_next_step($o); ?>
                <tr>
                    <td class="sel"><input type="checkbox" class="bulk-check" name="ids[]" value="<?= (int)$o['id'] ?>" form="bulkForm" aria-label="Select <?= e($o['order_number']) ?>"></td>
                    <td><a class="link-strong" href="<?= url('admin/orders/order-details.php?id=' . (int)$o['id']) ?>"><?= e($o['order_number']) ?></a><br><small><?= date('d M, h:i A', strtotime($o['placed_at'])) ?> · <?= (int)$o['item_count'] ?> item<?= (int)$o['item_count'] === 1 ? '' : 's' ?></small></td>
                    <td><?= e($o['full_name']) ?><br><small><?= e($o['phone']) ?></small></td>
                    <td><b><?= money($o['total_amount']) ?></b></td>
                    <td><span class="badge <?= $payClass ?>"><?= $o['gateway'] === 'cod' ? 'COD · ' : '' ?><?= e(ucfirst($o['payment_status'])) ?></span></td>
                    <td><span class="badge <?= $osClass ?>"><?= e($osLabel) ?></span></td>
                    <td><span class="badge <?= $shipBadge($o['shipment_status']) ?>"><?= e($shipTxt) ?></span></td>
                    <td>
                        <div class="row-next">
                            <?php if ($next): ?>
                                <form method="post" action="<?= url('admin/orders/bulk.php') ?>"<?= $next[1] === 'delivered' ? ' data-confirm="Mark ' . e($o['order_number']) . ' delivered? The customer is emailed' . ($o['gateway'] === 'cod' ? ' and the COD payment is marked collected' : '') . '."' : '' ?>>
                                    <?= csrf_field() ?><input type="hidden" name="ids[]" value="<?= (int)$o['id'] ?>"><input type="hidden" name="action" value="<?= e($next[1]) ?>">
                                    <input type="hidden" name="back" value="<?= e(!empty($_SERVER['QUERY_STRING']) ? '?' . $_SERVER['QUERY_STRING'] : '') ?>">
                                    <button class="next-btn" title="<?= e($next[2]) ?>"><?= aico('arrow', 14) ?> <?= e($next[0]) ?></button>
                                </form>
                            <?php elseif ($o['order_status'] === 'pending'): ?>
                                <small class="muted-text">Waiting for payment</small>
                            <?php elseif ($o['order_status'] === 'delivered'): ?>
                                <span class="next-btn done"><?= aico('check', 14) ?> Done</span>
                            <?php endif; ?>
                            <a class="icon-action view" href="<?= url('admin/orders/order-details.php?id=' . (int)$o['id']) ?>" title="Open order"><?= aico('eye', 16) ?></a>
                        </div>
                    </td>
                </tr>
            <?php endforeach; endif; ?>
            </tbody>
        </table>
    </div>
    <?php if ($orders): ?>
    <div class="bulk-bar" hidden>
        <span class="bb-count"><b data-bulk-count>0</b> selected</span>
        <button class="btn btn-sm" form="bulkForm" name="action" value="ship"><?= aico('shipments', 15) ?> Create shipments</button>
        <button class="btn btn-sm" form="bulkForm" name="action" value="processing">Mark packed</button>
        <button class="btn btn-sm" form="bulkForm" name="action" value="shipped">Mark shipped</button>
        <button class="btn btn-sm" form="bulkForm" name="action" value="delivered" data-confirm="Mark the selected orders delivered? Customers are emailed and COD payments are marked collected.">Mark delivered</button>
        <button class="btn btn-sm danger" form="bulkForm" name="action" value="cancelled" data-confirm="Cancel the selected orders? Stock goes back and customers are emailed.">Cancel</button>
        <span class="bb-sep"></span>
        <button class="btn btn-sm btn-gold" form="bulkForm" formaction="<?= url('admin/orders/print.php?type=slip') ?>" formtarget="_blank"><?= aico('invoice', 15) ?> Packing slips</button>
        <button class="btn btn-sm" form="bulkForm" formaction="<?= url('admin/orders/print.php?type=invoice') ?>" formtarget="_blank">Invoices</button>
        <button class="btn btn-sm" form="bulkForm" formaction="<?= url('admin/orders/export.php') ?>"><?= aico('download', 15) ?> CSV</button>
        <button class="btn btn-sm bb-clear" type="button" data-bulk-clear>Clear</button>
    </div>
    <div class="table-foot">Showing <?= count($orders) ?> order<?= count($orders) === 1 ? '' : 's' ?></div>
    <?php endif; ?>
</div>
<?php require_once ROOT_PATH . '/includes/admin-footer.php'; ?>
