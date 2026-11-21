const fs=require('fs');
const {chromium}=require('playwright');
const source=fs.readFileSync('stock_in_autofill_card.php','utf8');
const script=source.slice(source.indexOf('<script>')+8,source.lastIndexOf('</script>')).replace(/<\?= json_encode\(\$card_category[\s\S]*?\?>/,'"laptop"').replace(/<\?= json_encode\(\$card_company[\s\S]*?\?>/,'"HO"');
(async()=>{
 const browser=await chromium.launch({headless:true,executablePath:'C:/Program Files (x86)/Microsoft/Edge/Application/msedge.exe'});
 try{
  const page=await browser.newPage();
  await page.setContent('<form><select id="company_code"><option>HO</option><option>KTL</option></select><select id="stock_in_item_selector"></select><span id="stock_in_count_badge"></span><button type="button" id="btn_clear_stock_autofill">Reset</button><input id="warranty_period"><input id="replacement_warranty"><input id="service_warranty"><input id="stock_in_id"><input id="stock_in_product_id"><input id="stock_in_ref_serial"><div><input id="brand_model" name="brand_model"></div><textarea id="specification"></textarea><input id="prd_serial_number"><input id="purbani_serial_number"></form>');
  await page.evaluate(()=>{
   window.stockRows=[{stock_in_id:11,product_id:1,brand_model:'Same Model',purbani_serial_number:'HO-1',prd_serial_number:'HW-1'},{stock_in_id:12,product_id:1,replacement_warranty:'1 Year',service_warranty:'3 Years',specification:'Processor: Core i5 | RAM: 16GB | SSD: 512GB',brand_model:'Same Model',purbani_serial_number:'HO-2',prd_serial_number:'HW-2'}];
   window.fetch=async url=>{if(!url.startsWith('get_stock_in_assets.php?'))throw Error('Unexpected catalog request');return{ok:true,json:async()=>({status:'success',items:window.stockRows})};};
  });
  await page.addScriptTag({content:script});
  await page.locator('#brand_model option[data-index="1"]').waitFor({state:'attached'});
  if(await page.locator('#brand_model option').count()!==3)throw Error('Manual or catalog models are still listed');
  await page.locator('#brand_model').selectOption({index:2});
  if(await page.locator('#stock_in_id').inputValue()!=='12'||await page.locator('#brand_model option:checked').getAttribute('data-index')!=='1')throw Error('Identical model selected the wrong stock unit');
  if(await page.locator('#specification').inputValue()!=='Processor: Core i5 | RAM: 16GB | SSD: 512GB')throw Error('Receiving specification did not auto-fill');
  if(await page.locator('#replacement_warranty').inputValue()!=='1 Year'||await page.locator('#service_warranty').inputValue()!=='3 Years'||await page.locator('#warranty_period').inputValue()!=='1 Year (Replacement) | 3 Years (Service)')throw Error('Warranty autofill lost one warranty');
  await page.locator('#brand_model').selectOption({index:1});if(await page.locator('#specification').inputValue()!=='')throw Error('Previous product specification retained');
  if(await page.locator('#warranty_period').inputValue()!==''||await page.locator('#replacement_warranty').inputValue()!==''||await page.locator('#service_warranty').inputValue()!=='')throw Error('Stale warranty retained');
  await page.evaluate(()=>{for(const key of ['processor','ram','ssd','display_size']){const input=document.createElement('input');input.id=key;document.querySelector('form').append(input);}window.stockRows[1].specification_data={processor:'Core i7 exact',ram:'16',ssd:'512 GB',display_size:'14',specification:''};document.getElementById('brand_model').dispatchEvent(new Event('focus'));});
  await page.waitForTimeout(100);
  await page.locator('#brand_model').selectOption({index:2});
  if(await page.locator('#ram').inputValue()!=='16'||await page.locator('#processor').inputValue()!=='Core i7 exact'||await page.locator('#specification').inputValue()!=='')throw Error('Structured specification did not override legacy parser');
  if(await page.locator('#stock_in_id').inputValue()!=='12')throw Error('Structured spec changed stock identity');
  await page.locator('#brand_model').selectOption({index:1});if(await page.locator('#ram').inputValue()!=='')throw Error('Stale structured RAM retained');
  await page.locator('#brand_model').selectOption({index:2});
  await page.evaluate(()=>{window.stockRows=window.stockRows.slice(0,1);document.getElementById('brand_model').dispatchEvent(new Event('focus'));});
  await page.waitForFunction(()=>document.querySelectorAll('#brand_model option').length===2);
  if(await page.locator('#stock_in_id').inputValue()!==''||await page.locator('#brand_model').inputValue()!=='')throw Error('Assigned stock selection was retained');
  await page.evaluate(()=>{window.stockRows=[];document.getElementById('brand_model').dispatchEvent(new Event('focus'));});
  await page.waitForFunction(()=>document.getElementById('stock_in_count_badge').textContent==='0 Available in Stock');
  if(await page.locator('#brand_model option').count()!==1)throw Error('Empty stock still lists models');
  console.log('PASS: stock-only models, identical-model unit identity, refreshed assignment removal and empty stock.');
 }finally{await browser.close();}
})().catch(error=>{console.error(error.message);process.exit(1);});
