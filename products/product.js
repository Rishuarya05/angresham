/* =====================================================
   AngResham — Product listing interactions
   Drawer open/close + live (AJAX) filtering & sorting.
   Falls back to normal form GET submit if fetch fails.
   ===================================================== */
(function () {
    'use strict';
    const BASE = (window.AG_BASE || '').replace(/\/$/, '');

    const overlay = document.getElementById('filterOverlay');
    const drawer  = document.getElementById('filterDrawer');
    const closeBtn = document.getElementById('closeFilters');
    const form    = document.getElementById('filterForm');
    const sortSel = document.getElementById('sortSelect');
    const sortHidden = document.getElementById('filterSort');
    const grid    = document.getElementById('productGrid');
    const countEl = document.getElementById('resultCount');

    function openDrawer() { drawer.classList.add('show'); overlay.classList.add('show'); drawer.setAttribute('aria-hidden', 'false'); }
    function closeDrawer() { drawer.classList.remove('show'); overlay.classList.remove('show'); drawer.setAttribute('aria-hidden', 'true'); }

    document.querySelectorAll('[data-open-filters]').forEach(function (b) { b.addEventListener('click', openDrawer); });
    if (closeBtn) closeBtn.addEventListener('click', closeDrawer);
    if (overlay) overlay.addEventListener('click', closeDrawer);

    // Sort pills → drive the hidden <select id="sortSelect">
    document.querySelectorAll('[data-sort]').forEach(function (pill) {
        pill.addEventListener('click', function () {
            document.querySelectorAll('[data-sort]').forEach(function (x) { x.classList.remove('active'); });
            pill.classList.add('active');
            if (sortSel) sortSel.value = pill.getAttribute('data-sort');
            applyFilters(true);
        });
    });

    function currentParams() {
        const data = new FormData(form);
        if (sortSel) data.set('sort', sortSel.value);
        const p = new URLSearchParams();
        for (const [k, v] of data.entries()) { if (v !== '') p.set(k, v); }
        return p;
    }

    // The page name, trail and filter buttons follow the chosen filters, so the page never says one thing and shows another
    function setHeading(h) {
        const put = function (sel, text) { document.querySelectorAll(sel).forEach(function (el) { el.textContent = text; }); };
        put('.header-title', h.name);
        put('.lx-phero-sub', h.sub);
        Object.keys(h.tiles).forEach(function (k) { put('[data-tile="' + k + '"]', h.tiles[k]); });
        const t = document.querySelector('.lx-phero-title');
        if (t) {
            t.textContent = h.title + ' ';
            if (h.accent) { const em = document.createElement('em'); em.textContent = h.accent; t.appendChild(em); }
        }
        const trail = document.querySelector('.lx-crumbs');
        if (trail) {
            while (trail.children.length > 1) trail.lastElementChild.remove();      // "Home" stays
            const add = function (text, href) {
                const sep = document.createElement('span'); sep.className = 'sep'; sep.setAttribute('aria-hidden', 'true'); sep.textContent = '✦';
                const el = document.createElement(href ? 'a' : 'span');
                if (href) el.href = href; else el.setAttribute('aria-current', 'page');
                el.textContent = text;
                trail.append(' ', sep, ' ', el);
            };
            add('Shop', h.all ? '' : BASE + '/products/');
            if (!h.all) add(h.name, '');
        }
        document.title = h.name + ' — AngResham';
    }

    function applyFilters(push) {
        const params = currentParams();
        if (sortHidden && sortSel) sortHidden.value = sortSel.value;
        if (grid) grid.classList.add('loading');

        fetch(BASE + '/products/filter-products.php?' + params.toString(), {
            headers: { 'X-Requested-With': 'XMLHttpRequest' }
        })
        .then(r => r.json())
        .then(res => {
            if (grid) { grid.innerHTML = res.html; grid.classList.remove('loading'); }
            if (countEl) countEl.textContent = res.count;
            if (moreBtn) { moreBtn.dataset.page = '1'; moreBtn.classList.toggle('hide', !res.has_more); }
            if (res.heading) setHeading(res.heading);
            if (window.AG) { window.AG.refreshBadges(); }
            // re-mark wishlisted hearts + "Added ✓" cart state on the fresh cards
            const ids = (window.AG && window.AG.Wish.all()) || [];
            grid.querySelectorAll('.wish-btn[data-id][data-wish]').forEach(b => {
                if (ids.includes(b.getAttribute('data-id'))) b.classList.add('active');
            });
            if (window.AG && window.AG.markCarted) window.AG.markCarted(grid);
            if (push && history.replaceState) {
                const qs = params.toString();
                history.replaceState(null, '', BASE + '/products/' + (qs ? '?' + qs : ''));
            }
            closeDrawer();
        })
        .catch(() => { form.submit(); });
    }

    if (form) {
        form.addEventListener('submit', function (e) { e.preventDefault(); applyFilters(true); });
    }

    /* ---------- Load more (pagination) ---------- */
    const moreBtn = document.getElementById('loadMore');
    if (moreBtn && form) {
        moreBtn.addEventListener('click', function () {
            const next = (parseInt(moreBtn.dataset.page || '1', 10) || 1) + 1;
            const params = currentParams();
            params.set('page', String(next));
            moreBtn.disabled = true;
            moreBtn.textContent = 'Loading…';
            fetch(BASE + '/products/filter-products.php?' + params.toString(), { headers: { 'X-Requested-With': 'XMLHttpRequest' } })
                .then(r => r.json())
                .then(res => {
                    const list = grid && grid.querySelector('.product-grid');
                    if (list && res.html) {
                        const tmp = document.createElement('div');
                        tmp.innerHTML = res.html;
                        const added = Array.prototype.slice.call(tmp.children);
                        added.forEach(el => list.appendChild(el));
                        if (window.AG) {
                            window.AG.markWishlisted && window.AG.markWishlisted(list);
                            window.AG.markCarted && window.AG.markCarted(list);
                        }
                    }
                    moreBtn.dataset.page = String(next);
                    moreBtn.classList.toggle('hide', !res.has_more);
                })
                .catch(() => {})
                .finally(() => { moreBtn.disabled = false; moreBtn.textContent = 'Load more sarees'; });
        });
    }
    if (sortSel) {
        sortSel.addEventListener('change', function () { applyFilters(true); });
    }

    /* ---------- Product details: gallery thumbnails ---------- */
    const mainImg = document.getElementById('pdMainImage');
    if (mainImg) {
        document.querySelectorAll('.pd-thumb').forEach(function (t) {
            t.addEventListener('click', function () {
                mainImg.src = t.getAttribute('data-full');
                document.querySelectorAll('.pd-thumb').forEach(x => x.classList.remove('active'));
                t.classList.add('active');
            });
        });
    }

    /* ---------- Buy Now: add to cart then go to checkout ---------- */
    document.addEventListener('click', function (e) {
        const b = e.target.closest('[data-buy-now]');
        if (!b) return;
        e.preventDefault();
        const id = b.getAttribute('data-buy-now');
        if (window.AG) { window.AG.Cart.add(id, 1); window.AG.refreshBadges(); }
        location.href = BASE + '/checkout/';
    });

    /* ---------- Delivery pincode checker ---------- */
    const pinBtn = document.getElementById('pinCheck');
    const pinInput = document.getElementById('pincodeInput');
    const pinMsg = document.getElementById('deliveryMsg');
    if (pinBtn && pinInput && pinMsg) {
        const check = function () {
            const pin = (pinInput.value || '').trim();
            if (!/^\d{6}$/.test(pin)) {
                pinMsg.textContent = 'Please enter a valid 6-digit pincode.';
                pinMsg.className = 'delivery-msg no';
                return;
            }
            pinMsg.textContent = 'Checking…';
            pinMsg.className = 'delivery-msg';
            fetch(BASE + '/shipment/check-serviceability.php?pincode=' + pin, { headers: { 'X-Requested-With': 'XMLHttpRequest' } })
                .then(r => r.json())
                .then(res => {
                    if (res && res.status === 'unverified') {
                        pinMsg.textContent = res.message;
                        pinMsg.className = 'delivery-msg info';
                    } else if (res && res.serviceable) {
                        pinMsg.textContent = res.message || 'Delivery available to ' + pin + '.';
                        pinMsg.className = 'delivery-msg ok';
                    } else {
                        pinMsg.textContent = (res && res.message) || 'Currently unavailable for ' + pin + '.';
                        pinMsg.className = 'delivery-msg no';
                    }
                })
                .catch(() => {
                    // Couldn't reach the checker — don't guess either way.
                    pinMsg.textContent = 'We couldn’t check ' + pin + ' right now. We ship across India — delivery will be confirmed at checkout.';
                    pinMsg.className = 'delivery-msg info';
                });
        };
        pinBtn.addEventListener('click', check);
        pinInput.addEventListener('keydown', e => { if (e.key === 'Enter') { e.preventDefault(); check(); } });
    }

    /* ---------- Product details: tabs (arrow keys move between them) ---------- */
    const tabs = Array.prototype.slice.call(document.querySelectorAll('.pd-tabs [role="tab"]'));
    if (tabs.length) {
        const select = function (tab, focus) {
            tabs.forEach(function (t) {
                const on = t === tab;
                t.setAttribute('aria-selected', on ? 'true' : 'false');
                t.classList.toggle('active', on);
                t.tabIndex = on ? 0 : -1;
                const panel = document.getElementById(t.getAttribute('aria-controls'));
                if (panel) panel.hidden = !on;
                const acc = panel && document.querySelector('.pd-acc[aria-controls="' + panel.id + '"]');
                if (acc) acc.setAttribute('aria-expanded', on ? 'true' : 'false');
            });
            if (focus) tab.focus();
        };
        tabs.forEach(function (t, i) {
            t.addEventListener('click', function () { select(t, false); });
            t.addEventListener('keydown', function (e) {
                let n = null;
                if (e.key === 'ArrowRight') n = tabs[(i + 1) % tabs.length];
                else if (e.key === 'ArrowLeft') n = tabs[(i - 1 + tabs.length) % tabs.length];
                else if (e.key === 'Home') n = tabs[0];
                else if (e.key === 'End') n = tabs[tabs.length - 1];
                if (n) { e.preventDefault(); select(n, true); }
            });
        });

        // Phones: the same panels as an accordion (tabs are hidden there by mobile.css; several can be open)
        tabs.forEach(function (t) {
            const panel = document.getElementById(t.getAttribute('aria-controls'));
            if (!panel) return;
            const acc = document.createElement('button');
            acc.type = 'button';
            acc.className = 'pd-acc';
            acc.textContent = t.textContent.trim();
            acc.setAttribute('aria-controls', panel.id);
            acc.setAttribute('aria-expanded', panel.hidden ? 'false' : 'true');
            panel.parentNode.insertBefore(acc, panel);
            acc.addEventListener('click', function () {
                const open = panel.hidden;
                panel.hidden = !open;
                acc.setAttribute('aria-expanded', open ? 'true' : 'false');
            });
        });
    }

    /* ---------- Product page purchase bar: on desktop it appears only after the main buttons scroll away ---------- */
    const bar = document.querySelector('[data-pd-bar]');
    const buy = document.getElementById('pdBuy') || document.getElementById('notify');
    if (bar && buy && 'IntersectionObserver' in window) {
        new IntersectionObserver(function (entries) {
            const en = entries[0];
            bar.classList.toggle('show', !en.isIntersecting && en.boundingClientRect.top < 0);
        }).observe(buy);
    }
})();
