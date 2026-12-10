<?php
/**
 * AngResham — Admin: Homepage sections.
 * "Dressed for the Occasion", "Best Sellers" and "For moments that become heirlooms" can each stay
 * automatic (the built-in rule) or show what the admin picks, in their order. Logic: includes/home-sections.php.
 */
require_once __DIR__ . '/../../config/config.php';
require_once ROOT_PATH . '/includes/auth.php';
require_once ROOT_PATH . '/includes/home-sections.php';
require_admin();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $key = (string)($_POST['section'] ?? '');
    if (!verify_csrf($_POST['csrf'] ?? '')) {
        $_SESSION['admin_flash'] = ['bad', 'Your session expired — please try again.'];
    } elseif (!isset(HOME_SECTIONS[$key])) {
        $_SESSION['admin_flash'] = ['bad', 'Unknown section.'];
    } else {
        $sec  = HOME_SECTIONS[$key];
        $mode = ($_POST['mode'] ?? '') === 'manual' ? 'manual' : 'auto';
        $ids  = array_values(array_unique(array_filter(array_map('intval', (array)($_POST['ids'] ?? [])))));
        if ($ids) {   // keep only records that still exist
            $table = $sec['kind'] === 'category' ? 'categories' : 'products';
            $in    = implode(',', array_fill(0, count($ids), '?'));
            $st    = db()->prepare("SELECT id FROM $table WHERE id IN ($in)");
            $st->execute($ids);
            $found = array_map('intval', $st->fetchAll(PDO::FETCH_COLUMN));
            $ids   = array_values(array_filter($ids, fn($i) => in_array($i, $found, true)));
        }
        $unit = $sec['kind'] === 'category' ? 'category' : 'saree';
        if ($mode === 'manual' && !$ids) {
            $_SESSION['admin_flash'] = ['warn', "Add at least one {$unit} to “{$sec['title']}”, or choose Automatic."];
        } else {
            save_home_section($key, $mode, $ids);
            log_activity('setting', 'store', null, "Homepage “{$sec['title']}” set to " . ($mode === 'manual' ? 'hand-picked (' . count($ids) . ')' : 'automatic'), 'admin');
            $_SESSION['admin_flash'] = ['ok', "“{$sec['title']}” saved. " . ($mode === 'manual' ? 'The homepage now shows your picks.' : 'The homepage chooses automatically.')];
        }
    }
    redirect('admin/homepage/index.php#sec-' . preg_replace('/[^a-z]/', '', $key));
}

/* ---- picker data ---- */
$statusNote = ['out_of_stock' => 'Sold out: skipped on the homepage until restocked', 'inactive' => 'Hidden: not on the store', 'draft' => 'Draft: not on the store'];
$pickProducts = [];
foreach (db()->query(
    "SELECT p.id, p.name, p.sku, p.selling_price, p.status, p.is_featured, c.name AS cat,
            (SELECT pi.image_url FROM product_images pi WHERE pi.product_id = p.id AND pi.status = 'active' ORDER BY pi.is_primary DESC, pi.sort_order, pi.id LIMIT 1) AS img
       FROM products p LEFT JOIN categories c ON c.id = p.category_id
      ORDER BY (p.status = 'active') DESC, p.name"
) as $p) {
    $pickProducts[] = [
        'id'   => (int)$p['id'],
        'name' => $p['name'],
        'sub'  => implode(' · ', array_filter([money($p['selling_price']), $p['cat'], $p['sku'], $p['is_featured'] ? '★ Featured' : ''])),
        'img'  => image_url($p['img'], $p['name'], (int)$p['id']),
        'note' => $statusNote[$p['status']] ?? '',
    ];
}
$pickCategories = [];
$catRows = db()->query(
    "SELECT c.*, (SELECT COUNT(*) FROM products p WHERE p.category_id = c.id AND p.status IN ('active','out_of_stock')) AS n
       FROM categories c WHERE c.parent_id IS NULL ORDER BY c.sort_order, c.id"
)->fetchAll();
$catBySlug = [];
foreach ($catRows as $c) {
    $catBySlug[$c['slug']] = $c;
    $pickCategories[] = [
        'id'   => (int)$c['id'],
        'name' => $c['name'],
        'sub'  => (int)$c['n'] . ' saree' . ((int)$c['n'] === 1 ? '' : 's') . ($c['image_url'] ? '' : ' · no photo yet (shows a coloured pattern)'),
        'img'  => image_url($c['image_url'], $c['name'], (int)$c['id']),
        'note' => $c['status'] === 'active' ? '' : 'Hidden category: not shown until it is on the store',
    ];
}
$jsonFlags = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE;

/* ---- what "Automatic" shows right now ---- */
$autoNow = [
    'occasion' => array_map(function ($t) use ($catBySlug) {
        $c = $catBySlug[$t[2]] ?? null;
        return ['name' => $t[0], 'sub' => $c ? $c['name'] : 'category not found', 'img' => image_url($c['image_url'] ?? '', $t[0], 0), 'round' => true];
    }, home_occasion_default()),
    'best'   => array_map(fn($p) => ['name' => $p['name'], 'sub' => money($p['selling_price']), 'img' => image_url($p['primary_image'] ?? '', $p['name'], (int)$p['id'])], home_best_auto()),
    'bridal' => array_map(fn($p) => ['name' => $p['name'], 'sub' => money($p['selling_price']), 'img' => image_url($p['primary_image'] ?? '', $p['name'], (int)$p['id'])], home_bridal_auto(3)),
];

$copy = [
    'occasion' => [
        'icon'   => 'categories',
        'where'  => 'The photo tiles under New Arrivals. Each tile opens its category.',
        'auto'   => 'The five built-in tiles (Bridal, Banarasi, Soirée, Heirloom Silks, Everyday Grace), each with its category\'s photo.',
        'manual' => 'Pick up to 5 categories, in the order you want. The first one is the big tile. A tile shows the category\'s name, short description and photo (change those in Categories).',
        'search' => 'Search categories to add…',
        'empty'  => 'No categories chosen yet. Search below to add one.',
    ],
    'best' => [
        'icon'   => 'star',
        'where'  => 'The row of sarees below the offer band.',
        'auto'   => 'Sarees switched to Featured (up to 8). With fewer than 4 Featured, the 8 highest-priced sarees.',
        'manual' => 'Pick up to 8 sarees, in the order you want them shown.',
        'search' => 'Search sarees by name, category or SKU to add…',
        'empty'  => 'No sarees chosen yet. Search below to add one.',
    ],
    'bridal' => [
        'icon'   => 'sparkle',
        'where'  => 'The dark bridal chapter with three framed saree photos.',
        'auto'   => '3 sarees: Featured ones first, then Wedding Sarees, newest first.',
        'manual' => 'Pick up to 3 sarees, in order. If you pick fewer, the empty frames are filled automatically.',
        'search' => 'Search sarees by name, category or SKU to add…',
        'empty'  => 'No sarees chosen yet. Search below to add one.',
    ],
];

$admin_title      = 'Homepage sections';
$admin_active     = 'homepage';
$admin_subtitle   = 'Let these homepage sections choose automatically, or pick what they show yourself.';
$admin_breadcrumb = [['Dashboard', url('admin/dashboard.php')], ['Homepage sections', null]];
$admin_actions    = '<a class="btn btn-outline" target="_blank" rel="noopener" href="' . url('') . '">' . aico('external', 16) . ' View homepage</a>';
$admin_help = [
    ['video', 'Saree <b>videos with a Shop button</b> are on the second tab, “Shop the video”.'],
    ['sparkle', 'Each section can stay <b>Automatic</b> (how it works today) or show <b>what you choose</b>, in your order.'],
    ['categories', '<b>Dressed for the Occasion</b>: choose up to 5 categories. The first one shows as the big tile.'],
    ['eye', 'Hidden or sold-out sarees and hidden categories are skipped on the homepage until they are back.'],
];
$admin_js = [asset('js/admin-home.js')];
require_once ROOT_PATH . '/includes/admin-header.php';
require ROOT_PATH . '/admin/homepage/_nav.php';
?>
<script type="application/json" id="pickProducts"><?= json_encode($pickProducts, $jsonFlags) ?></script>
<script type="application/json" id="pickCategories"><?= json_encode($pickCategories, $jsonFlags) ?></script>

<?php foreach (HOME_SECTIONS as $key => $sec): $cfg = home_section($key); $c = $copy[$key]; $manual = $cfg['mode'] === 'manual'; ?>
<form method="post" class="panel hs-panel" id="sec-<?= e($key) ?>">
    <?= csrf_field() ?>
    <input type="hidden" name="section" value="<?= e($key) ?>">
    <div class="panel-head">
        <h3><?= aico($c['icon']) ?> <?= e($sec['title']) ?></h3>
        <span class="badge <?= $manual ? 'gold' : 'muted' ?> no-dot"><?= $manual ? 'Your picks' : 'Automatic' ?></span>
    </div>
    <p class="muted-text"><?= e($c['where']) ?></p>

    <div class="hs-modes" role="radiogroup" aria-label="How this section chooses">
        <label class="hs-mode">
            <input type="radio" name="mode" value="auto"<?= $manual ? '' : ' checked' ?>>
            <span><b>Automatic</b><small><?= e($c['auto']) ?></small></span>
        </label>
        <label class="hs-mode">
            <input type="radio" name="mode" value="manual"<?= $manual ? ' checked' : '' ?>>
            <span><b>Choose myself</b><small><?= e($c['manual']) ?></small></span>
        </label>
    </div>

    <div class="hs-auto"<?= $manual ? ' hidden' : '' ?>>
        <p class="hs-now">Automatic shows right now</p>
        <?php if ($autoNow[$key]): ?>
            <div class="hs-thumbs">
                <?php foreach ($autoNow[$key] as $t): ?>
                    <span class="hs-thumb<?= !empty($t['round']) ? ' round' : '' ?>"><img src="<?= e($t['img']) ?>" alt="" loading="lazy"><b><?= e($t['name']) ?></b><small><?= e($t['sub']) ?></small></span>
                <?php endforeach; ?>
            </div>
        <?php else: ?>
            <p class="empty-line">Nothing to show yet: the homepage uses its built-in design here.</p>
        <?php endif; ?>
    </div>

    <div class="hs-manual pick<?= $sec['kind'] === 'category' ? ' pick-round' : '' ?>"<?= $manual ? '' : ' hidden' ?>
         data-pick="<?= $sec['kind'] === 'category' ? 'categories' : 'products' ?>" data-max="<?= (int)$sec['max'] ?>"
         data-selected="<?= e(json_encode($cfg['ids'])) ?>"<?= $key === 'occasion' ? ' data-first="Big tile"' : '' ?>>
        <ol class="pick-list"></ol>
        <p class="pick-empty"><?= e($c['empty']) ?></p>
        <div class="pick-add form-field">
            <input type="search" class="pick-q" placeholder="<?= e($c['search']) ?>" autocomplete="off" aria-label="<?= e($c['search']) ?>">
            <div class="pick-results" hidden></div>
        </div>
        <small class="hint pick-count"></small>
    </div>

    <div class="form-actions" style="margin-top:16px;"><button class="btn btn-primary"><?= aico('check', 16) ?> Save <?= e($sec['title']) ?></button></div>
</form>
<?php endforeach; ?>
<?php require_once ROOT_PATH . '/includes/admin-footer.php'; ?>
