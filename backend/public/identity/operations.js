'use strict';
const one=s=>document.querySelector(s);
one('#print').onclick=()=>window.print();
one('#search').oninput=e=>{
 const text=e.target.value.toLowerCase().trim();
 for(const row of document.querySelectorAll('#lots details'))row.hidden=!row.querySelector('summary').textContent.toLowerCase().includes(text);
};
const invoice=one('#invoice');
if(invoice){
 const rows=one('#rows'), add=one('#add'), paid=invoice.elements.paid;
 function update(){
  let total=0;
  [...rows.children].forEach((row,i)=>{
   for(const field of row.querySelectorAll('[name]'))field.name=field.name.replace(/^lines\[\d+\]/,'lines['+i+']');
   row.querySelector('.remove').disabled=rows.children.length===1;
   total+=Number(row.querySelector('.qty').value)*Number(row.querySelector('.cost').value);
  });
  add.disabled=rows.children.length>=20;
  paid.max=Math.min(total,10000000000000);
  invoice.querySelector('output').textContent=(document.documentElement.lang==='en'?'Total ':'المجموع ')+total.toLocaleString('en-US')+(document.documentElement.lang==='en'?' · Outstanding ':' · المتبقي ')+(total-paid.value).toLocaleString('en-US')+(document.documentElement.lang==='en'?' IQD':' د.ع');
 }
 invoice.oninput=update;
 add.onclick=()=>{
  const row=rows.firstElementChild.cloneNode(true);
  for(const input of row.querySelectorAll('[name]'))input.value='';
  rows.append(row);update();row.querySelector('select').focus();
 };
 rows.onclick=e=>{if(e.target.matches('.remove')&&rows.children.length>1){e.target.closest('.row').remove();update();}};
 window.addEventListener('language39',update);
 update();
}
for(const button of document.querySelectorAll('[value=loss]'))button.onclick=()=>confirm((document.documentElement.lang==='en'?'Record this quantity as lost and deduct it from inventory?':'تسجيل الكمية كتالف وخصمها من المخزون؟'));
const dirty=new Set();
for(const form of document.forms){
 if(form.method==='post')form.addEventListener('input',()=>dirty.add(form));
 form.onsubmit=()=>{
  if(form.elements.kind?.value==="reverse"&&!confirm(document.documentElement.lang==="en"?"Reverse this transaction today?":"تأكيد عكس الحركة بتاريخ اليوم؟"))return false;
  if([...dirty].some(f=>f!==form)&&!confirm((document.documentElement.lang==='en'?'Unsaved changes to other forms will be discarded. Continue?':'سيتم تجاهل التعديلات غير المحفوظة في النماذج الأخرى. متابعة؟')))return false;
  dirty.clear();
 };
}
window.addEventListener('beforeunload',e=>{if(dirty.size){e.preventDefault();e.returnValue='';}});
const observer=new IntersectionObserver(entries=>{
 for(const entry of entries)if(entry.isIntersecting){
  for(const a of document.querySelectorAll('nav a'))a.classList.toggle('active',a.hash==='#'+entry.target.id);
 }
},{rootMargin:'-15% 0px -55% 0px'});
for(const section of document.querySelectorAll('section[id]'))observer.observe(section);

const consumption=one('#consume30');
if(consumption){
 const lines=consumption.querySelector('[data-materials]');
 const more=consumption.querySelector('[data-more]');
 function syncMaterials(){
  const rows=[...lines.children];
  const selected=rows.map(row=>row.querySelector('select').value);
  rows.forEach((row,i)=>{
   row.querySelector('[data-drop]').disabled=rows.length===1;
   for(const field of row.querySelectorAll('[name]'))
    field.name=field.name.replace(/^materials\[\d+\]/,'materials['+i+']');
   const item=row.querySelector('select');
   item.setCustomValidity(item.value && selected.indexOf(item.value)!==i?(document.documentElement.lang==='en'?'Duplicate item. Combine quantities on one line.':'الصنف مكرر. اجمع الكمية في سطر واحد.'):'');
  });
  more.disabled=rows.length>=20;
 }
 more.onclick=()=>{
  const row=lines.firstElementChild.cloneNode(true);
  for(const field of row.querySelectorAll('[name]'))field.value='';
  lines.append(row);syncMaterials();row.querySelector('select').focus();
 };
 lines.onclick=e=>{
  if(e.target.matches('[data-drop]')&&lines.children.length>1){
   e.target.closest('.material30').remove();syncMaterials();dirty.add(consumption);
  }
 };
 lines.onchange=syncMaterials;
 consumption.addEventListener('submit',event=>{
  const summary=[...lines.children].map(row=>row.querySelector('select').selectedOptions[0].text.split(' · ')[0]+' × '+row.querySelector('input').value);
  if(!event.defaultPrevented&&!confirm((document.documentElement.lang==='en'?'Confirm a single issue for this test?\n':'تأكيد صرف واحد لهذا التحليل؟\n')+consumption.elements.target.selectedOptions[0].text+'\n'+summary.join('\n'))){
   event.preventDefault();dirty.add(consumption);
  }
 });
 syncMaterials();
}
