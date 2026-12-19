<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" dir="{{ \App\Support\Locales::dir() }}">
<head>
    @include('partials.auth-head', ['title' => __('نسيت كلمة المرور')])
</head>
{{-- على نطاق متجر خاص: خلفية سادة يلونها تخصيص مظهره بدل تدرج المنصة --}}
<body @class(['grid min-h-screen place-items-center p-4 font-sans text-slate-800 dark:text-slate-100', 'bg-white dark:bg-slate-950' => \App\Support\StoreDomain::current(), 'bg-gradient-to-br from-brand-50 to-slate-100 dark:from-slate-950 dark:to-slate-900' => ! \App\Support\StoreDomain::current()])>
    {{-- اللغة: زر يبدّل بين العربية والإنجليزية --}}
    <form method="POST" action="{{ route('locale') }}" class="fixed end-4 top-4">@csrf
        <input type="hidden" name="locale" value="{{ app()->getLocale() === 'en' ? 'ar' : 'en' }}">
        <button class="rounded-full border border-slate-200 bg-white/70 px-4 py-1.5 text-sm font-medium hover:bg-white dark:border-slate-700 dark:bg-slate-900/70 dark:hover:bg-slate-900" lang="{{ app()->getLocale() === 'en' ? 'ar' : 'en' }}">{{ app()->getLocale() === 'en' ? 'العربية' : 'English' }}</button>
    </form>
    <div class="w-full max-w-sm">
        <div class="mb-6 text-center">
            @include('partials.auth-mark')
            <h1 class="text-xl font-bold">{{ __('نسيت كلمة المرور') }}</h1>
            <p class="text-sm text-slate-500">{{ \App\Support\StoreDomain::current()?->brandLabel() ?? __('نظام نقاط البيع والمخزون') }}</p>
        </div>
        @if (session('sent'))
            {{-- نجح الإرسال: رسالة واضحة بالبريد الذي وصل إليه الرابط --}}
            <div class="mb-4 flex gap-3 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800 dark:border-emerald-900 dark:bg-emerald-950 dark:text-emerald-200" role="status" data-reset-sent>
                <span class="grid size-6 shrink-0 place-items-center rounded-full bg-emerald-600 text-xs font-bold text-white" aria-hidden="true">✓</span>
                <div>
                    <div class="font-semibold">{{ __('أُرسل الرابط بنجاح') }}</div>
                    <p class="mt-0.5">{{ __('أرسلنا رابط تعيين كلمة المرور إلى :email. صلاحيته :min دقيقة، وإن لم تجده في الوارد فافتح البريد غير المرغوب.', ['email' => session('sent'), 'min' => config('auth.passwords.users.expire')]) }}</p>
                </div>
            </div>
        @endif
        @if (session('status'))
            <div class="mb-4 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800 dark:border-emerald-900 dark:bg-emerald-950 dark:text-emerald-200">{{ session('status') }}</div>
        @endif
        <form method="POST" action="{{ route('password.email') }}" class="card space-y-4">
            @csrf
            <p class="text-sm text-slate-500">{{ __('اكتب بريدك المسجل، وسنرسل لك رابطًا لتعيين كلمة مرور جديدة.') }}</p>
            <div>
                <label class="label" for="email">{{ __('البريد الإلكتروني') }}</label>
                <input id="email" name="email" type="email" value="{{ old('email') }}" class="input" required autofocus dir="ltr">
                @error('email')<p class="mt-1 text-sm text-red-600" role="alert" data-reset-error>{{ $message }}</p>@enderror
                @if (session('unknown') && Route::has('signup') && ! \App\Support\StoreDomain::current())<a href="{{ route('signup') }}" class="mt-1 inline-block text-sm font-medium underline-offset-4 hover:underline">{{ __('تسجيل متجر جديد') }}</a>@endif
            </div>
            <button class="btn btn-primary w-full">{{ __('إرسال الرابط') }}</button>
        </form>
        <p class="mt-4 text-center text-sm"><a href="{{ route('login') }}" class="text-slate-500 hover:underline">{{ __('العودة إلى تسجيل الدخول') }}</a></p>
    </div>
</body>
</html>
