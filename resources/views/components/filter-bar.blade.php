@props(['range' => null, 'search' => null, 'keep' => []])
{{-- شريط فلاتر موحّد فوق الجداول: الفترة (حقل واحد باختصاراته) + حقول خاصة بالشاشة (slot) + بحث --}}
<form method="GET" {{ $attributes->merge(['class' => 'filters card mb-4 flex flex-wrap items-end gap-2 !p-3']) }}>
    @foreach ($keep as $k => $v)@if ($v !== null && $v !== '')<input type="hidden" name="{{ $k }}" value="{{ $v }}">@endif @endforeach
    @if ($range)
        <div class="w-full sm:w-64"><label class="label !text-xs">{{ __('الفترة') }}</label><x-date-range :from="$range->from->toDateString()" :to="$range->to->toDateString()" submit /></div>
    @endif
    {{ $slot }}
    @if ($search !== null)
        <div class="min-w-48 flex-1"><label class="label !text-xs">{{ __('بحث') }}</label><input name="q" value="{{ request('q') }}" class="input" placeholder="{{ $search }}"></div>
    @endif
    <button class="btn btn-primary">{{ __('تطبيق') }}</button>
    @if (collect(request()->except('page'))->except(array_keys($keep))->filter()->isNotEmpty())
        <a href="{{ url()->current().($keep ? '?'.http_build_query(array_filter($keep)) : '') }}" class="btn btn-ghost">{{ __('مسح') }}</a>
    @endif
</form>
