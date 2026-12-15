import { test, expect } from '@playwright/test';

test.describe.serial('Products Module', () => {
  const productName = `QA_Item_${Date.now()}`;

  test.beforeEach(async ({ page }) => {
    await page.goto('products.php'); // Adjust URL
  });

  test('1. Validation blocks empty form submission', async ({ page }) => {
    await page.getByRole('button', { name: /add product/i }).click();
    await page.getByRole('button', { name: /save/i }).click();

    // Form/modal should remain open
    await expect(page.getByLabel(/product name/i)).toBeVisible();
  });

  test('2. Create a new product', async ({ page }) => {
    await page.getByRole('button', { name: /add product/i }).click();
    await page.getByLabel(/product name/i).fill(productName);
    await page.getByLabel(/quantity|stock/i).fill('20');
    await page.getByLabel(/price/i).fill('500');
    await page.getByRole('button', { name: /save/i }).click();

    await expect(page.getByText(productName)).toBeVisible();
  });

  test('3. Edit product stock quantity', async ({ page }) => {
    const row = page.getByRole('row', { name: productName });
    await row.getByRole('button', { name: /edit/i }).click();
    await page.getByLabel(/quantity|stock/i).fill('35');
    await page.getByRole('button', { name: /update|save/i }).click();

    await expect(page.getByRole('row', { name: productName })).toContainText('35');
  });

  test('4. Delete test product', async ({ page }) => {
    page.on('dialog', (dialog) => dialog.accept());
    const row = page.getByRole('row', { name: productName });
    await row.getByRole('button', { name: /delete/i }).click();

    await expect(page.getByText(productName)).toHaveCount(0);
  });
});
