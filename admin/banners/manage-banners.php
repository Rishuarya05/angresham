<?php
/** AngResham — Admin: Banners (homepage hero slides + the offer band). */
require_once __DIR__ . '/../../config/config.php';
require_once ROOT_PATH . '/includes/auth.php';
require_admin();

// Only positions the storefront actually renders.
$positions = [
    'home_top'    => ['Homepage hero slider', 'Full-width slides at the top of the homepage (up to 5). Wide photos, 1920×900 or larger.'],
    'home_middle' => ['Homepage offer band',  'The offer strip in the middle of the homepage. The first live one is shown, with your newest live promo code.'],
];

function save_banner_photo(array $f): array {
    if (($f['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) { return [null, null]; }
    if (in_array($f['error'], [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true) || ($f['size'] ?? 0) > 20 * 1024 * 1024) { return [null, 'That photo is over 20 MB.']; }
    if ($f['error'] !== UPLOAD_ERR_OK) { return [null, 'The photo upload failed — please try again.']; }
    $allowed = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
    $mime = function_exists('mime_content_type') ? mime_content_type($f['tmp_name']) : '';
    if (!isset($allowed[$mime])) { return [null, 'Please upload a JPG, PNG or WEBP photo.']; }
    $dir = ROOT_PATH . '/assets/uploads/banners';
    if (!is_dir($dir)) { @mkdir($dir, 0775, true); }
    $fn = 'banner_' . bin2hex(random_bytes(5)) . '.' . $allowed[$mime];
    if (!@move_uploaded_file($f['tmp_name'], "$dir/$fn")) { return [null, 'The photo could not be saved.']; }
    $fn = basename(optimize_uploaded_image("$dir/$fn", $mime, PHOTO_MAX_BANNER));   // compress: WebP, full-width size, no GPS / camera data
    return ['assets/uploads/banners/' . $fn, null];
}
function drop_banner_photo(?string $p): void {
    if ($p && strpos($p, 'assets/uploads/banners/') === 0 && is_file(ROOT_PATH . '/' . $p)) { @unlink(ROOT_PATH . '/' . $p); }
}
function banner_state(array $b): array {
    $now = time();
    if ($b['status'] !== 'active') { return ['Paused', 'muted']; }
    if ($b['ends_at'] && strtotime($b['ends_at']) <= $now) { return ['Ended', 'bad']; }
    if ($b['starts_at'] && strtotime($b['starts_at']) > $now) { return ['Scheduled', 'info']; }
    return ['Live', 'ok'];
}

$errors = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf($_POST['csrf'] ?? '')) {
        $errors[] = 'Your session expired — please try again.';
    } else {
        $action = $_POST['action'] ?? '';
        $bid    = (int)($_POST['id'] ?? 0);
        $old    = null;
        if ($bid) { $s = db()->prepare("SELECT * FROM banners WHERE id = ?"); $s->execute([$bid]); $old = $s->fetch() ?: null; }

        if ($action === 'save') {
            $title  = trim($_POST['title'] ?? '');
            $sub    = trim($_POST['subtitle'] ?? '');
            $link   = trim($_POST['redirect_url'] ?? '');
            $pos    = array_key_exists($_POST['position'] ?? '', $positions) ? $_POST['position'] : 'home_top';
            $status = ($_POST['status'] ?? 'active') === 'inactive' ? 'inactive' : 'active';
            $sort   = (int)($_POST['sort_order'] ?? 0);
            $start  = trim($_POST['starts_at'] ?? '');
            $end    = trim($_POST['ends_at'] ?? '');
            if ($title === '') { $errors[] = 'Give the banner a headline.'; }
            if ($link !== '' && preg_match('#^[a-z][a-z0-9+.-]*:#i', $link) && !preg_match('#^https?://#i', $link)) { $errors[] = 'The link must be a page on your site (like products/?category=silk-sarees) or a full https:// address.'; }
            if ($start !== '' && $end !== '' && strtotime($end) <= strtotime($start)) { $errors[] = 'The end date must be after the start date.'; }
            [$photo, $photoErr] = save_banner_photo($_FILES['image'] ?? []);
            if ($photoErr) { $errors[] = $photoErr; }

            if (!$errors) {
                $img = $old['image_url'] ?? '';
                if (str_contains((string)$img, 'placeholder.php')) { $img = ''; }        // old rows stored a placeholder
                if ($photo) { drop_banner_photo($img); $img = $photo; }
                elseif (isset($_POST['remove_image'])) { drop_banner_photo($img); $img = ''; }
                $vals = [$title, $sub ?: null, $img, $link ?: null, $pos, $status, $sort,
                         $start !== '' ? date('Y-m-d H:i:s', strtotime($start)) : null,
                         $end !== '' ? date('Y-m-d H:i:s', strtotime($end)) : null];
                if ($old) {
                    $vals[] = $bid;
                    db()->prepare("UPDATE banners SET title=?, subtitle=?, image_url=?, redirect_url=?, position=?, status=?, sort_order=?, starts_at=?, ends_at=? WHERE id=?")->execute($vals);
                } else {
                    db()->prepare("INSERT INTO banners (title, subtitle, image_url, redirect_url, position, status, sort_order, starts_at, ends_at) VALUES (?,?,?,?,?,?,?,?,?)")->execute($vals);
                }
                $_SESSION['admin_flash'] = ['ok', 'Banner saved. ' . ($status === 'active' ? 'Check it on the homepage.' : 'It is paused, so it won\'t show yet.')];
                redirect('admin/banners/manage-banners.php');
            } elseif ($photo) { drop_banner_photo($photo); }
        } elseif ($action === 'delete' && $old) {
            drop_banner_photo($old['image_url']);
            db()->prepare("DELETE FROM banners WHERE id = ?")->execute([$bid]);
            $_SESSION['admin_flash'] = ['ok', 'Banner deleted.'];
            redirect('admin/banners/manage-banners.php');
        } elseif ($action === 'toggle' && $old) {
            db()->prepare("UPDATE banners SET status = IF(status = 'active', 'inactive', 'active') WHERE id = ?")->execute([$bid]);
            redirect('admin/banners/manage-banners.php');
        }
    }
}

$editing = null;
if (($eid = (int)($_GET['edit'] ?? $_POST['id'] ?? 0)) > 0) { $st = db()->prepare("SELECT * FROM banners WHERE id=?"); $st->execute([$eid]); $editing = $st->fetch() ?: null; }
$banners = db()->query("SELECT * FROM banners ORDER BY FIELD(position,'home_top','home_middle') , sort_order, id")->fetchAll();
$fv = fn($k, $d = '') => $_SERVER['REQUEST_METHOD'] === 'POST' ? (string)($_POST[$k] ?? $d) : (string)($editing[$k] ?? $d);
$dt = fn($k) => ($x = $fv($k)) !== '' ? date('Y-m-d\TH:i', strtotime($x)) : '';
// Photo framer (admin.js): the frame takes the shape of the spot chosen under "Where".
// Hero slides fill the screen width (shown from the right edge on phones); the offer band photo fills its right side.
$cropCfg = [
    'by' => 'position',
    'home_top' => [
        'ratio' => 2.3, 'max' => PHOTO_MAX_BANNER, 'title' => 'Frame the hero slide photo',
        'guide' => ['ratio' => 1.3, 'align' => 'right', 'label' => 'Phones show this part'],
        'previews' => [
            ['kind' => 'hero', 'label' => 'On a computer', 'ratio' => 2.15, 'width' => 380, 'px' => 1, 'py' => 0.5],
            ['kind' => 'hero', 'label' => 'On a phone', 'ratio' => 1.3, 'width' => 160, 'px' => 1, 'py' => 0.5, 'phone' => true],
        ],
    ],
    'home_middle' => [
        'ratio' => 1.6, 'max' => 1200, 'title' => 'Frame the offer band photo',
        'guide' => ['ratio' => 0.5, 'align' => 'center', 'label' => 'Phones show this part'],
        'previews' => [
            ['kind' => 'offer', 'label' => 'On a computer', 'ratio' => 4.25, 'width' => 420],
            ['kind' => 'offer', 'label' => 'On a phone', 'ratio' => 1.33, 'width' => 200, 'phone' => true],
        ],
    ],
];

$admin_title      = 'Banners';
$admin_active     = 'banners';
$admin_subtitle   = 'Hero slides and the offer band on your homepage. No live hero banner? The store shows its built-in design.';
$admin_breadcrumb = [['Dashboard', url('admin/dashboard.php')], ['Banners', null]];
$admin_actions    = '<a class="btn btn-outline" target="_blank" rel="noopener" href="' . url('') . '">' . aico('external', 16) . ' View homepage</a>';
$admin_help = [
    ['image', '<b>Hero slider</b> banners appear at the top of the homepage (up to 5). After choosing a photo, <b>drag and zoom it</b> to frame it. You see how it looks on a computer and a phone.'],
    ['gift', 'The <b>offer band</b> shows your newest live promo code automatically.'],
    ['calendar', 'Use <b>Show from / Until</b> to schedule a banner for a sale.'],
];
require_once ROOT_PATH . '/includes/admin-header.php';
?>
<?php foreach ($errors as $er): ?><div class="alert bad"><?= e($er) ?></div><?php endforeach; ?>
<div class="form-2col">
    <div class="col-left">
        <?php foreach ($positions as $pk => [$plabel, $phint]): $group = array_filter($banners, fn($b) => $b['position'] === $pk); ?>
            <div class="panel">
                <div class="panel-head"><h3><?= aico($pk === 'home_top' ? 'image' : 'gift') ?> <?= e($plabel) ?></h3><span class="ph-count"><?= count($group) ?></span></div>
                <p class="muted-text"><?= e($phint) ?></p>
                <?php if (!$group): ?><p class="empty-line">None yet — the homepage uses its built-in design here.</p><?php endif; ?>
                <div class="banner-list">
                    <?php foreach ($group as $b): [$stL, $stC] = banner_state($b); $hasImg = $b['image_url'] && !str_contains($b['image_url'], 'placeholder.php'); ?>
                        <article class="banner-card<?= $editing && (int)$editing['id'] === (int)$b['id'] ? ' is-editing' : '' ?>">
                            <div class="bc-preview<?= $hasImg ? '' : ' is-art' ?>"<?= $hasImg ? ' style="background-image:url(\'' . e(image_url($b['image_url'])) . '\')"' : '' ?>>
                                <span class="bc-title"><?= e($b['title']) ?></span>
                                <?php if ($b['subtitle']): ?><span class="bc-sub"><?= e($b['subtitle']) ?></span><?php endif; ?>
                            </div>
                            <div class="bc-meta">
                                <span class="badge <?= $stC ?>"><?= e($stL) ?></span>
                                <small><?= $b['starts_at'] || $b['ends_at'] ? e(($b['starts_at'] ? date('d M', strtotime($b['starts_at'])) : 'Now') . ' → ' . ($b['ends_at'] ? date('d M Y', strtotime($b['ends_at'])) : 'no end')) : 'Always on' ?> · sort <?= (int)$b['sort_order'] ?></small>
                                <small class="bc-link"><?= aico('external', 12) ?> <?= e($b['redirect_url'] ?: 'products/ (default)') ?></small>
                                <div class="row-actions">
                                    <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="toggle"><input type="hidden" name="id" value="<?= (int)$b['id'] ?>"><button class="btn btn-ghost btn-sm"><?= $b['status'] === 'active' ? 'Pause' : 'Resume' ?></button></form>
                                    <a class="icon-action edit" title="Edit" href="<?= url('admin/banners/manage-banners.php?edit=' . (int)$b['id']) ?>"><?= aico('edit', 16) ?></a>
                                    <form method="post" data-confirm="Delete this banner?"><?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int)$b['id'] ?>"><button class="icon-action danger" title="Delete"><?= aico('trash', 16) ?></button></form>
                                </div>
                            </div>
                        </article>
                    <?php endforeach; ?>
                </div>
            </div>
        <?php endforeach; ?>
    </div>

    <div class="col-right">
        <form class="panel" method="post" enctype="multipart/form-data">
            <?= csrf_field() ?><input type="hidden" name="action" value="save"><input type="hidden" name="id" value="<?= (int)($editing['id'] ?? 0) ?>">
            <div class="panel-head"><h3><?= aico($editing ? 'edit' : 'plus') ?> <?= $editing ? 'Edit banner' : 'New banner' ?></h3>
                <?php if ($editing): ?><a class="btn btn-ghost btn-sm" href="<?= url('admin/banners/manage-banners.php') ?>">Cancel</a><?php endif; ?></div>
            <div class="form-field"><label>Where</label>
                <select name="position"><?php foreach ($positions as $k => [$l]): ?><option value="<?= $k ?>" <?= $fv('position', 'home_top') === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select></div>
            <div class="form-field" style="margin-top:12px;"><label>Headline <span class="req">*</span></label><input name="title" required maxlength="150" value="<?= e($fv('title')) ?>" placeholder="Grace in Every Drape"><small class="hint">On the offer band this is the small line above the big text.</small></div>
            <div class="form-field" style="margin-top:12px;"><label>Sub-text</label><input name="subtitle" maxlength="255" value="<?= e($fv('subtitle')) ?>" placeholder="Handpicked silks for the season"></div>
            <div class="form-field" style="margin-top:12px;"><label>Button link</label><input name="redirect_url" maxlength="500" value="<?= e($fv('redirect_url')) ?>" placeholder="products/?category=wedding-sarees"><small class="hint">A page on your site or a full https:// link. Empty = all sarees.</small></div>
            <div class="form-grid" style="margin-top:12px;">
                <div class="form-field"><label>Show from</label><input type="datetime-local" name="starts_at" value="<?= e($dt('starts_at')) ?>"></div>
                <div class="form-field"><label>Until</label><input type="datetime-local" name="ends_at" value="<?= e($dt('ends_at')) ?>"></div>
                <div class="form-field"><label>Status</label><select name="status"><option value="active">Live</option><option value="inactive" <?= $fv('status') === 'inactive' ? 'selected' : '' ?>>Paused</option></select></div>
                <div class="form-field"><label>Sort order</label><input type="number" name="sort_order" value="<?= e($fv('sort_order', '0')) ?>"></div>
            </div>
            <div class="form-field" style="margin-top:12px;"><label>Photo</label>
                <?php if ($editing && $editing['image_url'] && !str_contains($editing['image_url'], 'placeholder.php')): ?>
                    <div class="cat-photo-now wide"><img src="<?= e(image_url($editing['image_url'])) ?>" alt=""><label class="form-check"><input type="checkbox" name="remove_image"> Remove photo</label>
                        <button type="button" class="btn btn-ghost btn-sm" data-crop-current="<?= e(image_url($editing['image_url'])) ?>"><?= aico('image', 15) ?> Adjust this photo</button></div>
                <?php endif; ?>
                <input type="file" name="image" accept="image/jpeg,image/png,image/webp" class="file-input" data-compress="<?= PHOTO_MAX_BANNER ?>" data-crop="<?= e(json_encode($cropCfg)) ?>">
                <small class="hint">Optional. Pick "Where" first, then choose a photo and frame it. Without a photo the slide uses the store's maroon-and-gold artwork.</small>
            </div>
            <div class="form-actions" style="margin-top:16px;"><button class="btn btn-primary"><?= aico('check', 16) ?> <?= $editing ? 'Save banner' : 'Add banner' ?></button></div>
        </form>
    </div>
</div>
<?php require_once ROOT_PATH . '/includes/admin-footer.php'; ?>
