{{-- سجل الطلب (TAS-3928) --}}
<dialog id="mo-history" class="m-auto w-full max-w-lg rounded-2xl bg-white p-0 shadow-xl backdrop:bg-black/40 dark:bg-slate-900 dark:text-slate-100" aria-labelledby="mo-history-title">
    <div class="flex items-center justify-between gap-3 border-b border-slate-200 px-5 py-3 dark:border-slate-800">
        <h3 id="mo-history-title" class="text-lg font-bold">{{ __('سجل الطلب') }}</h3>
        <button type="button" class="grid size-8 place-items-center rounded-full text-slate-400 hover:bg-slate-100 dark:hover:bg-slate-800" onclick="this.closest('dialog').close()" aria-label="{{ __('إغلاق') }}">✕</button>
    </div>
    <ol id="mo-history-list" class="m-5 max-h-[65vh] space-y-3 overflow-y-auto border-s-2 border-slate-200 ps-4 dark:border-slate-700"></ol>
</dialog>
<script>
(() => {
    const dlg = document.getElementById('mo-history'), list = document.getElementById('mo-history-list');
    const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'}[c]));
    const when = iso => new Date(iso).toLocaleString('en-GB', {year: 'numeric', month: '2-digit', day: '2-digit', hour: '2-digit', minute: '2-digit', hour12: false}).replace(',', ''); // «25/12/2026 13:30» كما في تذكرة المطبخ، فلا ينقلب ترتيبه على الجوال
    document.addEventListener('click', async e => {
        const b = e.target.closest('[data-history]'); if (!b) return;
        list.innerHTML = `<li class="text-sm text-slate-500">${__('جارٍ التحميل…')}</li>`; dlg.showModal();
        try {
            const r = await fetch(b.dataset.history, {headers: {Accept: 'application/json'}}); if (!r.ok) throw 0;
            const d = await r.json();
            document.getElementById('mo-history-title').textContent = `${__('سجل الطلب')} — ${d.title}`;
            list.innerHTML = d.rows.map(h => `<li class="relative text-sm"><span class="absolute -start-[1.4rem] top-1.5 size-2.5 rounded-full bg-slate-900 dark:bg-white"></span>
                <div class="flex flex-wrap items-baseline justify-between gap-x-3"><b>${esc(h.title)}</b><span class="whitespace-nowrap text-xs tabular-nums text-slate-500" dir="ltr">${when(h.at)}</span></div>
                ${h.by || h.note ? `<div class="text-xs text-slate-500">${esc(h.by || '')}${h.by && h.note ? ' — ' : ''}${esc(h.note || '')}</div>` : ''}</li>`).join('');
        } catch { list.innerHTML = `<li class="text-sm">${__('تعذّر تحميل السجل. أعد المحاولة.')}</li>`; }
    });
})();
</script>
