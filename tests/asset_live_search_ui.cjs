const assert = require('node:assert/strict');
const { chromium } = require('playwright');
const { browserExecutable } = require('./qa/runtime.cjs');

async function main() {
    const browser = await chromium.launch({ headless: true, executablePath: browserExecutable });
    try {
        const page = await browser.newPage();
        const errors = [];
        const origin = 'http://asset-search.test';
        const fixture = (action, query, names) => `<!doctype html>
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
            <script src="/js/asset_live_search.js"></script>`;

        page.on('pageerror', error => errors.push(error.message));
        await page.route(`${origin}/**`, async route => {
            const url = new URL(route.request().url());
            if (url.pathname === '/js/asset_live_search.js') {
                return route.fulfill({ path: 'js/asset_live_search.js', contentType: 'application/javascript' });
            }
            const action = url.searchParams.get('action');
            const query = url.searchParams.get('search') || '';
            const names = ['QA Needle', 'QA Other'].filter(name => name.toLowerCase().includes(query.toLowerCase()));
            return route.fulfill({ contentType: 'text/html; charset=utf-8', body: fixture(action, query, names) });
        });

        for (const action of ['view', 'edit']) {
            await page.goto(`${origin}/laptop.php?action=${action}&company=HO&category=laptop&page=2`);
            const input = page.locator('input[name="search"]');
            const table = page.locator('table');
            await page.evaluate(() => { window.searchDocumentMarker = true; });
            await input.fill('nEeDl');
            await page.waitForURL(`**/laptop.php?action=${action}&company=HO&category=laptop&search=nEeDl`);
            assert.deepEqual(await table.locator('tbody td').allTextContents(), ['QA Needle']);
            assert.equal(await page.locator('.total-pill').textContent(), '1 records');
            assert.equal(await page.locator('.pagination').textContent(), '1 matching rows');
            assert.equal(await input.evaluate(element => element === document.activeElement), true);
            await input.fill('missing');
            await page.getByRole('status').getByText('No matching records.').waitFor();
            await page.getByRole('button', { name: 'Clear', exact: true }).click();
            await page.waitForURL(`**/laptop.php?action=${action}&company=HO&category=laptop`);
            assert.deepEqual(await table.locator('tbody td').allTextContents(), ['QA Needle', 'QA Other']);
            assert.equal(await input.inputValue(), '');
            assert.equal(await page.evaluate(() => window.searchDocumentMarker), true);
        }
        assert.deepEqual(errors, []);
        console.log('PASS: View and Edit live search, partial results, count, pagination, focus, clear and no page reload.');
    } finally {
        await browser.close();
    }
}

main().catch(error => {
    console.error(error);
    process.exitCode = 1;
});
