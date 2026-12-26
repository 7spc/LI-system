'use strict';
(()=>{
const one=s=>document.querySelector(s), all=s=>[...document.querySelectorAll(s)];
const form=one('.compose21'), fmt=n=>n.toLocaleString('en-US');
const clean=s=>s.trim().toLowerCase().replace(/[أإآ]/g,'ا').replace(/[٠-٩]/g,c=>'٠١٢٣٤٥٦٧٨٩'.indexOf(c));
if(form){
 const {amount,discount}=form.elements;
 function sum(full=false){
  const selected=all('[data-iqd]:checked'), gross=selected.reduce((a,c)=>a+Number(c.dataset.iqd),0);
  discount.max=gross;
  const net=Math.max(0,gross-Number(discount.value));
  amount.max=net;
  if(full)amount.value=net;
  form.querySelector('output').textContent=selected.length+' تحاليل · الإجمالي '+fmt(gross)+' · الصافي '+fmt(net)+' · باقي '+fmt(net-Number(amount.value))+' د.ع';
  form.querySelector('[value=create]').disabled=!selected.length;
 }
 form.oninput=()=>sum();
 one('#full21').onclick=()=>sum(true);
 one('#test21').oninput=e=>all('[data-iqd]').forEach(box=>box.closest('label').hidden=!clean(box.closest('label').textContent).includes(clean(e.target.value)));
 sum();
}
const rows=all('.visit21'), search=one('#q21'), mode=one('#mode21');
function filter(){
 for(const row of rows)row.hidden=!clean(row.dataset.find).includes(clean(search.value))||!row.dataset.tags.includes(mode.value);
 one('#none21').hidden=rows.some(row=>!row.hidden);
}
search.oninput=mode.onchange=filter;
function reveal(){
 const target=document.getElementById(location.hash.slice(1));
 if(!target)return;
 if(target.matches('.visit21')){search.value=mode.value='';filter();target.open=true;target.scrollIntoView();}
 if(target.closest('#legacy'))one('#legacy').open=true;
}
window.addEventListener('hashchange',reveal);reveal();
for(const b of all('[data-paper]'))b.onclick=()=>{
 const copy=(b.dataset.paper==='label'?b.closest('.sample21').querySelector('.sticker'):b.closest('.body21').querySelector('.paper21')).cloneNode(true);
 copy.id='printed';copy.classList.add(b.dataset.paper);
 one('#printed')?.remove();document.body.append(copy);window.print();
};
for(const b of all('.reject21'))b.onclick=()=>confirm('تأكيد رفض هذه العينة؟');
let editing=false, busy=false;
document.addEventListener('input',()=>editing=true);
document.addEventListener('submit',()=>editing=true);
const refresh=one('#reload21'), status=one('#live21');
refresh.onclick=()=>{if(!editing||confirm('تحديث الصفحة يمسح الإدخال غير المحفوظ. متابعة؟'))location.reload();};
setInterval(async()=>{
 if(document.hidden||busy||!refresh.hidden)return;
 busy=true;
 try{
 const res=await fetch(location.pathname,{headers:{Accept:'application/vnd.li.queue+json'},cache:'no-store',redirect:'error'});
 if([401,403].includes(res.status)){location.reload();return;}
 if(!res.ok)throw Error();
 const {stamp}=await res.json();
 if(stamp!==one('#flow').dataset.stamp){
 if(!editing&&!one('.compose21,.visit21[open],#appointments details[open],#legacy[open],#printed,:focus:is(input,select,textarea)')){location.reload();return;}
 refresh.hidden=false;status.textContent='توجد حركات جديدة';
 }else status.textContent='آخر تحديث '+new Date().toLocaleTimeString('ar-IQ');
 }catch{status.textContent='تعذر التحديث · ستتم إعادة المحاولة';}
 finally{busy=false;}
},30000);
})();
