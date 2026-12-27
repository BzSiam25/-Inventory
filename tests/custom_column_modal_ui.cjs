const fs=require('fs'),path=require('path'),assert=require('node:assert/strict'),{chromium}=require('playwright');
(async()=>{const browser=await chromium.launch({headless:true,executablePath:require('./qa/runtime.cjs').browserExecutable});try{
 const page=await browser.newPage({viewport:{width:1120,height:700}});
 await page.route('**/*',route=>{const u=new URL(route.request().url());
  if(u.hostname==='column.test'&&u.pathname==='/category_template.php')return route.fulfill({contentType:'text/html',body:fs.readFileSync('test-results/column-modal-page.html')});
  if(u.pathname.endsWith('/get_stock_in_assets.php'))return route.fulfill({contentType:'application/json',body:JSON.stringify({status:'success',count:0,items:[]})});
  if(u.href.includes('bootstrap.min.css'))return route.fulfill({contentType:'text/css',body:fs.readFileSync('test-results/bootstrap-due.css')});if(u.href.includes('bootstrap.bundle.min.js'))return route.fulfill({contentType:'text/javascript',body:fs.readFileSync('test-results/bootstrap-access.js')});if(u.href.includes('jquery-'))return route.fulfill({contentType:'text/javascript',body:fs.readFileSync('test-results/typing-jquery.js')});
  const file=path.join(process.cwd(),decodeURIComponent(u.pathname));if(u.hostname==='column.test'&&fs.existsSync(file)&&fs.statSync(file).isFile())return route.fulfill({body:fs.readFileSync(file),contentType:u.pathname.endsWith('.css')?'text/css':u.pathname.endsWith('.js')?'text/javascript':'image/png'});return route.fulfill({body:''});
 });
 await page.goto('http://column.test/category_template.php?company=HO&category=bar-code-scanner&action=entry');
 assert.equal(await page.getByRole('button',{name:'Add Category Column',exact:true}).count(),0);
 assert.equal(await page.getByRole('button',{name:'Delete Category Column',exact:true}).count(),0);
 assert.equal(await page.locator('#ccAddModal,#deleteColumnDialog').count(),0);
 const deleteLink=page.locator('a[href*="asset_serial_columns.php"][href*="mode=delete"]');
 assert.equal(await deleteLink.count(),1,'Per-asset column deletion remains available.');
 assert.equal((await deleteLink.innerText()).trim(),'Delete Column','Super Admin retains direct deletion label.');
 console.log('PASS: category-wide column controls are absent from Add Asset while per-asset Super Admin deletion remains available.');
}finally{await browser.close();}})().catch(error=>{console.error(error);process.exitCode=1});
