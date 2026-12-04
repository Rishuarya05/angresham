/* =====================================================
   AngResham — Couture motion layer (loaded last on every storefront page)
   Elemental, restrained motion: words rise, images unveil, the header steps aside
   while you read. Everything is skipped under prefers-reduced-motion.
   ===================================================== */
(function () {
    'use strict';
    var reduce = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    var fine   = window.matchMedia('(hover: hover) and (pointer: fine)').matches;
    var raf    = window.requestAnimationFrame.bind(window);
    var BASE   = (window.AG_BASE || '').replace(/\/$/, '');
    var root   = document.documentElement;
    root.classList.add('cx-ready');

    /* ---------- 1. Split headings into rising words (keeps <em>, <b> styling) ---------- */
    function splitWords(el) {
        if (el.dataset.splitDone) return;
        el.dataset.splitDone = '1';
        var i = 0;
        (function walk(node) {
            Array.prototype.slice.call(node.childNodes).forEach(function (child) {
                if (child.nodeType === 3) {
                    var parts = child.textContent.split(/(\s+)/);
                    var frag = document.createDocumentFragment();
                    parts.forEach(function (p) {
                        if (p === '') return;
                        if (/^\s+$/.test(p)) { frag.appendChild(document.createTextNode(' ')); return; }
                        var outer = document.createElement('span');
                        outer.className = 'sw';
                        var inner = document.createElement('span');
                        inner.className = 'sw-i';
                        inner.style.setProperty('--i', i++);
                        inner.textContent = p;
                        outer.appendChild(inner);
                        frag.appendChild(outer);
                    });
                    node.replaceChild(frag, child);
                } else if (child.nodeType === 1 && !child.classList.contains('sw')) {
                    walk(child);
                }
            });
        })(el);
        el.setAttribute('aria-label', el.textContent.replace(/\s+/g, ' ').trim());
    }

    /* ---------- 2. One observer for all "in view" choreography ---------- */
    var targets = '[data-split-reveal], [data-curtain], [data-inview]';
    var io = ('IntersectionObserver' in window && !reduce) ? new IntersectionObserver(function (entries) {
        entries.forEach(function (en) {
            if (!en.isIntersecting) return;
            en.target.classList.add('cx-in');
            io.unobserve(en.target);
        });
    }, { threshold: 0.18, rootMargin: '0px 0px -8% 0px' }) : null;

    function arm(scope) {
        (scope || document).querySelectorAll(targets).forEach(function (el) {
            if (el.dataset.cxArmed) return;
            el.dataset.cxArmed = '1';
            if (el.hasAttribute('data-split-reveal') && !reduce) splitWords(el);
            if (io) { el.classList.add('cx-wait'); io.observe(el); } else { el.classList.add('cx-in'); }
        });
    }
    arm();

    // Curtains start fully clipped (clip-path: inset(100% …)), and Chrome's IntersectionObserver
    // never reports a fully clipped element as visible — so the observer alone left photos
    // (occasion tiles, bridal frames) as empty space once you scrolled down to them. A light,
    // scroll-driven position check reveals them; it runs only while curtains are still waiting.
    var curtainTick = false;
    function checkCurtains() {
        curtainTick = false;
        var vh = window.innerHeight, waiting = document.querySelectorAll('[data-curtain].cx-wait:not(.cx-in)');
        if (!waiting.length) return;
        waiting.forEach(function (el) {
            var r = el.getBoundingClientRect();
            if (r.width && r.top < vh * 0.92 && r.bottom > vh * 0.06) el.classList.add('cx-in');
        });
    }
    function queueCurtains() { if (!curtainTick) { curtainTick = true; raf(checkCurtains); } }
    if (io) {
        window.addEventListener('scroll', queueCurtains, { passive: true });
        window.addEventListener('resize', queueCurtains);
        queueCurtains();
    }
    // Safety net: nothing stays hidden if an observer never fires.
    setTimeout(function () {
        document.querySelectorAll('.cx-wait:not(.cx-in)').forEach(function (el) {
            var r = el.getBoundingClientRect();
            if (r.top < innerHeight && r.bottom > 0) el.classList.add('cx-in');
        });
    }, 2500);

    /* ---------- 3. Smart header: steps aside on scroll down, returns on scroll up ---------- */
    var header = document.querySelector('[data-smart-header]');
    var lastY = window.scrollY || 0, ticking = false;
    var toTop = document.querySelector('[data-to-top]');
    var ring  = toTop && toTop.querySelector('.tt-prog');
    var RING  = 2 * Math.PI * 21;
    if (ring) { ring.style.strokeDasharray = RING; ring.style.strokeDashoffset = RING; }

    function busyHeader() {
        var a = document.activeElement;
        return document.querySelector('.drawer.open, .mega-wrap.open, .mini-cart.open, .qv-modal.open') ||
               (header && a && header.contains(a) && /^(INPUT|TEXTAREA|SELECT)$/.test(a.tagName)); // typing in the header search
    }
    // Hysteresis: hide only after a deliberate scroll down, show after a short scroll up,
    // and touch the class only when the state really changes — no flicker, no stutter.
    var travel = 0, hidden = false, headerH = header ? header.offsetHeight : 0;
    window.addEventListener('resize', function () { if (header) headerH = header.offsetHeight; });
    function setHidden(h) {
        if (h === hidden || !header) return;
        hidden = h;
        header.classList.toggle('hdr-hidden', h);
    }
    function onScroll() {
        if (ticking) return;
        ticking = true;
        raf(function () {
            var y = Math.max(0, window.scrollY || 0), dy = y - lastY;
            if (header && !reduce) {
                if ((dy > 0) !== (travel > 0)) travel = 0;   // direction changed → start measuring again
                travel += dy;
                var limit = headerH + 160;
                if (y <= limit || busyHeader()) setHidden(false);
                else if (travel > 60) setHidden(true);
                else if (travel < -24) setHidden(false);
            }
            if (toTop) {
                var max = document.documentElement.scrollHeight - innerHeight;
                toTop.classList.toggle('show', y > 700);
                if (ring && max > 0) ring.style.strokeDashoffset = (RING * (1 - Math.min(1, y / max))).toFixed(1);
            }
            lastY = y;
            ticking = false;
        });
    }
    window.addEventListener('scroll', onScroll, { passive: true });
    onScroll();
    if (toTop) toTop.addEventListener('click', function () { window.scrollTo({ top: 0, behavior: reduce ? 'auto' : 'smooth' }); });

    /* ---------- 4. Gentle 3D tilt + light sheen on editorial tiles ---------- */
    if (fine && !reduce) {
        document.querySelectorAll('[data-tilt]').forEach(function (el) {
            el.addEventListener('pointermove', function (e) {
                var r = el.getBoundingClientRect();
                var px = (e.clientX - r.left) / r.width, py = (e.clientY - r.top) / r.height;
                el.style.setProperty('--rx', ((0.5 - py) * 7).toFixed(2) + 'deg');
                el.style.setProperty('--ry', ((px - 0.5) * 9).toFixed(2) + 'deg');
                el.style.setProperty('--mx', (px * 100).toFixed(1) + '%');
                el.style.setProperty('--my', (py * 100).toFixed(1) + '%');
                el.classList.add('tilting');
            });
            el.addEventListener('pointerleave', function () {
                el.classList.remove('tilting');
                el.style.setProperty('--rx', '0deg');
                el.style.setProperty('--ry', '0deg');
            });
        });
    }

    /* ---------- 6. Mega menu: hover intent, click/tap, keyboard ---------- */
    document.querySelectorAll('.mega-wrap').forEach(function (wrap) {
        var trigger = wrap.querySelector('.mega-trigger');
        var timer = null;
        function open()  { clearTimeout(timer); wrap.classList.add('open'); trigger.setAttribute('aria-expanded', 'true'); }
        function close() { clearTimeout(timer); wrap.classList.remove('open'); trigger.setAttribute('aria-expanded', 'false'); }
        if (fine) {
            wrap.addEventListener('pointerenter', function () { clearTimeout(timer); timer = setTimeout(open, 90); });
            wrap.addEventListener('pointerleave', function () { clearTimeout(timer); timer = setTimeout(close, 160); });
        }
        trigger.addEventListener('click', function (e) {
            // First tap on touch screens opens the menu; the next tap follows the link.
            if (!fine && !wrap.classList.contains('open')) { e.preventDefault(); open(); }
        });
        trigger.addEventListener('keydown', function (e) {
            if (e.key === 'ArrowDown' || e.key === ' ') { e.preventDefault(); open(); var f = wrap.querySelector('.mega a'); if (f) f.focus(); }
        });
        wrap.addEventListener('focusout', function () { setTimeout(function () { if (!wrap.contains(document.activeElement)) close(); }, 0); });
        document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && wrap.classList.contains('open')) { close(); trigger.focus(); } });
        document.addEventListener('click', function (e) { if (!wrap.contains(e.target)) close(); });
    });

    /* ---------- 7. Newsletter (AJAX, falls back to a normal POST) ---------- */
    document.querySelectorAll('form[data-newsletter]').forEach(function (form) {
        var msg = form.querySelector('.circle-msg');
        var btn = form.querySelector('button[type="submit"]');
        form.addEventListener('submit', function (e) {
            var email = form.querySelector('input[type="email"]');
            if (!email.value.trim() || !email.checkValidity()) {
                e.preventDefault();
                msg.textContent = 'Please enter a valid email address.';
                msg.className = 'circle-msg bad';
                email.focus();
                return;
            }
            if (!window.fetch) return;
            e.preventDefault();
            btn.disabled = true;
            fetch(form.action, {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded', 'X-Requested-With': 'XMLHttpRequest' },
                body: new URLSearchParams(new FormData(form)).toString()
            })
            .then(function (r) { return r.json(); })
            .then(function (res) {
                msg.textContent = res.message || (res.success ? 'Thank you!' : 'Please try again.');
                msg.className = 'circle-msg ' + (res.success ? 'ok' : 'bad');
                if (res.success) { form.reset(); form.classList.add('joined'); if (window.AG) window.AG.toast('Welcome to the Circle ✦', 'gold'); }
            })
            .catch(function () { form.submit(); })
            .finally(function () { btn.disabled = false; });
        });
    });

    /* ---------- 8. Content injected later (filters, quick view, load more) ---------- */
    if ('MutationObserver' in window) {
        new MutationObserver(function (muts) {
            muts.forEach(function (m) { m.addedNodes.forEach(function (n) { if (n.nodeType === 1 && n.querySelector) arm(n); }); });
        }).observe(document.body, { childList: true, subtree: true });
    }
})();
