'use strict';

const assert = require('node:assert/strict');
const { createHmac, randomBytes } = require('node:crypto');
const { execFileSync } = require('node:child_process');
const path = require('node:path');
const { chromium } = require('playwright');

const origin = process.env.LAB_BROWSER_ORIGIN;
assert.match(origin ?? '', /^http:\/\/127\.0\.0\.1:[0-9]{1,5}$/);
const stoppedOrigin = process.env.LAB_BROWSER_STOPPED_ORIGIN;
assert.match(stoppedOrigin ?? '', /^http:\/\/127\.0\.0\.1:[0-9]{1,5}$/);
assert.notEqual(stoppedOrigin, origin);
const fixturePath = path.resolve(__dirname, '../../../tests/verification/laboratory-approval/browser-fixture.php');
const fixture = (...args) => JSON.parse(execFileSync('php', [fixturePath, ...args], {
    encoding: 'utf8', timeout: 10000, maxBuffer: 64 * 1024,
}));
const step = () => Math.floor(Date.now() / 30000);

function totp(secret, frame) {
    const alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
    const bits = [...secret].map(x => alphabet.indexOf(x).toString(2).padStart(5, '0')).join('');
    const key = Buffer.from((bits.match(/.{8}/g) || []).map(x => Number.parseInt(x, 2)));
    const counter = Buffer.alloc(8);
    counter.writeBigUInt64BE(BigInt(frame));
    const hash = createHmac('sha1', key).update(counter).digest();
    return String((hash.readUInt32BE(hash[19] & 15) & 0x7fffffff) % 1000000).padStart(6, '0');
}

async function auth(context, route, payload) {
    const csrf = await context.request.get(origin + '/api/v1/auth/csrf');
    assert.equal(csrf.status(), 200);
    const { csrf_token } = await csrf.json();
    return context.request.post(origin + '/api/v1/' + route, { data: payload, headers: { 'X-CSRF-TOKEN': csrf_token } });
}

async function textVisible(page, value) {
    await page.getByText(value, { exact: false }).first().waitFor({ state: 'visible' });
}

async function clickFor(page, name, route, status) {
    const response = page.waitForResponse(r => r.url() === origin + route && r.request().method() === 'POST');
    await page.getByRole('button', { name, exact: true }).click();
    assert.equal((await response).status(), status);
}

(async () => {
    const browser = await chromium.launch(process.env.LAB_CHROMIUM_PATH ? { executablePath: process.env.LAB_CHROMIUM_PATH } : {});
    try {
        const f = fixture('seed');
        if (process.env.LI_VERIFY_POSTMARK_SANDBOX === '1') {
            const helper = path.join(path.dirname(fixturePath), 'postmark-sandbox.py');
            const proc = execFileSync('python3', [helper], { input: f.fragment, encoding: 'utf8', timeout: 95000 });
            process.stdout.write(proc);
        }
        const state = () => fixture('state', f.case);
        const manager = await browser.newContext({ viewport: { width: 390, height: 844 } });
        const review = await browser.newContext({ viewport: { width: 1280, height: 800 } });
        for (const context of [manager, review]) {
            await context.route('**/*', route => new URL(route.request().url()).origin === origin ? route.continue() : route.abort());
        }
        const inbox = await manager.newPage();
        const registration = '/registration/laboratory';
        assert.equal((await manager.request.get(stoppedOrigin + registration)).status(), 404);
        assert.equal((await manager.request.get(origin + registration, { headers: { Forwarded: 'for=localhost' } })).status(), 404);
        assert.equal((await manager.request.post(origin + registration, { form: {} })).status(), 419);
        const confirmation = '/registration/email-confirmation';
        assert.equal((await inbox.goto(origin + confirmation + '#' + f.fragment)).status(), 200);
        await inbox.getByRole('button', { name: 'أكّد الطلب' }).waitFor();
        assert.equal(new URL(inbox.url()).hash, '');
        assert.equal(state().review, 0);
        await clickFor(inbox, 'أكّد الطلب', confirmation, 200);
        await textVisible(inbox, 'الطلب بانتظار المراجعة');
        assert.deepEqual(state(), { review: 1, approval: 0, setup: 0, enrolled: 0, active: 0 });
        assert.equal((await manager.request.post(origin + confirmation, { form: Object.fromEntries(new URLSearchParams(f.fragment)) })).status(), 419);

        const feed = '/api/v1/platform/dashboard';
        const areas = '/api/v1/platform/geography';
        assert.equal((await review.request.get(origin + areas)).status(), 401);
        assert.equal((await review.request.get(origin + feed)).status(),401);
        const logRoute = 'platform/audit';
        const auditBody = {family:'registration',days:7};
        assert.equal((await auth(review,logRoute,auditBody)).status(),401);
        const approval = '/platform/laboratory-applications/' + f.case + '/approval';
        const reviewer = await review.newPage();
        assert.equal((await auth(review, 'platform/auth/login', { email: f.reviewer, password: f.password })).status(), 200);
        assert.equal((await reviewer.goto(origin + approval)).status(), 403);
        assert.equal((await review.request.get(origin + feed)).status(),403);
        assert.equal((await review.request.get(origin + areas)).status(), 403);
        assert.equal((await auth(review,logRoute,auditBody)).status(),403);
        if (Date.now() % 30000 > 23500) await new Promise(r => setTimeout(r, 30000 - Date.now() % 30000 + 120));
        const window = step();
        assert.equal((await auth(review, 'auth/mfa/challenge', { code: totp(f.totp, window - 1) })).status(), 204);
        assert.equal((await reviewer.goto(origin + approval)).status(), 200);
        assert.equal((await review.request.get(origin + feed + '?actor=untrusted')).status(),422);
        assert.equal((await review.request.get(origin + feed,{headers:{Forwarded:'for=localhost'}})).status(),404);
        const catalog = await review.request.get(origin + areas);
        assert.equal(catalog.status(), 200);
        assert.match(catalog.headers()['cache-control'], /no-store/);
        const provinces = await catalog.json();
        assert.equal(provinces.rows.length, 19);
        assert.equal(provinces.next, null);
        for (const r of provinces.rows) {
            assert.deepEqual(Object.keys(r).sort(), ['ar','code','en']);
            assert.ok(r.code.startsWith('LI-IQ-'));
        }
        const later = await review.request.get(origin + areas + '?governorate=LI-IQ-HALABJA&after=LI-IQ-HALABJA-CENTRAL');
        assert.deepEqual((await later.json()).rows.map(r=>r.code), ['LI-IQ-HALABJA-KHURMAL']);
        assert.equal((await review.request.get(origin + areas,{headers:{Forwarded:'for=localhost'}})).status(),404);
        console.log('PASS geography HTTP restricted reader, fields, parent-scoped navigation and cursor');
        const firstDashboard = await review.request.get(origin + feed);
        assert.equal(firstDashboard.status(),200,'audited dashboard JSON');
        assert.equal((await firstDashboard.json()).rows.length,0);
        const scriptFaults = [];
        reviewer.on('pageerror', e => {
            const where = String(e.stack).match(/(?:dashboard[-a-z]*|platform-dashboard)\.js:\d+:\d+/)?.[0];
            scriptFaults.push([e.name, where]);
            console.error('dashboard script error', e.name, where);
        });
        reviewer.on('console', message => {
            if (/^Dashboard unavailable \w+ [a-z-]+\.js:\d+:\d+$/.test(message.text())) console.log(message.text());
        });
        reviewer.on('response', res => {
            const path = new URL(res.url()).pathname;
            if (path === feed || (path.startsWith('/identity/') && res.status() >= 400)) {
                console.log('dashboard asset or read', path, res.status());
            }
        });
        assert.equal((await reviewer.goto(origin + '/platform/dashboard')).status(),200);
        assert.equal(await reviewer.locator('body').getAttribute('data-feed'),'local');
        assert.deepEqual(scriptFaults,[]);
        await reviewer.locator('.metric.review').waitFor();
        assert.equal(await reviewer.locator('.metric.review bdi').textContent(),'0','Only confirmed web intake is counted');
        await reviewer.getByRole('link', {name:'عرض طلبات المختبرات المؤكّدة'}).click();
        await reviewer.getByRole('link', {name:f.case, exact:true}).click();
        await reviewer.locator('#issuer').fill(f.issuer);
        await reviewer.locator('#licence').fill('000-EXAMPLE-LAB/8');
        await reviewer.locator('[name=licence_checked]').check();
        await reviewer.locator('[name=authority_checked]').check();
        await reviewer.locator('#evidence-code').fill(totp(f.totp, window));
        await clickFor(reviewer, 'سجّل نتيجة التحقق', approval.replace('/approval', '/evidence'), 303);
        await reviewer.locator('#tier').selectOption('gold');
        await reviewer.locator('#term').selectOption('yearly');
        await reviewer.locator('#code').fill(totp(f.totp, window + 1));
        await clickFor(reviewer, 'سجّل الموافقة', approval, 200);
        await textVisible(reviewer, 'المختبر والاشتراك بانتظار التفعيل');
        assert.deepEqual(state(), { review: 2, approval: 1, setup: 0, enrolled: 0, active: 0 });

        const setup = '/registration/manager-setup';
        const ticket = fixture('ticket', f.case);
        assert.equal((await inbox.goto(origin + setup + '#' + ticket.fragment)).status(), 200);
        await inbox.getByRole('button', { name: 'ابدأ الإعداد' }).waitFor();
        assert.equal(new URL(inbox.url()).hash, '');
        assert.equal(state().setup, 0);
        await clickFor(inbox, 'ابدأ الإعداد', setup, 200);
        await inbox.waitForURL('**/manager-setup/credentials');
        assert.equal(state().setup, 1);
        const secret = (await inbox.locator('main code').innerText()).trim();
        assert.match(secret, /^[A-Z2-7]{32}$/);
        const password = 'Fixture!Applicant-' + randomBytes(12).toString('hex');
        await inbox.locator('#password').fill(password);
        await inbox.locator('#password-confirmation').fill(password);
        if (Date.now() % 30000 > 22000) await new Promise(r => setTimeout(r, 30120 - Date.now() % 30000));
        const enrollmentFrame = step() - 1;
        await inbox.locator('#code').fill(totp(secret, enrollmentFrame));
        await clickFor(inbox, 'تحقّق واحفظ الإعداد', setup + '/credentials', 200);
        await textVisible(inbox, 'تم التحقق من الإعداد');
        assert.deepEqual(state(), { review: 2, approval: 1, setup: 1, enrolled: 1, active: 0 });
        await inbox.getByRole('link', { name: 'روح للتفعيل التجريبي' }).click();
        const activationFrame = Math.max(enrollmentFrame + 1, step());
        await inbox.locator('#code').fill(totp(secret, activationFrame));
        await clickFor(inbox, 'فعّل المختبر التجريبي', setup + '/activate', 200);
        await textVisible(inbox, 'تم تفعيل المختبر التجريبي');
        assert.equal(await inbox.locator('main ul li code').count(), 8);
        const recovery = await inbox.locator('main ul li code').first().innerText();
        const done = state();
        assert.equal(done.active, 1);
        assert.equal(done.membership, true);
        assert.equal(done.tier, 'gold');
        assert.equal(done.term, 'yearly');
        assert.equal(typeof done.start, 'string');
        assert.equal((await manager.request.get(origin + '/api/v1/auth/me')).status(), 401);
        assert.equal((await inbox.goto(origin + setup + '/activate')).status(), 404);
        assert.equal(state().start, done.start);
        const second = fixture('second', f.case);
        assert.equal((await auth(manager, 'auth/login', { email: f.applicant, password })).status(), 200);
        const secondPath = '/registration/existing-manager/activate';
        assert.equal((await inbox.goto(origin + secondPath)).status(), 403);
        assert.equal((await auth(manager, 'auth/mfa/challenge', { code: recovery })).status(), 204);
        assert.equal((await inbox.goto(origin + secondPath)).status(), 200);
        await inbox.locator('#token').fill(second.proof);
        await inbox.locator('#code').fill(totp(secret, Math.max(activationFrame + 1, step())));
        await clickFor(inbox, 'فعّل المختبر الثاني', secondPath, 200);
        await textVisible(inbox, 'تم تفعيل المختبر الثاني التجريبي');
        const additional = fixture('state', second.case);
        assert.equal(additional.active, 1);
        assert.equal(additional.membership, true);
        assert.equal(additional.tier, 'silver');
        assert.equal(additional.term, 'monthly');
        assert.notEqual(additional.organization, done.organization);
        assert.deepEqual(state(), done);
        assert.equal((await manager.request.get(origin + '/api/v1/organizations/' + done.organization)).status(), 200);
        assert.equal((await manager.request.get(origin + '/api/v1/organizations/' + additional.organization)).status(), 200);
        await inbox.goto(origin + '/laboratory/workspaces?open=1');
        await textVisible(inbox, 'مختبراتي');
        assert.equal(await inbox.locator('ul a').count(), 2);
        const links = await inbox.locator('ul a').evaluateAll(nodes => nodes.map(node => new URL(node.href).searchParams.get('organization')));
        assert.deepEqual(links.sort(), [done.organization, additional.organization].sort());
        await inbox.locator('ul a').first().click();
        await textVisible(inbox, 'مساحة المختبر');
        assert.equal((await review.request.get(origin + '/laboratory/workspaces?open=1')).status(), 403);
        console.log('PASS Chromium: two active labs require explicit selection and the platform session cannot enter.');
        const separate = (await (await review.request.get(origin + feed)).json()).additional;
        assert.deepEqual(separate.map(r=>r.id).sort(),[f.case,second.case].sort());
        assert.ok(separate.every(r=>r.subscription.revision===1 && r.subscription.state==='active'));
        assert.doesNotMatch(JSON.stringify(separate), /@|organization_id|manager_id|membership_id/);
        // Reject a second submitted case. The first approved lab must remain available.
        const other = await browser.newContext();
        await other.route('**/*', r => new URL(r.request().url()).origin === origin ? r.continue() : r.abort());
        const application = await other.newPage();
        await application.goto(origin + registration);
        await application.locator('#laboratory-name').fill('مختبر تجريبي آخر');
        await application.locator('#manager-email').fill('other-'+randomBytes(8).toString('hex')+'@example.test');
        await clickFor(application, 'إرسال طلب التسجيل', registration, 202);
        const pending = fixture('collect').message;
        assert.equal((await manager.request.get(origin + feed)).status(),403);
        const read = async () => {
            const result = await review.request.get(origin + feed);
            assert.equal(result.status(),200);
            assert.match(result.headers()['cache-control'], /no-store/);
            const packet = await result.json();
            assert.ok(packet.events.length <= 15);
            for (const item of packet.events) assert.deepEqual(Object.keys(item).sort(), ['at','event']);
            assert.doesNotMatch(JSON.stringify(packet), /@|email_tag|sealed_contact|target_id|actor_id|licence_check_ref/);
            return packet;
        };
        assert.equal((await read()).rows.length,0,'Not yet confirmed');
        await application.goto(origin + confirmation + '#' + pending.fragment);
        await clickFor(application, 'أكّد الطلب', confirmation, 200);
        const target = '/platform/laboratory-applications/' + pending.case;
        const current = await read();
        assert.equal(current.rows.length,1);
        assert.equal(current.rows[0].id,pending.case);
        assert.equal(current.rows[0].phase,'review');
        assert.deepEqual(Object.keys(current.rows[0]).sort(),
            ['district','id','name','phase','province','started','submitted','term','tier','verified']);
        assert.equal((await manager.request.get(origin + areas)).status(), 403);
        assert.equal((await manager.request.get(origin + target + '/approval')).status(), 403);
        assert.equal((await reviewer.goto(origin + target + '/approval')).status(), 200);
        await reviewer.locator('summary').click();
        await reviewer.locator('#reason').selectOption('licence');
        if (step() <= window) await new Promise(resolve => setTimeout(resolve, (window + 1) * 30000 - Date.now() + 150));
        await reviewer.locator('#reject-code').fill(totp(f.totp, Math.max(window + 2, step())));
        await clickFor(reviewer, 'تأكيد الرفض', target + '/reject', 303);
        await textVisible(reviewer, 'تم رفض الطلب وتسجيل السبب.');
        assert.equal((await review.request.get(origin + target + '/approval')).status(), 404);
        assert.equal(fixture('ticket', pending.case).rejected, 'تعذّر التحقق من إجازة المختبر');
        assert.deepEqual(fixture('state', pending.case), { review: 2, approval: 0, setup: 0, enrolled: 0, active: 0 });
        assert.deepEqual(state(), done);
        const rejected = await read();
        assert.equal(rejected.rows.length,0);
        assert.ok(rejected.events.some(item => item.event === 'registration.application.rejected'));
        console.log('PASS dashboard: authenticated, minimal, no-store, confirmed only, removed after rejection, own history.');
        const logPath = '/api/v1/'+logRoute;
        assert.equal((await auth(manager,logRoute,auditBody)).status(),403);
        assert.equal((await review.request.post(origin+logPath,{data:auditBody})).status(),419);
        const auditToken = (await (await review.request.get(origin+'/api/v1/auth/csrf')).json()).csrf_token;
        const auditPost = (data,base=origin) => review.request.post(base+logPath,{
            data,headers:{'X-CSRF-TOKEN':auditToken,Accept:'application/json'}
        });
        assert.equal((await auditPost(auditBody,stoppedOrigin)).status(),404);
        for (const bad of [{days:90},{family:'unknown'},{actor:'unknown'},{laboratory:'bad'},{cursor:'bad'}]) {
            assert.equal((await auditPost({...auditBody,...bad})).status(),422);
        }
        const events = async data => {
            const r=await auditPost(data);
            assert.equal(r.status(),200,'private log');
            assert.match(r.headers()['cache-control']||'',/no-store/);
            const packet=await r.json();
            const json=JSON.stringify(packet);
            assert.ok(![f.reviewer,f.applicant,done.organization,additional.organization,'unlisted.sentinel']
                .some(value=>json.includes(value)), 'no address, raw organization or unlisted event');
            assert.ok(packet.rows.length<=20 && Number.isInteger(packet.validFor) && packet.validFor <= 300);
            for (const event of packet.rows) {
                assert.deepEqual(Object.keys(event).sort(),['actor','at','event','family','laboratory','ref','target']);
                assert.equal(event.family,data.family);
                for (const value of [event.ref,event.actor,event.target]) {
                    if (value!==null) assert.ok(/^[A-F0-9]{12}$/.test(value));
                }
            }
            return packet;
        };
        // The pre-existing audit timestamp may round to a whole second.
        await new Promise(resolve=>setTimeout(resolve,1050));
        const registrations=await events(auditBody);
        assert.ok(registrations.rows.some(r=>r.event==='registration.application.rejected'));
        assert.ok(registrations.rows.some(r=>r.event==='registration.application.approved' && r.laboratory===f.case));
        const activated=await events({...auditBody,laboratory:f.case});
        assert.ok(activated.rows.length && activated.rows.every(r=>r.laboratory===f.case));
        assert.ok(activated.rows.some(r=>r.event==='registration.manager_setup.activated'));
        const denials=await events({days:1,family:'denied'});
        assert.ok(denials.rows.some(r=>r.event==='platform.audit.invalid'));
        assert.ok(fixture('probe-audit').probed);
        console.log('PASS audit SQL: exact role grants, 10k-row indexed recent plan, version, epoch, grant lock contention, atomic read receipt.');
        const access={days:30,family:'access'};
        const page1=await events(access);
        assert.ok(page1.next && page1.rows.length===20);
        for (const bad of [{days:1},{family:'all'},{laboratory:f.case},{cursor:'!'+page1.next.slice(1)}]) {
            assert.equal((await auditPost({...access,cursor:page1.next,...bad})).status(),422);
        }
        const page2=await events({...access,cursor:page1.next});
        const page3=await events({...access,cursor:page2.next});
        const sequence=[...page1.rows,...page2.rows,...page3.rows];
        assert.equal(new Set(sequence.map(e=>e.ref)).size,sequence.length);
        assert.equal(sequence.filter(e=>e.event==='laboratory.directory.viewed').length,41);
        assert.ok(sequence.some(e=>e.event==='platform.audit.viewed'));
        assert.equal(page1.asOf,page3.asOf);
        assert.equal(fixture('revoke-audit').revoked,1);
        assert.equal((await auditPost({...access,cursor:page1.next})).status(),403);
        assert.equal((await auditPost(auditBody)).status(),403);
        assert.equal((await review.request.get(origin+feed)).status(),200);
        console.log('PASS audit HTTP: realm, MFA, CSRF, disabled, privacy, approved and rejected, tied pages, bound cursors and live revocation.');
        await other.close();
        console.log('PASS Chromium: confirmed application rejected with a reason; no ticket, membership or activation.');
        // Exercise the stop configuration against exactly the same populated
        // database and authenticated manager/reviewer sessions.
        for (const path of [confirmation, setup, setup + '/credentials', setup + '/activate', secondPath]) {
            assert.equal((await manager.request.get(stoppedOrigin + path, { maxRedirects: 0 })).status(), 404, path);
        }
        for (const path of ['/platform/laboratory-applications', approval, feed, areas]) {
            assert.equal((await review.request.get(stoppedOrigin + path, { maxRedirects: 0 })).status(), 404, path);
        }
        const csrfResponse = await manager.request.get(stoppedOrigin + '/api/v1/auth/csrf');
        assert.equal(csrfResponse.status(), 200);
        const { csrf_token } = await csrfResponse.json();
        assert.equal((await manager.request.post(stoppedOrigin + secondPath, {
            form: {}, headers: { 'X-CSRF-TOKEN': csrf_token }, maxRedirects: 0,
        })).status(), 404, 'disabled second-lab form');
        assert.equal((await review.request.get(stoppedOrigin + '/platform/dashboard')).status(), 200);
        for (const org of [done.organization, additional.organization]) {
            assert.equal((await manager.request.get(stoppedOrigin + '/api/v1/organizations/' + org)).status(), 200);
        }
        assert.deepEqual(state(), done);
        assert.deepEqual(fixture('state', second.case), additional);
        console.log('PASS Chromium: pilot stop configuration closes pilot routes while normal access and both activation receipts remain.');
        console.log('PASS Chromium: initial confirmation, fresh-MFA review and approval, one-use setup, enrollment and both activation paths; no real mail.');
    } finally {
        await browser.close();
    }
})().catch(err => {
    // Keep unexpected DOM state/fixture material out of logs.
    console.error('Laboratory pilot browser rehearsal failed:', err.name, String(err.message).split('\n')[0],
        String(err.stack).match(/laboratory-pilot\.cjs:\d+:\d+/)?.[0]);
    process.exitCode = 1;
});
