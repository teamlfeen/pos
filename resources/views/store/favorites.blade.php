@extends('store.layout')
@section('title', __('المفضلة').' — '.$store->title())

@section('content')
    @if ($customer)
        <x-store.account :store="$store" :customer="$customer" active="favorites" :title="__('المفضلة')" :subtitle="__('بالأسعار الحالية والتوفر الآن')" :has-digital="$hasDigital">
            @include('store.favorites-grid')
        </x-store.account>
    @else
    <nav class="mb-3 text-xs text-slate-500" aria-label="{{ __('مسار التنقل') }}"><a href="{{ $store->url() }}" class="hover:underline">{{ __('الرئيسية') }}</a> / <span>{{ __('المفضلة') }}</span></nav>
    <div class="mb-5 flex flex-wrap items-end justify-between gap-3">
        <div>
            <h1 class="text-2xl font-bold">{{ __('المفضلة') }}</h1>
            <p class="mt-1 text-sm text-slate-500">{{ __('بالأسعار الحالية والتوفر الآن') }}</p>
        </div>
        @if (! $customer && $loginOn)
            <a href="{{ \App\Support\StoreDomain::route('store.login', [$store->slug, 'next' => 'favorites']) }}" class="btn btn-ghost text-sm" data-fav-login data-login>{{ __('سجّل الدخول لحفظها في حسابك') }}</a>
        @endif
    </div>

        @include('store.favorites-grid')
    @endif
@endsection

@push('scripts')
<script>
(() => {
    const GUEST = {{ Illuminate\Support\Js::from($guestIds) }}, OUT_KEY = 'store.favout.' + @json($store->slug);
    // الزائر: المفضلة على جهازه، فتُعرض بمعرّفاتها في الرابط
    if (GUEST !== null) {
        const mine = Fav.ids();
        if (mine.join(',') !== (new URL(location.href).searchParams.get('ids') || '')) {
            const u = new URL(location.href); mine.length ? u.searchParams.set('ids', mine.join(',')) : u.searchParams.delete('ids');
            location.replace(u); return;
        }
        // تنبيه العودة للتوفر على الجهاز: ما رآه نافدًا ثم توفر
        let seen = []; try { seen = JSON.parse(localStorage.getItem(OUT_KEY) || '[]'); } catch {}
        document.querySelectorAll('[data-fav-item]').forEach(el => {
            const pid = el.dataset.favItem, out = el.dataset.out === '1';
            if (!out && seen.includes(pid)) { const b = el.querySelector('[data-restocked]'); b.dataset.restocked = '1'; b.classList.replace('hidden', 'flex'); seen = seen.filter(x => x !== pid); }
            if (out && !seen.includes(pid)) seen.push(pid);
        });
        localStorage.setItem(OUT_KEY, JSON.stringify(seen));
    }
    // الإزالة: يختفي الصنف من الصفحة، ويُحدَّث رابط الزائر
    document.addEventListener('fav:change', e => {
        const ids = e.detail;
        document.querySelectorAll('[data-fav-item]').forEach(el => ids.includes(el.dataset.favItem) || el.remove());
        document.querySelector('[data-fav-empty]').classList.toggle('hidden', !!document.querySelector('[data-fav-item]'));
        if (GUEST !== null) { const u = new URL(location.href); ids.length ? u.searchParams.set('ids', ids.join(',')) : u.searchParams.delete('ids'); history.replaceState(null, '', u); }
    });
})();
</script>
@endpush
