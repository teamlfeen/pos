{{-- طلب حذف البيانات (أو نسخة منها أو تصحيحها): نموذج عام يصل إلى مشرفي المنصة --}}
@php
    $en = app()->getLocale() === 'en';
    $app = \App\Support\Brand::name();
@endphp
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" dir="{{ $en ? 'ltr' : 'rtl' }}">
<head>
    <link rel="icon" type="image/png" href="{{ asset('brand/favicon.png') }}">
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ __('طلب حذف البيانات') }} — {{ $app }}</title>
    <script>
        if (localStorage.theme === 'dark' || (!('theme' in localStorage) && matchMedia('(prefers-color-scheme: dark)').matches)) {
            document.documentElement.classList.add('dark');
        }
    </script>
    <link rel="preload" href="/fonts/cairo/arabic.woff2" as="font" type="font/woff2" crossorigin>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen bg-white font-sans text-slate-800 antialiased dark:bg-slate-950 dark:text-slate-100">
<a href="#main" class="sr-only focus:not-sr-only focus:absolute focus:start-2 focus:top-2 focus:z-50 focus:rounded-lg focus:bg-white focus:px-3 focus:py-2 focus:text-slate-900">{{ __('تخطَّ إلى المحتوى') }}</a>
<header class="border-b border-slate-200 dark:border-slate-800">
    <div class="mx-auto flex max-w-xl items-center gap-3 px-4 py-3">
        <a href="{{ route($en ? 'welcome.en' : 'welcome') }}" class="flex items-center gap-2 font-bold">
            <x-lfeen-logo class="h-7 w-auto text-slate-950 dark:text-white" />
            <span class="sr-only">{{ \App\Support\Brand::name() }}</span>
        </a>
        <a href="{{ route($en ? 'data-request' : 'data-request.en') }}" hreflang="{{ $en ? 'ar' : 'en' }}" lang="{{ $en ? 'ar' : 'en' }}" class="ms-auto rounded-full px-3 py-1.5 text-sm text-slate-600 hover:bg-slate-100 dark:text-slate-300 dark:hover:bg-slate-800">{{ $en ? 'العربية' : 'English' }}</a>
    </div>
</header>
<main id="main" class="mx-auto max-w-xl px-4 py-10">
    <h1 class="text-3xl font-extrabold">{{ __('طلب حذف البيانات') }}</h1>
    <p class="mt-2 text-sm leading-relaxed text-slate-600 dark:text-slate-400">{{ __('اطلب حذف بياناتك أو نسخة منها أو تصحيحها. نتحقق من هويتك عبر بريدك، ونرد خلال :days يومًا. وإن كنت عميلًا لأحد المتاجر فبياناتك لدى المتجر نفسه، واكتب اسمه ليصله الطلب.', ['days' => \App\Models\DataRequest::REPLY_DAYS]) }}</p>
    @if (session('status'))
        <div role="status" class="mt-6 rounded-xl border border-emerald-300 bg-emerald-50 p-4 text-emerald-800 dark:border-emerald-800 dark:bg-emerald-950/40 dark:text-emerald-300">{{ session('status') }}</div>
    @endif
    <form method="POST" action="{{ route('data-request.store') }}" class="mt-6 space-y-4" novalidate>
        @csrf <input type="hidden" name="lang" value="{{ app()->getLocale() }}">
        <div class="hidden" aria-hidden="true"><input name="website" tabindex="-1" autocomplete="off"></div>
        <fieldset>
            <legend class="label">{{ __('نوع الطلب') }}</legend>
            <div class="grid gap-2 sm:grid-cols-2">
                @foreach (\App\Models\DataRequest::TYPES as $k => $l)
                    <label class="flex cursor-pointer items-center gap-2 rounded-xl border border-slate-200 p-3 text-sm has-[:checked]:border-slate-900 dark:border-slate-700 dark:has-[:checked]:border-white"><input type="radio" name="type" value="{{ $k }}" @checked(old('type', 'delete') === $k)> {{ __($l) }}</label>
                @endforeach
            </div>
        </fieldset>
        <div><label class="label" for="dr-name">{{ __('الاسم') }}</label><input id="dr-name" name="name" class="input" required maxlength="120" value="{{ old('name') }}" autocomplete="name">@error('name')<p class="mt-1 text-sm text-rose-600">{{ $message }}</p>@enderror</div>
        <div><label class="label" for="dr-email">{{ __('البريد الإلكتروني') }}</label><input id="dr-email" name="email" type="email" class="input" dir="ltr" required maxlength="150" value="{{ old('email') }}" autocomplete="email">@error('email')<p class="mt-1 text-sm text-rose-600">{{ $message }}</p>@enderror</div>
        <div class="grid gap-4 sm:grid-cols-2">
            <div><label class="label" for="dr-phone">{{ __('الجوال (اختياري)') }}</label><input id="dr-phone" name="phone" class="input" dir="ltr" inputmode="tel" maxlength="20" value="{{ old('phone') }}" autocomplete="tel"></div>
            <div><label class="label" for="dr-store">{{ __('اسم المتجر (اختياري)') }}</label><input id="dr-store" name="store_name" class="input" maxlength="150" value="{{ old('store_name') }}"></div>
        </div>
        <div><label class="label" for="dr-msg">{{ __('التفاصيل (اختياري)') }}</label><textarea id="dr-msg" name="message" rows="3" class="input" maxlength="2000">{{ old('message') }}</textarea></div>
        <label class="flex items-start gap-2 text-sm"><input type="checkbox" name="confirm" value="1" class="mt-1" required @checked(old('confirm'))> <span>{{ __('أؤكد أن الطلب يخص بياناتي أو أني مخوّل به، وأوافق على استخدام هذه البيانات للرد عليه فقط.') }}</span></label>
        @error('confirm')<p class="text-sm text-rose-600">{{ $message }}</p>@enderror
        <button class="btn btn-primary w-full">{{ __('إرسال الطلب') }}</button>
    </form>
</main>
@include('platform.partials.legal-footer')
</body>
</html>
