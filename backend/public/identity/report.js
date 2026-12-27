'use strict';
(()=>{
 const button=document.querySelector('#lang40'), field=document.querySelector('#export40');
 const key='li.appearance.language';
 function apply(lang){
  const en=lang==='en';
  document.documentElement.lang=en?'en':'ar';
  document.documentElement.dir=en?'ltr':'rtl';
  for(const label of document.querySelectorAll('bdi[data-ar][data-en]')) label.textContent=en?label.dataset.en:label.dataset.ar;
  if(field)field.value=document.documentElement.lang;
  button.textContent=en?'العربية':'English';
  button.lang=en?'ar':'en';
  button.hidden=false;
 }
 let initial=document.documentElement.lang;
 try{initial=localStorage.getItem(key)||initial;}catch{}
 apply(initial);
 button.onclick=()=>{
  apply(document.documentElement.lang==='ar'?'en':'ar');
  try{localStorage.setItem(key,document.documentElement.lang);}catch{}
 };
 document.querySelector('#print').onclick=()=>window.print();
})();
