const fs=require('fs'),path=require('path'),assert=require('node:assert/strict'),{chromium}=require('playwright');
const {execFileSync}=require('node:child_process');
const xamppPhp='C:/xampp/php/php.exe';
const php=process.env.PHP_BINARY||(fs.existsSync(xamppPhp)?xamppPhp:'php');
const moduleAccess=path.resolve(__dirname,'../module_access.php').replace(/\\/g,'/');
const expectedModules=JSON.parse(execFileSync(php,['-r','require $argv[1]; echo json_encode(array_keys(inventory_modules()));',moduleAccess],{encoding:'utf8'})).sort();
async function openAssignDialog(page, trigger) {
  const dialog = page.locator('#assignModeratorModal');
  await dialog.evaluate(element => {
    delete element.dataset.qaShown;
    delete element.dataset.qaHidden;
    element.addEventListener('shown.bs.modal', () => { element.dataset.qaShown = 'true'; }, { once: true });
    element.addEventListener('hidden.bs.modal', () => { element.dataset.qaHidden = 'true'; }, { once: true });
  });
  await trigger.click();
  await dialog.and(page.locator('[data-qa-shown="true"]')).waitFor({ state: 'visible' });
  return dialog;
}

async function closeAssignDialog(dialog) {
  await dialog.locator('.btn-close').click();
  await dialog.and(dialog.page().locator('[data-qa-hidden="true"]')).waitFor({ state: 'attached' });
  assert.equal(await dialog.isVisible(), false);
}

(async()=>{const b=await chromium.launch({headless:true,executablePath:require('./qa/runtime.cjs').browserExecutable});try{const p=await b.newPage({viewport:{width:1440,height:1000}});const errors=[];p.on('pageerror',e=>errors.push(e.message));await p.route('**/*',r=>{const u=new URL(r.request().url());if(u.hostname==='access.test'&&u.pathname==='/')return r.fulfill({contentType:'text/html',body:fs.readFileSync('test-results/company-access.html')});if(u.pathname==='/company_admins_logs.php'&&u.searchParams.get('action')==='employee_profile')return r.fulfill({contentType:'application/json',body:JSON.stringify({success:true,employee:{name:'Employee directory name',emp_id:u.searchParams.get('emp_id'),designation:'IT Officer',department:'IT',section:'Support',company:'HO',email:'fixture@example.test',date_of_joining:'2020-01-01'}})});if(u.href.includes('bootstrap.min.css'))return r.fulfill({contentType:'text/css',body:fs.readFileSync('test-results/bootstrap-due.css')});if(u.href.includes('bootstrap.bundle.min.js'))return r.fulfill({contentType:'text/javascript',body:fs.readFileSync('test-results/bootstrap-access.js')});const f=path.join(process.cwd(),decodeURIComponent(u.pathname));if(u.hostname==='access.test'&&fs.existsSync(f)&&fs.statSync(f).isFile())return r.fulfill({body:fs.readFileSync(f),contentType:u.pathname.endsWith('.css')?'text/css':u.pathname.endsWith('.js')?'text/javascript':'image/png'});return r.fulfill({body:''});});await p.goto('http://access.test/');
const workspace=p.locator('#companyAccessSelect');
const accountRole=p.getByLabel('Account role');
const search=p.getByLabel('Find an account');
const activeCompany=p.locator('[data-company-panel]:visible');
const visibleAccounts=()=>activeCompany.locator('[data-account-role]:visible strong').allTextContents();
await workspace.selectOption('HO');
assert.deepEqual(await visibleAccounts(),['QA Company Admin','QA Company Moderator']);
await accountRole.selectOption('moderator');
assert.deepEqual(await visibleAccounts(),['QA Company Moderator']);
assert.equal(await activeCompany.locator('.company-account-count').innerText(),'1 account');
await search.fill('90901903');
assert.deepEqual(await visibleAccounts(),[]);
assert.match(await activeCompany.locator('.company-account-empty').innerText(),/No accounts match your search/);
await search.fill('90901902');
assert.deepEqual(await visibleAccounts(),['QA Company Moderator']);
await workspace.selectOption('KTL');
assert.deepEqual(await visibleAccounts(),['QA Branch Moderator']);
await accountRole.selectOption('admin');
assert.deepEqual(await visibleAccounts(),[]);
assert.match(await activeCompany.locator('.company-account-empty').innerText(),/No company admins in this company/);
await workspace.selectOption('HO');
assert.deepEqual(await visibleAccounts(),['QA Company Admin']);
await accountRole.selectOption('');
await p.waitForTimeout(400);await p.screenshot({path:'test-results/company-access-desktop.png',fullPage:true});await openAssignDialog(p,p.locator('.open-assign-modal-btn').first());assert.deepEqual((await p.locator('[name="modules[]"]').evaluateAll(boxes=>boxes.map(box=>box.value))).sort(),expectedModules);assert.equal(await p.locator('[name="modules[]"]:checked').count(),0);await p.locator('[data-access-select="all"]').click();assert.equal(await p.locator('[name="modules[]"]:checked').count(),expectedModules.length);await p.locator('[data-access-select="none"]').click();await p.locator('[name="modules[]"][value="receiving"]').check();assert.match(await p.locator('#moduleSelectionCount').innerText(),/^1 of/);await p.setViewportSize({width:1366,height:768});
const panes=p.locator('.account-panel-scroll');assert.equal(await panes.count(),2);
await panes.evaluateAll(nodes=>nodes.forEach(pane=>{pane.scrollTop=0;}));
const headingTop=await p.locator('.account-modules .access-section-heading').evaluate(e=>e.getBoundingClientRect().top);
await panes.nth(0).evaluate(e=>e.scrollTop=e.scrollHeight);assert.ok(await panes.nth(0).evaluate(e=>e.scrollTop)>0);assert.equal(await panes.nth(1).evaluate(e=>e.scrollTop),0);
await panes.nth(1).evaluate(e=>e.scrollTop=e.scrollHeight);assert.ok(await panes.nth(1).evaluate(e=>e.scrollTop)>0);assert.equal(await p.locator('.account-modules .access-section-heading').evaluate(e=>e.getBoundingClientRect().top),headingTop);
await panes.evaluateAll(nodes=>nodes.forEach(e=>e.scrollTop=0));await p.screenshot({path:'test-results/company-access-modal.png'});await closeAssignDialog(p.locator('#assignModeratorModal'));const edit=p.locator('.edit-user-btn').first();if(await edit.count()){const raw=await edit.getAttribute('data-modules');await openAssignDialog(p,edit);if(raw!=='null')assert.equal(await p.locator('[name="modules[]"]:checked').count(),JSON.parse(raw).length);await closeAssignDialog(p.locator('#assignModeratorModal'));}await p.locator('#superadmins-tab').click();await p.waitForTimeout(450);assert.ok(await p.locator('.superadmin-person').count()>0);assert.ok(await p.locator('.superadmin-person').first().evaluate(e=>e.getBoundingClientRect().height)<100);await p.screenshot({path:'test-results/company-access-superadmins.png',fullPage:true});await p.locator('.superadmin-person').first().press('Enter');await p.locator('#employeeAccountProfileFields dd').first().waitFor();assert.equal(await p.locator('#employeeAccountProfileFields dd').count(),8);assert.equal(await p.locator('#employeeAccountProfileFields dd').first().innerText(),'Employee directory name');assert.equal(await p.locator('#employeeAccountProfileFields dd').nth(2).innerText(),'IT Officer');await p.waitForTimeout(250);await p.screenshot({path:'test-results/company-access-employee.png'});await p.locator('#employeeAccountProfile .btn-close').click();await p.locator('#employeeAccountProfile').waitFor({state:'hidden'});await p.locator('#logs-tab').click();assert.equal(await p.locator('#logs-content').isVisible(),true);await p.locator('#directory-tab').click();await p.locator('#companyAccessSelect').selectOption({index:1});assert.equal(await p.locator('[data-company-panel]:visible').count(),1);if(!(await p.locator('[data-company-panel]:visible .company-access-table tbody tr').count()))assert.equal(await p.locator('[data-company-panel]:visible .company-account-empty').isVisible(),true);await openAssignDialog(p,p.locator('[data-company-panel]:visible .open-assign-modal-btn'));assert.equal(await p.locator('#modal_factory_name').inputValue(),await p.locator('#companyAccessSelect').inputValue());await closeAssignDialog(p.locator('#assignModeratorModal'));await p.locator('#companyAccessSelect').selectOption({index:0});await p.setViewportSize({width:390,height:844});const closeSidebar=p.locator('#closeSidebarBtn');if(await closeSidebar.count())await closeSidebar.evaluate(e=>e.click());await p.waitForTimeout(350);assert.ok(await p.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1));await openAssignDialog(p,p.locator('.open-assign-modal-btn').first());await p.waitForTimeout(350);assert.ok(await p.locator('#assignModeratorModal .modal-footer').evaluate(e=>e.getBoundingClientRect().bottom<=innerHeight));await p.screenshot({path:'test-results/company-access-mobile.png'});assert.ok(await p.locator('#assignModeratorModal .modal-content').evaluate(e=>e.scrollWidth<=e.clientWidth+1));assert.deepEqual(errors,[]);console.log('PASS: independently scrolling account/module panes, fixed headings, bulk selection, edit values, compact administrator directory, employee profiles, company switching and desktop/mobile layout.');}finally{await b.close();}})().catch(e=>{console.error(e);process.exitCode=1});
