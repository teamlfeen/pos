@extends('store.layout')
@section('title', __('مشترياتي الرقمية').' — '.$store->title())

@section('content')
    <div class="mb-5 flex flex-wrap items-end justify-between gap-3">
        <div>
            <h1 class="text-2xl font-bold">{{ __('مشترياتي الرقمية') }}</h1>
            <p class="mt-1 text-sm text-slate-500">{{ __('الرموز والتراخيص والملفات التي اشتريتها، في مكان واحد.') }}</p>
        </div>
        <a href="{{ \App\Support\StoreDomain::route('store.orders', $store->slug) }}" class="btn btn-ghost text-sm">{{ __('طلباتي') }}</a>
    </div>
    @if ($deliveries->isEmpty())
        <div class="card py-12 text-center">
            <div class="text-lg font-bold">{{ __('لا توجد مشتريات رقمية بعد') }}</div>
            <a href="{{ \App\Support\StoreDomain::route('store.products', $store->slug) }}" class="btn btn-primary mt-5">{{ __('تسوّق الآن') }}</a>
        </div>
    @else
        <div class="mx-auto max-w-2xl">
            @include('digital._items', ['rows' => $deliveries, 'inline' => false])
            <div class="mt-6">{{ $deliveries->links() }}</div>
        </div>
    @endif
@endsection
