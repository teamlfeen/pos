{{-- تحميل تطبيق سطح المكتب لكل مستخدم في المتجر (TAS-3273): ملف نظام الجهاز أولًا، والتثبيت والدخول دون أي إعداد --}}
@php
    $order = $detected ? [$detected, ...array_values(array_diff(array_keys(\App\Models\DesktopDevice::PLATFORMS), [$detected]))] : array_keys(\App\Models\DesktopDevice::PLATFORMS);
@endphp
<x-layouts.app :title="__('تطبيق سطح المكتب')" :subtitle="__('نقطة البيع في نافذة مستقلة على ويندوز وماك، تطبع الإيصالات مباشرة بطول الفاتورة.')">
    <p class="card mb-4 hidden text-sm" data-desktop-inside>{{ __('أنت تستخدم تطبيق سطح المكتب الآن.') }} <span class="text-slate-500">{{ __('رقم الإصدار') }} <bdi dir="ltr" data-desktop-ver></bdi></span></p>
    @unless ($allowed)
        <p class="card mb-4 text-sm text-rose-700 dark:text-rose-400" data-desktop-blocked>{{ __('اشتراك المتجر لا يسمح بالتحميل الآن. جدّد الاشتراك لتحميل التطبيق.') }}</p>
    @endunless
    <section class="grid gap-4 sm:grid-cols-2" data-desktop-downloads>
        @foreach ($order as $p)
            @php $label = \App\Models\DesktopDevice::PLATFORMS[$p]; $mine = $p === $detected; @endphp
            <div @class(['card flex flex-col gap-3', 'ring-2 ring-slate-900 dark:ring-white' => $mine]) data-desktop-platform="{{ $p }}">
                <div class="flex items-center gap-3">
                    <span class="grid size-11 shrink-0 place-items-center rounded-xl bg-slate-100 dark:bg-slate-800" aria-hidden="true">
                        @if ($p === 'win32')
                            <svg class="size-6" viewBox="0 0 24 24" fill="currentColor"><path d="M3 5.5l7.5-1v7H3zM11.5 4.4L21 3v8.5h-9.5zM3 12.5h7.5v7L3 18.5zM11.5 12.5H21V21l-9.5-1.4z"/></svg>
                        @else
                            <svg class="size-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><rect x="3" y="4" width="18" height="12" rx="1.5"/><path d="M8 20h8M12 16v4"/></svg>
                        @endif
                    </span>
                    <div class="min-w-0 flex-1">
                        <h2 class="flex items-center gap-2 font-bold">{{ __($label) }}@if ($mine)<span class="badge" data-desktop-mine>{{ __('جهازك') }}</span>@endif</h2>
                        <p class="text-xs text-slate-500">{{ $p === 'win32' ? __('ويندوز 10 أو أحدث (64 بت)') : __('كل أجهزة ماك الحديثة (macOS 11 أو أحدث)') }} · {{ __('رقم الإصدار') }} <bdi dir="ltr">{{ $version }}</bdi></p>
                    </div>
                </div>
                @if ($links[$p] && $allowed)
                    <a href="{{ $links[$p] }}" @class(['btn mt-auto justify-center', 'btn-primary' => $mine || ! $detected, 'btn-ghost border border-slate-300 dark:border-slate-700' => ! $mine && $detected]) data-desktop-download="{{ $p }}">{{ __('تحميل نسخة :os', ['os' => __($label)]) }}</a>
                @else
                    <span class="btn btn-ghost mt-auto cursor-not-allowed justify-center border border-slate-300 text-slate-500 dark:border-slate-700">{{ __('غير متاح بعد') }}</span>
                @endif
            </div>
        @endforeach
    </section>

    <section class="card mt-6" data-desktop-steps>
        <h2 class="font-bold">{{ __('ثلاث خطوات دون أي إعداد') }}</h2>
        <ol class="mt-3 grid gap-3 text-sm sm:grid-cols-3">
            <li class="rounded-xl bg-slate-50 p-3 dark:bg-slate-800/60"><b class="block">{{ __('1. حمّل الملف وثبّته') }}</b><span class="text-slate-600 dark:text-slate-300">{{ __('في ويندوز: إن ظهر تحذير فاختر «مزيد من المعلومات» ثم «تشغيل على أي حال». في ماك: اسحب التطبيق إلى «التطبيقات» وافتحه أول مرة بزر الفأرة الأيمن ثم «فتح».') }}</span></li>
            <li class="rounded-xl bg-slate-50 p-3 dark:bg-slate-800/60"><b class="block">{{ __('2. ادخل بحسابك') }}</b><span class="text-slate-600 dark:text-slate-300">{{ __('بالبريد وكلمة المرور نفسيهما، ويُربط الجهاز بالمتجر تلقائيًا وتفتح نقطة البيع.') }}</span></li>
            <li class="rounded-xl bg-slate-50 p-3 dark:bg-slate-800/60"><b class="block">{{ __('3. بِع واطبع') }}</b><span class="text-slate-600 dark:text-slate-300">{{ __('تُختار طابعة الإيصالات تلقائيًا (الحرارية أو الافتراضية)، ويُطبع الإيصال مباشرة بطول الفاتورة. لتغييرها: قائمة «الطباعة» في التطبيق.') }}</span></li>
        </ol>
        <p class="mt-3 text-xs text-slate-500">{{ __('يتحدث التطبيق وحده عند صدور إصدار جديد، ويعمل :h ساعة دون اتصال.', ['h' => config('desktop.offline_hours')]) }}</p>
    </section>

    {{-- الطباعة المباشرة من Chrome لمن لا يثبّت التطبيق (TAS-3278) --}}
    <section class="card mt-6" id="chrome-direct" data-chrome-direct>
        <h2 class="font-bold">{{ __('لا تريد تثبيت التطبيق؟ اطبع مباشرة من Chrome') }}</h2>
        <p class="mt-1 text-sm text-slate-600 dark:text-slate-300">{{ __('يمنع Chrome أي موقع من الطباعة دون نافذة، إلا إذا فُتح بخيار الطباعة المباشرة. هذا الملف يضبطه على جهازك مرة واحدة: ينشئ اختصار «LFEEN POS» على سطح المكتب يفتح نقطة البيع، ومنه تذهب الفواتير إلى الطابعة مباشرة بلا نافذة. ولا يتغير Chrome الذي تستخدمه لغير ذلك.') }}</p>
        <ol class="mt-3 grid gap-3 text-sm sm:grid-cols-3">
            <li class="rounded-xl bg-slate-50 p-3 dark:bg-slate-800/60"><b class="block">{{ __('1. اجعل طابعة الإيصالات الافتراضية') }}</b><span class="text-slate-600 dark:text-slate-300">{{ __('من إعدادات الطابعات في الجهاز، فإليها تذهب الطباعة المباشرة.') }}</span></li>
            <li class="rounded-xl bg-slate-50 p-3 dark:bg-slate-800/60"><b class="block">{{ __('2. شغّل الملف مرة واحدة') }}</b><span class="text-slate-600 dark:text-slate-300">{{ __('في ويندوز: إن ظهر تحذير فاختر «مزيد من المعلومات» ثم «تشغيل على أي حال». في ماك: افتحه بزر الفأرة الأيمن ثم «فتح».') }}</span></li>
            <li class="rounded-xl bg-slate-50 p-3 dark:bg-slate-800/60"><b class="block">{{ __('3. افتح «LFEEN POS» من سطح المكتب') }}</b><span class="text-slate-600 dark:text-slate-300">{{ __('ادخل بحسابك أول مرة، ثم بِع منه كل يوم. الطباعة من نافذة Chrome العادية تبقى بنافذة.') }}</span></li>
        </ol>
        <div class="mt-3 flex flex-wrap gap-2">
            @foreach ($order as $p)
                <a href="{{ route('desktop-app.chrome', ['platform' => $p]) }}" @class(['btn', 'btn-primary' => $p === ($detected ?? 'win32'), 'btn-ghost border border-slate-300 dark:border-slate-700' => $p !== ($detected ?? 'win32')]) data-chrome-download="{{ $p }}">{{ __('ملف التجهيز لـ:os', ['os' => __(\App\Models\DesktopDevice::PLATFORMS[$p])]) }}</a>
            @endforeach
        </div>
    </section>
    <script>
        (() => {
            const app = window.sabeelDesktop;
            if (!app) return;
            document.querySelector('[data-desktop-inside]').classList.remove('hidden');
            document.querySelector('[data-desktop-ver]').textContent = app.version || '';
        })();
    </script>
</x-layouts.app>
