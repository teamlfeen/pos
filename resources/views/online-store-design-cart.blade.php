{{-- تصميم المتجر ← صفحة السلة (TAS-2756): مكان الملخص، وما يظهر فيها (كود الخصم، و«متابعة التسوق»، وشريط التوصيل المجاني، و«قد يعجبك أيضًا»)، وتنبيه أعلاها.
     الافتراضي يُبقي الصفحة كما كانت، والتخصيص المتقدم بأصناف ct-* الثابتة --}}
@php
    $S = \App\Models\OnlineStore::class;
    $ct = $design['cart'];
@endphp
<div class="grid gap-5 lg:grid-cols-5" id="panel-cart" data-panel="cart">
    <input type="hidden" name="ct_form" value="1">
    <div class="space-y-5 lg:col-span-3">
        <section class="card space-y-4">
            <div>
                <h2 class="text-base font-bold">{{ __('تخطيط صفحة السلة') }}</h2>
                <p class="mt-1 text-xs text-slate-500">{{ __('المنتجات وكمياتها مع ملخص الطلب وزر «متابعة الشراء». في الجوال يظهر الملخص تحت المنتجات دائمًا.') }}</p>
            </div>
            <fieldset>
                <legend class="label">{{ __('مكان ملخص الطلب على الشاشات الواسعة') }}</legend>
                <div class="flex flex-wrap gap-2">
                    @foreach ($S::CART_LAYOUTS as $k => $l)
                        <label class="chip"><input type="radio" name="ct[layout]" value="{{ $k }}" class="sr-only" @checked($ct['layout'] === $k) data-ct-pv="layout">{{ __($l) }}</label>
                    @endforeach
                </div>
            </fieldset>
            <div class="grid gap-2 border-t border-slate-100 pt-4 text-sm dark:border-slate-800">
                <label class="flex items-center gap-2"><input type="hidden" name="ct[coupon]" value="0"><input type="checkbox" name="ct[coupon]" value="1" @checked($ct['coupon']) data-ct-pv="coupon"> {{ __('مربع «كود الخصم» في الملخص (يبقى في إتمام الطلب دائمًا)') }}</label>
                <label class="flex items-center gap-2"><input type="hidden" name="ct[continue]" value="0"><input type="checkbox" name="ct[continue]" value="1" @checked($ct['continue']) data-ct-pv="continue"> {{ __('رابط «متابعة التسوق» تحت المنتجات') }}</label>
                <label class="flex items-center gap-2"><input type="hidden" name="ct[free_bar]" value="0"><input type="checkbox" name="ct[free_bar]" value="1" @checked($ct['free_bar']) data-ct-pv="free_bar"> {{ __('شريط التقدم نحو التوصيل المجاني') }}</label>
                <p class="-mt-1 ms-6 text-xs text-slate-500">{{ __('يظهر حين يكون للتوصيل حد للمجانية في إعدادات المتجر أو مناطق التوصيل، ويبيّن المبلغ الباقي.') }}</p>
                <label class="flex items-center gap-2"><input type="hidden" name="ct[suggest]" value="0"><input type="checkbox" name="ct[suggest]" value="1" @checked($ct['suggest']) data-ct-pv="suggest"> {{ __('قسم «قد يعجبك أيضًا» تحت السلة') }}</label>
                <p class="-mt-1 ms-6 text-xs text-slate-500">{{ __('حتى :n منتجات متوفرة من الأكثر مبيعًا، دون المنتجات التي في السلة.', ['n' => $S::CART_SUGGEST_MAX]) }}</p>
            </div>
        </section>

        <section class="card space-y-4">
            <div>
                <h2 class="text-base font-bold">{{ __('تنبيه أعلى السلة') }}</h2>
                <p class="mt-1 text-xs text-slate-500">{{ __('اتركها فارغة إن لم تحتجها. النص الإنجليزي يظهر لمن يتصفح متجرك بالإنجليزية، وإن تركته فارغًا يظهر العربي.') }}</p>
            </div>
            <div>
                <label class="label" for="ct-notice">{{ __('نص التنبيه') }}</label>
                <textarea id="ct-notice" name="ct[notice]" rows="2" maxlength="300" class="input" dir="rtl" lang="ar" placeholder="{{ __('مثال: التوصيل مجاني للطلبات فوق 200 ريال حتى نهاية الشهر.') }}">{{ $ct['notice'] }}</textarea>
                <textarea name="ct[notice_en]" rows="2" maxlength="300" class="input mt-2" dir="ltr" lang="en" placeholder="Free delivery on orders over SAR 200 until the end of the month." aria-label="{{ __('التنبيه بالإنجليزية') }}">{{ $ct['notice_en'] }}</textarea>
                <div class="mt-2 flex flex-wrap gap-2">
                    @foreach ($S::CO_TONES as $k => $l)
                        <label class="chip"><input type="radio" name="ct[tone]" value="{{ $k }}" class="sr-only" @checked($ct['tone'] === $k)>{{ __($l) }}</label>
                    @endforeach
                </div>
            </div>
        </section>
    </div>

    <div class="space-y-5 lg:col-span-2">
        {{-- معاينة تخطيطية تتغير مع الاختيار --}}
        <section class="card">
            <div class="flex items-center justify-between gap-2"><h2 class="text-base font-bold">{{ __('معاينة') }}</h2><a href="{{ \App\Support\StoreDomain::route('store.cart', $store->slug) }}" target="_blank" class="text-xs underline">{{ __('فتح صفحة السلة') }} ↗</a></div>
            <div class="mt-3 rounded-xl border border-slate-200 bg-slate-50 p-3 dark:border-slate-700 dark:bg-slate-950" data-ct-preview data-layout="{{ $ct['layout'] }}"
                 data-coupon="{{ $ct['coupon'] ? 1 : 0 }}" data-continue="{{ $ct['continue'] ? 1 : 0 }}" data-free_bar="{{ $ct['free_bar'] ? 1 : 0 }}" data-suggest="{{ $ct['suggest'] ? 1 : 0 }}" aria-hidden="true">
                <span class="mb-2 block h-2 w-16 rounded bg-slate-300 dark:bg-slate-700"></span>
                <div class="pv-grid gap-2">
                    <div class="pv-lines space-y-1.5">
                        @for ($i = 0; $i < 2; $i++)
                            <div class="flex gap-1.5 rounded-lg border border-slate-300 bg-white p-1.5 dark:border-slate-700 dark:bg-slate-900"><span class="h-6 w-6 shrink-0 rounded bg-slate-200 dark:bg-slate-800"></span><span class="flex-1 space-y-1"><span class="block h-1.5 w-full rounded bg-slate-200 dark:bg-slate-800"></span><span class="block h-1.5 w-1/2 rounded bg-slate-200 dark:bg-slate-800"></span></span></div>
                        @endfor
                        <span class="pv-continue block h-1.5 w-12 rounded bg-slate-400"></span>
                    </div>
                    <div class="pv-sum h-fit rounded-lg border border-slate-300 bg-white p-2 dark:border-slate-700 dark:bg-slate-900">
                        <span class="pv-free mb-1.5 block h-1.5 overflow-hidden rounded-full bg-slate-200 dark:bg-slate-800"><span class="block h-full w-2/3 bg-slate-500"></span></span>
                        <span class="pv-coupon mb-1.5 block h-3 rounded border border-dashed border-slate-300 dark:border-slate-600"></span>
                        <span class="block h-1.5 w-full rounded bg-slate-200 dark:bg-slate-800"></span><span class="mt-1 block h-1.5 w-2/3 rounded bg-slate-200 dark:bg-slate-800"></span>
                        <span class="mt-2 block h-3 rounded bg-slate-900 dark:bg-white"></span>
                    </div>
                </div>
                <div class="pv-suggest mt-2 grid grid-cols-4 gap-1">@for ($i = 0; $i < 4; $i++)<span class="h-6 rounded bg-slate-200 dark:bg-slate-800"></span>@endfor</div>
            </div>
            <p class="mt-2 text-xs text-slate-500">{{ __('الألوان والخط من «تخصيص المظهر ← المتجر الإلكتروني».') }}</p>
        </section>

        <details class="card text-xs">
            <summary class="cursor-pointer text-sm font-bold">{{ __('أسماء الأصناف للتخصيص المتقدم (CSS)') }}</summary>
            <div class="mt-3 space-y-2">
                <p class="text-slate-500">{{ __('أسماء ثابتة لا تتغير، تستعملها في «تخصيص المظهر ← CSS متقدم». مثال:') }}</p>
                <pre dir="ltr" class="overflow-x-auto rounded-lg bg-slate-100 p-2 text-[11px] dark:bg-slate-800">.ct-free #freeFill { background: #16a34a; }
.ct-notice { font-weight: 700; }</pre>
                <dl dir="ltr" class="grid grid-cols-[auto_1fr] gap-x-3 gap-y-1">
                    @foreach (['ct-notice' => 'التنبيه أعلى السلة', 'ct-free' => 'شريط التقدم نحو التوصيل المجاني', 'ct-suggest' => 'قسم «قد يعجبك أيضًا»'] as $cls => $what)
                        <dt><code>.{{ $cls }}</code></dt><dd dir="auto" class="text-slate-500">{{ __($what) }}</dd>
                    @endforeach
                </dl>
            </div>
        </details>
    </div>
</div>
<style>
    [data-ct-preview] .pv-grid { display: grid; }
    [data-ct-preview][data-layout=side] .pv-grid { grid-template-columns: 3fr 2fr; }
    [data-ct-preview][data-coupon="0"] .pv-coupon, [data-ct-preview][data-continue="0"] .pv-continue,
    [data-ct-preview][data-free_bar="0"] .pv-free, [data-ct-preview][data-suggest="0"] .pv-suggest { display: none; }
</style>
<script>
    (() => {
        const pv = document.querySelector('[data-ct-preview]');
        document.querySelectorAll('[data-ct-pv]').forEach((r) => r.addEventListener('change', () => {
            pv.dataset[r.dataset.ctPv] = r.type === 'checkbox' ? (r.checked ? 1 : 0) : r.value;
        }));
    })();
</script>
