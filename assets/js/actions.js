/**
 * AngResham — small page actions declared with data-… attributes instead of onclick="…" / onsubmit="…".
 * The site's security policy (config/config.php) is moving to "no inline scripts", which also forbids
 * those attributes, so markup uses these instead. Loaded (deferred) on every storefront, admin and
 * standalone page. Everything is delegated from document, so it also works for content added later.
 *
 *   data-auto-submit              <select>/<input>: submit its form when it changes
 *   data-toggle-pass="id"         button: show / hide the password in input #id (adds .on to the button)
 *   data-toggle-hidden="id"       button: toggle the hidden attribute of element #id
 *   data-remove-parent            button: remove its parent element (dismiss a message)
 *   data-close-details            button: close the <details> it sits in
 *   data-open-details="id"        link: open <details id="id"> (then the link's #hash scrolls to it)
 *   data-go-back="url"            button: the previous page of this store, or url when there is none (see goBack())
 *   data-print                    button: print the page
 *   data-window-close             link/button: close this window (print previews opened in a new tab)
 *   data-ask="question"           <form>: ask before submitting (storefront; admin pages use data-confirm)
 *   data-tap-done                 element: add class .done on the first touch / click (skip the welcome curtain)
 */
(function () {
    'use strict';

    /**
     * The back arrow in the header. It goes back to the previous page of THIS store. Someone who opened a saree
     * from a shared link (WhatsApp, Instagram, Google) has no such page, so the arrow takes them to the home page.
     * (history.length can't tell: it also counts pages of other sites and the pages after this one, which left
     * visitors stuck on the saree.) The phone's own back button is never touched: Google calls that "back button
     * hijacking" and punishes it in search results.
     */
    var SIGN_IN = /\/profile\/(login|register|forgot-password|reset-password|verify-email)\.php/;   // signed in since: nothing to go back to
    function goBack(home) {
        var page = function (u) { return String(u || '').split('#')[0]; };          // #reviews, #details … are the same page
        var here = page(location.href), nav = window.navigation;
        var signIn = function (u) { return SIGN_IN.test(u || '') && !SIGN_IN.test(here); };
        if (nav && nav.entries && nav.currentEntry) {
            var list = nav.entries(), i = nav.currentEntry.index - 1;                // pages of this store only
            while (i >= 0 && (page(list[i].url) === here || signIn(list[i].url))) { i--; }
            if (i < 0) { location.href = home; return; }
            try {
                var r = nav.traverseTo(list[i].key), quiet = function () {};
                if (r && r.committed) { r.committed.catch(quiet); r.finished.catch(quiet); }
            } catch (err) { location.href = home; }
            return;
        }
        // Older browsers: the page that led here must be ours. If nothing happens all the same, go home.
        if (history.length < 2 || document.referrer.indexOf(location.origin + '/') !== 0 || signIn(document.referrer)) { location.href = home; return; }
        var still = setTimeout(function () { location.href = home; }, 900);
        ['beforeunload', 'pagehide'].forEach(function (n) { window.addEventListener(n, function () { clearTimeout(still); }, { once: true }); });
        history.back();
    }

    document.addEventListener('change', function (e) {
        var el = e.target.closest && e.target.closest('[data-auto-submit]');
        if (el && el.form) { el.form.submit(); }
    });

    document.addEventListener('click', function (e) {
        var t = e.target.closest ? e.target : null;
        if (!t) return;
        var el;

        if ((el = t.closest('[data-toggle-pass]'))) {
            var input = document.getElementById(el.getAttribute('data-toggle-pass'));
            if (input) { input.type = input.type === 'password' ? 'text' : 'password'; el.classList.toggle('on'); }
            return;
        }
        if ((el = t.closest('[data-toggle-hidden]'))) {
            var box = document.getElementById(el.getAttribute('data-toggle-hidden'));
            if (box) { box.hidden = !box.hidden; }
            return;
        }
        if ((el = t.closest('[data-remove-parent]'))) {
            if (el.parentNode) { el.parentNode.remove(); }
            return;
        }
        if ((el = t.closest('[data-close-details]'))) {
            var d = el.closest('details');
            if (d) { d.open = false; }
            return;
        }
        if ((el = t.closest('[data-open-details]'))) {
            var dt = document.getElementById(el.getAttribute('data-open-details'));
            if (dt) { dt.open = true; }
            return;                                     // the link's own #hash still scrolls to it
        }
        if ((el = t.closest('[data-go-back]'))) {
            e.preventDefault();
            goBack(el.getAttribute('data-go-back') || '/');
            return;
        }
        if ((el = t.closest('[data-print]'))) {
            e.preventDefault();
            window.print();
            return;
        }
        if ((el = t.closest('[data-window-close]'))) {
            e.preventDefault();
            window.close();
        }
    });

    document.addEventListener('pointerdown', function (e) {
        var el = e.target.closest && e.target.closest('[data-tap-done]');
        if (el) { el.classList.add('done'); }
    });

    document.addEventListener('submit', function (e) {
        var f = e.target;
        if (f && f.hasAttribute && f.hasAttribute('data-ask') && !window.confirm(f.getAttribute('data-ask'))) {
            e.preventDefault();
        }
    });
})();
