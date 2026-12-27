@php
    $en = app()->getLocale() === 'en';
    $otherOpen = filled(old('store_name_other', $req?->store_name_other)) || $errors->has('store_name_other');
    // بوابة لفين الطبي (BUG-4572): «المنشأة» بدل «المتجر»
    $med = \App\Support\Brand::onMed();
@endphp
<x-signup-shell step="details" :req="$req" :heading="$med ? __('سجّل منشأتك الطبية') : __('سجّل متجرك')" :subheading="$med ? __('ابدأ ببياناتك، ثم نتحقق من جوالك وبريدك، وبعدها تجهّز منشأتك.') : __('ابدأ ببياناتك، ثم نتحقق من جوالك وبريدك، وبعدها تجهّز متجرك.')">
    {{-- إحالة التاجر (TAS-3951): العلامة التجارية للمتجر المحيل فقط، ولا يُذكر شيء إن لم تكن له علامة --}}
    @if (! empty($referrer))
        <p class="mb-5 rounded-xl border border-slate-200 px-4 py-3 text-sm dark:border-slate-800" data-referrer>{!! __('دعاك :brand إلى نظام لفين', ['brand' => '<strong>'.e($referrer).'</strong>']) !!}</p>
    @endif
    <form method="POST" action="{{ route('signup.store') }}" class="grid gap-x-4 gap-y-5 sm:grid-cols-2" novalidate>
        @csrf
        @if ($en)<input type="hidden" name="lang" value="en">@endif
        @foreach (['plan' => $plan, 'cycle' => $cycle, 'business_mode' => $businessMode] as $k => $v)
            @if ($v)<input type="hidden" name="{{ $k }}" value="{{ $v }}">@endif
        @endforeach
        @if ($errors->any())
            <div class="rounded-xl border border-red-300 bg-red-50 p-3 text-sm text-red-700 sm:col-span-2 dark:border-red-900 dark:bg-red-950/40 dark:text-red-300" role="alert">{{ __('راجع الحقول المظللة ثم أعد المحاولة.') }}</div>
        @endif
        @foreach ([
            ['store_name', $med ? 'اسم المنشأة' : 'اسم المتجر', 'text', 'organization', false, true],
            ['store_name_other', $med ? 'اسم المنشأة بالإنجليزية (اختياري)' : 'اسم المتجر بالإنجليزية (اختياري)', 'text', 'off', false, true],
            ['owner_name', 'اسم المالك', 'text', 'name', false, true],
            ['phone', 'رقم الجوال', 'tel', 'tel', true, false],
            ['email', 'البريد الإلكتروني', 'email', 'email', true, false],
        ] as [$name, $label, $type, $auto, $ltr, $wide])
            <div @class(['sm:col-span-2' => $wide]) @if ($name === 'store_name_other') data-other-wrap @unless ($otherOpen) hidden @endunless @endif>
                <label class="label" for="{{ $name }}">{{ __($label) }}</label>
                <input id="{{ $name }}" name="{{ $name }}" type="{{ $type }}" autocomplete="{{ $auto }}" @if ($ltr) dir="ltr" @endif
                    value="{{ old($name, $req?->{$name}) }}"
                    @if ($name === 'phone') placeholder="05XXXXXXXX" inputmode="numeric" maxlength="10" @endif
                    @if ($name === 'store_name_other') dir="auto" data-other-name @endif
                    @unless ($name === 'store_name_other') required @endunless
                    @class(['input py-2.5', 'border-red-500' => $errors->has($name)])>
                @if ($name === 'store_name')
                    <p class="mt-1 text-xs text-slate-500">{{ $med ? __('الاسم الذي يعرفك به مرضاك، ويظهر في الفواتير والتقارير.') : __('الاسم الذي يعرفك به عملاؤك (العلامة التجارية)، ويظهر في الفواتير والمتجر.') }}</p>
                    {{-- الاسم باللغة الأخرى عند الطلب فقط (#130) --}}
                    <button type="button" class="mt-2 inline-flex items-center gap-1 text-sm font-semibold underline-offset-4 hover:underline" data-other-add @if ($otherOpen) hidden @endif>
                        <span aria-hidden="true">+</span><span data-other-add-label>{{ __('إضافة الاسم بالإنجليزية') }}</span>
                    </button>
                @endif
                @if ($name === 'phone')<p class="mt-1 text-xs text-slate-500">{{ __('نرسل إليه رمز التحقق.') }}</p>@endif
                @if ($name === 'email')<p class="mt-1 text-xs text-slate-500">{{ __('نرسل إليه رمز التحقق.') }}</p>@endif
                @error($name)<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror
            </div>
        @endforeach
        <label class="flex items-start gap-2 text-sm sm:col-span-2">
            <input type="checkbox" name="terms" value="1" class="mt-1" @checked(old('terms', (bool) $req))>
            <span>{{ __('أوافق على') }} <a href="{{ route($en ? 'terms.en' : 'terms') }}" target="_blank" data-peek="{{ route($en ? 'terms.en' : 'terms') }}" class="font-medium underline">{{ __('الشروط والأحكام وسياسة الاسترداد') }}</a> {{ $en ? 'and ' : 'و' }}<a href="{{ route($en ? 'privacy.en' : 'privacy') }}" target="_blank" data-peek="{{ route($en ? 'privacy.en' : 'privacy') }}" class="font-medium underline">{{ __('سياسة الخصوصية') }}</a>{{ $en ? ',' : '،' }} {{ __('وأقر أن عمري 18 عامًا أو أكثر.') }}</span>
        </label>
        @error('terms')<p class="-mt-3 text-sm text-red-600 sm:col-span-2">{{ $message }}</p>@enderror
        <button class="btn btn-primary w-full py-3 sm:col-span-2">{{ __('التالي: التحقق') }}</button>
    </form>
    <script>
        // لغة اسم المتجر (TAS-2748): الاسم اللاتيني يجعل الحقل الآخر للاسم العربي، والعكس.
        // والحقل الآخر مخفي حتى يطلبه المالك بزر «+ إضافة الاسم…» (#130)
        (() => {
            const first = document.getElementById('store_name'), other = document.querySelector('[data-other-name]');
            if (!first || !other) return;
            const label = document.querySelector('label[for="store_name_other"]'), wrap = document.querySelector('[data-other-wrap]');
            const add = document.querySelector('[data-other-add]'), addLabel = document.querySelector('[data-other-add-label]');
            const text = {{ \Illuminate\Support\Js::from(['ar' => $med ? __('اسم المنشأة بالعربية (اختياري)') : __('اسم المتجر بالعربية (اختياري)'), 'en' => $med ? __('اسم المنشأة بالإنجليزية (اختياري)') : __('اسم المتجر بالإنجليزية (اختياري)'), 'addAr' => __('إضافة الاسم بالعربية'), 'addEn' => __('إضافة الاسم بالإنجليزية')]) }};
            const sync = () => {
                const latin = first.value.trim() !== '' && !/\p{Script=Arabic}/u.test(first.value);
                label.textContent = latin ? text.ar : text.en;
                addLabel.textContent = latin ? text.addAr : text.addEn;
            };
            add.hidden = !wrap.hidden;
            add.addEventListener('click', () => { wrap.hidden = false; add.hidden = true; other.focus(); });
            first.addEventListener('input', sync); sync();
        })();
    </script>
    <p class="mt-6 text-center text-sm text-slate-500">{{ __('لديك حساب؟') }} <a href="{{ $en ? route('login.en') : route('login') }}" class="font-semibold text-slate-900 underline underline-offset-4 dark:text-white">{{ __('سجّل الدخول') }}</a></p>
</x-signup-shell>
