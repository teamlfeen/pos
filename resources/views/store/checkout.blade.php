@extends('store.layout')
{{-- إتمام الطلب (TAS-2789): خطوات بمؤشر تقدم (البيانات، ثم الاستلام أو التوصيل، ثم الدفع)، وملخص ثابت بصور المنتجات وتعديل الكميات،
     وبطاقات التوصيل وشركات الشحن والدفع بشعاراتها، وشريط تأكيد ثابت في الجوال. التاجر يختار التخطيط والنصوص من «تصميم المتجر ← إتمام الطلب».
     أسماء الأصناف co-* ثابتة وموثقة هناك للتخصيص المتقدم. --}}
@php
    $f = fn ($v) => number_format((float) $v, 2);
    $minFee = $zones->min(fn ($z) => (float) $z->fee);
    $deliveryFrom = $zones->isEmpty() ? '' : ($minFee > 0 ? ($zones->max(fn ($z) => (float) $z->fee) > $minFee ? __('من :amount', ['amount' => $f($minFee).' '.$cur]) : $f($minFee).' '.$cur) : __('مجاني لبعض المناطق'));
    $co = $store->designed()['checkout'];
    $S = \App\Models\OnlineStore::class;
    $split = $co['layout'] === 'split';
    $guided = $co['flow'] === 'guided';
    $notice = $S::localText($co, 'notice');
    $footnote = $S::localText($co, 'footnote');
    $logo = $est->logoUrl();
    $payIcons = collect($payMethods)->flatMap(fn ($m) => $m === 'card' ? collect($cardBrands)->flatMap(fn ($b) => ['mada' => ['mada'], 'card' => ['visa', 'mastercard'], 'applepay' => ['applepay']][$b] ?? []) : (\App\Payments\Bnpl::is($m) ? [$m] : []))->unique()->values()->all();
    $policyOn = \App\Support\SalesPolicy::for($est)['store']['show'];
    $W = \App\Support\FulfilmentWays::class;
    $ways = $co['ways'] ?? [];
    // أيقونات الخطوات والبطاقات (خط واحد بلون النص)
    $ic = fn (string $d, string $cls = 'h-5 w-5') => '<svg class="'.$cls.' shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">'.$d.'</svg>';
    $I = [
        'user' => '<circle cx="12" cy="8" r="4"/><path d="M4 21c1.5-4 4.5-6 8-6s6.5 2 8 6"/>',
        'truck' => '<path d="M3 6h11v10H3zM14 9h4l3 3v4h-7"/><circle cx="7" cy="17.5" r="1.8"/><circle cx="17" cy="17.5" r="1.8"/>',
        'store' => '<path d="M3 9l1.5-5h15L21 9M3 9h18M3 9v1a3 3 0 0 0 6 0 3 3 0 0 0 6 0 3 3 0 0 0 6 0V9M5 13v7h14v-7M10 20v-4h4v4"/>',
        'card' => '<rect x="3" y="5" width="18" height="14" rx="2"/><path d="M3 10h18M7 15h3"/>',
        'cash' => '<rect x="3" y="6" width="18" height="12" rx="2"/><circle cx="12" cy="12" r="2.5"/><path d="M6 9v.01M18 15v.01"/>',
        'split' => '<circle cx="12" cy="12" r="9"/><path d="M12 3v9l6 5"/>',
        'share' => '<circle cx="18" cy="5" r="3"/><circle cx="6" cy="12" r="3"/><circle cx="18" cy="19" r="3"/><path d="M8.6 13.5l6.8 4M15.4 6.5l-6.8 4"/>',
        'lock' => '<rect x="5" y="11" width="14" height="10" rx="2"/><path d="M8 11V7a4 4 0 0 1 8 0v4"/>',
        'shield' => '<path d="M12 3l8 3v6c0 4.5-3.4 8-8 9-4.6-1-8-4.5-8-9V6z"/><path d="M9 12l2 2 4-4"/>',
        'return' => '<path d="M9 14L4 9l5-5"/><path d="M4 9h11a5 5 0 0 1 0 10h-3"/>',
        'edit' => '<path d="M4 20h4L19 9l-4-4L4 16z"/>',
        'check' => '<path d="M5 12l5 5 9-10"/>',
        'chev' => '<path d="M6 9l6 6 6-6"/>',
        'back' => '<path d="M9 6l6 6-6 6"/>',
        'tag' => '<path d="M3 12V4h8l10 10-8 8z"/><circle cx="7.5" cy="8.5" r="1.3"/>',
        'idcard' => '<rect x="3" y="5" width="18" height="14" rx="2"/><circle cx="9" cy="11" r="2"/><path d="M6 16c.6-1.5 1.7-2.2 3-2.2s2.4.7 3 2.2M15 10h3M15 13h3"/>',
        'cam' => '<path d="M4 8h3l2-2h6l2 2h3v11H4z"/><circle cx="12" cy="13" r="3.5"/>',
        'img' => '<rect x="3" y="4" width="18" height="16" rx="2"/><circle cx="9" cy="9.5" r="1.6"/><path d="M21 16l-5-5-9 9"/>',
        'gift' => '<rect x="3" y="8" width="18" height="4"/><path d="M5 12v9h14v-9M12 8v13M12 8S10.5 3 8 4s0 4 4 4zm0 0s1.5-5 4-4 0 4-4 4z"/>',
        'info' => '<circle cx="12" cy="12" r="9"/><path d="M12 11v5M12 8v.01"/>',
    ];
    $toneCls = ['info' => 'border-sky-200 bg-sky-50 text-sky-900 dark:border-sky-900 dark:bg-sky-950/60 dark:text-sky-100', 'warning' => 'border-amber-200 bg-amber-50 text-amber-900 dark:border-amber-900 dark:bg-amber-950/60 dark:text-amber-100', 'success' => 'border-emerald-200 bg-emerald-50 text-emerald-900 dark:border-emerald-900 dark:bg-emerald-950/60 dark:text-emerald-100'][$co['tone']];
    $steps = ['customer' => [__('بياناتك'), 'user'], 'fulfilment' => [__('الاستلام أو التوصيل'), 'truck'], 'payment' => [__('الدفع'), 'card']];
    $stepHead = function (string $key, int $n, ?string $sub = null) use ($steps, $ic, $I) {
        [$title, $icon] = $steps[$key];

        return '<div class="co-step-head flex items-start gap-3">'
            .'<span class="co-step-num grid h-9 w-9 shrink-0 place-items-center rounded-full text-sm font-bold" aria-hidden="true"><span class="co-num">'.$n.'</span>'.$ic($I['check'], 'co-tick hidden h-4 w-4').'</span>'
            .'<div class="min-w-0 flex-1"><h2 class="co-step-title flex items-center gap-2 text-base font-bold leading-9 sm:text-lg">'.$ic($I[$icon], 'h-5 w-5 text-slate-400 max-sm:hidden').e($title).'</h2>'
            .($sub ? '<p class="co-step-sub -mt-1 text-sm text-slate-500">'.e($sub).'</p>' : '')
            .'<div class="co-step-summary hidden truncate text-sm text-slate-600 dark:text-slate-300" data-step-summary></div></div>'
            .'<button type="button" class="co-step-edit hidden shrink-0 items-center gap-1.5 rounded-lg border border-slate-200 px-3 py-1.5 text-sm font-medium hover:bg-slate-50 dark:border-slate-700 dark:hover:bg-slate-800" data-step-edit>'.$ic($I['edit'], 'h-4 w-4').e(__('تعديل')).'</button>'
            .'</div>';
    };
    $nextBtn = fn (string $label) => '<div class="co-step-foot mt-5" data-step-foot><button type="button" class="co-step-next btn btn-primary w-full !py-3 text-base" data-step-next>'.e($label).'</button><p class="co-step-why mt-2 hidden text-center text-xs text-slate-500" data-step-why></p></div>';
@endphp
@section('title', __('إتمام الطلب').' — '.$store->title())

@section('content')
    @if (! $store->is_active)
        <div class="card text-center"><div class="text-lg font-bold">{{ __('المتجر لا يستقبل طلبات الآن') }}</div></div>
    @else
    @if ($store->establishment?->is_demo)<div class="mx-auto mb-4 max-w-3xl">@include('store.partials.demo-pay')</div>@endif
    <div @class(['co-page pb-28 lg:pb-0', 'co-split' => $split, 'co-stacked mx-auto max-w-3xl' => ! $split]) data-co data-layout="{{ $co['layout'] }}" data-flow="{{ $co['flow'] }}" data-summary="{{ $co['summary'] }}">
        <a href="{{ \App\Support\StoreDomain::route('store.cart', $store->slug) }}" class="co-back mb-3 inline-flex items-center gap-1 text-sm text-slate-600 hover:text-slate-900 dark:text-slate-400 dark:hover:text-white">{!! $ic($I['back'], 'h-4 w-4 rtl:rotate-0 ltr:rotate-180') !!}{{ __('العودة إلى السلة') }}</a>
        <div class="co-header mb-5 flex flex-wrap items-end justify-between gap-4">
            <h1 class="text-2xl font-extrabold tracking-tight sm:text-3xl">{{ __('إتمام الطلب') }}</h1>
            {{-- مؤشر التقدم --}}
            <ol class="co-progress flex items-center gap-2 text-xs font-semibold sm:text-sm" aria-label="{{ __('خطوات إتمام الطلب') }}">
                @foreach ($steps as $k => [$title])
                    @if (! $loop->first)<li class="co-progress-line h-px w-6 bg-slate-300 sm:w-10 dark:bg-slate-700" aria-hidden="true"></li>@endif
                    <li class="co-progress-item flex items-center gap-1.5" data-progress="{{ $k }}" data-state="todo">
                        <span class="co-progress-dot grid h-6 w-6 place-items-center rounded-full border text-[11px]"><span class="co-num">{{ $loop->iteration }}</span>{!! $ic($I['check'], 'co-tick hidden h-3.5 w-3.5') !!}</span>
                        <span class="max-sm:sr-only" data-progress-title>{{ $title }}</span>
                    </li>
                @endforeach
            </ol>
        </div>

        @if ($notice)
            <div class="co-notice mb-5 flex items-start gap-2.5 rounded-xl border px-4 py-3 text-sm leading-6 {{ $toneCls }}" role="note" data-co-notice dir="auto">{!! $ic($I['info'], 'mt-0.5 h-5 w-5') !!}<span>{{ $notice }}</span></div>
        @endif

        {{-- ملخص الجوال المطوي أعلى الصفحة (تخطيط العمودين) --}}
        @if ($split)
        <div class="co-mobile-summary mb-4 overflow-hidden rounded-2xl border border-slate-200 bg-white lg:hidden dark:border-slate-800 dark:bg-slate-900" data-msum>
            <button type="button" class="flex w-full items-center gap-3 px-4 py-3 text-start" aria-expanded="false" aria-controls="linesM" data-msum-toggle>
                <span class="co-thumbs flex -space-x-2 rtl:space-x-reverse" data-thumbs></span>
                <span class="min-w-0 flex-1"><b class="block text-sm">{{ __('ملخص الطلب') }}</b><span class="text-xs text-slate-500" data-count-label></span></span>
                <b class="tabular-nums" data-total-copy>0.00</b><span class="text-xs text-slate-500">{{ $cur }}</span>
                {!! $ic($I['chev'], 'co-chev h-4 w-4 text-slate-500 transition') !!}
            </button>
            <div id="linesM" class="hidden max-h-80 divide-y divide-slate-100 overflow-y-auto border-t border-slate-100 px-4 dark:divide-slate-800 dark:border-slate-800" data-lines></div>
        </div>
        @endif

        <form id="checkout" @class(['co-grid', 'grid gap-6' => $split, 'lg:grid-cols-[minmax(0,1fr)_24rem] xl:grid-cols-[minmax(0,1fr)_26rem]' => $split && $co['summary'] !== 'start', 'lg:grid-cols-[24rem_minmax(0,1fr)] xl:grid-cols-[26rem_minmax(0,1fr)]' => $split && $co['summary'] === 'start', 'space-y-5' => ! $split]) onsubmit="CO.submit(event)" novalidate>
            @php $part = compact('logo', 'co', 'ic', 'I', 'hasCodes', 'payIcons', 'policyOn', 'footnote', 'referral'); @endphp

            @if (! $split)@include('store.checkout-summary', $part + ['collapsible' => true])@endif

            <div class="co-steps space-y-4" data-steps>
                {{-- 1. بيانات العميل --}}
                <section class="co-step card" data-step="customer" data-state="current">
                    {!! $stepHead('customer', 1) !!}
                    <div class="co-step-body mt-4" data-step-body>
                        @if ($customer)
                            <div class="flex flex-wrap items-center justify-between gap-2 rounded-xl bg-slate-50 px-4 py-3 text-sm dark:bg-slate-800/60" data-customer>
                                <div><div class="font-bold">{{ __('أهلًا، :name', ['name' => $customer->name]) }}</div><div class="text-slate-500" dir="ltr">{{ $customer->phone }}</div></div>
                                <button type="button" class="text-xs text-slate-500 underline" onclick="document.getElementById('logoutForm').submit()">{{ __('لست أنت؟ تسجيل الخروج') }}</button>
                            </div>
                        @else
                            <div class="grid gap-3 sm:grid-cols-2">
                                <div><label class="label" for="c-name">{{ __('الاسم') }}</label><input id="c-name" name="name" class="input" required minlength="2" maxlength="120" autocomplete="name"></div>
                                <div><label class="label" for="c-phone">{{ __('الجوال') }}</label>@include('store.phone-input', ['id' => 'c-phone', 'name' => 'phone', 'required' => true])</div>
                            </div>
                            @if ($verifyAtConfirm ?? false)<p class="mt-2 text-xs text-slate-500" data-verify-note>{{ __('أكمل اختيار الشحن والدفع، وعند «تأكيد الطلب» يصلك رمز تحقق على هذا الرقم.') }}</p>@endif
                            @if ($loginOn)<p class="mt-2 text-xs text-slate-500">{{ __('لديك حساب؟') }} <a class="underline" href="{{ \App\Support\StoreDomain::route('store.login', [$store->slug, 'next' => 'checkout']) }}" data-login data-login-checkout>{{ __('سجّل الدخول برقم جوالك') }}</a> {{ __('لمتابعة طلباتك.') }}</p>@endif
                        @endif
                        @if ($guided){!! $nextBtn(__('متابعة')) !!}@endif
                    </div>
                </section>

                {{-- 2. الاستلام أو التوصيل --}}
                <section class="co-step card" data-step="fulfilment" data-state="locked">
                    {!! $stepHead('fulfilment', 2, __('اختر طريقة استلام طلبك.')) !!}
                    <div class="co-step-body mt-4" data-step-body>
                        <div class="co-methods grid grid-cols-1 gap-2 min-[480px]:grid-cols-2" role="radiogroup" aria-label="{{ __('طريقة الاستلام') }}">
                            {{-- مدة التجهيز لا تُذكر قبل أن يضبطها التاجر (TAS-3771) --}}
                            @php
                                $pickSub = $store->prep_minutes !== null ? __('جاهز خلال :n دقيقة تقريبًا', ['n' => $store->prep_minutes]) : __('من نقطة الاستلام التي تختارها');
                            @endphp
                            @if ($store->pickup)@php $wp = $W::view($ways, 'pickup', $pickSub); @endphp
                                <label class="ff co-option co-way flex cursor-pointer items-center gap-3 rounded-xl border p-3 text-sm" data-way="pickup"><input type="radio" name="fulfilment" value="pickup" class="sr-only" @checked($store->pickup && ! $last)><span class="co-radio" aria-hidden="true"></span>@if ($wp['icon'])<span class="co-way-icon">{!! $wp['icon'] !!}</span>@endif<span class="min-w-0"><b class="block">{{ $wp['title'] }}</b><span class="text-xs text-slate-500" id="pickSub" data-prep="{{ $wp['sub'] }}">{{ $wp['sub'] }}</span></span></label>
                            @endif
                            @if ($store->delivery)@php $wd = $W::view($ways, 'delivery', ! $ownDelivery ? __('بشركة شحن') : ($zones->isNotEmpty() ? $deliveryFrom : ((float) $store->delivery_fee ? $f($store->delivery_fee).' '.$cur : __('مجاني')))); @endphp
                                <label class="ff co-option co-way flex cursor-pointer items-center gap-3 rounded-xl border p-3 text-sm" data-way="delivery"><input type="radio" name="fulfilment" value="delivery" class="sr-only" @checked(! $store->pickup || $last)><span class="co-radio" aria-hidden="true"></span>@if ($wd['icon'])<span class="co-way-icon">{!! $wd['icon'] !!}</span>@endif<span class="min-w-0"><b class="block">{{ $wd['title'] }}</b><span class="text-xs text-slate-500">{{ $wd['sub'] }}</span></span></label>
                            @endif
                        </div>
                        @if ($store->pickup)<div id="pickBox" class="mt-4 hidden">@include('store.pickup-row', ['id' => 'pickupRow', 'split' => true, 'inline' => true])</div>@endif
                        {{-- عنوان التوصيل (TAS-2772): العناوين المحفوظة للاختيار، و«عنوان جديد» يفتح نافذة العنوان بالخريطة --}}
                        @if ($store->delivery)
                        <div id="addrBox" class="co-address mt-5 hidden">
                            <div class="mb-2 flex items-center justify-between gap-2"><span class="flex items-center gap-2 text-sm font-bold"><x-pin /> {{ __('عنوان التوصيل') }}</span>
                                <button type="button" id="addrAdd" class="text-sm font-medium underline" onclick="CO.newAddr()">+ {{ __('عنوان جديد') }}</button></div>
                            <div id="addrList" class="grid gap-2 sm:grid-cols-2" role="radiogroup" aria-label="{{ __('عنوان التوصيل') }}"></div>
                            <button type="button" id="addrEmpty" class="hidden w-full rounded-xl border-2 border-dashed border-slate-300 p-4 text-sm font-medium text-slate-600 hover:border-slate-500 dark:border-slate-700 dark:text-slate-300" onclick="CO.newAddr()">
                                <x-pin /> {{ __('أضف عنوان التوصيل') }}<span class="mt-0.5 block text-xs font-normal text-slate-500">{{ __('حدّد موقعك على الخريطة، والعنوان الوطني يُعبّأ تلقائيًا') }}</span></button>
                        </div>
                        @endif
                        @if ($carriers->isNotEmpty())
                        <div id="shipBox" class="co-shipping mt-5 hidden"><div class="mb-2 text-sm font-bold">{{ __('طريقة التوصيل') }}</div>
                            <div class="grid gap-2" role="radiogroup" aria-label="{{ __('طريقة التوصيل') }}">
                                @if ($ownDelivery)@php $wc = $W::view($ways, 'courier', __('توصيل مباشر من :store', ['store' => $store->title()])); @endphp<label class="ff co-option co-carrier flex cursor-pointer items-center gap-3 rounded-xl border p-3 text-sm"><input type="radio" name="carrier_id" value="" class="sr-only" @checked(! $last?->shipping_carrier_id)><span class="co-radio" aria-hidden="true"></span><span class="co-carrier-logo co-way-icon" data-way="courier">{!! $wc['icon'] ?? $W::svg('scooter') !!}</span><span class="min-w-0 flex-1"><b class="block" data-carrier-name>{{ $wc['title'] }}</b><span class="text-xs text-slate-500">{{ $wc['sub'] }}</span></span><span class="co-price text-end text-sm font-semibold tabular-nums" data-fee="">{{ $zones->isNotEmpty() ? $deliveryFrom : ((float) $store->delivery_fee ? $f($store->delivery_fee).' '.$cur : __('مجاني')) }}</span></label>@endif
                                @foreach ($carriers as $c)
                                    @if (\App\Shipping\Carriers::live($c))
                                    {{-- شحن لفين (TAS-2858): شركات الشحن الفعلية بأسعارها لمدينة العنوان المختار، يملؤها السكربت من حساب السلة --}}
                                    <div class="co-live grid gap-2" data-live="{{ $c->id }}"><p class="rounded-xl border border-dashed border-slate-300 p-3 text-sm text-slate-500 dark:border-slate-700">{{ __('أضف عنوان التوصيل لعرض شركات الشحن وأسعارها.') }}</p></div>
                                    @continue
                                    @endif
                                    <label class="ff co-option co-carrier flex cursor-pointer items-center gap-3 rounded-xl border p-3 text-sm" data-carrier="{{ $c->code }}"><input type="radio" name="carrier_id" value="{{ $c->id }}" class="sr-only" @checked($last?->shipping_carrier_id === $c->id || (! $ownDelivery && $loop->first && ! $last?->shipping_carrier_id))><span class="co-radio" aria-hidden="true"></span>
                                        @php $cLogo = \App\Shipping\Carriers::localLogo($c->code); $isLocker = in_array($c->code, \App\Shipping\Carriers::LOCKERS, true); $wl = $isLocker ? $W::view($ways, 'locker', __('استلام من خزانة أو نقطة قريبة')) : null; @endphp
                                        <span class="co-carrier-logo group relative grid h-9 w-[5.4rem] shrink-0 place-items-center overflow-hidden rounded-lg bg-slate-100 px-1 has-[img]:bg-transparent text-center text-[11px] font-extrabold leading-tight tracking-tight dark:bg-slate-800 dark:has-[img]:bg-transparent" dir="auto">@if ($isLocker)<span class="group-has-[img]:invisible" aria-hidden="true">{!! $wl['icon'] ?? mb_substr($c->publicName(), 0, 2) !!}</span>@else<span class="group-has-[img]:invisible" aria-hidden="true">{{ mb_substr($c->publicName(), 0, 2) }}</span>@endif @if ($cLogo)<img src="{{ $cLogo }}" alt="" class="absolute inset-0 h-full w-full object-contain" loading="lazy" onerror="this.remove()">@endif</span>
                                        <span class="min-w-0 flex-1"><b class="block" data-carrier-name>{{ $c->publicName() }}</b><span class="text-xs text-slate-500">{{ $isLocker ? $wl['sub'] : ($c->eta ? __('التوصيل خلال :eta', ['eta' => $c->eta]) : __('شحن إلى عنوانك')) }}</span></span>
                                        <span class="co-price text-end text-sm font-semibold tabular-nums" data-fee="{{ $c->id }}">{{ (float) $c->base_fee ? $f($c->base_fee).' '.$cur : __('مجاني') }}</span></label>
                                @endforeach
                            </div>
                        </div>
                        @endif
                        @if ($zones->isNotEmpty() && $ownDelivery)
                        <div id="zoneBox" class="mt-5 hidden"><label class="label" for="c-zone">{{ __('منطقة التوصيل') }}</label>
                            <select id="c-zone" name="zone_id" class="input"><option value="">{{ __('اختر منطقتك') }}</option>@foreach ($zones as $z)<option value="{{ $z->id }}" @selected($last?->zone_id === $z->id)>{{ $z->name }} — {{ (float) $z->fee ? $f($z->fee).' '.$cur : __('مجاني') }}@if ($z->eta_minutes) · {{ __(':n د', ['n' => $z->eta_minutes]) }}@endif</option>@endforeach</select>
                            <div id="zoneInfo" class="mt-1 hidden text-xs text-slate-500"></div>
                        </div>
                        @endif
                        @if ($co['notes'])
                            <div class="co-notes mt-5"><label class="label" for="c-notes">{{ __('ملاحظات (اختياري)') }}</label><input id="c-notes" name="notes" class="input" maxlength="500" placeholder="{{ __('مثال: تغليف هدية') }}"></div>
                        @endif
                        {{-- «أرسل كهدية» من صفحة المنتج (TAS-2786): المستلم وجواله ورسالته، ويُلغى من هنا --}}
                        <div id="giftBox" class="co-gift mt-5 hidden rounded-xl border border-slate-200 p-3 dark:border-slate-700" data-gift>
                            <div class="mb-2 flex items-center justify-between gap-2"><b class="flex items-center gap-2 text-sm">{!! $ic($I['gift'], 'h-4 w-4') !!} {{ __('هذا الطلب هدية') }}</b><button type="button" class="text-xs text-slate-500 underline" id="giftOff">{{ __('ليس هدية') }}</button></div>
                            <div class="grid gap-3 sm:grid-cols-2">
                                <div><label class="label" for="g-name">{{ __('اسم المستلم') }}</label><input id="g-name" class="input" maxlength="120" autocomplete="off"></div>
                                <div><label class="label" for="g-phone">{{ __('جوال المستلم') }} <span class="text-xs font-normal text-slate-400">({{ __('اختياري') }})</span></label><input id="g-phone" class="input" inputmode="tel" dir="ltr" placeholder="05xxxxxxxx" maxlength="20" autocomplete="off"></div>
                                <div class="sm:col-span-2"><label class="label" for="g-msg">{{ __('رسالة الإهداء') }} <span class="text-xs font-normal text-slate-400">({{ __('اختياري') }})</span></label><textarea id="g-msg" class="input" rows="2" maxlength="300"></textarea></div>
                                <label class="flex items-center gap-2 text-sm sm:col-span-2"><input type="checkbox" id="g-hide" class="rounded"> {{ __('إخفاء السعر عن المستلم') }}</label>
                                @if ($gifting)
                                    {{-- بطاقة الإهداء (TAS-2934): المناسبة، واسم المرسل أو «مجهول»، والقالب --}}
                                    @if ($gifting['occasions'])
                                        <div class="sm:col-span-2"><label class="label" for="g-occ">{{ __('المناسبة') }} <span class="text-xs font-normal text-slate-400">({{ __('اختياري') }})</span></label>
                                            <select id="g-occ" class="input"><option value="">{{ __('بلا مناسبة') }}</option>@foreach ($gifting['occasions'] as $o)<option value="{{ $o['key'] }}" data-card="{{ $o['card'] }}">{{ $o['name'] }}</option>@endforeach</select></div>
                                    @endif
                                    <div><label class="label" for="g-from">{{ __('من (اسم المرسل على البطاقة)') }}</label><input id="g-from" class="input" maxlength="80" autocomplete="off" value="{{ $customer?->name }}"></div>
                                    @if ($gifting['anonymous'])
                                        <label class="flex items-center gap-2 self-end pb-2 text-sm"><input type="checkbox" id="g-anon" class="rounded"> {{ __('أرسلها باسم «مجهول»') }}</label>
                                    @endif
                                    <fieldset class="min-w-0 sm:col-span-2"><legend class="label">{{ __('شكل بطاقة الإهداء') }}</legend>
                                        <div class="gift-cards flex gap-2 overflow-x-auto pb-1" role="radiogroup">
                                            @foreach ($gifting['cards'] as $k => $label)
                                                <label class="gift-card-pick relative shrink-0 cursor-pointer text-center"><input type="radio" name="g-card" value="{{ $k }}" class="peer sr-only" @checked($loop->first)>
                                                    <span class="block h-16 w-24 rounded-lg border-2 border-slate-200 p-1 peer-checked:border-slate-900 peer-focus-visible:ring-2 dark:border-slate-700 dark:peer-checked:border-white">@include('gifting._card-art', ['card' => $k, 'mini' => true])</span>
                                                    <span class="mt-1 block text-xs">{{ $label }}</span></label>
                                            @endforeach
                                        </div>
                                    </fieldset>
                                @endif
                            </div>
                        </div>
                        @if ($gifting && $gifting['calendar'])
                            {{-- موعد التسليم (TAS-2934): الأيام المتاحة ونوافذها، والممتلئ أو الفائت يظهر معطلًا --}}
                            <div id="slotBox" class="co-slot mt-5 min-w-0" data-slot>
                                <div class="label">{{ __('موعد التسليم') }} @unless ($gifting['required'])<span class="text-xs font-normal text-slate-400">({{ __('اختياري') }})</span>@endunless</div>
                                <div class="flex gap-2 overflow-x-auto pb-1" id="slotDays" role="radiogroup" aria-label="{{ __('يوم التسليم') }}"></div>
                                <div class="mt-2 grid grid-cols-2 gap-2 sm:grid-cols-4" id="slotWins" role="radiogroup" aria-label="{{ __('وقت التسليم') }}"></div>
                            </div>
                        @elseif ($gifting)
                            <p class="mt-5 hidden rounded-xl border border-slate-200 p-3 text-sm text-slate-500 dark:border-slate-700" data-slot-none>{{ __('لا مواعيد تسليم متاحة الآن.') }}</p>
                        @endif
                        @if ($gifting)
                            <button type="button" id="giftOn" class="mt-4 hidden w-full rounded-xl border border-dashed border-slate-300 py-2.5 text-sm font-semibold hover:border-slate-500 dark:border-slate-600" data-gift-on>🎁 {{ __('هذا الطلب هدية؟ أضف المستلم وبطاقة الإهداء') }}</button>
                        @endif
                        @if ($guided){!! $nextBtn(__('تأكيد طريقة الاستلام')) !!}@endif
                    </div>
                </section>

                {{-- 3. الدفع --}}
                <section class="co-step card" data-step="payment" data-state="locked">
                    {!! $stepHead('payment', 3, __('كل المعاملات آمنة ومشفّرة.')) !!}
                    <div class="co-step-body mt-4" data-step-body>
                        <div id="preNote" class="mb-3 hidden rounded-xl border border-slate-200 p-3 text-sm dark:border-slate-700" data-pre-note></div>
                        @if (($balance ?? 0) > 0)
                            {{-- الرصيد المدفوع مسبقًا (TAS-3372): يُخصم أولًا، والباقي بطريقة الدفع المختارة --}}
                            <label class="ff co-option mb-3 flex cursor-pointer items-center gap-3 rounded-xl border p-3 text-sm" data-balance-option><input type="checkbox" id="useBalance" class="h-4 w-4 rounded border-slate-300" checked>{!! $ic($I['cash'], 'h-6 w-6 text-slate-500') !!}<span class="min-w-40 flex-1"><b>{{ __('ادفع من رصيدك') }}</b><span class="block text-xs text-slate-500">{{ __('المتاح :x', ['x' => number_format($balance, 2)]) }} {{ $cur }}</span></span></label>
                            <p id="balanceAll" class="mb-3 hidden text-xs text-slate-500">{{ __('رصيدك يغطي الطلب كله، فلا تحتاج طريقة دفع.') }}</p>
                        @endif
                        <div class="co-payments grid gap-2" data-pay-options role="radiogroup" aria-label="{{ __('طريقة الدفع') }}">
                            @php
                                // الطريقة المختارة أولًا: البطاقة، ثم الدفع عند الاستلام إن لم يوقفه التاجر (TAS-3007)، ثم أول طريقة متاحة
                                $codOn = $cod ?? true;
                                $tamaraWidget = \App\Services\StorePayments::tamaraWidget($store);
                                $tabbyWidget = \App\Services\StorePayments::tabbyWidget($store);
                                $defPay = collect(['card', ...($codOn ? ['on_delivery'] : []), ...\App\Payments\Bnpl::keys(), 'lfeen_pay'])->first(fn ($m) => $m === 'on_delivery' || ($m === 'lfeen_pay' ? $lfeenPay : in_array($m, $payMethods, true)));
                                // الطريقة الافتراضية التي اختارها التاجر إن كانت ظاهرة (TAS-3393)
                                $ruleDef = ['cod' => 'on_delivery'][$payRules['default'] ?? ''] ?? ($payRules['default'] ?? null);
                                if ($ruleDef && ($ruleDef === 'on_delivery' ? $codOn : in_array($ruleDef, $payMethods, true))) { $defPay = $ruleDef; }
                            @endphp
                            @if (in_array('card', $payMethods, true))
                                @php $icons = collect($cardBrands)->flatMap(fn ($b) => ['mada' => ['mada'], 'card' => ['visa', 'mastercard'], 'applepay' => ['applepay']][$b] ?? [])->all(); @endphp
                                <label class="ff co-option flex cursor-pointer flex-wrap items-center gap-3 rounded-xl border p-3 text-sm" data-pay="card"><input type="radio" name="payment" value="card" class="sr-only" @checked($defPay === 'card')><span class="co-radio" aria-hidden="true"></span>{!! $ic($I['card'], 'h-6 w-6 text-slate-500') !!}<span class="min-w-40 flex-1"><b>{{ __('البطاقات البنكية') }}</b><span class="block text-xs text-slate-500">{{ __('ادفع الآن بأمان، ويصل طلبك إلى المتجر فورًا.') }}</span></span>@include('store.pay-icons', ['only' => $icons])</label>
                            @endif
                            @foreach (\App\Payments\Bnpl::keys() as $bnpl)
                                @php $n = \App\Payments\Bnpl::INSTALMENTS[$bnpl] ?? null; @endphp
                                @if (in_array($bnpl, $payMethods, true))
                                    <label class="ff co-option flex cursor-pointer flex-wrap items-center gap-3 rounded-xl border p-3 text-sm" data-pay="{{ $bnpl }}"><input type="radio" name="payment" value="{{ $bnpl }}" class="sr-only" @checked($defPay === $bnpl)><span class="co-radio" aria-hidden="true"></span>{!! $ic($I['split'], 'h-6 w-6 text-slate-500') !!}<span class="min-w-40 flex-1"><b>{{ $bnpl === 'tabby' || ! $n ? __('ادفع لاحقًا مع :provider', ['provider' => __(\App\Payments\Bnpl::NAMES[$bnpl])]) : __('قسّمها على :n دفعات', ['n' => $n]) }}</b><span class="block text-xs text-slate-500">{{ __('بلا فوائد ولا رسوم إضافية.') }}@if ($n) <span data-inst="{{ $n }}" class="tabular-nums"></span>@endif</span></span>@include('store.pay-icons', ['only' => [$bnpl]])<span class="hidden w-full text-xs text-slate-600 dark:text-slate-300" data-off-note></span>{{-- ودجت الخطة للعرض فقط داخل الخيار: النقر عليه يختار الطريقة ولا يفتح نافذة المزود فوق الدفع (TAS-3072)، وودجت تمارا يُنشأ بعد أول تسعير بدل مبلغ صفر --}}@if ($bnpl === 'tamara' && ($tamaraWidget ?? null))<span class="pointer-events-none w-full" data-tamara-slot></span>@endif @if ($bnpl === 'tabby' && ($tabbyWidget ?? null))<span class="pointer-events-none w-full" data-tabby="card" data-price="0"></span>@endif</label>
                                @endif
                            @endforeach
                            @if ($lfeenPay)
                                <label class="ff co-option flex cursor-pointer items-center gap-3 rounded-xl border p-3 text-sm" data-pay="lfeen_pay"><input type="radio" name="payment" value="lfeen_pay" class="sr-only" @checked($defPay === 'lfeen_pay')><span class="co-radio" aria-hidden="true"></span>{!! $ic($I['share'], 'h-6 w-6 text-slate-500') !!}<span class="min-w-40 flex-1"><b>{{ __('يدفع عني شخص آخر') }}</b> <span class="text-xs font-bold" dir="ltr">LFEEN Pay</span><span class="block text-xs text-slate-500">{{ __('نجهّز لك رابط دفع للطلب ترسله لقريب أو صديق، ويصل طلبك إلى المتجر فور الدفع.') }}</span></span></label>
                            @endif
                            @if ($codOn)<label class="ff co-option flex cursor-pointer items-center gap-3 rounded-xl border p-3 text-sm" data-pay="on_delivery"><input type="radio" name="payment" value="on_delivery" class="sr-only" @checked($defPay === 'on_delivery')><span class="co-radio" aria-hidden="true"></span>{!! $ic($I['cash'], 'h-6 w-6 text-slate-500') !!}<span><b>{{ __('الدفع عند الاستلام') }}</b><span class="block text-xs text-slate-500">{{ __('نقدًا أو بالشبكة (مدى والبطاقات) عند الاستلام') }}</span></span></label>@endif
                        </div>
                    </div>
                </section>

                @if (! $split)@include('store.checkout-confirm', $part)@endif
            </div>

            @if ($split)
                <aside @class(['co-side space-y-4 lg:sticky lg:top-[calc(7rem+var(--closed-h,0px))] lg:h-fit', 'lg:order-first' => $co['summary'] === 'start'])>
                    @include('store.checkout-summary', $part + ['collapsible' => false])
                    @include('store.checkout-confirm', $part)
                </aside>
            @endif
        </form>

        {{-- شريط التأكيد الثابت في الجوال: الإجمالي والزر، ويختفي حين يظهر زر التأكيد الأصلي --}}
        <div class="co-bar fixed inset-x-0 bottom-0 z-30 border-t border-slate-200 bg-white/95 px-4 pb-[max(.75rem,env(safe-area-inset-bottom))] pt-3 backdrop-blur lg:hidden dark:border-slate-800 dark:bg-slate-900/95" data-co-bar>
            <div class="mx-auto flex max-w-3xl items-center gap-3">
                <div class="shrink-0"><div class="text-[11px] text-slate-500">{{ __('الإجمالي') }}</div><div class="font-extrabold tabular-nums"><span data-total-copy>0.00</span> <span class="text-xs font-normal text-slate-500">{{ $cur }}</span></div></div>
                <button type="button" class="co-bar-btn btn btn-primary flex-1 !py-3 text-base font-bold" data-bar-btn>{{ __('تأكيد الطلب') }}</button>
            </div>
        </div>
    </div>
    @if ($store->delivery)@include('store.address-dialog')@endif
    @if ($customer)<form id="logoutForm" method="post" action="{{ \App\Support\StoreDomain::route('store.logout', $store->slug) }}" class="hidden">@csrf</form>@endif
    @endif

    <style>
        .ff { border-color: rgb(203 213 225); transition: border-color .15s, box-shadow .15s, background-color .15s; }
        .ff:hover { border-color: rgb(148 163 184); }
        .ff:has(input:checked) { border-color: currentColor; box-shadow: inset 0 0 0 1px currentColor; }
        .dark .ff { border-color: rgb(51 65 85); }
        .dark .ff:has(input:checked) { border-color: #fff; }
        .ff:has(input:focus-visible) { outline: 2px solid currentColor; outline-offset: 2px; }
        .co-way-icon { display: grid; place-items: center; width: 2.5rem; height: 2.5rem; flex-shrink: 0; border-radius: .75rem; background: rgb(241 245 249); color: rgb(51 65 85); transition: background-color .15s, color .15s; }
        .dark .co-way-icon { background: rgb(30 41 59); color: rgb(226 232 240); }
        .ff:has(input:checked) .co-way-icon:not(img) { color: inherit; background: currentColor; }
        .ff:has(input:checked) .co-way-icon:not(img) > svg { color: #fff; }
        .dark .ff:has(input:checked) .co-way-icon:not(img) > svg { color: rgb(15 23 42); }
        .co-radio { width: 1.15rem; height: 1.15rem; flex-shrink: 0; border-radius: 9999px; border: 1.5px solid rgb(148 163 184); display: grid; place-items: center; }
        .co-radio::after { content: ''; width: .55rem; height: .55rem; border-radius: 9999px; background: transparent; }
        .ff:has(input:checked) .co-radio { border-color: currentColor; }
        .ff:has(input:checked) .co-radio::after { background: currentColor; }
        .co-step-num, .co-progress-dot { border: 1.5px solid rgb(203 213 225); color: rgb(100 116 139); }
        .dark .co-step-num, .dark .co-progress-dot { border-color: rgb(51 65 85); color: rgb(148 163 184); }
        .co-step[data-state=current] .co-step-num, .co-progress-item[data-state=current] .co-progress-dot { border-color: var(--color-brand-600); color: var(--color-brand-600); }
        .co-step[data-state=done] .co-step-num, .co-progress-item[data-state=done] .co-progress-dot { background: rgb(16 185 129); border-color: rgb(16 185 129); color: #fff; }
        .co-step[data-state=done] .co-num, .co-progress-item[data-state=done] .co-num { display: none; }
        .co-step[data-state=done] .co-tick, .co-progress-item[data-state=done] .co-tick { display: block; }
        .co-progress-item[data-state=todo] { color: rgb(148 163 184); }
        /* خطوة بعد خطوة: المكتملة مطوية بملخصها وزر «تعديل»، واللاحقة مقفلة */
        [data-flow=guided] .co-step[data-state=done] [data-step-body], [data-flow=guided] .co-step[data-state=locked] [data-step-body] { display: none; }
        [data-flow=guided] .co-step[data-state=done] [data-step-summary] { display: block; }
        [data-flow=guided] .co-step[data-state=done] [data-step-edit] { display: inline-flex; }
        [data-flow=guided] .co-step[data-state=locked] { opacity: .55; }
        [data-flow=guided] .co-step[data-state=current] { box-shadow: 0 0 0 1.5px var(--color-brand-600), 0 10px 30px -12px rgb(15 23 42 / .25); }
        .co-step { scroll-margin-top: 7.5rem; }
        [data-msum-toggle][aria-expanded=true] .co-chev, [data-sum-toggle][aria-expanded=true] .co-chev { transform: rotate(180deg); }
        .co-qty button:disabled { opacity: .4; }
    </style>
@endsection

@push('scripts')
@if ($referral)@vite('resources/js/store-scan.js')@endif
{{-- بدء إتمام الطلب لأدوات التسويق (TAS-4162)، والمنتجات من window.storeItems التي تملؤها الصفحة --}}
<script>addEventListener('load', () => window.storeTrack?.('begin_checkout', {items: (window.Cart?.lines() || []).map(l => window.storeItem(l.id, l.qty))}));</script>
@include('partials.na-pin-js')
<script>
const CO = (() => {
    const products = {{ Illuminate\Support\Js::from(collect($products)->map(fn ($p) => \Illuminate\Support\Arr::only($p, ['id', 'name', 'pid', 'category', 'group', 'variant', 'thumb', 'price', 'stock', 'digital', 'remote', 'dways', 'dprep', 'pre']))) }};
    products.forEach(p => { window.storeItems[p.id] = {id: p.pid, name: p.name, price: p.price, category: p.category}; }); // أدوات التسويق (TAS-4162)
    const ZONES = {{ Illuminate\Support\Js::from($zones->map->payload()->values()) }};
    const PROMO = 'store.promo.' + @json($store->slug), CART = 'store.cart.' + @json($store->slug), LEFT = 'store.left.' + @json($store->slug), PAY_ERROR = @json(session('pay_error')), ME = 'store.me', LOGGED = @json((bool) $customer), ME_EMAIL = @json($customer?->email ?? \App\Services\CustomerAccounts::current()?->email ?? ''), BALANCE = @json((float) ($balance ?? 0)), GUIDED = @json($guided);
    const $ = id => document.getElementById(id), money = v => (+v).toLocaleString('en', {minimumFractionDigits: 2, maximumFractionDigits: 2});
    const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'})[c]);
    const csrf = () => document.querySelector('meta[name=csrf-token]').content;
    let quote = null, timer = null, promo = sessionStorage.getItem(PROMO) || null, pk = null;
    const pickup = $('pickupRow') ? Pickup.bind($('pickupRow'), {list: [], need: {}, hint: __('التوفر لكل منتجات سلتك بكمياتها')}) : null;
    if ($('c-code') && promo) $('c-code').value = promo;
    const cart = () => Cart.read();
    // السلة كلها منتجات رقمية (TAS-2775) أو خدمات تُنفَّذ عن بُعد: لا استلام ولا توصيل، والتسليم بعد الدفع في صفحة الطلب
    const DIGITAL = (() => { const rows = Cart.lines(); return rows.length > 0 && rows.every(r => products.find(p => p.id === r.id)?.remote); })();
    const SERVICES = DIGITAL && Cart.lines().some(r => !products.find(p => p.id === r.id)?.digital);
    // طرق استلام المنتجات الرقمية التي يتيحها المتجر لمنتجات السلة (BUG-5113): يختار العميل منها، والصفحة دائمًا
    const DWAYS = DIGITAL && !SERVICES ? ['page', 'email', 'whatsapp'].filter(w => w === 'page' || Cart.lines().some(r => products.find(p => p.id === r.id)?.dways?.includes(w))) : [];
    const DPICK = DWAYS.length > 1;
    // العميل الذي ليس له بريد يكتبه إجباريًا للمنتجات الرقمية، ويُحفظ في حسابه (طلب حسن، BUG-5113)
    const NEED_MAIL = DIGITAL && !SERVICES && !ME_EMAIL;
    const DPREP = DIGITAL && !SERVICES && Cart.lines().some(r => products.find(p => p.id === r.id)?.dprep);
    // الهدية من صفحة المنتج، والشراء المباشر بـ Apple Pay يختار البطاقة وApple Pay هنا
    const APPLE = sessionStorage.getItem('store.applepay.' + @json($store->slug)) === '1';
    let GIFT = Cart.gift();
    const GIFTING = @json($gifting);
    const giftOn = () => !!GIFT && !$('giftBox').classList.contains('hidden');
    if (GIFT && $('giftBox')) {
        $('giftBox').classList.remove('hidden'); $('g-name').value = GIFT.name || ''; $('g-phone').value = GIFT.phone || ''; $('g-msg').value = GIFT.message || ''; $('g-hide').checked = !!GIFT.hide_price;
        $('g-name').required = true;
    }
    $('giftOff') && ($('giftOff').onclick = () => { Cart.gift(null); GIFT = null; $('giftBox').classList.add('hidden'); $('g-name').required = false; $('giftOn')?.classList.remove('hidden'); steps(); });
    // محل الهدايا (TAS-2934): الهدية تُطلب من صفحة الدفع أيضًا، والمناسبة تختار قالب بطاقتها
    if (GIFTING && $('giftOn')) {
        $('giftOn').classList.toggle('hidden', !!GIFT);
        $('giftOn').onclick = () => { GIFT = {}; $('giftBox').classList.remove('hidden'); $('g-name').required = true; $('giftOn').classList.add('hidden'); $('g-name').focus(); steps(); };
        $('g-occ')?.addEventListener('change', e => { const c = e.target.selectedOptions[0]?.dataset.card; const r = c && document.querySelector(`[name=g-card][value="${c}"]`); if (r) r.checked = true; });
        if (GIFT?.occasion && $('g-occ')) { $('g-occ').value = GIFT.occasion; $('g-occ').dispatchEvent(new Event('change')); }
        const occ = sessionStorage.getItem('store.occ.' + @json($store->slug));
        if (occ && $('g-occ') && !$('g-occ').value) { $('g-occ').value = occ; $('g-occ').dispatchEvent(new Event('change')); }
        $('g-anon')?.addEventListener('change', e => { $('g-from').disabled = e.target.checked; });
    }
    // يوم التسليم ونافذته: الأيام بأسمائها (اليوم، غدًا، ثم اسم اليوم والتاريخ)
    let slot = {date: null, window: null};
    if (GIFTING && $('slotBox')) {
        const loc = document.documentElement.lang === 'en' ? 'en-GB' : 'ar-SA-u-nu-latn-ca-gregory';
        const dayName = d => { const t = new Date(GIFTING.today + 'T00:00:00'), x = new Date(d + 'T00:00:00'), diff = Math.round((x - t) / 864e5);
            return diff === 0 ? __('اليوم') : diff === 1 ? __('غدًا') : new Intl.DateTimeFormat(loc, {weekday: 'long'}).format(x); };
        const dayDate = d => new Intl.DateTimeFormat(loc, {day: 'numeric', month: 'short'}).format(new Date(d + 'T00:00:00'));
        const chip = 'shrink-0 rounded-xl border px-3 py-2 text-center text-sm transition';
        const drawWins = () => {
            const day = GIFTING.calendar.find(d => d.date === slot.date);
            $('slotWins').innerHTML = (day?.windows || []).map(w => `<button type="button" role="radio" aria-checked="${slot.window === w.key}" data-win="${w.key}" ${w.ok ? '' : 'disabled'} class="${chip} ${slot.window === w.key ? 'border-slate-900 bg-slate-900 text-white dark:border-white dark:bg-white dark:text-slate-900' : 'border-slate-200 dark:border-slate-700'} ${w.ok ? 'hover:border-slate-500' : 'cursor-not-allowed opacity-40 line-through'}"><bdi>${esc(w.label)}</bdi>${w.ok && w.left !== null && w.left <= 3 ? `<span class="block text-[11px] opacity-70">${__('متبقٍ :n').replace(':n', w.left)}</span>` : (!w.ok && w.left === 0 ? `<span class="block text-[11px]">${__('مكتمل')}</span>` : '')}</button>`).join('');
        };
        const drawDays = () => {
            $('slotDays').innerHTML = GIFTING.calendar.map(d => `<button type="button" role="radio" aria-checked="${slot.date === d.date}" data-day="${d.date}" class="${chip} min-w-[5.5rem] ${slot.date === d.date ? 'border-slate-900 bg-slate-900 text-white dark:border-white dark:bg-white dark:text-slate-900' : 'border-slate-200 hover:border-slate-500 dark:border-slate-700'}"><b class="block">${esc(dayName(d.date))}</b><span class="text-xs opacity-75">${esc(dayDate(d.date))}</span></button>`).join('');
            drawWins();
        };
        $('slotDays').addEventListener('click', e => { const b = e.target.closest('[data-day]'); if (!b) return; slot = {date: b.dataset.day, window: null}; const first = GIFTING.calendar.find(d => d.date === slot.date)?.windows.find(w => w.ok); if (first) slot.window = first.key; drawDays(); steps(); });
        $('slotWins').addEventListener('click', e => { const b = e.target.closest('[data-win]'); if (!b || b.disabled) return; slot.window = b.dataset.win; drawWins(); steps(); });
        drawDays();
    }
    const slotLabel = () => { const d = GIFTING?.calendar.find(x => x.date === slot.date), w = d?.windows.find(x => x.key === slot.window); return w ? `${document.querySelector(`[data-day="${slot.date}"] b`)?.textContent || slot.date} · ${w.label}` : ''; };
    if (APPLE) { const card = document.querySelector('[name=payment][value=card]'); if (card) card.checked = true; }
    const fulfilment = () => DIGITAL ? 'digital' : (document.querySelector('[name=fulfilment]:checked')?.value || 'pickup');
    if (DIGITAL) {
        const body = document.querySelector('[data-step=fulfilment] [data-step-body]');
        // TAS-3561 وBUG-5113: الطرق التي تعمل فعلًا لمنتجات السلة (البريد إن ربطه المتجر، وواتساب إن اختاره)، ويختار العميل منها
        const wayLabel = {page: __('صفحة الطلب فقط'), email: __('البريد الإلكتروني'), whatsapp: __('واتساب')};
        const wayHint = {page: __('تحمّلها من صفحة الطلب ومن «مشترياتي الرقمية».'), email: DPREP ? __('نرسلها إلى بريدك حين تُسلَّم، وتبقى في صفحة الطلب.') : __('نرسلها إلى بريدك فور تأكيد الدفع، وتبقى في صفحة الطلب.'), whatsapp: __('يرسلها المتجر إلى واتساب على رقم جوالك، وتبقى في صفحة الطلب.')};
        const radio = w => `<label class="flex cursor-pointer items-start gap-3 rounded-xl border border-slate-200 p-3 has-[:checked]:border-slate-900 dark:border-slate-700 dark:has-[:checked]:border-white" data-dway="${w}">
                <input type="radio" name="digital_send" value="${w}" class="mt-1" ${w === 'email' && ME_EMAIL ? 'checked' : ''}><span class="min-w-0 flex-1"><b class="block text-sm">${wayLabel[w]}</b><span class="block text-xs text-slate-500">${wayHint[w]}</span>
                ${w === 'email' && !NEED_MAIL ? `<input type="email" name="digital_email" id="c-dmail" class="input mt-2 hidden" dir="ltr" maxlength="150" autocomplete="email" placeholder="name@example.com" aria-label="${__('البريد الإلكتروني')}" value="${esc(ME_EMAIL)}">` : ''}</span></label>`;
        const mailBox = NEED_MAIL ? `<div class="mt-3" data-digital-mail><label for="c-dmail" class="label">${__('بريدك الإلكتروني')}</label>
                <input type="email" name="digital_email" id="c-dmail" class="input" dir="ltr" maxlength="150" autocomplete="email" placeholder="name@example.com">
                <span class="mt-1 block text-xs text-slate-500" data-dmail-hint></span></div>` : '';
        // زر «متابعة» داخل جسم الخطوة: يُعاد بعد كتابة محتوى التسليم الرقمي، وإلا علق العميل عند هذه الخطوة
        const foot = body.querySelector('[data-step-foot]');
        body.innerHTML = SERVICES ? `<p class="text-sm text-slate-600 dark:text-slate-300" data-digital-note>${__('طلبك خدمات تُنفَّذ عن بُعد بلا استلام ولا توصيل: يتابعه المتجر معك بعد تأكيد الدفع، ويسلّمك العمل في صفحة الطلب.')}</p>`
            : DPICK ? `<p class="mb-3 text-sm text-slate-600 dark:text-slate-300" data-digital-note>${DPREP ? __('سلتك منتجات رقمية بلا شحن، يجهّز المتجر بعضها بعد طلبك ثم يسلّمها. كيف تريد أن تصلك؟') : __('سلتك منتجات رقمية بلا شحن: تصلك فور تأكيد الدفع. كيف تريد أن تصلك؟')}</p><div class="grid gap-2" data-digital-ways>${DWAYS.map(radio).join('')}</div>${mailBox}`
            : `<p class="text-sm text-slate-600 dark:text-slate-300" data-digital-note>${DPREP ? __('سلتك منتجات رقمية يجهّز المتجر بعضها بعد طلبك، ثم تصلك في صفحة الطلب وفي «مشترياتي الرقمية»') : __('سلتك منتجات رقمية: تصلك بعد تأكيد الدفع في صفحة الطلب وفي «مشترياتي الرقمية»')}.</p>${NEED_MAIL ? mailBox + '<input type="hidden" name="digital_send" value="page">' : ''}`;
        // سياسة استرجاع المنتجات الرقمية في السلة (TAS-3960): نص واحد إن اتفقت، وإلا لكل منتج سطره
        const dRef = SERVICES ? [] : Cart.lines().map(r => products.find(p => p.id === r.id)).filter(p => p?.drefund);
        const dRefTexts = [...new Set(dRef.map(p => p.drefund))];
        if (dRefTexts.length) body.insertAdjacentHTML('beforeend', `<div class="mt-3 rounded-xl bg-slate-50 p-3 text-xs leading-5 text-slate-600 dark:bg-slate-800/60 dark:text-slate-300" data-digital-refund><b class="block">${__('الاسترجاع')}</b>${dRefTexts.length === 1 ? esc(dRefTexts[0]) : dRef.filter((p, i, a) => a.findIndex(q => q.id === p.id) === i).map(p => `<span class="block">${esc(p.name)}: ${esc(p.drefund)}</span>`).join('')}</div>`);
        if (foot) { foot.querySelector('[data-step-next]').textContent = __('متابعة'); body.append(foot); }
        const syncWay = () => { const m = $('c-dmail'), on = document.querySelector('[name=digital_send]:checked')?.value === 'email'; if (m && !NEED_MAIL) { m.classList.toggle('hidden', !on); m.required = on; m.disabled = !on; } if (m && NEED_MAIL) { m.required = on; const h = body.querySelector('[data-dmail-hint]'); if (h) h.textContent = on ? __('نرسل إليه مشترياتك، ويُحفظ في حسابك لتصلك عليه فواتيرك.') : __('اختياري: يُحفظ في حسابك لتصلك عليه فواتيرك ومشترياتك.'); } };
        body.querySelectorAll('[name=digital_send]').forEach(r => r.addEventListener('change', () => { syncWay(); if (r.value === 'email' && r.checked) $('c-dmail')?.focus(); }));
        syncWay();
        const title = SERVICES ? __('التسليم عن بُعد') : __('التسليم الرقمي');
        document.querySelector('[data-step=fulfilment] .co-step-title').lastChild.textContent = title;
        const pt = document.querySelector('[data-progress=fulfilment] [data-progress-title]'); if (pt) pt.textContent = title;
        document.querySelector('[data-step=fulfilment] .co-step-sub')?.remove();
        // لا استلام للسلة الرقمية، فلا دفع عند الاستلام. ولسلة المنتجات الرقمية حتى لو لم تبقَ طريقة غيره (BUG-5129)، أما الخدمات عن بُعد فيبقى لها إن كان وحده
        const cod = document.querySelector('[name=payment][value=on_delivery]'), other = document.querySelector('[name=payment]:not([value=on_delivery])');
        if (cod && (other || !SERVICES)) { cod.closest('label')?.classList.add('hidden'); cod.checked = false; cod.disabled = true; }
        if (other && !document.querySelector('[name=payment]:checked')) other.checked = true;
        if (!other && !SERVICES) document.querySelector('[data-pay-options]')?.insertAdjacentHTML('beforeend', `<p class="rounded-xl bg-slate-50 p-3 text-sm text-slate-700 dark:bg-slate-800/60 dark:text-slate-200" data-digital-nopay>${__('المنتجات الرقمية تُدفع إلكترونيًا، ولا تتوفر الآن طريقة دفع إلكترونية في هذا المتجر.')}</p>`);
    }
    const DIGITAL_NOPAY = DIGITAL && !SERVICES && !document.querySelector('[name=payment]:not([value=on_delivery])');
    // الشراء المسبق (TAS-2878): الدفع الكامل أو العربون يحتاج دفعًا إلكترونيًا، والطلب يُجهَّز عند وصول المنتج
    const PRE = (() => {
        const list = Cart.lines().map(r => products.find(p => p.id === r.id)?.pre).filter(Boolean);
        if (!list.length) return null;
        const last = list.filter(p => p.eta).sort((a, b) => a.eta < b.eta ? -1 : 1).pop();
        return {pay: list.some(p => p.pay === 'full') ? 'full' : list.some(p => p.pay === 'deposit') ? 'deposit' : 'later', eta_label: last?.eta_label || null};
    })();
    if (PRE) {
        if (PRE.pay !== 'later') {
            const cod = document.querySelector('[name=payment][value=on_delivery]'), other = document.querySelector('[name=payment]:not([value=on_delivery])');
            if (cod && other) { cod.closest('label')?.classList.add('hidden'); if (cod.checked) other.checked = true; }
        }
        const pay = {full: __('يُدفع الطلب كاملًا الآن.'), deposit: __('تدفع الآن عربون المنتجات المطلوبة مسبقًا، والباقي عند الاستلام.'), later: __('تدفع عند الاستلام.')}[PRE.pay];
        $('preNote').innerHTML = `<b>${__('طلب مسبق')}</b><span class="mt-1 block text-slate-600 dark:text-slate-300">${PRE.eta_label ? __('الوصول المتوقع :date، ونجهّز طلبك كاملًا فور وصوله.').replace(':date', PRE.eta_label) : __('نجهّز طلبك كاملًا فور وصول المنتج.')} ${pay}</span>`;
        $('preNote').classList.remove('hidden');
    }
    const carrier = () => fulfilment() === 'delivery' ? (document.querySelector('[name=carrier_id]:checked')?.value || '') : '';
    // الشركة الفعلية المختارة من الأسعار (رقم الخيار)
    const courier = () => carrier() ? (document.querySelector('[name=carrier_id]:checked')?.dataset.courier || '') : '';
    let courierPick = {{ Illuminate\Support\Js::from($last?->courier_id) }};
    function liveCarriers() {
        Object.entries(quote?.couriers || {}).forEach(([cid, q]) => {
            const box = document.querySelector(`[data-live="${cid}"]`); if (!box) return;
            const sig = JSON.stringify(q); if (box.dataset.sig === sig) return; box.dataset.sig = sig;
            const cur = document.querySelector('[name=carrier_id]:checked')?.dataset.courier || courierPick;
            if (!q.options.length) { box.innerHTML = `<p class="rounded-xl border border-dashed border-slate-300 p-3 text-sm text-slate-500 dark:border-slate-700" data-live-msg>${esc(q.error || __('أضف عنوان التوصيل لعرض شركات الشحن وأسعارها.'))}</p>`; return; }
            box.innerHTML = q.options.map(o => `<label class="ff co-option co-carrier flex cursor-pointer items-center gap-3 rounded-xl border p-3 text-sm"><input type="radio" name="carrier_id" value="${esc(cid)}" data-courier="${esc(o.id)}" class="sr-only" ${o.id === cur ? 'checked' : ''}><span class="co-radio" aria-hidden="true"></span>
                <span class="co-carrier-logo group relative grid h-9 w-[5.4rem] shrink-0 place-items-center overflow-hidden rounded-lg bg-slate-100 px-1 has-[img]:bg-transparent text-center text-[11px] font-extrabold leading-tight dark:bg-slate-800 dark:has-[img]:bg-transparent" dir="auto"><span class="text-xs uppercase text-slate-500 group-has-[img]:invisible" aria-hidden="true">${esc([...o.name].slice(0, 2).join(''))}</span>${o.logo ? `<img src="${esc(o.logo)}" alt="" class="absolute inset-0 h-full w-full object-contain" loading="lazy" referrerpolicy="no-referrer" onerror="this.remove()">` : ''}</span>
                <span class="min-w-0 flex-1"><b class="block" data-carrier-name>${esc(o.name)}</b><span class="text-xs text-slate-500">${o.locker ? esc(__('استلام من خزانة أو نقطة قريبة')) + (o.eta ? ' · ' + esc(o.eta) : '') : (o.eta ? esc(__('التوصيل خلال :eta').replace(':eta', o.eta)) : esc(__('شحن إلى عنوانك')))}</span></span>
                <span class="co-price text-end text-sm font-semibold tabular-nums">${o.fee > 0 ? money(o.fee) + ' ' + esc(CUR) : `<span class="rounded-md bg-emerald-600 px-2 py-0.5 text-xs text-white">${__('مجاني')}</span>`}</span></label>`).join('');
            box.querySelectorAll('input').forEach(r => r.addEventListener('change', () => { courierPick = r.dataset.courier; syncFulfilment(); refresh(); }));
            // بلا اختيار سابق ولا مندوب للمتجر: الأرخص مختار
            if (!document.querySelector('[name=carrier_id]:checked') && !document.querySelector('[name=carrier_id][value=""]')) { const first = box.querySelector('input'); first.checked = true; courierPick = first.dataset.courier; syncFulfilment(); refresh(); }
        });
    }

    // أسطر الملخص: الصورة والاسم والخيارات، وتعديل الكمية أو الحذف
    function lineHtml(r, p, l) {
        const max = p.stock === null ? null : p.stock - Cart.ofProduct(cart(), r.id) + r.qty;
        return `<div class="co-line flex gap-3 py-3 text-sm" data-line="${esc(r.key)}">${p.thumb ? `<img src="${esc(p.thumb)}" alt="" class="co-line-img h-14 w-14 shrink-0 rounded-lg bg-white object-contain ring-1 ring-slate-200 dark:ring-slate-700">` : `<span class="co-line-img h-14 w-14 shrink-0 rounded-lg bg-slate-100 dark:bg-slate-800"></span>`}
            <div class="min-w-0 flex-1"><div class="line-clamp-2 font-medium leading-5">${esc(p.group || p.name)}</div>${p.variant ? `<div class="text-xs text-slate-500">${esc(p.variant)}</div>` : ''}${r.label ? `<div class="truncate text-xs text-slate-500">+ ${esc(r.label)}</div>` : ''}${r.note ? `<div class="truncate text-xs text-slate-500">${__('ملاحظتك:')} ${esc(r.note)}</div>` : ''}${l?.promo ? `<div class="text-xs text-emerald-700 dark:text-emerald-400"><bdi>${esc(l.promo)}</bdi></div>` : ''}${l?.next && (max === null || r.qty + l.next.add <= max) ? `<button type="button" class="mt-0.5 text-start text-xs font-semibold text-accent-600 underline-offset-2 hover:underline" data-qty="${l.next.add}" data-line-deal>${Cart.dealText(l.next)}</button>` : ''}${+l?.gift > 0 ? `<div class="text-xs font-semibold text-emerald-700 dark:text-emerald-400" data-line-gift>🎁 ${esc(__('+ :n هدية مجانًا').replace(':n', l.gift))}</div>` : ''}${p.pre ? `<div class="text-xs font-medium text-slate-600 dark:text-slate-300" data-line-pre>${esc(p.pre.eta_label ? __('طلب مسبق · الوصول المتوقع :date').replace(':date', p.pre.eta_label) : __('طلب مسبق'))}</div>` : ''}
                <div class="mt-1.5 flex items-center justify-between gap-2"><span class="co-qty inline-flex items-center rounded-lg border border-slate-200 dark:border-slate-700"><button type="button" class="grid h-7 w-7 place-items-center" data-qty="-1" aria-label="${__('إنقاص')}">−</button><span class="min-w-6 text-center text-xs font-semibold tabular-nums">${r.qty}</span><button type="button" class="grid h-7 w-7 place-items-center" data-qty="1" aria-label="${__('زيادة')}" ${max !== null && r.qty >= max ? 'disabled' : ''}>+</button></span>
                <button type="button" class="text-xs text-slate-500 underline hover:text-rose-600" data-remove>${__('حذف')}</button>
                <b class="ms-auto tabular-nums">${money(l ? l.total : (p.price + r.plus) * r.qty)}</b></div></div></div>`;
    }
    function render() {
        const c = cart(), rows = Cart.lines().filter(r => products.some(p => p.id === r.id)), ids = rows.map(r => r.key);
        const html = rows.map(r => lineHtml(r, products.find(x => x.id === r.id), quote?.lines.find(x => x.key === r.key))).join('');
        document.querySelectorAll('[data-lines]').forEach(el => el.innerHTML = html);
        const pieces = rows.reduce((s, r) => s + r.qty, 0);
        document.querySelectorAll('[data-count-label]').forEach(el => el.textContent = pieces ? __('عدد القطع: :n').replace(':n', pieces) : '');
        const thumbs = rows.slice(0, 4).map(r => products.find(p => p.id === r.id)).map(p => p.thumb ? `<img src="${esc(p.thumb)}" alt="" class="h-8 w-8 rounded-full bg-white object-contain ring-2 ring-white dark:ring-slate-900">` : '').join('') + (rows.length > 4 ? `<span class="grid h-8 w-8 place-items-center rounded-full bg-slate-100 text-[11px] font-bold ring-2 ring-white dark:bg-slate-800 dark:ring-slate-900">+${rows.length - 4}</span>` : '');
        document.querySelectorAll('[data-thumbs]').forEach(el => el.innerHTML = thumbs);
        $('noLines').classList.toggle('hidden', ids.length > 0);
        const local = rows.reduce((s, r) => s + (products.find(p => p.id === r.id).price + r.plus) * r.qty, 0);
        const sub = quote ? quote.subtotal : local, total = quote ? quote.total : local, save = quote ? quote.lines.reduce((s, l) => s + (+l.saving || 0), 0) : 0;
        $('tSub').textContent = money(sub + save); $('tTotal').textContent = money(total);
        const now = quote?.preorder?.pay_now ?? null;
        $('tNowRow').classList.toggle('hidden', now === null); $('tNowRow').classList.toggle('flex', now !== null);
        $('tLaterRow').classList.toggle('hidden', now === null); $('tLaterRow').classList.toggle('flex', now !== null);
        if (now !== null) { $('tNow').textContent = money(now); $('tLater').textContent = money(total - now); }
        document.querySelectorAll('[data-total-copy]').forEach(el => el.textContent = money(total));
        // الرصيد المدفوع مسبقًا: يُطرح من الإجمالي، وإن غطّاه كله تختفي طرق الدفع
        const used = $('useBalance')?.checked ? Math.min(BALANCE, total) : 0, all = used > 0 && used + 0.004 >= total;
        $('tBalRow').classList.toggle('hidden', !(used > 0)); $('tBalRow').classList.toggle('flex', used > 0); $('tBal').textContent = '−' + money(used);
        $('tRestRow').classList.toggle('hidden', !(used > 0) || all); $('tRestRow').classList.toggle('flex', used > 0 && !all); $('tRest').textContent = money(total - used);
        document.querySelector('[data-pay-options]')?.classList.toggle('hidden', all); $('balanceAll')?.classList.toggle('hidden', !all);
        const vat = +(quote?.vat || 0); $('tVat').textContent = money(vat); $('tVatRow').classList.toggle('hidden', !(vat > 0)); $('tVatRow').classList.toggle('flex', vat > 0);
        // الأقساط على ما يُدفع الآن إلكترونيًا: العربون إن وُجد، وإلا الإجمالي بعد الرصيد (BUG-4374)
        const due = now !== null ? now : total - used;
        document.querySelectorAll('[data-inst]').forEach(el => el.textContent = due > 0 ? '· ' + __('الدفعة') + ' ' + money(due / +el.dataset.inst) + ' ' + window.CUR : '');
        // تابي وتمارا غير المتاحتين لهذا الجوال (فحص الأهلية)، وأي طريقة خارج حدود المبلغ التي ضبطها التاجر (TAS-3393):
        // معطّلة بسببها، والمختارة منها تنتقل إلى أول طريقة متاحة
        document.querySelectorAll('[data-pay-options] [data-pay]').forEach(lb => {
            const why = quote?.bnpl_off?.[lb.dataset.pay] || quote?.pay_off?.[lb.dataset.pay] || '', input = lb.querySelector('input');
            let note = lb.querySelector('[data-off-note]');
            if (!note) { note = document.createElement('span'); note.className = 'hidden w-full text-xs text-slate-600 dark:text-slate-300'; note.dataset.offNote = ''; lb.classList.add('flex-wrap'); lb.append(note); }
            input.disabled = !!why; lb.classList.toggle('opacity-60', !!why); lb.classList.toggle('cursor-not-allowed', !!why); lb.classList.toggle('cursor-pointer', !why);
            note.textContent = why; note.classList.toggle('hidden', !why);
            if (why && input.checked) { const alt = [...document.querySelectorAll('[name=payment]')].find(i => !i.disabled); if (alt) { alt.checked = true; alt.dispatchEvent(new Event('change', {bubbles: true})); } }
        });
        // ودجت تمارا بمبلغ ما يُدفع الآن
        const tmAmt = (+(now ?? total)).toFixed(2);
        document.querySelectorAll('[data-tamara-slot]').forEach(s => {
            let w = s.querySelector('tamara-widget');
            if (!w) { w = document.createElement('tamara-widget'); w.setAttribute('type', 'tamara-summary'); w.setAttribute('inline-type', '3'); s.append(w); }
            if (w.getAttribute('amount') !== tmAmt) { w.setAttribute('amount', tmAmt); window.TamaraWidgetV2?.refresh?.(); }
        });
        document.querySelectorAll('[data-tabby]').forEach(w => w.dataset.price = tmAmt); window.tabbyRender?.();
        $('tSave').textContent = '−' + money(save); $('tSaveRow').classList.toggle('hidden', !(save > 0)); $('tSaveRow').classList.toggle('flex', save > 0);
        const del = fulfilment() === 'delivery', needZone = del && !!quote?.zone_required;
        // فرع الاستلام وتغطيته لأصناف السلة المخزنية
        if (pickup && !DIGITAL) {
            $('pickBox').classList.toggle('hidden', del || !quote?.pickup?.length);
            const pre = quote?.preorder?.items ? (quote.preorder.eta_label || true) : null;
            if ($('pickSub')) $('pickSub').textContent = pre ? (pre === true ? __('بعد وصول المنتج') : __('بعد وصول المنتج (المتوقع :date)').replace(':date', pre)) : $('pickSub').dataset.prep;
            if (quote) pk = pickup.update({pre, list: quote.pickup || [], need: Object.fromEntries(rows.filter(r => products.find(p => p.id === r.id).stock !== null).map(r => [r.id, Cart.ofProduct(c, r.id)]))});
        }
        $('tDelRow').classList.toggle('hidden', !del); $('tDelRow').classList.toggle('flex', del);
        $('tDel').textContent = needZone ? __('اختر المنطقة') : quote && quote.delivery > 0 ? money(quote.delivery) : __('مجاني');
        // سعر كل شركة شحن: المجاني يظهر بجانب السعر الأصلي مشطوبًا
        liveCarriers();
        // مدن تغطية الشركة (TAS-3388): لا تظهر لعنوان خارجها
        const city = String(addrs.find(x => x.id === pick)?.city || '').replace(/[أإآ]/g, 'ا').replace(/ة/g, 'ه').toLowerCase().replace(/^(ال|al[ -]?)/, '').replace(/[^\p{L}\p{N}]+/gu, '');
        (quote?.carriers || []).forEach(c => {
            const r = document.querySelector(`[name=carrier_id][value="${c.id}"]:not([data-courier])`), lb = r?.closest('label');
            if (!lb) return;
            const norm = x => String(x).replace(/[أإآ]/g, 'ا').replace(/ة/g, 'ه').toLowerCase().replace(/^(ال|al[ -]?)/, '').replace(/[^\p{L}\p{N}]+/gu, '');
            // ومناطق التوصيل التي اختارت شركات أخرى (TAS-3723)
            const out = !!city && ((c.cities?.length > 0 && !c.cities.some(x => norm(x) === city)) || (c.except || []).some(x => norm(x) === city));
            lb.hidden = out; if (out && r.checked) { r.checked = false; syncFulfilment(); }
        });
        (quote?.carriers || []).forEach(c => { const el = document.querySelector(`[data-fee="${c.id}"]`); if (el) el.innerHTML = c.fee > 0 ? money(c.fee) + ' ' + esc(CUR) : (c.base > 0 ? `<s class="me-1 text-xs font-normal text-slate-400">${money(c.base)}</s>` : '') + `<span class="rounded-md bg-emerald-600 px-2 py-0.5 text-xs text-white">${__('مجاني')}</span>`; });
        const hints = [];
        if (quote && quote.min_order > sub) hints.push(__('أقل طلب :min — أضف :amount').replace(':min', money(quote.min_order) + ' ' + CUR).replace(':amount', money(quote.min_order - sub)));
        if (del && quote?.free_over && quote.delivery > 0) hints.push(__('أضف :amount والتوصيل مجاني').replace(':amount', money(quote.free_over - sub)));
        if (quote?.preorder?.error) hints.push(quote.preorder.error);
        if (DIGITAL_NOPAY && !all) hints.push(__('المنتجات الرقمية تُدفع إلكترونيًا، ولا تتوفر الآن طريقة دفع إلكترونية في هذا المتجر.'));
        $('tHint').textContent = hints.join(' · '); $('tHint').classList.toggle('hidden', !hints.length);
        blocked = !ids.length || !!(quote && quote.min_order > sub) || needZone || !!quote?.preorder?.error || (DIGITAL_NOPAY && !all);
        const m = $('codeMsg'), cm = quote?.code;
        if (m) { m.classList.toggle('hidden', !cm); if (cm) { m.textContent = cm.message; m.className = 'mt-1 text-xs ' + (cm.ok ? 'text-emerald-700 dark:text-emerald-400' : 'text-rose-600'); } }
        document.querySelectorAll('[data-code-applied]').forEach(el => el.textContent = cm?.ok ? promo : '');
        steps();
    }
    let blocked = true;
    function refresh() {
        clearTimeout(timer); render();
        const c = cart();
        if (!Object.keys(c).length) return;
        timer = setTimeout(async () => {
            const res = await fetch({{ Illuminate\Support\Js::from(route('store.quote', $store->slug, false)) }}, {method: 'POST', headers: {'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf()},
                body: JSON.stringify({fulfilment: fulfilment(), zone_id: $('c-zone')?.value || null, carrier_id: carrier() || null, courier_id: courier() || null, city: addrs.find(x => x.id === pick)?.city || null,
                    payment: document.querySelector('[name=payment]:checked')?.value || null, promo_code: promo, phone: LOGGED ? null : (phoneVal($('c-phone')) || null), items: Cart.items()})}).catch(() => null);
            if (res?.ok) { quote = await res.json(); render(); }
        }, 200);
    }
    $('useBalance')?.addEventListener('change', render);
    $('c-phone')?.addEventListener('change', refresh); // أهلية تابي وتمارا تتبع جوال العميل
    function syncFulfilment() {
        const del = fulfilment() === 'delivery';
        $('addrBox')?.classList.toggle('hidden', !del);
        const ship = !!carrier();
        if ($('shipBox')) $('shipBox').classList.toggle('hidden', !del);
        if ($('zoneBox')) { $('zoneBox').classList.toggle('hidden', !del || ship); $('c-zone').required = del && !ship; }
    }
    // تعديل الكمية والحذف من الملخص
    document.addEventListener('click', e => {
        const line = e.target.closest('[data-line]'); if (!line) return;
        const key = line.dataset.line, r = Cart.lines().find(x => x.key === key); if (!r) return;
        const q = e.target.closest('[data-qty]'), rm = e.target.closest('[data-remove]');
        if (!q && !rm) return;
        const p = products.find(x => x.id === r.id), next = rm ? 0 : r.qty + +q.dataset.qty;
        if (p?.stock !== null && next > r.qty && Cart.ofProduct(cart(), r.id) + 1 > p.stock) { Cart.toast(__('المتوفر :n فقط').replace(':n', p.stock)); return; }
        Cart.set(key, next); refresh();
    });

    // دفتر العناوين: العميل المسجّل من حسابه، والضيف عنوان واحد محفوظ على جهازه
    let addrs = {{ Illuminate\Support\Js::from($addresses) }}, pick = null;
    if (!LOGGED) { try { const g = JSON.parse(localStorage.getItem(ME) || '{}').addr; if (g?.city) addrs = [g]; } catch {} }
    pick = (addrs.find(a => a.is_default) || addrs[0])?.id ?? null;
    function renderAddrs() {
        if (!$('addrList')) return;
        $('addrList').innerHTML = addrs.map(a => `<label class="ff co-option flex cursor-pointer gap-3 rounded-xl border p-3 text-sm" data-addr="${esc(a.id)}"><input type="radio" name="address_pick" value="${esc(a.id)}" class="sr-only" ${a.id === pick ? 'checked' : ''}><span class="co-radio mt-0.5" aria-hidden="true"></span>
            <span class="min-w-0 flex-1"><span class="flex items-center gap-2"><b>${esc(a.label)}</b>${a.is_default ? `<span class="rounded-full bg-slate-100 px-2 text-[11px] text-slate-600 dark:bg-slate-800 dark:text-slate-300">${__('الافتراضي')}</span>` : ''}</span>
            ${a.short_address ? `<span class="block font-mono text-xs font-semibold text-sky-700 dark:text-sky-400" dir="ltr">${esc(a.short_address)}</span>` : ''}<span class="mt-0.5 line-clamp-2 block text-xs text-slate-500">${naPin()} ${esc(a.line)}</span></span>
            <button type="button" class="self-start text-xs text-slate-500 underline" data-edit="${esc(a.id)}">${__('تعديل')}</button></label>`).join('');
        $('addrList').classList.toggle('hidden', !addrs.length); $('addrEmpty').classList.toggle('hidden', addrs.length > 0); $('addrAdd').classList.toggle('hidden', !addrs.length || !LOGGED);
        $('addrList').querySelectorAll('[name=address_pick]').forEach(r => r.addEventListener('change', () => { pick = r.value; autoZone(); steps(); }));
        $('addrList').querySelectorAll('[data-edit]').forEach(b => b.addEventListener('click', e => { e.preventDefault(); AddrDlg.open(addrs.find(a => a.id === b.dataset.edit), saved); }));
    }
    function saved(a, list) {
        addrs = list || [a]; pick = a.id;
        if (!LOGGED) { try { localStorage.setItem(ME, JSON.stringify({...JSON.parse(localStorage.getItem(ME) || '{}'), addr: a})); } catch {} }
        renderAddrs(); autoZone(); $('err').classList.add('hidden'); steps();
    }
    // منطقة التوصيل حسب العنوان المختار: المنطقة التي تذكر الحي أو المدينة في اسمها أو أحيائها
    function autoZone() {
        if (document.querySelector('[data-live]')) refresh(); // أسعار شركات الشحن لمدينة العنوان
        const a = addrs.find(x => x.id === pick), sel = $('c-zone');
        if (!a || !sel) return;
        const norm = t => String(t || '').replace(/^حي\s+/, '').replace(/[أإآ]/g, 'ا').replace(/ة/g, 'ه').trim().toLowerCase();
        const keys = [a.district, a.city].map(norm).filter(Boolean);
        // الحي في أحياء المنطقة أولًا، ثم المدينة في مدنها (TAS-3388)، ثم الاسم كما كان
        const nc = t => norm(t).replace(/^(ال|al[ -]?)/, '').replace(/[^\p{L}\p{N}]+/gu, '');
        const z = (a.district && ZONES.find(z => norm(z.areas || '').includes(norm(a.district)) && (!z.cities?.length || z.cities.some(c => nc(c) === nc(a.city)))))
            || ZONES.find(z => z.cities?.some(c => nc(c) === nc(a.city)))
            || keys.map(k => ZONES.find(z => norm(z.name + ' ' + (z.areas || '')).includes(k))).find(Boolean);
        if (z && +sel.value !== z.id) { sel.value = z.id; zoneInfo(); refresh(); }
    }
    function zoneInfo() {
        const z = ZONES.find(x => x.id === +$('c-zone')?.value), box = $('zoneInfo');
        if (!box) return;
        const bits = z ? [z.areas, z.eta ? __('التوصيل خلال :n دقيقة بعد التجهيز').replace(':n', z.eta) : '', z.min_order > 0 ? __('أقل طلب :amount').replace(':amount', money(z.min_order) + ' ' + CUR) : '', z.free_over && z.fee > 0 ? __('مجاني فوق :amount').replace(':amount', money(z.free_over) + ' ' + CUR) : ''].filter(Boolean) : [];
        box.textContent = bits.join(' · '); box.classList.toggle('hidden', !bits.length);
    }

    // الخطوات (TAS-2789): «خطوة بعد خطوة» تفتح كل خطوة بعد تأكيد التي قبلها، و«كل الخطوات ظاهرة» تعرضها معًا ويتابع المؤشر اكتمالها
    const ORDER = ['customer', 'fulfilment', 'payment'], sec = k => document.querySelector(`[data-step=${k}]`);
    // معلومات الشحن والدفع لأدوات التسويق (TAS-4162): مرة واحدة لكل منهما في الصفحة
    const mkSent = new Set(), mkStep = ev => {
        if (mkSent.has(ev)) return; mkSent.add(ev);
        const items = Cart.lines().map(l => window.storeItem(l.id, l.qty));
        window.storeTrack?.(ev, ev === 'add_shipping_info' ? {items, shipping_tier: document.querySelector('[name=fulfilment]:checked')?.value || (DIGITAL ? 'digital' : undefined)} : {items, payment_type: document.querySelector('[name=payment]:checked')?.value});
    };
    document.addEventListener('change', e => { if (e.target.matches?.('[name=payment]')) mkStep('add_payment_info'); });
    const confirmed = new Set(LOGGED ? ['customer'] : []);
    // التسليم الرقمي بلا اختيار ولا بريد مطلوب يُتجاوز، وإلا يكمله العميل كأي خطوة
    const DAUTO = DIGITAL && !DPICK && !NEED_MAIL;
    if (DAUTO) confirmed.add('fulfilment');
    const phoneOk = v => String(v || '').replace(/\D/g, '').length >= 7;
    // سبب تعذّر إكمال الخطوة (فارغ = جاهزة)
    function why(k) {
        if (k === 'customer') {
            if (LOGGED) return '';
            if (($('c-name')?.value || '').trim().length < 2) return __('اكتب اسمك.');
            if (!phoneOk($('c-phone')?.value)) return __('اكتب رقم جوالك.');
            return '';
        }
        if (k === 'fulfilment') {
            if (DIGITAL) {
                // البريد إجباري لطريقة «البريد الإلكتروني» وحدها، واختياري لصفحة الطلب وواتساب (طلب حسن 29/12)، وإن كُتب فيجب أن يكون صحيحًا
                const w = DPICK ? document.querySelector('[name=digital_send]:checked')?.value : 'page', mail = ($('c-dmail')?.value || '').trim(), mailOk = /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(mail);
                if (NEED_MAIL && mail && !mailOk) return __('اكتب بريدك الإلكتروني لتصلك عليه مشترياتك.');
                if (!DPICK) return '';
                if (!w) return __('اختر كيف تصلك منتجاتك الرقمية.');
                if (w === 'email' && !mailOk) return __('اكتب بريدك الإلكتروني لتصلك عليه مشترياتك.');
                return '';
            }
            if (!document.querySelector('[name=fulfilment]:checked')) return __('اختر طريقة الاستلام.');
            if (fulfilment() === 'delivery') {
                if (!addrs.find(x => x.id === pick)) return __('أضف عنوان التوصيل.');
                if ($('shipBox') && !document.querySelector('[name=carrier_id]:checked')) return __('اختر طريقة التوصيل.');
                if (quote?.courier_required) return __('اختر شركة الشحن.');
                if (quote?.zone_required || ($('c-zone')?.required && !$('c-zone').value)) return __('اختر منطقة التوصيل.');
            } else if (pk && !pk.ok && !document.querySelector('#pickupRow [name=split]')?.checked) return __('فرع الاستلام لا يغطي طلبك كله: اختر فرعًا آخر، أو وافق على تجهيز طلبك من أكثر من فرع.');
            if (giftOn() && !$('g-name').value.trim()) return __('اكتب اسم مستلم الهدية.');
            if ($('slotBox') && (!slot.date || !slot.window) && (slot.date || (GIFTING.required && giftOn()))) return __('اختر يوم التسليم ووقته.');
            return '';
        }
        return document.querySelector('[name=payment]:checked') ? '' : __('اختر طريقة الدفع.');
    }
    function summaryOf(k) {
        if (k === 'customer') return LOGGED ? @json($customer ? $customer->name.' · '.$customer->phone : '') : [$('c-name').value.trim(), $('c-phone').value.trim()].filter(Boolean).join(' · ');
        if (DIGITAL && DPICK) { const w = document.querySelector('[name=digital_send]:checked')?.value; return w === 'email' ? __('البريد الإلكتروني') + ' · ' + ($('c-dmail')?.value.trim() || '') : w === 'whatsapp' ? __('واتساب على رقم جوالك') : __('في صفحة الطلب وفي «مشترياتي الرقمية»'); }
        if (DIGITAL) return SERVICES ? __('بلا استلام ولا توصيل') : __('في صفحة الطلب وفي «مشترياتي الرقمية»');
        if (slotLabel()) return (fulfilment() === 'pickup' ? __('استلام من الفرع') : __('توصيل')) + ' · ' + slotLabel();
        if (fulfilment() === 'pickup') return __('استلام من الفرع') + (pk?.branch?.name ? ' · ' + pk.branch.name : '');
        const a = addrs.find(x => x.id === pick), ch = document.querySelector('[name=carrier_id]:checked')?.closest('label')?.querySelector('[data-carrier-name]')?.textContent;
        return [__('توصيل'), a ? (a.short_address || a.label) : '', ch || ''].filter(Boolean).join(' · ');
    }
    const current = () => ORDER.find(k => !confirmed.has(k)) || 'payment';
    function steps() {
        const cur = current();
        ORDER.forEach(k => {
            const s = sec(k), ok = !why(k);
            const state = GUIDED ? (confirmed.has(k) && k !== cur ? 'done' : k === cur ? 'current' : 'locked') : (ok && k !== 'payment' ? 'done' : 'current');
            s.dataset.state = state;
            const sum = s.querySelector('[data-step-summary]'); if (sum) sum.textContent = state === 'done' ? summaryOf(k) : '';
            const nb = s.querySelector('[data-step-next]'), w = s.querySelector('[data-step-why]');
            if (nb) { nb.disabled = !ok; w.textContent = why(k); w.classList.toggle('hidden', ok); }
            const p = document.querySelector(`[data-progress=${k}]`);
            if (p) p.dataset.state = GUIDED ? (state === 'locked' ? 'todo' : state) : (ok ? 'done' : 'todo');
        });
        const ready = !GUIDED || cur === 'payment', send = $('sendBtn');
        send.disabled = blocked || !ready;
        const sw = document.querySelector('[data-send-why]');
        if (sw) { sw.textContent = !ready ? __('أكمل الخطوات أعلاه أولًا.') : ''; sw.classList.toggle('hidden', ready || blocked); }
        document.querySelectorAll('[data-bar-btn]').forEach(b => { b.disabled = blocked; b.textContent = ready ? sendLabel() : __('متابعة'); });
    }
    function go(k, scroll = true) {
        ORDER.slice(ORDER.indexOf(k)).forEach(x => (x !== 'customer' || !LOGGED) && !(x === 'fulfilment' && DAUTO) && confirmed.delete(x));
        steps();
        if (scroll) sec(current()).scrollIntoView({block: 'start', behavior: 'smooth'});
    }
    document.querySelectorAll('[data-step-next]').forEach(b => b.addEventListener('click', () => {
        const k = b.closest('[data-step]').dataset.step;
        if (why(k)) return;
        confirmed.add(k); steps();
        if (k === 'fulfilment') mkStep('add_shipping_info');
        const nx = sec(current()); nx.scrollIntoView({block: 'start', behavior: 'smooth'}); nx.querySelector('input:not(.sr-only),select')?.focus({preventScroll: true});
    }));
    document.querySelectorAll('[data-step-edit]').forEach(b => b.addEventListener('click', () => go(b.closest('[data-step]').dataset.step)));
    document.querySelectorAll('[data-step] [data-step-body]').forEach(el => { el.addEventListener('input', () => steps()); el.addEventListener('change', () => steps()); });
    // Enter في حقل يكمل الخطوة بدل إرسال الطلب
    document.querySelectorAll('[data-step=customer] input, [data-step=fulfilment] input:not([type=radio]):not([type=checkbox])').forEach(i => i.addEventListener('keydown', e => {
        if (e.key !== 'Enter' || !GUIDED) return;
        e.preventDefault(); e.target.closest('[data-step]').querySelector('[data-step-next]')?.click();
    }));
    // زر الشريط الثابت: يتابع الخطوة الحالية أو يرسل الطلب
    document.querySelectorAll('[data-bar-btn]').forEach(b => b.addEventListener('click', () => {
        if (GUIDED && current() !== 'payment') { const s = sec(current()), nb = s.querySelector('[data-step-next]'); if (nb && !nb.disabled) nb.click(); else s.scrollIntoView({block: 'start', behavior: 'smooth'}); return; }
        $('checkout').requestSubmit();
    }));
    // الشريط يختفي حين يظهر زر التأكيد الأصلي
    const bar = document.querySelector('[data-co-bar]');
    if (bar) {
        bar.classList.add('transition-transform');
        const barSync = () => bar.classList.toggle('translate-y-full', $('sendBtn').getBoundingClientRect().top < innerHeight - bar.offsetHeight);
        addEventListener('scroll', barSync, {passive: true}); addEventListener('resize', barSync); barSync();
    }
    // الملخص المطوي (الجوال، وتخطيط العمود الواحد)
    document.querySelectorAll('[data-msum-toggle], [data-sum-toggle]').forEach(b => b.addEventListener('click', () => {
        const open = b.getAttribute('aria-expanded') !== 'true'; b.setAttribute('aria-expanded', open); $(b.getAttribute('aria-controls')).classList.toggle('hidden', !open);
    }));

    document.querySelectorAll('[name=fulfilment]').forEach(r => r.addEventListener('change', () => { syncFulfilment(); refresh(); }));
    // الدفع الإلكتروني: الزر يصير «الانتقال إلى الدفع» (TAS-2771)
    const sendLabel = () => ({on_delivery: __('تأكيد الطلب'), lfeen_pay: __('أنشئ رابط الدفع')})[document.querySelector('[name=payment]:checked')?.value] || __('الانتقال إلى الدفع');
    document.querySelectorAll('[name=payment]').forEach(r => r.addEventListener('change', () => { $('sendBtn').textContent = sendLabel(); steps(); if (document.querySelector('[data-live]')) refresh(); }));
    $('sendBtn').textContent = sendLabel();
    $('c-zone')?.addEventListener('change', () => { zoneInfo(); refresh(); });
    document.querySelectorAll('[name=carrier_id]').forEach(r => r.addEventListener('change', () => { syncFulfilment(); refresh(); }));
    // بطاقة العميل أو رمز الإحالة (TAS-2974): يُتحقق منه ويُرسل مع الطلب إن كان صالحًا
    let refCode = $('c-ref')?.value || null;
    const refMsg = (text, ok) => { const m = $('refMsg'); m.textContent = text; m.classList.remove('hidden'); m.classList.toggle('text-emerald-700', ok); m.classList.toggle('dark:text-emerald-400', ok); m.classList.toggle('text-rose-600', !ok); m.classList.toggle('dark:text-rose-400', !ok); };
    async function refApply(raw) {
        const code = String(raw || '').trim();
        refCode = null; document.querySelector('[data-ref-applied]').textContent = '';
        if (!code) { $('refMsg').classList.add('hidden'); return; }
        refMsg(__('جارٍ التحقق…'), true);
        try {
            const res = await fetch({{ Illuminate\Support\Js::from(route('store.referral', $store->slug, false)) }}, {method: 'POST', headers: {'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf()}, body: JSON.stringify({code})});
            const j = await res.json().catch(() => ({}));
            if (res.ok && j.ok) { refCode = j.code; $('c-ref').value = j.code; document.querySelector('[data-ref-applied]').textContent = j.name; }
            refMsg(res.status === 429 ? __('محاولات كثيرة. انتظر دقيقة ثم أعد المحاولة.') : (j.message || __('تعذّر التحقق الآن، حاول مرة أخرى.')), !!(res.ok && j.ok));
        } catch { refMsg(__('تعذّر التحقق الآن، حاول مرة أخرى.'), false); }
    }
    if ($('c-ref')) {
        $('refBtn').addEventListener('click', () => refApply($('c-ref').value));
        $('c-ref').addEventListener('keydown', e => { if (e.key === 'Enter') { e.preventDefault(); refApply($('c-ref').value); } });
        $('c-ref').addEventListener('change', () => refApply($('c-ref').value)); // بعد المسح بالكاميرا
        document.querySelector('[data-ref-cam]').addEventListener('click', () => window.camScan?.open($('c-ref')));
        document.querySelector('[data-ref-file]').addEventListener('change', async e => {
            const f = e.target.files[0]; e.target.value = '';
            if (!f) return;
            refMsg(__('جارٍ قراءة الصورة…'), true);
            const code = await window.camScan?.image(f).catch(() => null);
            if (code) { $('c-ref').value = code; refApply(code); } else refMsg(__('لم نجد رمزًا في الصورة. صوّر البطاقة بوضوح أو اكتب رقمها.'), false);
        });
    }
    $('codeBtn')?.addEventListener('click', () => { promo = $('c-code').value.replace(/\s+/g, '').toUpperCase() || null; promo ? sessionStorage.setItem(PROMO, promo) : sessionStorage.removeItem(PROMO); refresh(); });
    $('c-code')?.addEventListener('keydown', e => { if (e.key === 'Enter') { e.preventDefault(); $('codeBtn').click(); } });
    if (promo && document.querySelector('[data-coupon]')) document.querySelector('[data-coupon]').open = true;
    // الضيف: بياناته تُحفظ على جهازه للطلب القادم
    try { const me = JSON.parse(localStorage.getItem(ME) || '{}'); ['name', 'phone', 'zone_id'].forEach(k => { const el = document.querySelector(`#checkout [name=${k}]`); if (el && !el.value && me[k]) el.value = me[k]; }); } catch {}

    async function submit(e) {
        e.preventDefault();
        const form = e.target, btn = $('sendBtn');
        if (GUIDED && current() !== 'payment') { go(current()); return; }
        // الخطوة الناقصة تُفتح مع سببها
        const bad = ORDER.find(k => why(k));
        if (bad) { $('err').textContent = why(bad); $('err').classList.remove('hidden'); if (GUIDED) go(bad); else sec(bad).scrollIntoView({block: 'start', behavior: 'smooth'}); return; }
        if (!form.reportValidity()) return;
        mkStep('add_shipping_info'); mkStep('add_payment_info');
        const body = Object.fromEntries(new FormData(form).entries());
        if ('phone' in body) body.phone = phoneVal($('c-phone'));
        if (DIGITAL) body.fulfilment = 'digital';
        delete body.address_pick; delete body.split;
        if (!body.carrier_id) delete body.carrier_id; else delete body.zone_id;
        if (courier()) body.courier_id = courier();
        if (body.fulfilment === 'delivery') {
            const a = addrs.find(x => x.id === pick);
            if (LOGGED) body.address_id = a.id; else body.addr = Object.fromEntries(['label', 'short_address', 'region', 'city', 'district', 'street', 'building', 'additional_number', 'postal_code', 'details', 'lat', 'lng'].map(k => [k, a[k] ?? null]));
        }
        if (body.fulfilment === 'pickup' && pk) {
            body.pickup_branch_id = pk.branch.id;
            body.split = !pk.ok && !!document.querySelector('#pickupRow [name=split]')?.checked;
        }
        body.items = Cart.items();
        if (giftOn()) body.gift = {name: $('g-name').value.trim(), phone: $('g-phone').value.trim() || null, message: $('g-msg').value.trim() || null, hide_price: $('g-hide').checked,
            ...(GIFTING ? {from: $('g-from')?.value.trim() || null, anonymous: !!$('g-anon')?.checked, card: document.querySelector('[name=g-card]:checked')?.value || null, occasion: $('g-occ')?.value || null} : {})};
        if (slot.date && slot.window && !DIGITAL) { body.deliver_on = slot.date; body.deliver_window = slot.window; }
        if (APPLE && body.payment === 'card') body.brand = 'applepay';
        if (quote?.code?.ok) body.promo_code = promo;
        if ($('useBalance')?.checked) body.use_balance = true;
        if (refCode) body.referral_code = refCode;
        btn.disabled = true; btn.textContent = __('جارٍ الإرسال…'); $('err').classList.add('hidden');
        try {
            const res = await fetch({{ Illuminate\Support\Js::from(route('store.order', $store->slug, false)) }}, {method: 'POST', headers: {'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf()}, body: JSON.stringify(body)});
            const data = await res.json().catch(() => ({}));
            // التحقق عند التأكيد (TAS-3778): الرمز على الجوال المكتوب، ثم يُرسل الطلب نفسه دون أن يضيع ما اختاره العميل
            if (res.status === 401 && data.verify && window.StoreLogin?.confirm) { btn.disabled = false; btn.textContent = sendLabel(); StoreLogin.confirm(body.phone, body.name, () => form.requestSubmit()); return; }
            if (res.status === 401 && data.login) { window.StoreLogin ? StoreLogin.open('', true) : location.href = data.login; return; }
            if (!res.ok) throw new Error(res.status === 429 ? __('طلبات كثيرة — انتظر دقيقة وحاول مرة أخرى.') : res.status === 419 ? __('انتهت الجلسة — حدّث الصفحة.') : Object.values(data.errors || {}).flat().join(' ') || data.message || __('تعذر إرسال الطلب.'));
            const prev = (() => { try { return JSON.parse(localStorage.getItem(ME) || '{}'); } catch { return {}; } })();
            localStorage.setItem(ME, JSON.stringify({name: body.name || '', phone: body.phone || '', zone_id: body.zone_id || '', addr: body.addr || prev.addr || null}));
            // قبل الانتقال إلى صفحة الدفع: ما يلزم لإلغاء الطلب وإعادة السلة إن رجع العميل إلى هنا دون إتمام الدفع
            if (data.abandon) sessionStorage.setItem(LEFT, JSON.stringify({abandon: data.abandon, cart: [CART, CART + '.x', CART + '.gift'].map(k => [k, localStorage.getItem(k)])}));
            Cart.clear(); sessionStorage.removeItem(PROMO); sessionStorage.removeItem('store.applepay.' + @json($store->slug));
            location.href = data.url;
        } catch (err) {
            $('err').textContent = err.message || __('تعذر الاتصال — تحقق من الإنترنت.'); $('err').classList.remove('hidden');
            btn.disabled = false; btn.textContent = sendLabel();
        }
    }
    // الرجوع من صفحة الدفع بزر المتصفح (من ذاكرة الصفحات أو بتحميل جديد): يُلغى الطلب غير المدفوع وتعود السلة كما كانت،
    // وإن دُفع أو كانت دفعته قيد التأكيد يُفتح الطلب
    addEventListener('pageshow', async () => {
        const left = (() => { try { return JSON.parse(sessionStorage.getItem(LEFT) || 'null'); } catch { return null; } })();
        // العودة من تمارا أو تابي أو البطاقة دون دفع (?resume=رمز الطلب): بلا سلة محفوظة لهذا الطلب في هذا المتصفح تُفتح صفحة دفعه كما كانت
        const resume = new URLSearchParams(location.search).get('resume');
        if (resume && !(left?.abandon || '').includes('/o/' + resume + '/')) { location.replace({{ Illuminate\Support\Js::from(\App\Support\StoreDomain::route('store.pay', str_repeat('0', 40))) }}.replace('0'.repeat(40), resume)); return; }
        if (!left?.abandon) return;
        sessionStorage.removeItem(LEFT);
        const btn = $('sendBtn');
        btn.disabled = true;
        try {
            const res = await fetch(left.abandon, {method: 'POST', headers: {Accept: 'application/json', 'X-CSRF-TOKEN': csrf()}});
            const data = await res.json();
            if (!res.ok) throw new Error();
            if (data.state !== 'cancelled') { location.href = data.url; return; }
            (left.cart || []).forEach(([k, v]) => v === null ? localStorage.removeItem(k) : localStorage.setItem(k, v));
            sessionStorage.setItem(LEFT + '.done', PAY_ERROR || '1');
            resume ? location.replace(location.pathname) : location.reload();
        } catch {
            btn.disabled = false; btn.textContent = sendLabel();
        }
    });
    const backFromPay = sessionStorage.getItem(LEFT + '.done');
    if (backFromPay) {
        sessionStorage.removeItem(LEFT + '.done');
        Cart.toast(backFromPay === '1' ? __('أُلغي طلبك السابق لأنك رجعت قبل إتمام الدفع، وسلتك كما كانت.') : backFromPay + ' ' + __('اختر طريقة دفع أخرى، وسلتك كما كانت.'));
    }
    renderAddrs(); autoZone(); zoneInfo(); syncFulfilment(); refresh();
    // الضيف العائد ببياناته المحفوظة: خطوة البيانات مكتملة
    if (GUIDED && !LOGGED && !why('customer')) confirmed.add('customer');
    // العائد من الدفع دون إتمامه يبدأ من خطوة الدفع ما دامت بياناته وطريقة استلامه مكتملة
    if (GUIDED && backFromPay && confirmed.has('customer') && !why('fulfilment')) confirmed.add('fulfilment');
    steps();
    if (GUIDED && backFromPay) sec(current()).scrollIntoView({block: 'start'});
    return {submit, newAddr: () => AddrDlg.open(null, saved)};
})();
</script>
@endpush
