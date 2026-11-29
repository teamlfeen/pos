@php $invite ??= false; $title = $invite ? __('تفعيل حسابك') : __('تعيين كلمة مرور جديدة'); @endphp
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" dir="{{ \App\Support\Locales::dir() }}">
<head>
    <link rel="icon" type="image/png" href="{{ asset('brand/favicon.png') }}">
    <link rel="apple-touch-icon" href="{{ asset('brand/apple-touch-icon.png') }}">
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $title }} — {{ config('app.name') }}</title>
    <script>
        if (localStorage.theme === 'dark' || (!('theme' in localStorage) && matchMedia('(prefers-color-scheme: dark)').matches)) {
            document.documentElement.classList.add('dark');
        }
    </script>
    <link rel="preload" href="/fonts/cairo/arabic.woff2" as="font" type="font/woff2" crossorigin>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="grid min-h-screen place-items-center bg-gradient-to-br from-brand-50 to-slate-100 p-4 font-sans text-slate-800 dark:from-slate-950 dark:to-slate-900 dark:text-slate-100">
    <div class="w-full max-w-sm">
        <div class="mb-6 text-center">
            <x-brand-mark class="mx-auto mb-3 grid size-14 place-items-center rounded-2xl bg-brand-600 text-2xl font-bold text-on-brand" />
            <h1 class="text-xl font-bold">{{ $title }}</h1>
            <p class="text-sm text-slate-500">@if ($invite && $name){{ __('مرحبًا :name، اختر كلمة مرور لحسابك.', ['name' => $name]) }}@else{{ __('نظام نقاط البيع والمخزون') }}@endif</p>
        </div>
        @if (session('status'))
            <div class="mb-4 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800 dark:border-emerald-900 dark:bg-emerald-950 dark:text-emerald-200">{{ session('status') }}</div>
        @endif
        @if ($invite && ! $valid)
        <div class="card space-y-2 text-center">
            <p class="font-semibold">{{ __('رابط الدعوة غير صالح أو انتهت مدته.') }}</p>
            <p class="text-sm text-slate-500">{{ __('اطلب من مدير المتجر إرسال دعوة جديدة، أو عيّن كلمة المرور من «نسيت كلمة المرور» إن كان حسابك مفعّلًا.') }}</p>
        </div>
        @else
        <form method="POST" action="{{ $invite ? route('invite.accept') : route('password.update') }}" class="card space-y-4">
            @csrf
            <input type="hidden" name="token" value="{{ $token }}">
            @if ($invite || $email !== '')
                {{-- البريد يأتي من الرابط نفسه (والرمز مرتبط به)، فلا حقل له --}}
                <input type="hidden" name="email" value="{{ old('email', $email) }}">
                @unless ($invite)<p class="text-sm text-slate-500">{{ __('الحساب:') }} <span dir="ltr" class="font-medium text-slate-700 dark:text-slate-200">{{ $email }}</span></p>@endunless
                @error('email')<p class="text-sm text-red-600">{{ $message }}</p>@enderror
            @else
            <div>
                <label class="label" for="email">{{ __('البريد الإلكتروني') }}</label>
                <input id="email" name="email" type="email" value="{{ old('email', $email) }}" class="input" required dir="ltr">
                @error('email')<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror
            </div>
            @endif
            <div>
                <label class="label" for="password">{{ $invite ? __('كلمة المرور') : __('كلمة المرور الجديدة') }}</label>
                <input id="password" name="password" type="password" class="input" required autofocus autocomplete="new-password" dir="ltr">
                @error('password')<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror
                <p class="mt-1 text-xs text-slate-500">{{ __('8 أحرف على الأقل، فيها حروف وأرقام.') }}</p>
            </div>
            <div>
                <label class="label" for="password_confirmation">{{ __('تأكيد كلمة المرور') }}</label>
                <input id="password_confirmation" name="password_confirmation" type="password" class="input" required autocomplete="new-password" dir="ltr">
            </div>
            <button class="btn btn-primary w-full">{{ $invite ? __('تفعيل الحساب والدخول') : __('حفظ كلمة المرور') }}</button>
        </form>
        @endif
        <p class="mt-4 text-center text-sm"><a href="{{ route('login') }}" class="text-slate-500 hover:underline">{{ __('العودة إلى تسجيل الدخول') }}</a></p>
    </div>
</body>
</html>
