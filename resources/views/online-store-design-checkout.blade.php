{{-- تصميم المتجر ← إتمام الطلب (TAS-2789): التخطيط ومكان الملخص وطريقة الخطوات، والنصوص والتنبيهات، وإظهار الملاحظات وشارات الثقة.
     الألوان والخط من «تخصيص المظهر»، والتخصيص المتقدم بأصناف co-* الثابتة --}}
@php
    $S = \App\Models\OnlineStore::class;
    $co = $design['checkout'];
@endphp
<div class="grid gap-5 lg:grid-cols-5" role="tabpanel" id="panel-checkout" aria-labelledby="tab-checkout" data-panel="checkout" @if ($tab !== 'checkout') hidden @endif>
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
