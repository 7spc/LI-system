'use strict';
const one=s=>document.querySelector(s), all=s=>[...document.querySelectorAll(s)];
for(const b of all('[data-tab]'))b.onclick=()=>{
 for(const t of all('[data-tab]')){
  t.setAttribute('aria-pressed',String(t===b));one('#'+t.dataset.tab).hidden=t!==b;
 }
};
window.addEventListener('pageshow',event=>{if(event.persisted)location.reload();});
if(one('#discover')){
 const cards=all('.lab'), province=one('#province'), district=one('#district'), query=one('#find');
 const norm=s=>s.trim().replace(/[إآأ]/g,'ا').toLowerCase();
 function filter(){
  for(const c of cards)c.hidden=Boolean((province.value&&province.value!==c.dataset.region)||(district.value&&district.value!==c.dataset.district)||!norm(c.textContent).includes(norm(query.value)));
  one('#nothing').hidden=cards.some(c=>!c.hidden);
 }
 function regions(){
  district.replaceChildren(new Option('كل الأقضية',''));
  const names=new Set(cards.filter(c=>!province.value||c.dataset.region===province.value).map(c=>c.dataset.district));
  for(const d of names)district.add(new Option(d,d));
  filter();
 }
 province.onchange=regions;district.onchange=query.oninput=filter;regions();
 for(const form of all('.reserve')){
  const update=()=>{
   const picked=[...form.querySelectorAll('[data-price]:checked')];
   form.querySelector('output').textContent=picked.length+' تحاليل · '+picked.reduce((n,c)=>n+Number(c.dataset.price),0).toLocaleString('en-US')+' د.ع';
   form.querySelector('button').disabled=!picked.length;
  };
  form.oninput=update;update();
 }
 const active=()=>{for(const a of all('nav a'))a.classList.toggle('active',a.hash===(location.hash||'#discover'));};
 active();window.addEventListener('hashchange',active);
 const watch=()=>{
  for(const b of all('.cancel'))b.onclick=()=>confirm('إلغاء الموعد وتحريره لمراجع آخر؟');
 };
 watch();
 let busy=false;
 setInterval(async()=>{
  if(document.hidden||busy)return;
  busy=true;
  try{
   const res=await fetch('/patient',{cache:'no-store',redirect:'error'});
   if(!res.ok)return;
   const doc=new DOMParser().parseFromString(await res.text(),'text/html');
   const fresh=doc.querySelector('#updates');
   if(!fresh){location.reload();return;}
   if(fresh.textContent!==one('#updates').textContent){
    one('#updates').replaceWith(fresh);one('#visits').replaceWith(doc.querySelector('#visits'));
    one('.hero').replaceWith(doc.querySelector('.hero'));watch();
    one('#news')?.remove();
    const alert=document.createElement('button');alert.id='news';alert.textContent='تحديث جديد على مواعيدك · عرض';
    alert.onclick=()=>{location.hash='visits';alert.remove();};document.body.append(alert);
   }
  }catch{}finally{busy=false;}
 },30000);
}
