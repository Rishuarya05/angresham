/* =====================================================
   AngResham — LUX interactions (loaded after main.js)
   Purely presentational: never changes cart/wishlist data,
   only listens to the same clicks main.js handles.
   ===================================================== */
(function () {
    'use strict';
    var html = document.documentElement;
    var reduce = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    var finePointer = window.matchMedia('(hover: hover) and (pointer: fine)').matches;
    var raf = window.requestAnimationFrame.bind(window);

    html.classList.add('lx-ready', 'lx-img');

    /* ---------- intro screen (first page of the session) ---------- */
    var intro = document.querySelector('.lx-intro');
    if (intro && !html.classList.contains('no-intro')) {
        try { sessionStorage.setItem('ag_intro', '1'); } catch (e) {}
        html.classList.add('lx-hold');
        setTimeout(function () { html.classList.remove('lx-hold'); }, 2000);
        var t0 = Date.now(), introGone = false;
        var finishIntro = function () {
            if (introGone) return;
            introGone = true;
            intro.classList.add('done');
            html.classList.remove('lx-hold');
            setTimeout(function () { intro.remove(); }, 1000);
        };
        var hideIntro = function () { setTimeout(finishIntro, Math.max(0, 1200 - (Date.now() - t0))); };
        if (document.readyState === 'complete') hideIntro(); else window.addEventListener('load', hideIntro);
        // Never let the curtain hold up a visitor: it lifts after 1.6s even on a slow page load,
        // and any click, tap or key press lifts it straight away.
        setTimeout(finishIntro, 1600);
        ['pointerdown', 'keydown', 'touchstart'].forEach(function (ev) { window.addEventListener(ev, finishIntro, { once: true, passive: true }); });
    } else if (intro) { intro.remove(); }

    /* ---------- image fade-in once loaded ---------- */
    function markImgs(root) {
        (root || document).querySelectorAll('img.pm-main:not(.lx-loaded)').forEach(function (img) {
            var done = function () { img.classList.add('lx-loaded'); };
            if (img.complete && img.naturalWidth) done();
            else { img.addEventListener('load', done, { once: true }); img.addEventListener('error', done, { once: true }); }
        });
    }

    /* ---------- scroll: header state, parallax ---------- */
    var header = document.querySelector('.site-header');
    var parallax = Array.prototype.slice.call(document.querySelectorAll('[data-parallax]'));
    var ticking = false;
    function onScroll() {
        if (ticking) return;
        ticking = true;
        raf(function () {
            var y = window.scrollY || window.pageYOffset;
            if (header) header.classList.toggle('lx-scrolled', y > 12);
            if (!reduce) {
                var vh = window.innerHeight;
                parallax.forEach(function (el) {
                    var r = el.getBoundingClientRect();
                    if (r.bottom < 0 || r.top > vh) return;
                    var f = parseFloat(el.getAttribute('data-parallax')) || 0.08;
                    el.style.transform = 'translate3d(0,' + ((r.top + r.height / 2 - vh / 2) * -f).toFixed(1) + 'px,0)';
                });
            }
            ticking = false;
        });
    }
    window.addEventListener('scroll', onScroll, { passive: true });
    window.addEventListener('resize', onScroll);
    onScroll();

    /* ---------- scroll reveals (staggered) ---------- */
    var AUTO = [
        ['.section-rule', ''], ['.section-head-row', ''], ['.section-head', ''],
        ['.trust-item', 'zoom'], ['.trust-pill', 'zoom'], ['.pd-info > *', ''], ['.pd-descbox', ''],
        ['.pd-similar-head', ''], ['.empty-ornate', 'zoom'], ['.lx-marquee', ''],
        ['.footer-grid > *', ''], ['.tl-step', 'left'], ['.main-col .panel', ''], ['.side-col .panel', 'right'],
        ['.legal-content > *', '']
    ];
    var io = ('IntersectionObserver' in window) ? new IntersectionObserver(function (entries) {
        entries.forEach(function (en) {
            if (!en.isIntersecting) return;
            var el = en.target;
            el.classList.add(el.classList.contains('reveal') ? 'in' : 'lx-in');
            io.unobserve(el);
            var d = parseFloat(el.style.getPropertyValue('--rd')) || 0;
            setTimeout(function () { el.style.removeProperty('--rd'); }, 1200 + d * 1000);
        });
    }, { threshold: 0.1, rootMargin: '0px 0px -6% 0px' }) : null;

    function stagger(list, step, mod) {
        var groups = new Map();
        list.forEach(function (el) {
            var p = el.parentNode;
            if (!groups.has(p)) groups.set(p, []);
            groups.get(p).push(el);
        });
        groups.forEach(function (els) {
            els.forEach(function (el, k) { el.style.setProperty('--rd', (((mod ? k % mod : k) * step)).toFixed(2) + 's'); });
        });
    }

    function setupReveal(root) {
        root = root || document;
        if (reduce || !io) {
            root.querySelectorAll('.reveal').forEach(function (el) { el.classList.add('in'); });
            return;
        }
        AUTO.forEach(function (pair) {
            var found = [];
            root.querySelectorAll(pair[0]).forEach(function (el) {
                if (el.classList.contains('lx-rv') || el.classList.contains('reveal')) return;
                if (el.closest('.site-header, .sticky-bar, .filter-drawer, .drawer, .lx-lightbox')) return;
                el.classList.add('lx-rv');
                if (pair[1]) el.setAttribute('data-rv', pair[1]);
                found.push(el);
            });
            stagger(found, 0.08, 6);
            found.forEach(function (el) { io.observe(el); });
        });
        var cards = [];
        root.querySelectorAll('.reveal:not(.in)').forEach(function (el) { cards.push(el); });
        if (root !== document && root.classList && root.classList.contains('reveal') && !root.classList.contains('in')) cards.push(root);
        stagger(cards, 0.09, 4);
        cards.forEach(function (el) { io.observe(el); });
        // Cards already on the page at load show within 1.6s even if the observer never fires.
        if (root === document) setTimeout(function () { cards.forEach(function (el) { el.classList.add('in'); }); }, 1600);
        setTimeout(function () {
            root.querySelectorAll('.lx-rv:not(.lx-in)').forEach(function (el) {
                var r = el.getBoundingClientRect();
                if (r.top < window.innerHeight && r.bottom > 0) el.classList.add('lx-in');
            });
        }, 1800);
    }

    /* ---------- watch for content injected later (AJAX filters, search) ---------- */
    if ('MutationObserver' in window) {
        new MutationObserver(function (muts) {
            muts.forEach(function (m) {
                m.addedNodes.forEach(function (n) {
                    if (n.nodeType !== 1 || n.classList.contains('toast-wrap') || n.classList.contains('lx-fly') || n.classList.contains('lx-burst')) return;
                    if (n.closest && n.closest('.toast-wrap')) return;
                    markImgs(n);
                    setupReveal(n);
                });
            });
        }).observe(document.body, { childList: true, subtree: true });
    }

    /* ---------- 3D tilt + glare on product cards ---------- */
    if (finePointer && !reduce) {
        var cur = null;
        var resetCard = function (c) { if (!c) return; c.classList.remove('tilting'); c.style.transform = ''; };
        document.addEventListener('pointermove', function (e) {
            var card = e.target.closest ? e.target.closest('.product-card') : null;
            if (card !== cur) { resetCard(cur); cur = card; }
            if (!card || !card.classList.contains('in') && card.classList.contains('reveal')) return;
            var r = card.getBoundingClientRect();
            var px = (e.clientX - r.left) / r.width, py = (e.clientY - r.top) / r.height;
            card.classList.add('tilting');
            card.style.transform = 'perspective(900px) rotateX(' + ((0.5 - py) * 8).toFixed(2) + 'deg) rotateY(' + ((px - 0.5) * 10).toFixed(2) + 'deg) translateY(-6px)';
            card.style.setProperty('--gx', (px * 100).toFixed(1) + '%');
            card.style.setProperty('--gy', (py * 100).toFixed(1) + '%');
        });
        document.addEventListener('pointerleave', function () { resetCard(cur); cur = null; });
    }

    /* ---------- magnetic buttons ---------- */
    if (finePointer && !reduce) {
        document.querySelectorAll('[data-magnetic]').forEach(function (b) {
            b.addEventListener('pointermove', function (e) {
                var r = b.getBoundingClientRect();
                b.style.transform = 'translate(' + ((e.clientX - r.left - r.width / 2) * 0.25).toFixed(1) + 'px,' + ((e.clientY - r.top - r.height / 2) * 0.35).toFixed(1) + 'px)';
            });
            b.addEventListener('pointerleave', function () { b.style.transform = ''; });
        });
    }

    /* ---------- ripple ink on buttons ---------- */
    document.addEventListener('pointerdown', function (e) {
        var b = e.target.closest && e.target.closest('.btn, .pc-add');
        if (!b || b.disabled || reduce) return;
        var r = b.getBoundingClientRect();
        var s = Math.max(r.width, r.height) * 2.2;
        var ink = document.createElement('span');
        ink.className = 'lx-ripple-ink';
        ink.style.width = ink.style.height = s + 'px';
        ink.style.left = (e.clientX - r.left - s / 2) + 'px';
        ink.style.top = (e.clientY - r.top - s / 2) + 'px';
        b.appendChild(ink);
        setTimeout(function () { ink.remove(); }, 750);
    });

    /* ---------- helpers ---------- */
    function visibleEl(sel) {
        var list = document.querySelectorAll(sel);
        for (var k = 0; k < list.length; k++) {
            var r = list[k].getBoundingClientRect();
            if (r.width > 0 && r.height > 0) return list[k];
        }
        return null;
    }
    function bump(sel) {
        document.querySelectorAll(sel).forEach(function (b) {
            b.classList.remove('lx-bump'); void b.offsetWidth; b.classList.add('lx-bump');
        });
    }

    /* ---------- fly-to-cart ---------- */
    document.addEventListener('click', function (e) {
        var btn = e.target.closest && e.target.closest('[data-add-cart]');
        if (!btn || btn.disabled || btn.classList.contains('is-disabled')) return;
        var card = btn.closest('.product-card');
        var src = (card && card.querySelector('img.pm-main')) || document.getElementById('pdMainImage');
        var target = visibleEl('.site-header .icon-btn[href$="cart/"]') || visibleEl('.bottom-nav a[href$="cart/"]');
        if (!src || !target || reduce || !src.animate) { bump('.cart-count'); return; }
        var a = src.getBoundingClientRect(), b = target.getBoundingClientRect();
        var w = Math.min(150, a.width), h = w * 1.3;
        var x0 = a.left + a.width / 2 - w / 2, y0 = a.top + a.height / 2 - h / 2;
        var x1 = b.left + b.width / 2 - w / 2, y1 = b.top + b.height / 2 - h / 2;
        var fly = document.createElement('img');
        fly.className = 'lx-fly'; fly.src = src.currentSrc || src.src; fly.alt = '';
        fly.style.cssText = 'left:' + x0 + 'px;top:' + y0 + 'px;width:' + w + 'px;height:' + h + 'px;';
        document.body.appendChild(fly);
        var dx = x1 - x0, dy = y1 - y0;
        fly.animate([
            { transform: 'translate(0,0) scale(1) rotate(0deg)', opacity: 1 },
            { transform: 'translate(' + dx * 0.45 + 'px,' + (dy * 0.45 - 140) + 'px) scale(.62) rotate(-8deg)', opacity: 1, offset: 0.45 },
            { transform: 'translate(' + dx + 'px,' + dy + 'px) scale(.12) rotate(12deg)', opacity: .4 }
        ], { duration: 950, easing: 'cubic-bezier(.45,.05,.3,1)' }).onfinish = function () {
            fly.remove();
            bump('.cart-count');
            target.animate([{ transform: 'scale(1)' }, { transform: 'scale(1.25)' }, { transform: 'scale(1)' }], { duration: 450, easing: 'ease-out' });
        };
    }, true);

    /* ---------- heart burst on wishlist ---------- */
    function burst(el) {
        if (reduce) return;
        var r = el.getBoundingClientRect();
        var box = document.createElement('div');
        box.className = 'lx-burst';
        box.style.left = (r.left + r.width / 2) + 'px';
        box.style.top = (r.top + r.height / 2) + 'px';
        document.body.appendChild(box);
        var cols = ['#E8557F', '#C2A05A', '#B76E79', '#F2C4CB', '#D9BE82'];
        for (var k = 0; k < 14; k++) {
            var p = document.createElement('i');
            if (k % 3 === 0) p.className = 'h';
            p.style.background = cols[k % cols.length];
            box.appendChild(p);
            var ang = (Math.PI * 2 * k) / 14 + Math.random() * 0.4, dist = 28 + Math.random() * 30;
            p.animate([
                { transform: 'translate(0,0) scale(.4)', opacity: 1 },
                { transform: 'translate(' + Math.cos(ang) * dist + 'px,' + Math.sin(ang) * dist + 'px) scale(1)', opacity: 1, offset: 0.6 },
                { transform: 'translate(' + Math.cos(ang) * dist * 1.25 + 'px,' + (Math.sin(ang) * dist * 1.25 + 10) + 'px) scale(.2)', opacity: 0 }
            ], { duration: 750 + Math.random() * 250, easing: 'cubic-bezier(.2,.8,.2,1)' });
        }
        setTimeout(function () { box.remove(); }, 1100);
    }
    document.addEventListener('click', function (e) {
        var b = e.target.closest && e.target.closest('[data-wish]');
        if (!b) return;
        var id = b.getAttribute('data-wish');
        setTimeout(function () {
            var on = window.AG && window.AG.Wish ? window.AG.Wish.has(id) : b.classList.contains('active');
            b.classList.remove('lx-pop'); void b.offsetWidth; b.classList.add('lx-pop');
            if (on) burst(b);
            bump('.wishlist-count');
        }, 0);
    });

    /* ---------- drawer link stagger ---------- */
    document.querySelectorAll('.drawer .d-link').forEach(function (l, k) { l.style.setProperty('--n', k); });

    /* ---------- product image morph between pages ---------- */
    document.addEventListener('click', function (e) {
        var link = e.target.closest && e.target.closest('.product-card a[href]');
        if (!link || e.metaKey || e.ctrlKey || e.shiftKey) return;
        var img = link.closest('.product-card').querySelector('img.pm-main');
        var pdImg = document.getElementById('pdMainImage');
        if (pdImg) pdImg.style.viewTransitionName = 'none';
        if (img) img.style.viewTransitionName = 'lx-product';
    });
    window.addEventListener('pageshow', function () {
        document.querySelectorAll('img.pm-main').forEach(function (i) { i.style.viewTransitionName = ''; });
        var pdImg = document.getElementById('pdMainImage');
        if (pdImg) pdImg.style.viewTransitionName = '';
    });

    /* ---------- product details: zoom, swipe, lightbox ---------- */
    var mainImg = document.getElementById('pdMainImage');
    var stage = mainImg && mainImg.closest('.pd-main');
    if (stage) {
        var thumbs = Array.prototype.slice.call(document.querySelectorAll('.pd-thumb'));
        var counter = stage.querySelector('.pd-counter');
        var images = thumbs.length ? thumbs.map(function (t) { return t.getAttribute('data-full'); }) : [mainImg.src];
        var idx = 0;

        var hint = document.createElement('span');
        hint.className = 'pd-zoom-hint';
        hint.innerHTML = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.2-3.2M11 8v6M8 11h6"/></svg>' + (finePointer ? 'Hover to zoom · Click to expand' : 'Hold to zoom · Tap to expand');
        stage.appendChild(hint);

        // Phones: every photo in a swipeable strip (follows the finger), dots show where you are
        var track = stage.querySelector('[data-pd-slides]');
        var slideImgs = track ? Array.prototype.slice.call(track.querySelectorAll('img')) : [];
        var dots = Array.prototype.slice.call(stage.querySelectorAll('.pd-dots i'));
        var slidesOn = function () { return !!track && track.clientWidth > 0; };
        var markSlide = function (n) {
            dots.forEach(function (d, k) { d.classList.toggle('on', k === n); });
            if (counter) counter.textContent = (n + 1) + '/' + images.length;
        };
        if (track) {
            track.addEventListener('scroll', function () {
                var n = Math.round(track.scrollLeft / Math.max(1, track.clientWidth));
                if (n !== idx && n >= 0 && n < images.length) { idx = n; markSlide(n); }
            }, { passive: true });
        }
        var currentImg = function () { return slidesOn() ? (slideImgs[idx] || mainImg) : mainImg; };

        var swapTo = function (n) {
            idx = (n + images.length) % images.length;
            if (thumbs[idx]) thumbs[idx].click();
            else mainImg.src = images[idx];
        };
        thumbs.forEach(function (t, k) {
            t.addEventListener('click', function () {
                idx = k;
                mainImg.classList.remove('lx-swap'); void mainImg.offsetWidth; mainImg.classList.add('lx-swap');
                if (counter) counter.textContent = (k + 1) + '/' + images.length;
                t.scrollIntoView({ behavior: reduce ? 'auto' : 'smooth', block: 'nearest', inline: 'center' });
            });
        });

        if (finePointer) {
            // Start zooming on any movement over the photo — not only on "mouseenter". When the page
            // opens with the cursor already on the photo (e.g. after clicking a card, during the page
            // transition) the browser never sends mouseenter, and zoom used to need a refresh.
            stage.addEventListener('mouseenter', function () { stage.classList.add('lx-zooming'); });
            stage.addEventListener('mouseleave', function () { stage.classList.remove('lx-zooming'); mainImg.style.transformOrigin = ''; });
            stage.addEventListener('mousemove', function (e) {
                if (!stage.classList.contains('lx-zooming')) stage.classList.add('lx-zooming');
                var r = stage.getBoundingClientRect();
                mainImg.style.transformOrigin = ((e.clientX - r.left) / r.width * 100).toFixed(1) + '% ' + ((e.clientY - r.top) / r.height * 100).toFixed(1) + '%';
            });
        }

        // Touch: hold a finger on the photo to zoom in, slide it to look around, lift to zoom out.
        var sx = null, sy = null, moved = false, holdT = null, holding = false, justHeld = false;
        var originAt = function (img, x, y) {
            var r = img.getBoundingClientRect();
            img.style.transformOrigin = Math.min(100, Math.max(0, (x - r.left) / r.width * 100)).toFixed(1) + '% ' + Math.min(100, Math.max(0, (y - r.top) / r.height * 100)).toFixed(1) + '%';
        };
        var endHold = function () {
            clearTimeout(holdT);
            if (!holding) return;
            var img = currentImg();
            img.classList.remove('lx-touchzoom'); stage.classList.remove('lx-holding');
            holding = false; justHeld = true;
            setTimeout(function () { img.style.transformOrigin = ''; justHeld = false; }, 350);
        };
        stage.addEventListener('touchstart', function (e) {
            moved = false;
            if (e.touches.length !== 1) { endHold(); sx = null; return; }
            sx = e.touches[0].clientX; sy = e.touches[0].clientY;
            clearTimeout(holdT);
            holdT = setTimeout(function () {
                holding = true;
                var img = currentImg();
                originAt(img, sx, sy);
                img.classList.add('lx-touchzoom'); stage.classList.add('lx-holding');
                if (navigator.vibrate) { try { navigator.vibrate(8); } catch (err) {} }
            }, 260);
        }, { passive: true });
        stage.addEventListener('touchmove', function (e) {
            var t = e.touches[0];
            if (!holding) {
                if (sx !== null && (Math.abs(t.clientX - sx) > 8 || Math.abs(t.clientY - sy) > 8)) clearTimeout(holdT);
                return;
            }
            e.preventDefault();   // the page doesn't scroll while you look around the zoomed photo
            originAt(currentImg(), t.clientX, t.clientY);
        }, { passive: false });
        stage.addEventListener('touchend', function (e) {
            if (holding) { endHold(); sx = null; return; }
            clearTimeout(holdT);
            if (sx === null) return;
            var dx = e.changedTouches[0].clientX - sx;
            if (Math.abs(dx) > 40) moved = true;
            // the swipe strip scrolls by itself; the single main image swaps on a swipe
            if (!slidesOn() && Math.abs(dx) > 40 && images.length > 1) swapTo(idx + (dx < 0 ? 1 : -1));
            sx = null;
        });
        stage.addEventListener('touchcancel', function () { endHold(); sx = null; });
        stage.addEventListener('contextmenu', function (e) { if (!finePointer) e.preventDefault(); });   // no "save image" menu on a long press

        /* lightbox */
        var lb = document.createElement('div');
        lb.className = 'lx-lightbox';
        lb.setAttribute('role', 'dialog'); lb.setAttribute('aria-modal', 'true'); lb.setAttribute('aria-label', 'Image viewer');
        var arrow = function (d) { return '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="' + d + '"/></svg>'; };
        lb.innerHTML = '<img alt="">' +
            '<button class="lx-lb-btn lx-lb-close" type="button" aria-label="Close">' + arrow('M6 6l12 12M18 6 6 18') + '</button>' +
            (images.length > 1 ? '<button class="lx-lb-btn lx-lb-prev" type="button" aria-label="Previous">' + arrow('m15 5-7 7 7 7') + '</button>' +
            '<button class="lx-lb-btn lx-lb-next" type="button" aria-label="Next">' + arrow('m9 5 7 7-7 7') + '</button>' : '') +
            '<span class="lx-lb-count"></span>';
        document.body.appendChild(lb);
        var lbImg = lb.querySelector('img'), lbCount = lb.querySelector('.lx-lb-count');
        // zoom inside the viewer: double-tap / double-click, two-finger pinch, drag to look around
        var z = { s: 1, x: 0, y: 0 };
        var zApply = function (animate) {
            var w = lbImg.offsetWidth, h = lbImg.offsetHeight;   // layout size — unaffected by the zoom itself
            var mx = (z.s - 1) * w / 2, my = (z.s - 1) * h / 2;
            z.x = Math.max(-mx, Math.min(mx, z.x)); z.y = Math.max(-my, Math.min(my, z.y));
            lbImg.style.transition = animate ? 'transform .3s ease' : 'none';
            lbImg.style.transform = z.s > 1.01 ? 'translate(' + z.x.toFixed(1) + 'px,' + z.y.toFixed(1) + 'px) scale(' + z.s.toFixed(3) + ')' : '';
            lb.classList.toggle('lx-lb-zoomed', z.s > 1.01);
        };
        var zReset = function () { z.s = 1; z.x = 0; z.y = 0; lbImg.style.transform = ''; lbImg.style.transition = ''; lb.classList.remove('lx-lb-zoomed'); };
        var zToggleAt = function (cx, cy) {
            if (z.s > 1.01) { z.s = 1; z.x = 0; z.y = 0; }
            else {
                var r = lbImg.getBoundingClientRect();
                var px = cx - (r.left + r.width / 2), py = cy - (r.top + r.height / 2);
                z.s = 2.5; z.x = px * (1 - z.s); z.y = py * (1 - z.s);
            }
            zApply(true);
        };

        var lbShow = function (n) {
            idx = (n + images.length) % images.length;
            zReset();
            lbImg.src = images[idx]; lbImg.alt = mainImg.alt;
            lbImg.classList.remove('lx-swap'); void lbImg.offsetWidth; lbImg.classList.add('lx-swap');
            lbCount.textContent = images.length > 1 ? (idx + 1) + ' / ' + images.length : '';
        };
        var lbOpen = function () { lbShow(idx); lb.classList.add('open'); document.body.style.overflow = 'hidden'; lb.querySelector('.lx-lb-close').focus(); };
        var lbClose = function () {
            lb.classList.remove('open'); document.body.style.overflow = ''; zReset();
            if (slidesOn()) { track.scrollLeft = idx * track.clientWidth; markSlide(idx); }
            else if (thumbs[idx]) thumbs[idx].click();
        };

        stage.addEventListener('click', function (e) {
            if (e.target.closest('button') || moved || justHeld || holding) { moved = false; return; }
            lbOpen();
        });
        lb.addEventListener('click', function (e) {
            if (e.target.closest('.lx-lb-close') || e.target === lb) lbClose();
            else if (e.target.closest('.lx-lb-prev')) lbShow(idx - 1);
            else if (e.target.closest('.lx-lb-next')) lbShow(idx + 1);
        });
        lbImg.addEventListener('dblclick', function (e) { zToggleAt(e.clientX, e.clientY); });

        var lx0 = null, ly0 = null, lastTap = 0, pinch = null, pan = null, gestured = false;
        var dist = function (t) { return Math.hypot(t[0].clientX - t[1].clientX, t[0].clientY - t[1].clientY); };
        lb.addEventListener('touchstart', function (e) {
            gestured = false;
            if (e.touches.length === 2) {
                var r = lbImg.getBoundingClientRect();
                var mx = (e.touches[0].clientX + e.touches[1].clientX) / 2 - (r.left + r.width / 2) + z.x;
                var my = (e.touches[0].clientY + e.touches[1].clientY) / 2 - (r.top + r.height / 2) + z.y;
                pinch = { d: dist(e.touches), s: z.s, x: z.x, y: z.y, mx: mx, my: my }; pan = null; lx0 = null; gestured = true;
            } else if (e.touches.length === 1) {
                lx0 = e.touches[0].clientX; ly0 = e.touches[0].clientY;
                pan = z.s > 1.01 ? { x: z.x, y: z.y, sx: lx0, sy: ly0 } : null;
            }
        }, { passive: true });
        lb.addEventListener('touchmove', function (e) {
            if (pinch && e.touches.length === 2) {
                e.preventDefault();
                var s = Math.max(1, Math.min(4, pinch.s * dist(e.touches) / pinch.d));
                z.s = s;
                z.x = pinch.mx - (pinch.mx - pinch.x) * (s / pinch.s);
                z.y = pinch.my - (pinch.my - pinch.y) * (s / pinch.s);
                zApply(false);
            } else if (pan && e.touches.length === 1) {
                e.preventDefault();
                z.x = pan.x + (e.touches[0].clientX - pan.sx); z.y = pan.y + (e.touches[0].clientY - pan.sy);
                if (Math.abs(e.touches[0].clientX - pan.sx) + Math.abs(e.touches[0].clientY - pan.sy) > 6) gestured = true;
                zApply(false);
            }
        }, { passive: false });
        lb.addEventListener('touchend', function (e) {
            if (e.touches.length) return;
            if (pinch) { pinch = null; if (z.s < 1.05) { z.s = 1; z.x = 0; z.y = 0; } zApply(true); return; }
            pan = null;
            if (lx0 === null || gestured) { lx0 = null; return; }
            var t = e.changedTouches[0], dx = t.clientX - lx0, dy = t.clientY - ly0;
            if (z.s <= 1.01 && Math.abs(dx) > 40 && Math.abs(dx) > Math.abs(dy) && images.length > 1) { lbShow(idx + (dx < 0 ? 1 : -1)); lastTap = 0; }
            else if (Math.abs(dx) < 10 && Math.abs(dy) < 10 && e.target === lbImg) {
                var now = Date.now();
                if (now - lastTap < 300) { e.preventDefault(); zToggleAt(t.clientX, t.clientY); lastTap = 0; } else lastTap = now;
            }
            lx0 = null;
        });
        document.addEventListener('keydown', function (e) {
            if (!lb.classList.contains('open')) return;
            if (e.key === 'Escape') lbClose();
            else if (e.key === 'ArrowLeft') lbShow(idx - 1);
            else if (e.key === 'ArrowRight') lbShow(idx + 1);
        });
    }

    /* ---------- falling rose petals + gold dust (any canvas.lx-petals) ---------- */
    function petals(canvas) {
        if (reduce || !canvas.getContext) return;
        var ctx = canvas.getContext('2d');
        var density = parseFloat(canvas.getAttribute('data-density')) || 1;
        var W = 0, H = 0, dpr = Math.min(window.devicePixelRatio || 1, 2);
        var parts = [], running = false, frame;
        var colors = ['#E8A5AF', '#F2C4CB', '#D98A97', '#F7D9DD', '#C76B7B'];
        var size = function () {
            var r = canvas.getBoundingClientRect();
            W = r.width; H = r.height;
            canvas.width = W * dpr; canvas.height = H * dpr;
            ctx.setTransform(dpr, 0, 0, dpr, 0, 0);
        };
        var spawn = function (fresh) {
            var petal = Math.random() < 0.55;
            return {
                petal: petal, x: Math.random() * W, y: fresh ? Math.random() * H : -20,
                r: petal ? 5 + Math.random() * 6 : 0.8 + Math.random() * 1.6,
                vy: petal ? 0.35 + Math.random() * 0.6 : 0.15 + Math.random() * 0.3,
                vx: -0.2 + Math.random() * 0.5, rot: Math.random() * Math.PI * 2,
                vr: -0.02 + Math.random() * 0.04, sway: Math.random() * Math.PI * 2,
                c: colors[(Math.random() * colors.length) | 0], tw: Math.random() * Math.PI * 2
            };
        };
        var init = function () {
            size();
            var n = Math.round(Math.min(46, Math.max(10, W / 26)) * density);
            parts = [];
            for (var k = 0; k < n; k++) parts.push(spawn(true));
        };
        var draw = function () {
            ctx.clearRect(0, 0, W, H);
            for (var k = 0; k < parts.length; k++) {
                var p = parts[k];
                p.sway += 0.012; p.x += p.vx + Math.sin(p.sway) * 0.35; p.y += p.vy; p.rot += p.vr;
                if (p.y > H + 20 || p.x < -30 || p.x > W + 30) { parts[k] = spawn(false); continue; }
                if (p.petal) {
                    ctx.save();
                    ctx.translate(p.x, p.y); ctx.rotate(p.rot);
                    ctx.scale(1, 0.55 + 0.45 * Math.abs(Math.sin(p.sway * 1.6)));
                    ctx.globalAlpha = 0.75; ctx.fillStyle = p.c;
                    ctx.beginPath();
                    ctx.moveTo(0, -p.r);
                    ctx.bezierCurveTo(p.r, -p.r * 0.6, p.r * 0.8, p.r * 0.7, 0, p.r);
                    ctx.bezierCurveTo(-p.r * 0.8, p.r * 0.7, -p.r, -p.r * 0.6, 0, -p.r);
                    ctx.fill(); ctx.restore();
                } else {
                    p.tw += 0.05;
                    ctx.globalAlpha = 0.35 + 0.65 * Math.abs(Math.sin(p.tw));
                    ctx.fillStyle = '#E0BE72';
                    ctx.beginPath(); ctx.arc(p.x, p.y, p.r, 0, Math.PI * 2); ctx.fill();
                }
            }
            ctx.globalAlpha = 1;
            frame = raf(draw);
        };
        var play = function () { if (!running) { running = true; frame = raf(draw); } };
        var pause = function () { running = false; cancelAnimationFrame(frame); };
        init();
        window.addEventListener('resize', init);
        if ('IntersectionObserver' in window) {
            new IntersectionObserver(function (en) { en[0].isIntersecting ? play() : pause(); }).observe(canvas);
        } else { play(); }
        document.addEventListener('visibilitychange', function () { document.hidden ? pause() : play(); });
    }
    document.querySelectorAll('canvas.lx-petals').forEach(petals);

    /* ---------- celebration burst (order success) ---------- */
    var party = document.querySelector('[data-celebrate]');
    if (party && !reduce && party.animate) {
        setTimeout(function () {
            var r = party.getBoundingClientRect();
            var cx = r.left + r.width / 2, cy = r.top + r.height / 2;
            var cols = ['#C2A05A', '#E8A5AF', '#B76E79', '#F1D9A0', '#6E1124', '#F7D9DD'];
            for (var k = 0; k < 70; k++) {
                var c = document.createElement('i');
                var big = k % 4 === 0;
                c.style.cssText = 'position:fixed;z-index:9997;pointer-events:none;left:' + cx + 'px;top:' + cy + 'px;width:' + (big ? 10 : 7) + 'px;height:' + (big ? 14 : 7) + 'px;border-radius:' + (big ? '50% 50% 50% 0' : '2px') + ';background:' + cols[k % cols.length];
                document.body.appendChild(c);
                var ang = Math.random() * Math.PI * 2, dist = 120 + Math.random() * 260;
                var dx = Math.cos(ang) * dist, dy = Math.sin(ang) * dist * 0.7 - 80;
                c.animate([
                    { transform: 'translate(-50%,-50%) rotate(0deg) scale(.4)', opacity: 1 },
                    { transform: 'translate(' + dx + 'px,' + dy + 'px) rotate(' + (Math.random() * 540) + 'deg) scale(1)', opacity: 1, offset: 0.55 },
                    { transform: 'translate(' + dx * 1.1 + 'px,' + (dy + 260) + 'px) rotate(' + (Math.random() * 900) + 'deg) scale(.8)', opacity: 0 }
                ], { duration: 1800 + Math.random() * 1200, easing: 'cubic-bezier(.2,.7,.3,1)' }).onfinish = (function (el) { return function () { el.remove(); }; })(c);
            }
        }, html.classList.contains('lx-hold') ? 2600 : 450);
    }

    /* ---------- init ---------- */
    markImgs();
    setupReveal();
})();
