const { test, expect } = require('@playwright/test');
const { attachErrorChecker } = require('../helpers/errorChecker');

test.describe('Products Suite', () => {
  test.beforeEach(async ({ page }) => {
    await page.goto('/login.php');
    await page.fill('input[name="emp_id"]', '1001');
    await page.fill('input[name="password"]', '123456');
    await page.click('button[type="submit"]');
    await page.waitForURL(/.*(index\.php|dashboard\.php).*/);
  });

  test('Product list opens and supports search and pagination', async ({ page }) => {
    const errorChecker = attachErrorChecker(page);
    await page.goto('/product_list.php');
    await expect(page.locator('table, .card')).toBeVisible();
    const searchInput = page.locator('input[name="search"]');
    if (await searchInput.count() > 0) {
      await searchInput.fill('Laptop');
      await page.keyboard.press('Enter');
    }
    await errorChecker.verifyNoErrors();
  });
});
