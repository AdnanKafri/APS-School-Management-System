'use strict';
const assert = require('assert');
const fs = require('fs');
const vm = require('vm');
const path = require('path');
const crypto = require('crypto').webcrypto;
const sourcePath = path.resolve(__dirname, '../../public/assets/admin/js/global-grade-visibility.js');
const {uuid, payload} = require(sourcePath);
const state = (enabled = false, revision = 1) => ({mode: 'database', mutable: true, available: true,
    stored: {enabled, revision}, effective: enabled, emergency_denied: false, actor_name: '<actor>', time_label: '2026/11/28 10:00:00'});
const ids = new Set(Array.from({length: 1000}, () => uuid(crypto)));
assert.equal(ids.size, 1000);
for (const id of ids) assert.match(id, /^[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/);
assert.deepEqual(payload(state(), 'op'), {enabled:true,expected_revision:1,operation_id:'op',confirmed:true});
assert.throws(() => payload({mutable:false}, 'op'));
assert.throws(() => uuid(null));
class Element {
    constructor() { this.handlers = {}; this.dataset = {}; this.disabled = false; this.hidden = false; this.textContent = ''; this.attributes = {}; }
    addEventListener(name, callback) { this.handlers[name] = callback; }
    setAttribute(name, value) { this.attributes[name] = value; }
    fire(name) { return this.handlers[name]({preventDefault() {}}); }
}
function fixture(initial = state()) {
    const names = ['control','labels','initial','switch','refresh','confirm','cancel','stored','switch-state','effective','actor','time','mode','emergency','feedback','error','modal','form','confirm-text'];
    const elements = Object.fromEntries(names.map(name => ['ggv-'+name,new Element()]));
    const labels = Object.fromEntries(['on','off','unknown','inactive','unavailable','emergency','confirm','cancel','confirm_on','confirm_off','saving','validation','session_expired','uncertain','retry','refresh','refresh_failed','interaction_error'].map(key => [key,key]));
    elements['ggv-labels'].textContent = JSON.stringify(labels);
    elements['ggv-initial'].textContent = JSON.stringify(initial);
    elements['ggv-control'].dataset = {updateUrl:'/global',statusUrl:'/global/status'};
    elements['ggv-form'].querySelector = () => ({value:'csrf'});
    const requests = [], replies = [], modals = [];
    const jq = () => ({modal(mode) { modals.push(mode); }}); jq.fn = {modal() {}};
    const context = {document:{getElementById:id=>elements[id]}, window:{crypto,jQuery:jq,AbortController,setTimeout:()=>1,clearTimeout(){}},
        Uint8Array, fetch:async(url,options)=>{requests.push({url,options}); return replies.shift()(url,options);}};
    vm.runInNewContext(fs.readFileSync(sourcePath,'utf8'),context);
    return {elements,requests,replies,modals};
}
const reply = (status, data) => () => ({ok:status>=200&&status<300,status,json:async()=>data});
async function run() {
    let f = fixture({mode:'legacy',mutable:false,stored:null,effective:false,emergency_denied:true});
    assert(f.elements['ggv-switch'].disabled);
    f.elements['ggv-switch'].fire('click'); assert.equal(f.modals.length,0);
    f = fixture(); f.elements['ggv-switch'].fire('click');
    assert.deepEqual(f.modals,['show']); assert.equal(f.elements['ggv-confirm-text'].textContent,'confirm_on');
    assert.equal(f.requests.length,0,'Opening confirmation never mutates');
    let finish;
    f.replies.push(() => new Promise(resolve=>{finish=resolve;}));
    const work = f.elements['ggv-form'].fire('submit');
    await f.elements['ggv-form'].fire('submit'); assert.equal(f.requests.length,1,'Double submit blocked');
    assert(f.elements['ggv-cancel'].disabled);
    const body = JSON.parse(f.requests[0].options.body);
    assert.equal(body.enabled,true); assert.equal(body.confirmed,true); assert.equal(body.expected_revision,1);
    assert.equal(f.requests[0].options.headers['X-CSRF-TOKEN'],'csrf');
    const denied = {...state(true,2),effective:false,emergency_denied:true};
    finish({ok:true,status:200,json:async()=>({status:denied,message:'saved but emergency denied'})}); await work;
    assert.equal(f.elements['ggv-effective'].textContent,'off'); assert.equal(f.elements['ggv-stored'].textContent,'on');
    assert(!f.elements['ggv-emergency'].hidden); assert.equal(f.modals.at(-1),'hide');
    assert.equal(f.elements['ggv-switch'].attributes['aria-checked'],'true');
    assert.equal(f.elements['ggv-actor'].textContent,'<actor>','Actor uses textContent, not HTML');
    f.elements['ggv-switch'].fire('click'); assert.equal(f.elements['ggv-confirm-text'].textContent,'confirm_off');

    f = fixture(); f.elements['ggv-switch'].fire('click');
    f.replies.push(()=>{throw new Error('Response lost after possible commit');});
    await f.elements['ggv-form'].fire('submit');
    const first = f.requests[0].options.body;
    assert.equal(f.elements['ggv-confirm'].textContent,'retry');
    f.replies.push(reply(200,{status:state(true,2),message:'replayed',replayed:true}));
    await f.elements['ggv-form'].fire('submit');
    assert.equal(f.requests[1].options.body,first,'Uncertain retry preserves exact UUID and revision');
    assert.equal(f.elements['ggv-feedback'].textContent,'replayed');

    f = fixture(); f.elements['ggv-switch'].fire('click');
    f.replies.push(reply(409,{message:'conflict',errors:{revision:['stale']}}));
    await f.elements['ggv-form'].fire('submit');
    assert(f.elements['ggv-confirm'].disabled); assert.match(f.elements['ggv-error'].textContent,/stale/);
    f.replies.push(reply(200,{status:state(true,3)}));
    await f.elements['ggv-cancel'].fire('click');
    assert.equal(f.requests[1].url,'/global/status'); assert.equal(f.modals.at(-1),'hide');
    assert(!f.elements['ggv-switch'].disabled);

    f = fixture(); f.elements['ggv-switch'].fire('click');
    f.replies.push(()=>{throw new Error('uncertain');}); await f.elements['ggv-form'].fire('submit');
    f.replies.push(reply(503,{status:{mode:'database',stored:null,available:false,mutable:false,effective:false}}));
    await f.elements['ggv-cancel'].fire('click');
    assert(f.elements['ggv-switch'].disabled); assert(f.elements['ggv-confirm'].disabled);
    assert.equal(f.elements['ggv-effective'].textContent,'off'); assert.equal(f.modals.at(-1),'show');
    assert.equal(f.requests.length,2,'Uncertain cancellation refreshes rather than dropping operation silently');
    f.replies.push(reply(200,{status:state(true,2)})); await f.elements['ggv-cancel'].fire('click');
    assert.equal(f.modals.at(-1),'hide');

    f = fixture(); f.elements['ggv-switch'].fire('click'); f.elements['ggv-cancel'].fire('click');
    assert.equal(f.requests.length,0,'Plain cancel never writes'); assert.equal(f.modals.at(-1),'hide');
    f = fixture(state(true,2)); f.replies.push(()=>{throw new Error('offline');});
    await f.elements['ggv-refresh'].fire('click');
    assert.equal(f.elements['ggv-effective'].textContent,'unknown'); assert(f.elements['ggv-switch'].disabled);
    assert.equal(f.elements['ggv-feedback'].textContent,'refresh_failed','Network failure must not claim actual grades are blocked');
    for (const code of [403,419,422]) {
        f = fixture(); f.elements['ggv-switch'].fire('click'); f.replies.push(reply(code,{message:'denied'}));
        await f.elements['ggv-form'].fire('submit'); assert(f.elements['ggv-confirm'].disabled);
    }
    f = fixture(); f.elements['ggv-switch'].fire('click');
    f.replies.push(reply(503,{committed:true,message:'Saved; current state unavailable',status:{...state(),stored:null,mutable:false,available:false,effective:false}}));
    await f.elements['ggv-form'].fire('submit');
    assert.equal(f.modals.at(-1),'hide'); assert(f.elements['ggv-switch'].disabled);
    assert.equal(f.elements['ggv-feedback'].textContent,'Saved; current state unavailable');
    const css = fs.readFileSync(path.resolve(__dirname,'../../public/assets/admin/css/global-grade-visibility.css'),'utf8');
    assert.match(css,/grid-template-columns:\s*repeat\(3, minmax\(0, 1fr\)\)/);
    assert.match(css,/@media \(max-width: 575px\)/);
    assert.match(css,/grid-template-columns:\s*minmax\(0, 1fr\)/);
    assert.match(css,/overflow-wrap:\s*anywhere/);
    assert(!/overflow\s*:\s*hidden|position\s*:\s*absolute|margin[^;]*-\d/.test(css),'No clipping/offset workaround');
    console.log('Global grade UI: UUID, confirmation, emergency, retries, conflicts, CSRF, refresh and independence passed.');
}
run().catch(error=>{console.error(error);process.exitCode=1;});
