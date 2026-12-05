'use strict';

const { chromium } = require('../../../backend/tests/browser/node_modules/playwright');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const { createHmac, randomBytes } = require('node:crypto');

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
    let activationReply;
    await page.route('**/*', async route => {
      const req = route.request();
      if (!req.url().startsWith(address + '/') || req.url().includes(proof)) {
        await route.abort();
        return;
      }
      const path = new URL(req.url()).pathname;
      sent.push([req.method(), path]);
      if (req.method() === 'POST' && path === '/setup/activate') {
        // The backend commits on the first click; the browser loses only the response.
        const reply = await route.fetch({ timeout: 5000, maxRedirects: 0 });
        assert.equal(reply.status(), 200);
        const body = await reply.text();
        if (activationReply === undefined) {
          activationReply = body;
          await route.abort('connectionreset');
        } else {
          assert.equal(body, activationReply);
          await route.fulfill({ response: reply, body });
        }
        return;
      }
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
    await page.getByLabel('كلمة المرور التجريبية').fill(randomBytes(24).toString('hex'));
    await page.getByRole('button', { name: 'حفظ كلمة المرور' }).click();
    const seedOutput = page.locator('#seed');
    await seedOutput.waitFor({ state: 'visible' });
    const base32 = (await seedOutput.textContent()).trim();
    assert(/^[A-Z2-7]{32}$/.test(base32));
    const alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
    const bits = [...base32].map(c => alphabet.indexOf(c).toString(2).padStart(5, '0')).join('');
    const seed = Buffer.from(bits.match(/.{8}/g).map(b => parseInt(b, 2)));
    const count = Buffer.alloc(8);
    count.writeBigUInt64BE(BigInt(Math.floor(Date.now() / 30000)));
    const hmac = createHmac('sha1', seed).update(count).digest();
    const code = ((hmac.readUInt32BE(hmac[19] & 15) & 0x7fffffff) % 1000000).toString().padStart(6, '0');
    await page.getByLabel('رمز التحقق', { exact: true }).fill(code);
    await page.getByRole('button', { name: 'تأكيد التحقق' }).click();
    await status.getByText('تم إعداد كلمة المرور والتحقق بخطوتين.', { exact: false }).waitFor();
    assert.equal(await seedOutput.textContent(), '');
    assert(!sent.some(([method, path]) => method === 'POST' && path === '/setup/activate'));
    const activate = page.getByRole('button', { name: 'تأكيد التفعيل التجريبي' });
    await activate.click();
    await status.getByText('ما تأكد التفعيل.', { exact: false }).waitFor();
    await activate.click();
    await status.getByText('نجح التفعيل وبدأ الاشتراك التجريبي.', { exact: false }).waitFor();
    assert.equal(sent.filter(([method, path]) => method === 'POST' && path === '/setup/activate').length, 2);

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
