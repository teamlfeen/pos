@php
    use App\Models\StockOrder;
    $tz = config('app.display_timezone');
    $s = fn ($t, $k) => (float) ($stats[$t]->{$k} ?? 0);
    $tabUrl = fn ($t) => route('stock-orders.index', array_filter(['type' => $t] + request()->only('from', 'to', 'location', 'q')));
@endphp
<x-layouts.app :title="__('التعبئة والإنتاج والإتلاف')">
    <x-slot:actions><button type="button" class="btn btn-primary" onclick="document.getElementById('dlg-new').showModal()">+ {{ __('أمر جديد') }}</button></x-slot:actions>
    <div class="mb-4 grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
        <x-stat :label="__('أوامر الفترة')" :value="(int) $stats->sum('n')" :hint="$range->label()" />
        <x-stat :label="__('قيمة التعبئة')" :value="$s('fill', 'cost')" money :hint="__(':n أمر تعبئة', ['n' => (int) $s('fill', 'n')])" tone="good" />
        <x-stat :label="__('تكلفة الإنتاج')" :value="$s('production', 'cost')" money :hint="__(':n أمر إنتاج', ['n' => (int) $s('production', 'n')])" />
        <x-stat :label="__('قيمة الإتلاف')" :value="$s('waste', 'cost')" money :hint="__(':n أمر إتلاف', ['n' => (int) $s('waste', 'n')])" tone="bad" />
    </div>

    <div>
        <div class="space-y-4">
            <x-filter-bar :range="$range" :search="__('رقم الأمر أو اسم الصنف')" :keep="['type' => $type]" class="!mb-0">
                <div><label class="label !text-xs">{{ __('الموقع') }}</label><select name="location" class="input !w-52"><option value="">{{ __('كل المواقع') }}</option>@foreach ($locations as $l)<option value="{{ $l->id }}" @selected(request('location') == $l->id)>{{ $l->branch->name }} · {{ $l->name }}</option>@endforeach</select></div>
            </x-filter-bar>

            <div class="flex flex-wrap gap-1 rounded-xl bg-slate-100 p-1 text-sm dark:bg-slate-800">
                <a href="{{ $tabUrl(null) }}" @class(['rounded-lg px-4 py-1.5', 'bg-white font-semibold shadow-sm dark:bg-slate-900' => ! $type])>{{ __('الكل') }}</a>
                @foreach (StockOrder::TYPES as $k => $label)
                    <a href="{{ $tabUrl($k) }}" @class(['rounded-lg px-4 py-1.5', 'bg-white font-semibold shadow-sm dark:bg-slate-900' => $type === $k])>{{ __($label) }} <span class="text-xs text-slate-500">{{ (int) $s($k, 'n') }}</span></a>
                @endforeach
            </div>

            <div class="card overflow-x-auto">
                <table class="table">
                    <thead><tr><th>{{ __('الرقم') }}</th><th>{{ __('النوع') }}</th><th>{{ __('التاريخ') }}</th><th>{{ __('الموقع') }}</th><th>{{ __('الأصناف') }}</th><th class="text-end">{{ __('التكلفة') }}</th><th>{{ __('بواسطة') }}</th></tr></thead>
                    <tbody>
                    @forelse ($orders as $o)
                        <tr>
                            <td dir="ltr" class="whitespace-nowrap text-start font-medium">{{ $o->number }}</td>
                            <td class="whitespace-nowrap">
                                <span @class(['badge', 'badge-good' => $o->type === 'fill', 'badge-bad' => $o->type === 'waste'])>{{ __(StockOrder::TYPES[$o->type]) }}</span>
                                @if ($o->reason)<div class="mt-1 text-xs text-slate-500">{{ __(StockOrder::WASTE_REASONS[$o->reason] ?? $o->reason) }}</div>@endif
                            </td>
                            <td class="whitespace-nowrap tabular-nums text-slate-500">{{ $o->created_at->timezone($tz)->format('Y-m-d H:i') }}</td>
                            <td class="min-w-40"><div>{{ $o->location->name }}</div><div class="text-xs text-slate-500">{{ $o->location->branch->name }}</div></td>
                            <td class="min-w-48 text-sm">
                                @foreach ($o->items as $i)
                                    <div><span class="tabular-nums">{{ (float) ($i['batch']['quantity'] ?? $i['quantity']) }}</span> × {{ $i['name'] }}@isset($i['batch']) <span class="text-xs text-slate-500" data-batch-line>({{ __(':n :unit = :q :portion', ['n' => (float) $i['batch']['quantity'], 'unit' => $i['batch']['unit'], 'q' => (float) $i['quantity'], 'portion' => __($i['batch']['portion'])]) }})</span>@endisset</div>
                                    @foreach ($i['components'] ?? [] as $c)
                                        <div class="ps-4 text-xs text-slate-500">− <span class="tabular-nums">{{ (float) $c['quantity'] }}</span> {{ $c['name'] }}</div>
                                    @endforeach
                                @endforeach
                                @if ($o->notes)<div class="mt-1 text-xs text-slate-500">{{ $o->notes }}</div>@endif
                            </td>
                            <td class="text-end tabular-nums">{{ number_format((float) $o->total_cost, 2) }}</td>
                            <td class="whitespace-nowrap">{{ $o->user?->name }}</td>
                        </tr>
                    @empty
                        <x-empty-row cols="7">{{ __('لا توجد أوامر في هذه الفترة.') }}</x-empty-row>
                    @endforelse
                    </tbody>
                </table>
                <div class="mt-4">{{ $orders->links() }}</div>
            </div>
        </div>

        <dialog id="dlg-new" class="m-auto w-full max-w-xl rounded-2xl border border-slate-200 bg-white p-0 text-slate-800 shadow-2xl backdrop:bg-black/50 backdrop:backdrop-blur-sm dark:border-slate-800 dark:bg-slate-900 dark:text-slate-100">
        <form method="POST" action="{{ route('stock-orders.store') }}" class="space-y-3 p-6 max-h-[90vh] overflow-y-auto" id="orderForm">
            <button type="button" class="float-left text-slate-400 hover:text-slate-900 dark:hover:text-white" onclick="this.closest('dialog').close()" aria-label="{{ __('إغلاق') }}">✕</button>
            @csrf
            <div class="font-bold">{{ __('أمر جديد') }}</div>
            <div class="grid grid-cols-3 gap-1 rounded-xl bg-slate-100 p-1 text-sm dark:bg-slate-800">
                @foreach (StockOrder::TYPES as $k => $label)
                    <label class="cursor-pointer"><input required type="radio" name="type" value="{{ $k }}" class="peer sr-only" @checked(old('type', $type ?? 'fill') === $k) onchange="setOrderType(this.value)"><span class="block rounded-lg px-2 py-1.5 text-center peer-checked:bg-white peer-checked:font-semibold peer-checked:shadow-sm dark:peer-checked:bg-slate-900">{{ __($label) }}</span></label>
                @endforeach
            </div>
            <p class="text-xs text-slate-500" id="typeHint"></p>
            <div><label class="label">{{ __('الموقع (معرض أو مستودع)') }}</label><select required name="location_id" class="input">@foreach ($locations as $l)<option value="{{ $l->id }}" @selected(old('location_id') == $l->id)>{{ $l->branch->name }} · {{ $l->name }}</option>@endforeach</select></div>
            <div data-only="waste"><label class="label">{{ __('سبب الإتلاف') }}</label><select name="reason" class="input">@foreach (StockOrder::WASTE_REASONS as $k => $label)<option value="{{ $k }}" @selected(old('reason') === $k)>{{ __($label) }}</option>@endforeach</select></div>
            <div class="flex gap-2 text-xs text-slate-500"><span class="flex-1">{{ __('الصنف') }}</span><span class="w-20">{{ __('الكمية') }}</span><span class="w-24" data-only="fill">{{ __('تكلفة الوحدة') }}</span><span class="w-6"></span></div>
            <div id="oItems" class="space-y-2"></div>
            <button type="button" class="btn btn-ghost w-full" onclick="addOItem()">+ {{ __('صنف') }}</button>
            <div><label class="label">{{ __('ملاحظات') }}</label><textarea name="notes" rows="2" class="input" maxlength="500">{{ old('notes') }}</textarea></div>
            <button class="btn btn-primary w-full">{{ __('تنفيذ الأمر') }}</button>
        </form>
        </dialog>
        @if ($errors->any())<script>addEventListener('DOMContentLoaded', () => document.getElementById('dlg-new').showModal())</script>@endif
    </div>

    <script>
        const __ = s => (window.I18N && window.I18N[s]) || s; // يعمل قبل تحميل app.js لأن السكربت ينفَّذ فورًا
        const oProducts = {{ Illuminate\Support\Js::from($products) }};
        const oHints = {
            fill: __('إدخال كمية للموقع بدون فاتورة شراء (رصيد افتتاحي، هدايا مورد…). التكلفة تدخل في متوسط تكلفة الصنف.'),
            production: __('يخصم المكونات من الموقع نفسه حسب الوصفة ويضيف المنتج المصنّع بتكلفة مكوناته. تظهر هنا الأصناف التي لها مكونات فقط.'),
            waste: __('إخراج كمية تالفة أو منتهية من المخزون، وتُسجَّل بتكلفتها خسارةً.'),
        };
        let oN = 0, oType = document.querySelector('#orderForm [name=type]:checked').value;
        function optionsFor(type) {
            const list = type === 'production' ? oProducts.filter(p => p.components_count > 0) : oProducts;
            return list.length ? list.map(p => `<option value="${p.id}" data-cost="${(+p.cost).toFixed(2)}">${p.name.replace(/</g, '&lt;')} (${p.sku})</option>`).join('') : '<option value="">' + __('لا توجد أصناف') + '</option>';
        }
        function addOItem() {
            const i = oN++, row = document.createElement('div');
            row.className = 'flex gap-2';
            row.innerHTML = `<select name="items[${i}][product_id]" class="input flex-1" data-picker="product" data-picker-add="0" onchange="oUnits(this)">${optionsFor(oType)}</select>`
                + `<input name="items[${i}][quantity]" type="number" min="0" step="any" value="1" class="input w-20" dir="ltr">`
                + `<select name="items[${i}][unit]" class="input w-28 shrink-0" aria-label="${__('الوحدة')}" data-o-unit></select>`
                + `<input name="items[${i}][unit_cost]" type="number" min="0" step="0.0001" class="input w-24" dir="ltr" data-only="fill" data-cost>`
                + `<button type="button" class="w-6 text-slate-400 hover:text-rose-600" onclick="this.parentElement.remove()" aria-label="${__('حذف')}">✕</button>`;
            document.getElementById('oItems').append(row);
            window.picker?.enhance(row.querySelector('select'));
            row.querySelector('select').dispatchEvent(new Event('change'));
            applyType();
        }
        // الوحدة: وحدة المخزون، والوحدة الكاملة للمُحضَّر المقسَّم (كيكة = 8 قطع، TAS-4024)
        function oUnits(sel) {
            const row = sel.closest('div:has(> [data-o-unit])'), p = oProducts.find(p => p.id == sel.value), u = row.querySelector('[data-o-unit]'), esc = v => String(v ?? '').replace(/</g, '&lt;');
            row.querySelector('input[data-cost]').placeholder = sel.selectedOptions[0]?.dataset.cost || '';
            u.innerHTML = `<option value="">${esc(p?.unit)}</option>` + (p && +p.portions > 1 && p.batch_unit ? `<option value="batch">${esc(p.batch_unit)} = ${+p.portions} × ${esc(p.unit)}</option>` : '');
            u.hidden = u.disabled = u.options.length < 2;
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
