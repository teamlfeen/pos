{{-- رأس صفحات الدخول (الدخول، ونسيت كلمة المرور، وتعيين كلمة المرور). على نطاق متجر خاص (TAS-2724/2727):
     أيقونة التبويب شعار المنشأة أو أول حرف من علامتها، والعنوان باسم علامتها، وتخصيص مظهرها (الألوان والخط) --}}
@php $store = \App\Support\StoreDomain::current(); @endphp
@if ($store)
    @if ($store->logoUrl())
        <link rel="icon" type="image/png" href="{{ $store->tabIconUrl('light') }}" media="(prefers-color-scheme: light)">
        <link rel="icon" type="image/png" href="{{ $store->tabIconUrl('dark') }}" media="(prefers-color-scheme: dark)">
        <link rel="apple-touch-icon" href="{{ $store->logoUrl() }}">
    @else
        <link rel="icon" href="{{ $store->letterIconUrl() }}">
    @endif
@else
    <link rel="icon" type="image/png" href="{{ asset('brand/favicon.png') }}">
    <link rel="apple-touch-icon" href="{{ asset('brand/apple-touch-icon.png') }}">
@endif
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>{{ $title }} — {{ $store ? $store->brandLabel() : config('app.name') }}</title>
<script>
    if (localStorage.theme === 'dark' || (!('theme' in localStorage) && matchMedia('(prefers-color-scheme: dark)').matches)) {
        document.documentElement.classList.add('dark');
    }
</script>
<link rel="preload" href="/fonts/cairo/arabic.woff2" as="font" type="font/woff2" crossorigin>
{{-- نصوص السكربت (نافذة الاختيار، ومنتقي التاريخ…) بلغة الصفحة، مثل لوحة التحكم --}}
<script>window.I18N = {{ Js::from(\App\Support\JsLang::current()) }}; window.__ ??= (s) => (window.I18N && window.I18N[s]) || s;</script>
@vite(['resources/css/app.css', 'resources/js/app.js'])
@php $storeCss = $store && ! \App\Support\CustomTheme::off(request()) ? \App\Support\CustomTheme::css($store) : null; @endphp
@if ($storeCss)<style id="est-custom-css">{!! $storeCss !!}</style>@endif
