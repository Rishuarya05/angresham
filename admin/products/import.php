<?php
/**
 * AngResham — Admin: update prices / stock / status for many sarees from a CSV.
 * Matches rows by SKU (or by id when there's no SKU). Only the columns present are changed:
 *   sku, selling_price, mrp, stock, status (active|draft|inactive|out_of_stock), featured (yes|no),
 *   keywords (separated by commas; an empty cell leaves them as they are, a single "-" clears them)
 * Tip: Export CSV, edit it in Excel / Google Sheets, import it back.
 */
require_once __DIR__ . '/../../config/config.php';
require_once ROOT_PATH . '/includes/auth.php';
require_admin();

$back = 'admin/products/manage-products.php';
if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !verify_csrf($_POST['csrf'] ?? '')) {
    $_SESSION['admin_flash'] = ['bad', 'Your session expired — please try again.'];
    redirect($back);
}
$f = $_FILES['csv'] ?? null;
if (!$f || $f['error'] !== UPLOAD_ERR_OK || $f['size'] > 5 * 1024 * 1024) {
    $_SESSION['admin_flash'] = ['bad', 'Choose a CSV file (up to 5 MB) to import.'];
    redirect($back);
}
$fh = fopen($f['tmp_name'], 'r');
$head = fgetcsv($fh);
if (!$head) { $_SESSION['admin_flash'] = ['bad', 'That file is empty.']; redirect($back); }
$head = array_map(fn($h) => strtolower(trim(preg_replace('/^\xEF\xBB\xBF/', '', (string)$h))), $head);
$col = array_flip($head);
if (!isset($col['sku']) && !isset($col['id'])) {
    $_SESSION['admin_flash'] = ['bad', 'The first row must name the columns, including "sku" (or "id"). Export the catalogue to get a ready-made file.'];
    redirect($back);
}
$find = db()->prepare("SELECT id, status, stock_quantity, selling_price, mrp FROM products WHERE sku = ? LIMIT 1");
$findId = db()->prepare("SELECT id, status, stock_quantity, selling_price, mrp FROM products WHERE id = ? LIMIT 1");
$updated = 0; $unchanged = 0; $missing = []; $bad = []; $alerts = 0; $line = 1;
while (($row = fgetcsv($fh)) !== false) {
    $line++;
    if (!array_filter($row, fn($v) => trim((string)$v) !== '')) { continue; }
    $get = fn($k) => isset($col[$k]) ? trim((string)($row[$col[$k]] ?? '')) : null;
    $sku = $get('sku'); $pid = (int)$get('id');
    $p = null;
    if ($sku !== null && $sku !== '') { $find->execute([$sku]); $p = $find->fetch(); }
    if (!$p && $pid > 0) { $findId->execute([$pid]); $p = $findId->fetch(); }
    if (!$p) { $missing[] = $sku ?: "line $line"; continue; }

    $set = []; $vals = [];
    $sell = $get('selling_price'); $mrp = $get('mrp'); $stock = $get('stock'); $status = $get('status'); $feat = $get('featured');
    $newSell = (float)$p['selling_price'];
    if ($sell !== null && $sell !== '') {
        $v = (float)preg_replace('/[^\d.]/', '', $sell);
        if ($v <= 0) { $bad[] = "line $line: price"; continue; }
        $set[] = 'selling_price = ?'; $vals[] = $v; $newSell = $v;
    }
    if ($mrp !== null && $mrp !== '') {
        $v = (float)preg_replace('/[^\d.]/', '', $mrp);
        $set[] = 'mrp = ?'; $vals[] = max($v, $newSell);
    }
    $newStock = (int)$p['stock_quantity'];
    if ($stock !== null && $stock !== '') {
        if (!preg_match('/^-?\d+$/', $stock)) { $bad[] = "line $line: stock"; continue; }
        $newStock = max(0, (int)$stock);
        $set[] = 'stock_quantity = ?'; $vals[] = $newStock;
    }
    $newStatus = (string)$p['status'];
    if ($status !== null && $status !== '') {
        $s = strtolower(str_replace([' ', '-'], '_', $status));
        $s = ['live' => 'active', 'hidden' => 'inactive', 'sold_out' => 'out_of_stock'][$s] ?? $s;
        if (!in_array($s, ['active', 'draft', 'inactive', 'out_of_stock'], true)) { $bad[] = "line $line: status"; continue; }
        $newStatus = $s;
    }
    $synced = stock_status_for($newStock, $newStatus);
    if ($synced !== $p['status']) { $set[] = 'status = ?'; $vals[] = $synced; }
    if ($feat !== null && $feat !== '') { $set[] = 'is_featured = ?'; $vals[] = in_array(strtolower($feat), ['yes', 'y', '1', 'true'], true) ? 1 : 0; }

    $kw = $get('keywords');
    if ($kw !== null && $kw !== '' && db_has_column('products', 'keywords')) { $set[] = 'keywords = ?'; $vals[] = $kw === '-' ? null : (implode(', ', clean_keywords($kw)) ?: null); }

    if (!$set) { $unchanged++; continue; }
    $vals[] = (int)$p['id'];
    db()->prepare('UPDATE products SET ' . implode(', ', $set) . ' WHERE id = ?')->execute($vals);
    $updated++;
    if ($newStock > (int)$p['stock_quantity']) { $alerts += send_stock_alerts((int)$p['id']); }
}
fclose($fh);

$msg = "Import finished: {$updated} saree" . ($updated === 1 ? '' : 's') . ' updated' . ($unchanged ? ", {$unchanged} unchanged" : '') . '.';
if ($missing) { $msg .= ' Not found: ' . implode(', ', array_slice($missing, 0, 8)) . (count($missing) > 8 ? '…' : '') . '.'; }
if ($bad) { $msg .= ' Skipped bad values on ' . implode(', ', array_slice($bad, 0, 8)) . (count($bad) > 8 ? '…' : '') . '.'; }
if ($alerts) { $msg .= " Back-in-stock email sent to {$alerts} customer" . ($alerts === 1 ? '' : 's') . '.'; }
log_activity('import', 'store', null, $msg, 'admin');
$_SESSION['admin_flash'] = [$missing || $bad ? 'warn' : 'ok', $msg];
redirect($back);
