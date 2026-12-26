{{-- حقل قيمة مواصفة حسب نوعه: رقم بوحدته، أو قائمة، أو نعم/لا، أو نص --}}
@php $id = $prefix.'-'.$f['key']; $name = "values[{$f['key']}]"; @endphp
<div>
    <label class="label flex items-center gap-1.5" for="{{ $id }}">@include('vehicles._icon', ['i' => $f['icon'], 'class' => 'h-3.5 w-3.5 text-slate-400']) {{ app()->getLocale() === 'en' && $f['label_en'] ? $f['label_en'] : $f['label'] }}
        @if ($f['top'])<span class="text-[10px] text-amber-600" title="{{ __('من أهم المواصفات') }}">★</span>@endif</label>
    @if ($f['type'] === 'select')
        <select id="{{ $id }}" name="{{ $name }}" class="input">
            <option value="">{{ $placeholder ?? '—' }}</option>
            @foreach ($f['options'] as $o)<option value="{{ $o['v'] }}" @selected((string) $value === $o['v'])>{{ app()->getLocale() === 'en' && $o['en'] ? $o['en'] : $o['v'] }}</option>@endforeach
        </select>
    @elseif ($f['type'] === 'bool')
        <select id="{{ $id }}" name="{{ $name }}" class="input">
            <option value="">{{ $placeholder ?? '—' }}</option>
            <option value="1" @selected($value === true)>{{ __('نعم') }}</option>
            <option value="0" @selected($value === false)>{{ __('لا') }}</option>
        </select>
    @elseif ($f['type'] === 'number')
        @php $unit = app()->getLocale() === 'en' ? ($f['unit_en'] ?: $f['unit']) : $f['unit']; @endphp
        <div class="relative"><input id="{{ $id }}" name="{{ $name }}" type="number" step="any" min="0" class="input {{ $unit ? 'pe-16' : '' }}" value="{{ $value }}" placeholder="{{ $placeholder ?? '' }}">
            @if ($unit)<span class="pointer-events-none absolute inset-y-0 end-3 grid place-items-center text-xs text-slate-500">{{ $unit }}</span>@endif</div>
    @else
        <input id="{{ $id }}" name="{{ $name }}" class="input" maxlength="160" value="{{ $value }}" placeholder="{{ $placeholder ?? __('عربي | English') }}" title="{{ __('للإنجليزية اكتب: النص بالعربية | English') }}">
    @endif
</div>
