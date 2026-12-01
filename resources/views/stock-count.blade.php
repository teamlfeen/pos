@php
    $f = fn ($v) => number_format((float) $v, 2);
    $q = fn ($v) => rtrim(rtrim(number_format((float) $v, 3, '.', ''), '0'), '.');
    $tz = config('app.display_timezone');
    $open = $c->isOpen();
    $s = $summary;
@endphp
<x-layouts.app :title="__('جرد :n', ['n' => $c->number])">
    <x-slot:actions>
        <a href="{{ route('stock-counts.print', [$c, 'sheet']) }}" target="_blank" class="btn btn-ghost">{{ __('طباعة ورقة الجرد') }}</a>
        @if ($c->status === 'approved')<a href="{{ route('stock-counts.print', [$c, 'report']) }}" target="_blank" class="btn btn-ghost">{{ __('تقرير الفروقات') }}</a>@endif
        @if ($open)<button type="button" class="btn btn-primary" onclick="document.getElementById('dlg-approve').showModal()">{{ __('اعتماد الجرد') }}</button>@endif
    </x-slot:actions>

    <div class="card mb-4 flex flex-wrap items-center gap-x-6 gap-y-2 text-sm">
        <span @class(['badge', 'badge-warn' => $open, 'badge-good' => $c->status === 'approved', 'badge-bad' => $c->status === 'cancelled'])>{{ __(\App\Models\StockCount::STATUSES[$c->status]) }}</span>
        <span><span class="text-slate-500">{{ __('الموقع:') }}</span> <b>{{ $c->location->branch->name }} · {{ $c->location->name }}</b></span>
        <span><span class="text-slate-500">{{ __('النطاق:') }}</span> {{ $c->scope === 'category' ? __('تصنيف :name', ['name' => $c->category?->name]) : __('جرد كامل') }}@if ($c->blind) · {{ __('أعمى') }} @endif</span>
        <span><span class="text-slate-500">{{ __('بدأ:') }}</span> <span class="tabular-nums">{{ $c->created_at->timezone($tz)->format('Y-m-d H:i') }}</span> · {{ $c->creator?->name }}</span>
        @if ($c->approved_at)<span><span class="text-slate-500">{{ __('اعتمد:') }}</span> <span class="tabular-nums">{{ $c->approved_at->timezone($tz)->format('Y-m-d H:i') }}</span> · {{ $c->approver?->name }}</span>@endif
        @if ($c->cancelled_at)<span><span class="text-slate-500">{{ __('ألغي:') }}</span> <span class="tabular-nums">{{ $c->cancelled_at->timezone($tz)->format('Y-m-d H:i') }}</span> · {{ $c->canceller?->name }}</span>@endif
        @if ($c->notes)<span class="text-slate-500">{{ $c->notes }}</span>@endif
    </div>

    <div class="mb-4 grid grid-cols-2 gap-3 xl:grid-cols-4">
        <div class="card col-span-2 !p-5 xl:col-span-1">
            <div class="text-xs font-medium text-slate-500">{{ __('تقدم العد') }}</div>
            <div class="mt-2 flex items-baseline gap-2"><span class="text-3xl font-bold tabular-nums">{{ number_format($s['progress'], 0) }}%</span><span class="text-sm text-slate-500 tabular-nums">{{ __(':a من :b صنف', ['a' => $s['counted'], 'b' => $s['lines']]) }}</span></div>
            <div class="mt-3 h-2 rounded-full bg-slate-100 dark:bg-slate-800"><div class="h-2 rounded-full bg-brand-600" style="width: {{ $s['progress'] }}%"></div></div>
        </div>
        <x-stat :label="__('مطابق')" :value="$s['matched']" :hint="__('صنف عدده يساوي الدفتري')" />
        @if ($showSystem)
            <x-stat :label="__('عجز')" :value="$s['short_value']" money :tone="$s['short_lines'] ? 'bad' : null" :hint="__(':n صنف · بالتكلفة', ['n' => $s['short_lines']])" />
            <x-stat :label="__('زيادة')" :value="$s['plus_value']" money :hint="__(':n صنف · بالتكلفة', ['n' => $s['plus_lines']])" />
        @else
            <div class="card col-span-2 !p-5"><div class="text-xs font-medium text-slate-500">{{ __('جرد أعمى') }}</div><div class="mt-2 text-sm text-slate-600 dark:text-slate-300">{{ __('الكميات الدفترية والفروقات مخفية حتى الاعتماد.') }}</div><a href="{{ request()->fullUrlWithQuery(['reveal' => 1]) }}" class="mt-2 inline-block text-xs text-slate-500 underline">{{ __('إظهار للمراجعة (للمشرف)') }}</a></div>
        @endif
    </div>

    @if ($moved->isNotEmpty())
        <div class="mb-4 rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-800 dark:border-amber-900 dark:bg-amber-950 dark:text-amber-200">
            {{ __('تحرك :n صنف في هذا الموقع منذ بدء الجرد (بيع/تحويل). الفرق يُحسب على الكمية وقت البدء، فعدّ هذه الأصناف كما كانت عند البدء أو ابدأ جردًا جديدًا لها.', ['n' => $moved->count()]) }}
        </div>
    @endif

    <div class="card">
        <div class="mb-4 flex flex-wrap items-center gap-2">
            @if ($open)
                <div class="relative min-w-56 flex-1">
                    <input id="scan" class="input !ps-10" data-cam-scan placeholder="{{ __('امسح الباركود أو اكتب الرمز ثم Enter') }}" autocomplete="off" dir="auto">
                    <svg class="pointer-events-none absolute start-3 top-1/2 h-5 w-5 -translate-y-1/2 text-slate-400" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24"><path d="M4 6v12M8 6v12M11 6v12M15 6v12M18 6v12M21 6v12"/></svg>
                </div>
            @endif
            <input id="filterText" class="input !w-56" placeholder="{{ __('بحث بالاسم أو الرمز') }}" oninput="applyFilter()">
            <div class="flex flex-wrap gap-1 rounded-xl bg-slate-100 p-1 text-xs dark:bg-slate-800" id="tabs">
                @foreach (['all' => 'الكل', 'pending' => 'لم يُعد', 'diff' => 'فروقات', 'match' => 'مطابق'] as $k => $l)
                    @continue(! $showSystem && in_array($k, ['diff', 'match']))
                    <button type="button" data-tab="{{ $k }}" onclick="setTab('{{ $k }}')" @class(['rounded-lg px-3 py-1', 'bg-white font-semibold shadow-sm dark:bg-slate-950' => $k === 'all', 'text-slate-500' => $k !== 'all'])>{{ __($l) }}</button>
                @endforeach
            </div>
            <span id="scanMsg" class="text-sm"></span>
        </div>

        <form method="POST" action="{{ route('stock-counts.update', $c) }}" id="countForm">
            @csrf @method('PUT')
            <div class="overflow-x-auto">
                <table class="table">
                    <thead><tr>
                        <th>{{ __('الصنف') }}</th><th class="w-36">{{ __('المعدود') }}</th>
                        @if ($showSystem)<th class="text-end">{{ __('الدفتري') }}</th><th class="text-end">{{ __('الفرق') }}</th><th class="text-end">{{ __('قيمة الفرق') }}</th>@endif
                        <th>{{ __('ملاحظة') }}</th><th>{{ __('عدّه') }}</th>
                    </tr></thead>
                    <tbody>
                    @foreach ($c->items as $i)
                        @php $d = $i->diff(); @endphp
                        <tr data-row="{{ $i->id }}" data-system="{{ (float) $i->system_quantity }}" data-cost="{{ (float) $i->unit_cost }}" data-search="{{ mb_strtolower($i->product->name.' '.$i->product->sku) }}">
                            <td class="min-w-48"><div class="font-medium">{{ $i->product->name }}</div><div class="text-xs text-slate-500"><span dir="ltr">{{ $i->product->sku }}</span> · {{ $i->product->category?->name ?? __('بدون تصنيف') }} · {{ \App\Models\Product::unitLabel($i->product->unit) }}</div></td>
                            <td>
                                @if ($open)
                                    <input name="lines[{{ $i->id }}][qty]" data-qty type="number" step="any" min="0" class="input !w-28 text-center tabular-nums" dir="ltr" value="{{ $i->counted_quantity !== null ? $q($i->counted_quantity) : '' }}" oninput="rowDiff(this.closest('tr'))">
                                @else
                                    <span class="tabular-nums">{{ $i->counted_quantity !== null ? $q($i->counted_quantity) : '—' }}</span>
                                @endif
                            </td>
                            @if ($showSystem)
                                <td class="text-end tabular-nums text-slate-500">{{ $q($i->system_quantity) }}</td>
                                <td class="text-end font-semibold tabular-nums" data-diff><bdi dir="ltr">{{ $d === null ? '—' : ($d > 0 ? '+' : '').$q($d) }}</bdi></td>
                                <td class="text-end tabular-nums text-slate-500" data-value><bdi dir="ltr">{{ $d === null || abs($d) < 0.0005 ? '—' : $f($d * $i->unit_cost) }}</bdi></td>
                            @endif
                            <td>@if ($open)<input name="lines[{{ $i->id }}][note]" class="input !w-44 !py-1 text-xs" maxlength="255" value="{{ $i->note }}" placeholder="{{ __('تالف، منتهي…') }}">@else<span class="text-xs text-slate-500">{{ $i->note }}</span>@endif</td>
                            <td class="whitespace-nowrap text-xs text-slate-500">{{ $i->counter?->name }}@if ($i->counted_at)<div class="tabular-nums">{{ $i->counted_at->timezone($tz)->format('m-d H:i') }}</div>@endif</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
            @if ($open)
                <div class="sticky bottom-0 mt-4 flex flex-wrap items-center justify-between gap-2 border-t border-slate-200 bg-white/95 py-3 backdrop-blur dark:border-slate-800 dark:bg-slate-900/95">
                    <span class="text-xs text-slate-500">{{ __('احفظ أثناء العد؛ يمكنك الإكمال لاحقًا من أي جهاز. الحقل الفارغ = لم يُعد.') }}</span>
                    <div class="flex gap-2">
                        <button type="button" class="btn btn-ghost" onclick="if (confirm({{ json_encode(__('إلغاء الجرد بدون أي تغيير على المخزون؟')) }})) document.getElementById('cancelForm').submit()">{{ __('إلغاء الجرد') }}</button>
                        <button class="btn btn-primary">{{ __('حفظ العد') }}</button>
                    </div>
                </div>
            @endif
        </form>
        @if ($open)<form id="cancelForm" method="POST" action="{{ route('stock-counts.cancel', $c) }}">@csrf</form>@endif
    </div>

    @if ($open)
        <dialog id="dlg-approve" class="m-auto w-full max-w-lg rounded-2xl border border-slate-200 bg-white p-0 text-slate-800 shadow-2xl backdrop:bg-black/50 backdrop:backdrop-blur-sm dark:border-slate-800 dark:bg-slate-900 dark:text-slate-100">
            <form method="POST" action="{{ route('stock-counts.approve', $c) }}" class="space-y-4 p-6" onsubmit="return saveFirst(event)">
                @csrf
                <div class="flex items-center justify-between"><h3 class="text-lg font-bold">{{ __('اعتماد الجرد :n', ['n' => $c->number]) }}</h3><button type="button" class="text-slate-400" onclick="this.closest('dialog').close()" aria-label="{{ __('إغلاق') }}">✕</button></div>
                <div class="grid grid-cols-2 gap-2 text-sm">
                    <div class="rounded-xl border border-slate-200 p-3 dark:border-slate-800"><div class="text-xs text-slate-500">{{ __('المعدود') }}</div><b class="tabular-nums">{{ $s['counted'] }} / {{ $s['lines'] }}</b></div>
                    <div class="rounded-xl border border-slate-200 p-3 dark:border-slate-800"><div class="text-xs text-slate-500">{{ __('صافي الفرق بالتكلفة') }}</div><b class="tabular-nums" dir="ltr">{{ $f($s['plus_value'] - $s['short_value']) }}</b></div>
                </div>
                <label class="flex items-start gap-2 text-sm"><input type="checkbox" name="zero_uncounted" value="1" class="mt-1"> <span>{{ __('اعتبار الأصناف غير المعدودة صفرًا') }} <span class="block text-xs text-slate-500">{{ __('بدونه تبقى كمياتها كما هي ولا تدخل في التسوية (:n صنف).', ['n' => $s['lines'] - $s['counted']]) }}</span></span></label>
                <p class="text-xs text-slate-500">{{ __('الاعتماد نهائي: يرحّل الفروقات للمخزون كحركة «جرد مخزون» بتكلفة الصنف، ويُحفظ تقرير الفروقات. التغييرات غير المحفوظة في الجدول تُحفظ أولًا.') }}</p>
                <div class="flex justify-end gap-2 border-t border-slate-200 pt-4 dark:border-slate-800"><button type="button" class="btn btn-ghost" onclick="this.closest('dialog').close()">{{ __('رجوع') }}</button><button class="btn btn-primary">{{ __('اعتماد وترحيل') }}</button></div>
            </form>
        </dialog>
        <script>
            const codes = {!! json_encode($codes, JSON_UNESCAPED_UNICODE) !!};
            const fmt = v => (Math.round(v * 1000) / 1000).toString();
            let dirty = false, tab = 'all';
            function rowDiff(tr) {
                dirty = true;
                const input = tr.querySelector('[data-qty]'), cell = tr.querySelector('[data-diff]'), val = tr.querySelector('[data-value]');
                tr.dataset.state = input.value === '' ? 'pending' : (Math.abs(input.value - tr.dataset.system) < 0.0005 ? 'match' : 'diff');
                if (cell) {
                    const d = input.value === '' ? null : input.value - tr.dataset.system;
                    cell.innerHTML = '<bdi dir="ltr">' + (d === null ? '—' : (d > 0 ? '+' : '') + fmt(d)) + '</bdi>';
                    cell.className = 'text-end font-semibold tabular-nums ' + (d === null || Math.abs(d) < 0.0005 ? '' : (d < 0 ? 'text-rose-600 dark:text-rose-400' : 'text-emerald-600 dark:text-emerald-400'));
                    val.innerHTML = '<bdi dir="ltr">' + (d === null || Math.abs(d) < 0.0005 ? '—' : (d * tr.dataset.cost).toLocaleString('en', {minimumFractionDigits: 2, maximumFractionDigits: 2})) + '</bdi>';
                }
            }
            function setTab(t) {
                tab = t;
                document.querySelectorAll('#tabs [data-tab]').forEach(b => b.className = 'rounded-lg px-3 py-1 ' + (b.dataset.tab === t ? 'bg-white font-semibold shadow-sm dark:bg-slate-950' : 'text-slate-500'));
                applyFilter();
            }
            function applyFilter() {
                const s = document.getElementById('filterText').value.trim().toLowerCase();
                document.querySelectorAll('tr[data-row]').forEach(tr => tr.hidden = (s && !tr.dataset.search.includes(s)) || (tab !== 'all' && tr.dataset.state !== tab));
            }
            document.querySelectorAll('tr[data-row]').forEach(tr => { rowDiff(tr); }); dirty = false;
            const scan = document.getElementById('scan'), msg = document.getElementById('scanMsg');
            if (matchMedia('(min-width: 1024px)').matches) scan.focus({preventScroll: true});
            scan.addEventListener('keydown', e => {
                if (e.key !== 'Enter') return;
                e.preventDefault();
                const code = scan.value.trim();
                if (!code) return;
                const hit = codes[code];
                // رمز غير موجود يبقى محددًا في الحقل: المسح التالي يستبدله (ومسح الكاميرا يعرف أنه لم يُعثر عليه)
                if (!hit) { scan.select(); msg.textContent = '✕ ' + @js(__('«:code» غير موجود في هذا الجرد')).replace(':code', code); msg.className = 'text-sm text-rose-600 dark:text-rose-400'; return; }
                scan.value = '';
                const tr = document.querySelector(`tr[data-row="${hit[0]}"]`), input = tr.querySelector('[data-qty]');
                input.value = fmt((parseFloat(input.value) || 0) + hit[1]);
                rowDiff(tr); tr.hidden = false;
                tr.scrollIntoView({block: 'center'});
                tr.classList.add('bg-slate-100', 'dark:bg-slate-800'); setTimeout(() => tr.classList.remove('bg-slate-100', 'dark:bg-slate-800'), 700);
                msg.textContent = '✓ ' + tr.querySelector('.font-medium').textContent + ' = ' + input.value; msg.className = 'text-sm text-slate-600 dark:text-slate-300';
            });
            document.getElementById('countForm').addEventListener('submit', () => { dirty = false; });
            addEventListener('beforeunload', e => { if (dirty) e.preventDefault(); });
            // الاعتماد: لو فيه تغييرات بالجدول نحفظها أولًا (نفس الطلب) ثم نعتمد
            async function saveFirst(e) {
                if (!dirty) return true;
                e.preventDefault();
                const res = await fetch(document.getElementById('countForm').action, {method: 'POST', body: new FormData(document.getElementById('countForm')), headers: {'X-Requested-With': 'XMLHttpRequest'}});
                if (!res.ok) { alert(@js(__('تعذّر حفظ العد قبل الاعتماد.'))); return false; }
                dirty = false; e.target.submit(); return false;
            }
        </script>
    @endif
</x-layouts.app>
