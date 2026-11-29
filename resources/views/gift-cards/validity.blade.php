@php
    use App\Services\GiftCardService;
    $months = (int) $settings['validity_months'];
    $labels = [3 => '3 أشهر', 6 => '6 أشهر', 12 => 'سنة', 24 => 'سنتان', 36 => '3 سنوات'];
@endphp
{{-- صلاحية البطاقة: مدد جاهزة، وآخرها «تاريخ محدد» يُظهر الحقل ويفتح التقويم (datepicker.js يفتحه بالنقر) — $px بادئة المعرّفات --}}
<div data-validity>
    <label class="label" for="{{ $px }}-validity">{{ __('الصلاحية') }}</label>
    <select id="{{ $px }}-validity" name="validity" class="input" data-on-open onchange="const box = this.closest('[data-validity]'), d = box.querySelector('[name=expires_on]'), custom = this.value === 'custom'; box.querySelector('[data-custom]').hidden = !custom; d.required = custom; if (custom) setTimeout(() => { d.focus(); d.click() }); else d.value = ''"">
        <option value="">{{ $months ? __('الافتراضي (:months شهرًا)', ['months' => $months]) : __('الافتراضي (بدون انتهاء)') }}</option>
        @foreach (GiftCardService::VALIDITY_MONTHS as $m)@continue($m === $months)<option value="{{ $m }}" @selected(old('validity') === (string) $m)>{{ __($labels[$m] ?? $m) }}</option>@endforeach
        @if ($months)<option value="none" @selected(old('validity') === 'none')>{{ __('بدون انتهاء') }}</option>@endif
        <option value="custom" @selected(old('validity') === 'custom')>{{ __('تاريخ محدد…') }}</option>
    </select>
    <div data-custom class="mt-2" @if (old('validity') !== 'custom') hidden @endif>
        <input id="{{ $px }}-exp" name="expires_on" type="date" class="input" min="{{ now(config('app.display_timezone'))->addDay()->toDateString() }}" value="{{ old('expires_on') }}" aria-label="{{ __('تاريخ انتهاء الصلاحية') }}">
    </div>
</div>
