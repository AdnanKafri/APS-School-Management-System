(() => {
    'use strict';
    const modal = document.getElementById('user_name_modal');
    const template = document.getElementById('student-account-card');
    const url = template.content.querySelector('[data-login-url]').textContent;
    const fields = {name: '#name_share', email: '#username_share', password: '#pass_share'};
    const feedback = modal.querySelector('[data-account-feedback]');
    let selection = 0, active = false, frame;
    function cleanup() {
        if (frame) frame.remove();
        frame = null;
    }
    function reset() {
        selection++;
        active = false;
        cleanup();
        feedback.textContent = '';
        Object.values(fields).forEach(id => { modal.querySelector(id).textContent = ''; });
    }
    $(modal).on('show.bs.modal', event => {
        reset();
        const trigger = event.relatedTarget;
        if (!trigger || !trigger.matches('.share_teacher')) { event.preventDefault(); return; }
        active = true;
        const values = {name:trigger.dataset.name, email:trigger.dataset.username, password:trigger.dataset.pass};
        Object.keys(fields).forEach(key => { modal.querySelector(fields[key]).textContent = values[key] || 'غير متوفر'; });
    }).on('hide.bs.modal', reset);

    // Plain-text template for a family message; never sent by the application.
    function message() {
        const read = key => modal.querySelector(fields[key]).textContent;
        return `أهلاً بكم في البوابة الإلكترونية لمدرسة الأدهم الخاصة 🌷

يسرّنا تزويدكم ببيانات حساب الطالب لمتابعة العلامات والدروس والمحتوى التعليمي عبر موقع المدرسة.

👤 اسم الطالب: ${read('name')}
📧 البريد الإلكتروني: ${read('email')}
🔑 كلمة المرور: ${read('password')}

🔗 رابط تسجيل الدخول:
${url}

طريقة تسجيل الدخول:
1. افتح الرابط أعلاه.
2. أدخل البريد الإلكتروني وكلمة المرور.
3. فعّل خيار «تذكرني» إذا كنت ترغب بالبقاء مسجلاً على جهازك الشخصي.
4. اضغط على «تسجيل الدخول» للوصول إلى بوابة الطالب.

في حال مواجهة أي مشكلة، يرجى التواصل مع الدعم الفني على الرقم:
0940501503

مع تمنياتنا لكم بالتوفيق والنجاح.
مدرسة الأدهم الخاصة`;
    }
    modal.querySelector('[data-account-copy]').addEventListener('click', async event => {
        if (!active) return;
        const version = selection, button = event.currentTarget;
        let copied = false;
        try {
            await navigator.clipboard.writeText(message());
            copied = true;
        } catch (_) {
            if (version !== selection) return;
            const input = document.createElement('textarea');
            try {
                input.style.cssText = 'position:fixed;opacity:0';
                input.value = message();
                modal.appendChild(input);
                input.select();
                copied = document.execCommand('copy');
            } catch (_) { /* Browser denied clipboard access. */ }
            finally { input.remove(); button.focus(); }
        }
        if (version !== selection) return;
        if (!copied) {
            feedback.textContent = 'تعذر النسخ. تحقق من إذن الحافظة ثم أعد المحاولة.';
            return;
        }
        $(modal).one('hidden.bs.modal', () => {
            toastr.success('تم نسخ رسالة بيانات الطالب، وهي جاهزة للمشاركة.', 'تم النسخ بنجاح', {
                positionClass: 'toast-top-left', rtl: true, timeOut: 3000, hideDuration: 200
            });
        }).modal('hide');
    });
    modal.querySelector('[data-account-print]').addEventListener('click', async () => {
        if (!active || frame) return;
        const version = selection;
        try {
            frame = document.createElement('iframe');
            frame.title = 'بطاقة بيانات الدخول';
            frame.style.cssText = 'position:fixed;width:1px;height:1px;border:0;opacity:0;pointer-events:none';
            frame.tabIndex = -1;
            document.body.appendChild(frame);
            const doc = frame.contentDocument, win = frame.contentWindow;
            doc.documentElement.lang = 'ar';
            doc.documentElement.dir = 'rtl';
            doc.title = frame.title;
            doc.body.appendChild(doc.importNode(template.content,true));
            Object.keys(fields).forEach(key => {
                doc.querySelector('[data-field='+key+']').textContent = modal.querySelector(fields[key]).textContent;
            });
            await Promise.all(Array.from(doc.images, img => img.decode()));
            if (version !== selection) return;
            win.addEventListener('afterprint', cleanup, {once:true});
            win.focus();
            win.print();
        } catch (_) {
            if (version === selection) {
                cleanup();
                feedback.textContent = 'تعذر تجهيز البطاقة للطباعة. أعد المحاولة.';
            }
        }
    });
})();
