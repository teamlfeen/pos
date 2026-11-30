@extends('store.layout')
@php $f = fn ($v) => number_format((float) $v, 2); @endphp
@section('title', 'طلباتي — '.$store->title())

@section('content')
    <div class="mb-5 flex flex-wrap items-end justify-between gap-3">
        <div>
            <h1 class="text-2xl font-bold">طلباتي</h1>
            <p class="mt-1 text-sm text-slate-500">{{ $customer->name }} · <span dir="ltr">{{ $customer->phone }}</span></p>
        </div>
        <form method="post" action="{{ \App\Support\StoreDomain::route('store.logout', $store->slug) }}">@csrf<button class="btn btn-ghost text-sm">تسجيل الخروج</button></form>
    </div>

    @if ($orders->isEmpty())
        <div class="card py-12 text-center">
            <div class="text-lg font-bold">لا توجد طلبات بعد</div>
            <a href="{{ \App\Support\StoreDomain::route('store.products', $store->slug) }}" class="btn btn-primary mt-5">تسوّق الآن</a>
        </div>
    @else
        <div class="space-y-3" data-orders>
            @foreach ($orders as $o)
                @php $open = ! in_array($o->status, ['completed', 'cancelled'], true); @endphp
                <a href="{{ \App\Support\StoreDomain::route('store.track', $o->public_token) }}" class="flex flex-wrap items-center gap-4 rounded-2xl border border-slate-200 bg-white p-4 transition hover:shadow-md dark:border-slate-800 dark:bg-slate-900" data-order="{{ $o->number }}">
                    <div class="min-w-0 flex-1">
                        <div class="flex flex-wrap items-center gap-2"><span class="font-bold" dir="ltr">{{ $o->number }}</span>
                            <span class="rounded-full px-2.5 py-0.5 text-xs font-medium {{ $o->status === 'cancelled' ? 'bg-slate-100 text-slate-500 dark:bg-slate-800' : ($open ? 'bg-brand-600 text-on-brand' : 'bg-slate-900 text-white dark:bg-white dark:text-slate-900') }}">{{ \App\Models\OnlineOrder::STATUSES[$o->status] ?? $o->status }}</span>
                        </div>
                        <div class="mt-1 text-sm text-slate-500">{{ $o->created_at->format('Y-m-d H:i') }} · {{ $o->items_count }} {{ $o->items_count > 2 && $o->items_count < 11 ? 'منتجات' : 'منتج' }} · {{ $o->fulfilment === 'delivery' ? 'توصيل' : 'استلام من الفرع' }}@if ($o->store && $o->store->id !== $store->id) · {{ $o->store->name }}@endif</div>
                    </div>
                    <div class="text-end"><div class="text-lg font-bold tabular-nums">{{ $f($o->total) }} <span class="text-xs font-normal text-slate-500">⃁</span></div><div class="text-xs font-medium underline">{{ $open ? 'تتبع الطلب' : 'التفاصيل' }}</div></div>
                </a>
            @endforeach
        </div>
        <div class="mt-6">{{ $orders->links() }}</div>
    @endif
@endsection
