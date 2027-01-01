{{-- النظام كله تطبيقًا يُثبَّت من الآيباد والجوال (TAS-3446، AppManifestController): يفتح من أيقونته بلا شريط المتصفح.
     أيقونة الشاشة الرئيسية أيقونة التطبيق بمقاسها (180)، فيقدّمها iOS على شعار المنشأة في أيقونة التبويب --}}
<link rel="manifest" href="{{ route('app.manifest', [], false) }}">
<meta name="mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-status-bar-style" content="default">
<meta name="apple-mobile-web-app-title" content="{{ \App\Support\StoreDomain::current()?->brandLabel() ?? \App\Support\Brand::name() }}">
<link rel="apple-touch-icon" sizes="180x180" href="{{ asset('brand/apple-touch-icon.png') }}">
<meta name="theme-color" content="#f8fafc">
{{-- للنظام مبدّل لغته، فلا يعرض Chrome شريط الترجمة فوق أسفل الشاشة في التطبيق المثبّت --}}
<meta name="google" content="notranslate">
<script>
    // لون شريط الحالة في التطبيق المثبّت من وضع الصفحة نفسه (تفضيل المستخدم، لا وضع الجهاز)، ولغة صفحة «لا يوجد اتصال» (public/offline.html)
    (() => {
        const h = document.documentElement, m = document.querySelector('meta[name="theme-color"]');
        const paint = () => m.content = h.classList.contains('dark') ? '#020617' : '#f8fafc';
        paint(); new MutationObserver(paint).observe(h, {attributes: true, attributeFilter: ['class']});
        try { localStorage.appLang = h.lang; } catch (e) {}
        if (matchMedia('(display-mode: standalone)').matches || navigator.standalone) h.classList.add('pwa');
    })();
</script>
