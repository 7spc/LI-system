'use strict';

const assert = require('node:assert/strict');

module.exports = async function verify({page, origin, say}) {
    for (const query of ['?district=LI-IQ-HALABJA-CENTRAL','?actor=x','?governorate[]=IQ']) {
        assert.equal((await page.request.get(origin + "/api/v1/platform/geography" + query)).status(), 422);
    }
    for (const query of ['?governorate=LI-IQ-UNKNOWN','?governorate=LI-IQ-HALABJA&district=LI-IQ-KIRKUK-CENTRAL',
        '?governorate=LI-IQ-HALABJA&after=LI-IQ-KIRKUK-CENTRAL']) {
        assert.equal((await page.request.get(origin + "/api/v1/platform/geography" + query)).status(), 404);
    }
    const option = code => page.locator('.area-option[data-code="LI-IQ-' + code + '"]');
    const choose = async (node, level) => {
        const pending = page.waitForResponse(r => r.url().startsWith(origin + '/api/v1/platform/geography'));
        await node.press('Enter');
        const response = await pending;
        assert.equal(response.status(), 200);
        const data = await response.json();
        assert.equal(data.level, level);
        const pane = page.locator('.area-pane[data-level="' + level + '"]:not([aria-busy])');
        await pane.waitFor();
        assert.equal(await pane.locator('.area-option').count(), data.rows.length);
        return data.rows.map(row => row.code.slice(6));
    };
    const fits = async () => assert.ok(await page.evaluate(() =>
        [document.documentElement, ...document.querySelectorAll('.area-pane')].every(n => n.scrollWidth <= n.clientWidth)));
    const all = await choose(page.locator('[data-tab=places]'), 'governorates');
    assert.equal(all.length,19);
    assert.equal(await page.locator('#title').innerText(), 'Area directory');
    const search = page.locator('.area-filter').first();
    await search.fill('الانبار');
    assert.equal(await page.locator('.area-option:visible').count(), 1);
    assert.deepEqual(await choose(option('ANBAR'),'districts'), []);
    await search.fill('halabja');
    assert.deepEqual(await choose(option('HALABJA'),'districts'), ['HALABJA-CENTRAL','HALABJA-KHURMAL']);
    assert.deepEqual(await choose(option('HALABJA-CENTRAL'),'subdistricts'),
        ['HALABJA-BAMU','HALABJA-BIYARA','HALABJA-SIRWAN']);
    await option('HALABJA-BAMU').press('Enter');
    assert.match(await page.locator('.area-trail').innerText(), /Bamu/);
    await fits();
    await choose(page.locator('#language'), 'governorates');
    assert.equal(await page.locator('html').getAttribute('dir'), 'rtl');
    await page.setViewportSize({width:320,height:760});
    await choose(option('HALABJA'),'districts');
    await choose(option('HALABJA-CENTRAL'),'subdistricts');
    await fits();
    assert.match(await option('HALABJA-SIRWAN').innerText(), /سيروان/);
    await choose(option('HALABJA-KHURMAL'),'subdistricts');
    assert.equal(await option('HALABJA-SIRWAN').count(),0);
    await page.setViewportSize({width:1366,height:900});
    await page.locator('[data-tab=activity]').click();
    assert.equal(await page.locator('.area-directory').count(),0);
    say('area directory, Arabic and English search, keyboard, RTL 320, partial coverage and parent switching');
};
