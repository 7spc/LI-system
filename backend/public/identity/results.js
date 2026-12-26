'use strict';
const find=s=>document.querySelector(s), list=s=>[...document.querySelectorAll(s)];
const normalize=s=>s.trim().toLowerCase().replace(/[أإآ]/g,'ا').replace(/[٠-٩]/g,c=>'٠١٢٣٤٥٦٧٨٩'.indexOf(c));
const jobs=list('.job'), q=find('#query'), section=find('#section');
const dirtyForms=new Set();
const linked=location.hash.match(/^#order-([a-z0-9]{26})$/i);
if(linked)q.value=linked[1];
let status22='', dirty=false;
function filter(){
 const text=normalize(q.value);
 const visible=jobs.filter(job=>{
  job.hidden=Boolean((status22 && job.dataset.state!==status22)||(section.value&&job.dataset.sid!==section.value)||!normalize(job.dataset.search).includes(text));
  return !job.hidden;
 });
 find('#empty').hidden=visible.length>0;
 find('#count').textContent='عرض '+visible.length+' من '+jobs.length+' تحليل';
 for(const button of list('[data-filter]'))button.setAttribute('aria-pressed',String(status22===button.dataset.filter));
 if(visible.length===1&&/^\d{14}$/.test(text))visible[0].open=true;
}
for(const button of list('[data-filter]'))button.onclick=()=>{status22=status22===button.dataset.filter?'':button.dataset.filter;filter();};
q.oninput=section.onchange=filter;
find('#reset').onclick=()=>{status22=q.value=section.value='';filter();q.focus();};
filter();
if(linked)find('#jobs').scrollIntoView();
find('.job[open]')?.scrollIntoView({block:'center'});
for(const form of list('form')){
 form.oninput=()=>{dirtyForms.add(form);dirty=true;};
 form.onsubmit=e=>{
 if(e.submitter?.value==='review'&&!confirm('بعد الإرسال يُقفل التعديل. إرسال للمراجعة؟')){e.preventDefault();return;}
 if([...dirtyForms].some(other=>other!==form)&&!confirm('ستُحفظ هذه الاستمارة فقط. تجاهل التعديلات الأخرى؟')){e.preventDefault();return;}
 dirty=false;
 };
 const scan=form.querySelector('.scan');
 if(!scan)continue;
 const output=form.querySelector('output');
 scan.onkeydown=e=>{if(e.key==='Enter'){e.preventDefault();form.querySelector('.fields input').focus();}};
 scan.oninput=()=>{
 scan.value=normalize(scan.value);
 const matches=scan.dataset.valid.split(' ').includes(scan.value);
 scan.setCustomValidity(matches?'':'تحقق من الباركود');
 output.textContent=matches?'✓ رمز مطابق':scan.value.length===14?'الرمز غير مطابق':'';
 output.classList.toggle('ok',matches);
 };
 const rows=form.querySelector('.rows'), add=form.querySelector('.add');
 function renumber(){
 [...rows.children].forEach((row,i)=>{
 row.querySelector('.remove').disabled=rows.children.length===1;
 for(const field of row.querySelectorAll('input'))field.name=field.name.replace(/^rows\[\d+\]/,'rows['+i+']');
 });
 add.disabled=rows.children.length>=32;
 }
 rows.onclick=e=>{if(e.target.matches('.remove')&&rows.children.length>1){e.target.closest('.fields').remove();dirtyForms.add(form);dirty=true;renumber();}};
 add.onclick=()=>{
 const row=rows.firstElementChild.cloneNode(true);
 for(const input of row.querySelectorAll('input'))input.value='';
 rows.append(row);renumber();dirtyForms.add(form);dirty=true;row.querySelector('input').focus();
 };
 renumber();
}
window.addEventListener('beforeunload',e=>{if(dirty){e.preventDefault();e.returnValue='';}});
window.addEventListener('pageshow',e=>{if(e.persisted)location.reload();});
