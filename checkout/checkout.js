/* =====================================================
   AngResham — Checkout interactions
   Renders summary, validates, places order, runs COD or
   Razorpay flow. Totals are recomputed by the server.
   ===================================================== */
(function () {
    'use strict';
    const BASE = (window.AG_BASE || '').replace(/\/$/, '');
    const isAuth = document.body.getAttribute('data-auth') === '1';

    const form   = document.getElementById('checkoutForm');
    const layout = document.getElementById('coLayout');
    const empty  = document.getElementById('coEmpty');
    const itemsEl = document.getElementById('coItems');
    const errEl  = document.getElementById('coError');
    const placeBtn = document.getElementById('placeOrderBtn');
    const $ = id => document.getElementById(id);

    function guestItems() { return (window.AG && window.AG.Cart.all()) || []; }

    function loadSummary() {
        const body = new URLSearchParams();
        body.set('with_coupon', '1');
        if (!isAuth) body.set('items', JSON.stringify(guestItems()));
        fetch(BASE + '/cart/cart.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded', 'X-Requested-With': 'XMLHttpRequest' },
            body: body.toString()
        })
        .then(r => r.json())
        .then(res => {
            if (!res.count) { showEmpty(); return; }
            itemsEl.innerHTML = res.items.map(i =>
                '<div class="co-line"><img src="' + i.image + '" alt=""><div class="nm"><b>' +
                escapeHtml(i.name) + '</b><span class="qty">Qty: ' + i.qty + '</span></div><span class="lt">' + i.line + '</span></div>'
            ).join('');
            var cc = $('coCount'); if (cc) cc.textContent = res.count + (res.count === 1 ? ' Item' : ' Items');
            $('sumSubtotal').textContent = res.summary.subtotal;
            $('sumDiscount').textContent = '− ' + res.summary.discount;
            $('sumShipping').textContent = res.summary.shipping;
            $('sumTotal').textContent    = res.summary.total;
            var tb = $('sumTotalBar'); if (tb) tb.textContent = res.summary.total;
            renderCoupon(res.summary);
        })
        .catch(() => { showEmpty(); });
    }

    function showEmpty() {
        layout.classList.add('hide'); empty.classList.remove('hide');
        var bar = document.getElementById('coBar'); if (bar) bar.classList.add('hide');
    }

    function escapeHtml(s) { const d = document.createElement('div'); d.textContent = s; return d.innerHTML; }

    function showError(msg) {
        errEl.textContent = msg; errEl.classList.remove('hide');
        errEl.scrollIntoView({ behavior: 'smooth', block: 'center' });
    }

    function validate() {
        let ok = true;
        form.querySelectorAll('[required]').forEach(el => {
            const v = el.value.trim();
            let bad = v === '';
            if (el.name === 'phone' && !/^\d{10}$/.test(v)) bad = true;
            if (el.name === 'pincode' && !/^\d{6}$/.test(v)) bad = true;
            el.classList.toggle('invalid', bad);
            if (bad) ok = false;
        });
        return ok;
    }

    function busy(state) {
        placeBtn.disabled = state;
        placeBtn.textContent = state ? 'Processing…' : 'Place Order';
        updateStepper(state);
    }

    /* ---------- stepper follows the form: Address → Payment → Review → Place Order ---------- */
    const stepper = $('coStepper');
    function addressReady() {
        let ok = true;
        form.querySelectorAll('[required]').forEach(el => {
            const v = el.value.trim();
            if (v === '' || (el.name === 'phone' && !/^\d{10}$/.test(v)) || (el.name === 'pincode' && !/^\d{6}$/.test(v))) ok = false;
        });
        return ok;
    }
    function updateStepper(placing) {
        if (!stepper) return;
        const chosen  = !!form.querySelector('input[name="payment_method"]:checked');
        const reached = placing ? 4 : (addressReady() ? (chosen ? 3 : 2) : 1);
        stepper.querySelectorAll('li').forEach((li, k) => {
            li.classList.toggle('active', k < reached);
            if (k === reached - 1) li.setAttribute('aria-current', 'step'); else li.removeAttribute('aria-current');
        });
    }
    form.addEventListener('input', () => updateStepper(false));
    form.addEventListener('change', () => updateStepper(false));
    updateStepper(false);

    form.addEventListener('submit', function (e) {
        e.preventDefault();
        errEl.classList.add('hide');
        if (!validate()) { showError('Please fill all required fields correctly.'); return; }

        const data = new URLSearchParams(new FormData(form));
        if (!isAuth) data.set('items', JSON.stringify(guestItems()));
        busy(true);

        fetch(BASE + '/checkout/place-order.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded', 'X-Requested-With': 'XMLHttpRequest' },
            body: data.toString()
        })
        .then(r => r.json())
        .then(res => {
            if (!res.success) {
                busy(false); showError(res.message || 'Could not place order.');
                if (res.coupon_removed) loadSummary();
                if (res.login_required && res.login_url) {
                    const a = document.createElement('a');
                    a.href = res.login_url; a.textContent = ' Log in →';
                    a.style.cssText = 'font-weight:600;text-decoration:underline;margin-left:4px;';
                    errEl.appendChild(a);
                }
                return;
            }
            if (res.payment === 'cod') {
                clearCart();
                window.location.href = res.redirect;
            } else {
                startRazorpay(res);
            }
        })
        .catch(() => { busy(false); showError('Network error. Please try again.'); });
    });

    // Order complete: empty the browser copy for guests and logged-in customers alike.
    function clearCart() { try { localStorage.removeItem('ag_cart'); } catch (e) {} }

    function startRazorpay(order) {
        // 1) create the gateway order on the server
        fetch(BASE + '/payment/create-razorpay-order.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded', 'X-Requested-With': 'XMLHttpRequest' },
            body: 'order_id=' + encodeURIComponent(order.order_id)
        })
        .then(r => r.json())
        .then(res => {
            if (res.already_paid && res.redirect) { clearCart(); window.location.href = res.redirect; return; }
            if (!res.success) { busy(false); showError(res.message || 'Could not start payment.'); return; }
            const fd = new FormData(form);
            const options = {
                key: window.AG_RZP_KEY,
                amount: res.amount,
                currency: res.currency || 'INR',
                name: 'AngResham',
                description: 'Order ' + order.order_number,
                order_id: res.razorpay_order_id,
                prefill: { name: fd.get('full_name'), contact: fd.get('phone'), email: fd.get('email') || '' },
                theme: { color: '#6E1124' },
                handler: function (response) { verifyPayment(response, order); },
                modal: { ondismiss: function () { busy(false); showError('Payment cancelled. You can try again.'); } }
            };
            if (typeof window.Razorpay !== 'function') {
                busy(false); showError('Payment library not loaded. Please check your connection.'); return;
            }
            new window.Razorpay(options).open();
        })
        .catch(() => { busy(false); showError('Could not start payment. Please try again.'); });
    }

    function verifyPayment(response, order) {
        const body = new URLSearchParams({
            razorpay_order_id: response.razorpay_order_id,
            razorpay_payment_id: response.razorpay_payment_id,
            razorpay_signature: response.razorpay_signature
        });
        fetch(BASE + '/payment/verify-payment.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded', 'X-Requested-With': 'XMLHttpRequest' },
            body: body.toString()
        })
        .then(r => r.json())
        .then(res => {
            if (res.success) {
                if (res.confirmed !== false) clearCart();
                window.location.href = BASE + '/payment/payment-success.php?order=' + encodeURIComponent(order.order_number);
            } else {
                window.location.href = BASE + '/payment/payment-failed.php?order=' + encodeURIComponent(order.order_number);
            }
        })
        .catch(() => { window.location.href = BASE + '/payment/payment-failed.php?order=' + encodeURIComponent(order.order_number); });
    }

    /* payment radio-card selection highlight */
    document.querySelectorAll('.radio-card input[name="payment_method"]').forEach(function (r) {
        r.addEventListener('change', function () {
            document.querySelectorAll('.radio-card').forEach(function (c) { c.classList.remove('selected'); });
            var card = r.closest('.radio-card'); if (card) card.classList.add('selected');
        });
    });

    /* ---------- promo codes (validated + priced on the server) ---------- */
    const promoForm = $('promoForm'), promoApplied = $('promoApplied'), promoMsg = $('promoMsg');
    const promoInput = $('promoInput'), promoBtn = $('promoApply'), promoRemove = $('promoRemove');

    function promoNote(msg, ok) {
        if (!promoMsg) return;
        promoMsg.textContent = msg || '';
        promoMsg.className = 'promo-msg' + (msg ? (ok ? ' ok' : ' bad') : ' hide');
    }
    function showApplied(code) {
        if (promoForm) promoForm.classList.toggle('hide', !!code);
        if (promoApplied) promoApplied.classList.toggle('hide', !code);
        if (code && $('promoAppliedCode')) $('promoAppliedCode').textContent = code;
    }
    function renderCoupon(s) {
        const row = $('sumCouponRow');
        if (row) {
            row.classList.toggle('hide', !s.coupon_code);
            if (s.coupon_code) { $('sumCouponCode').textContent = s.coupon_code; $('sumCoupon').textContent = '− ' + s.coupon_discount; }
        }
        showApplied(s.coupon_code || '');
        if (s.coupon_message) promoNote(s.coupon_message, false);
    }
    function promoPost(params) {
        params.set('csrf', (form.querySelector('[name="csrf"]') || {}).value || '');
        if (!isAuth) params.set('items', JSON.stringify(guestItems()));
        return fetch(BASE + '/checkout/apply-coupon.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded', 'X-Requested-With': 'XMLHttpRequest' },
            body: params.toString()
        }).then(r => r.json());
    }
    function applyPromo() {
        const code = (promoInput.value || '').trim().toUpperCase();
        if (!code) { promoNote('Enter a promo code first.', false); return; }
        promoBtn.disabled = true;
        promoPost(new URLSearchParams({ code: code }))
            .then(res => {
                promoBtn.disabled = false;
                promoNote(res.message, !!res.success);
                if (res.success) { if (window.AG) window.AG.toast(res.code + ' applied ✦', 'gold'); loadSummary(); }
            })
            .catch(() => { promoBtn.disabled = false; promoNote('Could not apply the code. Please try again.', false); });
    }
    if (promoBtn) promoBtn.addEventListener('click', applyPromo);
    if (promoInput) promoInput.addEventListener('keydown', e => { if (e.key === 'Enter') { e.preventDefault(); applyPromo(); } });
    if (promoRemove) promoRemove.addEventListener('click', function () {
        promoPost(new URLSearchParams({ action: 'remove' }))
            .then(() => { promoNote('', true); if (promoInput) promoInput.value = ''; loadSummary(); })
            .catch(() => {});
    });

    document.addEventListener('DOMContentLoaded', loadSummary);
})();
