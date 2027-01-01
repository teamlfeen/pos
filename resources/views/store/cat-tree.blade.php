{{-- شجرة الأقسام في القائمة الجانبية (TAS-2756): الفرع المفتوح ومساره مفتوحان، وكل قسم له فروع يُطوى ويُفتح --}}
@php $kids = $all->where('parent', $parent); @endphp
<ul @class(['store-tree space-y-0.5', 'ms-3 border-s border-slate-200 ps-2 dark:border-slate-800' => $parent !== ''])>
    @foreach ($kids as $c)
        @php
            $on = $curCat === $c['cat'];
            $link = \App\Support\StoreDomain::route('store.products', [$store->slug, 'c' => $c['cat']]);
            $rowCls = 'store-tree-item flex min-w-0 flex-1 items-center gap-2 rounded-lg px-2 py-1.5 hover:bg-slate-100 dark:hover:bg-slate-800';
        @endphp
        <li>
            @if ($c['children'])
                <details @if (in_array($c['cat'], $open, true)) open @endif class="group/t">
                    <summary class="flex cursor-pointer list-none items-center gap-0.5 [&::-webkit-details-marker]:hidden">
                        <a href="{{ $link }}" @class([$rowCls, 'bg-slate-100 font-bold dark:bg-slate-800' => $on]) @if ($on) aria-current="page" @endif><span class="min-w-0 flex-1 truncate">{{ $c['name'] }}</span><span class="text-xs text-slate-500 tabular-nums">{{ $c['count'] }}</span></a>
                        <span class="grid size-7 shrink-0 place-items-center rounded-lg text-slate-400 hover:bg-slate-100 dark:hover:bg-slate-800" aria-hidden="true"><svg class="h-3.5 w-3.5 transition group-open/t:rotate-180" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="m6 9 6 6 6-6"/></svg></span>
                    </summary>
                    @include('store.cat-tree', ['parent' => $c['cat']])
                </details>
            @else
                <a href="{{ $link }}" @class([$rowCls, 'bg-slate-100 font-bold dark:bg-slate-800' => $on]) @if ($on) aria-current="page" @endif><span class="min-w-0 flex-1 truncate">{{ $c['name'] }}</span><span class="text-xs text-slate-500 tabular-nums">{{ $c['count'] }}</span></a>
            @endif
        </li>
    @endforeach
</ul>
