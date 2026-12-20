<?php
/** AngResham — Admin: Categories (photo is used by the homepage "Shop by Category" circles and the mega menu). */
require_once __DIR__ . '/../../config/config.php';
require_once ROOT_PATH . '/includes/auth.php';
require_admin();

/** Save an uploaded category photo; returns [relative path|null, error|null]. */
function save_category_photo(array $f): array {
    if (($f['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) { return [null, null]; }
    if (in_array($f['error'], [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true) || ($f['size'] ?? 0) > 20 * 1024 * 1024) { return [null, 'That photo is over 20 MB.']; }
    if ($f['error'] !== UPLOAD_ERR_OK) { return [null, 'The photo upload failed — please try again.']; }
    $allowed = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
    $mime = function_exists('mime_content_type') ? mime_content_type($f['tmp_name']) : '';
    if (!isset($allowed[$mime])) { return [null, 'Please upload a JPG, PNG or WEBP photo.']; }
    $dir = ROOT_PATH . '/assets/uploads/categories';
    if (!is_dir($dir)) { @mkdir($dir, 0775, true); }
    $fn = 'cat_' . bin2hex(random_bytes(5)) . '.' . $allowed[$mime];
    if (!@move_uploaded_file($f['tmp_name'], "$dir/$fn")) { return [null, 'The photo could not be saved.']; }
    $fn = basename(optimize_uploaded_image("$dir/$fn", $mime, PHOTO_MAX_CATEGORY));   // compress: WebP, small circle size, no GPS / camera data
    return ['assets/uploads/categories/' . $fn, null];
}
function drop_category_photo(?string $path): void {
    if ($path && strpos($path, 'assets/uploads/categories/') === 0) { delete_upload($path); }
}

$errors = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf($_POST['csrf'] ?? '')) {
        $errors[] = 'Your session expired — please try again.';
    } else {
        $action = $_POST['action'] ?? '';
        $cid    = (int)($_POST['id'] ?? 0);
        $old    = null;
        if ($cid > 0) { $s = db()->prepare("SELECT * FROM categories WHERE id = ?"); $s->execute([$cid]); $old = $s->fetch() ?: null; }

        if ($action === 'save') {
            $name   = trim($_POST['name'] ?? '');
            $desc   = trim($_POST['description'] ?? '');
            $status = ($_POST['status'] ?? 'active') === 'inactive' ? 'inactive' : 'active';
            $sort   = (int)($_POST['sort_order'] ?? 0);
            [$photo, $photoErr] = save_category_photo($_FILES['image'] ?? []);
            if ($photoErr) { $errors[] = $photoErr; }
            if ($name === '') { $errors[] = 'Give the category a name.'; }
            if (!$errors) {
                if ($old) {
                    $img = $old['image_url'];
                    if ($photo) { drop_category_photo($img); $img = $photo; }
                    elseif (isset($_POST['remove_image'])) { drop_category_photo($img); $img = null; }
                    db()->prepare("UPDATE categories SET name=?, description=?, image_url=?, status=?, sort_order=? WHERE id=?")
                        ->execute([$name, $desc ?: null, $img, $status, $sort, $cid]);
                    $_SESSION['admin_flash'] = ['ok', "“{$name}” updated — the homepage and menu show the change right away."];
                } else {
                    db()->prepare("INSERT INTO categories (name, slug, description, image_url, status, sort_order) VALUES (?,?,?,?,?,?)")
                        ->execute([$name, unique_slug($name, 'categories'), $desc ?: null, $photo, $status, $sort]);
                    $_SESSION['admin_flash'] = ['ok', "Category “{$name}” added" . ($status === 'active' ? ' — it now appears in Shop by Category and the menu.' : ' (hidden).')];
                }
                redirect('admin/categories/manage-categories.php');
            } elseif ($photo) { drop_category_photo($photo); }
        } elseif ($action === 'delete' && $old) {
            drop_category_photo($old['image_url']);
            db()->prepare("DELETE FROM categories WHERE id = ?")->execute([$cid]);
            $_SESSION['admin_flash'] = ['ok', "Category “{$old['name']}” deleted. Its sarees are now uncategorised."];
            redirect('admin/categories/manage-categories.php');
        }
    }
}

$editing = null;
if (($eid = (int)($_GET['edit'] ?? $_POST['id'] ?? 0)) > 0) {
    $st = db()->prepare("SELECT * FROM categories WHERE id = ?"); $st->execute([$eid]); $editing = $st->fetch() ?: null;
}
$cats = db()->query(
    "SELECT c.*, (SELECT COUNT(*) FROM products p WHERE p.category_id = c.id) AS product_count,
            (SELECT COUNT(*) FROM products p WHERE p.category_id = c.id AND p.status IN ('active','out_of_stock')) AS live_count
       FROM categories c ORDER BY sort_order, id"
)->fetchAll();
$fv = fn($k, $d = '') => $_SERVER['REQUEST_METHOD'] === 'POST' ? (string)($_POST[$k] ?? $d) : (string)($editing[$k] ?? $d);
// Photo framer (admin.js): the photo is framed as a square inside the homepage circle before upload.
$cropCfg = [
    'ratio' => 1, 'shape' => 'circle', 'max' => PHOTO_MAX_CATEGORY,
    'title' => 'Frame the category photo',
    'previews' => [
        ['kind' => 'circle', 'label' => 'Homepage · computer', 'size' => 144],
        ['kind' => 'circle', 'label' => 'Homepage · phone', 'size' => 85],
    ],
];

$admin_title      = 'Categories';
$admin_active     = 'categories';
$admin_subtitle   = 'Live categories appear in “Shop by Category” on the homepage and in the Shop menu, in sort order.';
$admin_breadcrumb = [['Dashboard', url('admin/dashboard.php')], ['Products', url('admin/products/manage-products.php')], ['Categories', null]];
$admin_help = [
    ['image', 'Choose a photo, then <b>drag and zoom it inside the circle</b>. "Shop by Category" shows exactly what you framed. A saved photo can be re-framed with <b>Adjust this photo</b>.'],
    ['settings', '<b>Sort order</b> decides the order on the homepage and in the Shop menu (lower first).'],
    ['categories', 'A category with no live sarees stays out of the menu and homepage, so nobody opens an empty page. It appears by itself with its <b>first saree</b>.'],
    ['eye', 'Hidden categories disappear from the store; their sarees stay in the catalogue.'],
];
require_once ROOT_PATH . '/includes/admin-header.php';
?>
<?php foreach ($errors as $er): ?><div class="alert bad"><?= e($er) ?></div><?php endforeach; ?>
<div class="form-2col">
    <div class="col-left">
        <div class="cat-admin-grid">
            <?php if (!$cats): ?><div class="panel empty-panel"><?= aico('categories', 28) ?><h3>No categories yet</h3><p>Add your first one on the right.</p></div><?php endif; ?>
            <?php foreach ($cats as $c): $on = $c['status'] === 'active'; ?>
                <article class="cat-admin-card<?= $editing && (int)$editing['id'] === (int)$c['id'] ? ' is-editing' : '' ?><?= $on ? '' : ' is-off' ?>">
                    <span class="cac-photo"><?php if ($c['image_url']): ?><img src="<?= e(image_url($c['image_url'], $c['name'], (int)$c['id'])) ?>" alt=""><?php else: ?><span class="cac-initial"><?= e(mb_substr($c['name'], 0, 1)) ?></span><?php endif; ?></span>
                    <div class="cac-body">
                        <b><?= e($c['name']) ?></b>
                        <small><?= (int)$c['live_count'] ?> live · <?= (int)$c['product_count'] ?> total · sort <?= (int)$c['sort_order'] ?></small>
                        <span class="badge <?= $on ? 'ok' : 'muted' ?>"><?= $on ? 'On store' : 'Hidden' ?></span>
                        <?php if ($on && (int)$c['live_count'] === 0): ?><span class="badge warn no-dot" title="Menus and the homepage show it again with its first live saree, so customers never open an empty page">Empty: not in menus yet</span><?php endif; ?>
                        <?php if (!$c['image_url']): ?><span class="badge warn no-dot">No photo</span><?php endif; ?>
                    </div>
                    <div class="row-actions">
                        <a class="icon-action view" title="View on store" target="_blank" rel="noopener" href="<?= url(category_path((string)$c['slug'])) ?>"><?= aico('eye', 16) ?></a>
                        <a class="icon-action edit" title="Edit" href="<?= url('admin/categories/manage-categories.php?edit=' . (int)$c['id']) ?>"><?= aico('edit', 16) ?></a>
                        <form method="post" data-confirm="Delete “<?= e($c['name']) ?>”? Its <?= (int)$c['product_count'] ?> sarees stay in the catalogue, uncategorised."><?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int)$c['id'] ?>"><button class="icon-action danger" title="Delete"><?= aico('trash', 16) ?></button></form>
                    </div>
                </article>
            <?php endforeach; ?>
        </div>
    </div>

    <div class="col-right">
        <form class="panel" method="post" enctype="multipart/form-data">
            <?= csrf_field() ?><input type="hidden" name="action" value="save"><input type="hidden" name="id" value="<?= (int)($editing['id'] ?? 0) ?>">
            <div class="panel-head"><h3><?= aico($editing ? 'edit' : 'plus') ?> <?= $editing ? 'Edit “' . e($editing['name']) . '”' : 'New category' ?></h3>
                <?php if ($editing): ?><a class="btn btn-ghost btn-sm" href="<?= url('admin/categories/manage-categories.php') ?>">Cancel</a><?php endif; ?></div>
            <div class="form-field"><label>Name <span class="req">*</span></label><input name="name" required maxlength="150" value="<?= e($fv('name')) ?>" placeholder="e.g. Kanjeevaram Sarees"></div>
            <div class="form-field" style="margin-top:12px;"><label>Short description</label><textarea name="description" rows="2" placeholder="Optional — a line about this collection"><?= e($fv('description')) ?></textarea></div>
            <div class="form-grid" style="margin-top:12px;">
                <div class="form-field"><label>Status</label><select name="status"><option value="active">On store</option><option value="inactive" <?= $fv('status') === 'inactive' ? 'selected' : '' ?>>Hidden</option></select></div>
                <div class="form-field"><label>Sort order</label><input type="number" name="sort_order" value="<?= e($fv('sort_order', '0')) ?>"><small class="hint">Lower shows first.</small></div>
            </div>
            <div class="form-field" style="margin-top:12px;"><label>Photo (round on the homepage)</label>
                <?php if (!empty($editing['image_url'])): ?>
                    <div class="cat-photo-now">
                        <img src="<?= e(image_url($editing['image_url'], $editing['name'])) ?>" alt="">
                        <label class="form-check"><input type="checkbox" name="remove_image"> Remove this photo</label>
                        <button type="button" class="btn btn-ghost btn-sm" data-crop-current="<?= e(image_url($editing['image_url'], $editing['name'])) ?>"><?= aico('image', 15) ?> Adjust this photo</button>
                    </div>
                <?php endif; ?>
                <input type="file" name="image" accept="image/jpeg,image/png,image/webp" class="file-input" data-compress="<?= PHOTO_MAX_CATEGORY ?>" data-crop="<?= e(json_encode($cropCfg)) ?>">
                <small class="hint">After choosing a photo you can drag and zoom it inside the circle. The homepage shows exactly that. Without a photo the store shows a coloured monogram.</small>
            </div>
            <div class="form-actions" style="margin-top:16px;"><button class="btn btn-primary"><?= aico('check', 16) ?> <?= $editing ? 'Save category' : 'Add category' ?></button></div>
        </form>
    </div>
</div>
<?php require_once ROOT_PATH . '/includes/admin-footer.php'; ?>
