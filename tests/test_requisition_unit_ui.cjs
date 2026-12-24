const fs = require('fs');
const { chromium } = require('playwright');

(async () => {
    console.log('Running Requisition Unit UI Test...');
    const path = require('path');
    const source = fs.readFileSync(path.join(__dirname, '../product_requisition.php'), 'utf8');

    // 1. Verify static markup contains the unit selector
    if (!source.includes('name="quantity_unit[]"')) {
        throw new Error('FAIL: name="quantity_unit[]" not found in product_requisition.php');
    }
    if (!source.includes('value="P"') || !source.includes('value="B"')) {
        throw new Error('FAIL: Unit options P and B not found');
    }

    const browser = await chromium.launch({
        headless: true,
        executablePath: require('./qa/runtime.cjs').browserExecutable
    });

    try {
        const page = await browser.newPage();
        await page.setViewportSize({ width: 1280, height: 800 });

        // Extract Section 3 markup and scripts to test dynamically in DOM
        const staticRowMatch = source.match(/<div class="item-row mb-2" data-item-index="1">[\s\S]*?<\/div>\s*<\/div>\s*<\/div>/);
        if (!staticRowMatch) throw new Error('Could not extract static row');

    page.on('pageerror', err => console.error('PAGE ERROR:', err));
    page.on('console', msg => console.log('PAGE LOG:', msg.text()));

    // Extract inline script (the one without src attribute)
    let scriptIndex = source.indexOf('<script>\r\n    // Auto-fetch Requester Details');
    if (scriptIndex === -1) {
        scriptIndex = source.indexOf('<script>\n    // Auto-fetch Requester Details');
    }
    if (scriptIndex === -1) {
        const lastScriptTag = source.lastIndexOf('<script>');
        scriptIndex = lastScriptTag;
    }
    // Extract the inline script block from scriptIndex to its corresponding </script>
    const endScriptIndex = source.indexOf('</script>', scriptIndex);
    let scriptMatch = source.slice(scriptIndex + 8, endScriptIndex);
    scriptMatch = scriptMatch
        .replace(/const departmentSections = <\?[\s\S]*?\?>;/g, 'const departmentSections = {};')
        .replace(/const isSuperAdmin = <\?[\s\S]*?\?>;/g, 'const isSuperAdmin = true;')
        .replace(/const userBranch = <\?[\s\S]*?\?>;/g, 'const userBranch = "HO";')
        .replace(/const knownRequisitionProducts = new Set\(<\?=[\s\S]*?\?>\);/g, 'const knownRequisitionProducts = new Set(["laptop"]);')
        .replace(/const companySelectOptionsHtml = `[\s\S]*?`;/g, 'const companySelectOptionsHtml = "<option value=\\"HO\\">HO</option>";');

        await page.setContent(`
            <!DOCTYPE html>
            <html>
            <head>
            </head>
            <body>
                <div id="beneficiaries_container">
                    <div class="beneficiary-card">
                        <input class="b-emp-id" value="EMP001">
                        <input class="b-name" value="Siam">
                        <input class="b-desig" value="Developer">
                    </div>
                </div>
                <div id="dynamic_items">
                    ${staticRowMatch[0]}
                </div>
                <input id="requisition_mode" value="individual">
                <span id="badge-dual-mode"></span>
                <span id="badge-summary-beneficiaries"></span>
                <span id="badge-summary-items"></span>
            </body>
            </html>
        `);

        // Inject script definitions needed by addItemRow & refreshBeneficiaryDropdowns
        await page.evaluate(() => {
            window.isSuperAdmin = true;
            window.userBranch = 'HO';
            window.companySelectOptionsHtml = '<option value="HO">HO</option>';
            window.isDepartmentAllocationActive = () => false;
            window.isWholeOfficeScope = () => false;
            window.getEffectiveDepartmentName = () => '';
        });

        // Run the page scripts
        await page.addStyleTag({ path: require.resolve('bootstrap/dist/css/bootstrap.min.css') });
        await page.addScriptTag({ path: require.resolve('jquery/dist/jquery.min.js') });
        await page.addScriptTag({ content: scriptMatch });

        // Verify initial state
        const initialUnit = await page.locator('#dynamic_items .item-row select[name="quantity_unit[]"]').first().inputValue();
        if (initialUnit !== 'P') {
            throw new Error(`FAIL: Initial unit should be 'P', got '${initialUnit}'`);
        }
        console.log('PASS: Initial unit is P');

        const productName = page.locator('#dynamic_items input[name="item_name[]"]').first();
        await productName.fill('Unlisted Product');
        if (!await page.locator('#dynamic_items .req-category-warning').first().isVisible()) {
            throw new Error('FAIL: Unlisted product did not show the Manage Categories warning');
        }
        if (!await productName.evaluate(element => element.classList.contains('is-invalid'))) {
            throw new Error('FAIL: Unlisted product was not marked invalid');
        }
        await productName.fill('Laptop');
        if (await page.locator('#dynamic_items .req-category-warning').first().isVisible()) {
            throw new Error('FAIL: Registered product still showed the category warning');
        }
        console.log('PASS: Registered category clears warning; unlisted product is blocked');

        // Change unit to B and quantity to 5
        await page.locator('#dynamic_items .item-row select[name="quantity_unit[]"]').first().selectOption('B');
        await page.locator('#dynamic_items .item-row input[name="quantity[]"]').first().fill('5');
        await page.locator('#dynamic_items .item-row input[name="quantity[]"]').first().dispatchEvent('input');

        // Check tagline updated to 'boxes'
        const tagline = await page.locator('#dynamic_items .item-row .item-tagline').first().innerText();
        if (!tagline.includes('5 boxes')) {
            throw new Error(`FAIL: Tagline did not reflect '5 boxes'. Got: ${tagline}`);
        }
        console.log('PASS: Dynamic tagline reflects 5 boxes:', tagline);

        // Call addItemRow() dynamically
        await page.evaluate(() => window.addItemRow());

        const rowCount = await page.locator('#dynamic_items .item-row').count();
        if (rowCount !== 2) {
            throw new Error(`FAIL: Expected 2 item rows after addItemRow(), got ${rowCount}`);
        }

        // Verify dynamically added row also has the quantity_unit[] selector defaulting to P
        const row2Unit = await page.locator('#dynamic_items .item-row').nth(1).locator('select[name="quantity_unit[]"]').inputValue();
        if (row2Unit !== 'P') {
            throw new Error(`FAIL: Dynamic row 2 unit should be 'P', got '${row2Unit}'`);
        }
        console.log('PASS: Dynamically added row 2 has unit selector defaulting to P');

        // Switch dynamic row 2 to B
        await page.locator('#dynamic_items .item-row').nth(1).locator('select[name="quantity_unit[]"]').selectOption('B');
        await page.locator('#dynamic_items .item-row').nth(1).locator('input[name="quantity[]"]').fill('12');
        await page.locator('#dynamic_items .item-row').nth(1).locator('input[name="quantity[]"]').dispatchEvent('input');

        const tagline2 = await page.locator('#dynamic_items .item-row .item-tagline').nth(1).innerText();
        if (!tagline2.includes('12 boxes')) {
            throw new Error(`FAIL: Dynamic row 2 tagline did not reflect '12 boxes'. Got: ${tagline2}`);
        }
        console.log('PASS: Dynamic row 2 tagline reflects 12 boxes:', tagline2);

        console.log('All Requisition Unit UI tests passed successfully!');
    } finally {
        await browser.close();
    }
})().catch(err => {
    console.error(err);
    process.exit(1);
});
