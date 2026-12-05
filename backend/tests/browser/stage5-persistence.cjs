'use strict';

const { chromium } = require('playwright');
const assert = require('node:assert/strict');

(async () => {
  const [origin, phase, expected] = process.argv.slice(2);
  assert.match(origin, /^http:\/\/127\.0\.0\.1:[0-9]{5}$/);
  const browser = await chromium.launch({ executablePath: process.env.CHROMIUM_PATH || undefined, headless: true });
  try {
    const context = await browser.newContext({ viewport: { width: 375, height: 820 } });
    const page = await context.newPage();
    const external = [];
    page.on('request', request => { if (!request.url().startsWith(origin + '/')) external.push(request.url()); });
    const open = await page.goto(origin + '/');
    assert.equal(open.status(), 200);
    assert.equal(open.headers()['cache-control'], 'no-store');
    assert.equal(await page.locator('.layout').evaluate(node => getComputedStyle(node).display), 'grid');
    const value = id => page.locator('#' + id).textContent();
    const submit = async (title, action) => {
      const pageReply = page.waitForResponse(r => r.url() === origin + action && r.request().method() === 'POST');
      await page.getByRole('button', { name: title }).click();
      assert.equal((await pageReply).status(), 303);
      await page.waitForURL(origin + '/');
    };
    if (phase === 'initial') {
      assert.equal(await value('state'), 'بانتظار المراجعة');
      const token = await page.locator('input[name=token]').inputValue();
      const unauthorized = await context.request.post(origin + '/approve', {
        form: { token, tier: 'gold', term: 'yearly', licence: 'yes', authority: 'yes' },
      });
      assert.equal(unauthorized.status(), 403);
      await page.locator('[name=licence]').check();
      await page.locator('[name=authority]').check();
      await page.selectOption('#tier', 'gold');
      await page.locator('[name=term][value=yearly]').check();
      await submit('حفظ الموافقة التجريبية', '/approve');
      await page.reload();
      assert.equal(await value('tier-value'), 'الذهبية');
      assert.equal(await value('term-value'), 'سنوي');
      assert.equal(await value('starts'), 'ما بدأ');
      await page.locator('[name=password]').check();
      await page.getByRole('button', {name: 'محاكاة التفعيل'}).click();
      assert.equal(await value('starts'), 'ما بدأ');
      await page.locator('[name=mfa]').check();
      await submit('محاكاة التفعيل', '/activate');
      assert.equal(await value('state'), 'نشط (محاكاة)');
      const first = await value('starts');
      assert.notEqual(first, 'ما بدأ');
      assert.deepEqual(external, []);
      process.stdout.write(first);
    } else if (phase === 'restart') {
      assert.equal(await value('state'), 'نشط (محاكاة)');
      assert.equal(await value('tier-value'), 'الذهبية');
      assert.equal(await value('term-value'), 'سنوي');
      assert.equal(await value('starts'), expected);
      // An attempted replacement still returns the originally selected plan.
      const token = await page.locator('input[name=token]').inputValue();
      const changed = await context.request.post(origin + '/approve', {
        form: { token, tier: 'silver', term: 'monthly', licence: 'yes', authority: 'yes' },
        headers: { Origin: origin }, maxRedirects: 0,
      });
      assert.equal(changed.status(), 303);
      await page.reload();
      assert.equal(await value('tier-value'), 'الذهبية');
      assert.equal(await value('term-value'), 'سنوي');
      await page.locator('[name=password]').check();
      await page.locator('[name=mfa]').check();
      await submit('إعادة محاولة التفعيل', '/activate');
      assert.equal(await value('starts'), expected);
      assert.deepEqual(external, []);
      console.log('PASS: Chromium approval/activation, reload, server and PostgreSQL restart, and retry retain the original plan and start');
    } else {
      throw new Error('Unexpected smoke phase');
    }
  } finally {
    await browser.close();
  }
})().catch(error => { console.error(error); process.exitCode = 1; });
