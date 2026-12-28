'use strict';
const assert=require('node:assert/strict');
const uid=()=> '01'+require('node:crypto').randomBytes(12).toString('hex');
module.exports=async({m,demoUrl,origin,say,browser,tools,key})=>{
 const api=m.context().request,headers={Origin:origin};
 const csrf=await m.locator('[name=_token]').first().inputValue();
 const failures=[];
 const check=async(label,fn)=>{
  try{await fn();say(label)}catch(e){failures.push(label);console.error('BLOCK',label,e.name,typeof e.actual==="number"?e.actual:"",e.stack.split('\n').filter(s=>s.includes('workflows44.cjs')).map(s=>s.match(/cjs:\d+/)?.[0]));}
 };
 const read=async q=>{
  const r=await api.get(demoUrl+q);assert.equal(r.status(),200,q);return r.text();
 };
 const write=async(q,fields)=>{
  const r=await api.post(demoUrl+q,{headers,form:{_token:csrf,...fields},maxRedirects:0});
  assert.equal(r.status(),303,q+' '+r.status());return read(q);
 };
 for(const q of ['?work=1','?docs=1','?hr=1','?qc=1','?hub=1','?stock=now','?stock=insights-now'])
  await check('manager GET '+q,async()=>assert.ok((await read(q)).length>600));
 await check('QC device ledger',async()=>{
  const device=uid(),rev=uid(),id=uid(),action=uid();
  const body=await write('?qc=1',{kind:'device',token:device,name:'DeviceFixture',serial:'QC-44',due:'2030-01-01'});
  assert.ok(body.includes('DeviceFixture'));
  await write('?qc=1',{kind:'calibrate',token:rev,device,rev:device,due:'2030-02-01',note:'Demo calibration'});
  const reading={kind:'check',token:id,assay:'CBC',lot:'Test',reading:'Fixture reading',decision:'flag'};
  assert.ok((await write('?qc=1',{...reading,device:device+':'+device})).includes('راجع حالة الجهاز'));
  assert.ok((await write('?qc=1',{...reading,device:device+':'+rev})).includes('Fixture reading'));
  assert.ok((await write('?qc=1',{kind:'action',case:id,token:action,rev:id,note:'Demo corrected'})).includes('Demo corrected'));
  assert.ok((await write('?qc=1',{kind:'close',case:id,token:uid(),rev:action,note:'Demo resolved'})).includes('Demo resolved'));
 });
 await check('stock ledger',async()=>{
  const item=uid(),supplier=uid(),bill=uid();
  const body=await write('?stock=now',{kind:'item',token:item,name:'StockFixture',unit:'box',threshold:'1'});
  assert.ok(body.includes('StockFixture'));
  await write('?stock=now',{kind:'supplier',token:supplier,name:'Supplier Fixture'});
  const purchase=await write('?stock=now',{kind:'buy',supplier,token:bill,invoice:'Fixture44',paid:'1200',
   'lines[0][item]':item,'lines[0][qty]':'3','lines[0][cost]':'1000','lines[0][batch]':'DemoLot','lines[0][expiry]':'2030-01-01'});
  assert.ok(purchase.includes('DemoLot') && purchase.includes('1,800'));
 });
 await check('06–09 desk to review and self-approval denial',async()=>{
  const reg=await write('',{patient_action:'register',full_name:'Synthetic Patient',mobile:'+9647700000123',birth:'2000-01-01',consent_by:'self',notice:'2026-12-26.23',accepted:'1'});
  const patient=reg.match(/name="patient" value="(\w+)"/)?.[1];
  assert.ok(patient);
  const intake=uid();
  const order=await write('',{intake_action:'create',patient,token:intake,consent:'23','tests[1]':'1',urgent:'0',discount:'500',amount:'1000'});
  assert.ok(order.includes(intake));
  const move=(action,data)=>write('',{intake_action:action,token:uid(),intake,...data});
  assert.ok((await move('payment',{balance:'16500',amount:'16500'})).includes('مسدّد'));
  const labels=await move('issue',{specimen:'دم كامل','assays[0]':'CBC'});
  const code=labels.match(/name="code" value="(\d{14})"/)?.[1];
  assert.ok(code);
  assert.ok((await move('receive',{code,scan:'00000000000000'})).includes('الرمز غير مطابق'));
  assert.ok((await move('reprint',{code})).includes(code));
  await move('receive',{code,scan:code});
  const result={intake,assay:'CBC',section:'D1',scan:code,'rows[0][label]':'Synthetic','rows[0][value]':'fixture44'};
  assert.ok((await write('?work=1',{...result,op:'draft',revision:'0'})).includes('fixture44'));
  assert.ok((await write('?work=1',{...result,op:'review',revision:'1'})).includes('fixture44'));
  assert.ok((await write('?work=1',{op:'approve',assay:'CBC',intake,revision:'2'})).includes('يلزم مدقّق آخر'));
 });
 await check('10–11 patient signup, booking, cancellation and field boundary',async()=>{
  const date=new Date(Date.now()+86400000).toISOString().slice(0,10);
  await write('',{booking_action:'publish',date,hour:'10:00',count:'1',step:'30'});
  const contexts=[];
  const account=async phone=>{
   const ctx=await browser.newContext();
   contexts.push(ctx);
   const gate=await ctx.request.post(tools+'/api/account',{headers:{origin:tools,'X-LI-Local-Owner':key}});
   assert.equal(gate.status(),200);
   const page=await ctx.newPage();
   await page.goto(origin+'/patient');
   const send=async fields=>{
    const r=await ctx.request.post(origin+'/patient',{headers,form:{_token:await page.locator('[name=_token]').first().inputValue(),...fields},maxRedirects:0});
    if(r.status()===303)await page.reload();
    return r.status();
   };
   assert.equal(await send({action:'signup',phone,name:'Patient Fixture',birth:'2000-01-01',password:'Demo!'+uid(),agree:'1'}),303);
   const token=await page.locator('.reserve [name=token]').first().inputValue({timeout:3000});
   return {send,page,token};
  };
  try {
   const org=demoUrl.split('/').at(-2);
   const accounts=[await account('07700000124'),await account('07700000125')];
   const reserve=({send,token})=>send({action:'book',org,token,time:date+' 10:00','tests[1]':'1',consent:'1'});
   assert.deepEqual(await Promise.all(accounts.map(reserve)),[303,303]);
   const counts=await Promise.all(accounts.map(a=>a.page.locator('[name=booking]').count()));
   assert.equal(counts.filter(Boolean).length,1);
   const winner=accounts[counts.findIndex(Boolean)],other=accounts[counts.indexOf(0)];
   const booking=winner.token;
   assert.equal(await winner.page.locator('[name=booking]').first().inputValue(),booking);
   assert.equal(await other.send({action:'cancel',booking}),404);
   assert.equal(await other.send({action:'report',booking}),403);
   assert.equal(await winner.send({action:'cancel',booking,other:'1'}),422);
   assert.equal(await winner.send({action:'cancel',booking}),303);
   assert.equal(await winner.page.locator('[name=booking]').count(),0);
   await other.page.reload();
   other.token=await other.page.locator('.reserve [name=token]').first().inputValue({timeout:3000});
   assert.equal(await reserve(other),303);
   assert.equal(await other.page.locator('[name=booking]').first().inputValue(),other.token);
   assert.equal(await other.send({action:'cancel',booking:other.token}),303);
   say('10–11 two accounts, one slot, private booking and reuse after cancellation');
  } finally {await Promise.all(contexts.map(ctx=>ctx.close()))}

 });
 await check('14 private attachment round trip',async()=>{
  const token=uid(),url=demoUrl+'?docs=1';
  const buffer=Buffer.from('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=','base64');
  const saved=await api.post(url,{headers,maxRedirects:0,multipart:{_token:csrf,op:'create',scope:'private',token,title:'FileFixture',category:'عقود',note:'Synthetic',file:{name:'image.png',mimeType:'image/png',buffer}}});
  assert.equal(saved.status(),303);
  const r=await api.post(url,{headers,form:{_token:csrf,op:'download',token,document:token}});
  assert.equal(r.status(),200);
  assert.ok(buffer.equals(await r.body()));
 });
 if(failures.length)process.exitCode=1;
 // Begin the team suite in a fresh identity rate window.
 await new Promise(resolve=>setTimeout(resolve,61000));
};
