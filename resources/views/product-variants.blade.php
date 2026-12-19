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
            @if ($product->has_variants && $options->isNotEmpty())
                <button type="button" role="tab" class="tab" data-tab="images">{{ __('الصور حسب الخيار') }}</button>
            @endif
            <button type="button" role="tab" class="tab" data-tab="options">{{ __('الخيارات') }} <span class="tab-count">{{ $options->count() }}</span></button>
            @if ($product->has_variants)
                @if ($sizes)<button type="button" role="tab" class="tab" data-tab="guide">{{ __('دليل المقاسات') }}@if ($product->size_guide) <span class="tab-count">✓</span>@endif</button>@endif
            @endif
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
                    <thead><tr><th>{{ __('المتغير') }}</th><th>{{ __('الرمز (SKU)') }}</th><th>{{ __('الباركود') }}</th><th>{{ __('السعر') }}</th><th>{{ __('التكلفة') }}</th><th class="text-center">{{ __('الرصيد') }}</th><th class="text-center">{{ __('مفعّل') }}</th><th>{{ __('وصف الخيار في المنيو') }}</th></tr></thead>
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
                            {{-- خيار الشراء في المنيو (TAS-3046): سطر قصير تحت اسم الخيار --}}
                            <td class="min-w-56 space-y-1">
                                <input name="{{ $n }}[variant_desc]" value="{{ old("variants.{$v->id}.variant_desc", $v->variant_desc) }}" class="input !py-1" maxlength="160" placeholder="{{ __('مثال: عشر قطع بنكهات مشكلة') }}" aria-label="{{ __('وصف :v', ['v' => $v->variantLabel()]) }}" @disabled(! $canEdit)>
                                <input name="{{ $n }}[variant_desc_en]" value="{{ old("variants.{$v->id}.variant_desc_en", $v->variant_desc_en) }}" class="input !py-1" dir="ltr" maxlength="160" placeholder="{{ __('بالإنجليزية') }}" aria-label="{{ __('وصف :v بالإنجليزية', ['v' => $v->variantLabel()]) }}" @disabled(! $canEdit)>
                            </td>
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

        {{-- صور لكل قيمة خيار (TAS-2871): تُرفع مرة للون فتظهر لكل مقاساته، وتتبدل في المتجر عند اختياره --}}
        @if ($product->has_variants && $options->isNotEmpty())
            @php $imgOption = $product->option_images['option'] ?? null; @endphp
            <section data-panel="images" role="tabpanel" class="min-w-0" id="optImages">
                <div class="mb-4 flex flex-wrap items-end gap-3">
                    <label class="text-sm">
                        <span class="mb-1 block font-medium">{{ __('الصور تتبع') }}</span>
                        <select id="imgOption" class="input w-48" @disabled(! $canEdit)>
                            <option value="">{{ __('لا شيء (صور الصنف للكل)') }}</option>
                            @foreach ($options as $o)<option value="{{ $o['name'] }}" @selected($imgOption === $o['name'])>{{ $o['name'] }}</option>@endforeach
                        </select>
                    </label>
                    <p class="max-w-xl flex-1 text-xs leading-5 text-slate-500">{{ __('ارفع صور كل لون مرة واحدة، فتظهر لكل متغيراته في المتجر ونقطة البيع والتطبيق، وتتبدل في صفحة المنتج عند اختياره. الصورة الأولى غلاف اللون، والمتغير الذي له صوره الخاصة يبقى عليها.') }}</p>
                </div>
                <div id="imgRows" class="divide-y divide-slate-200 dark:divide-slate-800"></div>
            </section>

            {{-- معاينة الصورة قبل الرفع وإزالة خلفيتها في المتصفح --}}
            <dialog id="dlg-bg" class="m-auto w-full max-w-lg overflow-clip rounded-2xl border border-slate-200 bg-white p-0 text-slate-800 shadow-2xl backdrop:bg-black/50 backdrop:backdrop-blur-sm dark:border-slate-800 dark:bg-slate-900 dark:text-slate-100">
                <div class="flex items-start justify-between gap-3 border-b border-slate-200 px-6 py-4 dark:border-slate-800">
                    <div class="min-w-0"><h3 class="text-lg font-bold">{{ __('صورة') }} <span id="bgValue"></span></h3><p class="mt-0.5 text-xs text-slate-500">{{ __('أزل الخلفية إن أردت، ثم احفظ. يُحفظ الأصل مع الصورة.') }}</p></div>
                    <button type="button" class="grid size-8 shrink-0 place-items-center rounded-full text-slate-400 hover:bg-slate-100 hover:text-slate-900 dark:hover:bg-slate-800 dark:hover:text-white" onclick="this.closest('dialog').close()" aria-label="{{ __('إغلاق') }}">✕</button>
                </div>
                <div class="space-y-4 px-6 py-5">
                    <div id="bgStage" class="relative grid aspect-square place-items-center overflow-hidden rounded-xl border border-slate-200 dark:border-slate-700">
                        <img id="bgImg" alt="" class="max-h-full max-w-full object-contain">
                        <div id="bgBusy" class="absolute inset-0 hidden place-items-center bg-white/80 text-sm font-medium dark:bg-slate-900/80"><span><span class="me-2 inline-block size-4 animate-spin rounded-full border-2 border-current border-t-transparent align-middle"></span><span id="bgBusyText">{{ __('جارٍ إزالة الخلفية…') }}</span></span></div>
                    </div>
                    <div class="flex flex-wrap items-center gap-2">
                        <button type="button" id="bgRemove" class="btn btn-ghost">{{ __('إزالة الخلفية') }}</button>
                        <button type="button" id="bgUndo" class="btn btn-ghost hidden">{{ __('الرجوع للأصل') }}</button>
                        <div id="bgFill" class="ms-auto hidden items-center gap-1 rounded-xl border border-slate-200 p-1 text-sm dark:border-slate-700" role="radiogroup" aria-label="{{ __('الخلفية') }}">
                            <button type="button" role="radio" data-fill="white" aria-checked="true" class="rounded-lg px-3 py-1 aria-checked:bg-slate-900 aria-checked:text-white dark:aria-checked:bg-white dark:aria-checked:text-slate-900">{{ __('بيضاء') }}</button>
                            <button type="button" role="radio" data-fill="none" aria-checked="false" class="rounded-lg px-3 py-1 aria-checked:bg-slate-900 aria-checked:text-white dark:aria-checked:bg-white dark:aria-checked:text-slate-900">{{ __('شفافة') }}</button>
                        </div>
                    </div>
                </div>
                <div class="flex justify-end gap-2 border-t border-slate-200 bg-slate-50 px-6 py-3 dark:border-slate-800 dark:bg-slate-900/60">
                    <button type="button" class="btn btn-ghost" onclick="this.closest('dialog').close()">{{ __('إلغاء') }}</button>
                    <button type="button" id="bgSave" class="btn btn-primary min-w-24">{{ __('حفظ') }}</button>
                </div>
            </dialog>
        @endif

        {{-- الخيارات --}}
        <section data-panel="options" role="tabpanel" class="max-w-2xl">
            {{-- المثال من أول قالب يناسب نشاط المنشأة (TAS-3429): الحجم للمطعم، والمقاس للملابس… --}}
            @php $ex = collect($presets)->first(); @endphp
            <p class="mb-3 text-xs text-slate-500">{{ __('مثل: :example. كل تركيبة تصبح متغيرًا له رمزه وباركوده وسعره ومخزونه. حذف قيمة يوقف متغيراتها ولا يحذفها.', ['example' => $ex ? collect($ex['options'])->map(fn ($o) => $o['name'].' — '.$o['values'])->implode(' / ') : __('اللون — أسود، أبيض / المقاس — 40، 42')]) }}</p>
            @if (! $convertible)
                <div class="rounded-xl border border-amber-200 bg-amber-50 p-3 text-sm text-amber-800 dark:border-amber-900 dark:bg-amber-950 dark:text-amber-200">{{ __('على الصنف حركات مخزون أو فواتير، فلا يمكن تحويله إلى قالب متغيرات. أنشئ صنفًا جديدًا واختر «صنف بمتغيرات».') }}</div>
            @elseif ($canEdit)
                <form method="POST" action="{{ route('products.variants.options', $product) }}" class="space-y-3" id="optForm">
                    @csrf @method('PUT')
                    {{-- قوالب جاهزة حسب النشاط (TAS-2872): نقرة تملأ الخيارات بقيمها بالترتيب القياسي، ويعدّلها التاجر قبل الحفظ --}}
                    <div class="rounded-xl bg-slate-50 p-3 dark:bg-slate-800/50" data-presets>
                        <div class="mb-2 text-xs font-bold text-slate-500">{{ __('قوالب جاهزة') }}</div>
                        <div class="flex flex-wrap gap-2">
                            @foreach (collect($presets)->where('suggested', true) as $p)
                                <button type="button" class="chip" data-preset="{{ $p['key'] }}">{{ $p['label'] }}</button>
                            @endforeach
                        </div>
                        @if (collect($presets)->where('suggested', false)->isNotEmpty())
                        <details class="mt-2" @if (collect($presets)->where('suggested', true)->isEmpty()) open @endif>
                            <summary class="cursor-pointer text-xs text-slate-500">{{ collect($presets)->where('suggested', true)->isEmpty() ? __('اختر قالبًا') : __('قوالب أنشطة أخرى') }}</summary>
                            <div class="mt-2 flex flex-wrap gap-2">
                                @foreach (collect($presets)->where('suggested', false) as $p)
                                    <button type="button" class="chip" data-preset="{{ $p['key'] }}">{{ $p['label'] }}</button>
                                @endforeach
                            </div>
                        </details>
                        @endif
                        <input type="hidden" name="guide_preset" id="guidePreset" value="">
                        <p class="mt-2 hidden text-xs text-slate-500" id="presetHint">{{ __('سيُضاف جدول المقاسات الخاص بالقالب إلى «دليل المقاسات» عند الحفظ إن لم يكن للصنف جدول.') }}</p>
                    </div>
                    <div id="optRows" class="space-y-3"></div>
                    <button type="button" class="btn btn-ghost w-full" id="addOpt">+ {{ __('خيار') }}</button>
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

        {{-- دليل المقاسات (TAS-2872): جدول بالسنتيمتر يظهر في صفحة المنتج بزر «دليل المقاسات» ومبدّل سم/إنش --}}
        @if ($product->has_variants && $sizes)
            <section data-panel="guide" role="tabpanel">
                <p class="mb-3 text-xs text-slate-500">{{ __('يظهر في صفحة المنتج بزر «دليل المقاسات». اكتب القياسات بالسنتيمتر وعلّم أعمدة القياس، فيحوّلها المتجر إلى إنش عند الطلب.') }}</p>
                @if ($canEdit)
                    <form method="POST" action="{{ route('products.variants.size-guide', $product) }}" id="guideForm" class="space-y-3">
                        @csrf @method('PUT')
                        <input type="hidden" name="guide" id="guideJson">
                        <div class="flex flex-wrap items-center gap-2">
                            <label for="guideTpl" class="text-sm">{{ __('ابدأ من جدول جاهز') }}</label>
                            <select id="guideTpl" class="input !w-auto">
                                <option value="">—</option>
                                @foreach ($guides as $g)<option value="{{ $g['key'] }}">{{ $g['label'] }}</option>@endforeach
                            </select>
                        </div>
                        <div class="overflow-x-auto rounded-xl border border-slate-200 dark:border-slate-700">
                            <table class="w-full text-sm" id="guideTable"></table>
                        </div>
                        <div class="flex flex-wrap gap-2">
                            <button type="button" class="btn btn-ghost" id="guideRow">+ {{ __('صف') }}</button>
                            <button type="button" class="btn btn-ghost" id="guideCol">+ {{ __('عمود') }}</button>
                        </div>
                        <div>
                            <label for="guideNote" class="label">{{ __('طريقة القياس') }}</label>
                            <textarea id="guideNote" rows="2" maxlength="300" class="input" placeholder="{{ __('مثال: قِس محيط الصدر من أعرض نقطة.') }}"></textarea>
                        </div>
                        <div class="flex items-center justify-between gap-2 border-t border-slate-200 pt-3 dark:border-slate-800">
                            @if ($product->size_guide)<button type="submit" class="btn btn-ghost text-rose-600" data-guide-off>{{ __('إيقاف الدليل') }}</button>@else<span></span>@endif
                            <button class="btn btn-primary">{{ __('حفظ الدليل') }}</button>
                        </div>
                    </form>
                @elseif ($product->size_guide)
                    @include('store.size-guide-table', ['guide' => $product->size_guide])
                @else
                    <p class="text-sm text-slate-500">{{ __('لا يوجد دليل مقاسات.') }}</p>
                @endif
            </section>
        @endif
    </div>
    @if ($errors->has('options') || $errors->has('options.*'))<script>history.replaceState(null, '', '#tab-options')</script>@endif

    @if ($convertible && $canEdit)
        <script>
            const OPTS = @json(old('options') ? collect(old('options'))->values() : $options->map(fn ($o) => ['name' => $o['name'], 'values' => implode('، ', $o['values'])])->values());
            const esc = v => String(v ?? '').replace(/[&<>"]/g, c => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;'}[c]));
            // أمثلة حقول الخيار من أول قالب يناسب النشاط (TAS-3429): الحجم للمطعم بدل اللون والمقاس
            const HINT = @json(collect($presets)->first()['options'] ?? []);
            let optN = 0;
            function addOpt(o = {}) {
                const i = optN++, el = document.createElement('div');
                el.className = 'space-y-2 rounded-xl border border-slate-200 p-3 dark:border-slate-700';
                el.dataset.opt = i;
                el.innerHTML = `<div class="flex gap-2"><input name="options[${i}][name]" value="${esc(o.name)}" class="input" placeholder="${esc(HINT[i]?.name || @js(__('اسم الخيار')))}" maxlength="30" aria-label="{{ __('اسم الخيار') }}"><button type="button" class="px-2 text-rose-600" title="{{ __('حذف') }}" onclick="this.closest('[data-opt]').remove(); count()">✕</button></div>
                    <textarea name="options[${i}][values]" rows="2" class="input" placeholder="${esc(HINT[i]?.values || '')}" aria-label="{{ __('القيم') }}">${esc(o.values)}</textarea>`;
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
            // مستمع لا onclick: داخل النموذج يُقرأ الاسم addOpt على أنه الزر نفسه (id="addOpt") لا الدالة (TAS-2872)
            document.getElementById('addOpt').addEventListener('click', () => addOpt());
            const PRESETS = @json(collect($presets)->keyBy('key'));
            document.querySelectorAll('[data-preset]').forEach(b => b.addEventListener('click', () => {
                const p = PRESETS[b.dataset.preset];
                const filled = [...document.querySelectorAll('[data-opt] textarea')].some(t => t.value.trim());
                if (filled && !confirm(@js(__('استبدال الخيارات الحالية بالقالب؟')))) return;
                document.getElementById('optRows').innerHTML = '';
                p.options.forEach(o => addOpt(o));
                document.getElementById('guidePreset').value = p.guide ? p.key : '';
                document.getElementById('presetHint').classList.toggle('hidden', !p.guide || {{ $product->size_guide ? 'true' : 'false' }});
                document.querySelectorAll('[data-preset]').forEach(x => x.classList.toggle('chip-on', x === b));
            }));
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
    @if ($product->has_variants && $options->isNotEmpty())
        <script>
            (() => {
                const OPT = @json($options->mapWithKeys(fn ($o) => [$o['name'] => array_values($o['values'])]));
                const URL_BASE = @js(route('products.variants', $product));
                const CAN = @json($canEdit);
                let state = {option: @json($product->option_images['option'] ?? null), images: @json((object) $product->optionImageItems())};
                const $ = id => document.getElementById(id);
                const esc = v => String(v ?? '').replace(/[&<>"]/g, c => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;'}[c]));
                async function call(path, method, body) {
                    const res = await fetch(URL_BASE + path, {method, body, headers: {Accept: 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content, ...(body instanceof FormData || !body ? {} : {'Content-Type': 'application/json'})}});
                    const data = await res.json().catch(() => ({}));
                    if (!res.ok) { window.toast(Object.values(data.errors || {}).flat()[0] || data.message || __('تعذر الحفظ'), 'error'); return false; }
                    state = data; render(); return true;
                }
                function render() {
                    const values = OPT[state.option] || [];
                    $('imgRows').innerHTML = values.length ? values.map(v => {
                        const list = state.images[v] || [];
                        return `<div class="flex flex-wrap items-center gap-3 py-3" data-value="${esc(v)}">
                            <div class="w-28 shrink-0 font-medium">${esc(v)}<div class="text-xs font-normal text-slate-500">${list.length ? __(':n صورة').replace(':n', list.length) : __('بلا صور')}</div></div>
                            <div class="flex flex-1 flex-wrap gap-2">${list.map((g, i) => `<div class="relative"><img src="${esc(g.url)}" alt="" class="h-20 w-20 rounded-lg border bg-white object-contain ${i ? 'border-slate-200 dark:border-slate-700' : 'border-slate-900 dark:border-white'}" title="${i ? '' : esc(__('الغلاف'))}">${CAN ? `${i ? `<button type="button" class="absolute -bottom-1.5 start-1/2 -translate-x-1/2 rounded-full bg-white px-1.5 text-[11px] shadow ring-1 ring-slate-200 dark:bg-slate-800 dark:ring-slate-700 rtl:translate-x-1/2" data-cover="${esc(g.file)}">${esc(__('غلاف'))}</button>` : ''}<button type="button" class="absolute -end-1.5 -top-1.5 flex h-5 w-5 items-center justify-center rounded-full bg-slate-900 text-xs text-white dark:bg-white dark:text-slate-900" data-del="${esc(g.file)}" aria-label="${esc(__('حذف'))}">✕</button>` : ''}</div>`).join('')}
                            ${CAN && list.length < {{ App\Support\ProductImage::MAX_GALLERY }} ? `<label class="grid h-20 w-20 cursor-pointer place-items-center rounded-lg border-2 border-dashed border-slate-300 text-2xl text-slate-400 hover:border-slate-500 hover:text-slate-700 dark:border-slate-700 dark:hover:text-slate-200" title="${esc(__('إضافة صورة'))}">+<input type="file" accept="image/*" class="sr-only" data-add></label>` : ''}</div></div>`;
                    }).join('') : `<div class="py-8 text-center text-sm text-slate-500">${esc(__('اختر الخيار الذي تتبعه الصور، مثل اللون.'))}</div>`;
                }
                $('imgOption').addEventListener('change', e => call('/image-option', 'PUT', JSON.stringify({option: e.target.value || null})));
                $('imgRows').addEventListener('click', e => {
                    const row = e.target.closest('[data-value]');
                    const del = e.target.closest('[data-del]'), cover = e.target.closest('[data-cover]');
                    if (del) call('/images/' + del.dataset.del, 'DELETE');
                    if (cover) { const files = (state.images[row.dataset.value] || []).map(g => g.file); call('/images/order', 'PUT', JSON.stringify({value: row.dataset.value, files: [cover.dataset.cover, ...files.filter(f => f !== cover.dataset.cover)]})); }
                });
                $('imgRows').addEventListener('change', e => { if (e.target.matches('[data-add]') && e.target.files[0]) { openBg(e.target.closest('[data-value]').dataset.value, e.target.files[0]); e.target.value = ''; } });

                // المعاينة وإزالة الخلفية: نموذج يعمل في متصفح التاجر (WebAssembly) ولا تخرج الصورة من جهازه
                let bg = {};
                const CHECKER = 'background-image:conic-gradient(#e2e8f0 25%,#fff 0 50%,#e2e8f0 0 75%,#fff 0);background-size:16px 16px';
                function showBg() {
                    const cut = !!bg.cut;
                    $('bgImg').src = URL.createObjectURL(cut ? bg.cut : bg.file);
                    $('bgStage').style.cssText = cut && bg.fill === 'none' ? CHECKER : 'background:#fff';
                    $('bgRemove').classList.toggle('hidden', cut); $('bgUndo').classList.toggle('hidden', !cut);
                    $('bgFill').classList.toggle('hidden', !cut); $('bgFill').classList.toggle('flex', cut);
                    $('bgFill').querySelectorAll('[data-fill]').forEach(b => b.setAttribute('aria-checked', b.dataset.fill === bg.fill ? 'true' : 'false'));
                }
                function openBg(value, file) { bg = {value, file, cut: null, fill: 'white'}; $('bgValue').textContent = '— ' + value; showBg(); $('dlg-bg').showModal(); }
                let lib = null;
                $('bgRemove').addEventListener('click', async () => {
                    $('bgBusy').classList.replace('hidden', 'grid'); $('bgRemove').disabled = true;
                    try {
                        lib ||= import('https://cdn.jsdelivr.net/npm/@imgly/background-removal@1.7.0/+esm');
                        const {removeBackground} = await lib;
                        bg.cut = await removeBackground(bg.file, {output: {format: 'image/png'}, progress: (k, cur, total) => { if (k.startsWith('fetch') && total) $('bgBusyText').textContent = __('تحميل أداة الإزالة… :p%').replace(':p', Math.round(cur / total * 100)); else $('bgBusyText').textContent = __('جارٍ إزالة الخلفية…'); }});
                        showBg();
                    } catch (err) { lib = null; window.toast(__('تعذرت إزالة الخلفية. تحقق من الاتصال وحاول مرة أخرى.'), 'error'); }
                    $('bgBusy').classList.replace('grid', 'hidden'); $('bgRemove').disabled = false;
                });
                $('bgUndo').addEventListener('click', () => { bg.cut = null; showBg(); });
                $('bgFill').addEventListener('click', e => { const b = e.target.closest('[data-fill]'); if (b) { bg.fill = b.dataset.fill; showBg(); } });
                $('bgSave').addEventListener('click', async () => {
                    const fd = new FormData();
                    fd.append('value', bg.value);
                    fd.append('image', bg.cut || bg.file, 'image.png');
                    if (bg.cut) { fd.append('original', bg.file); fd.append('transparent', bg.fill === 'none' ? '1' : '0'); }
                    $('bgSave').disabled = true;
                    if (await call('/images', 'POST', fd)) $('dlg-bg').close();
                    $('bgSave').disabled = false;
                });
                render();
            })();
        </script>
    @endif
    @if ($product->has_variants && $canEdit && $sizes)
        <script>
            (() => {
                const GUIDES = @json(collect($guides)->keyBy('key'));
                const blank = {cols: [@js(__('المقاس')), @js(__('الصدر')), @js(__('الخصر')), @js(__('الطول'))], measure: [1, 2, 3], rows: [['', '', '', '']], note: ''};
                let g = JSON.parse(JSON.stringify(@json($product->size_guide) || blank));
                const esc = v => String(v ?? '').replace(/[&<>"]/g, c => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;'}[c]));
                const table = document.getElementById('guideTable'), note = document.getElementById('guideNote');
                const cell = 'input !rounded-lg !px-2 !py-1 min-w-20';
                function draw() {
                    const x = i => g.cols.length > 2 ? `<button type="button" class="ms-1 text-rose-600" data-del-col="${i}" title="{{ __('حذف العمود') }}">✕</button>` : '';
                    table.innerHTML = `<thead class="bg-slate-50 dark:bg-slate-800/50"><tr>${g.cols.map((c, i) => `<th class="p-2 text-start align-top"><div class="flex items-center"><input class="${cell} font-bold" data-col="${i}" value="${esc(c)}" maxlength="30" aria-label="{{ __('اسم العمود') }}">${i ? x(i) : ''}</div>${i ? `<label class="mt-1 flex items-center gap-1 text-xs font-normal text-slate-500"><input type="checkbox" data-measure="${i}" ${g.measure.includes(i) ? 'checked' : ''}> {{ __('قياس بالسنتيمتر') }}</label>` : ''}</th>`).join('')}<th></th></tr></thead>`
                        + `<tbody>${g.rows.map((r, ri) => `<tr class="border-t border-slate-100 dark:border-slate-800">${g.cols.map((_, ci) => `<td class="p-1.5"><input class="${cell}" data-cell="${ri}:${ci}" value="${esc(r[ci])}" maxlength="30"></td>`).join('')}<td class="p-1.5"><button type="button" class="px-2 text-rose-600" data-del-row="${ri}" title="{{ __('حذف') }}">✕</button></td></tr>`).join('')}</tbody>`;
                    note.value = g.note || '';
                }
                table.addEventListener('input', e => {
                    const t = e.target;
                    if (t.dataset.col) g.cols[+t.dataset.col] = t.value;
                    if (t.dataset.cell) { const [r, c] = t.dataset.cell.split(':').map(Number); g.rows[r][c] = t.value; }
                    if (t.dataset.measure) { const i = +t.dataset.measure; g.measure = t.checked ? [...new Set([...g.measure, i])] : g.measure.filter(m => m !== i); }
                });
                table.addEventListener('click', e => {
                    const r = e.target.closest('[data-del-row]'), c = e.target.closest('[data-del-col]');
                    if (r) { g.rows.splice(+r.dataset.delRow, 1); if (!g.rows.length) g.rows.push(g.cols.map(() => '')); draw(); }
                    if (c) { const i = +c.dataset.delCol; g.cols.splice(i, 1); g.rows.forEach(row => row.splice(i, 1)); g.measure = g.measure.filter(m => m !== i).map(m => m > i ? m - 1 : m); draw(); }
                });
                document.getElementById('guideRow').onclick = () => { g.rows.push(g.cols.map(() => '')); draw(); table.querySelector('tbody tr:last-child input')?.focus(); };
                document.getElementById('guideCol').onclick = () => { if (g.cols.length >= {{ App\Support\OptionPresets::MAX_COLS }}) return; g.cols.push(''); g.measure.push(g.cols.length - 1); g.rows.forEach(row => row.push('')); draw(); };
                document.getElementById('guideTpl').onchange = e => {
                    const t = GUIDES[e.target.value]; if (!t) return;
                    if (g.rows.some(r => r.join('').trim()) && !confirm(@js(__('استبدال الجدول الحالي بالجدول الجاهز؟')))) { e.target.value = ''; return; }
                    g = JSON.parse(JSON.stringify({cols: t.cols, measure: t.measure, rows: t.rows, note: t.note})); draw();
                };
                document.getElementById('guideForm').addEventListener('submit', e => {
                    g.note = note.value;
                    document.getElementById('guideJson').value = e.submitter?.dataset.guideOff !== undefined ? '' : JSON.stringify(g);
                });
                draw();
            })();
        </script>
    @endif
</x-layouts.app>
