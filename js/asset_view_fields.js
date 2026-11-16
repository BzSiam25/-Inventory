// Add saved form fields missing from the category's hand-written View table.
(() => {
    const table=document.getElementById('data-table'), payload=document.getElementById('assetViewSavedFields');
    if(!table?.tHead?.rows[0]||!payload)return;
    const normalize=text=>text.toLowerCase().replace(/[^a-z0-9]/g,'').replace(/number/g,'no');
    const headings=new Set([...table.tHead.rows[0].cells].map(cell=>normalize(cell.textContent)));
    const rows=[...table.tBodies].flatMap(body=>[...body.rows]).filter(row=>!row.querySelector('[colspan]'));
    const aliases={prd_serial_number:['PRD Serial No'],purbani_serial_number:['Purbani Serial No'],existing_section:["Existing User's Section"],existing_company:["Existing User's Company"],existing_dept:['Existing Dept',"Existing User's Dept."],existing_user_designation:['User Designation','Existing User Designation'],purchase_from_vendor:['Purchase From','Purchase From Vendor'],user_designation:['User Designation']};
    for(const field of JSON.parse(payload.textContent)){
        if([field.label,field.name,...(aliases[field.name]||[])].some(label=>headings.has(normalize(label))))continue;
        if(field.values.length!==rows.length)continue;
        const th=document.createElement('th');th.textContent=field.label;th.dataset.savedField=field.name;table.tHead.rows[0].append(th);
        rows.forEach((row,i)=>{const td=document.createElement('td');td.textContent=field.values[i];td.dataset.savedField=field.name;row.append(td);});
        headings.add(normalize(field.label));
    }
})();
