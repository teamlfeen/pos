@extends('store.layout')
@section('title', __('مواقع الفروع').' — '.$store->title())

@section('content')
    <nav class="mb-3 text-xs text-slate-500" aria-label="{{ __('مسار التنقل') }}"><a href="{{ $store->url() }}" class="hover:underline">{{ __('الرئيسية') }}</a> / <span>{{ __('مواقع الفروع') }}</span></nav>
    {{-- العرض (TAS-2917): بلا مفتاح خرائط تظهر القائمة فقط، ومع «خريطة وقائمة» يبدّل العميل بين العرضين --}}
    @include('partials.branch-directory', [
        'heading' => __('مواقع الفروع'), 'badge' => __('الفرع الرئيسي للمتجر'), 'view' => $store->designed()['branches_page']['view'],
        'logo' => $est->logoUrl(), 'title' => $store->title(), 'brand' => filled($est->brand_name) ? $est->displayBrand() : null,
    ])
@endsection
