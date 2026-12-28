'use strict';
const assert=require('node:assert/strict');
const fs=require('node:fs');
const vm=require('node:vm');
const tree=require('../backend/resources/iraq.json');
const source=fs.readFileSync(__dirname+'/../backend/public/identity/apply.js','utf8');
function control(){
 return {value:'',validity:{},addEventListener(type,fn){this[type]=fn;},
  replaceChildren(...options){this.options=options;this.value=options[0].value;},
  removeAttribute(name){delete this[name];},setCustomValidity(message){this.error=message;}};
}
const nodes=Object.fromEntries(['governorate','district','subdistrict','location','show-point'].map(k=>['#'+k,control()]));
const form=control();
const ctx={window:{liText39:s=>s},document:{querySelector:q=>nodes[q]},Option:class {constructor(label,value){this.value=value;}},form,queueMicrotask};
vm.runInNewContext(source.slice(source.indexOf('function bindDirectory'),source.indexOf('const directory =')),ctx);
ctx.bindDirectory({dataset:{tree:JSON.stringify(tree)}});
const g=nodes['#governorate'],d=nodes['#district'],a=nodes['#subdistrict'];
assert.equal(g.options.length,20);
assert.ok(d.disabled && a.disabled);
let paths=0;
for (const [name,districts] of Object.entries(tree)) {
 g.value=name;g.change();assert.ok(a.disabled && !d.value);
 for(const [district,children] of Object.entries(districts)) {
  d.value=district;d.change();
  assert.deepEqual(a.options.slice(1).map(o=>o.value),children);
  paths+=children.length;
 }
}
assert.equal(paths,440);
const point=nodes['#location'],link=nodes['#show-point'];
point.value='33.42, 43.30';point.input();
assert.ok(link.href.startsWith('https://www.openstreetmap.org/'));
point.value='1,1';point.input();assert.ok(link.hidden && !link.href && point.error);
console.log('PASS 440 source selections, parent changes and coordinate preview');
