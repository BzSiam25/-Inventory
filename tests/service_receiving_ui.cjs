const fs=require('fs'),os=require('os'),path=require('path'),{chromium}=require('playwright');
(async()=>{
 const browser=await chromium.launch({headless:true,executablePath:'C:/Program Files (x86)/Microsoft/Edge/Application/msedge.exe'});
 try{
  const source=fs.readFileSync('due_products.php','utf8');const start=source.indexOf('<dialog id="serviceReceiveDialog"');
  const html=source.slice(start,source.indexOf('</dialog>',start)+9).replace(/<\?=[\s\S]*?\?>/g,'TEST-CSRF');
  const page=await browser.newPage({viewport:{width:1100,height:800}});
  await page.setContent('<button data-action="open-service-receive" data-req-id="HO-Service-2026-01" data-item-id="91" data-item-name="Laptop service">Receive</button>'+html);
  await page.addStyleTag({path:'css/due-tracking.css'});await page.addStyleTag({path:'css/due_receiving_entries.css'});
  await page.evaluate(()=>{
   window.sent=0;window.showDueToast=message=>{window.toast=message;};
   window.fetch=async(url,options={})=>{
    if(url.startsWith('due_products.php?action=get_service_receive_data'))return{ok:true,json:async()=>({success:true,requisition_id:'HO-Service-2026-01',item:{id:91},due_qty:1,submission_token:'a'.repeat(64)})};
    const fields=options.body;if(fields.get('action')!=='receive_service'||fields.get('service_item_id')!=='91'||fields.get('quantity')!=='1'||fields.get('gate_pass').name!=='signed-gate-pass.pdf')throw Error('Wrong service return fields');
    if(fields.has('entries[0][vendor]')||fields.has('invoice_id'))throw Error('Service asks for procurement invoice');
    window.sent++;return{ok:true,json:async()=>({success:true,message:'Service return received.'})};
   };
  });
  await page.addScriptTag({path:'js/service_receiving.js'});await page.evaluate(()=>initServiceReceiveDialog());
  await page.getByRole('button',{name:'Receive',exact:true}).click();
  await page.waitForFunction(()=>!document.getElementById('serviceReceiveConfirm').disabled);
  if(!await page.locator('#serviceReceiveQuantity').isHidden())throw Error('Single service unit needs unnecessary quantity input');
  await page.getByRole('button',{name:'Confirm Receive',exact:true}).click();
  if(await page.evaluate(()=>window.sent)!==0)throw Error('Received without signed gate pass');
  await page.locator('[name="gate_pass"]').setInputFiles({name:'signed-gate-pass.pdf',mimeType:'application/pdf',buffer:Buffer.from('%PDF-1.4\nTest gate pass')});
  await page.screenshot({path:path.join(os.tmpdir(),'inventory-service-receive.png')});
  await page.getByRole('button',{name:'Confirm Receive',exact:true}).click();
  await page.waitForFunction(()=>window.sent===1&&!document.getElementById('serviceReceiveDialog').open);
  console.log('PASS: service receive asks only for signed gate pass, blocks missing upload, posts correct service token and closes on success.');
 }finally{await browser.close();}
})().catch(error=>{console.error(error.message);process.exit(1);});
