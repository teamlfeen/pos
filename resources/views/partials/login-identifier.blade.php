{{-- حقل الدخول الموحّد «رقم الجوال أو البريد الإلكتروني» بدل التبويبات (TAS-3644، كان TAS-3101).
     يُعرف النوع أثناء الكتابة ويظهر بشارة داخل الحقل، والخادم يعرفه بالقاعدة نفسها (LoginIdentifier).
     $defaultVia: النوع والحقل الفارغ (الجوال في دخول المتاجر، TAS-3199). وما عليه data-only-via في النموذج يظهر مع نوعه فقط --}}
@php
    $default = ($defaultVia ?? 'email') === 'phone' ? 'phone' : 'email';
    $value = (string) old('identifier', old('email', old('phone', '')));
    $via = $value !== '' ? \App\Support\LoginIdentifier::kind($value) : $default;
    $error = $errors->first('identifier') ?: ($errors->first('email') ?: $errors->first('phone'));
@endphp
<div data-login-via data-default-via="{{ $default }}">
    <input type="hidden" name="via" value="{{ $via }}">
    <label class="label" for="identifier">{{ __('رقم الجوال أو البريد الإلكتروني') }}</label>
    {{-- النص من اليسار دائمًا (أرقام وبريد)، فالشارة على اليمين بموضع ثابت في اللغتين --}}
    <div class="relative" dir="ltr">
        <input id="identifier" name="identifier" type="text" value="{{ $value }}" autocomplete="username" autocapitalize="none" autocorrect="off" spellcheck="false"
            @class(['input py-3 [&:not(:placeholder-shown)]:pr-28', 'border-red-500' => $error]) required autofocus dir="ltr" placeholder="05XXXXXXXX · name@company.com" aria-describedby="identifier-kind">
        <span id="identifier-kind" data-via-badge="{{ $via }}" aria-live="polite" @class(['pointer-events-none absolute inset-y-0 right-2 my-auto flex h-7 items-center gap-1.5 rounded-full border border-slate-200 bg-slate-50 px-2.5 text-xs font-medium text-slate-700 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-200', 'hidden' => $value === ''])>
            <svg data-kind="phone" @class(['size-3.5', 'hidden' => $via !== 'phone']) viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><rect x="6" y="2" width="12" height="20" rx="2.5"/><path d="M11 18h2"/></svg>
            <svg data-kind="email" @class(['size-3.5', 'hidden' => $via !== 'email']) viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><rect x="3" y="5" width="18" height="14" rx="2"/><path d="m3 7 9 6 9-6"/></svg>
            <span data-kind="phone" @class(['hidden' => $via !== 'phone']) dir="auto">{{ __('رقم جوال') }}</span>
            <span data-kind="email" @class(['hidden' => $via !== 'email']) dir="auto">{{ __('بريد إلكتروني') }}</span>
        </span>
    </div>
    @if ($error)<p class="mt-1 text-sm text-red-600">{{ $error }}</p>@endif
</div>
<script>
    (() => {
        const box = document.currentScript.previousElementSibling;
        const input = box.querySelector('#identifier'), badge = box.querySelector('[data-via-badge]');
        const sync = () => {
            const v = input.value.trim();
            const via = v === '' ? box.dataset.defaultVia : (/^[\d\s+()\-٠-٩۰-۹]+$/.test(v) ? 'phone' : 'email');
            box.querySelector('[name=via]').value = via;
            badge.classList.toggle('hidden', v === '');
            badge.dataset.viaBadge = via;
            badge.querySelectorAll('[data-kind]').forEach(el => el.classList.toggle('hidden', el.dataset.kind !== via));
            box.closest('form')?.querySelectorAll('[data-only-via]').forEach(el => {
                const on = el.dataset.onlyVia === via;
                el.classList.toggle('hidden', !on);
                el.querySelectorAll('input').forEach(i => { if (i.dataset.viaInput !== undefined) i.disabled = !on; });
            });
        };
        input.addEventListener('input', sync);
        sync();
    })();
</script>
