const fs=require('fs'),assert=require('node:assert/strict'),{chromium}=require('playwright');
(async()=>{const browser=await chromium.launch({headless:true,executablePath:require('./qa/runtime.cjs').browserExecutable});try{
 const page=await browser.newPage({viewport:{width:1366,height:768}}),source=fs.readFileSync('due_products.php','utf8'),start=source.indexOf('<dialog id="receiveDialog"');const html=source.slice(start,source.indexOf('</dialog>',start)+9).replace(/<\?=[\s\S]*?\?>/g,'TEST');
 await page.setContent(html);for(const style of ['css/due-tracking.css','css/due_receiving_entries.css','css/receive_window.css'])await page.addStyleTag({path:style});await page.addScriptTag({path:'js/receive_window.js'});await page.evaluate(()=>{const d=document.querySelector('#receiveDialog');d.classList.add('has-shop-mode');d.showModal();});
 const dialog=page.locator('#receiveDialog');assert.equal(await page.locator('[data-resize-edge]').count(),8);
 const rect=()=>dialog.boundingBox();
 async function dragEdge(edge,dx,dy){const handle=page.locator('[data-resize-edge="'+edge+'"]'),box=await handle.boundingBox();await page.mouse.move(box.x+box.width/2,box.y+box.height/2);await page.mouse.down();await page.mouse.move(box.x+box.width/2+dx,box.y+box.height/2+dy,{steps:5});await page.mouse.up();}
 let before=await rect();await dragEdge('e',-100,0);let after=await rect();assert.ok(after.width<before.width-80);assert.ok(Math.abs(after.x-before.x)<2);
 before=after;await dragEdge('w',60,0);after=await rect();assert.ok(after.width<before.width-45);assert.ok(after.x>before.x+45);
 before=after;await dragEdge('n',0,50);after=await rect();assert.ok(after.height<before.height-40);assert.ok(after.y>before.y+40);
 before=after;await dragEdge('s',0,-45);after=await rect();assert.ok(after.height<before.height-35);
 before=after;await dragEdge('se',45,35);after=await rect();assert.ok(after.width>before.width+35&&after.height>before.height+25);
 const heading=page.locator('.receive-window-heading');const h=await heading.boundingBox();before=after;await page.mouse.move(h.x+80,h.y+15);await page.mouse.down();await page.mouse.move(h.x+110,h.y+35,{steps:5});await page.mouse.up();after=await rect();assert.ok(after.x>before.x+20);
 before=after;await page.locator('.receive-maximize').click();after=await rect();assert.ok(after.width>=1340&&after.height>=740);await page.locator('.receive-maximize').click();after=await rect();assert.ok(Math.abs(after.width-before.width)<2);
 // Shrinking the window must switch the form to its single-column container layout.
 await dragEdge('e',-400,0);assert.equal(await page.locator('.due-dialog-body').evaluate(e=>getComputedStyle(e).gridTemplateColumns.split(' ').length),1);
 await page.setViewportSize({width:390,height:844});
 await page.waitForFunction(() => {
  const {left, top, right, bottom} = document.getElementById('receiveDialog').getBoundingClientRect();
  return left >= 0 && top >= 0 && right <= innerWidth + 1 && bottom <= innerHeight + 1;
 });
 assert.ok(await page.locator('.due-dialog-footer').isVisible());
 console.log('PASS: eight resize handles, all four edges, corner growth, header dragging, maximize/restore, responsive container layout and viewport clamping.');
}finally{await browser.close();}})().catch(e=>{console.error(e);process.exit(1)});
