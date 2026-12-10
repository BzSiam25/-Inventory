(() => {
    const report = document.getElementById('deviceReport');
    if (!report) return;

    const status = document.getElementById('deviceRefreshStatus');
    const print = document.getElementById('devicePrint');
    const url = new URL('employee_devices.php', location.href);
    url.searchParams.set('employee_id', report.dataset.employeeId);
    url.searchParams.set('live', '1');
    let pending;
    let printing = false;

    async function refresh() {
        if (pending) return pending;
        pending = (async () => {
            try {
                const response = await fetch(url, { cache: 'no-store', signal: AbortSignal.timeout(8000) });
                if (!response.ok || response.headers.get('X-Inventory-Report') !== 'employee-devices') {
                    throw new Error('Report unavailable');
                }
                const markup = await response.text();
                const previousTable = report.querySelector('.device-table-scroll');
                const scrollLeft = previousTable?.scrollLeft ?? 0;
                const restoreFocus = previousTable === document.activeElement;
                report.innerHTML = markup;
                const nextTable = report.querySelector('.device-table-scroll');
                if (nextTable) {
                    nextTable.scrollLeft = scrollLeft;
                    if (restoreFocus) nextTable.focus({ preventScroll: true });
                }
                status.classList.remove('device-refresh-error');
                status.textContent = 'Refreshes every 10 seconds';
                return true;
            } catch {
                status.classList.add('device-refresh-error');
                status.textContent = 'Refresh unavailable. Search again to retry.';
                return false;
            } finally {
                pending = null;
                print.disabled = printing || !report.querySelector('[data-printable-report]');
            }
        })();
        return pending;
    }

    print.disabled = !report.querySelector('[data-printable-report]');
    status.textContent = 'Refreshes every 10 seconds';
    print.addEventListener('click', async () => {
        printing = true;
        print.disabled = true;
        try {
            if (await refresh() && report.querySelector('[data-printable-report]')) window.print();
        } finally {
            printing = false;
            print.disabled = !report.querySelector('[data-printable-report]');
        }
    });
    setInterval(() => { if (!document.hidden && !printing) refresh(); }, 10000);
    document.addEventListener('visibilitychange', () => {
        if (!document.hidden && !printing) refresh();
    });
})();
