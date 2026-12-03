{{-- صفحة التحقق من البنك (3DS) المحاكية بعد إرسال البطاقة مباشرة إلى البوابة (HYPERPAY_MODE=simulator، TAS-3015) --}}
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" dir="{{ app()->getLocale() === 'ar' ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>3-D Secure — {{ __('محاكاة') }}</title>
    @vite(['resources/css/app.css'])
</head>
<body class="min-h-screen bg-slate-100 p-4 font-sans text-slate-800">
    <div class="mx-auto max-w-sm space-y-4 py-10 text-center" data-sim-3ds>
        <div class="card">
            <p class="text-lg font-bold"><bdi dir="ltr">3-D Secure</bdi></p>
            <p class="mt-1 text-sm text-slate-500">{{ __('وضع المحاكاة: لا يُخصم أي مبلغ.') }}</p>
            <p class="mt-3 text-sm">{{ __('صفحة البنك للتحقق من حامل البطاقة. في الدفع الحقيقي يُطلب هنا رمز التحقق المرسل إلى جوالك.') }}</p>
            <form method="POST" action="{{ route('payments.simulator.3ds.decide', $checkoutId) }}" class="mt-4 grid gap-2">@csrf
                <button name="approve" value="1" class="btn btn-primary w-full" data-sim-approve>{{ __('تأكيد') }}</button>
                <button name="approve" value="0" class="btn btn-ghost w-full border border-slate-300" data-sim-decline>{{ __('إلغاء') }}</button>
            </form>
        </div>
    </div>
</body>
</html>
