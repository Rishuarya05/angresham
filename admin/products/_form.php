<?php
/**
 * AngResham — the product form shared by Add / Edit (admin).
 * Expects: $v (values), $categories, $isEdit, $id, $images (edit only), $p (edit only).
 */
if (!defined('ROOT_PATH')) { http_response_code(404); exit; }
$images = $images ?? [];
$opt = fn($a, $b) => (string)$a === (string)$b ? ' selected' : '';
?>
<form method="post" enctype="multipart/form-data" class="pf" id="productForm">
    <?= csrf_field() ?>
    <?php if ($isEdit): ?><input type="hidden" name="id" value="<?= (int)$id ?>"><?php endif; ?>

    <div class="form-2col">
        <div class="col-left">
            <section class="panel">
                <div class="panel-head"><h3><?= aico('products') ?> Saree details</h3></div>
                <div class="form-grid">
                    <div class="form-field full"><label>Name <span class="req">*</span></label>
                        <input name="name" required maxlength="200" value="<?= e($v['name']) ?>" placeholder="e.g. Ruby Katan Silk Banarasi Saree"></div>
                    <div class="form-field full"><label>Category<?= $categories ? ' <span class="req">*</span>' : '' ?></label>
                        <select name="category_id"<?= $categories ? ' required' : '' ?>>
                            <option value=""><?= $categories ? 'Choose a category…' : '— No categories yet —' ?></option>
                            <?php foreach ($categories as $c): ?><option value="<?= (int)$c['id'] ?>"<?= $opt($c['id'], $v['category_id']) ?>><?= e($c['name']) ?><?= $c['status'] !== 'active' ? ' (hidden category)' : '' ?></option><?php endforeach; ?>
                        </select>
                        <small class="hint"><?= $categories
                            ? 'The saree shows on this category\'s page (menu, homepage and Shop filters). Without one it only appears under All Sarees.'
                            : 'Add categories in <a href="' . e(url('admin/categories/manage-categories.php')) . '">Categories</a> so customers can browse by type.' ?></small></div>
                    <div class="form-field full"><label>Short description</label>
                        <input name="short_description" maxlength="250" value="<?= e($v['short_description']) ?>" placeholder="One line shown under the title on the product page">
                        <small class="hint">Shown under the price and in search results.</small></div>
                    <div class="form-field full"><label>Full description</label>
                        <textarea name="description" rows="6" placeholder="The weave, the motifs, how it drapes… Leave a blank line between paragraphs."><?= e($v['description']) ?></textarea>
                        <small class="hint">Appears in the Description tab. Blank lines start new paragraphs.</small></div>
                </div>
            </section>

            <?php if (db_has_column('products', 'keywords')): $known = product_known_keywords(); ?>
            <section class="panel">
                <div class="panel-head"><h3><?= aico('search') ?> Search keywords</h3><span class="ph-count">Only for search. Customers don't see them on the page</span></div>
                <div class="form-field"><label for="pfKeywords">Keywords for this saree</label>
                    <div class="tag-field" data-tags data-max="20">
                        <input id="pfKeywords" name="keywords" maxlength="500" value="<?= e($v['keywords']) ?>" placeholder="e.g. karwa chauth, bridal, trending" autocomplete="off">
                    </div>
                    <small class="hint">Type a word and press <b>Enter</b> or a comma. When a customer searches for exactly that keyword, this saree is shown <b>first</b>. If several sarees share a keyword, they all come on top.</small>
                    <?php if ($known): ?>
                        <div class="tag-known" data-tags-known><span>Used before:</span>
                            <?php foreach ($known as $k): ?><button type="button" data-tag="<?= e($k) ?>"><?= e($k) ?></button><?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>
            </section>
            <?php endif; ?>

            <section class="panel">
                <div class="panel-head"><h3><?= aico('sparkle') ?> Weave &amp; look</h3><span class="ph-count">Powers the shop filters and the "At a glance" card</span></div>
                <div class="form-grid">
                    <div class="form-field"><label>Fabric</label><input name="fabric" value="<?= e($v['fabric']) ?>" placeholder="Katan Silk" list="dl-fabric"></div>
                    <div class="form-field"><label>Colour</label><input name="color" value="<?= e($v['color']) ?>" placeholder="Ruby Red"></div>
                    <div class="form-field"><label>Occasion</label><input name="occasion" value="<?= e($v['occasion']) ?>" placeholder="Wedding" list="dl-occasion"></div>
                    <div class="form-field"><label>Saree length (m)</label><input name="saree_length" inputmode="decimal" value="<?= e($v['saree_length']) ?>" placeholder="5.5"></div>
                    <div class="form-field"><label>Blouse colour</label><input name="blouse_color" value="<?= e($v['blouse_color']) ?>" placeholder="Gold"></div>
                    <div class="form-field"><label>Care instructions</label><input name="care_instructions" maxlength="255" value="<?= e($v['care_instructions']) ?>" placeholder="Dry clean only"></div>
                </div>
                <datalist id="dl-fabric"><?php foreach (['Katan Silk','Pure Silk','Kanjeevaram Silk','Banarasi Silk','Organza','Chanderi','Cotton','Linen','Georgette','Chiffon','Tussar Silk'] as $o): ?><option value="<?= e($o) ?>"><?php endforeach; ?></datalist>
                <datalist id="dl-occasion"><?php foreach (['Wedding','Festive','Party','Daily Wear','Office','Reception'] as $o): ?><option value="<?= e($o) ?>"><?php endforeach; ?></datalist>
            </section>

            <section class="panel">
                <div class="panel-head"><h3><?= aico('rupee') ?> Pricing &amp; stock</h3></div>
                <div class="form-grid">
                    <div class="form-field"><label>Selling price (₹) <span class="req">*</span></label><input type="number" name="selling_price" id="pfSell" min="1" step="0.01" required value="<?= e($v['selling_price']) ?>"></div>
                    <div class="form-field"><label>MRP (₹)</label><input type="number" name="mrp" id="pfMrp" min="0" step="0.01" value="<?= e($v['mrp']) ?>" placeholder="Leave empty if no discount"></div>
                    <div class="form-field"><label>Stock</label><input type="number" name="stock_quantity" min="0" value="<?= e($v['stock_quantity'] === '' ? '1' : $v['stock_quantity']) ?>"><small class="hint">At 0 the saree shows "Sold out" with a Notify-me button.</small></div>
                    <div class="form-field"><label>SKU</label><input name="sku" maxlength="100" value="<?= e($v['sku']) ?>" placeholder="AR-BAN-001"></div>
                    <?php if (db_has_column('products', 'hsn_code')): ?>
                        <div class="form-field"><label>HSN code</label><input name="hsn_code" maxlength="8" inputmode="numeric" value="<?= e($v['hsn_code']) ?>" placeholder="<?= e(gst_default_hsn() ?: 'For GST invoices') ?>"><small class="hint">Empty = the store's usual code (Settings → Website).</small></div>
                        <div class="form-field"><label>GST rate (%)</label><input name="gst_rate" maxlength="5" inputmode="decimal" value="<?= e($v['gst_rate'] === '' ? '' : rtrim(rtrim((string)$v['gst_rate'], '0'), '.')) ?>" placeholder="<?= e(gst_default_rate() !== null ? (string)gst_default_rate() : 'For GST invoices') ?>"><small class="hint">Included in the price. Empty = the usual rate.</small></div>
                    <?php endif; ?>
                </div>
                <p class="pf-discount" id="pfDiscount" hidden></p>
            </section>
        </div>

        <div class="col-right">
            <section class="panel">
                <div class="panel-head"><h3><?= aico('eye') ?> Visibility</h3></div>
                <div class="form-field"><label>Status</label>
                    <select name="status">
                        <?php foreach (PRODUCT_STATUSES as $k => $lbl): ?><option value="<?= $k ?>"<?= $opt($k, $v['status']) ?>><?= e($lbl) ?></option><?php endforeach; ?>
                    </select>
                    <small class="hint">Drafts and hidden sarees never appear on the store.</small>
                </div>
                <div class="toggle-list">
                    <label class="toggle-row"><span><b>Featured</b><small>Shown in Best Sellers and the bridal edit (while those are on Automatic in Homepage sections)</small></span>
                        <span class="switch"><input type="checkbox" name="is_featured"<?= $v['is_featured'] ? ' checked' : '' ?>><span class="slider"></span></span></label>
                    <label class="toggle-row"><span><b>Blouse piece included</b><small>Shown in the product facts</small></span>
                        <span class="switch"><input type="checkbox" name="blouse_piece_available"<?= $v['blouse_piece_available'] ? ' checked' : '' ?>><span class="slider"></span></span></label>
                </div>
            </section>

            <section class="panel">
                <div class="panel-head"><h3><?= aico('image') ?> Photos</h3><?php if ($images): ?><span class="ph-count"><?= count($images) ?> on the store</span><?php endif; ?></div>
                <?php if ($images): ?>
                    <div class="img-previews current">
                        <?php foreach ($images as $im): ?>
                            <div class="img-prev<?= $im['is_primary'] ? ' is-primary' : '' ?>">
                                <img src="<?= e(image_url($im['image_url'], $v['name'], (int)$id)) ?>" alt="">
                                <button class="rm" name="img_op" value="delete:<?= (int)$im['id'] ?>" title="Remove photo" formnovalidate data-confirm="Remove this photo? Your other changes are saved too."><?= aico('x', 13) ?></button>
                                <?php if ($im['is_primary']): ?><span class="pri">★ Main photo</span>
                                <?php else: ?><button class="pri" name="img_op" value="primary:<?= (int)$im['id'] ?>" formnovalidate>Make main</button><?php endif; ?>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
                <div class="img-uploader" id="imgDrop" role="button" tabindex="0">
                    <span class="up-ic"><?= aico('upload', 22) ?></span>
                    <span class="up-title"><?= $images ? 'Add more photos' : 'Upload photos' ?></span>
                    <span class="up-hint">Click or drop · JPG, PNG, WEBP · any size<br>Compressed automatically before upload · portrait 4:5 looks best</span>
                    <input type="file" id="imgInput" name="images[]" accept="image/jpeg,image/png,image/webp,image/gif" multiple hidden>
                </div>
                <input type="hidden" name="primary_index" id="primaryIndex" value="<?= $images ? -1 : 0 ?>"<?= $images ? ' data-keep="1"' : '' ?>>
                <div class="img-previews" id="imgPreviews"></div>
            </section>
        </div>
    </div>

    <div class="save-bar">
        <span class="sb-note"><?= $isEdit ? 'Changes go live on the store as soon as you save.' : 'The saree appears on the store as soon as you save (unless it\'s a draft).' ?></span>
        <a class="btn btn-outline" href="<?= url('admin/products/manage-products.php') ?>">Cancel</a>
        <button class="btn btn-primary" type="submit"><?= aico('check', 16) ?> <?= $isEdit ? 'Save changes' : 'Publish saree' ?></button>
    </div>
</form>
<script<?= csp_nonce_attr() ?>>
(function () {
    var s = document.getElementById('pfSell'), m = document.getElementById('pfMrp'), out = document.getElementById('pfDiscount');
    function upd() {
        var sv = parseFloat(s.value) || 0, mv = parseFloat(m.value) || 0;
        if (sv > 0 && mv > sv) { out.hidden = false; out.className = 'pf-discount'; out.textContent = 'Customers see ' + Math.round((mv - sv) / mv * 100) + '% off — they save ₹' + Math.round(mv - sv).toLocaleString('en-IN') + '.'; }
        else if (sv > 0 && mv > 0 && mv < sv) { out.hidden = false; out.className = 'pf-discount bad'; out.textContent = 'MRP is lower than the selling price — please check.'; }
        else { out.hidden = true; }
    }
    s.addEventListener('input', upd); m.addEventListener('input', upd); upd();
})();
</script>
