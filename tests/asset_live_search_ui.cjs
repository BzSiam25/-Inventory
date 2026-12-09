const assert = require('node:assert/strict');
const { chromium } = require('playwright');
const { browserExecutable } = require('./qa/runtime.cjs');

async function main() {
    const browser = await chromium.launch({ headless: true, executablePath: browserExecutable });
    try {
        const page = await browser.newPage();
        page.setDefaultTimeout(8000);
        const errors = [];
        const origin = 'http://asset-search.test';
        const assets = [
            { id: '1', tag: 'HO-LP-1', serial: 'PC-QA-01', model: 'QA Needle', employee: 'QA Agent', employeeId: '1234', user: 'QA Agent (1234)' },
            { id: '2', tag: 'HO-LP-10', serial: 'PC-QA-02', model: 'QA Other', employee: 'QA Agent', employeeId: '1234', user: 'QA Agent (1234)' },
        ];
        const fixture = (action, query, names, options) => `<!doctype html>
            <div class="search-container"><form class="search-form" action="laptop.php" method="get">
                <input type="hidden" name="action" value="${action}">
                <input type="hidden" name="company" value="HO">
                <input type="hidden" name="category" value="laptop">
                <input name="search" value="${query}" required><button>Search</button>
            </form><span class="total-pill">${names.length} records</span></div>
            <table id="${action === 'edit' ? 'categoryEditTable' : 'data-table'}"><thead><tr><th>Asset</th></tr></thead>
                <tbody>${names.map(name => `<tr><td>${name}</td></tr>`).join('')}</tbody></table>
            <ul class="pagination"><li>${names.length} matching rows</li></ul>
            <span id="assetSearchResultCount" hidden data-total="${names.length}"></span>
            <script type="application/json" id="assetSearchSuggestions">${JSON.stringify(options)}</script>
            <script src="/js/asset_live_search.js"></script>`;

        page.on('pageerror', error => errors.push(error.message));
        await page.route(`${origin}/**`, async route => {
            const url = new URL(route.request().url());
            if (url.pathname === '/js/asset_live_search.js') {
                return route.fulfill({ path: 'js/asset_live_search.js', contentType: 'application/javascript' });
            }
            const action = url.searchParams.get('action');
            const query = url.searchParams.get('search') || '';
            const selected = url.searchParams.get('search_asset');
            const matches = assets.filter(asset => selected ? asset.id === selected
                : [asset.tag, asset.serial, asset.employee, asset.employeeId].some(value => value.toLowerCase().includes(query.toLowerCase())));
            return route.fulfill({ contentType: 'text/html; charset=utf-8',
                body: fixture(action, query, matches.map(asset => asset.model), matches) });
        });

        for (const action of ['view', 'edit']) {
            await page.goto(`${origin}/laptop.php?action=${action}&company=HO&category=laptop&page=2`);
            const input = page.locator('input[name="search"]');
            const table = page.locator('table');
            await page.evaluate(() => { window.searchDocumentMarker = true; });
            for (const [query, count] of [['lp-1', 2], ['qa-01', 1], ['aGeNt', 2], ['234', 2]]) {
                await input.fill(query);
                await page.waitForFunction(expected => document.querySelectorAll('[role="option"]').length === expected, count,
                    { timeout: 8000 });
                assert.deepEqual(await table.locator('tbody td').allTextContents(), ['QA Needle', 'QA Other']);
            }
            assert.deepEqual(await page.locator('[role="option"] .asset-search-user').allTextContents(),
                ['QA Agent (1234)', 'QA Agent (1234)']);
            if (action === 'view') {
                await input.press('ArrowDown');
                await input.press('Enter');
            } else {
                await page.getByRole('option').filter({ has: page.getByText('HO-LP-1', { exact: true }) }).click();
            }
            await page.waitForURL(`**/laptop.php?action=${action}&company=HO&category=laptop&search=HO-LP-1&search_asset=1`);
            assert.deepEqual(await table.locator('tbody td').allTextContents(), ['QA Needle']);
            assert.equal(await page.locator('.total-pill').textContent(), '1 records');
            assert.equal(await page.locator('.pagination').textContent(), '1 matching rows');
            assert.equal(await input.evaluate(element => element === document.activeElement), true);
            await input.fill('missing');
            await page.getByRole('status').getByText('No matching assets.').waitFor();
            await page.getByRole('button', { name: 'Clear', exact: true }).click();
            await page.waitForURL(`**/laptop.php?action=${action}&company=HO&category=laptop`);
            assert.deepEqual(await table.locator('tbody td').allTextContents(), ['QA Needle', 'QA Other']);
            assert.equal(await input.inputValue(), '');
            assert.equal(await page.evaluate(() => window.searchDocumentMarker), true);
        }
        assert.deepEqual(errors, []);
        console.log('PASS: View and Edit suggestions for four fields, exact selection by keyboard or mouse, count, focus and clear.');
    } finally {
        await browser.close();
    }
}

main().catch(error => {
    console.error(error);
    process.exitCode = 1;
});
