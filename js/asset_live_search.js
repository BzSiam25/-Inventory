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
    input.required = false;
    input.autocomplete = 'off';

    let timer;
    let pending;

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

    async function search() {
        const query = input.value.trim();
        const url = new URL(form.getAttribute('action') || location.href, location.href);
        if (url.origin !== location.origin) return;
        url.search = '';
        for (const key of ['action', 'company', 'category', 'selected_cat']) {
            const value = form.elements.namedItem(key)?.value;
            if (value) url.searchParams.set(key, value);
        }
        if (query) url.searchParams.set('search', query);

        pending?.abort();
        const request = new AbortController();
        pending = request;
        table.setAttribute('aria-busy', 'true');
        try {
            const response = await fetch(url, { signal: request.signal, cache: 'no-store' });
            if (!response.ok) throw new Error('Search request failed');
            const result = new DOMParser().parseFromString(await response.text(), 'text/html');
            if (request.signal.aborted || input.value.trim() !== query) return;
            const nextTable = result.querySelector(tableSelector);
            const nextCount = result.getElementById(count.id);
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
        clearTimeout(timer);
        timer = setTimeout(search, 250);
    }

    input.addEventListener('input', event => {
        if (!event.isComposing) schedule();
    });
    input.addEventListener('compositionend', schedule);
    form.addEventListener('submit', event => {
        event.preventDefault();
        clearTimeout(timer);
        search();
    });
    clear.addEventListener('click', () => {
        input.value = '';
        input.focus();
        schedule();
    });
})();
