/* =====================================================
   AngResham — Global storefront JS
   Guest cart/wishlist live in localStorage. When a server
   session exists (body[data-auth="1"]) the same actions also
   sync to the database via the cart/wishlist endpoints.
   ===================================================== */
(function () {
    'use strict';

    const BASE = (window.AG_BASE || '').replace(/\/$/, '');
    const CART_KEY = 'ag_cart';
    const WISH_KEY = 'ag_wishlist';
    const RECENT_KEY = 'ag_recent_searches';
    const isAuth = document.body.getAttribute('data-auth') === '1';

    /* ---------- storage helpers ---------- */
    function read(key) { try { return JSON.parse(localStorage.getItem(key)) || []; } catch (e) { return []; } }
    function write(key, val) { localStorage.setItem(key, JSON.stringify(val)); }

    /* ---------- keep the browser copy in step with the account ----------
       Logged in: the server's cart/wishlist replace the local copy on every page,
       so badges, hearts and "Added" states always match the database.
       Logged out after being logged in: wipe the mirrored copy (shared devices). */
    const MIRROR_FLAG = 'ag_mirror';
    try {
        if (isAuth && document.body.dataset.mirrorCart !== undefined) {
            const serverCart = JSON.parse(document.body.dataset.mirrorCart || '[]');
            const serverWish = JSON.parse(document.body.dataset.mirrorWish || '[]');
            if (!localStorage.getItem(MIRROR_FLAG)) {
                // First page after logging in: anything stored locally was added as a guest — fold it into the account.
                const guestCart = read(CART_KEY), guestWish = read(WISH_KEY).map(String);
                if (guestCart.length || guestWish.length) {
                    guestCart.forEach(i => {
                        if (!serverCart.some(s => String(s.id) === String(i.id))) serverCart.push({ id: String(i.id), qty: i.qty || 1 });
                    });
                    guestWish.forEach(id => { if (!serverWish.includes(id)) serverWish.push(id); });
                    fetch(BASE + '/cart/merge-guest.php', {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/x-www-form-urlencoded', 'X-Requested-With': 'XMLHttpRequest' },
                        body: new URLSearchParams({ cart: JSON.stringify(guestCart), wish: JSON.stringify(guestWish) }).toString()
                    }).catch(() => {});
                }
            }
            write(CART_KEY, serverCart);
            write(WISH_KEY, serverWish);
            localStorage.setItem(MIRROR_FLAG, '1');
        } else if (!isAuth && localStorage.getItem(MIRROR_FLAG)) {
            localStorage.removeItem(CART_KEY);
            localStorage.removeItem(WISH_KEY);
            localStorage.removeItem(MIRROR_FLAG);
        }
    } catch (e) { /* storage unavailable — badges fall back to server counts */ }

    const Cart = {
        all() { return read(CART_KEY); },
        count() { return this.all().reduce((n, i) => n + (i.qty || 1), 0); },
        has(id) { return this.all().some(i => String(i.id) === String(id)); },
        add(id, qty) {
            const items = this.all();
            const found = items.find(i => String(i.id) === String(id));
            if (found) { found.qty = (found.qty || 1) + (qty || 1); }
            else { items.push({ id: String(id), qty: qty || 1 }); }
            write(CART_KEY, items);
        },
        remove(id) { write(CART_KEY, this.all().filter(i => String(i.id) !== String(id))); }
    };

    const Wish = {
        all() { return read(WISH_KEY).map(String); },
        has(id) { return this.all().includes(String(id)); },
        toggle(id) {
            const items = this.all();
            const i = items.indexOf(String(id));
            if (i > -1) { items.splice(i, 1); } else { items.push(String(id)); }
            write(WISH_KEY, items);
            return items.includes(String(id));
        }
    };

    /* ---------- badges ---------- */
    function setBadge(els, n) {
        document.querySelectorAll(els).forEach(b => {
            b.textContent = n;
            b.classList.toggle('show', n > 0);
        });
    }
    function refreshBadges() {
        // For guests use localStorage; logged-in counts are server-rendered but
        // we keep them in sync optimistically too.
        const c = isAuth ? (parseInt(document.body.dataset.cartCount || '0', 10) || Cart.count()) : Cart.count();
        const w = isAuth ? (parseInt(document.body.dataset.wishCount || '0', 10) || Wish.all().length) : Wish.all().length;
        setBadge('.cart-count', Cart.count());
        setBadge('.wishlist-count', Wish.all().length);
    }

    /* ---------- toast ---------- */
    let toastWrap;
    function toast(msg, variant) {
        if (!toastWrap) {
            toastWrap = document.createElement('div');
            toastWrap.className = 'toast-wrap';
            document.body.appendChild(toastWrap);
        }
        const t = document.createElement('div');
        t.className = 'toast' + (variant ? ' ' + variant : '');
        t.textContent = msg;
        toastWrap.appendChild(t);
        requestAnimationFrame(() => t.classList.add('show'));
        setTimeout(() => {
            t.classList.remove('show');
            setTimeout(() => t.remove(), 300);
        }, 2200);
    }

    /* ---------- server sync (best-effort) ---------- */
    function sync(endpoint, data) {
        if (!isAuth) return Promise.resolve();
        return fetch(BASE + endpoint, {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded', 'X-Requested-With': 'XMLHttpRequest' },
            body: new URLSearchParams(data).toString()
        }).catch(() => {});
    }

    /* ---------- actions ---------- */
    function addToCart(id, btn) {
        Cart.add(id, 1);
        refreshBadges();
        toast('Added to cart', 'gold');
        // switch every matching card button to the persistent "Added ✓" state
        document.querySelectorAll('.pc-add[data-id="' + id + '"]').forEach(b => b.classList.add('in-cart'));
        if (btn) { btn.classList.add('added'); setTimeout(() => btn.classList.remove('added'), 600); }
        sync('/cart/add-cart.php', { product_id: id, quantity: 1 });
    }

    function toggleWish(id, btn) {
        const active = Wish.toggle(id);
        if (btn) btn.classList.toggle('active', active);
        document.querySelectorAll('.wish-btn[data-id="' + id + '"]').forEach(b => b.classList.toggle('active', active));
        refreshBadges();
        toast(active ? 'Saved to wishlist' : 'Removed from wishlist');
        sync(active ? '/wishlist/add-wishlist.php' : '/wishlist/remove-wishlist.php', { product_id: id });
    }

    /* ---------- delegated events ---------- */
    document.addEventListener('click', function (ev) {
        const addBtn = ev.target.closest('[data-add-cart]');
        if (addBtn) {
            ev.preventDefault();
            if (addBtn.classList.contains('is-disabled')) return;
            addToCart(addBtn.getAttribute('data-add-cart'), addBtn);
            return;
        }
        const wishBtn = ev.target.closest('[data-wish]');
        if (wishBtn) {
            ev.preventDefault();
            toggleWish(wishBtn.getAttribute('data-wish'), wishBtn);
            return;
        }
    });

    /* ---------- mark active wishlist hearts on load (root defaults to document) ---------- */
    function markWishlisted(root) {
        const ids = Wish.all();
        (root || document).querySelectorAll('.wish-btn[data-id][data-wish]').forEach(b => {
            if (ids.includes(b.getAttribute('data-id'))) b.classList.add('active');
        });
    }

    /* ---------- mark "Added ✓" on cards whose product is already in the cart ---------- */
    function markCarted(root) {
        (root || document).querySelectorAll('.pc-add[data-id]').forEach(b => {
            b.classList.toggle('in-cart', Cart.has(b.getAttribute('data-id')));
        });
    }

    /* ---------- mobile nav drawer ---------- */
    function initDrawer() {
        const drawer = document.getElementById('navDrawer');
        const overlay = document.querySelector('.drawer-overlay');
        if (!drawer || !overlay) return;
        const open = () => { drawer.classList.add('open'); overlay.classList.add('open'); drawer.setAttribute('aria-hidden', 'false'); document.body.style.overflow = 'hidden'; };
        const close = () => { drawer.classList.remove('open'); overlay.classList.remove('open'); drawer.setAttribute('aria-hidden', 'true'); document.body.style.overflow = ''; };
        document.addEventListener('click', function (ev) {
            if (ev.target.closest('[data-drawer-open]')) { ev.preventDefault(); open(); }
            else if (ev.target.closest('[data-drawer-close]')) { ev.preventDefault(); close(); }
        });
        document.addEventListener('keydown', function (ev) { if (ev.key === 'Escape') close(); });
    }

    /* ---------- expose + init ---------- */
    window.AG = { Cart, Wish, toast, refreshBadges, addToCart, toggleWish,
        markWishlisted, markCarted,
        RECENT_KEY,
        recentSearches() { return read(RECENT_KEY); },
        pushRecentSearch(q) {
            q = (q || '').trim(); if (!q) return;
            if (window.AGConsent && !AGConsent.allows('preferences')) return;   // needs "Preferences" consent
            let list = read(RECENT_KEY).filter(x => x.toLowerCase() !== q.toLowerCase());
            list.unshift(q); list = list.slice(0, 8); write(RECENT_KEY, list);
        }
    };

    /* ---------- footer accordion (mobile) ---------- */
    function initFooterToggle() {
        document.querySelectorAll('.footer-col-head').forEach(function (head) {
            head.addEventListener('click', function () {
                const col = head.closest('.footer-col');
                if (!col) return;
                const open = col.classList.toggle('open');
                head.setAttribute('aria-expanded', open ? 'true' : 'false');
            });
        });
    }

    document.addEventListener('DOMContentLoaded', function () {
        refreshBadges();
        markWishlisted();
        markCarted();
        initDrawer();
        initFooterToggle();
    });
})();
