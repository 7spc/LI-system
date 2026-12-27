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
  form.querySelector('output').textContent=selected.length+(document.documentElement.lang==='en'?' tests · Total ':' تحاليل · الإجمالي ')+fmt(gross)+(document.documentElement.lang==='en'?' · Net ':' · الصافي ')+fmt(net)+(document.documentElement.lang==='en'?' · Due ':' · باقي ')+fmt(net-Number(amount.value))+(document.documentElement.lang==='en'?' IQD':' د.ع');
  form.querySelector('[value=create]').disabled=!selected.length;
 }
 window.addEventListener('language39',()=>sum());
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
for(const b of all('.reject21'))b.onclick=()=>confirm((document.documentElement.lang==='en'?'Confirm rejection of this sample?':'تأكيد رفض هذه العينة؟'));
let editing=false, busy=false;
document.addEventListener('input',()=>editing=true);
document.addEventListener('submit',()=>editing=true);
const refresh=one('#reload21'), status=one('#live21');
refresh.onclick=()=>{if(!editing||confirm((document.documentElement.lang==='en'?'Refreshing clears unsaved input. Continue?':'تحديث الصفحة يمسح الإدخال غير المحفوظ. متابعة؟')))location.reload();};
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
 refresh.hidden=false;status.textContent=(document.documentElement.lang==='en'?'New activity':'توجد حركات جديدة');
 }else status.textContent=(document.documentElement.lang==='en'?'Last updated ':'آخر تحديث ')+new Date().toLocaleTimeString(document.documentElement.lang==='en'?'en-GB':'ar-IQ');
 }catch{status.textContent=(document.documentElement.lang==='en'?'Refresh failed · Retrying':'تعذر التحديث · ستتم إعادة المحاولة');}
 finally{busy=false;}
},30000);
})();

for (const scope of document.querySelectorAll('[data-scope28]')) {
 const pick=scope.querySelector('select');
 const checks=Array.from(scope.querySelectorAll('[data-types]'));
 const allowed=(box,type)=>type && box.dataset.types.split('|').includes(type);
 for(const opt of pick.options) {
  if(opt.value) opt.disabled=!checks.some(box=>allowed(box,opt.value));
 }
 function refresh(){
  for(const box of checks){
   box.disabled=!allowed(box,pick.value);
   if(box.disabled) box.checked=false;
  }
  const count=checks.filter(box=>box.checked).length;
  scope.form.querySelector('[value="issue"]').disabled=!count;
  scope.querySelector('[data-note28]').textContent=!checks.some(box=>box.dataset.types)
   ? (document.documentElement.lang==='en'?'Configure samples in the catalogue first':'يلزم ضبط العينات من دليل التحاليل أولاً')
   : !pick.value?(document.documentElement.lang==='en'?'Choose a type to see compatible tests':'اختر النوع لإظهار التحاليل المتوافقة'):count?(document.documentElement.lang==='en'?'Tests selected ':'عدد التحاليل المحددة ')+count:(document.documentElement.lang==='en'?'Select at least one test':'اختر تحليلاً واحداً على الأقل');
 }
 scope.addEventListener('change',refresh);
 refresh();
}

for (const editor of document.querySelectorAll('.panel29')) {
 const list=editor.querySelector('[data-components]');
 const add=editor.querySelector('[data-append]');
 function refreshPanel(){
  const count=list.children.length;
  [...list.children].forEach((row,i)=>{
   row.querySelector('[data-up]').disabled=i===0;
   row.querySelector('[data-down]').disabled=i===count-1;
   for(const field of row.querySelectorAll('input'))
    field.name=field.name.replace(/^panel\[\d+\]/,'panel['+i+']');
  });
  add.disabled=count>=32;
  editor.querySelector('output').textContent=count?(document.documentElement.lang==='en'?'Components ':'المؤشرات ')+count+' / 32':(document.documentElement.lang==='en'?' test without a template':'تحليل بدون قالب');
 }
 add.onclick=()=>{
  if(list.children.length>=32)return;
  list.append(editor.querySelector('template').content.cloneNode(true));
  refreshPanel();
  list.lastElementChild.querySelector('input').focus();
 };
 list.onclick=e=>{
  const row=e.target.closest('.part29');
  if(!row)return;
  if(e.target.matches('[data-delete]'))row.remove();
  else if(e.target.matches('[data-up]')&&row.previousElementSibling)list.insertBefore(row,row.previousElementSibling);
  else if(e.target.matches('[data-down]')&&row.nextElementSibling)list.insertBefore(row.nextElementSibling,row);
  else return;
  refreshPanel();
 };
 refreshPanel();
}
