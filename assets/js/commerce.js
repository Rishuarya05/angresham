/* =====================================================
   AngResham — Shopping helpers (loaded on every storefront page, after main.js)
   · Mini-cart drawer after "Add to Cart" (+ free-shipping progress)
   · Quick view modal on product cards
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
