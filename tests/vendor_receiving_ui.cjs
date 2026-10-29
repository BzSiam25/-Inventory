const assert=require('node:assert/strict');
const {chromium}=require('playwright');
const path=require('node:path');
(async()=>{
 const browser=await chromium.launch({headless:true,executablePath:process.env.BROWSER_EXECUTABLE||'C:/Program Files (x86)/Microsoft/Edge/Application/msedge.exe'});
 try {
  const page=await browser.newPage({viewport:{width:1280,height:800}});
  await page.setContent('<form><input name="purchase_from" value="Default"><input name="challan_no" value="INV-1"><table><tbody id="recv_items_tbody"><tr><td>Printer</td><td><input type="number" name="receiving_now[42]" value="5" max="5"></td><td><input name="unit_price[42]" value="10"></td></tr></tbody></table></form>');
  await page.addScriptTag({path:path.join(__dirname,'../js/requisition_vendor_receiving.js')});
  await page.getByRole('button',{name:'+ Vendor allocation',exact:true}).click();
  assert.equal(await page.locator('[name="receiving_now[42]"]').inputValue(),'5');
  await page.getByRole('button',{name:'+ Add vendor',exact:true}).click();
  const rows=page.locator('.vendor-split-row');
  await rows.nth(0).getByLabel('Vendor',{exact:true}).fill('Ryans');
  await rows.nth(0).getByLabel('Qty',{exact:true}).fill('3');
  await rows.nth(1).getByLabel('Vendor',{exact:true}).fill('Star Tech');
  await rows.nth(1).getByLabel('Qty',{exact:true}).fill('2');
  assert.equal(await page.locator('[name="receiving_now[42]"]').inputValue(),'5');
  assert.equal(await page.locator('[name="receiving_now[42]"]').evaluate(n=>n.readOnly),true);
  const data=await page.locator('form').evaluate(f=>Object.fromEntries(new FormData(f)));
  assert.equal(data['vendor_lines[42][1][vendor]'],'Star Tech');
  assert.equal(data['vendor_lines[42][0][quantity]'],'3');
  await rows.nth(1).getByLabel('Qty',{exact:true}).fill('3');
  assert.equal(await rows.nth(1).getByLabel('Qty',{exact:true}).evaluate(n=>n.checkValidity()),false);
  await page.getByRole('button',{name:'Use single shipment vendor'}).click();
  assert.equal(await page.locator('.vendor-split-row').count(),0);
  assert.equal(await page.locator('[name="receiving_now[42]"]').inputValue(),'5');
  await page.locator('#recv_items_tbody').evaluate(n=>n.innerHTML='<tr><td>New item</td><td><input type="number" name="receiving_now[43]" value="2" max="2"></td></tr>');
  await page.getByRole('button',{name:'+ Vendor allocation',exact:true}).waitFor();
  console.log('PASS: vendor split quantities, payload, due limit, legacy restore and dynamic modal refresh.');
 } finally {await browser.close()}
})().catch(e=>{console.error(e);process.exit(1)});
