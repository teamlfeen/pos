@php
    $p = $guard === 'platform' ? 'admin.login.verify' : 'login.verify';
    $labels = ['sms' => __('رمز على الجوال'), 'email' => __('رمز على البريد'), 'totp' => __('تطبيق المصادقة')];
    $dest = "\u{2066}".$c['destination']."\u{2069}"; // اتجاه ثابت للرقم المخفي داخل النص العربي
    $sub = match (true) {
        filled($c['notice'] ?? null) => __('اختر طريقة أخرى أدناه، أو اكتب أحد رموز الاسترداد.'),
        $c['method'] === 'totp' => __('اكتب الرمز المكوّن من 6 أرقام الظاهر في تطبيق المصادقة.'),
        $c['method'] === 'email' => __('أرسلنا رمزًا من 6 أرقام إلى بريدك :dest.', ['dest' => $dest]),
        default => __('أرسلنا رمزًا من 6 أرقام إلى جوالك :dest.', ['dest' => $dest]),
    };
@endphp
{{-- رمز التحقق بعد كلمة المرور (TAS-3101)، أو رمز الدخول بالجوال بلا كلمة مرور (TAS-3199) --}}
<x-auth-shell :title="__('رمز التحقق')" :heading="__('تحقق من هويتك')" :subheading="$sub">
    <x-slot:langSwitch>
        <form method="POST" action="{{ route('locale') }}">@csrf
            <input type="hidden" name="locale" value="{{ app()->getLocale() === 'en' ? 'ar' : 'en' }}">
            <button class="rounded-full border border-slate-200 px-4 py-1.5 text-sm font-medium hover:bg-slate-100 dark:border-slate-700 dark:hover:bg-slate-800" lang="{{ app()->getLocale() === 'en' ? 'ar' : 'en' }}">{{ app()->getLocale() === 'en' ? 'العربية' : 'English' }}</button>
        </form>
    </x-slot:langSwitch>
    @if (session('status'))
        <div class="mb-5 rounded-xl border border-slate-200 bg-slate-50 px-4 py-3 text-sm dark:border-slate-800 dark:bg-slate-900" role="status">{{ session('status') }}</div>
    @endif
    @if (filled($c['notice'] ?? null))
        <div class="mb-5 rounded-xl border border-slate-300 bg-slate-50 px-4 py-3 text-sm font-medium dark:border-slate-700 dark:bg-slate-900" role="alert" data-2fa-notice>{{ $c['notice'] }}</div>
    @endif
    @isset($c['debug_code'])
        <p class="mb-4 rounded-xl border border-dashed border-slate-300 px-4 py-2 text-sm dark:border-slate-700" data-debug-code>{{ empty($c['sandbox']) ? __('بيئة التجربة — الرمز:') : __('حساب تجربة: لا تُرسل رسائل، والرمز:') }} <b dir="ltr">{{ $c['debug_code'] }}</b></p>
    @endisset
    <form method="POST" action="{{ route($p.'.submit') }}" class="space-y-5" data-once>
        @csrf
        <div>
            <label class="label" for="code">{{ __('رمز التحقق') }}</label>
            <input id="code" name="code" type="text" inputmode="numeric" autocomplete="one-time-code" maxlength="20" @class(['input py-3 text-center text-xl tracking-[0.4em]', 'border-red-500' => $errors->has('code')]) required autofocus dir="ltr" placeholder="••••••">
            @error('code')<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror
            <p class="mt-1 text-xs text-slate-500">{{ __('أو اكتب أحد رموز الاسترداد.') }}</p>
        </div>
        {{-- في الدخول بالجوال بلا كلمة مرور الرمز هو الدخول نفسه، فلا يُتخطى (TAS-3199) --}}
        @unless ($c['passwordless'])
            <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="trust" value="1" class="rounded"> {{ __('لا تطلب الرمز على هذا الجهاز لمدة 30 يومًا') }}</label>
        @endunless
        <button class="btn btn-primary w-full py-3 text-base">{{ __('تحقق ودخول') }}</button>
    </form>

    <div class="mt-6 space-y-3 text-sm">
        @if ($c['can_resend'])
            <form method="POST" action="{{ route($p.'.resend') }}" class="flex flex-wrap items-center justify-between gap-2">@csrf
                <span class="text-slate-500">{{ __('لم يصلك الرمز؟') }}</span>
                <button class="font-medium underline underline-offset-4 disabled:opacity-50" data-resend data-wait="{{ $c['resend_in'] }}" @disabled($c['resend_in'] > 0)>{{ __('إعادة إرسال الرمز') }}<span data-left></span></button>
            </form>
        @endif
        @if (count($c['methods']) > 1)
            <div class="flex flex-wrap items-center gap-2 border-t border-slate-200 pt-3 dark:border-slate-800">
                <span class="text-slate-500">{{ __('طريقة أخرى:') }}</span>
                @foreach ($c['methods'] as $m)
                    @continue($m === $c['method'])
                    <form method="POST" action="{{ route($p.'.resend') }}">@csrf<input type="hidden" name="method" value="{{ $m }}">
                        <button class="rounded-full border border-slate-200 px-3 py-1 hover:bg-slate-100 dark:border-slate-700 dark:hover:bg-slate-800">{{ $labels[$m] }}</button>
                    </form>
                @endforeach
            </div>
        @endif
        <a href="{{ route($guard === 'platform' ? 'admin.login' : 'login') }}" class="inline-block text-slate-500 hover:underline">{{ __('العودة إلى الدخول') }}</a>
    </div>
    <script>
        (() => {
            const b = document.querySelector('[data-resend]');
            if (!b) return;
            let left = +b.dataset.wait;
            const out = b.querySelector('[data-left]');
            const tick = () => {
                out.textContent = left > 0 ? ` (${left})` : '';
                b.disabled = left > 0;
                if (left-- > 0) setTimeout(tick, 1000);
            };
            tick();
        })();
    </script>
</x-auth-shell>
