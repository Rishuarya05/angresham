<?php
/** AngResham — Quick view (AJAX): compact product panel rendered inside a modal on listings. */
require_once __DIR__ . '/../config/config.php';

$id   = (int)($_GET['id'] ?? 0);
$rows = fetch_products("WHERE p.id = ? AND p.status IN ('active','out_of_stock')", [$id], 1);
$p    = $rows[0] ?? null;
if (!$p) { json_out(['success' => false, 'message' => 'This saree is no longer available.'], 404); }

$imgs = db()->prepare("SELECT image_url FROM product_images WHERE product_id = ? AND status = 'active' ORDER BY is_primary DESC, sort_order, id LIMIT 6");
$imgs->execute([$id]);
$images = array_map(fn($u) => image_url($u, $p['name'], $id), array_values(array_filter($imgs->fetchAll(PDO::FETCH_COLUMN), 'photo_available'))) ?: [image_url('', $p['name'], $id)];

$stock  = (int)$p['stock_quantity'];
$out    = $p['status'] === 'out_of_stock' || $stock <= 0;
$pct    = discount_pct($p['mrp'], $p['selling_price']);
$rating = product_rating($p);
$url    = url(product_path($id));

ob_start(); ?>
<div class="qv">
    <div class="qv-media">
        <img src="<?= e($images[0]) ?>" alt="<?= e($p['name']) ?>" data-qv-main>
        <?php if (count($images) > 1): ?>
            <div class="qv-thumbs">
                <?php foreach ($images as $k => $src): ?>
                    <button type="button" class="<?= $k === 0 ? 'active' : '' ?>" data-qv-thumb="<?= e($src) ?>"><img src="<?= e($src) ?>" alt=""></button>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
    <div class="qv-info">
        <?php if (!empty($p['category_name'])): ?><span class="lx-eyebrow"><?= e($p['category_name']) ?></span><?php endif; ?>
        <h2 class="qv-title"><?= e($p['name']) ?></h2>
        <?php if ($rating['count'] > 0): ?>
            <p class="qv-rating"><?= stars_html($rating['stars'], 'stars stars-sm') ?> <b><?= number_format($rating['stars'], 1) ?></b> <span>(<?= $rating['count'] ?>)</span></p>
        <?php endif; ?>
        <p class="qv-price">
            <b><?= money($p['selling_price']) ?></b>
            <?php if ($pct > 0): ?><s><?= money($p['mrp']) ?></s> <em><?= $pct ?>% OFF</em><?php endif; ?>
        </p>
        <?php if (!empty($p['short_description'])): ?><p class="qv-desc"><?= e($p['short_description']) ?></p><?php endif; ?>
        <ul class="qv-attrs">
            <?php if (!empty($p['fabric'])): ?><li><span>Fabric</span><?= e($p['fabric']) ?></li><?php endif; ?>
            <?php if (!empty($p['color'])): ?><li><span>Colour</span><?= e($p['color']) ?></li><?php endif; ?>
            <?php if (!empty($p['occasion'])): ?><li><span>Occasion</span><?= e($p['occasion']) ?></li><?php endif; ?>
        </ul>
        <p class="qv-stock <?= $out ? 'out' : ($stock <= 5 ? 'low' : 'ok') ?>"><?= $out ? 'Out of stock' : ($stock <= 5 ? 'Only ' . $stock . ' left' : 'In stock') ?></p>
        <div class="qv-actions">
            <?php if (!$out): ?>
                <button class="btn btn-primary" data-add-cart="<?= $id ?>" type="button">Add to Cart</button>
            <?php endif; ?>
            <button class="btn btn-ghost" data-wish="<?= $id ?>" data-id="<?= $id ?>" type="button"><svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round" aria-hidden="true"><path d="M12 20.5s-7.5-4.6-9.3-9.1C1.5 8.2 3.4 4.5 7 4.5c2.1 0 3.6 1.1 5 3 1.4-1.9 2.9-3 5-3 3.6 0 5.5 3.7 4.3 6.9-1.8 4.5-9.3 9.1-9.3 9.1Z"/></svg> Wishlist</button>
        </div>
        <a class="qv-more" href="<?= e($url) ?>">View full details →</a>
    </div>
</div>
<?php
json_out(['success' => true, 'html' => ob_get_clean()]);
