const { chromium } = require('playwright');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const os = require('node:os');
const { browserExecutable } = require('./qa/runtime.cjs');

const modalId = 'stockInDrillDownModal';
const contentSelector = '#' + modalId + ' .modal-content';

async function dragAndWait(page, handle, { dx, dy, widthDecrease = 0, upwardMove = 0 }) {
    // Let Playwright settle the layout and hit-test the actual handle before pressing.
    await handle.hover();
    const grip = await handle.boundingBox();
    const before = await page.locator(contentSelector).boundingBox();
    const x = grip.x + grip.width / 2;
    const y = grip.y + grip.height / 2;

    await page.mouse.down();
    try {
        await page.mouse.move(x + dx, y + dy, { steps: 5 });
        // Keep the pointer pressed until Chromium has applied the drag to the window.
        await page.waitForFunction(({ selector, before, widthDecrease, upwardMove }) => {
            const bounds = document.querySelector(selector).getBoundingClientRect();
            return (!widthDecrease || bounds.width < before.width - widthDecrease)
                && (!upwardMove || bounds.top < before.y - upwardMove);
        }, { selector: contentSelector, before, widthDecrease, upwardMove }, { timeout: 5000 });
    } finally {
        await page.mouse.up();
    }
}

async function main() {
    const browser = await chromium.launch({ headless: true, executablePath: browserExecutable });
    try {
        const page = await browser.newPage({ viewport: { width: 1366, height: 850 } });
        page.on('pageerror', error => console.error('Browser error: ' + error.message));
        const source = fs.readFileSync(path.join(__dirname, '../stock_in.php'), 'utf8').replace(/\r\n/g, '\n');
        const start = source.indexOf('    <!-- Real-Time Stock-In Category Drill-Down Modal -->');
        const end = source.indexOf('    <!-- Bottom Real-Time Stock Overview -->', start);
        const modalMarkup = source.slice(start, end);
        const jsStart = source.indexOf('    var drillDownModalEl');
        const jsEnd = source.indexOf('\n});\n</script>', jsStart);
        const modalScript = source.slice(jsStart, jsEnd);
        const record = {
            id: 1,
            quantity: 1,
            company_code: 'HO',
            purbani_serial_number: 'TEST-LP-1',
            prd_serial_number: 'HW-001',
            model_display: 'Laptop',
            specification: 'Synthetic Core i5 laptop',
            purchase_for_user: 'Test Recipient',
            purchased_for_user_id: '123',
            purchased_user_designation: 'Officer',
            purchased_user_dept: 'IT',
            purchase_from: 'Test Vendor',
            challan_no: 'TEST-INV-1',
            formatted_date: '29 Oct 2026',
            formatted_price: '90.00',
            status_badge: 'In Stock',
            replacement_warranty: '1 year',
            service_warranty: '2 years',
        };
        const stock = {
            status: 'success',
            records: [record],
            total_items: 1,
            total_in_stock: 1,
            total_assigned: 0,
            total_valuation: '90.00',
            products_summary: [{ model_name: 'Laptop', total_qty: 1 }],
        };
        await page.route('http://modal.test/**', route => {
            if (new URL(route.request().url()).searchParams.has('action')) {
                return route.fulfill({ json: stock });
            }
            return route.fulfill({
                contentType: 'text/html',
                body: '<!doctype html><html><head><meta name="viewport" content="width=device-width,initial-scale=1"></head><body>'
                    + '<button class="stock-kpi-card" data-category="laptop" data-category-name="Laptop">Open laptop</button>'
                    + modalMarkup + '</body></html>',
            });
        });

        await page.goto('http://modal.test/');
        await page.addStyleTag({ path: require.resolve('bootstrap/dist/css/bootstrap.min.css') });
        await page.addStyleTag({ path: path.join(__dirname, '../css/stock_records_modal.css') });
        await page.addScriptTag({ path: require.resolve('jquery/dist/jquery.min.js') });
        await page.addScriptTag({ path: require.resolve('bootstrap/dist/js/bootstrap.bundle.min.js') });
        await page.addScriptTag({
            content: '$(function(){function escapeHtml(value){return $("<div>").text(value==null?"":String(value)).html();}\n'
                + modalScript + '\n});',
        });
        await page.addScriptTag({ path: path.join(__dirname, '../js/stock_records_window.js') });
        const modal = page.locator('#' + modalId);
        await modal.evaluate(element => {
            element.addEventListener('shown.bs.modal', () => { element.dataset.ready = 'yes'; }, { once: true });
        });

        await page.getByRole('button', { name: 'Open laptop' }).click();
        await modal.locator('#drillTableBody tr').waitFor({ state: 'visible' });
        assert.match(await modal.locator('#modalCategoryTitle').innerText(), /Available Stock/);
        assert.equal(await modal.locator('#drillTotalRecords').innerText(), '1');
        assert.match(await modal.locator('#drillProductSummaryPills').innerText(), /All Devices \(1\)/);
        assert.deepEqual(await modal.locator('#drillTableBody .stock-serial-label').allTextContents(), ['Asset Tag', 'Hardware S/N']);

        const search = modal.locator('#drillSearchInput');
        await search.fill('no-match');
        await modal.locator('#drillEmpty').waitFor({ state: 'visible' });
        await search.fill('HW-001');
        await modal.locator('#drillTableBody tr').filter({ hasText: 'HW-001' }).waitFor({ state: 'visible' });
        await page.locator('#' + modalId + '[data-ready="yes"]').waitFor();

        assert.equal(await modal.locator('.stock-window-handle').count(), 8);
        await dragAndWait(page, modal.getByRole('button', { name: 'Resize popup; use arrow keys' }), {
            dx: -156, dy: -51, widthDecrease: 100,
        });
        await dragAndWait(page, modal.locator('.modal-header'), {
            dx: 30, dy: -30, upwardMove: 10,
        });

        await page.screenshot({ path: path.join(os.tmpdir(), 'inventory-stock-records-popup.png') });
        await page.setViewportSize({ width: 390, height: 844 });
        await page.waitForFunction(selector => {
            const { left, top, right, bottom } = document.querySelector(selector).getBoundingClientRect();
            return left >= 0 && top >= 0 && right <= innerWidth && bottom <= innerHeight;
        }, contentSelector);
        console.log('PASS: Stock Records renders and filters stock, resizes, moves and fits the mobile viewport.');
    } finally {
        await browser.close();
    }
}

main().catch(error => {
    console.error(error);
    process.exitCode = 1;
});
