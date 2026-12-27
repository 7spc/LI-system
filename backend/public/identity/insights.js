'use strict';
const el=id=>document.getElementById(id);
const scale=el('scale'), when=el('when'), form=el('period');
form.hidden=false;
scale.onchange=()=>{
 when.type=scale.value;
 when.value=when.dataset.today.slice(0,{number:4,date:10,month:7}[scale.value]);
 if(scale.value==='number'){when.min=2000;when.max=2099;}
 else {when.removeAttribute('min');when.removeAttribute('max');}
};
form.onsubmit=e=>{
 e.preventDefault();
 const url=new URL(location.href);
 url.searchParams.set('stock','insights-'+when.value);
 location.assign(url);
};
el('print').onclick=()=>window.print();
const bars=[...document.querySelectorAll('.chart button')],metric=el('metric');
function showPoint(bar){
 for(const b of bars)b.classList.toggle('selected',bar===b);
 el('point').textContent=bar.getAttribute('aria-label');
}
for(const bar of bars)for(const event of ['click','focus','mouseenter'])bar.addEventListener(event,()=>showPoint(bar));
metric.onchange=()=>{
 const values=bars.map(b=>Number(b.dataset[metric.value]));
 const peak=Math.max(...values);
 bars.forEach((b,i)=>{
  const p=b.querySelector('progress');
  p.max=peak||1;p.value=values[i];
 });
 showPoint(bars[values.indexOf(peak)]);
};
metric.onchange();
