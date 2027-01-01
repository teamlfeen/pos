{{-- دليل تثبيت شاشة العميل تطبيقًا بملء الشاشة على الآيباد وأندرويد (TAS-3430)، وأولها تطبيق «لفين plus» الذي يفتح وحده بعد التشغيل (TAS-3445) --}}
<details class="group {{ $class ?? 'mt-4 rounded-3xl border border-slate-200 bg-white p-6 text-start dark:border-slate-800 dark:bg-slate-900' }}" data-install-guide>
    <summary class="flex cursor-pointer list-none items-center justify-between gap-3 font-semibold">
        <span>{{ __('تشغيلها تطبيقًا بملء الشاشة') }}</span>
        <svg class="size-5 shrink-0 text-slate-400 transition group-open:rotate-180" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="m6 9 6 6 6-6"/></svg>
    </summary>
    <div class="mt-4 space-y-5 text-sm leading-6">
        <section class="rounded-2xl border border-slate-200 p-4 dark:border-slate-700" data-guide-app>
            <h3 class="font-semibold">{{ __('الأفضل للجهاز الثابت: تطبيق «لفين plus»') }}</h3>
            <p class="mt-1 text-slate-600 dark:text-slate-300">{{ __('يفتح على شاشة العميل وحده بعد كل تشغيل للجهاز، ويعود إليها إذا انقطعت الشبكة، والشاشة لا تنطفئ.') }}</p>
            <h4 class="mt-3 font-semibold">{{ __('أندرويد') }}</h4>
            <ol class="mt-1 list-decimal space-y-1 ps-5 text-slate-600 dark:text-slate-300">
                <li>{!! __('افتح :link في متصفح الجهاز وثبّت التطبيق. يفتح على كود الربط مباشرة.', ['link' => '<a href="'.e(route('screens.apk')).'" class="font-semibold underline" dir="ltr" data-cs-apk>'.e(preg_replace('#^https?://#', '', route('screens.apk'))).'</a>']) !!}</li>
                <li>{{ __('اسمح له «بالظهور فوق التطبيقات الأخرى»، ثم ارجع واختر «لفين plus» تطبيقًا للشاشة الرئيسية.') }}</li>
                <li>{{ __('اكتب الكود الظاهر عليه في نقطة البيع مرة واحدة. بعدها يفتح على الشاشة المربوطة بعد كل تشغيل.') }}</li>
            </ol>
            <h4 class="mt-3 font-semibold">{{ __('الآيباد') }}</h4>
            <ol class="mt-1 list-decimal space-y-1 ps-5 text-slate-600 dark:text-slate-300">
                <li>{{ __('ثبّت «لفين plus» واختر «استخدام هذا الجهاز شاشةً للعميل»، ثم اربطه بالكود مرة واحدة.') }}</li>
                <li>{{ __('لا يسمح iPadOS لأي تطبيق بالفتح وحده بعد التشغيل إلا في «وضع التطبيق الواحد». ولتفعيله مجانًا: ثبّت Apple Configurator على جهاز Mac، وصِل الآيباد بالكابل، واختر Prepare ثم «Supervise devices». هذا يمسح الآيباد مرة واحدة.') }}</li>
                <li>{{ __('بعد إعادة تثبيت «لفين plus» وربطه، اختر من Apple Configurator: Actions ← Advanced ← Start Single App Mode، ثم «لفين plus». بعدها يفتح الآيباد عليه بعد كل تشغيل، ولا يخرج منه أحد.') }}</li>
                <li>{{ __('للخروج من الوضع: Stop Single App Mode من Apple Configurator، ثم اضغط مطوّلًا على الزاوية العلوية في التطبيق.') }}</li>
            </ol>
        </section>
        <p class="font-semibold text-slate-500">{{ __('أو من المتصفح بلا تطبيق:') }}</p>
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
