/* =====================================================
   AngResham — Wishlist page interactions
   ===================================================== */
(function () {
    'use strict';
    const BASE = (window.AG_BASE || '').replace(/\/$/, '');
    const grid    = document.getElementById('wishlistGrid');
    const empty   = document.getElementById('wishlistEmpty');
    const loading = document.getElementById('wishlistLoading');
    const isAuth  = grid && grid.getAttribute('data-auth') === '1';

    function updateCountText() {
        const n = grid.querySelectorAll('.product-card').length;
        document.querySelectorAll('.wishlist-count-text').forEach(el => el.textContent = n);
    }

    function showEmpty(show) {
        if (empty) empty.classList.toggle('hide', !show);
        if (grid) grid.classList.toggle('hide', show);
        const sel = document.getElementById('wlSelectToggle');   // nothing to select in an empty wishlist
        if (sel) sel.closest('.page-head-row').classList.toggle('hide', show);
    }

    function markWishlisted() {
        grid.querySelectorAll('.wish-btn[data-id]').forEach(b => b.classList.add('active'));
    }

    function loadGuest() {
        const ids = (window.AG && window.AG.Wish.all()) || [];
        if (!ids.length) { showEmpty(true); updateCountText(); return; }
        if (loading) loading.classList.remove('hide');
        fetch(BASE + '/wishlist/wishlist.php?ids=' + ids.join(','), { headers: { 'X-Requested-With': 'XMLHttpRequest' } })
            .then(r => r.json())
            .then(res => {
                if (loading) loading.classList.add('hide');
                if (res.count > 0) {
                    grid.innerHTML = res.html;
                    showEmpty(false);
                    markWishlisted();
                } else {
                    showEmpty(true);
                }
                updateCountText();
                if (window.AG) window.AG.refreshBadges();
            })
            .catch(() => { if (loading) loading.classList.add('hide'); showEmpty(true); });
    }

    // Remove from wishlist (delegated)
    document.addEventListener('click', function (e) {
        const btn = e.target.closest('[data-wish-remove]');
        if (!btn) return;
        e.preventDefault();
        const id = btn.getAttribute('data-wish-remove');
        const card = btn.closest('.product-card');

        if (isAuth) {
            fetch(BASE + '/wishlist/remove-wishlist.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded', 'X-Requested-With': 'XMLHttpRequest' },
                body: 'product_id=' + encodeURIComponent(id)
            }).catch(() => {});
        }
        if (window.AG) { window.AG.Wish.all().includes(String(id)) && window.AG.Wish.toggle(id); }

        if (card) {
            card.style.transition = 'opacity .2s ease, transform .2s ease';
            card.style.opacity = '0';
            card.style.transform = 'scale(.96)';
            setTimeout(() => {
                card.remove();
                const n = grid.querySelectorAll('.product-card').length;
                if (n === 0) showEmpty(true);
                updateCountText();
                if (window.AG) window.AG.refreshBadges();
            }, 200);
        }
        if (window.AG) window.AG.toast('Removed from wishlist');
    });

    // Multi-select toggle — cosmetic mode switch (safe/additive)
    const selectBtn = document.getElementById('wlSelectToggle');
    if (selectBtn && grid) {
        selectBtn.addEventListener('click', function () {
            const on = grid.classList.toggle('selecting');
            selectBtn.classList.toggle('active', on);
            selectBtn.setAttribute('aria-pressed', on ? 'true' : 'false');
            selectBtn.lastChild.textContent = on ? ' Done' : ' Select';
        });
    }

    document.addEventListener('DOMContentLoaded', function () {
        if (isAuth) {
            const n = grid.querySelectorAll('.product-card').length;
            showEmpty(n === 0);
            updateCountText();
        } else {
            loadGuest();
        }
    });
})();
