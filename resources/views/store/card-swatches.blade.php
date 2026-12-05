{{-- الخيارات على البطاقة (TAS-2841، وشكلها وحجمها وموضعها وحدها في TAS-2936). من store.card بمتغيراته:
     دائرة لون للألوان المعروفة، أو صورة المتغير المصغرة (حين يختارها التاجر، أو للون بلا اسم معروف)، وأزرار نصية لغيرها --}}
@php
    $onImage ??= false;
    $ring = 'ring-1 ring-slate-300 ring-offset-2 ring-offset-white transition aria-checked:ring-2 aria-checked:ring-slate-900 dark:ring-slate-600 dark:ring-offset-slate-900 dark:aria-checked:ring-white';
@endphp
<div @class(['flex items-center gap-1.5', 'mt-2 flex-wrap' => ! $onImage, 'justify-center' => $center || $onImage]) role="radiogroup" aria-label="{{ $optName }}" data-card-swatches @if (($c['sw_switch'] ?? 'click') === 'hover') data-sw-hover @endif>
    @foreach ($swatches->take($swMax) as $s)
        @php
            $sOut = $s['v']['stock'] !== null && $s['v']['stock'] <= 0;
            $label = $s['val'].($sOut ? ' — '.__('نفدت الكمية') : '');
            $img = $s['v']['img'] ?? null;
            $asThumb = $img && ($swThumb ? ($imgSwatch || ! $s['color']) : (! $s['color'] && $imgSwatch));
        @endphp
        @if ($asThumb)
            <button type="button" role="radio" aria-checked="false" data-swatch="{{ $s['v']['id'] }}" title="{{ $s['val'] }}" aria-label="{{ $label }}"
                @class(['store-swatch shrink-0 overflow-hidden bg-white', $swThumb ? $thumbCls.' rounded-md' : $thumbCls.' rounded-full', $ring, 'opacity-40' => $sOut])><img src="{{ $img }}" alt="" loading="lazy" class="h-full w-full object-cover"></button>
        @elseif ($s['color'])
            <button type="button" role="radio" aria-checked="false" data-swatch="{{ $s['v']['id'] }}" title="{{ $s['val'] }}" aria-label="{{ $label }}"
                @class(['store-swatch shrink-0 rounded-full', $dotCls, $ring, 'opacity-40' => $sOut]) style="background: {{ $s['color'] }}"></button>
        @else
            <button type="button" role="radio" aria-checked="false" data-swatch="{{ $s['v']['id'] }}" aria-label="{{ $label }}" @class(['shrink-0 rounded-md border border-slate-300 font-medium transition aria-checked:border-slate-900 aria-checked:bg-slate-900 aria-checked:text-white dark:border-slate-600 dark:aria-checked:border-white dark:aria-checked:bg-white dark:aria-checked:text-slate-900', $textCls, 'text-slate-400 line-through' => $sOut])>{{ $s['val'] }}</button>
        @endif
    @endforeach
    @if ($swatches->count() > $swMax)<a href="{{ $t['url'] }}" class="shrink-0 text-[11px] font-semibold text-slate-500 hover:underline" aria-label="{{ __('خيارات أخرى: :n', ['n' => $swatches->count() - $swMax]) }}" data-product-link><bdi dir="ltr">+{{ $swatches->count() - $swMax }}</bdi></a>@endif
</div>
