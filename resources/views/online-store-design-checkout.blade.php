{{-- تصميم المتجر ← إتمام الطلب (TAS-2789): التخطيط ومكان الملخص وطريقة الخطوات، والنصوص والتنبيهات، وإظهار الملاحظات وشارات الثقة.
     الألوان والخط من «تخصيص المظهر»، والتخصيص المتقدم بأصناف co-* الثابتة --}}
@php
    $S = \App\Models\OnlineStore::class;
    $co = $design['checkout'];
@endphp
<div class="grid gap-5 lg:grid-cols-5" id="panel-checkout" data-panel="checkout">
    <input type="hidden" name="co_form" value="1">
    <div class="space-y-5 lg:col-span-3">
        <section class="card space-y-4">
            <div>
                <h2 class="text-base font-bold">{{ __('تخطيط صفحة إتمام الطلب') }}</h2>
                <p class="mt-1 text-xs text-slate-500">{{ __('الخطوات: بيانات العميل، ثم الاستلام أو التوصيل، ثم الدفع، مع ملخص الطلب وزر التأكيد. في الجوال يظهر الملخص مطويًا في الأعلى وزر التأكيد ثابتًا في الأسفل.') }}</p>
            </div>
            <fieldset>
                <legend class="label">{{ __('التخطيط') }}</legend>
                <div class="flex flex-wrap gap-2">
                    @foreach ($S::CO_LAYOUTS as $k => $l)
                        <label class="chip"><input type="radio" name="co[layout]" value="{{ $k }}" class="sr-only" @checked($co['layout'] === $k) data-co-pv="layout">{{ __($l) }}</label>
                    @endforeach
                </div>
            </fieldset>
            <fieldset data-co-summary-field @if ($co['layout'] !== 'split') hidden @endif>
                <legend class="label">{{ __('مكان الملخص على الشاشات الواسعة') }}</legend>
                <div class="flex flex-wrap gap-2">
                    @foreach ($S::CO_SUMMARY as $k => $l)
                        <label class="chip"><input type="radio" name="co[summary]" value="{{ $k }}" class="sr-only" @checked($co['summary'] === $k) data-co-pv="summary">{{ __($l) }}</label>
                    @endforeach
                </div>
            </fieldset>
            <fieldset>
                <legend class="label">{{ __('عرض الخطوات') }}</legend>
                <div class="grid gap-2">
                    @foreach ($S::CO_FLOWS as $k => $l)
                        <label class="chip !justify-start"><input type="radio" name="co[flow]" value="{{ $k }}" class="sr-only" @checked($co['flow'] === $k) data-co-pv="flow">{{ __($l) }}</label>
                    @endforeach
                </div>
            </fieldset>
            <div class="grid gap-2 border-t border-slate-100 pt-4 text-sm dark:border-slate-800">
                <label class="flex items-center gap-2"><input type="hidden" name="co[notes]" value="0"><input type="checkbox" name="co[notes]" value="1" @checked($co['notes'])> {{ __('حقل «ملاحظات» للعميل') }}</label>
                <label class="flex items-center gap-2"><input type="hidden" name="co[thumbs]" value="0"><input type="checkbox" name="co[thumbs]" value="1" @checked($co['thumbs'])> {{ __('صور المنتجات في رأس الملخص') }}</label>
                <label class="flex items-center gap-2"><input type="hidden" name="co[trust]" value="0"><input type="checkbox" name="co[trust]" value="1" @checked($co['trust'])> {{ __('شارات الثقة وشعارات وسائل الدفع تحت زر التأكيد') }}</label>
            </div>
        </section>

        {{-- طرق الاستلام (TAS-3810): أيقونة كل طريقة واسمها ووصفها، والفارغ يبقى على النص الافتراضي --}}
        @php $W = \App\Support\FulfilmentWays::class; @endphp
        <section class="card space-y-4" data-ways>
            <div>
                <h2 class="text-base font-bold">{{ __('أيقونات طرق الاستلام') }}</h2>
                <p class="mt-1 text-xs text-slate-500">{{ __('اختر أيقونة كل طريقة، وغيّر اسمها ووصفها إن أردت. اترك الحقل فارغًا ليبقى النص الافتراضي. شركات الشحن تظهر دائمًا بشعارها.') }}</p>
            </div>
            @foreach ($W::WAYS as $key => [$title, $defIcon, $hint])
                @php $w = $co['ways'][$key] ?? []; $wIcon = $w['icon'] ?? 'auto'; @endphp
                <fieldset class="rounded-xl border border-slate-200 p-3 dark:border-slate-700" data-way-set="{{ $key }}">
                    <legend class="px-1 text-sm font-bold">{{ __($title) }} <span class="text-xs font-normal text-slate-500">— {{ __($hint) }}</span></legend>
                    <div class="flex flex-wrap gap-1.5" role="radiogroup" aria-label="{{ __('أيقونة :way', ['way' => __($title)]) }}">
                        <label class="way-pick" title="{{ $key === 'pickup' ? __('أيقونة المتجر، وشعار كل نقطة استلام يظهر في قائمة النقاط تحتها') : __('الافتراضي') }}"><input type="radio" name="co[ways][{{ $key }}][icon]" value="auto" class="sr-only" @checked($wIcon === 'auto' || ($key === 'pickup' && $wIcon === 'logo'))><span>{!! $W::svg($defIcon, 'h-5 w-5') !!}<small>{{ __('تلقائي') }}</small></span></label>
                        @foreach ($W::ICONS as $ik => [$iname])
                            <label class="way-pick" title="{{ __($iname) }}"><input type="radio" name="co[ways][{{ $key }}][icon]" value="{{ $ik }}" class="sr-only" @checked($wIcon === $ik)><span>{!! $W::svg($ik, 'h-5 w-5') !!}<span class="sr-only">{{ __($iname) }}</span></span></label>
                        @endforeach
                        <label class="way-pick" title="{{ __('بلا أيقونة') }}"><input type="radio" name="co[ways][{{ $key }}][icon]" value="none" class="sr-only" @checked($wIcon === 'none')><span><small>{{ __('بلا') }}</small></span></label>
                    </div>
                    <div class="mt-3 grid gap-2 sm:grid-cols-2">
                        <input name="co[ways][{{ $key }}][title]" value="{{ $w['title'] ?? '' }}" maxlength="40" class="input" dir="rtl" lang="ar" placeholder="{{ __($title) }}" aria-label="{{ __('الاسم') }}">
                        <input name="co[ways][{{ $key }}][title_en]" value="{{ $w['title_en'] ?? '' }}" maxlength="40" class="input" dir="ltr" lang="en" placeholder="{{ $key === 'pickup' ? 'Pickup' : __($title, [], 'en') }}" aria-label="{{ __('الاسم بالإنجليزية') }}">
                        <input name="co[ways][{{ $key }}][sub]" value="{{ $w['sub'] ?? '' }}" maxlength="90" class="input" dir="rtl" lang="ar" placeholder="{{ __('الوصف (اختياري)') }}" aria-label="{{ __('الوصف') }}">
                        <input name="co[ways][{{ $key }}][sub_en]" value="{{ $w['sub_en'] ?? '' }}" maxlength="90" class="input" dir="ltr" lang="en" placeholder="Description (optional)" aria-label="{{ __('الوصف بالإنجليزية') }}">
                    </div>
                </fieldset>
            @endforeach
        </section>

        <section class="card space-y-4">
            <div>
                <h2 class="text-base font-bold">{{ __('نصوص وتنبيهات') }}</h2>
                <p class="mt-1 text-xs text-slate-500">{{ __('اتركها فارغة إن لم تحتجها. النص الإنجليزي يظهر لمن يتصفح متجرك بالإنجليزية، وإن تركته فارغًا يظهر العربي.') }}</p>
            </div>
            <div>
                <label class="label" for="co-notice">{{ __('تنبيه أعلى الصفحة') }}</label>
                <textarea id="co-notice" name="co[notice]" rows="2" maxlength="300" class="input" dir="rtl" lang="ar" placeholder="{{ __('مثال: الطلبات بعد الساعة 10 مساءً تُجهَّز صباح اليوم التالي.') }}">{{ $co['notice'] }}</textarea>
                <textarea name="co[notice_en]" rows="2" maxlength="300" class="input mt-2" dir="ltr" lang="en" placeholder="Orders after 10 pm are prepared the next morning." aria-label="{{ __('التنبيه بالإنجليزية') }}">{{ $co['notice_en'] }}</textarea>
                <div class="mt-2 flex flex-wrap gap-2">
                    @foreach ($S::CO_TONES as $k => $l)
                        <label class="chip"><input type="radio" name="co[tone]" value="{{ $k }}" class="sr-only" @checked($co['tone'] === $k)>{{ __($l) }}</label>
                    @endforeach
                </div>
            </div>
            <div>
                <label class="label" for="co-foot">{{ __('نص تحت زر التأكيد') }}</label>
                <textarea id="co-foot" name="co[footnote]" rows="2" maxlength="300" class="input" dir="rtl" lang="ar" placeholder="{{ __('مثال: الاستبدال خلال 7 أيام من الاستلام.') }}">{{ $co['footnote'] }}</textarea>
                <textarea name="co[footnote_en]" rows="2" maxlength="300" class="input mt-2" dir="ltr" lang="en" placeholder="Exchanges within 7 days of delivery." aria-label="{{ __('النص بالإنجليزية') }}">{{ $co['footnote_en'] }}</textarea>
            </div>
        </section>
    </div>

    <div class="space-y-5 lg:col-span-2">
        {{-- معاينة تخطيطية تتغير مع الاختيار --}}
        <section class="card">
            <div class="flex items-center justify-between gap-2"><h2 class="text-base font-bold">{{ __('معاينة') }}</h2><a href="{{ \App\Support\StoreDomain::route('store.checkout', $store->slug) }}" target="_blank" class="text-xs underline">{{ __('فتح صفحة الإتمام') }} ↗</a></div>
            <div class="mt-3 rounded-xl border border-slate-200 bg-slate-50 p-3 dark:border-slate-700 dark:bg-slate-950" data-co-preview data-layout="{{ $co['layout'] }}" data-summary="{{ $co['summary'] }}" data-flow="{{ $co['flow'] }}" aria-hidden="true">
                <div class="mb-2 flex items-center gap-1.5"><span class="h-2 w-16 rounded bg-slate-300 dark:bg-slate-700"></span><span class="ms-auto flex gap-1">@for ($i = 0; $i < 3; $i++)<span class="h-2 w-2 rounded-full bg-slate-400"></span>@endfor</span></div>
                <div class="pv-grid gap-2">
                    <div class="pv-sum rounded-lg border border-slate-300 bg-white p-2 dark:border-slate-700 dark:bg-slate-900"><div class="mb-1 flex gap-1"><span class="h-4 w-4 rounded-full bg-slate-300 dark:bg-slate-700"></span><span class="h-4 w-4 rounded-full bg-slate-300 dark:bg-slate-700"></span></div><span class="block h-1.5 w-full rounded bg-slate-200 dark:bg-slate-800"></span><span class="mt-1 block h-1.5 w-2/3 rounded bg-slate-200 dark:bg-slate-800"></span><span class="pv-btn mt-2 block h-3 rounded bg-slate-900 dark:bg-white"></span></div>
                    <div class="pv-steps space-y-1.5">
                        @foreach ([__('بياناتك'), __('الاستلام أو التوصيل'), __('الدفع')] as $i => $t)
                            <div class="pv-step rounded-lg border border-slate-300 bg-white p-2 text-[10px] font-semibold dark:border-slate-700 dark:bg-slate-900" data-i="{{ $i }}">{{ $i + 1 }}. {{ $t }}<span class="pv-body mt-1 block h-5 rounded bg-slate-100 dark:bg-slate-800"></span></div>
                        @endforeach
                        <span class="pv-btn2 block h-3 rounded bg-slate-900 dark:bg-white"></span>
                    </div>
                </div>
            </div>
            <p class="mt-2 text-xs text-slate-500">{{ __('الألوان والخط من «تخصيص المظهر ← المتجر الإلكتروني».') }}</p>
        </section>

        <details class="card text-xs">
            <summary class="cursor-pointer text-sm font-bold">{{ __('أسماء الأصناف للتخصيص المتقدم (CSS)') }}</summary>
            <div class="mt-3 space-y-2">
                <p class="text-slate-500">{{ __('أسماء ثابتة لا تتغير، تستعملها في «تخصيص المظهر ← CSS متقدم». مثال:') }}</p>
                <pre dir="ltr" class="overflow-x-auto rounded-lg bg-slate-100 p-2 text-[11px] dark:bg-slate-800">.co-confirm-btn { border-radius: 9999px; }
.co-step[data-state=current] { background: #fffbeb; }
.co-step[data-step=payment][data-state=done] { opacity: .8; }
/* data-state: locked | current | done — data-step: customer | fulfilment | payment */</pre>
                <dl dir="ltr" class="grid grid-cols-[auto_1fr] gap-x-3 gap-y-1">
                    @foreach (['co-page[data-layout][data-flow]' => 'الصفحة كلها، وقيمتا التخطيط وطريقة الخطوات', 'co-progress' => 'مؤشر التقدم أعلى الصفحة', 'co-progress-item[data-state]' => 'خطوة في المؤشر وحالتها', 'co-notice' => 'التنبيه أعلى الصفحة', 'co-step[data-step][data-state]' => 'بطاقة الخطوة وحالتها: مقفلة أو حالية أو مكتملة', 'co-step-head' => 'رأس الخطوة: الرقم والعنوان وزر «تعديل»', 'co-step-num' => 'رقم الخطوة', 'co-step-summary' => 'ملخص الخطوة المكتملة', 'co-step-next' => 'زر متابعة الخطوة', 'co-option' => 'بطاقة اختيار (الاستلام والعنوان والشحن والدفع)', 'co-radio' => 'دائرة الاختيار في البطاقة', 'co-carrier' => 'بطاقة شركة شحن', 'co-carrier-logo' => 'شعار شركة الشحن', 'co-price' => 'سعر التوصيل في البطاقة', 'co-payments' => 'طرق الدفع', 'co-summary' => 'ملخص الطلب', 'co-line' => 'سطر منتج في الملخص', 'co-qty' => 'أزرار الكمية', 'co-coupon' => 'كود الخصم', 'co-totals' => 'تفاصيل الإجمالي', 'co-confirm' => 'صندوق التأكيد', 'co-confirm-btn' => 'زر تأكيد الطلب', 'co-trust' => 'شارات الثقة', 'co-footnote' => 'نصك تحت الزر', 'co-mobile-summary' => 'الملخص المطوي في الجوال', 'co-bar' => 'شريط التأكيد الثابت في الجوال'] as $cls => $what)
                        <dt><code>.{{ $cls }}</code></dt><dd dir="auto" class="text-slate-500">{{ __($what) }}</dd>
                    @endforeach
                </dl>
            </div>
        </details>
    </div>
</div>
<style>
    .way-pick { cursor: pointer; }
    .way-pick > span:last-child { display: grid; place-items: center; gap: 1px; min-width: 2.5rem; height: 2.5rem; padding: 0 .35rem; border-radius: .6rem; border: 1px solid rgb(226 232 240); color: rgb(51 65 85); }
    .way-pick small { font-size: 9px; line-height: 1; }
    .way-pick:hover > span:last-child { border-color: rgb(148 163 184); }
    .way-pick input:checked + span { background: rgb(15 23 42); border-color: rgb(15 23 42); color: #fff; }
    .way-pick input:focus-visible + span { outline: 2px solid currentColor; outline-offset: 2px; }
    .dark .way-pick > span:last-child { border-color: rgb(51 65 85); color: rgb(226 232 240); }
    .dark .way-pick input:checked + span { background: #fff; border-color: #fff; color: rgb(15 23 42); }
    [data-co-preview] .pv-grid { display: grid; }
    [data-co-preview][data-layout=split] .pv-grid { grid-template-columns: 3fr 2fr; }
    [data-co-preview][data-layout=split] .pv-sum { grid-column: 2; grid-row: 1; }
    [data-co-preview][data-layout=split][data-summary=start] .pv-sum { grid-column: 1; }
    [data-co-preview][data-layout=split][data-summary=start] .pv-steps { grid-column: 2; grid-row: 1; }
    [data-co-preview][data-layout=split] .pv-btn2, [data-co-preview][data-layout=stacked] .pv-btn { display: none; }
    [data-co-preview][data-flow=guided] .pv-step:not([data-i="0"]) { opacity: .45; }
    [data-co-preview][data-flow=guided] .pv-step:not([data-i="0"]) .pv-body { display: none; }
</style>
<script>
    (() => {
        const pv = document.querySelector('[data-co-preview]');
        document.querySelectorAll('[data-co-pv]').forEach((r) => r.addEventListener('change', () => {
            pv.dataset[r.dataset.coPv] = r.value;
            document.querySelector('[data-co-summary-field]').hidden = pv.dataset.layout !== 'split';
        }));
    })();
</script>
