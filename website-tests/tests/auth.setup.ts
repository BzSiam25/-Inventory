import { test as setup, expect } from '@playwright/test';

const authFile = 'playwright/.auth/user.json';

setup('authenticate', async ({ page }) => {
  // 1. Go to your login page
  await page.goto('login.php'); // Change if your login file has a different name

  // 2. Fill credentials (adjust labels/placeholders to match your form)
  await page.getByPlaceholder(/username|email/i).fill('admin');
  await page.getByPlaceholder(/password/i).fill('admin123');
  await page.getByRole('button', { name: /login|sign in/i }).click();

  // 3. Confirm login succeeded by checking for dashboard URL or sidebar text
  await expect(page).not.toHaveURL(/login\.php/i);

  // 4. Save session cookies for all module files
  await page.context().storageState({ path: authFile });
});
