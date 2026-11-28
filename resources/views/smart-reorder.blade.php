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
        @if ($withSupplier->count())
            <form method="POST" action="{{ route('smart-reorder.store-all') }}" onsubmit="return confirm(@js(__('سيُنشأ أمر شراء مسودة لكل مورد (:n). هل تريد المتابعة؟', ['n' => $withSupplier->count()])))">@csrf
                <input type="hidden" name="location" value="{{ $location?->id }}"><input type="hidden" name="target" value="{{ $target }}">
                <button class="btn btn-primary">{{ __('إنشاء كل الأوامر (:n)', ['n' => $withSupplier->count()]) }}</button>
            </form>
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
                        <label class="flex items-center gap-2"><input type="radio" name="mode" value="{{ $k }}" @checked($settings['mode'] === $k)> {{ __($l) }}</label>
                    @endforeach
                    <div class="flex items-end gap-2 pt-1"><div><label class="label">{{ __('الكمية تكفي') }}</label><select name="target" class="input !py-1.5">@foreach (SP::TARGETS as $d => $l)<option value="{{ $d }}" @selected($settings['target'] === $d)>{{ __($l) }}</option>@endforeach</select></div>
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

    <div class="space-y-4">
        @forelse ($groups as $g)
            @php $sid = $g['supplier']?->id; @endphp
            <div class="card !p-0" id="g-{{ $g['key'] }}">
                <div class="flex flex-wrap items-start justify-between gap-2 border-b border-slate-200 px-4 py-3 dark:border-slate-700">
                    <div class="min-w-0">
                        @if ($sid)
                            <a href="{{ route('parties.show', $g['supplier']) }}" class="font-semibold hover:underline">{{ $g['supplier']->name }}</a>
                            @if ($g['phone'])<span class="ms-2 text-xs tabular-nums text-slate-500" dir="ltr">{{ $g['phone'] }}</span>@endif
                        @else
                            <span class="font-semibold">{{ __('أصناف بدون مورد') }}</span> <span class="text-xs text-slate-500">— {{ __('حدد المورد لكل صنف (يُحفظ موردًا مفضلًا)') }}</span>
                        @endif
                        <div class="text-xs text-slate-500">{{ $g['location']->branch->name }} · {{ $g['location']->name }} — {{ __(':n صنف', ['n' => count($g['lines'])]) }} @if ($g['request_ids'])· {{ __('يشمل :n طلب داخلي', ['n' => count($g['request_ids'])]) }} @endif</div>
                    </div>
                    @if ($sid)<div class="text-end"><div class="text-xs text-slate-500">{{ __('الإجمالي قبل الضريبة') }}</div><div class="text-lg font-bold tabular-nums" data-total>{{ $money($g['total']) }}</div></div>@endif
                </div>

                @if ($sid)
                    <form method="POST" action="{{ route('smart-reorder.store') }}" class="sr-form">@csrf
                        <input type="hidden" name="supplier_id" value="{{ $sid }}"><input type="hidden" name="location_id" value="{{ $g['location']->id }}">
                        <input type="hidden" name="location" value="{{ $location?->id }}"><input type="hidden" name="target" value="{{ $target }}">
                @endif
                <div class="overflow-x-auto">
                    <table class="table">
                        <thead><tr>@if ($sid)<th class="w-8"></th>@endif<th>{{ __('الصنف') }}</th><th class="hidden md:table-cell">{{ __('السبب') }}</th><th class="hidden text-end sm:table-cell">{{ __('المتوفر') }}</th><th class="w-36">{{ __('الكمية') }}</th>@if ($sid)<th class="hidden text-end sm:table-cell">{{ __('التكلفة') }}</th><th class="text-end">{{ __('الإجمالي') }}</th>@else<th>{{ __('المورد') }}</th>@endif</tr></thead>
                        <tbody>
                            @foreach ($g['lines'] as $l)
                                <tr>
                                    @if ($sid)<td><input type="checkbox" name="pick[]" value="{{ $l['product_id'] }}" checked class="size-4 sr-pick" aria-label="{{ __('تضمين :name', ['name' => $l['name']]) }}"></td>@endif
                                    <td class="min-w-32"><div class="font-medium">{{ $l['name'] }}</div><div class="text-xs text-slate-400"><span dir="ltr">{{ $l['sku'] }}</span><span class="sm:hidden"> · {{ __('متوفر') }} {{ $l['stock'] !== null ? $qty($l['stock']) : '—' }}</span></div>
                                        <div class="mt-1 md:hidden">@foreach ($l['reasons'] as $r)<span class="badge me-1 whitespace-nowrap text-[11px]">{{ $reasonText($r) }}</span>@endforeach</div></td>
                                    <td class="hidden text-sm md:table-cell">@foreach ($l['reasons'] as $r)<span @class(['badge me-1 whitespace-nowrap', 'badge-bad' => str_starts_with($r, 'نفد'), 'badge-warn' => str_contains($r, 'خلال')])>{{ $reasonText($r) }}</span>@endforeach</td>
                                    <td class="hidden whitespace-nowrap text-end tabular-nums text-sm sm:table-cell">{{ $l['stock'] !== null ? $qty($l['stock']) : '—' }}@if ($l['cover'] !== null)<div class="text-xs text-slate-400">{{ __(':n يوم', ['n' => $qty($l['cover'])]) }}</div>@endif</td>
                                    <td>@if ($sid)<div class="flex items-center gap-1"><input name="qty[{{ $l['product_id'] }}]" type="number" step="any" min="0" value="{{ $qty($l['quantity']) }}" data-cost="{{ $l['unit_cost'] }}" class="input !w-16 sm:!w-20 !py-1 tabular-nums sr-qty" dir="ltr"><span class="hidden text-xs text-slate-500 sm:inline">{{ $l['unit_name'] }}</span></div>
                                        @if ($l['factor'] != 1)<div class="text-xs text-slate-400">= {{ __(':n بالأساسية', ['n' => $qty($l['quantity'] * $l['factor'])]) }}</div>@endif
                                        @else<span class="tabular-nums">{{ $qty($l['quantity']) }}</span> <span class="text-xs text-slate-500">{{ $l['unit_name'] }}</span>@endif</td>
                                    @if ($sid)
                                        <td class="hidden whitespace-nowrap text-end tabular-nums text-sm sm:table-cell">{{ $money($l['unit_cost']) }}</td>
                                        <td class="whitespace-nowrap text-end tabular-nums font-medium" data-line>{{ $money($l['total']) }}</td>
                                    @else
                                        <td><form method="POST" action="{{ route('smart-reorder.assign') }}" class="flex gap-1">@csrf<input type="hidden" name="product_id" value="{{ $l['product_id'] }}">
                                            <select name="supplier_id" class="input !w-44 !py-1 text-sm" data-picker="supplier" required><option value="">{{ __('اختر المورد…') }}</option>@foreach ($suppliers as $s)<option value="{{ $s->id }}" data-phone="{{ $s->phone }}">{{ $s->name }}</option>@endforeach</select>
                                            <button class="btn btn-ghost !py-1">{{ __('حفظ') }}</button></form></td>
                                    @endif
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                @if ($sid)
                        <div class="flex flex-wrap items-center justify-end gap-2 border-t border-slate-200 px-4 py-3 dark:border-slate-700">
                            <span class="me-auto text-xs text-slate-500">{{ __('عدّل الكمية أو أزل تحديد الصنف. يُحفظ الأمر مسودةً يمكنك تعديلها قبل الإرسال.') }}</span>
                            <button class="btn btn-ghost">{{ __('إنشاء أمر شراء') }}</button>
                            <button name="then" value="send" class="btn btn-primary" @disabled(! $g['phone']) @unless ($g['phone']) data-nophone @endunless title="{{ $g['phone'] ? __('ينشئ الأمر ويرسله للمورد على واتساب') : __('لا يوجد جوال للمورد') }}">{{ __('إنشاء وإرسال واتساب') }}</button>
                        </div>
                    </form>
                @endif
            </div>
        @empty
            <div class="card py-12 text-center">
                <div class="text-lg font-semibold">{{ __('المخزون مغطّى ✓') }}</div>
                <p class="mt-1 text-sm text-slate-500">{{ __('لا يوجد صنف ناقص أو طلب داخلي معتمد ينتظر الطلب') }}{{ $drafted ? ' — '.__('ويوجد :n صنف في مسودات بانتظار الإرسال', ['n' => $drafted]) : '' }}.<br>{{ __('الصفحة تقترح الكمية من سرعة البيع في آخر 30 يومًا وحد الطلب، وتقسّمها حسب مورد كل صنف.') }}</p>
            </div>
        @endforelse
    </div>

    <script>
        document.querySelectorAll('.sr-form').forEach(f => {
            const card = f.closest('.card'), fmt = v => v.toLocaleString('en-US', {minimumFractionDigits: 2, maximumFractionDigits: 2});
            const sync = () => {
                let sum = 0, n = 0;
                f.querySelectorAll('tbody tr').forEach(tr => {
                    const on = tr.querySelector('.sr-pick').checked, q = tr.querySelector('.sr-qty'), line = (parseFloat(q.value) || 0) * parseFloat(q.dataset.cost);
                    q.disabled = !on; tr.classList.toggle('opacity-50', !on);
                    tr.querySelector('[data-line]').textContent = fmt(line);
                    if (on && line >= 0 && (parseFloat(q.value) || 0) > 0) { sum += line; n++; }
                });
                card.querySelector('[data-total]').textContent = fmt(sum);
                f.querySelectorAll('button').forEach(b => b.disabled = !n || (b.value === 'send' && b.hasAttribute('data-nophone')));
            };
            f.addEventListener('input', sync); f.addEventListener('change', sync);
        });
    </script>
</x-layouts.app>
