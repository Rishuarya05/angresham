<?php
/** AngResham — Reusable cart line-item row. Expects $it (from compute_cart items). */
if (!isset($it)) { return; }
$detailUrl = url('products/product-details.php?id=' . (int)$it['id']);
?>
<div class="cart-item<?= $it['out'] ? ' is-out' : '' ?>" data-id="<?= (int)$it['id'] ?>">
    <a class="ci-media" href="<?= e($detailUrl) ?>">
        <img src="<?= e($it['image']) ?>" alt="<?= e($it['name']) ?>" loading="lazy">
    </a>
    <div class="ci-body">
        <a href="<?= e($detailUrl) ?>" class="ci-name"><?= e($it['name']) ?></a>
        <?php
        $meta = array_filter([
            !empty($it['color'])  ? 'Color: ' . $it['color']   : '',
            !empty($it['fabric']) ? 'Fabric: ' . $it['fabric'] : '',
        ]);
        if ($meta): ?>
            <p class="ci-meta"><?= e(implode('  •  ', $meta)) ?></p>
        <?php endif; ?>
        <?php if (!empty($it['warn'])): ?>
            <p class="ci-warn"><svg viewBox="0 0 24 24" width="13" height="13" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 3 2 20h20L12 3Z"/><path d="M12 10v4M12 17h.01"/></svg> <?= e($it['warn']) ?></p>
        <?php elseif (!$it['out']): ?>
            <p class="ci-stock">In Stock</p>
        <?php endif; ?>
        <div class="ci-price">
            <span class="now"><?= money($it['selling_price']) ?></span>
            <?php if ($it['mrp'] > $it['selling_price']): $op = discount_pct($it['mrp'], $it['selling_price']); ?>
                <span class="mrp"><?= money($it['mrp']) ?></span>
                <?php if ($op > 0): ?><span class="off">(<?= $op ?>% OFF)</span><?php endif; ?>
            <?php endif; ?>
        </div>

        <div class="ci-foot">
            <div class="qty-stepper" data-id="<?= (int)$it['id'] ?>">
                <button type="button" class="qty-btn" data-qty-dec aria-label="Decrease">−</button>
                <input type="text" class="qty-val" value="<?= (int)$it['qty'] ?>" inputmode="numeric" readonly>
                <button type="button" class="qty-btn" data-qty-inc aria-label="Increase">+</button>
            </div>
            <button type="button" class="ci-remove" data-cart-remove="<?= (int)$it['id'] ?>">Remove</button>
        </div>
    </div>
    <div class="ci-linetotal"><?= money($it['line_total']) ?></div>
</div>
