@php
    // صفحة خطأ موحدة بلغة الواجهة؛ نص الاستثناء يظهر فقط إذا كان عربيًا (كتبه التطبيق للمستخدم) وله ترجمة في غير العربية
    $code = isset($exception) && method_exists($exception, 'getStatusCode') ? $exception->getStatusCode() : 500;
    $pages = [
        401 => ['سجّل الدخول للمتابعة', 'هذه الصفحة تحتاج إلى تسجيل الدخول.'],
        403 => ['لا تملك صلاحية', 'ليست لديك صلاحية لفتح هذه الصفحة. اطلبها من مدير المتجر.'],
        404 => ['الصفحة غير موجودة', 'ربما حُذفت الصفحة أو تغيّر رابطها.'],
        419 => ['انتهت صلاحية الصفحة', 'حدّث الصفحة ثم أعد المحاولة.'],
        429 => ['طلبات كثيرة', 'انتظر دقيقة ثم أعد المحاولة.'],
        503 => ['الخدمة متوقفة مؤقتًا', 'نجري صيانة قصيرة. أعد المحاولة بعد قليل.'],
    ];
    [$title, $text] = $pages[$code] ?? ($code >= 500 ? ['حدث خطأ', 'حدث خطأ غير متوقع. أعد المحاولة بعد قليل.'] : ['تعذّر فتح الصفحة', 'تحقق من الرابط ثم أعد المحاولة.']);
    $message = isset($exception) ? $exception->getMessage() : '';
    [$title, $text] = [__($title), __($text)];
    if (preg_match('/\p{Arabic}/u', $message) && (app()->getLocale() === 'ar' || __($message) !== $message)) {
        $text = __($message);
    }
@endphp
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" dir="{{ \App\Support\Locales::dir() }}">
<head>
    <link rel="icon" type="image/png" href="{{ asset('brand/favicon.png') }}">
    <link rel="apple-touch-icon" href="{{ asset('brand/apple-touch-icon.png') }}">
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $title }} — {{ \App\Support\Brand::name() }}</title>
    <script>
        if (localStorage.theme === 'dark' || (!('theme' in localStorage) && matchMedia('(prefers-color-scheme: dark)').matches)) {
            document.documentElement.classList.add('dark');
        }
    </script>
    <link rel="preload" href="/fonts/cairo/arabic.woff2" as="font" type="font/woff2" crossorigin>
    @vite(['resources/css/app.css'])
</head>
<body class="grid min-h-screen place-items-center bg-slate-50 px-4 font-sans text-slate-800 antialiased dark:bg-slate-950 dark:text-slate-100">
<main class="w-full max-w-md text-center">
    <p class="text-6xl font-extrabold text-slate-300 dark:text-slate-700"><bdi>{{ $code }}</bdi></p>
    <h1 class="mt-4 text-2xl font-extrabold">{{ $title }}</h1>
    <p class="mt-2 text-slate-600 dark:text-slate-400">{{ $text }}</p>
    <div class="mt-8 flex flex-wrap justify-center gap-3">
        @if ($code === 419 || $code === 429)
            <a href="{{ url()->current() }}" class="btn btn-primary">{{ __('إعادة المحاولة') }}</a>
        @elseif ($code === 401)
            <a href="{{ request()->is('admin', 'admin/*') ? route('admin.login') : route('login') }}" class="btn btn-primary">{{ __('تسجيل الدخول') }}</a>
        @endif
        <a href="{{ request()->is('admin', 'admin/*') ? route('admin.dashboard') : url('/') }}" @class(['btn', 'btn-primary' => ! in_array($code, [401, 419, 429]), 'btn-ghost border border-slate-300 dark:border-slate-700' => in_array($code, [401, 419, 429])])>{{ __('الصفحة الرئيسية') }}</a>
    </div>
</main>
</body>
</html>
