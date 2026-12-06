{{-- خدمات المنصة التي طلبها التاجر (TAS-3147) والمسوق الذي جاء عن طريقه (TAS-3168) --}}
<section class="card mt-4 overflow-x-auto p-0" id="service-orders" data-record-services="{{ $record['serviceOrders']->count() }}">
    <div class="flex flex-wrap items-center justify-between gap-2 px-5 pt-4">
        <h2 class="font-bold">{{ __('الخدمات المطلوبة') }}</h2>
        <a href="{{ route('admin.services.index') }}" class="text-sm underline">{{ __('كل طلبات الخدمات') }}</a>
    </div>
    <table class="table mt-2">
        <thead><tr><th>{{ __('التاريخ') }}</th><th>{{ __('الخدمة') }}</th><th>{{ __('الباقة') }}</th><th>{{ __('المبلغ') }}</th><th>{{ __('الحالة') }}</th><th>{{ __('الاسترداد') }}</th></tr></thead>
        <tbody>
        @forelse ($record['serviceOrders'] as $o)
            <tr data-record-service="{{ $o->public_id }}">
                <td><bdi>{{ $o->created_at->timezone($tz)->format('Y-m-d') }}</bdi></td>
                <td>{{ $o->service?->label() ?? '—' }}</td>
                <td>{{ $o->package_name }}</td>
                <td class="whitespace-nowrap"><bdi>{{ number_format($o->price, 2) }}</bdi> <x-sar /></td>
                <td><span class="badge {{ \App\Models\ServiceOrder::STATUSES[$o->status][1] ?? '' }}">{{ __(\App\Models\ServiceOrder::STATUSES[$o->status][0] ?? $o->status) }}</span></td>
                <td>{{ $o->refund_status ? __(\App\Models\ServiceOrder::REFUNDS[$o->refund_status] ?? $o->refund_status) : '—' }}</td>
            </tr>
        @empty
            <x-empty-row cols="6">{{ __('لم يطلب التاجر خدمات.') }}</x-empty-row>
        @endforelse
        </tbody>
    </table>
</section>

<section class="card mt-4" id="store-marketer" data-record-marketer="{{ $record['marketer']?->code ?? '' }}">
    <h2 class="font-bold">{{ __('المسوق') }}</h2>
    @if ($mk = $record['marketer'])
        <p class="mt-2 text-sm"><a href="{{ route('admin.marketers.show', $mk) }}" class="font-medium underline">{{ $mk->name }}</a> · <bdi dir="ltr">{{ $mk->code }}</bdi>@if ($store->marketer_at) · {{ __('منذ') }} <bdi>{{ $store->marketer_at->timezone($tz)->format('Y-m-d') }}</bdi>@endif</p>
    @else
        <p class="mt-2 text-sm text-slate-500">{{ __('سجّل التاجر مباشرة، لا عن طريق مسوق.') }}</p>
    @endif
</section>
