(() => {
    // 1. Live Search Module (matching the View section search combobox UX)
    const form = document.getElementById('deviceSearchForm');
    const input = document.getElementById('deviceSearchInput');
    const list = document.getElementById('deviceSearchSuggestions');
    const clearBtn = document.getElementById('deviceSearchClear');
    const searchStatus = document.getElementById('deviceSearchStatus');

    if (form && input && list) {
        let timer;
        let suggestAbort;
        let active = -1;

        function closeSuggestions() {
            list.hidden = true;
            list.replaceChildren();
            active = -1;
            input.setAttribute('aria-expanded', 'false');
            input.removeAttribute('aria-activedescendant');
        }

        function setActive(index) {
            const options = [...list.children];
            if (!options.length) return;
            active = (index + options.length) % options.length;
            options.forEach((opt, i) => {
                const selected = i === active;
                opt.setAttribute('aria-selected', String(selected));
                if (selected) {
                    input.setAttribute('aria-activedescendant', opt.id);
                    opt.scrollIntoView({ block: 'nearest' });
                }
            });
        }

        function navigateToMatch(option) {
            const kind = option.dataset.kind;
            const empId = option.dataset.employeeId || '';
            const assetId = option.dataset.assetId || '';
            const target = new URL('employee_devices.php', location.href);
            if (kind === 'employee' && empId) {
                target.searchParams.set('employee_id', empId);
            } else if (empId && assetId) {
                target.searchParams.set('employee_id', empId);
                target.searchParams.set('highlight_asset', assetId);
            } else if (assetId) {
                target.searchParams.set('asset_id', assetId);
            } else {
                target.searchParams.set('search', option.dataset.label || input.value.trim());
            }
            location.href = target.toString();
        }

        function renderSuggestions(matches, total) {
            closeSuggestions();
            if (document.activeElement !== input) return;
            matches.forEach((item, index) => {
                const option = document.createElement('li');
                option.id = `${list.id}-${index}`;
                option.dataset.kind = item.kind || '';
                option.dataset.employeeId = item.employee_id || '';
                option.dataset.assetId = item.asset_id || '';
                option.dataset.label = item.label || '';
                option.setAttribute('role', 'option');
                option.setAttribute('aria-selected', 'false');

                const title = document.createElement('strong');
                title.textContent = item.label || '';
                option.append(title);

                if (item.user) {
                    const badge = document.createElement('span');
                    badge.className = 'device-search-user';
                    badge.textContent = item.user;
                    option.append(badge);
                }

                if (item.detail) {
                    const detail = document.createElement('span');
                    detail.className = 'device-search-detail';
                    detail.textContent = item.detail;
                    option.append(detail);
                }

                list.append(option);
            });

            list.hidden = matches.length === 0;
            input.setAttribute('aria-expanded', String(!list.hidden));
            if (searchStatus) {
                searchStatus.textContent = matches.length === 0
                    ? 'No matching employees or devices.'
                    : total > matches.length
                        ? `Showing ${matches.length} of ${total} matches. Type more to narrow results.`
                        : `${matches.length} matching ${matches.length === 1 ? 'result' : 'results'}.`;
            }
        }

        async function fetchSuggestions() {
            const query = input.value.trim();
            if (clearBtn) clearBtn.hidden = query === '';
            if (!query) {
                suggestAbort?.abort();
                closeSuggestions();
                if (searchStatus) searchStatus.textContent = '';
                return;
            }

            suggestAbort?.abort();
            const controller = new AbortController();
            suggestAbort = controller;
            const url = new URL('employee_devices.php', location.href);
            url.searchParams.set('suggest', '1');
            url.searchParams.set('q', query);

            try {
                const response = await fetch(url, { signal: controller.signal, cache: 'no-store' });
                if (!response.ok) throw new Error('Suggest failed');
                const data = await response.json();
                if (controller.signal.aborted || input.value.trim() !== query) return;
                renderSuggestions(Array.isArray(data.matches) ? data.matches : [], Number(data.total || 0));
            } catch (err) {
                if (err.name !== 'AbortError' && searchStatus) {
                    searchStatus.textContent = 'Live suggestions unavailable. Press Search to continue.';
                }
            }
        }

        input.addEventListener('input', () => {
            clearTimeout(timer);
            const q = input.value.trim();
            if (clearBtn) clearBtn.hidden = q === '';
            if (!q) {
                closeSuggestions();
                if (searchStatus) searchStatus.textContent = '';
                return;
            }
            timer = setTimeout(fetchSuggestions, 180);
        });

        input.addEventListener('focus', () => {
            if (input.value.trim() !== '' && list.children.length === 0) {
                clearTimeout(timer);
                timer = setTimeout(fetchSuggestions, 80);
            }
        });

        input.addEventListener('keydown', (event) => {
            if (list.hidden) return;
            if (event.key === 'ArrowDown') {
                event.preventDefault();
                setActive(active + 1);
            } else if (event.key === 'ArrowUp') {
                event.preventDefault();
                setActive(active <= 0 ? list.children.length - 1 : active - 1);
            } else if (event.key === 'Enter' && active >= 0 && list.children[active]) {
                event.preventDefault();
                navigateToMatch(list.children[active]);
            } else if (event.key === 'Escape') {
                event.preventDefault();
                closeSuggestions();
            }
        });

        list.addEventListener('mousedown', (event) => {
            const option = event.target.closest('li[role="option"]');
            if (!option) return;
            event.preventDefault();
            navigateToMatch(option);
        });

        document.addEventListener('click', (event) => {
            if (!form.contains(event.target)) {
                closeSuggestions();
            }
        });

        if (clearBtn) {
            clearBtn.addEventListener('click', () => {
                input.value = '';
                clearBtn.hidden = true;
                closeSuggestions();
                if (searchStatus) searchStatus.textContent = '';
                location.href = 'employee_devices.php';
            });
        }
    }

    // 2. Report Panel: Full Details Toggle, Live Refresh & Print
    const report = document.getElementById('deviceReport');
    if (!report) return;

    const status = document.getElementById('deviceRefreshStatus');
    const print = document.getElementById('devicePrint');
    const expandedIds = new Set();

    function syncExpandedFromDOM() {
        report.querySelectorAll('.device-full-row[data-device-detail-for]').forEach((row) => {
            if (!row.hidden) expandedIds.add(row.dataset.deviceDetailFor);
        });
        updateExpandAllButton();
    }

    function setRowExpanded(deviceId, expanded) {
        const detailRow = report.querySelector(`.device-full-row[data-device-detail-for="${deviceId}"]`);
        const toggleBtn = report.querySelector(`[data-device-toggle="${deviceId}"]`);
        if (!detailRow || !toggleBtn) return;
        detailRow.hidden = !expanded;
        toggleBtn.setAttribute('aria-expanded', String(expanded));
        const icon = toggleBtn.querySelector('i');
        const label = toggleBtn.querySelector('span');
        if (icon) {
            icon.classList.toggle('fa-chevron-up', expanded);
            icon.classList.toggle('fa-chevron-down', !expanded);
        }
        if (label) {
            label.textContent = expanded ? 'Hide' : 'Full data';
        }
        if (expanded) expandedIds.add(String(deviceId));
        else expandedIds.delete(String(deviceId));
    }

    function updateExpandAllButton() {
        const expandAllBtn = report.querySelector('[data-expand-all]');
        const rows = [...report.querySelectorAll('.device-full-row[data-device-detail-for]')];
        if (!expandAllBtn || !rows.length) return;
        const allOpen = rows.every((r) => !r.hidden);
        expandAllBtn.dataset.expandAll = allOpen ? '1' : '0';
        expandAllBtn.innerHTML = allOpen
            ? '<i class="fas fa-chevron-up" aria-hidden="true"></i> Collapse all details'
            : '<i class="fas fa-chevron-down" aria-hidden="true"></i> Expand all details';
    }

    function restoreExpandedToDOM() {
        report.querySelectorAll('.device-full-row[data-device-detail-for]').forEach((row) => {
            const id = row.dataset.deviceDetailFor;
            if (expandedIds.has(id)) {
                setRowExpanded(id, true);
            }
        });
        updateExpandAllButton();
    }

    report.addEventListener('click', (event) => {
        const toggleBtn = event.target.closest('[data-device-toggle]');
        if (toggleBtn) {
            const id = toggleBtn.dataset.deviceToggle;
            const isExpanded = toggleBtn.getAttribute('aria-expanded') === 'true';
            setRowExpanded(id, !isExpanded);
            updateExpandAllButton();
            return;
        }
        const expandAllBtn = event.target.closest('[data-expand-all]');
        if (expandAllBtn) {
            const openAll = expandAllBtn.dataset.expandAll !== '1';
            report.querySelectorAll('.device-full-row[data-device-detail-for]').forEach((row) => {
                setRowExpanded(row.dataset.deviceDetailFor, openAll);
            });
            updateExpandAllButton();
        }
    });

    syncExpandedFromDOM();

    const url = new URL('employee_devices.php', location.href);
    const mode = report.dataset.reportMode || 'employee';
    if (mode === 'asset' && report.dataset.assetId) {
        url.searchParams.set('asset_id', report.dataset.assetId);
    } else if (report.dataset.employeeId) {
        url.searchParams.set('employee_id', report.dataset.employeeId);
    }
    if (report.dataset.highlightAsset) {
        url.searchParams.set('highlight_asset', report.dataset.highlightAsset);
    }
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
                restoreExpandedToDOM();
                const nextTable = report.querySelector('.device-table-scroll');
                if (nextTable) {
                    nextTable.scrollLeft = scrollLeft;
                    if (restoreFocus) nextTable.focus({ preventScroll: true });
                }
                if (status) {
                    status.classList.remove('device-refresh-error');
                    status.textContent = 'Refreshes every 10 seconds';
                }
                return true;
            } catch {
                if (status) {
                    status.classList.add('device-refresh-error');
                    status.textContent = 'Refresh unavailable. Search again to retry.';
                }
                return false;
            } finally {
                pending = null;
                if (print) print.disabled = printing || !report.querySelector('[data-printable-report]');
            }
        })();
        return pending;
    }

    if (print) {
        print.disabled = !report.querySelector('[data-printable-report]');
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
    }
    if (status) status.textContent = 'Refreshes every 10 seconds';

    setInterval(() => { if (!document.hidden && !printing) refresh(); }, 10000);
    document.addEventListener('visibilitychange', () => {
        if (!document.hidden && !printing) refresh();
    });
})();
