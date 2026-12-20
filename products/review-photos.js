/* =====================================================
   AngResham — review photos on the product page
   1. Review form: up to N photos, made smaller in the browser before upload
      (phone photos are 3–8 MB; they leave as ~150–400 KB), with previews and ✕ to drop one.
      The word beside the stars follows the chosen star ("Loved it").
      The form stays folded until "Write a review" (or the address ends in #write-review, e.g. after signing in).
   2. Photos under a review open large in a simple viewer (← → / swipe, Esc closes).
   ===================================================== */
(function () {
    'use strict';

    /* ---------- 1. the review form ---------- */
    var sheet = document.getElementById('rvForm'), openBtn = document.querySelector('[data-rv-open]');
    if (sheet && openBtn) {
        var still = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
        var fold = function (open, jump) {
            sheet.hidden = !open;
            sheet.classList.toggle('is-opening', open);
            openBtn.setAttribute('aria-expanded', open ? 'true' : 'false');
            if (open && jump) {
                sheet.scrollIntoView({ behavior: still ? 'auto' : 'smooth', block: 'start' });
                (sheet.querySelector('input[name="rating"]:checked') || sheet.querySelector('input[name="rating"]')).focus({ preventScroll: true });
            }
        };
        openBtn.setAttribute('aria-expanded', sheet.hidden ? 'false' : 'true');
        openBtn.addEventListener('click', function () { fold(sheet.hidden, true); });
        sheet.querySelector('[data-rv-close]').addEventListener('click', function () { fold(false); openBtn.focus(); });
        if (location.hash === '#write-review') fold(true);
        window.addEventListener('hashchange', function () { if (location.hash === '#write-review') fold(true, true); });
    }
    var word = document.querySelector('[data-rv-word]');
    if (word) {
        word.parentNode.addEventListener('change', function (e) {
            if (e.target.dataset.word) word.textContent = e.target.dataset.word;
        });
    }
    var field = document.querySelector('[data-rv-photos]');
    if (field && window.DataTransfer) {
        var form   = field.closest('form');
        var input  = field.querySelector('input[type="file"]');
        var addBox = field.querySelector('.rv-photo-add');
        var grid   = field.querySelector('.rv-photo-grid');
        var note   = field.querySelector('.rv-photo-note');
        var MAX    = +field.dataset.max || 4;
        var PX     = 1600;
        var chosen = [];                // compressed File objects, in order
        var busy   = 0;

        var keptOld = function () {     // saved photos not ticked for removal
            return field.querySelectorAll('.rv-photo-old input:not(:checked)').length;
        };
        var room = function () { return MAX - keptOld() - chosen.length; };
        var sync = function () {
            var d = new DataTransfer();
            chosen.forEach(function (f) { d.items.add(f); });
            input.files = d.files;
            addBox.hidden = room() <= 0;
        };
        var draw = function () {
            grid.querySelectorAll('.rv-photo-new').forEach(function (n) { URL.revokeObjectURL(n.dataset.url); n.remove(); });
            chosen.forEach(function (f, i) {
                var u = URL.createObjectURL(f);
                var el = document.createElement('span');
                el.className = 'rv-photo-new';
                el.dataset.url = u;
                el.innerHTML = '<img alt="">' + '<button type="button" aria-label="Remove this photo">✕</button>';
                el.querySelector('img').src = u;
                el.querySelector('button').addEventListener('click', function () { chosen.splice(i, 1); draw(); sync(); });
                grid.insertBefore(el, addBox);
            });
        };
        var shrink = function (file) {
            return new Promise(function (resolve) {
                if (!/^image\/(jpeg|png|webp)$/.test(file.type)) { resolve(file); return; }
                var url = URL.createObjectURL(file), img = new Image();
                img.onload = function () {
                    URL.revokeObjectURL(url);
                    var sc = Math.min(1, PX / Math.max(img.naturalWidth, img.naturalHeight));
                    var c = document.createElement('canvas');
                    c.width = Math.max(1, Math.round(img.naturalWidth * sc));
                    c.height = Math.max(1, Math.round(img.naturalHeight * sc));
                    var ctx = c.getContext('2d');
                    ctx.fillStyle = '#fff'; ctx.fillRect(0, 0, c.width, c.height);
                    ctx.drawImage(img, 0, 0, c.width, c.height);
                    c.toBlob(function (b) {
                        if (!b || b.size >= file.size) { resolve(file); return; }
                        resolve(new File([b], file.name.replace(/\.[^.]+$/, '') + '.jpg', { type: 'image/jpeg', lastModified: Date.now() }));
                    }, 'image/jpeg', 0.82);
                };
                img.onerror = function () { URL.revokeObjectURL(url); resolve(file); };
                img.src = url;
            });
        };

        input.addEventListener('change', function () {
            var picked = Array.prototype.slice.call(input.files || []);
            sync();                                    // the input goes back to the photos already chosen
            if (!picked.length) return;
            var space = room();
            var extra = picked.length - Math.max(0, space);
            picked = picked.slice(0, Math.max(0, space));
            note.textContent = extra > 0 ? 'Only ' + MAX + ' photos fit on one review, so ' + extra + ' ' + (extra === 1 ? 'was' : 'were') + ' left out.' : 'Getting your photos ready…';
            busy++;
            Promise.all(picked.map(shrink)).then(function (files) {
                files.forEach(function (f) {
                    if (/^image\//.test(f.type)) chosen.push(f);
                    else note.textContent = 'Only photos (JPG, PNG or WEBP) can be added.';
                });
                busy--;
                draw(); sync();
                if (note.textContent === 'Getting your photos ready…') note.textContent = '';
            });
        });
        field.addEventListener('change', function (e) {
            if (e.target.matches('.rv-photo-old input')) {
                e.target.closest('.rv-photo-old').classList.toggle('is-removed', e.target.checked);
                if (room() < 0) {                      // un-ticked a saved photo with no space left: drop the newest new one
                    chosen.pop(); draw();
                }
                sync();
            }
        });
        form.addEventListener('submit', function (e) {
            if (busy > 0) { e.preventDefault(); note.textContent = 'One moment — your photos are still getting ready.'; }
        });
    }

    /* ---------- 2. viewer for photos under reviews ---------- */
    var galleries = document.querySelectorAll('[data-rv-gallery]');
    if (!galleries.length) return;
    var box = document.createElement('div');
    box.className = 'rv-viewer';
    box.setAttribute('role', 'dialog');
    box.setAttribute('aria-modal', 'true');
    box.setAttribute('aria-label', 'Review photo');
    box.hidden = true;
    box.innerHTML = '<img alt="">' +
        '<button type="button" class="rv-v-btn rv-v-close" aria-label="Close">✕</button>' +
        '<button type="button" class="rv-v-btn rv-v-prev" aria-label="Previous photo">‹</button>' +
        '<button type="button" class="rv-v-btn rv-v-next" aria-label="Next photo">›</button>';
    document.body.appendChild(box);
    var big = box.querySelector('img'), list = [], at = 0, opener = null, x0 = null;
    var show = function (i) {
        at = (i + list.length) % list.length;
        big.src = list[at].href;
        big.alt = list[at].querySelector('img').alt;
        box.classList.toggle('single', list.length < 2);
    };
    var close = function () { box.hidden = true; document.body.style.overflow = ''; if (opener) opener.focus(); };
    galleries.forEach(function (g) {
        g.addEventListener('click', function (e) {
            var a = e.target.closest('.rv-photo');
            if (!a) return;
            e.preventDefault();
            list = Array.prototype.slice.call(g.querySelectorAll('.rv-photo'));
            opener = a;
            show(list.indexOf(a));
            box.hidden = false;
            document.body.style.overflow = 'hidden';
            box.querySelector('.rv-v-close').focus();
        });
    });
    box.addEventListener('click', function (e) {
        if (e.target.closest('.rv-v-prev')) show(at - 1);
        else if (e.target.closest('.rv-v-next')) show(at + 1);
        else if (e.target.closest('.rv-v-close') || e.target === box) close();
    });
    box.addEventListener('touchstart', function (e) { x0 = e.touches[0].clientX; }, { passive: true });
    box.addEventListener('touchend', function (e) {
        if (x0 === null) return;
        var dx = e.changedTouches[0].clientX - x0;
        if (Math.abs(dx) > 45 && list.length > 1) show(at + (dx < 0 ? 1 : -1));
        x0 = null;
    });
    document.addEventListener('keydown', function (e) {
        if (box.hidden) return;
        if (e.key === 'Escape') close();
        else if (e.key === 'ArrowLeft') show(at - 1);
        else if (e.key === 'ArrowRight') show(at + 1);
    });
})();
