{{-- صفحة دفع طلب المتجر (TAS-2771): البطاقات البنكية (نموذج البوابة الآمن داخل الصفحة) أو التقسيط بتابي أو تمارا.
     الطرق شجرة كما في إقامتك (TAS-2822)، والدفعة المختارة تُفتح على رابطها الموحّد /pay/{token} --}}
@php
    use App\Support\StoreDomain;
    $f = fn ($v) => number_format((float) $v, 2);
    $installments = \App\Payments\Bnpl::INSTALMENTS;
    $mins = max(1, (int) ceil(now()->diffInSeconds($expiresAt, false) / 60));
@endphp
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" dir="{{ app()->getLocale() === 'ar' ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ __('الدفع') }} — {{ $store->title() }}</title>
    @include('store.theme-init', ['mode' => isset($store) ? $store->designed()['style']['mode'] : 'toggle'])
    <link rel="preload" href="/fonts/cairo/arabic.woff2" as="font" type="font/woff2" crossorigin>
    @vite(['resources/css/app.css'])
    @include('partials.surface-theme', ['surface' => 'store'])
</head>
<body class="min-h-screen bg-slate-100 p-4 font-sans text-slate-800 dark:bg-slate-950 dark:text-slate-100">
    @include('partials.brand-loader', ['est' => $store->establishment, 'logo' => \App\Support\BranchBrand::logoUrl($store->branch) ?? $store->establishment->logoUrl(), 'name' => $store->title()])
    <div class="mx-auto max-w-lg space-y-4 py-4">
        <div class="text-center"><a href="{{ $store->url() }}" class="text-sm font-semibold hover:underline">{{ $store->title() }}</a></div>
        @include('store.partials.demo-pay')

        {{-- العودة من تابي أو تمارا أو البوابة دون دفع (طلب حسن #55): الإلغاء هناك يلغي الدفعة لا الطلب، فيُقال ذلك ويُعرض الخياران --}}
        @if (session('error'))
            <div class="rounded-xl bg-rose-50 p-3 text-center text-sm text-rose-700 dark:bg-rose-950 dark:text-rose-300" role="alert" data-pay-error>
                <p class="font-semibold">{{ session('error') }}</p>
                @unless ($lfeen)
                    <p class="mt-1 text-xs">{{ __('طلبك ما زال محفوظًا: ادفع بطريقة أخرى أو ألغِه.') }}</p>
                    <div class="mt-3 flex flex-wrap justify-center gap-2" data-pay-error-actions>
                        <form method="POST" action="{{ route('store.cancel', $order->public_token) }}" onsubmit="return confirm(@js(__('إلغاء الطلب؟')))">@csrf
                            <button class="btn px-3 py-1.5 text-xs border border-rose-300 bg-white text-rose-700 hover:bg-rose-100 dark:border-rose-800 dark:bg-transparent dark:text-rose-300 dark:hover:bg-rose-900">{{ __('إلغاء هذا الطلب') }}</button>
                        </form>
                        <a href="{{ $store->url() }}" class="btn btn-ghost px-3 py-1.5 text-xs">{{ __('العودة إلى المتجر') }}</a>
                    </div>
                @endunless
            </div>
        @endif

        <div class="card flex items-center justify-between gap-3">
            <div>
                <div class="text-xs text-slate-500">{{ __('طلب :number', ['number' => '']) }}<bdi dir="ltr" class="tabular-nums">{{ $order->number }}</bdi></div>
                <div class="mt-0.5 text-2xl font-extrabold tabular-nums">{{ $f($order->payNow()) }} <span class="text-sm font-normal text-slate-500">{{ $cur }}</span></div>
                @if ($order->pay_amount !== null)<div class="mt-0.5 text-xs text-slate-500" data-deposit-note>{{ __('عربون الطلب المسبق، والباقي :amount عند الاستلام.', ['amount' => $f((float) $order->total - $order->payNow()).' '.$cur]) }}</div>@endif
            </div>
            <div class="text-end text-xs text-slate-500" data-expires>{{ __('أكمل الدفع خلال :n دقيقة', ['n' => $mins]) }}<span class="mt-0.5 block">{{ __('لا يصل طلبك إلى المتجر قبل الدفع.') }}</span></div>
        </div>

        @if ($payment && $payment->provider === 'hyperpay')
            {{-- نموذج البطاقة --}}
            <section class="card" data-card-form>
                <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
                    <h1 class="font-bold">{{ $payment->method === 'applepay' ? 'Apple Pay' : __('بطاقة بنكية') }}</h1>
                    <span class="flex items-center gap-1 text-xs text-slate-500"><svg class="size-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><rect x="5" y="11" width="14" height="10" rx="2"/><path d="M8 11V7a4 4 0 018 0v4"/></svg>{{ __('اتصال آمن') }}</span>
                </div>
                @include('store.pay-card-widget')
            </section>
            @if (count($methods) > 1 || $lfeen)<a href="{{ $choose }}" class="btn btn-ghost w-full border border-slate-300 dark:border-slate-700">{{ __('طريقة دفع أخرى') }}</a>@endif
        @elseif ($payment)
            {{-- رابط مزود التقسيط: متابعة إلى صفحة المزود --}}
            @php $n = $installments[$payment->method] ?? null; @endphp
            <section class="card space-y-3" data-bnpl-link>
                <div class="flex items-center gap-3"><span class="flex-1 font-bold">{{ $n ? __('قسّمها على :n دفعات', ['n' => $n]) : __('ادفع لاحقًا مع :provider', ['provider' => __(\App\Payments\Bnpl::NAMES[$payment->method] ?? $payment->method)]) }}</span>@include('store.pay-icons', ['only' => [$payment->method]])</div>
                <p class="text-sm text-slate-500">{{ __('بلا فوائد ولا رسوم إضافية.') }}@if ($n) · <span class="whitespace-nowrap">{{ __('كل دفعة') }} <bdi class="tabular-nums">{{ $f($payment->amount / $n) }}</bdi> {{ $cur }}</span>@endif</p>
                <form method="POST" action="{{ StoreDomain::route('store.link.start', $payment->link_token) }}">@csrf
                    <button class="btn btn-primary w-full">{{ __('المتابعة إلى :name', ['name' => __(\App\Services\StorePayments::METHODS[$payment->method][0])]) }}</button>
                </form>
            </section>
            @if (count($methods) > 1 || $lfeen)<a href="{{ $choose }}" class="btn btn-ghost w-full border border-slate-300 dark:border-slate-700">{{ __('طريقة دفع أخرى') }}</a>@endif
        @else
            <section class="card" data-pay-methods>
                <h1 class="mb-3 font-bold">{{ __('اختر طريقة الدفع') }}</h1>
                @if (! $tree)
                    <p class="text-sm text-slate-500">{{ __('الدفع الإلكتروني غير متاح الآن في هذا المتجر.') }}</p>
                @endif
                @if ($tree)@include('store.pay-options', ['tree' => \App\Services\StorePayments::unifyCards($tree), 'startUrl' => StoreDomain::route('store.pay.start', $order->public_token), 'cardUrl' => StoreDomain::route('store.pay.card', $order->public_token), 'amount' => $order->payNow(), 'off' => $off ?? []])@endif
            </section>
        @endif

        <details class="card text-sm" data-pay-summary>
            <summary class="cursor-pointer font-semibold">{{ __('ملخص الطلب') }} ({{ $order->items->count() }})</summary>
            <div class="mt-2 divide-y divide-slate-100 dark:divide-slate-800">
                @foreach ($order->items as $i)
                    <div class="flex justify-between gap-3 py-1.5"><span class="min-w-0">{{ $i->name }} <span class="text-slate-500">× {{ rtrim(rtrim((string) $i->quantity, '0'), '.') }}</span></span><span class="tabular-nums">{{ $f($i->line_total) }}</span></div>
                @endforeach
                @if ((float) $order->total - (float) $order->subtotal > 0)<div class="flex justify-between py-1.5"><span class="text-slate-500">{{ __('التوصيل') }}</span><span class="tabular-nums">{{ $f((float) $order->total - (float) $order->subtotal) }}</span></div>@endif
            </div>
        </details>

        @unless ($lfeen || session('error'))
            <form method="POST" action="{{ route('store.cancel', $order->public_token) }}" class="text-center" onsubmit="return confirm(@js(__('إلغاء الطلب؟')))">@csrf
                <button class="text-xs text-slate-500 underline">{{ __('إلغاء الطلب') }}</button>
            </form>
        @endunless
    </div>
    <style>
        .wpwl-form { max-width: none; margin: 0; }
        .wpwl-form-card { background: transparent; border: 0; box-shadow: none; padding: 0; }
        .wpwl-label { color: inherit; font-size: .8rem; }
        .wpwl-control { border-radius: .75rem; border-color: rgb(203 213 225); height: 2.6rem; }
        .dark .wpwl-control, .dark .wpwl-control-iframe { background: rgb(15 23 42); color: #fff; border-color: rgb(51 65 85); }
        .wpwl-button-pay { background: rgb(15 23 42); border-color: rgb(15 23 42); border-radius: .75rem; width: 100%; float: none; }
        .dark .wpwl-button-pay { background: #fff; border-color: #fff; color: rgb(15 23 42); }
    </style>
    <x-made-with-lfeen :est="$est" class="text-slate-500" />
</body>
</html>
