function createUploadAssignmentPreview(root, describeRow, prepareRows) {
    root.innerHTML = `
        <h6 class="fw-bold mb-2">Assign assets</h6>
        <div class="d-flex flex-wrap align-items-end gap-2 mb-2">
            <label class="small">Product category
                <select class="form-select form-select-sm" data-role="category"></select>
            </label>
            <button type="button" class="btn btn-sm btn-outline-secondary" data-role="select-category">Select all in category</button>
        </div>
        <p class="small text-secondary mb-3">Select rows in the table below, then choose how to assign them.</p>
        <div class="row g-2 mb-3">
            <div class="col-xl-7">
                <div class="border rounded bg-light p-3 h-100">
                    <h6 class="fw-bold mb-1">Use each Excel row</h6>
                    <p class="small text-secondary mb-2">Uses the employee name or ID, or the department and section, from each selected row.</p>
                    <div class="d-flex flex-wrap gap-2">
                        <button type="button" class="btn btn-sm btn-outline-primary" data-role="employee">Use employee from Excel</button>
                        <button type="button" class="btn btn-sm btn-primary" data-role="ledger-department">Use department from Excel</button>
                    </div>
                </div>
            </div>
            <div class="col-xl-5">
                <details class="border rounded p-3 h-100">
                    <summary class="fw-bold">Choose one department for selected rows</summary>
                    <div class="d-flex flex-wrap align-items-end gap-2 mt-3">
                        <label class="small">Department
                            <select class="form-select form-select-sm" data-role="department" aria-label="Department"><option value="">Select department</option></select>
                        </label>
                        <label class="small">Section (optional)
                            <select class="form-select form-select-sm" data-role="section" aria-label="Section (optional)" disabled><option value="">Department only</option></select>
                        </label>
                        <button type="button" class="btn btn-sm btn-outline-primary" data-role="apply">Assign to this department</button>
                    </div>
                </details>
            </div>
        </div>
        <div class="d-flex flex-wrap align-items-center gap-2 justify-content-between mb-2">
            <div class="small" data-role="status" role="status"></div>
            <div class="d-flex flex-wrap gap-2">
                <button type="button" class="btn btn-sm btn-outline-secondary" data-role="reset">Reset selected rows</button>
                <button type="button" class="btn btn-sm btn-outline-primary" data-role="verify">Check for errors</button>
            </div>
        </div>
        <div class="table-responsive">
            <table class="table table-sm align-middle mb-2">
                <thead><tr><th scope="col"><input type="checkbox" data-role="page" aria-label="Select all rows on this page"></th>
                <th scope="col">Product category</th><th scope="col">Sheet / row</th><th scope="col">Asset</th><th scope="col">Holder in Excel</th>
                <th scope="col">Assign to</th><th scope="col">Check result</th></tr></thead>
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
    let officeSections = {};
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
            officeSections = data.sections ?? {};
            updateSections();
            loadedCompany = office;
            if (!data.departments.length && !message) message = 'No departments are recorded for this office.';
        } catch (error) {
            if (company === office) message = `Could not load office departments. ${error.message}`;
        } finally {
            if (loadingCompany === office) loadingCompany = '';
            updateControls();
        }
    }

    function updateSections() {
        const sections = officeSections[get('department').value];
        get('section').replaceChildren(new Option('Department only', ''),
            ...(Array.isArray(sections) ? sections.map(section => new Option(section, section)) : []));
        get('section').disabled = !Array.isArray(sections) || sections.length === 0;
    }

    function updateControls() {
        const selectedOnPage = pageRows.filter(entry => checked.has(entry.row)).length;
        get('page').checked = Boolean(pageRows.length && selectedOnPage === pageRows.length);
        get('page').indeterminate = selectedOnPage > 0 && selectedOnPage < pageRows.length;
        get('page').disabled = !pageRows.length;
        get('select-category').disabled = !get('category').value || !visibleEntries.length;
        get('employee').disabled = checked.size === 0;
        get('reset').disabled = !Array.from(checked).some(row => state.has(row));
        get('ledger-department').disabled = busy || checked.size === 0;
        get('apply').disabled = checked.size === 0 || !get('department').value;
        get('verify').disabled = busy || !entries.some(entry => state.has(entry.row));
        get('status').textContent = [`${checked.size} selected`, message].filter(Boolean).join(' · ');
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
            const target = result?.department ? [result.department, result.section].filter(Boolean).join(' / ') :
                choice?.type === 'ledger_department' ? details.departmentSection || 'Ledger Department / Section' :
                    choice?.type === 'department' ? [choice.department, choice.section].filter(Boolean).join(' / ') :
                        choice ? 'Employee from Excel' : 'Original Excel values';
            const verification = result?.errors.length ? result.errors.join(' ') :
                result?.destination === 'old_stock_in' ? 'Routes to Old Stock In' :
                result?.destination === 'scrap' ? 'Routes to Scrap' : result ? 'Ready' : choice ? 'Not checked' : '—';
            for (const value of [entry.group.categoryLabel, rowLabel, details.asset, details.holder,
                target, verification]) {
                // Spreadsheet cells and server validation messages are plain text.
                tr.insertCell().textContent = value || '—';
            }
            tr.lastElementChild.classList.toggle('text-danger', Boolean(result?.errors.length));
            tr.lastElementChild.classList.toggle('text-success', Boolean(result && !result.errors.length));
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
    get('department').addEventListener('change', () => { updateSections(); updateControls(); });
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
    get('ledger-department').addEventListener('click', () => {
        apply({type: 'ledger_department'});
        verify();
    });
    get('apply').addEventListener('click', () => apply({type: 'department', department: get('department').value,
        section: get('section').value, override: true}));
    get('reset').addEventListener('click', () => apply(null));
    get('prev').addEventListener('click', () => { page--; render(); });
    get('next').addEventListener('click', () => { page++; render(); });
    get('verify').addEventListener('click', verify);
    async function verify() {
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
    }

    return {
        setGroups(office, groups) {
            if (company !== office) {
                company = office;
                get('department').replaceChildren(new Option('Select department', ''));
                officeSections = {};
                updateSections();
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
