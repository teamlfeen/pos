{{-- صورة القسم تملأ الشكل (أو كاملة بهامش: fit=contain)، وإلا شعار المنشأة مقصوصًا يملؤه، وإلا أول حرف من اسمه (TAS-2788 وTAS-2922) --}}
@php $logoFill ??= $est->logoFill(); @endphp
<span class="store-cat-img grid shrink-0 place-items-center overflow-hidden bg-slate-100 dark:bg-slate-800 {{ $class }}">
    @if ($c['img'])<img src="{{ $c['img'] }}" alt="" loading="lazy" @class(['h-full w-full', 'object-contain p-[10%]' => ($fit ?? 'cover') === 'contain', 'object-cover' => ($fit ?? 'cover') !== 'contain'])>
    @elseif ($logoFill)<img src="{{ $logoFill['url'] }}" alt="" loading="lazy" @class(['h-full w-full object-contain', 'p-[14%]' => ! $logoFill['square'], 'logo-mono' => $est->logoMono()])>
    @else<span class="text-sm font-bold text-slate-400">{{ mb_substr($c['name'], 0, 1) }}</span>@endif
</span>
