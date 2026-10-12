const { test, expect } = require('@playwright/test');

test.describe('Sidebar Collapse & Expand Verification Suite', () => {
  test.beforeEach(async ({ page }) => {
    // Login before running each test
    await page.goto('/login.php');
    await page.fill('input[name="emp_id"]', '1001');
    await page.fill('input[name="password"]', '123456');
    await page.click('button[type="submit"]');
    await page.waitForURL(/.*(index\.php|dashboard\.php).*/);
    await page.waitForURL(/dashboard\.php|index\.php/);
  });

  test('Dashboard - Sidebar collapse expands content without left clipping', async ({ page }) => {
    await page.goto('/dashboard.php');
    await page.waitForLoadState('networkidle');

    const sidebar = page.locator('.sidebar-column');
    const toggleBtn = page.locator('.global-sidebar-toggle, .sidebar-toggle-btn').first();
    const heading = page.locator('h2, h3').first();

    // 1. Initial State: Sidebar is visible
    await expect(sidebar).toBeVisible();

    // 2. Click Hamburger Icon to Collapse
    await toggleBtn.click();
    await page.waitForTimeout(400); // Allow CSS transition

    // 3. Verify Sidebar is Hidden/Collapsed
    await expect(sidebar).toBeHidden();

    // 4. Verify Main Content is fully visible with no left-side clipping (x >= 0)
    const headingBox = await heading.boundingBox();
    expect(headingBox).not.toBeNull();
    expect(headingBox.x).toBeGreaterThanOrEqual(0);

    // 5. Verify No Horizontal Overflow
    const overflowCheck = await page.evaluate(() => {
      return document.documentElement.scrollWidth <= window.innerWidth;
    });
    expect(overflowCheck).toBe(true);

    // 6. Click Hamburger Icon Again to Expand
    await toggleBtn.click();
    await page.waitForTimeout(400);

    // 7. Verify Sidebar is restored
    await expect(sidebar).toBeVisible();
  });

  test('Product Requisition - Sidebar collapse expands content without left clipping', async ({ page }) => {
    await page.goto('/product_requisition.php');
    await page.waitForLoadState('networkidle');

    const sidebar = page.locator('.sidebar-column');
    const toggleBtn = page.locator('.global-sidebar-toggle, .sidebar-toggle-btn').first();
    const heading = page.locator('.header-title').first();

    await expect(sidebar).toBeVisible();
    await toggleBtn.click();
    await page.waitForTimeout(400);

    await expect(sidebar).toBeHidden();

    const headingBox = await heading.boundingBox();
    expect(headingBox).not.toBeNull();
    expect(headingBox.x).toBeGreaterThanOrEqual(0);

    await toggleBtn.click();
    await page.waitForTimeout(400);
    await expect(sidebar).toBeVisible();
  });

  test('Email Requisition - Sidebar collapse expands content without left clipping', async ({ page }) => {
    await page.goto('/email_requisition.php');
    await page.waitForLoadState('networkidle');

    const sidebar = page.locator('.sidebar-column');
    const toggleBtn = page.locator('.global-sidebar-toggle, .sidebar-toggle-btn').first();
    const heading = page.locator('.header-title').first();

    await expect(sidebar).toBeVisible();
    await toggleBtn.click();
    await page.waitForTimeout(400);

    await expect(sidebar).toBeHidden();

    const headingBox = await heading.boundingBox();
    expect(headingBox).not.toBeNull();
    expect(headingBox.x).toBeGreaterThanOrEqual(0);

    await toggleBtn.click();
    await page.waitForTimeout(400);
    await expect(sidebar).toBeVisible();
  });
});
