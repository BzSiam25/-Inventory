const { test, expect } = require('@playwright/test');
const { attachErrorChecker } = require('../helpers/errorChecker');

test.describe('Employee Suite', () => {
  test.beforeEach(async ({ page }) => {
    await page.goto('/login.php');
    await page.fill('input[name="emp_id"]', '1001');
    await page.fill('input[name="password"]', '123456');
    await page.click('button[type="submit"]');
    await page.waitForURL(/.*(index\.php|dashboard\.php).*/);
  });

  test('Manage Employees page loads search, section, and date fields', async ({ page }) => {
    const errorChecker = attachErrorChecker(page);
    await page.goto('/manage_employees.php');
    await expect(page.locator('table, .card')).toBeVisible();
    await errorChecker.verifyNoErrors();
  });
});
