const assert = require('node:assert/strict');
const fs = require('node:fs');
const { chromium } = require('playwright');
const XLSX = require('../js/xlsx.full.min.js');
const { browserExecutable } = require('./qa/runtime.cjs');

// Ledger upload: failed rows are downloaded per sheet with their own Excel row and reason,
// including rows from later 25-row batches, and repeated headers keep both values.
async function main() {
    const browser = await chromium.launch({ headless: true, executablePath: browserExecutable });
    try {
        const page = await browser.newPage({ acceptDownloads: true });
        const errors = [];
        const sent = [];
        const confirmations = [];
        page.on('dialog', dialog => { confirmations.push(dialog.message()); return dialog.accept(); });
        const origin = 'http://inventory-qa.test';
        const fixture = fs.readFileSync('test-results/ui-upload.html', 'utf8')
            .replace(/const dbCategories = .*?;\r?\n/, "const dbCategories = [{slug: 'laptop', name: 'Laptop'}];\n");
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
            if (url.searchParams.get('action') === 'get_columns') {
                return route.fulfill({ json: { status: 'success', columns: [
                    { name: 'existing_section', label: 'Existing Section', type: 'user_editable' },
                    { name: 'purchased_for_user_section', label: 'Purchased For User Section', type: 'user_editable' },
                ] } });
            }
            if (url.pathname === '/import_batch.php') {
                const { rows } = route.request().postDataJSON();
                if (route.request().postDataJSON().mode === 'assignment_preview') {
                    return route.fulfill({json: {status: 'success', results: rows.map(row => ({
                        keys: {'Product serial': row.prd_serial_number},
                        warnings: row.prd_serial_number === 'SER-4' ? ['Missing model'] : [],
                        errors: row.prd_serial_number === 'SER-3' ? ['Wrong Name in SER-3'] : []
                    }))}});
                }
                sent.push(...rows);
                // Fail every row whose employee is "Wrong Name".
                const failed = rows.filter(row => row.existing_user === 'Wrong Name');
                return route.fulfill({ json: { status: 'success', imported: rows.length - failed.length, failed: failed.length,
                    errors: failed.map(row => ({ row: 99, index: row._origIndex, column: 'Employee verification',
                        reason: `Existing User Name "Wrong Name" does not match Manage Employees for ${row.prd_serial_number}.` })) } });
            }
            if (url.pathname === '/upload.php') {
                return route.fulfill({ json: { status: 'success', history: [] } });
            }
            return route.fulfill({ body: '' });
        });

        const header = ['Company Code', 'PRD Serial Number', 'Existing User', 'User Section', 'Purchased for User', 'User Section'];
        const data = Array.from({ length: 30 }, (_, i) => ['HO', `SER-${i === 29 ? 1 : i + 1}`,
            i === 2 || i === 27 ? 'Wrong Name' : 'Right Name', `Own-${i + 1}`, 'Buyer', `Buyer-${i + 1}`]);
        const book = XLSX.utils.book_new();
        XLSX.utils.book_append_sheet(book, XLSX.utils.aoa_to_sheet([['LAPTOPS', 'Total Items:', 30], [], header, ...data]), 'Laptop');

        await page.goto(`${origin}/upload.php`);
        await page.locator('#btnModeLedger').click();
        await page.locator('#ledgerCompany').selectOption('HO');
        await page.locator('#ledgerFileInput').setInputFiles({
            name: 'ledger.xlsx',
            mimeType: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            buffer: Buffer.from(XLSX.write(book, { type: 'array', bookType: 'xlsx' })),
        });
        await page.locator('#ledgerStep2').waitFor({ state: 'visible' });
        const preview = page.locator('#ledgerAssignments');
        await preview.getByText('Failed (3)').waitFor();
        await preview.getByLabel('Select all rows on this page').check();
        await preview.getByText('Select all 30 matching rows').click();
        await preview.getByText('30 selected', {exact:true}).waitFor();
        await preview.getByRole('button', {name:'Cancel', exact:true}).click();
        await preview.getByLabel('Filter by status').selectOption('Failed');
        await preview.getByRole('button', {name:'Edit Laptop / 33'}).click();
        await preview.getByLabel('PRD Serial Number').fill('SER-30');
        await preview.getByText('Save and recheck').click();
        await preview.getByText('Failed (1)').waitFor();
        await preview.getByText('Warning (1)').waitFor();
        assert.equal(sent.length, 0);
        await page.locator('#btnStartLedgerImport').click();
        await page.locator('#ledgerResultSection').waitFor({ state: 'visible' });

        assert.equal(sent.length, 29);
        assert.ok(!sent.some(row => row.prd_serial_number === 'SER-3'));
        assert.equal(sent.at(-1).prd_serial_number, 'SER-30');
        assert.match(confirmations[0], /Warnings included: 1/);
        assert.equal(sent[0].existing_section, 'Own-1', 'The first User Section was overwritten.');
        assert.equal(sent[0].purchased_for_user_section, 'Buyer-1', 'The second User Section was not kept for the purchased-for user.');
        assert.equal(await page.locator('#ledgerTotalFailed').textContent(), '2');
        assert.match(await page.locator('#ledgerErrorList').textContent(), /Excel row 6\]/);

        const modal = page.locator('#uploadSuccessModal');
        await modal.getByText('Upload finished: 2 row(s) failed').waitFor();
        const [download] = await Promise.all([page.waitForEvent('download'),
            modal.getByRole('button', { name: 'Download Failed Rows' }).click()]);
        const file = XLSX.read(fs.readFileSync(await download.path()));
        assert.deepEqual(file.SheetNames, ['Laptop']);
        const rows = XLSX.utils.sheet_to_json(file.Sheets.Laptop, { header: 1, raw: false });
        assert.deepEqual(rows[0], ['Company Code', 'PRD Serial Number', 'Existing User', 'User Section', 'Purchased for User',
            'Purchased for User Section', 'Excel Row', 'Failure Reason']);
        assert.deepEqual(rows.slice(1).map(row => row.slice(0, 7)), [
            ['HO', 'SER-3', 'Wrong Name', 'Own-3', 'Buyer', 'Buyer-3', '6'],
            ['HO', 'SER-28', 'Wrong Name', 'Own-28', 'Buyer', 'Buyer-28', '31'],
        ]);
        assert.match(rows[2][7], /SER-28/);
        assert.deepEqual(errors, []);
        console.log('PASS: failed ledger rows download per sheet with Excel row, reason and both repeated columns.');
    } finally {
        await browser.close();
    }
}

main().catch(error => {
    console.error(error);
    process.exitCode = 1;
});
