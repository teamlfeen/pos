<x-signup-shell step="email" :req="$req" :heading="__('وثّق متجرك من بريدك')" :subheading="__('أرسلنا رابط التوثيق إلى :email. افتحه لتعيين كلمة المرور، ولو من جهاز آخر.', ['email' => $req->maskedEmail()])">
    <div class="grid gap-4">
        <div class="flex items-start gap-3 rounded-2xl border border-slate-200 p-4 dark:border-slate-700">
            <svg class="mt-0.5 size-8 shrink-0" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><path d="M3 7l9 6 9-6M5 5h14a2 2 0 012 2v10a2 2 0 01-2 2H5a2 2 0 01-2-2V7a2 2 0 012-2z"/></svg>
            <div class="min-w-0 text-sm leading-6">
                <p class="font-bold">{{ __('افتح بريدك') }}</p>
                <p class="text-slate-500">{{ __('الرابط صالح :hours ساعة. إن لم تجد الرسالة فابحث في البريد غير المرغوب فيه.', ['hours' => \App\Platform\Signup::LINK_HOURS]) }}</p>
            </div>
        </div>
        @error('email')<p class="text-sm text-red-600" role="alert">{{ $message }}</p>@enderror
        @if ($debugLink)
            <a href="{{ $debugLink }}" class="btn btn-ghost w-full border border-dashed border-slate-300 dark:border-slate-700" data-debug-link>{{ __('بيئة التجربة: فتح رابط التوثيق') }}</a>
        @endif
    </div>
    <div class="mt-5 flex flex-wrap items-center justify-between gap-3 text-sm">
        <form method="POST" action="{{ route('signup.email.resend') }}">
            @csrf
            <button class="font-semibold underline underline-offset-4 disabled:cursor-not-allowed disabled:text-slate-400 disabled:no-underline" data-resend="{{ $wait }}" data-label="{{ __('إعادة إرسال الرابط') }}" data-wait-label="{{ __('إعادة الإرسال بعد :s ث') }}">{{ __('إعادة إرسال الرابط') }}</button>
        </form>
        <a href="{{ route('signup', ['edit' => 1]) }}" class="text-slate-500 underline underline-offset-4">{{ __('تغيير البريد') }}</a>
    </div>
    @include('platform.signup._resend')
</x-signup-shell>
