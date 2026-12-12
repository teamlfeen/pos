@extends('store.layout')
@section('title', __('مشترياتي الرقمية').' — '.$store->title())

@section('content')
    <x-store.account :store="$store" :customer="$customer" active="digital" :title="__('مشترياتي الرقمية')" :subtitle="__('الرموز والتراخيص والملفات التي اشتريتها، في مكان واحد.')" :has-digital="true">
    @if ($deliveries->isEmpty())
        <div class="card py-12 text-center">
            <div class="text-lg font-bold">{{ __('لا توجد مشتريات رقمية بعد') }}</div>
            <a href="{{ \App\Support\StoreDomain::route('store.products', $store->slug) }}" class="btn btn-primary mt-5">{{ __('تسوّق الآن') }}</a>
        </div>
    @else
        <div>
            @include('digital._items', ['rows' => $deliveries, 'inline' => false])
            <div class="mt-6">{{ $deliveries->links() }}</div>
        </div>
    @endif
    </x-store.account>
@endsection
