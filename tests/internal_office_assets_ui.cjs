const assert=require('node:assert/strict'),path=require('node:path');
const {chromium}=require('playwright');
(async()=>{
 const browser=await chromium.launch({headless:true,executablePath:process.env.BROWSER_EXECUTABLE||'C:/Program Files (x86)/Microsoft/Edge/Application/msedge.exe'});
 try{
  const page=await browser.newPage(),errors=[];page.on('pageerror',e=>errors.push(e.message));
  const asset={id:7,name:'Test Laptop',serial:'TEST-7',version:'fixture-version',mode:'employee',holder:{name:'Current User',emp_id:'101',department:'IT',section:'Support'}};
  const fixture=`<main class="internal-transfer-page"><button id="internalDeviceTab">Devices <span id="internalDeviceCount">1</span></button><button id="internalHistoryTab">Transfer History</button><span id="internalLiveState"></span><select id="internalCategoryFilter"><option value="">All Categories</option><option value="1">Laptop</option><option value="2">Printer</option></select><input id="internalSearch"><button id="internalRefresh">Refresh</button><p id="internalResultLine"></p><section id="internalDevicePanel"><table><thead><tr>${'<th>Field</th>'.repeat(7)}</tr></thead><tbody id="internalDeviceRows"><tr data-category="1"><td>Test Laptop</td><td><button class="internal-handover" data-asset='${JSON.stringify(asset)}'>Transfer</button><button class="internal-return-open" data-asset='${JSON.stringify(asset)}'>Return to Stock</button></td></tr></tbody></table></section><section id="internalHistoryPanel" hidden><table><tbody id="internalHistoryRows"></tbody></table></section></main>
  <dialog id="internalTransferDialog"><form id="internalTransferForm"><h2>Transfer</h2><p id="internalAssetLabel"></p><strong id="internalFromEmployee"></strong><input id="internalAssetId"><input id="internalAssetVersion"><input id="internalTransferMode"><div id="internalAssignmentHistory"></div><input id="internalEmployee"><button type="button" id="internalEmployeeLookup">Find</button><p id="internalEmployeeDetails"></p><input id="internalReceiverName" readonly><input id="internalReceiverDesignation" readonly><input id="internalReceiverDepartment" readonly><input id="internalReceiverSection" readonly><input id="internalReceiverJoiningDate" readonly><button id="internalTransferSubmit" type="submit" disabled>Confirm handover</button><button type="button" id="internalCancel">Cancel</button></form></dialog>
  <dialog id="internalReturnDialog"><form id="internalReturnForm"><h2>Return to Stock</h2><p id="internalReturnAsset"></p><input id="internalReturnId"><input id="internalReturnVersion"><select id="internalReturnCondition"><option>Working</option><option>Damaged</option></select><select id="internalReturnState"><option value="available">Available</option><option value="repair">Under Repair</option></select><button id="internalReturnCancel" type="button">Cancel</button></form></dialog>`;
  const recipient={emp_id:'102',name:'Next User',designation:'Officer',department:'Finance',section:'Accounts',date_of_joining:'2020-05-16'};
  await page.route('http://office.test/**',route=>{
    const params=new URL(route.request().url()).searchParams;
    if(params.get('action')==='employee_lookup'){
      const id=params.get('employee_id');
      return route.fulfill({contentType:'application/json',body:JSON.stringify({success:true,employee:id==='101'?{emp_id:'101',name:'Current User'}:recipient})});
    }
    return params.get('action')==='usage'?route.fulfill({contentType:'application/json',body:JSON.stringify({success:true,timeline:[{employee:{name:'Previous User A',emp_id:'99',department:'IT'},from:'2026-01-01',until:'2026-02-01'},{employee:{name:'Current User',emp_id:'101',department:'IT'},from:'2026-02-01',current:true}]})}):route.fulfill({contentType:'text/html',body:fixture});
  });
  await page.goto('http://office.test/internal_transfers.php?company=HO');
  await page.evaluate(()=>window.internalTransferConfig={company:'HO',employees:[{emp_id:'101',name:'Current User'},{emp_id:'102',name:'Next User',department:'Finance',section:'Accounts'}]});
  await page.addStyleTag({path:path.join(__dirname,'../css/internal_transfers.css')});
  await page.addScriptTag({path:path.join(__dirname,'../js/internal_transfers.js')});
  await page.locator('#internalCategoryFilter').selectOption('2');assert.equal(await page.locator('.internal-handover').isVisible(),false);
  await page.locator('#internalCategoryFilter').selectOption('1');await page.getByRole('button',{name:'Transfer',exact:true}).click();
  const history=page.locator('#internalAssignmentHistory');
  await history.getByText('Previous User A',{exact:true}).waitFor({timeout:8000});
  assert.match(await history.innerText(),/2026-01-01.*2026-02-01/);
  assert.match(await history.innerText(),/Current User/);
  await page.locator('#internalEmployee').fill('102');
  await page.locator('#internalEmployeeLookup').click();
  await page.locator('#internalEmployeeDetails').filter({hasText:'Employee verified'}).waitFor({timeout:8000});
  assert.equal(await page.locator('#internalReceiverDepartment').inputValue(),'Finance');
  assert.equal(await page.locator('#internalReceiverSection').inputValue(),'Accounts');
  assert.equal(await page.locator('#internalTransferSubmit').isEnabled(),true);
  await page.locator('#internalEmployee').fill('101');
  await page.locator('#internalEmployeeLookup').click();
  await page.locator('#internalEmployeeDetails').filter({hasText:'already assigned'}).waitFor({timeout:8000});
  assert.equal(await page.locator('#internalTransferSubmit').isDisabled(),true);
  await page.locator('#internalCancel').click();await page.getByRole('button',{name:'Return to Stock',exact:true}).click();
  assert.equal(await page.locator('#internalReturnId').inputValue(),'7');assert.equal(await page.locator('#internalReturnVersion').inputValue(),'fixture-version');
  await page.locator('#internalReturnCondition').selectOption('Damaged');assert.equal(await page.locator('#internalReturnState').inputValue(),'repair');await page.locator('#internalReturnCancel').click();
  assert.equal(await page.locator('#internalSharedDialog').count(),0,'No department transfer module');assert.deepEqual(errors,[]);
  console.log('PASS: employee-only category filtering, previous-user history, verified employee ID and inline return dialog. No live requests or submissions.');
 }finally{await browser.close();}
})().catch(e=>{console.error(e);process.exit(1)});
