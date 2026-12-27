'use strict';
const byId=id=>document.getElementById(id);
const tasks=[...document.querySelectorAll('.task')],filters=[...document.querySelectorAll('[data-filter]')];
const mode=byId('mode'),search=byId('search');
const normalize=text=>text.toLowerCase().trim().replace(/[أإآ]/g,'ا');
function applyFilters(){
 let count=0;
 for(const task of tasks){
  task.hidden=(mode.value!=='all'&&!task.dataset.tags.split(' ').includes(mode.value))||!normalize(task.textContent).includes(normalize(search.value));
  if(!task.hidden)count++;
 }
 byId('empty').hidden=count>0;
 for(const card of filters)card.setAttribute('aria-pressed',String(card.dataset.filter===mode.value));
}
window.addEventListener('language39',applyFilters);
search.oninput=applyFilters;
mode.onchange=applyFilters;
for(const card of filters)card.onclick=()=>{
 if(card.dataset.filter==='alerts')return byId('alerts').scrollIntoView();
 mode.value=mode.value===card.dataset.filter?'all':card.dataset.filter;
 applyFilters();byId('tasks').scrollIntoView();
};
if(byId('create'))byId('create').onclick=()=>byId('assign').open=true;
const target=byId(location.hash.slice(1));
if(target?.matches('details'))target.open=true;
document.addEventListener('submit',event=>{
 if(['cancel','close'].includes(event.submitter?.value)&&!confirm(event.submitter.textContent+(document.documentElement.lang==='en'?'?':'؟')))event.preventDefault();
});
const refresh=byId('refresh');
let checking=false;
setInterval(async()=>{
 if(document.hidden||checking)return;
 checking=true;
 try{
  const res=await fetch(refresh.href,{headers:{Accept:'application/vnd.li.hub+json'},cache:'no-store'});
  if(!res.ok){refresh.textContent=(document.documentElement.lang==='en'?'Check session ↻':'تحقق من الجلسة ↻');return;}
  const data=await res.json();
  const badge=document.querySelector('.bell38 sup');
  if(badge)badge.textContent=data.total||'';
  refresh.textContent=data.stamp!==refresh.dataset.stamp?(document.documentElement.lang==='en'?'Updates · Total ':'تحديثات جديدة · الإجمالي ')+data.total+' ↻':(document.documentElement.lang==='en'?'Refresh centre ↻':'تحديث المركز ↻');
 }catch{refresh.textContent=(document.documentElement.lang==='en'?'Refresh failed · Retry':'تعذّر التحديث · حاول مجدداً');}
 finally{checking=false;}
},60000);
