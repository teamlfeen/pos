{{-- حقل الجوال برمز الدولة (TAS-2831): علم السعودية ورمزها، أو قائمة بالدول التي فعّلتها المنصة.
     الرقم يُرسل كما هو للسعودية، وبصيغة ‎+<رمز><رقم> للدول الأخرى (phoneVal) --}}
@php
    $countries = \App\Support\Countries::options();
    $multi = count($countries) > 1;
@endphp
<div class="flex items-stretch" dir="ltr" data-phone-field>{{-- الحاوية LTR دائمًا: الرمز يسارًا بزاويتين مدورتين، والحقل يمينًا (TAS-2831، #38) --}}
    @if ($multi)
        <select class="input !w-auto shrink-0 !rounded-r-none !border-r-0 !pr-7 text-sm" aria-label="{{ __('رمز الدولة') }}" data-phone-country
            onchange="const i = this.parentElement.querySelector('input'); i.placeholder = this.selectedOptions[0].dataset.example; i.focus()">
            @foreach ($countries as $c)
                <option value="{{ $c['code'] }}" data-dial="{{ $c['dial'] }}" data-example="{{ $c['example'] }}" title="{{ $c['name'] }}">{{ $c['flag'] }} +{{ $c['dial'] }}</option>
            @endforeach
        </select>
    @else
        <span class="flex shrink-0 items-center gap-1.5 rounded-l-xl border border-r-0 border-slate-300 bg-slate-50 px-3 text-sm tabular-nums text-slate-600 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-300" title="{{ $countries[0]['name'] }}" data-phone-prefix><span aria-hidden="true">{{ $countries[0]['flag'] }}</span>+{{ $countries[0]['dial'] }}</span>
    @endif
    <input id="{{ $id }}" @if (! empty($name)) name="{{ $name }}" @endif class="input min-w-0 flex-1 !rounded-l-none !rounded-r-xl text-left placeholder:text-left {{ $class ?? '' }}" @if ($required ?? false) required @endif inputmode="tel" dir="ltr"
        placeholder="{{ $countries[0]['example'] }}" autocomplete="tel-national" maxlength="20" @if (isset($value)) value="{{ $value }}" @endif>
</div>
@once
    <script>
        // الرقم للإرسال: دولة غير السعودية → ‎+<رمز><الرقم بلا صفر البداية>، والمكتوب برمز دولي يبقى كما هو
        window.phoneVal = (input) => {
            const v = (input?.value || '').trim(), sel = input?.closest('[data-phone-field]')?.querySelector('[data-phone-country]');
            if (!v || !sel || sel.value === 'SA' || /^(\+|00)/.test(v)) return v;
            return '+' + sel.selectedOptions[0].dataset.dial + v.replace(/\D+/g, '').replace(/^0+/, '');
        };
    </script>
@endonce
