{{-- تبويبا الدخول بالبريد أو برقم الجوال (TAS-3101). الحقل غير الظاهر معطّل فلا يُرسل.
     $defaultVia: التبويب الأول (الجوال في دخول المتاجر، TAS-3199). وما عليه data-only-via في النموذج يظهر مع تبويبه فقط --}}
@php $via = old('via', $defaultVia ?? 'email') === 'phone' ? 'phone' : 'email'; @endphp
<div data-login-via>
    <input type="hidden" name="via" value="{{ $via }}">
    <div class="mb-4 grid grid-cols-2 rounded-xl bg-slate-100 p-1 text-sm font-medium dark:bg-slate-800" role="tablist">
        @foreach (['email' => __('البريد الإلكتروني'), 'phone' => __('رقم الجوال')] as $key => $label)
            <button type="button" role="tab" data-via="{{ $key }}" aria-selected="{{ $via === $key ? 'true' : 'false' }}"
                class="rounded-lg py-2 text-slate-500 aria-selected:bg-white aria-selected:text-slate-900 aria-selected:shadow-sm dark:aria-selected:bg-slate-950 dark:aria-selected:text-white">{{ $label }}</button>
        @endforeach
    </div>
    <div data-via-field="email" @class(['hidden' => $via !== 'email'])>
        <label class="label" for="email">{{ __('البريد الإلكتروني') }}</label>
        <input id="email" name="email" type="email" value="{{ old('email') }}" autocomplete="username" @class(['input py-3', 'border-red-500' => $errors->has('email')]) required @disabled($via !== 'email') @if ($via === 'email') autofocus @endif dir="ltr" placeholder="name@company.com">
        @error('email')<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror
    </div>
    <div data-via-field="phone" @class(['hidden' => $via !== 'phone'])>
        <label class="label" for="phone">{{ __('رقم الجوال') }}</label>
        <input id="phone" name="phone" type="tel" inputmode="tel" value="{{ old('phone') }}" autocomplete="tel" @class(['input py-3', 'border-red-500' => $errors->has('phone')]) required @disabled($via !== 'phone') @if ($via === 'phone') autofocus @endif dir="ltr" placeholder="05XXXXXXXX">
        @error('phone')<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror
    </div>
</div>
<script>
    (() => {
        const box = document.currentScript.previousElementSibling;
        box.querySelectorAll('[data-via]').forEach(tab => tab.addEventListener('click', () => {
            box.querySelector('[name=via]').value = tab.dataset.via;
            box.querySelectorAll('[data-via]').forEach(t => t.setAttribute('aria-selected', t === tab ? 'true' : 'false'));
            box.querySelectorAll('[data-via-field]').forEach(f => {
                const on = f.dataset.viaField === tab.dataset.via;
                f.classList.toggle('hidden', !on);
                f.querySelector('input').disabled = !on;
                if (on) f.querySelector('input').focus();
            });
            box.closest('form')?.querySelectorAll('[data-only-via]').forEach(el => {
                const on = el.dataset.onlyVia === tab.dataset.via;
                el.classList.toggle('hidden', !on);
                el.querySelectorAll('input').forEach(i => { if (i.dataset.viaInput !== undefined) i.disabled = !on; });
            });
        }));
    })();
</script>
