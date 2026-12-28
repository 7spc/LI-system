'use strict';
const assert=require('node:assert/strict');
const {randomUUID,randomBytes}=require('node:crypto');
const fs=require('node:fs');
const {join}=require('node:path');
const pause=ms=>new Promise(done=>setTimeout(done,ms));

module.exports=async function verify({m,p,staff,endpoint,org,inspectorPage:page,inspector,feed,inspectionStep,f,origin,frame,totp,say}) {
    const manager=m.context();
    const csrf=async ctx=>(await (await ctx.request.get(origin+'/api/v1/auth/csrf')).json()).csrf_token;
    const post=async (ctx,url,data)=>ctx.request.post(url,{headers:{Origin:origin,Accept:'application/json',
        'X-CSRF-TOKEN':await csrf(ctx)},data});
    const read=async ()=>(await (await inspector.request.get(feed)).json()).rows[0].subscription;
    const move=async step=>{
        const marker=join(process.env.LI_VERIFY_BOUNDARIES,step);
        fs.writeFileSync(marker,'',{flag:'wx'});
        for(let i=0;i<100&&!fs.existsSync(marker+'-ready');i++) await pause(60);
        assert.ok(fs.existsSync(marker+'-ready'));
    };
    const renewal=origin+'/api/v1/platform/subscriptions/'+f.case+'/renew';
    const invalid={term:'monthly',revision:1,confirm:true,requestId:randomUUID()};
    assert.equal((await post(manager,renewal,invalid)).status(),403);
    const address='boundary-'+randomBytes(4).toString('hex')+'@example.test';
    const invite={revision:1,email:address,confirm:true};
    const pending=await post(manager,endpoint+'/invitations',invite);
    assert.equal(pending.status(),201);
    const id=(await pending.json()).id;
    await p.locator('#team-refresh').click();
    const link=p.locator('#team-mail a').filter({hasText:address});
    await link.waitFor();
    const params=new URLSearchParams(new URL(await link.getAttribute('href')).hash.slice(1));

    const activation=await read();
    await move('soon');
    assert.equal((await read()).state,'soon');
    assert.equal(Number((await manager.request.get(endpoint)).headers()['x-li-term-end']), (await read()).ends);
    assert.equal((await manager.request.get(endpoint)).headers()['x-li-term-soon'],'1');
    assert.equal((await staff.request.get(endpoint)).status(),200);
    await move('end');
    assert.equal((await read()).state,'expired');
    for (const ctx of [manager,staff]) {
        for (const url of [m.url(),endpoint,origin+'/api/v1/organizations/'+org]) {
            assert.equal((await ctx.request.get(url)).status(),403);
        }
        const choices=await ctx.request.get(origin+'/laboratory/workspaces?open=1');
        assert.equal(choices.status(),200);
        const html=await choices.text();
        assert.ok(html.includes('انتهى الاشتراك')&&!html.includes('workspace?organization='));
    }
    assert.equal((await post(manager,endpoint+'/invitations',{...invite,revision:2})).status(),403);
    const password='A1!a'+randomBytes(15).toString('hex');
    assert.equal((await post(manager,origin+'/api/v1/invitations/register',{email:address,organization_id:org,
        token:params.get('token'),password,password_confirmation:password})).status(),422);
    say('seven-day notice, exact expiry denies both open sessions, invitation issuance and registration');

    await move('late');
    await page.locator('#refresh').click();
    await page.locator('#case-detail .status.expired').waitFor();
    await page.locator('[data-tab=plans]').click();
    await page.locator('#renew-subscription').click();
    const modal=page.locator('#renew-dialog');
    await modal.locator('select').selectOption('monthly');
    await modal.locator('[type=checkbox]').check();
    await page.setViewportSize({width:320,height:790});
    assert.ok(await modal.evaluate(el=>el.scrollWidth<=el.clientWidth));
    if(frame()<inspectionStep) await pause(inspectionStep*30000-Date.now()+180);
    assert.equal(await modal.locator('[type=text]').count(),0);
    const result=page.waitForResponse(r=>r.url()===renewal);
    await modal.locator('[type=submit]').click();
    assert.equal((await result).status(),204);
    await page.locator('#case-detail .term-card .status.active').waitFor();
    const current=await read();
    assert.equal(current.revision,2);
    assert.equal(current.term,'monthly');
    assert.ok(current.ends>activation.ends+29*86400 && current.ends<=activation.ends+33*86400);
    for (const ctx of [manager,staff]) assert.equal((await ctx.request.get(endpoint)).status(),200);
    const cancel=await post(manager,endpoint+'/invitations/'+id+'/cancel',{version:1,confirm:true});
    assert.equal(cancel.status(),204);
    say('reviewer-only renewal, session MFA and live recovery of eligible members after lapse');
};
