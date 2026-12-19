'use strict';

const companyStockReport = document.querySelector('[data-stock-live-url]');

if (companyStockReport) {
    const status = companyStockReport.querySelector('[data-stock-status]');
    const printButton = companyStockReport.querySelector('[data-stock-print]');
    const selectors = ['[data-stock-time]', '[data-stock-totals]', '[data-stock-companies]', '[data-stock-products]']
        .filter(selector => companyStockReport.querySelector(selector));
    let pending = null;
    let accessLost = false;

    function showStatus(message) {
        status.hidden = message === '';
        status.textContent = message;
    }

    async function loadSnapshot() {
        const controller = new AbortController();
        const timeout = window.setTimeout(() => controller.abort(), 8000);
        try {
            const response = await fetch(companyStockReport.dataset.stockLiveUrl, {
                cache: 'no-store',
                signal: controller.signal,
            });
            if (response.status === 401 || response.status === 403) {
                accessLost = true;
                showStatus('Stock updates stopped. Sign in again or check your access.');
                return false;
            }
            if (!response.ok) throw new Error('Stock report unavailable');

            const snapshot = new DOMParser().parseFromString(await response.text(), 'text/html');
            const updates = selectors.map(selector => [companyStockReport.querySelector(selector), snapshot.querySelector(selector)]);
            if (updates.some(([current, next]) => !current || !next)) throw new Error('Invalid stock report');

            for (const [current, next] of updates) {
                if (current instanceof HTMLTimeElement) current.dateTime = next.dateTime;
                if (current.innerHTML === next.innerHTML) continue;
                const activeLink = document.activeElement;
                const focusedHref = current.contains(activeLink) && activeLink.getAttribute('href');
                current.replaceChildren(...next.childNodes);
                if (focusedHref) {
                    const matchingLink = Array.from(current.querySelectorAll('a')).find(link => link.getAttribute('href') === focusedHref);
                    (matchingLink || current.closest('[tabindex]'))?.focus({ preventScroll: true });
                }
            }
            showStatus('');
            return true;
        } catch {
            showStatus('Could not refresh stock. Showing the last successful report.');
            return false;
        } finally {
            window.clearTimeout(timeout);
        }
    }

    function refreshStock() {
        if (accessLost) return Promise.resolve(false);
        pending ??= loadSnapshot().finally(() => { pending = null; });
        return pending;
    }

    window.setInterval(() => {
        if (!document.hidden) refreshStock();
    }, 10000);
    document.addEventListener('visibilitychange', () => {
        if (!document.hidden) refreshStock();
    });
    printButton.addEventListener('click', async () => {
        printButton.disabled = true;
        try {
            if (await refreshStock()) window.print();
        } finally {
            printButton.disabled = false;
        }
    });
}
