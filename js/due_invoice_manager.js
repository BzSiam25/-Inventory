/* One shop document can cover several requisition products and later deliveries. */
window.mountDueInvoiceManager = function(host, context, onSaved, isCurrent, setSaving) {
    host.replaceChildren();
    const make=(tag,text)=>{const node=document.createElement(tag);if(text!==undefined)node.textContent=text;return node;};
    const title=make('h4','Shop invoices');
    const heading=make('div');heading.className='receive-section-heading';const step=make('span','01');step.className='receive-step-number';heading.append(step,title);
    const help=make('p','Upload each shop invoice once. Select every product on it and the full purchased quantity, including units arriving later.');
    host.append(heading,help);
    const shopProducts=make('div');shopProducts.className='different-shop-products';host.append(shopProducts);
    const invoiceList=make('div');invoiceList.className='due-invoice-list';host.append(invoiceList);
    for(const invoice of context.invoices){
        const box=make('section');box.className='due-invoice-summary';box.append(make('strong',invoice.vendor_name+' / '+invoice.invoice_no));
        const products=make('div');products.className='due-invoice-product-chips';for(const item of context.items){const covered=invoice.items[item.id];if(!covered)continue;const chip=make('span',item.item_name+' · '+covered.received+'/'+covered.quantity);chip.title=covered.remaining+' units still to arrive';products.append(chip);}
        box.append(products);
        for(const document of invoice.documents||[]){const link=make('a','View invoice');link.href=document.payment_slip_path;link.target='_blank';link.rel='noopener';box.append(link);}
        invoiceList.append(box);
    }
    if(!context.invoices.length)invoiceList.append(make('p','No invoice saved yet. Add the first shop invoice below.'));
    const editor=make('details');editor.className='due-invoice-editor';editor.open=!context.invoices.length;
    editor.append(make('summary','＋ Add or update invoice'));host.append(editor);
    const grid=make('div');grid.className='receipt-entry-grid';editor.append(grid);
    function field(label,type='text',wide=false){const wrap=make('label');wrap.className='receipt-entry-field'+(wide?' receipt-entry-wide':'');wrap.append(make('span',label));const input=make(type==='select'?'select':'input');if(type!=='select')input.type=type;wrap.append(input);grid.append(wrap);return input;}
    const choice=field('Invoice','select',true);choice.dataset.shopInvoiceChoice='1';choice.add(new Option('New shop invoice — upload once',''));
    for(const invoice of context.invoices)choice.add(new Option(invoice.vendor_name+' / '+invoice.invoice_no,invoice.id));
    const vendor=field('Supplier / vendor');vendor.maxLength=255;vendor.dataset.shopVendor='1';
    const number=field('Challan / invoice no');number.maxLength=255;number.dataset.shopNumber='1';
    const date=field('Invoice date','date');date.value=context.today;date.max=context.today;
    const earlier=field('Use an earlier document from this requisition','select');earlier.add(new Option('Upload a new document',''));
    for(const document of context.existingDocuments||[])earlier.add(new Option(document.file_name||document.file_path,document.file_path));
    const upload=field('Invoice / challan documents','file',true);upload.multiple=true;upload.accept='.pdf,.jpg,.jpeg,.png,.webp';upload.dataset.shopDocuments='1';
    const coverageHelp=make('p');editor.append(coverageHelp);const products=make('div');products.className='due-invoice-products';editor.append(products);
    let selections=[];
    function rebuild(){
        const selected=context.invoices.find(invoice=>String(invoice.id)===choice.value);
        vendor.readOnly=number.readOnly=!!selected;date.disabled=!!selected;
        earlier.closest('label').hidden=upload.closest('label').hidden=!!selected;upload.disabled=earlier.disabled=!!selected;
        vendor.value=selected?.vendor_name||'';number.value=selected?.invoice_no||'';date.value=selected?.invoice_date||context.today;
        coverageHelp.textContent=selected?'Select additional products or quantities belonging to this saved invoice. Its document will be reused.':'Select all products supplied by this shop. Enter the full invoice quantity, not just today’s delivery.';
        products.replaceChildren();selections=[];
        for(const item of context.items){
            const requested=Number(item.requested_qty||item.quantity)||0;
            const total=context.invoices.reduce((sum,invoice)=>sum+Number(invoice.items[item.id]?.quantity||0),0);
            const unlinked=Math.max(0,requested-total);const movable=context.invoices.reduce((sum,invoice)=>sum+Math.max(0,Number(invoice.items[item.id]?.quantity||0)-Number(invoice.items[item.id]?.received||0)),0);
            const remaining=unlinked+(selected?0:movable);const current=Number(selected?.items[item.id]?.quantity||0);
            const row=make('label');row.className='due-invoice-product';
            const check=make('input');check.type='checkbox';check.dataset.coverageItem=String(item.id);check.disabled=remaining<1;check.checked=remaining>0&&(context.shopMode==='same'||String(item.id)===String(context.editorItem||context.item));
            const info=make('span');info.append(make('strong',item.item_name));info.append(make('small',(item.specification?item.specification+' · ':'')+requested+' requested · '+unlinked+' not yet linked'+(!selected&&movable?' · '+movable+' unreceived on existing invoices':'')));
            const qty=make('input');qty.type='number';qty.min='1';qty.max=remaining;qty.value=remaining||1;qty.disabled=!check.checked;qty.setAttribute('aria-label','Invoice quantity for '+item.item_name);qty.dataset.coverageQuantity=String(item.id);
            check.addEventListener('change',()=>{qty.disabled=!check.checked;});row.append(check,info,qty);products.append(row);selections.push({item,check,qty,current,row,unlinked});
        }
    }
    choice.addEventListener('change',()=>{rebuild();updateMode();});rebuild();
    const message=make('p');message.setAttribute('role','status');message.className='due-invoice-message';editor.append(message);
    const moveLabel=make('label');moveLabel.className='due-invoice-reallocate';const moveCheck=make('input');moveCheck.type='checkbox';moveCheck.dataset.reallocateUnreceived='1';moveLabel.append(moveCheck,make('span','Move the selected unreceived units from their earlier invoice to this new shop invoice. Already received units stay unchanged.'));editor.append(moveLabel);
    const save=make('button','Save invoice & product links');save.type='button';save.className='btn btn-primary';save.dataset.saveShopInvoice='1';editor.append(save);
    function updateMode(){
        moveCheck.checked=false;moveLabel.hidden=!!choice.value||!selections.some(s=>!s.check.disabled&&s.unlinked<Number(s.qty.max));
        const same=context.shopMode==='same';host.dataset.shopLayout=context.shopMode;
        title.textContent=same?'One shop · shared invoice':'Shop invoices by product';
        help.textContent=same?'Upload once for this requisition. All available products below are selected; enter the full invoice quantities, including units arriving later.':'Choose a product below, then upload or select the invoice from its shop. Repeat for the other products.';
        shopProducts.hidden=same;shopProducts.replaceChildren();
        if(!same){
            for(const item of context.items){
                const linked=context.invoices.filter(invoice=>invoice.items[item.id]);const total=linked.reduce((sum,invoice)=>sum+Number(invoice.items[item.id].quantity),0);const unlinked=Math.max(0,Number(item.requested_qty||item.quantity)-total)+linked.reduce((sum,invoice)=>sum+Math.max(0,Number(invoice.items[item.id].quantity)-Number(invoice.items[item.id].received||0)),0);
                const row=make('div');row.className='different-shop-product';row.dataset.invoiceProduct=String(item.id);
                const info=make('div');info.append(make('strong',item.item_name));info.append(make('small',linked.length?linked.map(invoice=>invoice.vendor_name+' / '+invoice.invoice_no).join(' · '):'No shop invoice linked'));
                const button=make('button',unlinked>0?'Add shop invoice':'Invoice saved');button.type='button';button.disabled=unlinked<1;button.dataset.editInvoiceProduct=String(item.id);
                button.addEventListener('click',()=>{context.editorItem=item.id;choice.value='';upload.value='';earlier.value='';editor.open=true;rebuild();updateMode();vendor.focus();});
                row.append(info,button);shopProducts.append(row);
            }
            const available=selections.filter(selection=>!selection.check.disabled);let active=available.find(selection=>String(selection.item.id)===String(context.editorItem||context.item))||available[0];
            for(const selection of selections){selection.row.hidden=selection!==active;selection.check.checked=selection===active;selection.qty.disabled=!selection.check.checked;}
            if(active){context.editorItem=active.item.id;coverageHelp.textContent='Invoice for '+active.item.item_name+'. Enter this shop’s full quantity, including later deliveries.';}
        }else{
            for(const selection of selections){selection.row.hidden=false;selection.check.checked=!selection.check.disabled;selection.qty.disabled=!selection.check.checked;}
            coverageHelp.textContent='One invoice for all selected products. The invoice quantity includes units arriving later.';
        }
    }
    host.updateShopMode=updateMode;updateMode();
    let saving=false;
    save.addEventListener('click',async()=>{
        if(saving||!isCurrent())return;message.textContent='';
        const selected=context.invoices.find(invoice=>String(invoice.id)===choice.value);
        const checked=selections.filter(selection=>selection.check.checked);
        const moving=!selected&&checked.some(s=>Number(s.qty.value)>s.unlinked);
        if(moving&&!moveCheck.checked){message.textContent='These units are already linked to an earlier invoice. Confirm moving only the unreceived units to this shop using the checkbox above.';moveCheck.focus();return;}
        if(!checked.length){message.textContent='Select at least one product on this invoice.';return;}
        for(const selection of checked)if(!selection.qty.checkValidity()||Number(selection.qty.value)<1||Number(selection.qty.value)>Number(selection.qty.max)){message.textContent='Check invoice quantities. They must fit the unlinked requisition balance.';selection.qty.reportValidity();return;}
        if(!selected){
            if(!vendor.value.trim()||!number.value.trim()||!date.value||!date.checkValidity()){message.textContent='Enter supplier, invoice number and a valid invoice date.';return;}
            if(!upload.files.length&&!earlier.value){message.textContent='Upload the shop invoice or choose its earlier document.';return;}
            if(upload.files.length>10||[...upload.files].some(file=>!file.size||file.size>20971520||!/\.(pdf|jpe?g|png|webp)$/i.test(file.name))){message.textContent='Use up to 10 PDF/JPG/PNG/WebP documents, 20 MB each.';return;}
        }
        const body=new FormData();body.set('csrf',context.invoiceCsrf);body.set('requisition_id',context.req);if(moving)body.set('reallocate_unreceived','1');
        if(selected){body.set('mode','add_products');body.set('invoice_id',selected.id);}else{body.set('vendor',vendor.value.trim());body.set('invoice_no',number.value.trim());body.set('invoice_date',date.value);if(earlier.value)body.set('existing_document',earlier.value);for(const file of upload.files)body.append('documents[]',file);}
        for(const selection of checked){body.set('coverage['+selection.item.id+']',selection.qty.value);if(selected)body.set('expected['+selection.item.id+']',selection.current);}
        saving=true;save.disabled=true;setSaving(true);message.textContent='Saving invoice...';
        try{
            const response=await fetch('requisition_invoice_save.php',{method:'POST',body,credentials:'same-origin'});const result=await response.json();if(!response.ok||!result.success)throw Error(result.message||'Invoice could not be saved.');if(!isCurrent())return;
            onSaved(result.invoices,result.invoice_id);
        }catch(error){if(isCurrent())message.textContent=error.message;}finally{saving=false;save.disabled=false;if(isCurrent())setSaving(false);}
    });
};
