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
 find('#count').textContent=(document.documentElement.lang==='en'?'Showing ':'عرض ')+visible.length+(document.documentElement.lang==='en'?' of ':' من ')+jobs.length+(document.documentElement.lang==='en'?' tests':' تحليل');
 for(const button of list('[data-filter]'))button.setAttribute('aria-pressed',String(status22===button.dataset.filter));
 if(visible.length===1&&/^\d{14}$/.test(text))visible[0].open=true;
}
for(const button of list('[data-filter]'))button.onclick=()=>{status22=status22===button.dataset.filter?'':button.dataset.filter;filter();};
q.oninput=section.onchange=filter;
find('#reset').onclick=()=>{status22=q.value=section.value='';filter();q.focus();};
window.addEventListener('language39',filter);
filter();
if(linked)find('#jobs').scrollIntoView();
find('.job[open]')?.scrollIntoView({block:'center'});
for(const form of list('form')){
 form.oninput=()=>{dirtyForms.add(form);dirty=true;};
 form.onsubmit=e=>{
 if(e.submitter?.value==='review'&&!confirm((document.documentElement.lang==='en'?'Editing is locked after submission until returned. Submit for review?':'بعد الإرسال يُقفل التعديل لحين الإرجاع. إرسال للمراجعة؟'))){e.preventDefault();return;}
 if([...dirtyForms].some(other=>other!==form)&&!confirm((document.documentElement.lang==='en'?'Only this form will be saved. Discard other changes?':'ستُحفظ هذه الاستمارة فقط. تجاهل التعديلات الأخرى؟'))){e.preventDefault();return;}
 dirty=false;
 };
 const scan=form.querySelector('.scan');
 if(!scan)continue;
 const output=form.querySelector('output');
 scan.onkeydown=e=>{if(e.key==='Enter'){e.preventDefault();form.querySelector('.fields input:not([readonly])').focus();}};
 scan.oninput=()=>{
 scan.value=normalize(scan.value);
 const matches=scan.dataset.valid.split(' ').includes(scan.value);
 scan.setCustomValidity(matches?'':(document.documentElement.lang==='en'?'Check barcode':'تحقق من الباركود'));
 output.textContent=matches?(document.documentElement.lang==='en'?'✓ Code matches':'✓ رمز مطابق'):scan.value.length===14?(document.documentElement.lang==='en'?'Code mismatch':'الرمز غير مطابق'):'';
 output.classList.toggle('ok',matches);
 };
 const rows=form.querySelector('.rows'), add=form.querySelector('.add');
 if(!add)continue;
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
for(const decision of list('.decision')){
 decision.addEventListener('submit',e=>{
  if(e.submitter?.value==='return'&&!decision.elements.reason.value.trim()){
   e.preventDefault();decision.elements.reason.focus();alert((document.documentElement.lang==='en'?'Enter a reason for returning for correction.':'اكتب سبب الإرجاع للتصحيح.'));
  }else if(e.submitter?.value==='approve'&&!confirm((document.documentElement.lang==='en'?'Approve this version and lock editing?':'اعتماد هذه النسخة وإغلاق التعديل عليها؟')))e.preventDefault();
 });
}
const designer=find('#designer');
if(designer){
 const preview=find('.brandpreview'), picker=find('#logoFile'), image=preview.querySelector('img');
 const hidden=designer.elements.logo, save=designer.querySelector('.primary');
 designer.addEventListener('input',()=>{
  for(const node of list('[data-bind]'))node.textContent=designer.elements[node.dataset.bind].value;
  preview.className='brandpreview '+designer.elements.theme.value;
 });
 find('#clearLogo').onclick=()=>{
  picker.value='';hidden.value='';image.hidden=true;image.removeAttribute('src');dirty=true;dirtyForms.add(designer);
 };
 picker.onchange=async()=>{
  const file=picker.files[0];if(!file)return;
  save.disabled=picker.disabled=find('#clearLogo').disabled=true;
  try{
   if(!['image/png','image/jpeg'].includes(file.type)||file.size>5000000)throw Error();
   const source=await createImageBitmap(file);
   const canvas=document.createElement('canvas'), ctx=canvas.getContext('2d');
   let data='';
   for(const edge of [560,420,300,200,140]){
    const scale=Math.min(1,edge/Math.max(source.width,source.height));
    canvas.width=Math.max(1,Math.round(source.width*scale));canvas.height=Math.max(1,Math.round(source.height*scale));
    ctx.fillStyle='#fff';ctx.fillRect(0,0,canvas.width,canvas.height);ctx.drawImage(source,0,0,canvas.width,canvas.height);
    data=canvas.toDataURL('image/jpeg',.86);
    if(encodeURIComponent(data).length<21000)break;
   }
   source.close();
   if(encodeURIComponent(data).length>=21000)throw Error();
   hidden.value=data.split(',')[1];image.src=data;image.hidden=false;
  }catch{picker.value='';alert((document.documentElement.lang==='en'?'Choose a PNG or JPEG under 5 MB. The previous logo was retained.':'اختر صورة PNG أو JPEG أصغر من 5 ميغابايت. بقي الشعار السابق.'));}
  finally{save.disabled=picker.disabled=find('#clearLogo').disabled=false;}
 };
}
