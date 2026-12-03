{{-- «العلامات التجارية التي نبيعها» (TAS-2962): شريط متحرك أو شبكة، وكل علامة تفتح منتجاتها. $mkBrands و$mkSet من المضيف --}}
@php
    $mkTitle = app()->isLocale('en') && $mkSet['title_en'] ? $mkSet['title_en'] : ($mkSet['title'] ?: __('العلامات التجارية التي نبيعها'));
    $mkTile = 'group flex h-16 min-w-28 items-center justify-center rounded-xl border border-slate-200 bg-white px-4 transition hover:border-slate-400 dark:border-slate-700 dark:bg-slate-900 dark:hover:border-slate-500';
@endphp
<section class="{{ $mkClass ?? '' }}" data-store-brands-section data-layout="{{ $mkSet['layout'] }}" aria-label="{{ $mkTitle }}">
    <h2 class="store-h {{ $mkHead ?? 'text-xl' }} font-bold">{{ $mkTitle }}</h2>
    <ul @class(['mt-4', 'grid grid-cols-3 gap-3 sm:grid-cols-4 lg:grid-cols-6' => $mkSet['layout'] === 'grid', 'flex gap-3 overflow-x-auto pb-2 [scrollbar-width:thin] snap-x' => $mkSet['layout'] === 'strip'])>
        @foreach ($mkBrands as $br)
            <li class="snap-start {{ $mkSet['layout'] === 'strip' ? 'shrink-0' : '' }}">
                <a href="{{ \App\Support\StoreDomain::route('store.products', [$store->slug, 'brand' => [$br->name]]) }}" class="{{ $mkTile }}" title="{{ $br->label() }}" data-brand-link="{{ $br->id }}">
                    @if ($br->logo)
                        <img src="{{ \App\Support\StoreMarks::url($store, $br->logo) }}" alt="{{ $br->label() }}" class="max-h-10 max-w-28 object-contain opacity-80 transition group-hover:opacity-100 dark:brightness-110" loading="lazy">
                    @else
                        <span class="text-sm font-bold">{{ $br->label() }}</span>
                    @endif
                </a>
            </li>
        @endforeach
    </ul>
</section>
