(function () {
    'use strict';
    function uuid(crypto) {
        if (!crypto || !crypto.getRandomValues) throw new Error('invalid_operation');
        var bytes = crypto.getRandomValues(new Uint8Array(16));
        bytes[6] = (bytes[6] & 15) | 64;
        bytes[8] = (bytes[8] & 63) | 128;
        var hex = Array.from(bytes, function (b) { return b.toString(16).padStart(2, '0'); }).join('');
        return hex.slice(0, 8) + '-' + hex.slice(8, 12) + '-' + hex.slice(12, 16) + '-' + hex.slice(16, 20) + '-' + hex.slice(20);
    }
    function action(rows, restricted, operation) {
        if (!rows.length || rows.length > 200) throw new Error('invalid_batch');
        var revisions = {}, ids = rows.map(function (row) {
            var id = Number(row.value);
            if (!Number.isInteger(id) || id < 1 || Object.prototype.hasOwnProperty.call(revisions, id)
                || !/^(0|[1-9][0-9]*)$/.test(row.dataset.revision)) throw new Error('invalid_batch');
            revisions[id] = row.dataset.revision;
            return id;
        });
        return {student_ids: ids, expected_revisions: revisions, restricted: restricted, operation_id: operation};
    }
    if (typeof module !== 'undefined' && module.exports) module.exports = {uuid: uuid, action: action};
    if (typeof document === 'undefined') return;
    var page = document.getElementById('sgv-page');
    if (!page) return;
    var labels = JSON.parse(document.getElementById('sgv-labels').textContent);
    var rows = Array.from(page.querySelectorAll('.sgv-student:not(:disabled)'));
    var all = document.getElementById('sgv-select-visible');
    var count = document.getElementById('sgv-selected');
    var bulk = Array.from(page.querySelectorAll('.sgv-bulk'));
    var feedback = document.getElementById('sgv-feedback');
    var modal = document.getElementById('sgv-confirm-modal');
    var form = document.getElementById('sgv-change-form');
    var confirm = document.getElementById('sgv-confirm');
    var cancel = document.getElementById('sgv-cancel');
    var error = document.getElementById('sgv-change-error');
    var pending = null, busy = false, refreshRequired = false;
    function selected() { return rows.filter(function (row) { return row.checked; }); }
    function selectedText(n) { return labels.selected.replace(':count', String(n)); }
    function sync() {
        var n = selected().length;
        count.textContent = selectedText(n);
        bulk.forEach(function (button) { button.disabled = !n || n > 200 || busy; });
        all.checked = rows.length > 0 && n === rows.length;
        all.indeterminate = n > 0 && n < rows.length;
    }
    rows.forEach(function (row) { row.addEventListener('change', sync); });
    all.addEventListener('change', function () { rows.forEach(function (row) { row.checked = all.checked; }); sync(); });
    function open(targets, restricted) {
        if (busy || (pending && refreshRequired)) return;
        try {
            pending = action(targets, restricted, uuid(window.crypto));
            if (!window.jQuery || !window.jQuery.fn.modal) throw new Error('unavailable');
            refreshRequired = false;
            error.hidden = true;
            confirm.disabled = false;
            confirm.textContent = labels.confirm;
            cancel.textContent = labels.cancel;
            document.getElementById('sgv-action-label').textContent = restricted ? labels.block : labels.unblock;
            document.getElementById('sgv-confirm-count').textContent = selectedText(targets.length);
            window.jQuery(modal).modal('show');
        } catch (e) {
            pending = null;
            feedback.textContent = labels[e.message] || labels.unavailable;
            feedback.hidden = false;
        }
    }
    bulk.forEach(function (button) { button.addEventListener('click', function () { open(selected(), button.dataset.restricted === '1'); }); });
    page.querySelectorAll('.sgv-individual').forEach(function (button) {
        button.addEventListener('click', function () {
            open(rows.filter(function (row) { return row.value === button.dataset.student; }), button.dataset.restricted === '1');
        });
    });
    cancel.addEventListener('click', function () {
        if (busy) return;
        if (refreshRequired) { window.location.reload(); return; }
        pending = null;
        window.jQuery(modal).modal('hide');
    });
    form.addEventListener('submit', async function (event) {
        event.preventDefault();
        if (!pending || busy) return;
        busy = true;
        confirm.disabled = true;
        cancel.disabled = true;
        confirm.textContent = labels.saving;
        error.hidden = true;
        // pending is an immutable action snapshot: uncertain network retries retain IDs, revisions and UUID.
        var controller = window.AbortController ? new AbortController() : null;
        var timeout = controller ? window.setTimeout(function () { controller.abort(); }, 30000) : null;
        try {
            var response = await fetch(page.dataset.updateUrl, {
                method: 'POST', credentials: 'same-origin', redirect: 'error',
                signal: controller ? controller.signal : undefined,
                headers: {'Accept': 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': form.querySelector('[name="_token"]').value},
                body: JSON.stringify(pending)
            });
            var data = await response.json();
            if (response.ok) { window.location.reload(); return; }
            refreshRequired = response.status === 409 || response.status === 419 || response.status >= 500;
            var message = response.status >= 500 ? labels.unavailable :
                (response.status === 419 ? labels.session_expired :
                    ([401, 403].indexOf(response.status) >= 0 ? labels.forbidden : data.message));
            if (response.status === 422 || response.status === 409) {
                message = [message].concat(Object.values(data.errors || {}).flat()).join('\n');
            }
            error.textContent = message || labels.validation;
            error.hidden = false;
            confirm.disabled = true;
            if (refreshRequired) cancel.textContent = labels.refresh;
        } catch (e) {
            refreshRequired = true;
            error.textContent = labels.uncertain;
            error.hidden = false;
            confirm.disabled = false;
            confirm.textContent = labels.retry;
            cancel.textContent = labels.refresh;
        } finally { if (timeout !== null) window.clearTimeout(timeout); busy = false; cancel.disabled = false; }
    });
    var classSelect = document.getElementById('sgv-class');
    var section = document.getElementById('sgv-section');
    var help = document.getElementById('sgv-section-help');
    var serial = 0;
    function clearSelection() { rows.forEach(function (row) { row.checked = false; }); sync(); }
    async function loadSections() {
        clearSelection();
        var request = ++serial;
        section.replaceChildren(new Option(labels.all_sections, ''));
        section.disabled = true;
        help.textContent = classSelect.value ? labels.loading : labels.choose_class;
        if (!classSelect.value) return;
        var query = new URLSearchParams({class_id: classSelect.value});
        try {
            var response = await fetch(page.dataset.sectionsUrl + '?' + query, {credentials: 'same-origin', redirect: 'error', headers: {'Accept': 'application/json'}});
            if (!response.ok) throw new Error('section_error');
            var data = await response.json();
            if (request !== serial) return;
            data.sections.forEach(function (item) { section.add(new Option(item.name, String(item.id))); });
            section.disabled = !data.sections.length;
            help.textContent = data.sections.length ? '' : labels.no_sections;
        } catch (e) { if (request === serial) help.textContent = labels.section_error; }
    }
    classSelect.addEventListener('change', loadSections);
    section.addEventListener('change', clearSelection);
    document.getElementById('sgv-search').addEventListener('input', clearSelection);
    document.getElementById('sgv-per-page').addEventListener('change', clearSelection);
    sync();
}());
