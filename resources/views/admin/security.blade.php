{{-- أمان حساب المشرف (TAS-3101): الجوال لرمز الدخول، والتحقق بخطوتين، وسجل الدخول --}}
<x-layouts.admin :title="__('أمان الحساب')" :subtitle="__('جوالك لرمز الدخول، وطريقة التحقق بخطوتين، وسجل دخولك.')">
    <div class="grid max-w-5xl items-start gap-6 lg:grid-cols-2">
        <section class="card space-y-4 lg:col-span-2" data-admin-phone>
            <div>
                <h2 class="font-bold">{{ $u->name }}</h2>
                <p class="mt-0.5 text-sm text-slate-500" dir="ltr">{{ $u->email }}</p>
            </div>
            <form method="POST" action="{{ route('admin.security.phone') }}" class="grid gap-3 sm:grid-cols-3 sm:items-end">@csrf
                <div><label class="label" for="adm-phone">{{ __('رقم الجوال') }}</label>
                    <input id="adm-phone" name="phone" type="tel" value="{{ old('phone', $u->phone) }}" maxlength="20" class="input" dir="ltr" placeholder="05XXXXXXXX" inputmode="tel">
                    @error('phone')<p class="mt-1 text-xs text-rose-600 dark:text-rose-400">{{ $message }}</p>@enderror</div>
                <div><label class="label" for="adm-pass">{{ __('كلمة المرور الحالية') }}</label>
                    <input id="adm-pass" name="current_password" type="password" required class="input" dir="ltr" autocomplete="current-password">
                    @if (! old('_fd'))@error('current_password')<p class="mt-1 text-xs text-rose-600 dark:text-rose-400">{{ $message }}</p>@enderror @endif</div>
                <div><button class="btn btn-primary">{{ __('حفظ الجوال') }}</button></div>
            </form>
        </section>
        @include('partials.two-factor-settings', ['hasPhone' => (bool) $u->phone, 'r' => [
            'method' => 'admin.security.two-factor', 'totp' => 'admin.security.totp', 'confirm' => 'admin.security.totp.confirm',
            'cancel' => 'admin.security.totp.cancel', 'recovery' => 'admin.security.recovery', 'devices' => 'admin.security.devices',
        ]])
    </div>
</x-layouts.admin>
