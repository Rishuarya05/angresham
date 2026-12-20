<?php
/**
 * AngResham — Admin layout header (sidebar shell + topbar + page head).
 * Protects every admin page. A page defines, before including this:
 *   $admin_title     (string)  page H1
 *   $admin_active    (string)  nav key to highlight
 *   $admin_subtitle  (string, optional)
 *   $admin_breadcrumb(array,  optional) list of [label, url|null]
 *   $admin_actions   (string, optional) raw HTML for header buttons
 *   $admin_hide_pagehead (bool, optional) suppress the default page head
 * One-time messages: set $_SESSION['admin_flash'] = ['ok'|'bad'|'warn', 'text'] before a redirect.
 */
require_once ROOT_PATH . '/includes/auth.php';
require_once ROOT_PATH . '/includes/admin-ui.php';
require_admin();

$admin = current_admin();
remember_site_origin();   // live site: fixes the address used in emails and Google links (once)
$admin_title  = $admin_title ?? 'Dashboard';
$admin_active = $admin_active ?? '';
$adminName    = $admin['full_name'] ?? 'Admin';
$adminEmail   = $admin['email'] ?? '';
$adminInitial = strtoupper(mb_substr($adminName, 0, 1));
$adminFlash   = $_SESSION['admin_flash'] ?? null;
unset($_SESSION['admin_flash']);

// Sidebar counters (tolerate older databases without these tables)
$adminCount = function (string $sql): int {
    try { return (int)db()->query($sql)->fetchColumn(); } catch (Throwable $e) { return 0; }
};
$newEnquiries   = $adminCount("SELECT COUNT(*) FROM contact_messages WHERE status = 'new'");
$pendingReviews = $adminCount("SELECT COUNT(*) FROM product_reviews WHERE status = 'pending'");
$openReturns    = $adminCount("SELECT COUNT(*) FROM refund_requests WHERE status IN ('requested','approved')");
$toShip         = $adminCount("SELECT COUNT(*) FROM orders o WHERE o.order_status IN ('confirmed','processing') AND NOT EXISTS (SELECT 1 FROM shipments s WHERE s.order_id = o.id)");
$navCounts      = ['enquiries' => $newEnquiries, 'reviews' => $pendingReviews, 'returns' => $openReturns, 'orders' => $toShip];
$attentionTotal = $newEnquiries + $pendingReviews + $openReturns + $toShip;

// Launch checklist shown on the dashboard and settings until real credentials are in place
$dbPending = [];
try { require_once ROOT_PATH . '/includes/migrations.php'; $dbPending = db_pending_migrations(); } catch (Throwable $e) {}
$setupTodo = [];
if (in_array($admin_active, ['dashboard', 'settings'], true)) {
    if (!razorpay_ready())      { $setupTodo[] = 'Add live Razorpay keys in <code>config/razorpay-config.php</code> — until then customers cannot place orders (the store is prepaid only — no Cash on Delivery).'; }
    if (!mail_ready())          { $setupTodo[] = 'Switch on email (Gmail) in <code>config/mail-config.php</code> — account, password-reset and order emails are only written to <code>logs/mail.log</code> for now.'; }
    if (!whatsapp_configured()) { $setupTodo[] = 'Add your WhatsApp number in <a href="' . url('admin/settings/website-settings.php') . '">Settings → Website</a> — WhatsApp buttons stay hidden until then.'; }
    if (password_verify('admin123', (string)($admin['password_hash'] ?? ''))) { $setupTodo[] = 'Change the default admin password in <a href="' . url('admin/settings/account.php') . '">Settings → My account</a>.'; }
}

// Photos that vanished from the server (an update that emptied the website folder, for example)
$lostUp = null;
if (in_array($admin_active, ['dashboard', 'products', 'categories', 'banners'], true)) {
    try { $lostUp = lost_uploads(); } catch (Throwable $e) {}
}

$navGroups = [
    'Overview'  => ['dashboard' => ['Dashboard', 'admin/dashboard.php']],
    'Catalogue' => [
        'products'   => ['Products', 'admin/products/manage-products.php'],
        'add'        => ['Add saree', 'admin/products/add-product.php'],
        'categories' => ['Categories', 'admin/categories/manage-categories.php'],
    ],
    'Sales' => [
        'orders'    => ['Orders', 'admin/orders/manage-orders.php'],
        'payments'  => ['Payments', 'admin/payments/manage-payments.php'],
        'shipments' => ['Shipments', 'admin/shipments/manage-shipments.php'],
        'returns'   => ['Returns & refunds', 'admin/returns/index.php'],
    ],
    'Customers' => [
        'customers' => ['Customers', 'admin/customers/manage-customers.php'],
        'reviews'   => ['Reviews', 'admin/reviews/index.php'],
        'enquiries' => ['Enquiries', 'admin/enquiries/index.php'],
    ],
    'Marketing' => [
        'banners'     => ['Banners', 'admin/banners/manage-banners.php'],
        'homepage'    => ['Homepage sections', 'admin/homepage/index.php'],
        'coupons'     => ['Promo codes', 'admin/coupons/index.php'],
        'subscribers' => ['Subscribers', 'admin/subscribers/index.php'],
    ],
    'Store' => [
        'launch'     => ['Launch checklist', 'admin/settings/launch.php'],
        'automation' => ['Automation', 'admin/settings/automation.php'],
        'settings'   => ['Settings', 'admin/settings/website-settings.php'],
    ],
];
// One line per section — shown in the search palette and as tooltips on the collapsed menu.
$navHints = [
    'dashboard' => 'Today at a glance — sales, orders to ship, what needs you',
    'products' => 'Edit, restock, hide or bulk-update sarees', 'add' => 'Publish a new saree with photos',
    'categories' => 'Shop-by-category circles and the Shop menu',
    'orders' => 'Pack, ship, print slips, cancel', 'payments' => 'Online and Cash-on-Delivery payments',
    'shipments' => 'Couriers, tracking numbers, delivery', 'returns' => 'Approve returns, mark refunds',
    'customers' => 'Profiles, order history, block / unblock', 'reviews' => 'Publish or reject customer reviews',
    'enquiries' => 'Messages from the Contact page', 'banners' => 'Homepage hero slides and offer band',
    'homepage' => 'Best Sellers, Occasion tiles, bridal edit, shop-the-video row',
    'coupons' => 'Discount codes for checkout', 'subscribers' => 'Newsletter list and CSV download',
    'automation' => 'Reminders, auto-cancel, stock alerts, activity log', 'launch' => 'Everything to finish before going live, plus backup', 'settings' => 'Store details, shipping, payment, password',
];

// Everything the search palette (Ctrl K) can jump to or do.
$cmdItems = [];
foreach ($navGroups as $group => $links) {
    foreach ($links as $key => [$label, $path]) {
        $cmdItems[] = ['group' => 'Go to', 'icon' => $key, 'title' => $label, 'sub' => $navHints[$key] ?? $group, 'url' => url($path)];
    }
}
$cmdAction = function (string $icon, string $title, string $sub, string $path, string $kw = '', bool $blank = false) use (&$cmdItems) {
    $cmdItems[] = ['group' => 'Actions', 'icon' => $icon, 'title' => $title, 'sub' => $sub, 'url' => preg_match('#^https?://#', $path) ? $path : url($path), 'kw' => $kw, 'blank' => $blank];
};
$cmdAction('add', 'Add a new saree', 'Details, photos, price, stock — then publish', 'admin/products/add-product.php', 'new product create upload listing');
$cmdAction('subscribers', 'Send a newsletter to subscribers', 'Subscribers → Send a letter', 'admin/subscribers/index.php', 'email letter mail campaign circle announce');
$cmdAction('invoice', 'Print packing slips for orders to ship', 'Every confirmed / packed order, one page each', 'admin/orders/print.php?type=slip&scope=to_ship', 'print label slip pack dispatch', true);
$cmdAction('orders', 'Orders waiting to be packed', 'Confirmed orders that haven\'t shipped', 'admin/orders/manage-orders.php?status=to_pack', 'to ship pending new');
$cmdAction('upload', 'Add tracking numbers in bulk (courier CSV)', 'order, courier, awb — marks them shipped', 'admin/shipments/manage-shipments.php#import', 'awb tracking import courier');
$cmdAction('upload', 'Update prices & stock from a spreadsheet', 'Export, edit in Excel, import back', 'admin/products/manage-products.php?import=1', 'csv excel bulk stock price import');
$cmdAction('download', 'Export orders to CSV', 'Opens in Excel / Google Sheets', 'admin/orders/export.php', 'download excel report');
$cmdAction('download', 'Export the catalogue to CSV', 'All sarees with price and stock', 'admin/products/export.php', 'download products excel');
$cmdAction('coupons', 'Create a promo code', 'It also appears in the homepage offer band', 'admin/coupons/index.php', 'discount sale offer coupon');
$cmdAction('banners', 'Change the homepage banner', 'Hero slides and the offer band', 'admin/banners/manage-banners.php', 'hero slider image');
$cmdAction('homepage', 'Choose the homepage Best Sellers', 'Homepage sections → Choose myself', 'admin/homepage/index.php#sec-best', 'featured best seller pick select manual');
$cmdAction('homepage', 'Choose the "Dressed for the Occasion" categories', 'Homepage sections', 'admin/homepage/index.php#sec-occasion', 'occasion tiles mosaic category');
$cmdAction('homepage', 'Choose the sarees in the bridal edit', '"For moments that become heirlooms"', 'admin/homepage/index.php#sec-bridal', 'bridal wedding heirlooms trousseau');
$cmdAction('homepage', 'Add a video to the homepage', 'Shop the video: a saree video with a Shop button', 'admin/homepage/videos.php', 'video reel instagram facebook youtube shop clip upload');
$cmdAction('categories', 'Add or edit a category', 'With its round photo for the homepage', 'admin/categories/manage-categories.php', 'collection');
$cmdAction('alert', 'Low-stock sarees', 'At or below your low-stock line', 'admin/products/manage-products.php?filter=low', 'restock inventory');
$cmdAction('products', 'Sold-out sarees', 'Showing "Notify me" on the store', 'admin/products/manage-products.php?filter=out', 'out of stock');
$cmdAction('reviews', 'Reviews waiting for approval', $pendingReviews . ' pending', 'admin/reviews/index.php', 'moderate publish');
$cmdAction('returns', 'Returns & refunds to handle', $openReturns . ' open', 'admin/returns/index.php', 'refund exchange');
$cmdAction('enquiries', 'New enquiries', $newEnquiries . ' unread', 'admin/enquiries/index.php?filter=new', 'messages contact');
$cmdAction('automation', 'Run automation now / see activity', 'Reminders, auto-cancel, alerts', 'admin/settings/automation.php', 'cron schedule log');
$cmdAction('shipments', 'Shipping charges & free-shipping limit', 'Settings → Shipping', 'admin/settings/shipping-settings.php', 'delivery fee return days');
$cmdAction('payments', 'Payment methods (COD / online)', 'Settings → Payment', 'admin/settings/payment-settings.php', 'razorpay cash on delivery');
$cmdAction('settings', 'WhatsApp, support email & social links', 'Settings → Website', 'admin/settings/website-settings.php', 'contact instagram facebook gst invoice address');
$cmdAction('download', 'Download a database backup', 'Launch checklist → Backup', 'admin/settings/launch.php', 'backup export save copy');
$cmdAction('bell', 'Set up store emails (Gmail) / send a test email', 'Settings → Email', 'admin/settings/email.php', 'smtp gmail app password mail forgot password reset not sending test');
$cmdAction('lock', 'Change admin password', 'Settings → My account', 'admin/settings/account.php', 'login email security');
$cmdAction('user', 'Sign in from the store login page', 'Settings → My account', 'admin/settings/account.php', 'admin login website profile customer page switch');
$cmdAction('store', 'View the store', 'Opens in a new tab', url(''), 'website shop', true);
$cmdAction('logout', 'Log out', '', logout_path('admin/logout.php'), 'sign out');
$cmdHelp = function (string $q, string $a, string $path, string $kw = '') use (&$cmdItems) {
    $cmdItems[] = ['group' => 'How do I…', 'icon' => 'sparkle', 'title' => $q, 'sub' => $a, 'url' => url($path), 'kw' => $kw];
};
$cmdHelp('How do I add a new saree?', 'Catalogue → Add saree → fill details, drop photos → Publish.', 'admin/products/add-product.php', 'product');
$cmdHelp('How do I make a saree come first in search?', 'Products → Edit → "Search keywords" → type the word customers search for → Save.', 'admin/products/manage-products.php', 'keyword keywords tag pin');
$cmdHelp('How do I ship orders?', 'Orders → "To pack" → tick orders → Create shipments → Packing slips → add courier & AWB.', 'admin/orders/manage-orders.php?status=to_pack', 'dispatch courier');
$cmdHelp('How do I add tracking numbers for many orders?', 'Shipments → "Add tracking numbers in bulk" → upload order, courier, awb CSV.', 'admin/shipments/manage-shipments.php#import', 'awb');
$cmdHelp('How do I mark an order delivered?', 'Open the order → "Next step: Mark delivered". COD becomes paid automatically.', 'admin/orders/manage-orders.php?status=shipped', 'complete');
$cmdHelp('How do I refund a customer?', 'Returns & refunds → Approve → refund (Razorpay button on the order, or bank/UPI for COD) → Mark refunded.', 'admin/returns/index.php', 'money back return');
$cmdHelp('How do I change stock or prices quickly?', 'Products → edit stock in the row, or tick sarees → Set / Add stock or Price ±%, or Import CSV.', 'admin/products/manage-products.php', 'inventory');
$cmdHelp('How do I hide a saree from the store?', 'Products → switch "On store" off (or tick many → Hide).', 'admin/products/manage-products.php', 'disable remove');
$cmdHelp('How do I run a sale?', 'Promo codes → create a code. It shows in the homepage offer band automatically.', 'admin/coupons/index.php', 'discount offer');
$cmdHelp('How do I change the homepage banner?', 'Banners → New banner → Homepage hero slider, add a photo and link.', 'admin/banners/manage-banners.php', 'hero');
$cmdHelp('How do I choose which sarees the homepage shows?', 'Homepage sections → pick "Choose myself" → search and add sarees → Save.', 'admin/homepage/index.php', 'best sellers featured bridal occasion');
$cmdHelp('How do I change shipping charges?', 'Settings → Shipping → free-shipping limit and charge.', 'admin/settings/shipping-settings.php', 'delivery');
$cmdHelp('What does the store do automatically?', 'Automation lists every automatic step and what it did.', 'admin/settings/automation.php', 'automatic reminders');

$pageIcon = $admin_active === 'add' ? 'add' : ($admin_active ?: 'dashboard');
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, minimum-scale=1, maximum-scale=1, user-scalable=no, viewport-fit=cover">
    <script src="<?= asset('js/no-zoom.js') ?>" defer></script>
    <script src="<?= asset('js/actions.js') ?>" defer></script>
    <meta name="theme-color" content="#3A0812">
    <meta name="robots" content="noindex, nofollow">
    <meta name="csrf" content="<?= e(csrf_token()) ?>">
    <title><?= e($admin_title) ?> — AngResham Admin</title>
    <link rel="stylesheet" href="<?= asset('css/fonts.css') ?>">
    <link rel="stylesheet" href="<?= asset('css/main.css') ?>">
    <link rel="stylesheet" href="<?= asset('css/admin.css') ?>">
    <script<?= csp_nonce_attr() ?>>window.AG_BASE = "<?= e(rtrim(BASE_URL, '/')) ?>"; window.AG_IMG = <?php $ip = image_preset(); echo json_encode(['max' => $ip['max'], 'q' => $ip['q'] / 100]); ?>; try { if (localStorage.getItem('ag_admin_rail') === '1' && matchMedia('(min-width:1100px)').matches) document.documentElement.classList.add('rail'); } catch (e) {}</script>
</head>
<body class="admin">
<a class="skip-link" href="#adminContent">Skip to content</a>
<aside class="admin-sidebar" id="adminSidebar" aria-label="Admin menu">
    <a class="admin-brand" href="<?= url('admin/dashboard.php') ?>">
        <svg class="lotus" viewBox="0 0 48 40" fill="currentColor" aria-hidden="true">
            <path d="M24 37c-9 0-17-6-19-15 5 1 9 4 12 9-3-7-2-15 4-22 6 7 7 15 4 22 3-5 7-8 12-9-2 9-8 15-13 15z" opacity=".45"/>
            <path d="M24 37c-5 0-9-5-9-13 0-6 3-12 9-17 6 5 9 11 9 17 0 8-4 13-9 13z"/>
        </svg>
        <span class="bt">
            <span class="bt-name">Ang<em>Resham</em></span>
            <span class="bt-sub">Atelier admin</span>
        </span>
    </a>

    <nav class="admin-nav">
        <?php foreach ($navGroups as $group => $links): ?>
            <span class="nav-label"><?= e($group) ?></span>
            <?php foreach ($links as $key => [$label, $path]): ?>
                <a href="<?= url($path) ?>" class="<?= $admin_active === $key ? 'active' : '' ?>"<?= $admin_active === $key ? ' aria-current="page"' : '' ?> data-tip="<?= e($label . ' — ' . ($navHints[$key] ?? '')) ?>">
                    <span class="ic"><?= aico($key === 'add' ? 'add' : $key, 19) ?></span>
                    <span class="lbl"><?= e($label) ?></span>
                    <?php if (!empty($navCounts[$key])): ?><span class="nav-count" title="<?= (int)$navCounts[$key] ?> need attention"><?= (int)$navCounts[$key] ?></span><?php endif; ?>
                </a>
            <?php endforeach; ?>
        <?php endforeach; ?>
    </nav>

    <div class="admin-side-foot">
        <a class="admin-store-link" href="<?= url('') ?>" target="_blank" rel="noopener"><?= aico('store', 17) ?><span>View store</span><?= aico('external', 13, 'ext') ?></a>
    </div>
</aside>
<div class="admin-overlay" id="adminOverlay"></div>

<div class="admin-main">
    <header class="admin-topbar">
        <button class="admin-burger" id="adminBurger" aria-label="Toggle menu" aria-controls="adminSidebar"><?= aico('menu', 20) ?></button>
        <button type="button" class="topbar-search" data-cmd-open aria-label="Search or jump to (Ctrl K)">
            <?= aico('search', 17) ?>
            <span class="ts-text">Search orders, sarees, customers — or type what you want to do</span>
            <kbd>Ctrl K</kbd>
        </button>
        <div class="topbar-right">
            <span class="topbar-date"><?= aico('calendar', 15) ?> <?= date('D, d M Y') ?></span>
            <details class="topbar-create">
                <summary class="btn btn-primary btn-sm"><?= aico('plus', 16) ?> <span>Create</span></summary>
                <div class="tc-menu">
                    <a href="<?= url('admin/products/add-product.php') ?>"><span class="tc-ic"><?= aico('add', 18) ?></span><span><b>New saree</b><small>Details, photos, price &amp; stock</small></span></a>
                    <a href="<?= url('admin/coupons/index.php') ?>"><span class="tc-ic"><?= aico('coupons', 18) ?></span><span><b>Promo code</b><small>A discount for checkout</small></span></a>
                    <a href="<?= url('admin/banners/manage-banners.php') ?>"><span class="tc-ic"><?= aico('banners', 18) ?></span><span><b>Homepage banner</b><small>Hero slide or offer band</small></span></a>
                    <a href="<?= url('admin/categories/manage-categories.php') ?>"><span class="tc-ic"><?= aico('categories', 18) ?></span><span><b>Category</b><small>With its round photo</small></span></a>
                    <a href="<?= url('admin/orders/print.php?type=slip&scope=to_ship') ?>" target="_blank" rel="noopener"><span class="tc-ic"><?= aico('invoice', 18) ?></span><span><b>Packing slips</b><small>For every order waiting to ship</small></span></a>
                </div>
            </details>
            <button type="button" class="topbar-icon" data-shortcuts aria-label="Help" data-tip="Help"><?= aico('sparkle', 18) ?></button>
            <a class="topbar-icon" href="<?= url('admin/dashboard.php#attention') ?>" title="<?= $attentionTotal ? $attentionTotal . ' things need you' : 'All caught up' ?>" aria-label="Notifications">
                <?= aico('bell', 19) ?><?php if ($attentionTotal): ?><span class="dot"><?= $attentionTotal > 9 ? '9+' : $attentionTotal ?></span><?php endif; ?>
            </a>
            <details class="topbar-user">
                <summary>
                    <span class="tu-avatar"><?= e($adminInitial) ?></span>
                    <span class="tu-meta"><span class="tu-name"><?= e($adminName) ?></span><span class="tu-role">Administrator</span></span>
                </summary>
                <div class="tu-menu">
                    <div class="tu-head"><b><?= e($adminName) ?></b><small><?= e($adminEmail) ?></small></div>
                    <a href="<?= url('admin/settings/account.php') ?>"><?= aico('user', 16) ?> My account</a>
                    <a href="<?= url('admin/settings/website-settings.php') ?>"><?= aico('settings', 16) ?> Settings</a>
                    <a href="<?= url('') ?>" target="_blank" rel="noopener"><?= aico('store', 16) ?> View store</a>
                    <a class="tu-out" href="<?= url(logout_path('admin/logout.php')) ?>"><?= aico('logout', 16) ?> Log out</a>
                </div>
            </details>
        </div>
    </header>
    <main class="admin-content" id="adminContent">
    <?php if (empty($admin_hide_pagehead)): ?>
        <div class="page-head">
            <div class="ph-left">
                <?php if (!empty($admin_breadcrumb)): ?>
                    <nav class="crumbs" aria-label="Breadcrumb">
                        <?php foreach ($admin_breadcrumb as $i => [$clabel, $curl]): ?>
                            <?php if ($i > 0): ?><span class="sep" aria-hidden="true">/</span><?php endif; ?>
                            <?php if ($curl): ?><a href="<?= e($curl) ?>"><?= e($clabel) ?></a>
                            <?php else: ?><span class="cur"><?= e($clabel) ?></span><?php endif; ?>
                        <?php endforeach; ?>
                    </nav>
                <?php endif; ?>
                <div class="ph-title-row">
                    <span class="ph-medal" aria-hidden="true"><?= aico($pageIcon, 22) ?></span>
                    <h1 class="page-title"><?= e($admin_title) ?></h1>
                </div>
                <?php if (!empty($admin_subtitle)): ?><p class="page-sub"><?= e($admin_subtitle) ?></p><?php endif; ?>
            </div>
            <?php if (!empty($admin_actions)): ?><div class="ph-actions"><?= $admin_actions ?></div><?php endif; ?>
        </div>
    <?php endif; ?>
    <?php if (!empty($admin_help)): ?>
        <details class="page-help" data-help-key="<?= e($admin_active) ?>">
            <summary><span class="phl-ic"><?= aico('sparkle', 16) ?></span> What you can do here <span class="phl-hint">· press <kbd>Ctrl K</kbd> to search anything</span></summary>
            <ul class="phl-list">
                <?php foreach ($admin_help as [$hIcon, $hText]): ?><li><span class="phl-dot"><?= aico($hIcon, 15) ?></span><span><?= $hText ?></span></li><?php endforeach; ?>
            </ul>
        </details>
    <?php endif; ?>
    <?php if ($adminFlash): ?>
        <div class="alert <?= e($adminFlash[0]) ?> flash" role="status"><?= aico($adminFlash[0] === 'ok' ? 'check' : 'alert', 18) ?><span><?= e($adminFlash[1]) ?></span><button type="button" class="alert-x" aria-label="Dismiss" data-remove-parent>&times;</button></div>
    <?php endif; ?>
    <?php if ($dbPending): ?>
        <form method="post" action="<?= url('admin/settings/launch.php') ?>" class="alert warn db-update">
            <?= csrf_field() ?><input type="hidden" name="do" value="migrate">
            <?= aico('alert', 18) ?><span><b>Your database needs a small update</b> to match the new files (<?= count($dbPending) ?> step<?= count($dbPending) === 1 ? '' : 's' ?>). Nothing is deleted. Download a backup first if you like (Launch checklist).</span>
            <button class="btn btn-primary btn-sm">Update database</button>
        </form>
    <?php endif; ?>
    <?php if (!empty($lostUp['files'])): ?>
        <div class="alert bad db-update" role="alert">
            <?= aico('alert', 18) ?><span><b><?= $lostUp['files'] ?> photo<?= $lostUp['files'] === 1 ? ' is' : 's are' ?> missing from the server</b> (<?= e(lost_uploads_text($lostUp)) ?>). Customers see a placeholder there. Your hosting backup can bring them back.</span>
            <a class="btn btn-primary btn-sm" href="<?= url('admin/settings/launch.php#ck-photo-files-are-on-the-server') ?>">How to fix it</a>
        </div>
    <?php endif; ?>
    <?php if ($setupTodo): ?>
        <div class="setup-todo" role="note">
            <span class="st-ic"><?= aico('sparkle', 20) ?></span>
            <div><b>Before you go live</b>
            <ul><?php foreach ($setupTodo as $t): ?><li><?= $t ?></li><?php endforeach; ?></ul></div>
        </div>
    <?php endif; ?>
