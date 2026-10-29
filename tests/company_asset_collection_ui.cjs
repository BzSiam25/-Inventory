const assert=require('node:assert/strict');
const path=require('node:path');
const os=require('node:os');
const fs=require('node:fs');
const {chromium}=require('playwright');
(async()=>{
 const browser=await chromium.launch({headless:true,executablePath:process.env.BROWSER_EXECUTABLE||'C:/Program Files (x86)/Microsoft/Edge/Application/msedge.exe'});
 try {
  const page=await browser.newPage({viewport:{width:1280,height:900}});
  const errors=[];page.on('pageerror',error=>errors.push(error.message));
  const rows=[['Laptop',12,3],['Printer',4,1],['Server',2,0]];
  await page.setContent('<html><body><main class="vd-main"><div class="vd-header"><h1 class="vd-title">Asset Overview</h1></div><section class="card"><div class="card-header"><label>Category Directory <input id="categoryTableSearch" placeholder="Filter category…"></label></div><div class="card-body"><div class="table-responsive"><table id="categoryOverviewTable"><thead><tr><th>#</th><th>Category Name</th><th>Assigned</th><th>Stock</th><th>Activity</th><th>Actions</th></tr></thead><tbody>'+rows.map(([name,assigned,stock],i)=>'<tr><td>'+(i+1)+'</td><td><div class="d-flex cat-cell-wrapper"><span class="cat-icon-box">'+name.slice(0,2)+'</span><div><a class="cat-title-link" href="item.php?company=HO&category='+name.toLowerCase()+'">'+name+'</a><div><code>'+name.toLowerCase()+'</code></div></div></div></td><td data-order="'+assigned+'"><span class="badge">'+assigned+' Assigned</span></td><td data-order="'+stock+'"><span class="badge">'+stock+' In Stock</span></td><td data-order="'+(100-i)+'">Today</td><td><div class="d-inline-flex"><a class="btn btn-outline-primary" href="item.php?action=view&company=HO&category='+name.toLowerCase()+'">View</a><a class="btn btn-outline-success" href="item.php?action=entry&company=HO&category='+name.toLowerCase()+'">Add</a><div class="dropdown"><button class="btn" data-bs-toggle="dropdown">More</button><ul class="dropdown-menu"><li><button class="dropdown-item btn-delete-cat-trigger" data-cat-id="'+(i+1)+'">Delete category</button></li></ul></div></div></td></tr>').join('')+'</tbody></table></div></div></section></main></body></html>');
  await page.addStyleTag({url:'https://cdn.jsdelivr.net/npm/bootstrap@5.3.0-alpha3/dist/css/bootstrap.min.css'});
  await page.addStyleTag({content:fs.readFileSync(path.join(__dirname,'../css/company_asset_collection.css'),'utf8')});
  for(const url of ['https://code.jquery.com/jquery-3.7.1.min.js','https://cdn.jsdelivr.net/npm/bootstrap@5.3.0-alpha3/dist/js/bootstrap.bundle.min.js','https://cdn.datatables.net/1.13.6/js/jquery.dataTables.min.js'])await page.addScriptTag({url});
  await page.evaluate(()=>{
   window.testTable=jQuery('#categoryOverviewTable').DataTable({pageLength:2,order:[[1,'asc']],columnDefs:[{targets:[0,5],orderable:false}]});
   jQuery('#categoryTableSearch').on('input',function(){testTable.search(this.value).draw()});
   document.addEventListener('click',e=>{const b=e.target.closest('.btn-delete-cat-trigger');if(b)window.testDeleteId=b.dataset.catId});
  });
  await page.addScriptTag({path:path.join(__dirname,'../js/company_asset_collection.js')});
  await page.waitForSelector('.cw-tab');
  assert.equal(await page.locator('.cw-tab').count(),3,'All categories remain available across DataTables pages');
  assert.equal(await page.locator('#categoryOverviewTable').isVisible(),false);
  assert.equal(await page.locator('.cw-stage').count(),1,'Only one category workspace is displayed');
  await page.locator('.cw-sort select').selectOption('assigned');
  assert.match(await page.locator('.cw-stage h2').innerText(),/Laptop/);
  await page.getByRole('button',{name:'Next category',exact:true}).click();
  assert.equal(await page.locator('.cw-stage h2').innerText(),'Printer');
  await page.getByRole('tab',{name:'Printer',exact:true}).press('End');
  assert.equal(await page.locator('.cw-stage h2').innerText(),'Server');
  await page.locator('#categoryTableSearch').fill('Server');assert.equal(await page.locator('.cw-tab').count(),1);
  assert.equal(await page.locator('.cw-actions a').first().getAttribute('href'),'item.php?action=view&company=HO&category=server');
  await page.locator('.cw-actions [data-bs-toggle=dropdown]').click();
  await page.getByRole('button',{name:'Delete category',exact:true}).click();assert.equal(await page.evaluate(()=>window.testDeleteId),'3');
  await page.locator('#categoryTableSearch').fill('none');assert.equal(await page.locator('.cw-empty').isVisible(),true);
  await page.locator('#categoryTableSearch').fill('');
  assert.equal(await page.locator('.cw-tab').count(),3);
  assert.equal(await page.evaluate(()=>testTable.rows().count()),3);
  await page.evaluate(()=>{
    const names=['Accessories and Others','Attendance Device','CCTV Camera','Desktop-PC','DVR-NVR','Firewall','PABX','Photocopier','Projector','Router and AP','Scanner','Smart TV','Starlink Device','Switch','UPS'];
    names.forEach((name,index)=>{const row=testTable.row(0).node().cloneNode(true);const link=row.cells[1].querySelector('.cat-title-link');link.textContent=name;link.href='item.php?company=HO&category=test-'+index;testTable.row.add(row);});testTable.draw();
  });
  assert.equal(await page.locator('.cw-tab').count(),18);
  await page.locator('.cw-tab[aria-selected=true]').press('Home');
  assert.equal(await page.locator('.cw-tab:visible').count(),10);
  async function assertNodesDoNotOverlap(){
    const rects=await page.locator('.cw-tab:visible').evaluateAll(nodes=>nodes.map(n=>{const b=n.getBoundingClientRect();return {x:b.x,y:b.y,right:b.right,bottom:b.bottom,name:n.textContent}}));
    for(let i=0;i<rects.length;i++)for(let j=i+1;j<rects.length;j++)assert.ok(!(rects[i].x<rects[j].right&&rects[i].right>rects[j].x&&rects[i].y<rects[j].bottom&&rects[i].bottom>rects[j].y),'Overlapping category nodes: '+rects[i].name+' / '+rects[j].name);
  }
  await assertNodesDoNotOverlap();
  await page.getByRole('button',{name:'Next category group',exact:true}).click();
  assert.equal(await page.locator('.cw-tab:visible').count(),8);
  await assertNodesDoNotOverlap();
  await page.screenshot({path:path.join(os.tmpdir(),'inventory-category-collection.png'),fullPage:true});
  await page.setViewportSize({width:390,height:844});
  await page.waitForFunction(()=>document.querySelectorAll('.cw-tab:not([hidden])').length===6);
  await assertNodesDoNotOverlap();
  await page.screenshot({path:path.join(os.tmpdir(),'inventory-category-compass-mobile.png'),fullPage:true});
  // Verify the collection stays within the mobile viewport.
  const workspace=await page.locator('.category-workspace').boundingBox();assert.ok(workspace.width<=390);
  assert.deepEqual(errors,[]);
  console.log('PASS: category tabs, keyboard navigation, search, numeric sorting, all-page category access, preserved links and dropdown actions.');
  console.log(path.join(os.tmpdir(),'inventory-category-collection.png'));
 }finally{await browser.close()}
})().catch(e=>{console.error(e.message);process.exitCode=1});
