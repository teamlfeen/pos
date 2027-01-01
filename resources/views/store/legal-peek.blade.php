{{-- نافذة الشروط وسياسة الخصوصية: أي رابط عليه data-legal-peek يُفتح فيها (نافذة الدخول، وموافقة إتمام الطلب) --}}
@once
<dialog id="legalDlg" class="pv-dlg" aria-label="{{ __('الشروط وسياسة الخصوصية') }}"></dialog>
<script>
(() => {
    const dlg = document.getElementById('legalDlg');
    dlg.addEventListener('click', e => { if (e.target === dlg || e.target.closest('[data-peek-close]')) dlg.close(); });
    // أقسام الصفحة داخل النافذة: تمرير إلى القسم دون تغيير عنوان الصفحة
    dlg.addEventListener('click', e => { const a = e.target.closest('a[data-legal-jump]'); if (!a) return; e.preventDefault(); dlg.querySelector(a.getAttribute('href'))?.scrollIntoView({block: 'start', behavior: 'smooth'}); });
    document.addEventListener('click', async e => {
        const a = e.target.closest('a[data-legal-peek]');
        if (!a || e.ctrlKey || e.metaKey || e.shiftKey) return;
        e.preventDefault();
        dlg.innerHTML = `<div class="grid h-48 place-items-center text-sm text-slate-500">${__('جارٍ التحميل…')}</div>`;
        if (!dlg.open) dlg.showModal();
        try {
            const r = await fetch(a.href, {headers: {'X-Peek': '1', Accept: 'text/html'}, credentials: 'same-origin'});
            if (!r.ok || r.redirected) throw 0;
            dlg.innerHTML = await r.text();
            dlg.querySelector('[data-peek-close]')?.focus();
        } catch { dlg.close(); window.open(a.href, '_blank', 'noopener'); }
    });
})();
</script>
@endonce
