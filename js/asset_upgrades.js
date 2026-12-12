(() => {
    const entry = document.getElementById('upgradeEntry');
    if (!entry) return;
    const byId = id => document.getElementById(id);
    const form = byId('upgradeForm');
    const targetSelect = byId('upgradeTarget');
    const lines = byId('upgradeLines');
    const preview = byId('upgradePreview');
    const status = byId('upgradeStatus');
    const previewButton = byId('upgradePreviewButton');
    const confirm = byId('upgradeConfirm');
    const configuration = byId('upgradeConfiguration');
    const configurationStatus = byId('upgradeConfigurationStatus');
    const configurationFields = byId('upgradeConfigurationFields');
    let target;
    let selection;
    let version = 0;
    let targetRequest = 0;
    let pendingTarget = null;

    function message(value) {
        status.textContent = value;
    }

    function setBusy(button, busy) {
        button.disabled = busy;
        if (busy) {
            button.setAttribute('aria-busy', 'true');
        } else {
            button.removeAttribute('aria-busy');
        }
    }

    async function request(api, parameters = {}, body) {
        const url = new URL('asset_upgrades.php', location.href);
        url.search = new URLSearchParams({ company: entry.dataset.office, api, ...parameters });
        const options = { cache: 'no-store', headers: { Accept: 'application/json' } };
        if (api === 'target' || api === 'targets') options.signal = AbortSignal.timeout(8000);
        if (body) {
            options.method = 'POST';
            options.headers['Content-Type'] = 'application/json';
            options.headers['X-CSRF-Token'] = entry.dataset.csrf;
            options.body = JSON.stringify(body);
        }
        const response = await fetch(url, options);
        const data = await response.json();
        if (!response.ok || data.error) {
            throw Object.assign(new Error(data.error || 'Unable to load upgrade data.'), { status: response.status });
        }
        return data.data;
    }

    function invalidate() {
        version++;
        selection = null;
        preview.hidden = true;
    }

    function fillSelect(select, rows, placeholder, label) {
        select.replaceChildren(new Option(placeholder, ''));
        for (const row of rows) select.add(new Option(label(row), row.id));
    }

    function updateBefore(line) {
        line.querySelector('[data-field="before"]').value =
            target ? target.specs[line.querySelector('[data-field="type"]').value] || 'Not recorded' : '';
    }

    function updateLineControls() {
        const count = lines.children.length;
        Array.from(lines.children).forEach((line, index) => {
            line.querySelector('legend').textContent = 'Component ' + (index + 1);
            line.querySelector('[data-action="remove"]').hidden = count === 1;
        });
        byId('upgradeAddLine').disabled = count >= 20;
    }

    function searchOnEnter(input, button) {
        input.addEventListener('keydown', event => {
            if (event.key !== 'Enter') return;
            event.preventDefault();
            button.click();
        });
    }

    function detailsNode(details) {
        const fields = [
            ['Component', details.name], ['Model', details.model], ['Serial', details.serial],
            ['Original requisition', details.requisition_id || 'Original requisition not recorded'],
            ['Requisition item', details.requisition?.item_name], ['Requested by', details.requisition?.requested_by],
            ['Purpose', details.requisition?.purpose_reason], ['Original receipt', details.original_stock_in_id],
            ['Vendor', details.vendor], ['Invoice', details.invoice_no], ['Invoice date', details.invoice_date],
            ['Stock unit price', details.unit_price == null ? '' : '৳ ' + details.unit_price],
        ];
        const list = document.createElement('dl');
        list.className = 'upgrade-details';
        for (const [label, value] of fields) {
            if (!value) continue;
            const item = document.createElement('div');
            const dt = document.createElement('dt');
            const dd = document.createElement('dd');
            dt.textContent = label;
            dd.textContent = value;
            item.append(dt, dd);
            list.append(item);
        }
        const group = document.createElement('div');
        group.append(list);
        for (const doc of details.documents || []) {
            if (!doc.url.startsWith('download.php?')) continue;
            const link = document.createElement('a');
            link.href = doc.url;
            link.target = '_blank';
            link.rel = 'noopener';
            link.textContent = doc.scope + ' · ' + doc.name;
            link.className = 'd-block small';
            group.append(link);
        }
        return group;
    }

    function addLine() {
        if (lines.children.length >= 20) return;
        invalidate();
        const line = byId('upgradeLineTemplate').content.firstElementChild.cloneNode(true);
        const field = name => line.querySelector('[data-field="' + name + '"]');
        const details = line.querySelector('[data-source-details]');
        const pendingStock = line.querySelector('[data-pending-stock]');
        const stockButton = line.querySelector('[data-action="stock"]');
        const stockSelect = field('id');
        searchOnEnter(field('term'), stockButton);
        let stockRequest = 0;
        function resetStock() {
            stockRequest++;
            details.replaceChildren();
            pendingStock.replaceChildren();
            field('quantity').value = '1';
            field('quantity').removeAttribute('max');
        }
        field('type').addEventListener('change', () => { updateBefore(line); loadStock(); });
        field('source').addEventListener('change', loadStock);
        line.querySelector('[data-action="remove"]').addEventListener('click', () => {
            if (lines.children.length === 1) return;
            line.remove();
            invalidate();
            updateLineControls();
            byId('upgradeAddLine').focus();
        });
        async function loadStock() {
            resetStock();
            invalidate();
            message('');
            fillSelect(stockSelect, [], 'Loading stock…');
            const stamp = stockRequest;
            setBusy(stockButton, true);
            try {
                const stock = await request('sources', { source: field('source').value, type: field('type').value, q: field('term').value });
                if (stamp !== stockRequest || !line.isConnected) return;
                const available = stock.filter(row => row.available > 0);
                const pending = stock.filter(row => row.status === 'pending_details');
                const emptyLabel = pending.length ? 'No approved stock available' : 'No available stock';
                fillSelect(stockSelect, available, available.length ? 'Select stock' : emptyLabel,
                    row => [row.name, row.model, row.serial || row.tag || '#' + row.id, row.available + ' available'].filter(Boolean).join(' · '));
                if (pending.length) {
                    const heading = document.createElement('p');
                    heading.textContent = 'Received stock awaiting approval';
                    const list = document.createElement('ul');
                    for (const row of pending) {
                        const item = document.createElement('li');
                        const label = [row.name, row.model, row.requisition].filter(Boolean).join(' · ');
                        if (entry.dataset.canOpenPending === '1') {
                            const link = document.createElement('a');
                            link.href = 'pending_details.php#pending-stock-unit-' + row.id;
                            link.target = '_blank';
                            link.rel = 'noopener';
                            link.textContent = 'Open Pending Details';
                            item.append(label + ' · ', link);
                        } else {
                            item.textContent = label;
                        }
                        list.append(item);
                    }
                    pendingStock.append(heading, list);
                }
            } catch (error) {
                if (stamp === stockRequest) {
                    fillSelect(stockSelect, [], 'Search unavailable');
                    message(error.message);
                }
            } finally {
                if (stamp === stockRequest) setBusy(stockButton, false);
            }
        }
        stockButton.addEventListener('click', loadStock);
        field('id').addEventListener('change', async () => {
            const stamp = ++stockRequest;
            details.replaceChildren();
            field('quantity').removeAttribute('max');
            if (!field('id').value) return;
            try {
                const part = await request('source', { id: field('id').value, type: field('type').value, source: field('source').value });
                if (stamp !== stockRequest || !line.isConnected) return;
                field('quantity').max = part.serial || field('source').value === 'old' ? 1 : part.available;
                details.append(detailsNode(part));
            } catch (error) {
                if (stamp === stockRequest) message(error.message);
            }
        });
        lines.append(line);
        updateBefore(line);
        updateLineControls();
        loadStock();
        return line;
    }
    addLine();
    byId('upgradeAddLine').addEventListener('click', () => addLine()?.querySelector('select').focus());
    form.addEventListener('input', invalidate);
    form.addEventListener('change', invalidate);

    function showTarget(data) {
        target = data;
        const holder = byId('upgradeHolder');
        holder.replaceChildren();
        configurationFields.replaceChildren();
        configuration.hidden = !data;
        configurationStatus.textContent = '';
        if (data) {
            const device = document.createElement('strong');
            device.textContent = [data.tag, data.model, data.serial].filter(Boolean).join(' · ');
            const employee = document.createElement('span');
            employee.textContent = [data.employee.holder_label, data.employee.emp_id, data.employee.emp_dept].filter(Boolean).join(' · ');
            holder.append(device, employee);
            for (const {label, value} of data.configuration || []) {
                const row = document.createElement('div');
                const name = document.createElement('dt');
                const spec = document.createElement('dd');
                name.textContent = label;
                spec.textContent = value;
                row.append(name, spec);
                configurationFields.append(row);
            }
            if (!configurationFields.children.length) configurationStatus.textContent = 'No configuration recorded.';
        }
        for (const line of lines.children) updateBefore(line);
    }
    const targetSearch = byId('upgradeTargetSearch');
    const findButton = byId('upgradeFind');
    const targetResults = byId('upgradeTargetResults');
    const targetStatus = byId('upgradeTargetStatus');
    let searchTimer;
    searchOnEnter(targetSearch, findButton);

    function resetTargetSearch() {
        clearTimeout(searchTimer);
        const stamp = ++targetRequest;
        invalidate();
        message('');
        showTarget(null);
        targetSelect.replaceChildren();
        targetSelect.removeAttribute('size');
        targetResults.hidden = true;
        targetStatus.textContent = '';
        setBusy(findButton, false);
        return stamp;
    }

    async function findTargets(term, stamp) {
        targetStatus.textContent = 'Finding devices…';
        setBusy(findButton, true);
        try {
            const matches = await request('targets', { q: term });
            if (stamp !== targetRequest) return;
            if (!matches.length) {
                targetStatus.textContent = 'No devices found in this office. Check the ID, tag or serial.';
                return;
            }
            const options = matches.map(row => new Option([row.tag, row.model, row.serial].filter(Boolean).join(' · '), row.id));
            targetSelect.replaceChildren(...options);
            if (matches.length === 1) {
                targetStatus.textContent = 'One device found and selected.';
                setBusy(findButton, false);
                selectTarget();
                return;
            }
            targetSelect.selectedIndex = -1;
            targetSelect.size = Math.min(matches.length, 5);
            targetResults.hidden = false;
            targetStatus.textContent = matches.length + ' matches shown. Choose a device below.';
        } catch (error) {
            if (stamp === targetRequest) {
                targetStatus.textContent = error.status === 403 ? error.message : 'Device search unavailable. Try again.';
            }
        } finally {
            if (stamp === targetRequest) setBusy(findButton, false);
        }
    }

    targetSearch.addEventListener('input', () => {
        const stamp = resetTargetSearch();
        const term = targetSearch.value.trim();
        if (term.length >= 2) searchTimer = setTimeout(() => findTargets(term, stamp), 300);
    });
    findButton.addEventListener('click', () => {
        const stamp = resetTargetSearch();
        const term = targetSearch.value.trim();
        if (term) {
            findTargets(term, stamp);
        } else {
            targetStatus.textContent = 'Enter an employee ID, asset tag or hardware serial.';
            targetSearch.focus();
        }
    });
    async function loadTarget(id, stamp) {
        pendingTarget = stamp;
        try {
            const current = await request('target', { id });
            if (stamp !== targetRequest) return;
            if (!target || current.version !== target.version) {
                if (target) {
                    const wasReviewing = Boolean(selection);
                    invalidate();
                    if (wasReviewing) message('Device details changed. Review a fresh preview before confirming.');
                }
                showTarget(current);
            } else {
                configurationStatus.textContent = configurationFields.children.length ? '' : 'No configuration recorded.';
            }
        } catch (error) {
            if (stamp !== targetRequest) return;
            if (error.status === 403 || error.status === 422) {
                invalidate();
                showTarget(null);
            }
            configuration.hidden = false;
            configurationStatus.textContent = target ? 'Refresh unavailable. Showing the last loaded values.' : 'Current configuration unavailable.';
        } finally {
            if (pendingTarget === stamp) pendingTarget = null;
        }
    }

    function selectTarget() {
        const stamp = ++targetRequest;
        invalidate();
        showTarget(null);
        if (!targetSelect.value) return;
        configuration.hidden = false;
        configurationStatus.textContent = 'Loading configuration…';
        loadTarget(targetSelect.value, stamp);
    }
    targetSelect.addEventListener('change', () => {
        if (targetSelect.value) targetStatus.textContent = 'Device selected.';
        selectTarget();
    });
    function refreshTarget() {
        if (!document.hidden && !confirm.disabled && targetSelect.value && pendingTarget !== targetRequest) {
            loadTarget(targetSelect.value, targetRequest);
        }
    }
    setInterval(refreshTarget, 10000);
    document.addEventListener('visibilitychange', refreshTarget);
    window.addEventListener('focus', () => {
        for (const line of lines.children) {
            if (!line.querySelector('[data-field="id"]').value && line.querySelector('[data-pending-stock]').children.length) {
                line.querySelector('[data-action="stock"]').click();
            }
        }
    });

    form.addEventListener('submit', async event => {
        event.preventDefault();
        if (!target) {
            message('Find and select a device before previewing.');
            (targetResults.hidden ? targetSearch : targetSelect).focus();
            return;
        }
        invalidate();
        const stamp = version;
        const payload = {
            asset_id: targetSelect.value,
            performed_at: byId('upgradeDate').value,
            note: byId('upgradeNote').value,
            lines: Array.from(lines.children, line => Object.fromEntries(
                ['type', 'source', 'id', 'quantity', 'after'].map(key => [key, line.querySelector('[data-field="' + key + '"]').value])
            )),
        };
        setBusy(previewButton, true);
        message('');
        try {
            const data = await request('preview', {}, payload);
            if (stamp !== version) return;
            selection = { ...payload, request_key: data.request_key, preview_token: data.preview_token };
            const content = byId('upgradePreviewContent');
            const heading = document.createElement('p');
            heading.textContent = [data.target.tag, data.target.model, data.target.employee.holder_label, data.performed_at].filter(Boolean).join(' · ');
            content.replaceChildren(heading);
            for (const part of data.parts) {
                const block = document.createElement('section');
                const title = document.createElement('h4');
                title.className = 'h6';
                title.textContent = (part.before || 'Not recorded') + ' → ' + part.after + ' · ' +
                    (part.source === 'new' ? 'New Stock In' : 'Old Stock In') + ' · Qty ' + part.quantity;
                block.append(title, detailsNode(part.details));
                content.append(block);
            }
            preview.hidden = false;
            byId('upgradePreviewTitle').focus({ preventScroll: true });
            preview.scrollIntoView({ block: 'nearest' });
        } catch (error) {
            if (stamp === version) message(error.message);
        } finally {
            setBusy(previewButton, false);
        }
    });
    const edit = byId('upgradeEdit');
    edit.addEventListener('click', () => {
        invalidate();
        previewButton.focus();
    });
    confirm.addEventListener('click', async () => {
        if (!selection) return;
        setBusy(confirm, true);
        edit.disabled = true;
        try {
            const result = await request('confirm', {}, selection);
            const url = new URL('asset_upgrades.php', location.href);
            url.search = new URLSearchParams({ company: entry.dataset.office, record: result.id });
            location.assign(url);
        } catch (error) {
            message(error.message);
            status.scrollIntoView({ block: 'nearest' });
            setBusy(confirm, false);
            edit.disabled = false;
        }
    });
})();
