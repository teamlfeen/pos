<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>نسيت كلمة المرور — {{ config('app.name') }}</title>
    <script>
        if (localStorage.theme === 'dark' || (!('theme' in localStorage) && matchMedia('(prefers-color-scheme: dark)').matches)) {
            document.documentElement.classList.add('dark');
        }
    </script>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="grid min-h-screen place-items-center bg-gradient-to-br from-brand-50 to-slate-100 p-4 font-sans text-slate-800 dark:from-slate-950 dark:to-slate-900 dark:text-slate-100">
    <div class="w-full max-w-sm">
        <div class="mb-6 text-center">
            <div class="mx-auto mb-3 grid size-14 place-items-center rounded-2xl bg-brand-600 text-2xl font-bold text-on-brand">س</div>
            <h1 class="text-xl font-bold">نسيت كلمة المرور</h1>
            <p class="text-sm text-slate-500">نظام نقاط البيع والمخزون</p>
        </div>
        @if (session('status'))
            <div class="mb-4 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800 dark:border-emerald-900 dark:bg-emerald-950 dark:text-emerald-200">{{ session('status') }}</div>
        @endif
        <form method="POST" action="{{ route('password.email') }}" class="card space-y-4">
            @csrf
            <p class="text-sm text-slate-500">اكتب بريدك المسجل، وسنرسل لك رابطًا لتعيين كلمة مرور جديدة.</p>
            <div>
                <label class="label" for="email">البريد الإلكتروني</label>
                <input id="email" name="email" type="email" value="{{ old('email') }}" class="input" required autofocus dir="ltr">
                @error('email')<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror
            </div>
            <button class="btn btn-primary w-full">إرسال الرابط</button>
        </form>
        <p class="mt-4 text-center text-sm"><a href="{{ route('login') }}" class="text-slate-500 hover:underline">العودة إلى تسجيل الدخول</a></p>
    </div>
</body>
</html>
