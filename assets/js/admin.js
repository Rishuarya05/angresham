/* =====================================================
   AngResham — Admin panel JS
   ===================================================== */
(function () {
    'use strict';
    const BASE = (window.AG_BASE || '').replace(/\/$/, '');

    // Sidebar — wide screens collapse it to an icon rail (remembered); smaller screens slide it in.
    const root    = document.documentElement;
    const sidebar = document.getElementById('adminSidebar');
    const overlay = document.getElementById('adminOverlay');
    const burger  = document.getElementById('adminBurger');
    const DESKTOP = () => window.matchMedia('(min-width: 1100px)').matches;
    function closeSidebar() { sidebar.classList.remove('open'); overlay.classList.remove('show'); }
    function toggleSidebar() {
        if (DESKTOP()) {
            const on = root.classList.toggle('rail');
            try { localStorage.setItem('ag_admin_rail', on ? '1' : '0'); } catch (e) {}
        } else if (sidebar.classList.contains('open')) {
            closeSidebar();
        } else {
            sidebar.classList.add('open'); overlay.classList.add('show');
        }
    }
    if (burger) burger.addEventListener('click', toggleSidebar);
    if (overlay) overlay.addEventListener('click', closeSidebar);
    window.addEventListener('resize', function () { if (DESKTOP()) closeSidebar(); else root.classList.remove('rail'); });
    document.addEventListener('keydown', function (e) { if (e.key === 'Escape') { closeSidebar(); document.querySelectorAll('.topbar-user[open]').forEach(d => d.removeAttribute('open')); } });
    if (sidebar) sidebar.addEventListener('click', function (e) {
        if (e.target.closest('.admin-nav a') && !DESKTOP()) closeSidebar();
    });
    // Account menu: close when clicking elsewhere
    document.addEventListener('click', function (e) {
        document.querySelectorAll('.topbar-user[open]').forEach(function (d) { if (!d.contains(e.target)) d.removeAttribute('open'); });
    });

    // Toast
    const wrap = document.getElementById('adminToastWrap');
    function toast(msg, variant) {
        if (!wrap) { alert(msg); return; }
        const t = document.createElement('div');
        t.className = 'ad-toast' + (variant === 'bad' ? ' bad' : '');
        t.setAttribute('role', 'status');
        t.textContent = msg;
        wrap.appendChild(t);
        requestAnimationFrame(() => t.classList.add('show'));
        setTimeout(() => { t.classList.remove('show'); setTimeout(() => t.remove(), 350); }, 2800);
    }

    // POST helper — always sends the CSRF token from <meta name="csrf">
    const CSRF = (document.querySelector('meta[name="csrf"]') || {}).content || '';
    function post(url, data) {
        const body = new URLSearchParams(data || {});
        if (!body.has('csrf')) body.set('csrf', CSRF);
        return fetch(BASE + url, {
            method: 'POST',
            credentials: 'same-origin',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded', 'X-Requested-With': 'XMLHttpRequest' },
            body: body.toString()
        }).then(r => r.json());
    }

    // Dashboard chart: hover / focus tooltip on each day
    document.querySelectorAll('.bar-chart').forEach(function (chart) {
        const tip = chart.querySelector('.bc-tip');
        if (!tip) return;
        function show(col) {
            tip.textContent = col.getAttribute('data-tip');
            tip.hidden = false;
            const c = chart.getBoundingClientRect(), r = col.getBoundingClientRect();
            const x = Math.min(Math.max(r.left - c.left + r.width / 2, 70), c.width - 70);
            tip.style.left = x + 'px';
            chart.querySelectorAll('.bc-col.hot').forEach(x => x.classList.remove('hot'));
            col.classList.add('hot');
        }
        function hide() { tip.hidden = true; chart.querySelectorAll('.bc-col.hot').forEach(x => x.classList.remove('hot')); }
        chart.querySelectorAll('.bc-col').forEach(function (col) {
            col.addEventListener('mouseenter', () => show(col));
            col.addEventListener('focus', () => show(col));
            col.addEventListener('blur', hide);
        });
        chart.addEventListener('mouseleave', hide);
    });

    // Bulk selection: any [data-bulk] block with .bulk-all + .bulk-check boxes and a .bulk-bar
    document.querySelectorAll('[data-bulk]').forEach(function (box) {
        const all = box.querySelector('.bulk-all');
        const bar = box.querySelector('.bulk-bar');
        const countEl = box.querySelector('[data-bulk-count]');
        const rows = () => Array.prototype.slice.call(box.querySelectorAll('.bulk-check:not(.bulk-all)'));
        function sync() {
            const list = rows(), on = list.filter(c => c.checked);
            if (countEl) countEl.textContent = on.length;
            if (bar) bar.hidden = on.length === 0;
            if (all) { all.checked = on.length > 0 && on.length === list.length; all.indeterminate = on.length > 0 && on.length < list.length; }
            list.forEach(c => { const tr = c.closest('tr, .enq-card'); if (tr) tr.classList.toggle('is-selected', c.checked); });
        }
        if (all) all.addEventListener('change', function () { rows().forEach(c => { c.checked = all.checked; }); sync(); });
        box.addEventListener('change', function (e) { if (e.target.classList.contains('bulk-check') && !e.target.classList.contains('bulk-all')) sync(); });
        const clear = box.querySelector('[data-bulk-clear]');
        if (clear) clear.addEventListener('click', function () { rows().forEach(c => { c.checked = false; }); sync(); });
        // shift-click to tick a range
        let last = null;
        box.addEventListener('click', function (e) {
            const c = e.target.closest('.bulk-check:not(.bulk-all)');
            if (!c) return;
            const list = rows();
            if (e.shiftKey && last) { const a = list.indexOf(last), b = list.indexOf(c); list.slice(Math.min(a, b), Math.max(a, b) + 1).forEach(x => { x.checked = c.checked; }); sync(); }
            last = c;
        });
        sync();
    });
    /* ---------- Styled confirmation dialog ----------
       Buttons/links with data-confirm, and forms with data-confirm, ask first. */
    const cf = document.getElementById('confirmDlg');
    function askConfirm(text, danger) {
        return new Promise(function (resolve) {
            if (!cf) { resolve(window.confirm(text)); return; }
            cf.querySelector('#cfText').textContent = text;
            const yes = cf.querySelector('[data-cf="yes"]');
            yes.className = 'btn ' + (danger ? 'btn-danger-solid' : 'btn-primary');
            cf.hidden = false;
            yes.focus();
            function done(v) { cf.hidden = true; cf.removeEventListener('click', onClick); document.removeEventListener('keydown', onKey, true); resolve(v); }
            function onClick(e) { const b = e.target.closest('[data-cf]'); if (b) done(b.getAttribute('data-cf') === 'yes'); else if (e.target === cf) done(false); }
            function onKey(e) { if (e.key === 'Escape') { e.stopPropagation(); done(false); } }
            cf.addEventListener('click', onClick);
            document.addEventListener('keydown', onKey, true);
        });
    }
    const isDanger = t => /delete|cancel|remove|block|refund|permanent/i.test(t);
    document.addEventListener('click', function (e) {
        const b = e.target.closest('[data-confirm]');
        if (!b || b.tagName === 'FORM' || b.dataset.confirmed === '1') return;
        e.preventDefault();
        const text = b.getAttribute('data-confirm');
        askConfirm(text, isDanger(text)).then(function (ok) {
            if (!ok) return;
            b.dataset.confirmed = '1';
            if (b.tagName === 'A') { location.href = b.href; return; }
            const form = b.form || b.closest('form');
            if (form && form.requestSubmit) form.requestSubmit(b); else b.click();
            setTimeout(() => { delete b.dataset.confirmed; }, 500);
        });
    });
    document.addEventListener('submit', function (e) {
        const f = e.target;
        if (!f.matches('form[data-confirm]') || f.dataset.confirmed === '1') return;
        e.preventDefault();
        const text = f.getAttribute('data-confirm'), sub = e.submitter;
        askConfirm(text, isDanger(text)).then(function (ok) {
            if (!ok) return;
            f.dataset.confirmed = '1';
            f.requestSubmit ? f.requestSubmit(sub || undefined) : f.submit();
            setTimeout(() => { delete f.dataset.confirmed; }, 500);
        });
    });

    // Order status form: cancelling / returning is final, so ask first
    document.addEventListener('click', function (e) {
        const b = e.target.closest('[data-final-confirm]');
        if (!b || b.dataset.confirmed === '1') return;
        const sel = b.form && b.form.querySelector('select[name="status"]');
        const v = sel ? sel.value : '';
        if (v !== 'cancelled' && v !== 'returned') return;
        e.preventDefault();
        askConfirm('Mark this order ' + v + '? This is final — stock goes back and the customer is emailed.', true).then(function (ok) {
            if (ok) { b.dataset.confirmed = '1'; b.form.requestSubmit ? b.form.requestSubmit(b) : b.form.submit(); }
        });
    });

    /* ---------- Tooltips: icon-only buttons get a visible label ---------- */
    document.querySelectorAll('.icon-action[title], .switch[title], .topbar-icon[title]').forEach(function (el) {
        el.setAttribute('data-tip', el.getAttribute('title'));
        if (!el.getAttribute('aria-label')) el.setAttribute('aria-label', el.getAttribute('title'));
        el.removeAttribute('title');
    });

    /* ---------- "What you can do here" remembers open / closed per page ---------- */
    document.querySelectorAll('.page-help').forEach(function (d) {
        const k = 'ag_help_' + (d.getAttribute('data-help-key') || 'page');
        // Starts folded to one line; it stays open on pages where you open it
        try { d.open = localStorage.getItem(k) === '1'; } catch (e) { d.open = false; }
        d.addEventListener('toggle', function () { try { localStorage.setItem(k, d.open ? '1' : '0'); } catch (e) {} });
    });

    /* ---------- Menus built on <details>: close on outside click ---------- */
    document.addEventListener('click', function (e) {
        document.querySelectorAll('.topbar-create[open]').forEach(function (d) { if (!d.contains(e.target)) d.removeAttribute('open'); });
    });

    /* ---------- Deep links: ?import=1 opens the importer, #import highlights a panel ---------- */
    if (/[?&]import=1/.test(location.search)) { const ib = document.getElementById('importBox'); if (ib) { ib.hidden = false; ib.classList.add('flash-target'); ib.scrollIntoView({ block: 'center' }); } }
    if (location.hash === '#import') { const ib = document.querySelector('.import-box'); if (ib) { ib.classList.add('flash-target'); ib.scrollIntoView({ block: 'center' }); } }

    /* ---------- Search / jump palette ---------- */
    const pal = document.getElementById('cmdPalette');
    const input = document.getElementById('cmdInput');
    const list = document.getElementById('cmdList');
    const ITEMS = window.AG_CMD || [], ICONS = window.AG_ICONS || {}, NAV = window.AG_NAV || {};
    const icon = k => '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' + (ICONS[k] || ICONS.sparkle || '') + '</svg>';
    const esc = s => String(s == null ? '' : s).replace(/[&<>"]/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]));
    let shown = [], active = 0, liveTimer = null, liveSeq = 0, lastFocus = null;
    function score(item, q) {
        if (!q) return item.group === 'Actions' ? 2 : (item.group === 'Go to' ? 1 : 0);
        const t = (item.title || '').toLowerCase(), hay = (t + ' ' + (item.sub || '') + ' ' + (item.kw || '') + ' ' + item.group).toLowerCase();
        const words = q.split(/\s+/).filter(Boolean);
        if (!words.every(w => hay.indexOf(w) !== -1)) return -1;
        return (t.indexOf(q) === 0 ? 30 : 0) + (t.indexOf(q) !== -1 ? 15 : 0) + words.filter(w => t.indexOf(w) !== -1).length * 5;
    }
    function render(live) {
        const q = input.value.trim().toLowerCase();
        let local = ITEMS.map(i => [i, score(i, q)]).filter(x => x[1] >= 0).sort((a, b) => b[1] - a[1]).map(x => x[0]);
        if (!q) local = local.filter(i => i.group !== 'How do I…').slice(0, 12).concat(ITEMS.filter(i => i.group === 'How do I…').slice(0, 4));
        else local = local.slice(0, 14);
        shown = (live || []).concat(local);
        if (!shown.length) { list.innerHTML = '<p class="cmd-empty">Nothing found for “' + esc(input.value) + '”. Try an order number, a phone number, a saree name, or words like “stock”, “ship”, “refund”.</p>'; return; }
        const groups = {};
        shown.forEach((it, i) => { (groups[it.group] = groups[it.group] || []).push([it, i]); });
        const order = ['Orders', 'Sarees', 'Customers', 'Categories', 'Promo codes', 'Actions', 'How do I…', 'Go to'];
        list.innerHTML = Object.keys(groups).sort((a, b) => order.indexOf(a) - order.indexOf(b)).map(g =>
            '<div class="cmd-group"><span class="cmd-gl">' + esc(g) + '</span>' + groups[g].map(([it, i]) =>
                '<a class="cmd-item' + (i === active ? ' on' : '') + '" role="option" data-i="' + i + '" href="' + esc(it.url) + '"' + (it.blank ? ' target="_blank" rel="noopener"' : '') + '>' +
                '<span class="ci-ic">' + icon(it.icon) + '</span><span class="ci-txt"><b>' + esc(it.title) + '</b>' + (it.sub ? '<small>' + esc(it.sub) + '</small>' : '') + '</span><span class="ci-go">↵</span></a>'
            ).join('') + '</div>').join('');
        // keep the active row on screen
        const on = list.querySelector('.cmd-item.on'); if (on) on.scrollIntoView({ block: 'nearest' });
    }
    function liveSearch() {
        clearTimeout(liveTimer);
        const q = input.value.trim();
        if (q.length < 2 || !NAV.search) { render([]); return; }
        render(window.__agLive || []);
        const seq = ++liveSeq;
        liveTimer = setTimeout(function () {
            fetch(NAV.search + '?q=' + encodeURIComponent(q), { credentials: 'same-origin', headers: { 'X-Requested-With': 'XMLHttpRequest' } })
                .then(r => r.json()).then(function (d) { if (seq !== liveSeq) return; window.__agLive = d.results || []; active = 0; render(window.__agLive); })
                .catch(function () {});
        }, 160);
    }
    function openPal(prefill) {
        if (!pal) return;
        lastFocus = document.activeElement;
        pal.hidden = false; document.body.classList.add('cmd-open');
        input.value = prefill || ''; window.__agLive = []; active = 0; render([]);
        setTimeout(() => input.focus(), 10);
    }
    function closePal() { if (!pal || pal.hidden) return; pal.hidden = true; document.body.classList.remove('cmd-open'); if (lastFocus && lastFocus.focus) lastFocus.focus(); }
    function go(i) {
        const it = shown[i]; if (!it) return;
        if (it.blank) { window.open(it.url, '_blank', 'noopener'); closePal(); } else { location.href = it.url; }
    }
    if (pal) {
        document.querySelectorAll('[data-cmd-open]').forEach(b => b.addEventListener('click', () => openPal()));
        input.addEventListener('input', function () { active = 0; liveSearch(); });
        input.addEventListener('keydown', function (e) {
            if (e.key === 'ArrowDown') { e.preventDefault(); active = Math.min(shown.length - 1, active + 1); render(window.__agLive); }
            else if (e.key === 'ArrowUp') { e.preventDefault(); active = Math.max(0, active - 1); render(window.__agLive); }
            else if (e.key === 'Enter') { e.preventDefault(); go(active); }
            else if (e.key === 'Escape') { e.preventDefault(); closePal(); }
        });
        list.addEventListener('mousemove', function (e) { const a = e.target.closest('.cmd-item'); if (a && +a.dataset.i !== active) { active = +a.dataset.i; list.querySelectorAll('.cmd-item.on').forEach(x => x.classList.remove('on')); a.classList.add('on'); } });
        list.addEventListener('click', function (e) { const a = e.target.closest('.cmd-item'); if (a && a.target === '_blank') { setTimeout(closePal, 50); } });
        pal.addEventListener('click', function (e) { if (e.target === pal) closePal(); });
    }

    /* ---------- Help & shortcuts dialog ---------- */
    const sc = document.getElementById('shortcutsDlg');
    function openSc() { if (sc) { sc.hidden = false; const c = sc.querySelector('[data-close-dlg]'); if (c) c.focus(); } }
    function closeSc() { if (sc) sc.hidden = true; }
    document.querySelectorAll('[data-shortcuts]').forEach(b => b.addEventListener('click', openSc));
    if (sc) sc.addEventListener('click', function (e) { if (e.target === sc || e.target.closest('[data-close-dlg]')) closeSc(); });

    /* ---------- Keyboard: Ctrl K or / opens search, Esc closes ---------- */
    document.addEventListener('keydown', function (e) {
        const t = e.target, typing = t && (t.isContentEditable || /^(INPUT|TEXTAREA|SELECT)$/.test(t.tagName));
        if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 'k') { e.preventDefault(); pal && !pal.hidden ? closePal() : openPal(); return; }
        if (e.key === 'Escape') { closePal(); closeSc(); return; }
        if (typing || e.ctrlKey || e.metaKey || e.altKey) return;
        if (e.key === '/') { e.preventDefault(); openPal(); }
    });

    // Generic modal
    function openModal(id) { const m = document.getElementById(id); if (m) m.classList.add('show'); }
    function closeModal(el) { const m = el.closest('.modal-overlay') || document.querySelector('.modal-overlay.show'); if (m) m.classList.remove('show'); }
    document.addEventListener('click', function (e) {
        if (e.target.matches('[data-modal-open]')) openModal(e.target.getAttribute('data-modal-open'));
        if (e.target.matches('[data-modal-close]') || e.target.classList.contains('modal-overlay')) closeModal(e.target);
    });

    /* ---------- Photo compressor (runs in the admin's browser, before upload) ----------
     * Phone / camera photos are 3–25 MB. We turn them upright, shrink them to the size set in
     * Settings → Website → Photo compression (window.AG_IMG) and re-save as WebP, so a typical
     * saree photo uploads as ~80–200 KB. The server compresses again if anything still arrives big. */
    const IMG = Object.assign({ max: 1400, q: 0.7 }, window.AG_IMG || {});
    let webpOk = null;
    function canWebp() {
        if (webpOk === null) {
            try { const c = document.createElement('canvas'); c.width = c.height = 1; webpOk = c.toDataURL('image/webp').indexOf('data:image/webp') === 0; }
            catch (e) { webpOk = false; }
        }
        return webpOk;
    }
    function fmtSize(b) { return b >= 1048576 ? (b / 1048576).toFixed(1) + ' MB' : Math.max(1, Math.round(b / 1024)) + ' KB'; }
    async function decodeImage(file) {
        if (window.createImageBitmap) {
            try { return await createImageBitmap(file, { imageOrientation: 'from-image' }); } catch (e) { /* older browser */ }
            try { return await createImageBitmap(file); } catch (e) { /* fall through */ }
        }
        return await new Promise((res, rej) => {
            const im = new Image(), u = URL.createObjectURL(file);
            im.onload = () => { URL.revokeObjectURL(u); res(im); };
            im.onerror = () => { URL.revokeObjectURL(u); rej(new Error('decode')); };
            im.src = u;
        });
    }
    /** Returns a smaller File (WebP, or JPEG where the browser can't make WebP) — or the original if that is already smaller. */
    async function compressImage(file, max) {
        max = max || IMG.max;
        if (!/^image\/(jpeg|png|webp)$/.test(file.type)) return file;   // GIFs stay as they are (may be animated)
        let img;
        try { img = await decodeImage(file); } catch (e) { return file; }
        const sw = img.width || img.naturalWidth, sh = img.height || img.naturalHeight;
        if (!sw || !sh) return file;
        const scale = Math.min(1, max / Math.max(sw, sh));
        const w = Math.max(1, Math.round(sw * scale)), h = Math.max(1, Math.round(sh * scale));
        const c = document.createElement('canvas'); c.width = w; c.height = h;
        const ctx = c.getContext('2d');
        const type = canWebp() ? 'image/webp' : 'image/jpeg';
        if (type === 'image/jpeg') { ctx.fillStyle = '#fff'; ctx.fillRect(0, 0, w, h); }   // JPEG has no transparency
        ctx.imageSmoothingEnabled = true; ctx.imageSmoothingQuality = 'high';
        ctx.drawImage(img, 0, 0, w, h);
        if (img.close) img.close();
        const blob = await new Promise(r => c.toBlob(r, type, IMG.q));
        c.width = c.height = 0;   // free the memory straight away (big photos)
        if (!blob || (blob.size >= file.size && scale >= 1)) return file;
        return new File([blob], file.name.replace(/\.[^.]+$/, '') + (type === 'image/webp' ? '.webp' : '.jpg'), { type, lastModified: Date.now() });
    }
    function savingText(before, after) {
        if (after >= before) return fmtSize(after);
        return fmtSize(before) + ' → ' + fmtSize(after) + ' (' + Math.min(99, Math.round((1 - after / before) * 100)) + '% smaller)';
    }
    function lockSubmit(form, on) {
        if (!form) return;
        form.querySelectorAll('button[type="submit"], button:not([type]), input[type="submit"]').forEach(b => {
            if (b.name === 'img_op') return;
            if (on) { b.dataset.wasDisabled = b.disabled ? '1' : ''; b.disabled = true; } else if (!b.dataset.wasDisabled) { b.disabled = false; }
        });
        form.classList.toggle('is-compressing', !!on);
    }
    window.AGAdminCompress = compressImage;

    // Single photo inputs (category, banner): <input type="file" data-compress="700">
    function initSingleCompress() {
        document.querySelectorAll('input[type="file"][data-compress]').forEach(inp => {
            const note = document.createElement('small');
            note.className = 'compress-note'; note.hidden = true; note.setAttribute('aria-live', 'polite');
            inp.insertAdjacentElement('afterend', note);
            inp.addEventListener('change', async () => {
                const f = inp.files && inp.files[0];
                if (!f) { note.hidden = true; return; }
                note.hidden = false; note.className = 'compress-note busy'; note.textContent = 'Compressing ' + fmtSize(f.size) + ' photo…';
                lockSubmit(inp.form, true);
                try {
                    const out = await compressImage(f, +inp.dataset.compress || 0);
                    if (out !== f) { const d = new DataTransfer(); d.items.add(out); inp.files = d.files; }
                    note.className = 'compress-note ok'; note.textContent = 'Ready to upload: ' + savingText(f.size, out.size);
                } catch (e) {
                    note.className = 'compress-note'; note.textContent = 'Uploading as is — the server will compress it.';
                }
                lockSubmit(inp.form, false);
            });
        });
    }

    // Multi-image uploader (product form) with compression, preview, remove, set-primary
    function initImageUploader() {
        const input = document.getElementById('imgInput');
        const drop  = document.getElementById('imgDrop');
        const previews = document.getElementById('imgPreviews');
        const primaryField = document.getElementById('primaryIndex');
        if (!input || !previews) return;

        let items = [];      // [{ file, before }]
        let busy = 0;
        // Editing a product that already has photos: keep its main photo unless a new one is chosen.
        const keep = !!(primaryField && primaryField.dataset.keep);
        let primary = keep ? -1 : 0;
        const status = document.createElement('div');
        status.className = 'up-status'; status.hidden = true; status.setAttribute('aria-live', 'polite');
        previews.insertAdjacentElement('afterend', status);

        function sync() {
            const d = new DataTransfer();
            items.forEach(it => d.items.add(it.file));
            input.files = d.files;
            if (primaryField) primaryField.value = primary;
        }
        function render() {
            previews.querySelectorAll('img[data-blob]').forEach(im => URL.revokeObjectURL(im.src));
            previews.innerHTML = '';
            items.forEach((it, i) => {
                const div = document.createElement('div');
                div.className = 'img-prev' + (i === primary ? ' is-primary' : '');
                div.innerHTML =
                    '<img data-blob src="' + URL.createObjectURL(it.file) + '" alt="">' +
                    '<button type="button" class="rm" data-rm="' + i + '" title="Remove">×</button>' +
                    '<span class="pri" data-pri="' + i + '">' + (i === primary ? '★ Main photo' : 'Make main') + '</span>' +
                    '<span class="sz">' + fmtSize(it.file.size) + '</span>';
                previews.appendChild(div);
            });
            sync();
            if (busy) return;
            if (!items.length) { status.hidden = true; return; }
            const before = items.reduce((s, it) => s + it.before, 0), after = items.reduce((s, it) => s + it.file.size, 0);
            status.hidden = false; status.className = 'up-status ok';
            status.textContent = items.length + ' photo' + (items.length === 1 ? '' : 's') + ' ready · ' + savingText(before, after);
        }
        async function addFiles(files) {
            const list = Array.from(files).filter(f => f.type.startsWith('image/'));
            if (!list.length) return;
            busy++; lockSubmit(input.form, true); if (drop) drop.classList.add('is-busy');
            status.hidden = false; status.className = 'up-status busy';
            for (let k = 0; k < list.length; k++) {
                const f = list[k];
                status.textContent = 'Compressing photo ' + (k + 1) + ' of ' + list.length + ' (' + fmtSize(f.size) + ')…';
                let out = f;
                try { out = await compressImage(f); } catch (e) { out = f; }
                items.push({ file: out, before: f.size });
                render();
            }
            busy--; if (!busy) { lockSubmit(input.form, false); if (drop) drop.classList.remove('is-busy'); }
            render();
        }

        if (input.form) input.form.addEventListener('submit', e => { if (busy) { e.preventDefault(); toast('Wait a moment — photos are still being compressed.', 'bad'); } });
        // The picker replaces input.files with just the new picks — add them to what's already chosen.
        input.addEventListener('change', () => { const picked = Array.from(input.files); sync(); addFiles(picked); });
        if (drop) {
            drop.addEventListener('click', () => input.click());
            drop.addEventListener('keydown', e => { if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); input.click(); } });
            drop.addEventListener('dragover', e => { e.preventDefault(); drop.classList.add('is-over'); });
            drop.addEventListener('dragleave', () => drop.classList.remove('is-over'));
            drop.addEventListener('drop', e => { e.preventDefault(); drop.classList.remove('is-over'); addFiles(e.dataTransfer.files); });
        }
        previews.addEventListener('click', e => {
            const rm = e.target.closest('[data-rm]');
            const pr = e.target.closest('[data-pri]');
            if (rm) {
                const i = +rm.getAttribute('data-rm');
                items.splice(i, 1);
                if (primary === i) primary = keep ? -1 : 0;
                else if (primary > i) primary--;
                if (primary >= items.length) primary = keep ? -1 : 0;
                render();
            } else if (pr) {
                primary = +pr.getAttribute('data-pri');
                render();
            }
        });
    }

    /* ---------- Phones: tables become cards ----------
     * Each cell gets its column name as a label (shown by admin.css under 640px), the first
     * cell becomes the card title and the actions / next-step cell a footer row. Nothing
     * changes on wider screens. Add class "no-cards" to a table to keep it as a table. */
    function initTableCards() {
        document.querySelectorAll('table.data:not(.no-cards)').forEach(t => {
            const heads = Array.from(t.querySelectorAll('thead th')).map(th => th.classList.contains('sel') ? '' : th.textContent.trim());
            if (!heads.length) return;
            t.querySelectorAll('tbody tr').forEach(tr => {
                let col = 0, titled = false;
                tr.addEventListener('cards-done', () => {
                    // odd number of fields → the actions share the last row instead of adding one
                    const n = tr.querySelectorAll(':scope > td[data-label]').length, act = tr.querySelector(':scope > td.card-actions');
                    if (act && n % 2 === 1) act.classList.add('card-actions-half');
                }, { once: true });
                Array.from(tr.children).forEach(td => {
                    const span = +td.getAttribute('colspan') || 1;
                    if (span === 1 && !td.classList.contains('sel')) {
                        const label = heads[col] || '';
                        if (!titled) { td.classList.add('card-title'); titled = true; }
                        else if (!label || /^(actions?|next step|manage)$/i.test(label)) td.classList.add('card-actions');
                        else {
                            if (!td.hasAttribute('data-label')) td.setAttribute('data-label', label);
                            if (!td.querySelector(':scope > .cv')) {
                                const v = document.createElement('div'); v.className = 'cv';
                                while (td.firstChild) v.appendChild(td.firstChild);
                                td.appendChild(v);
                            }
                        }
                    } else if (span > 1) td.classList.add('card-full');
                    col += span;
                });
                tr.dispatchEvent(new Event('cards-done'));
            });
            t.classList.add('has-cards');
        });
    }

    document.addEventListener('DOMContentLoaded', () => { initImageUploader(); initSingleCompress(); initTableCards(); });

    window.AGAdmin = { toast, post, openModal, closeModal, confirm: askConfirm, openSearch: openPal };
})();
