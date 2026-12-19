/* =====================================================
   AngResham — cookie consent (includes/cookie-consent.php)
   Loaded before main.js so AGConsent exists when the store
   scripts decide whether to save optional browser storage.
   ===================================================== */
(function () {
    'use strict';
    var NAME = 'ag_consent', VERSION = '1', DAYS = 180;
    var OPTIONAL_KEYS = ['ag_viewed', 'ag_recent_searches'];   // the "Preferences" group

    function read() {
        var m = document.cookie.match(/(?:^|;\s*)ag_consent=([^;]*)/);
        var v = m ? decodeURIComponent(m[1]) : '';
        return /^1:[np]$/.test(v) ? v : '';
    }
    function write(prefs) {
        var v = VERSION + ':' + (prefs ? 'p' : 'n');
        document.cookie = NAME + '=' + v + '; Max-Age=' + (DAYS * 86400) + '; Path=/; SameSite=Lax' +
            (location.protocol === 'https:' ? '; Secure' : '');
        if (!prefs) {
            OPTIONAL_KEYS.forEach(function (k) { try { localStorage.removeItem(k); } catch (e) {} });
        }
    }

    window.AGConsent = {
        decided: function () { return read() !== ''; },
        allows: function (group) {
            if (group === 'necessary') return true;
            return group === 'preferences' && read() === '1:p';
        },
        open: function () { openBanner(true); }
    };

    var box = document.getElementById('agCookie');
    if (!box) return;
    var prefsPanel = box.querySelector('#ccPrefs');
    var toggle = box.querySelector('#ccPrefToggle');
    var btn = function (k) { return box.querySelector('[data-cc="' + k + '"]'); };

    function showPrefs(on) {
        prefsPanel.hidden = !on;
        btn('choose').hidden = on;
        btn('choose').setAttribute('aria-expanded', on ? 'true' : 'false');
        btn('save').hidden = !on;
        btn('all').hidden = on;
    }
    function openBanner(withPrefs) {
        toggle.checked = read() === '1:p';
        box.hidden = false;
        showPrefs(!!withPrefs);
        document.body.classList.add('cc-open');
        requestAnimationFrame(function () { box.classList.add('show'); });
        if (withPrefs) setTimeout(function () { toggle.focus({ preventScroll: true }); }, 60);
    }
    function closeBanner(msg) {
        box.classList.remove('show');
        document.body.classList.remove('cc-open');
        setTimeout(function () { box.hidden = true; }, 350);
        if (msg && window.AG && AG.toast) AG.toast(msg);
    }

    box.addEventListener('click', function (ev) {
        var b = ev.target.closest('[data-cc]');
        if (!b) return;
        switch (b.getAttribute('data-cc')) {
            case 'choose':    showPrefs(true); toggle.focus({ preventScroll: true }); break;
            case 'necessary': write(false); closeBanner('Saved: necessary cookies only'); break;
            case 'all':       write(true);  closeBanner('Saved: all cookies allowed'); break;
            case 'save':      write(toggle.checked); closeBanner('Your cookie choices are saved'); break;
        }
    });

    // "Cookie settings" links (footer, Cookie Policy page) open the banner with the switches showing
    document.addEventListener('click', function (ev) {
        var t = ev.target.closest('[data-cookie-settings]');
        if (!t) return;
        ev.preventDefault();
        openBanner(true);
    });

    if (!read()) {
        box.hidden = false;
        document.body.classList.add('cc-open');
        // let the page (and the homepage welcome curtain) settle before sliding in
        setTimeout(function () { box.classList.add('show'); }, document.querySelector('.lx-intro') ? 1800 : 500);
    } else {
        box.hidden = true;
    }
})();
