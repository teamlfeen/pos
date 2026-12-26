{{-- كل أنواع النشاط مجمّعة حسب الفئة والقطاع، لطلبات النشاط (TAS-3141). المنصة تراجع الطلب، فلا تُحصر في الفئات المسموحة --}}
<select id="{{ $id }}" name="kind" class="input" required data-picker="activity" data-picker-add="0">
    <option value="">{{ __('اختر النشاط') }}</option>
    @foreach (\App\Models\Activity::MODES as $mode => $modeLabel)
        @foreach (\App\Support\ActivityCatalog::sectors($mode) as $sector)
            <optgroup label="{{ __($modeLabel) }} — {{ __($sector['label']) }}">@foreach ($sector['kinds'] as $k => $d)<option value="{{ $k }}">{{ __($d[0]) }}</option>@endforeach</optgroup>
        @endforeach
    @endforeach
</select>
