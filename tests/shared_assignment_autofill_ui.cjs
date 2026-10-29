const assert=require('node:assert/strict'),fs=require('node:fs'),path=require('node:path');
const {chromium}=require('playwright');
(async()=>{const browser=await chromium.launch({headless:true,executablePath:process.env.BROWSER_EXECUTABLE||'C:/Program Files (x86)/Microsoft/Edge/Application/msedge.exe'});try{
const page=await browser.newPage();
const dept={scope:'department',department:'IT',section:'Infrastructure',room:'Room 3'},office={scope:'office',department:'',section:'',room:'Lake Office'};
await page.setContent('<form id="sharedAssignmentForm"><select id="scope"><option value="department">Department</option><option value="office">Office</option></select><select id="department"><option value="">Choose</option><option>IT</option></select><select id="section"></select><input id="room"><input id="stockFilter"><span id="assignmentAutofillStatus"></span><span id="assignmentSelectedCount"></span><table><tbody>'+[dept,dept,office].map((d,i)=>`<tr data-destination='${JSON.stringify(d)}'><td><input type="checkbox" name="stock_ids[]" value="${i}"></td></tr>`).join('')+'</tbody></table></form>');
const source=fs.readFileSync(path.join(__dirname,'../shared_asset_assignment.php'),'utf8');
const script=source.match(/<script>const sectionMap=([\s\S]*?)<\/script>/)[0].replace(/^<script>|<\/script>$/g,'').replace(/<\?=[\s\S]*?\?>/g,'{"IT":["Infrastructure"]}');
await page.addScriptTag({content:script});
const boxes=page.locator('[name="stock_ids[]"]');await boxes.nth(0).check();
assert.equal(await page.locator('#department').inputValue(),'IT');assert.equal(await page.locator('#section').inputValue(),'Infrastructure');assert.equal(await page.locator('#room').inputValue(),'Room 3');
await boxes.nth(1).check();assert.equal(await page.locator('[name="stock_ids[]"]:checked').count(),2);
await boxes.nth(2).check();assert.equal(await page.locator('[name="stock_ids[]"]:checked').count(),1);assert.equal(await page.locator('#scope').inputValue(),'office');assert.equal(await page.locator('#room').inputValue(),'Lake Office');assert.equal(await page.locator('#department').isDisabled(),true);
console.log('PASS: original department, section/location autofill and mixed-destination selection protection.');
}finally{await browser.close()}})().catch(e=>{console.error(e);process.exit(1)});
