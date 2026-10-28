const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const os = require('node:os');
const { chromium } = require('playwright');
const root = path.resolve(__dirname, '..');
(async () => {
  const browser = await chromium.launch({ headless: true, executablePath: 'C:/Program Files (x86)/Microsoft/Edge/Application/msedge.exe' });
  try {
    const page = await browser.newPage({ viewport: { width: 1280, height: 900 } });
    const errors = []; page.on('pageerror', error => errors.push(error.message));
    const headers = ['Company Code','Purbani Serial No','Item Name','Brand Model','Processor','Existing User','Present Condition','Purchase Date','Warranty Period','Comments','H/W Replace History','Inspection'];
    const fixture = '<html><head></head><body><div class="container"><div class="search-container"><form class="search-form"><input name="search"><button>Search</button></form><h3>Total laptop for Company HO: 2</h3><button id="export" onclick="window.exportsClicked=(window.exportsClicked||0)+1">Save as CSV</button></div><div class="table-container"><table id="data-table"><thead><tr>'+headers.map((h,i)=>'<th'+(i===11?' data-cc-col="inspection" data-cc-after="brand_model"':'')+'>'+h+'</th>').join('')+'</tr></thead><tbody>'+[
      ['HO','HO-LP-1','Laptop','ThinkPad T14','Core i7','Amina','Running','2026-01-01','3 years','Approved','<button data-history="Replaced SSD" onclick="window.historyClicked=(window.historyClicked||0)+1">View History</button>','Passed'],
      ['HO','HO-LP-2','Laptop','Dell Latitude','Core i5','Rahim','Repair','2025-01-01','1 year','','<button>View History</button>','Pending']
    ].map(row=>'<tr>'+row.map(value=>'<td>'+value+'</td>').join('')+'</tr>').join('')+'</tbody></table></div></div></body></html>';
    await page.route('**/*', route => route.fulfill({contentType:'text/html',body:fixture}));
    await page.goto('http://profiles.test/laptop.php?action=view&company=HO&category=laptop');
    for (const css of ['all.css','view_modern.css','asset_profiles.css']) await page.addStyleTag({ content: fs.readFileSync(path.join(root,'css',css),'utf8').replace(/@import[^;]+;/g,'') });
    await page.addScriptTag({path:path.join(root,'js/custom_column_position.js')});
    const sourceBefore=await page.locator('#data-table').innerText();
    await page.addScriptTag({path:path.join(root,'js/asset_profiles.js')});
    assert.equal(await page.locator('.ap-record').count(),2);
    assert.equal(await page.locator('#data-table').isVisible(),false);
    assert.equal(await page.locator('.search-container h3').evaluate(n=>getComputedStyle(n).fontWeight),'700');
    await page.locator('.ap-record').first().locator('summary').click();
    assert.equal(await page.locator('.ap-profile-dialog').isVisible(),true);
    assert.equal(await page.locator('.ap-profile-dialog dt').count(),headers.length);
    assert.match(await page.locator('.ap-profile-dialog').innerText(),/Passed/);
    const identityLabels=await page.locator('.ap-profile-dialog .ap-detail-group').first().locator('dt').allTextContents();
    assert.equal(identityLabels.indexOf('Inspection'),identityLabels.indexOf('Brand Model')+1,'Custom field keeps its chosen position');
    await page.locator('.ap-profile-dialog').evaluate(n=>Promise.all(n.getAnimations().map(a=>a.finished)));
    await page.screenshot({path:path.join(os.tmpdir(),'inventory-asset-profile-dialog-desktop.png'),fullPage:true});
    await page.locator('.ap-profile-dialog').getByRole('button',{name:'View History'}).click();
    assert.equal(await page.evaluate(()=>window.historyClicked),1);
    assert.equal(await page.locator('.ap-profile-dialog').isVisible(),false,'History action releases native dialog top layer');
    await page.locator('.ap-record').first().locator('summary').press('Enter');
    assert.equal(await page.locator('.ap-profile-dialog').isVisible(),true);
    await page.keyboard.press('Escape');
    assert.equal(await page.locator('.ap-profile-dialog').isVisible(),false);
    assert.equal(await page.locator('.ap-record').first().locator('dt').count(),headers.length,'Dialog close restores complete record');
    await page.locator('#export').click();assert.equal(await page.evaluate(()=>window.exportsClicked),1);
    const sourceAfter=await page.locator('#data-table').evaluate(t=>{t.hidden=false;t.classList.remove('ap-source-table');const text=t.innerText;t.hidden=true;t.classList.add('ap-source-table');return text;});
    assert.equal(sourceAfter,sourceBefore,'CSV/source field content preserved');
    await page.locator('.ap-filter input').fill('Rahim');
    assert.equal(await page.locator('.ap-record:visible').count(),1);
    await page.locator('.ap-filter input').fill('does not exist');assert.equal(await page.locator('.ap-empty').isVisible(),true);
    await page.locator('.ap-filter input').fill('');assert.equal(await page.locator('.ap-record[open]').count(),2,'All fields visible by default');
    await page.getByRole('button',{name:'Collapse all'}).click();
    await page.getByRole('button',{name:'Expand all'}).click();assert.equal(await page.locator('.ap-record[open]').count(),2);
    await page.getByRole('button',{name:'Collapse all'}).click();assert.equal(await page.locator('.ap-record[open]').count(),0);
    await page.screenshot({path:path.join(os.tmpdir(),'inventory-asset-profiles-desktop.png'),fullPage:true});
    await page.setViewportSize({width:390,height:844});
    assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=window.innerWidth+1),'No mobile horizontal overflow');
    await page.locator('.ap-record').first().locator('summary').click();
    assert.equal(await page.locator('.ap-profile-dialog').isVisible(),true);
    const bounds=await page.locator('.ap-profile-dialog').boundingBox();assert.ok(bounds.x>=0 && bounds.x+bounds.width<=391);
    await page.locator('.ap-profile-dialog').evaluate(n=>Promise.all(n.getAnimations().map(a=>a.finished)));
    await page.screenshot({path:path.join(os.tmpdir(),'inventory-asset-profiles-mobile.png'),fullPage:true});
    await page.getByRole('button',{name:'Close asset details',exact:true}).click();
    assert.equal(await page.locator('.ap-profile-dialog').isVisible(),false);
    assert.deepEqual(errors,[]);
    console.log('PASS: bold total, full-record popup, custom fields, history action, keyboard close, data restoration, source/CSV data, filters and mobile layout.');
    console.log(path.join(os.tmpdir(),'inventory-asset-profiles-desktop.png'));
    console.log(path.join(os.tmpdir(),'inventory-asset-profiles-mobile.png'));
  } finally { await browser.close(); }
})().catch(error=>{console.error(error);process.exitCode=1;});
