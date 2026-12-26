{{-- شريط الشراء في صفحة المنتج (TAS-2816): مكان واحد للكمية والسعر وأزرار الشراء، بلا تكرار في الصفحة.
     على الشاشات الواسعة بطاقة داخل عمود المنتج، وعلى الجوال يثبت أسفل الشاشة فوق شريط التنقل (إن اختار التاجر التثبيت).
     الأزرار وترتيبها وشكل كل زر ومحتواه والاستدارة وإظهار الكمية من «تصميم المتجر ← صفحة المنتج» --}}
@php
    $S = \App\Models\OnlineStore::class;
    $bbIcons = ['add' => 'cart', 'buy' => 'wallet'];
    $bbLabels = ['add' => __('أضف للسلة'), 'buy' => __('اشترِ الآن')];
    // السيارة بوضع «طلب شراء» (TAS-3952): بلا سلة ولا كمية، و«طلب شراء» والحجز بالعربون مكانهما، وتفصيل السعر قبل الضريبة
    $vReq = (bool) ($vehicle['request'] ?? false);
    $vDep = $vReq && $vehicle['deposit']['on'] && (float) $vehicle['deposit']['value'] > 0;
@endphp
<div id="buyBar" data-buy-bar @if ($buyBar['sticky']) data-bottom-bar @endif @class(['buy-bar mt-3', 'bb-req' => $vReq, 'buy-bar-sticky' => $buyBar['sticky'], 'bb-out' => $sel['stock'] !== null && $sel['stock'] <= 0]) style="--bb-r: {{ $S::BUY_RADIUS_CSS[$buyBar['radius']] }}">
    <div class="flex items-center justify-between gap-3">
        <div class="min-w-0">
            <div class="flex flex-wrap items-baseline gap-x-2">
                <span class="whitespace-nowrap"><span class="text-2xl font-bold tabular-nums" id="price">{{ $f($price) }}</span> <span class="text-sm text-slate-500">{{ $cur }}</span></span>
                <span id="was" class="text-base text-slate-400 line-through tabular-nums {{ $sel['offer'] || ($sel['was'] ?? null) ? '' : 'hidden' }}">{{ $f($sel['offer'] ? $sel['price'] : ($sel['was'] ?? $sel['price'])) }}</span>
            </div>
            <div id="bbSum" class="hidden text-xs font-semibold tabular-nums text-emerald-700 dark:text-emerald-400" data-bb-sum></div>
            <div class="text-xs text-slate-500"><span id="offerName" dir="auto" class="font-medium text-accent-600 {{ $sel['offer'] ? '' : 'hidden' }}">{{ $sel['offer']['name'] ?? '' }}</span>@if (filled($store->establishment->vat_number)) {{ __('شامل الضريبة') }}@endif</div>
            @if ($vReq && $vehicle['vat'] > 0)<div class="text-xs text-slate-500 tabular-nums" id="vatBreak" data-vat="{{ $vehicle['vat'] }}"></div>@endif
        </div>
        @if ($buyBar['qty'])
            <div class="bb-qty flex shrink-0 items-center border border-slate-300 dark:border-slate-700" dir="ltr" role="group" aria-label="{{ __('الكمية') }}">
                <button type="button" class="h-10 w-10 text-xl" id="qMinus" aria-label="{{ __('إنقاص') }}">−</button>
                <input id="qty" type="number" min="1" value="1" inputmode="numeric" class="h-10 w-10 border-0 bg-transparent p-0 text-center text-lg font-bold tabular-nums [appearance:textfield] focus:ring-0" aria-label="{{ __('الكمية') }}">
                <button type="button" class="h-10 w-10 text-xl" id="qPlus" aria-label="{{ __('زيادة') }}">+</button>
            </div>
        @else
            <input id="qty" type="hidden" value="1">
        @endif
    </div>
    <div class="mt-3 flex gap-2" data-bb-buttons>
        @foreach ($buyBar['buttons'] as $b)
            @php
                $fill = $b['style'] === 'fill';
                $cls = 'bb-btn min-w-0 flex-1 items-center justify-center gap-1.5 whitespace-nowrap px-2 py-3 text-sm font-semibold transition sm:px-3 disabled:cursor-not-allowed disabled:opacity-40 sm:text-base '
                    .($fill ? 'bg-brand-600 text-on-brand hover:bg-brand-700' : 'border-2 border-brand-600 text-brand-600 hover:bg-slate-100 dark:hover:bg-slate-800');
            @endphp
            @if ($b['key'] === 'applepay')
                @if ($b['on'] && $applePay)
                    {{-- Apple Pay: يظهر فقط في المتصفح الذي يدعمه والبطاقات مفعّلة، ويفتح إتمام الطلب بالبطاقة وApple Pay مختارين --}}
                    <button type="button" id="appleBtn" data-bb="applepay" class="bb-btn hidden min-w-0 flex-1 items-center justify-center gap-1 bg-black px-3 py-3 text-base font-semibold text-white transition hover:bg-slate-800 disabled:opacity-40 dark:bg-white dark:text-black dark:hover:bg-slate-200" lang="en" aria-label="{{ __('اشترِ بـ Apple Pay') }}">
                        <svg class="h-5 w-5" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M16.4 12.6c0-2.5 2-3.6 2.1-3.7-1.2-1.7-3-1.9-3.6-2-1.5-.2-3 .9-3.8.9-.8 0-2-.9-3.3-.9-1.7 0-3.3 1-4.1 2.5-1.8 3.1-.5 7.6 1.3 10.1.8 1.2 1.8 2.6 3.1 2.5 1.2-.1 1.7-.8 3.2-.8s1.9.8 3.2.8c1.3 0 2.2-1.2 3-2.4.9-1.4 1.3-2.7 1.3-2.8 0 0-2.4-1-2.4-4.2zM14 5.2c.7-.8 1.1-1.9 1-3-1 0-2.1.7-2.8 1.5-.6.7-1.2 1.8-1 2.9 1 .1 2.1-.6 2.8-1.4z"/></svg><span class="font-bold">Pay</span>
                    </button>
                @endif
            @elseif ($b['on'] || $b['key'] === 'add')
                {{-- «أضف» يبقى في الصفحة مخفيًا إن أوقفه التاجر: يظهر «نبّهني عند التوفر» مكانه حين ينفد المنتج --}}
                <button type="button" id="{{ $b['key'] }}Btn" data-bb="{{ $b['key'] }}" @if (! $b['on']) data-bb-off @endif class="{{ $cls }} {{ $b['on'] ? 'flex' : 'hidden' }}"
                    @if ($b['content'] === 'icon') aria-label="{{ $bbLabels[$b['key']] }}" title="{{ $bbLabels[$b['key']] }}" @endif>
                    @if ($b['content'] !== 'text')@include('store.icon', ['icon' => $bbIcons[$b['key']], 'class' => 'h-5 w-5 shrink-0'])@endif
                    @if ($b['content'] !== 'icon')<span class="truncate">{{ $bbLabels[$b['key']] }}</span>@endif
                </button>
            @endif
        @endforeach
        @if ($vReq)
            <button type="button" class="bb-btn flex min-w-0 flex-1 items-center justify-center gap-1.5 whitespace-nowrap bg-brand-600 px-2 py-3 text-sm font-semibold text-on-brand transition hover:bg-brand-700 sm:text-base" data-veh-lead="purchase" data-veh-buy>{{ __('طلب شراء') }}</button>
            @if ($vDep)<button type="button" class="bb-btn flex min-w-0 flex-1 items-center justify-center gap-1.5 whitespace-nowrap border-2 border-brand-600 px-2 py-3 text-sm font-semibold text-brand-600 transition hover:bg-slate-100 disabled:cursor-not-allowed disabled:opacity-40 dark:hover:bg-slate-800 sm:text-base" data-veh-book onclick="window.VEH_BOOK?.()">{{ __('احجزها بعربون') }}</button>@endif
        @endif
    </div>
    @if ($vReq && $vehicle['price_note'] !== '')<p class="mt-2 text-xs leading-5 text-slate-500" dir="auto" data-price-note>{{ $vehicle['price_note'] }}</p>@endif
</div>
@if ($vReq && $vehicle['vat'] > 0)
    <script>
    // تفصيل السعر: قبل الضريبة والضريبة من السعر الشامل المعروض، ويتحدث مع الفئة واللون
    window.VEH_VAT = p => { const el = document.getElementById('vatBreak'); if (!el) return; const r = +el.dataset.vat, net = p / (1 + r / 100), f = v => Math.round(v).toLocaleString('en');
        el.textContent = @json(__('قبل الضريبة :net + الضريبة (:rate%) :vat')).replace(':net', f(net)).replace(':rate', r).replace(':vat', f(p - net)); };
    window.VEH_VAT({{ (float) $price }});
    </script>
@endif
<style>
    .bb-req [data-bb], .bb-req .bb-qty { display: none !important; }
    .buy-bar { border-radius: 1rem; background: var(--color-white); padding: 1rem; box-shadow: 0 0 0 1px var(--color-slate-200); }
    .dark .buy-bar { background: var(--color-slate-900); box-shadow: 0 0 0 1px var(--color-slate-800); }
    .bb-btn, .bb-qty { border-radius: var(--bb-r); }
    .bb-out .bb-qty, .bb-out [data-bb="buy"], .bb-out [data-bb="applepay"] { display: none !important; }
    .bb-pre [data-bb="buy"], .bb-pre [data-bb="applepay"] { display: none !important; }
    .bb-btn.is-tight [data-store-icon] { display: none; }
    /* على الشاشات الواسعة يلتصق بأسفل الشاشة داخل عمود المنتج حتى يصل مكانه، فيبقى السعر والأزرار ظاهرين */
    @media (min-width: 1024px) { .buy-bar { position: sticky; bottom: 1rem; z-index: 10; box-shadow: 0 0 0 1px var(--color-slate-200), 0 12px 30px -16px rgb(15 23 42 / .3); } .dark .buy-bar { box-shadow: 0 0 0 1px var(--color-slate-800), 0 12px 30px -16px rgb(0 0 0 / .6); } }
    @media (max-width: 1023.98px) {
        .buy-bar-sticky { position: fixed; inset-inline: 0; bottom: 0; z-index: 20; margin: 0; border-radius: 1.25rem 1.25rem 0 0; padding: .75rem 1rem calc(.75rem + env(safe-area-inset-bottom));
            background: color-mix(in srgb, var(--color-white) 96%, transparent); backdrop-filter: blur(12px); box-shadow: 0 -1px 0 var(--color-slate-200), 0 -10px 30px -12px rgb(15 23 42 / .25); }
        .dark .buy-bar-sticky { background: color-mix(in srgb, var(--color-slate-900) 96%, transparent); box-shadow: 0 -1px 0 var(--color-slate-800), 0 -10px 30px -12px rgb(0 0 0 / .6); }
        body:has(> [data-bnav]) .buy-bar-sticky { padding-bottom: .75rem; }
        /* مع شريط التنقل العائم يطفو الشريط فوقه بحواف دائرية (كالمرجع) */
        body:has(> .store-bnav-floating, > .store-bnav-glass) .buy-bar-sticky { inset-inline: .75rem; bottom: calc(var(--bnav-h) + var(--bb-gap, .625rem)); border-radius: 1.5rem; background: var(--color-white); backdrop-filter: none; box-shadow: 0 0 0 1px var(--color-slate-200), 0 10px 30px -10px rgb(15 23 42 / .25); }
        .dark body:has(> .store-bnav-floating, > .store-bnav-glass) .buy-bar-sticky { background: var(--color-slate-900); box-shadow: 0 0 0 1px var(--color-slate-700), 0 10px 30px -10px rgb(0 0 0 / .6); }
    }
</style>
