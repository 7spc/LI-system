'use strict';
const { chromium } = require('playwright');
const { pathToFileURL } = require('node:url');
const { resolve } = require('node:path');
const assert = require('node:assert/strict');
(async () => {
  const browser = await chromium.launch({ executablePath: process.env.CHROMIUM_PATH || undefined, headless: true });
  const location = process.argv[2] || pathToFileURL(resolve(__dirname, '../../../tests/verification/stage5-subscription-preview/index.html')).href;
  try {
    for (const width of [320, 375, 1440]) {
      const page = await browser.newPage({ viewport: { width, height: 900 } });
      const errors = [];
      const external = [];
      page.on('pageerror', e => errors.push(e.message));
      page.on('request', request => { if (!request.url().startsWith('file:')) external.push(request.url()); });
      await page.goto(location);
      assert.equal(await page.locator('.layout').evaluate(node => getComputedStyle(node).display), 'grid');
      assert.equal(await page.locator('html').getAttribute('dir'), 'rtl');
      assert.equal(await page.evaluate(() => document.documentElement.scrollWidth > innerWidth), false);
      const read = id => page.locator('#' + id).textContent();
      assert.equal(await read('state'), 'بانتظار المراجعة');
      await page.getByRole('button', {name: 'تسجيل الموافقة التجريبية'}).click();
      assert.equal(await read('state'), 'بانتظار المراجعة');
      await page.locator('[name=licence]').check();
      await page.locator('[name=authority]').check();
      await page.selectOption('#tier', 'gold');
      const term = width === 375 ? 'monthly' : 'yearly';
      await page.locator('[name=term][value=' + term + ']').check();
      await page.getByRole('button', {name: 'تسجيل الموافقة التجريبية'}).click();
      assert.equal(await read('state'), 'مقبول بانتظار التفعيل');
      assert.equal(await read('selected-tier'), 'الذهبية');
      assert.equal(await read('selected-term'), term === 'monthly' ? 'شهري' : 'سنوي');
      assert.equal(await read('starts'), 'ما بدأ');
      await page.locator('[name=password]').check();
      await page.getByRole('button', {name: 'محاكاة التفعيل'}).click();
      assert.equal(await read('starts'), 'ما بدأ');
      await page.locator('[name=mfa]').check();
      await page.getByRole('button', {name: 'محاكاة التفعيل'}).click();
      const date = await read('starts');
      assert.notEqual(date, 'ما بدأ');
      await page.getByRole('button', {name: 'محاكاة إعادة المحاولة'}).click();
      assert.equal(await read('starts'), date);
      assert.match(await read('notice'), /ما غيّرت/);
      await page.getByRole('button', {name: 'إعادة المعاينة'}).click();
      assert.equal(await read('state'), 'بانتظار المراجعة');
      assert.equal(await read('starts'), 'ما بدأ');
      assert.deepEqual(errors, []);
      assert.deepEqual(external, []);
      console.log('PASS: ' + width + 'px RTL, approval, setup gate, retry, reset and no network');
      await page.close();
    }
  } finally { await browser.close(); }
})().catch(e => { console.error(e); process.exitCode = 1; });
