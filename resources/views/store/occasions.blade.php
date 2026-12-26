{{-- شريط المناسبات الجارية في رئيسية محل الهدايا (TAS-2934): كل مناسبة تفتح منتجات قسمها، وتُقترح في بطاقة الإهداء --}}
<section data-section="occasions" aria-labelledby="occTitle">
    <h2 id="occTitle" class="mb-3 text-lg font-bold">{{ __('هدايا المناسبات') }}</h2>
    <div class="flex gap-3 overflow-x-auto pb-1">
        @foreach ($occasions as $o)
            <a href="{{ \App\Support\StoreDomain::route('store.occasion', [$store->slug, $o['key']]) }}" data-occasion="{{ $o['key'] }}"
               class="group relative flex min-w-[11rem] shrink-0 flex-col justify-between overflow-hidden rounded-2xl border border-slate-200 bg-white p-4 text-slate-900 transition hover:border-slate-900 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100 dark:hover:border-white">
                <span class="pointer-events-none absolute inset-0 opacity-25">@include('gifting._card-art', ['card' => $o['card'] ?? 'floral', 'mini' => true])</span>
                <b class="relative text-base">{{ \App\Support\Gifting::occasionName($o) }}</b>
                <span class="relative mt-6 text-xs text-slate-500 group-hover:underline">{{ __('تسوّق الهدايا') }} <span class="inline-block rtl:rotate-180" aria-hidden="true">→</span></span>
            </a>
        @endforeach
    </div>
</section>
