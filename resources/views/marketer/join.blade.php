{{-- التسجيل الذاتي في برنامج المسوقين (TAS-3127): البيانات والموافقة، ثم رمز على الجوال، ثم المراجعة أو الاعتماد التلقائي --}}
<x-auth-shell :title="__('انضم إلى برنامج المسوقين')" :heading="__('انضم إلى برنامج المسوقين')" :subheading="__('سجّل مجانًا، وخذ رمزًا ورابطًا، واكسب عمولة عن كل متجر يشترك عن طريقك.')">
    <x-slot:langSwitch>
        <form method="POST" action="{{ route('locale') }}">@csrf
            <input type="hidden" name="locale" value="{{ app()->getLocale() === 'en' ? 'ar' : 'en' }}">
            <button class="rounded-full border border-slate-200 px-4 py-1.5 text-sm font-medium hover:bg-slate-100 dark:border-slate-700 dark:hover:bg-slate-800" lang="{{ app()->getLocale() === 'en' ? 'ar' : 'en' }}">{{ app()->getLocale() === 'en' ? 'العربية' : 'English' }}</button>
        </form>
    </x-slot:langSwitch>

    @if (session('status'))
        <div class="mb-5 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800 dark:border-emerald-900 dark:bg-emerald-950 dark:text-emerald-200">{{ session('status') }}</div>
    @endif
    @if ($phone)
        <form method="POST" action="{{ route('marketer.join.verify') }}" class="space-y-5" data-join-code>@csrf
            <input type="hidden" name="phone" value="{{ $phone }}">
            <p class="text-sm text-slate-500">{{ __('أدخل الرمز المرسل إلى') }} <bdi dir="ltr" class="font-medium text-slate-900 dark:text-white">{{ $phone }}</bdi></p>
            <div>
                <label class="label" for="mj-code">{{ __('رمز التأكيد') }}</label>
                <input id="mj-code" name="code" inputmode="numeric" pattern="\d{4}" maxlength="4" autocomplete="one-time-code" @class(['input py-3 text-center text-2xl tracking-[.5em]', 'border-red-500' => $errors->has('code')]) required autofocus dir="ltr">
                @error('code')<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror
                @if ($debug)<p class="mt-1 text-xs text-slate-500">{{ __('رمز التجربة:') }} <b dir="ltr">{{ $debug }}</b></p>@endif
            </div>
            <button class="btn btn-primary w-full py-3">{{ __('تأكيد التسجيل') }}</button>
            <a href="{{ route('marketer.join') }}" class="block text-center text-sm text-slate-500 underline">{{ __('تعديل البيانات أو إعادة الإرسال') }}</a>
        </form>
    @elseif (! $settings['on'])
        <p class="rounded-xl bg-slate-100 px-4 py-3 text-sm dark:bg-slate-800">{{ __('التسجيل في البرنامج متوقف الآن.') }}</p>
    @else
        <form method="POST" action="{{ route('marketer.join.code') }}" class="space-y-4" data-join-form>@csrf
            @if ($errors->any())<div class="rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-800 dark:border-rose-900 dark:bg-rose-950 dark:text-rose-200" role="alert">{{ $errors->first() }}</div>@endif
            <div><label class="label" for="mj-name">{{ __('الاسم الكامل') }}</label><input id="mj-name" name="name" value="{{ old('name') }}" class="input" maxlength="120" required autocomplete="name"></div>
            <div><label class="label" for="mj-phone">{{ __('رقم الجوال') }}</label><input id="mj-phone" name="phone" type="tel" value="{{ old('phone') }}" class="input" dir="ltr" placeholder="05xxxxxxxx" required autocomplete="tel"></div>
            <div class="grid gap-4 sm:grid-cols-2">
                <div><label class="label" for="mj-email">{{ __('البريد') }}</label><input id="mj-email" name="email" type="email" value="{{ old('email') }}" class="input" dir="ltr" required autocomplete="email"></div>
                <div><label class="label" for="mj-city">{{ __('المدينة') }}</label><input id="mj-city" name="city" value="{{ old('city') }}" class="input" maxlength="60" required></div>
            </div>
            <fieldset>
                <legend class="label">{{ __('كيف تسوّق؟') }}</legend>
                <div class="grid gap-2 sm:grid-cols-2">
                    @foreach (\App\Models\Marketer::CHANNELS as $k => $l)
                        <label class="flex items-center gap-2 rounded-xl border border-slate-200 px-3 py-2 text-sm dark:border-slate-700"><input type="checkbox" name="channels[]" value="{{ $k }}" @checked(in_array($k, old('channels', []), true))> {{ __($l) }}</label>
                    @endforeach
                </div>
            </fieldset>
            <div><label class="label" for="mj-cr">{{ __('السجل التجاري (إن كان لك نشاط تجاري)') }}</label><input id="mj-cr" name="cr_number" value="{{ old('cr_number') }}" class="input" dir="ltr" inputmode="numeric" maxlength="20"></div>
            <label class="flex items-start gap-2 text-sm"><input type="checkbox" name="terms" value="1" class="mt-1" required @checked(old('terms'))> <span>{!! __('قرأت :terms وأوافق عليها، ولا عمولة على متجر أملكه.', ['terms' => '<a href="'.route('marketer.terms').'" target="_blank" class="font-semibold underline">'.e(__('شروط البرنامج')).'</a>']) !!}</span></label>
            <button class="btn btn-primary w-full py-3">{{ __('أرسل رمز التأكيد') }}</button>
            <p class="text-center text-sm text-slate-500">{{ __('مسجّل من قبل؟') }} <a href="{{ route('marketer.login') }}" class="font-semibold text-slate-900 underline dark:text-white">{{ __('ادخل') }}</a></p>
        </form>
    @endif
</x-auth-shell>
