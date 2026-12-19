function createUploadAssignmentPreview(root, describeRow, prepareRows) {
    root.innerHTML = `
        <h6 class="fw-bold mb-1">Asset assignments</h6>
        <p class="small text-secondary mb-2">Check rows and apply an assignment. Unchanged rows use the ledger values.</p>
        <div class="d-flex flex-wrap align-items-end gap-2 mb-3">
            <label class="small">Product category
                <select class="form-select form-select-sm" data-role="category"></select>
            </label>
            <button type="button" class="btn btn-sm btn-outline-secondary" data-role="select-category">Check all in category</button>
        </div>
        <div class="d-flex flex-wrap align-items-end gap-2 mb-2">
            <button type="button" class="btn btn-sm btn-outline-primary" data-role="employee">Apply Employee</button>
            <label class="small">Office department
                <select class="form-select form-select-sm" data-role="department"><option value="">Select department</option></select>
            </label>
            <button type="button" class="btn btn-sm btn-outline-primary" data-role="apply">Apply Department</button>
            <button type="button" class="btn btn-sm btn-outline-secondary" data-role="reset">Use ledger values</button>
            <button type="button" class="btn btn-sm btn-outline-primary ms-sm-auto" data-role="verify">Verify assignments</button>
        </div>
        <div class="small mb-2" data-role="status" role="status"></div>
        <div class="table-responsive">
            <table class="table table-sm align-middle mb-2">
                <thead><tr><th scope="col"><input type="checkbox" data-role="page" aria-label="Select all rows on this page"></th>
                <th scope="col">Product category</th><th scope="col">Sheet / row</th><th scope="col">Asset</th><th scope="col">Ledger holder</th>
                <th scope="col">Assignment</th><th scope="col">Verification</th></tr></thead>
                <tbody data-role="rows"></tbody>
            </table>
        </div>
        <div class="d-flex align-items-center gap-2 small">
            <button type="button" class="btn btn-sm btn-outline-secondary" data-role="prev">Previous</button>
            <span data-role="range"></span>
            <button type="button" class="btn btn-sm btn-outline-secondary" data-role="next">Next</button>
        </div>`;

    const get = role => root.querySelector(`[data-role="${role}"]`);
    const state = new WeakMap();
    let results = new WeakMap();
    const checked = new Set();
    const pageSize = 25;
    let entries = [];
    let visibleEntries = [];
    let pageRows = [];
    let page = 0;
    let company = '';
    let loadingCompany = '';
    let loadedCompany = '';
    let message = '';
    let busy = false;
    let revision = 0;

    async function request(payload) {
        const response = await fetch('import_batch.php', {
            method: 'POST', headers: {'Content-Type': 'application/json'}, body: JSON.stringify(payload)
        });
        const data = await response.json();
        if (!response.ok || data.status !== 'success') throw new Error(data.message || 'Assignment verification failed.');
        return data;
    }

    async function loadDepartments() {
        if (loadedCompany === company || loadingCompany === company) return;
        const office = company;
        loadingCompany = office;
        try {
            const data = await request({mode: 'assignment_options', company: office});
            if (company !== office) return;
            get('department').replaceChildren(new Option('Select department', ''),
                ...data.departments.map(department => new Option(department, department)));
            loadedCompany = office;
            message = data.departments.length ? '' : 'No departments are recorded for this office.';
        } catch (error) {
            if (company === office) message = `Could not load office departments. ${error.message}`;
        } finally {
            if (loadingCompany === office) loadingCompany = '';
            updateControls();
        }
    }

    function updateControls() {
        const selectedOnPage = pageRows.filter(entry => checked.has(entry.row)).length;
        get('page').checked = Boolean(pageRows.length && selectedOnPage === pageRows.length);
        get('page').indeterminate = selectedOnPage > 0 && selectedOnPage < pageRows.length;
        get('page').disabled = !pageRows.length;
        get('select-category').disabled = !get('category').value || !visibleEntries.length;
        get('employee').disabled = get('reset').disabled = checked.size === 0;
        get('apply').disabled = checked.size === 0 || !get('department').value;
        get('verify').disabled = busy || !entries.some(entry => state.has(entry.row));
        get('status').textContent = [checked.size ? `${checked.size} checked` : '', message].filter(Boolean).join(' · ');
    }

    function render() {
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
                if (checkbox.checked) loadDepartments();
                updateControls();
            });
            tr.insertCell().append(checkbox);
            const details = describeRow(entry.row);
            const choice = state.get(entry.row);
            const result = results.get(entry.row);
            const verification = result?.errors.length ? result.errors.join(' ') :
                result?.destination === 'old_stock_in' ? 'Routes to Old Stock In' :
                result?.destination === 'scrap' ? 'Routes to Scrap' : result ? 'Verified' : '—';
            for (const value of [entry.group.categoryLabel, rowLabel, details.asset, details.holder,
                choice?.type === 'department' ? choice.department : choice ? 'Employee' : 'Ledger values', verification]) {
                // Spreadsheet cells and server validation messages are plain text.
                tr.insertCell().textContent = value || '—';
            }
            tr.lastElementChild.classList.toggle('text-danger', Boolean(result?.errors.length));
            return tr;
        }));
        get('range').textContent = visibleEntries.length ? `${start + 1}–${start + pageRows.length} of ${visibleEntries.length}` : 'No rows selected for import';
        get('prev').disabled = page === 0;
        get('next').disabled = start + pageSize >= visibleEntries.length;
        updateControls();
    }

    function apply(choice) {
        const count = checked.size;
        for (const row of checked) {
            if (choice) state.set(row, choice);
            else state.delete(row);
            results.delete(row);
        }
        checked.clear();
        revision++;
        message = `${count} ${count === 1 ? 'row' : 'rows'} updated`;
        render();
    }

    get('page').addEventListener('change', event => {
        for (const {row} of pageRows) {
            if (event.target.checked) checked.add(row);
            else checked.delete(row);
        }
        if (event.target.checked) loadDepartments();
        render();
        get('page').focus();
    });
    get('department').addEventListener('change', updateControls);
    get('category').addEventListener('change', () => {
        const category = get('category').value;
        visibleEntries = category ? entries.filter(entry => entry.group.category === category) : entries;
        checked.clear();
        message = '';
        page = 0;
        render();
    });
    get('select-category').addEventListener('click', () => {
        for (const {row} of visibleEntries) checked.add(row);
        loadDepartments();
        render();
    });
    get('employee').addEventListener('click', () => apply({type: 'employee'}));
    get('apply').addEventListener('click', () => apply({type: 'department', department: get('department').value}));
    get('reset').addEventListener('click', () => apply(null));
    get('prev').addEventListener('click', () => { page--; render(); });
    get('next').addEventListener('click', () => { page++; render(); });
    get('verify').addEventListener('click', async () => {
        busy = true;
        const currentRevision = revision;
        const office = company;
        const groups = new Map();
        for (const entry of entries) {
            if (!state.has(entry.row)) continue;
            if (!groups.has(entry.group)) groups.set(entry.group, []);
            groups.get(entry.group).push(entry.row);
        }
        message = 'Verifying assignments…';
        updateControls();
        try {
            let failed = 0;
            for (const [group, rows] of groups) {
                const prepared = await prepareRows(group, rows);
                for (let start = 0; start < rows.length; start += pageSize) {
                    if (currentRevision !== revision) return;
                    const chunk = rows.slice(start, start + pageSize);
                    const data = await request({mode: 'assignment_preview', category: group.category, company: office,
                        rows: prepared.slice(start, start + pageSize), assignments: chunk.map(row => state.get(row))});
                    if (currentRevision !== revision) return;
                    data.results.forEach((result, index) => {
                        results.set(chunk[index], result);
                        if (result.errors.length) failed++;
                    });
                }
            }
            message = failed ? `${failed} rows failed assignment verification. See the reasons in the table.` : 'All selected assignments verified.';
        } catch (error) {
            if (currentRevision === revision) message = error.message;
        } finally {
            busy = false;
            render();
        }
    });

    return {
        setGroups(office, groups) {
            if (company !== office) {
                company = office;
                get('department').replaceChildren(new Option('Select department', ''));
                loadedCompany = '';
                message = '';
            }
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
        },
        assignments(rows) {
            return rows.map(row => state.get(row) ?? null);
        }
    };
}
