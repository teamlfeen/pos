<x-auth-shell :title="__('تسجيل الدخول')" :heading="__('مرحبًا بعودتك')" :subheading="\App\Support\StoreDomain::current() ? __('سجّل الدخول إلى حسابك في :brand.', ['brand' => \App\Support\StoreDomain::current()->brandLabel()]) : (\App\Support\Brand::onMed() ? __('سجّل الدخول إلى لفين الطبي: الاستقبال والمرضى والتأمين والمختبر.') : __('سجّل الدخول إلى لوحة متجرك ونقطة البيع.'))">
    <x-slot:langSwitch>
        {{-- اللغة: زر يبدّل بين العربية والإنجليزية --}}
        <form method="POST" action="{{ route('locale') }}">@csrf
            <input type="hidden" name="locale" value="{{ app()->getLocale() === 'en' ? 'ar' : 'en' }}">
            <button class="rounded-full border border-slate-200 px-4 py-1.5 text-sm font-medium hover:bg-slate-100 dark:border-slate-700 dark:hover:bg-slate-800" lang="{{ app()->getLocale() === 'en' ? 'ar' : 'en' }}">{{ app()->getLocale() === 'en' ? 'العربية' : 'English' }}</button>
        </form>
    </x-slot:langSwitch>

    @if (session('status'))
        <div class="mb-5 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800 dark:border-emerald-900 dark:bg-emerald-950 dark:text-emerald-200">{{ session('status') }}</div>
    @endif
    @if (session('error'))
        <div class="mb-5 rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-800 dark:border-rose-900 dark:bg-rose-950 dark:text-rose-200" role="alert" data-login-error>{{ session('error') }}</div>
    @endif
    @if (session('warning'))
        <div class="mb-5 rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900 dark:border-amber-900 dark:bg-amber-950 dark:text-amber-200" data-login-warning>{{ session('warning') }}</div>
    @endif
    <form method="POST" action="/login" class="space-y-5" data-once>
        @csrf
        {{-- الجوال بلا كلمة مرور: يُرسل إليه رمز يكمل الدخول (TAS-3199)، والبريد مع كلمة المرور. النوع من المكتوب (TAS-3644) --}}
        @php $loginVia = ($typed = (string) old('identifier', old('email', old('phone', '')))) !== '' ? \App\Support\LoginIdentifier::kind($typed) : 'phone'; @endphp
        @include('partials.login-identifier', ['defaultVia' => 'phone'])
        <div data-only-via="email" @class(['hidden' => $loginVia !== 'email'])>
            <label class="label" for="password">{{ __('كلمة المرور') }}</label>
            <div class="relative">
                <input id="password" name="password" type="password" autocomplete="current-password" class="input py-3 pe-12" required @disabled($loginVia !== 'email') data-via-input dir="ltr">
                <button type="button" class="absolute inset-y-0 end-0 grid w-11 place-items-center text-slate-400 hover:text-slate-700 dark:hover:text-slate-200" aria-label="{{ __('إظهار كلمة المرور') }}" title="{{ __('إظهار كلمة المرور') }}"
                    onclick="const i = document.getElementById('password'); i.type = i.type === 'password' ? 'text' : 'password';">
                    <svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7S2 12 2 12z"/><circle cx="12" cy="12" r="3"/></svg>
                </button>
            </div>
        </div>
        {{-- تحت حقل كلمة المرور: «تذكرني» في البداية و«نسيت كلمة المرور» في النهاية --}}
        <div class="-mt-1 flex flex-wrap items-center justify-between gap-2">
            <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="remember" class="rounded" @checked(old('remember', ! $errors->any()))> {{ __('تذكرني على هذا الجهاز') }}</label>
            <a href="{{ route('password.request') }}" data-only-via="email" @class(['text-sm font-medium text-slate-600 hover:text-slate-900 hover:underline dark:text-slate-300 dark:hover:text-white', 'hidden' => $loginVia !== 'email'])>{{ __('نسيت كلمة المرور؟') }}</a>
        </div>
        <div>
            <button data-only-via="email" @class(['btn btn-primary w-full py-3 text-base', 'hidden' => $loginVia !== 'email'])>{{ __('دخول') }}</button>
            <button data-only-via="phone" @class(['btn btn-primary w-full py-3 text-base', 'hidden' => $loginVia !== 'phone'])>{{ __('إرسال رمز الدخول') }}</button>
        </div>
    </form>
    {{-- الدخول بمفتاح المرور (TAS-3783): بلا كلمة مرور وبلا رمز تحقق، ويظهر فقط إن دعم المتصفح مفاتيح المرور --}}
    <div class="hidden" data-passkey-only>
        <div class="my-5 flex items-center gap-3 text-xs text-slate-400" aria-hidden="true"><span class="h-px flex-1 bg-slate-200 dark:bg-slate-800"></span>{{ __('أو') }}<span class="h-px flex-1 bg-slate-200 dark:bg-slate-800"></span></div>
        <button type="button" class="btn btn-ghost w-full gap-2 border border-slate-300 py-3 text-base dark:border-slate-700" data-passkey-login>
            <svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="9" cy="8" r="4"/><path d="M3 20a6 6 0 0 1 9.5-4.9M17 11a3 3 0 1 1 0 6 3 3 0 0 1 0-6zM17 17v4M17 19h2"/></svg>
            {{ __('الدخول بمفتاح المرور') }}
        </button>
    </div>
    @include('partials.passkey-js')
    <script>
        document.querySelector('[data-passkey-login]')?.addEventListener('click', async (e) => {
            const b = e.currentTarget;
            b.disabled = true;
            try {
                const r = await Passkey.login(@js(route('login.passkey.options', [], false)), @js(route('login.passkey', [], false)), {remember: !!document.querySelector('input[name=remember]')?.checked});
                if (r && r.redirect) { location.href = r.redirect; return; }
            } catch (err) {
                window.toast ? window.toast(err.message, 'error') : alert(err.message);
            }
            b.disabled = false;
        });
    </script>
    {{-- على نطاق متجر خاص لا تسجيل متاجر جديدة (TAS-2727) --}}
    @if (config('platform.signup_enabled') && ! \App\Support\StoreDomain::current())
        <div class="mt-8 rounded-2xl border border-slate-200 p-4 text-center text-sm dark:border-slate-800">
            <span class="text-slate-500">{{ __('ليس لديك متجر؟') }}</span>
            <a href="{{ route(app()->getLocale() === 'en' ? 'signup.en' : 'signup') }}" class="font-semibold text-slate-900 underline underline-offset-4 dark:text-white">{{ __('سجّل متجرك') }}</a>
        </div>
    @endif
</x-auth-shell>
