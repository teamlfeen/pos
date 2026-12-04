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
    @if (session('warning'))
        <div class="mb-5 rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900 dark:border-amber-900 dark:bg-amber-950 dark:text-amber-200" data-login-warning>{{ session('warning') }}</div>
    @endif
    <form method="POST" action="/login" class="space-y-5">
        @csrf
        <div>
            <label class="label" for="email">{{ __('البريد الإلكتروني') }}</label>
            <input id="email" name="email" type="email" value="{{ old('email') }}" autocomplete="username" @class(['input py-3', 'border-red-500' => $errors->has('email')]) required autofocus dir="ltr" placeholder="name@company.com">
            @error('email')<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror
        </div>
        <div>
            <label class="label" for="password">{{ __('كلمة المرور') }}</label>
            <div class="relative">
                <input id="password" name="password" type="password" autocomplete="current-password" class="input py-3 pe-12" required dir="ltr">
                <button type="button" class="absolute inset-y-0 end-0 grid w-11 place-items-center text-slate-400 hover:text-slate-700 dark:hover:text-slate-200" aria-label="{{ __('إظهار كلمة المرور') }}" title="{{ __('إظهار كلمة المرور') }}"
                    onclick="const i = document.getElementById('password'); i.type = i.type === 'password' ? 'text' : 'password';">
                    <svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7S2 12 2 12z"/><circle cx="12" cy="12" r="3"/></svg>
                </button>
            </div>
        </div>
        {{-- تحت حقل كلمة المرور: «تذكرني» في البداية و«نسيت كلمة المرور» في النهاية --}}
        <div class="-mt-1 flex flex-wrap items-center justify-between gap-2">
            <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="remember" class="rounded"> {{ __('تذكرني على هذا الجهاز') }}</label>
            <a href="{{ route('password.request') }}" class="text-sm font-medium text-slate-600 hover:text-slate-900 hover:underline dark:text-slate-300 dark:hover:text-white">{{ __('نسيت كلمة المرور؟') }}</a>
        </div>
        <button class="btn btn-primary w-full py-3 text-base">{{ __('دخول') }}</button>
    </form>
    {{-- على نطاق متجر خاص لا تسجيل متاجر جديدة (TAS-2727) --}}
    @if (config('platform.signup_enabled') && ! \App\Support\StoreDomain::current())
        <div class="mt-8 rounded-2xl border border-slate-200 p-4 text-center text-sm dark:border-slate-800">
            <span class="text-slate-500">{{ __('ليس لديك متجر؟') }}</span>
            <a href="{{ route(app()->getLocale() === 'en' ? 'signup.en' : 'signup') }}" class="font-semibold text-slate-900 underline underline-offset-4 dark:text-white">{{ __('سجّل متجرك') }}</a>
        </div>
    @endif
</x-auth-shell>
