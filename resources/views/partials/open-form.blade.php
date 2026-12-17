{{-- خطأ تحقق من نافذة: تُعاد بما كُتب فيها (لكل التخطيطات: التاجر والمنصة) --}}
@if ($errors->any() && old('_fd'))
@php
    $fdError = ['id' => old('_fd'), 'action' => old('_fd_action'), 'method' => old('_method'), 'values' => collect(session()->getOldInput())->except(['_token', '_fd', '_fd_action', '_method'])->all(), 'errors' => $errors->getMessages()];
@endphp
<script>window.FD_ERROR = {!! json_encode($fdError, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) !!};</script>
@endif
<script>
    // تعبئة نافذة الإضافة/التعديل: التعديل = معه رابط، والقيم بدون رابط = إضافة بقيم مبدئية (method 'POST' = إضافة على رابط خاص)
    function openForm(id, values = null, action = null, method = null) {
        const dialog = document.getElementById(id), form = dialog.querySelector('form');
        form.reset();
        form.action = action || form.dataset.storeAction;
        const editing = !!action && method !== 'POST';
        form.elements._method.value = editing ? 'PUT' : 'POST';
        // إجباري عند الإضافة فقط (مثل ملف البنر: عند التعديل يبقى الملف الحالي)
        form.querySelectorAll('[data-required-new]').forEach(el => el.required = !editing);
        for (const [name, value] of Object.entries(values || {})) {
            let el = form.elements[name] ?? form.elements[name + '[]'];
            // مجموعة اختيارات (مثل أيام الإجازة الأسبوعية): القيمة مصفوفة
            if (Array.isArray(value) && el) { (el instanceof RadioNodeList ? [...el] : [el]).forEach(c => c.checked = value.map(String).includes(c.value)); continue; }
            if (el instanceof RadioNodeList && [...el].every(e => e.type === 'radio')) { el.value = value ?? ''; continue; }
            if (el instanceof RadioNodeList) el = [...el].find(e => e.type === 'checkbox') || el[0];
            if (!el) continue;
            if (el.type === 'checkbox') el.checked = !!value && value !== '0'; else el.value = value ?? '';
        }
        dialog.querySelector('[data-title]').textContent = dialog.dataset.fixedTitle || (editing ? __('تعديل :label') : __('إضافة :label')).replace(':label', dialog.dataset.label);
        form.querySelectorAll('[data-on-open]').forEach(el => el.dispatchEvent(new Event('change')));
        fieldWhen(form);
        dialog.showModal();
    }
    // حقل مشروط داخل النافذة: data-when="type=percent,amount" يظهر حين تكون قيمة الحقل إحدى القيم، ويتعطل وهو مخفي (أقسام fd-sec لها تاباتها)
    function fieldWhen(form) {
        form.querySelectorAll('[data-when]:not(.fd-sec)').forEach(el => {
            const [k, list] = el.dataset.when.split('=');
            const f = form.elements[k], on = list.split(',').includes(f ? String(f.value) : '');
            el.hidden = !on;
            (el.matches('input,select,textarea') ? [el] : el.querySelectorAll('input,select,textarea')).forEach(i => i.disabled = !on);
        });
    }
    document.addEventListener('change', (e) => { const form = e.target.closest?.('form'); if (form?.querySelector('[data-when]:not(.fd-sec)')) fieldWhen(form); });
    // الحفظ يحفظ رابط النافذة (إضافة أو تعديل) لتعود إليه إن رجع الخادم بخطأ
    document.addEventListener('submit', (e) => { const a = e.target.elements?._fd_action; if (a) a.value = e.target.action; }, true);
    // خطأ في الحفظ: تُفتح النافذة نفسها بما كُتب فيها، وتظهر كل رسالة تحت حقلها (وفي أعلى النافذة ما لا حقل له)، ويُفتح تبويب أول خطأ
    addEventListener('DOMContentLoaded', () => {
        const E = window.FD_ERROR, dialog = E && document.getElementById(E.id);
        if (!dialog) return;
        const flat = (v, k, out) => { if (v && typeof v === 'object' && !Array.isArray(v)) Object.entries(v).forEach(([kk, vv]) => flat(vv, k ? `${k}[${kk}]` : kk, out)); else out[k] = v; return out; };
        const editing = E.method === 'PUT' || E.method === 'PATCH';
        const reopen = (window.FD_REOPEN || {})[E.id];
        reopen ? reopen(E.values, editing ? E.action : null) : openForm(E.id, flat(E.values, '', {}), E.action || null, editing ? null : 'POST');
        if (!dialog.open) dialog.showModal();
        // نافذة تعيد بناء حقولها بعد الفتح (سطور عقد الإيجار، TAS-2755): تُعرض الأخطاء بعد اكتمال البناء، وإلا وُضعت تحت حقول تُحذف
        reopen ? setTimeout(() => fdShowErrors(dialog, E)) : fdShowErrors(dialog, E);
    });
    function fdShowErrors(dialog, E) {
        const form = dialog.querySelector('form'), loose = [];
        let first = null;
        for (const [key, msgs] of Object.entries(E.errors)) {
            const name = key.split('.').map((p, i) => (i ? `[${p}]` : p)).join('');
            const el = form.elements[name] ?? form.elements[name + '[]'] ?? form.querySelector(`[name^="${name}["]`);
            const field = el instanceof RadioNodeList ? el[0] : el;
            if (!field || field.type === 'hidden') { loose.push(msgs[0]); continue; }
            field.setAttribute('aria-invalid', 'true');
            const box = field.closest('label, div') || field;
            const p = document.createElement('p'); p.className = 'fd-err mt-1 text-xs text-rose-600 dark:text-rose-400'; p.textContent = msgs[0];
            box.append(p);
            field.addEventListener('input', () => { p.remove(); field.removeAttribute('aria-invalid'); }, { once: true });
            first ??= field;
        }
        if (loose.length) {
            const d = document.createElement('div'); d.className = 'col-span-full rounded-xl border border-rose-200 bg-rose-50 px-3 py-2 text-sm text-rose-700 dark:border-rose-900 dark:bg-rose-950 dark:text-rose-300';
            d.innerHTML = loose.map((m) => `<div>${m.replace(/</g, '&lt;')}</div>`).join('');
            dialog.querySelector('[data-fd-body]').prepend(d);
        }
        setTimeout(() => { dialog.showTabOf?.(first); (first || form).focus?.(); }, 50); // بعد إعادة ضبط التبويب عند الفتح
        document.querySelector('[data-fd-banner]')?.remove(); // الرسالة صارت داخل النافذة
    }
</script>
