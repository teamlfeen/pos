<!DOCTYPE html>
<html class="cs-fluid" lang="{{ app()->getLocale() }}" dir="{{ \App\Support\Locales::dir() }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    @include('screens.app-meta', ['manifest' => route('screens.code.manifest')])
    <meta name="robots" content="noindex">
    <link rel="icon" type="image/png" href="{{ asset('brand/favicon.png') }}">
    <title>{{ __('ربط شاشة العميل') }} — {{ \App\Support\Brand::name() }}</title>
    <script>
        if (localStorage.theme === 'dark' || (!('theme' in localStorage) && matchMedia('(prefers-color-scheme: dark)').matches)) {
            document.documentElement.classList.add('dark');
        }
    </script>
    <link rel="preload" href="/fonts/cairo/arabic.woff2" as="font" type="font/woff2" crossorigin>
    @vite(['resources/css/app.css'])
</head>
{{-- الرابط الموحد لشاشة العميل (TAS-3406): كود يكتبه الكاشير في نقطة البيع، أو كود الصندوق يُكتب هنا فيصل طلب ربط --}}
<body style="padding: max(1.5rem, env(safe-area-inset-top)) max(1.5rem, env(safe-area-inset-right)) max(1.5rem, env(safe-area-inset-bottom)) max(1.5rem, env(safe-area-inset-left))" class="flex min-h-dvh items-center justify-center bg-slate-50 p-6 font-sans text-slate-900 antialiased dark:bg-slate-950 dark:text-slate-100">
<form method="POST" action="{{ route('locale') }}" class="fixed end-4 top-4">@csrf
    <input type="hidden" name="locale" value="{{ app()->getLocale() === 'en' ? 'ar' : 'en' }}">
    <button class="rounded-full border border-slate-200 px-4 py-1.5 text-sm font-medium hover:bg-slate-100 dark:border-slate-700 dark:hover:bg-slate-800" lang="{{ app()->getLocale() === 'en' ? 'ar' : 'en' }}">{{ app()->getLocale() === 'en' ? 'العربية' : 'English' }}</button>
</form>
<main class="w-full max-w-md text-center">
    <div class="text-lg font-bold">{{ \App\Support\Brand::name() }}</div>
    <div class="text-sm text-slate-500">{{ __('ربط شاشة العميل') }}</div>

    <div class="mt-8 rounded-3xl border border-slate-200 bg-white p-8 dark:border-slate-800 dark:bg-slate-900">
        <div class="text-slate-500">{{ __('اكتب هذا الكود في نقطة البيع') }}</div>
        <div class="my-4 text-6xl font-black tabular-nums tracking-wider sm:text-7xl" dir="ltr" data-code>{{ substr($p->short_code, 0, 3) }} {{ substr($p->short_code, 3) }}</div>
        <p class="text-sm text-slate-500">{{ __('في نقطة البيع: «شاشة العميل» ثم «كود الشاشة». الكود صالح :m دقائق ويتجدد وحده.', ['m' => \App\Models\DisplayPairing::TTL_MINUTES]) }}</p>
        <div class="mt-4 flex items-center justify-center gap-2 text-sm text-slate-500">
            <span class="size-2 animate-pulse rounded-full bg-slate-400"></span>{{ __('بانتظار الكاشير…') }}
        </div>
    </div>

    <form method="POST" action="{{ route('screens.request') }}" class="mt-4 rounded-3xl border border-slate-200 bg-white p-6 text-start dark:border-slate-800 dark:bg-slate-900">
        @csrf
        <label for="code" class="block font-semibold">{{ __('أو اكتب كود الصندوق') }}</label>
        <p class="mt-1 text-sm text-slate-500">{{ __('يظهر في نقطة البيع عند «ربط جهاز آخر»، ثم يوافق الكاشير على الطلب.') }}</p>
        <div class="mt-3 flex gap-2">
            <input id="code" name="code" inputmode="numeric" autocomplete="off" maxlength="9" dir="ltr" value="{{ old('code') }}"
                   class="input min-w-0 flex-1 text-center text-2xl font-bold tabular-nums tracking-widest" placeholder="000 000" aria-describedby="codeErr">
            <button type="submit" class="btn btn-primary">{{ __('إرسال') }}</button>
        </div>
        @error('code')
            <p id="codeErr" class="mt-2 text-sm font-semibold text-red-600 dark:text-red-400" role="alert">{{ $message }}</p>
        @enderror
    </form>

    @include('screens.install-guide')
</main>
<script>
(() => {
    // الربط يكتمل في نقطة البيع: الشاشة تنتقل إلى شاشتها، وعند انتهاء الكود تأخذ كودًا جديدًا
    const status = @json(route('screens.pair.status', $p->token)), screen = @json(route('screens.show', $p->secret));
    const poll = async () => {
        try {
            const r = await fetch(status, {headers: {Accept: 'application/json'}, cache: 'no-store'});
            const {status: s} = await r.json();
            if (s === 'paired') return location.replace(screen);
            // لا تُحدَّث الصفحة وهو يكتب كود الصندوق
            if (s !== 'pending' && !document.getElementById('code').value) return location.reload();
        } catch {}
        setTimeout(poll, 2000);
    };
    setTimeout(poll, 2000);
})();
</script>
</body>
</html>
