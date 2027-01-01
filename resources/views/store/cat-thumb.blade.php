{{-- صورة القسم تملأ الشكل (أو كاملة بهامش: fit=contain)، وإلا أيقونته من المكتبة (TAS-2914)، وإلا شعار المنشأة مقصوصًا يملؤه، وإلا أول حرف من اسمه (TAS-2788 وTAS-2922) --}}
@php $logoFill ??= $est->logoFill(); @endphp
<span class="store-cat-img grid shrink-0 place-items-center overflow-hidden bg-slate-100 dark:bg-slate-800 {{ $class }}">
    @if ($c['img'])<img src="{{ $c['img'] }}" alt="" loading="lazy" @class(['h-full w-full', 'object-contain p-[10%]' => ($fit ?? 'cover') === 'contain', 'object-cover' => ($fit ?? 'cover') !== 'contain']) data-fb="{{ mb_substr($c['name'], 0, 1) }}" data-fb-class="text-sm font-bold text-slate-400">
    @elseif ($c['icon'] ?? null)<span class="grid h-full w-full place-items-center text-slate-700 dark:text-slate-200">{!! $c['icon'] !!}</span>
    @elseif ($logoFill)<img src="{{ $logoFill['url'] }}" alt="" loading="lazy" @class(['h-full w-full object-contain', 'p-[14%]' => ! $logoFill['square'], ...array_filter([$est->logoTone()])])>
    @else<span class="text-sm font-bold text-slate-400">{{ mb_substr($c['name'], 0, 1) }}</span>@endif
</span>
