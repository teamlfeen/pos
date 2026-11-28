<script>
    // تعبئة نافذة الإضافة/التعديل: التعديل = معه رابط، والقيم بدون رابط = إضافة بقيم مبدئية (method 'POST' = إضافة على رابط خاص)
    function openForm(id, values = null, action = null, method = null) {
        const dialog = document.getElementById(id), form = dialog.querySelector('form');
        form.reset();
        form.action = action || form.dataset.storeAction;
        const editing = !!action && method !== 'POST';
        form.elements._method.value = editing ? 'PUT' : 'POST';
        for (const [name, value] of Object.entries(values || {})) {
            let el = form.elements[name] ?? form.elements[name + '[]'];
            // مجموعة اختيارات (مثل أيام الإجازة الأسبوعية): القيمة مصفوفة
            if (Array.isArray(value) && el) { (el instanceof RadioNodeList ? [...el] : [el]).forEach(c => c.checked = value.map(String).includes(c.value)); continue; }
            if (el instanceof RadioNodeList && [...el].every(e => e.type === 'radio')) { el.value = value ?? ''; continue; }
            if (el instanceof RadioNodeList) el = [...el].find(e => e.type === 'checkbox') || el[0];
            if (!el) continue;
            if (el.type === 'checkbox') el.checked = !!value; else el.value = value ?? '';
        }
        dialog.querySelector('[data-title]').textContent = (editing ? __('تعديل :label') : __('إضافة :label')).replace(':label', dialog.dataset.label);
        form.querySelectorAll('[data-on-open]').forEach(el => el.dispatchEvent(new Event('change')));
        dialog.showModal();
    }
</script>
