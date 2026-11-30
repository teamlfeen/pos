@php $en = app()->getLocale() === 'en'; @endphp
<x-auth-shell :title="__('تسجيل متجر جديد')" :heading="__('سجّل متجرك')" :subheading="__('اشتراك واحد بكل المزايا، ومعه ضمان استرداد كامل لمدة سنتين.')" wide>
    <x-slot:langSwitch>
        <a href="{{ route($en ? 'signup' : 'signup.en', request()->only('plan', 'cycle')) }}" hreflang="{{ $en ? 'ar' : 'en' }}" lang="{{ $en ? 'ar' : 'en' }}" class="rounded-full border border-slate-200 px-4 py-1.5 text-sm font-medium hover:bg-slate-100 dark:border-slate-700 dark:hover:bg-slate-800">{{ $en ? 'العربية' : 'English' }}</a>
    </x-slot:langSwitch>

    <form method="POST" action="{{ route('signup') }}" class="grid gap-x-4 gap-y-5 sm:grid-cols-2" novalidate>
        @csrf
        @if ($en)<input type="hidden" name="lang" value="en">@endif
        @if ($errors->any())
            <div class="rounded-xl border border-red-300 bg-red-50 p-3 text-sm text-red-700 sm:col-span-2 dark:border-red-900 dark:bg-red-950/40 dark:text-red-300" role="alert">{{ __('راجع الحقول المظللة ثم أعد المحاولة.') }}</div>
        @endif
        {{-- الفئة تحدد تجهيز المتجر (المطعم يبدأ بالطاولات والمطبخ ونقطة بيع باللمس)، والنشاط تحتها يحدد التسمية وتصنيفات البداية --}}
        <fieldset class="sm:col-span-2" data-business-mode>
            <legend class="label">{{ __('فئة النشاط') }}</legend>
            <div class="grid gap-2 sm:grid-cols-2">
                @foreach ([
                    'retail' => ['التجزئة', 'بقالة، سوبر ماركت، قطع غيار، إلكترونيات، ملابس…', 'M3 9l1.5-5h15L21 9M3 9h18M3 9a3 3 0 006 0 3 3 0 006 0 3 3 0 006 0M5 12v8h14v-8M10 20v-5h4v5'],
                    'restaurant' => ['المطاعم والمقاهي', 'مطعم، مقهى، مخبز… بالطاولات والمطبخ والسفري والتوصيل.', 'M7 3v8a2 2 0 002 2v8M5 3v5a2 2 0 002 2M9 3v5a2 2 0 01-2 2M17 21V3c-2 0-4 2-4 6v5h4'],
                ] as $mode => [$name, $desc, $icon])
                    <label class="flex cursor-pointer items-start gap-3 rounded-xl border border-slate-200 p-3 has-[:checked]:border-slate-900 has-[:checked]:ring-1 has-[:checked]:ring-slate-900 dark:border-slate-700 dark:has-[:checked]:border-white dark:has-[:checked]:ring-white">
                        <input type="radio" name="business_mode" value="{{ $mode }}" class="mt-1" @checked(old('business_mode', $businessMode) === $mode)>
                        <svg class="mt-0.5 size-6 shrink-0" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><path d="{{ $icon }}"/></svg>
                        <span class="min-w-0"><span class="block font-bold">{{ __($name) }}</span><span class="mt-0.5 block text-xs text-slate-500">{{ __($desc) }}</span></span>
                    </label>
                @endforeach
            </div>
            @error('business_mode')<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror
            <div class="mt-3"><label class="label">{{ __('النشاط') }}</label>
                @include('partials.business-kind', ['mode' => old('business_mode', $businessMode), 'kind' => old('business_kind')])
                @error('business_kind')<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror</div>
        </fieldset>
        @if ($plans->count() === 1)
            @php $plan = $plans->first(); @endphp
            <input type="hidden" name="plan" value="{{ $plan->code }}">
            <div class="sm:col-span-2" data-single-plan>
                <span class="label">{{ __('الاشتراك') }}</span>
                <div @class(['grid gap-2', 'sm:grid-cols-3' => count($plan->cycles()) === 3, 'sm:grid-cols-2' => count($plan->cycles()) === 2])>
                    @foreach ($plan->cycles() as $c)
                        <label class="relative flex cursor-pointer flex-col rounded-xl border border-slate-200 p-3 has-[:checked]:border-slate-900 has-[:checked]:ring-1 has-[:checked]:ring-slate-900 dark:border-slate-700 dark:has-[:checked]:border-white dark:has-[:checked]:ring-white" data-cycle-card="{{ $c }}">
                            <span class="flex items-center gap-2 font-bold"><input type="radio" name="cycle" value="{{ $c }}" @checked(old('cycle', in_array($cycle, $plan->cycles(), true) ? $cycle : $plan->cycles()[0]) === $c)> {{ __(\App\Models\Subscription::CYCLES[$c]) }}</span>
                            <span class="mt-1 text-sm"><bdi class="font-bold">{{ number_format($plan->perMonth($c), $plan->perMonth($c) == floor($plan->perMonth($c)) ? 0 : 2) }}</bdi> <x-sar /> {{ __('/ شهريًا') }}</span>
                            <span class="mt-0.5 text-xs text-slate-500">@if ($c === 'monthly'){{ __('يُدفع كل شهر') }}@else<bdi>{{ number_format($plan->price($c)) }}</bdi> <x-sar /> {{ $c === 'yearly' ? __('كل سنة') : __('كل سنتين') }}@endif</span>
                            @if ($plan->savingPct($c) > 0)<span class="absolute end-2 top-2 badge">{{ __('وفّر :pct%', ['pct' => $plan->savingPct($c)]) }}</span>@endif
                        </label>
                    @endforeach
                </div>
                @error('cycle')<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror
                <p class="mt-2 text-xs text-slate-500">{{ app(\App\Payments\HyperPay::class)->enabled() ? __('متجرك جاهز فور التسجيل، وتكمل الدفع خلال :days أيام بمدى أو بطاقة ائتمانية أو Apple Pay أو بالتحويل البنكي. الأسعار لا تشمل ضريبة القيمة المضافة.', ['days' => $paymentDays]) : __('متجرك جاهز فور التسجيل، وتكمل الدفع بالتحويل البنكي خلال :days أيام. الأسعار لا تشمل ضريبة القيمة المضافة.', ['days' => $paymentDays]) }}</p>
            </div>
        @else
            <div class="sm:col-span-2">
                <span class="label">{{ __('الباقة') }}</span>
                <div @class(['grid gap-2', 'sm:grid-cols-3' => $plans->count() >= 3, 'sm:grid-cols-2' => $plans->count() < 3])>
                    @foreach ($plans as $plan)
                        <label class="flex cursor-pointer flex-col rounded-xl border border-slate-200 p-3 has-[:checked]:border-slate-900 has-[:checked]:ring-1 has-[:checked]:ring-slate-900 dark:border-slate-700 dark:has-[:checked]:border-white dark:has-[:checked]:ring-white">
                            <span class="flex items-center gap-2 font-bold"><input type="radio" name="plan" value="{{ $plan->code }}" @checked(old('plan', $selected) === $plan->code)> {{ $plan->label('name') }}</span>
                            <span class="mt-1 text-xs text-slate-500"><bdi>{{ number_format($plan->price_monthly) }}</bdi> <x-sar /> {{ __('شهريًا') }}</span>
                        </label>
                    @endforeach
                </div>
            </div>
            <div class="sm:col-span-2">
                <span class="label">{{ __('دورة الدفع') }}</span>
                <div class="flex gap-4 text-sm">
                    <label class="flex items-center gap-2"><input type="radio" name="cycle" value="monthly" @checked(old('cycle', $cycle) === 'monthly')> {{ __('شهري') }}</label>
                    <label class="flex items-center gap-2"><input type="radio" name="cycle" value="yearly" @checked(old('cycle', $cycle) === 'yearly')> {{ __('سنوي') }}</label>
                    <label class="flex items-center gap-2"><input type="radio" name="cycle" value="biennial" @checked(old('cycle', $cycle) === 'biennial')> {{ __('سنتان') }}</label>
                </div>
            </div>
        @endif
        @error('plan')<p class="-mt-3 text-sm text-red-600 sm:col-span-2">{{ $message }}</p>@enderror
        @foreach ([
            ['store_name', 'اسم المنشأة', 'text', 'organization', false, true],
            ['store_name_other', 'اسم المنشأة بالإنجليزية (اختياري)', 'text', 'off', false, true],
            ['brand_name', 'اسم العلامة التجارية (اختياري)', 'text', 'off', false, true],
            ['owner_name', 'اسمك', 'text', 'name', false, false],
            ['phone', 'رقم الجوال', 'tel', 'tel', true, false],
            ['email', 'البريد الإلكتروني', 'email', 'email', true, true],
            ['password', 'كلمة المرور', 'password', 'new-password', true, false],
            ['password_confirmation', 'تأكيد كلمة المرور', 'password', 'new-password', true, false],
        ] as [$name, $label, $type, $auto, $ltr, $wide])
            <div @class(['sm:col-span-2' => $wide])>
                <label class="label" for="{{ $name }}">{{ __($label) }}</label>
                <input id="{{ $name }}" name="{{ $name }}" type="{{ $type }}" autocomplete="{{ $auto }}" @if ($ltr) dir="ltr" @endif
                    @unless ($type === 'password') value="{{ old($name) }}" @endunless
                    @if ($name === 'phone') placeholder="05XXXXXXXX" inputmode="numeric" maxlength="10" @endif
                    @if ($name === 'store_name_other') dir="auto" data-other-name @endif
                    @unless (in_array($name, ['brand_name', 'store_name_other'], true)) required @endunless
                    @class(['input py-2.5', 'border-red-500' => $errors->has($name)])>
                @if ($name === 'store_name')<p class="mt-1 text-xs text-slate-500">{{ __('كما في السجل التجاري، ويظهر في الفواتير.') }}</p>@endif
                @if ($name === 'store_name_other')<p class="mt-1 text-xs text-slate-500">{{ __('يُعرض حين تكون لغة الواجهة الأخرى، وإلا يُعرض الاسم الأول.') }}</p>@endif
                @if ($name === 'brand_name')<p class="mt-1 text-xs text-slate-500">{{ __('الاسم الذي يعرفك به عملاؤك، إن كان غير اسم المنشأة.') }}</p>@endif
                @error($name)<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror
                @if ($name === 'password')<p class="mt-1 text-xs text-slate-500">{{ __('8 أحرف على الأقل، فيها حروف وأرقام.') }}</p>@endif
            </div>
        @endforeach
        <label class="flex items-start gap-2 text-sm sm:col-span-2">
            <input type="checkbox" name="terms" value="1" class="mt-1" @checked(old('terms'))>
            <span>{{ __('أوافق على') }} <a href="{{ route($en ? 'terms.en' : 'terms') }}" target="_blank" data-peek="{{ route($en ? 'terms.en' : 'terms') }}" class="font-medium underline">{{ __('الشروط والأحكام وسياسة الاسترداد') }}</a> {{ __('و') }}<a href="{{ route($en ? 'privacy.en' : 'privacy') }}" target="_blank" data-peek="{{ route($en ? 'privacy.en' : 'privacy') }}" class="font-medium underline">{{ __('سياسة الخصوصية') }}</a>، {{ __('وأقر أن عمري 18 عامًا أو أكثر.') }}</span>
        </label>
        @error('terms')<p class="-mt-3 text-sm text-red-600 sm:col-span-2">{{ $message }}</p>@enderror
        <button class="btn btn-primary w-full py-3 sm:col-span-2">{{ __('إنشاء المتجر') }}</button>
    </form>
    <script>
        // لغة اسم المنشأة (TAS-2748): الاسم اللاتيني يجعل الحقل الآخر للاسم العربي، والعكس
        (() => {
            const first = document.getElementById('store_name'), other = document.querySelector('[data-other-name]');
            if (!first || !other) return;
            const label = document.querySelector('label[for="store_name_other"]');
            const text = {{ \Illuminate\Support\Js::from(['ar' => __('اسم المنشأة بالعربية (اختياري)'), 'en' => __('اسم المنشأة بالإنجليزية (اختياري)')]) }};
            const sync = () => { const latin = first.value.trim() !== '' && !/\p{Script=Arabic}/u.test(first.value); label.textContent = latin ? text.ar : text.en; };
            first.addEventListener('input', sync); sync();
        })();
    </script>
    <p class="mt-6 text-center text-sm text-slate-500">{{ __('لديك حساب؟') }} <a href="{{ $en ? route('login.en') : route('login') }}" class="font-semibold text-slate-900 underline underline-offset-4 dark:text-white">{{ __('سجّل الدخول') }}</a></p>
</x-auth-shell>
