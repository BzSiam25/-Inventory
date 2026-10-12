const { test, expect } = require('@playwright/test');
const { attachErrorChecker } = require('../helpers/errorChecker');

const allRoutes = [
  '/index.php',
  '/stock_in.php',
  '/stock_out.php',
  '/recyclebin.php',
  '/product_list.php',
  '/manage_employees.php',
  '/transfer_history.php',
  '/user_history.php',
  '/product_requisition.php',
  '/system_info.php',
  '/item.php?company=HO&action=entry&category=laptop&section=Laptop',
  '/item.php?company=HO&action=edit&category=laptop&section=Laptop',
  '/item.php?company=HO&action=edit&category=scrap&section=Scrap',
];

test.describe('Regression Navigation Suite', () => {
  test.beforeEach(async ({ page }) => {
    await page.goto('/login.php');
    await page.fill('input[name="emp_id"]', '1001');
    await page.fill('input[name="password"]', '123456');
    await page.click('button[type="submit"]');
    await page.waitForURL(/.*(index\.php|dashboard\.php).*/);
  });

  for (const route of allRoutes) {
    test(`Verify route '${route}' has no 500, 404, Fatal Error, Warning, Notice, or SQLSTATE`, async ({ page }) => {
      const errorChecker = attachErrorChecker(page);
      await page.goto(route);
      await errorChecker.verifyNoErrors();
    });
  }
});
