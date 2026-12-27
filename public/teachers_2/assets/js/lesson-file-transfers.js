window.lessonFileTransfers = function (input, panel, csrf) {
    'use strict';
    const form = input.form, drop = input.closest('.drop-container');
    const list = document.createElement('section'), rows = new Map(), urls = [];
    list.className = 'lc-transfer-list';
    list.dir = 'rtl';
    input.closest('.lc-upload-field').after(list);
    const heading = drop.querySelector('.drop-title');
    const formats = new Set(panel.dataset.formats.split(','));
    let active = false, retry, items = [], clearButton;
    function make(tag, text, parent) {
        const el = document.createElement(tag);
        el.textContent = text;
        parent.append(el);
        return el;
    }
    const size = n => n >= 1048576 ? (n/1048576).toFixed(1)+' MB' : Math.ceil(n/1024)+' KB';
    function paint(state) {
        drop.dataset.state = state;
        heading.textContent = {idle:'اختر الملفات أو اسحبها هنا', drag:'أفلت الملفات هنا', selected:'إضافة ملفات أخرى',
            invalid:'تحقق من حجم الملفات وعددها', uploading:'جارٍ رفع الملفات…', failed:'راجع الملفات التي لم تُرفع',
            completed:'اكتمل الرفع، جارٍ التحقق…'}[state];
    }
    // Keep File references, not a mutable FileList. Safari need not support DataTransfer.
    const selected = () => items.map(item => item.file);
    function add(files) {
        if (input.disabled || active || !files.length) return;
        const key = f => JSON.stringify([f.name,f.lastModified,f.size,f.type]);
        const seen = new Set(selected().map(key));
        let repeated = false;
        for (const file of files) {
            if (seen.has(key(file))) { repeated = true; continue; }
            seen.add(key(file));
            items.push({file});
        }
        render();
        if (repeated) make('p','لم يُضف الملف المكرر مرة أخرى.',list).role='status';
        input.dispatchEvent(new Event('lc-queue',{bubbles:true}));
    }
    drop.addEventListener('dragover', e=>{ e.preventDefault(); if (!input.disabled) paint('drag'); });
    drop.addEventListener('dragleave', ()=>paint(items.length?'selected':'idle'));
    drop.addEventListener('drop', e=>{ e.preventDefault(); add(e.dataTransfer.files); });
    input.addEventListener('change',()=>{
        add(Array.from(input.files));
        input.value='';
    });
    input.addEventListener('lessonlimits',render);
    function removeItems(removing) {
        if (active || (input.disabled && !editable)) return;
        input.dispatchEvent(new Event('lc-remove'));
        if (input.disabled) return;
        for (const item of removing) {
            if (!item.slot) continue;
            // Best effort on lost acknowledgements; the signed expiry sweep is the fallback.
            fetch(panel.dataset.release,{method:'POST',credentials:'same-origin',redirect:'error',
                headers:{Accept:'application/json','Content-Type':'application/json','X-CSRF-TOKEN':csrf},
                body:JSON.stringify({upload_token:item.operation,slot:item.slot,name:item.file.name})
            }).catch(()=>{});
        }
        items=items.filter(other=>!removing.includes(other));
        render();
        input.dispatchEvent(new Event('lc-queue',{bubbles:true}));
    }
    function render() {
        urls.splice(0).forEach(url=>URL.revokeObjectURL(url));
        list.replaceChildren();
        const limits=input.dataset;
        const total=items.reduce((sum,item)=>sum+item.file.size,0);
        if (form.elements.attachment_count) form.elements.attachment_count.value=items.length;
        input.setCustomValidity(items.length>Number(limits.maxFiles)?limits.countError:
            total>Number(limits.maxTotalBytes)?limits.totalError:'');
        for (const item of items) {
            const f=item.file;
            if (!f.size || f.size>Number(input.dataset.maxFileBytes)) item.error=input.dataset.fileError;
            else if (!f.name.includes('.') || !formats.has(f.name.split('.').pop().toLowerCase())) item.error='نوع الملف غير مدعوم';
            else if ([...f.name].length>255) item.error='اسم الملف طويل جداً';
            if (item.error && !item.retryable) item.rejected=true;
        }
        const rejectedMessage='أزل الملفات المرفوضة للمتابعة.';
        if (items.some(i=>i.rejected)) input.setCustomValidity(rejectedMessage);
        else if (input.validationMessage===rejectedMessage) input.setCustomValidity('');
        const error = input.validationMessage;
        paint(error?'invalid':items.length?'selected':'idle');
        if (error && !items.some(i=>i.rejected)) make('p',error,list).role='alert';
        rows.clear();
        if (!items.length) return;
        const header=make('header','الملفات المحددة: '+items.length+' · '+size(total),list);
        clearButton=make('button','إزالة الكل',header);
        clearButton.type='button';
        clearButton.hidden=items.length<2;
        clearButton.onclick=()=>{ if (window.confirm('إزالة جميع الملفات المحددة؟')) removeItems(items); };
        items.forEach(item=>{
            const f=item.file, row=make('article','',list), type=f.name.split('.').pop().slice(0,8).toUpperCase();
            const icon=make('i',/^(mp4|mov|webm)$/i.test(type)?'▶':/^(mp3|wav|ogg)$/i.test(type)?'♫':type.slice(0,4),row);
            icon.setAttribute('aria-hidden','true');
            if (/^image\/(png|jpeg|webp|gif)$/.test(f.type) && f.size<5242880) {
                const img=document.createElement('img');
                img.alt='';
                img.onload=()=>icon.replaceChildren(img);
                img.src=URL.createObjectURL(f);
                urls.push(img.src);
            }
            const data=make('section','',row);
            make('bdi',f.name,data).dir='auto';
            make('small',size(f.size),data).dir='ltr';
            item.label=make('small',item.error || (item.ticket?'تم الرفع':''),data);
            item.label.setAttribute('role','status');
            row.dataset.state=item.error?'error':item.ticket?'ok':'idle';
            item.row=row;
            item.bar=make('progress','',data);
            item.bar.max=100;
            item.bar.value=item.ticket?100:0;
            item.bar.hidden=true;
            item.bar.setAttribute('aria-label','رفع '+f.name);
            const buttons=make('section','',row);
            item.retry=make('button','إعادة المحاولة',buttons);
            item.retry.type='button';
            item.retry.hidden=!item.retryable;
            item.retry.onclick=()=>{ if (editable && !active) return retry(item); };
            const remove=make('button','إزالة',buttons);
            remove.type='button';
            remove.setAttribute('aria-label','إزالة '+f.name);
            remove.onclick=()=>removeItems([item]);
            rows.set(item,remove);
        });
        lock(editable);
    }
    let editable=false;
    function lock(allow=false) {
        editable=allow;
        if (clearButton) clearButton.disabled=active || input.disabled;
        rows.forEach((remove,item)=>{
            remove.disabled=active || (input.disabled && !allow);
            item.retry.hidden=!item.retryable || !allow || active;
        });
    }
    function upload(item,operation,update) {
        const body = new FormData();
        item.operation=operation;
        item.error=null;
        item.retryable=false;
        item.row.dataset.state='uploading';
        const row=item.row.getBoundingClientRect?.();
        if (row && row.bottom > list.getBoundingClientRect().bottom) {
            list.scrollTop += row.bottom-list.getBoundingClientRect().bottom;
        }
        item.slot = item.slot || (crypto.randomUUID ? crypto.randomUUID() :
            'xxxxxxxx-xxxx-4xxx-yxxx-xxxxxxxxxxxx'.replace(/[xy]/g,c=>{
                const n=crypto.getRandomValues(new Uint8Array(1))[0]&15;
                return (c==='x'?n:(n&3)|8).toString(16);
            }));
        body.set('slot',item.slot);
        body.set('upload_token',operation);
        body.set('name_addition',form.elements.name_addition.value);
        body.set('attachment_count','1');
        body.append('attachments[]',item.file);
        item.retry.hidden=true;
        item.bar.hidden=false;
        item.bar.value=0;
        item.label.textContent='جارٍ الرفع…';
        return new Promise(resolve=>{
            const xhr=new XMLHttpRequest();
            xhr.open('POST',panel.dataset.transfer);
            xhr.timeout=30*60*1000;
            xhr.setRequestHeader('Accept','application/json');
            xhr.setRequestHeader('X-CSRF-TOKEN',csrf);
            xhr.responseType='json';
            let last=performance.now(), loaded=0, rate=0, samples=0;
            xhr.upload.onprogress=e=>{
                if (!e.lengthComputable) return;
                const elapsed=(performance.now()-last)/1000;
                if (elapsed>=0.5 && e.loaded>loaded) {
                    const speed=(e.loaded-loaded)/elapsed;
                    rate=rate ? 0.75*rate+0.25*speed : speed;
                    last=performance.now(); loaded=e.loaded; samples++;
                }
                const fraction=e.loaded/e.total;
                const seconds=samples>=3?Math.ceil((e.total-e.loaded)/rate):0;
                item.bar.value=Math.floor(100*fraction);
                item.label.textContent=fraction===1?'جارٍ التحقق من الملف…':item.bar.value+'%'+
                    (seconds>1?' · المتبقي نحو '+seconds+' ث':'');
                update(fraction);
            };
            xhr.onloadend=()=>{
                const result=xhr.response;
                item.bar.hidden=true;
                if (xhr.status===200 && result && typeof result.key==='string') {
                    item.ticket={slot:item.slot,key:result.key,name:item.file.name};
                    item.label.textContent='تم الرفع';
                    item.bar.value=100;
                    item.row.dataset.state='ok';
                } else {
                    const errors=xhr.status===422 && result && result.errors;
                    item.label.textContent=(errors && Object.values(errors)[0][0]) ||
                        ({401:'سجّل الدخول مجدداً',419:'انتهت الجلسة. سجّل الدخول مجدداً',413:'الملف أكبر من حد الخادم',
                            403:'لا تملك صلاحية الرفع',429:'الخادم مشغول، حاول مجدداً'}[xhr.status] || 'تعذر الرفع. تحقق من الاتصال وأعد المحاولة.');
                    if (item.label.textContent===panel.dataset.invalidType) item.label.textContent='محتوى الملف لا يطابق نوعه أو غير مدعوم.';
                    item.error=item.label.textContent;
                    item.row.dataset.state='error';
                    item.retryable=!xhr.status || xhr.status===429 || xhr.status===408 || xhr.status>=500;
                    item.rejected=!item.retryable;
                }
                resolve();
            };
            xhr.send(body);
        });
    }
    async function send(operation,say,onRetry,only) {
        if (active) return false;
        retry=onRetry;
        active=true; lock();
        const total=items.reduce((n,x)=>n+x.file.size,0);
        const done=()=>items.reduce((n,x)=>n+(x.ticket?x.file.size:0),0);
        paint('uploading');
        try {
            for (const item of items) {
                if (item.ticket || item.rejected || (only && only!==item)) continue;
                await upload(item,operation,part=>say('رفع الملفات: '+Math.floor(100*(done()+part*item.file.size)/total)+'%'));
            }
            const ok=items.every(item=>item.ticket);
            paint(ok?'completed':'failed');
            return ok;
        } finally { active=false; lock(); }
    }
    window.addEventListener('pageshow',render);
    render();
    function expire(index) {
        const item=items[index];
        if (!item) return;
        delete item.ticket;
        item.retryable=true;
        item.label.textContent='انتهت مهلة الملف. أعد رفعه.';
        item.retry.hidden=false;
        paint('failed');
    }
    return {send,lock,render,expire,selected,clear:()=>{items=[];render();},rejected:()=>items.some(i=>i.rejected),tickets:()=>items.map(i=>i.ticket),
        forget:()=>items.forEach(i=>{delete i.ticket;delete i.slot;})};
};
