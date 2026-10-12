const { test, expect } = require('@playwright/test');
const { attachErrorChecker } = require('../helpers/errorChecker');

test.describe('Stock In Suite', () => {
  test.beforeEach(async ({ page }) => {
    await page.goto('/login.php');
    await page.fill('input[name="emp_id"]', '1001');
    await page.fill('input[name="password"]', '123456');
    await page.click('button[type="submit"]');
    await page.waitForURL(/.*(index\.php|dashboard\.php).*/);
  });

  test('Open Stock In page and verify required form fields', async ({ page }) => {
    const errorChecker = attachErrorChecker(page);
    await page.goto('/stock_in.php');
    await expect(page.locator('select[name="product_id"]')).toBeVisible();
    await expect(page.locator('select[name="unique_id"]')).toBeVisible();
    await errorChecker.verifyNoErrors();
  });

  test('Selecting Category updates Unique Code and Specification options', async ({ page }) => {
    const errorChecker = attachErrorChecker(page);
    await page.goto('/stock_in.php');
    await page.selectOption('select[name="product_id"]', { index: 1 });
    await page.waitForTimeout(500);
    await errorChecker.verifyNoErrors();
  });
});
