const assert=require('node:assert/strict');
const path=require('node:path');
const {chromium}=require('playwright');
(async()=>{
 const browser=await chromium.launch({headless:true,executablePath:process.env.BROWSER_EXECUTABLE||'C:/Program Files (x86)/Microsoft/Edge/Application/msedge.exe'});
 try{
  const page=await browser.newPage({viewport:{width:1400,height:1000}});
  await page.setContent('<style>.modal-dialog{position:fixed;left:180px;top:120px;width:900px;height:650px}.modal-content{position:relative;width:100%;height:100%}</style><div id="receiveModal"><div class="modal-dialog"><div class="modal-content"><header>Receive</header></div></div></div>');
  await page.addStyleTag({path:path.join(__dirname,'../css/requisition_vendor_receiving.css')});
  await page.addScriptTag({path:path.join(__dirname,'../js/requisition_vendor_receiving.js')});
  for(const direction of ['n','s','e','w','ne','nw','se','sw']){
   await page.locator('.modal-dialog').evaluate(n=>n.style.cssText='position:fixed!important;left:180px!important;top:120px!important;width:900px!important;height:650px!important;margin:0!important');
   const before=await page.locator('.modal-dialog').boundingBox();
   const handle=await page.locator(`[data-resize-direction="${direction}"]`).boundingBox();
   const dx=direction.includes('w')?30:direction.includes('e')?-30:0;
   const dy=direction.includes('n')?30:direction.includes('s')?-30:0;
   await page.mouse.move(handle.x+handle.width/2,handle.y+handle.height/2);await page.mouse.down();
   await page.mouse.move(handle.x+handle.width/2+dx,handle.y+handle.height/2+dy,{steps:3});await page.mouse.up();
   const after=await page.locator('.modal-dialog').boundingBox();
   if(dx)assert.ok(after.width<before.width,direction+' changes width');
   if(dy)assert.ok(after.height<before.height,direction+' changes height');
   assert.ok(after.x>=8 && after.y>=8 && after.x+after.width<=1392 && after.y+after.height<=992);
  }
  console.log('PASS: all four edges and four corners resize within viewport.');
 }finally{await browser.close()}
})().catch(e=>{console.error(e);process.exit(1)});
