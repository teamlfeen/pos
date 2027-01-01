@extends('store.layout')
@section('title', __('تسجيل الدخول').' — '.$store->title())

@section('content')
    <div class="mx-auto max-w-md">
        <div class="card !p-6 sm:!p-8" id="loginCard">
            @if (! $enabled)
                <h1 class="text-2xl font-bold">{{ __('تسجيل الدخول') }}</h1>
                <div class="mt-5 rounded-xl bg-slate-100 p-4 text-sm dark:bg-slate-800">{{ __('الدخول برقم الجوال غير متاح الآن. يمكنك إتمام الطلب باسمك ورقم جوالك.') }}</div>
                <a href="{{ \App\Support\StoreDomain::route('store.checkout', $store->slug) }}" class="btn btn-primary mt-4 w-full">{{ __('متابعة') }}</a>
            @else
                @include('store.login-card')
            @endif
        </div>
    </div>
@endsection
