@php
    use App\Services\SmartReorder as SR;
    use App\Services\StockPlanning as SP;
    $qty = fn ($v) => rtrim(rtrim(number_format((float) $v, 3), '0'), '.');
    $money = fn ($v) => number_format((float) $v, 2);
    $withSupplier = $groups->filter(fn ($g) => $g['supplier']);
    $orphans = $groups->first(fn ($g) => ! $g['supplier']);
    $lines = $groups->sum(fn ($g) => count($g['lines']));
    $orphanCount = $groups->filter(fn ($g) => ! $g['supplier'])->sum(fn ($g) => count($g['lines']));
@endphp
<x-layouts.app title="الطلبيات الذكية">
    <x-slot:actions>
        @if ($withSupplier->count())
            <form method="POST" action="{{ route('smart-reorder.store-all') }}" onsubmit="return confirm('سيُنشأ أمر شراء مسودة لكل مورد ({{ $withSupplier->count() }}). هل تريد المتابعة؟')">@csrf
                <input type="hidden" name="location" value="{{ $location?->id }}"><input type="hidden" name="target" value="{{ $target }}">
                <button class="btn btn-primary">إنشاء كل الأوامر ({{ $withSupplier->count() }})</button>
            </form>
        @endif
    </x-slot:actions>

    @if (session('wa'))
        <div class="card mb-4 flex flex-wrap items-center justify-between gap-2 !py-3">
            <span class="text-sm">✓ أمر الشراء <b dir="ltr">{{ session('wa')['number'] }}</b> أصبح «مرسل» — افتح واتساب وأرسل الرابط للمورد.</span>
            <a href="{{ session('wa')['url'] }}" target="_blank" rel="noopener" class="btn btn-primary">فتح واتساب</a>
        </div>
    @endif
    @error('smart')<div class="mb-4 rounded-lg bg-rose-50 p-3 text-sm text-rose-700 dark:bg-rose-950 dark:text-rose-300">{{ $message }}</div>@enderror

    <div class="mb-4 grid grid-cols-2 gap-3 xl:grid-cols-4">
        <x-stat label="أصناف تحتاج طلب" :value="$lines" :tone="$lines ? 'warn' : null" :hint="$drafted ? $drafted.' صنف في مسودات قائمة' : 'بعد خصم أوامر الشراء المفتوحة'" />
        <x-stat label="الموردين" :value="$withSupplier->pluck('supplier.id')->unique()->count()" :hint="$withSupplier->count().' أمر شراء مقترح'" />
        <x-stat label="التكلفة التقديرية" :value="$money($withSupplier->sum('total'))" hint="قبل الضريبة، بآخر سعر عند المورد" />
        <x-stat label="بدون مورد" :value="$orphanCount" :tone="$orphanCount ? 'bad' : null" :hint="$orphanCount ? 'حدد المورد ليُطلب الصنف' : 'كل الأصناف لها مورد'" />
    </div>

    <div class="mb-4 flex flex-wrap items-end justify-between gap-3">
        <form class="flex flex-wrap items-end gap-2">
            <div><label class="label">الموقع</label><select name="location" class="input !py-1.5 text-sm" onchange="this.form.submit()"><option value="">كل المواقع</option>@foreach ($locations as $l)<option value="{{ $l->id }}" @selected($location?->id === $l->id)>{{ $l->branch->code }} · {{ $l->name }}</option>@endforeach</select></div>
            <div><label class="label">الكمية تكفي</label><select name="target" class="input !py-1.5 text-sm" onchange="this.form.submit()">@foreach (SP::TARGETS as $d => $l)<option value="{{ $d }}" @selected($target === $d)>{{ $l }}</option>@endforeach</select></div>
        </form>
        @if ($canSettings)
            <details class="card !p-0 text-sm sm:w-auto w-full">
                <summary class="cursor-pointer list-none px-4 py-2.5 font-medium">⚙ التشغيل التلقائي: <span class="text-slate-500">{{ SR::MODES[$settings['mode']] }}</span></summary>
                <form method="POST" action="{{ route('smart-reorder.settings') }}" class="space-y-2 border-t border-slate-200 p-4 dark:border-slate-700">@csrf
                    @foreach (SR::MODES as $k => $l)
                        <label class="flex items-center gap-2"><input type="radio" name="mode" value="{{ $k }}" @checked($settings['mode'] === $k)> {{ $l }}</label>
                    @endforeach
                    <div class="flex items-end gap-2 pt-1"><div><label class="label">الكمية تكفي</label><select name="target" class="input !py-1.5">@foreach (SP::TARGETS as $d => $l)<option value="{{ $d }}" @selected($settings['target'] === $d)>{{ $l }}</option>@endforeach</select></div>
                        <button class="btn btn-primary">حفظ</button></div>
                    <p class="text-xs text-slate-500">يعمل يوميًا الساعة 7 صباحًا. لا تتكرر المسودات إذا كان على الصنف أمر مفتوح.</p>
                </form>
            </details>
        @endif
    </div>

    @if ($drafts->count())
        <div class="card mb-4 !p-0">
            <div class="flex items-center justify-between border-b border-slate-200 px-4 py-3 dark:border-slate-700"><h2 class="font-semibold">بانتظار الإرسال للمورد</h2><span class="text-xs text-slate-500">{{ $drafts->count() }} مسودة</span></div>
            <div class="divide-y divide-slate-100 dark:divide-slate-800">
                @foreach ($drafts as $po)
                    <div class="flex flex-wrap items-center justify-between gap-2 px-4 py-2.5 text-sm">
                        <div class="min-w-0"><a href="{{ route('purchase-orders.show', $po) }}" class="font-medium hover:underline" dir="ltr">{{ $po->number }}</a>
                            <span class="mx-1 text-slate-300">·</span>{{ $po->supplier->name }}<span class="mx-1 text-slate-300">·</span><span class="text-slate-500">{{ $po->location->name }}</span>
                            @if ($po->source === 'auto')<span class="badge ms-1">تلقائي</span>@endif</div>
                        <div class="flex items-center gap-2"><span class="tabular-nums font-semibold">{{ $money($po->total) }}</span>
                            <a href="{{ route('purchase-orders.edit', $po) }}" class="btn btn-ghost !py-1">تعديل</a>
                            <form method="POST" action="{{ route('smart-reorder.send', $po) }}">@csrf<button class="btn btn-primary !py-1">إرسال للمورد</button></form></div>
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
                            <span class="font-semibold">أصناف بدون مورد</span> <span class="text-xs text-slate-500">— حدد المورد لكل صنف (يُحفظ موردًا مفضلًا)</span>
                        @endif
                        <div class="text-xs text-slate-500">{{ $g['location']->branch->name }} · {{ $g['location']->name }} — {{ count($g['lines']) }} صنف @if ($g['request_ids'])· يشمل {{ count($g['request_ids']) }} طلب داخلي @endif</div>
                    </div>
                    @if ($sid)<div class="text-end"><div class="text-xs text-slate-500">الإجمالي قبل الضريبة</div><div class="text-lg font-bold tabular-nums" data-total>{{ $money($g['total']) }}</div></div>@endif
                </div>

                @if ($sid)
                    <form method="POST" action="{{ route('smart-reorder.store') }}" class="sr-form">@csrf
                        <input type="hidden" name="supplier_id" value="{{ $sid }}"><input type="hidden" name="location_id" value="{{ $g['location']->id }}">
                        <input type="hidden" name="location" value="{{ $location?->id }}"><input type="hidden" name="target" value="{{ $target }}">
                @endif
                <div class="overflow-x-auto">
                    <table class="table">
                        <thead><tr>@if ($sid)<th class="w-8"></th>@endif<th>الصنف</th><th class="hidden md:table-cell">السبب</th><th class="hidden text-end sm:table-cell">المتوفر</th><th class="w-36">الكمية</th>@if ($sid)<th class="hidden text-end sm:table-cell">التكلفة</th><th class="text-end">الإجمالي</th>@else<th>المورد</th>@endif</tr></thead>
                        <tbody>
                            @foreach ($g['lines'] as $l)
                                <tr>
                                    @if ($sid)<td><input type="checkbox" name="pick[]" value="{{ $l['product_id'] }}" checked class="size-4 sr-pick" aria-label="تضمين {{ $l['name'] }}"></td>@endif
                                    <td class="min-w-32"><div class="font-medium">{{ $l['name'] }}</div><div class="text-xs text-slate-400"><span dir="ltr">{{ $l['sku'] }}</span><span class="sm:hidden"> · متوفر {{ $l['stock'] !== null ? $qty($l['stock']) : '—' }}</span></div>
                                        <div class="mt-1 md:hidden">@foreach ($l['reasons'] as $r)<span class="badge me-1 whitespace-nowrap text-[11px]">{{ $r }}</span>@endforeach</div></td>
                                    <td class="hidden text-sm md:table-cell">@foreach ($l['reasons'] as $r)<span @class(['badge me-1 whitespace-nowrap', 'badge-bad' => str_starts_with($r, 'نفد'), 'badge-warn' => str_contains($r, 'خلال')])>{{ $r }}</span>@endforeach</td>
                                    <td class="hidden whitespace-nowrap text-end tabular-nums text-sm sm:table-cell">{{ $l['stock'] !== null ? $qty($l['stock']) : '—' }}@if ($l['cover'] !== null)<div class="text-xs text-slate-400">{{ $qty($l['cover']) }} يوم</div>@endif</td>
                                    <td>@if ($sid)<div class="flex items-center gap-1"><input name="qty[{{ $l['product_id'] }}]" type="number" step="any" min="0" value="{{ $qty($l['quantity']) }}" data-cost="{{ $l['unit_cost'] }}" class="input !w-16 sm:!w-20 !py-1 tabular-nums sr-qty" dir="ltr"><span class="hidden text-xs text-slate-500 sm:inline">{{ $l['unit_name'] }}</span></div>
                                        @if ($l['factor'] != 1)<div class="text-xs text-slate-400">= {{ $qty($l['quantity'] * $l['factor']) }} بالأساسية</div>@endif
                                        @else<span class="tabular-nums">{{ $qty($l['quantity']) }}</span> <span class="text-xs text-slate-500">{{ $l['unit_name'] }}</span>@endif</td>
                                    @if ($sid)
                                        <td class="hidden whitespace-nowrap text-end tabular-nums text-sm sm:table-cell">{{ $money($l['unit_cost']) }}</td>
                                        <td class="whitespace-nowrap text-end tabular-nums font-medium" data-line>{{ $money($l['total']) }}</td>
                                    @else
                                        <td><form method="POST" action="{{ route('smart-reorder.assign') }}" class="flex gap-1">@csrf<input type="hidden" name="product_id" value="{{ $l['product_id'] }}">
                                            <select name="supplier_id" class="input !w-44 !py-1 text-sm" data-picker="supplier" data-picker-add="0" required><option value="">اختر المورد…</option>@foreach ($suppliers as $s)<option value="{{ $s->id }}">{{ $s->name }}</option>@endforeach</select>
                                            <button class="btn btn-ghost !py-1">حفظ</button></form></td>
                                    @endif
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                @if ($sid)
                        <div class="flex flex-wrap items-center justify-end gap-2 border-t border-slate-200 px-4 py-3 dark:border-slate-700">
                            <span class="me-auto text-xs text-slate-500">عدّل الكمية أو أزل تحديد الصنف. يُحفظ الأمر مسودةً يمكنك تعديلها قبل الإرسال.</span>
                            <button class="btn btn-ghost">إنشاء أمر شراء</button>
                            <button name="then" value="send" class="btn btn-primary" @disabled(! $g['phone']) title="{{ $g['phone'] ? 'ينشئ الأمر ويرسله للمورد على واتساب' : 'لا يوجد جوال للمورد' }}">إنشاء وإرسال واتساب</button>
                        </div>
                    </form>
                @endif
            </div>
        @empty
            <div class="card py-12 text-center">
                <div class="text-lg font-semibold">المخزون مغطّى ✓</div>
                <p class="mt-1 text-sm text-slate-500">لا يوجد صنف ناقص أو طلب داخلي معتمد ينتظر الطلب{{ $drafted ? ' — ويوجد '.$drafted.' صنف في مسودات بانتظار الإرسال' : '' }}.<br>الصفحة تقترح الكمية من سرعة البيع في آخر 30 يومًا وحد الطلب، وتقسّمها حسب مورد كل صنف.</p>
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
                f.querySelectorAll('button').forEach(b => b.disabled = !n || (b.value === 'send' && b.title.startsWith('لا يوجد جوال')));
            };
            f.addEventListener('input', sync); f.addEventListener('change', sync);
        });
    </script>
</x-layouts.app>
