'use strict';

const { chromium } = require('../../../backend/tests/browser/node_modules/playwright');
const assert = require('node:assert/strict');
const fs = require('node:fs');

async function verify() {
  const [, , port, executablePath] = process.argv;
  const proof = fs.readFileSync(0, 'utf8');
  const address = `http://127.0.0.1:${port}`;
  const browser = await chromium.launch({ executablePath, headless: true, timeout: 10000 });
  try {
    const browserContext = await browser.newContext({ viewport: { width: 375, height: 812 } });
    const page = await browserContext.newPage();
    page.setDefaultTimeout(5000);
    const sent = [];
    await page.route('**/*', async route => {
      const req = route.request();
      if (!req.url().startsWith(address + '/') || req.url().includes(proof)) {
        await route.abort();
        return;
      }
      sent.push([req.method(), new URL(req.url()).pathname]);
      await route.continue();
    });

    await page.goto(`${address}/setup#${proof}`);
    await page.waitForURL(address + '/setup');
    const begin = page.getByRole('button', { name: 'متابعة الإعداد' });
    assert(await begin.isEnabled());
    assert(!sent.some(([method]) => method === 'POST'));
    assert.deepEqual(await browserContext.cookies(), []);
    await begin.click();
    const status = page.getByRole('status');
    await status.getByText('الحساب والاشتراك بعدهم مو مفعّلين.', { exact: false }).waitFor();
    assert.equal(sent.filter(([method, path]) => method === 'POST' && path === '/setup/exchange').length, 1);
    assert.deepEqual(await browserContext.cookies(), []);
    assert.deepEqual(await page.evaluate(() => [localStorage.length, sessionStorage.length]), [0, 0]);
    assert.equal((await page.goto(address + '/platform/dashboard')).status(), 404);
    console.log(browser.version());
  } finally {
    await browser.close();
  }
}

verify().catch(() => {
  // Browser assertion errors can contain the initial proof-bearing fragment.
  process.exitCode = 1;
});
