{{-- صفحة التحقق من الدفع (3-D Secure للبطاقة، ورمز الجوال لتابي وتمارا) كصفحة البنك، في المحاكيات قبل صفحة النتيجة (TAS-3036).
     $action: عنوان القرار (action=verify أو $cancel، مع code)، و$merchant، و$amount، و$last4 و$brand للبطاقة، و$bnpl، و$code رمز التجربة الظاهر --}}
@php
    $bnpl = $bnpl ?? false;
    $cancel = $cancel ?? 'cancel';
    $title = $bnpl ? __('تأكيد الدفع بالتقسيط') : __('التحقق من البطاقة');
@endphp
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" dir="{{ app()->getLocale() === 'ar' ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>{{ $title }} — {{ __('محاكاة') }}</title>
    @include('store.theme-init', ['mode' => 'toggle'])
    <link rel="preload" href="/fonts/cairo/arabic.woff2" as="font" type="font/woff2" crossorigin>
    @vite(['resources/css/app.css'])
</head>
<body class="min-h-screen bg-slate-100 p-4 font-sans text-slate-800 dark:bg-slate-950 dark:text-slate-100">
    <main class="mx-auto max-w-sm space-y-4 py-8" data-pay-verify="{{ $bnpl ? 'bnpl' : 'card' }}">
        <div class="flex items-center justify-between gap-2">
            <div class="flex items-center gap-2">
                <svg class="h-5 w-5 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><rect x="4" y="10" width="16" height="11" rx="2"/><path d="M8 10V7a4 4 0 0 1 8 0v3"/></svg>
                <b class="text-lg">{{ $title }}</b>
            </div>
            <span class="badge badge-warn">{{ __('محاكاة') }}</span>
        </div>

        <div class="card space-y-4">
            <dl class="divide-y divide-slate-200 text-sm dark:divide-slate-800">
                <div class="flex items-center justify-between gap-3 pb-2">
                    <dt class="text-slate-500">{{ __('الدفع إلى') }}</dt>
                    <dd class="min-w-0 truncate font-semibold">{{ $merchant }}</dd>
                </div>
                <div class="flex items-center justify-between gap-3 py-2">
                    <dt class="text-slate-500">{{ __('المبلغ') }}</dt>
                    <dd class="font-bold tabular-nums"><bdi>{{ number_format((float) $amount, 2) }}</bdi> {{ __('ر.س') }}</dd>
                </div>
                @if (! $bnpl && $last4)
                    <div class="flex items-center justify-between gap-3 pt-2">
                        <dt class="text-slate-500">{{ __('البطاقة') }}</dt>
                        <dd class="whitespace-nowrap">@if ($brand){{ $brand }} · @endif<bdi dir="ltr" class="font-mono tabular-nums" data-verify-last4>•••• {{ $last4 }}</bdi></dd>
                    </div>
                @endif
            </dl>

            <p class="text-sm text-slate-600 dark:text-slate-300">
                {{ $bnpl ? __('أرسلنا رمز تحقق إلى جوالك. أدخله لتأكيد خطة الدفع.') : __('أرسل البنك رمز تحقق إلى جوالك المسجل لديه. أدخله لإتمام الدفع.') }}
            </p>

            <p class="rounded-xl border border-dashed border-slate-300 p-3 text-center text-sm dark:border-slate-700">
                {{ __('رمز التجربة') }}: <bdi dir="ltr" class="font-mono text-base font-bold tracking-[0.3em]" data-sim-code>{{ $code }}</bdi>
            </p>

            <form method="POST" action="{{ $action }}" class="space-y-3">@csrf
                <label class="block text-sm">
                    <span class="mb-1 block text-slate-500">{{ __('رمز التحقق') }}</span>
                    <input name="code" class="input w-full text-center font-mono text-lg tracking-[0.3em] tabular-nums" dir="ltr" inputmode="numeric" autocomplete="one-time-code" pattern="[0-9]{6}" maxlength="6" required autofocus data-verify-code>
                </label>
                <button name="action" value="verify" class="btn btn-primary w-full" data-verify-confirm>{{ __('تأكيد') }}</button>
                <button name="action" value="{{ $cancel }}" formnovalidate class="btn btn-ghost w-full border border-slate-300 dark:border-slate-700" data-verify-cancel>{{ __('إلغاء') }}</button>
            </form>
            <p class="text-xs text-slate-500">{{ __('وضع المحاكاة: لا يُخصم أي مبلغ.') }}</p>
        </div>
    </main>
</body>
</html>
