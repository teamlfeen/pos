{{-- حقول العنوان الوطني لعنوان العميل أو فرع المورد (party_addresses، TAS-2791): العنوان المختصر وأزرار الموقع، ثم المنطقة والمدينة والحي والشارع
     ورقم المبنى والرقم الإضافي والرمز البريدي، والإحداثيات مخفية. $id بادئة المعرّفات، و$prefix بادئة الأسماء (primary أو فارغة) --}}
@php $n = fn ($k) => $prefix ? "{$prefix}[{$k}]" : $k; @endphp
<input type="hidden" name="{{ $n('lat') }}"><input type="hidden" name="{{ $n('lng') }}">
@include('partials.geo-short', ['id' => $id.'-short', 'name' => $n('short_address'), 'prefix' => $prefix])
{{-- المنطقة نص بقائمة اقتراحات (لا قائمة مغلقة) فلا تضيع منطقة محفوظة من المتجر بصيغة أخرى --}}
<div><label class="label" for="{{ $id }}-region">{{ __('المنطقة') }}</label><input id="{{ $id }}-region" name="{{ $n('region') }}" class="input" maxlength="60" list="geo-regions">@once<datalist id="geo-regions">@foreach (\App\Support\NationalAddress::REGIONS as $r)<option value="{{ $r }}">@endforeach</datalist>@endonce</div>
<div><label class="label" for="{{ $id }}-city">{{ __('المدينة') }}</label><input id="{{ $id }}-city" name="{{ $n('city') }}" class="input" maxlength="100"></div>
<div><label class="label" for="{{ $id }}-dist">{{ __('الحي') }}</label><input id="{{ $id }}-dist" name="{{ $n('district') }}" class="input" maxlength="100"></div>
<div><label class="label" for="{{ $id }}-street">{{ __('الشارع') }}</label><input id="{{ $id }}-street" name="{{ $n('street') }}" class="input" maxlength="150"></div>
<div class="grid grid-cols-3 items-end gap-2 sm:col-span-2">
    <div><label class="label" for="{{ $id }}-bld">{{ __('رقم المبنى') }}</label><input id="{{ $id }}-bld" name="{{ $n('building') }}" class="input tabular-nums" dir="ltr" inputmode="numeric" maxlength="20" placeholder="7421"></div>
    <div><label class="label" for="{{ $id }}-add">{{ __('الرقم الإضافي') }}</label><input id="{{ $id }}-add" name="{{ $n('additional_number') }}" class="input tabular-nums" dir="ltr" inputmode="numeric" maxlength="4" pattern="\d{4}" placeholder="2233"></div>
    <div><label class="label" for="{{ $id }}-zip">{{ __('الرمز البريدي') }}</label><input id="{{ $id }}-zip" name="{{ $n('postal_code') }}" class="input tabular-nums" dir="ltr" inputmode="numeric" maxlength="5" pattern="\d{5}" placeholder="12611"></div>
</div>
