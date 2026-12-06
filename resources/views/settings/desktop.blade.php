{{-- تطبيق سطح المكتب لنقطة البيع (TAS-3110): التحميل برابط موقّع للمشترك، والأجهزة المرتبطة وإبطالها --}}
<x-layouts.app :title="__('تطبيق سطح المكتب')" :subtitle="__('نقطة البيع في نافذة مستقلة على ويندوز وماك: ملء الشاشة، وطباعة الإيصالات وتذاكر المطبخ مباشرة دون نافذة الطباعة، واختصارات لوحة المفاتيح.')">
    <section class="grid gap-4 sm:grid-cols-2" data-desktop-downloads>
        @foreach (\App\Models\DesktopDevice::PLATFORMS as $p => $label)
            <div class="card flex flex-col gap-3">
                <div class="flex items-center gap-3">
                    <span class="grid size-11 shrink-0 place-items-center rounded-xl bg-slate-100 dark:bg-slate-800" aria-hidden="true">
                        @if ($p === 'win32')
                            <svg class="size-6" viewBox="0 0 24 24" fill="currentColor"><path d="M3 5.5l7.5-1v7H3zM11.5 4.4L21 3v8.5h-9.5zM3 12.5h7.5v7L3 18.5zM11.5 12.5H21V21l-9.5-1.4z"/></svg>
                        @else
                            <svg class="size-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><rect x="3" y="4" width="18" height="12" rx="1.5"/><path d="M8 20h8M12 16v4"/></svg>
                        @endif
                    </span>
                    <div class="min-w-0">
                        <h2 class="font-bold">{{ __($label) }}</h2>
                        <p class="text-xs text-slate-500">{{ $p === 'win32' ? __('ويندوز 10 أو أحدث (64 بت)') : __('كل أجهزة ماك الحديثة (macOS 11 أو أحدث)') }} · {{ __('رقم الإصدار') }} <bdi dir="ltr">{{ $version }}</bdi></p>
                    </div>
                </div>
                @if ($links[$p])
                    <a href="{{ $links[$p] }}" class="btn btn-primary mt-auto justify-center" data-desktop-download="{{ $p }}">{{ __('تحميل نسخة :os', ['os' => __($label)]) }}</a>
                @else
                    <span class="btn btn-ghost mt-auto cursor-not-allowed justify-center border border-slate-300 text-slate-500 dark:border-slate-700">{{ __('غير متاح بعد') }}</span>
                @endif
            </div>
        @endforeach
    </section>
    <p class="mt-3 text-xs text-slate-500" data-desktop-unsigned>{{ __('عند أول تشغيل: في ويندوز اختر «مزيد من المعلومات» ثم «تشغيل على أي حال»، وفي ماك افتح التطبيق بزر الفأرة الأيمن ثم «فتح».') }}</p>
    <p class="mt-1 text-xs text-slate-500">{{ __('رابط التحميل صالح :n دقائق ولمتجر باشتراك فعّال فقط. بعد التثبيت ادخل بحساب المتجر ليُربط الجهاز.', ['n' => config('desktop.link_minutes')]) }}</p>

    <section class="card mt-6" data-desktop-howto>
        <h2 class="font-bold">{{ __('للبقالة والمطعم') }}</h2>
        <ul class="mt-2 grid gap-x-6 gap-y-1.5 text-sm text-slate-600 sm:grid-cols-2 dark:text-slate-300">
            <li>{{ __('قارئ الباركود يعمل كلوحة مفاتيح: امسح المنتج وهو يُضاف إلى السلة مباشرة.') }}</li>
            <li>{{ __('اختر طابعة الإيصالات وطابعة المطبخ من قائمة «الطباعة» في التطبيق، فتُطبع دون نافذة.') }}</li>
            <li>{{ __('درج النقود يُفتح مع طباعة الإيصال إن كان موصولًا بالطابعة وفُعّل ذلك في إعدادات الطابعة.') }}</li>
            <li>{{ __('شاشة المطبخ تفتح في نافذة مستقلة من قائمة «نافذة»، وتطبع تذاكر قسمها تلقائيًا.') }}</li>
            <li><bdi dir="ltr">F11</bdi> {{ __('ملء الشاشة') }} · <bdi dir="ltr">Ctrl/⌘ + R</bdi> {{ __('إعادة تحميل الصفحة') }} · <bdi dir="ltr">Ctrl/⌘ + 0</bdi> {{ __('الحجم الأصلي') }}</li>
            <li>{{ __('يعمل التطبيق :h ساعة دون اتصال بالخادم، ثم يتوقف حتى يتصل ويتحقق من الاشتراك.', ['h' => config('desktop.offline_hours')]) }}</li>
        </ul>
    </section>

    <section class="card mt-6 overflow-x-auto p-0">
        <div class="px-5 pt-4">
            <h2 class="font-bold">{{ __('الأجهزة المرتبطة') }}</h2>
            <p class="mt-1 text-sm text-slate-500">{{ __('إبطال جهاز يوقف نسخته ويمسح بياناتها. إلغاء الاشتراك يُبطل كل الأجهزة.') }}</p>
        </div>
        <div class="mt-2">@include('partials.desktop-devices', ['revokeUrl' => fn ($d) => route('desktop.revoke', $d)])</div>
    </section>
</x-layouts.app>
