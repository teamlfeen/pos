{{-- صفحة الفروع العامة (TAS-3204): بحث وتصفية بالمدينة فوق دليل الفروع المشترك مع المتجر (partials.branch-directory) --}}
@extends('branches-page.layout')
@section('title', __('فروع :name', ['name' => $title]))

@section('content')
    @php
        $cities = collect($branches)->pluck('city')->filter()->unique()->sort()->values();
    @endphp
    @if ($branches === [])
        <div class="card mx-auto max-w-lg !p-8 text-center" data-empty>
            <h1 class="text-xl font-bold">{{ __('فروع :name', ['name' => $title]) }}</h1>
            <p class="mt-2 text-sm text-slate-500">{{ __('لا توجد فروع معروضة الآن.') }}</p>
        </div>
    @else
        @section('branch-tools')
        {{-- البحث بالاسم أو الحي، والمدينة حين تتعدد المدن --}}
        @if ($settings['filters'] && (count($branches) > 3 || $cities->count() > 1))
            <div class="mb-4 flex flex-wrap items-center gap-2" data-filters>
                <label class="relative min-w-0 flex-1 basis-60">
                    <span class="sr-only">{{ __('ابحث عن فرع') }}</span>
                    <svg class="pointer-events-none absolute start-3 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/></svg>
                    <input type="search" class="input !ps-9" placeholder="{{ __('ابحث باسم الفرع أو الحي…') }}" autocomplete="off" data-branch-q>
                </label>
                @if ($cities->count() > 1)
                    <div class="flex flex-wrap gap-1.5" role="group" aria-label="{{ __('المدينة') }}" data-cities>
                        <button type="button" class="rounded-full border border-slate-200 px-3 py-1.5 text-sm aria-pressed:border-slate-900 aria-pressed:bg-slate-900 aria-pressed:text-white dark:border-slate-700 dark:aria-pressed:border-white dark:aria-pressed:bg-white dark:aria-pressed:text-slate-900" data-city="" aria-pressed="true">{{ __('كل المدن') }}</button>
                        @foreach ($cities as $c)
                            <button type="button" class="rounded-full border border-slate-200 px-3 py-1.5 text-sm aria-pressed:border-slate-900 aria-pressed:bg-slate-900 aria-pressed:text-white dark:border-slate-700 dark:aria-pressed:border-white dark:aria-pressed:bg-white dark:aria-pressed:text-slate-900" data-city="{{ $c }}" aria-pressed="false">{{ $c }}</button>
                        @endforeach
                    </div>
                @endif
                <p class="hidden w-full text-sm text-slate-500" data-no-match>{{ __('لا يوجد فرع يطابق البحث.') }}</p>
            </div>
        @endif
        @endsection
        @include('partials.branch-directory', [
            'heading' => (app()->isLocale('en') ? $settings['heading_en'] : null) ?? $settings['heading'] ?? __('فروعنا'),
            'view' => $settings['view'], 'brand' => $title, 'details' => fn (array $b) => $b['url'],
            // شكل العلامة ونمط الخريطة ورمز QR من إعدادات الصفحة (TAS-3217)
            'pin' => $settings['pin'], 'mapType' => $settings['map_type'],
            'qr' => $settings['qr'] ? ['img' => route('branches-page.qr', $est->branches_slug), 'download' => route('branches-page.qr', [$est->branches_slug, 'download' => 1]), 'poster' => route('branches-page.poster', $est->branches_slug)] : null,
        ])
        @if ($store)
            <a href="{{ $store->url() }}" class="btn btn-primary mt-6 w-full sm:hidden">{{ __('تسوّق أونلاين') }}</a>
        @endif
    @endif
@endsection

@if ($branches !== [])
@push('scripts')
<script>
(() => {
    const CITY = @json(collect($branches)->mapWithKeys(fn ($b) => [$b['id'] => $b['city']]));
    const q = document.querySelector('[data-branch-q]'), cities = document.querySelector('[data-cities]'), none = document.querySelector('[data-no-match]');
    if (!q) return;
    let city = '';
    const norm = s => String(s || '').toLowerCase().replace(/[أإآ]/g, 'ا').replace(/ة/g, 'ه').replace(/ى/g, 'ي').trim();
    function apply() {
        const term = norm(q.value);
        const ids = [];
        document.querySelectorAll('[data-branch-list] [data-branch]').forEach(li => {
            const ok = (!city || CITY[li.dataset.branch] === city) && (!term || norm(li.textContent).includes(term));
            li.hidden = !ok; if (ok) ids.push(+li.dataset.branch);
        });
        none.classList.toggle('hidden', ids.length > 0);
        // الخريطة تعرض الفروع المطابقة فقط (partials.branch-directory)
        document.dispatchEvent(new CustomEvent('branches:filter', {detail: {ids}}));
    }
    q.addEventListener('input', apply);
    cities?.addEventListener('click', e => {
        const b = e.target.closest('[data-city]'); if (!b) return;
        city = b.dataset.city;
        cities.querySelectorAll('[data-city]').forEach(x => x.setAttribute('aria-pressed', x === b ? 'true' : 'false'));
        apply();
    });
})();
</script>
@endpush
@endif
