const assert=require('node:assert/strict');
const {chromium}=require('playwright');
const path=require('node:path');
(async()=>{
 const browser=await chromium.launch({headless:true,executablePath:process.env.BROWSER_EXECUTABLE||'C:/Program Files (x86)/Microsoft/Edge/Application/msedge.exe'});
 try{
  const page=await browser.newPage({viewport:{width:1200,height:900}});
  const state={assigned:2,stock:3,fail:false,requests:0};
  function rows(){return [['Laptop',1,1],['Router',state.assigned,state.stock]].map(([name,assigned,stock],i)=>`<tr><td>${i+1}</td><td><div class="cat-icon-box"></div><a class="cat-title-link" href="item.php?company=HO&category=${name.toLowerCase()}">${name}</a></td><td data-order="${assigned}">${assigned} Assigned</td><td data-order="${stock}">${stock} In Stock</td><td data-order="1700000000" data-activity-label="27 Oct 2026 · 03:30 PM" data-activity-iso="2026-10-27T15:30:00+06:00"></td><td><a href="item.php?company=HO&category=${name.toLowerCase()}">View</a></td></tr>`).join('')}
  await page.route('http://inventory.test/**',async route=>{
   const url=new URL(route.request().url());
   if(url.searchParams.has('live_overview')){
    state.requests++;if(state.fail)return route.fulfill({status:503,contentType:'application/json',body:JSON.stringify({success:false})});
    const html=rows();return route.fulfill({contentType:'application/json',body:JSON.stringify({success:true,company:'HO',category_count:2,assigned_total:state.assigned+1,refreshed_at:new Date().toISOString(),signature:html,rows_html:html})});
   }
   return route.fulfill({contentType:'text/html',body:`<html><body><span id="overviewCategoryCount">2</span><span id="overviewAssignedCount">3</span><input id="categoryTableSearch"><div class="card"><div class="table-responsive"><table id="categoryOverviewTable" data-company="HO" data-overview-error="0" data-refreshed-at="${new Date().toISOString()}"><thead><tr><th>#</th><th>Category</th><th>Assigned</th><th>Stock</th><th>Activity</th><th>Actions</th></tr></thead><tbody>${rows()}</tbody></table></div></div></body></html>`});
  });
  await page.goto('http://inventory.test/view_details.php?company=HO');
  await page.addScriptTag({url:'https://code.jquery.com/jquery-3.7.1.min.js'});
  await page.addScriptTag({url:'https://cdn.datatables.net/1.13.6/js/jquery.dataTables.min.js'});
  await page.evaluate(()=>{window.testTable=jQuery('#categoryOverviewTable').DataTable({order:[[1,'asc']]});jQuery('#categoryTableSearch').on('input',function(){testTable.search(this.value).draw()})});
  await page.addStyleTag({path:path.join(__dirname,'../css/company_asset_collection.css')});
  await page.addScriptTag({path:path.join(__dirname,'../js/company_asset_collection.js')});
  await page.waitForFunction(()=>document.querySelector('.cw-live-state')?.textContent.startsWith('Live'));
  await page.getByRole('tab',{name:'Router',exact:true}).click();
  state.assigned=6;state.stock=8;
  await page.getByRole('button',{name:'Refresh inventory now'}).click();
  await page.waitForFunction(()=>document.querySelector('.cw-stock strong')?.textContent==='8');
  assert.equal(await page.locator('.cw-stage h2').innerText(),'Router');
  assert.equal(await page.locator('#overviewAssignedCount').innerText(),'7');
  assert.equal(await page.locator('.cw-activity-value').innerText(),'27 Oct 2026 · 03:30 PM');
  state.stock=11;
  await page.waitForFunction(()=>document.querySelector('.cw-stock strong')?.textContent==='11',null,{timeout:20000});
  state.fail=true;
  await page.getByRole('button',{name:'Refresh inventory now'}).click();
  await page.waitForSelector('.cw-live-state.is-stale');
  assert.match(await page.locator('.cw-live-state').getAttribute('title'),/last successful database check/);
  assert.equal(await page.locator('.cw-stock strong').innerText(),'11','Keep last verified value visibly marked stale');
  state.fail=false;state.stock=12;
  await page.locator('#categoryTableSearch').fill('Router');
  await page.getByRole('button',{name:'Refresh inventory now'}).click();
  await page.waitForFunction(()=>document.querySelector('.cw-stock strong')?.textContent==='12');
  assert.equal(await page.locator('.cw-tab').count(),1,'Search survives live refresh');
  assert.equal(await page.locator('#categoryTableSearch').inputValue(),'Router');
  assert.equal(await page.locator('.cw-live-state.is-stale').count(),0);
  assert.ok(state.requests>=5);
  console.log('PASS: initial database sync, manual refresh, automatic 15-second refresh, active category/search preservation, failure indicator and recovery.');
 }finally{await browser.close()}
})().catch(e=>{console.error(e);process.exitCode=1});
