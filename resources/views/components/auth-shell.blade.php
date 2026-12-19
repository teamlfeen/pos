@props(['title', 'heading', 'subheading' => null, 'wide' => false, 'langSwitch' => null])
@php $en = app()->getLocale() === 'en'; $store = \App\Support\StoreDomain::current(); $med = \App\Support\Brand::onMed(); @endphp
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" dir="{{ $en ? 'ltr' : 'rtl' }}">
<head>
    @include('partials.auth-head', ['title' => $title])
    @include('partials.domain-verify-meta', ['est' => $store])
</head>
{{-- صفحات الدخول والتسجيل: لوحة العلامة بجانب النموذج على الشاشات الواسعة، والنموذج وحده على الجوال من أعلى الشاشة بلا فراغ (TAS-3644) --}}
{{-- على نطاق متجر خاص (TAS-2727): النموذج وحده بشعار المنشأة وعلامتها، بلا لوحة تسويق المنصة --}}
<body class="min-h-screen bg-white font-sans text-slate-800 antialiased dark:bg-slate-950 dark:text-slate-100">
<div @class(['grid min-h-screen', 'lg:grid-cols-[minmax(0,5fr)_minmax(0,6fr)]' => ! $store])>
    @unless ($store)
    <aside class="relative hidden overflow-hidden bg-slate-950 text-white lg:flex lg:flex-col lg:justify-between lg:p-12 dark:border-e dark:border-slate-800">
        <div aria-hidden="true" class="pointer-events-none absolute inset-0 opacity-[.07]" style="background-image:radial-gradient(circle at 1px 1px,#fff 1px,transparent 0);background-size:22px 22px"></div>
        <div aria-hidden="true" class="pointer-events-none absolute -bottom-40 -end-40 size-[28rem] rounded-full border border-white/10"></div>
        <div aria-hidden="true" class="pointer-events-none absolute -bottom-24 -end-24 size-[18rem] rounded-full border border-white/10"></div>
        <a href="{{ route($en ? 'welcome.en' : 'welcome') }}" class="relative self-start" aria-label="{{ \App\Support\Brand::name() }}">
            <x-lfeen-logo class="h-9 w-auto" />
            {{-- بوابة لفين الطبي (TAS-3064): اسمها بجانب الشعار، وعرضها للمجمعات الطبية بدل نقطة البيع --}}
            @if ($med)<span class="mt-3 block text-lg font-bold" data-med-brand>{{ \App\Support\Brand::name() }}</span>@endif
        </a>
        <div class="relative max-w-md">
            <h2 class="text-4xl font-extrabold leading-tight">{{ $med ? __('أدر مجمعك الطبي من شاشة واحدة') : __('أدر متجرك بثقة من شاشة واحدة') }}</h2>
            <p class="mt-4 text-base leading-7 text-slate-300">{{ $med ? __('ملف المريض والعيادات والتأمين الطبي والمختبر والأشعة في نظام واحد، لعيادة واحدة أو لمجمع بعدة فروع.') : __('نقطة بيع ومخزون ومحاسبة وفوترة إلكترونية في نظام واحد، لفرع واحد أو لعدة فروع.') }}</p>
            <ul class="mt-8 space-y-3 text-sm">
                @foreach ($med ? ['الزيارة من الاستقبال إلى التشخيص والفاتورة', 'العيادات والأطباء ومواعيد الحجز', 'التأمين الطبي بالموافقات ونسبة التحمل والمطالبات', 'المختبر والأشعة بالنتائج والتقارير'] : ['نقطة بيع سريعة تعمل دون اتصال', 'مخزون الفروع والمستودعات لحظة بلحظة', 'فوترة إلكترونية متوافقة مع هيئة الزكاة والضريبة', 'محاسبة وتقارير جاهزة دون إدخال إضافي'] as $f)
                    <li class="flex items-center gap-3"><span class="grid size-6 shrink-0 place-items-center rounded-full bg-white/10 text-xs">✓</span><span class="text-slate-200">{{ __($f) }}</span></li>
                @endforeach
            </ul>
        </div>
        <p class="relative text-xs text-slate-500" dir="ltr">© {{ now()->year }} {{ config('brand.site') }}</p>
    </aside>
    @endunless

    <main class="flex flex-col px-5 py-6 sm:px-10">
        <div class="flex items-center justify-between gap-3">
            @if ($store)
                <span></span>
            @else
            <a href="{{ route($en ? 'welcome.en' : 'welcome') }}" class="text-slate-950 lg:invisible dark:text-white" aria-label="{{ \App\Support\Brand::name() }}">
                <x-lfeen-logo class="h-7 w-auto" />
                @if ($med)<span class="mt-1 block text-sm font-bold">{{ \App\Support\Brand::name() }}</span>@endif
            </a>
            @endif
            <div class="flex items-center gap-2">
                <button type="button" onclick="toggleTheme()" class="grid size-9 place-items-center rounded-full border border-slate-200 text-slate-600 hover:bg-slate-100 dark:border-slate-700 dark:text-slate-300 dark:hover:bg-slate-800" title="{{ __('تبديل الوضع الفاتح/الداكن') }}" aria-label="{{ __('تبديل الوضع الفاتح/الداكن') }}">
                    <svg class="size-4 dark:hidden" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 12.8A9 9 0 1 1 11.2 3a7 7 0 0 0 9.8 9.8z"/></svg>
                    <svg class="hidden size-4 dark:block" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="4"/><path d="M12 2v2M12 20v2M4.9 4.9l1.4 1.4M17.7 17.7l1.4 1.4M2 12h2M20 12h2M4.9 19.1l1.4-1.4M17.7 6.3l1.4-1.4"/></svg>
                </button>
                {{ $langSwitch }}
            </div>
        </div>
        <div @class(['mx-auto flex w-full flex-1 flex-col pb-10 pt-12 sm:justify-center sm:py-10', 'max-w-xl' => $wide, 'max-w-sm' => ! $wide])>
            @if ($store)
                <div class="mb-8 flex flex-col items-center gap-3 text-center" data-store-brand>
                    @if ($logo = $store->logoUrl())
                        <img src="{{ $logo }}" alt="{{ $store->brandLabel() }}" class="logo-img {{ $store->logoMono() ? 'logo-mono' : '' }} h-20 max-w-56 object-contain">
                    @else
                        <span class="grid size-16 place-items-center rounded-2xl bg-brand-600 text-3xl font-bold text-on-brand" aria-hidden="true">{{ mb_substr($store->brandLabel(), 0, 1) }}</span>
                    @endif
                    <span class="text-xl font-bold">{{ $store->brandLabel() }}</span>
                </div>
            @endif
            <h1 @class(['text-3xl font-extrabold tracking-tight', 'text-center' => $store])>{{ $heading }}</h1>
            @if ($subheading)<p @class(['mt-2 text-sm leading-6 text-slate-500 dark:text-slate-400', 'text-center' => $store])>{{ $subheading }}</p>@endif
            <div class="mt-8">{{ $slot }}</div>
            @php $sfx = app()->getLocale() === 'en' ? '.en' : ''; @endphp
            <nav class="mt-10 flex flex-wrap justify-center gap-x-4 gap-y-1 text-xs text-slate-500 dark:text-slate-400" aria-label="{{ __('السياسات') }}">
                <a class="hover:underline" href="{{ route('terms'.$sfx) }}" data-peek="{{ route('terms'.$sfx) }}">{{ __('الشروط والأحكام') }}</a>
                <a class="hover:underline" href="{{ route('privacy'.$sfx) }}" data-peek="{{ route('privacy'.$sfx) }}">{{ __('سياسة الخصوصية') }}</a>
                <a class="hover:underline" href="{{ route('cookies'.$sfx) }}" data-peek="{{ route('cookies'.$sfx) }}">{{ __('سياسة الكوكيز') }}</a>
            </nav>
        </div>
    </main>
</div>
@include('platform.partials.cookie-notice')
</body>
</html>
