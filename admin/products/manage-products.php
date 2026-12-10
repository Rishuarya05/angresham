<?php
/** AngResham — Admin: Manage Products */
require_once __DIR__ . '/../../config/config.php';
require_once ROOT_PATH . '/includes/auth.php';
require_admin();

$back = 'admin/products/manage-products.php?' . http_build_query(array_filter(['q' => $_GET['q'] ?? '', 'filter' => $_GET['filter'] ?? '', 'cat' => $_GET['cat'] ?? '']));

// Inline actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $id = (int)($_POST['id'] ?? 0);
    $action = $_POST['action'] ?? '';
    if ($id > 0 && verify_csrf($_POST['csrf'] ?? '')) {
        $row = db()->prepare("SELECT name, status, stock_quantity FROM products WHERE id = ?");
        $row->execute([$id]);
        if ($cur = $row->fetch()) {
            if ($action === 'toggle_status') {
                $new = $cur['status'] === 'active' || $cur['status'] === 'out_of_stock' ? 'inactive' : stock_status_for((int)$cur['stock_quantity'], 'active');
                db()->prepare("UPDATE products SET status = ? WHERE id = ?")->execute([$new, $id]);
                $_SESSION['admin_flash'] = ['ok', '“' . $cur['name'] . '” is now ' . ($new === 'inactive' ? 'hidden from the store.' : 'live on the store.')];
            } elseif ($action === 'update_stock') {
                $stock = max(0, (int)($_POST['stock'] ?? 0));
                $newStatus = stock_status_for($stock, (string)$cur['status']);
                db()->prepare("UPDATE products SET stock_quantity = ?, status = ? WHERE id = ?")->execute([$stock, $newStatus, $id]);
                $msg = 'Stock for “' . $cur['name'] . '” set to ' . $stock . '.';
                if ($stock > 0 && ($n = send_stock_alerts($id))) { $msg .= " Back-in-stock email sent to {$n} waiting customer" . ($n === 1 ? '' : 's') . '.'; }
                $_SESSION['admin_flash'] = ['ok', $msg];
            }
        }
    }
    redirect($back);
}

$q      = trim($_GET['q'] ?? '');
$filter = $_GET['filter'] ?? '';
$cat    = (int)($_GET['cat'] ?? 0);

$where = []; $params = [];
if ($q !== '') {
    $where[] = '(p.name LIKE ? OR p.sku LIKE ? OR p.color LIKE ? OR p.fabric LIKE ? OR c.name LIKE ?)';
    $like = "%$q%"; array_push($params, $like, $like, $like, $like, $like);
}
if ($cat > 0) { $where[] = 'p.category_id = ?'; $params[] = $cat; }
elseif ($cat === -1) { $where[] = 'p.category_id IS NULL'; }   // "No category"
switch ($filter) {
    case 'active': $where[] = "p.status = 'active'"; break;
    case 'hidden': $where[] = "p.status IN ('draft','inactive')"; break;
    case 'out':    $where[] = "(p.status = 'out_of_stock' OR p.stock_quantity <= 0)"; break;
    case 'low':    $where[] = "p.stock_quantity BETWEEN 1 AND " . max(1, auto_num('low_stock_threshold', 3)); break;
    case 'featured': $where[] = "p.is_featured = 1"; break;
}
$sql = "SELECT p.*, c.name AS category_name,
               (SELECT image_url FROM product_images WHERE product_id=p.id ORDER BY is_primary DESC, sort_order, id LIMIT 1) AS img
        FROM products p LEFT JOIN categories c ON c.id = p.category_id";
if ($where) { $sql .= ' WHERE ' . implode(' AND ', $where); }
$sql .= ' ORDER BY p.id DESC';
$stmt = db()->prepare($sql); $stmt->execute($params);
$products = $stmt->fetchAll();

$c1 = fn($sql) => (int)db()->query($sql)->fetchColumn();
$counts = [
    ''         => $c1("SELECT COUNT(*) FROM products"),
    'active'   => $c1("SELECT COUNT(*) FROM products WHERE status='active'"),
    'hidden'   => $c1("SELECT COUNT(*) FROM products WHERE status IN ('draft','inactive')"),
    'out'      => $c1("SELECT COUNT(*) FROM products WHERE status='out_of_stock' OR stock_quantity <= 0"),
    'low'      => $c1("SELECT COUNT(*) FROM products WHERE stock_quantity BETWEEN 1 AND " . max(1, auto_num('low_stock_threshold', 3))),
    'featured' => $c1("SELECT COUNT(*) FROM products WHERE is_featured = 1"),
];
$filters = ['' => 'All', 'active' => 'Live', 'hidden' => 'Hidden & drafts', 'out' => 'Sold out', 'low' => 'Low stock', 'featured' => 'Featured'];
$categories = db()->query("SELECT id, name FROM categories ORDER BY sort_order, id")->fetchAll();
// Live sarees without a category never show on a category page (only under "All Sarees")
$noCat = $categories ? $c1("SELECT COUNT(*) FROM products WHERE category_id IS NULL AND status IN ('active','out_of_stock')") : 0;

$admin_title      = 'Products';
$admin_active     = 'products';
$admin_subtitle   = $counts[''] . ' sarees in your catalogue · ' . $counts['active'] . ' live on the store';
$admin_breadcrumb = [['Dashboard', url('admin/dashboard.php')], ['Products', null]];
$admin_actions    = '<a class="btn btn-ghost" href="' . url('admin/products/export.php') . '">' . aico('download', 16) . ' Export CSV</a>'
                  . '<button class="btn btn-ghost" type="button" onclick="document.getElementById(\'importBox\').hidden=!document.getElementById(\'importBox\').hidden">' . aico('upload', 16) . ' Import CSV</button>'
                  . '<a class="btn btn-outline" href="' . url('admin/categories/manage-categories.php') . '">' . aico('categories', 16) . ' Categories</a>'
                  . '<a class="btn btn-primary" href="' . url('admin/products/add-product.php') . '">' . aico('plus', 16) . ' Add saree</a>';
$admin_help = [
    ['edit', 'Click a saree to edit its details, photos, price and stock.'],
    ['check', 'Type a new number under <b>Stock</b> and press ✓ — "Sold out" and back-in-stock emails happen on their own.'],
    ['eye', 'The <b>On store</b> switch hides or shows a saree instantly.'],
    ['products', 'Tick sarees to <b>show / hide, feature, set or add stock, move category, change prices by %</b> or delete them together.'],
    ['upload', '<b>Import CSV</b> updates prices and stock for many sarees from Excel or Google Sheets.'],
];
require_once ROOT_PATH . '/includes/admin-header.php';
$statusLabel = ['active' => ['Live', 'ok'], 'draft' => ['Draft', 'muted'], 'inactive' => ['Hidden', 'muted'], 'out_of_stock' => ['Sold out', 'bad']];
?>
<?php if ($noCat && $cat !== -1): ?>
    <div class="alert warn"><?= aico('alert', 18) ?><span><b><?= $noCat ?> saree<?= $noCat === 1 ? ' has' : 's have' ?> no category</b>, so <?= $noCat === 1 ? 'it only shows' : 'they only show' ?> under All Sarees — never on a category page.
        <a href="<?= url('admin/products/manage-products.php?cat=-1') ?>">Show <?= $noCat === 1 ? 'it' : 'them' ?> →</a> then tick and use <b>Move</b> at the bottom (or open a saree and pick its Category).</span></div>
<?php endif; ?>
<div class="panel toolbar-panel">
    <form class="toolbar" method="get">
        <label class="admin-search"><?= aico('search', 17) ?>
            <input type="search" name="q" value="<?= e($q) ?>" placeholder="Search by name, SKU, colour, fabric…">
        </label>
        <select class="admin-select" name="cat" onchange="this.form.submit()">
            <option value="">All categories</option>
            <?php foreach ($categories as $c): ?><option value="<?= (int)$c['id'] ?>" <?= $cat === (int)$c['id'] ? 'selected' : '' ?>><?= e($c['name']) ?></option><?php endforeach; ?>
            <option value="-1" <?= $cat === -1 ? 'selected' : '' ?>>— No category —</option>
        </select>
        <?php if ($filter !== ''): ?><input type="hidden" name="filter" value="<?= e($filter) ?>"><?php endif; ?>
        <button class="btn btn-primary btn-sm" type="submit">Search</button>
        <?php if ($q !== '' || $filter !== '' || $cat): ?><a class="btn btn-ghost btn-sm" href="<?= url('admin/products/manage-products.php') ?>">Clear</a><?php endif; ?>
    </form>
    <div class="tabs">
        <?php foreach ($filters as $key => $label): ?>
            <a class="filter-pill <?= $filter === $key ? 'active' : '' ?>" href="<?= url('admin/products/manage-products.php?' . http_build_query(array_filter(['q' => $q, 'filter' => $key, 'cat' => $cat ?: '']))) ?>">
                <?= e($label) ?> <span class="pill-count"><?= (int)$counts[$key] ?></span>
            </a>
        <?php endforeach; ?>
    </div>
</div>

<form class="panel import-box" id="importBox" method="post" action="<?= url('admin/products/import.php') ?>" enctype="multipart/form-data" hidden>
    <?= csrf_field() ?>
    <b>Update prices &amp; stock from a spreadsheet</b>
    <input type="file" name="csv" accept=".csv,text/csv" class="file-input" required>
    <button class="btn btn-primary btn-sm"><?= aico('upload', 15) ?> Import</button>
    <a class="btn btn-ghost btn-sm" href="<?= url('admin/products/export.php') ?>"><?= aico('download', 15) ?> Get the current file</a>
    <details><summary>How it works</summary>
        <pre>Rows are matched by sku (or id). Only the columns you include are changed:
sku, selling_price, mrp, stock, status (active / draft / inactive / out_of_stock), featured (yes / no)

Easiest: Export CSV → edit prices or stock in Excel / Google Sheets → save as CSV → Import.
Stock 0 shows "Sold out"; adding stock puts it back on sale and emails "Notify me" customers.</pre>
    </details>
</form>

<form id="bulkForm" method="post" action="<?= url('admin/products/bulk.php') ?>"><?= csrf_field() ?><input type="hidden" name="back" value="<?= e(!empty($_SERVER['QUERY_STRING']) ? '?' . $_SERVER['QUERY_STRING'] : '') ?>"></form>
<div class="panel flush" data-bulk>
    <div class="table-wrap">
        <table class="data">
            <thead><tr><th class="sel"><input type="checkbox" class="bulk-check bulk-all" aria-label="Select all sarees"></th><th>Saree</th><th>Category</th><th>Price</th><th>Stock</th><th>Status</th><th>On store</th><th class="t-right">Actions</th></tr></thead>
            <tbody>
            <?php if (!$products): ?>
                <tr><td colspan="8" class="empty-cell"><?= aico('search', 26) ?><br>No sarees match.<?php if (!$q && !$filter && !$cat): ?> <a href="<?= url('admin/products/add-product.php') ?>">Add your first saree →</a><?php endif; ?></td></tr>
            <?php else: foreach ($products as $p):
                [$stLbl, $stCls] = $statusLabel[$p['status']] ?? [ucfirst($p['status']), 'muted'];
                $stk = (int)$p['stock_quantity'];
                $stkClass = $stk <= 0 ? 'out' : ($stk <= auto_num('low_stock_threshold', 3) ? 'low' : 'ok');
                $live = in_array($p['status'], ['active', 'out_of_stock'], true); ?>
                <tr>
                    <td class="sel"><input type="checkbox" class="bulk-check" name="ids[]" value="<?= (int)$p['id'] ?>" form="bulkForm" aria-label="Select <?= e($p['name']) ?>"></td>
                    <td>
                        <a class="cell-prod" href="<?= url('admin/products/edit-product.php?id=' . (int)$p['id']) ?>">
                            <img class="prod-thumb" src="<?= e(image_url($p['img'], $p['name'], (int)$p['id'])) ?>" alt="" loading="lazy">
                            <span><b><?= e($p['name']) ?></b><small><?= e(implode(' · ', array_filter([$p['sku'], $p['fabric'], $p['color']])) ?: '—') ?></small></span>
                        </a>
                    </td>
                    <td><?= e($p['category_name'] ?: '—') ?></td>
                    <td><b><?= money($p['selling_price']) ?></b><?php if ($p['mrp'] > $p['selling_price']): ?><br><small class="strike"><?= money($p['mrp']) ?></small><?php endif; ?></td>
                    <td>
                        <form class="stock-edit" method="post" action="<?= url($back) ?>">
                            <?= csrf_field() ?><input type="hidden" name="action" value="update_stock"><input type="hidden" name="id" value="<?= (int)$p['id'] ?>">
                            <input type="number" name="stock" value="<?= $stk ?>" min="0" class="stock-num <?= $stkClass ?>" aria-label="Stock for <?= e($p['name']) ?>">
                            <button class="icon-action" title="Save stock"><?= aico('check', 15) ?></button>
                        </form>
                    </td>
                    <td><span class="badge <?= $stCls ?>"><?= e($stLbl) ?></span><?= $p['is_featured'] ? ' <span class="badge gold no-dot" title="Featured">★</span>' : '' ?></td>
                    <td>
                        <form method="post" action="<?= url($back) ?>">
                            <?= csrf_field() ?><input type="hidden" name="action" value="toggle_status"><input type="hidden" name="id" value="<?= (int)$p['id'] ?>">
                            <label class="switch" title="<?= $live ? 'Hide from store' : 'Show on store' ?>">
                                <input type="checkbox" <?= $live ? 'checked' : '' ?> onchange="this.form.submit()">
                                <span class="slider"></span>
                            </label>
                        </form>
                    </td>
                    <td>
                        <div class="row-actions">
                            <a class="icon-action view" title="<?= $live ? 'View on store' : 'Preview (hidden from customers)' ?>" href="<?= url('products/product-details.php?id=' . (int)$p['id']) ?>" target="_blank" rel="noopener"><?= aico('eye', 16) ?></a>
                            <a class="icon-action edit" title="Edit" href="<?= url('admin/products/edit-product.php?id=' . (int)$p['id']) ?>"><?= aico('edit', 16) ?></a>
                            <form method="post" action="<?= url('admin/products/delete-product.php') ?>" data-confirm="Delete “<?= e($p['name']) ?>” permanently? Past orders keep their details.">
                                <?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$p['id'] ?>">
                                <button class="icon-action danger" title="Delete"><?= aico('trash', 16) ?></button>
                            </form>
                        </div>
                    </td>
                </tr>
            <?php endforeach; endif; ?>
            </tbody>
        </table>
    </div>
    <?php if ($products): ?>
    <div class="bulk-bar" hidden>
        <span class="bb-count"><b data-bulk-count>0</b> selected</span>
        <button class="btn btn-sm" form="bulkForm" name="action" value="show">Show on store</button>
        <button class="btn btn-sm" form="bulkForm" name="action" value="hide">Hide</button>
        <button class="btn btn-sm" form="bulkForm" name="action" value="feature">★ Feature</button>
        <button class="btn btn-sm" form="bulkForm" name="action" value="unfeature">Unfeature</button>
        <span class="bb-sep"></span>
        <input type="number" name="qty" form="bulkForm" placeholder="Qty" aria-label="Stock quantity">
        <button class="btn btn-sm" form="bulkForm" name="action" value="set_stock">Set stock</button>
        <button class="btn btn-sm" form="bulkForm" name="action" value="add_stock">+ Add stock</button>
        <span class="bb-sep"></span>
        <select name="category_id" form="bulkForm" aria-label="Move to category"><option value="">Move to…</option><?php foreach ($categories as $c): ?><option value="<?= (int)$c['id'] ?>"><?= e($c['name']) ?></option><?php endforeach; ?><option value="0">No category</option></select>
        <button class="btn btn-sm" form="bulkForm" name="action" value="category">Move</button>
        <input type="number" name="pct" form="bulkForm" step="0.5" placeholder="±%" aria-label="Price change percent">
        <button class="btn btn-sm" form="bulkForm" name="action" value="price" data-confirm="Change the selling price of the selected sarees by this percentage?">Price</button>
        <span class="bb-sep"></span>
        <button class="btn btn-sm" form="bulkForm" formaction="<?= url('admin/products/export.php') ?>"><?= aico('download', 15) ?> CSV</button>
        <button class="btn btn-sm danger" form="bulkForm" name="action" value="delete" data-confirm="Delete the selected sarees permanently? Past orders keep their details.">Delete</button>
        <button class="btn btn-sm bb-clear" type="button" data-bulk-clear>Clear</button>
    </div>
    <div class="table-foot">Showing <?= count($products) ?> saree<?= count($products) === 1 ? '' : 's' ?> · tip: shift-click to tick a range</div>
    <?php endif; ?>
</div>
<?php require_once ROOT_PATH . '/includes/admin-footer.php'; ?>
