'use strict';
const normalize = text => text.toLowerCase().trim().replace(/[أإآ]/g,'ا')
    .replace(/[٠-٩]/g, n => String('٠١٢٣٤٥٦٧٨٩'.indexOf(n)));
for (const panel of document.querySelectorAll('#registry, #catalog, #queue')) {
    const input = panel.querySelector('input[type=search]');
    if (!input) continue;
    const status = panel.querySelector('#state');
    const rows = [...panel.querySelectorAll('[data-search]')];
    let phase='';
    const chips=panel.querySelectorAll('[data-key]');
    for(const chip of chips) chip.onclick=()=>{phase=phase===chip.dataset.key?'':chip.dataset.key;for(const c of chips)c.setAttribute('aria-pressed',String(c.dataset.key===phase));filter();};
    function filter() {
        const q = normalize(input.value);
        for (const row of rows) {
            row.hidden = (phase && row.dataset.phase!==phase) || !normalize(row.dataset.search).includes(q)
                || Boolean(status?.value && status.value !== row.dataset.state);
        }
        panel.querySelector('.none').hidden = rows.some(row => !row.hidden);
    }
    panel.querySelector('.search').hidden = false;
    if (status) {
        panel.querySelector('.filters').hidden = false;
        status.addEventListener('change',filter);
    }
    input.addEventListener('input',filter);
    filter();
}
const feedback=document.querySelector('[role=status]');
if(feedback) {
    const panel = document.getElementById(location.hash.slice(1));
    if (panel?.matches('.panel')) panel.prepend(feedback);
}
window.addEventListener('pageshow', event => { if (event.persisted) location.reload(); });
const visit=document.querySelector('#visit');
if(visit){
 const boxes=[...visit.querySelectorAll('[data-price]')];
 const patient=visit.elements.namedItem('scenario');
 let previous=patient.value;
 patient.onchange=()=>{if(previous && previous!==patient.value)for(const box of boxes)box.checked=false;previous=patient.value;};
 const save=document.querySelector('#save-visit');
 const money=n=>n.toLocaleString('en-US')+' د.ع';
 function update(){
  const chosen=boxes.filter(x=>x.checked);
  document.querySelector('#person').textContent=patient.selectedOptions[0].textContent;
  document.querySelector('#basket').replaceChildren(...chosen.map(x=>{
   const b=document.createElement('button');
   b.type='button';b.textContent=x.dataset.code+' · '+money(+x.dataset.price)+' ×';
   b.setAttribute('aria-label','إزالة '+x.dataset.code);
   b.onclick=()=>{x.checked=false;update();};return b;
  }));
  document.querySelector('#sum').textContent=money(chosen.reduce((n,x)=>n+Number(x.dataset.price),0));
  save.disabled=!patient.value||!chosen.length;
 }
 visit.onchange=update;update();
 document.querySelector('#lookup').oninput=e=>{
  for(const x of boxes)x.parentElement.hidden=!normalize(x.parentElement.textContent).includes(normalize(e.target.value));
  document.querySelector('#no-test').hidden=boxes.some(x=>!x.parentElement.hidden);
 };
 visit.onsubmit=()=>{save.disabled=true;};
}
for(const b of document.querySelectorAll('.cancel'))b.onclick=()=>confirm('تأكيد إلغاء الطلب؟ سيبقى محفوظاً في السجل.');
for(const b of document.querySelectorAll('.print'))b.onclick=()=>{
 const slip=b.closest('details').querySelector('.slip').cloneNode(true);
 slip.id='printed';document.querySelector('#printed')?.remove();document.body.append(slip);
 window.print();
};
window.addEventListener('afterprint',()=>document.querySelector('#printed')?.remove());
for(const b of document.querySelectorAll('[data-visit]'))b.onclick=()=>{
 if(!visit){location.hash='catalog';return;}
 const field=visit.elements.namedItem('scenario');
 if(visit.querySelector(':checked[type=checkbox]') && !confirm('تغيير الملف ومسح الاختيارات السابقة؟'))return;
 visit.reset();field.value=b.dataset.visit;
 document.querySelector('#lookup').dispatchEvent(new Event('input'));
 field.dispatchEvent(new Event('change',{bubbles:true}));location.hash='desk';
};
for(const a of document.querySelectorAll('[data-open]'))a.onclick=e=>{
 e.preventDefault();
 document.querySelector('#queue [aria-pressed=true]')?.click();
 const search=document.querySelector('#queue input[type=search]');
 search.value=a.dataset.open;search.dispatchEvent(new Event('input'));
 const row=document.querySelector('[data-order="'+a.dataset.open+'"]');
 row.open=true;location.hash='queue';
};
