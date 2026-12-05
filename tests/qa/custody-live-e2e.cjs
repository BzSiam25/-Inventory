const assert=require('node:assert/strict');
const path=require('node:path'), {spawn,execFileSync}=require('node:child_process');
const {randomBytes}=require('node:crypto'), {chromium}=require('playwright');
const tag='QA-LIVE-CUSTODY-'+randomBytes(6).toString('hex');
const {php, browserExecutable}=require('./runtime.cjs');
const port=18768, origin='http://127.0.0.1:'+port;
const fixture=mode=>JSON.parse(execFileSync(php,[path.join(__dirname,'custody-live-fixture.php'),mode,tag],{encoding:'utf8'}));
(async()=>{
 let server,browser,started=false;
 try {
  started=true;
  const data=fixture('seed');
  server=spawn(php,['-S','127.0.0.1:'+port,path.join(__dirname,'custody-live-router.php')],{env:{...process.env, INVENTORY_QA_CUSTODY:'1'},windowsHide:true,stdio:['ignore','ignore','pipe']});
  await new Promise((resolve,reject)=>{
   const timer=setTimeout(()=>reject(Error('QA server startup timed out')),7000);
   server.stderr.on('data',chunk=>{
    if(String(chunk).includes('Development Server')){clearTimeout(timer);resolve();}
   });
   server.once('error',reject);
   server.once('exit',code=>{clearTimeout(timer);reject(Error('QA server exited '+code));});
  });
  browser=await chromium.launch({headless:true,executablePath:browserExecutable});
  const page=await browser.newPage();
  await page.route('**/*',route=>{
   const url=new URL(route.request().url());
   if(url.origin===origin)return route.continue();
   return route.fulfill({body:''});
  });
  let navigations=0;
  page.on('framenavigated',frame=>{if(frame===page.mainFrame())navigations++;});
  const response = await page.goto(origin+'/product_journey.php?search='+encodeURIComponent(tag)+'&tab=details');
  assert.equal(response.status(), 200, 'Product Journey did not open for the synthetic QA account');
  const date=page.locator('#journeyCustodyReceivedOn time');
  assert.equal(await date.getAttribute('datetime'),data.previous);
  assert.match(await page.locator('#journeyCustodyCard').innerText(),/QA Internal Recipient/);
  const api=page.waitForResponse(response=>new URL(response.url()).searchParams.get('live_custody')===String(data.assetId)&&response.status()===200,{timeout:17000});
  const sequenceStart=await page.evaluate(()=>performance.now());
  assert.equal(fixture('move').status,'saved');
  await api;
  await page.waitForFunction(day=>document.querySelector('#journeyCustodyReceivedOn time')?.dateTime===day,data.today,{timeout:5000});
  const elapsed=await page.evaluate(()=>performance.now());
  assert.ok(elapsed>=9000 && elapsed<15000,'Browser updated outside the 10-second polling window: '+elapsed);
  assert.ok(elapsed-sequenceStart>5000,'Date was already updated before the scheduled poll');
  assert.match(await page.locator('#journeyCustodyCard').innerText(),/QA Original Holder/);
  assert.equal(await page.locator('#journeyCustodyOverview').innerText(),'QA Original Holder');
  assert.equal(navigations,1,'Page reloaded during polling');
  console.log('PASS: A real QA handover changed Received On from '+data.previous+' to '+data.today+' at '+(elapsed/1000).toFixed(2)+'s after navigation, with no reload.');
 }finally{
  if(browser)await browser.close();
  if(server)server.kill();
  if(started){assert.equal(fixture('cleanup').status,'removed');console.log('PASS: Temporary asset and handover records were removed from inventory_qa.');}
 }
})().catch(error=>{console.error(error);process.exitCode=1;});
