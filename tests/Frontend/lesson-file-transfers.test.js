const assert = require('node:assert/strict');
const vm = require('node:vm');
const fs = require('node:fs');
class Element {
    constructor() { this.dataset={}; this.children=[]; this.events={}; }
    append(child) { this.children.push(child); }
    replaceChildren(...children) { this.children=children; }
    setAttribute(k,v) { this[k]=v; }
    addEventListener(key,f) { this.events[key]=f; }
    dispatchEvent(e) { this.events[e.type]?.(); }
    setCustomValidity(v) { this.validationMessage=v; }
}
const input=new Element(), drop=new Element(), panel=new Element(), windowStub=new Element();
let list, sent=[], released=[];
input.files=[];
input.form={elements:{name_addition:{value:'fixture'}}};
input.dataset.maxFileBytes=100000;
input.closest=s=>s==='.drop-container'?drop:{after:el=>list=el};
drop.querySelector=()=>new Element();
panel.dataset.formats='txt';
class Xhr {
    constructor() { this.upload={}; }
    open() {}
    setRequestHeader() {}
    send(body) {
        const name=body.file.name;
        sent.push(name);
        this.status=name.startsWith('bad')?422:name==='offline.txt'&&sent.filter(n=>n===name).length===1?0:200;
        this.response=this.status===200?{key:name}:{errors:{attachments:['invalid']}};
        this.onloadend();
    }
}
vm.runInNewContext(fs.readFileSync('public/teachers_2/assets/js/lesson-file-transfers.js','utf8'),{
    document:{createElement:()=>new Element()},window:windowStub,performance,crypto:require('node:crypto'),
    XMLHttpRequest:Xhr,URL,Event:class {constructor(type){this.type=type;}},
    DataTransfer:class {constructor(){this.files=[];this.items={add:f=>this.files.push(f)};}},
    FormData:class {set(){} append(k,f){this.file=f;}},
    fetch:async (url,options)=>released.push(JSON.parse(options.body).name)
});
const files=windowStub.lessonFileTransfers(input,panel,'fixture');
input.addEventListener('lc-remove',()=>{input.disabled=false;});
function select(...names) {
    input.files=names.map(name=>({name,size:42,lastModified:1}));
    input.dispatchEvent({type:'change'});
}
const buttons=index=>list.children[index+1].children[2].children;
const remove=index=>buttons(index)[1].onclick();
(async()=>{
    select('invalid.exe');
    assert.ok(files.rejected());
    remove(0);
    assert.equal(files.selected().length,0);
    select('a.txt');
    select();
    select('a.txt','b.txt');
    assert.equal(files.selected().length,2);
    input.files=[{name:'a.txt',size:45,lastModified:1}];
    input.dispatchEvent({type:'change'});
    assert.equal(files.selected().length,3);
    input.dataset.maxTotalBytes=100;
    input.dataset.totalError='total';
    input.dispatchEvent({type:'lessonlimits'});
    assert.equal(input.validationMessage,'total');
    delete input.dataset.maxTotalBytes;
    files.clear();
    select('one.txt','bad1.txt','bad2.txt','two.txt');
    assert.equal(sent.length,0);
    input.disabled=true;
    const send=only=>files.send('operation',()=>{},send,only);
    assert.equal(await send(),false);
    files.lock(true);
    assert.ok(buttons(1)[0].hidden && !buttons(1)[1].disabled);
    remove(1);
    assert.ok(files.rejected());
    remove(1);
    assert.equal(files.rejected(),false);
    assert.equal(await send(),true);
    assert.equal(sent.length,4);
    assert.deepEqual(Array.from(files.tickets(),t=>t.name),['one.txt','two.txt']);
    assert.deepEqual(released,['bad1.txt','bad2.txt']);
    select('offline.txt');
    assert.equal(await send(),false);
    files.lock(true);
    assert.ok(!buttons(2)[0].hidden);
    assert.equal(await buttons(2)[0].onclick(),true);
    assert.deepEqual(sent.slice(4),['offline.txt','offline.txt']);
    console.log('PASS: early rejection, explicit removal, ticket preservation and transient retry.');
})().catch(e=>{console.error(e);process.exitCode=1;});
