/**
 * Due Product Tracking & Management - Modern Front-End Engine
 * Vanilla JS - No external dependencies - No inline event handlers
 */

document.addEventListener('DOMContentLoaded', () => {
    initLiveSearch();
    initFilterSelects();
    initReceiveDialog();
});

/**
 * Toast Notification System
 */
function showDueToast(message, type = 'success') {
    let container = document.getElementById('dueToastContainer');
    if (!container) {
        container = document.createElement('div');
        container.id = 'dueToastContainer';
        container.className = 'due-toast-container';
        container.setAttribute('aria-live', 'polite');
        document.body.appendChild(container);
    }

    const toast = document.createElement('div');
    toast.className = `due-toast due-toast-${type}`;
    
    const iconClass = type === 'success' ? 'fa-check-circle' : 'fa-exclamation-circle';
    toast.innerHTML = `<i class="fas ${iconClass}"></i><span>${escapeHtml(message)}</span>`;
    
    container.appendChild(toast);

    setTimeout(() => {
        toast.style.opacity = '0';
        toast.style.transform = 'translateY(-8px)';
        toast.style.transition = 'opacity 0.25s ease, transform 0.25s ease';
        setTimeout(() => toast.remove(), 260);
    }, 4000);
}

/**
 * Instant Client-Side Search with 300ms Debounce
 */
function initLiveSearch() {
    const searchInput = document.getElementById('dueSearchInput');
    const rows = document.querySelectorAll('.due-row-card');
    const emptyState = document.getElementById('dueClientEmptyState');
    const countDisplay = document.getElementById('dueVisibleCount');
    const totalCount = rows.length;

    if (!searchInput) return;

    let debounceTimer = null;

    searchInput.addEventListener('input', () => {
        clearTimeout(debounceTimer);
        debounceTimer = setTimeout(() => {
            const query = searchInput.value.toLowerCase().trim();
            let visibleCount = 0;

            rows.forEach(row => {
                const text = row.getAttribute('data-search-text') || row.innerText.toLowerCase();
                if (!query || text.includes(query)) {
                    row.style.display = '';
                    visibleCount++;
                } else {
                    row.style.display = 'none';
                }
            });

            if (emptyState) {
                if (visibleCount === 0 && totalCount > 0) {
                    emptyState.style.display = 'flex';
                } else {
                    emptyState.style.display = 'none';
                }
            }

            if (countDisplay) {
                countDisplay.textContent = visibleCount;
            }
        }, 300);
    });

    // Submitting the form (e.g. hitting Enter) performs full server search
    const form = searchInput.closest('form');
    if (form) {
        form.addEventListener('submit', () => {
            // Allows normal server-side GET query submission
        });
    }
}

/**
 * Filter Dropdowns Auto-Submit / Navigation
 */
function initFilterSelects() {
    const companySelect = document.getElementById('companyFilterSelect');
    if (companySelect) {
        companySelect.addEventListener('change', () => {
            const form = companySelect.closest('form');
            if (form) {
                form.submit();
            }
        });
    }

    const perPageSelect = document.getElementById('perPageSelect');
    if (perPageSelect) {
        perPageSelect.addEventListener('change', (e) => {
            const url = e.target.value;
            if (url) {
                window.location.href = url;
            }
        });
    }
}

/**
 * Native <dialog> Modal Management & AJAX Receiving
 */
function initReceiveDialog() {
    const dialog=document.getElementById('receiveDialog');if(!dialog)return;
    const form=document.getElementById('receiveDialogForm'),list=document.getElementById('receiptEntries'),add=document.getElementById('addReceiptEntry'),confirm=document.getElementById('dialogConfirmBtn'),error=document.getElementById('receiptEntryError');
    const config=window.dueReceiptConfig||{companies:{},today:new Date().toISOString().slice(0,10)};
    let context=null,next=0,busy=false;
    function showError(message){error.textContent=message;error.hidden=!message;}
    const money=new Intl.NumberFormat('en-BD',{style:'currency',currency:'BDT',minimumFractionDigits:2});
    function total(){return Array.from(list.querySelectorAll('[data-receipt-quantity]')).reduce((sum,input)=>sum+(Number(input.value)||0),0);}
    function refresh(){
        let grand=0;const dueAll=context?.items?.reduce((sum,item)=>sum+Number(item.due_qty||0),0)||context?.due||0;
        for(const [index,card] of [...list.children].entries()){
            const qty=Number(card.querySelector('[data-receipt-quantity]')?.value)||0,price=Number(card.querySelector('[name$="[unit_price]"]')?.value)||0;grand+=qty*price;
            const output=card.querySelector('.receipt-entry-price-total');if(output)output.textContent=money.format(qty*price);
            const product=card.querySelector('[data-receipt-product]');card.querySelector('h4').textContent='Delivery '+(index+1)+(product?.value?' · '+product.selectedOptions[0].textContent:' · Select product');
            card.querySelector('.receipt-entry-remove').hidden=list.children.length===1;
        }
        document.getElementById('receiptGrandTotal').textContent=money.format(grand);const sum=total();document.getElementById('receiptEntryTotal').textContent=sum+' units receiving / '+dueAll+' units due across products';document.getElementById('receiptEntryTotal').classList.toggle('is-over',sum>dueAll);
        form.querySelectorAll('.receipt-entry input,.receipt-entry select,.receipt-entry textarea').forEach(input=>{const filled=input.type==='file'?input.files.length>0:input.value.trim()!=='';input.classList.toggle('entry-filled',filled);});
    }

    function addEntry(first=false){
        const index=next++,prefix='receipt-'+index,card=document.createElement('section');card.className='receipt-entry';
        card.innerHTML='<header><h4></h4><button type="button" class="receipt-entry-remove">Remove</button></header><div class="receipt-entry-grid"></div>';
        const grid=card.querySelector('.receipt-entry-grid');
        function field(key,label,type,options={}){const wrap=document.createElement('label');wrap.className='receipt-entry-field';if(options.wide)wrap.classList.add('receipt-entry-wide');const text=document.createElement('span');text.textContent=label+(options.optional?'':' *');const input=document.createElement(type==='select'?'select':type==='textarea'?'textarea':'input');input.id=prefix+'-'+key;input.name='entries['+index+']['+key+']';input.required=!options.optional;if(type!=='select'&&type!=='textarea')input.type=type;wrap.htmlFor=input.id;wrap.append(text,input);grid.append(wrap);return input;}
        const product=field('item_id','1. Select product','select',{wide:true});product.dataset.receiptProduct='1';product.add(new Option('Choose the product for these serial numbers',''));
        for(const item of context.items||[]){const due=Number(item.due_qty??Math.max(0,Number(item.requested_qty||item.quantity)-Number(item.received_qty||0)));if(due>0)product.add(new Option((item.item_name||'Product #'+item.id)+(item.specification?' — '+item.specification:''),item.id));}
        product.value=first?String(context.item):'';
        const selectedItem=()=>context.items?.find(item=>String(item.id)===product.value);
        const itemDue=()=>Number(selectedItem()?.due_qty||0);
        const itemUncovered=()=>Math.max(0,Number(selectedItem()?.requested_qty||selectedItem()?.quantity||0)-(context.invoices||[]).reduce((sum,invoice)=>sum+Number(invoice.items[product.value]?.quantity||0),0));
        const savedInvoice=field('invoice_id',context.managedInvoices?'2. Choose invoice for this delivery':'Use saved invoice or new upload','select',{wide:true});savedInvoice.required=!!context.managedInvoices;
        const date=field('date','Receiving date','date');date.value=config.today;date.max=config.today;
        const invoice=field('invoice','Challan / invoice no','text');invoice.maxLength=255;invoice.placeholder='Enter invoice or challan number';
        const vendor=field('vendor','Supplier / vendor','text');vendor.maxLength=255;vendor.placeholder='Enter shop or supplier name';
        const branch=field('company','Target branch','select');for(const [code,name] of Object.entries(config.companies)){if(config.restrictedCompany&&code!==config.restrictedCompany)continue;branch.add(new Option(name+' ('+code+')',code));}branch.value=config.restrictedCompany||context.company;
        const qty=field('quantity','Quantity to receive now','number');qty.min='1';qty.max=itemDue();qty.step='1';qty.value=first?itemDue():1;qty.dataset.receiptQuantity='1';
        const invoiceCoverage=field('invoice_coverage','Total quantity on this invoice (including later deliveries)','number');invoiceCoverage.min='1';invoiceCoverage.max=itemUncovered();invoiceCoverage.value=first?Math.max(1,itemUncovered()):1;
        // Specifications are recorded alongside each individual hardware serial.
        const serial=document.createElement('input');serial.type='hidden';serial.name='entries['+index+'][serial]';grid.append(serial);
        const serialPanel=document.createElement('section');serialPanel.className='receipt-unit-serials receipt-entry-wide';serialPanel.hidden=!product.value;grid.append(serialPanel);
        function renderSerials(clear=false){
            const values=clear?[]:[...serialPanel.querySelectorAll('[data-unit-serial]')].map(input=>input.value);
            const previousSpecs=clear?[]:[...serialPanel.querySelectorAll('[data-unit-specs]')].map(group=>Object.fromEntries([...group.querySelectorAll('[data-spec-key]')].map(input=>[input.dataset.specKey,input.value])));
            serialPanel.replaceChildren();serialPanel.hidden=!product.value;
            const item=selectedItem();if(!item){serial.value='';return;}
            const title=document.createElement('strong');title.textContent='Hardware serials · '+(item.item_name||'Selected product');serialPanel.append(title);
            const help=document.createElement('small');help.dataset.serialHelp='1';help.textContent='Each box belongs to one '+(item.item_name||'product')+'. Each device keeps its own specification when assigned.';serialPanel.append(help);
            const fields=item.spec_fields||{brand_model:'Brand / Model',specification:'Specification'};
            const copy=document.createElement('button');copy.type='button';copy.className='btn btn-sm btn-outline-primary';copy.textContent='Copy first device specifications to all';
            copy.addEventListener('click',()=>{const groups=[...serialPanel.querySelectorAll('[data-unit-specs]')];const source=Object.fromEntries([...groups[0].querySelectorAll('[data-spec-key]')].map(input=>[input.dataset.specKey,input.value]));for(const group of groups.slice(1))for(const input of group.querySelectorAll('[data-spec-key]'))input.value=source[input.dataset.specKey]??'';refresh();});
            const count=Math.max(0,Math.min(Number(qty.max)||itemDue(),Math.floor(Number(qty.value)||0)));
            if(count>1)serialPanel.append(copy);
            for(let unit=0;unit<count;unit++){
                const label=document.createElement('label');label.className='receipt-unit-serial-row';const name=document.createElement('span');name.textContent=(item.item_name||'Product')+' · Unit '+(unit+1);
                const input=document.createElement('input');input.type='text';input.name='entries['+index+'][unit_serials][]';input.required=true;input.maxLength=150;input.dataset.unitSerial='1';input.placeholder='Hardware serial for unit '+(unit+1);input.value=values[unit]||'';
                input.addEventListener('input',()=>{serial.value=[...serialPanel.querySelectorAll('[data-unit-serial]')].map(field=>field.value.trim()).join(', ');input.setCustomValidity(/[,;\r\n\uFF0C\u060C]/.test(input.value)?'Enter only one serial number in this box.':'');});label.append(name,input);
                const device=document.createElement('fieldset');device.className='receipt-device-spec';const legend=document.createElement('legend');legend.textContent=(item.item_name||'Product')+' - Device '+(unit+1);device.append(legend,label);
                const fieldsGrid=document.createElement('div');fieldsGrid.className='receipt-entry-grid';fieldsGrid.dataset.unitSpecs=String(unit);
                for(const [key,title] of Object.entries(fields)){
                    const fieldLabel=document.createElement('label');fieldLabel.className='receipt-entry-field';const caption=document.createElement('span');caption.textContent=title;
                    const control=document.createElement(key==='specification'?'textarea':'input');control.dataset.specKey=key;control.name='entries['+index+'][unit_specs]['+unit+']['+key+']';control.maxLength=key==='specification'?4000:255;
                    if(key==='display_size'){control.type='number';control.min='0.01';control.step='any';}else if(key!=='specification')control.type='text';else control.rows=2;
                    control.value=previousSpecs[unit]?.[key]??(key==='brand_model'?(item.specification||''):'');fieldLabel.append(caption,control);fieldsGrid.append(fieldLabel);
                }
                device.append(fieldsGrid);serialPanel.append(device);
            }
            serial.value=[...serialPanel.querySelectorAll('[data-unit-serial]')].map(field=>field.value.trim()).join(', ');
        }
        qty.addEventListener('input',()=>renderSerials());
        const repWarranty=field('replacement_warranty','Replacement Warranty','text',{optional:true});repWarranty.placeholder='e.g. 1 Year Replacement';repWarranty.maxLength=100;
        const serWarranty=field('service_warranty','Service Warranty','text',{optional:true});serWarranty.placeholder='e.g. 2 Years Service';serWarranty.maxLength=100;
        const price=field('unit_price','Unit price','number');price.min='0';price.max='99999999.99';price.step='0.01';price.placeholder='0.00';
        const totalLabel=document.createElement('div');totalLabel.className='receipt-entry-field';const totalTitle=document.createElement('span');totalTitle.textContent='Total price';const output=document.createElement('output');output.className='receipt-entry-price-total';output.setAttribute('aria-label','Entry total price');output.textContent=money.format(0);totalLabel.append(totalTitle,output);grid.append(totalLabel);
        const upload=field('documents','Challan / Invoice Upload','file',{wide:true});upload.name='entry_documents['+index+'][]';upload.multiple=true;upload.accept='.pdf,.jpg,.jpeg,.png,.webp';
        const fileHelp=document.createElement('small');fileHelp.textContent='PDF, JPG, PNG or WebP. Up to 10 files, 20 MB each.';upload.parentElement.append(fileHelp);
        upload.addEventListener('change',()=>{const files=Array.from(upload.files);upload.setCustomValidity(files.length>10?'Select at most 10 documents.':files.some(f=>!f.size||f.size>20971520||!/\.(pdf|jpe?g|png|webp)$/i.test(f.name))?'Use a supported document up to 20 MB.':'');});
        let lastSelection='';
        function useSavedInvoice(){
            const selected=context.invoices?.find(i=>String(i.id)===savedInvoice.value),covered=selected?.items[product.value];
            if(context.managedInvoices&&!selected){vendor.required=invoice.required=upload.required=invoiceCoverage.required=false;vendor.disabled=invoice.disabled=upload.disabled=invoiceCoverage.disabled=true;vendor.parentElement.hidden=invoice.parentElement.hidden=upload.parentElement.hidden=invoiceCoverage.parentElement.hidden=true;qty.disabled=!product.value;qty.max=itemDue();renderSerials();refresh();return;}
            vendor.disabled=invoice.disabled=false;vendor.parentElement.hidden=invoice.parentElement.hidden=false;
            vendor.readOnly=invoice.readOnly=!!selected;upload.required=!selected;upload.disabled=!!selected;upload.parentElement.hidden=!!selected;invoiceCoverage.required=!selected;invoiceCoverage.disabled=!!selected;invoiceCoverage.parentElement.hidden=!!selected;
            card.querySelector('[data-saved-document-hint]')?.remove();
            if(selected){
                vendor.value=selected.vendor_name;invoice.value=selected.invoice_no;
                if(covered?.last_receipt){price.value=covered.last_receipt.unit_price;const company=covered.last_receipt.company_code;if([...branch.options].some(o=>o.value===company))branch.value=company;}
                qty.max=Math.min(itemDue(),Number(covered.remaining));
                if(Number(qty.value)>Number(qty.max))qty.value=qty.max;
                const hint=document.createElement('small');hint.dataset.savedDocumentHint='1';hint.textContent='Invoice already uploaded — '+covered.remaining+' invoice units left. No upload needed.';savedInvoice.parentElement.append(hint);
                for(const doc of selected.documents||[]){const link=document.createElement('a');link.href=doc.payment_slip_path;link.target='_blank';link.rel='noopener';link.textContent=' View saved invoice';hint.append(link);}
            }else{qty.max=Math.min(itemDue(),itemUncovered());if(lastSelection){vendor.value='';invoice.value='';price.value='';}}
            lastSelection=savedInvoice.value;qty.disabled=!product.value;renderSerials();refresh();
        }
        card.refreshInvoices=(preferred)=>{
            const previous=preferred||savedInvoice.value;const newOption=new Option(context.managedInvoices?'Choose a saved shop invoice above':(itemUncovered()>0?'New invoice — upload once':'Already covered — choose a saved invoice'),'');newOption.disabled=context.managedInvoices||itemUncovered()===0;savedInvoice.replaceChildren(newOption);invoiceCoverage.max=itemUncovered();if(Number(invoiceCoverage.value)>itemUncovered()||Number(invoiceCoverage.value)<1)invoiceCoverage.value=Math.max(1,itemUncovered());
            for(const candidate of context.invoices||[]){const covered=candidate.items[product.value];if(Number(covered?.remaining)>0)savedInvoice.add(new Option(candidate.vendor_name+' / '+candidate.invoice_no+' — '+covered.remaining+' left',candidate.id));}
            if(previous&&[...savedInvoice.options].some(o=>o.value===String(previous)))savedInvoice.value=String(previous);else if(savedInvoice.options.length===2)savedInvoice.selectedIndex=1;
            useSavedInvoice();
        };
        savedInvoice.addEventListener('change',useSavedInvoice);
        product.addEventListener('change',()=>{qty.value=product.value?1:'';qty.max=itemDue();price.value='';repWarranty.value='';serWarranty.value='';lastSelection='';renderSerials(true);card.refreshInvoices();refresh();});
        card.querySelector('.receipt-entry-remove').addEventListener('click',()=>{if(list.children.length>1){card.remove();refresh();showError('');}});list.append(card);card.refreshInvoices();refresh();
    }
    dialog.querySelector('.due-dialog-close').addEventListener('click',()=>{if(!busy&&!context?.invoiceSaving)dialog.close();});document.getElementById('dialogCancelBtn').addEventListener('click',()=>{if(!busy&&!context?.invoiceSaving)dialog.close();});dialog.addEventListener('cancel',e=>{if(busy||context?.invoiceSaving)e.preventDefault();});
    list.addEventListener('input',refresh);list.addEventListener('change',refresh);add.addEventListener('click',()=>{if(list.children.length>=50){showError('Maximum 50 entries per receipt.');return;}addEntry();});
    let invoiceStatus=document.getElementById('dueSavedInvoiceStatus');
    if(!invoiceStatus){invoiceStatus=document.createElement('div');invoiceStatus.id='dueSavedInvoiceStatus';invoiceStatus.setAttribute('role','status');list.before(invoiceStatus);}
    const managerHost=document.createElement('section');managerHost.className='due-shop-invoices';dialog.querySelector('.due-dialog-body').insertBefore(managerHost,dialog.querySelector('.receive-delivery-panel')||invoiceStatus);
    const modeHost=document.createElement('section');modeHost.className='receive-shop-modes';modeHost.setAttribute('aria-label','Choose shop arrangement');const contextBar=dialog.querySelector('.receive-context-bar');if(contextBar)contextBar.append(modeHost);else managerHost.before(modeHost);
    function updateReceiveReadiness(){
        if(!context?.managedInvoices)return;
        const panel=dialog.querySelector('.receive-delivery-panel'),fields=dialog.querySelector('#receiveDeliveryFields');
        let notice=panel.querySelector('.receive-invoice-first');
        if(!notice){notice=document.createElement('div');notice.className='receive-invoice-first';const badge=document.createElement('span');badge.textContent='01 → 02';const title=document.createElement('strong');title.textContent='Save the shop invoice first';const detail=document.createElement('p');detail.textContent='Link this product to its shop invoice on the left. Delivery fields will appear here automatically. No second upload is needed.';notice.append(badge,title,detail);panel.insertBefore(notice,fields||list);}
        const covered=context.items.some(item=>Number(item.due_qty)>0&&context.invoices.some(invoice=>Number(invoice.items[item.id]?.remaining)>0));
        notice.hidden=covered; if(fields){fields.hidden=!covered;fields.disabled=!covered||!!context.invoiceSaving;}
        confirm.disabled=!context.shopMode||!covered||!!context.invoiceSaving||busy;
        add.disabled=confirm.disabled;confirm.textContent=covered?'Confirm & Push to Stock-In':'Save invoice first';
    }
    function showShopModes(){
        modeHost.replaceChildren();
        const title=document.createElement('h4');title.textContent='Invoice arrangement';modeHost.append(title);
        const options=document.createElement('div');options.className='receive-shop-options';modeHost.append(options);
        for(const [mode,label,note,icon] of [['same','Same Shop','One invoice · multiple products','↗'],['different','Different Shops','Separate invoice per shop','⇄']]){
            const button=document.createElement('button');button.type='button';button.dataset.shopMode=mode;button.className='receive-shop-mode';button.setAttribute('aria-pressed',String(context.shopMode===mode));
            const badge=document.createElement('span');badge.className='receive-mode-icon';badge.textContent=icon;
            const content=document.createElement('span');const name=document.createElement('strong');name.textContent=label;const help=document.createElement('small');help.textContent=note;content.append(name,help);button.append(badge,content);options.append(button);
            button.addEventListener('click',()=>{
                if(busy||context.invoiceSaving)return;
                context.shopMode=mode;
                if(managerHost.updateShopMode)managerHost.updateShopMode();else mountManager();
                managerHost.hidden=false;const delivery=dialog.querySelector('.receive-delivery-panel');if(delivery)delivery.hidden=false;
                updateReceiveReadiness();dialog.classList.add('has-shop-mode');
                showShopModes();
            });
        }
    }

    function mountManager(){
        if(!context.managedInvoices||!context.shopMode)return;const opening=context;
        window.mountDueInvoiceManager(managerHost,context,(invoices,id)=>{context.invoices=invoices;renderSavedStatus();mountManager();[...list.children].forEach((card,index)=>card.refreshInvoices(index===0?id:null));updateReceiveReadiness();},()=>context===opening&&dialog.open,saving=>{context.invoiceSaving=saving;updateReceiveReadiness();});
    }
    function renderSavedStatus(){
        invoiceStatus.replaceChildren();
        context.uncovered=Math.max(0,context.requested-context.invoices.reduce((sum,invoice)=>sum+Number(invoice.items[context.item]?.quantity||0),0));
        if(!context.managedInvoices&&context.uncovered===0){const notice=document.createElement('p');notice.textContent='All requested units are already covered by saved invoices. Select the matching invoice below to receive them. If the invoice is incorrect, check its product allocation before receiving.';invoiceStatus.append(notice);}
        for(const candidate of context.invoices||[]){const existingCoverage=candidate.items[context.item];if(!existingCoverage)continue;const covered=existingCoverage;
            const note=document.createElement('p');note.textContent=candidate.vendor_name+' / '+candidate.invoice_no+': '+covered.received+'/'+covered.quantity+' received, '+covered.remaining+' invoice balance.';if(!context.managedInvoices)invoiceStatus.append(note);
            const remaining=Math.min(context.due,Math.max(0,context.requested-Number(covered.total_covered??covered.quantity)));
            if(Number(covered.remaining)===0&&remaining>0){const reuse=document.createElement('button');reuse.type='button';reuse.className='btn btn-sm btn-outline-primary';reuse.textContent='Use same invoice for remaining '+remaining;invoiceStatus.append(reuse);
                reuse.addEventListener('click',async()=>{const opening=context;reuse.disabled=true;confirm.disabled=true;try{const body=new FormData();for(const [key,value] of Object.entries({mode:'reuse_remaining',csrf:context.invoiceCsrf,requisition_id:context.req,invoice_id:candidate.id,item_id:context.item,additional_qty:remaining,expected_quantity:covered.quantity}))body.set(key,value);const response=await fetch('requisition_invoice_save.php',{method:'POST',body,credentials:'same-origin'});const result=await response.json();if(!response.ok||!result.success)throw Error(result.message||'Invoice could not be reused.');if(context!==opening)return;context.invoices=result.invoices;renderSavedStatus();[...list.children].forEach((card,index)=>card.refreshInvoices(index===0?candidate.id:null));updateReceiveReadiness();showError('');}catch(problem){if(context===opening)showError(problem.message);}finally{if(context===opening){reuse.disabled=false;confirm.disabled=false;}}});
            }
        }
    }
    document.addEventListener('click',async e=>{
        const button=e.target.closest('[data-action="open-receive"]');if(!button)return;e.preventDefault();
        context={due:Number(button.dataset.dueQty)||0,company:button.dataset.company||'HO',item:button.dataset.itemId,req:button.dataset.reqId,invoices:[]};const opening=context;if(context.due<1)return;
        form.reset();list.replaceChildren();invoiceStatus.replaceChildren();managerHost.replaceChildren();managerHost.updateShopMode=null;modeHost.replaceChildren();modeHost.hidden=false;dialog.classList.remove('has-shop-mode');managerHost.hidden=true;const deliveryPanel=dialog.querySelector('.receive-delivery-panel');if(deliveryPanel)deliveryPanel.hidden=true;next=0;busy=false;confirm.disabled=true;add.disabled=true;showError('Loading saved invoices...');
        document.getElementById('dialog_req_id').value=context.req;document.getElementById('dialog_item_id').value=context.item;document.getElementById('dialog_item_title').textContent=button.dataset.itemName||'Product';document.getElementById('dialog_item_meta').textContent=context.req+(button.dataset.itemSpec?' / '+button.dataset.itemSpec:'');dialog.showModal();
        try{
            const response=await fetch('due_products.php?action=get_req_receive_data&req_id='+encodeURIComponent(context.req),{credentials:'same-origin',cache:'no-store'});const result=await response.json();if(!response.ok||result.status!=='success')throw Error(result.message||'Could not load saved invoices.');if(context!==opening)return;
            const item=result.data.items.find(i=>String(i.id)===String(context.item));if(!item)throw Error('Product no longer exists.');context.due=Number(item.due_qty);context.requested=Number(item.requested_qty||item.quantity);context.invoices=result.data.invoices||[];context.invoiceCsrf=result.data.invoice_csrf;context.items=result.data.items;context.existingDocuments=result.data.existing_documents||[];context.today=config.today;context.managedInvoices=typeof window.mountDueInvoiceManager==='function';
            context.uncovered=Math.max(0,context.requested-context.invoices.reduce((sum,i)=>sum+Number(i.items[context.item]?.quantity||0),0));
            const pending=context.items.filter(product=>Number(product.due_qty)>0),dueTotal=pending.reduce((sum,product)=>sum+Number(product.due_qty),0);
            if(pending.length>1){document.getElementById('dialog_item_title').textContent=pending.length+' pending products';document.getElementById('dialog_item_meta').textContent=context.req;}
            document.getElementById('dialog_item_progress').textContent=dueTotal+(dueTotal===1?' unit still due':' units still due');showError('');renderSavedStatus();mountManager();if(context.due<1){showError('This product is already fully received.');return;}addEntry(true);if(context.managedInvoices){showShopModes();updateReceiveReadiness();}else{managerHost.hidden=true;modeHost.hidden=true;if(deliveryPanel)deliveryPanel.hidden=false;confirm.disabled=false;add.disabled=false;}
        }catch(problem){if(context===opening)showError(problem.message||'Unable to load invoices. Reopen Receive.');}
    });
    form.addEventListener('submit',async e=>{
        e.preventDefault();if(busy||!context||context.invoiceSaving||(context.managedInvoices&&(!context.shopMode||!context.items.some(item=>Number(item.due_qty)>0&&context.invoices.some(invoice=>Number(invoice.items[item.id]?.remaining)>0)))))return;showError('');if(!form.reportValidity())return;
        const quantities={};for(const card of list.children){const id=card.querySelector('[data-receipt-product]').value;quantities[id]=(quantities[id]||0)+Number(card.querySelector('[data-receipt-quantity]').value);}
        for(const [id,quantity] of Object.entries(quantities)){const item=context.items.find(item=>String(item.id)===id);if(!item||quantity>Number(item.due_qty)){showError('Receiving quantity exceeds the remaining balance for '+(item?.item_name||'this product')+'.');return;}}

        const seen=new Set();for(const card of list.children){const serial=card.querySelector('[name$="[serial]"]'),qty=Number(card.querySelector('[data-receipt-quantity]').value),values=serial.value.split(/[,;\r\n\uFF0C\u060C]+/).map(v=>v.trim()).filter(Boolean);if(values.length!==qty){showError('Enter one serial in each unit box for '+card.querySelector('h4').textContent+'.');card.querySelector('[data-unit-serial]')?.focus();return;}for(const value of values){const key=value.toLowerCase();if(seen.has(key)){showError('Product serial numbers must be different across all entries.');card.querySelector('[data-unit-serial]')?.focus();return;}seen.add(key);}}
        busy=true;confirm.disabled=true;confirm.textContent='Saving...';add.disabled=true;
        try{const response=await fetch('due_products.php',{method:'POST',headers:{'Accept':'application/json'},body:new FormData(form)});const result=await response.json();if(!response.ok||!result.success){showError(result.message||'Could not save receipt.');return;}dialog.close();showDueToast(result.message||'Products received.');setTimeout(()=>window.location.reload(),900);}catch(err){showError('Could not confirm the receipt. Refresh the page to check its status before retrying.');}finally{busy=false;confirm.disabled=false;add.disabled=false;confirm.textContent='Confirm & Push to Stock-In';updateReceiveReadiness();}
    });
}

/**
 * HTML Escaping helper
 */
function escapeHtml(str) {
    if (!str) return '';
    const div = document.createElement('div');
    div.textContent = str;
    return div.innerHTML;
}
