const vm = require('node:vm');
const assert = require('node:assert/strict');
const source = require('node:fs').readFileSync(__dirname+'/../backend/public/identity/apply.js','utf8');
const plan = (value,revision,checked=false)=>({value,checked,dataset:{name:value,revision,slots:150,monthly:'30 USD',yearly:'300 USD',staff:3,deputies:0,priority:1,branches:0}});
const group = (...inputs)=>({inputs,querySelectorAll(){return this.inputs}});
const options = Object.assign(group(plan('gold','1',true)),{
    isConnected:true,querySelector(){return this.inputs.find(i=>i.checked)},
    contains(){return false},replaceChildren(g){this.inputs=g.inputs}
});
let incoming;
const consent={checked:true};
const steps = Array.from({length:5},()=>({querySelector(){return {focus(){}}}}));
const nodes={'#apply':{querySelectorAll:q=>q==='fieldset'?steps:[],querySelector:()=>consent,addEventListener(){}},
 '#plan-options':options,'#plan-change':{dataset:{}},'#term':{value:'monthly'}};
const document={hidden:false,querySelector:q=>q==='input[name=tier]:checked'?options.querySelector():nodes[q]??={},addEventListener(){}};
const sandbox={document,window:{addEventListener(){}},setInterval(){},AbortSignal,
    DOMParser:class {parseFromString(){return {querySelector:()=>incoming}}},
    fetch: async()=>({ok:true,text:async()=>''})};
vm.runInNewContext(source,sandbox);
(async()=>{
    sandbox.show(2);
    incoming=group(plan('gold','1'),plan('silver','1'));
    await sandbox.refreshPlans();
    assert.equal(options.querySelector().value,'gold');
    assert.equal(nodes['#plan-revision'].value,'1');
    assert.ok(consent.checked);
    incoming=group(plan('gold','2'));
    await sandbox.refreshPlans();
    assert.equal(options.querySelector(),undefined);
    assert.equal(nodes['#plan-revision'].value,'');
    assert.equal(consent.checked,false);
    options.inputs[0].checked=true;
    sandbox.updatePlan();
    assert.equal(nodes['#plan-revision'].value,'2');
    incoming=group(plan('silver','1'));
    await sandbox.refreshPlans();
    assert.equal(options.querySelector(),undefined);
    console.log('PASS added, revised and archived options, preserved selection, consent reset');
})().catch(e=>{console.error(e);process.exitCode=1});
