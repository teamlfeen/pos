@php
    use App\Models\StockOrder;
    $tz = config('app.display_timezone');
    $s = fn ($t, $k) => (float) ($stats[$t]->{$k} ?? 0);
    $tabUrl = fn ($t) => route('stock-orders.index', array_filter(['type' => $t] + request()->only('from', 'to', 'location', 'q')));
@endphp
<x-layouts.app title="التعبئة والإنتاج والإتلاف">
    <div class="mb-4 grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
        <x-stat label="أوامر الفترة" :value="(int) $stats->sum('n')" :hint="$from.' → '.$to" />
        <x-stat label="قيمة التعبئة" :value="$s('fill', 'cost')" money :hint="(int) $s('fill', 'n').' أمر تعبئة'" tone="good" />
        <x-stat label="تكلفة الإنتاج" :value="$s('production', 'cost')" money :hint="(int) $s('production', 'n').' أمر إنتاج'" />
        <x-stat label="قيمة الإتلاف" :value="$s('waste', 'cost')" money :hint="(int) $s('waste', 'n').' أمر إتلاف'" tone="bad" />
    </div>

    <div class="grid gap-6 xl:grid-cols-3">
        <div class="space-y-4 xl:col-span-2">
            <form method="GET" class="card !p-3 flex flex-wrap items-end gap-2">
                @if ($type)<input type="hidden" name="type" value="{{ $type }}">@endif
                <div><label class="label">من</label><input type="date" name="from" value="{{ $from }}" class="input"></div>
                <div><label class="label">إلى</label><input type="date" name="to" value="{{ $to }}" class="input"></div>
                <div><label class="label">الموقع</label><select name="location" class="input w-52"><option value="">كل المواقع</option>@foreach ($locations as $l)<option value="{{ $l->id }}" @selected(request('location') == $l->id)>{{ $l->branch->name }} · {{ $l->name }}</option>@endforeach</select></div>
                <div class="flex-1"><label class="label">بحث</label><input name="q" value="{{ request('q') }}" class="input" placeholder="رقم الأمر أو اسم الصنف"></div>
                <button class="btn btn-ghost">تطبيق</button>
            </form>

            <div class="flex flex-wrap gap-1 rounded-xl bg-slate-100 p-1 text-sm dark:bg-slate-800">
                <a href="{{ $tabUrl(null) }}" @class(['rounded-lg px-4 py-1.5', 'bg-white font-semibold shadow-sm dark:bg-slate-900' => ! $type])>الكل</a>
                @foreach (StockOrder::TYPES as $k => $label)
                    <a href="{{ $tabUrl($k) }}" @class(['rounded-lg px-4 py-1.5', 'bg-white font-semibold shadow-sm dark:bg-slate-900' => $type === $k])>{{ $label }} <span class="text-xs text-slate-500">{{ (int) $s($k, 'n') }}</span></a>
                @endforeach
            </div>

            <div class="card overflow-x-auto">
                <table class="table">
                    <thead><tr><th>الرقم</th><th>النوع</th><th>التاريخ</th><th>الموقع</th><th>الأصناف</th><th class="text-end">التكلفة</th><th>بواسطة</th></tr></thead>
                    <tbody>
                    @forelse ($orders as $o)
                        <tr>
                            <td dir="ltr" class="text-start font-medium">{{ $o->number }}</td>
                            <td>
                                <span @class(['badge', 'badge-good' => $o->type === 'fill', 'badge-bad' => $o->type === 'waste'])>{{ StockOrder::TYPES[$o->type] }}</span>
                                @if ($o->reason)<div class="mt-1 text-xs text-slate-500">{{ StockOrder::WASTE_REASONS[$o->reason] ?? $o->reason }}</div>@endif
                            </td>
                            <td class="whitespace-nowrap tabular-nums text-slate-500">{{ $o->created_at->timezone($tz)->format('Y-m-d H:i') }}</td>
                            <td>{{ $o->location->branch->name }} · {{ $o->location->name }}</td>
                            <td class="text-sm">
                                @foreach ($o->items as $i)
                                    <div><span class="tabular-nums">{{ (float) $i['quantity'] }}</span> × {{ $i['name'] }}</div>
                                    @foreach ($i['components'] ?? [] as $c)
                                        <div class="ps-4 text-xs text-slate-500">− <span class="tabular-nums">{{ (float) $c['quantity'] }}</span> {{ $c['name'] }}</div>
                                    @endforeach
                                @endforeach
                                @if ($o->notes)<div class="mt-1 text-xs text-slate-500">{{ $o->notes }}</div>@endif
                            </td>
                            <td class="text-end tabular-nums">{{ number_format((float) $o->total_cost, 2) }}</td>
                            <td>{{ $o->user?->name }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="py-8 text-center text-slate-500">لا توجد أوامر في هذه الفترة.</td></tr>
                    @endforelse
                    </tbody>
                </table>
                <div class="mt-4">{{ $orders->links() }}</div>
            </div>
        </div>

        <form method="POST" action="{{ route('stock-orders.store') }}" class="card h-fit space-y-3" id="orderForm">
            @csrf
            <div class="font-bold">أمر جديد</div>
            <div class="grid grid-cols-3 gap-1 rounded-xl bg-slate-100 p-1 text-sm dark:bg-slate-800">
                @foreach (StockOrder::TYPES as $k => $label)
                    <label class="cursor-pointer"><input type="radio" name="type" value="{{ $k }}" class="peer sr-only" @checked(old('type', $type ?? 'fill') === $k) onchange="setOrderType(this.value)"><span class="block rounded-lg px-2 py-1.5 text-center peer-checked:bg-white peer-checked:font-semibold peer-checked:shadow-sm dark:peer-checked:bg-slate-900">{{ $label }}</span></label>
                @endforeach
            </div>
            <p class="text-xs text-slate-500" id="typeHint"></p>
            <div><label class="label">الموقع (معرض أو مستودع)</label><select name="location_id" class="input">@foreach ($locations as $l)<option value="{{ $l->id }}" @selected(old('location_id') == $l->id)>{{ $l->branch->name }} · {{ $l->name }}</option>@endforeach</select></div>
            <div data-only="waste"><label class="label">سبب الإتلاف</label><select name="reason" class="input">@foreach (StockOrder::WASTE_REASONS as $k => $label)<option value="{{ $k }}" @selected(old('reason') === $k)>{{ $label }}</option>@endforeach</select></div>
            <div class="flex gap-2 text-xs text-slate-500"><span class="flex-1">الصنف</span><span class="w-20">الكمية</span><span class="w-24" data-only="fill">تكلفة الوحدة</span><span class="w-6"></span></div>
            <div id="oItems" class="space-y-2"></div>
            <button type="button" class="btn btn-ghost w-full" onclick="addOItem()">+ صنف</button>
            <div><label class="label">ملاحظات</label><textarea name="notes" rows="2" class="input" maxlength="500">{{ old('notes') }}</textarea></div>
            <button class="btn btn-primary w-full">تنفيذ الأمر</button>
        </form>
    </div>

    <script>
        const oProducts = {{ Illuminate\Support\Js::from($products) }};
        const oHints = {
            fill: 'إدخال كمية للموقع بدون فاتورة شراء (رصيد افتتاحي، هدايا مورد…). التكلفة تدخل في متوسط تكلفة الصنف.',
            production: 'يخصم المكونات من نفس الموقع حسب الوصفة ويضيف المنتج المصنّع بتكلفة مكوناته. تظهر هنا الأصناف اللي لها مكونات فقط.',
            waste: 'إخراج كمية تالفة أو منتهية من المخزون، وتتسجّل بتكلفتها كخسارة.',
        };
        let oN = 0, oType = document.querySelector('#orderForm [name=type]:checked').value;
        function optionsFor(type) {
            const list = type === 'production' ? oProducts.filter(p => p.components_count > 0) : oProducts;
            return list.length ? list.map(p => `<option value="${p.id}" data-cost="${(+p.cost).toFixed(2)}">${p.name.replace(/</g, '&lt;')} (${p.sku})</option>`).join('') : '<option value="">لا توجد أصناف</option>';
        }
        function addOItem() {
            const i = oN++, row = document.createElement('div');
            row.className = 'flex gap-2';
            row.innerHTML = `<select name="items[${i}][product_id]" class="input flex-1" onchange="this.parentElement.querySelector('[data-cost]').placeholder = this.selectedOptions[0]?.dataset.cost || ''">${optionsFor(oType)}</select>`
                + `<input name="items[${i}][quantity]" type="number" min="0" step="any" value="1" class="input w-20" dir="ltr">`
                + `<input name="items[${i}][unit_cost]" type="number" min="0" step="0.0001" class="input w-24" dir="ltr" data-only="fill" data-cost>`
                + `<button type="button" class="w-6 text-slate-400 hover:text-rose-600" onclick="this.parentElement.remove()" aria-label="حذف">✕</button>`;
            document.getElementById('oItems').append(row);
            row.querySelector('select').dispatchEvent(new Event('change'));
            applyType();
        }
        function applyType() {
            document.querySelectorAll('#orderForm [data-only]').forEach(el => {
                el.hidden = el.dataset.only !== oType;
                if (el.matches('input,select')) el.disabled = el.hidden;
            });
            document.getElementById('typeHint').textContent = oHints[oType];
        }
        function setOrderType(t) {
            oType = t;
            document.getElementById('oItems').innerHTML = '';
            addOItem();
        }
        addOItem();
    </script>
</x-layouts.app>
