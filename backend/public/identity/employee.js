'use strict';
const clock=document.getElementById('clock');
const format=new Intl.DateTimeFormat('en-GB',{timeZone:'Asia/Baghdad',hour:'2-digit',minute:'2-digit',second:'2-digit'});
const tick=()=>clock.textContent=format.format(new Date());
tick();
setInterval(tick,1000);
const form=document.getElementById('leave');
if(form)form.elements.start.onchange=()=>form.elements.end.min=form.elements.start.value;
document.addEventListener('submit',e=>{
 if(e.submitter?.value==='out'&&!confirm((document.documentElement.lang==='en'?'Clock out now?':'تسجيل الانصراف الآن؟')))e.preventDefault();
});
if('IntersectionObserver' in window){
 const observer=new IntersectionObserver(entries=>{
  for(const entry of entries)if(entry.isIntersecting)
   for(const link of document.querySelectorAll('nav a'))link.classList.toggle('active',link.hash==='#'+entry.target.id);
 },{rootMargin:'-12% 0px -55% 0px'});
 for(const section of document.querySelectorAll('section[id]'))observer.observe(section);
}
window.addEventListener('pageshow',e=>{if(e.persisted)location.reload();});
