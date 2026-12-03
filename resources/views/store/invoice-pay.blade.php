{{-- رابط دفع نقطة البيع (TAS-3003): الفاتورة أو الطلب قبل إصدارها (TAS-3017) وسطوره والمتبقي، والطرق التي اختارها الكاشير، ونموذج البطاقة داخل الصفحة --}}
@php
    use App\Support\StoreDomain;
    $f = fn ($v) => number_format((float) $v, 2);
    $q = fn ($v) => rtrim(rtrim(number_format((float) $v, 3), '0'), '.');
    $brandIcons = ['mada' => ['mada'], 'card' => ['visa', 'mastercard'], 'applepay' => ['applepay']];
    $installments = ['tabby' => 4, 'tamara' => 3];
    $state = $req->state();
    $tz = config('app.display_timezone');
    $docTotal = $invoice ? (float) $invoice->total : (float) $req->amount;
    $docVat = $invoice ? (float) $invoice->vat : (float) ($req->sale['vat'] ?? 0);
    $settled = $invoice ? round($docTotal - $due, 2) : 0.0;
@endphp
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" dir="{{ app()->getLocale() === 'ar' ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <meta name="referrer" content="no-referrer">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ __('دفع الفاتورة') }} — {{ $req->sender_name }}</title>
    @include('store.theme-init', ['mode' => $store->designed()['style']['mode']])
    <link rel="preload" href="/fonts/cairo/arabic.woff2" as="font" type="font/woff2" crossorigin>
    @vite(['resources/css/app.css'])
    @include('partials.surface-theme', ['surface' => 'store'])
</head>
<body class="min-h-screen bg-slate-100 p-4 font-sans text-slate-800 dark:bg-slate-950 dark:text-slate-100">
    <main class="mx-auto max-w-lg space-y-4 py-4" data-invoice-pay="{{ $state }}">
        <header class="flex items-center justify-between gap-3">
            <span class="min-w-0 truncate text-sm font-semibold">{{ $req->sender_name }}</span>
            <span class="flex shrink-0 items-center gap-1.5 text-xs font-bold tracking-wide" dir="ltr"><svg class="size-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><rect x="5" y="11" width="14" height="10" rx="2"/><path d="M8 11V7a4 4 0 018 0v4"/></svg>LFEEN Pay</span>
        </header>

        @if (session('status'))<div class="rounded-xl bg-emerald-50 p-3 text-center text-sm text-emerald-800 dark:bg-emerald-950 dark:text-emerald-200" role="status">{{ session('status') }}</div>@endif
        @if (session('error'))<div class="rounded-xl bg-rose-50 p-3 text-center text-sm text-rose-700 dark:bg-rose-950 dark:text-rose-300" role="alert" data-pay-error>{{ session('error') }}</div>@endif

        <section class="card">
            <p class="text-sm text-slate-500">{!! __($invoice ? 'طلب دفع فاتورة من :name' : 'طلب دفع من :name', ['name' => '<bdi class="font-semibold text-slate-800 dark:text-slate-100">'.e($req->sender_name).'</bdi>']) !!}</p>
            <div class="mt-3 flex flex-wrap items-end justify-between gap-3">
                <div>
                    <div class="text-xs text-slate-500">{{ __('المبلغ المطلوب') }}</div>
                    <div class="text-3xl font-extrabold tabular-nums" data-total>{{ $f($state === 'paid' ? $req->amount : $due) }} <span class="text-sm font-normal text-slate-500">{{ $cur }}</span></div>
                </div>
                <div class="text-end">
                    <span class="{{ $req->tone() }}" data-state>{{ $req->stateLabel() }}</span>
                    @if ($state === 'open')<div class="mt-1 text-xs text-slate-500">{{ __('صالح حتى :time', ['time' => '']) }}<bdi dir="ltr" class="tabular-nums">{{ $req->expires_at->timezone($tz)->format('Y-m-d H:i') }}</bdi></div>@endif
                </div>
            </div>
        </section>

        @if ($payment)
            <section class="card" data-card-form>
                <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
                    <h1 class="font-bold">{{ $payment->method === 'applepay' ? 'Apple Pay' : __(\App\Models\OnlinePayment::METHODS[$payment->method] ?? 'البطاقات البنكية') }}</h1>
                    <span class="flex items-center gap-1 text-xs text-slate-500"><svg class="size-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><rect x="5" y="11" width="14" height="10" rx="2"/><path d="M8 11V7a4 4 0 018 0v4"/></svg>{{ __('اتصال آمن') }}</span>
                </div>
                @include('store.pay-card-widget')
            </section>
            <a href="{{ StoreDomain::route('store.lfeen', $req->token) }}" class="btn btn-ghost w-full border border-slate-300 dark:border-slate-700">{{ __('طريقة دفع أخرى') }}</a>
        @elseif ($state === 'open' && $due > 0.004)
            <section class="card" data-pay-methods>
                <h1 class="mb-3 font-bold">{{ __('اختر طريقة الدفع') }}</h1>
                @if (! $tree)<p class="text-sm text-slate-500">{{ __('الدفع الإلكتروني غير متاح الآن. تواصل مع المتجر.') }}</p>@endif
                <div class="space-y-4">
                    @foreach ($tree as $group)
                        <div data-pay-group="{{ $group['key'] }}">
                            <h2 class="mb-2 text-xs font-semibold text-slate-500">{{ $group['label'] }}</h2>
                            <div class="grid gap-2">
                                @foreach ($group['children'] as $c)
                                    <form method="POST" action="{{ StoreDomain::route('store.lfeen.start', $req->token) }}">@csrf
                                        <input type="hidden" name="method" value="{{ $c['method'] }}">@if ($c['brand'])<input type="hidden" name="brand" value="{{ $c['brand'] }}">@endif
                                        @if ($c['brand'])
                                            <button class="flex w-full items-center gap-3 rounded-xl border border-slate-300 p-3 text-start text-sm hover:border-slate-900 dark:border-slate-700 dark:hover:border-white" data-pay="{{ $c['brand'] }}"><b class="flex-1">{{ $c['label'] }}</b>@include('store.pay-icons', ['only' => $brandIcons[$c['brand']]])</button>
                                        @else
                                            @php $n = $installments[$c['method']]; @endphp
                                            <button class="flex w-full items-center gap-3 rounded-xl border border-slate-300 p-3 text-start text-sm hover:border-slate-900 dark:border-slate-700 dark:hover:border-white" data-pay="{{ $c['method'] }}"><span class="min-w-0 flex-1"><b>{{ $c['label'] }} — {{ __('قسّمها على :n دفعات', ['n' => $n]) }}</b><span class="block text-xs text-slate-500">{{ __('بلا فوائد ولا رسوم إضافية.') }} <span class="whitespace-nowrap">{{ __('كل دفعة') }} <bdi class="tabular-nums">{{ $f($due / $n) }}</bdi> {{ $cur }}</span></span></span>@include('store.pay-icons', ['only' => [$c['method']]])</button>
                                        @endif
                                    </form>
                                @endforeach
                            </div>
                        </div>
                    @endforeach
                </div>
                <p class="mt-4 text-xs text-slate-500">{{ __('الدفع عبر بوابة آمنة، ولا تصل بيانات بطاقتك إلى المتجر. لا يلزمك حساب ولا تسجيل دخول.') }}</p>
            </section>
        @else
            <section class="card text-center" data-closed>
                <p class="font-semibold">{{ $closed ?? __('دُفعت هذه الفاتورة، شكرًا لك.') }}</p>
                @if ($state === 'paid' && $req->paid_at)<p class="mt-1 text-xs text-slate-500">{{ __('دُفع في :time', ['time' => $req->paid_at->timezone($tz)->format('Y-m-d H:i')]) }}</p>@endif
            </section>
        @endif

        <section class="card p-0" data-invoice-items>
            <div class="flex items-center justify-between gap-3 px-5 pt-4">
                @if ($invoice)
                    <h2 class="font-bold">{{ __('الفاتورة :number', ['number' => '']) }}<bdi dir="ltr" class="tabular-nums">{{ $invoice->number }}</bdi></h2>
                    <a href="{{ StoreDomain::route('invoices.public', $invoice->public_token) }}" class="shrink-0 text-xs underline" target="_blank" rel="noopener">{{ __('عرض الفاتورة') }}</a>
                @else
                    <h2 class="font-bold">{{ __('الطلب :number', ['number' => '']) }}<bdi dir="ltr" class="tabular-nums">{{ $req->reference() }}</bdi></h2>
                    <span class="shrink-0 text-xs text-slate-500" data-invoice-after>{{ __('تصدر الفاتورة بعد الدفع') }}</span>
                @endif
            </div>
            <ul class="divide-y divide-slate-100 dark:divide-slate-800">
                @foreach ($req->lines() as $i)
                    <li class="flex items-center gap-3 px-5 py-3">
                        <div class="min-w-0 flex-1">
                            <div class="truncate text-sm font-semibold">{{ $i['name'] }}</div>
                            <div class="text-xs text-slate-500">× <span class="tabular-nums">{{ $q($i['quantity']) }}</span></div>
                        </div>
                        <div class="shrink-0 text-sm font-semibold tabular-nums">{{ $f($i['line_total']) }}</div>
                    </li>
                @endforeach
            </ul>
            <dl class="space-y-1.5 border-t border-slate-100 px-5 py-4 text-sm dark:border-slate-800">
                @if ($docVat > 0)<div class="flex justify-between"><dt class="text-slate-500">{{ __('الضريبة') }}</dt><dd class="tabular-nums">{{ $f($docVat) }}</dd></div>@endif
                <div class="flex justify-between text-base font-bold"><dt>{{ __('الإجمالي') }}</dt><dd class="tabular-nums">{{ $f($docTotal) }} {{ $cur }}</dd></div>
                @if ($state === 'open' && $settled > 0.004)<div class="flex justify-between" data-settled><dt class="text-slate-500">{{ __('المدفوع سابقًا') }}</dt><dd class="tabular-nums">{{ $f($settled) }}</dd></div>@endif
            </dl>
        </section>
    </main>
</body>
</html>
