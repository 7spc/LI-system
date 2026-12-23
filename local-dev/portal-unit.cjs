// Offline interaction checks with DOM test doubles. No server, credentials or external packages.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
const script = name => fs.readFileSync(__dirname+'/../backend/public/identity/'+name+'.js','utf8');
const item = () => ({focus(){},append(...a){this.children.push(...a)},replaceChildren(){this.children=[]},children:[]});
const steps = Array.from({length:5},()=>({elements:[],querySelector:item}));
const fields = ['bronze','silver','gold','platinum','diamond'].map((value,i)=>({
    type:'radio',value,labels:[{textContent:String([150,350,750,1500,3000][i])}]
}));
const handlers = {};
const ui = {'#apply':{querySelectorAll:q=>q==='fieldset'?steps:q==='input,select'?fields:[],
    addEventListener:(name,fn)=>handlers[name]=fn},'#next':item(),'#back':item(),'#summary':item(),'#counter':item()};
vm.runInNewContext(script('apply'),{document:{querySelector:q=>ui[q],createElement:item}});
const forward=ui['#next'].onclick;
steps[0].elements=[{reportValidity:()=>false}];
forward();
assert.equal(steps[0].hidden,false);
steps[0].elements=[];
forward();forward();forward();
for(const field of fields){
    field.checked=true;forward();
    assert.equal(ui['#summary'].children.length,2);
    assert.equal(ui['#summary'].children[1].textContent,field.labels[0].textContent);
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
const sandbox = {document:{querySelector:q=>ui[q],createElement:item},FormData:class {},AbortSignal,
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
