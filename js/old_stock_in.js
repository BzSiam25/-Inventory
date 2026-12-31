(() => {
    'use strict';

    let data = window.oldStockConfig;
    let refreshing = false;
    let viewRequest = 0;
    let activeStatus = 'all';
    let activeMode = data.mode === 'parts' ? 'parts' : 'devices';
    let activePartType = 'all';

    const $ = (id) => document.getElementById(id);
    const dialog = $('oldStockView');
    const assignmentDialog = $('oldStockAssign');
    const partDialog = $('oldStockAssignPart');

    function cell(row, text, detail) {
        const td = document.createElement('td');
        td.textContent = text || 'Not recorded';
        if (detail) {
            const small = document.createElement('small');
            small.textContent = detail;
            td.append(small);
        }
        row.append(td);
        return td;
    }

    function statusOf(a) {
        return a.return?.state || 'with_employee';
    }

    function isPart(a) {
        return a.item_kind === 'part';
    }

    function specificationItems(a) {
        const items = Array.isArray(a.specifications) ? a.specifications.filter((item) => item && item.label && item.value) : [];
        if (isPart(a) && a.component_spec && !items.some((item) => item.value === a.component_spec)) {
            items.unshift({ label: 'Component specification', value: a.component_spec });
        }
        return items;
    }

    function showSpecifications(a) {
        const items = specificationItems(a);
        const list = $('oldStockSpecifications');
        const empty = $('oldStockSpecificationsEmpty');
        const fragment = document.createDocumentFragment();
        for (const item of items) {
            const pair = document.createElement('div');
            pair.className = 'old-stock-spec-item';
            const label = document.createElement('dt');
            label.textContent = item.label;
            const value = document.createElement('dd');
            value.textContent = item.value;
            pair.append(label, value);
            fragment.append(pair);
        }
        list.replaceChildren(fragment);
        empty.hidden = items.length > 0;
    }

    function displayDate(date) {
        if (!date || !/^\d{4}-\d{2}-\d{2}$/.test(date)) return date || 'Not recorded';
        const parsed = new Date(date + 'T00:00:00Z');
        if (Number.isNaN(parsed.getTime())) return 'Not recorded';
        return new Intl.DateTimeFormat('en-GB', { day: '2-digit', month: 'short', year: 'numeric', timeZone: 'UTC' }).format(parsed);
    }

    function person(container, label, p) {
        const block = document.createElement('div');
        block.className = 'old-stock-person';
        if (label) {
            const caption = document.createElement('span');
            caption.className = 'old-stock-field-label';
            caption.textContent = label;
            block.append(caption);
        }
        const name = document.createElement('strong');
        name.textContent = p?.name || 'Not recorded';
        block.append(name);
        if (p?.emp_id) {
            const detail = document.createElement('small');
            detail.textContent = 'ID: ' + p.emp_id;
            block.append(detail);
        }
        container.append(block);
    }

    function syncModeUI() {
        document.querySelectorAll('[data-old-stock-mode]').forEach((btn) => {
            const selected = btn.dataset.oldStockMode === activeMode;
            btn.classList.toggle('active', selected);
            btn.setAttribute('aria-selected', String(selected));
        });
        const isPartsMode = activeMode === 'parts';
        if ($('oldStockPartTypes')) $('oldStockPartTypes').hidden = !isPartsMode;
        if ($('oldStockHeadingTitle')) {
            $('oldStockHeadingTitle').textContent = isPartsMode ? 'Parts & components inventory' : 'Device inventory';
        }
        if ($('oldStockHeadingSubtitle')) {
            $('oldStockHeadingSubtitle').textContent = isPartsMode
                ? 'Detached parts and components with their source device when recorded.'
                : 'Complete devices ready for assignment or repair.';
        }
        if ($('oldStockFirstCol')) {
            $('oldStockFirstCol').textContent = isPartsMode ? 'Part & specification' : 'Device & serial';
        }
    }

    function render() {
        data.rows = data.rows.filter((asset) => !['reassigned', 'installed_component'].includes(asset.return?.state));
        const deviceRows = data.rows.filter((a) => a.item_kind === 'device');
        const partRows = data.rows.filter((a) => isPart(a));

        document.querySelectorAll('[data-old-stock-mode-count]').forEach((el) => {
            el.textContent = el.dataset.oldStockModeCount === 'parts' ? partRows.length : deviceRows.length;
        });

        const modeRows = activeMode === 'parts' ? partRows : deviceRows;
        const query = $('oldStockSearch').value.toLowerCase();
        const fragment = document.createDocumentFragment();
        const counts = { all: modeRows.length, available: 0, repair: 0, assigned: 0 };

        for (const a of modeRows) {
            const key = statusOf(a);
            counts[key === 'available' || key === 'repair' ? key : 'assigned']++;
        }
        document.querySelectorAll('[data-old-stock-count]').forEach((e) => {
            e.textContent = counts[e.dataset.oldStockCount];
        });

        let count = 0;
        for (const a of modeRows) {
            const returned = a.return || {};
            const previous = a.previous || {};
            const status = statusOf(a);
            const filterStatus = status === 'available' || status === 'repair' ? status : 'assigned';
            if (activeStatus !== 'all' && activeStatus !== filterStatus) continue;
            if (activeMode === 'parts' && activePartType !== 'all' && (a.component_type || 'other') !== activePartType) continue;
            if (query && !(JSON.stringify(a) + (a.clearance ? ' IT Clearance' : '')).toLowerCase().includes(query)) continue;

            count++;
            const row = document.createElement('tr');
            row.dataset.status = status;

            const device = cell(row, '');
            device.textContent = '';
            device.className = 'old-stock-device';
            const title = document.createElement('strong');
            title.textContent = a.item || a.category;
            const model = document.createElement('small');
            model.className = 'old-stock-model';
            model.textContent = activeMode === 'parts'
                ? ([a.component_spec, a.model !== a.component_spec ? a.model : ''].filter(Boolean).join(' · ') || a.category)
                : (a.model || a.category);
            const tag = document.createElement('span');
            tag.className = 'old-stock-tag';
            tag.textContent = a.tag;
            const hardware = document.createElement('small');
            hardware.className = 'old-stock-hardware';
            hardware.textContent = 'S/N: ' + (a.hardware || 'Not recorded');
            const specs = specificationItems(a);
            const specSummary = document.createElement('small');
            specSummary.className = 'old-stock-spec-summary';
            specSummary.textContent = specs.length
                ? specs.slice(0, 2).map((item) => item.label + ': ' + item.value).join(' · ') + (specs.length > 2 ? ' · +' + (specs.length - 2) + ' more' : '')
                : 'Specifications not recorded';
            device.append(title, model, tag, hardware, specSummary);
            if (isPart(a) && a.source_device_tag) {
                const sourceDevice = document.createElement('small');
                sourceDevice.className = 'old-stock-hardware';
                sourceDevice.textContent = 'Source device: ' + a.source_device_tag;
                device.append(sourceDevice);
            }

            const movement = cell(row, '');
            movement.textContent = '';
            const source = document.createElement('span');
            source.className = 'old-stock-source';
            source.textContent = a.office.from_company || data.company;
            const type = document.createElement('small');
            type.textContent = a.office.source === 'component_exchange'
                ? 'Component Exchange'
                : a.office.source === 'it_clearance'
                    ? 'IT return'
                    : a.office.source === 'internal_return'
                        ? 'Internal return'
                        : 'Office transfer';
            const received = document.createElement('small');
            received.className = 'old-stock-received';
            received.textContent = displayDate(a.office.received_on);
            movement.append(source, type);
            if (a.clearance || a.office.source === 'it_clearance') {
                const clearance = document.createElement('span');
                clearance.className = 'old-stock-clearance-tag';
                clearance.textContent = 'IT Clearance';
                movement.append(clearance);
            }
            movement.append(received);

            const purchaser = cell(row, '');
            purchaser.textContent = '';
            person(purchaser, '', a.purchase_origin);

            const custody = cell(row, '');
            custody.textContent = '';
            person(custody, 'Previous user', previous);
            if (a.current?.name || a.current?.emp_id) {
                person(custody, 'Current user', a.current);
            } else {
                const stock = document.createElement('span');
                stock.className = 'old-stock-custody-store';
                stock.textContent = 'In Old Stock In';
                custody.append(stock);
            }

            const statusCell = cell(row, '');
            statusCell.textContent = '';
            const badge = document.createElement('span');
            badge.className = 'old-stock-state ' + status;
            badge.textContent = {
                available: 'Available',
                repair: 'Under Repair',
                reassigned: 'Assigned from Old Stock',
                with_employee: 'With employee',
            }[status] || status;
            statusCell.append(badge);
            if (returned.reassigned_on) {
                const date = document.createElement('small');
                date.textContent = displayDate(returned.reassigned_on);
                statusCell.append(date);
            }

            const action = cell(row, '');
            action.textContent = '';
            action.className = 'old-stock-action-cell';
            const buttons = document.createElement('div');
            buttons.className = 'old-stock-actions';

            if (status === 'repair') {
                const releaseBtn = document.createElement('button');
                releaseBtn.type = 'button';
                releaseBtn.className = 'btn btn-sm btn-primary';
                releaseBtn.textContent = 'Complete repair';
                releaseBtn.addEventListener('click', () => openAssignment(a, 'release'));
                buttons.append(releaseBtn);
            } else if (status === 'available') {
                if (activeMode === 'parts') {
                    const assignPartBtn = document.createElement('button');
                    assignPartBtn.type = 'button';
                    assignPartBtn.className = 'btn btn-sm btn-primary';
                    assignPartBtn.textContent = 'Assign to device';
                    assignPartBtn.addEventListener('click', () => openPartAssignment(a));
                    buttons.append(assignPartBtn);
                    if (a.component_type === 'other') {
                        const assignEmployeeBtn = document.createElement('button');
                        assignEmployeeBtn.type = 'button';
                        assignEmployeeBtn.className = 'btn btn-sm btn-outline-primary';
                        assignEmployeeBtn.textContent = 'Assign to employee';
                        assignEmployeeBtn.addEventListener('click', () => openAssignment(a, 'reassign'));
                        buttons.append(assignEmployeeBtn);
                    }
                } else {
                    const assignBtn = document.createElement('button');
                    assignBtn.type = 'button';
                    assignBtn.className = 'btn btn-sm btn-primary';
                    assignBtn.textContent = 'Assign';
                    assignBtn.addEventListener('click', () => openAssignment(a, 'reassign'));
                    buttons.append(assignBtn);
                }
            }

            const viewBtn = document.createElement('button');
            viewBtn.type = 'button';
            viewBtn.className = 'btn btn-sm btn-outline-primary';
            viewBtn.textContent = 'View';
            viewBtn.setAttribute('title', 'View history for ' + a.item + ' ' + a.tag);
            viewBtn.addEventListener('click', () => view(a));
            buttons.append(viewBtn);
            action.append(buttons);
            fragment.append(row);
        }

        if (!count) {
            const row = document.createElement('tr');
            row.className = 'old-stock-empty';
            const td = cell(row, '');
            td.textContent = '';
            td.colSpan = 6;
            const title = document.createElement('strong');
            const noun = activeMode === 'parts' ? 'parts' : 'devices';
            title.textContent = modeRows.length ? 'No matching ' + noun : 'No ' + noun + ' in Old Stock In';
            const subtitle = document.createElement('small');
            subtitle.textContent = modeRows.length
                ? 'Try another status, part filter, or search term.'
                : activeMode === 'parts'
                    ? 'Returned or extracted RAM, SSD, HDD, and spare parts will appear here.'
                    : 'Returned devices and incoming office transfers will appear here.';
            td.append(title, subtitle);
            fragment.append(row);
        }

        $('oldStockRows').replaceChildren(fragment);
        $('oldStockCount').textContent = modeRows.length;
        if ($('oldStockResult')) {
            const noun = activeMode === 'parts' ? 'part' : 'device';
            $('oldStockResult').textContent = 'Showing ' + count + ' of ' + modeRows.length + ' ' + noun + (modeRows.length === 1 ? '' : 's');
        }
    }

    // Mode toggle (Devices vs Parts & Components)
    document.querySelectorAll('[data-old-stock-mode]').forEach((btn) => {
        btn.addEventListener('click', () => {
            const next = btn.dataset.oldStockMode === 'parts' ? 'parts' : 'devices';
            if (next === activeMode) return;
            activeMode = next;
            const url = new URL(location.href);
            url.searchParams.set('mode', activeMode);
            history.replaceState(history.state, '', url);
            syncModeUI();
            render();
        });
    });

    // Status tabs
    document.querySelectorAll('[data-old-stock-status]').forEach((button) => {
        button.addEventListener('click', () => {
            activeStatus = button.dataset.oldStockStatus;
            document.querySelectorAll('[data-old-stock-status]').forEach((tab) => {
                tab.classList.toggle('active', tab === button);
                tab.setAttribute('aria-pressed', String(tab === button));
            });
            render();
        });
    });

    // Part type quick pills
    document.querySelectorAll('[data-part-type]').forEach((pill) => {
        pill.addEventListener('click', () => {
            activePartType = pill.dataset.partType;
            document.querySelectorAll('[data-part-type]').forEach((el) => {
                el.classList.toggle('active', el === pill);
            });
            render();
        });
    });

    // History dialog
    function historyDate(value) {
        return value && value !== '0000-00-00' ? displayDate(value) : '—';
    }
    function historyDetail(row, value, extra) {
        const td = cell(row, value || '—', extra);
        if (!value) td.title = 'Not saved in earlier records';
        return td;
    }
    function showHistory(result, a) {
        const timeline = Array.isArray(result.timeline) ? result.timeline : [];
        const origin = result.purchase_origin || {};
        const current = timeline.find((period) => period.current);
        const stock = current?.employee?.kind === 'stock';
        const clearance = result.clearance || a.clearance;

        $('oldStockClearance').hidden = !clearance;
        if (clearance) {
            $('oldStockClearanceDetails').textContent = [
                clearance.history_id ? 'Record #' + clearance.history_id : '',
                clearance.received_on ? 'Received ' + historyDate(clearance.received_on) : '',
                clearance.employee?.name ? 'From ' + clearance.employee.name : '',
                clearance.employee_id ? 'ID: ' + clearance.employee_id : '',
                clearance.item_condition ? 'Condition: ' + clearance.item_condition : '',
            ].filter(Boolean).join(' · ');
        }
        $('oldStockOrigin').textContent = [origin.name, origin.emp_id ? 'ID: ' + origin.emp_id : ''].filter(Boolean).join(' · ') || 'Original beneficiary not recorded';
        $('oldStockOriginDetails').textContent = [origin.designation, origin.department, origin.section, origin.company].filter(Boolean).join(' · ');
        $('oldStockCurrent').hidden = false;

        const badge = $('oldStockCurrentBadge');
        if (stock) {
            const repair = /repair/i.test(current.employee.name || '');
            $('oldStockCurrent').dataset.state = repair ? 'repair' : 'available';
            $('oldStockCurrentTitle').textContent = 'In Old Stock In';
            $('oldStockCurrentDetail').textContent = [
                repair ? 'Awaiting repair' : (isPart(a) ? 'Ready to assign to a device' : 'Ready to assign to an employee'),
                current.from ? 'Since ' + historyDate(current.from) : '',
                current.employee.department ? 'Location: ' + current.employee.department : '',
            ].filter(Boolean).join(' · ');
            badge.textContent = repair ? 'Under Repair' : 'Available';
            badge.className = 'old-stock-state ' + (repair ? 'repair' : 'available');
        } else {
            $('oldStockCurrent').dataset.state = 'assigned';
            const employee = current?.employee || a.current || {};
            $('oldStockCurrentTitle').textContent = employee.name ? 'Assigned to ' + employee.name : 'Current user not recorded';
            $('oldStockCurrentDetail').textContent = [
                employee.emp_id ? 'ID: ' + employee.emp_id : '',
                employee.department,
                employee.section,
                current?.from ? 'Since ' + historyDate(current.from) : '',
            ].filter(Boolean).join(' · ');
            badge.textContent = current?.movement === 'return_stock_reassign' ? 'Assigned from Old Stock' : 'With employee';
            badge.className = 'old-stock-state reassigned';
        }

        const users = document.createDocumentFragment();
        let userCount = 0;
        for (const period of timeline) {
            const employee = period.employee || {};
            if (employee.kind === 'stock') continue;
            userCount++;
            const row = document.createElement('tr');
            if (period.current) row.className = 'old-stock-current-user';
            historyDetail(row, employee.name, [employee.emp_id ? 'ID: ' + employee.emp_id : '', employee.company].filter(Boolean).join(' · '));
            historyDetail(row, employee.designation, [employee.department, employee.section].filter(Boolean).join(' / '));
            historyDetail(row, historyDate(employee.date_of_joining));
            historyDetail(row, historyDate(period.from));
            historyDetail(row, period.current ? 'Still using' : historyDate(period.until));
            historyDetail(row, period.current ? 'Current user' : 'Previous user', [period.movement === 'return_stock_reassign' ? 'Assigned from Old Stock' : '', period.note].filter(Boolean).join(' · '));
            users.append(row);
        }
        if (!userCount) {
            const row = document.createElement('tr');
            historyDetail(row, 'No employee usage recorded for this item.').colSpan = 6;
            users.append(row);
        }
        $('oldStockHistory').replaceChildren(users);
        $('oldStockUserCount').textContent = userCount;

        const movements = document.createDocumentFragment();
        let movementCount = 0;
        timeline.forEach((period, index) => {
            const kind = period.employee?.kind;
            const event = period.movement;
            let title = '';
            let detail = '';
            if (kind === 'stock') {
                title = event === 'it_clearance_return' ? 'Received through IT Clearance'
                    : event === 'return_stock_release' ? 'Repair completed — ready to assign' : 'Returned to Old Stock';
                const previous = timeline.slice(0, index).reverse().find((entry) => entry.employee?.kind !== 'stock');
                detail = event === 'return_stock_release' ? 'Item marked available'
                    : previous?.employee?.name ? 'Returned by ' + previous.employee.name : 'Item received into stock';
            } else if (event === 'return_stock_reassign') {
                title = 'Assigned from Old Stock';
                detail = 'Assigned to ' + (period.employee?.name || 'employee');
            } else if (event === 'office_transfer') {
                title = 'Office transfer';
                const previous = timeline[index - 1]?.employee || {};
                detail = [previous.company, period.employee?.company].filter(Boolean).join(' → ')
                    + (period.employee?.name ? ' · To ' + period.employee.name : '');
            } else if (event === 'internal_transfer' && period.from) {
                title = 'Employee handover';
                detail = 'Assigned to ' + (period.employee?.name || 'employee');
            } else {
                return;
            }
            movementCount++;
            const entry = document.createElement('div');
            entry.className = 'old-stock-movement';
            const dot = document.createElement('span');
            dot.className = 'old-stock-movement-dot';
            dot.setAttribute('aria-hidden', 'true');
            const content = document.createElement('div');
            const heading = document.createElement('strong');
            const text = document.createElement('small');
            const date = document.createElement('time');
            heading.textContent = title;
            text.textContent = [detail, period.clearance?.history_id ? 'IT Clearance record #' + period.clearance.history_id : '', period.note].filter(Boolean).join(' · ');
            date.textContent = historyDate(period.from);
            if (period.from) date.dateTime = period.from;
            content.append(heading, text);
            entry.append(dot, content, date);
            movements.append(entry);
        });
        if (!movementCount) {
            const empty = document.createElement('p');
            empty.className = 'old-stock-no-movements';
            empty.textContent = 'No return or reassignment from Old Stock recorded.';
            movements.append(empty);
        }
        $('oldStockMovements').replaceChildren(movements);
    }

    async function view(a) {
        const token = ++viewRequest;
        $('oldStockViewAsset').textContent = [a.item, a.model, a.tag].filter(Boolean).join(' · ');
        showSpecifications(a);
        $('oldStockOrigin').textContent = '';
        $('oldStockOriginDetails').textContent = '';
        $('oldStockCurrent').hidden = true;
        $('oldStockClearance').hidden = true;
        $('oldStockHistory').replaceChildren();
        $('oldStockMovements').replaceChildren();
        $('oldStockUserCount').textContent = '';
        $('oldStockViewStatus').textContent = 'Loading history…';
        if (!dialog.open) dialog.showModal();
        try {
            const url = new URL(location.href);
            url.searchParams.set('action', 'usage');
            url.searchParams.set('asset_id', a.id);
            const response = await fetch(url, { cache: 'no-store' });
            const result = await response.json();
            if (token !== viewRequest) return;
            if (!response.ok || !result.success) throw Error(result.message || 'Unable to load history.');
            showHistory(result, a);
            $('oldStockViewStatus').textContent = '';
        } catch (e) {
            if (token === viewRequest) $('oldStockViewStatus').textContent = e.message;
        }
    }

    // Live 10-second refresh
    async function refresh() {
        if (refreshing || document.hidden || dialog.open || assignmentDialog.open || partDialog.open) return;
        refreshing = true;
        try {
            const url = new URL(location.href);
            url.searchParams.set('action', 'live');
            const response = await fetch(url, { cache: 'no-store' });
            const result = await response.json();
            if (!response.ok || !result.success || result.company !== data.company || !Array.isArray(result.rows)) throw Error();
            data = result;
            render();
            $('oldStockLive').textContent = 'Live · ' + new Date().toLocaleTimeString();
        } catch {
            $('oldStockLive').textContent = 'Refresh failed · last data shown';
        } finally {
            refreshing = false;
        }
    }

    // Dialog 1: Assign Device to Employee / Complete Repair
    const employeeId = $('oldStockEmployeeId');
    const confirmBtn = $('oldStockAssignConfirm');
    const receiverFields = { name: 'Name', designation: 'Designation', department: 'Department', section: 'Section', date_of_joining: 'JoiningDate' };
    let lookupRequest = 0;
    let lookupController;
    let lookupTimer;
    let verified = '';

    function clearReceiver() {
        lookupRequest++;
        lookupController?.abort();
        verified = '';
        for (const suffix of Object.values(receiverFields)) $('oldStockEmployee' + suffix).value = '';
        confirmBtn.disabled = $('oldStockAssignAction').value !== 'release';
        $('oldStockEmployeeStatus').textContent = 'Enter the new user’s employee ID from this office.';
    }

    function openAssignment(a, action) {
        $('oldStockAssignForm').reset();
        $('oldStockAssignMode').value = activeMode;
        $('oldStockAssignId').value = a.id;
        $('oldStockAssignVersion').value = a.version;
        $('oldStockAssignAction').value = action;
        $('oldStockAssignTitle').textContent = action === 'release' ? 'Complete repair'
            : (isPart(a) ? 'Assign component to employee' : 'Assign device from Old Stock');
        $('oldStockAssignAsset').textContent = a.item + ' · ' + a.tag;
        $('oldStockAssignOrigin').textContent = [a.purchase_origin.name, a.purchase_origin.emp_id].filter(Boolean).join(' · ') || 'Not recorded';
        $('oldStockAssignPrevious').textContent = [a.previous?.name, a.previous?.emp_id].filter(Boolean).join(' · ') || 'Not recorded';
        $('oldStockReceiver').hidden = action === 'release';
        employeeId.required = action === 'reassign';
        $('oldStockAssignDate').min = a.return?.available_on || a.return?.returned_on || '';
        confirmBtn.textContent = action === 'release' ? 'Mark available' : 'Confirm assignment';
        clearReceiver();
        assignmentDialog.showModal();
        if (action === 'reassign') employeeId.focus();
    }

    async function lookupEmployee() {
        clearReceiver();
        const id = employeeId.value.trim();
        if (!id || !assignmentDialog.open) return;
        const token = lookupRequest;
        const controller = new AbortController();
        lookupController = controller;
        const timeout = setTimeout(() => controller.abort(), 8000);
        $('oldStockEmployeeStatus').textContent = 'Finding employee…';
        try {
            const url = new URL(location.href);
            url.searchParams.set('action', 'employee_lookup');
            url.searchParams.set('employee_id', id);
            const response = await fetch(url, { cache: 'no-store', credentials: 'same-origin', signal: controller.signal });
            const result = await response.json();
            if (token !== lookupRequest || !assignmentDialog.open) return;
            if (!response.ok || !result.success) throw Error(result.message || 'Unable to find employee.');
            if (String(result.employee.emp_id) !== id) throw Error('Enter the full employee ID.');
            for (const [key, suffix] of Object.entries(receiverFields)) {
                $('oldStockEmployee' + suffix).value = result.employee[key] || (key === 'date_of_joining' ? 'Not recorded' : '');
            }
            verified = id;
            confirmBtn.disabled = false;
            $('oldStockEmployeeStatus').textContent = 'New user verified from Manage Employees.';
        } catch (e) {
            if (token === lookupRequest) {
                $('oldStockEmployeeStatus').textContent = e.name === 'AbortError' ? 'Lookup timed out. Click Find to retry.' : e.message;
            }
        } finally {
            clearTimeout(timeout);
        }
    }

    employeeId.addEventListener('input', () => { clearReceiver(); clearTimeout(lookupTimer); lookupTimer = setTimeout(lookupEmployee, 350); });
    employeeId.addEventListener('keydown', (e) => { if (e.key === 'Enter') { e.preventDefault(); clearTimeout(lookupTimer); lookupEmployee(); } });
    $('oldStockEmployeeFind').addEventListener('click', () => { clearTimeout(lookupTimer); lookupEmployee(); });
    $('oldStockAssignForm').addEventListener('submit', (e) => {
        if ($('oldStockAssignAction').value === 'reassign' && (!verified || verified !== employeeId.value.trim())) {
            e.preventDefault();
            $('oldStockEmployeeStatus').textContent = 'Verify the new employee ID before confirming.';
        }
    });
    for (const id of ['oldStockAssignClose', 'oldStockAssignCancel']) $(id).addEventListener('click', () => assignmentDialog.close());
    assignmentDialog.addEventListener('close', () => { clearTimeout(lookupTimer); clearReceiver(); });

    // Dialog 2: Assign Part / Component (RAM, SSD, HDD, etc.) to a Target Device
    const partTypeSelect = $('oldStockPartType');
    const targetInput = $('oldStockTargetDeviceSearch');
    const targetFindBtn = $('oldStockTargetDeviceFind');
    const targetClearBtn = $('oldStockTargetDeviceClear');
    const targetList = $('oldStockTargetDeviceSuggestions');
    const targetStatus = $('oldStockTargetDeviceStatus');
    const partBeforeInput = $('oldStockPartBeforeSpec');
    const partAfterInput = $('oldStockPartAfterSpec');
    const partConfirmBtn = $('oldStockPartConfirm');

    let selectedTargetDevice = null;
    let deviceSearchTimer;
    let deviceLookupReq = 0;
    let deviceLookupAbort;
    let activeDeviceIdx = -1;

    function closeDeviceSuggestions() {
        targetList.hidden = true;
        targetList.replaceChildren();
        activeDeviceIdx = -1;
        targetInput.setAttribute('aria-expanded', 'false');
        targetInput.removeAttribute('aria-activedescendant');
    }

    function updatePartConfirmState() {
        const hasTarget = Boolean(selectedTargetDevice && $('oldStockPartTargetId').value);
        const afterVal = partAfterInput.value.trim();
        const beforeVal = (selectedTargetDevice?.specs?.[partTypeSelect.value] || '').trim();
        partConfirmBtn.disabled = !hasTarget || afterVal === '' || afterVal === beforeVal;
    }

    function syncBeforeSpec() {
        if (!selectedTargetDevice) {
            partBeforeInput.value = '';
        } else {
            const currentVal = (selectedTargetDevice.specs?.[partTypeSelect.value] || '').trim();
            partBeforeInput.value = currentVal || 'Not recorded';
        }
        updatePartConfirmState();
    }

    function clearSelectedTargetDevice() {
        selectedTargetDevice = null;
        $('oldStockPartTargetId').value = '';
        $('oldStockPartTargetSummary').hidden = true;
        $('oldStockPartTargetInfo').textContent = '';
        $('oldStockPartTargetHolder').textContent = '';
        syncBeforeSpec();
    }

    function openPartAssignment(a) {
        $('oldStockAssignPartForm').reset();
        $('oldStockPartAssetId').value = a.id;
        $('oldStockPartAsset').textContent = [a.item, a.tag, a.hardware ? 'S/N: ' + a.hardware : ''].filter(Boolean).join(' · ');
        $('oldStockPartSpec').textContent = a.component_spec || a.model || a.item || 'Not recorded';
        partTypeSelect.value = a.component_type || 'other';
        $('oldStockPartDate').min = a.return?.available_on || a.return?.returned_on || '';
        targetClearBtn.hidden = true;
        closeDeviceSuggestions();
        clearSelectedTargetDevice();
        targetStatus.textContent = 'Search for the target PC, laptop, or server to install this part into.';
        partDialog.showModal();
        targetInput.focus();
    }

    function setActiveDeviceOption(index) {
        const options = [...targetList.children];
        if (!options.length) return;
        activeDeviceIdx = (index + options.length) % options.length;
        options.forEach((opt, i) => {
            const selected = i === activeDeviceIdx;
            opt.setAttribute('aria-selected', String(selected));
            if (selected) {
                targetInput.setAttribute('aria-activedescendant', opt.id);
                opt.scrollIntoView({ block: 'nearest' });
            }
        });
    }

    async function selectTargetDevice(row) {
        const label = row.tag || row.serial || row.model || ('#' + row.id);
        targetInput.value = label;
        targetClearBtn.hidden = false;
        closeDeviceSuggestions();
        targetStatus.textContent = 'Loading target device configuration…';
        const req = ++deviceLookupReq;
        try {
            const url = new URL(location.href);
            url.search = '';
            url.searchParams.set('company', data.company);
            url.searchParams.set('action', 'device_details');
            url.searchParams.set('target_asset_id', row.id);
            const response = await fetch(url, { cache: 'no-store' });
            const result = await response.json();
            if (req !== deviceLookupReq || !partDialog.open) return;
            if (!response.ok || !result.success) throw Error(result.message || 'Unable to load target device.');
            selectedTargetDevice = result.device;
            $('oldStockPartTargetId').value = String(result.device.id);
            $('oldStockPartTargetInfo').textContent = [result.device.tag, result.device.model, result.device.serial].filter(Boolean).join(' · ');
            const emp = result.device.employee || {};
            $('oldStockPartTargetHolder').textContent = [emp.holder_label, emp.emp_id ? 'ID: ' + emp.emp_id : '', emp.emp_dept].filter(Boolean).join(' · ') || 'No assigned employee recorded';
            $('oldStockPartTargetSummary').hidden = false;
            targetStatus.textContent = 'Target device verified. Enter the final specification after installing this part.';
            syncBeforeSpec();
            partAfterInput.focus();
        } catch (e) {
            if (req === deviceLookupReq) {
                clearSelectedTargetDevice();
                targetStatus.textContent = e.message;
            }
        }
    }

    function renderDeviceSuggestions(matches) {
        closeDeviceSuggestions();
        const shown = matches.slice(0, 12);
        shown.forEach((row, idx) => {
            const li = document.createElement('li');
            li.id = 'oldStockTargetDev-' + idx;
            li.setAttribute('role', 'option');
            li.setAttribute('aria-selected', 'false');
            li._row = row;

            const title = document.createElement('strong');
            title.textContent = row.tag || row.serial || row.model || ('#' + row.id);
            li.append(title);

            if (row.user) {
                const owner = document.createElement('span');
                owner.className = 'asset-search-user';
                owner.textContent = row.user;
                li.append(owner);
            }

            const detail = document.createElement('span');
            detail.textContent = [row.category, row.serial, row.model].filter((v) => v && v !== title.textContent).join(' · ');
            if (detail.textContent) li.append(detail);

            targetList.append(li);
        });
        targetList.hidden = shown.length === 0;
        targetInput.setAttribute('aria-expanded', String(!targetList.hidden));
        targetStatus.textContent = shown.length === 0
            ? 'No matching devices found in this office.'
            : `${shown.length} matching ${shown.length === 1 ? 'device' : 'devices'}. Select one below.`;
    }

    async function searchTargetDevices(autoSelectSingle = false) {
        const term = targetInput.value.trim();
        targetClearBtn.hidden = term === '';
        if (!term || !partDialog.open) {
            closeDeviceSuggestions();
            return;
        }
        const req = ++deviceLookupReq;
        deviceLookupAbort?.abort();
        const controller = new AbortController();
        deviceLookupAbort = controller;
        targetStatus.textContent = 'Finding devices…';
        try {
            const url = new URL(location.href);
            url.search = '';
            url.searchParams.set('company', data.company);
            url.searchParams.set('action', 'device_lookup');
            url.searchParams.set('q', term);
            const response = await fetch(url, { cache: 'no-store', signal: controller.signal });
            const result = await response.json();
            if (req !== deviceLookupReq || !partDialog.open) return;
            if (!response.ok || !result.success) throw Error(result.message || 'Search failed.');
            const matches = Array.isArray(result.matches) ? result.matches : [];
            if (autoSelectSingle && matches.length === 1) {
                selectTargetDevice(matches[0]);
                return;
            }
            renderDeviceSuggestions(matches);
        } catch (e) {
            if (e.name !== 'AbortError' && req === deviceLookupReq) {
                closeDeviceSuggestions();
                targetStatus.textContent = e.message;
            }
        }
    }

    targetInput.addEventListener('input', () => {
        clearSelectedTargetDevice();
        clearTimeout(deviceSearchTimer);
        const term = targetInput.value.trim();
        targetClearBtn.hidden = term === '';
        if (!term) {
            closeDeviceSuggestions();
            targetStatus.textContent = 'Search for the target PC, laptop, or server to install this part into.';
            return;
        }
        deviceSearchTimer = setTimeout(() => searchTargetDevices(false), 180);
    });

    targetInput.addEventListener('keydown', (e) => {
        if (!targetList.hidden) {
            if (e.key === 'ArrowDown') { e.preventDefault(); setActiveDeviceOption(activeDeviceIdx + 1); return; }
            if (e.key === 'ArrowUp') { e.preventDefault(); setActiveDeviceOption(activeDeviceIdx <= 0 ? targetList.children.length - 1 : activeDeviceIdx - 1); return; }
            if (e.key === 'Enter') {
                e.preventDefault();
                if (activeDeviceIdx >= 0 && targetList.children[activeDeviceIdx]?._row) {
                    selectTargetDevice(targetList.children[activeDeviceIdx]._row);
                } else if (targetList.children.length === 1 && targetList.children[0]._row) {
                    selectTargetDevice(targetList.children[0]._row);
                } else {
                    searchTargetDevices(true);
                }
                return;
            }
            if (e.key === 'Escape') { e.preventDefault(); closeDeviceSuggestions(); return; }
        } else if (e.key === 'Enter') {
            e.preventDefault();
            clearTimeout(deviceSearchTimer);
            searchTargetDevices(true);
        }
    });

    targetList.addEventListener('mousedown', (e) => {
        const option = e.target.closest('li[role="option"]');
        if (!option || !option._row) return;
        e.preventDefault();
        selectTargetDevice(option._row);
    });

    targetFindBtn.addEventListener('click', () => { clearTimeout(deviceSearchTimer); searchTargetDevices(true); });
    targetClearBtn.addEventListener('click', () => {
        targetInput.value = '';
        targetClearBtn.hidden = true;
        closeDeviceSuggestions();
        clearSelectedTargetDevice();
        targetStatus.textContent = 'Search for the target PC, laptop, or server to install this part into.';
        targetInput.focus();
    });

    partTypeSelect.addEventListener('change', syncBeforeSpec);
    partAfterInput.addEventListener('input', updatePartConfirmState);
    $('oldStockAssignPartForm').addEventListener('submit', (e) => {
        if (!selectedTargetDevice || !$('oldStockPartTargetId').value || !partAfterInput.value.trim()) {
            e.preventDefault();
            targetStatus.textContent = 'Select a target device and enter a different final specification before confirming.';
        }
    });
    for (const id of ['oldStockPartClose', 'oldStockPartCancel']) $(id).addEventListener('click', () => partDialog.close());
    partDialog.addEventListener('close', () => { clearTimeout(deviceSearchTimer); deviceLookupAbort?.abort(); closeDeviceSuggestions(); clearSelectedTargetDevice(); });

    // Global toolbar controls
    $('oldStockSearch').addEventListener('input', render);
    $('oldStockRefresh').addEventListener('click', refresh);
    $('oldStockViewClose').addEventListener('click', () => { viewRequest++; dialog.close(); });
    dialog.addEventListener('close', () => viewRequest++);
    $('oldStockCompany')?.addEventListener('change', (e) => {
        const url = new URL(location.href);
        url.search = '';
        url.searchParams.set('company', e.target.value);
        url.searchParams.set('mode', activeMode);
        location.href = url;
    });

    syncModeUI();
    render();
    const timer = setInterval(refresh, 10000);
    window.addEventListener('pagehide', () => clearInterval(timer));
})();
