@php
    use App\Http\Controllers\SerialNumberController;
    use App\Reports\Stock\StockMovements;
    $tz = config('app.display_timezone');
    $tones = ['in_stock' => 'badge-good', 'in_transit' => 'badge-warn', 'sold' => 'badge', 'supplier_return' => 'badge-bad', 'removed' => 'badge-bad'];
    $warrantyEnds = $saleItem?->warranty_ends_on;
@endphp
<x-layouts.app :title="__('القطعة :serial', ['serial' => $sn->serial])">
    <div class="mb-4 flex flex-wrap items-center justify-between gap-2">
        <a href="{{ route('serials.index') }}" class="text-sm text-slate-500 hover:text-brand-600">→ {{ __('الأرقام التسلسلية') }}</a>
        <form method="GET" action="{{ route('serials.index') }}" class="flex w-full gap-2 sm:w-80"><input name="q" class="input min-w-0 flex-1 !py-1.5 font-mono placeholder:font-sans" dir="ltr" placeholder="{{ __('رقم آخر…') }}" aria-label="{{ __('بحث برقم آخر') }}"><input type="hidden" name="status" value="all"><button class="btn btn-ghost !py-1.5">{{ __('بحث') }}</button></form>
    </div>

    <div class="grid gap-4 lg:grid-cols-3">
        <div class="card space-y-4 lg:col-span-1">
            <div>
                <div class="text-xs text-slate-500">{{ App\Models\SerialNumber::validImei($sn->serial) ? 'IMEI' : __('الرقم التسلسلي') }}</div>
                <div class="mt-1 break-all font-mono text-2xl font-bold" dir="ltr">{{ $sn->serial }}</div>
                <span class="badge {{ $tones[$sn->status] ?? '' }} mt-2">{{ __($sn->statusLabel()) }}</span>
            </div>
            <dl class="grid grid-cols-[auto_1fr] gap-x-4 gap-y-2 text-sm">
                <dt class="text-slate-500">{{ __('الصنف') }}</dt><dd class="font-medium">{{ $sn->product->name }} <span class="text-xs text-slate-500" dir="ltr">#{{ $sn->product->sku }}</span></dd>
                <dt class="text-slate-500">{{ __('الموقع') }}</dt><dd>{{ $sn->location ? $sn->location->branch->name.' · '.$sn->location->name : '—' }}</dd>
                <dt class="text-slate-500">{{ __('التكلفة') }}</dt><dd class="tabular-nums">{{ number_format((float) $sn->cost, 2) }}</dd>
                <dt class="text-slate-500">{{ __('المورد') }}</dt><dd>{{ $sn->supplier?->name ?? '—' }}@if ($sn->purchase) · @can('purchase')<a href="{{ route('purchases.show', $sn->purchase) }}" class="text-brand-600 hover:underline" dir="ltr">{{ $sn->purchase->number }}</a>@else<bdi dir="ltr">{{ $sn->purchase->number }}</bdi>@endcan @endif</dd>
                <dt class="text-slate-500">{{ __('الاستلام') }}</dt><dd><bdi dir="ltr">{{ $sn->received_on?->format('Y-m-d') ?? '—' }}</bdi></dd>
                @if ($sn->status === 'sold')
                    <dt class="text-slate-500">{{ __('العميل') }}</dt><dd>@if ($sn->customer)<a href="{{ route('parties.show', $sn->customer) }}" class="text-brand-600 hover:underline">{{ $sn->customer->name }}</a>@else {{ __('عميل نقدي') }} @endif</dd>
                    <dt class="text-slate-500">{{ __('الفاتورة') }}</dt><dd>@if ($sn->invoice)<a href="{{ route('invoices.show', $sn->invoice) }}" class="text-brand-600 hover:underline" dir="ltr">{{ $sn->invoice->number }}</a> · <bdi dir="ltr">{{ $sn->sold_at?->timezone($tz)->format('Y-m-d H:i') }}</bdi>@endif</dd>
                    <dt class="text-slate-500">{{ __('الضمان') }}</dt>
                    <dd>@if ($warrantyEnds)
                        <span @class(['badge', 'badge-good' => $warrantyEnds->isFuture(), 'badge-bad' => ! $warrantyEnds->isFuture()])>{{ $warrantyEnds->isFuture() ? __('ساري حتى') : __('منتهي حتى') }}&nbsp;<bdi dir="ltr">{{ $warrantyEnds->format('Y-m-d') }}</bdi></span>
                        <div class="mt-1 text-xs text-slate-500">{{ $saleItem->warrantyText() }}</div>
                        @foreach ($saleItem->warrantyClaims as $claim)
                            <div class="mt-1 text-xs text-slate-500">{{ __('مطالبة :date: :issue — :resolution، :term', ['date' => $claim->claimed_on->format('Y-m-d'), 'issue' => $claim->issue, 'resolution' => $claim->resolutionLabel(), 'term' => $claim->termLabel()]) }}</div>
                        @endforeach
                    @else {{ __('بدون ضمان') }} @endif</dd>
                @endif
            </dl>
        </div>

        <div class="card overflow-x-auto lg:col-span-2">
            <h2 class="mb-3 font-bold">{{ __('سجل القطعة') }}</h2>
            <ol class="relative space-y-4 border-s border-slate-200 ps-5 dark:border-slate-700">
                @foreach ($moves as $m)
                    @php $mv = $m->movement; $link = SerialNumberController::sourceLink($mv?->source); @endphp
                    <li class="relative">
                        <span @class(['absolute -start-[1.65rem] top-1 h-3 w-3 rounded-full ring-4 ring-white dark:ring-slate-900', 'bg-emerald-500' => $m->direction > 0, 'bg-slate-400' => $m->direction < 0])></span>
                        <div class="flex flex-wrap items-baseline justify-between gap-x-3">
                            <div class="font-semibold">{{ __(StockMovements::REASONS[$mv?->reason] ?? (string) $mv?->reason) }} <span class="text-sm font-normal text-slate-500">{{ $m->direction > 0 ? __('دخول إلى') : __('خروج من') }} {{ $m->location ? $m->location->branch->code.' · '.$m->location->name : '' }}</span></div>
                            <bdi class="text-xs text-slate-500" dir="ltr">{{ $m->created_at->timezone($tz)->format('Y-m-d H:i') }}</bdi>
                        </div>
                        <div class="mt-0.5 text-sm text-slate-500">
                            @if ($link)@if ($link[1])<a href="{{ $link[1] }}" class="text-brand-600 hover:underline" dir="ltr">{{ $link[0] }}</a>@else <span dir="ltr">{{ $link[0] }}</span>@endif · @endif
                            {{ __('بعدها:') }} {{ __(App\Models\SerialNumber::STATUSES[$m->status] ?? $m->status) }}
                            @if ($mv?->source instanceof App\Models\Invoice && $mv->source->party) · {{ $mv->source->party->name }}@endif
                        </div>
                    </li>
                @endforeach
            </ol>
        </div>
    </div>
</x-layouts.app>
