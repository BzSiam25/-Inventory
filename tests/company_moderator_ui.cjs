const fs=require('fs'),path=require('path'),assert=require('node:assert/strict'),{chromium}=require('playwright');
(async()=>{const browser=await chromium.launch({headless:true,executablePath:require('./qa/runtime.cjs').browserExecutable});try{
 const page=await browser.newPage({viewport:{width:1366,height:768}}),errors=[];page.on('pageerror',e=>errors.push(e.message));
 await page.route('**/*',r=>{const u=new URL(r.request().url());if(u.hostname==='moderator.test'&&u.pathname==='/')return r.fulfill({contentType:'text/html',body:fs.readFileSync('test-results/company-access-ho.html')});
  if(u.href.includes('bootstrap.min.css'))return r.fulfill({contentType:'text/css',body:fs.readFileSync('test-results/bootstrap-due.css')});if(u.href.includes('bootstrap.bundle.min.js'))return r.fulfill({contentType:'text/javascript',body:fs.readFileSync('test-results/bootstrap-access.js')});
  const file=path.join(process.cwd(),decodeURIComponent(u.pathname));if(u.hostname==='moderator.test'&&fs.existsSync(file)&&fs.statSync(file).isFile())return r.fulfill({body:fs.readFileSync(file),contentType:u.pathname.endsWith('.css')?'text/css':u.pathname.endsWith('.js')?'text/javascript':'image/png'});return r.fulfill({body:''});
 });
 await page.goto('http://moderator.test/');assert.equal(await page.locator('#superadmins-tab').count(),0);assert.equal(await page.locator('[data-company-panel]').count(),1);
 await page.locator('[data-bs-target="#assignModeratorModal"]').first().click();await page.locator('#assignModeratorModal').waitFor({state:'visible'});
 assert.equal(await page.locator('#modal_factory_name').inputValue(),'HO');assert.deepEqual(await page.locator('#modal_role option').evaluateAll(nodes=>nodes.map(n=>n.value)),['moderator']);
 const delegable = ['assets','asset_drafts','employees','transfers','stock_in','all_data','purchases','receiving','req_history','returns','company_stock_report','main_stock'];
 assert.deepEqual((await page.locator('[name="modules[]"]').evaluateAll(inputs=>inputs.map(input=>input.value))).sort(), delegable.sort());
 await page.locator('[data-access-select="all"]').click();assert.equal(await page.locator('[name="modules[]"]:checked').count(),delegable.length);
 await page.locator('[data-access-select="none"]').click();assert.equal(await page.locator('[name="modules[]"]:checked').count(),0);
 await page.locator('[name="modules[]"][value="assets"]').check();assert.equal(await page.locator('#moduleSelectionCount').innerText(),`1 of ${delegable.length} selected`);
 await page.screenshot({path:'test-results/company-moderator-desktop.png'});
 await page.setViewportSize({width:390,height:844});await page.screenshot({path:'test-results/company-moderator-mobile.png'});assert.ok(await page.locator('#assignModeratorModal .modal-content').evaluate(e=>e.scrollWidth<=e.clientWidth+1));
 assert.deepEqual(errors,[]);console.log('PASS: company preselected, moderator-only role, only delegable modules, select/clear counts and responsive moderator form.');
}finally{await browser.close();}})().catch(e=>{console.error(e);process.exitCode=1});
