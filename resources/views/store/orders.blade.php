@extends('store.layout')
@php $f = fn ($v) => number_format((float) $v, 2); @endphp
@section('title', __('طلباتي').' — '.$store->title())

@section('content')
    <div class="mb-5 flex flex-wrap items-end justify-between gap-3">
        <div>
            <h1 class="text-2xl font-bold">{{ __('طلباتي') }}</h1>
            <p class="mt-1 text-sm text-slate-500">{{ $customer->name }} · <span dir="ltr">{{ $customer->phone }}</span></p>
        </div>
        <form method="post" action="{{ \App\Support\StoreDomain::route('store.logout', $store->slug) }}">@csrf<button class="btn btn-ghost text-sm">{{ __('تسجيل الخروج') }}</button></form>
    </div>

    {{-- بياناتي: الاسم والبريد، والجوال ثابت لأنه هوية الدخول --}}
    <details id="profile" class="card group mb-5" @if ($errors->any()) open @endif>
        <summary class="flex cursor-pointer list-none items-center justify-between font-bold [&::-webkit-details-marker]:hidden">{{ __('بياناتي') }} <svg class="h-4 w-4 text-slate-400 transition group-open:rotate-180" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="m6 9 6 6 6-6"/></svg></summary>
        <form method="post" action="{{ \App\Support\StoreDomain::route('store.profile', $store->slug) }}" class="mt-4 grid gap-4 sm:grid-cols-3">@csrf
            <div><label class="label" for="pf-name">{{ __('الاسم') }}</label><input id="pf-name" name="name" class="input" required minlength="2" maxlength="120" value="{{ old('name', $customer->name) }}">@error('name')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror</div>
            <div><label class="label" for="pf-email">{{ __('البريد الإلكتروني') }} <span class="font-normal text-slate-400">({{ __('اختياري') }})</span></label><input id="pf-email" name="email" type="email" class="input" dir="ltr" maxlength="190" value="{{ old('email', $customer->email) }}">@error('email')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror</div>
            <div><label class="label" for="pf-phone">{{ __('رقم الجوال') }}</label><input id="pf-phone" class="input bg-slate-50 dark:bg-slate-800" dir="ltr" value="{{ $customer->phone }}" disabled></div>
            <div class="sm:col-span-3"><button class="btn btn-primary">{{ __('حفظ البيانات') }}</button></div>
        </form>
    </details>

    @if ($orders->isEmpty())
        <div class="card py-12 text-center">
            <div class="text-lg font-bold">{{ __('لا توجد طلبات بعد') }}</div>
            <a href="{{ \App\Support\StoreDomain::route('store.products', $store->slug) }}" class="btn btn-primary mt-5">{{ __('تسوّق الآن') }}</a>
        </div>
    @else
        <div class="space-y-3" data-orders>
            @foreach ($orders as $o)
                @php $open = ! in_array($o->status, ['completed', 'cancelled'], true); @endphp
                <a href="{{ \App\Support\StoreDomain::route('store.track', $o->public_token) }}" class="flex flex-wrap items-center gap-4 rounded-2xl border border-slate-200 bg-white p-4 transition hover:shadow-md dark:border-slate-800 dark:bg-slate-900" data-order="{{ $o->number }}">
                    <div class="min-w-0 flex-1">
                        <div class="flex flex-wrap items-center gap-2"><span class="font-bold" dir="ltr">{{ $o->number }}</span>
                            <span class="rounded-full px-2.5 py-0.5 text-xs font-medium {{ $o->status === 'cancelled' ? 'bg-slate-100 text-slate-500 dark:bg-slate-800' : ($open ? 'bg-brand-600 text-on-brand' : 'bg-slate-900 text-white dark:bg-white dark:text-slate-900') }}">{{ isset(\App\Models\OnlineOrder::STATUSES[$o->status]) ? __(\App\Models\OnlineOrder::STATUSES[$o->status]) : $o->status }}</span>
                        </div>
                        <div class="mt-1 text-sm text-slate-500">{{ $o->created_at->format('Y-m-d H:i') }} · {{ $o->items_count }} {{ app()->getLocale() === 'en' ? ($o->items_count === 1 ? 'item' : 'items') : ($o->items_count > 2 && $o->items_count < 11 ? 'منتجات' : 'منتج') }} · {{ $o->fulfilment === 'delivery' ? __('توصيل') : __('استلام من الفرع') }}@if ($o->store && $o->store->id !== $store->id) · {{ $o->store->name }}@endif</div>
                    </div>
                    <div class="text-end"><div class="text-lg font-bold tabular-nums">{{ $f($o->total) }} <span class="text-xs font-normal text-slate-500">{{ $cur }}</span></div><div class="text-xs font-medium underline">{{ $open ? __('تتبع الطلب') : __('التفاصيل') }}</div></div>
                </a>
            @endforeach
        </div>
        <div class="mt-6">{{ $orders->links() }}</div>
    @endif
@endsection
