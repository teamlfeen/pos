@php use App\Support\InvoiceView as V; @endphp
{{-- شريط البيانات: الرقم وتاريخ الإصدار إلزاميان، والباقي حسب القالب (الاستحقاق يحل محل مُصدِر الفاتورة في الآجل) --}}
@php
    $metaCells = array_filter([
        ['رقم الفاتورة', 'Invoice No.', e($invoice->number), true],
        ['تاريخ الإصدار', 'Issue date', $issued->format('Y-m-d H:i'), true],
        $on('supply_date') ? ['تاريخ التوريد', 'Supply date', $issued->format('Y-m-d'), true] : null,
        $invoice->due_date && $due > 0.004 ? ['الاستحقاق', 'Due date', $invoice->due_date->format('Y-m-d'), true]
            : ($on('cashier') ? ['مُصدِر الفاتورة', 'Issued by', e($invoice->user->name), false] : null),
        $on('currency') ? ['العملة', 'Currency', $cur === 'SAR' ? 'ريال سعودي '.V::sar(12, true) : e($cur), false] : null,
    ]);
@endphp
<table class="meta">
    <tr>
        @foreach ($metaCells as [$k, $en, $v, $mono])
            <td style="width:{{ round(100 / count($metaCells), 2) }}%"><div class="k">{{ $k }} <span class="en">{{ $en }}</span></div><div @class(['v', 'mono' => $mono]) @if ($mono) style="text-align:right" @endif>{!! $v !!}</div></td>
        @endforeach
    </tr>
</table>
