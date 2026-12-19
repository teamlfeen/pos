{{-- تسوية التجار (TAS-3370، المرحلة 7): ما لم يُسوَّ لكل تاجر، والكشوف بحالتها --}}
@php $money = fn ($v) => number_format((float) $v, 2); $tz = config('app.display_timezone'); @endphp
<x-layouts.app :title="__('تسوية التجار')">
    @include('courier._nav')

    <div class="card mb-4 !p-0">
        <div class="border-b border-slate-200 px-5 py-3 font-bold dark:border-slate-800">{{ __('لم يُسوَّ بعد') }} <span class="tab-count">{{ $pending->count() }}</span></div>
        <div class="overflow-x-auto">
            <table class="table">
                <thead><tr><th>{{ __('التاجر') }}</th><th>{{ __('الشحنات المنتهية') }}</th><th>{{ __('المحصَّل له') }}</th><th>{{ __('رسوم الشحن') }}</th><th>{{ __('الصافي') }}</th><th></th></tr></thead>
                <tbody>
                    @forelse ($pending as $p)
                        <tr>
                            <td class="font-semibold">{{ $p->party?->name ?? '—' }}</td>
                            <td class="tabular-nums">{{ $p->count }}</td>
                            <td class="tabular-nums">{{ $money($p->collected) }} {{ $cur }}</td>
                            <td class="tabular-nums">{{ $money($p->fees) }} {{ $cur }}</td>
                            <td class="tabular-nums font-semibold"><bdi dir="ltr">{{ $money($p->net) }}</bdi> {{ $cur }} <span class="text-xs font-normal text-slate-500">{{ $p->net >= 0 ? __('له') : __('عليه') }}</span></td>
                            <td class="text-end"><form method="POST" action="{{ route('courier.remittances.store') }}">@csrf<input type="hidden" name="party_id" value="{{ $p->party_id }}"><button class="btn btn-ghost !py-1.5">{{ __('إنشاء كشف') }}</button></form></td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="py-10 text-center text-sm text-slate-500">{{ __('لا شحنات منتهية غير مسوّاة. تظهر هنا شحنات التجار بعد تسليمها أو إرجاعها.') }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <p class="border-t border-slate-200 px-5 py-3 text-xs text-slate-500 dark:border-slate-800">{{ __('الصافي = المحصَّل عند التسليم ناقص رسوم الشحن على المرسِل. الموجب يُدفع للتاجر، والسالب يحصَّل منه.') }}</p>
    </div>

    <div class="card !p-0">
        <div class="border-b border-slate-200 px-5 py-3 font-bold dark:border-slate-800">{{ __('الكشوف') }}</div>
        <div class="overflow-x-auto">
            <table class="table">
                <thead><tr><th>{{ __('الكشف') }}</th><th>{{ __('التاجر') }}</th><th>{{ __('الفترة') }}</th><th>{{ __('الشحنات') }}</th><th>{{ __('الصافي') }}</th><th>{{ __('الحالة') }}</th></tr></thead>
                <tbody>
                    @forelse ($remittances as $r)
                        <tr>
                            <td><a class="font-semibold underline" href="{{ route('courier.remittances.show', $r) }}" dir="ltr">{{ $r->number }}</a></td>
                            <td>{{ $r->party?->name }}</td>
                            <td class="tabular-nums" dir="ltr">{{ $r->period_from?->format('Y-m-d') }} – {{ $r->period_to?->format('Y-m-d') }}</td>
                            <td class="tabular-nums">{{ $r->shipments_count }}</td>
                            <td class="tabular-nums"><bdi dir="ltr">{{ $money($r->net) }}</bdi> {{ $cur }}</td>
                            <td><span @class(['badge', 'badge-good' => $r->status === 'paid'])>{{ $r->statusLabel() }}</span>@if ($r->paid_at) <span class="text-xs text-slate-500" dir="ltr">{{ $r->paid_at->timezone($tz)->format('Y-m-d') }}</span>@endif</td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="py-10 text-center text-sm text-slate-500">{{ __('لا كشوف بعد.') }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
    <div class="mt-4">{{ $remittances->links() }}</div>
</x-layouts.app>
