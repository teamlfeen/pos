<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <link rel="icon" type="image/png" href="{{ asset('brand/favicon.png') }}">
    <link rel="apple-touch-icon" href="{{ asset('brand/apple-touch-icon.png') }}">
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>دخول إدارة المنصة — {{ config('app.name') }}</title>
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
            <h1 class="text-xl font-bold">{{ config('app.name') }}</h1>
            <p class="text-sm text-slate-500">دخول مشرفي المنصة</p>
        </div>
        <form method="POST" action="{{ route('admin.login') }}" class="card space-y-4">
            @csrf
            <div>
                <label class="label" for="email">البريد الإلكتروني</label>
                <input id="email" name="email" type="email" value="{{ old('email') }}" class="input" required autofocus dir="ltr">
                @error('email')<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror
            </div>
            <div>
                <label class="label" for="password">كلمة المرور</label>
                <input id="password" name="password" type="password" class="input" required dir="ltr">
            </div>
            <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="remember"> تذكرني</label>
            <button class="btn btn-primary w-full">دخول</button>
        </form>
        <button type="button" onclick="toggleTheme()" class="mx-auto mt-4 block text-sm text-slate-500 hover:underline">تبديل الوضع الفاتح/الداكن</button>
    </div>
</body>
</html>
