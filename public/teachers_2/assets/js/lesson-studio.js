(() => {
    'use strict';
    const dialog = document.querySelector('#ls-preview');
    if (dialog) {
        document.querySelectorAll('.ls-icon img').forEach(image => {
            image.onerror = () => image.remove();
            if (image.complete && !image.naturalWidth) image.remove();
        });
        const stage = dialog.querySelector('section');
        const status = dialog.querySelector('[role=status]');
        const fallback = 'المعاينة غير متاحة. يمكنك تنزيل الملف لفتحه على جهازك.';
        dialog.querySelector('button').onclick = () => dialog.close();
        dialog.addEventListener('close', () => {
            stage.querySelectorAll('audio,video').forEach(player => {
                player.pause();
                player.removeAttribute('src');
                player.load();
            });
            stage.replaceChildren();
        });
        document.querySelectorAll('.ls-open').forEach(button => {
            const download = button.closest('li').querySelector('a');
            button.onclick = () => {
                if (!dialog.showModal) return download.click();
                const name = button.querySelector('bdi').textContent;
                const {kind,view} = button.dataset;
                const separate = dialog.querySelector('[data-open-pdf]');
                separate.hidden = kind !== 'pdf' || !view;
                if (separate.hidden) separate.removeAttribute('href');
                else separate.href = view;
                dialog.dataset.kind = kind;
                dialog.querySelector('bdi').textContent = name;
                dialog.querySelector('a').href = download.href;
                status.textContent = fallback;
                dialog.showModal();
                const tag = {image:'img',audio:'audio',video:'video',pdf:'iframe'}[kind];
                if (!tag || !view || (kind==='pdf' && !navigator.pdfViewerEnabled)) return;
                const media = document.createElement(tag);
                media.title = name;
                status.textContent = 'جارٍ فتح الملف…';
                const ready = () => { if (stage.contains(media)) status.textContent = ''; };
                media.onerror = () => {
                    if (stage.contains(media)) { media.remove(); status.textContent = fallback; }
                };
                if (kind==='video' || kind==='audio') {
                    media.controls = true;
                    media.preload = 'metadata';
                    media.onloadedmetadata = ready;
                } else media.onload = ready;
                if (kind==='image') media.alt = name;
                stage.replaceChildren(media);
                media.src = kind === 'pdf' ? view+'#view=FitH' : view;
            };
        });
        return;
    }

    const form = document.querySelector('.ls-studio form[data-lesson-manage]');
    if (!form) return;
    const input = form.querySelector('[data-lesson-file-picker]');
    const panel = form.querySelector('#lc-bulk-files');
    const queue = form.lessonQueue = window.lessonFileTransfers(input,panel || form.querySelector('[data-formats]'),form.elements._token.value);
    const success = document.getElementById('ls-success');
    const actions = form.querySelector('.lc-form-actions');
    const notice = document.createElement('p');
    notice.setAttribute('role','status');
    notice.className='ls-status';
    actions.before(notice);
    const dismiss = () => { success.hidden=true; notice.textContent=''; };
    form.addEventListener('input',dismiss);
    form.addEventListener('lc-queue',dismiss);
    form.finishPublication = count => {
        form.reset();
        queue.clear();
        // A fresh submission must not reuse a completed operation's receipt.
        const token = form.elements.upload_token;
        token.defaultValue = token.value = crypto.randomUUID ? crypto.randomUUID() :
            'xxxxxxxx-xxxx-4xxx-yxxx-xxxxxxxxxxxx'.replace(/[xy]/g,c=>{
                const n=crypto.getRandomValues(new Uint8Array(1))[0]&15;
                return (c==='x'?n:(n&3)|8).toString(16);
            });
        notice.textContent='';
        success.textContent='✓ تم نشر المحتوى بنجاح'+(count ? ' · عدد الشعب: '+count : '');
        success.hidden=false;
        window.scrollTo(0,0);
        try {
            if (typeof window.notif==='function') {
                window.notif({type:'success',msg:'تم نشر المحتوى بنجاح',timeout:3000});
                return;
            }
        } catch (_) { /* A theme error must not change the confirmed result. */ }
        const toast=document.createElement('div');
        toast.className='ls-toast';
        toast.textContent='✓ تم نشر المحتوى بنجاح';
        document.body.append(toast);
        setTimeout(()=>toast.remove(),3000);
    };

    // Current section still sends a single multipart request to the original action.
    let sending=false;
    form.addEventListener('submit',async event=>{
        if (panel && (!panel.querySelector('[value="current"]').checked || form.classList.contains('ls-review'))) return;
        event.preventDefault();
        event.stopImmediatePropagation();
        if (sending || !form.reportValidity()) return;
        const body=new FormData(form);
        body.delete('attachments[]');
        queue.selected().forEach(file=>body.append('attachments[]',file));
        const locked=Array.from(form.elements).filter(el=>!el.disabled);
        sending=true;
        locked.forEach(el=>el.disabled=true);
        notice.textContent='جارٍ رفع المحتوى ونشره…';
        notice.scrollIntoView({block:'center'});
        const uncertain='تعذر تأكيد النشر. تحقّق من المحتوى قبل إعادة المحاولة.';
        try {
            const response=await fetch(form.action,{method:'POST',body,headers:{Accept:'application/json'},redirect:'error'});
            const data=await response.json();
            if (response.ok && data.content_id) form.finishPublication(1);
            else notice.textContent=({403:'لا تملك صلاحية النشر هنا.',419:'انتهت الجلسة. سجّل الدخول مجدداً.',413:'حجم الملفات أكبر من حد الخادم.'})[response.status]
                || (response.status===422 && Object.values(data.errors || {})[0]?.[0])
                || (response.status===409 && data.message) || uncertain;
        } catch (_) { notice.textContent=uncertain; }
        finally {
            locked.forEach(el=>el.disabled=false);
            sending=false;
        }
    },true);
})();
