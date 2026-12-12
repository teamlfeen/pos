{{-- اختيار نشاط رابط التجربة (TAS-3176/3182): في لوحة المنصة وبوابة المسوّق --}}
@php
    $kinds = \App\Support\ActivityCatalog::kinds();
    $profiles = \App\Platform\DemoAccounts::profiles();
    $previews = \App\Platform\PreviewLinks::profiles();
@endphp
<div class="sm:col-span-2">
    <label class="label" for="{{ $prefix }}-kind">{{ __('النشاط') }}</label>
    <select id="{{ $prefix }}-kind" name="kind" class="input" required>
        <option value="">{{ __('اختر النشاط') }}</option>
        @foreach (\App\Support\ActivityCatalog::SECTORS as $sector)
            @php $own = array_intersect_key($sector['kinds'], $previews); @endphp
            @if ($own)
                <optgroup label="{{ __($sector['label']) }}">
                    @foreach ($own as $kind => $def)
                        @php $p = $profiles[$previews[$kind]]; @endphp
                        <option value="{{ $kind }}">{{ __($def[0]) }}@if ($p['kind'] !== $kind) — {{ __('بأصناف :kind', ['kind' => __($kinds[$p['kind']] ?? $p['kind'])]) }}@endif</option>
                    @endforeach
                </optgroup>
            @endif
        @endforeach
    </select>
    <p class="mt-1 text-xs text-slate-500">{{ __('النشاط الذي ليس له أصناف خاصة يأخذ أصناف نشاط قريب من فئته، كما يظهر بجانبه.') }}</p>
</div>
<fieldset class="sm:col-span-2">
    <legend class="label">{{ __('ما يُرفق بالحساب') }}</legend>
    <div class="flex flex-wrap gap-4">
        @foreach (\App\Models\PreviewLink::ATTACHMENTS as $k => $l)
            <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="attachments[]" value="{{ $k }}"> {{ __($l) }}</label>
        @endforeach
    </div>
    <p class="mt-1 text-xs text-slate-500">{{ __('في التجزئة يصل طلب المنيو إلى المتجر الإلكتروني، فيُرفق المتجر معه.') }}</p>
</fieldset>
