<div><label class="label" for="{{ $p }}-vat">{{ __('الرقم الضريبي') }} <span class="text-xs font-normal text-slate-400">({{ __('اختياري') }})</span></label><input id="{{ $p }}-vat" name="vat_number" class="input" dir="ltr" inputmode="numeric" maxlength="15" pattern="\d{15}" placeholder="3xxxxxxxxxxxxx3"><p class="mt-1 text-xs text-slate-500">{{ __('مطلوب لإصدار فاتورة ضريبية للشركة') }}</p></div>
<div><label class="label" for="{{ $p }}-cr">{{ __('السجل التجاري') }}</label><input id="{{ $p }}-cr" name="cr_number" class="input" dir="ltr"></div>
{{-- العنوان الوطني بترتيب سبل (NationalAddress::KEYS): العنوان المختصر أولًا وبجواره «جلب الموقع» و«من الخريطة» (geo-picker.js)، وبلا مفتاح Google خريطة addressMap (address-map.js) --}}
<div class="flex flex-wrap items-center justify-between gap-2 sm:col-span-2">
    <p class="text-xs text-slate-500">{{ __('العنوان الوطني يطبع في الفاتورة الضريبية (مطلوب في فواتير الشركات B2B).') }}</p>
    @unless (\App\Support\GoogleMaps::enabled())<button type="button" class="btn btn-ghost !py-1.5 text-sm" onclick="addressMap(this)" data-addr-toggle>{{ __('تحديد الموقع على الخريطة') }}</button>@endunless
</div>
{{-- مع مفتاح Google: «جلب الموقع» و«من الخريطة» بجوار العنوان المختصر (TAS-2791)، وبلا مفتاح خريطة OpenStreetMap المضمّنة --}}
@unless (\App\Support\GoogleMaps::enabled())
@include('partials.geo-osm')
@endunless
<input type="hidden" name="address[lat]" data-addr="lat"><input type="hidden" name="address[lng]" data-addr="lng">
@include('partials.geo-short', ['id' => $p.'-short', 'name' => 'address[short_address]', 'prefix' => 'address', 'addr' => true])
<div><label class="label" for="{{ $p }}-region">{{ __('المنطقة') }}</label><select id="{{ $p }}-region" name="address[region]" class="input" data-addr="region"><option value="">—</option>@foreach (\App\Support\NationalAddress::REGIONS as $r)<option value="{{ $r }}">{{ __($r) }}</option>@endforeach</select></div>
<div><label class="label" for="{{ $p }}-city">{{ __('المدينة') }}</label><input id="{{ $p }}-city" name="address[city]" class="input" data-addr="city"></div>
<div><label class="label" for="{{ $p }}-dist">{{ __('الحي') }}</label><input id="{{ $p }}-dist" name="address[district]" class="input" data-addr="district"></div>
<div class="sm:col-span-2"><label class="label" for="{{ $p }}-street">{{ __('الشارع') }}</label><input id="{{ $p }}-street" name="address[street]" class="input" data-addr="street"></div>
<div class="grid grid-cols-3 items-end gap-2 sm:col-span-2">
    <div><label class="label" for="{{ $p }}-bld">{{ __('رقم المبنى') }}</label><input id="{{ $p }}-bld" name="address[building]" class="input" dir="ltr" inputmode="numeric" maxlength="4" pattern="\d{4}" placeholder="7421" data-addr="building"></div>
    <div><label class="label" for="{{ $p }}-add">{{ __('الرقم الإضافي') }}</label><input id="{{ $p }}-add" name="address[additional_number]" class="input" dir="ltr" inputmode="numeric" maxlength="4" pattern="\d{4}" placeholder="2233" data-addr="additional_number"></div>
    <div><label class="label" for="{{ $p }}-zip">{{ __('الرمز البريدي') }}</label><input id="{{ $p }}-zip" name="address[postal_code]" class="input" dir="ltr" inputmode="numeric" maxlength="5" pattern="\d{5}" placeholder="12611" data-addr="postal_code"></div>
</div>
