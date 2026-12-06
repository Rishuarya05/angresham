/* =====================================================
   AngResham admin — Homepage sections (admin/homepage/index.php)
   Automatic / "Choose myself" switch, and the picker: search to add,
   move up / down, remove. The order of the list is the order on the homepage.
   ===================================================== */
(function () {
    'use strict';
    const read = id => { try { return JSON.parse(document.getElementById(id).textContent) || []; } catch (e) { return []; } };
    const sources = { products: read('pickProducts'), categories: read('pickCategories') };
    const esc = s => String(s == null ? '' : s).replace(/[&<>"]/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]));
    const svg = d => '<svg viewBox="0 0 24 24" width="15" height="15" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="' + d + '"/></svg>';

    // Automatic ↔ Choose myself
    document.querySelectorAll('.hs-panel').forEach(panel => {
        const auto = panel.querySelector('.hs-auto'), manual = panel.querySelector('.hs-manual');
        const sync = () => {
            const m = panel.querySelector('input[name="mode"]:checked');
            const on = !!m && m.value === 'manual';
            if (auto) auto.hidden = on;
            if (manual) manual.hidden = !on;
        };
        panel.querySelectorAll('input[name="mode"]').forEach(r => r.addEventListener('change', sync));
        sync();
    });

    // Art of the Loom form: the search word only matters when the card opens a search
    document.querySelectorAll('select[data-opens]').forEach(sel => {
        const field = sel.form && sel.form.querySelector('[data-word-field]');
        if (!field) return;
        const sync = () => { field.hidden = sel.value !== 'search'; };
        sel.addEventListener('change', sync);
        sync();
    });

    // Pickers
    document.querySelectorAll('[data-pick]').forEach(box => {
        const items = sources[box.dataset.pick] || [];
        const byId = new Map(items.map(it => [it.id, it]));
        const max = +box.dataset.max || 8;
        const list = box.querySelector('.pick-list'), empty = box.querySelector('.pick-empty');
        const q = box.querySelector('.pick-q'), res = box.querySelector('.pick-results'), count = box.querySelector('.pick-count');
        const placeholder = q.placeholder;
        let chosen = [];
        try { chosen = JSON.parse(box.dataset.selected || '[]').map(Number).filter(id => byId.has(id)); } catch (e) { chosen = []; }

        const info = it => '<span class="pick-txt"><b>' + esc(it.name) + '</b><small>' + esc(it.sub) + '</small>' + (it.note ? '<em>' + esc(it.note) + '</em>' : '') + '</span>';
        function row(it, i) {
            return '<li class="pick-row" data-id="' + it.id + '">' +
                '<span class="pick-n">' + (i + 1) + '</span>' +
                '<img src="' + esc(it.img) + '" alt="" loading="lazy">' + info(it) +
                (i === 0 && box.dataset.first ? '<span class="pick-badge">' + esc(box.dataset.first) + '</span>' : '') +
                '<span class="pick-acts">' +
                    '<button type="button" class="icon-action" data-act="up" title="Move up" aria-label="Move up"' + (i === 0 ? ' disabled' : '') + '>' + svg('m6 15 6-6 6 6') + '</button>' +
                    '<button type="button" class="icon-action" data-act="down" title="Move down" aria-label="Move down"' + (i === chosen.length - 1 ? ' disabled' : '') + '>' + svg('m6 9 6 6 6-6') + '</button>' +
                    '<button type="button" class="icon-action danger" data-act="remove" title="Remove" aria-label="Remove">' + svg('M18 6 6 18M6 6l12 12') + '</button>' +
                '</span>' +
                '<input type="hidden" name="ids[]" value="' + it.id + '">' +
            '</li>';
        }
        function draw() {
            list.innerHTML = chosen.map((id, i) => row(byId.get(id), i)).join('');
            empty.hidden = chosen.length > 0;
            const full = chosen.length >= max;
            count.textContent = chosen.length + ' of ' + max + ' chosen' + (full ? '. Remove one to add another.' : '');
            q.disabled = full;
            q.placeholder = full ? 'All ' + max + ' places are filled' : placeholder;
            if (full) res.hidden = true; else if (!res.hidden) search();
        }
        function search() {
            const t = q.value.trim().toLowerCase();
            const hits = items.filter(it => chosen.indexOf(it.id) === -1 && (!t || (it.name + ' ' + it.sub).toLowerCase().indexOf(t) !== -1)).slice(0, 40);
            res.innerHTML = hits.length
                ? hits.map(it => '<button type="button" class="pick-hit" data-id="' + it.id + '"><img src="' + esc(it.img) + '" alt="" loading="lazy">' + info(it) + '<span class="pick-plus">+ Add</span></button>').join('')
                : '<p class="pick-none">' + (t ? 'Nothing matches “' + esc(q.value.trim()) + '”.' : 'Everything is already chosen.') + '</p>';
            res.hidden = false;
        }
        q.addEventListener('input', search);
        q.addEventListener('focus', search);
        q.addEventListener('keydown', e => {
            if (e.key === 'Enter') {                       // never submit the form from the search box
                e.preventDefault();
                const first = res.querySelector('.pick-hit');
                if (first) first.click();
            } else if (e.key === 'Escape' && !res.hidden) {
                e.stopPropagation();
                res.hidden = true;
            }
        });
        q.addEventListener('blur', () => setTimeout(() => { res.hidden = true; }, 120));
        res.addEventListener('mousedown', e => e.preventDefault());   // keep the search focused while clicking a result
        res.addEventListener('click', e => {
            const b = e.target.closest('.pick-hit');
            if (!b || chosen.length >= max) return;
            chosen.push(+b.dataset.id);
            q.value = '';
            draw();
            if (!q.disabled) q.focus();
        });
        list.addEventListener('click', e => {
            const b = e.target.closest('[data-act]');
            if (!b) return;
            const id = +b.closest('.pick-row').dataset.id, i = chosen.indexOf(id);
            if (i === -1) return;
            if (b.dataset.act === 'remove') {
                chosen.splice(i, 1);
            } else {
                const j = b.dataset.act === 'up' ? i - 1 : i + 1;
                if (j < 0 || j >= chosen.length) return;
                chosen[i] = chosen[j]; chosen[j] = id;
            }
            draw();
        });
        draw();
    });
})();
