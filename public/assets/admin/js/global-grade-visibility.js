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
    function payload(status, operation) {
        if (!status.mutable || !status.stored || typeof status.stored.enabled !== 'boolean'
            || !Number.isInteger(status.stored.revision) || status.stored.revision < 1) throw new Error('unavailable');
        return {enabled: !status.stored.enabled, expected_revision: status.stored.revision, operation_id: operation, confirmed: true};
    }
    if (typeof module !== 'undefined' && module.exports) module.exports = {uuid: uuid, payload: payload};
    if (typeof document === 'undefined') return;
    var root = document.getElementById('ggv-control');
    if (!root) return;
    function el(id) { return document.getElementById('ggv-' + id); }
    var labels = JSON.parse(el('labels').textContent), status = JSON.parse(el('initial').textContent);
    var pending = null, busy = false, needsRefresh = false, uncertain = false;
    function text(id, value) { el(id).textContent = value; }
    function message(id, value) { text(id, value); el(id).hidden = !value; }
    function sync() {
        root.setAttribute('aria-busy', busy ? 'true' : 'false');
        el('switch').disabled = busy || needsRefresh || !status.mutable;
        el('refresh').disabled = busy;
        el('confirm').disabled = busy || needsRefresh;
        el('cancel').disabled = busy;
    }
    function render(value) {
        status = value;
        var stored = status.stored ? labels[status.stored.enabled ? 'on' : 'off'] : labels.unknown;
        text('stored', stored); text('switch-state', stored);
        text('effective', labels[status.effective ? 'on' : 'off']);
        text('actor', status.actor_name || labels.unknown); text('time', status.time_label || '');
        el('switch').setAttribute('aria-checked', status.stored && status.stored.enabled ? 'true' : 'false');
        message('mode', status.mode === 'legacy' ? labels.inactive : (!status.available ? labels.unavailable : ''));
        message('emergency', status.emergency_denied ? labels.emergency : '');
        sync();
    }
    function modal(mode) {
        if (!window.jQuery || !window.jQuery.fn.modal) throw new Error('interaction_error');
        window.jQuery(el('modal')).modal(mode);
    }
    function errorText(data, fallback) {
        var errors = data.errors ? Object.keys(data.errors).reduce(function (all, key) { return all.concat(data.errors[key]); }, []) : [];
        return [data.message || fallback].concat(errors).join('\n');
    }
    async function request(url, options) {
        var controller = window.AbortController ? new window.AbortController() : null;
        var timer = controller ? window.setTimeout(function () { controller.abort(); }, 30000) : null;
        try {
            var response = await fetch(url, Object.assign({credentials: 'same-origin', cache: 'no-store', redirect: 'error',
                signal: controller ? controller.signal : undefined}, options));
            return {response: response, data: await response.json()};
        } finally { if (timer) window.clearTimeout(timer); }
    }
    async function refresh() {
        if (busy) return false;
        busy = true; sync();
        try {
            var result = await request(root.dataset.statusUrl, {headers: {Accept: 'application/json'}});
            if (result.data.status) render(result.data.status);
            if (!result.response.ok) throw new Error('unavailable');
            pending = null; needsRefresh = false; uncertain = false;
            message('feedback', ''); message('error', '');
            return true;
        } catch (e) {
            // A stale positive screen must not remain actionable after a failed refresh.
            needsRefresh = true;
            if (!result || !result.data.status) text('effective', labels.unknown);
            message('feedback', labels.refresh_failed);
            return false;
        } finally { busy = false; sync(); }
    }
    el('switch').addEventListener('click', function () {
        if (busy || needsRefresh || pending || !status.mutable) return;
        try {
            pending = payload(status, uuid(window.crypto));
            text('confirm-text', labels[pending.enabled ? 'confirm_on' : 'confirm_off']);
            text('confirm', labels.confirm); text('cancel', labels.cancel);
            message('error', ''); modal('show');
        } catch (e) { pending = null; message('feedback', labels[e.message] || labels.unavailable); }
    });
    el('refresh').addEventListener('click', refresh);
    el('cancel').addEventListener('click', async function () {
        if (busy) return;
        if (needsRefresh || uncertain) { if (await refresh()) modal('hide'); return; }
        pending = null; modal('hide');
    });
    el('form').addEventListener('submit', async function (event) {
        event.preventDefault();
        if (!pending || busy || needsRefresh) return;
        busy = true; sync(); text('confirm', labels.saving); message('error', '');
        try {
            var result = await request(root.dataset.updateUrl, {
                method: 'POST', headers: {Accept: 'application/json', 'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': el('form').querySelector('[name="_token"]').value}, body: JSON.stringify(pending)
            });
            if (result.data.status && (result.response.ok || (result.response.status === 503 && result.data.committed === true))) {
                render(result.data.status); pending = null; uncertain = false;
                modal('hide'); message('feedback', result.data.message);
            } else if ([403, 409, 419, 422].indexOf(result.response.status) !== -1) {
                needsRefresh = true;
                message('error', result.response.status === 419 ? labels.session_expired : errorText(result.data, labels.validation));
                text('cancel', labels.refresh);
            } else { throw new Error('uncertain'); }
        } catch (e) {
            // A lost response can follow a commit. Retry the exact snapshot/UUID, never a new operation.
            uncertain = true;
            message('error', labels.uncertain); text('confirm', labels.retry);
        } finally {
            busy = false; sync();
            if (el('confirm').textContent === labels.saving) text('confirm', labels.confirm);
        }
    });
    render(status);
}());
