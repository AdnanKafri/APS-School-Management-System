const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
const view = fs.readFileSync('resources/views/website/login.blade.php', 'utf8');
const css = fs.readFileSync('public/assets/website/css/school-login-policy.css', 'utf8');
assert.match(view, /href="https:\/\/wa.me\/963940501503" target="_blank" rel="noopener noreferrer" referrerpolicy="no-referrer"/);
assert.match(view, /<label for="school_login_remember">\s*<input[^>]+name="remember" value="1">\s*<span class="school-login-remember__box" aria-hidden="true"><\/span>/);
assert.doesNotMatch(view, /remember_hint/);
assert.match(view, /class="fa fa-whatsapp" aria-hidden="true"/);
assert.match(css, /input:checked \+ \.school-login-remember__box::before \{ visibility: visible/);
assert.match(css, /input:focus-visible \+ \.school-login-remember__box\s*\{\s*outline:/);
assert.doesNotMatch(view.match(/<input id="school_login_remember"[^>]+>/)[0], /checked/);
assert.match(view, /school_auth.enabled/);
assert.match(css, /overflow-wrap:\s*anywhere/);
assert.match(css, /max-width:\s*100%/);
assert.doesNotMatch(view, /wa\.me\/[^"\s]+\?/);
assert.doesNotMatch(view, /setInterval|fetch\(|\.submit\(/);
const submitScript = view.match(/<script>\s*document\.addEventListener\('submit',[\s\S]*?<\/script>/)[0].replace(/<\/?script>/g, '');
const handlers = {}, button = { disabled: false }, form = { dataset: {}, querySelector: () => button };
vm.runInNewContext(submitScript, {
  document: { addEventListener: (event, fn) => { handlers[event] = fn; }, querySelectorAll: () => [form] },
  window: { addEventListener: (event, fn) => { handlers[event] = fn; } }
});
let prevented = false;
const event = { target: { closest: () => form }, preventDefault: () => { prevented = true; } };
handlers.submit(event); assert.equal(button.disabled, true); assert.equal(prevented, false);
handlers.submit(event); assert.equal(prevented, true);
handlers.pageshow(); assert.equal(button.disabled, false); assert.equal(form.dataset.submitting, undefined);
console.log('PASS: bounded opt-in UI, safe WhatsApp link, narrow-text wrapping, no credential replay or keep-alive.');
