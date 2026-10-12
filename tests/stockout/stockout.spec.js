const { test, expect } = require('@playwright/test');
const { attachErrorChecker } = require('../helpers/errorChecker');

test.describe('Stock Out Suite', () => {
  test.beforeEach(async ({ page }) => {
    await page.goto('/login.php');
    await page.fill('input[name="emp_id"]', '1001');
    await page.fill('input[name="password"]', '123456');
    await page.click('button[type="submit"]');
    await page.waitForURL(/.*(index\.php|dashboard\.php).*/);
  });

  test('Open Stock Out page and verify fields', async ({ page }) => {
    const errorChecker = attachErrorChecker(page);
    await page.goto('/stock_out.php');
    await expect(page.locator('select[name="product_id"]')).toBeVisible();
    await expect(page.locator('input[name="quantity"]')).toBeVisible();
    await errorChecker.verifyNoErrors();
  });
});
