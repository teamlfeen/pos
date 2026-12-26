{{-- مكتبة المنتجات الجاهزة في صفحة مستقلة (TAS-2978، وطلب حسن 21/12 #28): مكتبة واحدة للنشاط (TAS-3697) تُختار أو تُغيَّر هنا،
     وتُتصفح أصنافها أو يُبحث فيها، ويُضاف أي صنف بسعره المقترح أو بسعر التاجر. ما عند التاجر بالاسم نفسه لا يظهر --}}
@php $count = fn ($n) => trans_choice('{1} صنف واحد|{2} صنفان|[3,10] :count أصناف|[11,*] :count صنفًا', $n, ['count' => $n]); @endphp
<x-layouts.app :title="__('مكتبة المنتجات')">
    <x-slot:subtitle>{{ __('أصناف جاهزة بأسمائها وتصنيفاتها وأحجامها وأسعار مقترحة من السوق. اختر مكتبة نشاطك، ثم أضف منها ما تبيعه.') }}</x-slot:subtitle>
    <x-slot:actions><a href="{{ route('products') }}" class="btn btn-ghost">{{ __('الأصناف والمخزون') }}</a></x-slot:actions>

    <section class="card" data-library-card>
        <div class="flex flex-wrap items-start gap-4">
            <span class="grid size-11 shrink-0 place-items-center rounded-xl bg-slate-100 dark:bg-slate-800"><svg class="size-6" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M4 19.5V5a2 2 0 012-2h3v18H6a2 2 0 01-2-1.5zM9 3h4v18H9zM14.5 4.2l3.8-1 3.6 16.6-3.8 1z"/></svg></span>
            <div class="min-w-0 flex-1 basis-60">
                <h2 class="font-bold">{{ $chosen ? __('مكتبتك: :name', ['name' => $chosen->label()]) : __('اختر مكتبة نشاطك') }}</h2>
                <p class="mt-0.5 text-sm text-slate-500">{{ $chosen ? \App\Platform\PosControls::words(__('ابحث هنا أو في نقطة البيع عن أي منتج فيها ليُضاف إلى أصنافك فورًا. الأصناف التي أضفتها تبقى عندك لو غيّرت المكتبة.'), __('ابحث هنا عن أي منتج فيها ليُضاف إلى أصنافك فورًا. الأصناف التي أضفتها تبقى عندك لو غيّرت المكتبة.')) : __('مكتبة واحدة لكل منشأة، والمقترحة لنشاطك أولًا.') }}</p>
            </div>
        </div>
        <div class="mt-4 flex flex-wrap gap-2">
            @forelse ($chosen ? $libraries : $libraries->sortByDesc('suggested') as $lib)
                <form method="POST" action="{{ route('products.library.toggle', $lib) }}" @class(['flex items-center gap-2 rounded-full border py-1 pe-1 ps-3 text-sm', 'border-slate-900 dark:border-white' => $lib->enabled, 'border-slate-200 dark:border-slate-700' => ! $lib->enabled])>
                    @csrf <input type="hidden" name="on" value="{{ $lib->enabled ? 0 : 1 }}">
                    <span>{{ $lib->label() }} <span class="text-xs text-slate-500">({{ $count($lib->items_count) }})</span>@if ($lib->suggested && ! $lib->enabled) <span class="text-xs font-semibold">· {{ __('مقترحة لنشاطك') }}</span>@endif</span>
                    <button @class(['btn !rounded-full !px-3 !py-1 text-xs', 'btn-primary' => ! $lib->enabled, 'btn-ghost' => $lib->enabled])>{{ $lib->enabled ? __('مفعّلة · إيقاف') : ($chosen ? __('تغيير إليها') : __('اختيار')) }}</button>
                </form>
            @empty
                <p class="text-sm text-slate-500">{{ __('لا توجد مكتبات متاحة الآن.') }}</p>
            @endforelse
        </div>
    </section>

    @if ($chosen)
        <form method="GET" class="mt-4 flex gap-2" role="search">
            <label class="relative min-w-0 flex-1">
                <span class="sr-only">{{ __('ابحث في المكتبة') }}</span>
                <svg class="pointer-events-none absolute start-3 top-1/2 size-5 -translate-y-1/2 text-slate-400" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path stroke-linecap="round" d="M20 20l-3.5-3.5"/></svg>
                <input name="q" value="{{ $q }}" class="input !ps-10" placeholder="{{ __('ابحث بالاسم أو العلامة أو الباركود') }}" autocomplete="off">
            </label>
            <button class="btn btn-primary">{{ __('بحث') }}</button>
            @if ($q !== '')<a href="{{ route('products.library') }}" class="btn btn-ghost">{{ __('مسح') }}</a>@endif
        </form>

        <section class="card mt-4 !p-0" data-library-items>
            @if ($items->isEmpty())
                <div class="px-6 py-14 text-center">
                    <p class="font-semibold">{{ $q !== '' ? __('لا نتائج في المكتبة بهذه الكلمات') : __('أضفت كل أصناف هذه المكتبة') }}</p>
                    <p class="mt-1 text-sm text-slate-500">{{ $q !== '' ? __('جرّب اسمًا أقصر أو الباركود، أو أضف الصنف بنفسك من صفحة الأصناف.') : __('غيّر المكتبة أو أضف أصنافك الخاصة من صفحة الأصناف.') }}</p>
                </div>
            @else
                <div class="grid gap-3 p-4 md:grid-cols-2 2xl:grid-cols-3">
                    @foreach ($items as $item)
                        <form method="POST" action="{{ route('products.library.adopt', $item) }}" class="flex items-center gap-3 rounded-xl border border-slate-200 p-3 dark:border-slate-700" data-library-item>
                            @csrf
                            @if ($item->imageUrl())<img src="{{ $item->imageUrl() }}" alt="" loading="lazy" class="size-12 shrink-0 rounded-lg bg-white object-contain">@else<span class="grid size-12 shrink-0 place-items-center rounded-lg border border-dashed border-slate-300 font-bold text-slate-400 dark:border-slate-600" aria-hidden="true">{{ mb_substr($item->label(), 0, 1) }}</span>@endif
                            <div class="min-w-0 flex-1">
                                <div class="truncate font-medium">{{ $item->label() }}</div>
                                <div class="truncate text-xs text-slate-500">{!! collect([$item->brandLabel(), $item->sizeLabel(), $item->categoryLabel()])->filter()->map(fn ($v) => '<bdi>'.e($v).'</bdi>')->join(' · ') !!}@if ($item->barcode) · <bdi dir="ltr">{{ $item->barcode }}</bdi>@endif</div>
                            </div>
                            <label class="w-24 shrink-0"><span class="sr-only">{{ __('سعر البيع') }}</span><input name="price" type="number" step="0.01" min="0" @if ($item->price > 0) value="{{ app(\App\Services\ProductLibrary::class)->priceFor(auth()->user()->establishment, $item) }}" title="{{ __('السعر المقترح من السوق — عدّله قبل الإضافة إن شئت') }}" @else placeholder="{{ __('سعرك') }}" title="{{ __('لا سعر مقترح لهذا الصنف — اكتب سعر البيع') }}" @endif class="input !py-1.5 text-sm tabular-nums" dir="ltr"></label>
                            <button class="btn btn-primary shrink-0 !px-3 !py-1.5 text-sm">{{ __('إضافة') }}</button>
                        </form>
                    @endforeach
                </div>
                @if ($items instanceof \Illuminate\Contracts\Pagination\Paginator)<div class="border-t border-slate-200 px-5 py-3 empty:hidden dark:border-slate-800">{{ $items->links() }}</div>@endif
            @endif
        </section>
    @endif
</x-layouts.app>
