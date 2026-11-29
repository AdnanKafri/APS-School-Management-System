const assert = require('node:assert/strict');
const fs = require('node:fs');

const css = fs.readFileSync('public/student/assets/css/student-portal-v2.css', 'utf8');
const view = fs.readFileSync('resources/views/students/new_subjects.blade.php', 'utf8');
const icons = fs.readFileSync('public/student/assets/vendors/mdi/css/materialdesignicons.min.css', 'utf8');
assert.match(css, /\.sp-quick-grid--study\s*\{\s*grid-template-columns:\s*repeat\(2,\s*minmax\(0,\s*1fr\)\)/);
assert.match(css, /\.sp-quick-grid--study \.sp-quick-link > span:last-child\s*\{[^}]*min-width:\s*0;[^}]*overflow-wrap:\s*anywhere/);
// The existing narrow-screen rule follows the equal-specificity two-column modifier.
const modifier = css.indexOf('.sp-quick-grid--study {');
const narrow = css.indexOf('.sp-quick-grid,', modifier);
assert.ok(narrow > modifier);
assert.match(css.slice(narrow, narrow + 170), /grid-template-columns:\s*1fr/);
assert.ok(view.includes('sp-quick-grid sp-quick-grid--study'));
for (const icon of ['mdi-clipboard-text-outline', 'mdi-history']) {
  assert.ok(icons.includes(`.${icon}:before`), `${icon} must exist in the installed icon font`);
  assert.ok(view.includes(`${icon}" aria-hidden="true"`));
}
console.log('PASS: scoped two-column grid, existing mobile single-column rule, safe long-text wrapping and installed assessment/history glyphs. Graphical acceptance is separate.');
