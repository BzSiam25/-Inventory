import { test, expect } from '@playwright/test';

test.describe('Reports Module', () => {
  test.beforeEach(async ({ page }) => {
    await page.goto('reports.php'); // Adjust URL
  });

  test('Filter report by date range without errors', async ({ page }) => {
    await page.getByLabel(/start date|from/i).fill('2026-01-01');
    await page.getByLabel(/end date|to/i).fill('2026-12-31');
    await page.getByRole('button', { name: /filter|generate|search/i }).click();

    await expect(page.locator('table')).toBeVisible();
  });
});
