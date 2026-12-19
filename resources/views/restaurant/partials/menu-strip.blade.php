{{-- كتلة أصناف في الرئيسية (الأكثر طلبًا والعروض المختارة) بأسلوب يختاره التاجر (TAS-3166): شريط أفقي، أو شبكة، أو قائمة؛ وmark علامة على كل بطاقة --}}
<section @if ($id ?? null) id="{{ $id }}" @endif class="mb-6" data-strip="{{ $key }}" data-strip-style="{{ $look }}">
    <h2 class="md-h mb-2 text-lg font-bold">{{ $title }}</h2>
    @if ($look === 'list')
        <div class="md-card divide-y divide-slate-100 bg-white dark:divide-slate-800 dark:bg-slate-900">
            @foreach ($items as $p)
                <button type="button" data-p="{{ $p['id'] }}" class="flex w-full items-center gap-3 p-2.5 text-start">
                    @if ($imgs)@if ($p['img'])<img src="{{ $p['thumb'] }}" alt="" loading="lazy" decoding="async" class="md-img size-14 shrink-0 object-cover">@else<span class="md-img grid size-14 shrink-0 place-items-center bg-slate-200 font-bold text-slate-500 dark:bg-slate-800">{{ mb_substr($p['name'], 0, 1) }}</span>@endif @endif
                    <span class="min-w-0 flex-1">@if ($mark ?? null)<span class="md-chip mb-0.5 inline-block bg-brand-600 px-2 py-0.5 text-[11px] font-bold leading-4 text-on-brand" data-mark>{{ $mark }}</span>@endif<span class="block truncate text-sm font-semibold">{{ $p['name'] }}</span><b class="md-accent text-sm tabular-nums">{{ $from($p) }}{{ $f($p['price']) }} ⃁</b></span>
                    {{ $plus($p) }}
                </button>
            @endforeach
        </div>
    @else
        <div @class(['md-rail -mx-4 flex snap-x gap-3 overflow-x-auto px-4 pb-1' => $look === 'row', 'grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-4' => $look === 'grid'])>
            @foreach ($items as $p)
                <button type="button" data-p="{{ $p['id'] }}" @class(['md-card relative bg-white text-start dark:bg-slate-900', 'w-36 shrink-0 snap-start sm:w-44' => $look === 'row'])>
                    {{-- علامة القسم على البطاقة (TAS-3636): فوق الصورة إن وُجدت --}}
                    @if ($mark ?? null)<span @class(['md-chip z-10 bg-brand-600 px-2 py-0.5 text-[11px] font-bold leading-4 text-on-brand shadow', 'absolute start-2 top-2' => $imgs, 'mx-2.5 mt-2.5 inline-block' => ! $imgs]) data-mark>{{ $mark }}</span>@endif
                    @if (! $imgs)
                    @elseif ($p['img'])<img src="{{ $p['thumb'] }}" srcset="{{ $p['thumb'] }} 400w, {{ $p['img'] }} 1200w" sizes="{{ $look === 'row' ? '11rem' : '50vw' }}" alt="" loading="lazy" decoding="async" class="{{ $look === 'grid' ? 'aspect-square' : 'h-24 sm:h-28' }} w-full object-cover">@else<div class="grid {{ $look === 'grid' ? 'aspect-square' : 'h-24 sm:h-28' }} place-items-center bg-slate-200 text-2xl font-bold text-slate-500 dark:bg-slate-800">{{ mb_substr($p['name'], 0, 1) }}</div>@endif
                    <div class="flex items-end gap-2 p-2.5"><div class="min-w-0 flex-1"><div class="truncate text-sm font-semibold">{{ $p['name'] }}</div><b class="text-sm tabular-nums">{{ $from($p) }}{{ $f($p['price']) }} ⃁</b></div>{{ $plus($p) }}</div>
                </button>
            @endforeach
        </div>
    @endif
</section>
