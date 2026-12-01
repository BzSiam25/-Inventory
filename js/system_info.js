(() => {
    const form = document.getElementById('directory-filters');
    const notice = document.getElementById('directory-update-status');
    const exports = [document.getElementById('directory-pdf'), document.getElementById('directory-excel')];
    let results = document.getElementById('directory-results');
    let request = null;
    let searchTimer = null;
    let locked = false;

    function showStatus(message) {
        notice.textContent = message;
        notice.hidden = message === '';
    }

    async function updateResults(url) {
        clearTimeout(searchTimer);
        if (locked) return;

        request?.abort();
        const controller = new AbortController();
        request = controller;
        results.setAttribute('aria-busy', 'true');
        showStatus('Updating results…');
        try {
            const response = await fetch(url, {
                credentials: 'same-origin',
                cache: 'no-store',
                headers: {'X-Inventory-Fragment': 'system-info-table'},
                signal: controller.signal
            });
            if (request !== controller) return;
            if (response.status === 401 || response.status === 403 || response.redirected) {
                locked = true;
                results.replaceChildren();
                form.querySelectorAll('select, input, button').forEach(control => { control.disabled = true; });
                exports.forEach(link => { link.hidden = true; });
                showStatus('System Info is locked. ');
                const unlock = document.createElement('a');
                unlock.href = url.href;
                unlock.textContent = 'Unlock System Info';
                notice.appendChild(unlock);
                return;
            }
            if (!response.ok) throw new Error('Request failed');

            const template = document.createElement('template');
            template.innerHTML = await response.text();
            if (request !== controller) return;
            const next = template.content.querySelector('#directory-results');
            if (!next) throw new Error('Unexpected response');

            results.replaceWith(next);
            results = next;
            exports[0].href = next.dataset.pdfUrl;
            exports[1].href = next.dataset.excelUrl;
            history.replaceState(history.state, '', url.href);
            showStatus('');
        } catch (error) {
            if (request === controller && error.name !== 'AbortError') {
                showStatus('Could not update results. Try again.');
            }
        } finally {
            if (request === controller) {
                request = null;
                results.removeAttribute('aria-busy');
            }
        }
    }

    form.addEventListener('submit', event => {
        event.preventDefault();
        const url = new URL(window.location.href);
        url.search = new URLSearchParams(new FormData(form));
        updateResults(url);
    });

    form.querySelectorAll('[data-auto-filter]').forEach(filter => {
        filter.addEventListener('change', () => form.requestSubmit());
    });

    form.elements.q.addEventListener('input', () => {
        clearTimeout(searchTimer);
        searchTimer = setTimeout(() => form.requestSubmit(), 350);
    });

    document.addEventListener('click', event => {
        const link = event.target.closest('#directory-results [data-directory-page]');
        if (!link || event.button !== 0 || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
        event.preventDefault();
        updateResults(new URL(link.href));
    });

    window.addEventListener('pageshow', event => {
        if (event.persisted) location.reload();
    });
})();
