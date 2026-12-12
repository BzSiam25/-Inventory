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
    let target;
    let selection;
    let version = 0;
    let targetRequest = 0;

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
        if (body) {
            options.method = 'POST';
            options.headers['Content-Type'] = 'application/json';
            options.headers['X-CSRF-Token'] = entry.dataset.csrf;
            options.body = JSON.stringify(body);
        }
        const response = await fetch(url, options);
        const data = await response.json();
        if (!response.ok || data.error) throw new Error(data.error || 'Unable to load upgrade data.');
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
        const stockButton = line.querySelector('[data-action="stock"]');
        const stockSelect = field('id');
        searchOnEnter(field('term'), stockButton);
        let stockRequest = 0;
        function resetStock() {
            stockRequest++;
            details.replaceChildren();
            fillSelect(stockSelect, [], 'Find stock first');
            field('quantity').value = '1';
            field('quantity').removeAttribute('max');
        }
        field('type').addEventListener('change', () => { updateBefore(line); resetStock(); });
        field('source').addEventListener('change', resetStock);
        line.querySelector('[data-action="remove"]').addEventListener('click', () => {
            if (lines.children.length === 1) return;
            line.remove();
            invalidate();
            updateLineControls();
            byId('upgradeAddLine').focus();
        });
        stockButton.addEventListener('click', async () => {
            resetStock();
            invalidate();
            message('');
            fillSelect(stockSelect, [], 'Searching…');
            const stamp = stockRequest;
            setBusy(stockButton, true);
            try {
                const stock = await request('sources', { source: field('source').value, type: field('type').value, q: field('term').value });
                if (stamp !== stockRequest || !line.isConnected) return;
                fillSelect(stockSelect, stock, stock.length ? 'Select stock' : 'No eligible stock',
                    row => [row.name, row.model, row.serial || row.tag || '#' + row.id, row.available + ' available'].filter(Boolean).join(' · '));
            } catch (error) {
                if (stamp === stockRequest) {
                    fillSelect(stockSelect, [], 'Search unavailable');
                    message(error.message);
                }
            } finally {
                setBusy(stockButton, false);
            }
        });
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
        if (data) {
            const device = document.createElement('strong');
            device.textContent = [data.tag, data.model, data.serial].filter(Boolean).join(' · ');
            const employee = document.createElement('span');
            employee.textContent = [data.employee.holder_label, data.employee.emp_id, data.employee.emp_dept].filter(Boolean).join(' · ');
            holder.append(device, employee);
        }
        for (const line of lines.children) updateBefore(line);
    }
    const targetSearch = byId('upgradeTargetSearch');
    const findButton = byId('upgradeFind');
    searchOnEnter(targetSearch, findButton);
    findButton.addEventListener('click', async () => {
        const stamp = ++targetRequest;
        invalidate();
        message('');
        showTarget(null);
        fillSelect(targetSelect, [], 'Searching…');
        setBusy(findButton, true);
        try {
            const matches = await request('targets', { q: targetSearch.value });
            if (stamp !== targetRequest) return;
            fillSelect(targetSelect, matches, matches.length ? 'Select a device' : 'No devices found',
                row => [row.tag, row.model, row.serial].filter(Boolean).join(' · '));
        } catch (error) {
            if (stamp === targetRequest) {
                fillSelect(targetSelect, [], 'Search unavailable');
                message(error.message);
            }
        } finally {
            setBusy(findButton, false);
        }
    });
    targetSelect.addEventListener('change', async () => {
        const stamp = ++targetRequest;
        showTarget(null);
        if (!targetSelect.value) return;
        try {
            const current = await request('target', { id: targetSelect.value });
            if (stamp === targetRequest) showTarget(current);
        } catch (error) {
            if (stamp === targetRequest) message(error.message);
        }
    });

    form.addEventListener('submit', async event => {
        event.preventDefault();
        if (!target) { message('Select a target device first.'); return; }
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
