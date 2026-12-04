<?php
/** AngResham — Admin: Contact Us enquiries inbox */
require_once __DIR__ . '/../../config/config.php';
require_once ROOT_PATH . '/includes/auth.php';
require_admin();

// Status changes (mark read / resolved / new)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (verify_csrf($_POST['csrf'] ?? '')) {
        $id     = (int)($_POST['id'] ?? 0);
        $status = $_POST['status'] ?? '';
        $ids    = array_values(array_unique(array_filter(array_map('intval', (array)($_POST['ids'] ?? [])))));
        if ($ids && in_array($status, ['read', 'resolved'], true)) {
            db()->exec("UPDATE contact_messages SET status = '{$status}' WHERE id IN (" . implode(',', $ids) . ")");
            log_activity('bulk', 'store', null, count($ids) . " enquiries marked {$status}", 'admin');
            $_SESSION['admin_flash'] = ['ok', count($ids) . ' enquir' . (count($ids) === 1 ? 'y' : 'ies') . " marked {$status}."];
        } elseif ($id > 0 && in_array($status, ['new', 'read', 'resolved'], true)) {
            db()->prepare("UPDATE contact_messages SET status = ? WHERE id = ?")->execute([$status, $id]);
        }
    }
    redirect('admin/enquiries/index.php' . (isset($_GET['filter']) ? '?filter=' . urlencode($_GET['filter']) : ''));
}

$filter = $_GET['filter'] ?? 'open';
$where  = match ($filter) {
    'new'      => "WHERE status = 'new'",
    'resolved' => "WHERE status = 'resolved'",
    'all'      => '',
    default    => "WHERE status IN ('new','read')",
};
$rows = db()->query("SELECT * FROM contact_messages $where ORDER BY (status = 'new') DESC, id DESC LIMIT 300")->fetchAll();
$counts = db()->query("SELECT status, COUNT(*) c FROM contact_messages GROUP BY status")->fetchAll(PDO::FETCH_KEY_PAIR);

$admin_title      = 'Enquiries';
$admin_active     = 'enquiries';
$admin_breadcrumb = [['Dashboard', url('admin/dashboard.php')], ['Enquiries', null]];
$admin_subtitle   = 'Messages sent from the Contact Us page.';
$admin_help = [
    ['whatsapp', '<b>Reply on WhatsApp</b> in one click; mark an enquiry resolved when you\'re done.'],
    ['check', 'Tick several enquiries to mark them read or resolved together.'],
];
require_once ROOT_PATH . '/includes/admin-header.php';

$tabs = [
    'open'     => ['Open', ($counts['new'] ?? 0) + ($counts['read'] ?? 0)],
    'new'      => ['New', $counts['new'] ?? 0],
    'resolved' => ['Resolved', $counts['resolved'] ?? 0],
    'all'      => ['All', array_sum($counts)],
];
$pill = ['new' => 'warn', 'read' => 'info', 'resolved' => 'ok'];
?>
<div class="panel">
    <div class="enq-tabs">
        <?php foreach ($tabs as $key => [$label, $n]): ?>
            <a class="enq-tab <?= $filter === $key ? 'active' : '' ?>" href="<?= url('admin/enquiries/index.php?filter=' . $key) ?>"><?= e($label) ?> <span><?= (int)$n ?></span></a>
        <?php endforeach; ?>
    </div>
</div>

<?php if (!$rows): ?>
    <div class="panel"><p class="empty-cell" style="padding:28px;text-align:center;">No enquiries here yet.</p></div>
<?php else: ?>
<form id="enqBulk" method="post"><?= csrf_field() ?></form>
<div data-bulk>
    <label class="bulk-all-row"><input type="checkbox" class="bulk-check bulk-all"> Select all <?= count($rows) ?> shown</label>
<?php foreach ($rows as $m): ?>
    <div class="panel enq-card <?= $m['status'] === 'new' ? 'is-new' : '' ?>">
        <div class="enq-head">
            <input type="checkbox" class="bulk-check" name="ids[]" value="<?= (int)$m['id'] ?>" form="enqBulk" aria-label="Select enquiry">
            <div style="flex:1">
                <b><?= e($m['full_name']) ?></b>
                <span class="enq-meta">
                    <a href="tel:<?= e($m['phone']) ?>"><?= e($m['phone']) ?></a>
                    <?php if ($m['email']): ?> · <a href="mailto:<?= e($m['email']) ?>"><?= e($m['email']) ?></a><?php endif; ?>
                    · <?= e(date('d M Y, h:i A', strtotime($m['created_at']))) ?>
                </span>
            </div>
            <span class="badge <?= $pill[$m['status']] ?? 'muted' ?>"><?= e(ucfirst($m['status'])) ?></span>
        </div>
        <p class="enq-body"><?= nl2br(e($m['message'])) ?></p>
        <div class="enq-actions">
            <a class="btn btn-outline btn-sm" target="_blank" rel="noopener" href="https://wa.me/91<?= e(substr(preg_replace('/\D/', '', $m['phone']), -10)) ?>?text=<?= rawurlencode('Hello ' . $m['full_name'] . ', this is AngResham replying to your message.') ?>">Reply on WhatsApp</a>
            <?php foreach (['read' => 'Mark read', 'resolved' => 'Mark resolved', 'new' => 'Mark new'] as $st => $lbl): if ($st === $m['status']) continue; ?>
                <form method="post" style="display:inline">
                    <?= csrf_field() ?>
                    <input type="hidden" name="id" value="<?= (int)$m['id'] ?>">
                    <input type="hidden" name="status" value="<?= $st ?>">
                    <button class="btn btn-sm <?= $st === 'resolved' ? 'btn-primary' : 'btn-outline' ?>"><?= e($lbl) ?></button>
                </form>
            <?php endforeach; ?>
        </div>
    </div>
<?php endforeach; ?>
    <div class="bulk-bar" hidden>
        <span class="bb-count"><b data-bulk-count>0</b> selected</span>
        <button class="btn btn-sm" form="enqBulk" name="status" value="read">Mark read</button>
        <button class="btn btn-sm btn-gold" form="enqBulk" name="status" value="resolved">Mark resolved</button>
        <button class="btn btn-sm bb-clear" type="button" data-bulk-clear>Clear</button>
    </div>
</div>
<?php endif; ?>

<?php require_once ROOT_PATH . '/includes/admin-footer.php'; ?>
