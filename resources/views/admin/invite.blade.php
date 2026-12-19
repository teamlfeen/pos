<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" dir="{{ \App\Support\Locales::dir() }}">
<head>
    <link rel="icon" type="image/png" href="{{ asset('brand/favicon.png') }}">
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>{{ __('تفعيل حساب لوحة المنصة') }} — {{ __('لفين') }}</title>
    <script>
        if (localStorage.theme === 'dark' || (!('theme' in localStorage) && matchMedia('(prefers-color-scheme: dark)').matches)) {
            document.documentElement.classList.add('dark');
        }
    </script>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
{{-- قبول دعوة فريق المنصة (TAS-3177) --}}
<body class="grid min-h-screen place-items-center bg-slate-50 p-4 font-sans text-slate-800 antialiased dark:bg-slate-950 dark:text-slate-100">
    <main class="w-full max-w-sm py-10" data-admin-invite>
        <x-lfeen-logo class="mb-8 h-8 w-auto" />
        @if ($valid)
            <h1 class="text-2xl font-extrabold">{{ __('أهلًا :name', ['name' => $admin->name]) }}</h1>
            <p class="mt-1 text-sm text-slate-500">{{ __('انضممت إلى فريق منصة لفين في قسم «:dept» بدور «:role». عيّن كلمة مرورك لتفعيل حسابك.', ['dept' => __($admin->department?->name ?? '—'), 'role' => __($admin->role?->name ?? '—')]) }}</p>
            <form method="POST" action="{{ route('admin.invite.accept', [$admin->id, $token]) }}" class="mt-6 space-y-4">
                @csrf
                <div>
                    <label class="label" for="email">{{ __('البريد الإلكتروني') }}</label>
                    <input id="email" class="input" value="{{ $admin->email }}" dir="ltr" disabled autocomplete="username">
                </div>
                <div>
                    <label class="label" for="password">{{ __('كلمة المرور') }}</label>
                    <input id="password" name="password" type="password" class="input" required minlength="10" dir="ltr" autocomplete="new-password">
                    <p class="mt-1 text-xs text-slate-500">{{ __('10 أحرف على الأقل، فيها حرف كبير وحرف صغير ورقم.') }}</p>
                    @error('password')<p class="mt-1 text-xs text-rose-600 dark:text-rose-400">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label class="label" for="password_confirmation">{{ __('تأكيد كلمة المرور') }}</label>
                    <input id="password_confirmation" name="password_confirmation" type="password" class="input" required dir="ltr" autocomplete="new-password">
                </div>
                <button class="btn btn-primary w-full">{{ __('تفعيل الحساب') }}</button>
            </form>
        @else
            <h1 class="text-2xl font-extrabold">{{ __('الرابط غير صالح') }}</h1>
            <p class="mt-2 text-sm text-slate-500">{{ __('رابط الدعوة غير صالح أو انتهت مدته. اطلب من مدير المنصة إرسال دعوة جديدة.') }}</p>
            <a href="{{ route('admin.login') }}" class="btn btn-ghost mt-6">{{ __('صفحة الدخول') }}</a>
        @endif
    </main>
</body>
</html>
