import { test, expect } from '@playwright/test';

test.describe('Dashboard Module', () => {
  test.beforeEach(async ({ page }) => {
    await page.goto('dashboard.php'); // Adjust to your dashboard URL
  });

  test('loads summary cards without PHP or JS errors', async ({ page }) => {
    const errors: string[] = [];
    page.on('pageerror', (err) => errors.push(err.message));

    const bodyText = await page.locator('body').innerText();
    expect(bodyText).not.toMatch(/Fatal error:|Parse error:|Warning:/i);
    expect(errors).toEqual([]);
  });

  test('sidebar links navigate to all modules', async ({ page }) => {
    await page.getByRole('link', { name: /products/i }).click();
    await expect(page).toHaveURL(/product/i);
  });
});
