// Add saved form fields missing from the category's hand-written View table.
window.applyAssetViewFields = () => {
    const table=document.querySelector('#data-table, #categoryEditTable, #serverEditTable');
    const payload=document.getElementById('assetViewSavedFields');
    const ledger=document.getElementById('assetLedgerFields');
    if(!table?.tHead?.rows[0])return;
    const header = table.tHead.rows[0];
    const rows = [...table.tBodies].flatMap(body => [...body.rows]).filter(row => !row.querySelector('[colspan]'));
    if (ledger) {
        const fields = JSON.parse(ledger.textContent);
        const editGrid = document.querySelector('[data-ledger-edit-fields]');
        if (editGrid) {
            const controls = new Map([...document.querySelectorAll('[data-ledger-edit-key]')].map(node => [node.dataset.ledgerEditKey, node]));
            for (const field of fields) {
                const control = controls.get(field.name);
                if (!control) continue;
                editGrid.append(control);
                controls.delete(field.name);
            }
            for (const control of controls.values()) {
                if (control.parentElement === editGrid) editGrid.append(control);
            }
        }
        const original = [...header.cells];
        const ordered = original.filter(cell => cell.classList.contains('actions-column'));
        for (const field of fields) {
            let cell = original.find(th => (th.dataset.assetField || th.dataset.ccCol) === field.name);
            if (cell) {
                const index = cell.cellIndex;
                rows.forEach((row, rowIndex) => {
                    const value = row.cells[index];
                    if (!value) return;
                    if (field.restricted) value.textContent = 'Restricted';
                    else if (field.values[rowIndex] && ['', '—', 'null'].includes(value.textContent.trim())) {
                        value.textContent = field.values[rowIndex];
                    }
                });
            } else {
                cell = document.createElement('th');
                cell.scope = 'col';
                cell.dataset.assetField = field.name;
                header.append(cell);
                rows.forEach((row, index) => {
                    const value = row.insertCell();
                    value.textContent = field.restricted ? 'Restricted' : field.values[index] ?? '';
                });
            }
            cell.textContent = field.label;
            cell.style.textTransform = 'none';
            cell.removeAttribute('data-cc-after');
            ordered.push(cell);
        }
        ordered.push(...original.filter(cell => !ordered.includes(cell)));
        const indices = ordered.map(cell => cell.cellIndex);
        const originalCount = header.cells.length;
        header.append(...ordered);
        for (const row of rows) {
            if (row.cells.length !== originalCount) continue;
            const cells = [...row.cells];
            row.append(...indices.map(index => cells[index]));
        }
        for (const row of [...table.tBodies].flatMap(body => [...body.rows])) {
            if (row.cells.length === 1 && row.cells[0].hasAttribute('colspan')) row.cells[0].colSpan = ordered.length;
        }
    }
    if(!table?.tHead?.rows[0]||!payload)return;
    const normalize=text=>text.toLowerCase().replace(/[^a-z0-9]/g,'').replace(/number/g,'no');
    const headings=new Set([...table.tHead.rows[0].cells].map(cell=>normalize(cell.textContent)));
    const aliases={prd_serial_number:['PRD Serial No'],purbani_serial_number:['Purbani Serial No'],existing_section:["Existing User's Section"],existing_company:["Existing User's Company"],existing_dept:['Existing Dept',"Existing User's Dept."],existing_user_designation:['User Designation','Existing User Designation'],purchase_from_vendor:['Purchase From','Purchase From Vendor'],user_designation:['User Designation']};
    for(const field of JSON.parse(payload.textContent)){
        if ([...header.cells].some(cell => (cell.dataset.assetField || cell.dataset.ccCol) === field.name)) continue;
        if([field.label,field.name,...(aliases[field.name]||[])].some(label=>headings.has(normalize(label))))continue;
        if(field.values.length!==rows.length)continue;
        const th=document.createElement('th');th.textContent=field.label;th.dataset.savedField=field.name;table.tHead.rows[0].append(th);
        rows.forEach((row,i)=>{const td=document.createElement('td');td.textContent=field.values[i];td.dataset.savedField=field.name;row.append(td);});
        headings.add(normalize(field.label));
    }
};
window.applyAssetViewFields();
