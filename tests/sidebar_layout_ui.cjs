const {chromium}=require('playwright'),fs=require('fs'),os=require('os'),path=require('path'),assert=require('node:assert/strict');
(async()=>{const b=await chromium.launch({headless:true,executablePath:require('./qa/runtime.cjs').browserExecutable});try{const p=await b.newPage({viewport:{width:1366,height:850}});let html=fs.readFileSync(path.join(os.tmpdir(),'inventory-sidebar-check.html'),'utf8').replace(/<script\b[^>]*src=[^>]*>[\s\S]*?<\/script>/gi,'');await p.route('https://**',r=>r.abort());await p.route('http://sidebar.test/**',r=>r.fulfill({contentType:'text/html',body:html}));await p.goto('http://sidebar.test/');await p.addStyleTag({content:'*{box-sizing:border-box}#mainSidebar{width:228px;display:flex;flex-direction:column}#mainSidebar ul{list-style:none}#mainSidebar .collapse:not(.show){display:none}#mainSidebar .nav{display:flex;flex-direction:column}'});await p.locator('a[href="#transferMenu"]').click();assert.ok(await p.locator('#transferMenu').evaluate(e=>e.classList.contains('show')));
const transferLinks=p.locator('#transferMenu > .nav > .nav-item > .nav-link');
assert.deepEqual(await transferLinks.locator('span').allTextContents(),['Office Transfer','Internal Device Transfer','Transfer History']);
const transferStyles=await transferLinks.evaluateAll(links=>links.map(link=>{
 const style=getComputedStyle(link);
 return [style.paddingInlineStart,style.fontSize,link.querySelector('span').getBoundingClientRect().left];
}));
assert.deepEqual(transferStyles,[transferStyles[0],transferStyles[0],transferStyles[0]],'Transfer submenu peers should have aligned labels and matching font sizes');
const clipped=await p.locator('#mainSidebar .nav-link>span').evaluateAll(nodes=>nodes.filter(e=>e.getBoundingClientRect().width>0&&e.scrollWidth>e.clientWidth+1).map(e=>e.textContent));assert.deepEqual(clipped,[],'Menu labels clipped');await p.locator('a[href="#transferMenu"]').click();assert.equal(await p.locator('#transferMenu').evaluate(e=>e.classList.contains('show')),false);

const inventory = p.getByRole('button', { name: 'Inventory Data' });
const operations = p.getByRole('button', { name: 'IT Operations' });
const admin = p.getByRole('button', { name: 'Administration' });
assert.equal(await p.locator('#mainSidebar > .nav .collapse.show').count(), 0);
await inventory.press('Space');
assert.equal(await inventory.getAttribute('aria-expanded'), 'true');
assert(await p.getByRole('link', { name: 'Upload', exact: true }).isVisible());
await operations.click();
assert.equal(await inventory.getAttribute('aria-expanded'), 'false');
assert(await p.getByRole('link', { name: 'IT Clearance', exact: true }).isVisible());
await admin.click();
assert.equal(await operations.getAttribute('aria-expanded'), 'false');
assert(await p.getByRole('link', { name: 'Password Reset', exact: true }).isVisible());
assert(await p.locator('#mainSidebar').getByRole('link', { name: 'Logout', exact: true }).isVisible());
console.log('PASS: section navigation, keyboard toggles, and aligned transfer links.');
}finally{await b.close();}})().catch(e=>{console.error(e);process.exit(1)});
