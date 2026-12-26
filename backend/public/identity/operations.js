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
  invoice.querySelector('output').textContent='المجموع '+total.toLocaleString('en-US')+' · المتبقي '+(total-paid.value).toLocaleString('en-US')+' د.ع';
 }
 invoice.oninput=update;
 add.onclick=()=>{
  const row=rows.firstElementChild.cloneNode(true);
  for(const input of row.querySelectorAll('[name]'))input.value='';
  rows.append(row);update();row.querySelector('select').focus();
 };
 rows.onclick=e=>{if(e.target.matches('.remove')&&rows.children.length>1){e.target.closest('.row').remove();update();}};
 update();
}
for(const button of document.querySelectorAll('[value=loss]'))button.onclick=()=>confirm('تسجيل الكمية كتالف وخصمها من المخزون؟');
const dirty=new Set();
for(const form of document.forms){
 if(form.method==='post')form.addEventListener('input',()=>dirty.add(form));
 form.onsubmit=()=>{
  if([...dirty].some(f=>f!==form)&&!confirm('سيتم تجاهل التعديلات غير المحفوظة في النماذج الأخرى. متابعة؟'))return false;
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
