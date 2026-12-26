{{-- سياسات المتجر في نافذة (data-legal-peek): شروط المتجر التي يوافق عليها العميل عند إتمام الطلب (طلب حسن 03/12) --}}
<x-peek :title="__('الشروط والأحكام')" :subtitle="__('سياسات :store', ['store' => $store->title()])">
    <div class="space-y-4">
        @include('store.policies-body')
    </div>
    <x-slot:actions>
        <a href="{{ \App\Support\StoreDomain::route('store.policies', $store->slug) }}" target="_blank" rel="noopener" data-newtab class="btn btn-ghost">{{ __('فتح في صفحة مستقلة') }}</a>
        <button type="button" class="btn btn-primary" data-peek-close>{{ __('إغلاق') }}</button>
    </x-slot:actions>
</x-peek>
