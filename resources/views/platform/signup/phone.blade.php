<x-signup-shell step="phone" :req="$req" :heading="__('تحقق من جوالك')" :subheading="__('أرسلنا رمزًا من 6 أرقام إلى :phone.', ['phone' => $req->maskedPhone()])">
    <form method="POST" action="{{ route('signup.phone.verify') }}" class="grid gap-5" novalidate>
        @csrf
        <div>
            <label class="label" for="code">{{ __('رمز التحقق') }}</label>
            <input id="code" name="code" type="text" inputmode="numeric" autocomplete="one-time-code" maxlength="6" dir="ltr" autofocus required
                @class(['input py-3 text-center text-2xl font-bold tracking-[.5em]', 'border-red-500' => $errors->has('code')])>
            @error('code')<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror
            @if ($debugCode)<p class="mt-2 text-xs text-slate-500" data-debug-code>{{ __('بيئة التجربة: الرمز :code', ['code' => $debugCode]) }}</p>@endif
        </div>
        <button class="btn btn-primary w-full py-3">{{ __('تحقق ومتابعة') }}</button>
    </form>
    <div class="mt-5 flex flex-wrap items-center justify-between gap-3 text-sm">
        <form method="POST" action="{{ route('signup.phone.resend') }}">
            @csrf
            <button class="font-semibold underline underline-offset-4 disabled:cursor-not-allowed disabled:text-slate-400 disabled:no-underline" data-resend="{{ $wait }}" data-label="{{ __('إعادة إرسال الرمز') }}" data-wait-label="{{ __('إعادة الإرسال بعد :s ث') }}">{{ __('إعادة إرسال الرمز') }}</button>
        </form>
        <a href="{{ route('signup', ['edit' => 1]) }}" class="text-slate-500 underline underline-offset-4">{{ __('تغيير الرقم أو البيانات') }}</a>
    </div>
    @include('platform.signup._resend')
</x-signup-shell>
