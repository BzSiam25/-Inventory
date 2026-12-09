(() => {
    const form = document.querySelector('.search-form:has([name="search"])');
    const tableSelector = '#data-table, #categoryEditTable, #serverEditTable';
    let table = document.querySelector(tableSelector);
    const toolbar = form?.closest('.search-container');
    const input = form?.elements.namedItem('search');
    const count = document.getElementById('assetSearchResultCount');
    if (!toolbar || !input || !count || !table) return;

    const clear = document.createElement('button');
    clear.type = 'button';
    clear.className = 'btn btn-sm btn-outline-secondary';
    clear.textContent = 'Clear';
    clear.hidden = input.value.trim() === '';
    toolbar.querySelector('.clear-search')?.remove();
    form.append(clear);
    const status = document.createElement('span');
    status.setAttribute('role', 'status');
    status.className = 'small text-muted';
    toolbar.after(status);
    const list = document.createElement('ul');
    list.id = 'assetSearchOptions';
    list.className = 'asset-search-suggestions';
    list.setAttribute('role', 'listbox');
    list.setAttribute('aria-label', 'Matching assets');
    list.hidden = true;
    form.append(list);
    toolbar.classList.add('asset-search-toolbar');
    input.required = false;
    input.autocomplete = 'off';
    input.placeholder = 'Asset tag, product serial, employee name or ID';
    input.setAttribute('aria-label', input.placeholder);
    input.setAttribute('role', 'combobox');
    input.setAttribute('aria-autocomplete', 'list');
    input.setAttribute('aria-controls', list.id);
    input.setAttribute('aria-expanded', 'false');

    let timer;
    let pending;
    let suggesting = false;
    let active = -1;

    function closeSuggestions() {
        list.hidden = true;
        list.replaceChildren();
        active = -1;
        input.setAttribute('aria-expanded', 'false');
        input.removeAttribute('aria-activedescendant');
    }

    function showSuggestions(matches, total) {
        closeSuggestions();
        if (document.activeElement !== input) return;
        matches.forEach(({ id, tag, serial, model, user }, index) => {
            const option = document.createElement('li');
            option.id = `${list.id}-${index}`;
            option.dataset.assetId = id;
            option.dataset.label = tag || serial || model || id;
            option.setAttribute('role', 'option');
            option.setAttribute('aria-selected', 'false');
            const title = document.createElement('strong');
            title.textContent = option.dataset.label;
            const detail = document.createElement('span');
            detail.textContent = [serial, model].filter(value => value && value !== title.textContent).join(' · ');
            option.append(title);
            if (user) {
                const owner = document.createElement('span');
                owner.className = 'asset-search-user';
                owner.textContent = user;
                option.append(owner);
            }
            option.append(detail);
            list.append(option);
        });
        list.hidden = matches.length === 0;
        input.setAttribute('aria-expanded', String(!list.hidden));
        status.textContent = matches.length === 0 ? 'No matching assets.' : total > matches.length
            ? `Showing ${matches.length} of ${total} matches. Type more to narrow results.`
            : `${matches.length} matching ${matches.length === 1 ? 'asset' : 'assets'}.`;
    }

    function choose(option) {
        input.value = option.dataset.label;
        input.focus();
        closeSuggestions();
        clearTimeout(timer);
        search({ assetId: option.dataset.assetId });
    }

    function syncToolbar(source) {
        const nextForm = source.querySelector('.search-form');
        if (!nextForm || nextForm.parentElement !== source || form.parentElement !== toolbar) return;
        for (const element of [...toolbar.children]) {
            if (element !== form) element.remove();
        }
        for (const element of [...source.children]) {
            if (element === nextForm || element.matches('.clear-search')) continue;
            if (element.compareDocumentPosition(nextForm) & Node.DOCUMENT_POSITION_FOLLOWING) {
                form.before(element);
            } else {
                toolbar.append(element);
            }
        }
    }

    async function search({ suggest = false, assetId = '' } = {}) {
        const query = input.value.trim();
        const url = new URL(form.getAttribute('action') || location.href, location.href);
        if (url.origin !== location.origin) return;
        url.search = '';
        for (const key of ['action', 'company', 'category', 'selected_cat']) {
            const value = form.elements.namedItem(key)?.value;
            if (value) url.searchParams.set(key, value);
        }
        if (query) url.searchParams.set('search', query);
        if (suggest) url.searchParams.set('asset_suggest', '1');
        if (assetId) url.searchParams.set('search_asset', assetId);

        pending?.abort();
        const request = new AbortController();
        pending = request;
        suggesting = suggest;
        if (!suggest) table.setAttribute('aria-busy', 'true');
        try {
            const response = await fetch(url, { signal: request.signal, cache: 'no-store' });
            if (!response.ok) throw new Error('Search request failed');
            const result = new DOMParser().parseFromString(await response.text(), 'text/html');
            if (request.signal.aborted || input.value.trim() !== query) return;
            const nextCount = result.getElementById(count.id);
            if (suggest) {
                const data = result.getElementById('assetSearchSuggestions');
                if (!data || !nextCount) throw new Error('Suggestions are unavailable');
                showSuggestions(JSON.parse(data.textContent), Number(nextCount.dataset.total));
                return;
            }
            const nextTable = result.querySelector(tableSelector);
            const nextToolbar = result.querySelector('.search-form')?.closest('.search-container');
            if (!nextTable || !nextCount || !nextToolbar) throw new Error('Search response is incomplete');

            table.replaceWith(nextTable);
            table = nextTable;
            syncToolbar(nextToolbar);
            const pagination = document.querySelector('.pagination');
            const nextPagination = result.querySelector('.pagination');
            if (pagination && nextPagination) pagination.replaceWith(nextPagination);
            for (const id of ['assetViewSavedFields', 'assetLedgerFields', 'assetViewOldStockSources']) {
                const current = document.getElementById(id);
                const next = result.getElementById(id);
                if (current && next) current.textContent = next.textContent;
            }
            document.querySelector('dialog.asset-stock-history')?.remove();
            window.applyAssetViewFields?.();
            window.applyCustomColumnPositions?.(table.parentElement);
            window.applyAssetOldStockHistory?.();
            count.dataset.total = nextCount.dataset.total;
            const total = Number(count.dataset.total);
            status.textContent = total ? `${total.toLocaleString()} records` : 'No matching records.';
            history.replaceState(history.state, '', url);
        } catch (error) {
            if (error.name !== 'AbortError') status.textContent = 'Could not search. Press Search to try again.';
        } finally {
            if (pending === request) table.removeAttribute('aria-busy');
        }
    }

    function schedule() {
        clear.hidden = input.value.trim() === '';
        pending?.abort();
        closeSuggestions();
        status.textContent = '';
        clearTimeout(timer);
        if (!input.value.trim()) {
            search();
        } else {
            timer = setTimeout(() => search({ suggest: true }), 250);
        }
    }

    input.addEventListener('input', event => {
        if (!event.isComposing) schedule();
    });
    input.addEventListener('compositionend', schedule);
    input.addEventListener('blur', closeSuggestions);
    input.addEventListener('keydown', event => {
        if (event.isComposing) return;
        if (event.key === 'Escape') {
            clearTimeout(timer);
            if (suggesting) pending?.abort();
            closeSuggestions();
        } else if (!list.hidden && ['ArrowDown', 'ArrowUp'].includes(event.key)) {
            event.preventDefault();
            list.children[active]?.setAttribute('aria-selected', 'false');
            const step = event.key === 'ArrowDown' ? 1 : -1;
            active = Math.min(list.children.length - 1, Math.max(0, active + step));
            const option = list.children[active];
            option.setAttribute('aria-selected', 'true');
            input.setAttribute('aria-activedescendant', option.id);
            option.scrollIntoView({ block: 'nearest' });
        }
    });
    list.addEventListener('pointerdown', event => {
        if (event.target.closest('[role="option"]')) event.preventDefault();
    });
    list.addEventListener('click', event => {
        const option = event.target.closest('[role="option"]');
        if (option) choose(option);
    });
    form.addEventListener('submit', event => {
        event.preventDefault();
        if (list.children[active]) {
            choose(list.children[active]);
            return;
        }
        closeSuggestions();
        clearTimeout(timer);
        search();
    });
    clear.addEventListener('click', () => {
        input.value = '';
        input.focus();
        schedule();
    });
})();
