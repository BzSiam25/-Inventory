const fs=require('fs'),assert=require('node:assert/strict'),{chromium}=require('playwright');
const schemas=JSON.parse(require('child_process').execFileSync('C:/xampp/php/php.exe',['tests/asset_spec_schema.php','--json'],{encoding:'utf8'}));
(async()=>{const browser=await chromium.launch({headless:true,executablePath:'C:/Program Files (x86)/Microsoft/Edge/Application/msedge.exe'});try{
 for(const scenario of ['new-shared','extend-shared','five-shops','new-different']){
  const source=fs.readFileSync('due_products.php','utf8'),start=source.indexOf('<dialog id="receiveDialog"');const dialog=source.slice(start,source.indexOf('</dialog>',start)+9).replace(/<\?=[\s\S]*?\?>/g,'TEST-CSRF');
  const page=await browser.newPage({viewport:{width:1366,height:768}});const errors=[];page.on('pageerror',e=>errors.push(e.message));
  await page.setContent('<button data-action="open-receive" data-req-id="TEST-REQ" data-item-id="11" data-due-qty="2" data-company="HO" data-item-name="Laptop">Receive</button>'+dialog);
  await page.addStyleTag({path:'css/due-tracking.css'});await page.addStyleTag({path:'css/due_receiving_entries.css'});await page.addStyleTag({path:'css/receive_window.css'});
  await page.evaluate(({scenario,schemas})=>{
   window.dueReceiptConfig={companies:{HO:'Head Office'},today:'2026-11-16'};window.savedBodies=[];window.receiptBodies=[];
   const items=['Laptop','Printer','Scanner','Mouse','Switch'].map((item_name,i)=>({id:i+11,item_name,quantity:2,requested_qty:2,received_qty:0,due_qty:2,spec_fields:schemas[item_name]}));
   const invoice=(id,ids)=>({id,vendor_name:'Shop '+id,invoice_no:'INV-'+id,invoice_date:'2026-11-16',documents:[{payment_slip_path:'uploads/shop-'+id+'.pdf'}],items:Object.fromEntries(ids.map(item=>[item,{quantity:2,received:0,remaining:2,total_covered:2,last_receipt:null}]))});
   let invoices=scenario==='extend-shared'?[invoice(1,[11])]:scenario==='five-shops'?items.map((item,i)=>invoice(i+1,[item.id])):[];
   window.fetch=async(url,options={})=>{
    if(url.startsWith('due_products.php?action='))return{ok:true,json:async()=>({status:'success',data:{requisition:{requisition_id:'TEST-REQ'},items,invoices,invoice_csrf:'TEST'}})};
    const body=options.body;window.savedBodies.push([...body.entries()].map(([key,value])=>[key,typeof value==='string'?value:value.name]));
    if(url==='requisition_invoice_save.php'){
     const coverage=[...body.entries()].filter(([key])=>key.startsWith('coverage['));
     if(body.get('mode')==='add_products')for(const[key,qty]of coverage){const id=key.match(/\d+/)[0];invoices[0].items[id]={quantity:Number(qty),received:0,remaining:Number(qty),total_covered:Number(qty),last_receipt:null};}
     else{const created=invoice(invoices.length+1,[]);created.vendor_name=body.get('vendor');created.invoice_no=body.get('invoice_no');for(const[key,qty]of coverage){created.items[key.match(/\d+/)[0]]={quantity:Number(qty),received:0,remaining:Number(qty),total_covered:Number(qty),last_receipt:null};}invoices.push(created);}
     return{ok:true,json:async()=>({success:true,invoice_id:1,invoices})};
    }
    if(url==='due_products.php'){window.receiptBodies.push([...body.entries()].map(([key,value])=>[key,typeof value==='string'?value:value.size]));return{ok:true,json:async()=>({success:false,message:'TEST: receipt accepted without committing fixture'})};}
    throw Error('Unexpected request');
   };
  },{scenario,schemas});
  await page.addScriptTag({path:'js/receive_window.js'});await page.addScriptTag({path:'js/due_invoice_manager.js'});await page.addScriptTag({path:'js/due-tracking.js'});await page.evaluate(()=>initReceiveDialog());await page.getByRole('button',{name:'Receive',exact:true}).click();await page.locator('[data-shop-mode="same"]').waitFor();assert.equal(await page.locator('.receive-delivery-panel').isVisible(),false);await page.locator('[data-shop-mode="'+(scenario==='five-shops'||scenario==='new-different'?'different':'same')+'"]').click();await page.locator('.receipt-entry').waitFor({state:'attached'});if(scenario==='new-shared'||scenario==='new-different'){assert.equal(await page.locator('.receive-invoice-first').isVisible(),true);assert.equal(await page.locator('#dialogConfirmBtn').isDisabled(),true);}
  if(scenario==='five-shops'){
   assert.equal(await page.locator('.due-invoice-summary').count(),5);assert.equal(await page.locator('[name="entries[0][invoice_id]"] option').count(),2);assert.equal(await page.locator('[name="entries[0][invoice_id]"]').inputValue(),'1');
  }else{
   await page.locator('.due-invoice-editor summary').click({force:true});if(!(await page.locator('.due-invoice-editor').evaluate(e=>e.open)))await page.locator('.due-invoice-editor summary').click();
   if(scenario==='extend-shared')await page.locator('[data-shop-invoice-choice]').selectOption('1');
   else{await page.locator('[data-shop-vendor]').fill('One Shop');await page.locator('[data-shop-number]').fill('ALL-FIVE');await page.locator('[data-shop-documents]').setInputFiles({name:'signed-invoice.pdf',mimeType:'application/pdf',buffer:Buffer.from('%PDF-1.4 test')});}
   if(scenario==='new-shared'){await page.locator('[data-shop-mode="different"]').click();assert.equal(await page.locator('.due-invoice-product:visible').count(),1);await page.locator('[data-shop-mode="same"]').click();assert.equal(await page.locator('[data-shop-vendor]').inputValue(),'One Shop');assert.equal(await page.locator('[data-shop-documents]').evaluate(input=>input.files.length),1);assert.equal(await page.locator('[data-coverage-item]:checked').count(),5);}
   if(scenario!=='new-different')for(const check of await page.locator('[data-coverage-item]:not(:disabled)').all())await check.check();else{assert.equal(await page.locator('.different-shop-product').count(),5);assert.equal(await page.locator('.due-invoice-product:visible').count(),1);}
   if(scenario==='new-shared'){const rightTop=await page.locator('.receive-delivery-panel').evaluate(e=>e.getBoundingClientRect().top);await page.locator('.due-shop-invoices').evaluate(e=>e.scrollTop=e.scrollHeight);assert.equal(await page.locator('.receive-delivery-panel').evaluate(e=>e.getBoundingClientRect().top),rightTop);assert.ok(await page.locator('.receive-shop-modes').isVisible());await page.screenshot({path:'test-results/due-invoice-before-save.png'});}
   await page.locator('[data-save-shop-invoice]').click();await page.waitForFunction(()=>window.savedBodies.length>0&&document.querySelectorAll('.due-invoice-summary').length===1&&document.querySelector('[name="entries[0][invoice_id]"]').value==='1');
   const sent=await page.evaluate(()=>window.savedBodies[0]);assert.equal(sent.filter(([key])=>key.startsWith('coverage[')).length,scenario==='new-shared'?5:scenario==='new-different'?1:4);
   if(scenario==='new-shared'||scenario==='new-different')assert.equal(sent.filter(([key])=>key==='documents[]').length,1);else assert.equal(sent.some(([key])=>key==='documents[]'),false);
  }
  assert.equal(await page.locator('[name="entry_documents[0][]"]').isVisible(),false);
  if(scenario==='five-shops'){
   await page.locator('[name="entries[0][unit_specs][0][ram]"]').fill('8');await page.locator('[name="entries[0][unit_specs][0][processor]"]').fill('Core i5');
   await page.getByRole('button',{name:'Copy first device specifications to all'}).click();assert.equal(await page.locator('[name="entries[0][unit_specs][1][ram]"]').inputValue(),'8');
   await page.locator('[name="entries[0][unit_specs][1][ram]"]').fill('16');await page.locator('[name="entries[0][unit_specs][1][processor]"]').fill('Core i7');
   await page.locator('[data-unit-serial]').nth(0).fill('SPEC-A');await page.locator('[data-unit-serial]').nth(1).fill('SPEC-B');await page.locator('[name="entries[0][unit_price]"]').fill('50');
   await page.locator('#dialogConfirmBtn').click();await page.waitForFunction(()=>window.receiptBodies.length===1);const posted=await page.evaluate(()=>Object.fromEntries(window.receiptBodies[0]));assert.equal(posted['entries[0][unit_specs][0][ram]'],'8');assert.equal(posted['entries[0][unit_specs][1][ram]'],'16');await page.evaluate(()=>window.receiptBodies=[]);
  }

  await page.locator('[name="entries[0][quantity]"]').fill('1');await page.locator('[data-unit-serial]').first().fill('SN-ONE');await page.locator('[name="entries[0][unit_price]"]').fill('50');if(scenario==='new-shared'){await page.locator('#addReceiptEntry').click();await page.locator('[name="entries[1][item_id]"]').selectOption('12');assert.equal(await page.locator('.receipt-unit-serials').nth(1).locator('strong').innerText(),'Hardware serials · Printer');await page.locator('[name="entries[1][unit_serials][]"]').fill('PRINTER-SECOND');await page.locator('[name="entries[1][unit_price]"]').fill('25');}
  await page.locator('#dialogConfirmBtn').click();await page.waitForFunction(()=>window.receiptBodies.length===1);
  const receipt=await page.evaluate(()=>window.receiptBodies[0]);assert.ok(receipt.some(([key,value])=>key==='entries[0][invoice_id]'&&value==='1'));assert.equal(receipt.some(([key])=>key.startsWith('entry_documents')),false);if(scenario==='new-shared'){assert.ok(receipt.some(([key,value])=>key==='entries[0][item_id]'&&value==='11'));assert.ok(receipt.some(([key,value])=>key==='entries[1][item_id]'&&value==='12'));assert.ok(receipt.some(([key,value])=>key==='entries[1][unit_serials][]'&&value==='PRINTER-SECOND'));}
  if(scenario==='new-shared'){await page.screenshot({path:'test-results/due-shared-invoices.png'});await page.setViewportSize({width:390,height:844});assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth));assert.ok(await page.locator('#receiveDialog .due-dialog-body').evaluate(e=>e.scrollWidth<=e.clientWidth));await page.screenshot({path:'test-results/due-shared-invoices-mobile.png'});assert.ok(await page.evaluate(()=>document.querySelector('.due-shop-invoices').getBoundingClientRect().bottom<=document.querySelector('.receive-delivery-panel').getBoundingClientRect().top));}
  assert.deepEqual(errors,[]);await page.close();
 }
 console.log('PASS: separate Same Shop/Different Shops interfaces, draft/file retention across modes, one upload for five categories, per-product shop invoices, saved invoice links and no document resend.');
}finally{await browser.close();}})().catch(e=>{console.error(e);process.exit(1)});
