{{-- حقل الدخول الموحّد «رقم الجوال أو البريد الإلكتروني» بدل التبويبات (TAS-3644، كان TAS-3101).
     يُعرف النوع أثناء الكتابة ويظهر في التسمية فوق الحقل، والخادم يعرفه بالقاعدة نفسها (LoginIdentifier).
     $defaultVia: النوع والحقل الفارغ (الجوال في دخول المتاجر، TAS-3199). وما عليه data-only-via في النموذج يظهر مع نوعه فقط --}}
@php
    $default = ($defaultVia ?? 'email') === 'phone' ? 'phone' : 'email';
    $value = (string) old('identifier', old('email', old('phone', '')));
    $via = $value !== '' ? \App\Support\LoginIdentifier::kind($value) : $default;
    $error = $errors->first('identifier') ?: ($errors->first('email') ?: $errors->first('phone'));
@endphp
<div data-login-via data-default-via="{{ $default }}">
    <input type="hidden" name="via" value="{{ $via }}">
    {{-- التسمية فوق الحقل هي التي تُظهر النوع أثناء الكتابة (طلب حسن): فارغ = النوعان، ثم «رقم الجوال» أو «البريد الإلكتروني» بأيقونته --}}
    <label class="label flex items-center gap-1.5" for="identifier" aria-live="polite" data-via-label="{{ $value === '' ? '' : $via }}">
        <svg data-kind="phone" @class(['size-4 shrink-0', 'hidden' => $value === '' || $via !== 'phone']) viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><rect x="6" y="2" width="12" height="20" rx="2.5"/><path d="M11 18h2"/></svg>
        <svg data-kind="email" @class(['size-4 shrink-0', 'hidden' => $value === '' || $via !== 'email']) viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><rect x="3" y="5" width="18" height="14" rx="2"/><path d="m3 7 9 6 9-6"/></svg>
        <span data-kind="" @class(['hidden' => $value !== ''])>{{ __('رقم الجوال أو البريد الإلكتروني') }}</span>
        <span data-kind="phone" @class(['hidden' => $value === '' || $via !== 'phone'])>{{ __('رقم الجوال') }}</span>
        <span data-kind="email" @class(['hidden' => $value === '' || $via !== 'email'])>{{ __('البريد الإلكتروني') }}</span>
    </label>
    <input id="identifier" name="identifier" type="text" value="{{ $value }}" autocomplete="username" autocapitalize="none" autocorrect="off" spellcheck="false"
        @class(['input py-3', 'border-red-500' => $error]) required autofocus dir="ltr" placeholder="05XXXXXXXX · name@company.com">
    @if ($error)<p class="mt-1 text-sm text-red-600">{{ $error }}</p>@endif
</div>
<script>
    (() => {
        const box = document.currentScript.previousElementSibling;
        const input = box.querySelector('#identifier'), label = box.querySelector('[data-via-label]');
        const sync = () => {
            const v = input.value.trim();
            const via = v === '' ? box.dataset.defaultVia : (/^[\d\s+()\-٠-٩۰-۹]+$/.test(v) ? 'phone' : 'email');
            box.querySelector('[name=via]').value = via;
            const shown = v === '' ? '' : via;
            label.dataset.viaLabel = shown;
            label.querySelectorAll('[data-kind]').forEach(el => el.classList.toggle('hidden', el.dataset.kind !== shown));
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
