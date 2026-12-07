const assert = require('node:assert/strict');
const fs = require('node:fs');
const { chromium } = require('playwright');
const XLSX = require('../js/xlsx.full.min.js');
const { browserExecutable } = require('./qa/runtime.cjs');

async function main() {
    const browser = await chromium.launch({ headless: true, executablePath: browserExecutable });
    try {
        const page = await browser.newPage();
        const requests = [];
        const errors = [];
        const origin = 'http://inventory-qa.test';
        const fixture = fs.readFileSync('test-results/ui-upload.html', 'utf8')
            .replace(/const dbCategories = .*?;\r?\n/, 'const dbCategories = [];\n');
        page.on('pageerror', error => errors.push(error.message));
        await page.route('**/*', async route => {
            const url = new URL(route.request().url());
            if (url.pathname.endsWith('/bootstrap.bundle.min.js')) {
                return route.fulfill({ path: require.resolve('bootstrap/dist/js/bootstrap.bundle.min.js'), contentType: 'application/javascript' });
            }
            if (url.pathname.endsWith('/bootstrap.min.css')) {
                return route.fulfill({ path: require.resolve('bootstrap/dist/css/bootstrap.min.css'), contentType: 'text/css' });
            }
            if (url.origin !== origin) return route.fulfill({ body: '' });
            if (['/js/xlsx.full.min.js', '/js/upload_history_pagination.js'].includes(url.pathname)) {
                return route.fulfill({ path: url.pathname.slice(1), contentType: 'application/javascript' });
            }
            if (url.pathname === '/upload.php' && !url.search) {
                return route.fulfill({ contentType: 'text/html', body: fixture });
            }
            if (url.searchParams.get('action') === 'register_ledger_category') {
                const { csrf, slug, prefix } = route.request().postDataJSON();
                requests.push(['create', slug, prefix, Boolean(csrf)]);
                return route.fulfill({ json: { status: 'success' } });
            }
            if (url.searchParams.get('action') === 'get_columns') {
                requests.push(['columns', url.searchParams.get('category')]);
                return route.fulfill({ json: { status: 'success', columns: [] } });
            }
            if (url.pathname === '/import_batch.php') {
                const { category, company } = route.request().postDataJSON();
                requests.push(['import', category, company]);
                return route.fulfill({ json: { status: 'success', imported: 1 } });
            }
            if (url.pathname === '/upload.php') {
                return route.fulfill({ json: { status: 'success', history: [] } });
            }
            return route.fulfill({ body: '' });
        });

        const book = XLSX.utils.book_new();
        for (const name of ['Laptop', 'QA Meter', 'Summary']) {
            XLSX.utils.book_append_sheet(book, XLSX.utils.aoa_to_sheet([
                ['Company Code', 'Brand / Model', 'PRD Serial Number'],
                ['HO', 'Fixture Model', `FIXTURE-${name}`],
            ]), name);
        }

        await page.goto(`${origin}/upload.php`);
        await page.locator('#btnModeLedger').click();
        await page.locator('#ledgerCompany').selectOption('HO');
        await page.locator('#ledgerFileInput').setInputFiles({
            name: 'fixture.xlsx',
            mimeType: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            buffer: Buffer.from(XLSX.write(book, { type: 'array', bookType: 'xlsx' })),
        });
        await page.locator('#ledgerStep2').waitFor({ state: 'visible' });
        assert.deepEqual(requests, [], 'Preview must not create categories or import rows');
        assert.equal(await page.getByText('Missing category · will be created on import', { exact: false }).count(), 2);
        assert.equal(await page.getByRole('checkbox', { name: 'Import Summary' }).count(), 0);
        const custom = page.getByRole('checkbox', { name: 'Import QA Meter' });
        assert.equal(await custom.isChecked(), false);
        await custom.check();
        const start = page.locator('#btnStartLedgerImport');
        assert.equal(await start.isDisabled(), true);
        await page.getByRole('textbox', { name: 'Asset tag prefix' }).fill('QMET');
        await start.click();
        await page.locator('#ledgerResultSection').waitFor({ state: 'visible' });
        assert.deepEqual(requests, [
            ['create', 'laptop', 'LP', true], ['columns', 'laptop'], ['import', 'laptop', 'HO'],
            ['create', 'qa-meter', 'QMET', true], ['columns', 'qa-meter'], ['import', 'qa-meter', 'HO'],
        ]);
        assert.deepEqual(errors, []);
        console.log('PASS: Ledger Preview, missing category labels, manual prefix, and create-before-import request order.');
    } finally {
        await browser.close();
    }
}

main().catch(error => {
    console.error(error);
    process.exitCode = 1;
});
