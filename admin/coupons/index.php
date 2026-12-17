<?php
/** AngResham — Admin: promo codes (create, edit, pause, delete). Checkout validates them via coupon_evaluate(). */
require_once __DIR__ . '/../../config/config.php';
require_once ROOT_PATH . '/includes/auth.php';
require_admin();

$errors = []; $flash = '';
$editId = (int)($_GET['edit'] ?? 0);
$form   = ['code' => '', 'title' => '', 'description' => '', 'discount_type' => 'percentage', 'discount_value' => '',
           'min_order_amount' => '0', 'max_discount_amount' => '', 'usage_limit' => '', 'per_user_limit' => '', 'first_order_only' => '', 'starts_at' => '', 'ends_at' => '', 'status' => 'active'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf($_POST['csrf'] ?? '')) {
        $errors[] = 'Session expired — please try again.';
    } else {
        $action = $_POST['action'] ?? 'save';
        $id     = (int)($_POST['id'] ?? 0);

        if ($action === 'toggle' && $id) {
            db()->prepare("UPDATE coupons SET status = IF(status = 'active', 'inactive', 'active') WHERE id = ?")->execute([$id]);
            redirect('admin/coupons/index.php?saved=1');
        }
        if ($action === 'delete' && $id) {
            $used = db()->prepare("SELECT used_count FROM coupons WHERE id = ?");
            $used->execute([$id]);
            if ((int)$used->fetchColumn() > 0) {
                $errors[] = 'This code has already been used on orders, so it can\'t be deleted — pause it instead.';
            } else {
                db()->prepare("DELETE FROM coupons WHERE id = ?")->execute([$id]);
                redirect('admin/coupons/index.php?deleted=1');
            }
        }
        if ($action === 'save') {
            foreach ($form as $k => $_) { $form[$k] = trim((string)($_POST[$k] ?? '')); }
            $form['code'] = strtoupper(preg_replace('/\s+/', '', $form['code']));
            $value = (float)$form['discount_value'];

            if (!preg_match('/^[A-Z0-9_-]{3,30}$/', $form['code'])) { $errors[] = 'Code must be 3–30 letters/numbers (no spaces).'; }
            if ($form['title'] === '') { $errors[] = 'Give the offer a short title.'; }
            if (!in_array($form['discount_type'], ['percentage', 'fixed'], true)) { $errors[] = 'Choose a discount type.'; }
            if ($value <= 0) { $errors[] = 'Discount value must be more than 0.'; }
            if ($form['discount_type'] === 'percentage' && $value > 90) { $errors[] = 'Percentage discounts are capped at 90%.'; }
            if ((float)$form['min_order_amount'] < 0) { $errors[] = 'Minimum order can\'t be negative.'; }
            if ($form['starts_at'] !== '' && $form['ends_at'] !== '' && strtotime($form['ends_at']) <= strtotime($form['starts_at'])) {
                $errors[] = 'The end date must be after the start date.';
            }
            if (!in_array($form['status'], ['active', 'inactive'], true)) { $form['status'] = 'active'; }
            $dup = db()->prepare("SELECT 1 FROM coupons WHERE code = ? AND id <> ? LIMIT 1");
            $dup->execute([$form['code'], $id]);
            if ($dup->fetchColumn()) { $errors[] = 'A code with that name already exists.'; }

            if (!$errors) {
                $vals = [
                    $form['code'], $form['title'], $form['description'] ?: null, $form['discount_type'], $value,
                    (float)$form['min_order_amount'],
                    $form['max_discount_amount'] !== '' ? (float)$form['max_discount_amount'] : null,
                    $form['usage_limit'] !== '' ? max(1, (int)$form['usage_limit']) : null,
                    $form['starts_at'] !== '' ? date('Y-m-d H:i:s', strtotime($form['starts_at'])) : null,
                    $form['ends_at'] !== '' ? date('Y-m-d H:i:s', strtotime($form['ends_at'])) : null,
                    $form['status'],
                ];
                if ($id) {
                    $vals[] = $id;
                    db()->prepare("UPDATE coupons SET code=?, title=?, description=?, discount_type=?, discount_value=?, min_order_amount=?,
                                   max_discount_amount=?, usage_limit=?, starts_at=?, ends_at=?, status=? WHERE id=?")->execute($vals);
                    $cid = $id;
                } else {
                    db()->prepare("INSERT INTO coupons (code, title, description, discount_type, discount_value, min_order_amount,
                                   max_discount_amount, usage_limit, starts_at, ends_at, status) VALUES (?,?,?,?,?,?,?,?,?,?,?)")->execute($vals);
                    $cid = (int)db()->lastInsertId();
                }
                if (db_has_column('coupons', 'per_user_limit')) {
                    db()->prepare("UPDATE coupons SET per_user_limit = ?, first_order_only = ? WHERE id = ?")
                        ->execute([$form['per_user_limit'] !== '' ? max(1, (int)$form['per_user_limit']) : null, $form['first_order_only'] !== '' ? 1 : 0, $cid]);
                }
                redirect('admin/coupons/index.php?saved=1');
            }
            $editId = $id;
        }
    }
} elseif ($editId) {
    $s = db()->prepare("SELECT * FROM coupons WHERE id = ?");
    $s->execute([$editId]);
    if ($row = $s->fetch()) {
        foreach ($form as $k => $_) { $form[$k] = (string)($row[$k] ?? ''); }
        foreach (['starts_at', 'ends_at'] as $k) { $form[$k] = $form[$k] ? date('Y-m-d\TH:i', strtotime($form[$k])) : ''; }
        if ($form['first_order_only'] === '0') { $form['first_order_only'] = ''; }
        if ($form['max_discount_amount'] !== '' && (float)$form['max_discount_amount'] == 0) { $form['max_discount_amount'] = ''; }
    } else { $editId = 0; }
}
if (isset($_GET['saved']))   { $flash = 'Promo code saved.'; }
if (isset($_GET['deleted'])) { $flash = 'Promo code deleted.'; }

$coupons = db()->query("SELECT * FROM coupons ORDER BY status = 'active' DESC, id DESC")->fetchAll();

$admin_title      = 'Promo Codes';
$admin_active     = 'coupons';
$admin_breadcrumb = [['Dashboard', url('admin/dashboard.php')], ['Promo Codes', null]];
$admin_subtitle   = 'Discount codes customers can apply at checkout.';
$admin_help = [
    ['coupons', 'Create a code — the newest live one is advertised in the homepage offer band.'],
    ['clock', 'Add start / end dates or a usage limit; <b>Pause</b> stops a code immediately.'],
];
require_once ROOT_PATH . '/includes/admin-header.php';

function coupon_state(array $c): array {
    $now = time();
    if ($c['status'] !== 'active') { return ['Paused', 'muted']; }
    if ($c['ends_at'] && strtotime($c['ends_at']) < $now) { return ['Expired', 'bad']; }
    if ($c['starts_at'] && strtotime($c['starts_at']) > $now) { return ['Scheduled', 'info']; }
    if ($c['usage_limit'] !== null && (int)$c['used_count'] >= (int)$c['usage_limit']) { return ['Used up', 'warn']; }
    return ['Live', 'ok'];
}
?>
<?php if ($flash): ?><div class="alert ok"><?= e($flash) ?></div><?php endif; ?>
<?php foreach ($errors as $err): ?><div class="alert bad"><?= e($err) ?></div><?php endforeach; ?>

<div class="panel">
    <div class="panel-head"><h3><?= $editId ? 'Edit code' : 'Create a promo code' ?></h3><?php if ($editId): ?><a class="btn btn-outline btn-sm" href="<?= url('admin/coupons/index.php') ?>">+ New code instead</a><?php endif; ?></div>
    <form method="post">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="save">
        <input type="hidden" name="id" value="<?= (int)$editId ?>">
        <div class="form-grid">
            <div class="form-field"><label>Code <span class="req">*</span></label><input name="code" value="<?= e($form['code']) ?>" placeholder="e.g. FESTIVE15" maxlength="30" style="text-transform:uppercase" required></div>
            <div class="form-field"><label>Title <span class="req">*</span></label><input name="title" value="<?= e($form['title']) ?>" placeholder="e.g. Festive 15% off" maxlength="150" required></div>
            <div class="form-field"><label>Discount type</label>
                <select name="discount_type">
                    <option value="percentage" <?= $form['discount_type'] === 'percentage' ? 'selected' : '' ?>>Percentage (%)</option>
                    <option value="fixed" <?= $form['discount_type'] === 'fixed' ? 'selected' : '' ?>>Fixed amount (₹)</option>
                </select>
            </div>
            <div class="form-field"><label>Discount value <span class="req">*</span></label><input type="number" step="0.01" min="0" name="discount_value" value="<?= e($form['discount_value']) ?>" required></div>
            <div class="form-field"><label>Minimum order (₹)</label><input type="number" step="0.01" min="0" name="min_order_amount" value="<?= e($form['min_order_amount']) ?>"></div>
            <div class="form-field"><label>Max discount (₹, optional)</label><input type="number" step="0.01" min="0" name="max_discount_amount" value="<?= e($form['max_discount_amount']) ?>" placeholder="No cap"></div>
            <div class="form-field"><label>Usage limit (optional)</label><input type="number" min="1" name="usage_limit" value="<?= e($form['usage_limit']) ?>" placeholder="Unlimited"><small class="hint">For all customers together.</small></div>
            <?php if (db_has_column('coupons', 'per_user_limit')): ?>
                <div class="form-field"><label>Uses per customer (optional)</label><input type="number" min="1" name="per_user_limit" value="<?= e($form['per_user_limit']) ?>" placeholder="Unlimited"><small class="hint">Counted by account, phone and email.</small></div>
                <div class="form-field"><label>Who can use it</label><label class="form-check"><input type="checkbox" name="first_order_only" value="1"<?= $form['first_order_only'] !== '' ? ' checked' : '' ?>> Only on a customer's first order</label></div>
            <?php endif; ?>
            <div class="form-field"><label>Status</label>
                <select name="status">
                    <option value="active" <?= $form['status'] === 'active' ? 'selected' : '' ?>>Active</option>
                    <option value="inactive" <?= $form['status'] === 'inactive' ? 'selected' : '' ?>>Paused</option>
                </select>
            </div>
            <div class="form-field"><label>Starts (optional)</label><input type="datetime-local" name="starts_at" value="<?= e($form['starts_at']) ?>"></div>
            <div class="form-field"><label>Ends (optional)</label><input type="datetime-local" name="ends_at" value="<?= e($form['ends_at']) ?>"></div>
            <div class="form-field full"><label>Description (internal)</label><input name="description" value="<?= e($form['description']) ?>" maxlength="500"></div>
        </div>
        <button class="btn btn-primary mt-2"><?= $editId ? 'Save changes' : 'Create code' ?></button>
    </form>
</div>

<div class="panel flush">
    <div class="table-wrap"><table class="data">
        <thead><tr><th>Code</th><th>Offer</th><th>Min order</th><th>Used</th><th>Valid</th><th>Status</th><th></th></tr></thead>
        <tbody>
        <?php if (!$coupons): ?><tr><td colspan="7" class="empty-cell">No promo codes yet.</td></tr>
        <?php else: foreach ($coupons as $c): [$stLabel, $stClass] = coupon_state($c); ?>
            <tr>
                <td><b><?= e($c['code']) ?></b><br><small><?= e($c['title']) ?></small></td>
                <td><?= $c['discount_type'] === 'percentage' ? rtrim(rtrim(number_format((float)$c['discount_value'], 2), '0'), '.') . '% off' : money($c['discount_value']) . ' off' ?>
                    <?php if ((float)$c['max_discount_amount'] > 0): ?><br><small>up to <?= money($c['max_discount_amount']) ?></small><?php endif; ?></td>
                <td><?= (float)$c['min_order_amount'] > 0 ? money($c['min_order_amount']) : '—' ?></td>
                <td><?= (int)$c['used_count'] ?><?= $c['usage_limit'] !== null ? ' / ' . (int)$c['usage_limit'] : '' ?><?php $lim = array_filter([!empty($c['first_order_only']) ? 'first order only' : '', !empty($c['per_user_limit']) ? (int)$c['per_user_limit'] . ' per customer' : '']); if ($lim): ?><br><small><?= e(implode(' · ', $lim)) ?></small><?php endif; ?></td>
                <td><small><?= $c['starts_at'] ? e(date('d M Y', strtotime($c['starts_at']))) : 'Now' ?> → <?= $c['ends_at'] ? e(date('d M Y', strtotime($c['ends_at']))) : 'No end' ?></small></td>
                <td><span class="badge <?= $stClass ?>"><?= e($stLabel) ?></span></td>
                <td>
                    <a class="btn btn-outline btn-sm" href="<?= url('admin/coupons/index.php?edit=' . (int)$c['id']) ?>">Edit</a>
                    <form method="post" style="display:inline"><?= csrf_field() ?><input type="hidden" name="action" value="toggle"><input type="hidden" name="id" value="<?= (int)$c['id'] ?>"><button class="btn btn-outline btn-sm"><?= $c['status'] === 'active' ? 'Pause' : 'Activate' ?></button></form>
                    <?php if ((int)$c['used_count'] === 0): ?>
                        <form method="post" style="display:inline" data-confirm="Delete <?= e($c['code']) ?>?"><?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int)$c['id'] ?>"><button class="btn btn-outline btn-sm" style="color:#C0384B">Delete</button></form>
                    <?php endif; ?>
                </td>
            </tr>
        <?php endforeach; endif; ?>
        </tbody>
    </table></div>
</div>
<?php require_once ROOT_PATH . '/includes/admin-footer.php'; ?>
