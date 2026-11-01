const fs = require('fs');
const { chromium } = require('playwright');
(async () => {
  const source = fs.readFileSync(require('path').join(__dirname, '../email_info.php'), 'utf8');
  const start = source.indexOf('    const emailInfoRemainingMs =');
  const code = source.slice(start, source.indexOf('    const pendingEmailRequests =', start)).replace(/<\?=[\s\S]*?\?>/g, '600');
  const html = source.slice(source.indexOf('<dialog id="emailHandoverDialog"'), source.indexOf('</dialog>', source.indexOf('<dialog id="emailHandoverDialog"')) + 9).replace(/<\?=[\s\S]*?\?>/g, '2026-11-01');
  const browser = await chromium.launch({headless:true, executablePath:'C:/Program Files (x86)/Microsoft/Edge/Application/msedge.exe'});
  try {
    for (const success of [true, false]) {
      const page = await browser.newPage();
      await page.setContent(`<button id="open" type="button" onclick='openEmailHandover({account_id:1,item_id:2,email:"test@example.invalid",req_id:"TEST"},this)'>Open</button>${html}`);
      await page.addScriptTag({content:`window.fetch=async(url,options)=>{if(url!=='email_handover.php'||options.redirect!=='error')throw Error('Wrong endpoint');return {ok:${success},headers:{get:()=> 'application/json'},json:async()=>({success:${success},date:'2026-11-01',message:'Email Info access has expired.'})};};`+code});
      await page.click('#open');
      await page.click('[data-confirm-handover]');
      if (success) {
        await page.getByText('Handed Over 2026-11-01',{exact:true}).waitFor();
        if (await page.locator('dialog').evaluate(d=>d.open)) throw Error('Success dialog remained open');
      } else {
        await page.getByRole('alert').filter({hasText:'Email Info access has expired.'}).waitFor();
        if (!await page.locator('dialog').evaluate(d=>d.open)) throw Error('Expiry dialog disappeared');
      }
      if(page.url()!=='about:blank')throw Error('Confirm navigated the page');
      await page.close();
    }
    console.log('PASS: actual Confirm markup saves without navigation; expired access stays in popup with an error.');
  } finally { await browser.close(); }
})().catch(error=>{console.error(error.message);process.exit(1);});
