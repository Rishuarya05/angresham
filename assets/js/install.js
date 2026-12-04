/* =====================================================
   AngResham — installable web app
   1. Registers the service worker (/sw.js) so browsers offer "Install".
   2. Shows the floating "Install app" button (includes/install-button.php):
      - Chrome / Edge / Android: uses the browser's own install prompt
      - iPhone / iPad: opens a short "Share → Add to Home Screen" guide
      - always on screen in the browser; hidden only inside the installed app
   ===================================================== */
(function () {
    'use strict';
    var BASE = (window.AG_BASE || '').replace(/\/$/, '');
    var secure = location.protocol === 'https:' || location.hostname === 'localhost' || location.hostname === '127.0.0.1';

    if ('serviceWorker' in navigator && secure) {
        var registered = false;
        var register = function () {
            if (registered) return; registered = true;
            navigator.serviceWorker.register(BASE + '/sw.js', { scope: BASE + '/', updateViaCache: 'none' }).catch(function () {});
        };
        if (document.readyState === 'complete') register();
        else { window.addEventListener('load', register); setTimeout(register, 4000); }   // do not wait forever on slow images
    }

    var wrap = document.getElementById('agInstall');
    var btn = document.getElementById('agInstallBtn');
    var sheet = document.getElementById('agIosSheet');
    if (!wrap || !btn) return;

    var standalone = (window.matchMedia && matchMedia('(display-mode: standalone)').matches) || navigator.standalone === true;
    if (standalone) return;                                        // already running as the app

    try { localStorage.removeItem('ag_install_hide'); } catch (e) {}   // the old "hide for 7 days" switch is gone

    var ua = navigator.userAgent || '';
    var isIOS = /iphone|ipad|ipod/i.test(ua) || (/Macintosh/.test(ua) && 'ontouchend' in document);
    var deferred = null;

    function show() {
        if (!wrap.hidden && wrap.classList.contains('show')) return;
        wrap.hidden = false;
        requestAnimationFrame(function () { requestAnimationFrame(function () {
            wrap.classList.add('show');
            document.body.classList.add('ag-install-on');
        }); });
    }
    function openSheet() {
        if (!sheet) return;
        sheet.hidden = false;
        requestAnimationFrame(function () { sheet.classList.add('open'); });
        document.body.style.overflow = 'hidden';
        var c = sheet.querySelector('.ai-sheet-close'); if (c) c.focus();
    }
    function closeSheet() {
        if (!sheet) return;
        sheet.classList.remove('open');
        document.body.style.overflow = '';
        setTimeout(function () { sheet.hidden = true; }, 350);
    }

    // Chrome / Edge / Android: the browser says "this site can be installed"
    window.addEventListener('beforeinstallprompt', function (e) {
        e.preventDefault();
        deferred = e;
        show();
    });
    window.addEventListener('appinstalled', function () {
        deferred = null;
        if (window.AG && typeof window.AG.toast === 'function') window.AG.toast('Installed! Find AngResham on your home screen.');
    });

    // The button is always on screen. Browsers only send their
    // "can install" signal sometimes (Chrome after some use; Safari/Firefox never), so when
    // there's no signal the button opens short steps for this browser instead.
    show();

    var isAndroid = /android/i.test(ua);
    var isEdge = /edg\//i.test(ua);
    var isSamsung = /samsungbrowser/i.test(ua);
    var isFirefox = /firefox|fxios/i.test(ua);
    var isChromium = /chrome|chromium|crios/i.test(ua) && !isEdge && !isSamsung;
    var isMacSafari = !isIOS && /macintosh/i.test(ua) && /safari/i.test(ua) && !/chrome|chromium|edg\//i.test(ua);
    var I = {
        share: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M12 3v12"/><path d="m8 7 4-4 4 4"/><path d="M6 11H5a1 1 0 0 0-1 1v8a1 1 0 0 0 1 1h14a1 1 0 0 0 1-1v-8a1 1 0 0 0-1-1h-1"/></svg>',
        add: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><rect x="4" y="4" width="16" height="16" rx="4"/><path d="M12 8v8M8 12h8"/></svg>',
        dots: '<svg viewBox="0 0 24 24" fill="currentColor"><circle cx="12" cy="5" r="1.8"/><circle cx="12" cy="12" r="1.8"/><circle cx="12" cy="19" r="1.8"/></svg>',
        install: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="4" width="18" height="13" rx="2"/><path d="M12 7v6M9 10l3 3 3-3"/><path d="M8 21h8"/></svg>',
        ok: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M20 6 9 17l-5-5"/></svg>',
        globe: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"><circle cx="12" cy="12" r="9"/><path d="M3 12h18M12 3c2.8 3 2.8 15 0 18M12 3c-2.8 3-2.8 15 0 18"/></svg>'
    };
    function guide() {
        if (!window.isSecureContext) {
            return { sub: 'Installing needs a secure (https://) address. It works on your live website once it has SSL.',
                steps: [[I.globe, 'Open the website at its <b>https://</b> address'], [I.ok, 'Then tap <b>Install app</b> again']] };
        }
        if (isIOS) return { sub: 'Add the app to your Home Screen — it opens full screen, like any other app.',
            steps: [[I.share, 'Tap the <b>Share</b> button in Safari\'s toolbar'], [I.add, 'Scroll and choose <b>Add to Home Screen</b>'], [I.ok, 'Tap <b>Add</b> — done!']] };
        if (isAndroid && isSamsung) return { sub: 'Add the app to your Home Screen in two taps.',
            steps: [[I.dots, 'Tap the <b>menu ☰</b> at the bottom'], [I.add, 'Choose <b>Add page to → Home screen</b>'], [I.ok, 'Tap <b>Add</b> — done!']] };
        if (isAndroid && isFirefox) return { sub: 'Add the app to your Home Screen in two taps.',
            steps: [[I.dots, 'Tap the <b>⋮ menu</b>'], [I.add, 'Choose <b>Install</b> or <b>Add to Home screen</b>'], [I.ok, 'Confirm — done!']] };
        if (isAndroid) return { sub: 'Add the app to your Home Screen in two taps.',
            steps: [[I.dots, 'Tap the <b>⋮ menu</b> at the top right'], [I.add, 'Choose <b>Install app</b> or <b>Add to Home screen</b>'], [I.ok, 'Tap <b>Install</b> — done!']] };
        if (isEdge) return { sub: 'Install it on this computer — it opens in its own window, like any other app.',
            steps: [[I.install, 'Click the <b>App available</b> icon at the right of the address bar'], [I.dots, 'Or open the <b>… menu → Apps → Install this site as an app</b>'], [I.ok, 'Click <b>Install</b> — done!']] };
        if (isChromium) return { sub: 'Install it on this computer — it opens in its own window, like any other app.',
            steps: [[I.install, 'Click the <b>install icon</b> at the right of the address bar'], [I.dots, 'Or open the <b>⋮ menu → Cast, save and share → Install page as app</b>'], [I.ok, 'Click <b>Install</b> — done!']] };
        if (isMacSafari) return { sub: 'Add it to your Dock — it opens in its own window.',
            steps: [[I.share, 'Click <b>File</b> (or the Share button) in Safari'], [I.add, 'Choose <b>Add to Dock</b>'], [I.ok, 'Click <b>Add</b> — done!']] };
        return { sub: 'This browser can\'t install websites as apps.',
            steps: [[I.globe, 'Open this website in <b>Chrome</b> or <b>Edge</b>'], [I.ok, 'Then click <b>Install app</b> again']] };
    }
    function openGuide() {
        if (!sheet) return;
        var g = guide();
        var sub = sheet.querySelector('.ai-sheet-sub'), list = sheet.querySelector('.ai-steps');
        if (sub) sub.innerHTML = g.sub;
        if (list) list.innerHTML = g.steps.map(function (s) { return '<li><span class="ai-step-ic">' + s[0] + '</span><span>' + s[1] + '</span></li>'; }).join('');
        openSheet();
    }

    btn.addEventListener('click', function () {
        if (deferred && !isIOS) {
            var ev = deferred; deferred = null;
            try { ev.prompt(); } catch (err) { deferred = ev; openGuide(); return; }
            if (ev.userChoice) {
                ev.userChoice.then(function () {}, function () {});
            }
        } else {
            openGuide();
        }
    });
    if (sheet) {
        sheet.addEventListener('click', function (e) {
            if (e.target === sheet || e.target.closest('[data-ai-close]')) closeSheet();
        });
        document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && !sheet.hidden) closeSheet(); });
    }
})();
