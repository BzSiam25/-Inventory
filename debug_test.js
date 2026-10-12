const { chromium } = require('@playwright/test');

(async () => {
  const browser = await chromium.launch({ headless: true });
  const context = await browser.newContext();
  const page = await context.newPage();
  
  console.log('Navigating to http://localhost:8000/login.php');
  await page.goto('http://localhost:8000/login.php');
  await page.waitForLoadState('networkidle');
  
  console.log('Title:', await page.title());
  console.log('URL:', page.url());
  
  const inputs = await page.locator('input[name="emp_id"]');
  console.log('input[name="emp_id"] count:', await inputs.count());
  
  const allInputs = page.locator('input');
  console.log('Total input elements:', await allInputs.count());
  for (let i = 0; i < Math.min(5, await allInputs.count()); i++) {
    const txt = await allInputs.nth(i).getAttribute('name');
    console.log('Input', i, 'name:', txt);
  }
  
  await browser.close();
})();