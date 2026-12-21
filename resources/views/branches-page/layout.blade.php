{{-- قالب صفحة الفروع العامة (TAS-3204): رأس بالشعار والاسم الظاهر واللغة والوضع الداكن، وتذييل بالنبذة وحسابات التواصل والمتجر إن وُجد --}}
@php
    use App\Models\OnlineStore;
    $lang = app()->getLocale();
    $other = $lang === 'ar' ? 'en' : 'ar';
    $about = $lang === 'en' && $settings['about_en'] ? $settings['about_en'] : $settings['about'];
    $social = array_filter($settings['social']);
@endphp
<!DOCTYPE html>
<html lang="{{ $lang }}" dir="{{ $lang === 'ar' ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', $title)</title>
    <meta name="description" content="@yield('description', $about ?: __('فروع :name ومواقعها وأرقام التواصل معها', ['name' => $title]))">
    <link rel="canonical" href="@yield('canonical', $url)">
    <meta property="og:type" content="website">
    <meta property="og:title" content="@yield('title', $title)">
    <meta property="og:url" content="@yield('canonical', $url)">
    @if ($logo)<meta property="og:image" content="{{ $logo }}">@endif
    @if ($preview)<meta name="robots" content="noindex">@endif
    @include('partials.tab-icon', ['est' => $est])
    @include('store.theme-init', ['mode' => 'toggle'])
    <link rel="preload" href="/fonts/cairo/arabic.woff2" as="font" type="font/woff2" crossorigin>
    @vite(['resources/css/app.css'])
    <script>window.I18N = {{ Js::from(\App\Support\JsLang::current()) }}; window.__ ??= (s) => (window.I18N && window.I18N[s]) || s; window.LANG = @json($lang);</script>
    @include('partials.surface-theme', ['surface' => 'store'])
    <script type="application/ld+json">{!! json_encode($jsonLd, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) !!}</script>
</head>
<body class="flex min-h-svh flex-col bg-slate-50 font-sans text-slate-800 dark:bg-slate-950 dark:text-slate-100" data-branches-page>
    @if ($preview)
        {{-- التاجر يرى الصفحة قبل تفعيلها، والعميل لا يصل إليها --}}
        <div class="flex min-h-8 flex-wrap items-center justify-center gap-x-3 bg-slate-900 px-4 py-1.5 text-center text-xs font-medium text-white dark:bg-white dark:text-slate-900" data-preview-bar>
            <span>{{ __('معاينة: الصفحة غير منشورة بعد، ولا يراها العملاء.') }}</span>
            <a href="{{ route('branches-page-settings.index') }}" class="font-bold underline underline-offset-2">{{ __('إعداد الصفحة') }}</a>
        </div>
    @endif
    <header class="sticky top-0 z-30 border-b border-slate-200 bg-white/95 backdrop-blur dark:border-slate-800 dark:bg-slate-900/95">
        <div class="mx-auto flex h-16 w-full max-w-7xl items-center justify-between gap-3 px-4">
            <a href="{{ $url }}" class="flex min-w-0 items-center gap-2.5" data-home>
                @if ($logo)<img src="{{ $logo }}" alt="" @class(['logo-img h-10 w-auto max-w-28 shrink-0 object-contain', ...array_filter([$est->logoTone()])])>@endif
                <span class="truncate text-lg font-extrabold">{{ $title }}</span>
            </a>
            <div class="flex shrink-0 items-center gap-1.5">
                @if ($store)
                    <a href="{{ $store->url() }}" class="btn btn-primary !px-3 !py-1.5 text-sm max-sm:hidden" data-shop>{{ __('تسوّق أونلاين') }}</a>
                @endif
                <button type="button" class="grid size-10 place-items-center rounded-xl hover:bg-slate-100 dark:hover:bg-slate-800" onclick="document.documentElement.classList.toggle('dark'); localStorage.theme = document.documentElement.classList.contains('dark') ? 'dark' : 'light'" aria-label="{{ __('الوضع الداكن') }}">
                    <svg class="h-5 w-5 dark:hidden" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M21 12.8A9 9 0 1111.2 3a7 7 0 009.8 9.8z"/></svg>
                    <svg class="hidden h-5 w-5 dark:block" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="12" cy="12" r="4"/><path d="M12 2v2M12 20v2M4.9 4.9l1.4 1.4M17.7 17.7l1.4 1.4M2 12h2M20 12h2M4.9 19.1l1.4-1.4M17.7 6.3l1.4-1.4"/></svg>
                </button>
                <a href="{{ request()->fullUrlWithQuery(['lang' => $other]) }}" hreflang="{{ $other }}" lang="{{ $other }}" class="rounded-full px-2.5 py-1.5 text-sm font-medium hover:bg-slate-100 dark:hover:bg-slate-800" data-lang>{{ $other === 'en' ? 'English' : 'العربية' }}</a>
            </div>
        </div>
    </header>

    <main class="mx-auto w-full max-w-7xl flex-1 px-4 py-6">
        @yield('content')
    </main>

    <footer class="border-t border-slate-200 bg-white dark:border-slate-800 dark:bg-slate-900" data-footer>
        <div class="mx-auto grid w-full max-w-7xl gap-6 px-4 py-8 sm:grid-cols-2">
            <div>
                <div class="flex items-center gap-2.5">
                    @if ($logo)<img src="{{ $logo }}" alt="" @class(['logo-img h-9 w-auto max-w-24 object-contain', ...array_filter([$est->logoTone()])])>@endif
                    <span class="font-extrabold">{{ $title }}</span>
                </div>
                @if ($about)<p class="mt-3 max-w-md text-sm leading-7 text-slate-600 dark:text-slate-300" data-about>{{ $about }}</p>@endif
                @if ($social)
                    <ul class="mt-4 flex flex-wrap gap-2" data-footer-social>
                        @foreach ($social as $k => $link)
                            <li><a href="{{ $link }}" target="_blank" rel="noopener" class="block rounded-full transition hover:-translate-y-0.5 hover:opacity-90" aria-label="{{ __(OnlineStore::SOCIALS[$k]) }}" title="{{ __(OnlineStore::SOCIALS[$k]) }}">@include('store.social-badge', ['icon' => $k, 'size' => 'size-10'])</a></li>
                        @endforeach
                    </ul>
                @endif
            </div>
            @if ($settings['website'] || $settings['email'] || $store)
                <ul class="space-y-2 text-sm sm:justify-self-end" data-footer-contact>
                    @if ($store)<li><a href="{{ $store->url() }}" class="inline-flex items-center gap-2 font-semibold hover:underline">@include('store.social-icon', ['icon' => 'website', 'class' => 'h-4 w-4 shrink-0']){{ __('تسوّق أونلاين') }}</a></li>@endif
                    @if ($settings['website'])<li><a href="{{ $settings['website'] }}" target="_blank" rel="noopener" class="inline-flex items-center gap-2 hover:underline">@include('store.social-icon', ['icon' => 'website', 'class' => 'h-4 w-4 shrink-0'])<span dir="ltr" class="break-all">{{ preg_replace('#^https?://(www\.)?#', '', rtrim($settings['website'], '/')) }}</span></a></li>@endif
                    @if ($settings['email'])<li><a href="mailto:{{ $settings['email'] }}" class="inline-flex items-center gap-2 hover:underline">@include('store.social-icon', ['icon' => 'email', 'class' => 'h-4 w-4 shrink-0'])<span dir="ltr" class="break-all">{{ $settings['email'] }}</span></a></li>@endif
                </ul>
            @endif
        </div>
        <x-made-with-lfeen :est="$est" class="border-t border-slate-100 text-slate-500 dark:border-slate-800 dark:text-slate-400" />
    </footer>
    @stack('scripts')
</body>
</html>
