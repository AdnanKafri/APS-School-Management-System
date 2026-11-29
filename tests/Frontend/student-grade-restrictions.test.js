'use strict';
const assert = require('assert');
const fs = require('fs');
const vm = require('vm');
const path = require('path');
const crypto = require('crypto').webcrypto;
const sourcePath = path.resolve(__dirname, '../../public/assets/admin/js/student-grade-restrictions.js');
const {uuid, action} = require(sourcePath);
const row = (id, revision = '0') => ({value: String(id), dataset: {revision}});
const ids = new Set(Array.from({length: 1000}, () => uuid(crypto)));
assert.equal(ids.size, 1000);
ids.forEach(id => assert.match(id, /^[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/));
const snapshot = action([row(41), row(43, '4')], false, 'fixture-operation');
assert.deepEqual(snapshot.student_ids, [41, 43]);
assert.deepEqual(snapshot.expected_revisions, {41: '0', 43: '4'});
assert.equal(snapshot.restricted, false);
assert.equal(action(Array.from({length: 200}, (_, i) => row(i + 1)), true, 'op').student_ids.length, 200);
for (const rows of [[], [row(41),row(41)], [row(0)], [row(1,'NaN')], Array.from({length: 201}, (_, i) => row(i + 1))]) assert.throws(() => action(rows, true, 'op'));

class Element {
    constructor(value = '') { this.value = value; this.dataset = {}; this.handlers = {}; this.disabled = false; this.checked = false; this.options = []; }
    addEventListener(name, callback) { this.handlers[name] = callback; }
    fire(name) { return this.handlers[name]({preventDefault() {}}); }
    replaceChildren(...children) { this.options = children; this.value = ''; }
    add(option) { this.options.push(option); }
}
function fixture() {
    const keys = ['sgv-page','sgv-labels','sgv-select-visible','sgv-selected','sgv-feedback','sgv-confirm-modal','sgv-change-form','sgv-confirm','sgv-cancel','sgv-action-label','sgv-confirm-count','sgv-change-error','sgv-class','sgv-section','sgv-section-help','sgv-search','sgv-per-page'];
    const elements = Object.fromEntries(keys.map(key => [key, new Element()]));
    const rows = [row(41), row(42)].map(item => Object.assign(new Element(item.value), item));
    const bulk = [new Element(),new Element()]; bulk[0].dataset.restricted = '1'; bulk[1].dataset.restricted = '0';
    const labels = Object.fromEntries(['selected','block','unblock','invalid_batch','invalid_operation','confirm','cancel','saving','retry','uncertain','refresh','conflict','validation','unavailable','forbidden','session_expired','loading','all_sections','choose_class','no_sections','section_error'].map(key => [key, key]));
    labels.selected = 'selected :count';
    elements['sgv-labels'].textContent = JSON.stringify(labels);
    elements['sgv-page'].dataset = {updateUrl: '/fixture/post', sectionsUrl: '/fixture/sections'};
    elements['sgv-page'].querySelectorAll = selector => selector === '.sgv-student:not(:disabled)' ? rows : selector === '.sgv-bulk' ? bulk : [];
    elements['sgv-change-form'].querySelector = () => ({value: 'csrf-fixture'});
    const requests = [], replies = []; let shown = 0, reloads = 0;
    const jq = () => ({modal(mode) { if (mode === 'show') shown++; }}); jq.fn = {modal() {}};
    const context = {document: {getElementById: id => elements[id]}, window: {crypto, jQuery: jq, AbortController, setTimeout: () => 1, clearTimeout() {}, location: {reload() { reloads++; }}},
        AbortController, URLSearchParams, Uint8Array, Option: function(text, value) { this.text = text; this.value = value; },
        fetch: async (url, options) => { requests.push({url, options}); return replies.shift()(url, options); }};
    vm.runInNewContext(fs.readFileSync(sourcePath, 'utf8'), context);
    return {elements, rows, bulk, requests, replies, shown: () => shown, reloads: () => reloads};
}
async function run() {
    let f = fixture();
    assert(f.bulk[0].disabled);
    f.rows[0].checked = true; f.rows[0].fire('change'); assert(!f.bulk[0].disabled);
    f.bulk[0].fire('click'); assert.equal(f.shown(), 1);
    f.replies.push(() => { throw new Error('network lost after possible commit'); });
    await f.elements['sgv-change-form'].fire('submit');
    assert.equal(f.elements['sgv-confirm'].textContent, 'retry');
    const body = f.requests[0].options.body;
    assert.equal(f.requests[0].options.headers['X-CSRF-TOKEN'], 'csrf-fixture');
    f.rows[1].checked = true;
    f.replies.push(() => ({ok: true, json: async () => ({message: 'ok'})}));
    await f.elements['sgv-change-form'].fire('submit');
    assert.equal(f.requests[1].options.body, body, 'Retry retains exact IDs, revisions and operation UUID');
    assert.deepEqual(JSON.parse(body).student_ids, [41]); assert.equal(f.reloads(), 1);

    f = fixture(); f.elements['sgv-select-visible'].checked = true; f.elements['sgv-select-visible'].fire('change');
    assert.equal(f.elements['sgv-selected'].textContent, 'selected 2');
    f.bulk[1].fire('click');
    let finish;
    f.replies.push(() => new Promise(resolve => { finish = resolve; }));
    const pending = f.elements['sgv-change-form'].fire('submit');
    await f.elements['sgv-change-form'].fire('submit');
    assert.equal(f.requests.length, 1, 'Double click cannot send another request');
    finish({ok: false, status: 409, json: async () => ({message: 'conflict', errors: {revision: ['stale']}})});
    await pending;
    assert(f.elements['sgv-confirm'].disabled);
    assert.match(f.elements['sgv-change-error'].textContent, /stale/);
    f.elements['sgv-cancel'].fire('click'); assert.equal(f.reloads(), 1);

    f = fixture(); let oldResponse;
    f.rows[0].checked = true; f.rows[0].fire('change');
    f.replies.push(() => new Promise(resolve => { oldResponse = resolve; }));
    f.elements['sgv-class'].value = '2'; const first = f.elements['sgv-class'].fire('change');
    assert.equal(f.requests[0].url, '/fixture/sections?class_id=2', 'Year is resolved only by the server');
    assert(f.elements['sgv-section'].disabled);
    assert.equal(f.elements['sgv-selected'].textContent, 'selected 0', 'Changing a filter clears selection');
    f.replies.push(() => ({ok: true, json: async () => ({sections: [{id: 133, name: 'Section 3'}]})}));
    f.elements['sgv-class'].value = '3'; await f.elements['sgv-class'].fire('change');
    oldResponse({ok: true, json: async () => ({sections: [{id: 132, name: 'Stale section'}]})}); await first;
    assert.deepEqual(f.elements['sgv-section'].options.map(option => option.value), ['', '133']);
    f.replies.push(() => ({ok: true, json: async () => ({sections: []})}));
    f.elements['sgv-class'].value = '4'; await f.elements['sgv-class'].fire('change');
    assert(f.elements['sgv-section'].disabled); assert.equal(f.elements['sgv-section-help'].textContent, 'no_sections');
    console.log('PASS: UUIDs, explicit 200 limit, selection, confirmation, CSRF header, exact retry snapshot, double-click lock, conflict handling, refresh and dependent-section races.');
}
run().catch(error => { console.error(error); process.exitCode = 1; });
