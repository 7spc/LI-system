'use strict';
const assert=require('node:assert/strict');
const uid=()=> '01'+require('node:crypto').randomBytes(12).toString('hex');
module.exports=async({m,staff,org,origin,say})=>{
 const url=origin+'/laboratory/'+org+'/lis-demo', manager=m.context(),headers={Origin:origin};
 const get=async(ctx,q,status=200)=>{
  const r=await ctx.request.get(url+q);assert.equal(r.status(),status,q);return r.text();
 };
 const html=await get(manager,'');
 const member=html.match(/name="member" value="(\w+)"/)[1];
 const token=body=>body.match(/name="_token" value="([^"]+)"/)[1];
 const csrf=token(html);
 await get(staff,'?employee=1');
 const sc=(await (await staff.request.get(origin+'/api/v1/auth/csrf')).json()).csrf_token;
 assert.ok(sc);
 const post=async(q,data,status=303,ctx=manager)=>{
  const r=await ctx.request.post(url+q,{headers,form:{_token:ctx===manager?csrf:sc,...data},maxRedirects:0});
  assert.equal(r.status(),status,q);
 };
 await get(staff,'?stock=now',403);
 await get(staff,'?hr=1',403);
 await get(staff,'?docs=1',403);
 await get(staff,'?qc=1',403);
 await post('',{member,duty:'reviewer',revision:'0'},403,staff);
 await get(staff,'',403);
 say('04–05 personal access without duty, finance and HR denied');
 const rev=uid(),ref=uid(),expense=uid();
 await post('?hr=1',{kind:'profile',member,token:rev,rev:'new',name:'Fixture Staff',job:'Test',contract:'Demo',base:'250000',start:'2026-01-01'});
 const self=await get(staff,'?employee=1');
 assert.ok(self.includes('Fixture Staff'));
 await post('?employee=1',{kind:'in',token:uid(),member},403,staff);
 await post('?hr=1',{kind:'payroll',member,token:ref,rev,month:'2026-01',bonus:'100',deduct:'50',note:'Synthetic only'});
 await post('?hr=1',{kind:'approve',token:expense,ref,note:'Demo confirmed'});
 assert.ok((await get(staff,'?employee=1')).includes('250,050'));
 const slip=await staff.request.post(url+'?employee=1',{headers,form:{_token:sc,kind:'pdf',ref},maxRedirects:0});
 assert.equal(slip.status(),200);
 assert.match(slip.headers()['cache-control'],/no-store/);
 if(slip.headers()['content-type'].startsWith('application/pdf')){
  assert.equal((await slip.body()).subarray(0,5).toString(),'%PDF-');
  say('15 server payslip PDF');
 }else assert.ok((await slip.text()).includes('250,050'));
 await post('?stock=now',{kind:'reverse',source:expense,token:uid(),reason:'Demo reversal'});
 assert.ok((await get(staff,'?employee=1')).includes('تم عكس الصرف'));
 await post('?employee=1',{kind:'pdf',ref},403,staff);
 say('15 payroll approval and reversal');
 say('15 contract visible to employee, member override denied');
 const task=uid();
 await post('?hub=1',{op:'assign',member,token:task,title:'TaskFixture',priority:'normal',due:'2030-01-01',note:'Synthetic'});
 assert.ok((await get(staff,'?hub=1')).includes('TaskFixture'));
 for(const [idx,op] of ['begin','submit','close'].entries())
  await post('?hub=1',{op,task,rev:String(idx+1),note:'Demo',token:uid()},303,idx===2?manager:staff);
 assert.ok((await get(staff,'?hub=1')).includes('مكتملة'));
 say('16 assigned task started, submitted and closed');
 await post('',{member,duty:'reviewer',revision:'0'});
 const work=await get(staff,'?work=1');
 const intake=work.match(/name="intake" value="(\w+)"/)?.[1];
 assert.ok(intake);
 await post('?work=1',{op:'approve',intake,revision:'2',assay:'CBC'},303,staff);

 async function issue(){
  const r=await staff.request.post(url+'?work=1',{headers,form:{_token:sc,op:'issue',intake},maxRedirects:0});
  assert.equal(r.status(),200);
  const body=await r.text();
  assert.ok(body.includes('fixture44'));
  return body;
 }
 const original=await issue();
 assert.equal(original===await issue(),true);
 const pdf=await staff.request.post(url+'?work=1',{headers,form:{_token:sc,op:'pdf',intake,language:'en'},maxRedirects:0});
 assert.equal(pdf.status(),200);
 if(pdf.headers()['content-type'].startsWith('application/pdf')){
  assert.ok((await pdf.body()).subarray(0,5).equals(Buffer.from('%PDF-')));
  say('09 server PDF');
 }else{
  const fallback=await pdf.text();
  assert.ok(fallback.includes('Direct export unavailable') && fallback.includes('fixture44'));
  const print=await staff.newPage();
  try{
   await print.route(origin+'/local-report-preview',r=>r.fulfill({contentType:'text/html',body:fallback}));
   await print.goto(origin+'/local-report-preview');
   const bytes=await print.pdf({format:'A4'});
   assert.ok(bytes.length>1000 && bytes.subarray(0,5).equals(Buffer.from('%PDF-')));
   say('09 English fallback and Chromium A4 PDF');
  }finally{await print.close()}
 }
 await post('',{member,duty:'none',revision:'1'});
 await get(staff,'?work=1',403);
 await post('?work=1',{op:'issue',intake},403,staff);
 await get(staff,'?employee=1');
 say('09 independent approval, repeat report, revocation and retained personal portal');
};
