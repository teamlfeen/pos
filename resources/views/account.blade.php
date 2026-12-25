@php
    $tz = config('app.display_timezone');
    $when = fn ($d) => $d?->timezone($tz)->format('Y-m-d H:i');
    $rows = [
        'email' => [__('البريد الإلكتروني'), $u->email, $u->email_verified_at, __('تغيير'), 'mail'],
        'phone' => [__('رقم الجوال'), $u->phone, $u->phone_verified_at, $u->phone ? __('تغيير') : __('إضافة'), 'M7 3h10a1 1 0 011 1v16a1 1 0 01-1 1H7a1 1 0 01-1-1V4a1 1 0 011-1zM11 18h2'],
    ];
    // صفحة «حسابي» ببطاقات على نمط سلة (TAS-3761): الملف، وبيانات الدخول، والأمان، والتفضيلات، والسجل
    $ico = [
        'key' => 'M15 7a3 3 0 11-6 0 3 3 0 016 0zM12 10v11M12 15h3M12 18h2',
        'device' => 'M3 5h18v11H3zM8 20h8M12 16v4',
        'logout' => 'M15 4h3a2 2 0 012 2v12a2 2 0 01-2 2h-3M10 17l5-5-5-5M15 12H3',
        'lang' => 'M4 5h8M8 3v2m2 0c-.6 3.6-2.8 6.6-6 8.5M6.5 9c1 1.8 2.6 3.3 4.5 4.3M12.5 21l4-9 4 9m-6.8-3h5.6',
        'moon' => 'M20 14.5A8 8 0 019.5 4a8 8 0 1010.5 10.5z',
        'passkey' => 'M9 12a4 4 0 100-8 4 4 0 000 8zM3 20a6 6 0 019.5-4.9M17 11a3 3 0 110 6 3 3 0 010-6zM17 17v4M17 19h2',
    ];
    $pkOpen = old('_fd') && str_starts_with((string) old('_fd'), 'dlg-passkey');
    $tfLabels = ['sms' => __('رمز على الجوال'), 'email' => __('رمز على البريد'), 'totp' => __('تطبيق المصادقة')];
    $deviceCount = count($sessions) + $apps->count() + $legacyApps;
    $tfOpen = session('recovery_codes') || $tf['setup'] || $errors->has('totp_code') || $errors->has('method');
    $initials = collect(preg_split('/\s+/u', trim((string) $u->name)))->filter()->take(2)->map(fn ($w) => mb_substr($w, 0, 1))->implode('');
    $cur = app()->getLocale();
@endphp
<x-layouts.app :title="__('حسابي')">
    <x-slot:subtitle>{{ __('بيانات دخولك وأمان حسابك. كل تغيير هنا يُسجَّل، ويُشعَر بريدك به.') }}</x-slot:subtitle>

    <div class="max-w-3xl space-y-6" data-account-page>
        {{-- الملف الشخصي --}}
        <section class="card flex flex-wrap items-center gap-4" data-account-profile>
            <span class="grid size-16 shrink-0 place-items-center rounded-full bg-slate-900 text-xl font-bold text-white dark:bg-white dark:text-slate-900" aria-hidden="true">{{ $initials ?: '؟' }}</span>
            <div class="min-w-0 flex-1 basis-48">
                <div class="flex flex-wrap items-center gap-2"><h2 class="text-lg font-bold">{{ $u->name }}</h2><span class="badge">{{ __($u->roleName()) }}</span></div>
                <div class="mt-1 flex flex-wrap gap-x-4 gap-y-1 text-sm text-slate-500">
                    @if ($u->email)<bdi dir="ltr">{{ $u->email }}</bdi>@endif
                    @if ($u->phone)<bdi dir="ltr">{{ $u->phone }}</bdi>@endif
                </div>
            </div>
            <span @class(['badge max-sm:ms-20', 'badge-good' => $tf['method']]) data-security-level>{{ $tf['method'] ? __('حساب محمي بالتحقق بخطوتين') : __('فعّل التحقق بخطوتين لحماية أقوى') }}</span>
        </section>

        {{-- بيانات الدخول --}}
        <section data-account-login>
            <h2 class="mb-2 px-1 text-sm font-semibold text-slate-500">{{ __('بيانات الدخول') }}</h2>
            <div class="card divide-y divide-slate-100 p-0 dark:divide-slate-800">
                @foreach ($rows as $field => [$label, $value, $verified, $btn, $icon])
                    @php $p = $pending[$field]; @endphp
                    <div data-account-row="{{ $field }}">
                        <x-setting-row :icon="$icon" :title="$label" :desc="$value ?: __('لم يُضف بعد')">
                            @if ($value)
                                <span @class(['badge', 'badge-good' => $verified, 'badge-warn' => ! $verified]) data-verified="{{ $verified ? 1 : 0 }}">{{ $verified ? __('موثّق') : __('غير موثّق') }}</span>
                            @endif
                            @if ($field === 'email' && $value && ! $verified)
                                <form method="POST" action="{{ route('me.account.verification') }}">@csrf<button class="btn btn-ghost px-3 py-1.5 text-sm">{{ __('إرسال رابط التوثيق') }}</button></form>
                            @endif
                            <button type="button" class="btn btn-ghost border border-slate-300 px-3 py-1.5 text-sm dark:border-slate-700" onclick="openForm('dlg-{{ $field }}')" data-change="{{ $field }}">{{ $btn }}</button>
                        </x-setting-row>
                        @if ($p)
                        <div class="px-5 pb-4">
                            {{-- طلب تغيير ينتظر الرمز --}}
                            <div class="mt-3 rounded-xl border border-amber-300 bg-amber-50 p-3 dark:border-amber-500/40 dark:bg-amber-500/10" data-pending="{{ $field }}">
                                <p class="text-sm">{{ __('بانتظار التأكيد: أرسلنا رمزًا إلى') }} <bdi dir="ltr" class="font-semibold">{{ $p->value }}</bdi>. {{ __('الرمز صالح :minutes دقائق.', ['minutes' => \App\Services\AccountSecurity::CODE_MINUTES]) }}</p>
                                @if ($dbg = session('account_debug_code.'.$field))<p class="mt-1 text-xs text-slate-500">{{ \App\Platform\Sandbox::user(auth()->user()) ? __('حساب تجربة: لا تُرسل رسائل، والرمز:') : __('بيئة التجربة — الرمز:') }} <bdi dir="ltr" class="font-mono">{{ $dbg }}</bdi></p>@endif
                                <div class="mt-2 flex flex-wrap items-start gap-2">
                                    <form method="POST" action="{{ route('me.account.confirm', $field) }}" class="flex flex-wrap items-start gap-2">
                                        @csrf
                                        <div>
                                            <input name="code" inputmode="numeric" autocomplete="one-time-code" maxlength="6" required class="input w-36 text-center font-mono tracking-[0.3em]" dir="ltr" placeholder="000000" aria-label="{{ __('رمز التحقق') }}" @if (old('_code_field') === $field) autofocus @endif>
                                            <input type="hidden" name="_code_field" value="{{ $field }}">
                                            @if (old('_code_field') === $field)@error('code')<p class="mt-1 text-xs text-rose-600">{{ $message }}</p>@enderror @endif
                                        </div>
                                        <button class="btn btn-primary">{{ __('تأكيد') }}</button>
                                    </form>
                                    <form method="POST" action="{{ route('me.account.resend', $field) }}">@csrf<button class="btn btn-ghost">{{ __('إرسال رمز جديد') }}</button></form>
                                    <form method="POST" action="{{ route('me.account.cancel', $field) }}">@csrf<button class="btn btn-ghost text-rose-600">{{ __('إلغاء التغيير') }}</button></form>
                                </div>
                            </div>
                        </div>
                        @endif
                    </div>
                @endforeach
            </div>
            <p class="mt-2 px-1 text-xs text-slate-500">{{ __('البريد أو الجوال الجديد لا يُعتمد إلا برمز يصل إليه، ثم يُسجَّل خروجك من أجهزتك الأخرى.') }}</p>
        </section>

        {{-- الأمان --}}
        <section data-account-security>
            <h2 class="mb-2 px-1 text-sm font-semibold text-slate-500">{{ __('أمان الحساب') }}</h2>
            <div class="card divide-y divide-slate-100 p-0 dark:divide-slate-800">
                <div data-account-password>
                    <x-setting-row :icon="$ico['key']" :title="__('كلمة المرور')" :desc="$u->password_set_at ? __('آخر تغيير: :at', ['at' => $when($u->password_set_at)]) : __('ثماني خانات على الأقل، فيها حروف وأرقام.')">
                        <button type="button" class="btn btn-ghost border border-slate-300 px-3 py-1.5 text-sm dark:border-slate-700" onclick="openForm('dlg-password')">{{ __('تغيير') }}</button>
                    </x-setting-row>
                </div>
                <details class="group" @if ($tfOpen) open @endif data-account-2fa>
                    <x-setting-row tag="summary" icon="shield" :title="__('التحقق بخطوتين')" :desc="__('بعد كلمة المرور نطلب رمزًا يصلك برسالة نصية أو بالبريد أو من تطبيق المصادقة.')">
                        @if ($tf['method'])
                            <span class="badge badge-good" data-tf-on>{{ __('مفعّل: :method', ['method' => $tfLabels[$tf['method']]]) }}</span>
                        @else
                            <span class="badge" data-tf-off>{{ __('غير مفعّل') }}</span>
                        @endif
                    </x-setting-row>
                    <div class="border-t border-slate-100 px-5 py-4 dark:border-slate-800">
                        @include('partials.two-factor-settings', ['embedded' => true, 'hasPhone' => (bool) $u->phone, 'r' => [
                            'method' => 'me.two-factor', 'totp' => 'me.two-factor.totp', 'confirm' => 'me.two-factor.totp.confirm',
                            'cancel' => 'me.two-factor.totp.cancel', 'recovery' => 'me.two-factor.recovery', 'devices' => 'me.two-factor.devices',
                        ]])
                    </div>
                </details>
                {{-- مفاتيح المرور (TAS-3783): الدخول ببصمة الإصبع أو الوجه أو رمز قفل الجهاز بلا كلمة مرور ولا رمز تحقق --}}
                <details class="group" @if ($pkOpen) open @endif data-account-passkeys>
                    <x-setting-row tag="summary" :icon="$ico['passkey']" :title="__('مفاتيح المرور')" :desc="__('ادخل ببصمة الإصبع أو الوجه أو رمز قفل الجهاز بدل كلمة المرور ورمز التحقق.')">
                        <span class="badge" data-passkey-count>{{ $passkeys->count() }}</span>
                    </x-setting-row>
                    <div class="border-t border-slate-100 px-5 py-2 dark:border-slate-800">
                        <ul class="divide-y divide-slate-100 dark:divide-slate-800">
                            @forelse ($passkeys as $k)
                                <li class="flex flex-wrap items-center gap-x-3 gap-y-2 py-2.5" data-passkey="{{ $k->public_id }}">
                                    <svg class="size-5 shrink-0 text-slate-400" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><path d="{{ $ico['passkey'] }}"/></svg>
                                    <div class="min-w-0 flex-1 basis-40">
                                        <div class="flex flex-wrap items-center gap-2 text-sm font-medium"><span class="break-all">{{ $k->name }}</span>@if ($k->flagged_at)<span class="badge badge-warn" data-passkey-flagged>{{ __('موقوف') }}</span>@endif</div>
                                        <div class="text-xs text-slate-500">{{ __('أُضيف :date', ['date' => $when(\Illuminate\Support\Carbon::parse($k->created_at))]) }} · {{ $k->last_used_at ? __('آخر استخدام :at', ['at' => \Illuminate\Support\Carbon::parse($k->last_used_at)->diffForHumans()]) : __('لم يُستخدم بعد') }}</div>
                                    </div>
                                    <div class="flex gap-1 max-sm:ms-8">
                                        <button type="button" class="btn btn-ghost px-2 py-1 text-xs" onclick="openForm('dlg-passkey-name', {name: @js($k->name)}, @js(route('me.passkeys.update', $k->public_id)))" data-passkey-rename>{{ __('تسمية') }}</button>
                                        <button type="button" class="btn btn-ghost px-2 py-1 text-xs text-rose-600" onclick="openForm('dlg-passkey-remove', null, @js(route('me.passkeys.destroy', $k->public_id)), 'POST')" data-passkey-remove>{{ __('حذف') }}</button>
                                    </div>
                                </li>
                            @empty
                                <li class="py-2.5 text-sm text-slate-500" data-passkey-empty>{{ __('لا مفاتيح مرور بعد. أضف مفتاحًا لهذا الجهاز لتدخل به بلا كلمة مرور.') }}</li>
                            @endforelse
                        </ul>
                        <div class="hidden py-3" data-passkey-only>
                            <button type="button" class="btn btn-ghost border border-slate-300 px-3 py-1.5 text-sm dark:border-slate-700" onclick="openForm('dlg-passkey-add')" data-passkey-add>+ {{ __('إضافة مفتاح مرور لهذا الجهاز') }}</button>
                        </div>
                    </div>
                </details>
                <details class="group" data-account-sessions>
                    <x-setting-row tag="summary" :icon="$ico['device']" :title="__('الأجهزة المسجّلة')" :desc="__('الأجهزة التي دخلت منها حسابك الآن، ويمكنك إزالة أي جهاز منها.')">
                        <span class="badge" data-device-count>{{ $deviceCount }}</span>
                    </x-setting-row>
                    <div class="border-t border-slate-100 px-5 py-2 dark:border-slate-800">
            <ul class="divide-y divide-slate-100 dark:divide-slate-800">
                @foreach ($sessions as $s)
                    <li class="flex items-center gap-3 py-2.5">
                        <svg class="size-5 shrink-0 text-slate-400" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true"><rect x="3" y="4" width="18" height="12" rx="2"/><path d="M8 20h8M12 16v4"/></svg>
                        <div class="min-w-0 flex-1">
                            <div class="text-sm font-medium">{{ $s['device'] }}</div>
                            <div class="text-xs text-slate-500"><bdi dir="ltr">{{ $s['ip'] ?? '—' }}</bdi> · {{ $s['at']->gt(now()->subMinute()) ? __('الآن') : $s['at']->diffForHumans() }}</div>
                        </div>
                        @if ($s['current'])
                            <span class="badge badge-good">{{ __('هذا الجهاز') }}</span>
                        @else
                            <form method="post" action="{{ route('me.account.end-session', $s['key']) }}" onsubmit="return confirm(@js(__('إزالة هذا الجهاز؟ سيُطلب منه تسجيل الدخول من جديد.')))" data-end-session>
                                @csrf
                                <button class="btn btn-ghost px-2 py-1 text-xs text-rose-600">{{ __('إزالة') }}</button>
                            </form>
                        @endif
                    </li>
                @endforeach
                {{-- تطبيق الموظف: جلسة لكل جهاز (TAS-3066) --}}
                @foreach ($apps as $a)
                    <li class="flex items-center gap-3 py-2.5" data-app-session>
                        <svg class="size-5 shrink-0 text-slate-400" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true"><rect x="7" y="2" width="10" height="20" rx="2"/><path d="M11 18h2"/></svg>
                        <div class="min-w-0 flex-1">
                            <div class="text-sm font-medium">{{ __('تطبيق الموظف') }} · {{ ['android' => 'Android', 'ios' => 'iPhone', 'web' => __('المتصفح')][$a->platform] ?? $a->device_name }}</div>
                            <div class="text-xs text-slate-500"><bdi dir="ltr">{{ $a->ip ?? '—' }}</bdi> · {{ $a->seen_at->gt(now()->subMinute()) ? __('الآن') : $a->seen_at->diffForHumans() }} · {{ __('تنتهي :date', ['date' => $a->expires_at->translatedFormat('j M')]) }}</div>
                            @include('partials.app-device', ['s' => $a, 'engine' => false])
                        </div>
                        <form method="post" action="{{ route('me.account.end-app', $a->public_id) }}" onsubmit="return confirm(@js(__('إنهاء جلسة التطبيق على هذا الجهاز؟ سيُطلب منه تسجيل الدخول من جديد.')))">
                            @csrf
                            <button class="btn btn-ghost px-2 py-1 text-xs">{{ __('إنهاء الجلسة') }}</button>
                        </form>
                    </li>
                @endforeach
                @if ($legacyApps)
                    <li class="flex items-center gap-3 py-2.5">
                        <svg class="size-5 shrink-0 text-slate-400" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true"><rect x="7" y="2" width="10" height="20" rx="2"/><path d="M11 18h2"/></svg>
                        <div class="min-w-0 flex-1 text-sm font-medium">{{ trans_choice('{1} تطبيق الموظف على جهاز واحد|{2} تطبيق الموظف على جهازين|[3,*] تطبيق الموظف على :count أجهزة', $legacyApps) }}</div>
                    </li>
                @endif
            </ul>
                    </div>
                </details>
                <div data-account-logout-all>
                    <x-setting-row :icon="$ico['logout']" :title="__('تسجيل الخروج من جميع الأجهزة')" :desc="__('يُسجَّل خروجك من كل المتصفحات الأخرى ومن تطبيق الموظف، ويبقى هذا الجهاز.')">
                        <button type="button" class="btn btn-ghost border border-slate-300 px-3 py-1.5 text-sm text-rose-600 dark:border-slate-700" onclick="openForm('dlg-sessions')">{{ __('تسجيل الخروج') }}</button>
                    </x-setting-row>
                </div>
            </div>
        </section>

        {{-- بطاقة الموظف في المحفظة (TAS-3938): إشعار على شاشة القفل حين يصل طلب جديد --}}
        @if ($staffPass && $staffPass['available'])
            <section data-account-wallet>
                <h2 class="mb-2 px-1 text-sm font-semibold text-slate-500">{{ __('بطاقة المحفظة') }}</h2>
                <div class="card divide-y divide-slate-100 p-0 dark:divide-slate-800">
                    <x-setting-row icon="M3 7a2 2 0 012-2h14a2 2 0 012 2v10a2 2 0 01-2 2H5a2 2 0 01-2-2zM3 10h18M16 14h2" :title="__('أضف بطاقتي إلى المحفظة')" :desc="__('بطاقة في محفظة جوالك تعرض عدد الطلبات التي تنتظرك، ويصلك منها إشعار على شاشة القفل حين يصل طلب جديد.')">
                        @if ($staffPass['added'])<span class="badge">{{ __('أُضيفت') }}</span>@endif
                    </x-setting-row>
                    <div class="grid gap-4 px-5 py-4 sm:grid-cols-2">
                        <form method="POST" action="{{ route('me.account.wallet.channels') }}" class="space-y-2" data-wallet-channels>
                            @csrf
                            <div class="text-sm font-semibold">{{ __('تُشعرني بـ') }}</div>
                            @foreach ($staffPass['available'] as $ch)
                                <label class="flex cursor-pointer items-center gap-2 text-sm"><input type="checkbox" name="channels[]" value="{{ $ch }}" class="rounded" @checked(in_array($ch, $staffPass['chosen'], true))>{{ __(\App\Wallet\StaffPass::CHANNELS[$ch]) }}</label>
                            @endforeach
                            <button class="btn btn-ghost border border-slate-300 px-3 py-1.5 text-sm dark:border-slate-700">{{ __('حفظ') }}</button>
                        </form>
                        <div class="space-y-2">
                            @include('wallet.buttons', ['pass' => null, 'appleUrl' => route('me.account.wallet', 'apple'), 'googleUrl' => route('me.account.wallet', 'google')])
                            <p class="text-xs text-slate-500">{{ __('إشعار واحد عند كل طلب جديد، والطلبات المتلاحقة تصل في إشعار واحد. وتتوقف البطاقة إن أُوقف حسابك.') }}</p>
                        </div>
                    </div>
                </div>
            </section>
        @endif

        {{-- التفضيلات --}}
        <section data-account-prefs>
            <h2 class="mb-2 px-1 text-sm font-semibold text-slate-500">{{ __('التفضيلات') }}</h2>
            <div class="card divide-y divide-slate-100 p-0 dark:divide-slate-800">
                <x-setting-row :icon="$ico['lang']" :title="__('اللغة')" :desc="__('لغة الواجهة على كل أجهزتك.')">
                    <div class="flex flex-wrap gap-1 rounded-xl bg-slate-100 p-1 dark:bg-slate-800" data-account-lang>
                        @foreach (\App\Support\Locales::for($u) as $l)
                            <form method="POST" action="{{ route('locale') }}">@csrf<input type="hidden" name="locale" value="{{ $l }}">
                                <button @class(['rounded-lg px-3 py-1 text-sm', 'bg-white font-semibold shadow-sm dark:bg-slate-900' => $l === $cur, 'text-slate-500' => $l !== $cur]) lang="{{ $l }}" @if ($l === $cur) aria-current="true" @endif>{{ \App\Support\Locales::NAMES[$l] }}</button></form>
                        @endforeach
                    </div>
                </x-setting-row>
                <x-setting-row :icon="$ico['moon']" :title="__('الوضع الداكن')" :desc="__('ألوان داكنة مريحة في الإضاءة الخافتة.')">
                    {{-- حالة المفتاح من كلاس dark على الصفحة نفسها، فيبقى صحيحًا بعد التبديل من الرأس أيضًا --}}
                    <button type="button" role="switch" aria-label="{{ __('الوضع الداكن') }}" onclick="toggleTheme(); this.setAttribute('aria-checked', document.documentElement.classList.contains('dark'))" class="relative h-6 w-11 shrink-0 rounded-full bg-slate-300 transition dark:bg-white" data-theme-switch>
                        <span class="absolute top-0.5 size-5 rounded-full bg-white shadow transition-all start-0.5 dark:start-[1.375rem] dark:bg-slate-900"></span>
                    </button>
                    <script>document.querySelector('[data-theme-switch]')?.setAttribute('aria-checked', document.documentElement.classList.contains('dark'));</script>
                </x-setting-row>
                <x-setting-row icon="columns" :title="__('تفضيلات العرض')" :desc="__('الصفحة الرئيسية، وكثافة العرض، والتنبيهات.')">
                    <a href="{{ route('preferences') }}" class="btn btn-ghost border border-slate-300 px-3 py-1.5 text-sm dark:border-slate-700">{{ __('فتح') }}</a>
                </x-setting-row>
            </div>
        </section>

        {{-- سجل التغييرات --}}
        <section data-account-log>
            <h2 class="mb-2 px-1 text-sm font-semibold text-slate-500">{{ __('السجل') }}</h2>
            <div class="card p-0">
                <details class="group">
                    <x-setting-row tag="summary" icon="clock" :title="__('سجل تغييرات الحساب')" :desc="__('آخر التغييرات على بيانات الدخول والأمان، ومَن أجراها.')" />
                    <div class="overflow-x-auto border-t border-slate-100 pb-2 dark:border-slate-800">
            <table class="w-full text-sm">
                <thead class="bg-slate-50 text-slate-500 dark:bg-slate-800/50"><tr>
                    <th class="px-5 py-2 text-start font-medium">{{ __('الوقت') }}</th><th class="px-3 py-2 text-start font-medium">{{ __('التغيير') }}</th>
                    <th class="px-3 py-2 text-start font-medium">{{ __('التفاصيل') }}</th><th class="px-3 py-2 text-start font-medium">{{ __('مَن غيّره') }}</th>
                </tr></thead>
                <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                    @forelse ($log as $c)
                        <tr>
                            <td class="whitespace-nowrap px-5 py-2"><bdi>{{ $when($c->created_at) }}</bdi></td>
                            <td class="whitespace-nowrap px-3 py-2">{{ $c->label() }}</td>
                            <td class="px-3 py-2">@if ($c->change_type === 'name'){{ $c->detail() }}@else<bdi dir="ltr">{{ $c->detail(ltr: true) }}</bdi>@endif @if ($c->reason)<div class="text-xs text-slate-500">{{ __('السبب: :reason', ['reason' => $c->reason]) }}</div>@endif</td>
                            <td class="whitespace-nowrap px-3 py-2">{{ $c->actor === 'platform' ? __('فريق المنصة') : __('أنت') }}</td>
                        </tr>
                    @empty
                        <x-empty-row :cols="4" compact>{{ __('لا تغييرات بعد.') }}</x-empty-row>
                    @endforelse
                </tbody>
            </table>
                    </div>
                </details>
            </div>
        </section>
    </div>

    <x-form-dialog id="dlg-password" :label="__('كلمة المرور')" :title="__('تغيير كلمة المرور')" :action="route('me.account.password')" :submit="__('تغيير كلمة المرور')" :hint="__('ثماني خانات على الأقل، فيها حروف وأرقام. يُسجَّل خروجك من أجهزتك الأخرى بعد التغيير.')">
        <div class="sm:col-span-2"><label class="label" for="cur-pass">{{ __('كلمة المرور الحالية') }}</label><input id="cur-pass" type="password" name="current_password" required autocomplete="current-password" class="input" dir="ltr"></div>
        <div><label class="label" for="new-pass">{{ __('كلمة المرور الجديدة') }}</label><input id="new-pass" type="password" name="password" required minlength="8" autocomplete="new-password" class="input" dir="ltr"></div>
        <div><label class="label" for="new-pass2">{{ __('تأكيد كلمة المرور الجديدة') }}</label><input id="new-pass2" type="password" name="password_confirmation" required autocomplete="new-password" class="input" dir="ltr"></div>
    </x-form-dialog>
    <x-form-dialog id="dlg-email" :label="__('البريد')" :title="__('تغيير البريد الإلكتروني')" :action="route('me.account.request', 'email')" :submit="__('إرسال الرمز')" :hint="__('نرسل رمزًا إلى البريد الجديد، ويبقى الدخول بالبريد الحالي حتى تكتبه.')">
        <div class="sm:col-span-2"><label class="label">{{ __('البريد الجديد') }}</label><input type="email" name="value" required maxlength="190" class="input" dir="ltr" autocomplete="email"></div>
        <div class="sm:col-span-2"><label class="label">{{ __('كلمة المرور الحالية') }}</label><input type="password" name="current_password" required class="input" dir="ltr" autocomplete="current-password"></div>
    </x-form-dialog>
    <x-form-dialog id="dlg-phone" :label="__('الجوال')" :title="$u->phone ? __('تغيير رقم الجوال') : __('إضافة رقم جوال')" :action="route('me.account.request', 'phone')" :submit="__('إرسال الرمز')" :hint="__('نرسل رمزًا برسالة نصية إلى الرقم الجديد.')">
        <div class="sm:col-span-2"><label class="label">{{ __('الجوال الجديد') }}</label><input type="tel" name="value" required maxlength="20" class="input" dir="ltr" placeholder="05XXXXXXXX" inputmode="tel" autocomplete="tel"></div>
        <div class="sm:col-span-2"><label class="label">{{ __('كلمة المرور الحالية') }}</label><input type="password" name="current_password" required class="input" dir="ltr" autocomplete="current-password"></div>
    </x-form-dialog>
    <x-form-dialog id="dlg-sessions" :label="__('الأجهزة')" :title="__('الخروج من الأجهزة الأخرى')" :action="route('me.account.logout-others')" :submit="__('تسجيل الخروج')" :hint="__('يُسجَّل خروجك من كل المتصفحات الأخرى ومن تطبيق الموظف، ويبقى هذا الجهاز.')">
        <div class="sm:col-span-2"><label class="label">{{ __('كلمة المرور الحالية') }}</label><input type="password" name="current_password" required class="input" dir="ltr" autocomplete="current-password"></div>
    </x-form-dialog>
    {{-- مفاتيح المرور (TAS-3783) --}}
    <x-form-dialog id="dlg-passkey-add" :label="__('مفتاح المرور')" :title="__('إضافة مفتاح مرور')" :action="route('me.passkeys.store')" :submit="__('متابعة')" :hint="__('بعد «متابعة» يطلب جهازك بصمة الإصبع أو الوجه أو رمز القفل.')">
        <div class="sm:col-span-2"><label class="label" for="pk-name">{{ __('اسم المفتاح') }}</label><input id="pk-name" name="name" maxlength="{{ \App\Security\Passkeys::NAME_MAX }}" class="input" value="{{ \App\Security\Passkeys::defaultName(request()) }}"><p class="mt-1 text-xs text-slate-500">{{ __('اسم يميّز الجهاز في القائمة، مثل «جوالي».') }}</p></div>
    </x-form-dialog>
    <x-form-dialog id="dlg-passkey-name" :label="__('مفتاح المرور')" :title="__('تسمية مفتاح المرور')" :action="route('me.account')">
        <div class="sm:col-span-2"><label class="label" for="pk-rename">{{ __('اسم المفتاح') }}</label><input id="pk-rename" name="name" required maxlength="{{ \App\Security\Passkeys::NAME_MAX }}" class="input"></div>
    </x-form-dialog>
    <x-form-dialog id="dlg-passkey-remove" :label="__('مفتاح المرور')" :title="__('حذف مفتاح المرور')" :action="route('me.account')" :submit="__('حذف')" :hint="__('لن يُقبل هذا المفتاح للدخول بعد الحذف. اكتب كلمة المرور للتأكيد.')">
        <div class="sm:col-span-2"><label class="label" for="pk-pass">{{ __('كلمة المرور الحالية') }}</label><input id="pk-pass" type="password" name="current_password" required class="input" dir="ltr" autocomplete="current-password"></div>
    </x-form-dialog>
    @include('partials.passkey-js')
    <script>
        document.querySelector('#dlg-passkey-add form')?.addEventListener('submit', async (e) => {
            e.preventDefault();
            const f = e.currentTarget, btn = f.querySelector('button:not([type=button])');
            btn.disabled = true;
            try {
                const r = await Passkey.register(@js(route('me.passkeys.options')), @js(route('me.passkeys.store')), f.elements.name.value);
                if (r && r.redirect) { location.href = r.redirect; return; }
            } catch (err) {
                window.toast(err.message, 'error');
            }
            btn.disabled = false;
        });
    </script>
</x-layouts.app>
