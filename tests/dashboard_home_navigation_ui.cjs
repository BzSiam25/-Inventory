const fs=require('fs'),path=require('path'),assert=require('node:assert/strict'),{chromium}=require('playwright');
(async()=>{const b=await chromium.launch({headless:true,executablePath:require('./qa/runtime.cjs').browserExecutable});try{for(const mode of ['dashboard','logged','guest']){const p=await b.newPage({viewport:{width:1440,height:950}}),errors=[];p.on('pageerror',e=>errors.push(e.message));await p.route('**/*',r=>{const u=new URL(r.request().url());if(u.hostname==='workspace.test'&&u.pathname==='/')return r.fulfill({contentType:'text/html',body:fs.readFileSync('test-results/ui-'+mode+'.html')});if(u.pathname.endsWith('ajax_notifications.php')||u.searchParams.get('action')==='live_offices')return r.fulfill({contentType:'application/json',body:JSON.stringify({success:true,count:0,offices:{}})});if(u.href.includes('bootstrap.min.css'))return r.fulfill({contentType:'text/css',body:fs.readFileSync('test-results/bootstrap-due.css')});if(u.href.includes('bootstrap.bundle.min.js'))return r.fulfill({contentType:'text/javascript',body:fs.readFileSync('test-results/bootstrap-access.js')});const f=path.join(process.cwd(),decodeURIComponent(u.pathname));if(u.hostname==='workspace.test'&&fs.existsSync(f)&&fs.statSync(f).isFile())return r.fulfill({body:fs.readFileSync(f),contentType:u.pathname.endsWith('.css')?'text/css':u.pathname.endsWith('.js')?'text/javascript':'image/png'});return r.fulfill({body:''});});await p.goto('http://workspace.test/');await p.emulateMedia({reducedMotion:'reduce'});if(mode==='dashboard'){await p.locator('#searchInput').fill('zz-not-a-company');assert.equal(await p.locator('.company-directory-row:visible').count(),0);await p.locator('#searchInput').fill('');assert.ok(await p.locator('.company-directory-row:visible').count()>0);await p.locator('#userDropdownToggle').click();assert.ok(await p.locator('#userDropdownMenu').isVisible());await p.locator('#userDropdownToggle').click();}else{assert.equal(await p.locator('.cta-section').count(),mode==='guest'?1:0);if(mode==='logged')assert.ok(await p.locator('.home-user-link').isVisible());}
if (mode === 'dashboard') {
    const sidebar = p.locator('#mainSidebar');
    const toggle = p.locator('#inventoryDesktopMenuToggle');
    const resize = p.getByRole('separator', { name: 'Resize sidebar' });
    const assertAligned = async expectedWidth => {
        const sidebarWidth = await sidebar.evaluate(node => node.getBoundingClientRect().width);
        const edges = await p.evaluate(() => {
            const sidebar = document.getElementById('mainSidebar').getBoundingClientRect();
            const workspace = document.querySelector('.dashboard-workspace').getBoundingClientRect();
            return [workspace.left - sidebar.right, innerWidth - workspace.right];
        });
        assert.equal(sidebarWidth, expectedWidth);
        assert.ok(edges.every(edge => Math.abs(edge) <= 1), 'Dashboard should fill the space beside the sidebar: ' + edges);
    };
    await assertAligned(205);
    await resize.press('ArrowRight');
    await assertAligned(215);
    await toggle.click();
    await assertAligned(60);
    await p.reload();
    await assertAligned(60);
    await toggle.click();
    await assertAligned(215);
    await resize.press('Home');
}
for(const width of [1440,1024,768,390]){await p.setViewportSize({width,height:844});if(mode==='dashboard'){const close=p.locator('#closeSidebarBtn');if(width<=768&&await close.count())await close.evaluate(e=>e.click());}await p.waitForTimeout(250);assert.ok(await p.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1),mode+' '+width+' overflow');if(mode==='dashboard'){const rects=await p.evaluate(()=>({header:document.querySelector('.dashboard-header').getBoundingClientRect().bottom,intro:document.querySelector('.dashboard-intro').getBoundingClientRect().top}));assert.ok(rects.header<=rects.intro,'Header overlaps workspace');}if(mode==='dashboard'&&width>576){const originalHeadingTop=await p.locator('.directory-table thead').evaluate(e=>e.getBoundingClientRect().top);await p.locator('.dashboard-workspace').evaluate(e=>e.scrollTop=10000);await p.waitForTimeout(200);const sticky=await p.evaluate(()=>({header:document.querySelector('.dashboard-header').getBoundingClientRect().bottom,heading:document.querySelector('.directory-table thead').getBoundingClientRect().top,scroll:document.querySelector('.dashboard-workspace').scrollTop,range:document.querySelector('.dashboard-workspace').scrollHeight-document.querySelector('.dashboard-workspace').clientHeight,offset:getComputedStyle(document.querySelector('.directory-table thead')).top,position:getComputedStyle(document.querySelector('.directory-table thead')).position}));assert.ok(Math.abs(sticky.heading-Math.max(sticky.header,originalHeadingTop-sticky.scroll))<=2,'Column headings not below app header at '+width+': '+JSON.stringify(sticky));if(width===1440)await p.screenshot({path:'test-results/dashboard-sticky-heading.png'});await p.locator('.dashboard-workspace').evaluate(e=>e.scrollTop=0);}if(width===1440||width===390)await p.screenshot({path:'test-results/'+mode+'-new-'+width+'.png'});if(mode!=='dashboard'&&width===390){await p.locator('#navToggle').click();assert.equal(await p.locator('#navToggle').getAttribute('aria-expanded'),'true');assert.ok(await p.locator('#navLinks').isVisible());await p.keyboard.press('Escape');assert.equal(await p.locator('#navToggle').getAttribute('aria-expanded'),'false');}}
assert.deepEqual(errors,[]);await p.close();}console.log('PASS: dashboard search/profile menu, responsive headers at four widths, homepage mobile menu and guest-only sign-in section.');}finally{await b.close();}})().catch(e=>{console.error(e);process.exitCode=1});
