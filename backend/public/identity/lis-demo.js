'use strict';
const normalize = text => text.toLowerCase().trim().replace(/[أإآ]/g,'ا')
    .replace(/[٠-٩]/g, n => String('٠١٢٣٤٥٦٧٨٩'.indexOf(n)));
for (const panel of document.querySelectorAll('#registry, #catalog, #queue, #samples')) {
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
 const money=n=>n.toLocaleString('en-US')+(document.documentElement.lang==='en'?' IQD':' د.ع');
 function update(){
  const chosen=boxes.filter(x=>x.checked);
  document.querySelector('#person').textContent=patient.selectedOptions[0].textContent;
  document.querySelector('#basket').replaceChildren(...chosen.map(x=>{
   const b=document.createElement('button');
   b.type='button';b.textContent=x.dataset.code+' · '+money(+x.dataset.price)+' ×';
   b.setAttribute('aria-label',(document.documentElement.lang==='en'?'Remove ':'إزالة ')+x.dataset.code);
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
for(const b of document.querySelectorAll('.cancel'))b.onclick=()=>confirm((document.documentElement.lang==='en'?'Confirm this action? The event will remain on record.':'تأكيد الإجراء؟ ستبقى الحركة محفوظة في السجل.'));
for(const b of document.querySelectorAll('.print'))b.onclick=()=>{
 const slip=b.closest('details').querySelector('.slip').cloneNode(true);
 slip.id='printed';document.querySelector('#printed')?.remove();document.body.append(slip);
 window.print();
};
window.addEventListener('afterprint',()=>document.querySelector('#printed')?.remove());
for(const b of document.querySelectorAll('[data-visit]'))b.onclick=()=>{
 if(!visit){location.hash='catalog';return;}
 const field=visit.elements.namedItem('scenario');
 if(visit.querySelector(':checked[type=checkbox]') && !confirm((document.documentElement.lang==='en'?'Change the file and clear earlier selections?':'تغيير الملف ومسح الاختيارات السابقة؟')))return;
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
// Code 39 digit symbols, start/stop and ten-module quiet zones.
const widths=['111221211','211211112','112211112','212211111','111221112',
              '211221111','112221111','111211212','211211211','112211211'];
for(const label of document.querySelectorAll('[data-barcode]')){
 const svg=document.createElementNS('http://www.w3.org/2000/svg','svg');
 let x=10, path='';
 for(const digit of '*'+label.dataset.barcode+'*'){
  const pattern=digit==='*'?'121121211':widths[Number(digit)];
  [...pattern].forEach((w,i)=>{
   if(i%2===0)path+='M'+x+' 0h'+w+'v42h-'+w+'z';
   x+=Number(w);
  });
  x++;
 }
 svg.setAttribute('viewBox','0 0 '+(x+9)+' 42');
 svg.setAttribute('aria-hidden','true');
 const bars=document.createElementNS(svg.namespaceURI,'path');
 bars.setAttribute('d',path);bars.setAttribute('fill','black');
 svg.append(bars);label.querySelector('bdi').before(svg);
}
for(const button of document.querySelectorAll('.labelprint')){
 button.onclick=()=>{
  const sticker=button.closest('.spec').querySelector('.sticker').cloneNode(true);
  document.querySelector('#printed')?.remove();
  sticker.id='printed';document.body.append(sticker);window.print();
 };
 button.closest('.spec').scrollIntoView({block:'center'});
}
