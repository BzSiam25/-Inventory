function createUploadAssignmentPreview(root, describeRow, prepareRows, exportFailed) {
    root.innerHTML = `
        <h6 class="fw-bold mb-2">Validation summary · All selected sheets</h6>
        <div class="review-counts" data-role="summary"></div>
        <div class="small text-secondary" data-role="status" role="status"></div>
        <dialog data-role="editor" class="border rounded shadow p-3" style="width:min(680px,94vw);max-height:85vh">
            <h6 data-role="editor-title" class="fw-bold"></h6>
            <p data-role="issues" class="small text-danger"></p>
            <div data-role="cells" class="row g-2"></div>
            <div class="mt-3 d-flex justify-content-end gap-2">
                <button type="button" class="btn btn-sm btn-outline-secondary" data-role="cancel">Cancel</button>
                <button type="button" class="btn btn-sm btn-primary" data-role="save">Save and recheck</button>
            </div>
        </dialog>
        <div class="review-tools">
            <select aria-label="Product category" class="form-select" data-role="category"></select>
            <select aria-label="Filter by status" class="form-select" data-role="filter">
                <option value="All">All statuses</option><option>Valid</option><option>Warning</option><option>Failed</option>
            </select>
            <input type="search" class="form-control" data-role="search" placeholder="Search product, serial or employee" aria-label="Search products">
            <button type="button" class="btn btn-sm btn-outline-danger" data-role="export" disabled>Download all failed rows (.xlsx)</button>
        </div>
        <div class="review-tools review-bulk" data-role="bulk" hidden>
            <strong data-role="selected"></strong>
            <button type="button" class="btn btn-sm btn-link" data-role="select-category"></button>
            <select class="form-select" aria-label="Assignment type for selected rows" data-role="bulk-type"></select>
            <button type="button" class="btn btn-sm btn-primary" data-role="bulk-apply">Apply to selected</button>
            <button type="button" class="btn btn-sm btn-outline-secondary" data-role="clear">Cancel</button>
        </div>
        <div class="table-responsive">
            <table class="table table-sm align-middle mb-2">
                <thead><tr><th scope="col"><input type="checkbox" data-role="page" aria-label="Select all rows on this page"></th>
                <th scope="col">Product</th><th scope="col">Employee</th><th scope="col">Department</th>
                <th scope="col">Assignment type</th><th scope="col">Status</th><th scope="col">Action</th></tr></thead>
                <tbody data-role="rows"></tbody>
            </table>
        </div>
        <div class="d-flex align-items-center gap-2 small">
            <button type="button" class="btn btn-sm btn-outline-secondary" data-role="prev">Previous</button>
            <span data-role="range"></span>
            <button type="button" class="btn btn-sm btn-outline-secondary" data-role="next">Next</button>
            <span class="ms-auto text-secondary">Filters only change the preview. Import includes warnings and skips failed rows.</span>
        </div>`;

    const get = role => root.querySelector(`[data-role="${role}"]`);
    const state = new WeakMap();
    let results = new WeakMap();
    const types = {employee:'Employee', ledger_department:'Department', old_stock_in:'Stock in Hand', scrap:'Out of Order'};
    const options = () => [new Option('Select type', ''), ...Object.entries(types).map(([key,label]) => new Option(label,key))];
    get('bulk-type').replaceChildren(...options());
    get('bulk-type').onchange = updateControls;
    const assignment = row => state.get(row) ?? {type:'auto'};
    const checked = new Set();
    const pageSize = 25;
    let entries = [];
    let visibleEntries = [];
    let pageRows = [];
    let page = 0;
    let company = '';
    let message = '';
    let busy = false;
    let revision = 0;
    let filter = 'All';
    const colors = {All:'primary', Valid:'success', Warning:'warning', Failed:'danger', Unchecked:'secondary'};
    function status(row) {
        const result = results.get(row);
        return !result ? 'Unchecked' : result.errors.length ? 'Failed' : result.warnings?.length ? 'Warning' : 'Valid';
    }

    function editRow(entry) {
        const {row, group, index} = entry;
        const editor = get('editor');
        get('editor-title').textContent = `Edit ${group.sheetName} · Excel row ${row.__excelRow ?? index + 2}`;
        const result = results.get(row);
        get('issues').textContent = [...(result?.errors || []), ...(result?.warnings || [])].join(' ');
        const inputs = Object.keys(row).map(key => {
            const label = document.createElement('label');
            label.className = 'col-sm-6 small';
            label.textContent = key;
            const input = document.createElement('input');
            input.className = 'form-control form-control-sm';
            input.value = row[key];
            label.append(input);
            return {label, input, key};
        });
        get('cells').replaceChildren(...inputs.map(field => field.label));
        get('cancel').onclick = () => editor.close();
        get('save').onclick = () => {
            for (const {input, key} of inputs) row[key] = input.value.trim();
            editor.close();
            root.dispatchEvent(new Event('rowcorrected'));
            revision++;
            filter = get('filter').value = 'All';
            results = new WeakMap();
            verify();
        };
        editor.showModal();
    }

    async function request(payload) {
        const response = await fetch('import_batch.php', {
            method: 'POST', headers: {'Content-Type': 'application/json'}, body: JSON.stringify(payload)
        });
        const data = await response.json();
        if (!response.ok || data.status !== 'success') throw new Error(data.message || 'Assignment verification failed.');
        return data;
    }

    function updateControls() {
        const selectedOnPage = pageRows.filter(entry => checked.has(entry.row)).length;
        get('page').checked = Boolean(pageRows.length && selectedOnPage === pageRows.length);
        get('page').indeterminate = selectedOnPage > 0 && selectedOnPage < pageRows.length;
        get('page').disabled = !pageRows.length;
        get('bulk').hidden = !checked.size;
        if (!checked.size) get('bulk-type').value = '';
        get('selected').textContent = checked.size + ' selected';
        get('select-category').hidden = checked.size >= visibleEntries.length;
        get('select-category').textContent = 'Select all ' + visibleEntries.length + ' matching rows';
        get('bulk-apply').disabled = busy || !checked.size || !get('bulk-type').value;
        get('export').disabled = busy || !entries.some(e => status(e.row) === 'Failed');
        get('status').textContent = message;
    }

    function render() {
        const category = get('category').value;
        const query = get('search').value.trim().toLowerCase();
        visibleEntries = entries.filter(e => (!category || e.group.category === category)
            && (filter === 'All' || status(e.row) === filter)
            && (!query || [e.group.categoryLabel, ...Object.values(e.row)].some(v => String(v).toLowerCase().includes(query))));
        get('summary').replaceChildren(...['All','Valid','Warning','Failed'].map(key => {
            const tile = document.createElement('div');
            tile.className = 'text-' + colors[key] + '-emphasis';
            const count = key === 'All' ? entries.length : entries.filter(e => status(e.row) === key).length;
            tile.textContent = (key === 'All' ? 'Total products' : key) + ' (' + count + ')';
            return tile;
        }));
        page = Math.min(page, Math.max(0, Math.ceil(visibleEntries.length / pageSize) - 1));
        const start = page * pageSize;
        pageRows = visibleEntries.slice(start, start + pageSize);
        get('rows').replaceChildren(...pageRows.map(entry => {
            const tr = document.createElement('tr');
            const checkbox = document.createElement('input');
            const rowLabel = `${entry.group.sheetName} / ${entry.row.__excelRow ?? entry.index + 2}`;
            checkbox.type = 'checkbox';
            checkbox.checked = checked.has(entry.row);
            checkbox.setAttribute('aria-label', `Select ${rowLabel}`);
            checkbox.addEventListener('change', () => {
                if (checkbox.checked) checked.add(entry.row);
                else checked.delete(entry.row);
                updateControls();
            });
            tr.insertCell().append(checkbox);
            const details = describeRow(entry.row);
            const choice = state.get(entry.row);
            const result = results.get(entry.row);
            const type = choice?.type || result?.assignmentType || '';
            const select = document.createElement('select');
            select.className = 'form-select form-select-sm';
            select.style.minWidth = '145px';
            select.setAttribute('aria-label', 'Assignment type for ' + rowLabel);
            select.replaceChildren(...options());
            select.options[0].disabled = true;
            select.value = type === 'department' ? 'ledger_department' : type;
            select.disabled = busy;
            select.onchange = () => apply({type: select.value}, [entry.row]);
            const verification = result ? [status(entry.row), ...new Set(result.errors), ...(result.warnings || []),
                result.destination === 'old_stock_in' ? 'Routes to Old Stock In' :
                result.destination === 'scrap' ? 'Routes to Scrap' : ''].filter(Boolean).join(' · ') : 'Unchecked';
            const product = tr.insertCell();
            product.textContent = details.asset || entry.group.categoryLabel;
            const source = document.createElement('small');
            source.className = 'd-block text-secondary';
            source.textContent = rowLabel;
            product.append(source);
            tr.insertCell().textContent = details.employee || '—';
            tr.insertCell().textContent = result?.department ? [result.department, result.section].filter(Boolean).join(' / ') : details.departmentSection || '—';
            tr.insertCell().append(select);
            const outcome = tr.insertCell();
            outcome.className = 'text-' + colors[status(entry.row)] + '-emphasis';
            outcome.textContent = verification;
            const edit = document.createElement('button');
            edit.type = 'button';
            edit.className = 'btn btn-sm btn-outline-primary';
            edit.textContent = 'Edit';
            edit.setAttribute('aria-label', 'Edit ' + rowLabel);
            edit.disabled = busy;
            edit.onclick = () => editRow(entry);
            tr.insertCell().append(edit);
            return tr;
        }));
        get('range').textContent = visibleEntries.length ? `${start + 1}–${start + pageRows.length} of ${visibleEntries.length}` : 'No matching products';
        get('prev').disabled = page === 0;
        get('next').disabled = start + pageSize >= visibleEntries.length;
        updateControls();
    }

    function apply(choice, rows = checked) {
        if (busy) return;
        const count = rows.size ?? rows.length;
        filter = get('filter').value = 'All';
        for (const row of rows) {
            if (choice) state.set(row, choice);
            else state.delete(row);
            results.delete(row);
        }
        checked.clear();
        revision++;
        message = `${count} ${count === 1 ? 'row' : 'rows'} updated`;
        verify();
    }

    get('page').addEventListener('change', event => {
        for (const {row} of pageRows) {
            if (event.target.checked) checked.add(row);
            else checked.delete(row);
        }
        render();
        get('page').focus();
    });
    function refreshFilters() {
        filter = get('filter').value;
        checked.clear();
        page = 0;
        render();
    }
    get('category').onchange = get('filter').onchange = get('search').oninput = refreshFilters;
    get('clear').onclick = () => { checked.clear(); render(); };
    get('select-category').addEventListener('click', () => {
        for (const {row} of visibleEntries) checked.add(row);
        render();
    });
    get('bulk-apply').onclick = () => apply({type: get('bulk-type').value});
    get('prev').addEventListener('click', () => { page--; render(); });
    get('next').addEventListener('click', () => { page++; render(); });
    get('export').onclick = () => exportFailed(entries.filter(e => status(e.row) === 'Failed').map(({group, row}) => ({
        sheet: group.sheetName, headers: group.headers, row, excelRow: row.__excelRow, reason: results.get(row).errors.join(' ')
    })));
    async function verify() {
        if (busy || !entries.length) return false;
        busy = true;
        const seen = new Map();
        results = new WeakMap();
        filter = get('filter').value = 'All';
        const currentRevision = revision;
        const office = company;
        const groups = new Map();
        for (const entry of entries) {

            if (!groups.has(entry.group)) groups.set(entry.group, []);
            groups.get(entry.group).push(entry.row);
        }
        message = 'Checking all rows…';
        render();
        try {

            for (const [group, rows] of groups) {
                const prepared = await prepareRows(group, rows);
                for (let start = 0; start < rows.length; start += pageSize) {
                    if (currentRevision !== revision) return;
                    message = `Checking ${group.sheetName} · ${Math.min(start + pageSize, rows.length)} of ${rows.length}`;
                    updateControls();
                    const chunk = rows.slice(start, start + pageSize);
                    const data = await request({mode: 'assignment_preview', category: group.category, company: office,
                        rows: prepared.slice(start, start + pageSize), assignments: chunk.map(assignment)});
                    if (currentRevision !== revision) return;
                    if (!Array.isArray(data.results) || data.results.length !== chunk.length) throw new Error('Incomplete validation response. Please recheck.');
                    data.results.forEach((result, index) => {
                        for (const [label, key] of Object.entries(result.keys || {})) {
                            const id = label === 'Serial No.' ? group.category + ':' + key : key;
                            const previous = seen.get(id);
                            if (previous) {
                                const reason = 'Duplicate ' + label + ' in this upload.';
                                previous.errors.push(reason);
                                result.errors.push(reason);
                            } else seen.set(id, result);
                        }
                        results.set(chunk[index], result);

                    });
                }
            }
            if (currentRevision !== revision) return false;
            message = '';
            return true;
        } catch (error) {
            results = new WeakMap();
            if (currentRevision === revision) message = error.message;
            return false;
        } finally {
            busy = false;
            render();
            if (revision !== currentRevision && entries.length) verify();
        }
    }

    return {
        async confirmImport() {
            if (!await verify()) {
                root.scrollIntoView({block:'center'});
                return false;
            }
            const failed = entries.filter(e => status(e.row) === 'Failed').length;
            const warnings = entries.filter(e => status(e.row) === 'Warning').length;
            const ready = entries.length - failed;
            if (!ready) {
                message = 'No rows can be imported. Edit failed rows or download them to correct in Excel.';
                updateControls();
            }
            if (!ready || !window.confirm(`Import ${ready} rows for ${company}?\nValid: ${ready - warnings}\nWarnings included: ${warnings}\nFailed rows excluded: ${failed}\n\nCancel to review or correct rows.`)) {
                root.scrollIntoView({block:'center'});
                return false;
            }
            return true;
        },
        failure(row) {
            return results.get(row)?.errors.join(' ') || '';
        },
        setGroups(office, groups) {
            filter = get('filter').value = 'All';
            message = '';
            company = office;
            get('search').value = '';
            checked.clear();
            const next = groups.flatMap(group => group.rows.map((row, index) => ({group, row, index})));
            const categories = new Map(groups.map(group => [group.category, group.categoryLabel]));
            const selector = get('category');
            const previousCategory = selector.value;
            selector.replaceChildren(new Option('All categories', ''), ...Array.from(categories, ([key, label]) => new Option(label, key)));
            selector.value = categories.has(previousCategory) ? previousCategory : categories.size === 1 ? categories.keys().next().value : '';
            selector.disabled = categories.size <= 1;
            entries = next;
            visibleEntries = selector.value ? entries.filter(entry => entry.group.category === selector.value) : entries;
            const included = new Set(visibleEntries.map(entry => entry.row));
            for (const row of checked) if (!included.has(row)) checked.delete(row);
            results = new WeakMap();
            revision++;
            page = Math.min(page, Math.max(0, Math.ceil(visibleEntries.length / pageSize) - 1));
            render();
            if (!busy && entries.length) verify();
        },
        assignments(rows) {
            return rows.map(assignment);
        }
    };
}
