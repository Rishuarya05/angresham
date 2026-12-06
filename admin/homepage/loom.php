<?php
/**
 * AngResham — Admin: "The Art of the Loom" cards on the homepage.
 * Each card: photo (framed before upload), name, a line above the name, a short text, a colour for cards
 * without a photo, and where it opens (a category page, or the store search for a word).
 * Until the admin changes anything the original four cards show. Logic: includes/home-sections.php.
 */
require_once __DIR__ . '/../../config/config.php';
require_once ROOT_PATH . '/includes/auth.php';
require_once ROOT_PATH . '/includes/home-sections.php';
require_admin();

/** Save an uploaded card photo; returns [relative path|null, error|null]. */
function save_loom_photo(array $f): array {
    if (($f['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) { return [null, null]; }
    if (in_array($f['error'], [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true) || ($f['size'] ?? 0) > 20 * 1024 * 1024) { return [null, 'That photo is over 20 MB.']; }
    if ($f['error'] !== UPLOAD_ERR_OK) { return [null, 'The photo upload failed — please try again.']; }
    $allowed = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
    $mime = function_exists('mime_content_type') ? mime_content_type($f['tmp_name']) : '';
    if (!isset($allowed[$mime])) { return [null, 'Please upload a JPG, PNG or WEBP photo.']; }
    $dir = ROOT_PATH . '/assets/uploads/loom';
    if (!is_dir($dir)) { @mkdir($dir, 0775, true); }
    $fn = 'loom_' . bin2hex(random_bytes(5)) . '.' . $allowed[$mime];
    if (!@move_uploaded_file($f['tmp_name'], "$dir/$fn")) { return [null, 'The photo could not be saved.']; }
    $fn = basename(optimize_uploaded_image("$dir/$fn", $mime, LOOM_PHOTO_MAX));   // compress: WebP, card size, no GPS / camera data
    return ['assets/uploads/loom/' . $fn, null];
}
function drop_loom_photo(?string $p): void {
    if ($p && strpos($p, 'assets/uploads/loom/') === 0 && is_file(ROOT_PATH . '/' . $p)) { @unlink(ROOT_PATH . '/' . $p); }
}

$cards   = loom_cards();
$custom  = loom_is_custom();
$indexOf = function (string $id) use (&$cards): int {
    foreach ($cards as $i => $c) { if ($c['id'] === $id) { return $i; } }
    return -1;
};
$catRows = db()->query("SELECT id, name, slug, status FROM categories ORDER BY sort_order, id")->fetchAll();
$catName = array_column($catRows, 'name', 'id');

$errors = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf($_POST['csrf'] ?? '')) {
        $errors[] = 'Your session expired — please try again.';
    } else {
        $action = $_POST['action'] ?? '';
        $id     = preg_replace('/[^a-z0-9]/', '', strtolower((string)($_POST['id'] ?? '')));
        $i      = $id !== '' ? $indexOf($id) : -1;

        if ($action === 'save') {
            $name   = trim(mb_substr(trim((string)($_POST['name'] ?? '')), 0, 60));
            $region = trim(mb_substr(trim((string)($_POST['region'] ?? '')), 0, 80));
            $text   = trim(mb_substr(trim((string)($_POST['text'] ?? '')), 0, 200));
            $tone   = isset(LOOM_TONES[$_POST['tone'] ?? '']) ? $_POST['tone'] : 'maroon';
            $opens  = (string)($_POST['opens'] ?? 'search');
            $word   = trim(mb_substr(trim((string)($_POST['word'] ?? '')), 0, 60));
            $cat    = preg_match('/^cat:(\d+)$/', $opens, $m) ? (int)$m[1] : 0;
            if ($name === '') { $errors[] = 'Give the card a name, like “Banarasi”.'; }
            if ($cat && !isset($catName[$cat])) { $errors[] = 'That category no longer exists — please choose another.'; }
            if ($i < 0 && count($cards) >= LOOM_MAX) { $errors[] = 'There are already ' . LOOM_MAX . ' cards, the most that fit. Edit or delete one first.'; }
            [$photo, $photoErr] = save_loom_photo($_FILES['image'] ?? []);
            if ($photoErr) { $errors[] = $photoErr; }

            if (!$errors) {
                $card = $i >= 0 ? $cards[$i] : ['id' => bin2hex(random_bytes(4)), 'image' => ''];
                $card = array_merge($card, [
                    'name' => $name, 'region' => $region, 'text' => $text, 'tone' => $tone,
                    'link' => $cat ? 'category' : 'search', 'cat' => $cat, 'word' => $word !== '' ? $word : $name,
                ]);
                if ($photo) { drop_loom_photo($card['image']); $card['image'] = $photo; }
                elseif (isset($_POST['remove_image'])) { drop_loom_photo($card['image']); $card['image'] = ''; }
                if ($i >= 0) { $cards[$i] = $card; } else { $cards[] = $card; }
                save_loom_cards($cards);
                log_activity('setting', 'store', null, 'Art of the Loom card “' . $name . '” ' . ($i >= 0 ? 'updated' : 'added'), 'admin');
                $_SESSION['admin_flash'] = ['ok', '“' . $name . '” ' . ($i >= 0 ? 'updated' : 'added') . '. The homepage shows it right away.'];
                redirect('admin/homepage/loom.php');
            } elseif ($photo) {
                drop_loom_photo($photo);
            }
        } elseif ($action === 'delete' && $i >= 0) {
            $gone = $cards[$i];
            drop_loom_photo($gone['image']);
            array_splice($cards, $i, 1);
            save_loom_cards($cards);
            log_activity('setting', 'store', null, 'Art of the Loom card “' . $gone['name'] . '” deleted', 'admin');
            $_SESSION['admin_flash'] = ['ok', '“' . $gone['name'] . '” deleted.' . ($cards ? '' : ' With no cards left, the section is hidden on the homepage.')];
            redirect('admin/homepage/loom.php');
        } elseif ($action === 'move' && $i >= 0) {
            $j = ($_POST['dir'] ?? '') === 'up' ? $i - 1 : $i + 1;
            if ($j >= 0 && $j < count($cards)) {
                [$cards[$i], $cards[$j]] = [$cards[$j], $cards[$i]];
                save_loom_cards($cards);
            }
            redirect('admin/homepage/loom.php');
        } elseif ($action === 'restore') {
            foreach ($cards as $c) { drop_loom_photo($c['image']); }
            db()->prepare("DELETE FROM settings WHERE setting_key = 'home_loom'")->execute();
            log_activity('setting', 'store', null, 'Art of the Loom set back to the original four cards', 'admin');
            $_SESSION['admin_flash'] = ['ok', 'The original four cards are back.'];
            redirect('admin/homepage/loom.php');
        }
    }
}

$editing = null;
if (($eid = preg_replace('/[^a-z0-9]/', '', strtolower((string)($_GET['edit'] ?? $_POST['id'] ?? '')))) !== '' && ($k = $indexOf($eid)) >= 0) {
    $editing = $cards[$k];
}
$posted = $_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'save';
$fv = fn($k, $d = '') => $posted ? (string)($_POST[$k] ?? $d) : (string)($editing[$k] ?? $d);
$opensNow = $posted ? (string)($_POST['opens'] ?? 'search') : ($editing && $editing['link'] === 'category' ? 'cat:' . (int)$editing['cat'] : 'search');
$full = !$editing && count($cards) >= LOOM_MAX;

// Photo framer (admin.js): the card shape — tall, about 2 : 3
$cropCfg = [
    'ratio' => round(2 / 3, 4), 'max' => LOOM_PHOTO_MAX, 'title' => 'Frame the card photo',
    'previews' => [
        ['kind' => 'loom', 'label' => 'On a computer', 'ratio' => 0.655, 'width' => 150],
        ['kind' => 'loom', 'label' => 'On a phone', 'ratio' => 0.86, 'width' => 160],
    ],
];

$admin_title      = 'Homepage sections';
$admin_active     = 'homepage';
$admin_subtitle   = 'The Art of the Loom: the cards about special weaves on your homepage.';
$admin_breadcrumb = [['Dashboard', url('admin/dashboard.php')], ['Homepage sections', url('admin/homepage/index.php')], ['The Art of the Loom', null]];
$admin_actions    = '<a class="btn btn-outline" target="_blank" rel="noopener" href="' . url('') . '">' . aico('external', 16) . ' View homepage</a>';
$admin_help = [
    ['image', 'Give a card a <b>photo</b>: choose it, then drag and zoom it to fit the card. Cards without a photo keep their colour design.'],
    ['categories', 'Choose what a card <b>opens</b>: a category page, or every saree matching a word (like “Paithani”).'],
    ['sparkle', 'Up to ' . LOOM_MAX . ' cards (four per row on a computer). Delete them all to hide the section.'],
];
$admin_js = [asset('js/admin-home.js')];
require_once ROOT_PATH . '/includes/admin-header.php';
require ROOT_PATH . '/admin/homepage/_nav.php';
?>
<?php foreach ($errors as $er): ?><div class="alert bad"><?= e($er) ?></div><?php endforeach; ?>
<?php if (!$custom): ?>
    <div class="alert info">These are the original four cards. Edit any of them (add a photo, change the words or where it opens), or add your own.</div>
<?php endif; ?>
<div class="form-2col">
    <div class="col-left">
        <div class="panel">
            <div class="panel-head"><h3><?= aico('sparkle') ?> Cards on the homepage</h3><span class="ph-count"><?= count($cards) ?> of <?= LOOM_MAX ?></span></div>
            <?php if (!$cards): ?>
                <p class="empty-line">No cards, so the section is hidden on the homepage. Add one on the right, or bring back the original four.</p>
            <?php endif; ?>
            <div class="loom-admin-list">
                <?php foreach ($cards as $n => $c):
                    $opensTxt = $c['link'] === 'category' ? 'Opens the ' . ($catName[$c['cat']] ?? 'deleted') . ' category' : 'Opens the search for “' . $c['word'] . '”'; ?>
                    <article class="cat-admin-card loom-admin-card<?= $editing && $editing['id'] === $c['id'] ? ' is-editing' : '' ?>">
                        <span class="lac-photo lac--<?= e($c['tone']) ?>">
                            <?php if ($c['image'] !== ''): ?><img src="<?= e(image_url($c['image'], $c['name'])) ?>" alt=""><?php else: ?><i><?= e(mb_substr($c['name'], 0, 1)) ?></i><?php endif; ?>
                            <b>0<?= $n + 1 ?></b>
                        </span>
                        <div class="cac-body">
                            <b><?= e($c['name']) ?></b>
                            <small><?= e($c['region'] !== '' ? $c['region'] : 'No line above the name') ?></small>
                            <small class="lac-opens"><?= aico('external', 12) ?> <?= e($opensTxt) ?></small>
                            <?php if ($c['image'] === ''): ?><span class="badge muted no-dot">No photo</span><?php endif; ?>
                        </div>
                        <div class="row-actions">
                            <a class="icon-action edit" title="Edit" href="<?= url('admin/homepage/loom.php?edit=' . rawurlencode($c['id'])) ?>"><?= aico('edit', 16) ?></a>
                            <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="move"><input type="hidden" name="dir" value="up"><input type="hidden" name="id" value="<?= e($c['id']) ?>"><button class="icon-action" title="Move earlier" aria-label="Move earlier"<?= $n === 0 ? ' disabled' : '' ?>><svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="m6 15 6-6 6 6"/></svg></button></form>
                            <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="move"><input type="hidden" name="dir" value="down"><input type="hidden" name="id" value="<?= e($c['id']) ?>"><button class="icon-action" title="Move later" aria-label="Move later"<?= $n === count($cards) - 1 ? ' disabled' : '' ?>><svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="m6 9 6 6 6-6"/></svg></button></form>
                            <form method="post" data-confirm="Delete the “<?= e($c['name']) ?>” card<?= $c['image'] !== '' ? ' and its photo' : '' ?>?"><?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= e($c['id']) ?>"><button class="icon-action danger" title="Delete"><?= aico('trash', 16) ?></button></form>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>
            <?php if ($custom): ?>
                <form method="post" class="loom-restore" data-confirm="Go back to the original four cards (Banarasi, Kanjeevaram, Chanderi, Paithani, without photos)? Your cards and their photos will be removed.">
                    <?= csrf_field() ?><input type="hidden" name="action" value="restore">
                    <button class="btn btn-ghost btn-sm"><?= aico('refresh', 15) ?> Bring back the original four cards</button>
                </form>
            <?php endif; ?>
        </div>
    </div>

    <div class="col-right">
        <?php if ($full): ?>
            <div class="panel"><p class="muted-text">You have <?= LOOM_MAX ?> cards, the most that fit. Edit one with the pencil, or delete one to add another.</p></div>
        <?php else: ?>
        <form class="panel" method="post" enctype="multipart/form-data">
            <?= csrf_field() ?><input type="hidden" name="action" value="save"><input type="hidden" name="id" value="<?= e($editing['id'] ?? '') ?>">
            <div class="panel-head"><h3><?= aico($editing ? 'edit' : 'plus') ?> <?= $editing ? 'Edit “' . e($editing['name']) . '”' : 'New card' ?></h3>
                <?php if ($editing): ?><a class="btn btn-ghost btn-sm" href="<?= url('admin/homepage/loom.php') ?>">Cancel</a><?php endif; ?></div>
            <div class="form-field"><label>Name <span class="req">*</span></label><input name="name" required maxlength="60" value="<?= e($fv('name')) ?>" placeholder="e.g. Paithani"><small class="hint">The big word on the card: a weave, a type or a collection.</small></div>
            <div class="form-field" style="margin-top:12px;"><label>Line above the name</label><input name="region" maxlength="80" value="<?= e($fv('region')) ?>" placeholder="e.g. Paithan · Maharashtra"></div>
            <div class="form-field" style="margin-top:12px;"><label>Short text</label><textarea name="text" rows="3" maxlength="200" placeholder="A line or two about this weave"><?= e($fv('text')) ?></textarea></div>
            <div class="form-field" style="margin-top:12px;"><label>When someone taps the card, open</label>
                <select name="opens" data-opens>
                    <option value="search"<?= $opensNow === 'search' ? ' selected' : '' ?>>Every saree matching a word (store search)</option>
                    <optgroup label="A category page">
                        <?php foreach ($catRows as $c): ?>
                            <option value="cat:<?= (int)$c['id'] ?>"<?= $opensNow === 'cat:' . (int)$c['id'] ? ' selected' : '' ?>><?= e($c['name']) ?><?= $c['status'] === 'active' ? '' : ' (hidden: the card searches instead)' ?></option>
                        <?php endforeach; ?>
                    </optgroup>
                </select>
            </div>
            <div class="form-field" style="margin-top:12px;" data-word-field><label>Search word</label><input name="word" maxlength="60" value="<?= e($fv('word')) ?>" placeholder="Empty = the card's name"><small class="hint">Shows every saree whose name or details contain this word, like “Kanjivaram” or “Paithani”.</small></div>
            <div class="form-field" style="margin-top:12px;"><label>Colour (for a card without a photo)</label>
                <select name="tone"><?php foreach (LOOM_TONES as $tk => $tl): ?><option value="<?= $tk ?>"<?= $fv('tone', 'maroon') === $tk ? ' selected' : '' ?>><?= e($tl) ?></option><?php endforeach; ?></select></div>
            <div class="form-field" style="margin-top:12px;"><label>Photo</label>
                <?php if (!empty($editing['image'])): ?>
                    <div class="cat-photo-now tall">
                        <img src="<?= e(image_url($editing['image'], $editing['name'])) ?>" alt="">
                        <label class="form-check"><input type="checkbox" name="remove_image"> Remove photo</label>
                        <button type="button" class="btn btn-ghost btn-sm" data-crop-current="<?= e(image_url($editing['image'], $editing['name'])) ?>"><?= aico('image', 15) ?> Adjust this photo</button>
                    </div>
                <?php endif; ?>
                <input type="file" name="image" accept="image/jpeg,image/png,image/webp" class="file-input" data-compress="<?= LOOM_PHOTO_MAX ?>" data-crop="<?= e(json_encode($cropCfg)) ?>">
                <small class="hint">Optional. After choosing a photo you can drag and zoom it to fit the tall card. The name and text sit on the bottom part.</small>
            </div>
            <div class="form-actions" style="margin-top:16px;"><button class="btn btn-primary"><?= aico('check', 16) ?> <?= $editing ? 'Save card' : 'Add card' ?></button></div>
        </form>
        <?php endif; ?>
    </div>
</div>
<?php require_once ROOT_PATH . '/includes/admin-footer.php'; ?>
