<?php
/**
 * AngResham — cookie consent banner (bottom of every storefront page; included by includes/footer.php).
 * The choice is kept in the `ag_consent` cookie: "1:n" = necessary only, "1:p" = necessary + preferences.
 * The store has no analytics or advertising trackers, so "Preferences" (recently viewed sarees,
 * recent searches) is the only optional group. assets/js/cookie-consent.js saves the choice and
 * exposes AGConsent.allows('preferences'), which main.js / commerce.js check before saving those.
 * The banner shows until a choice is made; any [data-cookie-settings] button opens it again.
 * Bump the "1:" version (here and in the JS) if a new optional group is ever added, so everyone is asked again.
 */
$ccChoice = (string)($_COOKIE['ag_consent'] ?? '');
$ccDecided = (bool)preg_match('/^1:[np]$/', $ccChoice);
$ccPrefs   = $ccChoice === '1:p';
?>
<section class="cc" id="agCookie" aria-labelledby="ccTitle" data-decided="<?= $ccDecided ? '1' : '0' ?>"<?= $ccDecided ? ' hidden' : '' ?>>
    <div class="cc-card">
        <div class="cc-main">
            <span class="cc-ic" aria-hidden="true">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="M20.5 12.5A8.5 8.5 0 1 1 11.5 3.5a3 3 0 0 0 4 3.6 3 3 0 0 0 5 5.4Z"/><circle cx="8.5" cy="10" r="1" fill="currentColor"/><circle cx="12" cy="15.5" r="1" fill="currentColor"/><circle cx="15.8" cy="12.6" r=".8" fill="currentColor"/><circle cx="8" cy="15" r=".7" fill="currentColor"/></svg>
            </span>
            <div class="cc-copy">
                <h2 class="cc-title" id="ccTitle">A note on cookies</h2>
                <p>We use a few essential cookies to keep you signed in, hold your bag and keep checkout safe. With your permission we also remember the sarees you viewed and your recent searches. No advertising or tracking cookies, ever. <a href="<?= url('legal/cookie-policy.php') ?>">Cookie Policy</a></p>
            </div>
        </div>

        <div class="cc-prefs" id="ccPrefs" hidden>
            <label class="cc-row">
                <span class="cc-row-text"><b>Necessary</b><small>Sign-in, your bag and wishlist, secure checkout and payment. The site can't work without these.</small></span>
                <span class="cc-switch"><input type="checkbox" checked disabled aria-label="Necessary cookies, always on"><i aria-hidden="true"></i></span>
            </label>
            <label class="cc-row">
                <span class="cc-row-text"><b>Preferences</b><small>Remembers sarees you recently viewed and your recent searches, on this device only.</small></span>
                <span class="cc-switch"><input type="checkbox" id="ccPrefToggle"<?= $ccPrefs ? ' checked' : '' ?>><i aria-hidden="true"></i></span>
            </label>
        </div>

        <div class="cc-actions">
            <button type="button" class="btn btn-outline cc-btn" data-cc="choose" aria-expanded="false" aria-controls="ccPrefs">Choose</button>
            <button type="button" class="btn btn-outline cc-btn" data-cc="necessary">Necessary only</button>
            <button type="button" class="btn btn-primary cc-btn" data-cc="all">Accept all</button>
            <button type="button" class="btn btn-primary cc-btn" data-cc="save" hidden>Save my choices</button>
        </div>
    </div>
</section>
