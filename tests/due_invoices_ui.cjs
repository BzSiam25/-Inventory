const fs=require('fs'),{chromium}=require('playwright');
(async()=>{const browser=await chromium.launch({headless:true,executablePath:'C:/Program Files (x86)/Microsoft/Edge/Application/msedge.exe'});try{
 const source=fs.readFileSync('due_products.php','utf8');const start=source.indexOf('<dialog id="receiveDialog"');const dialog=source.slice(start,source.indexOf('</dialog>',start)+9).replace(/<\?=[\s\S]*?\?>/g,'TEST-CSRF');
 for(const mode of ['saved','exhausted','new','other-product']){
  const page=await browser.newPage();await page.setContent('<button data-action="open-receive" data-req-id="TEST-REQ" data-item-id="11" data-due-qty="'+(mode==='new'?5:1)+'" data-company="HO" data-item-name="Mouse">Receive</button>'+dialog);
  await page.evaluate(mode=>{
   window.dueReceiptConfig={companies:{HO:'Head Office'},restrictedCompany:null,today:'2026-11-03'};
   const invoice={id:1,vendor_name:'Saved Shop',invoice_no:'INV-1',documents:[{payment_slip_path:'uploads/test.pdf'}],items:{11:{quantity:mode==='exhausted'?4:5,received:4,remaining:mode==='exhausted'?0:1,total_covered:mode==='exhausted'?4:5,last_receipt:{unit_price:'25.00',company_code:'HO'}}}};
   if(mode==='other-product'){invoice.items={12:invoice.items[11]};}
   window.fetch=async(url,options={})=>{
    if(url.startsWith('due_products.php?action='))return{ok:true,json:async()=>({status:'success',data:{requisition:{requisition_id:'TEST-REQ'},items:[{id:11,requested_qty:5,received_qty:mode==='new'?0:4,due_qty:mode==='new'?5:1}],invoices:mode==='new'?[]:[invoice],invoice_csrf:'TEST'}})};
    if(url==='requisition_invoice_save.php'){if(options.body.get('mode')!=='reuse_remaining'||options.body.get('expected_quantity')!=='4')throw Error('Wrong reuse adjustment');invoice.items[11].quantity=5;invoice.items[11].total_covered=5;invoice.items[11].remaining=1;return{ok:true,json:async()=>({success:true,invoices:[invoice]})};}
    if(url==='due_products.php'){window.sentReceipt=[...options.body.entries()].map(([k,v])=>[k,typeof v==='string'?v:{size:v.size}]);return{ok:true,json:async()=>({success:false,message:'TEST: receipt validated without saving'})};}
    throw Error('Unexpected URL');
   };
  },mode);
  await page.addScriptTag({path:'js/due-tracking.js'});await page.evaluate(()=>initReceiveDialog());await page.getByRole('button',{name:'Receive',exact:true}).click();await page.locator('.receipt-entry').waitFor();
  if(mode==='new'||mode==='other-product'){
   if(mode==='other-product'){if(await page.locator('[name="entries[0][invoice_id]"]').inputValue()!==''||await page.locator('#dueSavedInvoiceStatus').textContent().then(text=>text.includes('Saved Shop')))throw Error('Unrelated product invoice leaked into receiving');}
   const receiving=mode==='other-product'?1:4;await page.locator('[name="entries[0][quantity]"]').fill(String(receiving));if(await page.locator('[name="entries[0][invoice_coverage]"]').inputValue()!=='5')throw Error('Receiving four changed full invoice coverage');
   if(await page.locator('[data-unit-serial]').count()!==receiving)throw Error('Unit serial fields do not match the valid receiving quantity');
   if(!await page.locator('[name="entry_documents[0][]"]').evaluate(i=>i.required))throw Error('New invoice upload no longer required');
  }else{
   if(mode==='exhausted')await page.getByRole('button',{name:'Use same invoice for remaining 1',exact:true}).click();
   await page.waitForFunction(()=>document.querySelector('[name="entries[0][invoice_id]"]').value==='1');
   if(!await page.locator('[name="entries[0][invoice_id]"] option[value=""]').evaluate(option=>option.disabled))throw Error('Fully invoiced product still allows duplicate coverage');
   if(await page.locator('[name="entries[0][vendor]"]').inputValue()!=='Saved Shop'||await page.locator('[name="entries[0][invoice]"]').inputValue()!=='INV-1'||await page.locator('[name="entries[0][unit_price]"]').inputValue()!=='25.00')throw Error('Saved fields not restored');
   if(!await page.locator('[name="entry_documents[0][]"]').isDisabled())throw Error('Saved invoice still asks for a file');
   await page.locator('[data-unit-serial]').first().fill('NEW-LAST-UNIT');await page.getByRole('button',{name:'Confirm & Push to Stock-In',exact:true}).click();await page.getByRole('alert').filter({hasText:'TEST: receipt validated'}).waitFor();
   const sent=await page.evaluate(()=>window.sentReceipt);if(!sent.some(([k,v])=>k==='entries[0][invoice_id]'&&v==='1')||sent.some(([k])=>k.startsWith('entry_documents')))throw Error('Reuse submission lost invoice ID or sent a file');
  }
  await page.close();
 }
 console.log('PASS: Due popup restores saved fields, reuses exhausted coverage without a file and keeps full invoice quantity when receiving four of five.');
}finally{await browser.close();}})().catch(e=>{console.error(e.message);process.exit(1);});
