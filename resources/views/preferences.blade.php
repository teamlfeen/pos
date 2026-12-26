@php
    // خيار من عدة قيم: أزرار شرائح (chip) على راديو مخفي
    $cur = fn (string $name) => (string) (is_bool($x = old($name, ($p + ['locale' => app()->getLocale()])[$name] ?? '')) ? (int) $x : $x);
    $choice = fn (string $name, array $opts) => collect($opts)->map(fn ($label, $v) => '<label class="chip cursor-pointer"><input type="radio" name="'.$name.'" value="'.e($v).'" class="sr-only" required '.($cur($name) === (string) $v ? 'checked' : '').'> '.e($label).'</label>')->implode('');
    $toggle = fn (string $name, string $label, ?string $hint = null) => '<label class="flex cursor-pointer items-start gap-3"><input type="hidden" name="'.$name.'" value="0"><input type="checkbox" name="'.$name.'" value="1" class="mt-1 rounded" '.(old($name, $p[$name]) ? 'checked' : '').'><span><span class="block text-sm font-medium">'.e($label).'</span>'.($hint ? '<span class="block text-xs text-slate-500">'.e($hint).'</span>' : '').'</span></label>';
    $sections = [
        'nav' => __('القائمة الجانبية'), 'look' => __('المظهر'), 'lang' => __('اللغة والتنسيق'),
        'pos' => __('نقطة البيع'), 'bell' => __('التنبيهات'), 'home' => __('الصفحة الافتراضية'),
    ];
    $sample = now(config('app.display_timezone'));
@endphp
<x-layouts.app :title="__('التفضيلات')">
    <x-slot:subtitle>{{ __('إعدادات خاصة بك تُحفظ على حسابك وتُطبَّق على كل أجهزتك، ولا تؤثر في المستخدمين الآخرين.') }}</x-slot:subtitle>
    <x-slot:actions>
        <button form="prefsForm" class="btn btn-primary">{{ __('حفظ التفضيلات') }}</button>
    </x-slot:actions>

    <form method="POST" action="{{ route('preferences.update') }}" id="prefsForm" class="grid gap-6 lg:grid-cols-[13rem_1fr]">
        @csrf @method('PUT')
        {{-- فهرس الأقسام (الشاشات الكبيرة) --}}
        <nav class="hidden lg:block" aria-label="{{ __('أقسام التفضيلات') }}">
            <ul class="sticky top-[calc(var(--stick,0px)+5.5rem)] space-y-0.5">
                @foreach ($sections as $id => $label)
                    <li><a href="#pref-{{ $id }}" class="nav-link">{{ $label }}</a></li>
                @endforeach
            </ul>
        </nav>

        <div class="min-w-0 max-w-3xl space-y-6">
            <section id="pref-nav" class="card scroll-mt-40 space-y-5">
                <div>
                    <h2 class="font-bold">{{ $sections['nav'] }}</h2>
                    <p class="text-sm text-slate-500">{{ __('تظهر القائمة المطوية أيقونات فقط في الشاشات الكبيرة، وتتوسع فوق المحتوى عند الحاجة.') }}</p>
                </div>
                <div class="space-y-2">
                    <div class="label">{{ __('الحالة الافتراضية') }}</div>
                    <div class="flex flex-wrap gap-2">{!! $choice('nav_collapsed', ['0' => __('مفتوحة'), '1' => __('مطوية')]) !!}</div>
                </div>
                <div class="space-y-2">
                    <div class="label">{{ __('توسيع القائمة المطوية') }}</div>
                    <div class="flex flex-wrap gap-2">{!! $choice('nav_expand', ['hover' => __('بمرور المؤشر'), 'click' => __('بالنقر فقط')]) !!}</div>
                    <p class="text-xs text-slate-500">{{ __('في «بالنقر فقط» تفتحها النقرة الأولى، وتطويها النقرة خارجها أو زر Esc.') }}</p>
                </div>
                {!! $toggle('nav_pos_collapse', __('طيّ القائمة تلقائيًا في نقطة البيع'), __('لتأخذ السلة والأصناف مساحة الشاشة كلها.')) !!}
            </section>

            <section id="pref-look" class="card scroll-mt-40 space-y-5">
                <h2 class="font-bold">{{ $sections['look'] }}</h2>
                <div class="space-y-2">
                    <div class="label">{{ __('الوضع') }}</div>
                    <div class="flex flex-wrap gap-2">{!! $choice('theme', ['system' => __('حسب الجهاز'), 'light' => __('فاتح'), 'dark' => __('داكن')]) !!}</div>
                </div>
                <div class="space-y-2">
                    <div class="label">{{ __('حجم الخط') }}</div>
                    <div class="flex flex-wrap gap-2">{!! $choice('font_size', ['sm' => __('صغير'), 'md' => __('عادي'), 'lg' => __('كبير')]) !!}</div>
                </div>
                <div class="space-y-2">
                    <div class="label">{{ __('الكثافة') }}</div>
                    <div class="flex flex-wrap gap-2">{!! $choice('density', ['comfortable' => __('مريحة'), 'compact' => __('مضغوطة')]) !!}</div>
                    <p class="text-xs text-slate-500">{{ __('المضغوطة تقلل المسافات في الجداول والبطاقات والحقول فيظهر محتوى أكثر في الشاشة.') }}</p>
                </div>
                @can('settings')<p class="text-xs text-slate-500">{{ __('ألوان المنشأة وخطها من') }} <a href="{{ route('appearance.index') }}" class="underline">{{ __('تخصيص المظهر') }}</a>.</p>@endcan
            </section>

            <section id="pref-lang" class="card scroll-mt-40 space-y-5">
                <h2 class="font-bold">{{ $sections['lang'] }}</h2>
                @if (count($locales) > 1)
                    <div class="space-y-2">
                        <div class="label">{{ __('لغة الواجهة') }}</div>
                        <div class="flex flex-wrap gap-2">{!! $choice('locale', collect($locales)->mapWithKeys(fn ($l) => [$l => \App\Support\Locales::NAMES[$l]])->all()) !!}</div>
                    </div>
                @else
                    <input type="hidden" name="locale" value="{{ $locales[0] }}">
                @endif
                <div class="space-y-2">
                    <div class="label">{{ __('تنسيق التاريخ') }}</div>
                    <div class="flex flex-wrap gap-2" data-raw>{!! $choice('date_format', [
                        'ymd' => $sample->format('Y-m-d'),
                        'dmy' => $sample->format('d/m/Y'),
                        'long' => $sample->locale(app()->getLocale())->translatedFormat(app()->isLocale('ar') ? 'j F Y' : 'j M Y'),
                    ]) !!}</div>
                </div>
                <div class="space-y-2">
                    <div class="label">{{ __('تنسيق الوقت') }}</div>
                    <div class="flex flex-wrap gap-2" data-raw>{!! $choice('time_format', [
                        '12' => $sample->copy()->setTime(14, 30)->format('h:i').' '.__('م'),
                        '24' => $sample->copy()->setTime(14, 30)->format('H:i'),
                    ]) !!}</div>
                </div>
                @if (app()->isLocale('ar'))
                    <div class="space-y-2">
                        <div class="label">{{ __('الأرقام') }}</div>
                        <div class="flex flex-wrap gap-2" data-raw>{!! $choice('digits', ['latn' => '0123456789', 'arab' => '٠١٢٣٤٥٦٧٨٩']) !!}</div>
                        <p class="text-xs text-slate-500">{{ __('تبقى الرموز بالأرقام اللاتينية: رقم الفاتورة، والباركود، والجوال، والحقول.') }}</p>
                    </div>
                @else
                    <input type="hidden" name="digits" value="{{ $p['digits'] }}">
                @endif
                <p class="text-xs text-slate-500">{{ __('يُطبَّق التنسيق على الشاشات، أما الفواتير المطبوعة فتبقى بتنسيقها الرسمي.') }}</p>
            </section>

            <section id="pref-pos" class="card scroll-mt-40 space-y-5">
                <h2 class="font-bold">{{ $sections['pos'] }}</h2>
                <div class="space-y-2">
                    <div class="label">{{ __('وضع الشاشة') }}</div>
                    <div class="flex flex-wrap gap-2">{!! $choice('pos_mode', ['register' => __('حسب إعداد الصندوق'), 'touch' => __('اللمس'), 'keys' => __('لوحة المفاتيح والقارئ')]) !!}</div>
                </div>
                <div class="space-y-2">
                    <div class="label">{{ __('طباعة الإيصال تلقائيًا بعد البيع') }}</div>
                    <div class="flex flex-wrap gap-2">{!! $choice('pos_auto_print', ['register' => __('حسب إعداد الصندوق'), 'on' => __('دائمًا'), 'off' => __('لا')]) !!}</div>
                </div>
                {!! $toggle('pos_sounds', __('الأصوات'), __('نغمة عند إتمام البيع، وعند مسح رمز غير موجود، وعند وصول طلب إلكتروني أو طلب طاولة.')) !!}
            </section>

            <section id="pref-bell" class="card scroll-mt-40 space-y-5">
                <div>
                    <h2 class="font-bold">{{ $sections['bell'] }}</h2>
                    <p class="text-sm text-slate-500">{{ __('ما يظهر في الجرس أعلى الشاشة. إشعاراتك الشخصية تظهر دائمًا.') }}</p>
                </div>
                <div class="grid gap-3 sm:grid-cols-2">
                    @foreach (\App\Support\UserPrefs::BELL_GROUPS as $g => [$label])
                        <label class="flex cursor-pointer items-center gap-3 rounded-xl border border-slate-200 px-3 py-2.5 dark:border-slate-700">
                            {{-- المحدد يظهر، فيُرسل غير المحدد للإخفاء (prefs.bell في الأسفل) --}}
                            <input type="checkbox" value="{{ $g }}" class="rounded" data-bell-show @checked(! in_array($g, old('bell_hide', $p['bell_hide']), true))>
                            <span class="text-sm">{{ __($label) }}</span>
                        </label>
                    @endforeach
                </div>
                <div id="bellHide"></div>
                {!! $toggle('bell_sound', __('صوت عند وصول تنبيه جديد'), __('يُسمع عند فتح صفحة زاد فيها عدد التنبيهات.')) !!}
                @if (\App\Services\OrderAlarm::on(auth()->user()))
                    {{-- منبّه الطلب الجديد (TAS-3945) --}}
                    {!! $toggle('order_alarm', __('نغمة الطلب الجديد'), __('تتكرر في أي صفحة مفتوحة من النظام حتى تفتح الطلبات أو تقبلها، لطلبات المنيو والمتجر الإلكتروني وتذاكر المطبخ في فروعك.')) !!}
                    <div class="flex flex-wrap items-center gap-2">{{-- اختياري في الخادم (sometimes)، فلا required على الخيارات --}}{!! str_replace(' required ', ' ', $choice('order_tone', collect(\App\Services\OrderAlarm::TONES)->map(fn ($l) => __($l))->all())) !!}
                        <button type="button" class="btn btn-sm" data-tone-try>{{ __('جرّب النغمة') }}</button></div>
                @endif
                {!! $toggle('help_fab', __('زر «تحتاج مساعدة؟» العائم'), __('في زاوية الشاشة: شرح الشاشة الحالية، والمساعد الذكي، ومحادثة الدعم. لا يظهر في نقطة البيع.')) !!}
            </section>

            <section id="pref-home" class="card scroll-mt-40 space-y-3">
                <h2 class="font-bold">{{ $sections['home'] }}</h2>
                <p class="text-sm text-slate-500">{{ __('الصفحة التي تفتح بعد تسجيل الدخول.') }}</p>
                <div class="flex flex-wrap gap-2">{!! $choice('home', collect($homes)->map(fn ($l) => __($l))->all()) !!}</div>
            </section>

            <div class="flex justify-end"><button class="btn btn-primary">{{ __('حفظ التفضيلات') }}</button></div>
        </div>
    </form>
    <script>
        // الجرس: المربعات «ما يظهر»، والخادم يحفظ «ما يُخفى»
        document.getElementById('prefsForm').addEventListener('submit', () => {
            document.getElementById('bellHide').innerHTML = [...document.querySelectorAll('[data-bell-show]')].filter((c) => !c.checked)
                .map((c) => `<input type="hidden" name="bell_hide[]" value="${c.value}">`).join('');
        });
    </script>
</x-layouts.app>
