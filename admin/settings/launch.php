<?php
/**
 * AngResham — Admin: Launch checklist. Checks everything that must be right before (and after) going live,
 * explains how to fix each item, and offers the clean-up actions: remove demo sarees, delete test orders,
 * clear logs, and download a full database backup.
 */
require_once __DIR__ . '/../../config/config.php';
require_once ROOT_PATH . '/includes/auth.php';
require_once ROOT_PATH . '/includes/shiprocket.php';
require_once ROOT_PATH . '/includes/migrations.php';
require_admin();

/* ---------------- actions ---------------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf($_POST['csrf'] ?? '')) {
        $_SESSION['admin_flash'] = ['bad', 'Your session expired — please try again.'];
        redirect('admin/settings/launch.php');
    }
    $do = $_POST['do'] ?? '';
    $isLive = store_launched();

    if ($do === 'migrate') {
        @set_time_limit(300);
        [$ran, $err] = db_run_migrations();
        log_activity('database', 'store', null, $err === '' ? 'Database updated (' . count($ran) . ' step(s))' : 'Database update stopped: ' . $err, 'admin');
        $_SESSION['admin_flash'] = $err === '' ? ['ok', $ran ? 'Database updated. Everything matches the new files now.' : 'The database was already up to date.']
                                               : ['bad', 'The update stopped at ' . $err . ' — nothing was deleted. Send this message to your developer.'];
        redirect('admin/settings/launch.php');
    }

    if ($do === 'mark_live' || $do === 'unlock_tools') {
        $on = $do === 'mark_live';
        set_setting('store_launched', $on ? date('Y-m-d H:i:s') : '', 'text', 'launch');
        log_activity('launch', 'store', null, $on ? 'Store marked as live — test-order and demo clean-up locked' : 'Clean-up tools unlocked again', 'admin');
        $_SESSION['admin_flash'] = $on ? ['ok', 'Your store is marked as live. "Delete test orders" and "Remove demo sarees" are now locked, so real orders can never be wiped by mistake.']
                                       : ['warn', 'Clean-up tools unlocked. Lock them again (Mark the store as live) as soon as you are done.'];
        redirect('admin/settings/launch.php');
    }
    if ($isLive && in_array($do, ['remove_demo', 'delete_orders'], true)) {
        $_SESSION['admin_flash'] = ['bad', 'The store is live, so this clean-up is locked to protect real orders.'];
        redirect('admin/settings/launch.php');
    }

    if ($do === 'backup') {
        // Full database backup as a .sql file (structure + data), streamed straight to the browser.
        @set_time_limit(300);
        set_setting('last_backup_at', date('Y-m-d H:i:s'), 'text', 'launch');
        log_activity('backup', 'store', null, 'Database backup downloaded', 'admin');
        require_once ROOT_PATH . '/includes/backup.php';
        header('Content-Type: application/sql; charset=utf-8');
        header('Content-Disposition: attachment; filename="angresham-backup-' . date('Y-m-d-Hi') . '.sql"');
        db_backup_write(fopen('php://output', 'wb'));
        exit;
    }

    if ($do === 'saved_backup') {
        // One of the nightly automatic backups (logs/backups/, never reachable from the web)
        require_once ROOT_PATH . '/includes/backup.php';
        $name = basename((string)($_POST['file'] ?? ''));
        $path = backup_dir() . '/' . $name;
        if (!preg_match('/^angresham-backup-[\d-]+\.sql\.gz$/', $name) || !is_file($path)) {
            $_SESSION['admin_flash'] = ['bad', 'That backup file isn\'t there any more.'];
            redirect('admin/settings/launch.php');
        }
        log_activity('backup', 'store', null, 'Saved backup ' . $name . ' downloaded', 'admin');
        header('Content-Type: application/gzip');
        header('Content-Length: ' . filesize($path));
        header('Content-Disposition: attachment; filename="' . $name . '"');
        readfile($path);
        exit;
    }

    if ($do === 'remove_demo') {
        $ids = db()->query("SELECT id FROM products WHERE sku LIKE 'DEMO-%'")->fetchAll(PDO::FETCH_COLUMN);
        $removed = 0; $hidden = 0;
        foreach ($ids as $pid) {
            $used = db()->prepare("SELECT COUNT(*) FROM order_items WHERE product_id = ?");
            $used->execute([$pid]);
            if ((int)$used->fetchColumn() > 0) {           // an order refers to it — hide instead of delete
                db()->prepare("UPDATE products SET status = 'inactive' WHERE id = ?")->execute([$pid]);
                $hidden++;
            } else {
                drop_review_photo_files('r.product_id = ' . (int)$pid);
                db()->prepare("DELETE FROM products WHERE id = ?")->execute([$pid]);   // photos, reviews, alerts cascade
                $removed++;
            }
        }
        $cats = db()->exec("UPDATE categories SET image_url = NULL WHERE image_url LIKE 'assets/images/demo/%'");
        if ($hidden === 0) { foreach (glob(ROOT_PATH . '/assets/images/demo/*.svg') ?: [] as $f) { @unlink($f); } @rmdir(ROOT_PATH . '/assets/images/demo'); }
        $msg = "Removed {$removed} demo saree" . ($removed === 1 ? '' : 's') . ($hidden ? ", hid {$hidden} that appear in test orders" : '') . ($cats ? ", and cleared {$cats} demo category photo" . ($cats === 1 ? '' : 's') . ' — upload your own in Categories' : '') . '.';
        log_activity('launch', 'store', null, $msg, 'admin');
        $_SESSION['admin_flash'] = ['ok', $msg];
        redirect('admin/settings/launch.php');
    }

    if ($do === 'delete_orders') {
        $orders = db()->query("SELECT id, order_status FROM orders")->fetchAll();
        foreach ($orders as $o) {
            // give back stock the test order was holding, so the real catalogue starts with correct numbers
            if (!in_array($o['order_status'], ['cancelled', 'returned', 'refunded', 'refund_requested'], true) && order_holds_stock((int)$o['id'])) {
                restock_order((int)$o['id']);
            }
        }
        db()->exec("DELETE FROM activity_log WHERE ref_type = 'order'");
        // The database refuses to delete an order that still has records, so they go first (only here, before launch)
        if (db_has_table('payment_refunds')) { db()->exec("DELETE FROM payment_refunds"); }
        foreach (['refund_requests', 'shipments', 'payments', 'order_items'] as $t) { db()->exec("DELETE FROM $t"); }
        db()->exec("DELETE FROM orders");
        if (db_has_table('invoice_counters')) { db()->exec("DELETE FROM invoice_counters"); }      // real invoices start at 00001
        db()->exec("UPDATE coupons SET used_count = 0");
        drop_review_photo_files('1');                      // their photo files too
        db()->exec("DELETE FROM product_reviews");              // reviews can only come from (test) orders so far
        $msg = count($orders) . ' test order' . (count($orders) === 1 ? '' : 's') . ' deleted, their stock put back, promo-code counts and test reviews reset.';
        log_activity('launch', 'store', null, $msg, 'admin');
        $_SESSION['admin_flash'] = ['ok', $msg];
        redirect('admin/settings/launch.php');
    }

    if ($do === 'clean_uploads') {
        [$files, $bytes] = unused_uploads();
        $n = 0;
        foreach ($files as $rel) { if (delete_upload($rel) || @unlink(ROOT_PATH . '/' . $rel)) { $n++; } }
        $msg = "Deleted {$n} unused photo" . ($n === 1 ? '' : 's') . ', freeing ' . round($bytes / 1048576, 2) . ' MB.';
        log_activity('launch', 'store', null, $msg, 'admin');
        $_SESSION['admin_flash'] = ['ok', $msg];
        redirect('admin/settings/launch.php');
    }

    if ($do === 'compress_photos') {
        $before = folder_bytes(ROOT_PATH . '/assets/uploads');
        [$n, $saved] = recompress_existing_uploads(200);
        $after = folder_bytes(ROOT_PATH . '/assets/uploads');
        $msg = $n ? "Compressed {$n} older photo" . ($n === 1 ? '' : 's') . ' to WebP — photos now take ' . round($after / 1048576, 2) . ' MB (was ' . round($before / 1048576, 2) . ' MB). Orders, sarees, categories and banners were updated to the new files.'
                  : 'Nothing to compress — every photo is already as small as it gets.';
        log_activity('launch', 'store', null, $msg, 'admin');
        $_SESSION['admin_flash'] = [$n || function_exists('imagewebp') ? 'ok' : 'warn', function_exists('imagewebp') ? $msg : 'This server\'s PHP has no WebP image support (GD) — ask your host to enable it.'];
        redirect('admin/settings/launch.php#storage');
    }

    if ($do === 'clear_logs') {
        foreach (['mail.log', 'php-errors.log'] as $lf) { if (is_file($p = ROOT_PATH . '/logs/' . $lf)) { @file_put_contents($p, ''); } }
        db()->exec("DELETE FROM activity_log WHERE ref_type IS NULL OR ref_type <> 'order'");
        $_SESSION['admin_flash'] = ['ok', 'Mail log, error log and the general activity log cleared.'];
        redirect('admin/settings/launch.php');
    }
}

/* ---------------- checks ---------------- */
$q   = fn($sql) => db()->query($sql)->fetchColumn();
$biz = business_info();
$rzp = require ROOT_PATH . '/config/razorpay-config.php';
$isLiveKey   = strpos((string)$rzp['key_id'], 'rzp_live_') === 0;
$admin       = current_admin();
$weakAdmins  = array_column(array_filter(db()->query("SELECT email, password_hash FROM admin_users WHERE status = 'active'")->fetchAll(),
    fn($a) => password_verify('admin123', (string)$a['password_hash'])), 'email');
$pendingDb   = db_pending_migrations();
$fixedSite   = configured_origin();
$lost        = lost_uploads();
$lostNames   = array_merge(array_values($lost['sarees']), $lost['categories'], $lost['banners']);
$dbUser      = (string)($GLOBALS['DB_USER'] ?? '');
$dbPass      = (string)($GLOBALS['DB_PASS'] ?? '');
$demoCount   = (int)$q("SELECT COUNT(*) FROM products WHERE sku LIKE 'DEMO-%' AND status <> 'inactive'");
$noPhoto     = (int)$q("SELECT COUNT(*) FROM products p WHERE p.status IN ('active','out_of_stock') AND NOT EXISTS (SELECT 1 FROM product_images i WHERE i.product_id = p.id)");
$oddPrice    = db()->query("SELECT id, name, selling_price FROM products WHERE status IN ('active','out_of_stock') AND (selling_price > 300000 OR selling_price < 100) LIMIT 5")->fetchAll();
$orderCount  = (int)$q("SELECT COUNT(*) FROM orders");
$catNoPhoto  = (int)$q("SELECT COUNT(*) FROM categories WHERE status = 'active' AND (image_url IS NULL OR image_url = '' OR image_url LIKE 'assets/images/demo/%')");
$liveCodes   = db()->query("SELECT code FROM coupons WHERE status = 'active' AND (ends_at IS NULL OR ends_at > NOW())")->fetchAll(PDO::FETCH_COLUMN);
$lastRun     = (int)get_setting('automation_last_run', '0');
$lastBackup  = (string)get_setting('last_backup_at', '');
$mailLogSize = is_file(ROOT_PATH . '/logs/mail.log') ? filesize(ROOT_PATH . '/logs/mail.log') : 0;
$onLive      = APP_ENV === 'production';
$upBytes     = folder_bytes(ROOT_PATH . '/assets/uploads');
$logBytes    = folder_bytes(ROOT_PATH . '/logs');
[$unusedFiles, $unusedBytes] = unused_uploads();
$photoCount  = (int)$q("SELECT COUNT(*) FROM product_images WHERE image_url LIKE 'assets/uploads/%'");
$mb = fn($b) => $b >= 1048576 ? round($b / 1048576, 1) . ' MB' : max(1, round($b / 1024)) . ' KB';
// Older JPG/PNG uploads that haven't been compressed to WebP yet (excluding unused ones, which are deleted instead)
$oldPhotos = array_values(array_filter(
    glob(ROOT_PATH . '/assets/uploads/{products,categories,banners}/*.{jpg,jpeg,png,JPG,JPEG,PNG}', GLOB_BRACE) ?: [],
    fn($f) => !in_array(substr($f, strlen(ROOT_PATH) + 1), $unusedFiles, true)
));
$oldBytes = array_sum(array_map('filesize', $oldPhotos));
$canCompress = function_exists('imagewebp');
$preset = image_preset(); $presetLabel = image_presets()[$preset['key']]['label'];

$C = function (string $state, string $title, string $detail, string $fix = '', string $link = '', string $linkLabel = '') {
    return compact('state', 'title', 'detail', 'fix', 'link', 'linkLabel');
};
[$upAll, $upCopied] = uploads_copied();
$spareName  = basename(uploads_spare_dir());
$photosKept = match (true) {
    $spareName === '' && !$onLive => $C('info', 'Photos are safe during updates', 'Checked on the live server: every uploaded photo is also copied to a folder outside the website there, so putting a new version online can\'t delete it.'),
    $spareName === ''     => $C('warn', 'Photos are safe during updates', 'There is no spare copy of the photos, so emptying the website folder during an update would delete them.',
        (UPLOADS_COPY === false ? 'The spare copy is switched off in config/environment.php (uploads_copy); set it to \'auto\'.'
                                : 'The website can\'t write to the folder above public_html. Ask your hosting support to allow it, or name another folder in config/environment.php (uploads_copy).')
        . ' Until then, download assets/uploads in the File Manager after you add photos.'),
    $upCopied < $upAll    => $C('warn', 'Photos are safe during updates', "{$upCopied} of {$upAll} uploaded files are copied to \"{$spareName}\" so far. The rest follow by themselves within about 10 minutes.", 'If this number stops growing, check the free space on your hosting.'),
    default               => $C('ok', 'Photos are safe during updates', $upAll ? ($upAll === 1 ? 'The uploaded file has' : "All {$upAll} uploaded files have") . " a spare copy in \"{$spareName}\", outside the website folder. If an update empties the website folder, they come back by themselves." : 'Every photo you upload is also copied outside the website folder.'),
};
$sections = [
    'Security' => [
        $onLive ? ($onLive && APP_HTTPS ? $C('ok', 'Secure connection (HTTPS)', 'The store is served over HTTPS.')
                                         : $C('bad', 'Secure connection (HTTPS)', 'The live site is not on HTTPS yet.', 'Turn on the free SSL certificate in your hosting panel (often called AutoSSL or Let\'s Encrypt). The site then redirects to https automatically.'))
                : $C('info', 'Secure connection (HTTPS)', 'Checked on the live server. Every http:// visit is redirected to https:// automatically there.', 'When you buy hosting, make sure the free SSL certificate is switched on.'),
        $C(APP_DEBUG ? ($onLive ? 'bad' : 'info') : 'ok', 'Technical errors hidden from visitors',
            APP_DEBUG ? 'Errors are shown on screen — fine on your computer.' : 'Errors are hidden from visitors and written to logs/php-errors.log.',
            APP_DEBUG && $onLive ? 'Set \'mode\' => \'auto\' (or \'production\') in config/environment.php.' : 'This switches automatically on the live server (config/environment.php → mode: auto).'),
        $C($pendingDb ? 'bad' : 'ok', 'Database up to date', $pendingDb ? count($pendingDb) . ' update(s) waiting: ' . implode(', ', $pendingDb) : 'The database matches the website files.', $pendingDb ? 'Press "Update database" at the top of this page.' : ''),
        $C(admin_setup_open() ? ($onLive ? 'bad' : 'warn') : 'ok', 'One-time admin setup closed', admin_setup_open() ? 'The setup page (admin/setup.php) has not been used yet.' . ($onLive ? ' It asks for a code from your hosting files, but close it all the same.' : '') : 'The setup page can\'t be used again.', admin_setup_open() ? 'Change your admin password once in My account — that closes it.' : '', 'admin/settings/account.php', 'My account'),
        $onLive ? $C($fixedSite === '' ? 'bad' : ($fixedSite === request_origin() ? 'ok' : 'warn'), 'Website address fixed', $fixedSite === '' ? 'Not set — links in password-reset emails could be forged.' : 'Emails and Google links use ' . $fixedSite . ($fixedSite === request_origin() ? '.' : ', but you are on ' . request_origin() . ' now.'), 'Enter your real domain under Website address.', 'admin/settings/website-settings.php', 'Website settings')
                : $C('info', 'Website address fixed', 'Checked on the live server (it fills itself in when you first open the admin panel there).'),
        $C($weakAdmins ? 'bad' : 'ok', 'Admin password changed', $weakAdmins ? 'Still using the default password "admin123": ' . implode(', ', $weakAdmins) . ' — anyone could open this panel.' : 'The default password is no longer in use.', $weakAdmins ? 'Choose a strong password (12+ characters).' : '', 'admin/settings/account.php', 'My account'),
        $C(($dbUser === 'root' || strlen($dbPass) < 10) ? ($onLive ? 'bad' : 'warn') : 'ok', 'Database login',
            $dbUser === 'root' ? 'The site connects to MySQL as "root" with a short password.' : 'The site uses its own database user.',
            'On your hosting, create a database + user with a long random password (the hosting panel does this), then put them in config/db.php.'),
        $C(is_file(ROOT_PATH . '/assets/uploads/.htaccess') ? 'ok' : 'bad', 'Uploaded files can\'t run as code', 'assets/uploads blocks scripts; internal folders (config, includes, logs, database) are closed to the web.'),
        $C(get_setting('shiprocket_webhook_token', '') !== '' || !sr_configured() ? 'ok' : 'warn', 'Courier webhook protected', 'Courier updates are accepted only with the secret token.', '', 'admin/settings/shipping-settings.php', 'Shipping settings'),
    ],
    'Payments & email' => [
        $C(mail_ready() ? 'ok' : 'bad', 'Emails are actually sent', mail_ready() ? 'Order, account and refund emails go out through Gmail.' : 'Emails are only written to a log file — customers get no order confirmations, password resets or refund mails.', mail_ready() ? '' : 'Add a Gmail address and its 16-letter App Password in Settings → Email, then send yourself a test email.', 'admin/settings/email.php', 'Email settings'),
        $C(razorpay_ready() ? ($isLiveKey ? 'ok' : 'warn') : 'warn', 'Online payments (Razorpay)',
            razorpay_ready() ? ($isLiveKey ? 'Live Razorpay keys are in place.' : 'TEST keys are in place — real customers can\'t pay yet.') : 'No Razorpay keys — customers can\'t order yet (the store is prepaid only).',
            $isLiveKey ? '' : 'Activate your Razorpay account (needs the policy pages, business details and bank account), then put the rzp_live_ keys in config/razorpay-config.local.php on the server. In the Razorpay dashboard also switch on Settings → Payment capture → Automatic.', 'admin/settings/payment-settings.php', 'Payment settings'),
        razorpay_ready() ? $C(($rzp['webhook_secret'] ?? '') !== '' && stripos((string)$rzp['webhook_secret'], 'YOUR') === false ? 'ok' : 'bad', 'Razorpay webhook secret', 'Confirms payments even if a customer closes the tab after paying.', 'Razorpay dashboard → Webhooks → add ' . abs_url('payment/razorpay-webhook.php') . ' (events: payment.captured, payment.failed, refund.processed) and copy its secret into config/razorpay-config.php.')
                         : $C('info', 'Razorpay webhook', 'Set this up when you add Razorpay keys.', 'Webhook URL: ' . abs_url('payment/razorpay-webhook.php')),
        $C(cod_enabled() || online_payment_enabled() ? 'ok' : 'bad', 'Customers can pay', 'Checkout offers: ' . (implode(' + ', array_filter([online_payment_enabled() ? 'online payment' : '', cod_enabled() ? 'Cash on Delivery' : ''])) ?: 'nothing') . '.'),
    ],
    'Business details & legal' => [
        $C($biz['legal_name'] !== '' ? 'ok' : 'bad', 'Registered business name', $biz['legal_name'] ?: 'Not set — required on the Contact page and Terms.', '', 'admin/settings/website-settings.php', 'Website settings'),
        $C($biz['address'] !== '' ? 'ok' : 'bad', 'Business address', $biz['address'] ? 'Shown on Contact, invoices and policies.' : 'Not set — Indian e-commerce rules and Razorpay require a full address.', '', 'admin/settings/website-settings.php', 'Website settings'),
        $C($biz['phone'] !== '' ? 'ok' : 'bad', 'Customer care phone', $biz['phone'] ?: 'Not set.', '', 'admin/settings/website-settings.php', 'Website settings'),
        $C($biz['grievance'] !== '' ? 'ok' : 'bad', 'Grievance officer', $biz['grievance'] ? $biz['grievance'] . ' · ' . $biz['grievance_email'] : 'Not set — required by the Consumer Protection (E-Commerce) Rules.', '', 'admin/settings/website-settings.php', 'Website settings'),
        $C($biz['city'] !== '' ? 'ok' : 'warn', 'City for legal disputes', $biz['city'] ?: 'Not set — Terms say "our registered place of business".', '', 'admin/settings/website-settings.php', 'Website settings'),
        $C($biz['email'] !== '' && $biz['email'] !== 'support@angresham.com' ? 'ok' : 'warn', 'Support email', ($biz['email'] ?: 'Not set') . ($biz['email'] === 'support@angresham.com' ? ' — the sample address. Use one you actually read (and own the domain of).' : ''), '', 'admin/settings/website-settings.php', 'Website settings'),
        $C($biz['gstin'] === '' ? 'info' : (gst_default_hsn() !== '' && gst_default_rate() !== null ? 'ok' : 'warn'), 'GST on invoices', $biz['gstin'] === '' ? 'No GSTIN, so invoices are titled "Invoice".' : (gst_default_hsn() !== '' && gst_default_rate() !== null ? 'Tax invoices with HSN ' . gst_default_hsn() . ' and ' . gst_default_rate() . '% GST.' : 'GSTIN saved, but no usual HSN code and rate: invoices stay plain until you add them.'), 'Ask your CA for the HSN code and rate, then enter them under Invoice details.', 'admin/settings/website-settings.php', 'Website settings'),
        $C($biz['gstin'] !== '' ? 'ok' : 'info', 'GSTIN', $biz['gstin'] ?: 'Not set — needed on invoices once you are GST-registered (required for most online sellers).', '', 'admin/settings/website-settings.php', 'Website settings'),
        $C(whatsapp_configured() ? 'ok' : 'warn', 'WhatsApp number', whatsapp_configured() ? 'WhatsApp help buttons are live.' : 'Placeholder number — WhatsApp buttons are hidden.', '', 'admin/settings/website-settings.php', 'Website settings'),
        $C('ok', 'Policy pages', 'Privacy, Terms, Cancellation & Returns, Shipping, Contact, About and FAQ are published and fill in your details automatically.', 'Read them once and adjust anything that doesn\'t match how you work. (They are a strong template, not legal advice.)', 'legal/privacy-policy.php', 'Open'),
    ],
    'Catalogue & data' => [
        $C($demoCount ? 'bad' : 'ok', 'Demo sarees removed', $demoCount ? "{$demoCount} demo sarees (SKU DEMO-…) are still live on the store." : 'No demo sarees are showing.', $demoCount ? 'Add your own sarees, then use "Remove demo sarees" below.' : ''),
        $C($noPhoto ? 'warn' : 'ok', 'Every saree has a photo', $noPhoto ? "{$noPhoto} live saree" . ($noPhoto === 1 ? ' has' : 's have') . ' no photo (they show a placeholder).' : 'All live sarees have photos.', '', 'admin/products/manage-products.php', 'Products'),
        $C($lost['files'] ? 'bad' : 'ok', 'Photo files are on the server',
            $lost['files'] ? $lost['files'] . ' photo file' . ($lost['files'] === 1 ? ' is' : 's are') . ' missing, used by ' . lost_uploads_text($lost) . ': ' . implode(', ', array_slice($lostNames, 0, 6)) . (count($lostNames) > 6 ? ' and ' . (count($lostNames) - 6) . ' more' : '') . '. Customers see a placeholder there.'
                           : 'Every saree, category and banner photo is in place.',
            $onLive ? 'Bring them back from your hosting backup. In Hostinger: Websites → Manage → Backups → Files backups → a date before they went missing → Show files → open domains, your domain, public_html, assets → select only "uploads" → Restore files. Or add the photos again on each saree\'s edit page.'
                    : 'Copy the assets/uploads folder from the live site, or add the photos again on each saree\'s edit page.', 'admin/products/manage-products.php', 'Products'),
        $photosKept,
        $C($oddPrice ? 'warn' : 'ok', 'Prices look sensible', $oddPrice ? 'Check: ' . implode(', ', array_map(fn($p) => $p['name'] . ' (' . money($p['selling_price']) . ')', $oddPrice)) : 'No unusual prices found.', '', 'admin/products/manage-products.php', 'Products'),
        $C($catNoPhoto ? 'warn' : 'ok', 'Category photos', $catNoPhoto ? "{$catNoPhoto} categor" . ($catNoPhoto === 1 ? 'y uses' : 'ies use') . ' a demo or empty photo on the homepage.' : 'All categories have their own photo.', '', 'admin/categories/manage-categories.php', 'Categories'),
        $C($orderCount ? 'warn' : 'ok', 'Test orders cleared', $orderCount ? "{$orderCount} order" . ($orderCount === 1 ? '' : 's') . ' in the system. If these were tests, delete them before launch so reports start clean.' : 'No orders yet — a clean start.'),
        $C($liveCodes ? 'info' : 'ok', 'Promo codes', $liveCodes ? 'Live codes: ' . implode(', ', $liveCodes) . ' — the newest is advertised on the homepage. Keep only real offers.' : 'No live promo codes.', '', 'admin/coupons/index.php', 'Promo codes'),
        $C($mailLogSize > 0 ? 'info' : 'ok', 'Logs cleared', $mailLogSize > 0 ? 'The mail log holds ' . round($mailLogSize / 1024) . ' KB of test emails (including account links). Clear it before launch.' : 'Logs are empty.'),
    ],
    'Running smoothly' => [
        $C($lastRun > time() - 3600 ? 'ok' : 'warn', 'Automation running', $lastRun ? 'Last ran ' . date('d M, h:i A', $lastRun) . '.' : 'Not run yet.', 'For round-the-clock reliability add a scheduled task / cron job (see Automation).', 'admin/settings/automation.php', 'Automation'),
        $C($lastBackup && strtotime($lastBackup) > time() - 7 * 86400 ? 'ok' : 'warn', 'Backups', $lastBackup ? 'Last backup downloaded ' . date('d M Y, h:i A', strtotime($lastBackup)) . '.' : 'No backup downloaded yet.', 'Download one before launch and weekly after (and turn on your host\'s automatic backups).'),
        $C($canCompress ? 'ok' : ($onLive ? 'warn' : 'info'), 'Photo compression',
            $canCompress ? "Every upload is shrunk in the browser and again on the server, saved as WebP, location data removed — setting: {$presetLabel} ({$preset['max']} px)."
                         : 'Photos are compressed in your browser before upload, but PHP\'s image library (GD with WebP) is off, so the server can\'t shrink photos that arrive big.',
            'On the live host GD is usually on. Locally: XAMPP → Config → php.ini → remove the ";" before "extension=gd", restart Apache.', 'admin/settings/website-settings.php#photos', 'Photo settings'),
        $C($unusedFiles || ($oldPhotos && $canCompress) ? 'warn' : 'ok', 'Storage', 'Photos: ' . $mb($upBytes) . " ({$photoCount} product photos" . ($photoCount ? ', about ' . $mb((int)($upBytes / max(1, $photoCount))) . ' each' : '') . ') · logs: ' . $mb($logBytes)
            . ($unusedFiles ? ' · ' . count($unusedFiles) . ' unused photo' . (count($unusedFiles) === 1 ? '' : 's') . ' (' . $mb($unusedBytes) . ') nothing points to' : ' · no unused photos')
            . ($oldPhotos ? ' · ' . count($oldPhotos) . ' older photo' . (count($oldPhotos) === 1 ? '' : 's') . ' (' . $mb($oldBytes) . ') not yet compressed.' : '.'),
            'Use "Compress older photos" and "Delete unused photos" below. Logs trim themselves automatically; photos of deleted sarees are kept only if a past order shows them.'),
        $C(sr_active() ? 'ok' : 'info', 'Courier (Shiprocket)', sr_active() ? 'Shipments are booked and tracked automatically.' : 'Manual mode — you add courier & AWB numbers yourself (or upload the courier CSV).', 'Optional: add Shiprocket details in config/shiprocket-config.php.'),
        $C('info', 'Google Search', 'Submit ' . abs_url('sitemap.xml') . ' in Google Search Console after launch so your sarees appear in Google.'),
    ],
];
$counts = ['bad' => 0, 'warn' => 0, 'ok' => 0, 'info' => 0];
foreach ($sections as $items) { foreach ($items as $it) { $counts[$it['state']]++; } }
$total = $counts['bad'] + $counts['warn'] + $counts['ok'];
$pct   = $total ? (int)round($counts['ok'] / $total * 100) : 0;

$admin_title      = 'Launch checklist';
$admin_active     = 'launch';
$admin_subtitle   = 'Everything that must be right before real customers arrive — checked live, with how to fix each item.';
$admin_breadcrumb = [['Dashboard', url('admin/dashboard.php')], ['Settings', url('admin/settings/website-settings.php')], ['Launch checklist', null]];
require_once ROOT_PATH . '/includes/admin-header.php';
$ic = ['ok' => 'check', 'warn' => 'alert', 'bad' => 'x', 'info' => 'sparkle'];
?>
<div class="launch-hero panel">
    <div class="lh-ring" style="--p:<?= $pct ?>"><span><?= $pct ?>%</span></div>
    <div class="lh-text">
        <b><?= $counts['bad'] ? $counts['bad'] . ' must-fix item' . ($counts['bad'] === 1 ? '' : 's') . ' before launch' : ($counts['warn'] ? 'Almost ready — ' . $counts['warn'] . ' item' . ($counts['warn'] === 1 ? '' : 's') . ' to review' : 'Ready to launch') ?></b>
        <span><span class="badge bad no-dot"><?= $counts['bad'] ?> must fix</span> <span class="badge warn no-dot"><?= $counts['warn'] ?> to review</span> <span class="badge ok no-dot"><?= $counts['ok'] ?> done</span> · checked just now<?= $onLive ? ' on the live server' : ' on your computer — some items are only checked on the live server' ?></span>
    </div>
</div>

<div class="form-2col">
    <div class="col-left">
        <?php foreach ($sections as $title => $items): ?>
            <section class="panel">
                <div class="panel-head"><h3><?= e($title) ?></h3></div>
                <ul class="check-list">
                    <?php foreach ($items as $it): ?>
                        <li class="ck <?= $it['state'] ?>" id="ck-<?= e(trim(preg_replace('/[^a-z0-9]+/', '-', strtolower($it['title'])), '-')) ?>">
                            <span class="ck-ic"><?= aico($ic[$it['state']], 15) ?></span>
                            <div class="ck-body">
                                <b><?= e($it['title']) ?></b>
                                <span><?= e($it['detail']) ?></span>
                                <?php if ($it['fix'] && $it['state'] !== 'ok'): ?><em><?= e($it['fix']) ?></em><?php endif; ?>
                            </div>
                            <?php if ($it['link'] && $it['state'] !== 'ok'): ?><a class="btn btn-ghost btn-sm" href="<?= url($it['link']) ?>"<?= strpos($it['link'], 'legal/') === 0 ? ' target="_blank" rel="noopener"' : '' ?>><?= e($it['linkLabel']) ?> <?= aico('arrow', 14) ?></a><?php endif; ?>
                        </li>
                    <?php endforeach; ?>
                </ul>
            </section>
        <?php endforeach; ?>
    </div>

    <div class="col-right">
        <section class="panel">
            <div class="panel-head"><h3><?= aico('download') ?> Backup</h3></div>
            <p class="muted-text">A complete copy of the database — sarees, orders, customers, settings — as one .sql file. Keep it somewhere safe (not on the website).</p>
            <form method="post" style="margin-top:12px;"><?= csrf_field() ?><input type="hidden" name="do" value="backup"><button class="btn btn-primary"><?= aico('download', 16) ?> Download backup now</button></form>
            <p class="hint">Photos are not in this file. Download the assets/uploads folder from your hosting's File Manager now and then too.</p>
            <?php require_once ROOT_PATH . '/includes/backup.php'; $saved = backup_files(); ?>
            <h4 style="margin:16px 0 6px;font-size:14px;">Nightly automatic backups</h4>
            <?php if (!auto_on('auto_backup')): ?>
                <p class="hint">Turned off in Settings → Automation.</p>
            <?php elseif (!$saved): ?>
                <p class="hint">The first one is made tonight (after 2 AM, when the store's automatic jobs next run). The last <?= BACKUP_KEEP ?> are kept on the server, out of the web's reach — still download one now and then, because a server problem can take them too.</p>
            <?php else: ?>
                <ul class="plain-list" style="list-style:none;padding:0;margin:0;display:grid;gap:6px;">
                    <?php foreach ($saved as $b): ?>
                        <li style="display:flex;justify-content:space-between;align-items:center;gap:8px;font-size:13px;">
                            <span><?= e(date('d M Y, h:i A', $b['time'])) ?> · <?= e(number_format($b['size'] / 1048576, 1)) ?> MB</span>
                            <form method="post"><?= csrf_field() ?><input type="hidden" name="do" value="saved_backup"><input type="hidden" name="file" value="<?= e($b['name']) ?>"><button class="btn btn-ghost btn-sm"><?= aico('download', 14) ?> Download</button></form>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </section>
        <?php $liveSince = (string)get_setting('store_launched', ''); ?>
        <section class="panel">
            <div class="panel-head"><h3><?= aico('lock') ?> Store status</h3></div>
            <?php if ($liveSince !== ''): ?>
                <p class="muted-text"><span class="badge ok no-dot">Live</span> since <?= e(date('d M Y', strtotime($liveSince))) ?>. Deleting test orders and removing demo sarees is locked, so real orders are safe.</p>
                <form method="post" style="margin-top:12px;" data-confirm="Unlock the clean-up tools? While unlocked, one click can delete every order in the store. Only do this if you are sure there are no real orders."><?= csrf_field() ?><input type="hidden" name="do" value="unlock_tools"><button class="btn btn-ghost btn-sm"><?= aico('lock', 14) ?> Unlock clean-up tools</button></form>
            <?php else: ?>
                <p class="muted-text">Testing mode — the clean-up tools below can delete test orders and demo sarees. When real customers start ordering, mark the store as live and those tools lock for good.</p>
                <form method="post" style="margin-top:12px;" data-confirm="Mark the store as live? Deleting test orders and removing demo sarees will be locked so real orders stay safe."><?= csrf_field() ?><input type="hidden" name="do" value="mark_live"><button class="btn btn-primary"><?= aico('check', 16) ?> Mark the store as live</button></form>
            <?php endif; ?>
        </section>
        <section class="panel" id="storage">
            <div class="panel-head"><h3><?= aico('sparkle') ?> <?= $liveSince !== '' ? 'Storage clean-up' : 'Clean-up before launch' ?></h3></div>
            <div class="cleanup">
                <form method="post" data-confirm="Compress <?= count($oldPhotos) ?> older photo(s) to WebP? They look the same on the store but take far less space. Download a backup first if you want to keep the originals."><?= csrf_field() ?><input type="hidden" name="do" value="compress_photos">
                    <b>Compress older photos</b><small><?= count($oldPhotos) ?> JPG/PNG file<?= count($oldPhotos) === 1 ? '' : 's' ?> · <?= $mb($oldBytes) ?></small><button class="btn btn-outline btn-sm" <?= $oldPhotos && $canCompress ? '' : 'disabled' ?>>Compress</button></form>
                <?php if ($liveSince === ''): ?>
                <form method="post" data-confirm="Remove all <?= $demoCount ?> demo sarees and their demo photos? Your own sarees are not touched."><?= csrf_field() ?><input type="hidden" name="do" value="remove_demo">
                    <b>Remove demo sarees</b><small><?= $demoCount ?> showing · your own sarees stay</small><button class="btn btn-outline btn-sm" <?= $demoCount ? '' : 'disabled' ?>>Remove</button></form>
                <form method="post" data-confirm="Delete ALL <?= $orderCount ?> orders (with their payments, shipments and refunds) and the test reviews? Only do this before real customers have ordered. This cannot be undone."><?= csrf_field() ?><input type="hidden" name="do" value="delete_orders">
                    <b>Delete test orders</b><small><?= $orderCount ?> order<?= $orderCount === 1 ? '' : 's' ?> · stock is put back</small><button class="btn btn-danger btn-sm" <?= $orderCount ? '' : 'disabled' ?>>Delete</button></form>
                <?php endif; ?>
                <form method="post" data-confirm="Delete <?= count($unusedFiles) ?> photo file(s) that no saree, category, banner or order uses?"><?= csrf_field() ?><input type="hidden" name="do" value="clean_uploads">
                    <b>Delete unused photos</b><small><?= count($unusedFiles) ?> file<?= count($unusedFiles) === 1 ? '' : 's' ?> · <?= $mb($unusedBytes) ?></small><button class="btn btn-outline btn-sm" <?= $unusedFiles ? '' : 'disabled' ?>>Delete</button></form>
                <form method="post" data-confirm="Clear the mail log, error log and general activity log?"><?= csrf_field() ?><input type="hidden" name="do" value="clear_logs">
                    <b>Clear test logs</b><small>Mail log (<?= round($mailLogSize / 1024) ?> KB) &amp; activity</small><button class="btn btn-outline btn-sm">Clear</button></form>
            </div>
            <p class="hint">Download a backup first — clean-up can't be undone.</p>
        </section>
        <section class="panel">
            <div class="panel-head"><h3><?= aico('store') ?> Going live — the steps</h3></div>
            <ol class="sc-steps">
                <li>Buy a domain and hosting with PHP 8.1+, MySQL and free SSL.</li>
                <li>Upload this folder (without <code>.claude</code> / <code>.vscode</code>), create the database and import a backup.</li>
                <li>Put the hosting database details in <code>config/db.local.php</code> (server only).</li>
                <li>Open the admin panel, press <b>Update database</b> if asked, then set up email in <b>Settings → Email</b> and Razorpay keys in <code>config/razorpay-config.local.php</code>.</li>
                <li>Open this page on the live site and clear every red item.</li>
                <li>Place one real online order yourself, check the emails arrive, then cancel it (the money comes back by itself).</li>
                <li>Delete the test orders and demo sarees, then press <b>Mark the store as live</b> — the delete tools lock so real orders stay safe.</li>
                <li>Later updates: replace only the changed code files. Never empty the website folder first — your photos (<code>assets/uploads</code>) and passwords (<code>config/*.local.php</code>) live only on the server.</li>
            </ol>
        </section>
    </div>
</div>
<?php require_once ROOT_PATH . '/includes/admin-footer.php'; ?>
