const {spawn}=require('child_process'),assert=require('node:assert/strict'),fs=require('fs');
const { chromium } = require('playwright');
const { browserExecutable } = require('./qa/runtime.cjs');
(async()=>{
 const server=spawn(require('./qa/runtime.cjs').php,['-S','127.0.0.1:18765','tests/company_access_router.php'],{env:{...process.env,INVENTORY_ACCESS_TESTING:'1'},stdio:['ignore','pipe','pipe']});let errors='';server.stderr.on('data',v=>errors+=v);
 try{
  await new Promise((resolve,reject)=>{const timer=setTimeout(()=>reject(Error('Test server did not start: '+errors)),4000);server.stderr.on('data',v=>{if(v.toString().includes('Development Server')){clearTimeout(timer);resolve();}});server.on('error',reject)});
  const base='http://127.0.0.1:18765';
  const analytics = '/inventory_analytics.php?format=live';
  assert.equal((await fetch(base+analytics+'&_role=moderator')).status,403);
  const overview = await (await fetch(base+analytics+'&company=KTL')).json();
  assert.deepEqual(Object.keys(overview.offices),['HO']);
  assert.ok(overview.rows.every(r=>r.office==='HO'));
  assert.equal(overview.rows.reduce((n,r)=>n+r.qty,0),14);
  for (const [status,count] of Object.entries({'Assigned':2,'Old stock':1,'New stock':9,'Under repair':1,'Scrap':1})) {
   assert.equal(overview.rows.filter(r=>r.status===status).reduce((n,r)=>n+r.qty,0),count,status);
  }
  for (const tag of ['QA-REPORT-ASSIGNED','QA-REPORT-OLD','QA-SCRAP','QA-REPAIR']) {
   assert.equal(overview.rows.filter(r=>r.tag===tag).length,1,tag);
  }
  const globalOverview = await (await fetch(base+analytics+'&_role=super')).json();
  assert.deepEqual(globalOverview.activity.missing.filter(name=>!['Upgrades','IT clearance','Component movements'].includes(name)), []);
  assert.deepEqual(overview.activity.missing, []);
  const groups = globalOverview.activity.groups;
  assert.equal(groups.Repairs.find(r=>r.office==='HO').amount,12550);
  assert.equal(groups.Purchases.filter(r=>r.office==='HO').reduce((n,r)=>n+r.amount,0),50000);
  assert.equal(groups['Product requisitions'].find(r=>r.office==='HO' && r.status==='Partial').qty,1);
  assert.equal(groups['Email requisitions'].find(r=>r.office==='HO').status,'Completed');
  assert.equal(groups['Operation approvals'].find(r=>r.office==='HO').status,'Pending');
  assert.equal(groups.Transfers.reduce((n,r)=>n+r.qty,0),2);
  assert.equal(groups['Stock Out'].reduce((n,r)=>n+r.qty,0),10);
  assert.ok(!Object.hasOwn(overview.activity.groups,'Repairs'));
  assert.ok(Object.values(overview.activity.groups).flat().every(r=>r.office==='HO'));
  const limitedReport = await (await fetch(base+analytics+'&_role=moderator&_policy=report')).json();
  assert.deepEqual(limitedReport.activity.people,[]);
  assert.deepEqual(Object.keys(limitedReport.activity.groups),[]);
  assert.ok(globalOverview.rows.some(r=>r.office==='KTL' && r.qty===31));
  const probe=await fetch(base+'/dashboard.php?_probe=principal');assert.deepEqual(await probe.json(),{super:false,company:'HO',role:'admin'});
  const limited = await fetch(base+'/company_admins_logs.php?_policy=empty');
  assert.equal(limited.status, 200);
  const limitedHtml = await limited.text();
  const administration = limitedHtml.match(/id="administrationMenu"[^>]*>\s*<ul[^>]*>([\s\S]*?)<\/ul>/)?.[1] || '';
  assert.deepEqual([...administration.matchAll(/href="([^"?]+)"/g)].map(match => match[1]), ['manage_employees.php', 'inventory_operation_approvals.php', 'company_admins_logs.php']);
  assert.equal((await fetch(base+'/manage_employees.php?_policy=empty')).status, 200);
  assert.equal((await fetch(base+'/manage_employees.php?_role=moderator&_policy=empty')).status, 403);
  assert.equal((await fetch(base+'/company_stock_report.php?_role=moderator&_policy=report')).status, 200);
  assert.equal((await fetch(base+'/main_stock_in.php?_role=moderator&_policy=report')).status, 403);
  assert.equal((await fetch(base+'/employee_devices.php?_role=moderator&_policy=devices')).status, 200);
  assert.equal((await fetch(base+'/product_journey.php?_role=moderator&_policy=devices')).status, 403);
  const superAccess = await fetch(base+'/company_admins_logs.php?_role=super');
  assert.equal(superAccess.status, 200);
  const superAccessHtml = await superAccess.text();
  for (const key of ['employee_devices', 'company_stock_report', 'asset_drafts', 'main_stock', 'employees']) {
   assert.ok(superAccessHtml.includes(`name="modules[]" value="${key}"`), `${key} missing from Module Access`);
  }
  for(const route of ['/company_admins_logs.php?_role=moderator','/manage_companies.php','/manage_categories.php','/unknown.php']){const response=await fetch(base+route);assert.equal(response.status,403,route);}
  for (const role of ['admin', 'moderator']) {
   assert.equal((await fetch(base+'/asset_assignment_approvals.php?_role='+role)).status, 403);
  }
  const approvalQueue = await fetch(base+'/asset_assignment_approvals.php?_role=super&company=HO&category=1');
  assert.equal(approvalQueue.status, 200);
  const approvalHtml = await approvalQueue.text();
  assert.match(approvalHtml, /Pending requests \(1\)/);
  assert.match(approvalHtml, /QA Approval Server/);
  assert.doesNotMatch(approvalHtml, /QA Approval Laptop/);
  assert.match(approvalHtml, /data-asset-approval-count>2</);
  const draftUrl = base+'/laptop.php?action=entry&company=KTL&category=laptop&_office=KTL&_draft_fixture=1';
  const draft = await fetch(draftUrl+'&draft=89998101');
  assert.equal(draft.status, 200);
  const draftHtml = await draft.text();
  assert.match(draftHtml, /Draft #89998101/);
  assert.match(draftHtml, /QA Draft Rack/);
  assert.match(draftHtml, /Send field request/);
  assert.doesNotMatch(draftHtml, /aria-controls="ccAddModal"/);
  assert.doesNotMatch(await (await fetch(draftUrl)).text(), /QA Draft Rack/);
  const foreignDraft = await fetch(draftUrl.replace('_office=KTL','_office=HO')+'&draft=89998101');
  const foreignDraftHtml = await foreignDraft.text();
  assert.doesNotMatch(foreignDraftHtml, /QA Draft Rack|QA-DRAFT-HW/);
  for(const office of ['HO','KTL']){
   const response=await fetch(base+'/company_admins_logs.php?_office='+office);const html=await response.text();assert.equal(response.status,200,html.slice(0,300));assert.ok(!/Fatal error|<b>Warning<\/b>|Parse error/.test(html),html.match(/.{0,100}(?:Fatal error|Warning:).{0,300}/s)?.[0]);
   assert.ok(!html.includes('id="superadmins-tab"'),'Super Admin tab exposed');assert.ok(!html.includes('<option value="admin">'),'Admin role is assignable');
   assert.ok(!html.includes('id="companyRoleFilter"')&&!html.includes('data-account-role="admin"'),'Company Admin can see an admin account or role filter');
   assert.ok(!html.includes('value="service_req"'),'A module outside the creator permissions can be delegated');
   assert.ok(html.includes('value="assets"'),'Allowed module missing');assert.equal((html.match(/data-company-panel=/g)||[]).length,1,'Another company appears in workspace');
   fs.writeFileSync('test-results/company-access-'+office.toLowerCase()+'.html',html);
   const employee=await fetch(base+'/fetch_employee.php?emp_id='+(office==='HO'?'89998002':'89998001')+'&_office='+office);const data=await employee.json();assert.notEqual(data.status,'success','Foreign employee returned');
  }
  for(const route of ['stock_in.php','purchase_history.php','all_table_data.php?company=KTL','old_stock_in.php?company=HO']){
   const response=await fetch(base+'/'+route);const html=await response.text();assert.equal(response.status,200,route);assert.ok(!/Fatal error|<b>Warning<\/b>|Parse error/.test(html),route+' '+html.match(/.{0,100}(?:Fatal error|Warning:).{0,300}/s)?.[0]);
  }
  const report = await fetch(base+'/company_stock_report.php?company=KTL&view=stock');
  assert.equal(report.status, 200);
  const reportHtml = await report.text();
  assert.match(reportHtml, /QA Report Product/);
  assert.doesNotMatch(reportHtml, /QA Foreign Product/);
  const csvReport = await fetch(base+'/company_stock_report.php?company=KTL&view=stock&format=csv');
  assert.equal(csvReport.status, 200);
  assert.match(csvReport.headers.get('content-type'), /text\/csv/);
  const reportCsv = await csvReport.text();
  assert.match(reportCsv, /HO,"Head Office",Laptop,"QA Report Product",1,9,10,/);
  assert.doesNotMatch(reportCsv, /QA Foreign Product/);
  assert.equal((await fetch(base+'/company_stock_report.php?_role=moderator&format=csv')).status, 403);
  const allStock = await fetch(base+'/company_stock_report.php?_role=super&view=stock&format=csv');
  assert.equal(allStock.status, 200);
  const allStockCsv = await allStock.text();
  assert.match(allStockCsv, /HO,"Head Office",Laptop,"QA Report Product",1,9,10,/);
  assert.match(allStockCsv, /KTL,.*Printer,"QA Foreign Product",0,31,31,/);
  const filteredStock = await fetch(base+'/company_stock_report.php?_role=super&company=KTL&view=stock&format=csv');
  assert.equal(filteredStock.status, 200);
  const filteredCsv = await filteredStock.text();
  assert.match(filteredCsv, /KTL,.*Printer,"QA Foreign Product",0,31,31,/);
  assert.doesNotMatch(filteredCsv, /QA Report Product/);
  const assigned = await fetch(base+'/company_stock_report.php?company=KTL&view=assigned&format=csv');
  assert.equal(assigned.status, 200);
  const assignedCsv = await assigned.text();
  assert.match(assignedCsv, /HO,"Head Office",Laptop,"QA Assigned Product",89998001,"Access fixture HO",1,/);
  assert.doesNotMatch(assignedCsv, /QA Report Product|QA Foreign Product/);
  const total = await fetch(base+'/company_stock_report.php?_role=super&company=HO&format=csv');
  assert.equal(total.status, 200);
  const totalCsv = await total.text();
  assert.match(totalCsv, /HO,"Head Office",1,1,9,11,/);
  assert.doesNotMatch(totalCsv, /KTL|QA Assigned Product/);
  const dashboard = await fetch(base+'/dashboard.php?action=live_offices&_balance=screenshot');
  assert.equal(dashboard.status, 200);
  const { offices } = await dashboard.json();
  assert.equal(offices.HO.assets, 58);
  assert.equal(offices.HO.returned, 2);
  const screenshotTotal = await fetch(base+'/company_stock_report.php?company=HO&format=csv&_balance=screenshot');
  assert.equal(screenshotTotal.status, 200);
  assert.match(await screenshotTotal.text(), /HO,"Head Office",58,2,0,60,/);
  const screenshotAssigned = await fetch(base+'/company_stock_report.php?company=HO&view=assigned&format=csv&_balance=screenshot');
  assert.equal(screenshotAssigned.status, 200);
  assert.match(await screenshotAssigned.text(), /HO,"Head Office",Laptop,"QA Assigned Product",89998001,"Access fixture HO",37,/);
  const categoryOverview = await fetch(base+'/view_details.php?company=HO&live_overview=1&_balance=screenshot');
  assert.equal(categoryOverview.status, 200);
  const overviewData = await categoryOverview.json();
  assert.equal(overviewData.assigned_total, 37);
  assert.match(overviewData.rows_html, /37 Assigned/);
  assert.match(overviewData.rows_html, /2 In Stock/);
  const live = await fetch(base+'/company_stock_report.php?company=KTL&view=stock&format=live&_balance=updated');
  assert.equal(live.status, 200);
  assert.match(live.headers.get('cache-control'), /no-store/);
  const liveHtml = await live.text();
  assert.match(liveHtml, /QA Report Product/);
  assert.match(liveHtml, /class="num company-stock-unit">15</);
  assert.doesNotMatch(liveHtml, /QA Foreign Product|<!doctype html>/i);
  assert.equal((await fetch(base+'/company_stock_report.php?_role=anonymous&format=live')).status, 401);
  assert.equal((await fetch(base+'/company_stock_report.php?_role=moderator&format=live')).status, 403);

  const browser = await chromium.launch({ executablePath: browserExecutable });
  try {
   const page = await browser.newPage();
   await page.clock.install();
   let balance = 'updated';
   await page.route('**/*', async route => {
    const requestUrl = new URL(route.request().url());
    if (['/js/inventory_analytics.js','/css/inventory_analytics.css'].includes(requestUrl.pathname)) {
     await route.fulfill({path:requestUrl.pathname.slice(1)});
    } else if (requestUrl.pathname === '/js/company_stock_report.js') {
     await route.fulfill({ path: 'js/company_stock_report.js', contentType: 'application/javascript' });
    } else if (requestUrl.pathname === '/css/company_stock_report.css') {
     await route.fulfill({ path: 'css/company_stock_report.css', contentType: 'text/css' });
    } else if (requestUrl.pathname === '/js/company_access.js') {
     await route.fulfill({ path: 'js/company_access.js', contentType: 'application/javascript' });
    } else if (requestUrl.pathname.endsWith('/bootstrap.bundle.min.js')) {
     await route.fulfill({ path: require.resolve('bootstrap/dist/js/bootstrap.bundle.min.js'), contentType: 'application/javascript' });
    } else if (requestUrl.pathname.endsWith('/bootstrap.min.css')) {
     await route.fulfill({ path: require.resolve('bootstrap/dist/css/bootstrap.min.css'), contentType: 'text/css' });
    } else if (requestUrl.searchParams.get('format') === 'live') {
     requestUrl.searchParams.set('_balance', balance);
     await route.continue({ url: requestUrl.toString() });
    } else if (route.request().isNavigationRequest()) {
     await route.continue();
    } else {
     await route.abort();
    }
   });
   await page.addInitScript(() => {
    window.print = () => { document.body.dataset.printedUnits = document.querySelector('[data-stock-totals] strong').textContent; };
   });
   balance = 'initial';
   await page.goto(base+'/dashboard.php?view=companies');
   assert.equal(await page.title(),'Company Directory');
   await page.goto(base+'/dashboard.php');
   assert.equal(await page.locator('main h1').innerText(),'Dashboard');
   assert.equal(await page.locator('a[href="dashboard.php?view=companies"]').count(),1);
   await page.locator('#metrics strong').first().waitFor({timeout:5000});
   assert.equal(await page.locator('#metrics strong').first().textContent(),'14');
   await page.locator('#since').fill('2026-02-01');
   assert.ok(!await page.locator('#trend progress').count());
   await page.locator('#allTime').click();
   assert.equal(await page.locator('#trend progress').count(),1);
   assert.equal(await page.locator('#metrics strong').first().textContent(),'14');
   assert.ok(await page.locator('#category option').count() > 2);
   assert.equal(await page.locator('#department option[value="IT"]').count(),1);
   await page.locator('#department').selectOption('Accounts');
   assert.equal(await page.locator('#metrics strong').first().textContent(),'1');
   await page.locator('#metrics button').first().click();
   assert.match(await page.locator('#units').textContent(), /QA-DEPT/);
   await page.locator('#closeList').click();
   await page.locator('#resetFilters').click();
   const exported = await page.evaluate(async () => {
    let csv;
    document.addEventListener('click', event => {
     if (event.target.download) {
      event.preventDefault();
      csv = fetch(event.target.href).then(response=>response.text());
     }
    });
    document.querySelector('#csv').click();
    return csv;
   });
   assert.match(exported,/QA-DEPT/);
   assert.doesNotMatch(exported,/KTL/);
   await page.setViewportSize({width:390,height:844});
   assert.ok(await page.locator('.analytics').evaluate(e=>e.scrollWidth<=e.clientWidth+1));
   await page.setViewportSize({width:1280,height:720});
   balance = 'updated';
   await page.clock.fastForward(16000);
   await page.waitForFunction(()=>document.querySelector('#metrics strong').textContent==='20',null,{timeout:5000});
   await page.goto(base+'/company_stock_report.php');
   const reportCount = page.locator('[data-stock-totals] strong').first();
   assert.equal(await reportCount.textContent(), '11');
   await page.clock.fastForward(10000);
   await reportCount.filter({ hasText: /^17$/ }).waitFor();
   balance = 'initial';
   await page.getByRole('button', { name: 'Print report' }).click();
   await page.locator('body[data-printed-units="11"]').waitFor();
   await page.getByLabel('Show', { exact: true }).selectOption('stock');
   await page.getByRole('button', { name: 'Apply filter' }).click();
   const units = page.locator('[data-stock-products] .company-stock-unit');
   assert.equal(await units.textContent(), '10');
   balance = 'updated';
   await page.clock.fastForward(10000);
   await units.filter({ hasText: /^15$/ }).waitFor();
   assert.equal(await page.locator('[data-stock-totals] strong').first().textContent(), '15');
   balance = 'initial';
   await page.getByRole('button', { name: 'Print report' }).click();
   await page.locator('body[data-printed-units="10"]').waitFor();
   await page.getByLabel('Show', { exact: true }).selectOption('assigned');
   await page.getByRole('button', { name: 'Apply filter' }).click();
   await page.getByRole('heading', { name: 'Assignments by employee' }).waitFor();
   assert.equal(await units.textContent(), '1');
   assert.match(await page.getByRole('link', { name: 'Export CSV' }).getAttribute('href'), /view=assigned/);
   balance = 'updated';
   await page.clock.fastForward(10000);
   await units.filter({ hasText: /^2$/ }).waitFor();
   assert.equal(await page.locator('[data-stock-totals] strong').textContent(), '2');
   await page.goto(draftUrl+'&draft=89998101');
   const draftField = page.getByLabel('QA Draft Rack');
   await draftField.waitFor({state:'visible'});
   assert.equal(await draftField.getAttribute('type'),'number');
   assert.equal(await draftField.evaluate(input=>input.required),true);
   assert.equal(await page.locator('#prd_serial_number').inputValue(),'QA-DRAFT-HW');
   assert.equal(await page.locator('input[name="asset_draft_id"]').inputValue(),'89998101');
   await page.getByText('Request an extra field for this asset',{exact:true}).click();
   await page.getByRole('button',{name:'Send field request'}).waitFor({state:'visible'});
   await page.goto(base+'/company_admins_logs.php?_role=super');
   await page.getByRole('button', {name:'Add Admin / Moderator'}).click();
   const picker = page.locator('#assignModeratorModal');
   await picker.locator('#modal_role').selectOption('admin');
   await picker.locator('#companyAdminModuleDefaults').waitFor({state:'visible'});
   assert.ok(await picker.locator('input[value="employees"]').isDisabled());
   await picker.getByRole('button', {name:'Clear', exact:true}).click();
   await picker.getByRole('checkbox', {name:'Company Stock Report'}).check();
   assert.match(await picker.locator('#moduleSelectionCount').textContent(), /^1 of 25 selected$/);
   await picker.locator('#modal_role').selectOption('moderator');
   assert.ok(await picker.locator('input[value="employees"]').isEnabled());
   await picker.locator('input[value="asset_drafts"]').check();
   assert.ok(await picker.locator('input[value="assets"]').isChecked());
  } finally {
   await browser.close();
  }
  for(const [route,category] of [['server','server'],['category_template','bar-code-scanner']]){
   const url=base+'/'+route+'.php?'+new URLSearchParams({action:'entry',company:'HO',category});
   const response=await fetch(url);const html=await response.text();assert.equal(response.status,200,url);
   assert.ok(!html.includes('id="ccAddModal"')&&!html.includes('id="deleteEntryColumn"'),'Column controls appeared for a Company Admin');
   for(const cc_action of ['add_column','drop_column','restore_column','column_options']){
    const body=new URLSearchParams({cc_action,cc_csrf:'fixture-column-csrf',cc_category_scope:category.replaceAll('-','_'),cc_office_scope:'HO',cc_column:'specification',cc_label:'QA restricted label',cc_type:'text'});
    const denied=await fetch(url,{method:'POST',body});assert.equal(denied.status,403,cc_action+' was accepted for a Company Admin');
   }
  }
  const anonymous=await fetch(base+'/stock_in.php?_role=anonymous');assert.equal(anonymous.status,401);
  const reset=await fetch(base+'/forget_password.php?_role=anonymous',{method:'POST',body:new URLSearchParams({emp_id:'89998001',new_password:'not-applied'})});assert.equal(reset.status,403,'Anonymous password reset bypass');
  const post=async(overrides, modules=['assets'])=>{
   const body=new URLSearchParams({action:'assign_moderator',csrf:'fixture-csrf',emp_id:'89998003',name:'Access fixture New',password:'Fixture-Pass-1',factory_name:'HO',role:'moderator',...overrides});
   for (const module of modules) body.append('modules[]', module);
   const response=await fetch(base+'/company_admins_logs.php',{method:'POST',redirect:'manual',headers:{'Content-Type':'application/x-www-form-urlencoded'},body});assert.equal(response.status,302);
   return JSON.parse(fs.readFileSync('test-results/company-access-post.json','utf8'));
  };
  let result=await post({}, ['employees','assets']);assert.ok(result.success,result.error);let created=result.users.find(u=>String(u.emp_id)==='89998003');assert.equal(created.role,'moderator');assert.equal(created.factory_name,'HO');assert.deepEqual(JSON.parse(created.module_permissions),{version:2,modules:['employees','assets']});
  result=await post({}, ['employee_devices']);assert.match(result.error,/cannot grant a module/i);
  for(const attack of [{role:'admin'},{factory_name:'KTL',emp_id:'89998002'},{emp_id:'89998001'}]){result=await post(attack);assert.ok(result.error,'Forged account request was accepted');assert.ok(!result.users.some(u=>String(u.emp_id)==='89998003'),'An unauthorized account was saved');assert.equal(result.users.find(u=>String(u.emp_id)==='89998002').factory_name,'KTL');}
  assert.ok(!/Fatal error|Uncaught/.test(errors),errors);
  console.log('PASS: database identity replaces stale super flags; own-company admin UI, non-delegable modules, cross-company employee lookup, protected routes and representative inventory pages. Test accounts and logs cleaned.');
 }finally{server.kill();if(process.env.DEBUG_SCOPE)console.error(errors);}
})().catch(error=>{console.error(error);process.exitCode=1});
