    </main><!-- /.admin-content -->

    <footer class="admin-footer">
        <span>&copy; <?= date('Y') ?> AngResham · Atelier admin</span>
        <span><button type="button" class="link-btn" data-shortcuts>Help</button> · <a href="<?= url('') ?>" target="_blank" rel="noopener">Open the store ↗</a></span>
    </footer>
</div><!-- /.admin-main -->

<!-- Search / jump palette (Ctrl K, /) -->
<div class="cmd-overlay" id="cmdPalette" hidden>
    <div class="cmd-box" role="dialog" aria-modal="true" aria-label="Search or jump to">
        <label class="cmd-input"><?= aico('search', 20) ?>
            <input type="text" id="cmdInput" placeholder="Search orders, sarees, customers… or type what you want to do" autocomplete="off" spellcheck="false" aria-controls="cmdList">
            <kbd>Esc</kbd>
        </label>
        <div class="cmd-list" id="cmdList" role="listbox"></div>
        <div class="cmd-foot"><span><kbd>↑</kbd><kbd>↓</kbd> move</span><span><kbd>Enter</kbd> open</span><span>Try “pack”, “refund”, “stock”, an order number or a customer’s phone</span></div>
    </div>
</div>

<!-- Help & keyboard shortcuts -->
<div class="cmd-overlay" id="shortcutsDlg" hidden>
    <div class="sc-box" role="dialog" aria-modal="true" aria-labelledby="scTitle">
        <div class="sc-head"><h3 id="scTitle"><?= aico('sparkle', 20) ?> Help</h3><button type="button" class="icon-action" data-close-dlg aria-label="Close"><?= aico('x', 16) ?></button></div>
        <div class="sc-grid sc-single">
            <div>
                <h4>Everyday tasks</h4>
                <ol class="sc-steps">
                    <li><b>Ship today's orders</b> — Orders → <em>To pack</em> → tick all → <em>Create shipments</em> → <em>Packing slips</em>.</li>
                    <li><b>Add tracking</b> — open a shipment, or upload the courier CSV on Shipments.</li>
                    <li><b>Restock</b> — Products → type the new stock in the row, or tick sarees → <em>+ Add stock</em>.</li>
                    <li><b>Run a sale</b> — Promo codes → create; it appears on the homepage.</li>
                    <li><b>Refund</b> — Returns &amp; refunds → Approve → refund → <em>Mark refunded</em>.</li>
                </ol>
                <p class="hint">Tick boxes in any list reveal bulk actions. To find anything — an order, a saree, a customer or a setting — use the search at the top (<kbd>Ctrl</kbd> <kbd>K</kbd>).</p>
            </div>
        </div>
    </div>
</div>

<!-- Confirmation dialog (replaces the browser's plain confirm box) -->
<div class="cmd-overlay" id="confirmDlg" hidden>
    <div class="cf-box" role="alertdialog" aria-modal="true" aria-labelledby="cfText">
        <span class="cf-ic"><?= aico('alert', 24) ?></span>
        <p id="cfText"></p>
        <div class="cf-actions"><button type="button" class="btn btn-outline" data-cf="no">Go back</button><button type="button" class="btn btn-primary" data-cf="yes">Yes, continue</button></div>
    </div>
</div>

<div class="toast-wrap" id="adminToastWrap" aria-live="polite"></div>
<script<?= csp_nonce_attr() ?>>
window.AG_CMD   = <?= json_encode($cmdItems ?? [], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?>;
window.AG_ICONS = <?= json_encode(admin_icon_paths(), JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) ?>;
window.AG_NAV   = <?= json_encode(['search' => url('admin/search.php')], JSON_UNESCAPED_SLASHES) ?>;
</script>
<script src="<?= asset('js/admin.js') ?>"></script>
<script<?= csp_nonce_attr() ?>>/* store automation heartbeat — see cron/tick.php */(function(){try{var k="ag_tick",n=Date.now();if(n-(+localStorage.getItem(k)||0)>6e5&&navigator.sendBeacon){localStorage.setItem(k,n);navigator.sendBeacon((window.AG_BASE||"")+"/cron/tick.php");}}catch(e){}})();</script>
<?php foreach (($admin_js ?? []) as $js): ?><script src="<?= e($js) ?>"></script><?php endforeach; ?>
</body>
</html>
