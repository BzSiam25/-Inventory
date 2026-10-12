const { test, expect } = require('@playwright/test');
const { attachErrorChecker } = require('../helpers/errorChecker');

test.describe('Smoke Test Suite', () => {
  test.beforeEach(async ({ page }) => {
    await page.goto('/login.php');
    await page.fill('input[name="emp_id"]', '1001');
    await page.fill('input[name="password"]', '123456');
    await page.click('button[type="submit"]');
    await page.waitForURL(/.*(index\.php|dashboard\.php).*/);
  });

  test('Verify Dashboard and Sidebar load properly', async ({ page }) => {
    const errorChecker = attachErrorChecker(page);
    await page.goto('/index.php');
    await expect(page.locator('.sidebar, nav, .sidebar-column, .sidebar-wrapper').first()).toBeVisible();
    await errorChecker.verifyNoErrors();
  });

  test('Verify Stock In page opens without errors', async ({ page }) => {
    const errorChecker = attachErrorChecker(page);
    await page.goto('/stock_in.php');
    await expect(page.locator('form, table').first()).toBeVisible();
    await errorChecker.verifyNoErrors();
  });

  test('Verify Stock Out page opens without errors', async ({ page }) => {
    const errorChecker = attachErrorChecker(page);
    await page.goto('/stock_out.php');
    await expect(page.locator('form, table').first()).toBeVisible();
    await errorChecker.verifyNoErrors();
  });

  test('Verify Recycle Bin opens without errors', async ({ page }) => {
    const errorChecker = attachErrorChecker(page);
    await page.goto('/recyclebin.php');
    await expect(page.locator('.table-card, table').first()).toBeVisible();
    await errorChecker.verifyNoErrors();
  });
});
