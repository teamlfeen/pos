@php
    $tz = config('app.display_timezone');
    $when = fn ($d) => $d?->timezone($tz)->format('Y-m-d H:i');
    $rows = [
        'email' => [__('البريد الإلكتروني'), $u->email, $u->email_verified_at, __('تغيير البريد')],
        'phone' => [__('رقم الجوال'), $u->phone, $u->phone_verified_at, $u->phone ? __('تغيير الجوال') : __('إضافة جوال')],
    ];
@endphp
<x-layouts.app :title="__('حسابي')">
    <x-slot:subtitle>{{ __('بيانات دخولك وأمان حسابك. كل تغيير هنا يُسجَّل، ويُشعَر بريدك به.') }}</x-slot:subtitle>

    <div class="grid max-w-5xl items-start gap-6 lg:grid-cols-2">
        {{-- بيانات الدخول --}}
        <section class="card space-y-4 lg:col-span-2" data-account-login>
            <div>
                <h2 class="font-bold">{{ __('بيانات الدخول') }}</h2>
                <p class="mt-0.5 text-sm text-slate-500">{{ __('البريد أو الجوال الجديد لا يُعتمد إلا برمز يصل إليه، ثم يُسجَّل خروجك من أجهزتك الأخرى.') }}</p>
            </div>
            <div class="divide-y divide-slate-100 rounded-xl border border-slate-200 dark:divide-slate-800 dark:border-slate-800">
                <div class="flex flex-wrap items-center gap-3 px-4 py-3">
                    {{-- كل بند في سطر واحد: التسمية ثم القيمة (طلب حسن 06/12) --}}
                    <div class="flex min-w-0 flex-1 flex-wrap items-center gap-x-3 gap-y-1"><span class="w-28 shrink-0 text-sm text-slate-500">{{ __('الاسم') }}</span><span class="font-medium">{{ $u->name }}</span><span class="badge">{{ __($u->roleName()) }}</span></div>
                </div>
                @foreach ($rows as $field => [$label, $value, $verified, $btn])
                    @php $p = $pending[$field]; @endphp
                    <div class="px-4 py-3" data-account-row="{{ $field }}">
                        <div class="flex flex-wrap items-center gap-3">
                            <div class="flex min-w-0 flex-1 basis-52 flex-wrap items-center gap-x-3 gap-y-1">
                                <span class="w-28 shrink-0 text-sm text-slate-500">{{ $label }}</span>
                                <div class="flex flex-wrap items-center gap-2">
                                    <span class="font-medium" dir="ltr">{{ $value ?: '—' }}</span>
                                    @if ($value)
                                        <span @class(['badge', 'badge-good' => $verified, 'badge-warn' => ! $verified]) data-verified="{{ $verified ? 1 : 0 }}">{{ $verified ? __('موثّق') : __('غير موثّق') }}</span>
                                    @endif
                                </div>
                            </div>
                            <div class="flex flex-wrap gap-2">
                                @if ($field === 'email' && ! $verified)
                                    <form method="POST" action="{{ route('me.account.verification') }}">@csrf<button class="btn btn-ghost border border-slate-300 dark:border-slate-700">{{ __('إرسال رابط التوثيق') }}</button></form>
                                @endif
                                <button type="button" class="btn btn-ghost border border-slate-300 dark:border-slate-700" onclick="openForm('dlg-{{ $field }}')" data-change="{{ $field }}">{{ $btn }}</button>
                            </div>
                        </div>
                        @if ($p)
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
                        @endif
                    </div>
                @endforeach
            </div>
        </section>

        {{-- كلمة المرور --}}
        <section class="card space-y-4" data-account-password>
            <div>
                <h2 class="font-bold">{{ __('كلمة المرور') }}</h2>
                <p class="mt-0.5 text-sm text-slate-500">{{ $u->password_set_at ? __('آخر تغيير: :at', ['at' => $when($u->password_set_at)]) : __('ثماني خانات على الأقل، فيها حروف وأرقام.') }}</p>
            </div>
            <form method="POST" action="{{ route('me.account.password') }}" class="space-y-3">
                @csrf
                <div><label class="label" for="cur-pass">{{ __('كلمة المرور الحالية') }}</label><input id="cur-pass" type="password" name="current_password" required autocomplete="current-password" class="input" dir="ltr">@if (! old('_fd'))@error('current_password')<p class="mt-1 text-xs text-rose-600">{{ $message }}</p>@enderror @endif</div>
                <div><label class="label" for="new-pass">{{ __('كلمة المرور الجديدة') }}</label><input id="new-pass" type="password" name="password" required minlength="8" autocomplete="new-password" class="input" dir="ltr">@error('password')<p class="mt-1 text-xs text-rose-600">{{ $message }}</p>@enderror</div>
                <div><label class="label" for="new-pass2">{{ __('تأكيد كلمة المرور الجديدة') }}</label><input id="new-pass2" type="password" name="password_confirmation" required autocomplete="new-password" class="input" dir="ltr"></div>
                <div class="flex justify-end"><button class="btn btn-primary">{{ __('تغيير كلمة المرور') }}</button></div>
            </form>
        </section>

        {{-- الأجهزة المسجّلة --}}
        <section class="card space-y-4" data-account-sessions>
            <div class="flex flex-wrap items-start justify-between gap-2">
                <div>
                    <h2 class="font-bold">{{ __('الأجهزة المسجّلة') }}</h2>
                    <p class="mt-0.5 text-sm text-slate-500">{{ __('الأجهزة التي دخلت منها حسابك الآن.') }}</p>
                </div>
                <button type="button" class="btn btn-ghost border border-slate-300 dark:border-slate-700" onclick="openForm('dlg-sessions')">{{ __('الخروج من الأجهزة الأخرى') }}</button>
            </div>
            <ul class="divide-y divide-slate-100 dark:divide-slate-800">
                @foreach ($sessions as $s)
                    <li class="flex items-center gap-3 py-2.5">
                        <svg class="size-5 shrink-0 text-slate-400" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true"><rect x="3" y="4" width="18" height="12" rx="2"/><path d="M8 20h8M12 16v4"/></svg>
                        <div class="min-w-0 flex-1">
                            <div class="text-sm font-medium">{{ $s['device'] }}</div>
                            <div class="text-xs text-slate-500"><bdi dir="ltr">{{ $s['ip'] ?? '—' }}</bdi> · {{ $s['at']->gt(now()->subMinute()) ? __('الآن') : $s['at']->diffForHumans() }}</div>
                        </div>
                        @if ($s['current'])<span class="badge badge-good">{{ __('هذا الجهاز') }}</span>@endif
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
        </section>

        @include('partials.two-factor-settings', ['hasPhone' => (bool) $u->phone, 'r' => [
            'method' => 'me.two-factor', 'totp' => 'me.two-factor.totp', 'confirm' => 'me.two-factor.totp.confirm',
            'cancel' => 'me.two-factor.totp.cancel', 'recovery' => 'me.two-factor.recovery', 'devices' => 'me.two-factor.devices',
        ]])

        {{-- سجل التغييرات --}}
        <section class="card overflow-x-auto p-0 lg:col-span-2" data-account-log>
            <h2 class="px-5 pt-4 font-bold">{{ __('سجل تغييرات الحساب') }}</h2>
            <table class="mt-3 w-full text-sm">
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
        </section>
    </div>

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
</x-layouts.app>
