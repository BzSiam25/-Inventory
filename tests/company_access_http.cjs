const {spawn}=require('child_process'),assert=require('node:assert/strict'),fs=require('fs');
const { chromium } = require('playwright');
const { browserExecutable } = require('./qa/runtime.cjs');
(async()=>{
 const server=spawn(require('./qa/runtime.cjs').php,['-S','127.0.0.1:18765','tests/company_access_router.php'],{env:{...process.env,INVENTORY_ACCESS_TESTING:'1'},stdio:['ignore','pipe','pipe']});let errors='';server.stderr.on('data',v=>errors+=v);
 try{
  await new Promise((resolve,reject)=>{const timer=setTimeout(()=>reject(Error('Test server did not start: '+errors)),4000);server.stderr.on('data',v=>{if(v.toString().includes('Development Server')){clearTimeout(timer);resolve();}});server.on('error',reject)});
  const base='http://127.0.0.1:18765';
  const probe=await fetch(base+'/dashboard.php?_probe=principal');assert.deepEqual(await probe.json(),{super:false,company:'HO',role:'admin'});
  for(const route of ['/company_admins_logs.php?_role=moderator','/manage_companies.php','/manage_categories.php','/unknown.php']){const response=await fetch(base+route);assert.equal(response.status,403,route);}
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
  const report = await fetch(base+'/company_stock_report.php?company=KTL');
  assert.equal(report.status, 200);
  const reportHtml = await report.text();
  assert.match(reportHtml, /QA Report Product/);
  assert.doesNotMatch(reportHtml, /QA Foreign Product/);
  const csvReport = await fetch(base+'/company_stock_report.php?company=KTL&format=csv');
  assert.equal(csvReport.status, 200);
  assert.match(csvReport.headers.get('content-type'), /text\/csv/);
  const reportCsv = await csvReport.text();
  assert.match(reportCsv, /HO,"Head Office",Laptop,"QA Report Product",10,/);
  assert.doesNotMatch(reportCsv, /QA Foreign Product/);
  assert.equal((await fetch(base+'/company_stock_report.php?_role=moderator&format=csv')).status, 403);
  const allStock = await fetch(base+'/company_stock_report.php?_role=super&format=csv');
  assert.equal(allStock.status, 200);
  const allStockCsv = await allStock.text();
  assert.match(allStockCsv, /HO,"Head Office",Laptop,"QA Report Product",10,/);
  assert.match(allStockCsv, /KTL,.*Printer,"QA Foreign Product",31,/);
  const filteredStock = await fetch(base+'/company_stock_report.php?_role=super&company=KTL&format=csv');
  assert.equal(filteredStock.status, 200);
  const filteredCsv = await filteredStock.text();
  assert.match(filteredCsv, /KTL,.*Printer,"QA Foreign Product",31,/);
  assert.doesNotMatch(filteredCsv, /QA Report Product/);
  const live = await fetch(base+'/company_stock_report.php?company=KTL&format=live&_balance=updated');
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
    if (requestUrl.pathname === '/js/company_stock_report.js') {
     await route.fulfill({ path: 'js/company_stock_report.js', contentType: 'application/javascript' });
    } else if (requestUrl.pathname === '/css/company_stock_report.css') {
     await route.fulfill({ path: 'css/company_stock_report.css', contentType: 'text/css' });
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
    window.print = () => { document.body.dataset.printedUnits = document.querySelector('[data-stock-products] .company-stock-unit').textContent; };
   });
   await page.goto(base+'/company_stock_report.php');
   const units = page.locator('[data-stock-products] .company-stock-unit');
   assert.equal(await units.textContent(), '10');
   await page.clock.fastForward(10000);
   await units.filter({ hasText: /^15$/ }).waitFor();
   assert.equal(await page.locator('[data-stock-totals] strong').first().textContent(), '15');
   balance = 'initial';
   await page.getByRole('button', { name: 'Print report' }).click();
   await page.locator('body[data-printed-units="10"]').waitFor();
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
  const post=async(overrides)=>{
   const body=new URLSearchParams({action:'assign_moderator',csrf:'fixture-csrf',emp_id:'89998003',name:'Access fixture New',password:'Fixture-Pass-1',factory_name:'HO',role:'moderator',...overrides});body.append('modules[]','assets');
   const response=await fetch(base+'/company_admins_logs.php',{method:'POST',redirect:'manual',headers:{'Content-Type':'application/x-www-form-urlencoded'},body});assert.equal(response.status,302);
   return JSON.parse(fs.readFileSync('test-results/company-access-post.json','utf8'));
  };
  let result=await post({});assert.ok(result.success,result.error);let created=result.users.find(u=>String(u.emp_id)==='89998003');assert.equal(created.role,'moderator');assert.equal(created.factory_name,'HO');assert.deepEqual(JSON.parse(created.module_permissions),['assets']);
  for(const attack of [{role:'admin'},{factory_name:'KTL',emp_id:'89998002'},{emp_id:'89998001'}]){result=await post(attack);assert.ok(result.error,'Forged account request was accepted');assert.ok(!result.users.some(u=>String(u.emp_id)==='89998003'),'An unauthorized account was saved');assert.equal(result.users.find(u=>String(u.emp_id)==='89998002').factory_name,'KTL');}
  assert.ok(!/Fatal error|Uncaught/.test(errors),errors);
  console.log('PASS: database identity replaces stale super flags; own-company admin UI, non-delegable modules, cross-company employee lookup, protected routes and representative inventory pages. Test accounts and logs cleaned.');
 }finally{server.kill();if(process.env.DEBUG_SCOPE)console.error(errors);}
})().catch(error=>{console.error(error);process.exitCode=1});
