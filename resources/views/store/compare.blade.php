{{-- مقارنة المنتجات (TAS-2936): عمود لكل منتج (الصورة والاسم والسعر وزر السلة والإزالة)، وصف لكل خاصية، والمختلف مظلّل،
     و«أظهر الفروق فقط»، ورابط يُشارك. على الجوال يتمرر الجدول أفقيًا وعمود العناوين ثابت --}}
@extends('store.layout')
@php
    $money = fn ($v) => number_format((float) $v, 2);
    $n = $cols->count();
    $url = \App\Support\StoreDomain::route('store.compare', [$store->slug, 'ids' => $cols->pluck('pid')->join(',')]);
    $diffs = collect($sections)->sum(fn ($s) => collect($s['rows'])->where('diff', true)->count());
@endphp
@section('title', __('مقارنة المنتجات').' — '.$store->title())

@section('content')
<nav class="mb-3 text-xs text-slate-500" aria-label="{{ __('مسار التنقل') }}"><a href="{{ $store->url() }}" class="hover:underline">{{ __('الرئيسية') }}</a> / <span>{{ __('المقارنة') }}</span></nav>
<div class="mb-5 flex flex-wrap items-end justify-between gap-3">
    <div class="min-w-0">
        <h1 class="text-2xl font-bold">{{ __('مقارنة المنتجات') }}</h1>
        @if ($n)<p class="mt-1 text-sm text-slate-500">{{ $groupName ? trans_choice('{1} منتج واحد من :cat|{2} منتجان من :cat|[3,*] :count منتجات من :cat', $n, ['cat' => $groupName]) : trans_choice('{1} منتج واحد|{2} منتجان|[3,*] :count منتجات', $n) }}@if ($n > 1) · {{ $diffs ? trans_choice('{1} خاصية واحدة مختلفة|{2} خاصيتان مختلفتان|[3,10] :count خصائص مختلفة|[11,*] :count خاصية مختلفة', $diffs) : __('لا فروق في الخصائص المعروضة') }}@endif</p>@endif
    </div>
    @if ($n)
        <div class="flex w-full flex-wrap items-center gap-2 sm:w-auto">
            <label class="inline-flex cursor-pointer select-none items-center gap-2 rounded-full border border-slate-300 px-3 py-1.5 text-sm dark:border-slate-700">
                <input type="checkbox" class="size-4 accent-slate-900 dark:accent-white" data-cmp-diff @checked($set['diff'])> {{ __('أظهر الفروق فقط') }}
            </label>
            <button type="button" class="btn btn-ghost !py-1.5 text-sm" data-cmp-share="{{ $url }}">
                <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="18" cy="5" r="3"/><circle cx="6" cy="12" r="3"/><circle cx="18" cy="19" r="3"/><path d="m8.6 13.5 6.8 4M15.4 6.5l-6.8 4"/></svg><span class="max-sm:hidden">{{ __('مشاركة المقارنة') }}</span><span class="sm:hidden">{{ __('مشاركة') }}</span>
            </button>
            <button type="button" class="ms-auto text-sm text-slate-500 underline hover:text-slate-900 sm:ms-0 sm:px-2 dark:hover:text-white" data-cmp-clear-page>{{ __('مسح الكل') }}</button>
        </div>
    @endif
</div>

@if (! $n)
    <div class="rounded-2xl border border-dashed border-slate-300 px-6 py-14 text-center dark:border-slate-700" data-cmp-empty>
        <svg class="mx-auto h-10 w-10 text-slate-400" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M7 4v16M17 4v16M3 8h8M13 16h8"/></svg>
        <h2 class="mt-3 font-bold">{{ __('لا منتجات في المقارنة') }}</h2>
        <p class="mx-auto mt-1 max-w-md text-sm text-slate-500">{{ __('اختر «قارن» في بطاقة المنتج أو صفحته لمنتجين أو أكثر من القسم نفسه، حتى :n منتجات.', ['n' => \App\Services\StoreCompare::MAX]) }}</p>
        <a href="{{ \App\Support\StoreDomain::route('store.products', $store->slug) }}" class="btn btn-primary mt-5">{{ __('تصفح المنتجات') }}</a>
    </div>
@else
    <div class="overflow-x-auto rounded-2xl border border-slate-200 dark:border-slate-800" data-cmp-table>
        <table class="w-full table-fixed border-separate border-spacing-0 text-sm" style="min-width: calc(7rem + {{ $n }} * 10rem)">
            <colgroup><col class="w-28 sm:w-44 lg:w-52">@for ($i = 0; $i < $n; $i++)<col>@endfor</colgroup>
            <thead>
                <tr>
                    <th scope="col" class="cmp-sticky sticky start-0 z-[2] border-b border-slate-200 bg-white p-3 text-start align-bottom text-xs font-normal text-slate-500 dark:border-slate-800 dark:bg-slate-900">
                        <span class="inline-flex items-center gap-1.5"><span class="size-3 rounded-sm bg-slate-200 ring-1 ring-slate-300 dark:bg-slate-700 dark:ring-slate-600"></span>{{ __('المختلف مظلّل') }}</span>
                    </th>
                    @foreach ($cols as $t)
                        @php
                            $out = $t['stock'] !== null && $t['stock'] <= 0;
                            $price = $t['offer'] ?? $t['price'];
                            $was = ($t['offer'] ?? null) !== null ? ($t['price'] > $t['offer'] ? $t['price'] : null) : ($t['was'] ?? null);
                        @endphp
                        <th scope="col" class="relative border-b border-s border-slate-200 bg-white p-3 text-start align-top font-normal dark:border-slate-800 dark:bg-slate-900" data-cmp-col="{{ $t['pid'] }}">
                            <button type="button" class="absolute end-2 top-2 z-[1] grid h-8 w-8 place-items-center rounded-full bg-white/90 text-slate-500 ring-1 ring-slate-200 hover:text-slate-900 dark:bg-slate-900/90 dark:ring-slate-700 dark:hover:text-white" data-cmp-remove="{{ $t['pid'] }}" aria-label="{{ __('إزالة :name من المقارنة', ['name' => $t['name']]) }}" title="{{ __('إزالة') }}">
                                <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M6 6l12 12M18 6 6 18"/></svg>
                            </button>
                            <a href="{{ $t['url'] }}" class="block aspect-square overflow-hidden rounded-xl bg-white dark:bg-slate-800">
                                @if ($t['img'])<img src="{{ $t['img'] }}" alt="" class="h-full w-full object-contain p-2" loading="lazy">@else<span class="flex h-full w-full items-center justify-center text-4xl font-bold text-slate-200 dark:text-slate-700">{{ mb_substr(trim($t['name']), 0, 1) }}</span>@endif
                            </a>
                            @if ($t['brand'])<div class="mt-2 truncate text-[11px] uppercase tracking-wide text-slate-500">{{ $t['brand_label'] ?? $t['brand'] }}</div>@endif
                            <a href="{{ $t['url'] }}" class="mt-0.5 line-clamp-2 min-h-10 font-semibold leading-5 hover:underline">{{ $t['name'] }}</a>
                            <div class="mt-1 font-bold tabular-nums">@if ($t['price_max'] > $t['price'])<span class="text-xs font-normal text-slate-500">{{ __('يبدأ من') }} </span>@endif{{ $money($price) }} <span class="text-xs font-normal text-slate-500">{{ $cur }}</span>@if ($was) <s class="text-xs font-normal text-slate-400">{{ $money($was) }}</s>@endif</div>
                            <div class="mt-2">
                                @if ($out)
                                    <button type="button" class="btn btn-ghost w-full !px-2 !py-2 text-xs sm:text-sm" data-notify="{{ $t['pid'] }}" data-notify-short aria-pressed="false">{{ __('نبّهني عند التوفر') }}</button>
                                @elseif ($t['add'])
                                    <button type="button" class="btn btn-primary w-full !px-2 !py-2 text-xs sm:text-sm" data-add="{{ $t['add'] }}" data-stock="{{ $t['stock'] }}">{{ __('أضف للسلة') }}</button>
                                @else
                                    <a href="{{ $t['url'] }}" class="btn btn-ghost w-full !px-2 !py-2 text-xs sm:text-sm">{{ __('اختر الخيارات') }}</a>
                                @endif
                            </div>
                        </th>
                    @endforeach
                </tr>
            </thead>
            @foreach ($sections as $s)
                <tbody data-cmp-section>
                    <tr>
                        <th colspan="{{ $n + 1 }}" scope="colgroup" class="border-b border-slate-200 bg-slate-50 p-0 text-start text-xs font-bold uppercase tracking-wide text-slate-600 dark:border-slate-800 dark:bg-slate-950 dark:text-slate-300">
                            <span class="cmp-sticky sticky start-0 inline-block px-3 py-2">{{ $s['title'] }}</span>
                        </th>
                    </tr>
                    @foreach ($s['rows'] as $row)
                        <tr data-cmp-row data-diff="{{ $row['diff'] ? 1 : 0 }}" @class(['cmp-diff' => $row['diff']])>
                            <th scope="row" class="cmp-sticky sticky start-0 z-[1] border-b border-slate-200 bg-white p-3 text-start align-top text-xs font-medium text-slate-600 sm:text-sm dark:border-slate-800 dark:bg-slate-900 dark:text-slate-300">
                                <span class="inline-flex items-start gap-1.5">@if ($row['diff'])<span class="mt-1.5 size-1.5 shrink-0 rounded-full bg-slate-900 dark:bg-white" aria-hidden="true"></span><span class="sr-only">{{ __('مختلف') }}: </span>@endif<span class="break-words">{{ $row['label'] }}</span></span>
                            </th>
                            @foreach ($row['vals'] as $v)
                                <td class="cmp-cell border-b border-s border-slate-200 p-3 align-top break-words dark:border-slate-800">
                                    @if ($v === null || $v === '')
                                        <span class="text-slate-400" aria-label="{{ __('غير متوفر') }}">—</span>
                                    @elseif ($row['kind'] === 'bool')
                                        @if ($v)
                                            <svg class="h-5 w-5 text-slate-900 dark:text-white" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" role="img" aria-label="{{ __('نعم') }}"><path d="M5 12.5 10 17 19 7"/></svg>
                                        @else
                                            <svg class="h-5 w-5 text-slate-300 dark:text-slate-600" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" role="img" aria-label="{{ __('لا') }}"><path d="M6 6l12 12M18 6 6 18"/></svg>
                                        @endif
                                    @else
                                        <bdi>{{ $v }}</bdi>
                                    @endif
                                </td>
                            @endforeach
                        </tr>
                    @endforeach
                </tbody>
            @endforeach
        </table>
    </div>
    <p class="mt-3 hidden text-center text-sm text-slate-500" data-cmp-nodiff>{{ __('لا فروق في الخصائص المعروضة.') }}</p>
    @if ($n < \App\Services\StoreCompare::MAX)
        <p class="mt-3 text-sm text-slate-500">{{ trans_choice('{1} يمكنك إضافة منتج آخر من القسم نفسه.|{2} يمكنك إضافة منتجين آخرين من القسم نفسه.|[3,*] يمكنك إضافة :count منتجات أخرى من القسم نفسه.', \App\Services\StoreCompare::MAX - $n) }}
            <a href="{{ \App\Support\StoreDomain::route('store.products', [$store->slug, 'c' => $cols->first()['cmp']]) }}" class="font-semibold underline">{{ __('تصفح القسم') }}</a></p>
    @endif
@endif
@endsection

@push('scripts')
<style>
    /* المختلف مظلّل في الخلايا، وعمود العناوين يأخذ الظل نفسه */
    .cmp-diff > .cmp-cell, .cmp-diff > th { background-color: var(--color-slate-100); }
    .dark .cmp-diff > .cmp-cell, .dark .cmp-diff > th { background-color: rgb(255 255 255 / .07); }
    [data-cmp-table].diff-only tr[data-diff="0"] { display: none; }
    [data-cmp-table].diff-only tbody.no-diff { display: none; }
    [data-cmp-table] .cmp-sticky { box-shadow: inset -1px 0 0 var(--color-slate-200); }
    [dir=rtl] [data-cmp-table] .cmp-sticky { box-shadow: inset 1px 0 0 var(--color-slate-200); }
    .dark [data-cmp-table] .cmp-sticky { box-shadow: inset -1px 0 0 var(--color-slate-800); }
    .dark[dir=rtl] [data-cmp-table] .cmp-sticky, [dir=rtl].dark [data-cmp-table] .cmp-sticky { box-shadow: inset 1px 0 0 var(--color-slate-800); }
</style>
<script>
(() => {
    const IDS = @json($cols->pluck('pid')), BASE = @json(\App\Support\StoreDomain::route('store.compare', $store->slug));
    const go = (ids) => location.replace(ids.length ? BASE + '?ids=' + ids.join(',') : BASE);
    // بلا معرّفات في الرابط: ما في شريط المقارنة على الجهاز
    if (!IDS.length) { const mine = Compare.ids(); if (mine.length) go(mine); return; }
    // الرابط المشترك يصير مقارنة هذا الجهاز أيضًا
    Compare.adopt(@json($cols->map(fn ($t) => ['pid' => $t['pid'], 'name' => $t['name'], 'img' => $t['img']])->values()), @json($cols->first()['cmp'] ?? null));
    const table = document.querySelector('[data-cmp-table]'), box = document.querySelector('[data-cmp-diff]');
    table.querySelectorAll('tbody[data-cmp-section]').forEach(b => b.classList.toggle('no-diff', !b.querySelector('tr[data-diff="1"]')));
    const diff = () => {
        table.classList.toggle('diff-only', box.checked);
        document.querySelector('[data-cmp-nodiff]').classList.toggle('hidden', !(box.checked && !table.querySelector('tr[data-diff="1"]')));
    };
    box.addEventListener('change', diff); diff();
    document.addEventListener('click', async e => {
        const rm = e.target.closest('[data-cmp-remove]');
        if (rm) { Compare.remove(rm.dataset.cmpRemove); go(IDS.filter(x => x !== rm.dataset.cmpRemove)); return; }
        if (e.target.closest('[data-cmp-clear-page]')) { Compare.clear(); go([]); return; }
        const sh = e.target.closest('[data-cmp-share]');
        if (sh) {
            const url = sh.dataset.cmpShare;
            if (navigator.share && matchMedia('(pointer: coarse)').matches) { try { await navigator.share({title: document.title, url}); } catch {} return; }
            try { await navigator.clipboard.writeText(url); Cart.toast(__('نُسخ رابط المقارنة')); } catch { prompt(__('رابط المقارنة'), url); }
        }
    });
})();
</script>
@endpush
