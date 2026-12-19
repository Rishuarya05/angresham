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
 *   data-go-back="url"            button: browser back, or go to url when there is no history
 *   data-print                    button: print the page
 *   data-window-close             link/button: close this window (print previews opened in a new tab)
 *   data-ask="question"           <form>: ask before submitting (storefront; admin pages use data-confirm)
 *   data-tap-done                 element: add class .done on the first touch / click (skip the welcome curtain)
 */
(function () {
    'use strict';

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
            if (history.length > 1) { history.back(); } else { location.href = el.getAttribute('data-go-back') || '/'; }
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
