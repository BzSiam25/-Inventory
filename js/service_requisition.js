(() => {
    'use strict';
    const form = document.getElementById('serviceRequestForm');
    if (!form) return;
    const list = document.getElementById('serviceItems');
    const company = document.getElementById('serviceCompany');
    const message = document.getElementById('serviceLookupMessage');
    let nextIndex = 0;
    let previousCompany = company.value;

    async function lookup(kind, query) {
        const url = new URL('service_requisition.php', window.location.href);
        url.searchParams.set('lookup', kind);
        url.searchParams.set('company', company.value);
        url.searchParams.set('q', query);
        const response = await fetch(url, {credentials:'same-origin', cache:'no-store'});
        const data = await response.json();
        if (!response.ok || !data.success) throw new Error(data.message || 'Could not load records.');
        return data;
    }

    function refresh() {
        [...list.children].forEach((card, index) => {
            card.querySelector('h3').textContent = 'Item ' + (index + 1);
            card.querySelector('[data-remove]').disabled = list.children.length === 1;
        });
        form.querySelectorAll('input:not([type="hidden"]),textarea,select').forEach(input => {
            input.classList.toggle('service-filled', input.value.trim() !== '');
        });
    }

    function addItem(item = {}) {
        if (list.children.length >= 50) { message.textContent = 'Maximum 50 service items per request.'; return; }
        const index = nextIndex++;
        const card = document.createElement('article');
        card.className = 'service-item';
        card.innerHTML = '<header><h3></h3><button type="button" class="btn btn-sm btn-outline-danger" data-remove>Remove</button></header>' +
            '<div class="service-asset-search"><label>Find device by name, asset tag or serial<input type="search" data-search placeholder="Search this company’s devices"></label><button type="button" class="btn btn-sm btn-outline-primary" data-find>Find Device</button><button type="button" class="btn btn-sm btn-outline-secondary" data-manual>Enter Manually</button></div>' +
            '<select data-results aria-label="Choose device" hidden></select><p class="service-hint" data-asset-message role="status"></p><div class="service-fields" data-fields></div>';
        const fields = card.querySelector('[data-fields]');
        let fieldHost = fields;
        function field(key, title, type = 'text', required = false, max = 255) {
            const label = document.createElement('label');
            label.className = 'service-field-' + key;
            label.textContent = title + (required ? ' *' : '');
            const input = document.createElement(type === 'textarea' ? 'textarea' : type === 'select' ? 'select' : 'input');
            input.name = `items[${index}][${key}]`;
            if (input.tagName === 'INPUT') input.type = type;
            input.required = required;
            if (type === 'text' || type === 'textarea') input.maxLength = max;
            label.append(input); fieldHost.append(label);
            return input;
        }
        const assetId = document.createElement('input');
        assetId.type = 'hidden'; assetId.name = `items[${index}][asset_id]`; assetId.value = item.asset_id || '0'; fields.append(assetId);
        const itemId = document.createElement('input'); itemId.type='hidden'; itemId.name=`items[${index}][id]`; itemId.value=item.id||'0'; fields.append(itemId);
        const name = field('item_name', 'Device / Service item', 'text', true);
        name.value = item.item_name || ''; name.placeholder = 'Select an assigned device or enter an item';
        const quantity = field('quantity', 'Quantity', 'number', true);
        quantity.min = '1'; quantity.max = '100000'; quantity.step = '1'; quantity.value = item.quantity || 1;
        const ownerPanel = document.createElement('section');
        ownerPanel.className = 'service-device-user';
        const ownerTitle = document.createElement('h4'); ownerTitle.textContent = 'Device User / Beneficiary';
        const ownerHint = document.createElement('p'); ownerHint.className = 'service-hint';
        ownerHint.textContent = 'Enter the employee ID to load their assigned devices. Choose the device you want to service.';
        const ownerGrid = document.createElement('div'); ownerGrid.className = 'service-owner-fields';
        ownerPanel.append(ownerTitle, ownerHint, ownerGrid); fields.append(ownerPanel); fieldHost = ownerGrid;
        const beneficiaryId = field('beneficiary_emp_id', 'Device user employee ID', 'text', false, 50);
        beneficiaryId.value = item.beneficiary_emp_id || '';
        const user = field('user_required_for', 'Device user name / Required for', 'text', true, 500);
        user.value = item.user_required_for || '';
        const ownerDesignation = field('beneficiary_designation', 'Designation', 'text', false, 150);
        const ownerDepartment = field('beneficiary_department', 'Department', 'text', false, 150);
        const ownerSection = field('beneficiary_section', 'Section', 'text', false, 150);
        ownerDesignation.value = item.beneficiary_designation || '';
        ownerDepartment.value = item.beneficiary_department || '';
        ownerSection.value = item.beneficiary_section || '';
        const ownerStatus = document.createElement('p'); ownerStatus.className = 'service-hint'; ownerStatus.setAttribute('role','status'); ownerPanel.append(ownerStatus);
        const assignedDevicePicker = document.createElement('div');
        assignedDevicePicker.className = 'service-assigned-picker';
        assignedDevicePicker.hidden = true;
        const assignedDeviceLabel = document.createElement('label');
        assignedDeviceLabel.textContent = 'Choose an assigned device';
        const assignedDeviceSelect = document.createElement('select');
        assignedDeviceSelect.className = 'form-select';
        assignedDeviceSelect.setAttribute('data-assigned-devices', '');
        assignedDeviceSelect.append(new Option('Enter an employee ID to load devices', ''));
        assignedDeviceLabel.append(assignedDeviceSelect);
        assignedDevicePicker.append(assignedDeviceLabel);
        const assignedDeviceDetails = document.createElement('div');
        assignedDeviceDetails.className = 'service-assigned-details';
        assignedDeviceDetails.hidden = true;
        assignedDeviceDetails.setAttribute('role', 'status');
        ownerPanel.append(assignedDevicePicker, assignedDeviceDetails);
        const ownerFind = document.createElement('button'); ownerFind.type = 'button'; ownerFind.className = 'btn btn-sm btn-outline-primary'; ownerFind.textContent = 'Find User';
        const ownerIdWrap = document.createElement('div'); ownerIdWrap.className = 'service-inline';
        beneficiaryId.parentElement.append(ownerIdWrap); ownerIdWrap.append(beneficiaryId, ownerFind);
        fieldHost = fields;
        const ownerFields = [user, ownerDesignation, ownerDepartment, ownerSection];
        let assignedAssets = [];
        let linkedAssetLabel = '';
        function describeAsset(asset) {
            return [asset.item_name, asset.brand_model, asset.category_display, asset.purbani_serial_number && `Tag ${asset.purbani_serial_number}`, asset.prd_serial_number && `S/N ${asset.prd_serial_number}`].filter(Boolean).join(' · ');
        }
        function updateAssignedAssets(assets) {
            assignedAssets = assets;
            assignedDeviceSelect.replaceChildren(new Option(assets.length ? 'Select a device assigned to this employee' : 'No active assigned devices found', ''));
            assets.forEach(asset => assignedDeviceSelect.add(new Option(describeAsset(asset), asset.id)));
            assignedDevicePicker.hidden = assets.length === 0;
            assignedDeviceDetails.hidden = true;
            assignedDeviceDetails.replaceChildren();
            const currentAsset = assets.find(asset => String(asset.id) === String(assetId.value));
            if (currentAsset) {
                assignedDeviceSelect.value = String(currentAsset.id);
                showAssignedAsset(currentAsset);
            }
        }
        function showAssignedAsset(asset) {
            assignedDeviceDetails.replaceChildren();
            if (!asset) {
                assignedDeviceDetails.hidden = true;
                return;
            }
            const title = document.createElement('strong');
            title.textContent = [asset.item_name, asset.brand_model].filter(Boolean).join(' ');
            const detail = document.createElement('span');
            detail.textContent = [
                asset.category_display && `Category: ${asset.category_display}`,
                asset.purbani_serial_number && `Asset tag: ${asset.purbani_serial_number}`,
                asset.prd_serial_number && `Serial: ${asset.prd_serial_number}`,
                asset.present_condition && `Condition: ${asset.present_condition}`
            ].filter(Boolean).join(' · ');
            assignedDeviceDetails.append(title, detail);
            assignedDeviceDetails.hidden = false;
        }
        let ownerTimer;
        let ownerLookup = 0;
        async function loadOwner() {
            clearTimeout(ownerTimer);
            const request = ++ownerLookup; const id = beneficiaryId.value.trim(); const selectedCompany = company.value;
            if (!id) { ownerFind.disabled = false; ownerStatus.textContent = ''; updateAssignedAssets([]); return; }
            ownerFind.disabled = true; ownerStatus.textContent = 'Looking up device user…';
            try {
                const data = await lookup('employee_assets', id);
                if (request !== ownerLookup || beneficiaryId.value.trim() !== id || company.value !== selectedCompany || !card.isConnected) return;
                user.value = data.employee.name || '';
                ownerDesignation.value = data.employee.designation || '';
                ownerDepartment.value = data.employee.department || '';
                ownerSection.value = data.employee.section || '';
                updateAssignedAssets(data.assets || []);
                ownerStatus.textContent = assignedAssets.length
                    ? 'Device user details loaded. Choose one of their assigned devices below.'
                    : 'Device user details loaded. No active assigned devices were found in this company.';
                refresh();
            } catch (error) {
                if (request === ownerLookup && company.value === selectedCompany && card.isConnected) {
                    updateAssignedAssets([]);
                    ownerStatus.textContent = error.message;
                }
            } finally { if (request === ownerLookup) ownerFind.disabled = false; }
        }
        ownerFields.forEach(input => input.addEventListener('input', () => { ++ownerLookup; ownerFind.disabled = false; }));
        beneficiaryId.addEventListener('input', () => {
            ++ownerLookup; clearTimeout(ownerTimer); ownerFields.forEach(input => { input.value = ''; });
            if (Number(assetId.value)) {
                if (linkedAssetLabel && name.value === linkedAssetLabel) name.value = '';
                assetId.value = '0'; quantity.readOnly = false; linkedAssetLabel = '';
            }
            updateAssignedAssets([]);
            ownerFind.disabled = false; ownerStatus.textContent = ''; refresh();
            if (beneficiaryId.value.trim()) ownerTimer = setTimeout(loadOwner,350);
        });
        beneficiaryId.addEventListener('change',loadOwner);
        beneficiaryId.addEventListener('keydown',event=>{if(event.key==='Enter'){event.preventDefault();loadOwner();}});
        ownerFind.addEventListener('click',loadOwner);
        assignedDeviceSelect.addEventListener('change', () => {
            const asset = assignedAssets.find(candidate => String(candidate.id) === assignedDeviceSelect.value);
            if (!asset) {
                showAssignedAsset(null);
                return;
            }
            assetId.value = asset.id;
            quantity.value = 1;
            quantity.readOnly = true;
            linkedAssetLabel = [asset.item_name, asset.brand_model].filter(Boolean).join(' ');
            name.value = linkedAssetLabel;
            hint.textContent = 'Selected assigned device. Describe the service needed in Purpose / Reason.';
            showAssignedAsset(asset);
            refresh();
        });
        const reason = field('purpose_reason', 'Purpose / Reason', 'textarea', true, 5000);
        reason.value = item.purpose_reason || ''; reason.rows = 2; reason.parentElement.classList.add('service-wide');
        const status = field('request_status', 'New / Replacement', 'select', true);
        ['New', 'Replacement'].forEach(value => status.add(new Option(value, value)));
        status.value = item.request_status || 'Replacement';
        const hint = card.querySelector('[data-asset-message]');
        const results = card.querySelector('[data-results]');
        let assets = [];
        if (Number(item.asset_id)) {
            quantity.value = 1; quantity.readOnly = true;
            hint.textContent = [item.asset_name, item.purbani_serial, item.hardware_serial].filter(Boolean).join(' · ');
        }
        card.querySelector('[data-find]').addEventListener('click', async event => {
            event.target.disabled = true;
            const selectedCompany = company.value;
            try {
                const data = await lookup('assets', card.querySelector('[data-search]').value);
                if (selectedCompany !== company.value || !card.isConnected) return;
                assets = data.assets;
                results.replaceChildren(new Option('Select a device', ''));
                assets.forEach(asset => results.add(new Option(describeAsset(asset), asset.id)));
                results.hidden = !assets.length;
                hint.textContent = assets.length ? 'Select the device below. Its details will be added; describe the service in Purpose / Reason.' : 'No matching devices. You can enter this service item manually.';
            } catch (error) { hint.textContent = error.message; }
            finally { event.target.disabled = false; }
        });
        results.addEventListener('change', () => {
            const asset = assets.find(asset => String(asset.id) === results.value);
            if (!asset) return;
            assignedDeviceSelect.value = '';
            showAssignedAsset(null);
            assetId.value = asset.id; quantity.value = 1; quantity.readOnly = true;
            linkedAssetLabel = [asset.item_name, asset.brand_model].filter(Boolean).join(' ');
            name.value = [asset.item_name, asset.brand_model].filter(Boolean).join(' ');
            beneficiaryId.value = asset.emp_id || '';
            ++ownerLookup; clearTimeout(ownerTimer); ownerFields.forEach(input=>{input.value='';}); ownerStatus.textContent='';
            user.value = asset.employee_name || '';
            if (beneficiaryId.value.trim()) loadOwner();
            hint.textContent = 'Selected device · ' + describeAsset(asset);
            refresh();
        });
        card.querySelector('[data-manual]').addEventListener('click', () => {
            assetId.value = '0'; quantity.readOnly = false; results.hidden = true;
            hint.textContent = 'Manual item. Enter the service, quantity and user details.';
        });
        card.querySelector('[data-remove]').addEventListener('click', () => { if (list.children.length > 1) { card.remove(); refresh(); } });
        list.append(card); refresh();
        if (beneficiaryId.value.trim()) loadOwner();
    }

    document.getElementById('serviceAddItem').addEventListener('click', () => addItem());
    const requesterId = form.elements.emp_id;
    const findEmployee = document.getElementById('serviceFindEmployee');
    const requesterFields = ['requested_by','designation','department','section','emp_join_date'];
    let requesterTimer;
    let requesterLookup = 0;

    function clearRequesterDetails() {
        requesterFields.forEach(key => { form.elements[key].value = ''; });
        refresh();
    }

    async function loadRequesterDetails() {
        clearTimeout(requesterTimer);
        const request = ++requesterLookup;
        const id = requesterId.value.trim();
        const selectedCompany = company.value;
        if (!id) { findEmployee.disabled = false; message.textContent = ''; return; }
        findEmployee.disabled = true;
        message.textContent = 'Looking up employee…';
        try {
            const data = await lookup('employee', id);
            if (request !== requesterLookup || requesterId.value.trim() !== id || company.value !== selectedCompany) return;
            const employee = data.employee;
            for (const [key, value] of Object.entries({requested_by:employee.name, designation:employee.designation, department:employee.department, section:employee.section, emp_join_date:employee.date_of_joining})) {
                form.elements[key].value = value || '';
            }
            message.textContent = 'Requester details loaded.';
            refresh();
        } catch (error) {
            if (request === requesterLookup && requesterId.value.trim() === id && company.value === selectedCompany) message.textContent = error.message;
        } finally {
            if (request === requesterLookup) findEmployee.disabled = false;
        }
    }

    requesterId.addEventListener('input', () => {
        ++requesterLookup;
        clearTimeout(requesterTimer);
        clearRequesterDetails();
        findEmployee.disabled = false;
        message.textContent = '';
        if (requesterId.value.trim()) requesterTimer = setTimeout(loadRequesterDetails, 350);
    });
    requesterId.addEventListener('change', loadRequesterDetails);
    requesterId.addEventListener('keydown', event => {
        if (event.key === 'Enter') { event.preventDefault(); loadRequesterDetails(); }
    });
    findEmployee.addEventListener('click', loadRequesterDetails);
    company.addEventListener('change', () => {
        const hasItems = [...list.querySelectorAll('[name$="[item_name]"],[name$="[purpose_reason]"]')].some(input => input.value.trim() !== '');
        if (hasItems && !window.confirm('Changing company clears the current service items. Continue?')) {
            company.value = previousCompany;
            return;
        }
        previousCompany = company.value;
        list.replaceChildren(); addItem(); message.textContent = 'Company changed. Select this company’s devices and requester.';
        clearRequesterDetails();
        loadRequesterDetails();
    });
    const type = document.getElementById('serviceRequiredType');
    function showOtherType() { const label = document.getElementById('serviceOtherType'); label.hidden = type.value !== 'Others'; label.querySelector('input').required = !label.hidden; }
    type.addEventListener('change', showOtherType); showOtherType();
    form.addEventListener('input', refresh); form.addEventListener('change', refresh);
    form.addEventListener('submit', event => {
        if (!form.reportValidity()) { event.preventDefault(); return; }
        const assets = [...list.querySelectorAll('[name$="[asset_id]"]')].map(input => input.value).filter(id => id !== '0');
        if (new Set(assets).size !== assets.length) { event.preventDefault(); message.textContent = 'The same device can only be selected once.'; return; }
        form.querySelector('button[type="submit"]').disabled = true;
    });
    const initial = JSON.parse(document.getElementById('serviceInitialItems').textContent);
    if (initial.length) initial.forEach(addItem); else addItem();
    if (!form.elements.requisition_id.value && requesterId.value.trim() && !form.elements.department.value.trim()) loadRequesterDetails();
})();
