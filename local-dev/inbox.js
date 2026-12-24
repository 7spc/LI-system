'use strict';
const $=id=>document.getElementById(id);
const incoming=location.hash.slice(1);
let token='';
try {
 if (/^[A-Za-z0-9_-]{43}$/.test(incoming)) sessionStorage.setItem('li-local-owner',incoming);
 token=sessionStorage.getItem('li-local-owner')||'';
} catch {token=incoming;}
if(incoming) history.replaceState(null,'',location.pathname);
const signInOrigin='http://127.0.0.1:8090';
const flag=(text,id='status')=>{$(id).textContent=text;};
const checked=(link,path)=>{const u=new URL(link);if(u.origin!==signInOrigin||u.pathname!==path||!u.hash)throw Error('الرابط المحلي غير متوقع.');return u.href;};
const showLink=(id,key,path)=>{const a=$(id);a.href=checked(key,path);a.hidden=false;};
const showValue=(id,v)=>{$(id).textContent=v;document.querySelector('[data-copy="'+id+'"]').hidden=false;};
async function request(path){const r=await fetch('/api/'+path,{method:'POST',headers:{'X-LI-Local-Owner':token},cache:'no-store'});const j=await r.json();if(!r.ok)throw Error(j.error||'العملية ما تمت.');return j;}
let items=[];
function selectMessage(){
 const msg=items.find(item=>item.case===$('cases').value);
 $('current').hidden=!msg;$('empty').hidden=!!msg;$('setup-btn').disabled=!msg;
 $('setup').hidden=true;$('setup').removeAttribute('href');flag('','setup-note');
 if(!msg)return;
 showValue('applicant',msg.applicant);flag(msg.case,'case-ref');
 flag(msg.status||'بانتظار التحديث','decision');
 $('correct').hidden=true;
 $('correct').removeAttribute('href');
 if (/^[a-f0-9]{64}$/.test(msg.edit)) showLink('correct',signInOrigin+'/registration/laboratory#correct='+msg.edit,'/registration/laboratory');
 showLink('confirm',msg.confirmation,'/registration/email-confirmation');
}
async function refresh(){
 $('refresh').disabled=true;
 try{
  const data=await request('collect');
  items=data.items;
  $('cases').replaceChildren(...items.map(item=>new Option(item.name+' · '+item.applicant,item.case)));
  selectMessage();
  flag(items.length?'جرى تحديث الرسائل. تأكد من اختيار الطلب الصحيح.':'ما وصل طلب بعد.');
 }catch(e){flag(e.message);}finally{$('refresh').disabled=false;}
}
$('refresh').addEventListener('click',refresh);
$('cases').addEventListener('change',selectMessage);
(async()=>{try{
 const j=await request('account');
 showValue('email',j.email);showValue('password',j.password);showValue('issuer',j.issuer);
 $('code-btn').disabled=false;$('apply').hidden=false;
 await refresh();
}catch(e){flag(e.message);}})();
$('code-btn').addEventListener('click',async()=>{try{const j=await request('code');showValue('code',j.code);flag('يبقى صالح تقريباً '+j.remaining+' ثانية. إذا استخدمته، انتظر يطلع رمز جديد.','expiry');}catch(e){flag(e.message);}});
$('setup-btn').addEventListener('click',async()=>{const b=$('setup-btn');b.disabled=true;try{
 const ref=$('cases').value;
 const j=await request('setup/'+ref);
 if(ref!==$('cases').value)return;
 showLink('setup',j.url,'/registration/manager-setup');flag('الرابط جاهز، يُستخدم مرة وحدة. افتحه حتى تكمل الإعداد.','setup-note');
}catch(e){flag(e.message,'setup-note');}finally{b.disabled=false;}});
document.querySelectorAll('[data-copy]').forEach(b=>b.addEventListener('click',async()=>{try{await navigator.clipboard.writeText($(b.dataset.copy).textContent);flag('تم النسخ.');}catch{flag('النسخ التلقائي غير متاح، ظلّل النص وانسخه.');}}));
$('team-refresh').addEventListener('click',async()=>{
 const button=$('team-refresh'),list=$('team-mail');
 button.disabled=true;list.replaceChildren();
 try {
  const {items}=await request('team');
  for(const item of items){
   const link=document.createElement('a');
   link.textContent=item.name+' · '+item.email+' · '+item.id.slice(-8);
   link.href=checked(item.url,'/invitation');link.target='_blank';link.rel='noopener noreferrer';
   list.append(link);
  }
  flag(items.length?'اختر الدعوة حسب المختبر والبريد والرمز.':'ماكو دعوات جديدة.','team-note');
 }catch(error){flag(error.message,'team-note');}finally{button.disabled=false;}
});

$('recover').addEventListener('click',async()=>{
 $('recover').disabled=true;
 try {
  const {items}=await request('recovery');
  for (const item of items) {
   const link=document.createElement('a');
   link.href=checked(item.url,'/reset-password');
   link.rel='noopener noreferrer';
   link.target='_blank';
   link.textContent='استعادة كلمة مرور '+item.email;
   link.addEventListener('click',()=>setTimeout(()=>link.remove(),1000),{once:true});
   $('recovery-links').prepend(link);
  }
  flag(items.length?'وصلت رسائل الاستعادة.':'لا توجد رسائل جديدة.','recovery-note');
 } catch(e){flag(e.message,'recovery-note');}
 finally {$('recover').disabled=false;}
});
