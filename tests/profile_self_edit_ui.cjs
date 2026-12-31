const fs = require('node:fs');
const path = require('node:path');
const assert = require('node:assert/strict');
const { chromium } = require('playwright');
const { browserExecutable } = require('./qa/runtime.cjs');

(async () => {
    const browser = await chromium.launch({ headless: true, executablePath: browserExecutable });
    try {
        const page = await browser.newPage({ viewport: { width: 1280, height: 900 } });
        const pageErrors = [];
        page.on('pageerror', error => pageErrors.push(error.message));
        await page.route('**/*', route => {
            const url = new URL(route.request().url());
            if (route.request().method() !== 'GET') throw new Error('Profile edit UI test must not submit changes.');
            if (url.hostname === 'profile-edit.test' && url.pathname === '/') {
                return route.fulfill({ contentType: 'text/html', body: fs.readFileSync('test-results/profile-page.html') });
            }
            if (url.href.includes('bootstrap.min.css')) {
                return route.fulfill({ contentType: 'text/css', body: fs.readFileSync('test-results/bootstrap-due.css') });
            }
            if (url.href.includes('bootstrap.bundle.min.js')) {
                return route.fulfill({ contentType: 'text/javascript', body: fs.readFileSync('test-results/bootstrap-access.js') });
            }
            const file = path.join(process.cwd(), decodeURIComponent(url.pathname));
            if (url.hostname === 'profile-edit.test' && fs.existsSync(file) && fs.statSync(file).isFile()) {
                const type = url.pathname.endsWith('.css') ? 'text/css' : url.pathname.endsWith('.js') ? 'text/javascript' : 'image/png';
                return route.fulfill({ body: fs.readFileSync(file), contentType: type });
            }
            return route.fulfill({ body: '' });
        });

        await page.goto('http://profile-edit.test/');
        const editButton = page.getByRole('button', { name: 'Edit profile' });
        const editView = page.locator('#profileEditView');
        assert.equal(await editButton.count(), 1, 'Allowed role should see Edit profile.');
        assert.equal(await editView.isHidden(), true, 'Edit form should be closed initially.');
        await editButton.click();
        assert.equal(await editView.isVisible(), true, 'Edit form did not open.');
        assert.ok(await page.getByLabel(/Full name/).isVisible());
        assert.ok(await page.getByLabel('Official email').isVisible());
        assert.ok(await page.getByLabel('Designation').isVisible());
        assert.ok(await page.getByLabel('Department').isVisible());
        assert.ok(await page.getByLabel('Section / Office').isVisible());
        const initialName = await page.locator('#profileEditName').inputValue();
        await page.locator('#profileEditName').fill('Unsaved QA Name');
        await page.getByRole('button', { name: 'Cancel' }).click();
        assert.equal(await editView.isHidden(), true, 'Cancel did not close the edit form.');
        await editButton.click();
        assert.equal(await page.locator('#profileEditName').inputValue(), initialName, 'Cancel did not discard unsaved edits.');

        await page.setViewportSize({ width: 390, height: 844 });
        const closeSidebar = page.locator('#closeSidebarBtn');
        if (await closeSidebar.count()) await closeSidebar.evaluate(button => button.click());
        assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth + 1), 'Profile edit layout overflows mobile viewport.');
        assert.deepEqual(pageErrors, []);
        console.log('PASS: own-profile edit form visibility, editable fields, cancel behavior and mobile layout.');
    } finally {
        await browser.close();
    }
})().catch(error => {
    console.error(error);
    process.exitCode = 1;
});
