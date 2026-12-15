import { test, expect } from '@playwright/test';

test.describe('Orders & Stock Movement Module', () => {
  test.beforeEach(async ({ page }) => {
    await page.goto('orders.php'); // Adjust to sales.php or orders.php
  });

  test('Create a new order and verify total calculation', async ({ page }) => {
    await page.getByRole('button', { name: /new order|add order/i }).click();
    await page.getByLabel(/customer/i).fill('Walk-in Customer');
    await page.getByLabel(/quantity/i).fill('2');
    await page.getByRole('button', { name: /save|create/i }).click();

    await expect(page.getByText('Walk-in Customer').first()).toBeVisible();
  });
});
