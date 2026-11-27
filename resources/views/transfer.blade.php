@php
    $tz = config('app.display_timezone');
    $tot = $t->totals();
    $q = fn ($v) => rtrim(rtrim(number_format((float) $v, 3, '.', ''), '0'), '.');
    $tone = ['sent' => 'badge-warn', 'received' => 'badge-good', 'cancelled' => 'badge-bad'][$t->status] ?? '';
@endphp
<x-layouts.app :title="'تحويل '.$t->number">
    <a href="{{ route('transfers.index') }}" class="mb-3 inline-block text-sm text-slate-500 hover:text-brand-600">→ تحويل المخزون</a>

    <div class="mb-4 flex flex-wrap items-center gap-2">
        <span class="badge {{ $tone }}">{{ $t->status === 'sent' ? 'بانتظار الاستلام' : \App\Models\StockTransfer::STATUSES[$t->status] }}</span>
        <div class="ms-auto flex gap-2">
            <a href="{{ route('transfers.voucher', [$t, 'issue']) }}" target="_blank" class="btn btn-ghost">طباعة سند الصرف</a>
            @if ($t->status === 'received')<a href="{{ route('transfers.voucher', [$t, 'receipt']) }}" target="_blank" class="btn btn-ghost">طباعة سند الاستلام</a>@endif
            @if ($canCancel)
                <form method="POST" action="{{ route('transfers.cancel', $t) }}" onsubmit="return confirm('إلغاء التحويل وإرجاع الكميات للمصدر؟')">@csrf<button class="btn btn-ghost text-rose-600">إلغاء التحويل</button></form>
            @endif
        </div>
    </div>

    <div class="mb-4 grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
        <div class="card !p-4">
            <div class="text-xs text-slate-500">من (سند صرف)</div>
            <div class="mt-1 font-bold">{{ $t->fromLocation->branch->name }} · {{ $t->fromLocation->name }}</div>
            <div class="mt-1 text-xs text-slate-500"><span dir="ltr">{{ $t->number }}</span> · {{ $t->created_at->timezone($tz)->format('Y-m-d H:i') }} · {{ $t->creator?->name }}</div>
        </div>
        <div class="card !p-4">
            <div class="text-xs text-slate-500">إلى (سند استلام)</div>
            <div class="mt-1 font-bold">{{ $t->toLocation->branch->name }} · {{ $t->toLocation->name }}</div>
            <div class="mt-1 text-xs text-slate-500">
                @if ($t->received_at)<span dir="ltr">{{ $t->receipt_number }}</span> · {{ $t->received_at->timezone($tz)->format('Y-m-d H:i') }} · {{ $t->receiver?->name }}
                @elseif ($t->cancelled_at) ألغي {{ $t->cancelled_at->timezone($tz)->format('Y-m-d H:i') }} · {{ $t->canceller?->name }}
                @else لم يُستلم بعد @endif
            </div>
        </div>
        <x-stat label="الكمية المرسلة" :value="$q($tot['sent'])" :hint="count($t->items).' صنف'" />
        <x-stat label="قيمة التحويل (بالتكلفة)" :value="$tot['value']" money :hint="$tot['shortage'] > 0 ? 'عجز '.$q($tot['shortage']).' وحدة' : null" :tone="$tot['shortage'] > 0 ? 'bad' : null" />
    </div>

    <form method="POST" action="{{ route('transfers.receive', $t) }}" class="card overflow-x-auto">
        @csrf
        <table class="table">
            <thead><tr><th>#</th><th>الرمز</th><th>الصنف</th><th>الوحدة</th><th class="text-end">المرسل</th><th class="text-end">المستلم</th><th class="text-end">العجز</th><th class="text-end">التكلفة</th><th class="text-end">القيمة</th></tr></thead>
            <tbody>
            @foreach ($t->items as $n => $i)
                @php $short = isset($i['received_quantity']) ? $i['quantity'] - $i['received_quantity'] : 0; @endphp
                <tr>
                    <td class="text-slate-500">{{ $n + 1 }}</td>
                    <td dir="ltr" class="text-start text-slate-500">{{ $i['sku'] ?? '' }}</td>
                    <td class="font-medium">{{ $i['name'] ?? ('#'.$i['product_id']) }}</td>
                    <td>{{ \App\Models\Product::unitLabel($i['unit'] ?? null) }}</td>
                    <td class="text-end tabular-nums">{{ $q($i['quantity']) }}</td>
                    <td class="text-end tabular-nums">
                        @if ($canReceive)
                            <input name="received[{{ $i['product_id'] }}]" type="number" step="any" min="0" max="{{ $i['quantity'] }}" value="{{ old('received.'.$i['product_id'], $q($i['quantity'])) }}" class="input !w-24 text-end" dir="ltr">
                        @else
                            {{ isset($i['received_quantity']) ? $q($i['received_quantity']) : '—' }}
                        @endif
                    </td>
                    <td @class(['text-end tabular-nums', 'font-semibold text-rose-600' => $short > 0])>{{ $short > 0 ? $q($short) : '—' }}</td>
                    <td class="text-end tabular-nums text-slate-500">{{ number_format((float) ($i['cost'] ?? 0), 2) }}</td>
                    <td class="text-end tabular-nums">{{ number_format((float) ($i['cost'] ?? 0) * $i['quantity'], 2) }}</td>
                </tr>
            @endforeach
            </tbody>
        </table>
        @if ($t->notes)<p class="mt-3 text-sm"><span class="text-slate-500">ملاحظات الإرسال:</span> {{ $t->notes }}</p>@endif
        @if ($t->receive_notes)<p class="mt-1 text-sm"><span class="text-slate-500">ملاحظات الاستلام:</span> {{ $t->receive_notes }}</p>@endif
        @if ($canReceive)
            <div class="mt-4 grid gap-3 border-t border-slate-200 pt-4 sm:grid-cols-[1fr_auto] dark:border-slate-800">
                <div><label class="label">ملاحظات الاستلام (إلزامية إذا فيه عجز)</label><input name="receive_notes" value="{{ old('receive_notes') }}" class="input" placeholder="مثلاً: كرتون تالف أثناء النقل"></div>
                <button class="btn btn-primary self-end">تأكيد الاستلام وإصدار السند</button>
            </div>
        @endif
    </form>
</x-layouts.app>
