(function () {
    'use strict';
    const panel = document.getElementById('lc-bulk-files');
    if (!panel) return;
    const form = panel.closest('form');
    const q = selector => panel.querySelector(selector);
    const copy = JSON.parse(panel.dataset.copy);
    const modes = q('[data-lcb-modes]');
    const rooms = q('[data-lcb-rooms]');
    const targets = q('[data-lcb-targets]');
    const selection = q('[data-lcb-selection]');
    const reviewed = q('[data-lcb-reviewed]');
    const review = q('[data-lcb-review]');
    const confirm = q('[data-lcb-confirm]');
    const status = q('[data-lcb-status]');
    const reload = q('[data-lcb-reload]');
    const restart = q('[data-lcb-restart]');
    const message = q('[data-lcb-message]');
    const actions = form.querySelector('.lc-form-actions');
    const file = form.querySelector('[data-lesson-file-picker]');
    const csrf = form.querySelector('[name="_token"]').value;
    const recoveryKey = 'lesson-file-bulk:' + location.pathname;
    const files = form.lessonQueue;
    let preview = null, prepared = null, stale = false;
    let catalog = null, busy = false, frozen = false, approval = null, operation = form.elements.upload_token.value;
    let chosen = new Set(), overrides = new Map(), creations = new Set(), complete = false, canEdit = false;
    const mode = () => modes.querySelector('input:checked').value;
    const help = form.querySelector('[data-lc-limit-help]');
    if (help && help.dataset.bulkTotal) {
        const {maxFiles, maxTotalBytes, totalError, countError} = file.dataset;
        const original = help.textContent;
        const syncLimits = () => {
            const bulk = mode() !== 'current';
            Object.assign(file.dataset, bulk ? {
                maxFiles: help.dataset.bulkCount, maxTotalBytes: help.dataset.bulkTotal,
                totalError: help.dataset.bulkTotalError, countError: help.dataset.bulkCountError
            } : {maxFiles, maxTotalBytes, totalError, countError});
            help.textContent = bulk ? help.dataset.bulkHelp : original;
            file.dispatchEvent(new Event('lessonlimits'));
        };
        modes.addEventListener('change', syncLimits);
        window.addEventListener('pageshow', syncLimits);
        syncLimits();
    }
    const say = text => { message.textContent = text || ''; };
    const focusStage = el => {
        el.focus({preventScroll:true});
        el.scrollIntoView({block:'start'});
    };
    function remember(pending) {
        try {
            if (pending) sessionStorage.setItem(recoveryKey, operation);
            else sessionStorage.removeItem(recoveryKey);
        } catch (_) { /* Receipt lookup still works in this page. */ }
    }

    function node(tag, value) {
        const element = document.createElement(tag);
        if (value !== undefined) element.textContent = value;
        return element;
    }

    function dateLabel(value) {
        const date = node('time', value);
        date.dir = 'ltr';
        date.dateTime = value.replace(' ', 'T');
        return date;
    }

    function update() {
        const bulk = mode() !== 'current';
        actions.hidden = bulk || frozen;
        selection.hidden = !bulk || frozen;
        modes.disabled = busy || frozen;
        files.lock(!busy && !!preview && canEdit && !approval);
        review.disabled = busy || files.rejected() || !catalog || !chosen.size || ![...chosen].every(id => {
            const room = catalog.rooms.find(item => item.id === id);
            return creations.has(id) ? room.can_create === true
                : (overrides.has(id) ? Boolean(overrides.get(id)) : Boolean(room.proposal));
        });
        confirm.disabled = busy || files.rejected() || (!preview && !approval) || complete;
        restart.disabled = busy;
        panel.setAttribute('aria-busy', busy ? 'true' : 'false');
    }

    function setFrozen(value) {
        frozen = value;
        form.classList.toggle('ls-review',value);
        if (!value) form.classList.remove('ls-progress');
        [file, form.elements.name_addition, form.elements.note, form.elements.addition_link]
            .filter(Boolean).forEach(input => { input.disabled = value; });
        form.querySelectorAll('.lc-file-selection__remove').forEach(button => { button.disabled = value; });
        update();
    }

    async function request(url, body, json) {
        const headers = {Accept: 'application/json', 'X-CSRF-TOKEN': csrf};
        if (json) headers['Content-Type'] = 'application/json';
        const response = await fetch(url, {method: body ? 'POST' : 'GET', body: body && (json ? JSON.stringify(body) : body),
            credentials: 'same-origin', headers});
        let out;
        try { out = await response.json(); } catch (_) { out = {}; }
        if (!response.ok) {
            const errors = out.errors && Object.values(out.errors)[0];
            const error = Error(({401:'سجّل الدخول مجدداً.',419:'انتهت الجلسة. سجّل الدخول مجدداً.',403:'لا تملك صلاحية النشر هنا.',413:'حجم الطلب أكبر من حد الخادم.'})[response.status]
                || (response.status===422 && errors && errors[0]) || (response.status===409?copy.stale:copy.unavailable));
            error.fields=out.errors || {};
            error.status = response.status;
            throw error;
        }
        return out;
    }

    async function run(work, failure) {
        if (busy) return;
        busy = true;
        update();
        try { await work(); } catch (error) { say(error.status ? error.message : copy.pending); if (failure) failure(error); }
        finally { busy = false; update(); }
    }

    function render() {
        rooms.replaceChildren();
        targets.replaceChildren();
        if (!catalog || mode() === 'current') { update(); return; }
        catalog.rooms.forEach(room => {
            const label = node('label');
            const checkbox = node('input');
            checkbox.type = 'checkbox';
            checkbox.checked = chosen.has(room.id);
            checkbox.dataset.room = room.id;
            label.append(checkbox, document.createTextNode(room.name));
            checkbox.addEventListener('change', () => {
                if (!checkbox.checked && mode() === 'all') modes.querySelector('[value="selected"]').checked = true;
                if (checkbox.checked) chosen.add(room.id);
                else { chosen.delete(room.id); creations.delete(room.id); }
                render();
                const replacement = rooms.querySelector('[data-room="' + room.id + '"]');
                if (replacement) replacement.focus({preventScroll:true});
            });
            rooms.append(label);
            if (!chosen.has(room.id)) return;

            const card = node('article');
            const reason = node('p', room.lessons.length ? copy.labels[room.reason] : copy.no_lesson);
            const date = node('p');
            const search = node('input');
            const select = node('select');
            const exclude = node('button', copy.exclude);
            const create = node('button', copy.create);
            const alternate = node('button', copy.choose_existing);
            const choices = node('div');
            const name = node('strong', room.name);
            search.type = 'search';
            search.placeholder = copy.search;
            search.setAttribute('aria-label', copy.search + ': ' + room.name);
            select.setAttribute('aria-label', (room.can_create ? copy.choose_existing : copy.target) + ': ' + room.name);
            choices.className = 'lc-bulk-destination-actions';
            [create, alternate, exclude].forEach(button => {
                button.type = 'button';
                button.className = 'lc-bulk-button lc-bulk-secondary';
            });
            create.dataset.lcbCreate = room.id;
            alternate.dataset.lcbAlternate = room.id;
            create.setAttribute('aria-label', copy.create + ': ' + room.name);
            alternate.setAttribute('aria-label', copy.choose_existing + ': ' + room.name);
            exclude.setAttribute('aria-label', copy.exclude + ': ' + room.name);
            exclude.addEventListener('click', () => { checkbox.checked = false; checkbox.dispatchEvent(new Event('change')); });
            const current = () => overrides.has(room.id) ? overrides.get(room.id) : room.proposal;
            function syncDate() {
                const creating = creations.has(room.id);
                const lesson = creating ? catalog.new_lesson : room.lessons.find(item => item.id === current());
                card.dataset.choice = creating ? 'create' : lesson ? 'ready' : 'missing';
                create.setAttribute('aria-pressed', String(creating));
                alternate.hidden = !creating || !room.lessons.length;
                search.hidden = creating;
                select.hidden = creating;
                date.replaceChildren();
                if (lesson) date.append(document.createTextNode(copy.date + ': '), dateLabel(lesson.date));
                reason.textContent = creating ? copy.labels.create + ': ' + lesson.title
                    : (room.lessons.length || room.can_create ? copy.labels[lesson && lesson.id !== room.proposal ? 'manual' : room.reason] : copy.no_lesson);
            }
            function fill() {
                select.replaceChildren(new Option(room.can_create ? copy.choose_existing : copy.target, ''));
                const text = search.value.trim().toLocaleLowerCase();
                room.lessons.filter(item => item.id === current() || (item.title + ' ' + item.date).toLocaleLowerCase().includes(text))
                    .forEach(item => select.add(new Option(item.title + ' · ' + item.date, item.id)));
                select.value = String(current() || '');
            }
            search.addEventListener('input', fill);
            select.addEventListener('change', () => { overrides.set(room.id, Number(select.value) || null); syncDate(); update(); });
            create.addEventListener('click', () => {
                if (creations.has(room.id)) creations.delete(room.id);
                else creations.add(room.id);
                syncDate();
                update();
            });
            alternate.addEventListener('click', () => {
                creations.delete(room.id);
                syncDate();
                update();
                select.focus();
            });
            fill();
            syncDate();
            card.append(name, reason);
            if (room.lessons.length) {
                if (room.lessons.length > 6) card.append(search);
                card.append(select);
            }
            if (room.lessons.length || room.can_create) card.append(date);
            if (room.can_create && catalog.new_lesson) choices.append(create, alternate);
            choices.append(exclude);
            card.append(choices);
            targets.append(card);
        });
        update();
    }

    function load() {
        return run(async () => {
            say(copy.loading);
            catalog = await request(panel.dataset.options);
            overrides.clear();
            creations.clear();
            chosen = new Set(mode() === 'all' ? catalog.rooms.map(room => room.id) : [catalog.source_room]);
            modes.querySelectorAll('[value="selected"], [value="all"]').forEach(input => { input.disabled = catalog.rooms.length < 2; });
            say(frozen ? copy.pending : (catalog.rooms.length < 2 ? copy.unavailable : ''));
            reload.hidden = true;
            render();
        }, () => { catalog = null; reload.hidden = false; });
    }

    function accept(out) {
        if (out.state === 'expired') { say(copy.expired); restart.hidden = false; return; }
        if (out.state === 'published') {
            if (complete) return;
            complete = true;
            canEdit = false;
            remember(false);
            preview=null; approval=null; prepared=null;
            status.hidden = restart.hidden = reviewed.hidden = true;
            form.finishPublication(out.targets?.length);
            operation = form.elements.upload_token.value;
            chosen = new Set(catalog ? [catalog.source_room] : []);
            overrides.clear(); creations.clear();
            stale=false;
            setFrozen(false);
            modes.dispatchEvent(new Event('change'));
            say('');
            complete=false;
            // Newly created lessons change the next review's destination snapshot.
            catalog=null;
            setTimeout(load,0);
            return;
        }
        if (!['ready','preview'].includes(out.state)) {
            setFrozen(true);
            restart.hidden = true;
            approval = null;
            say(copy.pending);
            status.hidden = false;
            return;
        }
        approval = out.confirmation;
        if (out.state==='ready') preview=null;
        setFrozen(true);
        status.hidden = true;
        restart.hidden = false;
        reviewed.hidden = false;
        q('[data-lcb-summary]').textContent = out.title + ' · ' + copy.attachment_count + ': ' + out.attachments;
        q('[data-lcb-result]').replaceChildren(...out.targets.map(target => {
            const item = node('li');
            item.append(node('strong', target.section + ': '), document.createTextNode(target.title + ' · ' + copy.date + ': '),
                dateLabel(target.date), document.createTextNode(' · ' + copy.labels[target.reason]));
            return item;
        }));
        say('');
        form.classList.remove('ls-progress');
        focusStage(reviewed);
    }

    function uncertain(error) {
        if (!error.status || error.status >= 500) {
            setFrozen(true);
            approval = null;
            restart.hidden = true;
            status.hidden = false;
            say(copy.pending);
        } else if (error.status === 409) {
            if (frozen) { approval = null; restart.hidden = true; }
            else reload.hidden = false;
            status.hidden = false;
        }
    }

    panel.addEventListener('toggle', () => {
        if (!panel.open && (frozen || mode() !== 'current')) panel.open = true;
        if (panel.open && !catalog && !busy) load();
    });
    modes.addEventListener('change', () => {
        if (mode() === 'all') chosen = new Set(catalog.rooms.map(room => room.id));
        render();
    });
    form.addEventListener('submit', event => {
        if (mode() === 'current' && !frozen) return;
        event.preventDefault();
        event.stopImmediatePropagation();
        if (!review.disabled && !frozen) review.click();
    }, true);
    reload.addEventListener('click', load);
    review.addEventListener('click', () => {
        if (busy || !catalog || frozen) return;
        for (const [key,label] of [['name_addition','أدخل عنوان المحتوى.'],['addition_link','أدخل رابطاً يبدأ بـ http أو https.']]) {
            const field=form.elements[key], value=field.value.trim();
            field.setCustomValidity('');
            if (key==='name_addition' ? !value : value && !/^https?:\/\/[^\s]+$/i.test(value)) {
                field.setCustomValidity(label);
                field.addEventListener('input',()=>field.setCustomValidity(''),{once:true});
                field.reportValidity();
                return;
            }
        }
        if (!form.reportValidity()) return;
        if (!files.selected().length && !form.elements.addition_link.value.trim()) return say('اختر ملفاً أو أدخل رابطاً.');
        const body = new FormData(form);
        body.delete('attachments[]');
        body.set('attachment_count',files.selected().length);
        body.set('upload_token',operation);
        body.set('mode',mode());
        body.set('snapshot',catalog.snapshot);
        if (mode()==='selected') chosen.forEach(id=>body.append('rooms[]',id));
        chosen.forEach(id=>{
            if (creations.has(id)) body.append('create_rooms[]',id);
            else if (overrides.get(id)) body.set('targets['+id+']',overrides.get(id));
        });
        body.set('preview','1');
        body.set('preview_bytes', Array.from(files.selected()).reduce((sum, item) => sum + item.size, 0));
        setFrozen(true);
        return run(async ()=>{
            say('جارٍ التحقق من الدروس…');
            const out=await request(panel.dataset.review,body);
            if (out.state!=='preview') throw Error();
            body.delete('preview');
            body.delete('preview_bytes');
            prepared=body;
            preview=JSON.stringify(out.targets);
            canEdit=true;
            accept({...out,title:form.elements.name_addition.value,attachments:files.selected().length});
        }, error=>{
            setFrozen(false);
            message.scrollIntoView({block:'center'});
            if (error.status===409) reload.hidden=false;
            if (!error.status) say('تعذر التحقق من الدروس. أعد المحاولة.');
        });
    });

    function publish(only) {
        if (busy || (!approval && !preview) || complete) return;
        let phase='upload';
        form.classList.add('ls-progress');
        focusStage(form.querySelector('.lc-transfer-list:not(:empty)') || message);
        return run(async ()=>{
            if (!approval) {
                say('جارٍ رفع الملفات…');
                if (!await files.send(operation,say,publish,only)) {
                    say(files.rejected() ? 'لم يُنشر المحتوى. أزل الملفات المرفوضة ثم تحقّق من الدروس.' : 'لم يُنشر المحتوى. أعد المحاولة أو أزل الملف المتعثر.');
                    form.querySelector('.lc-transfer-list').scrollIntoView({block:'start'});
                    return;
                }
                say('اكتمل الرفع. جارٍ التحقق من المحتوى…');
                const body=new FormData();
                prepared.forEach((v,k)=>body.append(k,v));
                files.tickets().forEach((ticket,i)=>Object.entries(ticket).forEach(([k,v])=>body.set('tickets['+i+']['+k+']',v)));
                remember(true);
                phase='seal';
                const out=await request(panel.dataset.review,body);
                if (out.state!=='ready') { preview=null; return accept(out); }
                if (JSON.stringify(out.targets)!==preview || out.attachments!==files.selected().length || out.operation!==operation) {
                    preview=null;
                    accept(out);
                    say('تحقق من الاختيار مجدداً قبل التأكيد.');
                    return;
                }
                approval=out.confirmation;
                preview=null;
            }
            phase='publish';
            canEdit=false;
            restart.hidden=true;
            say(copy.saving);
            accept(await request(panel.dataset.publish,{operation,confirmation:approval,confirmed:true},true));
        },error=>{
            message.scrollIntoView({block:'center'});
            if (phase==='upload') { say('لم يتم النشر. تعذر رفع الملفات. أعد المحاولة.'); return; }
            if (phase==='seal' && error.status && error.status<500) {
                remember(false);
                for (const key of Object.keys(error.fields)) {
                    if (/^tickets\.\d+$/.test(key)) files.expire(Number(key.split('.')[1]));
                }
                if (error.status===409) { preview=null; canEdit=true; stale=true; }
                return;
            }
            preview=null;
            if (phase==='publish' && error.status===422) {
                canEdit=true;
                restart.hidden=false;
                return;
            }
            uncertain(error);
            if (phase==='publish' && error.status && error.status<500) {
                status.hidden=false; restart.hidden=false;
            }
        });
    }
    file.addEventListener('lc-queue',update);
    file.addEventListener('lc-remove',()=>{
        if (preview && canEdit && !busy && !approval) restart.click();
    });
    confirm.addEventListener('click',()=>publish());
    status.addEventListener('click', () => run(async () => {
        accept(await request(panel.dataset.status.replace('00000000-0000-0000-0000-000000000000', operation)));
    }, error => {
        if (error.status === 404) { say(copy.not_found); restart.hidden=false; }
        else if (error.status === 409) { approval = null; restart.hidden = false; }
        else uncertain(error);
    }));
    restart.addEventListener('click', () => {
        if (busy) return;
        if (canEdit && (preview || (window.crypto && typeof window.crypto.randomUUID === 'function'))) {
            // The previous review stays sealed. A changed selection must use a new operation ID.
            if (!preview && !stale) {
                operation = window.crypto.randomUUID();
                files.forget();
                files.render();
            }
            prepared=null; preview=null;
            form.elements.upload_token.value = operation;
            approval = null;
            canEdit = false;
            reviewed.hidden = true;
            status.hidden = true;
            restart.hidden = true;
            remember(false);
            setFrozen(false);
            say('');
            if (stale || !catalog) { stale=false; load(); }
            focusStage(modes.querySelector('input:checked'));
            return;
        }
        remember(false);
        window.location.reload();
    });
    try {
        const recover = sessionStorage.getItem(recoveryKey);
        if (/^[a-f0-9-]{36}$/i.test(recover || '')) {
            operation = recover;
            panel.open = true;
            setFrozen(true);
            status.hidden = false;
            say(copy.pending);
        }
    } catch (_) { /* Storage may be disabled by browser policy. */ }
    update();
    panel.open = true;
    if (!catalog) load();
})();
