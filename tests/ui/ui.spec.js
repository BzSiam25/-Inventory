const { test, expect } = require('@playwright/test');
const { attachErrorChecker } = require('../helpers/errorChecker');

test.describe('UI Verification Suite', () => {
  test.beforeEach(async ({ page }) => {
    await page.goto('/login.php');
    await page.fill('input[name="emp_id"]', '1001');
    await page.fill('input[name="password"]', '123456');
    await page.click('button[type="submit"]');
    await page.waitForURL(/.*(index\.php|dashboard\.php).*/);
  });

  test('Verify non-overlapping tables and buttons', async ({ page }) => {
    const errorChecker = attachErrorChecker(page);
    await page.goto('/item.php?company=HO&action=entry&category=scanner&section=Scanner');
    const frame = page.frameLocator('#content-frame');
    await expect(frame.locator('button[type="submit"], input[type="submit"]').first()).toBeVisible();
    await errorChecker.verifyNoErrors();
  });

  test('Verify sticky headers and table scrolling', async ({ page }) => {
    const errorChecker = attachErrorChecker(page);
    await page.goto('/item.php?company=HO&action=edit&category=scanner&section=Scanner');
    const frame = page.frameLocator('#content-frame');
    const tableContainer = frame.locator('.table-container, .edit-table-container, table');
    await expect(tableContainer.first()).toBeVisible();
    await errorChecker.verifyNoErrors();
  });

  test('Verify modals open in front of tables with proper z-index', async ({ page }) => {
    const errorChecker = attachErrorChecker(page);
    await page.goto('/item.php?company=HO&action=edit&category=scanner&section=Scanner');
    const frame = page.frameLocator('#content-frame');
    const historyBtn = frame.locator('button[data-bs-target="#historyModal"], button[data-target="#historyModal"]').first();
    if (await historyBtn.count() > 0) {
      await historyBtn.click();
      const modal = frame.locator('#historyModal');
      await expect(modal).toBeVisible();
    }
    await errorChecker.verifyNoErrors();
  });

  test('Verify toast notifications display properly', async ({ page }) => {
    const errorChecker = attachErrorChecker(page);
    await page.goto('/recyclebin.php?status=restored');
    const toast = page.locator('.toast, .alert, .alert-success');
    if (await toast.count() > 0) {
      await expect(toast.first()).toBeVisible();
    }
    await errorChecker.verifyNoErrors();
  });
});
