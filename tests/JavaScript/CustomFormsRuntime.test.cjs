const {test} = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');

function formRuntime({preview=false, fields=[['name',1],['mobile',1],['details',2]]}={}) {
    const buttons = Object.fromEntries(['back','next','submit'].map(k=>[k,{hidden:false,disabled:false}]));
    const summary={textContent:''}, success={textContent:'',hidden:true}, progress={textContent:''}, messages=[], requests=[];
    const form={action:'https://crm.example/api/custom-forms/test/submissions',elements:{idempotency_key:{}},listeners:{},hidden:false,addEventListener(k,f){this.listeners[k]=f;}};
    const values={name:'Test Person',mobile:'919999999999',details:'Interested'};
    const nodes=fields.map(([key,step,condition,value])=>{
        const input={disabled:false,reportValidity:()=>true}, error={textContent:''};
        return {dataset:{key,step:String(step),condition:condition||'',value:value||''},hidden:false,input,error,querySelector:q=>q==='[data-error]'?error:null,querySelectorAll:()=>[input]};
    });
    const root={dataset:{uuid:'test',parent:'https://host.example',preview:preview?'1':'0'},getBoundingClientRect:()=>({height:384}),querySelector(q){return q==='form'?form:q==='.lp-summary'?summary:q==='.lp-success'?success:q==='.lp-progress'?progress:buttons[q.replace('.lp-','')];},querySelectorAll(q){return q==='[data-key]'?nodes:q==='button'?Object.values(buttons):[summary,...nodes.map(n=>n.error)];}};
    class FormData { constructor(){this.entries=new Map(nodes.filter(n=>!n.input.disabled).map(n=>[`answers[${n.dataset.key}]`,values[n.dataset.key]]));} [Symbol.iterator](){return this.entries[Symbol.iterator]();}set(k,v){this.entries.set(k,v);} }
    const parent={postMessage:(...args)=>messages.push(args)}, context={document:{querySelectorAll:()=>[root],referrer:'https://host.example/form'},window:{parent,location:{href:'https://crm.example/forms/test',assign:()=>{}}},crypto:{randomUUID:()=> 'a43e6bd0-fd7a-42a3-a435-44fa0811bf32'},FormData,fetch:async(url,request)=>{requests.push({url,request});return {ok:true,json:async()=>({message:'Received',redirect:''})};}};
    vm.runInNewContext(fs.readFileSync('public/custom-forms.js','utf8'),context);
    return {buttons,form,nodes,summary,success,progress,messages,requests,values};
}
test('multi-step navigation validates the current step and retains values',()=>{
    const r=formRuntime();assert.equal(r.nodes[2].hidden,true);assert.equal(r.buttons.submit.hidden,true);
    r.nodes[0].input.reportValidity=()=>false;r.buttons.next.onclick();assert.equal(r.progress.textContent,'Step 1 of 2');
    r.nodes[0].input.reportValidity=()=>true;r.buttons.next.onclick();assert.equal(r.nodes[2].hidden,false);assert.equal(r.buttons.submit.hidden,false);assert.equal(r.buttons.back.hidden,false);
    r.buttons.back.onclick();assert.equal(r.progress.textContent,'Step 1 of 2');assert.equal(r.values.name,'Test Person');
});
test('conditional fields are disabled and hidden when their controlling answer does not match',()=>{
    const r=formRuntime({fields:[['name',1],['mobile',1],['details',1,'name','Other Person']]});
    assert.equal(r.nodes[2].hidden,true);assert.equal(r.nodes[2].input.disabled,true);
    r.values.name='Other Person';r.form.listeners.change();assert.equal(r.nodes[2].hidden,false);assert.equal(r.nodes[2].input.disabled,false);
});
test('preview never submits to the public endpoint',async()=>{
    const r=formRuntime({preview:true});await r.form.listeners.submit({preventDefault(){}});assert.equal(r.requests.length,0);assert.match(r.summary.textContent,/Preview only/);
});
test('submit uses a single idempotency key and prevents duplicate simultaneous requests',async()=>{
    const r=formRuntime();r.buttons.next.onclick();
    const first=r.form.listeners.submit({preventDefault(){}});const second=r.form.listeners.submit({preventDefault(){}});await Promise.all([first,second]);
    assert.equal(r.requests.length,1);assert.equal(r.form.hidden,true);assert.equal(r.success.textContent,'Received');assert.equal(r.form.elements.idempotency_key.value,'a43e6bd0-fd7a-42a3-a435-44fa0811bf32');
});
test('height messages use content height so resizing the iframe does not cause a growth loop',()=>{
    const r=formRuntime();assert.equal(r.messages[0][0].height,384);assert.equal(r.messages[0][1],'https://host.example');r.form.listeners.change();assert.equal(r.messages.at(-1)[0].height,384);
});
test('embed isolates its CSS and accepts height messages only from its own iframe and CRM origin',()=>{
    let listener, inserted;const target={appendChild:f=>inserted=f}, script={src:'https://crm.example/embed.js',dataset:{formId:'a43e6bd0-fd7a-42a3-a435-44fa0811bf32',target:'form-slot'}};
    vm.runInNewContext(fs.readFileSync('public/embed.js','utf8'),{URL,document:{currentScript:script,createElement:()=>({style:{},contentWindow:{}}),getElementById:id=>{assert.equal(id,'form-slot');return target;}},window:{addEventListener:(type,fn)=>listener=fn}});
    assert.match(inserted.src,/\/forms\/a43e6bd0/);const data={type:'lead-panther:height',uuid:script.dataset.formId,height:500};
    listener({origin:'https://wrong.example',source:inserted.contentWindow,data});assert.equal(inserted.style.height,undefined);
    listener({origin:'https://crm.example',source:{},data});assert.equal(inserted.style.height,undefined);
    listener({origin:'https://crm.example',source:inserted.contentWindow,data});assert.equal(inserted.style.height,'508px');
    listener({origin:'https://crm.example',source:inserted.contentWindow,data:{...data,height:1e10}});assert.equal(inserted.style.height,'20000px');
});
