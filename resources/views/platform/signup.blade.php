@php $en = app()->getLocale() === 'en'; @endphp
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" dir="{{ $en ? 'ltr' : 'rtl' }}">
<head>
    <link rel="icon" type="image/png" href="{{ asset('brand/favicon.png') }}">
    <link rel="apple-touch-icon" href="{{ asset('brand/apple-touch-icon.png') }}">
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ __('تسجيل متجر جديد') }} — {{ config('app.name') }}</title>
    <script>
        if (localStorage.theme === 'dark' || (!('theme' in localStorage) && matchMedia('(prefers-color-scheme: dark)').matches)) {
            document.documentElement.classList.add('dark');
        }
    </script>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen bg-slate-50 font-sans text-slate-800 antialiased dark:bg-slate-950 dark:text-slate-100">
<div class="mx-auto max-w-xl px-4 py-10">
    <a href="{{ route($en ? 'welcome.en' : 'welcome') }}" class="mb-6 flex items-center justify-center gap-2 font-bold">
        <x-brand-mark class="grid size-10 place-items-center rounded-xl bg-brand-600 text-lg text-on-brand" />
        <span class="text-lg">{{ config('app.name') }}</span>
    </a>
    <h1 class="text-center text-2xl font-extrabold">{{ __('سجّل متجرك') }}</h1>
    <p class="mt-1 text-center text-sm text-slate-500">{{ __('اشتراك واحد بكل المزايا، ومعه ضمان استرداد كامل لمدة سنتين.') }}</p>

    <form method="POST" action="{{ route('signup') }}" class="card mt-6 grid gap-4 sm:grid-cols-2" novalidate>
        @csrf
        @if ($en)<input type="hidden" name="lang" value="en">@endif
        @if ($errors->any())
            <div class="rounded-xl border border-red-300 bg-red-50 p-3 text-sm text-red-700 sm:col-span-2 dark:border-red-900 dark:bg-red-950/40 dark:text-red-300" role="alert">{{ __('راجع الحقول المظللة ثم أعد المحاولة.') }}</div>
        @endif
        @if ($plans->count() === 1)
            @php $plan = $plans->first(); @endphp
            <input type="hidden" name="plan" value="{{ $plan->code }}">
            <div class="sm:col-span-2" data-single-plan>
                <span class="label">{{ __('الاشتراك') }}</span>
                <div @class(['grid gap-2', 'sm:grid-cols-3' => count($plan->cycles()) === 3, 'sm:grid-cols-2' => count($plan->cycles()) === 2])>
                    @foreach ($plan->cycles() as $c)
                        <label class="relative flex cursor-pointer flex-col rounded-xl border border-slate-200 p-3 has-[:checked]:border-slate-900 has-[:checked]:ring-1 has-[:checked]:ring-slate-900 dark:border-slate-700 dark:has-[:checked]:border-white dark:has-[:checked]:ring-white" data-cycle-card="{{ $c }}">
                            <span class="flex items-center gap-2 font-bold"><input type="radio" name="cycle" value="{{ $c }}" @checked(old('cycle', in_array($cycle, $plan->cycles(), true) ? $cycle : $plan->cycles()[0]) === $c)> {{ __(\App\Models\Subscription::CYCLES[$c]) }}</span>
                            <span class="mt-1 text-sm"><bdi class="font-bold">{{ number_format($plan->perMonth($c), $plan->perMonth($c) == floor($plan->perMonth($c)) ? 0 : 2) }}</bdi> <x-sar /> {{ __('/ شهريًا') }}</span>
                            <span class="mt-0.5 text-xs text-slate-500">@if ($c === 'monthly'){{ __('يُدفع كل شهر') }}@else<bdi>{{ number_format($plan->price($c)) }}</bdi> <x-sar /> {{ $c === 'yearly' ? __('كل سنة') : __('كل سنتين') }}@endif</span>
                            @if ($plan->savingPct($c) > 0)<span class="absolute end-2 top-2 badge">{{ __('وفّر :pct%', ['pct' => $plan->savingPct($c)]) }}</span>@endif
                        </label>
                    @endforeach
                </div>
                @error('cycle')<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror
                <p class="mt-2 text-xs text-slate-500">{{ app(\App\Payments\HyperPay::class)->enabled() ? __('متجرك جاهز فور التسجيل، وتكمل الدفع خلال :days أيام بمدى أو بطاقة ائتمانية أو Apple Pay أو بالتحويل البنكي. الأسعار لا تشمل ضريبة القيمة المضافة.', ['days' => $paymentDays]) : __('متجرك جاهز فور التسجيل، وتكمل الدفع بالتحويل البنكي خلال :days أيام. الأسعار لا تشمل ضريبة القيمة المضافة.', ['days' => $paymentDays]) }}</p>
            </div>
        @else
            <div class="sm:col-span-2">
                <span class="label">{{ __('الباقة') }}</span>
                <div @class(['grid gap-2', 'sm:grid-cols-3' => $plans->count() >= 3, 'sm:grid-cols-2' => $plans->count() < 3])>
                    @foreach ($plans as $plan)
                        <label class="flex cursor-pointer flex-col rounded-xl border border-slate-200 p-3 has-[:checked]:border-slate-900 has-[:checked]:ring-1 has-[:checked]:ring-slate-900 dark:border-slate-700 dark:has-[:checked]:border-white dark:has-[:checked]:ring-white">
                            <span class="flex items-center gap-2 font-bold"><input type="radio" name="plan" value="{{ $plan->code }}" @checked(old('plan', $selected) === $plan->code)> {{ $plan->label('name') }}</span>
                            <span class="mt-1 text-xs text-slate-500"><bdi>{{ number_format($plan->price_monthly) }}</bdi> <x-sar /> {{ __('شهريًا') }}</span>
                        </label>
                    @endforeach
                </div>
            </div>
            <div class="sm:col-span-2">
                <span class="label">{{ __('دورة الدفع') }}</span>
                <div class="flex gap-4 text-sm">
                    <label class="flex items-center gap-2"><input type="radio" name="cycle" value="monthly" @checked(old('cycle', $cycle) === 'monthly')> {{ __('شهري') }}</label>
                    <label class="flex items-center gap-2"><input type="radio" name="cycle" value="yearly" @checked(old('cycle', $cycle) === 'yearly')> {{ __('سنوي') }}</label>
                    <label class="flex items-center gap-2"><input type="radio" name="cycle" value="biennial" @checked(old('cycle', $cycle) === 'biennial')> {{ __('سنتان') }}</label>
                </div>
            </div>
        @endif
        @error('plan')<p class="-mt-3 text-sm text-red-600 sm:col-span-2">{{ $message }}</p>@enderror
        @foreach ([
            ['store_name', 'اسم المتجر', 'text', 'organization', false, true],
            ['owner_name', 'اسمك', 'text', 'name', false, false],
            ['phone', 'رقم الجوال', 'tel', 'tel', true, false],
            ['email', 'البريد الإلكتروني', 'email', 'email', true, true],
            ['city', 'المدينة (اختياري)', 'text', 'address-level2', false, false],
            ['password', 'كلمة المرور', 'password', 'new-password', true, false],
            ['password_confirmation', 'تأكيد كلمة المرور', 'password', 'new-password', true, false],
        ] as [$name, $label, $type, $auto, $ltr, $wide])
            <div @class(['sm:col-span-2' => $wide])>
                <label class="label" for="{{ $name }}">{{ __($label) }}</label>
                <input id="{{ $name }}" name="{{ $name }}" type="{{ $type }}" autocomplete="{{ $auto }}" @if ($ltr) dir="ltr" @endif
                    @unless ($type === 'password') value="{{ old($name) }}" @endunless
                    @if ($name === 'phone') placeholder="05XXXXXXXX" inputmode="numeric" maxlength="10" @endif
                    @if ($name !== 'city') required @endif
                    @class(['input', 'border-red-500' => $errors->has($name)])>
                @error($name)<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror
                @if ($name === 'password')<p class="mt-1 text-xs text-slate-500">{{ __('8 أحرف على الأقل، فيها حروف وأرقام.') }}</p>@endif
            </div>
        @endforeach
        <label class="flex items-start gap-2 text-sm sm:col-span-2">
            <input type="checkbox" name="terms" value="1" class="mt-1" @checked(old('terms'))>
            <span>{{ __('أوافق على') }} <a href="{{ route($en ? 'terms.en' : 'terms') }}" target="_blank" class="font-medium underline">{{ __('الشروط والأحكام وسياسة الاسترداد') }}</a>.</span>
        </label>
        @error('terms')<p class="-mt-3 text-sm text-red-600 sm:col-span-2">{{ $message }}</p>@enderror
        <button class="btn btn-primary w-full py-3 sm:col-span-2">{{ __('إنشاء المتجر') }}</button>
    </form>
    <p class="mt-4 text-center text-sm text-slate-500">{{ __('لديك حساب؟') }} <a href="{{ app()->getLocale() === 'en' ? route('login.en') : route('login') }}" class="font-medium text-slate-900 underline dark:text-white">{{ __('سجّل الدخول') }}</a></p>
    <p class="mt-3 flex justify-center gap-4 text-sm text-slate-500">
        <a href="{{ route($en ? 'signup' : 'signup.en', request()->only('plan', 'cycle')) }}" hreflang="{{ $en ? 'ar' : 'en' }}" lang="{{ $en ? 'ar' : 'en' }}" class="hover:underline">{{ $en ? 'العربية' : 'English' }}</a>
        <button type="button" onclick="toggleTheme()" class="text-sm text-slate-500 hover:underline">{{ __('تبديل الوضع الفاتح/الداكن') }}</button>
    </p>
</div>
</body>
</html>
