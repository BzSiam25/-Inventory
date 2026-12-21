const assert = require('node:assert/strict');
const fs = require('node:fs');
const { chromium } = require('playwright');
const XLSX = require('../js/xlsx.full.min.js');
const { browserExecutable } = require('./qa/runtime.cjs');

async function main() {
    const browser = await chromium.launch({ headless: true, executablePath: browserExecutable });
    try {
        const page = await browser.newPage();
        page.on('dialog', dialog => dialog.accept());
        const requests = [];
        const assignments = [];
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
            if (['/js/xlsx.full.min.js', '/js/upload_history_pagination.js', '/js/upload_assignment_preview.js'].includes(url.pathname)) {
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
                return route.fulfill({ json: { status: 'success', columns: [
                    {name: 'brand_model', label: 'Brand / Model', type: 'user_editable'},
                    {name: 'existing_user', label: 'Existing User', type: 'user_editable'}
                ] } });
            }
            if (url.pathname === '/import_batch.php') {
                const payload = route.request().postDataJSON();
                const { category, company } = payload;
                if (payload.mode === 'assignment_options') {
                    assert.equal(company, 'HO');
                    return route.fulfill({ json: { status: 'success', departments: ['IT', 'Accounts'], sections: {IT: ['Infrastructure']} } });
                }
                if (payload.mode === 'assignment_preview') {
                    assert.ok(['auto','department','ledger_department', 'employee', 'scrap'].includes(payload.assignments[0]?.type ?? 'employee'));
                    assert.ok(['laptop','qa-meter'].includes(category));
                    if (payload.assignments[0]?.type === 'ledger_department') {
                        assert.equal(payload.rows[0].department ?? payload.rows[0].existing_dept, 'IT');
                        assert.equal(payload.rows[0].section ?? payload.rows[0].existing_section, 'Infrastructure');
                    }
                    return route.fulfill({ json: { status: 'success', results: [{errors: [], assignmentType:'employee', destination: payload.assignments[0].type === 'scrap' ? 'scrap' : null,
                        department: ['department','ledger_department'].includes(payload.assignments[0]?.type) ? 'IT' : '', section: 'Infrastructure'}] } });
                }
                assignments.push(...payload.assignments);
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
                ['Company Code', 'Brand / Model', 'PRD Serial Number', 'Existing User', 'Department', 'Section'],
                ['HO', 'Fixture Model', `FIXTURE-${name}`, 'Fixture Employee', 'IT', 'Infrastructure'],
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
        const panel = page.getByRole('region', { name: 'Master Ledger asset assignments' });
        await panel.getByLabel('Product category').selectOption('laptop');
        assert.equal(await panel.getByRole('checkbox', { name: 'Select QA Meter / 2' }).count(), 0);
        await panel.getByText('Total products (2)').waitFor();
        assert.equal(await panel.getByText('Apply to selected').isVisible(), false);
        await panel.getByLabel('Search products').fill('no-such-product');
        await panel.getByText('No matching products').waitFor();
        await panel.getByLabel('Search products').fill('');
        await panel.getByLabel('Select all rows on this page').check();
        await panel.getByLabel('Assignment type for selected rows').selectOption('ledger_department');
        await panel.getByText('Apply to selected').click();
        await panel.getByRole('cell', { name: 'Valid', exact: true }).waitFor();
        await panel.getByText('IT / Infrastructure', {exact:true}).waitFor();
        await panel.getByLabel('Product category').selectOption('qa-meter');
        assert.equal(await panel.getByRole('checkbox', { name: 'Select Laptop / 2' }).count(), 0);
        await panel.getByLabel('Select all rows on this page').check();
        await panel.getByRole('button', { name: 'Cancel', exact:true }).click();
        assert.equal(await panel.getByText('Apply to selected').isVisible(), false);
        await panel.getByRole('cell', {name:'Valid', exact:true}).waitFor();
        assert.equal(await panel.getByLabel('Assignment type for QA Meter / 2').inputValue(), 'employee');
        await panel.getByLabel('Select all rows on this page').check();
        await panel.getByLabel('Assignment type for selected rows').selectOption('employee');
        await panel.getByText('Apply to selected').click();
        assert.deepEqual(requests.splice(0), [], 'Assignment preview must not write or create categories');
        await start.click();
        await page.locator('#ledgerResultSection').waitFor({ state: 'visible' });
        assert.deepEqual(requests, [
            ['create', 'laptop', 'LP', true], ['columns', 'laptop'], ['import', 'laptop', 'HO'],
            ['create', 'qa-meter', 'QMET', true], ['columns', 'qa-meter'], ['import', 'qa-meter', 'HO'],
        ]);
        assert.deepEqual(assignments, [{type: 'ledger_department'}, {type: 'employee'}]);
        await page.reload();
        await page.locator('#selCompany').selectOption('HO');
        await page.locator('#selCategory').selectOption('laptop');
        await page.locator('#btnStep1Next').click();
        await page.locator('#fileInput').setInputFiles({name: 'single.xlsx', mimeType: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            buffer: Buffer.from(XLSX.write(book, {type: 'array', bookType: 'xlsx'}))});
        await page.locator('#btnStep2Next').click();
        const single = page.getByRole('region', {name: 'Single Category asset assignments'});
        assert.equal(await single.getByLabel('Product category').inputValue(), 'laptop');
        await single.getByRole('cell', {name:'Valid', exact:true}).waitFor();
        await single.getByLabel('Assignment type for Laptop / 2').selectOption('scrap');
        await single.getByText(/Routes to Scrap/).waitFor();
        await single.getByRole('checkbox', {name: 'Select all rows on this page'}).check();
        await single.getByLabel('Assignment type for selected rows').selectOption('ledger_department');
        await single.getByText('Apply to selected').click();
        await single.getByRole('cell', {name: 'Valid', exact: true}).waitFor();
        await page.locator('#btnImport').click();
        await page.locator('#importResult').waitFor({state: 'visible'});
        assert.deepEqual(assignments.at(-1), {type: 'ledger_department'});
        assert.deepEqual(errors, []);
        console.log('PASS: Single Category and Ledger assignment previews, verification, import payloads, and missing categories.');
    } finally {
        await browser.close();
    }
}

main().catch(error => {
    console.error(error);
    process.exitCode = 1;
});
