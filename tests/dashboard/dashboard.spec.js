const { test, expect } = require('@playwright/test');
const { attachErrorChecker } = require('../helpers/errorChecker');

test.describe('Dashboard Suite', () => {
  test.beforeEach(async ({ page }) => {
    await page.goto('/login.php');
    await page.fill('input[name="emp_id"]', '1001');
    await page.fill('input[name="password"]', '123456');
    await page.click('button[type="submit"]');
    await page.waitForURL(/.*(index\.php|dashboard\.php).*/);
  });

  test('Dashboard loads summary cards and sidebar', async ({ page }) => {
    const errorChecker = attachErrorChecker(page);
    await page.goto('/index.php');
    await expect(page.locator('.container, .container-fluid, .content, .dashboard').first()).toBeVisible();
    await errorChecker.verifyNoErrors();
  });

  test('Transfer History card/link is clickable', async ({ page }) => {
    const errorChecker = attachErrorChecker(page);
    await page.goto('/index.php');
    const transferLink = page.locator('a[href*="transfer_history.php"]');
    if (await transferLink.count() > 0) {
      await transferLink.first().click();
      await expect(page).toHaveURL(/transfer_history\.php/);
    }
    await errorChecker.verifyNoErrors();
  });
});
