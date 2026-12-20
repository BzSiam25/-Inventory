const assert=require('node:assert/strict'),path=require('path'),{execFileSync}=require('node:child_process'),{chromium}=require('playwright');
const displayDefaults={purbani_serial_number:'Auto-generated',serial_no:'Auto-generated',item_name:'From category'};
const displayMarkup=Object.entries(displayDefaults).map(([key,value])=>`<output data-stock-display="${key}">${value}</output>`).join('');
(async()=>{const browser=await chromium.launch({headless:true,executablePath:require('./qa/runtime.cjs').browserExecutable});try{
 for(const category of ['bar-code-scanner','laptop','printer']){
  const card=execFileSync(require('./qa/runtime.cjs').php,['-r',`$_SERVER['PHP_SELF']='category_template.php';$category='${category}';$company_code='HO';include 'stock_in_autofill_card.php';`],{cwd:path.join(__dirname,'..'),encoding:'utf8'});
  const input=name=>`<input id="${name}" name="${name}">`;
  const fields=['prd_serial_number','purbani_serial_number','serial_no','specification','processor','ram','nv','scan_rate','purchase_from','purchase_date','warranty_period','replacement_warranty','service_warranty','purchase_for','purchased_for_user_id','purchase_for_user_department','purchase_for_user_section','existing_user','existing_user_id','existing_dept','existing_section','comments','present_condition','unit_price'];
  const html=`<!doctype html><form id="assetForm"><select id="company_code" name="company_code"><option value="" selected>Choose company</option><option value="HO">HO</option><option value="KTL">KTL</option></select><select id="unique_code" name="unique_code"><option value="">Choose code</option><option value="BS">BS</option></select>${card}${input('brand_model')}${fields.map(input).join('')}${displayMarkup}</form><form id="unrelated"><input name="company_code" value="UNRELATED"></form>`;
  const page=await browser.newPage(),errors=[];page.on('pageerror',error=>errors.push(error.message));let employeeCalls=0,stockCalls=0;
  const a={stock_in_id:101,product_id:10,company_code:'HO',unique_code:'BS',serial_no:'1',brand_model:'Saved model A',product_name:category,purbani_serial_number:'HO-BS-1',prd_serial_number:'SN-A',specification:'Saved specification',specification_data:{brand_model:'Saved model A',processor:'Exact CPU',ram:'16 GB',nv:'512 GB',scan_rate:'1200 scans/s'},purchase_from:'Saved vendor',purchase_date:'2026-11-23',warranty_period:'3 Years',replacement_warranty:'3 Years',service_warranty:'3 Years',purchased_for_user:'Receipt employee',purchased_for_user_id:'000123',purchased_for_dept:'Receipt department',purchased_for_user_section:'Receipt section',unit_price:0,comments:'Receipt note'};
  const b={stock_in_id:102,product_id:10,company_code:'HO',unique_code:'BS',serial_no:'',brand_model:'Saved model B',product_name:`${category} alternate`,purbani_serial_number:'HO-BS-002',stock_asset_tag:'HO-BS-002',prd_serial_number:'SN-B',specification:'',specification_data:{brand_model:'Saved model B'},purchase_from:'Vendor B',purchase_date:'2026-11-23',purchased_for_user:'',purchased_for_user_id:'',purchased_for_dept:'',purchased_for_user_section:''};
  await page.route('http://stock.test/**',async route=>{
   const u=new URL(route.request().url());
   if(u.pathname.endsWith('/get_stock_in_assets.php')){stockCalls++;const office=u.searchParams.get('company');return route.fulfill({contentType:'application/json',body:JSON.stringify({status:'success',items:office==='HO'?[a,b]:[],count:office==='HO'?2:0})});}
   if(u.pathname.endsWith('/fetch_employee.php')){employeeCalls++;await new Promise(resolve=>setTimeout(resolve,180));return route.fulfill({contentType:'application/json',body:JSON.stringify({status:'success',data:{name:'Directory employee',emp_id:'777',department:'Directory department',section:'Directory section'}})});}
   return route.fulfill({contentType:'text/html',body:html});
  });
  await page.goto('http://stock.test/category_template.php?company=HO&category='+category+'&action=entry');await page.addScriptTag({path:path.join(__dirname,'../js/employee_autofill.js')});
  const selector=page.locator('#stock_in_item_selector');await page.waitForFunction(()=>document.querySelectorAll('#stock_in_item_selector option').length===3);
  const display=async expected=>{for(const [name,value] of Object.entries(expected))assert.equal(await page.locator(`output[data-stock-display="${name}"]`).textContent(),value,category+' '+name);};
  const stockPrompt=selector.locator('option[value=""]');
  assert.equal(await stockPrompt.textContent(),'Select a product from stock');
  assert.equal(await selector.inputValue(),'');
  await display(displayDefaults);
  await selector.selectOption('0');
  await display({purbani_serial_number:'HO-BS-1',serial_no:'1',item_name:a.product_name});
  for(const [id,value] of Object.entries({company_code:'HO',unique_code:'BS',brand_model:a.brand_model,prd_serial_number:'SN-A',stock_in_id:'101',stock_in_product_id:'10',stock_in_ref_serial:'HO-BS-1',processor:'Exact CPU',ram:'16 GB',scan_rate:'1200 scans/s',purchase_for:'Receipt employee',purchased_for_user_id:'000123',purchase_for_user_department:'Receipt department',purchase_for_user_section:'Receipt section',unit_price:'0'}))assert.equal(await page.locator('#'+id).inputValue(),value,category+' '+id);
  assert.equal(await page.locator('#unrelated input').inputValue(),'UNRELATED','Autofill changed another form');await page.waitForTimeout(500);assert.equal(employeeCalls,0,'Stock snapshot triggered a competing employee lookup');
  const callsBefore=stockCalls;await page.locator('#company_code').selectOption('HO');await page.locator('#company_code').dispatchEvent('change');await page.waitForFunction(()=>document.getElementById('stock_in_item_selector').value==='0');assert.equal(await page.locator('#stock_in_id').inputValue(),'101');assert.equal(await page.locator('#brand_model').inputValue(),a.brand_model);assert.equal(await page.locator('#company_code').inputValue(),'HO');assert.ok(stockCalls>=callsBefore);
  await selector.selectOption('1');assert.equal(await page.locator('#stock_in_id').inputValue(),'102');for(const id of ['processor','ram','scan_rate','purchase_for','purchased_for_user_id','purchase_for_user_department','purchase_for_user_section','comments'])assert.equal(await page.locator('#'+id).inputValue(),'','Previous unit data leaked: '+id);
  await display({purbani_serial_number:'HO-BS-002',serial_no:'2',item_name:b.product_name});
  await page.locator('#btn_clear_stock_autofill').click();await display(displayDefaults);
  assert.equal(await selector.inputValue(),'');
  assert.equal(await stockPrompt.textContent(),'Select a product from stock');
  await selector.selectOption('0');await page.locator('#purchased_for_user_id').fill('777');await page.locator('#purchased_for_user_id').dispatchEvent('change');await page.waitForTimeout(30);await selector.selectOption('1');await page.waitForTimeout(400);assert.equal(await page.locator('#purchase_for').inputValue(),'','Late employee lookup overwrote the newly selected unit');
  await selector.selectOption('0');await page.locator('#company_code').selectOption('KTL');await page.waitForFunction(()=>document.getElementById('stock_in_item_selector').options.length===1);assert.equal(await page.locator('#stock_in_id').inputValue(),'');assert.equal(await page.locator('#brand_model').inputValue(),'');assert.equal(await page.locator('#prd_serial_number').inputValue(),'');assert.equal(await page.locator('#company_code').inputValue(),'KTL');assert.deepEqual(errors,[]);
  await display(displayDefaults);
  assert.equal(await stockPrompt.textContent(),'Select a product from stock');
  const submitState = await page.evaluate(() => {
    const form = document.createElement('form');
    form.setAttribute('data-manages-submit', '');
    const button = document.createElement('button');
    button.type = 'submit';
    form.append(button);
    document.body.append(form);
    let state = 'blocked';
    form.addEventListener('submit', event => {
      event.preventDefault();
      state = button.disabled ? 'disabled' : 'ready';
    });
    button.click();
    form.remove();
    return state;
  });
  assert.equal(submitState, 'ready', 'Employee autofill blocked the Add Column submit handler');
  await page.close();console.log('PASS '+category+': company/model linkage, exact per-unit fields/custom aliases, same-company refresh, unit switch cleanup, isolated form, late lookup rejection and office change.');
 }
}finally{await browser.close();}})().catch(error=>{console.error(error);process.exitCode=1});
