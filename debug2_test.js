const { chromium } = require('@playwright/test');

(async () => {
  const browser = await chromium.launch({ headless: true });
  const context = await browser.newContext();
  const page = await context.newPage();
  
  await page.goto('http://localhost:8000/login.php');
  await page.waitForLoadState('networkidle');
  
  // Check all inputs
  const allInputs = page.locator('input');
  console.log('Total input elements:', await allInputs.count());
  for (let i = 0; i < await allInputs.count(); i++) {
    const el = allInputs.nth(i);
    const tag = await el.evaluate(e => e.tagName);
    const id = await el.evaluate(e => e.id);
    const name = await el.evaluate(e => e.name);
    const type = await el.evaluate(e => e.type);
    console.log('Input', i, 'tag:', tag, 'id:', id, 'name:', name, 'type:', type);
  }
  
  // Check specific selector
  const empIdInput = page.locator('input[id="emp_id"]');
  console.log('input[id="emp_id"] count:', await empIdInput.count());
  
  const nameInput = page.locator('input[name="emp_id"]');
  console.log('input[name="emp_id"] count:', await nameInput.count());
  
  await browser.close();
})();