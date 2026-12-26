{{-- شاشة العميل تطبيق ويب يُثبَّت على الآيباد وأندرويد ويفتح بملء الشاشة (TAS-3430). $manifest: ملف الصفحة (يفتح الشاشة المربوطة نفسها) --}}
<link rel="manifest" href="{{ $manifest }}">
<meta name="mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
<meta name="apple-mobile-web-app-title" content="{{ __('شاشة العميل') }}">
<meta name="theme-color" content="#f8fafc" media="(prefers-color-scheme: light)">
<meta name="theme-color" content="#020617" media="(prefers-color-scheme: dark)">
<meta name="format-detection" content="telephone=no">
