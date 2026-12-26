{{-- صفحة الدفع لدى بوابة دفع لفين في وضع المحاكي (TAS-2851): تقوم مقام checkout_url حتى تُفتح بيئة التجربة.
     البطاقة المنتهية بـ 0002 تُرفض، وبـ 9995 رصيدها لا يكفي، وغيرها تنجح بعد «قيد التأكيد» لثوانٍ. لا يُخصم أي مبلغ --}}
@php
    $m = $pay['method'];
    $bnpl = in_array($m, ['tabby', 'tamara'], true);
    $label = ['mada' => __('مدى'), 'card' => __('بطاقة بنكية'), 'apple_pay' => 'Apple Pay', 'tabby' => __('تابي'), 'tamara' => __('تمارا')][$m] ?? $m;
@endphp
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" dir="{{ app()->getLocale() === 'ar' ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>{{ __('بوابة دفع لفين') }} — {{ __('محاكاة') }}</title>
    @include('store.theme-init', ['mode' => 'toggle'])
    <link rel="preload" href="/fonts/cairo/arabic.woff2" as="font" type="font/woff2" crossorigin>
    @vite(['resources/css/app.css'])
</head>
<body class="min-h-screen bg-slate-100 p-4 font-sans text-slate-800 dark:bg-slate-950 dark:text-slate-100">
    <div class="mx-auto max-w-sm space-y-4 py-8">
        <div class="flex items-center justify-between gap-2">
            <b class="text-lg">{{ __('بوابة دفع لفين') }}</b>
            <span class="badge badge-warn">{{ __('محاكاة') }}</span>
        </div>
        <div class="card space-y-4" data-lfp-mock="{{ $pay['status'] }}">
            <div class="flex items-start justify-between gap-3">
                <div class="min-w-0">
                    <div class="text-xs text-slate-500">{{ __('الدفع إلى') }}</div>
                    <div class="truncate font-semibold">{{ $payee ?? __('المتجر') }}</div>
                    <div class="mt-0.5 text-xs text-slate-500"><bdi dir="ltr" class="font-mono">{{ $pay['merchant_reference'] }}</bdi></div>
                </div>
                <div class="text-end">
                    <div class="text-2xl font-extrabold tabular-nums"><bdi>{{ number_format($pay['amount'] / 100, 2) }}</bdi></div>
                    <div class="text-xs text-slate-500">{{ __('ر.س') }} · {{ $label }}</div>
                </div>
            </div>
            @if (! $open)
                <p class="rounded-xl bg-slate-100 p-3 text-center text-sm dark:bg-slate-800" role="status">{{ __('لم تعد هذه الدفعة تنتظر الدفع.') }}</p>
            @else
                @if (! empty($pay['last_payment_error']))
                    {{-- رفض سابق لا يُنهي الدفعة: السبب وعدد المحاولات الباقية (TAS-3423 لدى لفين) --}}
                    <p class="rounded-xl border border-slate-300 p-3 text-sm dark:border-slate-600" role="alert" data-mock-retry>{{ $pay['last_payment_error']['message'] }} {{ __('جرّب بطاقة أخرى. المحاولات الباقية: :n', ['n' => $pay['attempts_remaining']]) }}</p>
                @endif
                <form method="POST" action="{{ route('store.lfp.mock.decide', $pay['id'], false) }}" class="space-y-3">@csrf
                    @if ($bnpl)
                        <p class="text-sm text-slate-600 dark:text-slate-300">{{ __('قسّمها على :n دفعات بلا فوائد.', ['n' => $m === 'tabby' ? 4 : 3]) }}</p>
                        <button name="action" value="pay" class="btn btn-primary w-full" data-mock-pay>{{ __('موافقة') }}</button>
                        <button name="action" value="decline" class="btn btn-ghost w-full border border-slate-300 dark:border-slate-700" data-mock-decline>{{ __('رفض') }}</button>
                    @elseif ($m === 'apple_pay')
                        <input type="hidden" name="card" value="4111111111114242">
                        <button name="action" value="pay" class="btn w-full bg-black text-white hover:bg-black/85 dark:bg-white dark:text-black" data-mock-pay>{{ __('الدفع بـ Apple Pay') }}</button>
                    @else
                        <label class="block text-xs">
                            <span class="mb-1 block text-slate-500">{{ __('رقم البطاقة') }}</span>
                            <input name="card" class="input w-full font-mono tabular-nums" dir="ltr" inputmode="numeric" maxlength="23" value="{{ $m === 'mada' ? '4464 0400 0000 0007' : '4111 1111 1111 1111' }}" data-mock-card>
                        </label>
                        <p class="text-xs text-slate-500">{{ __('بطاقة تنتهي بـ :a تُرفض، وبـ :b رصيدها لا يكفي، وغيرها تنجح.', ['a' => '0002', 'b' => '9995']) }}</p>
                        <button name="action" value="pay" class="btn btn-primary w-full" data-mock-pay>{{ __('ادفع') }} · <bdi class="tabular-nums">{{ number_format($pay['amount'] / 100, 2) }}</bdi> {{ __('ر.س') }}</button>
                    @endif
                    <button name="action" value="cancel" class="w-full text-center text-sm text-slate-500 hover:underline" data-mock-cancel>{{ ($billing ?? false) ? __('إلغاء والعودة') : __('إلغاء والعودة إلى المتجر') }}</button>
                </form>
            @endif
            <p class="text-xs text-slate-500">{{ __('وضع المحاكاة: لا يُخصم أي مبلغ.') }}</p>
        </div>
    </div>
</body>
</html>
