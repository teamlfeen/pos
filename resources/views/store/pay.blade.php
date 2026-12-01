{{-- صفحة دفع طلب المتجر (TAS-2771): البطاقات البنكية (نموذج البوابة الآمن داخل الصفحة) أو التقسيط بتابي أو تمارا.
     الطرق شجرة كما في إقامتك (TAS-2822)، والدفعة المختارة تُفتح على رابطها الموحّد /pay/{token} --}}
@php
    use App\Support\StoreDomain;
    $f = fn ($v) => number_format((float) $v, 2);
    $brandIcons = ['mada' => ['mada'], 'card' => ['visa', 'mastercard'], 'applepay' => ['applepay']];
    $installments = ['tabby' => 4, 'tamara' => 3];
    $brandNames = ['mada' => __('مدى'), 'card' => __('فيزا وماستركارد'), 'applepay' => 'Apple Pay'];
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
    <script>
        if (localStorage.theme === 'dark' || (!('theme' in localStorage) && matchMedia('(prefers-color-scheme: dark)').matches)) {
            document.documentElement.classList.add('dark');
        }
    </script>
    <link rel="preload" href="/fonts/cairo/arabic.woff2" as="font" type="font/woff2" crossorigin>
    @vite(['resources/css/app.css'])
    @include('partials.surface-theme', ['surface' => 'store'])
</head>
<body class="min-h-screen bg-slate-100 p-4 font-sans text-slate-800 dark:bg-slate-950 dark:text-slate-100">
    <div class="mx-auto max-w-lg space-y-4 py-4">
        <div class="text-center"><a href="{{ $store->url() }}" class="text-sm font-semibold hover:underline">{{ $store->title() }}</a></div>

        @if (session('error'))<div class="rounded-xl bg-rose-50 p-3 text-center text-sm text-rose-700 dark:bg-rose-950 dark:text-rose-300" role="alert" data-pay-error>{{ session('error') }}</div>@endif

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
                    <h1 class="font-bold">{{ __('البطاقات البنكية') }}</h1>
                    <span class="flex items-center gap-1 text-xs text-slate-500"><svg class="size-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><rect x="5" y="11" width="14" height="10" rx="2"/><path d="M8 11V7a4 4 0 018 0v4"/></svg>{{ __('اتصال آمن') }}</span>
                </div>
                @if (count($brands) > 1)
                    <div class="mb-4 grid gap-2" style="grid-template-columns: repeat({{ count($brands) }}, minmax(0, 1fr))" role="tablist">
                        @foreach ($brands as $b)
                            <form method="POST" action="{{ StoreDomain::route('store.pay.start', $order->public_token) }}">@csrf
                                <input type="hidden" name="method" value="card"><input type="hidden" name="brand" value="{{ $b }}">
                                <button role="tab" aria-selected="{{ $payment->method === $b ? 'true' : 'false' }}" @class(['flex w-full flex-col items-center gap-1 rounded-xl border p-2 text-xs', 'border-slate-900 ring-1 ring-slate-900 dark:border-white dark:ring-white' => $payment->method === $b, 'border-slate-300 dark:border-slate-700' => $payment->method !== $b])>@include('store.pay-icons', ['only' => $brandIcons[$b]])<span>{{ $brandNames[$b] }}</span></button>
                            </form>
                        @endforeach
                    </div>
                @endif
                @if ($simulator)
                    <div class="mb-4 rounded-xl border border-dashed border-slate-300 p-3 text-xs text-slate-600 dark:border-slate-700 dark:text-slate-300" data-simulator>
                        <p class="font-bold">{{ __('وضع المحاكاة: لا يُخصم أي مبلغ.') }}</p>
                        <p class="mt-1">{{ __('بطاقات التجربة:') }} <bdi dir="ltr" class="whitespace-nowrap font-mono">4111 1111 1111 1111</bdi> {{ __('تنجح') }}، <bdi dir="ltr" class="whitespace-nowrap font-mono">4000 0000 0000 0002</bdi> {{ __('تُرفض') }}.</p>
                    </div>
                @elseif (! $live)
                    <p class="mb-4 rounded-xl border border-dashed border-slate-300 p-3 text-xs text-slate-600 dark:border-slate-700 dark:text-slate-300">{{ __('بيئة اختبار: استخدم بطاقات الاختبار، ولا يُخصم أي مبلغ.') }}</p>
                @endif
                <script>
                    var wpwlOptions = {
                        locale: @js(app()->getLocale()), style: 'plain', paymentTarget: '_top', showCVVHint: true, brandDetection: true,
                        brandDetectionPriority: ['MADA', 'VISA', 'MASTER'],
                        applePay: { displayName: @js($store->title()), total: { label: @js($store->title()) }, supportedNetworks: ['mada', 'masterCard', 'visa'], merchantCapabilities: ['supports3DS'], countryCode: 'SA' },
                        onReady: function () { document.querySelector('[data-loading]')?.remove(); },
                    };
                </script>
                <script src="{{ $widget }}" @if ($payment->integrity) integrity="{{ $payment->integrity }}" crossorigin="anonymous" @endif></script>
                <p data-loading class="py-8 text-center text-sm text-slate-500">{{ __('جارٍ تحميل نموذج الدفع…') }}</p>
                <form action="{{ $resultUrl }}" class="paymentWidgets" data-brands="{{ $widgetBrands }}"></form>
                <p class="mt-4 text-xs text-slate-500">{{ __('تُدخل بيانات البطاقة في نموذج الدفع الآمن مباشرة، ولا تصل إلى المتجر ولا تُحفظ.') }}</p>
            </section>
            @if (count($methods) > 1 || $lfeen)<a href="{{ $choose }}" class="btn btn-ghost w-full border border-slate-300 dark:border-slate-700">{{ __('طريقة دفع أخرى') }}</a>@endif
        @elseif ($payment)
            {{-- رابط تابي أو تمارا: متابعة إلى صفحة المزود --}}
            <section class="card space-y-3" data-bnpl-link>
                <div class="flex items-center gap-3"><span class="flex-1 font-bold">{{ __('قسّمها على :n دفعات', ['n' => $installments[$payment->method] ?? 4]) }}</span>@include('store.pay-icons', ['only' => [$payment->method]])</div>
                <p class="text-sm text-slate-500">{{ __('بلا فوائد ولا رسوم إضافية.') }} · <span class="whitespace-nowrap">{{ __('كل دفعة') }} <bdi class="tabular-nums">{{ $f($payment->amount / ($installments[$payment->method] ?? 4)) }}</bdi> {{ $cur }}</span></p>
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
                <div class="space-y-4">
                    @foreach ($tree as $group)
                        <div data-pay-group="{{ $group['key'] }}">
                            <h2 class="mb-2 text-xs font-semibold text-slate-500">{{ $group['label'] }}</h2>
                            <div class="grid gap-2">
                                @foreach ($group['children'] as $c)
                                    <form method="POST" action="{{ StoreDomain::route('store.pay.start', $order->public_token) }}">@csrf
                                        <input type="hidden" name="method" value="{{ $c['method'] }}">@if ($c['brand'])<input type="hidden" name="brand" value="{{ $c['brand'] }}">@endif
                                        @if ($c['brand'])
                                            <button class="flex w-full items-center gap-3 rounded-xl border border-slate-300 p-3 text-start text-sm hover:border-slate-900 dark:border-slate-700 dark:hover:border-white" data-pay="{{ $c['brand'] }}"><b class="flex-1">{{ $c['label'] }}</b>@include('store.pay-icons', ['only' => $brandIcons[$c['brand']]])</button>
                                        @else
                                            @php($n = $installments[$c['method']])
                                            <button class="flex w-full items-center gap-3 rounded-xl border border-slate-300 p-3 text-start text-sm hover:border-slate-900 dark:border-slate-700 dark:hover:border-white" data-pay="{{ $c['method'] }}"><span class="flex-1"><b>{{ $c['label'] }} — {{ __('قسّمها على :n دفعات', ['n' => $n]) }}</b><span class="block text-xs text-slate-500">{{ __('بلا فوائد ولا رسوم إضافية.') }} · <span class="whitespace-nowrap">{{ __('كل دفعة') }} <bdi class="tabular-nums">{{ $f($order->payNow() / $n) }}</bdi> {{ $cur }}</span></span></span>@include('store.pay-icons', ['only' => [$c['method']]])</button>
                                        @endif
                                    </form>
                                @endforeach
                            </div>
                        </div>
                    @endforeach
                </div>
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

        @unless ($lfeen)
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
</body>
</html>
