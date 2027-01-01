@php
    use App\Services\SmartReorder as SR;
    use App\Services\StockPlanning as SP;
    $qty = fn ($v) => rtrim(rtrim(number_format((float) $v, 3), '0'), '.');
    $money = fn ($v) => number_format((float) $v, 2);
    $withSupplier = $groups->filter(fn ($g) => $g['supplier']);
    $orphans = $groups->first(fn ($g) => ! $g['supplier']);
    $lines = $groups->sum(fn ($g) => count($g['lines']));
    $orphanCount = $groups->filter(fn ($g) => ! $g['supplier'])->sum(fn ($g) => count($g['lines']));
    // أسباب الطلب نصوص من الخدمة: تُترجم بقوالبها
    $reasonText = function (string $r): string {
        foreach (['/^ينفد خلال (.+) يوم$/u' => 'ينفد خلال :n يوم', '/^تحت حد الطلب \((.+)\)$/u' => 'تحت حد الطلب (:n)', '/^يغطي (.+) يوم فقط$/u' => 'يغطي :n يوم فقط',
            '/^موسم قادم: الكمية ×(.+)$/u' => 'موسم قادم: الكمية ×:n', '/^ركود قادم: الكمية ×(.+)$/u' => 'ركود قادم: الكمية ×:n', '/^طلب داخلي (.+)$/u' => 'طلب داخلي :n'] as $re => $key) {
            if (preg_match($re, $r, $m)) {
                return __($key, ['n' => $m[1]]);
            }
        }

        return __($r);
    };
@endphp
<x-layouts.app :title="__('الطلبيات الذكية')">
    <x-slot:actions>
        @if ($groups->count())
            <button form="srForm" class="btn btn-primary" data-sr-submit>{{ __('إنشاء المسودات') }}<span class="badge !bg-white/20 !text-current tabular-nums" data-sr-count>{{ $withSupplier->count() }}</span></button>
        @endif
    </x-slot:actions>

    @if (session('wa'))
        <div class="card mb-4 flex flex-wrap items-center justify-between gap-2 !py-3">
            <span class="text-sm">✓ {{ __('أمر الشراء') }} <b dir="ltr">{{ session('wa')['number'] }}</b> {{ __('أصبح «مرسل» — افتح واتساب وأرسل الرابط للمورد.') }}</span>
            <a href="{{ session('wa')['url'] }}" target="_blank" rel="noopener" class="btn btn-primary">{{ __('فتح واتساب') }}</a>
        </div>
    @endif
    @error('smart')<div class="mb-4 rounded-lg bg-rose-50 p-3 text-sm text-rose-700 dark:bg-rose-950 dark:text-rose-300">{{ $message }}</div>@enderror

    <div class="mb-4 grid grid-cols-2 gap-3 xl:grid-cols-4">
        <x-stat :label="__('أصناف تحتاج طلب')" :value="$lines" :tone="$lines ? 'warn' : null" :hint="$drafted ? __(':n صنف في مسودات قائمة', ['n' => $drafted]) : __('بعد خصم أوامر الشراء المفتوحة')" />
        <x-stat :label="__('الموردين')" :value="$withSupplier->pluck('supplier.id')->unique()->count()" :hint="__(':n أمر شراء مقترح', ['n' => $withSupplier->count()])" />
        <x-stat :label="__('التكلفة التقديرية')" :value="$money($withSupplier->sum('total'))" :hint="__('قبل الضريبة، بآخر سعر عند المورد')" />
        <x-stat :label="__('بدون مورد')" :value="$orphanCount" :tone="$orphanCount ? 'bad' : null" :hint="$orphanCount ? __('حدد المورد ليُطلب الصنف') : __('كل الأصناف لها مورد')" />
    </div>

    <div class="mb-4 flex flex-wrap items-end justify-between gap-3">
        <form class="flex flex-wrap items-end gap-2">
            <div><label class="label">{{ __('الموقع') }}</label><select name="location" class="input !py-1.5 text-sm" onchange="this.form.submit()"><option value="">{{ __('كل المواقع') }}</option>@foreach ($locations as $l)<option value="{{ $l->id }}" @selected($location?->id === $l->id)>{{ $l->branch->code }} · {{ $l->name }}</option>@endforeach</select></div>
            <div><label class="label">{{ __('الكمية تكفي') }}</label><select name="target" class="input !py-1.5 text-sm" onchange="this.form.submit()">@foreach (SP::TARGETS as $d => $l)<option value="{{ $d }}" @selected($target === $d)>{{ __($l) }}</option>@endforeach</select></div>
        </form>
        @if ($canSettings)
            <details class="card !p-0 text-sm sm:w-auto w-full">
                <summary class="cursor-pointer list-none px-4 py-2.5 font-medium">⚙ {{ __('التشغيل التلقائي:') }} <span class="text-slate-500">{{ __(SR::MODES[$settings['mode']]) }}</span></summary>
                <form method="POST" action="{{ route('smart-reorder.settings') }}" class="space-y-2 border-t border-slate-200 p-4 dark:border-slate-700">@csrf
                    @foreach (SR::MODES as $k => $l)
                        <label class="flex items-center gap-2"><input required type="radio" name="mode" value="{{ $k }}" @checked($settings['mode'] === $k)> {{ __($l) }}</label>
                    @endforeach
                    <div class="flex items-end gap-2 pt-1"><div><label class="label">{{ __('الكمية تكفي') }}</label><select required name="target" class="input !py-1.5">@foreach (SP::TARGETS as $d => $l)<option value="{{ $d }}" @selected($settings['target'] === $d)>{{ __($l) }}</option>@endforeach</select></div>
                        <button class="btn btn-primary">{{ __('حفظ') }}</button></div>
                    <p class="text-xs text-slate-500">{{ __('يعمل يوميًا الساعة 7 صباحًا. لا تتكرر المسودات إذا كان على الصنف أمر مفتوح.') }}</p>
                </form>
            </details>
        @endif
    </div>

    @if ($drafts->count())
        <div class="card mb-4 !p-0">
            <div class="flex items-center justify-between border-b border-slate-200 px-4 py-3 dark:border-slate-700"><h2 class="font-semibold">{{ __('بانتظار الإرسال للمورد') }}</h2><span class="text-xs text-slate-500">{{ __(':n مسودة', ['n' => $drafts->count()]) }}</span></div>
            <div class="divide-y divide-slate-100 dark:divide-slate-800">
                @foreach ($drafts as $po)
                    <div class="flex flex-wrap items-center justify-between gap-2 px-4 py-2.5 text-sm">
                        <div class="min-w-0"><a href="{{ route('purchase-orders.show', $po) }}" class="font-medium hover:underline" dir="ltr">{{ $po->number }}</a>
                            <span class="mx-1 text-slate-300">·</span>{{ $po->supplier->name }}<span class="mx-1 text-slate-300">·</span><span class="text-slate-500">{{ $po->location->name }}</span>
                            @if ($po->source === 'auto')<span class="badge ms-1">{{ __('تلقائي') }}</span>@endif</div>
                        <div class="flex items-center gap-2"><span class="tabular-nums font-semibold">{{ $money($po->total) }}</span>
                            <a href="{{ route('purchase-orders.edit', $po) }}" class="btn btn-ghost !py-1">{{ __('تعديل') }}</a>
                            <form method="POST" action="{{ route('smart-reorder.send', $po) }}">@csrf<button class="btn btn-primary !py-1">{{ __('إرسال للمورد') }}</button></form></div>
                    </div>
                @endforeach
            </div>
        </div>
    @endif

    @if ($groups->count())
    <form method="POST" action="{{ route('smart-reorder.drafts') }}" id="srForm" class="space-y-4">@csrf
        <input type="hidden" name="location" value="{{ $location?->id }}"><input type="hidden" name="target" value="{{ $target }}">
        @foreach ($groups as $g)
            @php $sid = $g['supplier']?->id; $gk = ($sid ?? 0).':'.$g['location']->id; @endphp
            <div class="card !p-0 sr-group" id="g-{{ $g['key'] }}" @unless ($sid) data-orphan @endunless>
                <div class="flex flex-wrap items-start justify-between gap-2 border-b border-slate-200 px-4 py-3 dark:border-slate-700">
                    <div class="min-w-0">
                        @if ($sid)
                            <a href="{{ route('parties.show', $g['supplier']) }}" class="font-semibold hover:underline">{{ $g['supplier']->name }}</a>
                            @if ($g['phone'])<span class="ms-2 text-xs tabular-nums text-slate-500" dir="ltr">{{ $g['phone'] }}</span>@endif
                        @else
                            <span class="font-semibold">{{ __('أصناف بلا مورد') }}</span> <span class="text-xs text-slate-500">— {{ __('اختر المورد لكل صنف ليدخل في مسودته') }}</span>
                        @endif
                        <div class="text-xs text-slate-500">{{ $g['location']->branch->name }} · {{ $g['location']->name }} — {{ __(':n صنف', ['n' => count($g['lines'])]) }} @if ($g['request_ids'])· {{ __('يشمل :n طلب داخلي', ['n' => count($g['request_ids'])]) }} @endif</div>
                    </div>
                    <div class="text-end"><div class="text-xs text-slate-500">{{ __('الإجمالي قبل الضريبة') }}</div><div class="text-lg font-bold tabular-nums" data-total>{{ $money($sid ? $g['total'] : 0) }}</div></div>
                </div>
                <div class="overflow-x-auto">
                    <table class="table">
                        <thead><tr><th class="w-8"></th><th>{{ __('الصنف') }}</th><th class="hidden md:table-cell">{{ __('السبب') }}</th><th class="hidden text-end sm:table-cell">{{ __('المتوفر') }}</th>@unless ($sid)<th>{{ __('المورد') }}</th>@endunless<th class="w-36">{{ __('الكمية') }}</th><th class="hidden text-end sm:table-cell">{{ __('التكلفة') }}</th><th class="text-end">{{ __('الإجمالي') }}</th></tr></thead>
                        <tbody>
                            @foreach ($g['lines'] as $l)
                                @php $k = $g['location']->id.':'.$l['product_id']; @endphp
                                <tr>
                                    <td><input type="checkbox" name="lines[{{ $k }}][pick]" value="1" checked class="size-4 sr-pick" aria-label="{{ __('تضمين :name', ['name' => $l['name']]) }}">@if ($sid)<input type="hidden" name="lines[{{ $k }}][supplier_id]" value="{{ $sid }}" class="sr-sid">@endif</td>
                                    <td class="min-w-32"><div class="font-medium">{{ $l['name'] }}</div><div class="text-xs text-slate-400"><span dir="ltr">{{ $l['sku'] }}</span><span class="sm:hidden"> · {{ __('متوفر') }} {{ $l['stock'] !== null ? $qty($l['stock']) : '—' }}</span></div>
                                        <div class="mt-1 md:hidden">@foreach ($l['reasons'] as $r)<span class="badge me-1 whitespace-nowrap text-[11px]">{{ $reasonText($r) }}</span>@endforeach</div></td>
                                    <td class="hidden text-sm md:table-cell">@foreach ($l['reasons'] as $r)<span @class(['badge me-1 whitespace-nowrap', 'badge-bad' => str_starts_with($r, 'نفد'), 'badge-warn' => str_contains($r, 'خلال')])>{{ $reasonText($r) }}</span>@endforeach</td>
                                    <td class="hidden whitespace-nowrap text-end tabular-nums text-sm sm:table-cell">{{ $l['stock'] !== null ? $qty($l['stock']) : '—' }}@if ($l['cover'] !== null)<div class="text-xs text-slate-400">{{ __(':n يوم', ['n' => $qty($l['cover'])]) }}</div>@endif</td>
                                    @unless ($sid)
                                        <td><select name="lines[{{ $k }}][supplier_id]" class="input !w-44 !py-1 text-sm sr-sup" data-picker="supplier"><option value="">{{ __('اختر المورد…') }}</option>@foreach ($suppliers as $s)<option value="{{ $s->id }}" data-phone="{{ $s->phone }}">{{ $s->name }}</option>@endforeach</select></td>
                                    @endunless
                                    <td><div class="flex items-center gap-1"><input name="lines[{{ $k }}][qty]" type="number" step="any" min="0" value="{{ $qty($l['quantity']) }}" data-cost="{{ $l['unit_cost'] }}" class="input !w-16 sm:!w-20 !py-1 tabular-nums sr-qty" dir="ltr"><span class="hidden text-xs text-slate-500 sm:inline">{{ $l['unit_name'] }}</span></div>
                                        @if ($l['factor'] != 1)<div class="text-xs text-slate-400">= {{ __(':n بالأساسية', ['n' => $qty($l['quantity'] * $l['factor'])]) }}</div>@endif</td>
                                    <td class="hidden whitespace-nowrap text-end tabular-nums text-sm sm:table-cell">{{ $money($l['unit_cost']) }}</td>
                                    <td class="whitespace-nowrap text-end tabular-nums font-medium" data-line>{{ $money($l['quantity'] * $l['unit_cost']) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <div class="flex flex-wrap items-center justify-end gap-2 border-t border-slate-200 px-4 py-3 dark:border-slate-700">
                    @if ($sid)
                        <span class="me-auto text-xs text-slate-500">{{ __('عدّل الكمية أو أزل تحديد الصنف. يُحفظ الأمر مسودةً يمكنك تعديلها قبل الإرسال.') }}</span>
                        <button name="only" value="{{ $gk }}" class="btn btn-ghost sr-one">{{ __('مسودة لهذا المورد فقط') }}</button>
                        <button name="send" value="{{ $gk }}" class="btn btn-ghost sr-one" @unless ($g['phone']) data-nophone @endunless title="{{ $g['phone'] ? __('ينشئ الأمر ويرسله للمورد على واتساب') : __('لا يوجد جوال للمورد') }}">{{ __('إنشاء وإرسال واتساب') }}</button>
                    @else
                        <label class="me-auto flex items-center gap-2 text-sm"><input type="checkbox" name="save_preferred" value="1" checked class="size-4"> {{ __('احفظ المورد المختار موردًا مفضلًا للصنف') }}</label>
                        <span class="text-xs text-slate-500">{{ __('تدخل الأصناف في مسودة المورد المختار مع «إنشاء المسودات».') }}</span>
                    @endif
                </div>
            </div>
        @endforeach
        <div class="card sticky bottom-3 z-10 flex flex-wrap items-center justify-between gap-3 !py-3 shadow-lg">
            <div class="text-sm"><b data-sr-count>{{ $withSupplier->count() }}</b> {{ __('مسودة') }} · <b data-sr-lines>{{ $lines - $orphanCount }}</b> {{ __('صنف') }} · <span class="text-slate-500">{{ __('الإجمالي قبل الضريبة') }}</span> <b class="tabular-nums" data-sr-sum>{{ $money($withSupplier->sum('total')) }}</b></div>
            <div class="flex items-center gap-2"><span class="hidden text-xs text-slate-500 sm:inline">{{ __('لا يتغير المخزون قبل الاستلام.') }}</span><button class="btn btn-primary" data-sr-submit>{{ __('إنشاء المسودات') }}</button></div>
        </div>
    </form>
    @else
        <div class="card py-12 text-center">
            <div class="text-lg font-semibold">{{ __('المخزون مغطّى ✓') }}</div>
            <p class="mt-1 text-sm text-slate-500">{{ __('لا يوجد صنف ناقص أو طلب داخلي معتمد ينتظر الطلب') }}{{ $drafted ? ' — '.__('ويوجد :n صنف في مسودات بانتظار الإرسال', ['n' => $drafted]) : '' }}.<br>{{ __('الصفحة تقترح الكمية من سرعة البيع في آخر 30 يومًا وحد الطلب، وتقسّمها حسب مورد كل صنف.') }}</p>
        </div>
    @endif

    <script>
        (() => {
            const f = document.getElementById('srForm');
            if (!f) return;
            const fmt = v => v.toLocaleString('en-US', {minimumFractionDigits: 2, maximumFractionDigits: 2});
            const sync = () => {
                const orders = new Set();
                let all = 0, count = 0;
                f.querySelectorAll('.sr-group').forEach(card => {
                    let sum = 0, n = 0;
                    card.querySelectorAll('tbody tr').forEach(tr => {
                        const on = tr.querySelector('.sr-pick').checked, q = tr.querySelector('.sr-qty'), sup = tr.querySelector('.sr-sup'),
                            qty = parseFloat(q.value) || 0, line = qty * parseFloat(q.dataset.cost);
                        q.disabled = !on; if (sup) sup.disabled = !on;
                        tr.classList.toggle('opacity-50', !on);
                        tr.querySelector('[data-line]').textContent = fmt(line);
                        const sid = (sup || tr.querySelector('.sr-sid')).value;
                        if (on && qty > 0 && sid) { sum += line; n++; orders.add(sid + '@' + q.name.split(':')[0]); }
                    });
                    card.querySelector('[data-total]').textContent = fmt(sum);
                    card.querySelectorAll('.sr-one').forEach(b => b.disabled = !n || b.hasAttribute('data-nophone'));
                    all += sum; count += n;
                });
                document.querySelectorAll('[data-sr-count]').forEach(e => e.textContent = orders.size);
                f.querySelector('[data-sr-lines]').textContent = count;
                f.querySelector('[data-sr-sum]').textContent = fmt(all);
                document.querySelectorAll('[data-sr-submit]').forEach(b => b.disabled = !count);
            };
            f.addEventListener('input', sync); f.addEventListener('change', sync); sync();
        })();
    </script>
</x-layouts.app>
