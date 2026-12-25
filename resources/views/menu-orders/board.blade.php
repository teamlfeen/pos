{{-- لوحة متابعة الطلبات (TAS-3935): عمود لكل مرحلة، ومدة كل طلب فيها بوحدتها، وتحديث تلقائي --}}
<div id="obStatus" class="mb-2 text-xs text-slate-500" aria-live="polite"></div>
<div class="grid gap-3 md:grid-cols-2 xl:grid-cols-3 2xl:grid-cols-5" data-order-board>
    @foreach (\App\Services\OrderBoard::STAGES as $k => $l)
        <section class="min-w-0 rounded-2xl border border-slate-200 p-2 dark:border-slate-800 {{ $k === 'late' ? 'border-2 !border-slate-900 dark:!border-white' : '' }}" aria-labelledby="ob-{{ $k }}">
            <h2 id="ob-{{ $k }}" class="mb-2 flex items-center gap-2 px-1 text-sm font-bold">{{ __($l) }} <span class="badge tabular-nums {{ $k === 'late' ? 'badge-bad' : '' }}" data-ob-count="{{ $k }}">0</span></h2>
            <div class="space-y-2" data-ob-col="{{ $k }}"></div>
        </section>
    @endforeach
</div>
<p class="mt-3 text-xs text-slate-500">{{ __('متأخر: بانتظار القبول أكثر من :a دقائق، أو في المطبخ أطول من مدة التحضير، أو جاهز ولم يُسلَّم بعد :r دقيقة.', ['a' => \App\Services\OrderBoard::LATE['pending'], 'r' => \App\Services\OrderBoard::LATE['ready']]) }}</p>
<script>
(() => {
    const URL_ = @json(route('menu-orders.board')), PENDING = @json(request()->fullUrlWithQuery(['tab' => 'pending', 'page' => null]));
    const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'}[c]));
    const AR = document.documentElement.lang === 'ar';
    let skew = 0, data = null;
    // المدة بوحدتها (BUG-4956): ثوانٍ، ثم دقائق، ثم «ساعة و5 دقائق»، ثم «يومان و3 ساعات»
    const count = (n, f) => { if (!AR) return `${n} ${n === 1 ? f[4] : f[5]}`; const r = n % 100; return n === 1 ? f[0] : n === 2 ? f[1] : `${n} ${r >= 3 && r <= 10 ? f[2] : r >= 11 ? f[3] : f[0]}`; };
    const SEC = ['ثانية', 'ثانيتان', 'ثوانٍ', 'ثانية', 'sec', 'sec'], MIN = ['دقيقة', 'دقيقتان', 'دقائق', 'دقيقة', 'min', 'min'], HR = ['ساعة', 'ساعتان', 'ساعات', 'ساعة', 'hr', 'hr'], DAY = ['يوم', 'يومان', 'أيام', 'يومًا', 'day', 'days'];
    const duration = iso => {
        const s = Math.max(0, Math.floor((Date.now() - skew - new Date(iso)) / 1000)), m = Math.floor(s / 60);
        const [big, bu, small, su] = s < 60 ? [s, SEC, 0, null] : m < 60 ? [m, MIN, 0, null] : m < 1440 ? [Math.floor(m / 60), HR, m % 60, MIN] : [Math.floor(m / 1440), DAY, Math.floor(m % 1440 / 60), HR];
        if (!big) return __('الآن');
        return small ? `${count(big, bu)}${AR ? ' و' : ' '}${count(small, su)}` : count(big, bu);
    };
    const hm = iso => new Date(iso).toLocaleTimeString('en-GB', {hour: '2-digit', minute: '2-digit'});
    const card = (r, col) => `<article class="card !p-3 text-sm ${r.late ? 'ring-2 ring-slate-900 dark:ring-white' : ''}">
        <div class="flex items-start justify-between gap-2">
            <div class="min-w-0"><div class="font-extrabold tabular-nums">${r.number ? '#' + r.number : esc(r.ref || '')}</div>
                <div class="text-xs text-slate-500">${esc(r.service)}${r.place && r.place !== r.service ? ' · ' + esc(r.place) : ''}</div></div>
            <div class="shrink-0 text-end"><div class="font-bold tabular-nums" data-since="${esc(r.since)}">${duration(r.since)}</div>${col === 'late' ? `<div class="text-xs text-slate-500">${esc(r.stage_label)}</div>` : ''}</div>
        </div>
        <div class="mt-1.5 flex flex-wrap items-center gap-1 text-xs">
            ${r.customer ? `<span class="font-semibold">${esc(r.customer)}</span>` : ''}${r.channel ? `<span class="badge">${esc(r.channel)}</span>` : ''}${r.paid ? `<span class="badge badge-good">${__('مدفوع')}</span>` : ''}
            ${r.scheduled ? `<span class="badge">${__('مجدول')} ${esc(r.scheduled.includes('T') ? hm(r.scheduled) : r.scheduled)}</span>` : ''}
        </div>
        <div class="mt-1.5 flex items-center justify-between gap-2 text-xs text-slate-500"><span class="tabular-nums">${Number(r.total).toFixed(2)}</span>
            ${r.stage === 'pending' ? `<a class="underline" href="${esc(PENDING)}">${__('قبول أو رفض')}</a>` : r.timeline ? `<button type="button" class="underline" data-history="${esc(r.timeline)}">${__('السجل')}</button>` : ''}</div>
    </article>`;
    function paint() {
        for (const [k, rows] of Object.entries(data.stages)) {
            document.querySelector(`[data-ob-col="${k}"]`).innerHTML = rows.length ? rows.map(r => card(r, k)).join('') : `<p class="rounded-xl border border-dashed border-slate-200 p-4 text-center text-xs text-slate-500 dark:border-slate-700">${__('لا شيء هنا.')}</p>`;
            document.querySelector(`[data-ob-count="${k}"]`).textContent = rows.length;
        }
    }
    async function load() {
        try {
            const r = await fetch(URL_, {headers: {Accept: 'application/json'}, cache: 'no-store'}); if (!r.ok) throw 0;
            data = await r.json(); skew = Date.now() - new Date(data.now); paint();
            document.getElementById('obStatus').textContent = __('آخر تحديث :t').replace(':t', new Date().toLocaleTimeString('en-GB'));
        } catch { document.getElementById('obStatus').textContent = __('تعذّر التحديث — نعيد المحاولة تلقائيًا.'); }
    }
    load(); setInterval(() => document.hidden || load(), 7000);
    setInterval(() => document.querySelectorAll('[data-since]').forEach(el => el.textContent = duration(el.dataset.since)), 1000);
})();
</script>
