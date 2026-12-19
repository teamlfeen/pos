{{-- دخول بوابة مسوقي المنصة (TAS-2975): الجوال ثم رمز من 4 أرقام --}}
<x-auth-shell :title="__('بوابة المسوقين')" :heading="__('بوابة المسوقين')" :subheading="__('تابع رصيدك والمشتركين عن طريقك، واطلب سحب عمولاتك.')">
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
        <form method="POST" action="{{ route('marketer.verify') }}" class="space-y-5" data-marketer-code>@csrf
            <input type="hidden" name="phone" value="{{ $phone }}">
            <p class="text-sm text-slate-500">{{ __('أدخل الرمز المرسل إلى') }} <bdi dir="ltr" class="font-medium text-slate-900 dark:text-white">{{ $phone }}</bdi></p>
            <div>
                <label class="label" for="mk-code">{{ __('رمز الدخول') }}</label>
                <input id="mk-code" name="code" inputmode="numeric" pattern="\d{4}" maxlength="4" autocomplete="one-time-code" @class(['input py-3 text-center text-2xl tracking-[.5em]', 'border-red-500' => $errors->has('code')]) required autofocus dir="ltr">
                @error('code')<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror
                @if ($debug)<p class="mt-1 text-xs text-slate-500">{{ __('رمز التجربة:') }} <b dir="ltr">{{ $debug }}</b></p>@endif
            </div>
            <button class="btn btn-primary w-full py-3">{{ __('دخول') }}</button>
            <a href="{{ route('marketer.login') }}" class="block text-center text-sm text-slate-500 underline">{{ __('تغيير الرقم أو إعادة الإرسال') }}</a>
        </form>
    @else
        <form method="POST" action="{{ route('marketer.code') }}" class="space-y-5" data-marketer-phone>@csrf
            <div>
                <label class="label" for="mk-phone">{{ __('رقم الجوال') }}</label>
                <input id="mk-phone" name="phone" type="tel" value="{{ old('phone') }}" autocomplete="tel" @class(['input py-3', 'border-red-500' => $errors->has('phone')]) required autofocus dir="ltr" placeholder="05xxxxxxxx">
                @error('phone')<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror
            </div>
            <button class="btn btn-primary w-full py-3">{{ __('أرسل رمز الدخول') }}</button>
            <p class="text-center text-sm text-slate-500">{{ __('لست مسوّقًا بعد؟') }} <a href="{{ route('marketer.join') }}" class="font-semibold text-slate-900 underline dark:text-white">{{ __('سجّل في البرنامج') }}</a> · <a href="{{ route('marketer.terms') }}" class="underline">{{ __('شروط البرنامج') }}</a></p>
        </form>
    @endif
</x-auth-shell>
