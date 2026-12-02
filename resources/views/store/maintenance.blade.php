{{-- صفحة الصيانة (TAS-2920): يراها العميل بدل المتجر حين يضعه التاجر في «صيانة». يصممها التاجر من «صفحة الصيانة»، وبلا تصميم قالب جاهز --}}
@php
    $p = $store->maintenancePage();
    $lang = app()->getLocale();
    $other = $lang === 'ar' ? 'en' : 'ar';
    $logo = $est->logoUrl();
    $image = $p['image'] ? $store->bannerUrl($p['image']) : null;
    $back = $store->returnAt();
    $phone = $p['phone'] ?: $store->phone;
    $wa = $p['whatsapp'] ? \App\Support\Countries::intl($p['whatsapp']) : null;
    $notify = $p['notify'];
@endphp
<!DOCTYPE html>
<html lang="{{ $lang }}" dir="{{ $lang === 'ar' ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="robots" content="noindex">
    <title>{{ $store->maintenanceText('title') }} — {{ $store->title() }}</title>
    @if ($logo)<link rel="icon" type="image/png" href="{{ $est->tabIconUrl('light') }}" media="(prefers-color-scheme: light)"><link rel="icon" type="image/png" href="{{ $est->tabIconUrl('dark') }}" media="(prefers-color-scheme: dark)">@endif
    <script>
        if (localStorage.theme === 'dark' || (!('theme' in localStorage) && matchMedia('(prefers-color-scheme: dark)').matches)) {
            document.documentElement.classList.add('dark');
        }
    </script>
    <link rel="preload" href="/fonts/cairo/arabic.woff2" as="font" type="font/woff2" crossorigin>
    @vite(['resources/css/app.css'])
    @include('partials.surface-theme', ['surface' => 'store'])
</head>
<body class="flex min-h-svh flex-col bg-slate-50 font-sans text-slate-800 dark:bg-slate-950 dark:text-slate-100" data-maintenance>
    @if ($preview)
        <div class="sticky top-0 z-40 flex min-h-8 flex-wrap items-center justify-center gap-x-3 bg-slate-900 px-4 py-1.5 text-center text-xs font-medium text-white dark:bg-white dark:text-slate-900" data-preview-bar>
            <span>{{ $store->maintenance ? __('معاينة: هذه صفحة الصيانة التي يراها العملاء الآن.') : __('معاينة صفحة الصيانة: يراها العملاء حين تضع المتجر في «صيانة».') }}</span>
            <a href="{{ $store->url() }}" class="font-bold underline underline-offset-2">{{ __('عرض المتجر') }}</a>
        </div>
    @endif
    <div class="mx-auto flex w-full max-w-5xl items-center justify-between gap-3 px-4 py-4">
        <span class="flex min-w-0 items-center gap-2.5">
            @if ($logo)<img src="{{ $logo }}" alt="" @class(['logo-img h-9 w-auto max-w-24 shrink-0 object-contain', 'logo-mono' => $est->logoMono()])>@endif
            <span class="truncate font-extrabold">{{ $store->title() }}</span>
        </span>
        <a href="{{ request()->fullUrlWithQuery(['lang' => $other]) }}" hreflang="{{ $other }}" lang="{{ $other }}" class="shrink-0 text-sm font-medium hover:underline" data-lang>{{ $other === 'en' ? 'English' : 'العربية' }}</a>
    </div>

    <main class="mx-auto flex w-full max-w-xl flex-1 flex-col items-center justify-center px-4 pb-12 pt-4 text-center">
        @if ($image)
            <img src="{{ $image }}" alt="" class="mb-6 max-h-56 w-full rounded-3xl object-cover" data-m-image>
        @elseif ($p['logo'] && $logo)
            <img src="{{ $logo }}" alt="{{ $store->title() }}" @class(['logo-img mb-6 h-20 w-auto max-w-48 object-contain', 'logo-mono' => $est->logoMono()]) data-m-logo>
        @else
            <span class="mb-6 grid size-16 place-items-center rounded-full bg-slate-900 text-white dark:bg-white dark:text-slate-900" aria-hidden="true">
                <svg class="size-8" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M14.7 6.3a4 4 0 0 0-5.4 5.4L3 18l3 3 6.3-6.3a4 4 0 0 0 5.4-5.4l-2.6 2.6-2.4-.6-.6-2.4z"/></svg>
            </span>
        @endif
        <h1 class="text-3xl font-extrabold leading-tight sm:text-4xl" data-m-title>{{ $store->maintenanceText('title') }}</h1>
        <p class="mt-3 whitespace-pre-line text-base leading-7 text-slate-600 dark:text-slate-300" data-m-text>{{ $store->maintenanceText('text') }}</p>

        @if ($back)
            <div class="mt-7 w-full" data-m-return="{{ $back->toIso8601String() }}">
                @if ($p['countdown'])
                    <div class="grid grid-cols-4 gap-2 sm:gap-3" dir="ltr" data-countdown>
                        @foreach (array_combine(['d', 'h', 'm', 's'], $lang === 'en' ? ['Days', 'Hours', 'Minutes', 'Seconds'] : ['أيام', 'ساعات', 'دقائق', 'ثوانٍ']) as $k => $label)
                            <div class="rounded-2xl border border-slate-200 bg-white py-3 dark:border-slate-800 dark:bg-slate-900">
                                <div class="text-2xl font-extrabold tabular-nums sm:text-3xl" data-cd="{{ $k }}">00</div>
                                <div class="mt-0.5 text-xs text-slate-500" dir="auto">{{ $label }}</div>
                            </div>
                        @endforeach
                    </div>
                @endif
                <p class="mt-3 text-sm text-slate-500">{{ __('موعد العودة: :at', ['at' => $back->locale($lang)->translatedFormat($lang === 'en' ? 'l j F, g:i A' : 'l j F، g:i A')]) }}</p>
            </div>
        @endif

        @if ($notify)
            <form class="mt-8 w-full rounded-3xl border border-slate-200 bg-white p-4 text-start sm:p-5 dark:border-slate-800 dark:bg-slate-900" data-notify-form action="{{ \App\Support\StoreDomain::route('store.open-alert', [$store->slug], false) }}">
                <label class="block font-bold" for="m-phone">{{ __('أبلغني عند الافتتاح') }}</label>
                <p class="mt-0.5 text-sm text-slate-500">{{ __('اكتب جوالك، وتصلك رسالة نصية حين يعود المتجر.') }}</p>
                <div class="mt-3 flex flex-col gap-2 sm:flex-row">
                    <input id="m-phone" name="phone" type="tel" inputmode="tel" autocomplete="tel" required maxlength="20" class="input flex-1" dir="ltr" placeholder="05xxxxxxxx">
                    <button class="btn btn-primary shrink-0">{{ __('أبلغني') }}</button>
                </div>
                <p class="mt-2 hidden text-sm font-medium" role="status" data-notify-msg></p>
            </form>
        @endif

        @if ($phone || $wa)
            <div class="mt-6 flex flex-wrap justify-center gap-2" data-m-contact>
                @if ($phone)<a href="tel:{{ $phone }}" class="btn btn-ghost" data-m-call><svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M5 4h4l2 5-2.5 1.5a11 11 0 005 5L15 13l5 2v4a2 2 0 01-2 2A16 16 0 013 6a2 2 0 012-2"/></svg><span dir="ltr">{{ $phone }}</span></a>@endif
                @if ($wa)<a href="https://wa.me/{{ $wa }}" target="_blank" rel="noopener" class="btn btn-ghost" data-m-wa><svg class="size-4" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M12 2a10 10 0 0 0-8.6 15.1L2 22l5-1.3A10 10 0 1 0 12 2Zm0 18.2a8.2 8.2 0 0 1-4.2-1.1l-.3-.2-3 .8.8-2.9-.2-.3A8.2 8.2 0 1 1 12 20.2Zm4.5-6.1c-.2-.1-1.5-.7-1.7-.8s-.4-.1-.6.1-.6.8-.8 1-.3.2-.5.1a6.7 6.7 0 0 1-3.3-2.9c-.2-.4.2-.4.7-1.3a.5.5 0 0 0 0-.4l-.8-1.8c-.2-.5-.4-.4-.6-.4h-.5a1 1 0 0 0-.7.3 3 3 0 0 0-.9 2.2 5.2 5.2 0 0 0 1.1 2.8 11.9 11.9 0 0 0 4.6 4c1.7.7 2.4.8 3.2.6a2.8 2.8 0 0 0 1.8-1.3 2.3 2.3 0 0 0 .2-1.3c-.1-.1-.3-.2-.5-.3Z"/></svg>{{ __('واتساب') }}</a>@endif
            </div>
        @endif
    </main>
    <footer class="py-5 text-center text-xs text-slate-400">© {{ now()->year }} {{ $store->title() }}</footer>

    <script>
        (() => {
            const box = document.querySelector('[data-m-return]');
            if (box) {
                const end = Date.parse(box.dataset.mReturn), pad = (n) => String(n).padStart(2, '0');
                const tick = () => {
                    const left = Math.max(0, Math.floor((end - Date.now()) / 1000));
                    const v = { d: Math.floor(left / 86400), h: Math.floor(left % 86400 / 3600), m: Math.floor(left % 3600 / 60), s: left % 60 };
                    box.querySelectorAll('[data-cd]').forEach((el) => el.textContent = pad(v[el.dataset.cd]));
                    if (!left) { clearInterval(t); setTimeout(() => location.reload(), 5000); }
                };
                const t = setInterval(tick, 1000); tick();
            }
            const form = document.querySelector('[data-notify-form]');
            form?.addEventListener('submit', async (e) => {
                e.preventDefault();
                const msg = form.querySelector('[data-notify-msg]'), btn = form.querySelector('button');
                btn.disabled = true;
                try {
                    const res = await fetch(form.action, { method: 'POST', headers: { 'Accept': 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content }, body: JSON.stringify({ phone: form.phone.value }) });
                    const data = await res.json().catch(() => ({}));
                    msg.textContent = res.ok ? data.message : (data.errors?.phone?.[0] || data.message || @js(__('تعذّر الحفظ، حاول مرة أخرى.')));
                    msg.className = 'mt-2 text-sm font-medium ' + (res.ok ? 'text-slate-900 dark:text-white' : 'text-rose-600');
                    if (res.ok) form.phone.value = '';
                } finally { btn.disabled = false; }
            });
        })();
    </script>
</body>
</html>
