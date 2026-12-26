// حقول البريد: حروف الاتجاه والمسافات الخفية (U+200E وأخواتها) تأتي مع النسخ من نص عربي أو من الملء التلقائي، فيرفض المتصفح
// العنوان برسالة غامضة («A part followed by '@' should not contain the symbol»). تُحذف عند الكتابة واللصق، وعند الإرسال
// لقيمة وضعها سكربت أو القالب. نص عادي بلا import، فيُستورد في app.js ويُضمَّن كما هو في الصفحات العامة (partials/input-clean)
(() => {
    if (window.__inputClean) return;
    window.__inputClean = true;
    const HIDDEN = /[\s­؜᠎​-‏‪-‮⁠-⁤⁦-⁩﻿]/g;
    const clean = (el) => {
        if (!(el instanceof HTMLInputElement) || el.type !== 'email' || !el.value) return false;
        const v = el.value.replace(HIDDEN, '');
        if (v === el.value) return false;
        el.value = v;
        return true;
    };
    ['input', 'change', 'focusout'].forEach((t) => document.addEventListener(t, (e) => clean(e.target), true));
    // التحقق يسبق حدث الإرسال: الحقل المرفوض يُنظَّف، وإن صار صالحًا يُعاد الإرسال بدل رسالة الخطأ
    document.addEventListener('invalid', (e) => {
        const el = e.target;
        if (!clean(el) || !el.checkValidity()) return;
        e.preventDefault();
        if (el.form && !el.form.__cleanRetry) {
            el.form.__cleanRetry = true;
            setTimeout(() => { el.form.requestSubmit ? el.form.requestSubmit() : el.form.submit(); el.form.__cleanRetry = false; });
        }
    }, true);
})();
