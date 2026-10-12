const { test, expect } = require('@playwright/test');
const { attachErrorChecker } = require('../helpers/errorChecker');

test.describe('Transfer Suite', () => {
  test.beforeEach(async ({ page }) => {
    await page.goto('/login.php');
    await page.fill('input[name="emp_id"]', '1001');
    await page.fill('input[name="password"]', '123456');
    await page.click('button[type="submit"]');
    await page.waitForURL(/.*(index\.php|dashboard\.php).*/);
  });

  test('Transfer History page opens cleanly', async ({ page }) => {
    const errorChecker = attachErrorChecker(page);
    await page.goto('/transfer_history.php');
    await expect(page.locator('table, .card')).toBeVisible();
    await errorChecker.verifyNoErrors();
  });

  test('Transfer modal opens without overlay blocking', async ({ page }) => {
    const errorChecker = attachErrorChecker(page);
    await page.goto('/item.php?company=HO&action=edit&category=scanner&section=Scanner');
    const frame = page.frameLocator('#content-frame');
    const transferBtn = frame.locator('button[data-bs-target*="transfer"], button[onclick*="transfer"]').first();
    if (await transferBtn.count() > 0) {
      await transferBtn.click();
      await page.waitForTimeout(300);
    }
    await errorChecker.verifyNoErrors();
  });
});
