<?php
/** AngResham — Admin: Automation switches, scheduler status and the activity log. */
require_once __DIR__ . '/../../config/config.php';
require_once ROOT_PATH . '/includes/auth.php';
require_once ROOT_PATH . '/includes/shiprocket.php';
require_admin();

if (get_setting('automation_key', '') === '') { set_setting('automation_key', bin2hex(random_bytes(16)), 'text', 'automation'); }

$numbers = [
    'auto_cancel_unpaid_hours' => [24, 0, 720],
    'auto_deliver_days'        => [0, 0, 60],
    'auto_review_request_days' => [3, 0, 30],
    'auto_cart_reminder_hours' => [24, 0, 168],
    'low_stock_threshold'      => [3, 0, 100],
];
$toggles = ['auto_backup', 'auto_payment_reminder', 'auto_book_shipment', 'auto_tracking_sync', 'auto_low_stock_email', 'auto_daily_digest', 'auto_approve_reviews'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf($_POST['csrf'] ?? '')) {
        $_SESSION['admin_flash'] = ['bad', 'Your session expired — please try again.'];
    } elseif (($_POST['action'] ?? '') === 'run') {
        $res = run_automations(true);
        $done = [];
        foreach ($res as $job => $r) { if (is_int($r) && $r > 0) { $done[] = $job . ': ' . $r; } elseif ($r === 'sent') { $done[] = $job . ': sent'; } }
        $_SESSION['admin_flash'] = ['ok', 'Automation ran just now. ' . ($done ? implode(' · ', $done) . '.' : 'Nothing was due.')];
    } elseif (($_POST['action'] ?? '') === 'new_key') {
        set_setting('automation_key', bin2hex(random_bytes(16)), 'text', 'automation');
        $_SESSION['admin_flash'] = ['ok', 'New scheduler key created — update any outside service that calls cron/run.php.'];
    } else {
        foreach ($numbers as $k => [$def, $min, $max]) {
            set_setting($k, (string)max($min, min($max, (int)($_POST[$k] ?? $def))), 'number', 'automation');
        }
        foreach ($toggles as $k) { set_setting($k, isset($_POST[$k]) ? 'true' : 'false', 'boolean', 'automation'); }
        log_activity('automation_settings', 'store', null, 'Automation settings changed', 'admin');
        $_SESSION['admin_flash'] = ['ok', 'Automation settings saved.'];
    }
    redirect('admin/settings/automation.php');
}

$n  = fn($k, $d) => (int)get_setting($k, (string)$d);
$on = fn($k, $d = true) => auto_on($k, $d);
$lastRun = (int)get_setting('automation_last_run', '0');
$lastRes = json_decode((string)get_setting('automation_last_result', ''), true) ?: [];
$notify  = store_notify_email();
$srOn    = sr_active();
$mailOn  = mail_ready();
$payOn   = online_payment_enabled();
// What a switch still needs before it can do anything (shown beside it, in the same style as the Shiprocket notes)
$needMail = $mailOn ? '' : ' <em class="sr-warn">Works once email is set up (config/mail-config.php).</em>';
$needPay  = $payOn ? '' : ' <em class="sr-warn">Only for online payments, which are off — nothing to do with COD.</em>';

$log = [];
try {
    $log = db()->query(
        "SELECT l.*, o.order_number, p.name AS product_name, u.full_name AS user_name
           FROM activity_log l
           LEFT JOIN orders o   ON l.ref_type = 'order'   AND o.id = l.ref_id
           LEFT JOIN products p ON l.ref_type = 'product' AND p.id = l.ref_id
           LEFT JOIN users u    ON l.ref_type = 'user'    AND u.id = l.ref_id
          ORDER BY l.id DESC LIMIT 80"
    )->fetchAll();
} catch (Throwable $e) { $log = []; }
$auto24 = 0;
try { $auto24 = (int)db()->query("SELECT COUNT(*) FROM activity_log WHERE actor IN ('system','webhook') AND created_at > NOW() - INTERVAL 1 DAY")->fetchColumn(); } catch (Throwable $e) {}

$admin_title      = 'Settings';
$admin_active     = 'automation';
$admin_subtitle   = 'Let the store handle the routine work — payments, parcels, reminders and restock alerts.';
$admin_breadcrumb = [['Dashboard', url('admin/dashboard.php')], ['Settings', url('admin/settings/website-settings.php')], ['Automation', null]];
require_once ROOT_PATH . '/includes/admin-header.php';
require ROOT_PATH . '/admin/settings/_nav.php';

$actionLabels = [
    'order_placed' => 'New order', 'payment_confirmed' => 'Payment confirmed', 'order_status' => 'Order status',
    'shipment_booked' => 'Courier booked', 'shipment_created' => 'Shipment created', 'shipment_failed' => 'Courier booking failed',
    'low_stock' => 'Low stock alert', 'sold_out' => 'Sold out alert', 'payment_reminder' => 'Payment reminder',
    'review_request' => 'Review request', 'cart_reminder' => 'Bag reminder', 'daily_digest' => 'Morning summary',
    'refund' => 'Refund', 'late_payment_refund' => 'Late payment refund', 'review_auto_published' => 'Review auto-published',
    'automation_error' => 'Problem', 'automation_settings' => 'Settings changed', 'bulk' => 'Bulk action', 'import' => 'Import',
];
$refLink = function (array $r): string {
    if ($r['ref_type'] === 'order' && $r['order_number']) { return '<a class="link-strong" href="' . e(url('admin/orders/order-details.php?id=' . (int)$r['ref_id'])) . '">' . e($r['order_number']) . '</a>'; }
    if ($r['ref_type'] === 'product' && $r['product_name']) { return '<a class="link-strong" href="' . e(url('admin/products/edit-product.php?id=' . (int)$r['ref_id'])) . '">' . e($r['product_name']) . '</a>'; }
    if ($r['ref_type'] === 'user' && $r['user_name']) { return '<a class="link-strong" href="' . e(url('admin/customers/customer-details.php?id=' . (int)$r['ref_id'])) . '">' . e($r['user_name']) . '</a>'; }
    return '<span class="muted-text">—</span>';
};
?>
<div class="auto-status panel">
    <div class="as-pulse<?= $lastRun > time() - 3600 ? ' live' : '' ?>"><?= aico('refresh', 22) ?></div>
    <div class="as-text">
        <b><?= $lastRun ? 'Last ran ' . e(date('d M, h:i A', $lastRun)) : 'Not run yet' ?></b>
        <span><?= $auto24 ?> automatic action<?= $auto24 === 1 ? '' : 's' ?> in the last 24 hours · store emails go to <b><?= e($notify ?: 'nobody — add a support email in Settings → Website') ?></b></span>
    </div>
    <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="run"><button class="btn btn-primary"><?= aico('refresh', 16) ?> Run now</button></form>
</div>

<?php if (!$mailOn || !$srOn): ?>
    <div class="alert warn" style="margin-bottom:16px;"><?= !$mailOn ? '<b>Email isn\'t set up yet</b>, so reminders, review requests and summaries are only written to logs/mail.log. ' : '' ?><?= !$srOn ? '<b>Shiprocket isn\'t connected</b>, so courier booking and tracking sync wait for you to add shipments by hand. ' : '' ?>Switches with a note below start working on their own once that's done.</div>
<?php endif; ?>
<div class="form-2col">
    <form class="col-left" method="post">
        <?= csrf_field() ?>
        <section class="panel">
            <div class="panel-head"><h3><?= aico('payments') ?> Orders &amp; payments</h3></div>
            <div class="setting-row">
                <div class="sr-text"><b>Release unpaid online orders</b><span>If an online payment never completes, cancel the order after this many hours and tell the customer. 0 = never.<?= $needPay ?></span></div>
                <span class="num-input"><input type="number" name="auto_cancel_unpaid_hours" min="0" max="720" value="<?= $n('auto_cancel_unpaid_hours', 24) ?>"><small>hours</small></span>
            </div>
            <div class="setting-row">
                <div class="sr-text"><b>Payment reminder</b><span>One "your sarees are waiting" email an hour after an online payment fails or is abandoned.<?= $needPay ?: $needMail ?></span></div>
                <label class="switch"><input type="checkbox" name="auto_payment_reminder" <?= $on('auto_payment_reminder') ? 'checked' : '' ?>><span class="slider"></span></label>
            </div>
        </section>

        <section class="panel">
            <div class="panel-head"><h3><?= aico('shipments') ?> Shipping</h3><span class="badge <?= $srOn ? 'ok' : 'warn' ?>"><?= $srOn ? 'Shiprocket connected' : 'Manual mode' ?></span></div>
            <div class="setting-row">
                <div class="sr-text"><b>Book the courier automatically</b><span>As soon as an order is confirmed (COD placed, or online payment received) it's booked on Shiprocket and marked Packed.<?= $srOn ? '' : ' <em class="sr-warn">Works once Shiprocket is connected.</em>' ?></span></div>
                <label class="switch"><input type="checkbox" name="auto_book_shipment" <?= $on('auto_book_shipment') ? 'checked' : '' ?>><span class="slider"></span></label>
            </div>
            <div class="setting-row">
                <div class="sr-text"><b>Sync courier tracking</b><span>Every few hours, fetch the latest parcel status — orders move to Shipped / Delivered / Returned on their own.<?= $srOn ? '' : ' <em class="sr-warn">Needs Shiprocket.</em>' ?></span></div>
                <label class="switch"><input type="checkbox" name="auto_tracking_sync" <?= $on('auto_tracking_sync') ? 'checked' : '' ?>><span class="slider"></span></label>
            </div>
            <div class="setting-row">
                <div class="sr-text"><b>Assume delivered (manual mode)</b><span>Mark a manually shipped parcel Delivered this many days after dispatch if you haven't updated it — this also marks COD as collected and starts the review request. 0 = off.</span></div>
                <span class="num-input"><input type="number" name="auto_deliver_days" min="0" max="60" value="<?= $n('auto_deliver_days', 0) ?>"><small>days</small></span>
            </div>
        </section>

        <section class="panel">
            <div class="panel-head"><h3><?= aico('products') ?> Stock</h3></div>
            <div class="setting-row">
                <div class="sr-text"><b>Low-stock line</b><span>A saree at or below this many pieces counts as low stock (dashboard, filters, alerts).</span></div>
                <span class="num-input"><input type="number" name="low_stock_threshold" min="0" max="100" value="<?= $n('low_stock_threshold', 3) ?>"><small>pieces</small></span>
            </div>
            <div class="setting-row">
                <div class="sr-text"><b>Email me when stock runs low</b><span>One email the moment a sale takes a saree to the low-stock line, and another if it sells out.<?= $needMail ?></span></div>
                <label class="switch"><input type="checkbox" name="auto_low_stock_email" <?= $on('auto_low_stock_email') ? 'checked' : '' ?>><span class="slider"></span></label>
            </div>
            <div class="setting-row">
                <div class="sr-text"><b>Nightly database backup</b><span>Every night after 2 AM a full copy of the database is saved on the server (the last 7 are kept, never reachable from the web). Download them from the Launch checklist.</span></div>
                <label class="switch"><input type="checkbox" name="auto_backup" <?= $on('auto_backup') ? 'checked' : '' ?>><span class="slider"></span></label>
            </div>
        </section>

        <section class="panel">
            <div class="panel-head"><h3><?= aico('customers') ?> Customers</h3></div>
            <div class="setting-row">
                <div class="sr-text"><b>Ask for a review</b><span>Email the customer this many days after delivery, linking the sarees they haven't reviewed yet. 0 = off.<?= $needMail ?></span></div>
                <span class="num-input"><input type="number" name="auto_review_request_days" min="0" max="30" value="<?= $n('auto_review_request_days', 3) ?>"><small>days</small></span>
            </div>
            <div class="setting-row">
                <div class="sr-text"><b>Bag reminder</b><span>Signed-in customers who leave sarees in their bag get one gentle reminder after this many hours. 0 = off.<?= $needMail ?></span></div>
                <span class="num-input"><input type="number" name="auto_cart_reminder_hours" min="0" max="168" value="<?= $n('auto_cart_reminder_hours', 24) ?>"><small>hours</small></span>
            </div>
            <div class="setting-row">
                <div class="sr-text"><b>Publish 4–5★ reviews instantly</b><span>With this on, 4 and 5-star reviews from verified buyers (customers whose order was delivered) go live straight away. Lower ratings, and every review from someone who has not bought the saree, still wait for you.</span></div>
                <label class="switch"><input type="checkbox" name="auto_approve_reviews" <?= $on('auto_approve_reviews', false) ? 'checked' : '' ?>><span class="slider"></span></label>
            </div>
        </section>

        <section class="panel">
            <div class="panel-head"><h3><?= aico('subscribers') ?> Your morning summary</h3></div>
            <div class="setting-row">
                <div class="sr-text"><b>Daily summary email</b><span>Every morning after 9 AM: yesterday's sales, orders to ship, returns, reviews, enquiries and low stock — in one email.<?= $needMail ?></span></div>
                <label class="switch"><input type="checkbox" name="auto_daily_digest" <?= $on('auto_daily_digest') ? 'checked' : '' ?>><span class="slider"></span></label>
            </div>
        </section>
        <div class="form-actions"><button class="btn btn-primary"><?= aico('check', 16) ?> Save automation</button></div>
    </form>

    <div class="col-right">
        <section class="panel">
            <div class="panel-head"><h3><?= aico('check') ?> Always on</h3></div>
            <ul class="always-list">
                <li>Online payment confirmed → order confirmed, stock taken, bag emptied, promo redeemed, customer + store emailed — even if the customer closed the tab (Razorpay webhook).</li>
                <li>COD order placed → stock reserved, store emailed.</li>
                <li>Stock hits 0 → shows "Sold out"; stock added → back on sale and "Notify me" customers emailed.</li>
                <li>Parcel picked up / in transit → order Shipped and customer emailed; delivered → order Delivered, COD marked paid.</li>
                <li>Parcel returned (RTO) → order Returned, stock put back, refund queued for prepaid orders.</li>
                <li>Cancel or return → stock back only if the order really held it; prepaid → refund queued.</li>
                <li>Refund sent → return request closed, stock back when due, customer emailed.</li>
            </ul>
        </section>
        <section class="panel">
            <div class="panel-head"><h3><?= aico('clock') ?> How it runs</h3></div>
            <p class="muted-text">Right now the store runs these jobs by itself every ~10 minutes while people browse the shop or this panel. For round-the-clock reliability once you're live, add a scheduled task:</p>
            <p class="hint" style="margin-top:10px;"><b>Windows Task Scheduler</b> (every 15 minutes):</p>
            <code class="code-block">C:\xampp\php\php.exe <?= e(str_replace('/', '\\', ROOT_PATH)) ?>\cron\run.php</code>
            <p class="hint" style="margin-top:10px;"><b>Or an online cron service</b> calling:</p>
            <code class="code-block"><?= e(abs_url('cron/run.php?key=' . get_setting('automation_key', ''))) ?></code>
            <form method="post" style="margin-top:10px;" data-confirm="Create a new key? The old link stops working."><?= csrf_field() ?><input type="hidden" name="action" value="new_key"><button class="btn btn-ghost btn-sm">New key</button></form>
            <?php if ($lastRes): ?>
                <div class="kv-list" style="margin-top:14px;">
                    <?php foreach ($lastRes as $job => $r): ?><div class="kv-row"><small><?= e($job) ?></small><b><?= e(is_scalar($r) ? (string)$r : json_encode($r)) ?></b></div><?php endforeach; ?>
                </div>
            <?php endif; ?>
        </section>
    </div>
</div>

<section class="panel flush">
    <div class="panel-head padded"><h3><?= aico('clock') ?> Activity</h3><span class="ph-count">What the store and your team did — newest first</span></div>
    <div class="table-wrap"><table class="data">
        <thead><tr><th>When</th><th>Who</th><th>What</th><th>For</th><th>Details</th></tr></thead>
        <tbody>
        <?php if (!$log): ?><tr><td colspan="5" class="empty-cell"><?= aico('sparkle', 24) ?><br>Nothing yet — automatic actions will be listed here.</td></tr>
        <?php else: foreach ($log as $r): $who = ['system' => ['Automatic', 'gold'], 'webhook' => ['Courier / gateway', 'info'], 'admin' => ['Admin', 'muted'], 'customer' => ['Customer', 'ok']][$r['actor']] ?? [ucfirst($r['actor']), 'muted']; ?>
            <tr>
                <td><small><?= e(date('d M, h:i A', strtotime($r['created_at']))) ?></small></td>
                <td><span class="badge <?= $who[1] ?> no-dot"><?= e($who[0]) ?></span></td>
                <td><b><?= e($actionLabels[$r['action']] ?? ucwords(str_replace('_', ' ', $r['action']))) ?></b></td>
                <td><?= $refLink($r) ?></td>
                <td class="wrap"><?= e((string)$r['message']) ?></td>
            </tr>
        <?php endforeach; endif; ?>
        </tbody>
    </table></div>
</section>
<?php require_once ROOT_PATH . '/includes/admin-footer.php'; ?>
