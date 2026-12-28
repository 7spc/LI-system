// Offline interaction checks with DOM test doubles. No server, credentials or external packages.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
const script = name => fs.readFileSync(__dirname+'/../backend/public/identity/'+name+'.js','utf8');
const item = () => ({focus(){},append(...a){this.children.push(...a)},replaceChildren(){this.children=[]},children:[]});
const steps = Array.from({length:5},()=>({elements:[],querySelector:item}));
const fields = ['bronze','silver','gold','platinum','diamond'].map((value,i)=>({
    type:'radio',value,dataset:{name:value,revision:'3',monthly:'30 USD',yearly:'300 USD',staff:'6',deputies:'1',priority:'3',branches:'0',flags:'AI',slots:[150,350,750,1500,3000][i]},labels:[{textContent:String([150,350,750,1500,3000][i])}]
}));
const handlers = {};
const ui = {'#apply':{querySelectorAll:q=>q==='fieldset'?steps:q==='input,select'?fields:[],
    addEventListener:(name,fn)=>handlers[name]=fn},'#next':item(),'#back':item(),'#summary':item(),'#counter':item()};
for (const id of ['plan-revision','plan-staff','plan-flags','plan-price','term','plan-title','plan-capacity','plan-daily','plan-period']) ui['#'+id]=item();
Object.defineProperty(ui,'input[name=tier]:checked',{get:()=>fields.find(f=>f.checked)});
vm.runInNewContext(script('apply'),{window:{liText39:s=>s,liPlans39(){},addEventListener(){}},document:{documentElement:{lang:'ar'},querySelector:q=>ui[q],createElement:item}});
const forward=ui['#next'].onclick;
steps[0].elements=[{reportValidity:()=>false}];
forward();
assert.equal(steps[0].hidden,false);
steps[0].elements=[];
forward();forward();forward();
for(const field of fields){
    field.checked=true;
    handlers.change({target:{name:'tier'}});
    assert.ok(ui['#plan-title'].textContent.includes(field.value));
    assert.ok(ui['#plan-capacity'].textContent.includes(field.dataset.slots.toLocaleString('en-US')));
    ui['#term'].value='yearly';
    handlers.change({target:{name:'term'}});
    assert.equal(ui['#plan-price'].textContent,'300 USD');
    assert.ok(ui['#plan-period'].textContent.includes((field.dataset.slots*12).toLocaleString('en-US')));
    ui['#term'].value='monthly';
    handlers.change({target:{name:'term'}});
    assert.equal(ui['#plan-price'].textContent,'30 USD');
    assert.equal(ui['#plan-revision'].value,'3');
    assert.match(ui['#plan-period'].textContent,/شهر واحد/);
    forward();
    assert.equal(ui['#summary'].children.length,2);
    assert.ok(ui['#summary'].children[1].textContent.includes('30 USD'));
    assert.equal(ui['#next'].hidden,true);
    ui['#back'].onclick();field.checked=false;
}
let stopped=false;
handlers.submit({preventDefault(){stopped=true}});
assert.ok(stopped);
const title={dataset:{en:'Laboratories'},textContent:'المختبرات'};
const doc={documentElement:{lang:'ar'},querySelector:()=>({addEventListener:(n,fn)=>handlers[n]=fn}),querySelectorAll:()=>[title]};
vm.runInNewContext(script('portal'),{document:doc});
handlers.click();assert.equal(title.textContent,'Laboratories');assert.equal(doc.documentElement.dir,'ltr');
handlers.click();assert.equal(title.textContent,'المختبرات');assert.equal(doc.documentElement.dir,'rtl');
const status = {scrollIntoView(){}};
ui['#send-status'] = status;
const submit = {};
ui['#apply'].querySelector = () => submit;
const sandbox = {window:{liText39:s=>s,liPlans39(){},addEventListener(){}},document:{documentElement:{lang:'ar'},querySelector:q=>ui[q],createElement:item},FormData:class {},AbortSignal,
    fetch:async()=>({status:422})};
vm.runInNewContext(script('apply'),sandbox);
(async()=>{
    for (let i=0;i<4;i++) ui['#next'].onclick();
    await handlers.submit({preventDefault(){}});
    assert.match(status.textContent,/السابق/);
    assert.equal(submit.disabled,false);
    assert.equal(ui['#back'].disabled,false);
    console.log('PASS validation, five plan summaries, back, early submit, Arabic/English and 422 retry');
})().catch(error=>{console.error(error);process.exitCode=1;});
