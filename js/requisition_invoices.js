(()=>{'use strict';let data=null;
const field=(tag,text)=>{const el=document.createElement(tag);if(text)el.textContent=text;return el;};
const form=()=>document.getElementById('receiveItemForm');
function choices(item){return (data?.invoices||[]).filter(i=>Number(i.items[item]?.remaining)>0);}
function fill(select,item,selected){select.replaceChildren(new Option('Select an invoice for this product',''));for(const invoice of choices(item))select.add(new Option(`${invoice.vendor_name} / ${invoice.invoice_no} — ${invoice.items[item].remaining} left`,invoice.id));if(selected)select.value=selected;else if(select.options.length===2)select.selectedIndex=1;}
function autofill(select){const invoice=data.invoices.find(i=>String(i.id)===select.value);const label=select.closest('label');if(label){let hint=label.querySelector('[data-invoice-hint]');if(!hint){hint=field('small');hint.dataset.invoiceHint='1';label.append(hint);}hint.textContent=invoice?`Using ${invoice.vendor_name} / ${invoice.invoice_no} — document saved.`:'Add this product to a shop invoice using Add invoice.';}if(!invoice)return;const scope=select.closest('.vendor-split-row')||form();for(const [name,value] of [['purchase_from',invoice.vendor_name],['challan_no',invoice.invoice_no],['vendor',invoice.vendor_name],['invoice',invoice.invoice_no]]){const input=scope.querySelector(`[name="${name}"]`)||scope.querySelector(`[name$="[${name}]"]`);if(input){input.value=value;input.dispatchEvent(new Event('input',{bubbles:true}));}}restoreReceiptDetails(select);}
function restoreReceiptDetails(select){
 const invoice=data.invoices.find(i=>String(i.id)===select.value);if(!invoice)return;
 const item=select.name.match(/\[(\d+)\]/)?.[1];const last=invoice.items[item]?.last_receipt;
 const scope=select.closest('.vendor-split-row')||form();
 if(last){const price=scope.querySelector(`[name="unit_price[${item}]"]`)||scope.querySelector('[name$="[unit_price]"]');if(price&&(price.value===''||price.value===price.dataset.invoiceAutoPrice)){price.value=last.unit_price;price.dataset.invoiceAutoPrice=price.value;price.dispatchEvent(new Event('input',{bubbles:true}));}
 const branch=form().querySelector('[name="company_code"]');if(branch&&[...branch.options].some(o=>o.value===last.company_code))branch.value=last.company_code;}
 const comments=form().querySelector('[name="comments"]');if(last&&comments&&!comments.value.trim()){comments.value='Remaining delivery against invoice '+invoice.invoice_no;comments.dispatchEvent(new Event('input',{bubbles:true}));}
}
function openInvoiceEditor(itemId){
 const editor=document.querySelector('#riInvoiceManager details');if(!editor)return;
 editor.open=true;
 if(itemId){editor.querySelectorAll('[data-item]').forEach(check=>{check.checked=!check.disabled&&String(check.dataset.item)===String(itemId);check.dispatchEvent(new Event('change'));});}
 editor.scrollIntoView({behavior:'smooth',block:'nearest'});
 editor.querySelector('input[type="text"]')?.focus({preventScroll:true});
}
function itemSelectors(){
 for(const input of form().querySelectorAll('input[name^="receiving_now["]')){
  const item=input.name.match(/\[(\d+)\]/)?.[1];if(!item||input.type==='hidden')continue;
  let select=form().querySelector(`[name="invoice_ids[${item}]"]`);
  if(!select){const label=field('label','Invoice for this product');label.className='ri-item-invoice';select=field('select');select.name=`invoice_ids[${item}]`;select.className='form-select form-select-sm';label.append(select);input.closest('tr').cells[0].append(label);select.addEventListener('change',()=>autofill(select));const add=field('button','+ Add invoice');add.type='button';add.className='ri-add-product';add.addEventListener('click',()=>openInvoiceEditor(item));label.append(add);}
  fill(select,item,select.value);autofill(select);
 }
}
function renderList(){
 const host=document.getElementById('riInvoiceList');host.replaceChildren();
 for(const invoice of data.invoices){
  const box=field('div');box.className='ri-saved';box.append(field('strong',`${invoice.vendor_name} / ${invoice.invoice_no}`));
  const remove=field('button','Delete invoice');remove.type='button';remove.className='ri-delete-invoice btn btn-sm btn-outline-danger';
  const used=Object.values(invoice.items).some(item=>Number(item.received)>0);
  remove.disabled=used;remove.title=used?'Received products are linked to this invoice.':'Delete this unused invoice';
  const deleteStatus=field('small');deleteStatus.setAttribute('role','status');
  remove.addEventListener('click',async()=>{
   if(remove.disabled||!window.confirm(`Delete invoice ${invoice.invoice_no} from ${invoice.vendor_name}? Its product quantities will be available for another invoice.`))return;
   const context=data;remove.disabled=true;deleteStatus.textContent='';
   try{
    const body=new FormData();body.set('mode','delete');body.set('csrf',data.invoice_csrf);body.set('requisition_id',data.requisition.requisition_id);body.set('invoice_id',invoice.id);
    const response=await fetch('requisition_invoice_save.php',{method:'POST',body,credentials:'same-origin'});
    const result=await response.json();if(!response.ok||!result.success)throw Error(result.message||'Invoice could not be deleted.');if(data!==context)return;
    data.invoices=result.invoices;renderList();itemSelectors();
    form().querySelectorAll('[data-invoice-selection]').forEach(select=>{fill(select,select.name.match(/\[(\d+)\]/)[1],select.value);autofill(select);});
    document.querySelectorAll('#riInvoiceManager [data-item]').forEach(check=>{
     const item=data.items.find(item=>String(item.id)===check.dataset.item);
     const reserved=data.invoices.reduce((total,invoice)=>total+Number(invoice.items[item.id]?.quantity||0),0);
     const remaining=Math.max(0,Number(item.requested_qty||item.quantity)-reserved);
     check.disabled=remaining===0;const quantity=check.parentElement.querySelector('[type="number"]');quantity.max=remaining;quantity.value=Math.max(1,remaining);quantity.disabled=!check.checked;
    });
    document.querySelector('#riInvoiceManager > [role="status"]').textContent='Invoice deleted. You can add a replacement invoice for these products.';
   }catch(error){deleteStatus.textContent=error.message;}finally{remove.disabled=used;}
  });box.append(remove,deleteStatus);
  const parts=[];
  for(const item of data.items){
   const covered=invoice.items[item.id];if(!covered)continue;
   parts.push(`${item.item_name}: ${covered.received}/${covered.quantity} received, ${covered.remaining} invoice balance`);
   const requested=Number(item.requested_qty||item.quantity)||0;
   const total=Number(covered.total_covered??covered.quantity);
   const remainingDue=Number(item.due_qty??Math.max(0,requested-Number(item.received_qty||0)));
   const additional=Math.min(remainingDue,Math.max(0,requested-total));
   if(Number(covered.remaining)===0&&additional>0){
    const button=field('button',`Use same invoice for remaining ${additional} ${item.item_name}`);button.type='button';button.className='btn btn-sm btn-outline-primary ri-reuse';
    const status=field('small');status.setAttribute('role','status');
    button.addEventListener('click',async()=>{
     if(button.disabled)return;const context=data;button.disabled=true;status.textContent='';
     try{
      const body=new FormData();for(const [key,value] of Object.entries({mode:'reuse_remaining',csrf:data.invoice_csrf,requisition_id:data.requisition.requisition_id,invoice_id:invoice.id,item_id:item.id,additional_qty:additional,expected_quantity:covered.quantity}))body.set(key,value);
      const response=await fetch('requisition_invoice_save.php',{method:'POST',body,credentials:'same-origin'});const result=await response.json();if(!response.ok||!result.success)throw Error(result.message||'Could not reuse invoice.');if(data!==context)return;
      data.invoices=result.invoices;renderList();itemSelectors();form().querySelectorAll('[data-invoice-selection]').forEach(s=>{fill(s,s.name.match(/\[(\d+)\]/)[1],s.value);autofill(s);});
      const details=document.querySelector('#riInvoiceManager details');if(details)details.open=false;
      const message=document.querySelector('#riInvoiceManager > [role="status"]');if(message)message.textContent='Previous invoice, document and receipt details restored. Check the new delivery date and serial, then confirm receiving.';
     }catch(error){status.textContent=error.message;}finally{button.disabled=false;}
    });box.append(button,status);
   }
  }
  box.append(field('small',parts.join(' · ')));
  for(const doc of invoice.documents){const link=field('a','View invoice');link.href=doc.payment_slip_path;link.target='_blank';link.rel='noopener';box.append(link);}host.append(box);
 }
 if(!data.invoices.length)host.textContent='No saved invoices yet. Add an invoice below.';
}
function enhanceSplits(){if(!data)return;for(const row of form().querySelectorAll('.vendor-split-row')){
 if(row.querySelector('[data-invoice-selection]'))continue;
 const vendor=row.querySelector('[name$="[vendor]"]');const match=vendor?.name.match(/^vendor_lines\[(\d+)\]\[([^\]]+)\]/);if(!match)continue;
 const label=field('label','Use saved invoice');const select=field('select');select.dataset.invoiceSelection='1';select.name=`vendor_lines[${match[1]}][${match[2]}][invoice_id]`;select.className='form-select form-select-sm';fill(select,match[1],form().querySelector(`[name="invoice_ids[${match[1]}]"]`)?.value);label.append(select);row.append(label);select.addEventListener('change',()=>autofill(select));autofill(select);
}}
window.requisitionInvoicesCoverReceiving=()=>{
 if(!data)return false;let active=false;
 for(const input of form().querySelectorAll('input[name^="receiving_now["]')){if(Number(input.value)<=0)continue;active=true;const id=input.name.match(/\[(\d+)\]/)?.[1];const splits=form().querySelectorAll(`[name^="vendor_lines[${id}]"][name$="[invoice_id]"]`);if(splits.length){if([...splits].some(s=>!s.value))return false;}else if(!form().querySelector(`[name="invoice_ids[${id}]"]`)?.value)return false;}
 return active;
};
window.addEventListener('requisition-receive-rendered',event=>{
 data=event.detail;data.invoices||=[];const f=form();f.querySelector('#riInvoiceManager')?.remove();
 let token=f.querySelector('[name="invoice_csrf"]');if(!token){token=field('input');token.type='hidden';token.name='invoice_csrf';f.append(token);}token.value=data.invoice_csrf;
 const section=field('section');section.id='riInvoiceManager';section.className='ri-manager';
 section.append(field('h3','1. Add shop invoices'),field('p','Upload each shop invoice here and select its products. One invoice can cover several products. Enter the full invoice quantity, including units arriving later.'));
 const addInvoice=field('button','+ Add another shop invoice');addInvoice.type='button';addInvoice.className='btn btn-sm btn-primary ri-add-invoice';addInvoice.addEventListener('click',()=>openInvoiceEditor());section.append(addInvoice);
 for(const name of ['challan_no','purchase_from']){const reference=f.querySelector(`[name="${name}"]`);if(reference){reference.required=false;const group=reference.closest('.col-md-3, .col-md-4');if(group)group.hidden=true;}}
 const legacyUpload=f.querySelector('#recv_payment_slip_file');if(legacyUpload){legacyUpload.disabled=true;legacyUpload.closest('.col-md-6').hidden=true;}
 f.querySelector('#riReceiveHeading')?.remove();const receivingHeading=field('h3','2. Receive delivered products');receivingHeading.id='riReceiveHeading';receivingHeading.className='ri-receive-heading';receivingHeading.append(field('small','Choose an invoice beside each product. Enter only the quantity received today. Use 0 for products arriving later.'));f.querySelector('#recv_items_tbody')?.closest('.table-responsive')?.before(receivingHeading);
 const list=field('div');list.id='riInvoiceList';section.append(list);
 const details=field('details');details.append(field('summary','Invoice details and product quantities'));
 const fields=field('div');fields.className='ri-fields';const inputs={};
 for(const [key,title,type] of [['vendor','Supplier / vendor','text'],['invoice_no','Invoice number','text'],['invoice_date','Invoice date','date']]){const label=field('label',title);const input=field('input');input.type=type;input.className='form-control form-control-sm';input.maxLength=255;if(type==='date')input.value=f.querySelector('[name="sr_date"]')?.value||new Date().toLocaleDateString('en-CA');label.append(input);fields.append(label);inputs[key]=input;}
 const uploadLabel=field('label','Upload invoice (once)');const upload=field('input');upload.type='file';upload.multiple=true;upload.accept='.pdf,.jpg,.jpeg,.png,.webp';upload.className='form-control form-control-sm';uploadLabel.append(upload);fields.append(uploadLabel);
 const existingLabel=field('label','Or use an earlier uploaded document');const existing=field('select');existing.className='form-select form-select-sm';existing.add(new Option('Choose an earlier document',''));for(const doc of data.existing_documents||[])existing.add(new Option(doc.file_name||doc.document_type,doc.file_path));existingLabel.append(existing);fields.append(existingLabel);details.append(fields);
 const coverage=field('div');coverage.className='ri-coverage';coverage.append(field('strong','Select every product on this invoice, including items arriving later.'));
 for(const item of data.items){const label=field('label');const check=field('input');check.type='checkbox';check.dataset.item=item.id;const qty=field('input');qty.type='number';qty.min='1';const requested=Number(item.requested_qty||item.quantity)||0;const reserved=(data.invoices||[]).reduce((total,invoice)=>total+Number(invoice.items[item.id]?.quantity||0),0);qty.max=Math.max(0,requested-reserved);qty.value=Math.max(1,requested-reserved);check.disabled=requested<=reserved;qty.disabled=true;qty.className='form-control form-control-sm';check.addEventListener('change',()=>qty.disabled=!check.checked);label.append(check,field('span',`${item.item_name} ${item.specification||''}`),qty);coverage.append(label);}details.append(coverage);
 const message=field('p');message.setAttribute('role','status');const save=field('button','Save invoice');save.type='button';save.className='btn btn-sm btn-primary';
 save.addEventListener('click',async()=>{if(save.disabled)return;const context=data;message.textContent='';const body=new FormData();body.set('csrf',data.invoice_csrf);body.set('requisition_id',data.requisition.requisition_id);for(const [key,input] of Object.entries(inputs))body.set(key,input.value);for(const file of upload.files)body.append('documents[]',file);body.set('existing_document',existing.value);for(const check of coverage.querySelectorAll('[data-item]:checked'))body.set(`coverage[${check.dataset.item}]`,check.parentElement.querySelector('[type="number"]').value);save.disabled=true;try{const response=await fetch('requisition_invoice_save.php',{method:'POST',body,credentials:'same-origin'});const result=await response.json();if(!response.ok||!result.success)throw Error(result.message||'Invoice could not be saved.');if(data!==context)return;data.invoices=result.invoices;renderList();itemSelectors();form().querySelectorAll('[data-invoice-selection]').forEach(s=>{const id=s.name.match(/\[(\d+)\]/)[1];fill(s,id,s.value);autofill(s);});details.open=false;upload.value='';existing.value='';inputs.vendor.value='';inputs.invoice_no.value='';coverage.querySelectorAll('[data-item]').forEach(c=>{c.checked=false;c.parentElement.querySelector('[type="number"]').disabled=true;});coverage.querySelectorAll('[data-item]').forEach(check=>{const item=data.items.find(item=>String(item.id)===check.dataset.item);const reserved=data.invoices.reduce((total,invoice)=>total+Number(invoice.items[item.id]?.quantity||0),0);const remaining=Math.max(0,Number(item.requested_qty||item.quantity)-reserved);check.disabled=remaining===0;const quantity=check.parentElement.querySelector('[type="number"]');quantity.max=remaining;quantity.value=Math.max(1,remaining);});message.textContent='Invoice saved. Add another shop invoice for other products, or receive the linked products below.';}catch(error){message.textContent=error.message;}finally{save.disabled=false;}});
 details.append(save);section.append(details,message);f.prepend(section);details.open=data.invoices.length===0;renderList();itemSelectors();enhanceSplits();
});
new MutationObserver(enhanceSplits).observe(document.getElementById('recv_items_tbody'),{childList:true,subtree:true});
})();
