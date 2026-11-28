@php
    $q = fn ($v) => rtrim(rtrim(number_format((float) $v, 3, '.', ''), '0'), '.');
    $options = collect($product->variant_options ?? []);
    $total = fn ($id) => (float) ($levels[$id] ?? collect())->sum('quantity');
@endphp
<x-layouts.app :title="__('متغيرات :name', ['name' => $product->name])">
    <x-slot:actions>
        <a href="{{ route('products', ['q' => $product->sku]) }}" class="btn btn-ghost">{{ __('رجوع للأصناف') }}</a>
    </x-slot:actions>

    <div class="card mb-4 flex flex-wrap items-center gap-x-6 gap-y-2 text-sm">
        <span><span class="text-slate-500">{{ __('الصنف:') }}</span> <b>{{ $product->name }}</b> <span class="text-slate-500" dir="ltr">#{{ $product->sku }}</span></span>
        @if ($product->category)<span><span class="text-slate-500">{{ __('التصنيف:') }}</span> {{ $product->category->name }}</span>@endif
        @if ($product->has_variants)
            <span><span class="text-slate-500">{{ __('المتغيرات') }}:</span> <b class="tabular-nums">{{ $variants->where('is_active', true)->count() }}</b> {{ __('مفعّل') }}@if ($variants->where('is_active', false)->count()) · {{ __(':n موقوف', ['n' => $variants->where('is_active', false)->count()]) }}@endif</span>
            <span><span class="text-slate-500">{{ __('إجمالي الرصيد:') }}</span> <b class="tabular-nums">{{ $q($levels->flatten()->sum('quantity')) }}</b></span>
        @endif
    </div>

    <div class="card min-w-0 !pt-2" data-tabs="variants">
        <div class="tabs mb-4" role="tablist" aria-label="{{ __('أقسام المتغيرات') }}">
            @if ($variants->isNotEmpty())
                <button type="button" role="tab" class="tab" data-tab="variants">{{ __('المتغيرات') }} <span class="tab-count">{{ $variants->count() }}</span></button>
                <button type="button" role="tab" class="tab" data-tab="stock">{{ __('الرصيد') }} <span class="tab-count">{{ $q($levels->flatten()->sum('quantity')) }}</span></button>
            @endif
            <button type="button" role="tab" class="tab" data-tab="options">{{ __('الخيارات') }} <span class="tab-count">{{ $options->count() }}</span></button>
        </div>

        @if ($variants->isNotEmpty())
        <form method="POST" action="{{ route('products.variants.update', $product) }}" data-panel="variants" role="tabpanel" id="varForm">
            @csrf @method('PUT')
            <div class="mb-3 flex flex-wrap items-center justify-between gap-3">
                <div class="text-sm text-slate-500">{{ __('عدّل الرمز والباركود والسعر لكل تركيبة، أو طبّق سعرًا موحدًا.') }}</div>
                @if ($canEdit)
                    <div class="flex flex-wrap items-center gap-2 text-sm">
                        <input type="number" step="0.01" min="0" id="bulkPrice" class="input w-28 !py-1.5" placeholder="{{ __('سعر') }}" dir="ltr" aria-label="{{ __('سعر موحد') }}">
                        <button type="button" class="btn btn-ghost !py-1.5" onclick="bulk('price', bulkPrice.value)">{{ __('تطبيق السعر على الكل') }}</button>
                        <button type="button" class="btn btn-ghost !py-1.5" onclick="genBarcodes()" title="{{ __('EAN-13 داخلي (يبدأ بـ 2) للمتغيرات بدون باركود') }}">{{ __('توليد الباركود الناقص') }}</button>
                    </div>
                @endif
            </div>
            @error('variants')<div class="mb-3 rounded-xl border border-rose-200 bg-rose-50 p-3 text-sm text-rose-700 dark:border-rose-900 dark:bg-rose-950 dark:text-rose-300">{{ $message }}</div>@enderror
            <div class="overflow-x-auto">
                <table class="table text-sm">
                    <thead><tr><th>{{ __('المتغير') }}</th><th>{{ __('الرمز (SKU)') }}</th><th>{{ __('الباركود') }}</th><th>{{ __('السعر') }}</th><th>{{ __('التكلفة') }}</th><th class="text-center">{{ __('الرصيد') }}</th><th class="text-center">{{ __('مفعّل') }}</th></tr></thead>
                    <tbody>
                    @foreach ($variants as $v)
                        @php $code = $v->barcodes->firstWhere('quantity', 1)?->barcode; $n = "variants[{$v->id}]"; @endphp
                        <tr @class(['opacity-60' => ! $v->is_active]) data-row>
                            <td class="whitespace-nowrap font-medium">{{ $v->variantLabel() }}</td>
                            <td><input name="{{ $n }}[sku]" value="{{ old("variants.{$v->id}.sku", $v->sku) }}" class="input w-36 !py-1" dir="ltr" required @disabled(! $canEdit)></td>
                            <td><input name="{{ $n }}[barcode]" value="{{ old("variants.{$v->id}.barcode", $code) }}" class="input w-40 !py-1" dir="ltr" data-barcode @disabled(! $canEdit)></td>
                            <td><input name="{{ $n }}[price]" value="{{ old("variants.{$v->id}.price", (float) $v->price) }}" type="number" step="0.01" min="0" class="input w-28 !py-1" dir="ltr" data-price required @disabled(! $canEdit)></td>
                            <td><input name="{{ $n }}[cost]" value="{{ old("variants.{$v->id}.cost", (float) $v->cost) }}" type="number" step="0.0001" min="0" class="input w-28 !py-1" dir="ltr" @disabled(! $canEdit)></td>
                            <td class="text-center tabular-nums">{{ $q($total($v->id)) }}</td>
                            <td class="text-center"><input type="hidden" name="{{ $n }}[is_active]" value="0"><input type="checkbox" name="{{ $n }}[is_active]" value="1" @checked(old("variants.{$v->id}.is_active", $v->is_active)) @disabled(! $canEdit) aria-label="{{ __('مفعّل') }}"></td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
            @if ($canEdit)
                <div class="mt-4 flex flex-wrap items-center justify-between gap-3 border-t border-slate-200 pt-4 dark:border-slate-800">
                    <p class="text-xs text-slate-500">{{ __('الرصيد يُعدَّل من الجرد أو الاستلام أو التحويل مثل أي صنف. لا يظهر المتغير الموقوف في نقطة البيع.') }}</p>
                    <button class="btn btn-primary">{{ __('حفظ المتغيرات') }}</button>
                </div>
            @endif
        </form>
            @endif

        {{-- مصفوفة الرصيد --}}
        <section data-panel="stock" role="tabpanel" class="min-w-0">
            <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
                <div class="font-bold">{{ __('الرصيد') }} {{ $matrix ? '— '.$matrix['rows']['name'].' × '.$matrix['cols']['name'] : __('حسب الموقع') }}</div>
                <form method="GET" action="#tab-stock" class="flex gap-2">
                    <select name="location" class="input !py-1.5" onchange="this.form.submit()" aria-label="{{ __('الموقع') }}">
                        <option value="">{{ __('كل المواقع') }}</option>
                        @foreach ($locations as $l)<option value="{{ $l->id }}" @selected($location?->id === $l->id)>{{ $l->branch->code }} · {{ $l->name }}</option>@endforeach
                    </select>
                </form>
            </div>
            @if ($variants->isEmpty())
                <div class="py-8 text-center text-sm text-slate-500">{{ __('حدد الخيارات لتوليد المتغيرات.') }}</div>
            @elseif ($matrix)
                <div class="overflow-x-auto">
                    <table class="table text-sm">
                        <thead><tr><th class="whitespace-nowrap">{{ $matrix['rows']['name'] }} \ {{ $matrix['cols']['name'] }}</th>@foreach ($matrix['cols']['values'] as $c)<th class="whitespace-nowrap text-center">{{ $c }}</th>@endforeach<th class="text-center">{{ __('المجموع') }}</th></tr></thead>
                        <tbody>
                        @foreach ($matrix['rows']['values'] as $r)
                            @php $row = $matrix['cells'][$r] ?? []; @endphp
                            <tr>
                                <th class="whitespace-nowrap text-start">{{ $r }}</th>
                                @foreach ($matrix['cols']['values'] as $c)
                                    @php $cell = $row[$c] ?? null; @endphp
                                    <td @class(['text-center tabular-nums', 'text-slate-400' => ! $cell || ! $cell['active'], 'font-semibold' => $cell && $cell['qty'] > 0, 'text-amber-600' => $cell && $cell['active'] && $cell['qty'] <= 0])>{{ $cell ? $q($cell['qty']) : '—' }}</td>
                                @endforeach
                                <td class="text-center font-bold tabular-nums">{{ $q(collect($row)->sum('qty')) }}</td>
                            </tr>
                        @endforeach
                        </tbody>
                        <tfoot><tr><th>{{ __('المجموع') }}</th>@foreach ($matrix['cols']['values'] as $c)<td class="text-center font-bold tabular-nums">{{ $q(collect($matrix['cells'])->sum(fn ($r) => $r[$c]['qty'] ?? 0)) }}</td>@endforeach<td class="text-center font-bold tabular-nums">{{ $q(collect($matrix['cells'])->flatten(1)->sum('qty')) }}</td></tr></tfoot>
                    </table>
                </div>
            @else
                <div class="overflow-x-auto">
                    <table class="table text-sm">
                        <thead><tr><th>{{ __('المتغير') }}</th>@foreach ($locations as $l)<th class="whitespace-nowrap text-center">{{ $l->branch->code }}<div class="text-xs font-normal">{{ $l->name }}</div></th>@endforeach<th class="text-center">{{ __('المجموع') }}</th></tr></thead>
                        <tbody>
                        @foreach ($variants as $v)
                            @php $lv = ($levels[$v->id] ?? collect())->keyBy('location_id'); @endphp
                            <tr @class(['opacity-50' => ! $v->is_active])><td class="whitespace-nowrap">{{ $v->variantLabel() }}</td>@foreach ($locations as $l)<td class="text-center tabular-nums">{{ isset($lv[$l->id]) ? $q($lv[$l->id]->quantity) : '—' }}</td>@endforeach<td class="text-center font-bold tabular-nums">{{ $q($total($v->id)) }}</td></tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </section>

        {{-- الخيارات --}}
        <section data-panel="options" role="tabpanel" class="max-w-2xl">
            <p class="mb-3 text-xs text-slate-500">{{ __('مثل: اللون — أسود، أبيض، كحلي / المقاس — 40، 41، 42. كل تركيبة تصبح متغيرًا له رمزه وباركوده وسعره ومخزونه. حذف قيمة يوقف متغيراتها ولا يحذفها.') }}</p>
            @if (! $convertible)
                <div class="rounded-xl border border-amber-200 bg-amber-50 p-3 text-sm text-amber-800 dark:border-amber-900 dark:bg-amber-950 dark:text-amber-200">{{ __('على الصنف حركات مخزون أو فواتير، فلا يمكن تحويله إلى قالب متغيرات. أنشئ صنفًا جديدًا واختر «صنف بمتغيرات».') }}</div>
            @elseif ($canEdit)
                <form method="POST" action="{{ route('products.variants.options', $product) }}" class="space-y-3" id="optForm">
                    @csrf @method('PUT')
                    <div id="optRows" class="space-y-3"></div>
                    <button type="button" class="btn btn-ghost w-full" id="addOpt" onclick="addOpt()">+ {{ __('خيار') }}</button>
                    @error('options')<div class="text-sm text-rose-600">{{ $message }}</div>@enderror
                    <div class="flex items-center justify-between gap-2 border-t border-slate-200 pt-3 dark:border-slate-800">
                        <span class="text-xs text-slate-500">{{ __('التركيبات:') }} <b id="comboCount" class="tabular-nums">0</b></span>
                        <button class="btn btn-primary">{{ $product->has_variants ? __('حفظ وتوليد الناقص') : __('تحويل وتوليد المتغيرات') }}</button>
                    </div>
                </form>
            @else
                @foreach ($options as $o)<div class="mb-2 text-sm"><b>{{ $o['name'] }}:</b> {{ implode('، ', $o['values']) }}</div>@endforeach
            @endif
        </section>
    </div>
    @if ($errors->has('options') || $errors->has('options.*'))<script>history.replaceState(null, '', '#tab-options')</script>@endif

    @if ($convertible && $canEdit)
        <script>
            const OPTS = @json(old('options') ? collect(old('options'))->values() : $options->map(fn ($o) => ['name' => $o['name'], 'values' => implode('، ', $o['values'])])->values());
            const esc = v => String(v ?? '').replace(/[&<>"]/g, c => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;'}[c]));
            let optN = 0;
            function addOpt(o = {}) {
                const i = optN++, el = document.createElement('div');
                el.className = 'space-y-2 rounded-xl border border-slate-200 p-3 dark:border-slate-700';
                el.dataset.opt = i;
                el.innerHTML = `<div class="flex gap-2"><input name="options[${i}][name]" value="${esc(o.name)}" class="input" placeholder="${i === 0 ? @js(__('اللون')) : i === 1 ? @js(__('المقاس')) : @js(__('السعة'))}" maxlength="30" aria-label="{{ __('اسم الخيار') }}"><button type="button" class="px-2 text-rose-600" title="{{ __('حذف') }}" onclick="this.closest('[data-opt]').remove(); count()">✕</button></div>
                    <textarea name="options[${i}][values]" rows="2" class="input" placeholder="${i === 0 ? @js(__('أسود، أبيض، كحلي')) : '40، 41، 42، 43'}" aria-label="{{ __('القيم') }}">${esc(o.values)}</textarea>`;
                document.getElementById('optRows').append(el);
                el.querySelectorAll('input,textarea').forEach(x => x.addEventListener('input', count));
                count();
            }
            function count() {
                const rows = [...document.querySelectorAll('[data-opt]')];
                const n = rows.reduce((t, r) => { const v = r.querySelector('textarea').value.split(/[\n,،]+/).map(s => s.trim()).filter(Boolean); return r.querySelector('input').value.trim() && v.length ? t * new Set(v).size : t; }, 1);
                document.getElementById('comboCount').textContent = rows.length ? n : 0;
                document.getElementById('addOpt').hidden = rows.length >= {{ App\Services\VariantService::MAX_OPTIONS }};
            }
            (OPTS.length ? OPTS : [{}]).forEach(o => addOpt(o));
        </script>
    @endif
    @if ($variants->isNotEmpty() && $canEdit)
        <script>
            function bulk(field, value) { if (value === '') return; document.querySelectorAll(`#varForm [data-${field}]`).forEach(el => el.value = value); }
            // EAN-13 داخلي: 2 + رقم الصنف + تسلسل + خانة التحقق
            function genBarcodes() {
                const base = '2' + String({{ $product->id }}).padStart(6, '0').slice(-6);
                let n = 0;
                document.querySelectorAll('#varForm [data-barcode]').forEach(el => {
                    n++;
                    if (el.value.trim()) return;
                    const d = base + String(n).padStart(5, '0');
                    const sum = [...d].reduce((s, c, i) => s + +c * (i % 2 ? 3 : 1), 0);
                    el.value = d + ((10 - sum % 10) % 10);
                });
            }
        </script>
    @endif
</x-layouts.app>
