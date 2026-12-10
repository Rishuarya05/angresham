<?php
/**
 * AngResham — Admin: "Shop the video" row on the homepage.
 * Each video: the video file (made smaller in the admin's browser before upload — assets/js/admin-video.js),
 * a cover picture taken from the video, the saree it shows (its Shop button opens that saree's page),
 * and an optional link to the same video on Instagram / Facebook / YouTube / anywhere.
 * Stored as JSON in the setting `home_videos`; files in assets/uploads/videos/. Logic: includes/home-sections.php.
 */
require_once __DIR__ . '/../../config/config.php';
require_once ROOT_PATH . '/includes/auth.php';
require_once ROOT_PATH . '/includes/home-sections.php';
require_admin();

/** Bytes from a php.ini size like "40M". */
function vid_ini_bytes(string $v): int {
    $v = trim($v);
    if ($v === '' || $v === '-1') { return PHP_INT_MAX; }
    $n = (float)$v;
    switch (strtolower(substr($v, -1))) {
        case 'g': $n *= 1024;
        case 'm': $n *= 1024;
        case 'k': $n *= 1024;
    }
    return (int)$n;
}
$maxBytes = min(VIDEO_MAX_MB * 1048576, vid_ini_bytes((string)ini_get('upload_max_filesize')), vid_ini_bytes((string)ini_get('post_max_size')) - 1048576);
$maxMbTxt = rtrim(rtrim(number_format($maxBytes / 1048576, 1), '0'), '.') . ' MB';

/** Save the uploaded video; returns [relative path|null, size, error|null]. Only MP4 / WebM / MOV files are kept. */
function save_video_file(array $f, int $maxBytes, string $maxMbTxt): array {
    if (($f['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) { return [null, 0, null]; }
    if (in_array($f['error'], [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true) || ($f['size'] ?? 0) > $maxBytes) {
        return [null, 0, 'That video is over ' . $maxMbTxt . '. Choose it again in Chrome or Edge on a computer (they make it smaller before uploading), or use a shorter video.'];
    }
    if ($f['error'] !== UPLOAD_ERR_OK) { return [null, 0, 'The video upload failed — please try again.']; }
    $head = (string)@file_get_contents($f['tmp_name'], false, null, 0, 16);
    if (substr($head, 4, 4) === 'ftyp') { $ext = 'mp4'; }                       // MP4 / MOV (same container)
    elseif (substr($head, 0, 4) === "\x1A\x45\xDF\xA3") { $ext = 'webm'; }      // WebM
    else { return [null, 0, 'Please upload an MP4, MOV or WebM video.']; }
    $dir = ROOT_PATH . '/' . VIDEO_DIR;
    if (!is_dir($dir)) { @mkdir($dir, 0775, true); }
    $fn = 'vid_' . bin2hex(random_bytes(6)) . '.' . $ext;
    if (!@move_uploaded_file($f['tmp_name'], $dir . $fn)) { return [null, 0, 'The video could not be saved.']; }
    return [VIDEO_DIR . $fn, (int)filesize($dir . $fn), null];
}

/** Save the cover picture (taken from the video in the browser); returns a relative path or ''. */
function save_video_poster(array $f): string {
    if (($f['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || ($f['size'] ?? 0) > 5 * 1048576) { return ''; }
    $allowed = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
    $mime = function_exists('mime_content_type') ? (string)mime_content_type($f['tmp_name']) : '';
    if (!isset($allowed[$mime])) { return ''; }
    $dir = ROOT_PATH . '/' . VIDEO_DIR;
    if (!is_dir($dir)) { @mkdir($dir, 0775, true); }
    $fn = 'poster_' . bin2hex(random_bytes(6)) . '.' . $allowed[$mime];
    if (!@move_uploaded_file($f['tmp_name'], $dir . $fn)) { return ''; }
    return VIDEO_DIR . basename(optimize_uploaded_image($dir . $fn, $mime, VIDEO_POSTER_MAX));
}

$videos  = home_videos_all();
$indexOf = function (string $id) use (&$videos): int {
    foreach ($videos as $i => $v) { if ($v['id'] === $id) { return $i; } }
    return -1;
};

$errors = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !$_POST && (int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
    // PHP drops the whole form when the upload is bigger than post_max_size
    $_SESSION['admin_flash'] = ['bad', 'That video is too big to upload (the limit is ' . $maxMbTxt . '). Choose it again in Chrome or Edge on a computer, or use a shorter video.'];
    redirect('admin/homepage/videos.php');
}
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf($_POST['csrf'] ?? '')) {
        $errors[] = 'Your session expired — please try again.';
    } else {
        $action = $_POST['action'] ?? '';
        $id     = preg_replace('/[^a-z0-9]/', '', strtolower((string)($_POST['id'] ?? '')));
        $i      = $id !== '' ? $indexOf($id) : -1;

        if ($action === 'save') {
            $product = (int)(((array)($_POST['ids'] ?? []))[0] ?? 0);
            $rawLink = trim((string)($_POST['link'] ?? ''));
            $link    = video_link_clean($rawLink);
            $hasNew  = ($_FILES['video']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE;

            $p = null;
            if ($product) {
                $st = db()->prepare("SELECT id, name, status FROM products WHERE id = ?");
                $st->execute([$product]);
                $p = $st->fetch() ?: null;
            }
            if (!$p) { $errors[] = 'Choose the saree this video shows — its Shop button opens that saree.'; }
            if ($rawLink !== '' && $link === '') { $errors[] = 'That link doesn’t look right. Copy the full address of the post, starting with https://'; }
            if ($i < 0 && !$hasNew) { $errors[] = 'Choose a video to upload.'; }
            if ($i < 0 && count($videos) >= VIDEO_MAX) { $errors[] = 'There are already ' . VIDEO_MAX . ' videos, the most the row shows. Delete one first.'; }

            $file = null; $size = 0;
            if (!$errors && $hasNew) {
                [$file, $size, $err] = save_video_file($_FILES['video'], $maxBytes, $maxMbTxt);
                if ($err) { $errors[] = $err; }
            }

            if (!$errors) {
                $v = $i >= 0 ? $videos[$i] : ['id' => bin2hex(random_bytes(4)), 'video' => '', 'poster' => '', 'sound' => false, 'size' => 0];
                if ($file) {
                    drop_video_file($v['video']);
                    drop_video_file($v['poster']);                     // the old cover belongs to the old video
                    $v['video']  = $file;
                    $v['size']   = $size;
                    $v['poster'] = save_video_poster($_FILES['poster'] ?? []);
                    $v['sound']  = ($_POST['has_sound'] ?? '') === '1';
                }
                $v['product'] = (int)$p['id'];
                $v['link']    = $link;
                if ($i >= 0) { $videos[$i] = $v; } else { $videos[] = $v; }
                save_home_videos($videos);
                log_activity('setting', 'store', null, 'Homepage video for “' . $p['name'] . '” ' . ($i >= 0 ? 'updated' : 'added'), 'admin');
                $live = in_array($p['status'], ['active', 'out_of_stock'], true);
                $_SESSION['admin_flash'] = $live
                    ? ['ok', 'Video for “' . $p['name'] . '” ' . ($i >= 0 ? 'saved' : 'added') . '. The homepage shows it right away.']
                    : ['warn', 'Video saved, but “' . $p['name'] . '” is not on the store, so the video stays hidden until that saree is live.'];
                redirect('admin/homepage/videos.php');
            }
        } elseif ($action === 'delete' && $i >= 0) {
            $gone = $videos[$i];
            drop_video_file($gone['video']);
            drop_video_file($gone['poster']);
            array_splice($videos, $i, 1);
            save_home_videos($videos);
            log_activity('setting', 'store', null, 'Homepage video deleted', 'admin');
            $_SESSION['admin_flash'] = ['ok', 'Video deleted.' . ($videos ? '' : ' With no videos left, the section is hidden on the homepage.')];
            redirect('admin/homepage/videos.php');
        } elseif ($action === 'move' && $i >= 0) {
            $j = ($_POST['dir'] ?? '') === 'up' ? $i - 1 : $i + 1;
            if ($j >= 0 && $j < count($videos)) {
                [$videos[$i], $videos[$j]] = [$videos[$j], $videos[$i]];
                save_home_videos($videos);
            }
            redirect('admin/homepage/videos.php');
        }
    }
}

$editing = null;
if (($eid = preg_replace('/[^a-z0-9]/', '', strtolower((string)($_GET['edit'] ?? $_POST['id'] ?? '')))) !== '' && ($k = $indexOf($eid)) >= 0) {
    $editing = $videos[$k];
}
$posted   = $_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'save';
$linkNow  = $posted ? (string)($_POST['link'] ?? '') : (string)($editing['link'] ?? '');
$pickNow  = $posted ? array_slice(array_map('intval', (array)($_POST['ids'] ?? [])), 0, 1) : ($editing ? [(int)$editing['product']] : []);
$full     = !$editing && count($videos) >= VIDEO_MAX;

/* ---- sarees to choose from (only ones on the store) + names for the list ---- */
$pickProducts = [];
$prodInfo     = [];
foreach (db()->query(
    "SELECT p.id, p.name, p.sku, p.selling_price, p.status, c.name AS cat,
            (SELECT pi.image_url FROM product_images pi WHERE pi.product_id = p.id AND pi.status = 'active' ORDER BY pi.is_primary DESC, pi.sort_order, pi.id LIMIT 1) AS img
       FROM products p LEFT JOIN categories c ON c.id = p.category_id
      ORDER BY (p.status = 'active') DESC, p.name"
) as $p) {
    $live = in_array($p['status'], ['active', 'out_of_stock'], true);
    $prodInfo[(int)$p['id']] = ['name' => $p['name'], 'img' => image_url($p['img'], $p['name'], (int)$p['id']), 'live' => $live, 'status' => $p['status']];
    if (!$live) { continue; }
    $pickProducts[] = [
        'id'   => (int)$p['id'],
        'name' => $p['name'],
        'sub'  => implode(' · ', array_filter([money($p['selling_price']), $p['cat'], $p['sku']])),
        'img'  => image_url($p['img'], $p['name'], (int)$p['id']),
        'note' => $p['status'] === 'out_of_stock' ? 'Sold out: the Shop button opens its page with “Notify me”' : '',
    ];
}
$jsonFlags = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE;
$fmtMb = fn(int $b) => $b > 0 ? ($b >= 1048576 ? number_format($b / 1048576, 1) . ' MB' : max(1, round($b / 1024)) . ' KB') : '';

$admin_title      = 'Homepage sections';
$admin_active     = 'homepage';
$admin_subtitle   = 'Shop the video: short saree videos on your homepage, each with a Shop button.';
$admin_breadcrumb = [['Dashboard', url('admin/dashboard.php')], ['Homepage sections', url('admin/homepage/index.php')], ['Shop the video', null]];
$admin_actions    = '<a class="btn btn-outline" target="_blank" rel="noopener" href="' . url('') . '#shopVideos">' . aico('external', 16) . ' View homepage</a>';
$admin_help = [
    ['video', 'Upload a short video of a saree (a reel works best: standing / tall, under a minute). Your browser makes it <b>much smaller</b> before uploading, so it loads fast and saves space.'],
    ['products', 'Choose <b>the saree in the video</b>. Shoppers tap the bag button on the video to open that saree.'],
    ['external', 'Optional: paste the link of the same video on <b>Instagram, Facebook or YouTube</b>. Its icon shows on the video.'],
    ['eye', 'Up to ' . VIDEO_MAX . ' videos. If a saree is hidden, its video is hidden too. Delete them all to hide the section.'],
];
$admin_js = [asset('js/admin-home.js'), asset('js/admin-video.js')];
require_once ROOT_PATH . '/includes/admin-header.php';
require ROOT_PATH . '/admin/homepage/_nav.php';
?>
<script type="application/json" id="pickProducts"><?= json_encode($pickProducts, $jsonFlags) ?></script>
<?php foreach ($errors as $er): ?><div class="alert bad"><?= e($er) ?></div><?php endforeach; ?>
<div class="form-2col">
    <div class="col-left">
        <div class="panel">
            <div class="panel-head"><h3><?= aico('video') ?> Videos on the homepage</h3><span class="ph-count"><?= count($videos) ?> of <?= VIDEO_MAX ?></span></div>
            <?php if (!$videos): ?>
                <p class="empty-line">No videos yet, so the section is hidden on the homepage. Add one on the right.</p>
            <?php endif; ?>
            <div class="vid-admin-list">
                <?php foreach ($videos as $n => $v):
                    $pi    = $prodInfo[$v['product']] ?? null;
                    $kind  = $v['link'] !== '' ? video_link_kind($v['link']) : '';
                    $cover = $v['poster'] !== '' ? url($v['poster']) : ($pi['img'] ?? ''); ?>
                    <article class="cat-admin-card vid-admin-card<?= $editing && $editing['id'] === $v['id'] ? ' is-editing' : '' ?>">
                        <span class="vac-cover">
                            <?php if ($cover !== ''): ?><img src="<?= e($cover) ?>" alt="" loading="lazy"><?php endif; ?>
                            <b><?= $n + 1 ?></b>
                            <i><?= aico('video', 14) ?></i>
                        </span>
                        <div class="cac-body">
                            <b><?= e($pi['name'] ?? 'Saree deleted') ?></b>
                            <small><?= e(implode(' · ', array_filter([$fmtMb($v['size']), $v['sound'] ? 'With sound' : 'No sound']))) ?></small>
                            <?php if ($kind !== ''): ?><small class="vac-link"><?= aico('external', 12) ?> <a href="<?= e($v['link']) ?>" target="_blank" rel="noopener">Also on <?= e(video_link_label($kind)) ?></a></small><?php endif; ?>
                            <?php if (!$pi || !$pi['live']): ?><span class="badge warn no-dot">Hidden: the saree is not on the store</span><?php endif; ?>
                        </div>
                        <div class="row-actions">
                            <a class="icon-action edit" title="Edit" href="<?= url('admin/homepage/videos.php?edit=' . rawurlencode($v['id'])) ?>"><?= aico('edit', 16) ?></a>
                            <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="move"><input type="hidden" name="dir" value="up"><input type="hidden" name="id" value="<?= e($v['id']) ?>"><button class="icon-action" title="Move earlier" aria-label="Move earlier"<?= $n === 0 ? ' disabled' : '' ?>><svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="m6 15 6-6 6 6"/></svg></button></form>
                            <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="move"><input type="hidden" name="dir" value="down"><input type="hidden" name="id" value="<?= e($v['id']) ?>"><button class="icon-action" title="Move later" aria-label="Move later"<?= $n === count($videos) - 1 ? ' disabled' : '' ?>><svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="m6 9 6 6 6-6"/></svg></button></form>
                            <form method="post" data-confirm="Delete this video for “<?= e($pi['name'] ?? 'this saree') ?>”? The video file is removed too."><?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= e($v['id']) ?>"><button class="icon-action danger" title="Delete"><?= aico('trash', 16) ?></button></form>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>
        </div>
    </div>

    <div class="col-right">
        <?php if ($full): ?>
            <div class="panel"><p class="muted-text">You have <?= VIDEO_MAX ?> videos, the most the row shows. Delete one to add another.</p></div>
        <?php else: ?>
        <form class="panel" method="post" enctype="multipart/form-data" data-video-form>
            <?= csrf_field() ?><input type="hidden" name="action" value="save"><input type="hidden" name="id" value="<?= e($editing['id'] ?? '') ?>">
            <div class="panel-head"><h3><?= aico($editing ? 'edit' : 'plus') ?> <?= $editing ? 'Edit video' : 'New video' ?></h3>
                <?php if ($editing): ?><a class="btn btn-ghost btn-sm" href="<?= url('admin/homepage/videos.php') ?>">Cancel</a><?php endif; ?></div>

            <div class="form-field"><label>Video <?= $editing ? '' : '<span class="req">*</span>' ?></label>
                <?php if ($editing): ?>
                    <video class="vid-now" src="<?= e(url($editing['video'])) ?>"<?= $editing['poster'] !== '' ? ' poster="' . e(url($editing['poster'])) . '"' : '' ?> controls muted playsinline preload="metadata"></video>
                <?php endif; ?>
                <label class="form-check vid-sound"><input type="checkbox" data-keep-sound> Keep the video’s sound</label>
                <input type="file" name="video" accept="video/mp4,video/quicktime,video/webm,video/*" class="file-input" data-video-input
                       data-max-bytes="<?= (int)$maxBytes ?>" data-max-seconds="<?= VIDEO_MAX_SECONDS ?>"<?= $editing ? '' : ' required' ?>>
                <input type="file" name="poster" accept="image/*" hidden data-video-poster>
                <input type="hidden" name="has_sound" value="0" data-video-sound>
                <div class="vid-progress" hidden data-video-status>
                    <div class="vid-bar"><i></i></div>
                    <small></small>
                </div>
                <video class="vid-preview" hidden controls muted playsinline data-video-preview></video>
                <small class="hint"><?= $editing ? 'Choose a new video only to replace this one. ' : '' ?>A tall video (like a reel) looks best. Your browser makes it smaller before uploading — keep this tab open while it works (about as long as the video). Videos over <?= VIDEO_MAX_SECONDS ?> seconds keep their first <?= VIDEO_MAX_SECONDS ?> seconds. Without sound the file is smaller; on the homepage videos play silently until a shopper taps the sound button.</small>
            </div>

            <div class="form-field" style="margin-top:14px;"><label>The saree in this video <span class="req">*</span></label>
                <div class="pick vid-pick" data-pick="products" data-max="1" data-selected="<?= e(json_encode($pickNow)) ?>">
                    <ol class="pick-list"></ol>
                    <p class="pick-empty">No saree chosen yet. Search below.</p>
                    <div class="pick-add form-field">
                        <input type="search" class="pick-q" placeholder="Search sarees by name, category or SKU…" autocomplete="off" aria-label="Search sarees">
                        <div class="pick-results" hidden></div>
                    </div>
                    <small class="hint pick-count"></small>
                </div>
                <small class="hint">The bag button on the video opens this saree’s page.</small>
            </div>

            <div class="form-field" style="margin-top:14px;"><label>Link to this video elsewhere</label>
                <input type="text" name="link" maxlength="500" autocomplete="off" spellcheck="false" value="<?= e($linkNow) ?>" placeholder="https://www.instagram.com/reel/…" inputmode="url">
                <small class="hint">Optional. Instagram reel, Facebook, YouTube or any other page. Its icon shows on the video and opens it in a new tab.</small>
            </div>

            <div class="form-actions" style="margin-top:16px;"><button class="btn btn-primary"><?= aico('check', 16) ?> <?= $editing ? 'Save video' : 'Add video' ?></button></div>
        </form>
        <?php endif; ?>
    </div>
</div>
<?php require_once ROOT_PATH . '/includes/admin-footer.php'; ?>
