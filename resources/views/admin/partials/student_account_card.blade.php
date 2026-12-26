<template id="student-account-card">
    <article lang="ar" dir="rtl">
        <style>
            @page { size: 210mm 148mm; margin: 0; }
            * { box-sizing: border-box; }
            body { margin: 0; color: #172945; font: 10.5pt/1.55 Tahoma, Arial, sans-serif; }
            article {
                width: 210mm; min-height: 147.5mm; padding: 8mm 10mm;
                display: grid; grid-template-rows: auto 1fr auto; gap: 5mm;
                --navy: #001586; --line: #b7c6db;
            }
            header, footer, section { display: flex; align-items: center; gap: 4mm; }
            header { border-bottom: 1.2mm solid var(--navy); padding-bottom: 3mm; }
            header img { width: 22mm; height: 19mm; object-fit: contain; }
            header strong { font-size: 15pt; color: var(--navy); }
            h1 { margin: 0 auto 0 0; font-size: 16pt; color: var(--navy); }
            main { display: grid; grid-template-columns: 44% 1fr; gap: 6mm; align-items: stretch; }
            dl {
                margin: 0; padding: 3mm 5mm; border: 1px solid var(--line); border-radius: 3mm;
                display: flex; flex-direction: column; justify-content: space-evenly;
            }
            dt { font-weight: bold; color: #435571; font-size: 9pt; }
            dd { margin: 1mm 0 0; font-size: 12pt; font-weight: bold; line-height: 1.35;
                white-space: pre-wrap; overflow-wrap: anywhere; }
            dl div + div { padding-top: 2mm; border-top: 1px solid var(--line); }
            dl div:not(:last-child) { padding-bottom: 2mm; }
            dd[dir=ltr] { text-align: right; font: bold 11pt/1.35 Consolas, monospace; }
            dd[data-field=email] { font-size: 10pt; }
            aside { align-self: center; }
            h2 { font-size: 13pt; margin: 0 0 2mm; color: var(--navy); }
            ol { margin: 0; padding: 0; list-style: none; font-size: 10pt; }
            li { display: flex; gap: 1.5mm; margin: 0 0 2mm; }
            li b { color: var(--navy); }
            figure { flex: 0 0 34mm; margin: 0; text-align: center; font-size: 9pt; font-weight: bold; }
            figure img { width: 34mm; height: 34mm; display: block; }
            [data-login-url] { display: block; margin-top: 3mm; padding-top: 3mm; border-top: 1px solid var(--line);
                color: var(--navy); font: bold 11pt Consolas, monospace; text-align: center; }
            footer { border-top: 1px solid var(--line); padding-top: 3mm; justify-content: space-between; font-size: 9pt; }
            footer strong { color: var(--navy); font-size: 10pt; }
        </style>
        <header><img src="{{ asset('assets/images/school/adham_black.png') }}" alt="شعار المدرسة">
            <div><strong>مدرسة الأدهم الخاصة</strong><br>البوابة الإلكترونية للطلاب</div>
            <h1>بطاقة بيانات الدخول</h1>
        </header>
        <main>
            <dl><div><dt>اسم الطالب</dt><dd data-field="name"></dd></div>
                <div><dt>البريد الإلكتروني</dt><dd dir="ltr" data-field="email"></dd></div>
                <div><dt>كلمة المرور</dt><dd dir="ltr" data-field="password"></dd></div></dl>
            <aside>
                <h2>طريقة تسجيل الدخول</h2>
                <section>
                    <ol>
                        <li><b>١.</b><span>ادخل إلى موقع المدرسة من خلال مسح رمز QR أو الرابط أدناه.</span></li>
                        <li><b>٢.</b><span>أدخل البريد الإلكتروني وكلمة المرور.</span></li>
                        <li><b>٣.</b><span>فعّل خيار «تذكرني» على جهازك الشخصي إذا رغبت.</span></li>
                        <li><b>٤.</b><span>اضغط على «تسجيل الدخول» للوصول إلى بوابة الطالب.</span></li>
                    </ol>
                    <figure>
                        <img src="{{ asset('assets/images/school/student-login-qr.png') }}" alt="رمز رابط تسجيل الدخول">
                        <figcaption>امسح الرمز للدخول إلى موقع المدرسة</figcaption>
                    </figure>
                </section>
                <bdi dir="ltr" data-login-url>https://aladhamedu.com/ar/adh-login</bdi>
            </aside>
        </main>
        <footer>
            <strong>الدعم الفني: <bdi dir="ltr">0940501503</bdi></strong>
            <span>يرجى الاحتفاظ ببيانات الدخول في مكان آمن.</span>
            <span>مع تمنياتنا لكم بالتوفيق والنجاح.</span>
        </footer>
    </article>
</template>
<script defer src="{{ asset('assets/admin/js/student-account-card.js') }}?v=2"></script>
