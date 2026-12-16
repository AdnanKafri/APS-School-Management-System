const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');

class Element {
    constructor(tag) { this.tag = tag; this.children = []; this.events = {}; this.attrs = {}; this.dataset = {}; }
    appendChild(child) { this.children.push(child); child.parentElement = this; }
    removeChild(child) { this.children.splice(this.children.indexOf(child), 1); }
    get firstChild() { return this.children[0]; }
    setAttribute(key, value) { this.attrs[key] = value; }
    addEventListener(key, callback) { this.events[key] = callback; }
    dispatchEvent(event) { if (this.events[event.type]) this.events[event.type](event); }
    focus() { this.focused = true; }
}
function fixture(transferAvailable = true, limited = false, standalone = false) {
    const group = new Element('div'), input = new Element('input'), field = new Element('div');
    const selectedCount = {}, form = {querySelector: () => selectedCount};
    field.dataset = {filesLabel: 'الملفات المحددة:', removeLabel: 'إزالة', reselectLabel: 'أعد الاختيار'};
    if (limited) Object.assign(input.dataset, {maxFiles:'5', maxFileBytes:String(10*1024*1024), maxTotalBytes:String(25*1024*1024), countError:'5 files maximum', fileError:'10 MiB', totalError:'25 MiB'});
    input.setCustomValidity = value => input.validationMessage = value;
    input.closest = selector => selector === 'form' ? form : standalone ? null : selector === '.Group' ? group : field;
    input.files = [];
    Object.defineProperty(input, 'value', {set(value) { assert.equal(value, ''); this.files = []; }});
    const listeners = {};
    class Transfer {
        constructor() { this.files = []; this.items = {add: item => this.files.push(item)}; }
    }
    vm.runInNewContext(fs.readFileSync('public/teachers_2/assets/js/lesson-upload-selection.js', 'utf8'), {
        document: {readyState: 'complete', querySelectorAll: () => [input], createElement: tag => new Element(tag)},
        window: {DataTransfer: transferAvailable ? Transfer : undefined, addEventListener: (key, callback) => listeners[key] = callback},
        Event: class { constructor(type) { this.type = type; } }
    });
    const preview = group.children[0], count = preview && preview.children[0], list = preview && preview.children[1];
    function select(names) { input.files = names.map(name => typeof name === 'string' ? {name, size: 1} : name); input.dispatchEvent({type: 'change'}); }
    return {input, group, preview, count, list, select, listeners, selectedCount};
}

const f = fixture();
assert.equal(f.preview.hidden, true);
const long = 'الملف العربي ' + 'long.name.with.dots.'.repeat(15) + '.bin.sha256sum';
f.select([long]);
assert.equal(f.preview.hidden, false);
assert.equal(f.count.textContent, 'الملفات المحددة: 1');
const details = f.list.children[0].children[0];
assert.equal(details.tag, 'details');
assert.equal(details.children[0].tag, 'summary');
assert.equal(details.children[0].children[0].textContent, long);
assert.equal(details.children[0].children[0].title, long);
assert.equal(details.children[1].textContent, long);
f.list.children[0].children[1].dispatchEvent({type: 'click'});
assert.equal(f.input.files.length, 0); assert.equal(f.preview.hidden, true); assert.equal(f.input.focused, true);

const names = ['same.pdf', 'same.pdf', '<script>alert(1)</script>.pdf', long, ' spaces and English.txt'];
f.select(names);
assert.equal(f.count.textContent, 'الملفات المحددة: 5');
assert.equal(f.list.children.length, 5);
const injected = f.list.children[2].children[0].children[0].children[0];
assert.equal(injected.textContent, names[2]); assert.equal(injected.innerHTML, undefined);
f.list.children[1].children[1].dispatchEvent({type: 'click'});
assert.deepEqual(Array.from(f.input.files, file => file.name), [names[0], ...names.slice(2)]);
assert.equal(f.list.children.length, 4);
f.listeners.pageshow(); assert.equal(f.list.children.length, 4); assert.equal(f.group.children.length, 1);

const older = fixture(false);
older.select(['a.pdf', 'b.pdf']);
assert.equal(older.list.children[0].children.length, 1);
older.select(['a.pdf']); older.list.children[0].children[1].dispatchEvent({type: 'click'});
assert.equal(older.input.files.length, 0);

f.select(['a.pdf', 'b.pdf']);
Object.defineProperty(f.input, 'files', {get: () => [{name:'a.pdf'}, {name:'b.pdf'}], set() { throw Error('Read only'); }});
f.list.children[0].children[1].dispatchEvent({type: 'click'});
assert.equal(f.count.textContent, 'أعد الاختيار'); assert.equal(f.input.files.length, 2);

const limits = fixture(true, true);
limits.select(['a.txt','b.txt']); assert.equal(limits.selectedCount.value, 2); assert.equal(limits.input.validationMessage, '');
limits.select(Array(6).fill('a.txt')); assert.match(limits.input.validationMessage, /5 files/);
limits.select([{name:'large.txt',size:10*1024*1024+1}]); assert.match(limits.input.validationMessage, /10 MiB/);
limits.select(Array(3).fill({name:'nine.txt',size:9*1024*1024})); assert.match(limits.input.validationMessage, /25 MiB/);
const selected = limits.input.files;
limits.input.dataset.maxTotalBytes = String(30*1024*1024);
limits.input.dispatchEvent({type:'lessonlimits'});
assert.equal(limits.input.validationMessage, '');
assert.strictEqual(limits.input.files, selected);
limits.input.dataset.maxTotalBytes = String(25*1024*1024);
limits.input.dispatchEvent({type:'lessonlimits'});
assert.match(limits.input.validationMessage, /25 MiB/);
assert.equal(limits.selectedCount.value, 3);
limits.select(['valid.txt']); assert.equal(limits.input.validationMessage, ''); assert.equal(limits.selectedCount.value, 1);
limits.list.children[0].children[1].dispatchEvent({type:'click'}); assert.equal(limits.selectedCount.value, 0);
Object.assign(limits.input.dataset, {maxFiles:'30', maxFileBytes:String(100*1024*1024), maxTotalBytes:String(150*1024*1024), countError:'30 files maximum', fileError:'100 MiB', totalError:'150 MiB'});
limits.select([{name:'video.mp4',size:100*1024*1024}]); assert.equal(limits.input.validationMessage,'');
limits.select([{name:'video.mp4',size:100*1024*1024+1}]); assert.equal(limits.input.validationMessage,'100 MiB');
limits.select([{name:'a.mp4',size:100*1024*1024},{name:'b.mp4',size:50*1024*1024}]); assert.equal(limits.input.validationMessage,'');
limits.select([{name:'a.mp4',size:100*1024*1024},{name:'b.mp4',size:50*1024*1024+1}]); assert.equal(limits.input.validationMessage,'150 MiB');
limits.select(Array(30).fill('a.txt')); assert.equal(limits.input.validationMessage,'');
limits.select(Array(31).fill('a.txt')); assert.equal(limits.input.validationMessage,'30 files maximum');
console.log('PASS: previews, long/mixed/duplicate names, safe text, removal, fallback, pageshow, upload limits and submitted file count.');
Object.assign(limits.input.dataset, {maxFiles:'20',maxFileBytes:String(2040*1024*1024),maxTotalBytes:String(2040*1024*1024),countError:'20 files maximum',fileError:'2040 MiB',totalError:'2040 MiB combined'});
limits.select([{name:'large.mp4',size:2040*1024*1024}]); assert.equal(limits.input.validationMessage,'');
limits.select([{name:'large.mp4',size:2040*1024*1024+1}]); assert.equal(limits.input.validationMessage,'2040 MiB');
limits.select([{name:'a.mp4',size:1020*1024*1024},{name:'b.mp4',size:1020*1024*1024+1}]); assert.equal(limits.input.validationMessage,'2040 MiB combined');
limits.select(Array(20).fill('a.txt')); assert.equal(limits.input.validationMessage,'');
limits.select(Array(21).fill('a.txt')); assert.equal(limits.input.validationMessage,'20 files maximum');

const edit = fixture(true, true, true);
assert.equal(edit.group.children.length, 0);
edit.select([{name:'too-large.mp4',size:11*1024*1024}]);
assert.equal(edit.input.validationMessage, '10 MiB');
edit.select([{name:'valid.mp4',size:1024}]);
assert.equal(edit.input.validationMessage, '');
edit.input.files = [{name:'empty.mp4',size:0}]; edit.listeners.pageshow();
assert.equal(edit.input.validationMessage, '10 MiB');
