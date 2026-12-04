/* =====================================================
   AngResham — Cart page interactions
   Guest cart = localStorage; logged-in = DB. Totals always
   come from the server (cart/cart.php) — never trust the client.
   ===================================================== */
(function () {
    'use strict';
    const BASE = (window.AG_BASE || '').replace(/\/$/, '');
    const isAuth = document.body.getAttribute('data-auth') === '1';

    const layout  = document.getElementById('cartLayout');
    const empty   = document.getElementById('cartEmpty');
    const loading = document.getElementById('cartLoading');
    const itemsEl = document.getElementById('cartItems');
    const checkoutBtn = document.getElementById('checkoutBtn');
    const freeHint = document.getElementById('freeShipHint');

    const $ = id => document.getElementById(id);

    function setView(state) {
        loading.classList.toggle('hide', state !== 'loading');
        empty.classList.toggle('hide', state !== 'empty');
        layout.classList.toggle('hide', state !== 'cart');
    }

    function guestItems() { return (window.AG && window.AG.Cart.all()) || []; }

    function load() {
        setView('loading');
        const body = new URLSearchParams();
        if (!isAuth) body.set('items', JSON.stringify(guestItems()));

        fetch(BASE + '/cart/cart.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded', 'X-Requested-With': 'XMLHttpRequest' },
            body: body.toString()
        })
        .then(r => r.json())
        .then(res => {
            if (!res.count) { setView('empty'); updateCount(0); return; }
            itemsEl.innerHTML = res.html;
            renderSummary(res.summary);
            setView('cart');
            updateCount(res.count);
        })
        .catch(() => setView('empty'));
    }

    function renderSummary(s) {
        $('sumSubtotal').textContent = s.subtotal;
        $('sumDiscount').textContent = '− ' + s.discount;
        $('sumShipping').textContent = s.shipping;
        $('sumTotal').textContent    = s.total;
        if ($('sumTotalBar')) $('sumTotalBar').textContent = s.total;   // phone sticky bar

        // Savings pill — discount is the amount saved off MRP
        const saved = parseInt(String(s.discount).replace(/[^0-9]/g, ''), 10) || 0;
        const pill  = $('savingsPill');
        if (pill) {
            if (saved > 0) {
                $('savingsText').textContent = 'Yay! You are saving ' + s.discount + ' on this order';
                pill.classList.remove('hide');
            } else {
                pill.classList.add('hide');
            }
        }

        if (s.free_left > 0) {
            freeHint.textContent = 'Add ₹' + s.free_left + ' more for free shipping';
        } else {
            freeHint.textContent = 'You have unlocked free shipping';
        }
        freeHint.classList.remove('hide');
    }

    function updateCount(n) {
        document.querySelectorAll('.cart-count-text').forEach(el => el.textContent = n);
        if (window.AG) window.AG.refreshBadges();
    }

    /* qty + remove via server, then reload to recompute totals */
    function setQty(id, qty) {
        if (qty <= 0) { return removeItem(id); }
        const items = guestItems().map(i => String(i.id) === String(id) ? { id: String(id), qty: qty } : i);
        localStorage.setItem('ag_cart', JSON.stringify(items));
        if (isAuth) {
            fetch(BASE + '/cart/update-cart.php', {
                method: 'POST', headers: { 'Content-Type': 'application/x-www-form-urlencoded', 'X-Requested-With': 'XMLHttpRequest' },
                body: 'product_id=' + id + '&quantity=' + qty
            }).then(load).catch(load);
        } else {
            load();
        }
    }

    function removeItem(id) {
        if (window.AG) window.AG.Cart.remove(id);
        if (isAuth) {
            fetch(BASE + '/cart/remove-cart.php', {
                method: 'POST', headers: { 'Content-Type': 'application/x-www-form-urlencoded', 'X-Requested-With': 'XMLHttpRequest' },
                body: 'product_id=' + id
            }).then(load).catch(load);
        } else {
            load();
        }
        if (window.AG) window.AG.toast('Item removed');
    }

    document.addEventListener('click', function (e) {
        const dec = e.target.closest('[data-qty-dec]');
        const inc = e.target.closest('[data-qty-inc]');
        const rem = e.target.closest('[data-cart-remove]');
        if (dec || inc) {
            const stepper = e.target.closest('.qty-stepper');
            const id = stepper.getAttribute('data-id');
            const val = parseInt(stepper.querySelector('.qty-val').value, 10) || 1;
            setQty(id, inc ? val + 1 : val - 1);
        } else if (rem) {
            removeItem(rem.getAttribute('data-cart-remove'));
        }
    });

    // guard checkout when empty
    if (checkoutBtn) {
        checkoutBtn.addEventListener('click', function (e) {
            if (layout.classList.contains('hide')) { e.preventDefault(); }
        });
    }

    document.addEventListener('DOMContentLoaded', load);
})();
