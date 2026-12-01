{{-- صورة القسم، وإلا شعار المنشأة، وإلا أول حرف من اسمه (TAS-2788) --}}
@php $logoUrl ??= $est->logoUrl(); @endphp
<span class="store-cat-img grid shrink-0 place-items-center overflow-hidden bg-slate-100 dark:bg-slate-800 {{ $class }}">
    @if ($c['img'])<img src="{{ $c['img'] }}" alt="" loading="lazy" class="h-full w-full object-cover">
    @elseif ($logoUrl)<img src="{{ $logoUrl }}" alt="" loading="lazy" @class(['h-full w-full object-contain p-[15%] opacity-80', 'logo-mono' => $est->logoMono()])>
    @else<span class="text-sm font-bold text-slate-400">{{ mb_substr($c['name'], 0, 1) }}</span>@endif
</span>
