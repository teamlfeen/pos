@extends('store.layout')
@section('title', __('مشترياتي الرقمية').' — '.$store->title())

@section('content')
    <x-store.account :store="$store" :customer="$customer" active="digital" :title="__('مشترياتي الرقمية')" :subtitle="__('الرموز والتراخيص والملفات التي اشتريتها، في مكان واحد.')" :has-digital="true">
    @if ($files->isNotEmpty())
        {{-- BUG-4238: ما سلّمه المتجر لطلباتك (الخدمات المنفّذة عن بُعد) --}}
        <section class="card mb-6" data-order-files>
            <h2 class="mb-3 font-bold">{{ __('ما سلّمه المتجر لطلباتك') }}</h2>
            <ul class="divide-y divide-slate-200 dark:divide-slate-800">
                @foreach ($files as $d)
                    <li class="flex flex-wrap items-center gap-3 py-2">
                        <div class="min-w-0 flex-1">
                            <div class="break-words font-medium"><bdi>{{ $d->name }}</bdi></div>
                            <div class="text-xs text-slate-500">@if ($d->order)<a class="underline" href="{{ \App\Support\StoreDomain::route('store.track', $d->order->public_token) }}">{{ __('الطلب :number', ['number' => $d->order->number]) }}</a>@endif @if ($d->item) · {{ $d->item->name }}@endif</div>
                        </div>
                        <a href="{{ $d->href() ?? \App\Support\StoreDomain::route('store.track', $d->order->public_token) }}" @if ($d->kind === 'link') target="_blank" rel="noopener nofollow" @endif class="btn btn-ghost !px-3 !py-1 text-sm">{{ $d->kind === 'file' ? __('تحميل') : ($d->kind === 'link' ? __('فتح الرابط') : __('عرض في صفحة الطلب')) }}</a>
                    </li>
                @endforeach
            </ul>
        </section>
    @endif
    @if ($deliveries->isEmpty() && $files->isEmpty())
        <div class="card py-12 text-center">
            <div class="text-lg font-bold">{{ __('لا توجد مشتريات رقمية بعد') }}</div>
            <a href="{{ \App\Support\StoreDomain::route('store.products', $store->slug) }}" class="btn btn-primary mt-5">{{ __('تسوّق الآن') }}</a>
        </div>
    @elseif ($deliveries->isNotEmpty())
        <div>
            @include('digital._items', ['rows' => $deliveries, 'inline' => false])
            <div class="mt-6">{{ $deliveries->links('pagination::tailwind') }}</div>
        </div>
    @endif
    </x-store.account>
@endsection
