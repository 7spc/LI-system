'use strict';
const get=id=>document.getElementById(id);
const cards=[...document.querySelectorAll('[data-state]')];
const records=[...document.querySelectorAll('.record')];
const norm=s=>s.trim().toLowerCase().replace(/[أإآ]/g,'ا');
const texts=records.map(r=>norm(r.textContent));
let state='';
function filter(){
 const term=norm(get('find').value),cat=get('category').value;
 let n=0;
 records.forEach((row,i)=>{
  row.hidden=!!((cat&&cat!==row.dataset.kind)||(state&&state!==row.dataset.status)||!texts[i].includes(term));
  if(!row.hidden)n++;
 });
 cards.forEach(c=>c.setAttribute('aria-pressed',String(c.dataset.state===state)));
 document.querySelector('output').textContent=n+(document.documentElement.lang==='en'?' documents':' وثيقة');
 get('empty').hidden=n!==0;
}
cards.forEach(c=>c.onclick=()=>{state=state===c.dataset.state?'':c.dataset.state;filter();});
get('find').oninput=filter;
get('category').onchange=filter;
get('reset').onclick=()=>{state='';get('find').value=get('category').value='';filter();};
get('open').onclick=()=>get('new').open=true;
for(const input of document.querySelectorAll('[type=file]')){
 input.onchange=()=>input.setCustomValidity(input.files[0]?.size>1572864?(document.documentElement.lang==='en'?'File exceeds the size limit':'حجم الملف يتجاوز الحد المسموح'):'');
}
const target=get(location.hash.slice(1));
if(target?.matches('details'))target.open=true;
window.addEventListener('language39',filter);
filter();
for(const drop of document.querySelectorAll('.drop')){
 drop.ondragover=e=>e.preventDefault();
 drop.ondrop=e=>{
  e.preventDefault();
  if(e.dataTransfer.files.length!==1)return;
  const file=drop.querySelector('input');
  file.files=e.dataTransfer.files;
  file.dispatchEvent(new Event('change'));
 };
}
