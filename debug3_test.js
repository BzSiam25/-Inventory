const { chromium } = require('@playwright/test');

(async () => {
  const browser = await chromium.launch({ headless: true });
  const context = await browser.newContext();
  const page = await context.newPage();
  
  await page.goto('http://localhost:8000/login.php');
  await page.waitForLoadState('networkidle');
  
  // Check the submit button
  const btn = page.locator('button[name="login"]');
  console.log('button[name="login"] count:', await btn.count());
  
  const allBtns = page.locator('button');
  console.log('Total button elements:', await allBtns.count());
  for (let i = 0; i < await allBtns.count(); i++) {
    const el = allBtns.nth(i);
    const text = await el.textContent();
    const name = await el.getAttribute('name');
    const type = await el.getAttribute('type');
    console.log('Button', i, 'text:', text?.substring(0, 30), 'name:', name, 'type:', type);
  }
  
  await browser.close();
})();