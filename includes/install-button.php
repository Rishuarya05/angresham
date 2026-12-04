<?php
/**
 * AngResham — "Install app" floating button (bottom right) + iPhone how-to sheet.
 * assets/js/install.js opens the browser's install prompt when it has one,
 * otherwise short steps for that browser (iPhone: Share → Add to Home Screen).
 * Always on screen in the browser; hidden only inside the installed app itself.
 */
$siteName = get_setting('site_name', 'AngResham');
?>
<div class="ag-install" id="agInstall" hidden>
    <button type="button" class="ai-btn" id="agInstallBtn" aria-label="Install the <?= e($siteName) ?> app">
        <span class="ai-ic" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 4v11"/><path d="m7 10 5 5 5-5"/><path d="M5 20h14"/></svg></span>
        <span class="ai-txt">Install app</span>
    </button>
</div>

<div class="ai-sheet" id="agIosSheet" hidden role="dialog" aria-modal="true" aria-labelledby="aiSheetTitle">
    <div class="ai-sheet-card">
        <button type="button" class="ai-sheet-close" data-ai-close aria-label="Close">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M7 7l10 10M17 7 7 17"/></svg>
        </button>
        <img class="ai-sheet-icon" src="<?= asset('images/icon-180.png') ?>" alt="" width="64" height="64">
        <h3 id="aiSheetTitle">Install <?= e($siteName) ?></h3>
        <p class="ai-sheet-sub">Add the app to your Home Screen — it opens full screen, like any other app.</p>
        <ol class="ai-steps">
            <li><span class="ai-step-ic"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M12 3v12"/><path d="m8 7 4-4 4 4"/><path d="M6 11H5a1 1 0 0 0-1 1v8a1 1 0 0 0 1 1h14a1 1 0 0 0 1-1v-8a1 1 0 0 0-1-1h-1"/></svg></span>
                <span>Tap the <b>Share</b> button in Safari's toolbar</span></li>
            <li><span class="ai-step-ic"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><rect x="4" y="4" width="16" height="16" rx="4"/><path d="M12 8v8M8 12h8"/></svg></span>
                <span>Scroll and choose <b>Add to Home Screen</b></span></li>
            <li><span class="ai-step-ic"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M20 6 9 17l-5-5"/></svg></span>
                <span>Tap <b>Add</b> — done!</span></li>
        </ol>
        <button type="button" class="btn btn-primary btn-block" data-ai-close>Got it</button>
    </div>
</div>
