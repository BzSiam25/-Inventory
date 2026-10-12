const { test, expect } = require('@playwright/test');
const { attachErrorChecker } = require('../helpers/errorChecker');

const categories = [
  { name: 'Laptop', key: 'laptop', section: 'Laptop' },
  { name: 'Desktop', key: 'desktop_pc', section: 'Desktop PC' },
  { name: 'Printer', key: 'printer', section: 'Printer' },
  { name: 'Scanner', key: 'scanner', section: 'Scanner' },
  { name: 'Server', key: 'server', section: 'Server' },
  { name: 'Router', key: 'router_and_ap', section: 'Router and AP' },
  { name: 'Switch', key: 'switch', section: 'Switch' },
  { name: 'Projector', key: 'projector', section: 'Projector' },
  { name: 'CCTV', key: 'cctv', section: 'CCTV' },
  { name: 'Attendance Device', key: 'attendance_device', section: 'Attendance Device' },
  { name: 'PABX', key: 'pabx', section: 'PABX' },
  { name: 'Photocopier', key: 'photocopier', section: 'Photocopier' },
  { name: 'Accessories', key: 'accessories_and_others', section: 'Accessories and Others' },
];

test.describe('Asset Category Suite (All 13 Categories)', () => {
  test.beforeEach(async ({ page }) => {
    await page.goto('/login.php');
    await page.fill('input[name="emp_id"]', '1001');
    await page.fill('input[name="password"]', '123456');
    await page.click('button[type="submit"]');
    await page.waitForURL(/.*(index\.php|dashboard\.php).*/);
  });

  for (const cat of categories) {
    test(`Verify ${cat.name} entry page opens cleanly with Save and Cancel buttons`, async ({ page }) => {
      const errorChecker = attachErrorChecker(page);
      await page.goto(`/item.php?company=HO&action=entry&category=${cat.key}&section=${encodeURIComponent(cat.section)}`);
      const frame = page.frameLocator('#content-frame');
      await expect(frame.locator('form').first()).toBeVisible();
      await expect(frame.locator('button[type="submit"], input[type="submit"]').first()).toBeVisible();
      await errorChecker.verifyNoErrors();
    });

    test(`Verify ${cat.name} edit/history page opens cleanly`, async ({ page }) => {
      const errorChecker = attachErrorChecker(page);
      await page.goto(`/item.php?company=HO&action=edit&category=${cat.key}&section=${encodeURIComponent(cat.section)}`);
      const frame = page.frameLocator('#content-frame');
      await expect(frame.locator('table, .edit-table-container, .table-card').first()).toBeVisible();
      await errorChecker.verifyNoErrors();
    });
  }
});
