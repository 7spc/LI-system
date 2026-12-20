'use strict';

const assert = require('node:assert/strict');

module.exports = async function verify({page, inspector, origin, caseRef, say}) {
    const url = origin+'/api/v1/platform/audit';
    const read = async action => {
        const pending = page.waitForResponse(r=>r.url()===url && r.request().method()==='POST');
        await action();
        const response = await pending;
        assert.equal(response.status(),200);
        const result = await response.json();
        await page.locator('.audit-row').first().waitFor();
        assert.equal(await page.locator('.audit-row').count(),result.rows.length);
        return result;
    };
    const fits = async () => assert.ok(await page.evaluate(()=>{
        const root = document.documentElement;
        const panel = document.querySelector('.audit-panel');
        return root.scrollWidth <= root.clientWidth && panel.scrollWidth <= panel.clientWidth;
    }));
    await page.setViewportSize({width:1366,height:900});
    const nav = page.locator('[data-tab=audit]');
    await nav.focus();
    const latest = await read(()=>nav.press('Enter'));
    assert.ok(latest.next && latest.rows.length===20);
    assert.equal(await nav.getAttribute('aria-current'),'page');
    await fits();
    const older = await read(()=>page.locator('.audit-older').click());
    assert.ok(!older.rows.some(r=>latest.rows.some(other=>r.ref===other.ref)));
    assert.equal(latest.asOf,older.asOf);
    await page.locator('#audit-lab').selectOption(caseRef);
    await page.locator('#audit-family').selectOption('team');
    assert.equal(await page.locator('.audit-row').count(),0);
    const apply = page.locator('.audit-filters .primary');
    const team = await read(()=>apply.click());
    assert.ok(team.rows.every(e=>e.laboratory===caseRef && e.family==='team'));
    for (const kind of ['deputy.granted','staff.pause','staff.resume']) {
        assert.ok(team.rows.some(e=>e.event==='laboratory.'+kind));
    }
    await page.locator('#audit-family').selectOption('subscription');
    const renewals = await read(()=>apply.click());
    assert.ok(renewals.rows.some(e=>e.event==='registration.subscription.renewed'));
    await page.locator('.audit-detail summary').first().press('Enter');
    await page.locator('.audit-detail[open] bdi').first().waitFor();
    await page.locator('#theme').click();
    await page.setViewportSize({width:320,height:800});
    await fits();
    assert.equal(await page.locator('html').getAttribute('dir'),'rtl');
    await page.emulateMedia({media:'print'});
    assert.ok(!await page.locator('.audit-panel').isVisible());
    await page.emulateMedia({media:'screen'});
    await page.setViewportSize({width:1366,height:900});
    await read(()=>page.locator('#language').click());
    assert.equal(await page.locator('html').getAttribute('dir'),'ltr');
    await page.setViewportSize({width:375,height:812});
    await fits();
    assert.equal(await page.locator('#title').innerText(),'Audit log');
    await page.setViewportSize({width:1366,height:900});
    await page.locator('[data-tab=activity]').click();
    assert.equal(await page.locator('.audit-panel').count(),0);
    const csrf = await page.locator('#account > form[action="/platform/sign-out"] input[name="_token"]').inputValue();
    const data={family:'access',days:7};
    const headers={'X-CSRF-TOKEN':csrf,Accept:'application/json'};
    // The loopback gateway must first deny even valid tokens from a POST
    // without an origin. Then exercise the application limit through it.
    assert.equal((await inspector.request.post(url,{headers,data})).status(),403);
    let limited = false;
    for (let i=0;i<=20;i++) {
        const r = await inspector.request.post(url,{headers:{...headers,Origin:origin},data});
        if (r.status()===429) {assert.ok(i>0);limited=true;break;}
        assert.equal(r.status(),200);
    }
    assert.ok(limited);
    say('administrative audit keyboard, RTL 320 and LTR 375, print suppression, lab filters, deputy, renewal, paging, origin enforcement and rate limit');
};
