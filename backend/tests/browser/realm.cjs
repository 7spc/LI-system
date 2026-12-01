'use strict';
const { chromium } = require('playwright');
const { readFileSync } = require('node:fs');
const assert = require('node:assert/strict');

const origin = 'http://127.0.0.1:58081';
const password = 'Synthetic!Password123';
const timeout = 15000;
async function status(response, expected, label) {
    assert.ok(response, label + ': no response');
    assert.equal(response.status(), expected, label);
}
async function post(context, endpoint, data, csrf = true) {
    const headers = { Accept: 'application/json' };
    if (csrf) {
        const response = await context.request.get(origin + '/api/v1/auth/csrf');
        await status(response, 200, 'CSRF bootstrap');
        const body = await response.json();
        assert.equal(typeof body.csrf_token, 'string');
        headers['X-CSRF-TOKEN'] = body.csrf_token;
    }
    return context.request.post(origin + '/api/v1/' + endpoint, { data, headers });
}
async function widths(page, label) {
    for (const width of [320, 375, 768, 1440]) {
        await page.setViewportSize({ width, height: 900 });
        assert.equal(await page.evaluate(() => document.documentElement.scrollWidth > innerWidth), false, label + ' overflow ' + width);
    }
}
async function main() {
    const seed = JSON.parse(readFileSync(process.env.REALM_BROWSER_SEED_PATH, 'utf8'));
    for (const realm of ['platform', 'organization']) {
        assert.ok(seed[realm].email.endsWith('@example.test'), 'Synthetic identities only');
        assert.ok(/^[a-f0-9]{32}$/.test(seed[realm].code), 'Invalid synthetic code');
    }
    const browser = await chromium.launch({ headless: true, args: ['--no-sandbox'] });
    try {
        const noJs = await browser.newContext({ javaScriptEnabled: false });
        const noJsPage = await noJs.newPage();
        await status(await noJsPage.goto(origin + '/platform/sign-in'), 200, 'Platform no-JS page');
        assert.equal(await noJsPage.locator('form button:not([disabled])').count(), 0);
        assert.equal(await noJsPage.locator('form:not([method="post"])').count(), 0);
        assert.equal(await noJsPage.locator('#login').getAttribute('action'), '/api/v1/platform/auth/login');
        await noJs.close();

        const platform = await browser.newContext({ viewport: { width: 375, height: 812 } });
        platform.setDefaultTimeout(timeout);
        const page = await platform.newPage();
        let pageErrors = 0;
        page.on('pageerror', () => { pageErrors++; });
        await status(await page.goto(origin + '/'), 200, 'Public landing');
        assert.equal(await page.locator('a[href*="/platform/"]').count(), 0);
        await status(await platform.request.get(origin + '/platform/dashboard'), 401, 'Guest dashboard denial');
        await status(await platform.request.get(origin + '/platform/invitations/renew'), 401, 'Guest renewal page denial');
        for (const path of ['/recovery/request', '/recovery/reset', '/platform/recovery/request', '/platform/recovery/reset']) {
            await status(await platform.request.get(origin + path), 404, 'Disabled scoped page ' + path);
        }
        await status(await post(platform, 'platform/auth/scoped-recovery/request', { email: seed.platform.email }), 404, 'Disabled scoped API');
        await status(await post(platform, 'platform/auth/login', { email: seed.platform.email, password }, false), 419, 'Missing CSRF');
        await status(await post(platform, 'auth/login', { email: seed.platform.email, password }), 422, 'Platform identity on ordinary login');

        const signIn = await page.goto(origin + '/platform/sign-in');
        await status(signIn, 200, 'Platform sign-in');
        assert.match(signIn.headers()['x-robots-tag'] || '', /noindex/);
        assert.match(signIn.headers()['cache-control'] || '', /no-store/);
        assert.equal(signIn.headers()['referrer-policy'], 'no-referrer');
        assert.match(signIn.headers()['content-security-policy'] || '', /frame-ancestors 'none'/);
        await widths(page, 'Platform sign-in');
        await page.locator('#login-email').fill(seed.platform.email);
        await page.locator('#login-password').fill(password);
        await page.locator('#login button').click();
        await page.locator('#challenge-code').waitFor({ state: 'visible' });
        assert.equal(await page.locator('#dashboard-link').isVisible(), false, 'Password-only link');
        await status(await platform.request.get(origin + '/platform/dashboard'), 403, 'Password-only dashboard denial');
        const factor = page.locator('#challenge-code');
        assert.equal(await factor.getAttribute('type'), 'password');
        await page.locator('#factor-help').waitFor({ state: 'visible' });
        await factor.fill('invalid-synthetic-code');
        const rejectedFactor = page.waitForResponse(response => response.url() === origin + '/api/v1/auth/mfa/challenge' && response.request().method() === 'POST');
        await page.locator('#challenge button').click();
        await status(await rejectedFactor, 422, 'Invalid factor');
        assert.equal(await factor.inputValue(), '');
        await status(await platform.request.get(origin + '/platform/dashboard'), 403, 'Invalid factor cannot open dashboard');
        await factor.fill(seed.platform.code);
        await page.locator('#challenge button').click();
        await page.locator('#dashboard-link').waitFor({ state: 'visible' });
        await status(await platform.request.get(origin + '/api/v1/auth/me'), 200, 'Verified session');
        await status(await post(platform, 'auth/mfa/challenge', { code: seed.platform.code }), 422, 'Recovery code replay denial');
        await status(await platform.request.get(origin + '/api/v1/organizations/00000000000000000000000000'), 403, 'Platform session on organization route');
        await page.locator('#dashboard-link').click();
        await page.waitForURL(origin + '/platform/dashboard');
        assert.equal(await page.locator('main#main').count(), 1, 'Dashboard shell');
        await widths(page, 'Platform dashboard');
        await page.getByRole('link', { name: 'تجديد دعوة مدير مختبر' }).click();
        await page.waitForURL(origin + '/platform/invitations/renew');
        await widths(page, 'Renew invitation');
        await page.getByLabel('معرّف المختبر').fill('00000000000000000000000000');
        await page.getByLabel('البريد الأصلي').fill('renew@example.test');
        const renewal = page.waitForResponse(response => response.url() === origin + '/api/v1/platform/organizations/renew-admin-invitation');
        await page.getByRole('button', { name: 'تجديد الدعوة' }).click();
        await status(await renewal, 409, 'Unknown pending laboratory');
        await page.getByText('لا توجد دعوة قابلة للتجديد تطابق معرّف المختبر والبريد.').waitFor();
        await page.getByRole('link', { name: 'العودة إلى لوحة الإدارة' }).click();
        await page.waitForURL(origin + '/platform/dashboard');
        assert.equal(await page.getByText(seed.platform.email, { exact: true }).count(), 1, 'Current operator');
        await page.getByText('تسجيل الخروج من كل الأجهزة', { exact: true }).click();
        await page.getByLabel('أكّد كلمة مرور حسابك').fill('incorrect-synthetic-password');
        const refused = page.waitForResponse(response => response.url() === origin + '/api/v1/auth/sessions/revoke-all');
        await page.getByRole('button', { name: 'إنهاء كل جلساتي' }).click();
        await status(await refused, 422, 'Incorrect password must preserve sessions');
        await page.getByText('تحقّق من كلمة المرور وأعد المحاولة.').waitFor();
        assert.equal(await page.locator('#session-password').inputValue(), '');
        await status(await platform.request.get(origin + '/platform/dashboard'), 200, 'Session retained');
        await status(await platform.request.post(origin + '/platform/sign-out'), 419, 'Dashboard logout requires CSRF');
        const logout = page.waitForResponse(response => response.url() === origin + '/platform/sign-out' && response.request().method() === 'POST');
        await page.getByRole('button', { name: 'تسجيل الخروج' }).click();
        await status(await logout, 303, 'Dashboard form logout');
        await page.waitForURL(origin + '/platform/sign-in');
        await status(await platform.request.get(origin + '/platform/dashboard'), 401, 'Dashboard after logout');
        assert.equal(pageErrors, 0, 'Unexpected platform page errors');
        await platform.close();

        const ordinary = await browser.newContext();
        await status(await post(ordinary, 'platform/auth/login', { email: seed.organization.email, password }), 422, 'Ordinary identity on platform login');
        await status(await post(ordinary, 'auth/login', { email: seed.organization.email, password }), 200, 'Ordinary login');
        await status(await post(ordinary, 'auth/mfa/challenge', { code: seed.organization.code }), 204, 'Ordinary MFA');
        await status(await ordinary.request.get(origin + '/platform/dashboard'), 403, 'MFA-verified ordinary session on dashboard');
        await status(await post(ordinary, 'platform/organizations', {}), 403, 'Ordinary session on provisioning');
        const csrfResponse = await ordinary.request.get(origin + '/api/v1/auth/csrf');
        await status(csrfResponse, 200, 'Ordinary CSRF bootstrap');
        const { csrf_token } = await csrfResponse.json();
        await status(await ordinary.request.post(origin + '/platform/sign-out', { form: { _token: csrf_token } }), 403, 'Ordinary session on platform logout');
        await status(await post(ordinary, 'auth/logout', {}), 204, 'Ordinary logout');
        await ordinary.close();
        console.log('PASS: real browser platform login, MFA, realm isolation, CSRF, disabled scoped recovery, logout and responsive widths.');
    } finally {
        await browser.close();
    }
}
main().catch(() => {
    // Avoid dumping Playwright request bodies, cookies or synthetic factor data.
    console.error('FAIL: realm browser regression; inspect locally with synthetic fixtures.');
    process.exitCode = 1;
});
