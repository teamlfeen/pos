{{-- نافذة «العقود» في نقطة التأجير (طلب حسن 09/12) كنافذة الفواتير في نقطة البيع: آخر عقد على الفرع بزر طباعته، ثم العقود بالحالة مع البحث.
     لكل عقد إجراؤه على الصندوق (تسليم المحجوز، وإرجاع المؤجَّر، وتمديده)، وطباعة العقد وفاتورته، وتفاصيله. $register الصندوق --}}
@php $ctBtn = 'rounded-lg border border-slate-200 px-2.5 py-1 text-xs font-semibold hover:border-slate-400 dark:border-slate-700 dark:hover:border-slate-500'; @endphp
<dialog id="ctDlg" class="m-auto w-full max-w-3xl rounded-2xl bg-white p-5 shadow-xl backdrop:bg-black/40 dark:bg-slate-900 dark:text-slate-100" aria-labelledby="ctTitle">
    <div class="mb-3 flex items-center justify-between gap-3"><h3 id="ctTitle" class="text-lg font-bold">{{ __('العقود') }}</h3><button type="button" class="text-slate-400" onclick="this.closest('dialog').close()" aria-label="{{ __('إغلاق') }}">✕</button></div>
    <div id="ctLast" class="mb-4 hidden items-center gap-3 rounded-xl border border-slate-200 bg-slate-50 p-3 dark:border-slate-700 dark:bg-slate-800/60"></div>
    <div class="mb-3 space-y-2">
        <div class="relative">
            <svg class="pointer-events-none absolute start-3 top-1/2 size-4 -translate-y-1/2 text-slate-400" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path stroke-linecap="round" d="m20 20-3.5-3.5"/></svg>
            <input id="ctQ" type="search" class="input !ps-9" autocomplete="off" placeholder="{{ __('رقم العقد أو العميل أو الجوال أو الرقم التسلسلي') }}" aria-label="{{ __('بحث في العقود') }}" dir="auto">
        </div>
        <div class="flex gap-1 overflow-x-auto rounded-xl bg-slate-100 p-1 dark:bg-slate-800" role="radiogroup" aria-label="{{ __('الحالة') }}" id="ctState">
            @foreach (['open' => 'المفتوحة', 'reserved' => 'محجوز', 'active' => 'مؤجَّر', 'overdue' => 'متأخر', 'returned' => 'مُرجَع', 'all' => 'الكل'] as $k => $l)
                <button type="button" role="radio" data-state="{{ $k }}" class="flex shrink-0 items-center gap-1.5 whitespace-nowrap rounded-lg px-3 py-1.5 text-sm text-slate-500 aria-checked:bg-white aria-checked:font-semibold aria-checked:text-slate-900 aria-checked:shadow-sm dark:aria-checked:bg-slate-950 dark:aria-checked:text-white">{{ __($l) }}<span class="hidden rounded-full bg-slate-200 px-1.5 text-[11px] tabular-nums dark:bg-slate-700" data-count="{{ $k }}"></span></button>
            @endforeach
        </div>
    </div>
    <div id="ctList" class="max-h-[50vh] divide-y divide-slate-100 overflow-y-auto rounded-xl border border-slate-200 dark:divide-slate-800 dark:border-slate-700" aria-live="polite"></div>
    <button type="button" id="ctMore" class="btn btn-ghost mt-2 hidden w-full text-sm">{{ __('عرض المزيد') }}</button>
    <div class="mt-3 flex flex-wrap items-center gap-x-4 gap-y-1 border-t border-slate-100 pt-3 text-sm dark:border-slate-800">
        <a href="{{ route('rentals.index') }}" class="text-slate-500 underline-offset-4 hover:text-slate-900 hover:underline dark:hover:text-white" data-ws="same" onclick="document.getElementById('ctDlg').close(); return RP.frame(event)">{{ __('عقود الإيجار') }}</a>
        <a href="{{ route('rentals.calendar') }}" class="text-slate-500 underline-offset-4 hover:text-slate-900 hover:underline dark:hover:text-white" data-ws="same" onclick="document.getElementById('ctDlg').close(); return RP.frame(event)">{{ __('تقويم التوفر') }}</a>
        @if (auth()->user()->can('stock') || auth()->user()->can('settings'))<a href="{{ route('rentals.items') }}" class="text-slate-500 underline-offset-4 hover:text-slate-900 hover:underline dark:hover:text-white" data-ws="same" onclick="document.getElementById('ctDlg').close(); return RP.frame(event)">{{ __('المعدات وأسعارها') }}</a>@endif
        <span class="ms-auto text-xs text-slate-400 max-sm:hidden"><kbd class="kbd">Alt+R</kbd></span>
    </div>
    <template id="ctSar"><x-sar class="text-[0.85em] opacity-70" /></template>
</dialog>
<script>
window.RPC = (() => {
    const $ = (id) => document.getElementById(id), URL_ = @js(route('rentals.pos.contracts')), REG = @js($register->id), BTN = @js($ctBtn);
    const esc = (s) => String(s ?? '').replace(/[&<>"']/g, (c) => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'}[c]));
    const money = (n) => (Math.round((+n || 0) * 100) / 100).toLocaleString('en-US', {minimumFractionDigits: 2, maximumFractionDigits: 2});
    const sar = (n) => `<span class="whitespace-nowrap tabular-nums">${money(n)} ${$('ctSar').innerHTML}</span>`;
    const ACT = {pickup: __('تسليم المعدات'), return: __('إرجاع المعدات'), view: __('فتح')};
    let state = 'open', page = 1, timer = null, rows = [];
    const go = (r, act) => { location.href = r.open_url + (act ? '&do=' + act : ''); };
    const printInv = (r) => typeof lfeenPrint === 'function' ? lfeenPrint('invoice', r.invoice_url, {title: __('فاتورة :n').replace(':n', r.number)}) : window.open(r.invoice_url, '_blank');
    function row(r) {
        const i = rows.push(r) - 1;
        return `<div class="flex flex-wrap items-center gap-x-3 gap-y-2 px-3 py-3 hover:bg-slate-50 dark:hover:bg-slate-800/40" data-ct-row="${esc(r.number)}">
            <button type="button" class="min-w-0 flex-1 basis-56 text-start" data-ct="${i}" data-do="open" title="${esc(__('فتح على الصندوق'))}">
                <div class="flex flex-wrap items-center gap-2"><b dir="ltr" class="tabular-nums">${esc(r.number)}</b><span class="badge ${esc(r.badge)}">${esc(r.label)}</span></div>
                <div class="truncate text-xs text-slate-500">${esc(r.party || '—')}${r.phone ? ' · <span dir="ltr">' + esc(r.phone) + '</span>' : ''}</div>
                <div class="truncate text-xs text-slate-400"><bdi dir="ltr" class="tabular-nums text-slate-500">${esc(r.from)} → ${esc(r.to)}</bdi>${r.items ? ' · ' + esc(r.items) : ''}</div>
            </button>
            <div class="shrink-0 text-end"><b>${sar(r.total)}</b>${r.held > 0 ? `<div class="text-[11px] text-slate-500">${esc(__('التأمين لدينا'))} ${money(r.held)}</div>` : ''}</div>
            <div class="flex shrink-0 flex-wrap gap-1.5">
                ${r.action !== 'view' ? `<button type="button" class="rounded-lg bg-brand-600 px-2.5 py-1 text-xs font-semibold text-on-brand hover:bg-brand-700" data-ct="${i}" data-do="${r.action}">${esc(ACT[r.action])}</button>` : ''}
                ${r.can_extend ? `<button type="button" class="${BTN}" data-ct="${i}" data-do="extend">${esc(__('تمديد'))}</button>` : ''}
                <button type="button" class="${BTN}" data-ct="${i}" data-do="print">${esc(__('العقد'))}</button>
                ${r.invoice_url ? `<button type="button" class="${BTN}" data-ct="${i}" data-do="invoice">${esc(__('الفاتورة'))}</button>` : ''}
                <button type="button" class="${BTN}" data-ct="${i}" data-do="open">${esc(ACT.view)}</button>
            </div></div>`;
    }
    async function load(append = false) {
        if (!append) { page = 1; rows = []; $('ctList').innerHTML = `<p class="p-6 text-center text-sm text-slate-500">${esc(__('جارٍ التحميل…'))}</p>`; }
        document.querySelectorAll('#ctState [data-state]').forEach((b) => b.setAttribute('aria-checked', b.dataset.state === state));
        const q = $('ctQ').value.trim();
        try {
            const r = await fetch(URL_ + '?' + new URLSearchParams({register: REG, state, q, page}), {headers: {Accept: 'application/json'}});
            if (!r.ok) throw new Error(__('تعذّر تحميل العقود'));
            const d = await r.json();
            Object.entries(d.counts || {}).forEach(([k, n]) => { const c = document.querySelector(`#ctState [data-count="${k}"]`); if (c) { c.textContent = n; c.classList.toggle('hidden', !n); } });
            if (!append) {
                const l = d.last;
                if (l) {
                    const li = rows.push(l) - 1;
                    $('ctLast').innerHTML = `<span class="grid size-10 shrink-0 place-items-center rounded-lg bg-slate-900 text-white dark:bg-white dark:text-slate-900"><svg class="size-5" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linejoin="round" d="M7 3h7l5 5v13H7z"/><path d="M14 3v5h5M10 13h6M10 17h6"/></svg></span>
                        <div class="min-w-0 flex-1"><div class="text-xs text-slate-500">${esc(__('آخر عقد على هذا الفرع'))}</div><div class="truncate"><b dir="ltr" class="tabular-nums">${esc(l.number)}</b> · <span class="badge ${esc(l.badge)}">${esc(l.label)}</span> · ${esc(l.party || '—')} · <b>${sar(l.total)}</b></div></div>
                        <button type="button" class="btn btn-primary shrink-0 !px-4" data-ct="${li}" data-do="print">${esc(__('طباعة العقد'))}</button>`;
                }
                $('ctLast').classList.toggle('hidden', !l); $('ctLast').classList.toggle('flex', !!l);
            }
            const html = d.items.map(row).join('');
            if (append) $('ctList').insertAdjacentHTML('beforeend', html);
            else $('ctList').innerHTML = html || `<p class="p-6 text-center text-sm text-slate-500">${esc(q ? __('لا توجد عقود مطابقة.') : state === 'open' ? __('لا توجد عقود مفتوحة على هذا الفرع.') : __('لا توجد عقود.'))}</p>`;
            $('ctMore').classList.toggle('hidden', !d.more);
        } catch (e) { $('ctList').innerHTML = `<p class="p-6 text-center text-sm text-rose-600">${esc(e.message)}</p>`; }
    }
    $('ctQ').addEventListener('input', () => { clearTimeout(timer); timer = setTimeout(() => load(), 250); });
    // Enter يفتح أول عقد في القائمة على الصندوق
    $('ctQ').addEventListener('keydown', (e) => { if (e.key !== 'Enter') return; e.preventDefault(); const m = $('ctList').querySelector('[data-ct]'); if (m) go(rows[+m.dataset.ct]); });
    $('ctState').addEventListener('click', (e) => { const b = e.target.closest('[data-state]'); if (b) { state = b.dataset.state; load(); } });
    $('ctMore').addEventListener('click', () => { page++; load(true); });
    $('ctDlg').addEventListener('click', (e) => {
        if (e.target === $('ctDlg')) return $('ctDlg').close();
        const b = e.target.closest('[data-ct]'); if (!b) return;
        const r = rows[+b.dataset.ct], d = b.dataset.do;
        if (d === 'print') return window.open(r.print_url, '_blank');
        if (d === 'invoice') return printInv(r);
        go(r, ['pickup', 'return', 'extend'].includes(d) ? d : null);
    });
    function open(q = '') { $('ctQ').value = q; state = 'open'; $('ctDlg').showModal(); $('ctQ').focus(); load(); }
    return {open};
})();
</script>
