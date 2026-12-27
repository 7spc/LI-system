'use strict';
const search=document.querySelector('#search');
const normalize=s=>s.toLowerCase().trim().replace(/[أإآ]/g,'ا');
search.oninput=()=>{
 for(const row of document.querySelectorAll('.member'))
  row.hidden=!normalize(row.querySelector('summary').textContent).includes(normalize(search.value));
};
for(const form of document.querySelectorAll('.payroll')){
 const out=form.querySelector('output');
 const update=()=>{
  const amount=Number(out.dataset.base)+Number(form.elements.bonus.value)-Number(form.elements.deduct.value);
  out.textContent=(document.documentElement.lang==='en'?'Net ':'الصافي ')+amount.toLocaleString('en-US')+(document.documentElement.lang==='en'?' IQD':' د.ع');
  form.elements.deduct.setCustomValidity(amount>0?'':(document.documentElement.lang==='en'?'Net pay must be positive':'الصافي يجب أن يكون موجباً'));
 };
 form.oninput=update;
 window.addEventListener('language39',update);
 update();
}
document.addEventListener('submit',e=>{
 const button=e.submitter;
 if(button && ['approve','reject','cancel','out'].includes(button.value) && !confirm(button.textContent.trim()+'؟'))e.preventDefault();
});
if('IntersectionObserver' in window){
 const observer=new IntersectionObserver(entries=>{
  for(const item of entries)if(item.isIntersecting)
   for(const link of document.querySelectorAll('nav a'))link.classList.toggle('on',link.hash==='#'+item.target.id);
 },{rootMargin:'-12% 0px -65% 0px'});
 for(const panel of document.querySelectorAll('section[id]'))observer.observe(panel);
}
