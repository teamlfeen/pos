{{-- نافذة الطلب (طلب حسن 25/12، TAS-3943): الضغط على صف الطلب يفتحها بمحتوى <template data-mo-detail> للصف، وأزرار الإجراء نفسها في تذييلها --}}
<dialog id="mo-detail" class="m-auto w-full max-w-2xl rounded-2xl bg-white p-0 shadow-xl backdrop:bg-black/40 dark:bg-slate-900 dark:text-slate-100" aria-labelledby="mo-detail-title">
    <div class="flex max-h-[90vh] flex-col">
        <div class="flex items-center justify-between gap-3 border-b border-slate-200 px-5 py-3 dark:border-slate-800">
            <h3 id="mo-detail-title" class="text-lg font-bold tabular-nums"></h3>
            <button type="button" class="grid size-8 place-items-center rounded-full text-slate-400 hover:bg-slate-100 dark:hover:bg-slate-800" onclick="this.closest('dialog').close()" aria-label="{{ __('إغلاق') }}">✕</button>
        </div>
        <div id="mo-detail-body" class="flex-1 overflow-y-auto px-5 py-4"></div>
        <div id="mo-detail-actions" class="flex flex-wrap items-center justify-end gap-2 border-t border-slate-200 bg-slate-50 px-5 py-3 dark:border-slate-800 dark:bg-slate-900/60"></div>
    </div>
</dialog>
<script>
(() => {
    const dlg = document.getElementById('mo-detail'), body = document.getElementById('mo-detail-body'), bar = document.getElementById('mo-detail-actions');
    const open = key => {
        const tpl = document.querySelector(`template[data-mo-detail="${CSS.escape(key)}"]`); if (!tpl) return;
        body.replaceChildren(tpl.content.cloneNode(true));
        document.getElementById('mo-detail-title').textContent = body.querySelector('[data-mo-title]')?.textContent.trim() || '';
        const acts = body.querySelector('[data-mo-actions]');
        bar.replaceChildren(...(acts ? acts.childNodes : []));
        acts?.remove();
        dlg.showModal();
    };
    // الصف كله يفتح النافذة، إلا الأزرار والروابط والنماذج داخله
    document.addEventListener('click', e => {
        const row = e.target.closest('[data-mo-open]');
        if (!row || e.target.closest('a, button, form, input, select, label')) return;
        open(row.dataset.moOpen);
    });
    document.addEventListener('keydown', e => {
        const row = e.target.closest?.('[data-mo-open]');
        if (row && e.target === row && (e.key === 'Enter' || e.key === ' ')) { e.preventDefault(); open(row.dataset.moOpen); }
    });
})();
</script>
