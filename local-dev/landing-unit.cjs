const assert=require('node:assert/strict'),vm=require('node:vm'),fs=require('node:fs');
function element(tagName='div',dataset={}){
    const handlers={};
    return {tagName,dataset,children:[],attributes:{},classList:{toggle(){},remove(){}},
        append(...a){this.children.push(...a)},replaceChildren(...a){this.children=a},
        addEventListener(name,fn){(handlers[name]??=[]).push(fn)},
        emit(name){for(const fn of handlers[name]||[])fn()},
        setAttribute(k,v){this.attributes[k]=v}};
}
const items=Object.fromEntries(['strand','language','links','menu','helix','motion','matrix','screen'].map(k=>[k,element()]));
const amount=element(),choose=element();
const card=element('article',{key:'gold',ar:'ذهبي',english:'Gold',monthly:'50 USD',yearly:'500 USD',slots:'750',staff:'12',deputies:'2',priority:'3',branches:'0',flags:'ai,home',extra:''});
card.querySelector=q=>q==='.price'?amount:choose;
const terms=['monthly','yearly'].map(term=>element('button',{term}));
const tabs=[0,1,2].map(page=>element('button',{page:String(page)}));
const groups={'.offer':[card],'[data-term]':terms,'[data-page]':tabs};
const doc={documentElement:{lang:'ar'},body:element(),createElement:element,createElementNS:(ns,t)=>element(t),
    addEventListener(){},getElementById:k=>items[k],querySelector:q=>items[q.slice(1)],querySelectorAll:q=>groups[q]||[]};
vm.runInNewContext(fs.readFileSync(__dirname+'/../backend/public/identity/portal.js','utf8'),
    {document:doc,window:{},requestAnimationFrame:()=>1,cancelAnimationFrame(){},matchMedia:()=>({matches:true,addEventListener(){}})});
assert.equal(items.helix.children.length,80);
assert.equal(items.matrix.children[1].children.length,20);
assert.equal(amount.textContent,'50 USD');
terms[1].onclick();
assert.equal(amount.textContent,'500 USD');
assert.equal(choose.href,'/registration/laboratory?tier=gold&term=yearly');
tabs[2].onclick();
assert.equal(items.screen.children[0].textContent,'نتائجي');
items.language.emit('click');
assert.equal(items.screen.children[0].textContent,'My results');
assert.equal(items.matrix.children[0].children[0].children[1].textContent,'Gold');
items.motion.onclick();
assert.equal(items.motion.attributes['aria-pressed'],'false');
console.log('PASS SVG geometry, motion control, plan matrix, term handoff, mobile tabs and language with DOM doubles');
