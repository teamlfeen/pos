{{-- دليل تثبيت شاشة العميل تطبيقًا بملء الشاشة على الآيباد وأندرويد (TAS-3430) --}}
<details class="group {{ $class ?? 'mt-4 rounded-3xl border border-slate-200 bg-white p-6 text-start dark:border-slate-800 dark:bg-slate-900' }}" data-install-guide>
    <summary class="flex cursor-pointer list-none items-center justify-between gap-3 font-semibold">
        <span>{{ __('تشغيلها تطبيقًا بملء الشاشة') }}</span>
        <svg class="size-5 shrink-0 text-slate-400 transition group-open:rotate-180" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="m6 9 6 6 6-6"/></svg>
    </summary>
    <div class="mt-4 space-y-5 text-sm leading-6">
        <section>
            <h3 class="font-semibold">{{ __('الآيباد') }}</h3>
            <ol class="mt-2 list-decimal space-y-1 ps-5 text-slate-600 dark:text-slate-300">
                <li>{{ __('افتح هذه الصفحة في Safari، ثم اضغط زر المشاركة واختر «إضافة إلى الشاشة الرئيسية».') }}</li>
                <li>{{ __('افتح «شاشة العميل» من أيقونتها واربطها من داخلها مرة واحدة، فتفتح بعد ذلك بملء الشاشة على الشاشة المربوطة مباشرة.') }}</li>
                <li>{{ __('من الإعدادات ← الشاشة والسطوع ← القفل التلقائي اختر «أبدًا»، وأبقِ الجهاز موصولًا بالشاحن.') }}</li>
                <li>{{ __('لقفل الجهاز على الشاشة فعّل الإعدادات ← تسهيلات الاستخدام ← «الوصول الموجّه»، ثم اضغط الزر الجانبي ثلاث مرات داخل التطبيق.') }}</li>
                <li>{{ __('الوصول الموجّه يتوقف إذا أُعيد تشغيل الجهاز. ولتفتح الشاشة وحدها بعد إعادة التشغيل يلزم «وضع التطبيق الواحد» عبر نظام إدارة الأجهزة (MDM).') }}</li>
            </ol>
        </section>
        <section>
            <h3 class="font-semibold">{{ __('أندرويد') }}</h3>
            <ol class="mt-2 list-decimal space-y-1 ps-5 text-slate-600 dark:text-slate-300">
                <li>{{ __('افتح هذه الصفحة في Chrome، ثم من القائمة ⋮ اختر «تثبيت التطبيق» أو «إضافة إلى الشاشة الرئيسية».') }}</li>
                <li>{{ __('افتح «شاشة العميل» من أيقونتها، فتعمل بملء الشاشة بلا شريط عنوان وتبقى مربوطة.') }}</li>
                <li>{{ __('الشاشة لا تنطفئ ما دامت مفتوحة، فأبقِ الجهاز موصولًا بالشاحن.') }}</li>
                <li>{{ __('لقفل الجهاز على الشاشة فعّل الإعدادات ← الأمان ← «تثبيت التطبيق»، ثم ثبّتها من قائمة التطبيقات الأخيرة.') }}</li>
                <li>{{ __('لتفتح الشاشة وحدها بعد إعادة تشغيل الجهاز يلزم وضع الكشك (Kiosk) عبر نظام إدارة الأجهزة، لأن تطبيقات الويب لا تعمل تلقائيًا عند التشغيل.') }}</li>
            </ol>
        </section>
    </div>
</details>
