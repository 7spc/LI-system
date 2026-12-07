'use strict';

const assert = require('node:assert/strict');
const { chromium } = require('playwright');

let stage = 'fixture input';
(async () => {
    const fixture = JSON.parse(require('node:fs').readFileSync(0, 'utf8'));
    stage = 'Chromium launch';
    const browser = await chromium.launch(process.env.LI_CHROMIUM_BINARY
        ? { executablePath: process.env.LI_CHROMIUM_BINARY } : {});
    try {
        stage = 'page load and fragment clearing';
        const page = await browser.newPage({ viewport: { width: 390, height: 844 } });
        const seen = [];
        page.on('request', (request) => seen.push([request.method(), request.url()]));
        await page.goto(fixture.origin + '/confirm#' + fixture.fragment);
        const button = page.getByRole('button', { name: 'أكّد الطلب' });
        await button.waitFor();
        await page.waitForFunction(() => !document.querySelector('button').disabled);
        assert.equal(new URL(page.url()).hash, '');
        assert.ok(!seen.some(([method]) => method === 'POST'));
        stage = 'explicit confirmation';
        const response = page.waitForResponse(reply => reply.url().endsWith('/confirm') && reply.request().method() === 'POST');
        await button.click();
        assert.equal((await response).status(), 200);
        await page.getByText('تأكد الإيميل. الطلب بانتظار المراجعة.').waitFor();
        await page.goto(fixture.origin + '/confirm#' + fixture.fragment);
        await page.waitForFunction(() => !document.querySelector('button').disabled);
        stage = 'replay refusal';
        const replay = page.waitForResponse(reply => reply.url().endsWith('/confirm') && reply.request().method() === 'POST');
        await button.click();
        assert.equal((await replay).status(), 422);
        const proof = new URLSearchParams(fixture.fragment).get('proof');
        assert.ok(seen.every(([, url]) => !url.includes(proof)));
        console.log('PASS: Chromium Arabic mobile-width confirmation, fragment scrub, explicit POST and replay refusal');
    } finally {
        await browser.close();
    }
})().catch(() => {
    // Playwright errors can include the URL being visited. Never emit it.
    console.error('Registration Chromium rehearsal did not pass (' + stage + ').');
    process.exitCode = 1;
});
