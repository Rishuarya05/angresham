/* =====================================================
   AngResham — Shopping helpers (loaded on every storefront page, after main.js)
   · Mini-cart drawer after "Add to Cart" (+ free-shipping progress)
   · Quick view modal on product cards
   · Share a saree (the phone's own share menu, or our sheet)
   · Recently viewed (remembered in this browser)
   · Search-as-you-type suggestions on the header search bar
   Cart / wishlist data still flows through main.js (window.AG).
   ===================================================== */
(function () {
    'use strict';
    var BASE = (window.AG_BASE || '').replace(/\/$/, '');
    var RECENT_KEY = 'ag_viewed';
    var reduce = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    var XHR = { 'X-Requested-With': 'XMLHttpRequest' };

    function esc(s) { var d = document.createElement('div'); d.textContent = s == null ? '' : String(s); return d.innerHTML; }
    function readJSON(k) { try { return JSON.parse(localStorage.getItem(k)) || []; } catch (e) { return []; } }
    function writeJSON(k, v) { try { localStorage.setItem(k, JSON.stringify(v)); } catch (e) {} }
    function svg(path) { return '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">' + path + '</svg>'; }

    /* Focus trap + Escape for the overlays below */
    var openLayer = null, lastFocus = null;
    function openOverlay(el) {
        lastFocus = document.activeElement;
        openLayer = el;
        el.classList.add('open');
        el.setAttribute('aria-hidden', 'false');
        document.body.style.overflow = 'hidden';
        var f = el.querySelector('[data-close]');
        if (f) setTimeout(function () { f.focus(); }, 50);
    }
    function closeOverlay(el) {
        el = el || openLayer;
        if (!el) return;
        el.classList.remove('open');
        el.setAttribute('aria-hidden', 'true');
        document.body.style.overflow = '';
        openLayer = null;
        if (lastFocus && lastFocus.focus) lastFocus.focus();
    }
    document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && openLayer) closeOverlay(); });

    /* =====================================================
       Mini-cart drawer
       ===================================================== */
    var onCartPage = /\/cart\/?(index\.php)?$/.test(location.pathname) || /\/checkout\//.test(location.pathname);
    var mini = document.createElement('div');
    mini.className = 'mini-cart';
    mini.setAttribute('aria-hidden', 'true');
    mini.innerHTML =
        '<div class="mc-backdrop" data-close></div>' +
        '<aside class="mc-panel" role="dialog" aria-modal="true" aria-label="Your cart">' +
            '<header class="mc-head"><div><span class="lx-eyebrow">Your selection</span><h3>Shopping Bag</h3></div>' +
            '<button type="button" class="mc-x" data-close aria-label="Close">' + svg('<path d="M6 6l12 12M18 6 6 18"/>') + '</button></header>' +
            '<div class="mc-ship" data-mc-ship></div>' +
            '<div class="mc-items" data-mc-items><p class="mc-empty">Loading…</p></div>' +
            '<footer class="mc-foot" data-mc-foot></footer>' +
        '</aside>';
    document.body.appendChild(mini);
    mini.addEventListener('click', function (e) { if (e.target.closest('[data-close]')) closeOverlay(mini); });

    function renderMini(res) {
        var items = mini.querySelector('[data-mc-items]');
        var foot = mini.querySelector('[data-mc-foot]');
        var ship = mini.querySelector('[data-mc-ship]');
        if (!res || !res.count) {
            items.innerHTML = '<div class="mc-empty"><p>Your bag is empty.</p><a class="btn btn-primary" href="' + BASE + '/products/">Explore Sarees</a></div>';
            foot.innerHTML = ''; ship.innerHTML = '';
            return;
        }
        items.innerHTML = res.items.map(function (i) {
            return '<div class="mc-line"><img src="' + esc(i.image) + '" alt=""><div><b>' + esc(i.name) + '</b><small>Qty ' + esc(i.qty) + '</small></div><span>' + esc(i.line) + '</span></div>';
        }).join('');
        var s = res.summary || {};
        var left = Number(s.free_left || 0), payable = Number(s.payable || 0);
        var pct = left > 0 ? Math.max(6, Math.min(100, payable / (payable + left) * 100)) : 100;
        ship.innerHTML = '<p>' + (left > 0
            ? 'Add <b>₹' + Math.ceil(left).toLocaleString('en-IN') + '</b> more for <b>FREE shipping</b>'
            : '✦ You’ve unlocked <b>FREE shipping</b>') + '</p><div class="mc-bar"><i style="width:' + pct + '%"></i></div>';
        foot.innerHTML =
            '<div class="mc-total"><span>Total</span><b>' + esc(s.total) + '</b></div>' +
            '<p class="mc-note">Shipping ' + esc(s.shipping) + ' · Inclusive of all taxes</p>' +
            '<a class="btn btn-primary btn-block" href="' + BASE + '/checkout/">Checkout</a>' +
            '<a class="btn btn-outline btn-block" href="' + BASE + '/cart/">View bag</a>';
    }
    function loadMini() {
        var items = window.AG ? window.AG.Cart.all() : [];
        var body = new URLSearchParams({ items: JSON.stringify(items), preview: '1' });
        return fetch(BASE + '/cart/cart.php', { method: 'POST', headers: Object.assign({ 'Content-Type': 'application/x-www-form-urlencoded' }, XHR), body: body.toString() })
            .then(function (r) { return r.json(); }).then(renderMini).catch(function () { renderMini(null); });
    }
    function showMini() { loadMini(); openOverlay(mini); }

    // Open after an add-to-cart (main.js has already updated the browser cart by then)
    document.addEventListener('click', function (e) {
        var b = e.target.closest && e.target.closest('[data-add-cart]');
        if (!b || b.disabled || b.classList.contains('is-disabled') || onCartPage) return;
        setTimeout(showMini, reduce ? 0 : 650);
        if (qv.classList.contains('open')) closeOverlay(qv);
    });
    // Desktop header bag icon opens the drawer instead of leaving the page
    document.addEventListener('click', function (e) {
        var a = e.target.closest && e.target.closest('.site-header a.icon-btn[href$="cart/"]');
        if (!a || onCartPage || e.metaKey || e.ctrlKey) return;
        e.preventDefault();
        showMini();
    });

    /* =====================================================
       Quick view
       ===================================================== */
    var qv = document.createElement('div');
    qv.className = 'qv-modal';
    qv.setAttribute('aria-hidden', 'true');
    qv.innerHTML = '<div class="qv-backdrop" data-close></div><div class="qv-dialog" role="dialog" aria-modal="true" aria-label="Quick view">' +
        '<button type="button" class="mc-x qv-x" data-close aria-label="Close">' + svg('<path d="M6 6l12 12M18 6 6 18"/>') + '</button><div class="qv-body" data-qv-body></div></div>';
    document.body.appendChild(qv);
    qv.addEventListener('click', function (e) {
        if (e.target.closest('[data-close]')) { closeOverlay(qv); return; }
        var t = e.target.closest('[data-qv-thumb]');
        if (t) {
            var main = qv.querySelector('[data-qv-main]');
            if (main) { main.src = t.getAttribute('data-qv-thumb'); main.classList.remove('lx-swap'); void main.offsetWidth; main.classList.add('lx-swap'); }
            qv.querySelectorAll('[data-qv-thumb]').forEach(function (x) { x.classList.toggle('active', x === t); });
        }
    });
    document.addEventListener('click', function (e) {
        var b = e.target.closest && e.target.closest('[data-quick-view]');
        if (!b) return;
        e.preventDefault();
        var body = qv.querySelector('[data-qv-body]');
        body.innerHTML = '<p class="qv-loading">Unfolding the saree…</p>';
        openOverlay(qv);
        fetch(BASE + '/products/quick-view.php?id=' + encodeURIComponent(b.getAttribute('data-quick-view')), { headers: XHR })
            .then(function (r) { return r.json(); })
            .then(function (res) {
                body.innerHTML = res.success ? res.html : '<p class="qv-loading">' + esc(res.message || 'Not available.') + '</p>';
                if (window.AG && window.AG.markWishlisted) window.AG.markWishlisted(body);
            })
            .catch(function () { body.innerHTML = '<p class="qv-loading">Could not load this saree. Please try again.</p>'; });
    });

    /* =====================================================
       Share a saree: any [data-share] button inside an element with data-share-url / -title / -text … (product page).
       Phones open their own share menu (WhatsApp, Instagram, SMS …). Computers, and app browsers without one, get this sheet.
       ===================================================== */
    var sheet = null, sharing = false;
    var WAYS = [
        ['wa', 'WhatsApp', '<svg viewBox="0 0 32 32" fill="currentColor" aria-hidden="true"><path d="M16 3C9.4 3 4 8.4 4 15c0 2.1.6 4.1 1.6 5.9L4 29l8.3-1.6c1.7.9 3.6 1.4 5.7 1.4 6.6 0 12-5.4 12-12S22.6 3 16 3Zm0 21.8c-1.8 0-3.5-.5-5-1.4l-.4-.2-3.6.7.7-3.5-.2-.4c-1-1.6-1.5-3.4-1.5-5.3 0-5.4 4.4-9.8 9.8-9.8s9.8 4.4 9.8 9.8-4.4 9.8-9.9 9.8Zm5.4-7.3c-.3-.1-1.8-.9-2-1-.3-.1-.5-.1-.7.1-.2.3-.7 1-.9 1.2-.2.2-.3.2-.6.1-1.8-.9-3-1.6-4.2-3.6-.3-.5.3-.5.8-1.6.1-.2 0-.4 0-.5 0-.1-.7-1.6-.9-2.2-.2-.6-.5-.5-.7-.5h-.6c-.2 0-.5.1-.8.4-.3.3-1 1-1 2.5s1.1 2.9 1.2 3.1c.2.2 2.2 3.4 5.3 4.7 2 .8 2.7.9 3.7.8.6-.1 1.8-.8 2.1-1.5.3-.7.3-1.4.2-1.5-.1-.2-.3-.2-.6-.3Z"/></svg>',
            function (d) { return 'https://wa.me/?text=' + encodeURIComponent(d.text + '\n' + d.url); }],
        ['fb', 'Facebook', '<svg viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M13.5 21v-7.6h2.6l.4-3h-3V8.5c0-.9.3-1.5 1.6-1.5h1.6V4.3c-.3 0-1.2-.1-2.3-.1-2.3 0-3.9 1.4-3.9 4v2.2H7.9v3h2.6V21h3Z"/></svg>',
            function (d) { return 'https://www.facebook.com/sharer/sharer.php?u=' + encodeURIComponent(d.url); }],
        ['pin', 'Pinterest', '<svg viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M12.2 3.2c-4.9 0-7.4 3.3-7.4 6.3 0 1.8.7 3.4 2.1 4 .2.1.5 0 .5-.2l.2-.9c.1-.3 0-.4-.1-.6-.4-.5-.7-1.2-.7-2.1 0-2.7 2-5.2 5.3-5.2 2.9 0 4.5 1.8 4.5 4.1 0 3.1-1.4 5.7-3.4 5.7-1.1 0-2-.9-1.7-2.1.3-1.4 1-2.8 1-3.8 0-.9-.5-1.6-1.4-1.6-1.1 0-2 1.2-2 2.7 0 1 .3 1.7.3 1.7l-1.4 5.8c-.4 1.7-.1 3.8 0 4 0 .1.2.2.2.1.1-.1 1.4-1.7 1.8-3.4l.7-2.8c.4.7 1.4 1.3 2.5 1.3 3.3 0 5.6-3 5.6-7.1-.1-3.1-2.7-5.9-6.6-5.9Z"/></svg>',
            function (d) { return 'https://www.pinterest.com/pin/create/button/?url=' + encodeURIComponent(d.url) + '&media=' + encodeURIComponent(d.photo) + '&description=' + encodeURIComponent(d.text); }],
        ['tg', 'Telegram', '<svg viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M20.7 4.2 3.4 10.9c-1 .4-1 1.1-.1 1.4l4.3 1.4 1.7 5.2c.2.6.4.8.8.8s.6-.2.9-.5l2.1-2 4.3 3.2c.8.4 1.4.2 1.6-.7l2.9-13.7c.3-1.2-.4-1.7-1.2-1.8ZM9 13.3l8.1-5.1c.4-.2.7-.1.4.2l-6.7 6-.3 2.9L9 13.3Z"/></svg>',
            function (d) { return 'https://t.me/share/url?url=' + encodeURIComponent(d.url) + '&text=' + encodeURIComponent(d.text); }],
        ['mail', 'Email', '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3.5" y="5.5" width="17" height="13" rx="2.5"/><path d="m4.5 7.5 7.5 6 7.5-6"/></svg>',
            function (d) { return 'mailto:?subject=' + encodeURIComponent(d.title) + '&body=' + encodeURIComponent(d.text + '\n\n' + d.url); }]
    ];
    function copyText(text, done) {
        var old = function () {                        // older browsers and http:// pages
            var t = document.createElement('textarea');
            t.value = text; t.setAttribute('readonly', ''); t.style.cssText = 'position:fixed;top:0;left:0;opacity:0';
            document.body.appendChild(t); t.select();
            var ok = false; try { ok = document.execCommand('copy'); } catch (e) {}
            t.remove(); done(ok);
        };
        if (navigator.clipboard && window.isSecureContext) navigator.clipboard.writeText(text).then(function () { done(true); }, old);
        else old();
    }
    function openShare(d) {
        if (!sheet) {
            sheet = document.createElement('div');
            sheet.className = 'share-modal';
            sheet.setAttribute('aria-hidden', 'true');
            document.body.appendChild(sheet);
            sheet.addEventListener('click', function (e) {
                if (e.target.closest('[data-close]')) { closeOverlay(sheet); return; }
                var c = e.target.closest('[data-sh-copy]');
                if (!c) return;
                var box = sheet.querySelector('.sh-link input');
                copyText(box.value, function (ok) {
                    if (!ok) { box.focus(); box.select(); }
                    c.textContent = ok ? 'Copied ✓' : 'Press Ctrl C';
                    c.classList.toggle('done', ok);
                    clearTimeout(c._t); c._t = setTimeout(function () { c.textContent = 'Copy link'; c.classList.remove('done'); }, 2400);
                });
            });
        }
        sheet.innerHTML = '<div class="sh-backdrop" data-close></div>' +
            '<div class="sh-panel" role="dialog" aria-modal="true" aria-label="Share this saree">' +
                '<button type="button" class="mc-x sh-x" data-close aria-label="Close">' + svg('<path d="M6 6l12 12M18 6 6 18"/>') + '</button>' +
                '<div class="sh-item">' + (d.thumb ? '<img src="' + esc(d.thumb) + '" alt="">' : '') +
                    '<div><span class="lx-eyebrow">Share this saree</span><b>' + esc(d.title) + '</b><em>' + esc(d.price) + '</em></div></div>' +
                '<div class="sh-ways">' + WAYS.filter(function (w) { return w[0] !== 'pin' || d.photo; }).map(function (w) {
                    return '<a class="sh-way sh-' + w[0] + '" href="' + esc(w[3](d)) + '"' + (w[0] === 'mail' ? '' : ' target="_blank" rel="noopener"') + '><i>' + w[2] + '</i>' + w[1] + '</a>';
                }).join('') + '</div>' +
                '<div class="sh-link"><input type="text" readonly value="' + esc(d.url) + '" aria-label="Link to this saree"><button type="button" class="btn btn-primary" data-sh-copy>Copy link</button></div>' +
            '</div>';
        void sheet.offsetWidth;                        // so it slides in the first time too
        openOverlay(sheet);
    }
    document.addEventListener('click', function (e) {
        var b = e.target.closest && e.target.closest('[data-share]');
        var from = b && b.closest('[data-share-url]');
        if (!from) return;
        e.preventDefault();
        var g = function (k) { return from.getAttribute('data-share-' + k) || ''; };
        var d = { url: g('url'), title: g('title'), text: g('text') || g('title'), price: g('price'), thumb: g('thumb'), photo: g('photo') };
        if (navigator.share && window.matchMedia('(pointer: coarse)').matches) {
            if (sharing) return;                       // the menu is already open
            sharing = true;
            navigator.share({ title: d.title, text: d.text, url: d.url })
                .catch(function (err) { if (!err || err.name !== 'AbortError') openShare(d); })      // AbortError = the customer closed the menu
                .then(function () { sharing = false; });
            return;
        }
        openShare(d);
    });

    /* =====================================================
       Recently viewed
       ===================================================== */
    var recentBox = document.querySelector('[data-recent]');
    var current = recentBox ? parseInt(recentBox.getAttribute('data-current') || '0', 10) : 0;
    var viewed = readJSON(RECENT_KEY).map(Number).filter(Boolean);
    // remembered only with the visitor's "Preferences" cookie consent (assets/js/cookie-consent.js)
    var mayRemember = !window.AGConsent || AGConsent.allows('preferences');
    if (current && mayRemember) {
        viewed = [current].concat(viewed.filter(function (id) { return id !== current; })).slice(0, 12);
        writeJSON(RECENT_KEY, viewed);
    }
    // ‹ › buttons for a horizontal rail (desktop); phones simply swipe
    function setupRail(box) {
        var rail = box.querySelector('[data-recent-grid]'), nav = box.querySelector('[data-rail-nav]');
        if (!rail || !nav) return;
        var prev = nav.querySelector('[data-rail-prev]'), next = nav.querySelector('[data-rail-next]');
        var update = function () {
            var max = rail.scrollWidth - rail.clientWidth - 2;
            nav.hidden = max <= 0;
            prev.disabled = rail.scrollLeft <= 2;
            next.disabled = rail.scrollLeft >= max;
        };
        var step = function (dir) { rail.scrollBy({ left: dir * Math.max(200, rail.clientWidth * 0.8), behavior: 'smooth' }); };
        prev.addEventListener('click', function () { step(-1); });
        next.addEventListener('click', function () { step(1); });
        rail.addEventListener('scroll', update, { passive: true });
        window.addEventListener('resize', update);
        update(); setTimeout(update, 500);
    }

    if (recentBox) {
        var show = viewed.filter(function (id) { return id !== current; }).slice(0, 8);
        if (show.length) {
            fetch(BASE + '/products/recent.php?ids=' + show.join(','), { headers: XHR })
                .then(function (r) { return r.json(); })
                .then(function (res) {
                    if (!res.count) return;
                    recentBox.querySelector('[data-recent-grid]').innerHTML = res.html;
                    recentBox.classList.remove('hide');
                    setupRail(recentBox);
                    if (window.AG) { window.AG.markWishlisted && window.AG.markWishlisted(recentBox); window.AG.markCarted && window.AG.markCarted(recentBox); }
                })
                .catch(function () {});
        }
    }

    /* =====================================================
       Search box: words that type themselves ("Search for Tussar Silk|")
       Words come from the store itself (window.AG_HINTS), so every one finds sarees. It is a picture on top of
       the empty field, never text inside it; runs only while the box is on screen and nothing is typed.
       Reduced motion = the ordinary placeholder.
       ===================================================== */
    (function () {
        var words = window.AG_HINTS || [];
        if (!words.length || !('IntersectionObserver' in window) || window.matchMedia('(prefers-reduced-motion: reduce)').matches) return;
        document.querySelectorAll('input[data-type-hints]').forEach(function (input) {
            var form = input.closest('form');
            if (!form) return;
            if (getComputedStyle(form).position === 'static') form.style.position = 'relative';
            var el = document.createElement('span');
            el.className = 'th';
            el.setAttribute('aria-hidden', 'true');
            el.innerHTML = '<span>Search for</span><b></b><i></i>';
            input.insertAdjacentElement('afterend', el);
            var out = el.querySelector('b'), w = 0, n = 0, back = false, timer = null, seen = false;

            function place() {                         // exactly over the field's own text
                var cs = getComputedStyle(input), pad = parseFloat(cs.paddingLeft) || 0;
                el.style.left = (input.offsetLeft + pad) + 'px';
                el.style.top = input.offsetTop + 'px';
                el.style.height = input.offsetHeight + 'px';
                el.style.width = Math.max(0, input.offsetWidth - pad) + 'px';
                el.style.fontSize = cs.fontSize;
            }
            function step() {
                timer = null;
                if (!seen || document.hidden || input.value) return;
                var word = words[w % words.length], wait;
                if (!back) {
                    n++;
                    wait = n >= word.length ? 1900 : 62 + Math.random() * 55;
                    if (n >= word.length) back = true;
                    el.classList.toggle('is-typing', !back);
                } else {
                    n--;
                    wait = n <= 0 ? 380 : 32;
                    el.classList.toggle('is-typing', n > 0);
                    if (n <= 0) { back = false; w++; }
                }
                out.textContent = word.slice(0, Math.max(0, n));
                timer = setTimeout(step, wait);
            }
            function sync() {
                var on = !input.value;
                el.hidden = !on;
                input.classList.toggle('th-on', on);
                if (on && seen && !document.hidden) { if (!timer) timer = setTimeout(step, 250); }
                else { clearTimeout(timer); timer = null; }
            }
            new IntersectionObserver(function (en) {
                seen = en[en.length - 1].isIntersecting;
                if (seen) place();
                sync();
            }).observe(input);
            input.addEventListener('input', sync);
            input.addEventListener('focus', sync);
            input.addEventListener('blur', sync);
            document.addEventListener('visibilitychange', sync);
            window.addEventListener('pageshow', sync);
            // other scripts empty or fill the field without an event (a popular-search chip, the ×)
            document.addEventListener('click', function () { setTimeout(sync, 0); });
            if ('ResizeObserver' in window) new ResizeObserver(place).observe(input);
        });
    })();

    /* =====================================================
       Search suggestions (header search bar)
       ===================================================== */
    document.querySelectorAll('input[data-suggest]').forEach(function (input) {
        var form = input.closest('form');
        var box = document.createElement('div');
        box.className = 'suggest-pop';
        box.setAttribute('role', 'listbox');
        box.hidden = true;
        form.style.position = 'relative';
        form.appendChild(box);
        input.setAttribute('aria-autocomplete', 'list');
        var timer = null, seq = 0, active = -1;

        function close() { box.hidden = true; active = -1; }
        function highlight(n) {
            var opts = box.querySelectorAll('.sg-item');
            if (!opts.length) return;
            active = (n + opts.length) % opts.length;
            opts.forEach(function (o, i) { o.classList.toggle('active', i === active); });
        }
        input.addEventListener('input', function () {
            var q = input.value.trim();
            clearTimeout(timer);
            if (q.length < 2) { close(); return; }
            timer = setTimeout(function () {
                var mine = ++seq;
                fetch(BASE + '/search/suggest.php?q=' + encodeURIComponent(q), { headers: XHR })
                    .then(function (r) { return r.json(); })
                    .then(function (res) {
                        if (mine !== seq) return;
                        if (!res.items || !res.items.length) {
                            box.innerHTML = '<p class="sg-none">No sarees match “' + esc(q) + '” yet.</p>';
                        } else {
                            box.innerHTML = res.items.map(function (it) {
                                return '<a class="sg-item" role="option" href="' + esc(it.url) + '"><img src="' + esc(it.image) + '" alt=""><span><b>' + esc(it.name) + '</b><small>' + esc(it.cat) + '</small></span><em>' + esc(it.price) + (it.mrp ? ' <s>' + esc(it.mrp) + '</s>' : '') + '</em></a>';
                            }).join('') + '<a class="sg-all" href="' + esc(res.all) + '">See all results for “' + esc(q) + '” →</a>';
                        }
                        box.hidden = false; active = -1;
                    })
                    .catch(close);
            }, 220);
        });
        input.addEventListener('keydown', function (e) {
            if (box.hidden) return;
            if (e.key === 'ArrowDown') { e.preventDefault(); highlight(active + 1); }
            else if (e.key === 'ArrowUp') { e.preventDefault(); highlight(active - 1); }
            else if (e.key === 'Enter' && active > -1) {
                var opt = box.querySelectorAll('.sg-item')[active];
                if (opt) { e.preventDefault(); location.href = opt.href; }
            } else if (e.key === 'Escape') { close(); }
        });
        document.addEventListener('click', function (e) { if (!form.contains(e.target)) close(); });
        form.addEventListener('submit', function (e) { if (!input.value.trim()) e.preventDefault(); });
    });
})();
