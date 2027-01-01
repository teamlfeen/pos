@extends('store.layout')
@section('title', __('سياسات المتجر').' — '.$store->title())

@section('content')
    {{-- سياسات المتجر (TAS-2769): المرتجع والاستبدال من سياسة المنشأة، والباقي كما كتبه التاجر --}}
    <div class="mx-auto max-w-3xl">
        <h1 class="mb-5 text-2xl font-bold">{{ __('سياسات المتجر') }}</h1>
        <div class="space-y-4">
            @include('store.policies-body')
        </div>
    </div>
@endsection
