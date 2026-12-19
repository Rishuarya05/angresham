<?php
/**
 * AngResham — Reusable product card.
 * Expects $p (product row with: id, name, slug, mrp, selling_price,
 * stock_quantity, status, category_name, primary_image, created_at).
 * Optional $card_context = 'wishlist' to show a remove (×) button.
 * Optional $card_stock = true to show the low-stock nudge under the price.
 */
if (!isset($p)) { return; }
$pid        = (int)$p['id'];
$stock      = (int)($p['stock_quantity'] ?? 0);
$out        = ($p['status'] ?? '') === 'out_of_stock' || $stock <= 0;
$low        = !$out && $stock <= 5;
$pct        = discount_pct($p['mrp'] ?? 0, $p['selling_price'] ?? 0);
$img        = image_url($p['primary_image'] ?? '', $p['name'] ?? 'Saree', $pid);
$detailUrl  = url(product_path($pid, $p['slug'] ?? null));
$context    = $card_context ?? '';
$show_stock = $card_stock ?? false;
$isNew      = !$out && product_is_new($p);
$rating     = product_rating($p);
$hoverRaw   = trim((string)($p['hover_image'] ?? ''));
$hoverImg   = ($hoverRaw !== '' && $hoverRaw !== trim((string)($p['primary_image'] ?? ''))) ? image_url($hoverRaw, $p['name'] ?? 'Saree', $pid) : '';
?>
<article class="product-card reveal<?= $hoverImg ? ' has-alt' : '' ?>">
    <div class="product-media">
        <a class="pm-link" href="<?= e($detailUrl) ?>" aria-label="<?= e($p['name']) ?>">
            <img class="pm-main" src="<?= e($img) ?>"<?= photo_srcset($p['primary_image'] ?? '', '(max-width: 640px) 50vw, (max-width: 1100px) 33vw, 300px') ?> alt="<?= e(product_alt($p)) ?>" loading="lazy" decoding="async">
            <?php if ($hoverImg): ?>
                <img class="pm-alt" src="<?= e($hoverImg) ?>"<?= photo_srcset($hoverRaw, '(max-width: 640px) 50vw, (max-width: 1100px) 33vw, 300px') ?> alt="" aria-hidden="true" loading="lazy" decoding="async">
            <?php endif; ?>
            <span class="pm-glare" aria-hidden="true"></span>
        </a>

        <!-- corner badges (top-left, stacked) -->
        <div class="pc-badges">
            <?php if ($out): ?>
                <span class="pc-badge pc-badge--out">Out of Stock</span>
            <?php elseif ($isNew): ?>
                <span class="pc-badge pc-badge--new">New</span>
            <?php endif; ?>
            <?php if ($pct > 0): ?>
                <span class="pc-badge pc-badge--off"><?= $pct ?>% OFF</span>
            <?php endif; ?>
        </div>

        <!-- wishlist heart / remove (top-right) -->
        <?php if ($context === 'wishlist'): ?>
            <button class="wish-btn active" data-id="<?= $pid ?>" data-wish-remove="<?= $pid ?>" aria-label="Remove from wishlist">
                <svg viewBox="0 0 24 24" class="ic-x"><path d="M6 6l12 12M18 6 6 18"/></svg>
            </button>
        <?php else: ?>
            <button class="wish-btn" data-id="<?= $pid ?>" data-wish="<?= $pid ?>" aria-label="Add to wishlist">
                <svg viewBox="0 0 24 24" class="ic-heart"><path d="M12 20.5s-7.5-4.6-9.3-9.1C1.5 8.2 3.4 4.5 7 4.5c2.1 0 3.6 1.1 5 3 1.4-1.9 2.9-3 5-3 3.6 0 5.5 3.7 4.3 6.9-1.8 4.5-9.3 9.1-9.3 9.1Z"/></svg>
            </button>
        <?php endif; ?>

        <!-- quick view (opens a modal; the card link still goes to the full page) -->
        <button class="pc-quick" type="button" data-quick-view="<?= $pid ?>" aria-label="Quick view of <?= e($p['name']) ?>">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7S2 12 2 12Z"/><circle cx="12" cy="12" r="3"/></svg>
        </button>

        <!-- floating add-to-cart pill (overlaps the image bottom) -->
        <?php if (!$out): ?>
            <button class="pc-add" data-add-cart="<?= $pid ?>" data-id="<?= $pid ?>" aria-label="Add <?= e($p['name']) ?> to cart">
                <span class="pc-add-ico">
                    <svg class="ic-cart" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path d="M6 8h12l-1 12H7L6 8Z"/><path d="M9 8V6.5a3 3 0 0 1 6 0V8"/></svg>
                    <svg class="ic-check" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.3" stroke-linecap="round" stroke-linejoin="round"><path d="M20 6 9 17l-5-5"/></svg>
                </span>
                <span class="pc-add-txt">Add to Cart</span>
                <span class="pc-add-done">Added</span>
            </button>
        <?php endif; ?>
    </div>

    <div class="product-body">
        <h3 class="product-name"><a href="<?= e($detailUrl) ?>"><?= e($p['name']) ?></a></h3>
        <div class="price-block">
            <div class="price-row">
                <span class="price-now"><?= money($p['selling_price']) ?></span>
                <?php if ($rating['count'] > 0): ?>
                <span class="pc-rating" title="<?= number_format($rating['stars'], 1) ?> out of 5 from <?= $rating['count'] ?> review<?= $rating['count'] === 1 ? '' : 's' ?>">
                    <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 17.27L18.18 21l-1.64-7.03L22 9.24l-7.19-.61L12 2 9.19 8.63 2 9.24l5.46 4.73L5.82 21z"/></svg>
                    <b><?= number_format($rating['stars'], 1) ?></b>
                    <span>(<?= $rating['count'] ?>)</span>
                </span>
                <?php endif; ?>
            </div>
            <?php if ($pct > 0): ?>
                <span class="price-mrp"><?= money($p['mrp']) ?></span>
            <?php endif; ?>
        </div>
        <?php if ($show_stock && $low): ?>
            <span class="stock-pill low">Only <?= $stock ?> left</span>
        <?php endif; ?>
    </div>
</article>
