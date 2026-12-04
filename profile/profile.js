/* =====================================================
   AngResham — Account forms: show/hide password, strength meter,
   "passwords match" hint. Forms submit normally (server-validated).
   ===================================================== */
(function () {
    'use strict';

    document.querySelectorAll('[data-toggle-pw]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            var input = btn.parentElement.querySelector('input');
            if (!input) return;
            var show = input.type === 'password';
            input.type = show ? 'text' : 'password';
            btn.textContent = show ? 'Hide' : 'Show';
            btn.setAttribute('aria-label', show ? 'Hide password' : 'Show password');
        });
    });

    function score(pw) {
        var s = 0;
        if (pw.length >= 8) s++;
        if (pw.length >= 12) s++;
        if (/[a-z]/.test(pw) && /[A-Z]/.test(pw)) s++;
        if (/\d/.test(pw)) s++;
        if (/[^A-Za-z0-9]/.test(pw)) s++;
        return Math.min(4, s);
    }
    var labels = ['Too short', 'Weak', 'Okay', 'Good', 'Strong'];

    document.querySelectorAll('[data-strength]').forEach(function (input) {
        var meter = input.closest('.field') && input.closest('.field').querySelector('.pw-meter');
        if (!meter) return;
        input.addEventListener('input', function () {
            var v = input.value, s = v.length < 8 ? 0 : score(v);
            meter.dataset.level = v ? s : '';
            meter.setAttribute('data-label', v ? labels[s] : '');
        });
    });

    document.querySelectorAll('[data-match]').forEach(function (input) {
        var other = document.getElementById(input.getAttribute('data-match'));
        if (!other) return;
        function check() {
            var bad = input.value !== '' && input.value !== other.value;
            input.classList.toggle('invalid', bad);
            input.setCustomValidity(bad ? 'Passwords do not match' : '');
        }
        input.addEventListener('input', check);
        other.addEventListener('input', check);
    });
})();
