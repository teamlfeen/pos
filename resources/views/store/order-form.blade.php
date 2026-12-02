{{-- نموذج طلب المنتج (TAS-2924): إعدادات التنفيذ، ثم الحقول، ثم المرفقات، ثم الخدمات الإضافية والمستعجل، ثم الإجمالي التقديري. السعر النهائي يحسبه الخادم --}}
@php
    $of = $orderForm;
    $fields = collect($of['fields']);
    $inputs = $fields->where('type', '!=', 'file');
    $uploads = $fields->where('type', 'file');
    $plusTxt = fn ($p) => $p > 0 ? '+'.number_format($p, 2).' '.$cur : __('مجانًا');
    $chips = array_filter([
        $of['lead_days'] !== null ? ['⏱', __('مدة التنفيذ'), \App\Services\OrderForms::days((int) $of['lead_days'])] : null,
        $of['free_revisions'] !== null ? ['↺', __('التعديلات المجانية'), (int) $of['free_revisions'] ? (string) (int) $of['free_revisions'] : __('لا يوجد')] : null,
        $of['delivery'] ? ['⇢', __('نوع التسليم'), $of['delivery']] : null,
    ]);
    $field = function ($f) { return ['data-field' => $f['key'], 'data-type' => $f['type'], 'data-required' => $f['required'] ? '1' : '', 'data-show-if' => $f['show_if'] ? json_encode($f['show_if']) : '', 'data-label' => $f['label']]; };
@endphp
{{-- العنصر بلا صندوق (contents): أقسامه تأخذ مكانها في عمود المنتج بترتيب التاجر (TAS-2925)، والسكربت يبقى على #orderForm --}}
@php $at ??= fn ($k) => ''; @endphp
<div id="orderForm" class="contents" data-order-form>
    @if ($chips)
        <ul style="{{ $at('of_info') }}" data-pdp-sec="of_info" class="mt-6 grid gap-2 {{ count($chips) === 3 ? 'grid-cols-3' : (count($chips) === 2 ? 'grid-cols-2' : '') }}" data-of-info>
            @foreach ($chips as [$icon, $label, $value])
                <li class="flex min-w-0 items-center gap-2 rounded-xl border border-slate-200 px-2.5 py-2 text-sm dark:border-slate-700 max-sm:flex-col max-sm:items-start max-sm:gap-0.5"><span class="text-base text-slate-400" aria-hidden="true">{{ $icon }}</span><span class="min-w-0"><span class="block text-xs text-slate-500">{{ $label }}</span><span class="block font-semibold">{{ $value }}</span></span></li>
            @endforeach
        </ul>
    @endif

    @if ($inputs->isNotEmpty())
        <section aria-labelledby="ofDetails" class="mt-6 space-y-4" style="{{ $at('of_fields') }}" data-pdp-sec="of_fields">
            <h2 id="ofDetails" class="text-sm font-bold">{{ __('تفاصيل الطلب') }}</h2>
            @foreach ($inputs as $f)
                @php $id = 'of-'.$f['key']; $choice = in_array($f['type'], ['select', 'multi'], true); @endphp
                <div @foreach ($field($f) as $k => $v) {{ $k }}="{{ $v }}" @endforeach class="min-w-0 {{ $f['show_if'] ? 'hidden' : '' }}">
                    @if ($choice)
                        <fieldset class="min-w-0"><legend class="mb-2 flex w-full items-center justify-between gap-2 text-sm font-medium"><span>{{ $f['label'] }}@if ($f['required'])<span class="text-rose-600" aria-hidden="true"> *</span>@endif</span><span class="text-xs font-normal text-slate-500">{{ $f['type'] === 'multi' ? __('اختر ما يناسبك') : __('اختر واحدًا') }}</span></legend>
                            <div class="grid gap-2 sm:grid-cols-2">
                                @foreach ($f['options'] as $o)
                                    <label class="opt flex cursor-pointer items-center gap-3 rounded-xl border px-3 py-2.5 text-sm"><input type="{{ $f['type'] === 'multi' ? 'checkbox' : 'radio' }}" name="{{ $id }}" value="{{ $o['key'] }}" data-price="{{ $o['price'] }}" data-label="{{ $o['label'] }}" class="h-4 w-4 shrink-0 accent-current"><span class="min-w-0 flex-1">{{ $o['label'] }}</span><span class="shrink-0 text-xs font-semibold tabular-nums {{ $o['price'] > 0 ? '' : 'text-emerald-700 dark:text-emerald-400' }}">{{ $plusTxt($o['price']) }}</span></label>
                                @endforeach
                            </div>
                        </fieldset>
                    @else
                        <label for="{{ $id }}" class="mb-1.5 block text-sm font-medium">{{ $f['label'] }}@if ($f['required'])<span class="text-rose-600" aria-hidden="true"> *</span>@endif</label>
                        @if ($f['type'] === 'textarea')
                            <textarea id="{{ $id }}" rows="3" maxlength="2000" class="input" placeholder="{{ $f['placeholder'] }}" @if ($f['help']) aria-describedby="{{ $id }}-h" @endif></textarea>
                        @elseif ($f['type'] === 'number')
                            <input id="{{ $id }}" type="number" inputmode="decimal" step="any" dir="ltr" class="input" @if ($f['min'] !== null) min="{{ $f['min'] }}" @endif @if ($f['max'] !== null) max="{{ $f['max'] }}" @endif placeholder="{{ $f['placeholder'] }}">
                        @elseif ($f['type'] === 'date')
                            <input id="{{ $id }}" type="date" dir="ltr" class="input" min="{{ now()->toDateString() }}">
                        @elseif ($f['type'] === 'datetime')
                            <input id="{{ $id }}" type="datetime-local" dir="ltr" class="input" min="{{ now()->format('Y-m-d\TH:i') }}">
                        @else
                            <input id="{{ $id }}" type="text" maxlength="200" class="input" placeholder="{{ $f['placeholder'] }}">
                        @endif
                    @endif
                    @if ($f['help'])<p id="{{ $id }}-h" class="mt-1 text-xs text-slate-500">{{ $f['help'] }}</p>@endif
                    <p class="mt-1 hidden text-xs text-rose-600" data-of-err></p>
                </div>
            @endforeach
        </section>
    @endif

    @if ($uploads->isNotEmpty())
        <section aria-labelledby="ofFiles" class="mt-6 space-y-4" style="{{ $at('of_fields') }}">
            <h2 id="ofFiles" class="text-sm font-bold">{{ __('المرفقات') }}</h2>
            @foreach ($uploads as $f)
                @php $id = 'of-'.$f['key']; @endphp
                <div @foreach ($field($f) as $k => $v) {{ $k }}="{{ $v }}" @endforeach data-max="{{ (int) ($f['max'] ?? 5) }}" class="min-w-0 {{ $f['show_if'] ? 'hidden' : '' }}">
                    <div class="mb-1.5 flex items-center justify-between gap-2 text-sm font-medium"><span>{{ $f['label'] }}@if ($f['required'])<span class="text-rose-600" aria-hidden="true"> *</span>@endif</span><span class="text-xs font-normal text-slate-500">{{ __('حتى :n ملفات', ['n' => (int) ($f['max'] ?? 5)]) }}</span></div>
                    <label class="flex cursor-pointer flex-col items-center justify-center gap-1 rounded-xl border-2 border-dashed border-slate-300 px-4 py-5 text-center text-sm transition hover:border-slate-500 dark:border-slate-600 dark:hover:border-slate-400" data-of-drop>
                        <span class="text-2xl text-slate-400" aria-hidden="true">⇪</span>
                        <span class="font-semibold">{{ __('اسحب الملفات هنا أو اضغط للاختيار') }}</span>
                        <span class="text-xs text-slate-500">{{ __('الصور والمستندات والعروض والجداول والملفات المضغوطة، حتى 10 ميغابايت للملف') }}</span>
                        <input id="{{ $id }}" type="file" multiple class="sr-only" accept=".jpg,.jpeg,.png,.webp,.gif,.heic,.pdf,.doc,.docx,.xls,.xlsx,.ppt,.pptx,.txt,.csv,.zip">
                    </label>
                    @if ($f['help'])<p class="mt-1 text-xs text-slate-500">{{ $f['help'] }}</p>@endif
                    <ul class="mt-2 space-y-1.5 empty:hidden" data-of-files></ul>
                    <p class="mt-1 hidden text-xs text-rose-600" data-of-err></p>
                </div>
            @endforeach
            {{-- معاينة المرفق قبل الإرسال (#75): الصورة هنا، والملفات الأخرى في تبويب جديد --}}
            <dialog id="ofPreview" class="m-auto max-h-[90dvh] w-[min(46rem,calc(100vw-2rem))] overflow-hidden rounded-2xl bg-white p-0 text-slate-900 shadow-2xl backdrop:bg-black/70 dark:bg-slate-900 dark:text-slate-100" aria-labelledby="ofPreviewName">
                <div class="flex items-center gap-2 border-b border-slate-200 py-2 pe-2 ps-4 dark:border-slate-800">
                    <span id="ofPreviewName" class="min-w-0 flex-1 truncate text-sm font-semibold" dir="auto"></span>
                    <button type="button" class="grid h-9 w-9 shrink-0 place-items-center rounded-full hover:bg-slate-100 dark:hover:bg-slate-800" data-of-preview-close aria-label="{{ __('إغلاق') }}"><svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" aria-hidden="true"><path d="M6 6l12 12M18 6 6 18"/></svg></button>
                </div>
                <div class="grid place-items-center bg-slate-100 p-3 dark:bg-slate-950"><img alt="" class="max-h-[calc(90dvh-4.5rem)] max-w-full object-contain" data-of-preview-img></div>
            </dialog>
        </section>
    @endif

    @if ($of['addons'] || $of['rush'])
        <section aria-labelledby="ofAddons" class="mt-6 space-y-2" style="{{ $at('of_addons') }}" data-pdp-sec="of_addons">
            <h2 id="ofAddons" class="text-sm font-bold">{{ __('خدمات إضافية') }}</h2>
            @foreach ($of['addons'] as $a)
                @php $txt = $a['pricing'] === 'percent' ? '+'.rtrim(rtrim(number_format($a['price'], 2), '0'), '.').'٪' : ($a['pricing'] === 'unit' ? ($a['price'] > 0 ? '+'.number_format($a['price'], 2).' '.$cur.' / '.($a['unit'] ?: __('وحدة')) : __('مجانًا')) : $plusTxt($a['price'])); @endphp
                <div class="flex items-center gap-3 rounded-xl border border-slate-200 px-3 py-2.5 text-sm dark:border-slate-700" data-addon="{{ $a['key'] }}" data-pricing="{{ $a['pricing'] }}" data-price="{{ $a['price'] }}" data-max="{{ $a['max'] }}" data-label="{{ $a['name'] }}">
                    @if ($a['pricing'] === 'unit')
                        <span class="min-w-0 flex-1"><span class="block font-medium">{{ $a['name'] }}</span>@if ($a['description'])<span class="block text-xs text-slate-500">{{ $a['description'] }}</span>@endif<span class="block text-xs font-semibold tabular-nums">{{ $txt }}</span></span>
                        <span class="inline-flex shrink-0 items-center rounded-lg border border-slate-300 dark:border-slate-600">
                            <button type="button" class="h-8 w-8 text-lg leading-none" data-addon-step="-1" aria-label="{{ __('إنقاص :name', ['name' => $a['name']]) }}">−</button>
                            <input type="number" min="0" max="{{ $a['max'] }}" value="0" inputmode="numeric" dir="ltr" class="h-8 w-12 border-0 bg-transparent p-0 text-center text-sm tabular-nums focus:ring-0" aria-label="{{ __('كمية :name', ['name' => $a['name']]) }}" data-addon-qty>
                            <button type="button" class="h-8 w-8 text-lg leading-none" data-addon-step="1" aria-label="{{ __('زيادة :name', ['name' => $a['name']]) }}">+</button>
                        </span>
                    @else
                        <label class="flex min-w-0 flex-1 cursor-pointer items-center gap-3"><input type="checkbox" class="h-4 w-4 shrink-0 accent-current" data-addon-check><span class="min-w-0 flex-1"><span class="block font-medium">{{ $a['name'] }}</span>@if ($a['description'])<span class="block text-xs text-slate-500">{{ $a['description'] }}</span>@endif</span><span class="shrink-0 text-xs font-semibold tabular-nums {{ $a['price'] > 0 ? '' : 'text-emerald-700 dark:text-emerald-400' }}">{{ $txt }}</span></label>
                    @endif
                </div>
            @endforeach
            @if ($of['rush'])
                <label class="flex cursor-pointer items-center gap-3 rounded-xl border border-slate-200 px-3 py-2.5 text-sm dark:border-slate-700" data-rush="{{ $of['rush']['percent'] }}">
                    <input type="checkbox" class="h-4 w-4 shrink-0 accent-current" id="ofRush">
                    <span class="min-w-0 flex-1"><span class="block font-medium">{{ __('طلب مستعجل') }}</span>@if ($of['rush']['days'] !== null)<span class="block text-xs text-slate-500">{{ __('التنفيذ خلال :days', ['days' => \App\Services\OrderForms::days((int) $of['rush']['days'])]) }}</span>@endif</span>
                    <span class="shrink-0 text-xs font-semibold tabular-nums">+{{ rtrim(rtrim(number_format($of['rush']['percent'], 2), '0'), '.') }}٪</span>
                </label>
            @endif
        </section>
    @endif

    <div class="mt-6 flex items-center justify-between gap-3 rounded-xl bg-slate-100 px-4 py-3 dark:bg-slate-800" style="order:19" data-of-total>
        <span><span class="block text-sm font-bold">{{ __('الإجمالي التقديري') }}</span><span class="block text-xs text-slate-500">{{ __('يُحسب السعر النهائي عند إتمام الطلب.') }}</span></span>
        <span class="shrink-0 text-lg font-extrabold tabular-nums"><span id="ofTotal">0.00</span> <span class="text-sm font-semibold">{{ $cur }}</span></span>
    </div>
</div>
