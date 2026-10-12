const { chromium } = require('playwright');

(async () => {
  let browser;
  try {
    browser = await chromium.launch({ headless: true });
    const context = await browser.newContext();
    const page = await context.newPage();

    console.log('--- 1. Logging into system as Admin ---');
    await page.goto('http://localhost/inventory/login.php');
    await page.waitForLoadState('networkidle');

    const adminTab = page.locator('.seg-option[data-value="admin"]');
    if (await adminTab.count() > 0) {
      await adminTab.click();
    }
    await page.fill('#emp_id', '12000130');
    await page.fill('#password', '123');
    await page.click('button[type="submit"]');
    await page.waitForTimeout(1000);
    console.log('Logged in, URL:', page.url());

    console.log('\n--- 2. Navigating to system_info.php ---');
    await page.goto('http://localhost/inventory/system_info.php');
    await page.waitForLoadState('networkidle');

    // Handle step-up password if prompted
    const passInput = page.locator('input[name="account_password"], input[type="password"]');
    if (await passInput.count() > 0 && await passInput.first().isVisible()) {
      console.log('Step-up password prompt detected. Entering account password...');
      await passInput.first().fill('123');
      const authBtn = page.locator('button[type="submit"]:visible').first();
      await Promise.all([
        page.waitForNavigation({ waitUntil: 'networkidle' }).catch(() => {}),
        authBtn.click()
      ]);
      await page.waitForTimeout(1000);
    }
    console.log('system_info.php loaded. Current URL:', page.url());

    console.log('\n--- 3. Verifying Category Pills display Unique Codes ---');
    const pills = page.locator('.category-pills-bar .cat-pill');
    const pillCount = await pills.count();
    console.log(`Found ${pillCount} category pills in bar.`);
    let foundPillCodes = 0;
    for (let i = 0; i < Math.min(10, pillCount); i++) {
      const text = (await pills.nth(i).innerText()).replace(/\s+/g, ' ').trim();
      console.log(`  Pill #${i+1}: ${text}`);
      if (text.includes('[') || text.match(/[A-Z]{2,4}/)) {
        foundPillCodes++;
      }
    }
    if (foundPillCodes === 0) {
      throw new Error('No unique codes found on category pills!');
    }
    console.log('✓ Category pills display unique codes correctly.');

    console.log('\n--- 4. Verifying Table Headers and Unique Code Column ---');
    const ths = await page.locator('#ledgerThead th').allInnerTexts();
    console.log('Table Headers in All Categories View:', ths);
    if (!ths.some(h => h.toLowerCase().includes('unique code'))) {
      throw new Error('Unique Code column missing in table header!');
    }
    console.log('✓ Unique Code column is present in Master Ledger table header.');

    console.log('\n--- 5. Testing Modal Category Selection & Unique Code Auto-Assignment ---');
    const addBtn = page.locator('button:has-text("Add Asset"), button:has-text("Add New Asset")').first();
    await addBtn.click();
    await page.waitForSelector('#editModalOverlay.active', { timeout: 3000 });
    console.log('✓ Add Asset modal opened.');

    const catSelect = page.locator('#modal_device_type');
    const uCodeInput = page.locator('#modal_unique_code');

    // Test Server
    await catSelect.selectOption({ label: 'Server' });
    await page.waitForTimeout(300);
    let codeVal = await uCodeInput.inputValue();
    console.log('Selected "Server", Unique Code:', codeVal);
    if (codeVal !== 'SVR') throw new Error(`Expected SVR but got: ${codeVal}`);

    // Test Laptop
    await catSelect.selectOption({ label: 'Laptop' });
    await page.waitForTimeout(300);
    codeVal = await uCodeInput.inputValue();
    console.log('Selected "Laptop", Unique Code:', codeVal);
    if (codeVal !== 'LP') throw new Error(`Expected LP but got: ${codeVal}`);

    // Test Desktop-PC
    await catSelect.selectOption({ label: 'Desktop-PC' });
    await page.waitForTimeout(300);
    codeVal = await uCodeInput.inputValue();
    console.log('Selected "Desktop-PC", Unique Code:', codeVal);
    if (codeVal !== 'DC') throw new Error(`Expected DC but got: ${codeVal}`);

    // Test DVR-NVR (multi-code category)
    await catSelect.selectOption({ label: 'DVR-NVR' });
    await page.waitForTimeout(300);
    codeVal = await uCodeInput.inputValue();
    console.log('Selected "DVR-NVR", Unique Code:', codeVal);
    if (codeVal !== 'DVR') throw new Error(`Expected DVR but got: ${codeVal}`);
    
    // Check if applicable hint buttons appear for DVR and NVR
    const nvrBtn = page.locator('#modal_unique_code_hints button:has-text("NVR")');
    if (await nvrBtn.count() > 0) {
      await nvrBtn.click();
      await page.waitForTimeout(200);
      codeVal = await uCodeInput.inputValue();
      console.log('Clicked "NVR" pill, Unique Code changed to:', codeVal);
      if (codeVal !== 'NVR') throw new Error(`Expected NVR after click, got: ${codeVal}`);
    }
    console.log('✓ Category selection auto-assigns specific unique codes successfully.');

    console.log('\n--- 6. Testing Employee ID Auto-Fetch & Auto-Population ---');
    const empIdInput = page.locator('#modal_existing_user_id');
    const userNameInput = page.locator('#modal_existing_user');
    const userDeptInput = page.locator('#modal_existing_dept');
    const userCompanyInput = page.locator('#modal_existing_company');

    await empIdInput.fill('2026');
    await empIdInput.dispatchEvent('change');
    await page.waitForTimeout(800);

    const fetchedName = await userNameInput.inputValue();
    const fetchedDept = await userDeptInput.inputValue();
    const fetchedCompany = await userCompanyInput.inputValue();
    console.log('Fetched Employee 2026 Details:');
    console.log(`  Name: "${fetchedName}"`);
    console.log(`  Dept: "${fetchedDept}"`);
    console.log(`  Company: "${fetchedCompany}"`);

    if (!fetchedName.toLowerCase().includes('admin user')) {
      throw new Error(`Expected employee name "Admin User" but got "${fetchedName}"`);
    }
    console.log('✓ Employee information auto-fetched and populated in fields successfully.');

    console.log('\n--- 7. Testing Enter Key Form Submission Blocking ---');
    let formSubmitted = false;
    page.on('dialog', async dialog => {
      console.log('Dialog:', dialog.message());
      await dialog.dismiss();
    });

    // Type in an input and press Enter
    const hostInput = page.locator('#modal_Host_name');
    await hostInput.fill('TEST-HOST-01');
    await hostInput.press('Enter');
    await page.waitForTimeout(600);

    // Verify modal is STILL open
    const isModalActive = await page.locator('#editModalOverlay').evaluate(el => el.classList.contains('active'));
    console.log('Modal active state after pressing Enter inside Host input:', isModalActive);
    if (!isModalActive) {
      throw new Error('Form submitted or closed unexpectedly on Enter key press!');
    }

    // Now press Enter inside Employee ID input
    await empIdInput.focus();
    await empIdInput.press('Enter');
    await page.waitForTimeout(600);

    const isModalStillActive = await page.locator('#editModalOverlay').evaluate(el => el.classList.contains('active'));
    console.log('Modal active state after pressing Enter inside Employee ID input:', isModalStillActive);
    if (!isModalStillActive) {
      throw new Error('Form submitted or closed unexpectedly on Enter key inside Employee ID!');
    }
    console.log('✓ Enter key correctly blocked from submitting the form.');

    // Close modal
    const closeBtn = page.locator('#editModalOverlay button:has-text("Cancel")');
    await closeBtn.click();
    await page.waitForTimeout(300);

    console.log('\n======================================================');
    console.log(' ALL 4 REQUIREMENTS VERIFIED & PASSED SUCCESSFULLY! ');
    console.log('======================================================');
  } catch (err) {
    console.error('Test FAILED with error:', err);
    process.exit(1);
  } finally {
    if (browser) await browser.close();
  }
})();
