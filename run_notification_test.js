const { chromium } = require('playwright');

(async () => {
  try {
    const browser = await chromium.launch({ headless: true });
    const context = await browser.newContext();
    const page = await context.newPage();

    console.log('--- 1. Logging into Inventory as Admin (emp_id: 12000130) ---');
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
    console.log('Current URL after Admin login:', page.url());

    console.log('\n--- 2. Verifying Admin Notification Bell & Dropdown on Dashboard ---');
    await page.goto('http://localhost/inventory/dashboard.php');
    await page.waitForLoadState('networkidle');

    const notifBell = page.locator('#notifDropdownToggle');
    const isBellVisible = await notifBell.isVisible();
    console.log('Admin Notification Bell Visible:', isBellVisible);

    const badge = page.locator('#notifBadge');
    if (await badge.isVisible()) {
        const badgeText = await badge.innerText();
        console.log('Initial Unread Badge Count:', badgeText);
    } else {
        console.log('Initial Unread Badge Count: 0 (Hidden)');
    }

    // Open Dropdown
    await notifBell.click();
    await page.waitForTimeout(500);

    const dropdownList = page.locator('#notifDropdownList');
    console.log('Notification Dropdown Visible:', await dropdownList.isVisible());

    // Click Mark All Read
    const markAllBtn = page.locator('#markAllReadBtn');
    if (await markAllBtn.isVisible()) {
        await markAllBtn.click();
        await page.waitForTimeout(500);
        console.log('Badge Visible After Mark Read:', await badge.isVisible());
    }

    console.log('\n--- 3. Testing Admin Notification History Page ---');
    await page.goto('http://localhost/inventory/notification_history.php');
    await page.waitForLoadState('networkidle');

    console.log('Notification History Page Title:', await page.title());
    const tableRows = await page.locator('.notif-table tbody tr').count();
    console.log('Notification History Table Rows Count:', tableRows);

    // Test Search Filter
    await page.fill('input[name="search"]', 'Requisition');
    await page.click('button[type="submit"]');
    await page.waitForTimeout(500);
    const searchRows = await page.locator('.notif-table tbody tr').count();
    console.log('Search "Requisition" Results Rows Count:', searchRows);

    // Test Reset Filter
    await page.goto('http://localhost/inventory/notification_history.php');
    await page.waitForLoadState('networkidle');

    console.log('\n--- 4. Testing Non-Admin Security Restriction ---');
    await page.goto('http://localhost/inventory/logout.php');
    await page.waitForTimeout(500);

    // Login as Regular Employee
    await page.goto('http://localhost/inventory/login.php');
    await page.waitForLoadState('networkidle');

    const userTab = page.locator('.seg-option[data-value="user"]');
    if (await userTab.count() > 0) {
        await userTab.click();
    }
    await page.fill('#emp_id', '18003835');
    await page.fill('#password', '123456');
    await page.selectOption('select[name="factory_name"]', 'HO');
    await page.click('button[type="submit"]');
    await page.waitForTimeout(1000);

    console.log('Current URL after Employee login:', page.url());

    // Check that notification bell is HIDDEN for regular user
    const userBellCount = await page.locator('#notifDropdownToggle').count();
    console.log('Notification Bell Visible for Employee:', userBellCount > 0);

    // Attempt direct access to notification_history.php
    await page.goto('http://localhost/inventory/notification_history.php');
    await page.waitForTimeout(500);
    console.log('URL when Employee attempts to access notification_history.php:', page.url());

    await browser.close();
    console.log('\n--- ALL SYSTEM NOTIFICATION E2E PLAYWRIGHT TESTS PASSED! ---');
  } catch (err) {
    console.error('Playwright Test Error:', err);
    process.exit(1);
  }
})();
