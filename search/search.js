/* =====================================================
   AngResham — Search interactions
   Live (debounced) search + recent searches in localStorage.
   ===================================================== */
(function () {
    'use strict';
    const BASE = (window.AG_BASE || '').replace(/\/$/, '');

    const form    = document.getElementById('searchForm');
    const input   = document.getElementById('searchInput');
    const goBtn   = document.getElementById('searchGo');
    const clearBtn = document.getElementById('clearSearch');
    const suggest = document.getElementById('suggestions');
    const stateEl = document.getElementById('searchState');
    const results = document.getElementById('searchResults');
    const recentBlock = document.getElementById('recentBlock');
    const recentChips = document.getElementById('recentChips');
    const clearRecent = document.getElementById('clearRecent');

    function renderRecent() {
        if (!window.AG) return;
        const list = window.AG.recentSearches();
        if (!list.length) { recentBlock.style.display = 'none'; return; }
        recentBlock.style.display = '';
        recentChips.innerHTML = '';
        list.forEach(term => {
            const chip = document.createElement('span');
            chip.className = 'chip removable recent';
            chip.setAttribute('data-term', term);

            const label = document.createElement('span');
            label.className = 'chip-label';
            label.textContent = term;
            chip.appendChild(label);

            const x = document.createElement('button');
            x.type = 'button';
            x.className = 'chip-x';
            x.setAttribute('aria-label', 'Remove ' + term);
            x.setAttribute('data-remove-recent', term);
            x.innerHTML = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M6 6l12 12M18 6 6 18"/></svg>';
            chip.appendChild(x);

            recentChips.appendChild(chip);
        });
    }

    function removeRecent(term) {
        if (!window.AG) return;
        const list = window.AG.recentSearches().filter(x => x.toLowerCase() !== String(term).toLowerCase());
        localStorage.setItem(window.AG.RECENT_KEY, JSON.stringify(list));
        renderRecent();
    }

    function resultsHead(count, query) {
        return '<div class="results-head">'
            + '<div class="results-meta">'
            + '<p class="results-for">Showing results for “<span>' + escapeHtml(query) + '</span>”</p>'
            + '<p class="results-count"><span id="resultCount">' + count + '</span> Products Found</p>'
            + '</div>'
            + '<a class="btn btn-ghost btn-sm filter-btn" href="' + BASE + '/products/">'
            + '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="M3 5h18l-7 8v5l-4 2v-7L3 5Z"/></svg>'
            + 'Filter</a>'
            + '</div>';
    }

    function markWishlisted() {
        const ids = (window.AG && window.AG.Wish.all()) || [];
        results.querySelectorAll('.wish-btn[data-id]').forEach(b => {
            if (ids.includes(b.getAttribute('data-id'))) b.classList.add('active');
        });
    }

    let timer;
    function doSearch(q, save) {
        q = (q || '').trim();
        clearBtn.classList.toggle('hide', q === '');
        if (q === '') {
            suggest.classList.remove('hide');
            stateEl.innerHTML = '';
            results.innerHTML = '';
            renderRecent();
            return;
        }
        suggest.classList.add('hide');
        if (save && window.AG) window.AG.pushRecentSearch(q);
        results.classList.add('loading');

        fetch(BASE + '/search/search-products.php?q=' + encodeURIComponent(q), {
            headers: { 'X-Requested-With': 'XMLHttpRequest' }
        })
        .then(r => r.json())
        .then(res => {
            stateEl.innerHTML = res.count > 0 ? resultsHead(res.count, res.query) : '';
            results.innerHTML = res.html;
            results.classList.remove('loading');
            if (window.AG) window.AG.refreshBadges();
            markWishlisted();
            if (window.AG && window.AG.markCarted) window.AG.markCarted(results);
            if (history.replaceState) history.replaceState(null, '', BASE + '/search/?q=' + encodeURIComponent(q));
        })
        .catch(() => { results.classList.remove('loading'); });
    }

    function escapeHtml(s) { const d = document.createElement('div'); d.textContent = s; return d.innerHTML; }

    if (input) {
        input.addEventListener('input', function () {
            clearTimeout(timer);
            const q = input.value;
            timer = setTimeout(() => doSearch(q, false), 320);
        });
    }
    if (form) form.addEventListener('submit', function (e) { e.preventDefault(); doSearch(input.value, true); input.blur(); });
    if (goBtn) goBtn.addEventListener('click', function () { doSearch(input.value, true); input.blur(); });
    if (clearBtn) clearBtn.addEventListener('click', function () { input.value = ''; input.focus(); doSearch('', false); });
    if (clearRecent) clearRecent.addEventListener('click', function () { localStorage.removeItem(window.AG.RECENT_KEY); renderRecent(); });

    // delegated clicks: remove-recent (×), try-again focus, and chip search
    document.addEventListener('click', function (e) {
        const rm = e.target.closest('[data-remove-recent]');
        if (rm) {
            e.stopPropagation();
            removeRecent(rm.getAttribute('data-remove-recent'));
            return;
        }
        if (e.target.closest('[data-search-focus]')) {
            if (input) { input.value = ''; input.focus(); doSearch('', false); }
            return;
        }
        const chip = e.target.closest('.chip[data-term]');
        if (!chip) return;
        input.value = chip.getAttribute('data-term');
        doSearch(input.value, true);
    });

    // initial
    renderRecent();
    // if page loaded with a server-rendered query, record it as recent
    if (input && input.value.trim() !== '' && window.AG) window.AG.pushRecentSearch(input.value.trim());
})();
