const fs=require('node:fs'),path=require('node:path'),assert=require('node:assert/strict');
const {chromium}=require('playwright');
const { browserExecutable } = require('./runtime.cjs');
const root = process.cwd(), qaDir = path.join(root, 'test-results');
const mode = process.argv[2];
const journey = JSON.parse(fs.readFileSync(path.join(qaDir, 'journey-qa.json'), 'utf8'));
const tableTag = 'KTL-LP-QA';
const files = {'/server.php':'server-add', '/printer.php':'printer-add', '/all_table_data.php':'all-table-page', '/all_data.php':'all-table-laptop', '/upload.php':'ui-upload'};
const content=(file,type)=>({body:fs.readFileSync(file),contentType:type});
let specificationHidden = false;
const columnRequests = [];
async function main(){
 const browser=await chromium.launch({headless:true,executablePath:browserExecutable});
 let failed=0;
 try {
  if (!['manage-fields', 'journey', 'all-table', 'upload'].includes(mode)) throw new Error('Unknown workflow check');
  const context=await browser.newContext({acceptDownloads:true});
  await context.route('**/*',async route=>{
   const url=new URL(route.request().url());
   if(url.pathname.endsWith('jquery-3.7.1.min.js'))return route.fulfill(content(path.join(qaDir,'typing-jquery.js'),'application/javascript'));
   if(url.pathname.endsWith('bootstrap.min.css'))return route.fulfill(content(path.join(qaDir,'bootstrap-due.css'),'text/css'));
   if(url.pathname.endsWith('bootstrap.bundle.min.js'))return route.fulfill(content(path.join(qaDir,'bootstrap-access.js'),'application/javascript'));
   if(url.pathname.endsWith('/1.13.6/js/jquery.dataTables.min.js'))return route.fulfill(content(path.join(qaDir,'all-table-datatables.js'),'application/javascript'));
   if(url.hostname!=='inventory-qa.test')return route.fulfill({body:''});
   if (mode === 'manage-fields' && url.pathname === '/server.php') {
    if (route.request().method() === 'POST') {
     const form = await new Response(route.request().postDataBuffer(), {headers:{'Content-Type':route.request().headers()['content-type']}}).formData();
     const action = form.get('cc_action');
     columnRequests.push([action, form.get('cc_category_scope'), form.get('cc_office_scope')]);
     if (action === 'column_options') {
      const restore = form.get('cc_mode') === 'restore_column';
      return route.fulfill({json: restore === specificationHidden ? {specification:'Specification'} : {}});
     }
     specificationHidden = action === 'drop_column';
    }
    const html = fs.readFileSync(path.join(qaDir,'server-add.html'),'utf8')
     .replace('const hiddenFields = new Set([]);', 'const hiddenFields = new Set(' + JSON.stringify(specificationHidden ? ['specification'] : []) + ');');
    return route.fulfill({contentType:'text/html; charset=utf-8',body:html});
   }
   if(url.pathname==='/all_data.php')assert.equal(url.searchParams.get('company'),'KTL');
   if(url.pathname === '/product_journey.php') return route.fulfill({contentType:'text/html; charset=utf-8',body:journey.html});
   if(files[url.pathname])return route.fulfill(content(path.join(qaDir,files[url.pathname]+'.html'),'text/html; charset=utf-8'));
   if(/^\/(?:css|js)\/[a-zA-Z0-9_.\/-]+$/.test(url.pathname)&&!url.pathname.includes('..')){
    const file=path.join(root,url.pathname);
    if(fs.existsSync(file)&&fs.statSync(file).isFile())return route.fulfill(content(file,url.pathname.endsWith('.css')?'text/css':'application/javascript'));
   }
   return route.fulfill({body:''});
  });
  async function check(label,run){
   const page=await context.newPage();
   page.setDefaultTimeout(6500);
   page.on('pageerror',e=>console.log('PAGE:', e.message));
   try{await run(page);console.log('PASS: '+label);}
   catch(error){failed++;console.log('FAIL: '+label+' — '+error.message);}
   finally{await page.close();}
  }
  if (mode === 'upload') await check('Upload & Import: theme colors and Single Category / Master Ledger mode switch', async page => {
   await page.goto('http://inventory-qa.test/upload.php');
   const single = page.locator('#btnModeSingle');
   const ledger = page.locator('#btnModeLedger');
   const activeColor = tab => tab.evaluate(element => getComputedStyle(element).backgroundColor);
   assert.equal(await activeColor(single), 'rgb(25, 52, 84)');
   const stepColor = () => page.locator('.step-card.active .step-label:visible').evaluate(e => getComputedStyle(e).color);
   assert.equal(await stepColor(), 'rgb(25, 52, 84)');
   await ledger.click();
   await page.locator('#ledgerUploadContainer').waitFor({state:'visible'});
   await page.waitForFunction(() => getComputedStyle(document.getElementById('btnModeLedger')).backgroundColor === 'rgb(25, 52, 84)');
   assert.equal(await activeColor(ledger), 'rgb(25, 52, 84)');
   assert.equal(await stepColor(), 'rgb(25, 52, 84)');
   assert.equal(await page.locator('#singleUploadContainer').isVisible(), false);
   await single.click();
   await page.locator('#singleUploadContainer').waitFor({state:'visible'});
  });
  if (mode === 'manage-fields') await check('Server Add: credential defaults are editable and optional fields stay visible', async page => {
   await page.goto('http://inventory-qa.test/server.php');
   const form = page.locator('#erpFormBodyContainer form');
   const office = form.locator('[name="company_code"]');
   const login = form.locator('#system_info_login_credentials');
   const vnc = form.locator('#system_info_vnc_password');
   const root = form.locator('#system_info_root_admin_password');
   const optional = form.locator('#system_info_qa_optional_entry');
   await root.waitFor({state:'visible'});
   assert.equal(await login.inputValue(), 'qa-login-default');
   assert.equal(await vnc.inputValue(), 'qa-vnc-default');
   const credentials = [[login, 'Login User/Pass'], [vnc, 'VNC Pass'], [root, 'Administrator/Root Pass']];
   const progress = await page.locator('.erp-progress-text').innerText();
   for (const [input, label] of credentials) {
    const value = await input.inputValue();
    assert.equal(await input.getAttribute('type'), 'password');
    const show = form.getByRole('button', {name: `Show ${label}`, exact: true});
    await show.focus();
    await show.press('Space');
    assert.equal(await input.getAttribute('type'), 'text');
    assert.equal(await input.inputValue(), value);
    assert.equal(await input.getAttribute('aria-required'), 'true');
    for (const [other] of credentials.filter(([control]) => control !== input)) {
     assert.equal(await other.getAttribute('type'), 'password');
    }
    await form.getByRole('button', {name: `Hide ${label}`, exact: true}).click();
    assert.equal(await input.getAttribute('type'), 'password');
   }
   assert.equal(await page.locator('.erp-progress-text').innerText(), progress);
   await form.getByRole('button', {name: 'Show VNC Pass', exact: true}).click();
   await form.evaluate(element => element.reset());
   assert.equal(await vnc.getAttribute('type'), 'password');
   const device = await root.getAttribute('data-device-code');
   assert.ok(device);
   assert.equal(await root.inputValue(), `pgho${device}admin`);
   await office.evaluate(e => e.add(new Option('KTL', 'KTL')));
   await office.selectOption('KTL');
   assert.equal(await root.inputValue(), `pgktl${device}admin`);
   await login.fill('qa-edited-login');
   await vnc.fill('qa-edited-vnc');
   await root.fill('qa-edited-root');
   await office.selectOption('HO');
   assert.equal(await login.inputValue(), 'qa-edited-login');
   assert.equal(await vnc.inputValue(), 'qa-edited-vnc');
   assert.equal(await root.inputValue(), 'qa-edited-root');
   assert.equal(await optional.isVisible(), true);
   assert.equal(await optional.getAttribute('required'), null);
   assert.equal(await optional.evaluate(e => getComputedStyle(e.labels[0], '::after').content.includes('*')), false);
   assert.equal(await optional.locator('..').evaluate(e => e.classList.contains('is-empty')), true);
   await optional.fill('QA value');
   assert.equal(await optional.locator('..').evaluate(e => e.classList.contains('is-filled')), true);
   const applicable = form.getByRole('switch', {name: 'System Info applicable'});
   assert.equal(await applicable.isChecked(), true);
   await applicable.uncheck();
   assert.equal(await login.isVisible(), false);
   assert.equal(await login.isDisabled(), true);
   assert.equal(await login.getAttribute('aria-required'), null);
   assert.equal(await form.evaluate(element => new FormData(element).get('system_info_enabled')), '0');
   assert.equal(await form.evaluate(element => new FormData(element).has('system_info[login_credentials]')), false);
   await applicable.check();
   assert.equal(await login.inputValue(), 'qa-edited-login');
   assert.equal(await login.getAttribute('aria-required'), 'true');
   assert.equal(await form.evaluate(element => new FormData(element).get('system_info_enabled')), '1');
  });
  if (mode === 'manage-fields') await check('Server Add: hide Specification, reload, restore, reload',async page=>{
   await page.goto('http://inventory-qa.test/server.php');
   const control=page.locator('#erpFormBodyContainer [name="specification"]'), required=page.locator('#erpFormBodyContainer [name="prd_serial_number"]');
   await control.waitFor({state:'visible',timeout:8000});
   assert.equal(await control.getAttribute('aria-required'),'true');
   assert.match(await page.locator('.erp-progress-text').innerText(), /^\d+ of \d+ fields filled$/);
   assert.equal(await page.locator('.erp-progress-legend').getByText('Required', {exact:true}).count(),0);
   await page.locator('#deleteEntryColumn').click();
   await page.locator('#deleteColumnProduct').selectOption('*');
   await page.locator('#deleteColumnOffice').selectOption('*');
   await page.locator('#deleteColumnField').selectOption('specification');
   await Promise.all([page.waitForNavigation(),page.locator('#deleteColumnDialog button[type="submit"]').click()]);
   await page.goto('http://inventory-qa.test/server.php');
   assert.equal(await control.isVisible(),false);
   assert.equal(await control.getAttribute('required'),null);
   assert.equal(await required.isVisible(),true);
   await page.locator('#deleteEntryColumn').click();
   await page.locator('#deleteColumnAction').selectOption('restore_column');
   await page.locator('#deleteColumnField').selectOption('specification');
   await Promise.all([page.waitForNavigation(),page.locator('#deleteColumnDialog button[type="submit"]').click()]);
   await page.goto('http://inventory-qa.test/server.php');
   await control.waitFor({state:'visible',timeout:5000});
   assert.deepEqual(columnRequests.filter(([action])=>action!=='column_options'),[
    ['drop_column','*','*'],['restore_column','server','HO']
   ]);
  });
  if (mode === 'manage-fields') await check('Printer Add requires every applicable field and switches assignment requirements',async page=>{
   await page.goto('http://inventory-qa.test/printer.php');
   const form=page.locator('#erpFormBodyContainer form');
   const assignment=form.locator('#assignment_type');
   const section=form.locator('#existing_section');
   const department=form.locator('#assigned_department');
   const ipAddress=form.locator('#system_info_ip_address');
   const inspect=()=>form.locator('.erp-field-group:not([hidden]) input:not(.d-none),.erp-field-group:not([hidden]) select,.erp-field-group:not([hidden]) textarea').evaluateAll(nodes=>
    nodes.filter(control=>control.name&&!control.disabled).map(control=>{
     const label=control.labels[0];
     const star=getComputedStyle(label,'::after');
     return {
      name:control.name,required:control.required,optional:control.dataset.entryRequired==='0',
      redStar:star.content.includes('*')&&star.color==='rgb(185, 28, 28)',
      requiredBadge:/\bRequired\b/i.test(label.textContent)
     };
    })
   );
   await assignment.waitFor({state:'visible'});
   let active=await inspect();
   assert.ok(active.length > 10);
   const validMarker=control=>control.required===!control.optional&&control.redStar===!control.optional&&!control.requiredBadge;
   assert.ok(active.every(validMarker),JSON.stringify(active.filter(control=>!validMarker(control))));
   assert.equal(await section.getAttribute('required'),'');
   assert.equal(await ipAddress.getAttribute('required'),'');
   assert.equal(await department.isVisible(),false);
   await assignment.selectOption('department');
   assert.equal(await section.isVisible(),false);
   assert.equal(await section.getAttribute('required'),null);
   assert.equal(await department.isVisible(),true);
   active=await inspect();
   assert.ok(active.every(validMarker));
   assert.equal(await form.evaluate(element=>element.checkValidity()),false);
  });
  if (mode === 'journey') await check('Product Journey: two numbered Usage Notes and both transfer cards in order',async page=>{
   await page.goto('http://inventory-qa.test/product_journey.php?search='+encodeURIComponent(journey.tag));
   const panel=page.locator('#journey-panel-journey');
   await panel.waitFor({state:'visible',timeout:6000});
   assert.deepEqual(await panel.locator('.journey-usage-notes li').allTextContents(),['QA first usage note','QA second usage note']);
   assert.deepEqual((await panel.locator('.timeline-card h6').allTextContents()).filter(title=>title.endsWith('Transfer')),['Internal Transfer','Office Transfer']);
  });
  if (mode === 'all-table') await check('All Table Data: Recent opens Laptop in KTL, search, selected Excel and CSV export',async page=>{
   await page.goto('http://inventory-qa.test/all_table_data.php?company=KTL');
   await page.locator('.recent-card').filter({hasText:'Laptop'}).click();
   await page.locator('#ad-page-info').filter({hasText:/Showing/}).waitFor({timeout:8000});
   await page.locator('#ad-search').fill(tableTag);
   assert.equal(await page.locator('#myTable tbody tr').count(),1);
   assert.ok((await page.locator('#myTable tbody').innerText()).includes(tableTag));
   assert.ok(!(await page.locator('#myTable tbody').innerText()).includes('HO-LP-902'));
   await page.locator('.ad-row-check').check();
   const xlsx=require(path.join(root,'js/xlsx.full.min.js'));
   for(const format of ['xlsx','csv']){
    await page.locator('#btn-export').click();
    await page.locator('#ad-cols-none').click();
    const exportLabel=page.locator('#ad-export-cols label').filter({hasText:/Purbani Serial Number|Purbani Serial No/i});
    assert.equal(await exportLabel.count(),1);
    await page.locator('#'+await exportLabel.getAttribute('for')).check();
    await page.locator('#ad-export-format').selectOption(format);
    const pending=page.waitForEvent('download',{timeout:8000});
    await page.locator('#ad-export-go').click();
    const download=await pending;
    assert.ok(download.suggestedFilename().endsWith('.'+format));
    const book=xlsx.read(fs.readFileSync(await download.path()));
    const rows=xlsx.utils.sheet_to_json(book.Sheets[book.SheetNames[0]],{header:1});
    assert.equal(rows.length,2);
    assert.deepEqual(rows[1],[tableTag]);
    await page.locator('#adExportModal').waitFor({state:'hidden',timeout:5000});
   }
  });
 }finally{await browser.close();}
 if(failed)process.exitCode=1;
}
main().catch(e=>{console.error(e.message);process.exitCode=1;});
