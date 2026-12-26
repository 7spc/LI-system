'use strict';
(()=>{
 const compact=document.querySelector('.dash26 button');
 if(!compact)return;
 function apply(on){
  document.documentElement.classList.toggle('tight26',on);
  compact.setAttribute('aria-pressed',String(on));
 }
 try{apply(localStorage.getItem('li.density')==='compact');}catch{apply(false);}
 compact.onclick=()=>{
  const on=compact.getAttribute('aria-pressed')!=='true';
  apply(on);try{localStorage.setItem('li.density',on?'compact':'regular');}catch{}
 };
})();
