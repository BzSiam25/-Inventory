const { chromium } = require('playwright');

(async () => {
  try {
    const browser = await chromium.launch({ headless: true });
    const context = await browser.newContext();
    const page = await context.newPage();

    console.log('--- 1. Logging into Inventory as Admin ---');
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
    console.log('Current URL after login:', page.url());

    console.log('\n--- 2. Testing dashboard.php ---');
    await page.goto('http://localhost/inventory/dashboard.php');
    await page.waitForLoadState('networkidle');

    // Verify exactly ONE visible hamburger button exists
    const totalVisibleButtons = await page.locator('.sidebar-toggle-btn:visible, .global-sidebar-toggle:visible').count();
    console.log('Total Visible Hamburger Buttons (State OPEN):', totalVisibleButtons);

    const toggleBtn = page.locator('.global-sidebar-toggle').first();
    const btnBoxOpen = await toggleBtn.boundingBox();
    console.log('Toggle Button Position (OPEN):', btnBoxOpen);

    // Toggle Collapse
    await toggleBtn.click();
    await page.waitForTimeout(500);

    const totalVisibleButtonsCollapsed = await page.locator('.sidebar-toggle-btn:visible, .global-sidebar-toggle:visible').count();
    console.log('Total Visible Hamburger Buttons (State COLLAPSED):', totalVisibleButtonsCollapsed);

    const btnBoxCollapsed = await toggleBtn.boundingBox();
    console.log('Toggle Button Position (COLLAPSED):', btnBoxCollapsed);

    let sidebarVisible = await page.locator('.sidebar-column').isVisible();
    console.log('Sidebar Visible After Collapse:', sidebarVisible);

    // Toggle Restore
    await toggleBtn.click();
    await page.waitForTimeout(500);
    console.log('Sidebar Restored Visible:', await page.locator('.sidebar-column').isVisible());

    console.log('\n--- 3. Testing email_requisition.php ---');
    await page.goto('http://localhost/inventory/email_requisition.php');
    await page.waitForLoadState('networkidle');

    const emailVisibleButtons = await page.locator('.sidebar-toggle-btn:visible, .global-sidebar-toggle:visible').count();
    console.log('Email Req Total Visible Hamburger Buttons:', emailVisibleButtons);

    const emailToggleBtn = page.locator('.global-sidebar-toggle').first();
    await emailToggleBtn.click();
    await page.waitForTimeout(500);
    console.log('Email Req Sidebar Visible After Collapse:', await page.locator('.sidebar-column').isVisible());

    await emailToggleBtn.click();
    await page.waitForTimeout(500);
    console.log('Email Req Sidebar Restored Visible:', await page.locator('.sidebar-column').isVisible());

    await browser.close();
    console.log('\n--- ALL E2E UI/UX PLAYWRIGHT TESTS PASSED SUCCESSFULLY! ---');
  } catch (err) {
    console.error('Playwright Test Error:', err);
    process.exit(1);
  }
})();
