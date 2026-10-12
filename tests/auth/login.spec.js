const { test, expect } = require('@playwright/test');
const { attachErrorChecker } = require('../helpers/errorChecker');

test.describe('Authentication Suite', () => {
  test('Login page opens correctly', async ({ page }) => {
    const errorChecker = attachErrorChecker(page);
    await page.goto('/login.php');
    await expect(page).toHaveTitle(/Sign In|Login|IT Asset/i);
    await expect(page.locator('input[id="uname"]')).toBeVisible();
    await expect(page.locator('input[name="password"]')).toBeVisible();
    await errorChecker.verifyNoErrors();
  });

  test('Login works with valid credentials', async ({ page }) => {
    const errorChecker = attachErrorChecker(page);
    await page.goto('/login.php');
    await page.fill('input[id="uname"]', '1001');
    await page.fill('input[name="password"]', '123456');
    await page.click('button[name="login"]');
    await page.waitForURL(/.*(index\.php|dashboard\.php).*/);
    await expect(page).toHaveURL(/index\.php|dashboard\.php/);
    await errorChecker.verifyNoErrors();
  });

  test('Logout works correctly', async ({ page }) => {
    const errorChecker = attachErrorChecker(page);
    await page.goto('/login.php');
    await page.fill('input[id="uname"]', '1001');
    await page.fill('input[name="password"]', '123456');
    await page.click('button[name="login"]');
    await page.waitForURL(/.*(index\.php|dashboard\.php).*/);
    await page.goto('/logout.php');
    await expect(page).toHaveURL(/login\.php/);
    await errorChecker.verifyNoErrors();
  });
});
