'use strict';
const search=document.querySelector('#filter');
search.oninput=()=>{
 const q=search.value.trim().toLowerCase();
 for(const row of document.querySelectorAll('tbody tr'))row.hidden=!row.textContent.toLowerCase().includes(q);
};
document.querySelector('#print').onclick=()=>window.print();
for(const form of document.forms){
 form.onsubmit=e=>{
  if(e.submitter?.value==='close'||form.querySelector('[name="kind"][value="status"]'))
   return confirm((document.documentElement.lang==='en'?'Confirm recording this decision in the quality log?':'تأكيد تسجيل القرار في سجل الجودة؟'));
 };
}
