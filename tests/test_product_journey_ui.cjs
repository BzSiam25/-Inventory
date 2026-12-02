const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const { execFileSync } = require('node:child_process');
const { chromium } = require('playwright');

const root = path.join(__dirname, '..');
const xampp = 'C:/xampp/php/php.exe';
const php = process.env.PHP_BINARY || (fs.existsSync(xampp) ? xampp : 'php');
const edge = 'C:/Program Files (x86)/Microsoft/Edge/Application/msedge.exe';
const executablePath = process.env.BROWSER_EXECUTABLE || (fs.existsSync(edge) ? edge : undefined);

async function run() {
    const { html, tag } = JSON.parse(execFileSync(php, [path.join(__dirname, 'render_product_journey_fixture.php')], {
        cwd: root, encoding: 'utf8', maxBuffer: 1024 * 1024,
    }));

    const browser = await chromium.launch({ headless: true, executablePath });
    try {
        const page = await browser.newPage({ viewport: { width: 1280, height: 900 } });
        await page.clock.install();
        const errors = [];
        page.on('pageerror', error => errors.push(error.message));
        let liveCustody = null;
        await page.route('**/*', async route => {
            const url = new URL(route.request().url());
            if (url.origin !== 'http://journey-qa.test') return route.fulfill({ body: '' });
            if (url.pathname === '/product_journey.php') {
                if (url.searchParams.has('live_custody')) {
                    return route.fulfill(liveCustody
                        ? { json: liveCustody }
                        : { status: 503, json: {} });
                }
                return route.fulfill({ contentType: 'text/html; charset=utf-8', body: html });
            }
            if (['/css/product_journey.css', '/js/product_journey.js'].includes(url.pathname)) {
                return route.fulfill({ path: path.join(root, url.pathname.slice(1)) });
            }
            return route.fulfill({ body: '' });
        });
        await page.goto('http://journey-qa.test/product_journey.php?search=' + encodeURIComponent(tag));
        await page.getByRole('heading', { name: 'Product Journey', exact: true }).waitFor();
        assert.equal(await page.locator('input[name="search"]').inputValue(), tag);
        assert.match(await page.locator('.asset-hero-card').innerText(), /QA Journey Laptop/);

        const timeline = page.locator('#journey-panel-journey');
        assert.equal(await timeline.isVisible(), true);
        assert.deepEqual(await timeline.locator('.journey-usage-notes li').allTextContents(), [
            'QA first usage note',
            'QA second usage note',
        ]);
        const titles = await timeline.locator('.timeline-card h6').allTextContents();
        assert.deepEqual(titles.slice(0, 3), ['Asset Registration & Tagging', 'Internal Transfer', 'Office Transfer']);
        const office = timeline.locator('.timeline-card').filter({ has: page.getByRole('heading', { name: 'Office Transfer', exact: true }) });
        for (const value of ['QA Internal Recipient', '99000002', 'QA Officer', 'QA Section', 'QA Department', '02 Oct 2026', '05 Oct 2026']) {
            assert.ok((await office.innerText()).includes(value), 'Office card is missing ' + value);
        }

        const initialCustody = page.waitForResponse(response => response.url().includes('live_custody='));
        await page.getByRole('tab', { name: 'Asset Details' }).click();
        await initialCustody;
        const details = page.locator('#journey-panel-details');
        assert.match(await details.innerText(), /QA Office Recipient/);
        assert.match(await details.innerText(), /QA CPU/);
        assert.equal(await timeline.isVisible(), false);
        const received = details.locator('#journeyCustodyReceivedOn time');
        assert.equal(await received.getAttribute('datetime'), '2026-10-05');
        const card = details.locator('#journeyCustodyCard');
        liveCustody = {
            html: (await card.innerHTML()).replaceAll('2026-10-05', '2026-10-08')
                .replace('05 Oct 2026', '08 Oct 2026').replace('QA Office Recipient', 'QA New Recipient'),
            holder: 'QA New Recipient',
        };
        await page.clock.fastForward(10000);
        await details.getByText('08 Oct 2026', { exact: true }).waitFor();
        assert.equal(await received.getAttribute('datetime'), '2026-10-08');
        assert.match(await card.innerText(), /QA New Recipient/);
        assert.equal(await page.locator('#journeyCustodyOverview').innerText(), 'QA New Recipient');
        await page.getByRole('tab', { name: 'Journey', exact: true }).click();
        assert.equal(await timeline.locator('.journey-usage-notes').isVisible(), true);
        assert.deepEqual(errors, []);
        console.log('PASS: actual Product Journey page, asset lookup, notes, chronological transfers, custody and tabs; fixture rolled back.');
    } finally {
        await browser.close();
    }
}

run().catch(error => {
    console.error(error);
    process.exitCode = 1;
});
