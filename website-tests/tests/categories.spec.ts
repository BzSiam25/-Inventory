import { test, expect } from '@playwright/test';

test.describe.serial('Categories Module', () => {
  const categoryName = `QA_Category_${Date.now()}`; // Unique name prevents duplicate errors

  test.beforeEach(async ({ page }) => {
    await page.goto('categories.php'); // Adjust URL
  });

  test('Create a new category', async ({ page }) => {
    await page.getByRole('button', { name: /add/i }).click();
    await page.getByLabel(/category name|name/i).fill(categoryName);
    await page.getByRole('button', { name: /save|submit/i }).click();

    await expect(page.getByText(categoryName)).toBeVisible();
  });

  test('Delete the test category (cleanup)', async ({ page }) => {
    page.on('dialog', (dialog) => dialog.accept()); // Auto-accepts JS "Are you sure?" popups
    const row = page.getByRole('row', { name: categoryName });
    await row.getByRole('button', { name: /delete/i }).click();

    await expect(page.getByText(categoryName)).toHaveCount(0);
  });
});
