{{-- العنوان المختصر وبجواره «جلب الموقع» و«من الخريطة» (TAS-2791، resources/js/geo-picker.js): يعبّئان حقول العنوان الوطني في النموذج نفسه.
     $id للحقل، و$name اسمه، و$prefix بادئة الحقول (primary أو address أو فارغة)، و$addr = data-addr للخريطة القديمة بلا مفتاح Google --}}
@php $geoOn = \App\Support\GoogleMaps::enabled(); @endphp
<div class="sm:col-span-2" data-geo-row>
    <label class="label" for="{{ $id }}">{{ __('العنوان المختصر') }}</label>
    <div class="flex flex-wrap gap-2">
        <input id="{{ $id }}" name="{{ $name }}" class="input min-w-0 flex-1 basis-36 font-mono uppercase tracking-wider" dir="ltr" maxlength="8" pattern="[A-Za-z]{4}[0-9]{4}" placeholder="ABCD1234" autocomplete="off" @isset($addr) data-addr="short_address" @endisset>
        @if ($geoOn)
            <button type="button" class="btn btn-ghost shrink-0" data-geo-fetch data-geo="{{ $prefix }}">{{ __('جلب الموقع') }}</button>
            <button type="button" class="btn btn-ghost shrink-0" data-geo-map data-geo="{{ $prefix }}"><x-pin /> {{ __('من الخريطة') }}</button>
        @endif
    </div>
    <p class="mt-1 text-xs text-slate-500">{{ $geoOn ? __('اكتب العنوان المختصر من شهادة العنوان الوطني ثم «جلب الموقع»، أو حدّده من الخريطة، وتُعبّأ بقية الحقول.') : __('4 أحرف متبوعة بـ 4 أرقام، مثل ABCD1234.') }}</p>
</div>
