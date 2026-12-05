{{-- رمز صفحات كلمة المرور: شعار المنشأة (أو أول حرف من علامتها) على نطاقها الخاص، وإلا رمز المنصة --}}
@php $store = \App\Support\StoreDomain::current(); @endphp
@if ($store && $store->logoUrl())
    <img src="{{ $store->logoUrl() }}" alt="{{ $store->brandLabel() }}" class="logo-img {{ $store->logoMono() ? 'logo-mono' : '' }} mx-auto mb-3 h-16 max-w-48 object-contain">
@elseif ($store)
    <span class="mx-auto mb-3 grid size-14 place-items-center rounded-2xl bg-brand-600 text-2xl font-bold text-on-brand" aria-hidden="true">{{ mb_substr($store->brandLabel(), 0, 1) }}</span>
@else
    <x-brand-mark class="mx-auto mb-3 grid size-14 place-items-center rounded-2xl bg-brand-600 text-2xl font-bold text-on-brand" />
@endif
