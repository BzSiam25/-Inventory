const { expect } = require('@playwright/test');

/**
 * Attaches automatic error detection to the given Playwright page.
 * Fails test if page contains PHP Fatal Error, Warning, Notice, SQLSTATE, or HTTP 500/404 errors.
 */
function attachErrorChecker(page) {
  const capturedErrors = [];

  // Mock external Google Font requests to return 200 OK to prevent network flakiness/sandbox blocks
  page.route(/.*(fonts\.googleapis\.com|fonts\.gstatic\.com).*/, route => {
    route.fulfill({
      status: 200,
      contentType: 'text/css',
      body: ''
    }).catch(() => {});
  });

  page.on('console', (msg) => {
    const text = msg.text();
    if (
      text.includes('Fatal error') ||
      text.includes('Parse error') ||
      text.includes('SQLSTATE') ||
      text.includes('PDOException') ||
      text.includes('Undefined variable') ||
      text.includes('Undefined index')
    ) {
      capturedErrors.push(`[Console Error]: ${text}`);
    }
  });

  page.on('response', (response) => {
    const status = response.status();
    if (status === 500 || status === 404) {
      capturedErrors.push(`[HTTP ${status}]: ${response.url()}`);
    }
  });

  return {
    async verifyNoErrors() {
      const pageText = await page.content();
      const errorKeywords = [
        'Fatal error:',
        'Parse error:',
        'SQLSTATE[',
        'PDOException',
        'Warning: ',
        'Notice: ',
        'Uncaught Error'
      ];

      for (const keyword of errorKeywords) {
        if (pageText.includes(keyword)) {
          capturedErrors.push(`[Page Content Error]: Found '${keyword}' in page HTML`);
        }
      }

      if (capturedErrors.length > 0) {
        throw new Error(`Application Error Detected:\n` + capturedErrors.join('\n'));
      }
    }
  };
}

module.exports = { attachErrorChecker };
