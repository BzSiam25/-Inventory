import { test, expect } from '@playwright/test';

const START_URL = 'http://localhost/Inventory/';
const BASE_PATH = 'http://localhost/Inventory';

test('Automatically crawl and check all website pages', async ({ page }) => {
  // Give the crawler up to 2 minutes to scan all pages
  test.setTimeout(120_000);

  const visited = new Set<string>();
  const queue: string[] = [START_URL];
  const errors: string[] = [];

  // 1. Automatically catch JavaScript runtime crashes
  page.on('pageerror', (err) => {
    errors.push(`[JS Crash] on ${page.url()}: ${err.message}`);
  });

  // 2. Automatically catch HTTP 404 / 500 server errors
  page.on('response', (response) => {
    if (response.status() >= 400 && response.url().startsWith(BASE_PATH)) {
      errors.push(`[HTTP ${response.status()}] ${response.url()}`);
    }
  });

  while (queue.length > 0) {
    const currentUrl = queue.shift()!;
    if (visited.has(currentUrl)) continue;
    visited.add(currentUrl);

    console.log(`Scanning: ${currentUrl}`);
    await page.goto(currentUrl, { waitUntil: 'domcontentloaded' });

    // 3. Automatically catch XAMPP / PHP errors printed on the page
    const pageText = await page.locator('body').innerText();
    if (/Fatal error:|Parse error:|Warning:|Uncaught Error/i.test(pageText)) {
      errors.push(`[PHP Error] detected on ${currentUrl}`);
    }

    // 4. Find all internal links and add new ones to the queue
    const links = await page.locator('a[href]').evaluateAll((anchors) =>
      anchors.map((a) => (a as HTMLAnchorElement).href)
    );

    for (const rawLink of links) {
      const cleanUrl = rawLink.split('#')[0]; // Ignore #hash jumps
      if (
        cleanUrl.startsWith(BASE_PATH) &&
        !cleanUrl.toLowerCase().includes('logout') &&
        !visited.has(cleanUrl) &&
        !queue.includes(cleanUrl)
      ) {
        queue.push(cleanUrl);
      }
    }
  }

  console.log(`\nScan complete! Checked ${visited.size} pages.`);
  if (errors.length > 0) {
    console.error('Issues found:\n', errors.join('\n'));
  }

  // Fails the test automatically if any page had errors
  expect(errors, `Found issues:\n${errors.join('\n')}`).toEqual([]);
});
