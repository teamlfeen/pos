{{--
    التحقق بخطوتين (TAS-3101): الطريقة، وتطبيق المصادقة، ورموز الاسترداد، والأجهزة الموثوقة، وسجل الدخول.
    $tf من TwoFactorSettingsController::data، و$r أسماء المسارات (method، totp، confirm، cancel، recovery، devices)، و$hasPhone
--}}
@php
    $tz = config('app.display_timezone');
    $labels = ['sms' => __('رمز على الجوال'), 'email' => __('رمز على البريد'), 'totp' => __('تطبيق المصادقة')];
    $events = ['login' => __('دخول ناجح'), 'failed' => __('كلمة مرور خاطئة'), 'code_failed' => __('رمز تحقق خاطئ'), 'logout' => __('تسجيل خروج'), 'remember_rejected' => __('انتهى «تذكرني» على جهاز'), 'passkey_failed' => __('مفتاح مرور مرفوض')];
@endphp
@php $embedded ??= false; @endphp
{{-- $embedded: داخل صف «التحقق بخطوتين» في صفحة «حسابي» (TAS-3761)، فالعنوان والحالة في الصف نفسه --}}
<section @class(['space-y-4', 'card lg:col-span-2' => ! $embedded]) id="two-factor" data-two-factor>
    @unless ($embedded)
    <div class="flex flex-wrap items-start justify-between gap-2">
        <div>
            <h2 class="font-bold">{{ __('التحقق بخطوتين') }}</h2>
            <p class="mt-0.5 text-sm text-slate-500">{{ __('بعد كلمة المرور نطلب رمزًا يصلك، فلا يدخل أحد حسابك بكلمة المرور وحدها.') }}</p>
        </div>
        @if ($tf['method'])
            <span class="badge badge-good" data-tf-on>{{ __('مفعّل: :method', ['method' => $labels[$tf['method']]]) }}</span>
        @else
            <span class="badge" data-tf-off>{{ __('غير مفعّل') }}</span>
        @endif
    </div>
    @endunless
    @if ($tf['mandatory'])
        <p class="text-sm text-slate-600 dark:text-slate-300">{{ __('التحقق إجباري على حسابك لأنه يملك صلاحيات كاملة، ويمكنك اختيار طريقته.') }}</p>
    @endif

    @if (session('recovery_codes'))
        <div class="rounded-xl border border-slate-300 p-4 dark:border-slate-700" data-recovery-codes>
            <p class="font-semibold">{{ __('رموز الاسترداد') }}</p>
            <p class="mt-1 text-sm text-slate-500">{{ __('احفظها في مكان آمن. كل رمز يُستخدم مرة واحدة للدخول إن لم يصلك رمز التحقق، ولن تظهر مرة أخرى.') }}</p>
            <ul class="mt-3 grid grid-cols-2 gap-2 font-mono text-sm sm:grid-cols-4" dir="ltr">
                @foreach (session('recovery_codes') as $code)<li class="rounded-lg bg-slate-100 px-2 py-1 text-center dark:bg-slate-800">{{ $code }}</li>@endforeach
            </ul>
            <button type="button" class="btn btn-ghost mt-3 border border-slate-300 text-sm dark:border-slate-700" onclick="navigator.clipboard.writeText(@js(implode("\n", session('recovery_codes')))).then(() => window.toast?.(@js(__('نُسخت الرموز.')), 'success'))">{{ __('نسخ الرموز') }}</button>
        </div>
    @endif

    <div class="grid gap-3 sm:grid-cols-3">
        @foreach ($labels as $m => $label)
            @php $can = match ($m) { 'sms' => $hasPhone, 'totp' => $tf['totp'], default => true }; @endphp
            <div @class(['rounded-xl border p-3', 'border-slate-900 dark:border-white' => $tf['method'] === $m, 'border-slate-200 dark:border-slate-800' => $tf['method'] !== $m])>
                <div class="flex items-center justify-between gap-2">
                    <span class="font-medium">{{ $label }}</span>
                    @if ($tf['method'] === $m)<span class="text-xs text-slate-500">{{ __('الحالية') }}</span>@endif
                </div>
                <p class="mt-1 text-xs text-slate-500">{{ match ($m) {
                    'sms' => $hasPhone ? __('رسالة نصية إلى جوالك.') : __('أضف رقم جوالك أولًا.'),
                    'email' => __('رسالة إلى بريدك.'),
                    'totp' => $tf['totp'] ? __('تطبيق مربوط بحسابك.') : __('رمز يتجدد كل 30 ثانية في تطبيق على جوالك.'),
                } }}</p>
                @if ($tf['method'] !== $m)
                    @if ($m === 'totp' && ! $tf['totp'])
                        <form method="POST" action="{{ route($r['totp']) }}" class="mt-2">@csrf<button class="btn btn-ghost w-full border border-slate-300 text-sm dark:border-slate-700">{{ __('ربط التطبيق') }}</button></form>
                    @elseif ($can)
                        <button type="button" class="btn btn-ghost mt-2 w-full border border-slate-300 text-sm dark:border-slate-700" onclick="document.getElementById('tf-method').value = @js($m); openForm('dlg-tf-method')">{{ __('اختيارها') }}</button>
                    @endif
                @endif
            </div>
        @endforeach
    </div>

    @if ($tf['setup'])
        <div class="flex flex-wrap items-start gap-5 rounded-xl border border-slate-200 p-4 dark:border-slate-800" data-totp-setup>
            <div class="rounded-lg bg-white p-2 [&_svg]:size-40">{!! $tf['setup']['qr'] !!}</div>
            <form method="POST" action="{{ route($r['confirm']) }}" class="min-w-0 flex-1 space-y-3">@csrf
                <p class="text-sm">{{ __('امسح الرمز بتطبيق المصادقة، أو أدخل هذا المفتاح يدويًا:') }}</p>
                <p class="break-all font-mono text-sm" dir="ltr">{{ trim(chunk_split($tf['setup']['secret'], 4, ' ')) }}</p>
                <div><label class="label" for="totp-code">{{ __('الرمز الظاهر في التطبيق') }}</label>
                    <input id="totp-code" name="totp_code" inputmode="numeric" autocomplete="one-time-code" maxlength="10" required class="input max-w-48 text-center tracking-[0.3em]" dir="ltr">
                    @error('totp_code')<p class="mt-1 text-xs text-rose-600">{{ $message }}</p>@enderror</div>
                <div class="flex flex-wrap gap-2"><button class="btn btn-primary">{{ __('تأكيد الربط') }}</button>
                    <button class="btn btn-ghost" formaction="{{ route($r['cancel']) }}" formnovalidate>{{ __('إلغاء') }}</button></div>
            </form>
        </div>
    @endif

    <div class="flex flex-wrap items-center gap-2 border-t border-slate-100 pt-4 text-sm dark:border-slate-800">
        <span class="text-slate-500">{{ $tf['recovery_left'] ? trans_choice('{1} بقي رمز استرداد واحد.|{2} بقي رمزا استرداد.|[3,*] بقيت :count رموز استرداد.', $tf['recovery_left']) : __('لا رموز استرداد.') }}</span>
        <button type="button" class="btn btn-ghost border border-slate-300 text-sm dark:border-slate-700" onclick="openForm('dlg-tf-recovery')">{{ $tf['recovery_left'] ? __('رموز جديدة') : __('إنشاء رموز الاسترداد') }}</button>
        @if (! $tf['mandatory'] && $tf['method'])
            <button type="button" class="btn btn-ghost text-sm text-rose-600" onclick="document.getElementById('tf-method').value = 'off'; openForm('dlg-tf-method')">{{ __('إيقاف التحقق') }}</button>
        @endif
    </div>

    <div class="border-t border-slate-100 pt-4 dark:border-slate-800">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <h3 class="text-sm font-semibold">{{ __('الأجهزة الموثوقة') }}</h3>
            @if ($tf['devices']->isNotEmpty())
                <form method="POST" action="{{ route($r['devices']) }}">@csrf<button class="btn btn-ghost px-2 py-1 text-xs">{{ __('اطلب الرمز على كل الأجهزة') }}</button></form>
            @endif
        </div>
        <ul class="mt-2 divide-y divide-slate-100 text-sm dark:divide-slate-800">
            @forelse ($tf['devices'] as $d)
                <li class="flex flex-wrap justify-between gap-2 py-2"><span>{{ $d->name }}</span>
                    <span class="text-xs text-slate-500"><bdi dir="ltr">{{ $d->ip }}</bdi> · {{ __('حتى :date', ['date' => \Illuminate\Support\Carbon::parse($d->expires_at)->timezone($tz)->format('Y-m-d')]) }}</span></li>
            @empty
                <li class="py-2 text-slate-500">{{ __('لا أجهزة موثوقة. اختر «لا تطلب الرمز على هذا الجهاز» عند الدخول.') }}</li>
            @endforelse
        </ul>
    </div>

    <div class="overflow-x-auto border-t border-slate-100 pt-4 dark:border-slate-800" data-login-history>
        <h3 class="text-sm font-semibold">{{ __('سجل الدخول') }}</h3>
        <table class="mt-2 w-full text-sm">
            <thead class="text-slate-500"><tr>
                <th class="py-1.5 text-start font-medium">{{ __('الوقت') }}</th><th class="px-3 py-1.5 text-start font-medium">{{ __('الحدث') }}</th>
                <th class="px-3 py-1.5 text-start font-medium">{{ __('الجهاز') }}</th><th class="px-3 py-1.5 text-start font-medium">{{ __('العنوان') }}</th>
            </tr></thead>
            <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                @forelse ($tf['history'] as $e)
                    <tr>
                        <td class="whitespace-nowrap py-1.5"><bdi>{{ \Illuminate\Support\Carbon::parse($e->created_at)->timezone($tz)->format('Y-m-d H:i') }}</bdi></td>
                        <td class="whitespace-nowrap px-3 py-1.5">{{ $events[$e->event] ?? $e->event }}@if ($e->method === 'passkey' && $e->event === 'login') · {{ __('مفتاح المرور') }}@endif @if ($e->channel === 'api') · {{ __('التطبيق') }}@endif @if ($e->new_device)<span class="badge ms-1">{{ __('جهاز جديد') }}</span>@endif</td>
                        <td class="whitespace-nowrap px-3 py-1.5">{{ \App\Services\AccountSecurity::device((string) $e->user_agent) }}</td>
                        <td class="whitespace-nowrap px-3 py-1.5"><bdi dir="ltr">{{ $e->ip }}</bdi></td>
                    </tr>
                @empty
                    <x-empty-row :cols="4" compact>{{ __('لا عمليات دخول مسجّلة بعد.') }}</x-empty-row>
                @endforelse
            </tbody>
        </table>
    </div>
</section>

<x-form-dialog id="dlg-tf-method" :label="__('التحقق')" :title="__('طريقة التحقق بخطوتين')" :action="route($r['method'])" :submit="__('حفظ')">
    <input type="hidden" name="method" id="tf-method" value="{{ old('method', $tf['method'] ?? 'sms') }}">
    <div class="sm:col-span-2"><label class="label">{{ __('كلمة المرور الحالية') }}</label><input type="password" name="current_password" required class="input" dir="ltr" autocomplete="current-password"></div>
    @error('method')<p class="text-sm text-rose-600 sm:col-span-2">{{ $message }}</p>@enderror
</x-form-dialog>
<x-form-dialog id="dlg-tf-recovery" :label="__('الاسترداد')" :title="__('رموز استرداد جديدة')" :action="route($r['recovery'])" :submit="__('إنشاء')" :hint="__('تُبطل الرموز السابقة كلها.')">
    <div class="sm:col-span-2"><label class="label">{{ __('كلمة المرور الحالية') }}</label><input type="password" name="current_password" required class="input" dir="ltr" autocomplete="current-password"></div>
</x-form-dialog>
