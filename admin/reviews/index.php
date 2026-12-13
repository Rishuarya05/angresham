<?php
/** AngResham — Admin: moderate customer reviews (only approved reviews appear on the store). */
require_once __DIR__ . '/../../config/config.php';
require_once ROOT_PATH . '/includes/auth.php';
require_admin();

$filter = in_array($_GET['filter'] ?? '', ['pending', 'approved', 'rejected', 'all'], true) ? $_GET['filter'] : 'pending';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && verify_csrf($_POST['csrf'] ?? '')) {
    $id = (int)($_POST['id'] ?? 0);
    $do = $_POST['do'] ?? '';
    $ids = array_values(array_unique(array_filter(array_map('intval', (array)($_POST['ids'] ?? [])))));
    if ($ids && in_array($do, ['bulk_approved', 'bulk_rejected', 'bulk_delete'], true)) {
        $in = implode(',', $ids);
        if ($do === 'bulk_delete') { drop_review_photo_files("r.id IN ($in)"); db()->exec("DELETE FROM product_reviews WHERE id IN ($in)"); }
        else { db()->exec("UPDATE product_reviews SET status = '" . ($do === 'bulk_approved' ? 'approved' : 'rejected') . "' WHERE id IN ($in)"); }
        $word = ['bulk_approved' => 'published', 'bulk_rejected' => 'rejected', 'bulk_delete' => 'deleted'][$do];
        log_activity('bulk', 'store', null, count($ids) . " reviews {$word}", 'admin');
        $_SESSION['admin_flash'] = ['ok', count($ids) . ' review' . (count($ids) === 1 ? '' : 's') . " {$word}."];
    } elseif ($id && in_array($do, ['approved', 'rejected', 'pending'], true)) {
        db()->prepare("UPDATE product_reviews SET status = ? WHERE id = ?")->execute([$do, $id]);
    } elseif ($id && $do === 'delete') {
        drop_review_photo_files('r.id = ' . $id);
        db()->prepare("DELETE FROM product_reviews WHERE id = ?")->execute([$id]);
    } elseif ($id && $do === 'photo_delete') {
        if (delete_review_photos([(int)($_POST['photo_id'] ?? 0)], $id)) {
            log_activity('review', 'store', null, 'A photo removed from a customer review', 'admin');
            $_SESSION['admin_flash'] = ['ok', 'Photo removed from the review.'];
        }
    }
    redirect('admin/reviews/index.php?filter=' . $filter);
}

$where  = $filter === 'all' ? '' : "WHERE r.status = " . db()->quote($filter);
$rows   = db()->query(
    "SELECT r.*, p.name AS product_name, u.full_name, u.email
       FROM product_reviews r JOIN products p ON p.id = r.product_id JOIN users u ON u.id = r.user_id
       $where ORDER BY r.created_at DESC LIMIT 300"
)->fetchAll();
$photos = review_photos_for(array_column($rows, 'id'));   // [review id => photos]
$counts = db()->query("SELECT status, COUNT(*) FROM product_reviews GROUP BY status")->fetchAll(PDO::FETCH_KEY_PAIR);

$admin_title      = 'Reviews';
$admin_active     = 'reviews';
$admin_breadcrumb = [['Dashboard', url('admin/dashboard.php')], ['Reviews', null]];
$admin_subtitle   = 'Any signed-in customer can review a saree; those with a delivered order are marked "Verified buyer". Approve a review to publish it on the product page.';
$admin_help = [
    ['check', '<b>Publish</b> or <b>Reject</b> each review; tick several to do many at once.'],
    ['image', 'Customers can add up to ' . REVIEW_PHOTO_MAX . ' photos to a review. Remove an unsuitable photo with its ✕ — the words stay.'],
    ['automation', 'Want verified buyers\' 4–5★ reviews to go live instantly? Switch it on in <a href="' . url('admin/settings/automation.php') . '">Automation</a>.'],
];
require_once ROOT_PATH . '/includes/admin-header.php';
$badge = ['pending' => 'warn', 'approved' => 'ok', 'rejected' => 'bad'];
?>
<div class="panel">
    <div class="enq-tabs">
        <?php foreach (['pending' => 'Pending', 'approved' => 'Published', 'rejected' => 'Rejected', 'all' => 'All'] as $k => $label): ?>
            <a class="enq-tab <?= $filter === $k ? 'active' : '' ?>" href="<?= url('admin/reviews/index.php?filter=' . $k) ?>"><?= $label ?> <span><?= $k === 'all' ? array_sum($counts) : (int)($counts[$k] ?? 0) ?></span></a>
        <?php endforeach; ?>
    </div>
</div>

<?php if (!$rows): ?>
    <div class="panel"><p class="empty-cell" style="padding:28px;text-align:center;">Nothing here right now.</p></div>
<?php else: ?>
<form id="revBulk" method="post"><?= csrf_field() ?></form>
<div data-bulk>
    <label class="bulk-all-row"><input type="checkbox" class="bulk-check bulk-all"> Select all <?= count($rows) ?> shown</label>
<?php foreach ($rows as $r): ?>
    <div class="panel enq-card <?= $r['status'] === 'pending' ? 'is-new' : '' ?>">
        <div class="enq-head">
            <input type="checkbox" class="bulk-check" name="ids[]" value="<?= (int)$r['id'] ?>" form="revBulk" aria-label="Select review">
            <div style="flex:1">
                <b><?= str_repeat('★', (int)$r['rating']) ?><span style="opacity:.25"><?= str_repeat('★', 5 - (int)$r['rating']) ?></span></b>
                <?php if ($r['title']): ?> · <b><?= e($r['title']) ?></b><?php endif; ?>
                <span class="enq-meta">
                    <a href="<?= url('products/product-details.php?id=' . (int)$r['product_id']) ?>#reviews" target="_blank" rel="noopener"><?= e($r['product_name']) ?></a>
                    · <?= e($r['full_name']) ?> (<?= e($r['email'] ?: 'no email') ?>) · <?= !empty($r['order_id']) ? '<b>✓ Verified buyer</b>' : 'Has not bought it' ?> · <?= e(date('d M Y', strtotime($r['created_at']))) ?>
                </span>
            </div>
            <span class="badge <?= $badge[$r['status']] ?? 'muted' ?>"><?= e($r['status'] === 'approved' ? 'Published' : ucfirst($r['status'])) ?></span>
        </div>
        <p class="enq-body"><?= nl2br(e($r['body'])) ?></p>
        <?php if (!empty($photos[(int)$r['id']])): ?>
            <div class="rev-photos">
                <?php foreach ($photos[(int)$r['id']] as $ph): ?>
                    <span class="rev-photo">
                        <a href="<?= e(url($ph['path'])) ?>" target="_blank" rel="noopener" title="Open full size"><img src="<?= e(url($ph['path'])) ?>" alt="Customer photo" loading="lazy"></a>
                        <form method="post" data-confirm="Remove this photo from the review? The words stay."><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$r['id'] ?>"><input type="hidden" name="do" value="photo_delete"><input type="hidden" name="photo_id" value="<?= (int)$ph['id'] ?>"><button class="rev-photo-x" title="Remove this photo" aria-label="Remove this photo"><?= aico('x', 12) ?></button></form>
                    </span>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
        <div class="enq-actions">
            <?php foreach (['approved' => 'Publish', 'rejected' => 'Reject', 'pending' => 'Back to pending'] as $st => $lbl): if ($st === $r['status']) continue; ?>
                <form method="post" style="display:inline"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$r['id'] ?>"><input type="hidden" name="do" value="<?= $st ?>"><button class="btn btn-sm <?= $st === 'approved' ? 'btn-primary' : 'btn-outline' ?>"><?= $lbl ?></button></form>
            <?php endforeach; ?>
            <form method="post" style="display:inline" data-confirm="Delete this review permanently?"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$r['id'] ?>"><input type="hidden" name="do" value="delete"><button class="btn btn-outline btn-sm" style="color:#C0384B">Delete</button></form>
        </div>
    </div>
<?php endforeach; ?>
    <div class="bulk-bar" hidden>
        <span class="bb-count"><b data-bulk-count>0</b> selected</span>
        <button class="btn btn-sm btn-gold" form="revBulk" name="do" value="bulk_approved">Publish</button>
        <button class="btn btn-sm" form="revBulk" name="do" value="bulk_rejected">Reject</button>
        <button class="btn btn-sm danger" form="revBulk" name="do" value="bulk_delete" data-confirm="Delete the selected reviews permanently?">Delete</button>
        <button class="btn btn-sm bb-clear" type="button" data-bulk-clear>Clear</button>
    </div>
</div>
<?php endif; ?>
<?php require_once ROOT_PATH . '/includes/admin-footer.php'; ?>
