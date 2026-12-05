{{-- عقد الإيجار للطباعة (A4): الطرفان، والمدة والتسليم، والمعدات وأسعارها وتأمينها، والمبالغ، والشروط، والتوقيعات --}}
@php
    $tz = config('app.display_timezone');
    $dt = fn ($d) => $d?->timezone($tz)->format('Y-m-d H:i');
    $per = \App\Models\RentalItem::PERIODS;
    // طلب حسن #117: المدفوع فعلًا بدل «العربون المدفوع»، والتأمين المسترد هو المحتجز لدينا (أو المردود بعد الإرجاع)، ولا يظهر تأمين لم يُدفع
    $paid = $c->paidTotal();
    $security = $c->status === 'returned' ? (float) $c->security_refunded : $c->securityHeld();
    $net = round((float) $c->rent_total - (float) $c->discount + (float) $c->delivery_fee + (float) $c->setup_fee + (float) $c->late_fee + (float) $c->damage_fee, 2);
    $retCol = $c->status === 'returned' || $c->lines->contains(fn ($l) => $l->returned_at);
@endphp
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="utf-8">
    <title>{{ $c->number }}</title>
    <link rel="preload" href="/fonts/cairo/arabic.woff2" as="font" type="font/woff2" crossorigin>
    @vite(['resources/css/app.css'])
    <style>@page { size: A4; margin: 12mm; } body { background: #fff; color: #000; } table.grid-t td, table.grid-t th { border: 1px solid #000; padding: 4px 6px; }</style>
</head>
<body class="mx-auto max-w-3xl p-6 font-sans text-[13px]" @unless (request()->has('tpl')) onload="window.print()" @endunless>
    @include('partials.print-brand', ['doc' => 'rental_contract', 'part' => 'top'])
    <div class="flex items-start justify-between gap-4 border-b-2 border-black pb-3">
        <div>
            <div class="text-lg font-bold">{{ $est->name }}</div>
            <div>{{ $c->branch->name }}</div>
            @if ($est->vat_number)<div>الرقم الضريبي: <span dir="ltr">{{ $est->vat_number }}</span></div>@endif
        </div>
        <div class="text-end">
            <div class="text-xl font-bold">عقد إيجار معدات</div>
            <div class="text-lg font-bold" dir="ltr">{{ $c->number }}</div>
            <div>{{ $dt($c->created_at) }}</div>
        </div>
    </div>

    <table class="mt-4 w-full border-collapse [&_td]:py-1 [&_td:nth-child(odd)]:w-28 [&_td:nth-child(odd)]:font-semibold">
        <tr><td>المستأجر</td><td>{{ $c->party->name }}</td><td>الجوال</td><td dir="ltr" class="text-end">{{ $c->party->phone ?: '—' }}</td></tr>
        @if ($c->party->vat_number || $c->party->cr_number)<tr><td>الرقم الضريبي</td><td dir="ltr" class="text-end">{{ $c->party->vat_number ?: '—' }}</td><td>السجل التجاري</td><td dir="ltr" class="text-end">{{ $c->party->cr_number ?: '—' }}</td></tr>@endif
        @if ($c->identity)
            {{-- بيانات هوية المستأجر وقت العقد (TAS-3005) --}}
            @foreach (array_chunk($c->identity, 2) as $pair)
                <tr>@foreach ($pair as $row)<td>{{ $row['label'] }}</td><td @if (in_array($row['key'], ['national_id', 'id_version', 'id_expiry', 'birth_date', 'license'], true)) dir="ltr" class="text-end" @endif>{{ $row['value'] }}</td>@endforeach @if (count($pair) === 1)<td></td><td></td>@endif</tr>
            @endforeach
        @endif
        <tr><td>بداية الإيجار</td><td dir="ltr" class="text-end">{{ $dt($c->starts_at) }}</td><td>موعد الإرجاع</td><td dir="ltr" class="text-end">{{ $dt($c->ends_at) }}</td></tr>
        <tr><td>التسليم</td><td colspan="3">{{ \App\Models\RentalContract::FULFILMENT[$c->fulfilment] }}@if ($c->delivery_address) — {{ $c->delivery_address }}@endif</td></tr>
        @if ($c->services)<tr><td>خدمات التجهيز</td><td colspan="3">{{ collect($c->services)->map(fn ($x) => $x['name'].' ('.number_format((float) $x['price'], 2).')')->join('، ') }}</td></tr>@endif
        @if ($c->picked_up_at || $c->returned_at)<tr><td>تاريخ التسليم</td><td dir="ltr" class="text-end">{{ $dt($c->picked_up_at) ?? '—' }}</td><td>تاريخ الإرجاع</td><td dir="ltr" class="text-end">{{ $dt($c->returned_at) ?? '—' }}</td></tr>@endif
    </table>

    <table class="grid-t mt-4 w-full border-collapse text-center">
        <thead class="bg-slate-100"><tr><th>#</th><th class="text-start">المعدة</th><th>الرقم التسلسلي</th><th>الكمية</th><th>المدة</th><th>الإيجار</th><th>التأمين</th>@if ($retCol)<th>الإرجاع</th>@endif</tr></thead>
        <tbody>
        @foreach ($c->lines as $i => $l)
            <tr><td>{{ $i + 1 }}</td><td class="text-start">{{ $l->item->name }}</td><td dir="ltr">{{ $l->unit?->serial ?? '—' }}</td><td>{{ $l->quantity }}</td><td>{{ $l->periodText() }}</td>
                <td class="tabular-nums">{{ number_format((float) $l->amount, 2) }}</td><td class="tabular-nums">{{ number_format((float) $l->deposit, 2) }}</td>
                @if ($retCol)<td>@if ($l->returned_at || $c->status === 'returned'){{ \App\Models\RentalContractLine::CONDITIONS[$l->condition] ?? '—' }}@if ($l->missing_qty) ({{ $l->missing_qty }})@endif @if ($l->returned_at)<span class="block text-[11px]" dir="ltr">{{ $dt($l->returned_at) }}</span>@endif @else لم تُرجَع بعد @endif</td>@endif</tr>
        @endforeach
        </tbody>
    </table>

    <div class="mt-4 flex justify-end">
        <table class="w-72 border-collapse tabular-nums [&_td]:border-b [&_td]:border-dashed [&_td]:border-black/40 [&_td]:py-1 [&_td:last-child]:text-end">
            <tr><td>الإيجار</td><td>{{ number_format((float) $c->rent_total, 2) }}</td></tr>
            @if ((float) $c->discount > 0)<tr><td>الخصم</td><td>−{{ number_format((float) $c->discount, 2) }}</td></tr>@endif
            @if ((float) $c->delivery_fee > 0)<tr><td>التوصيل والاستلام</td><td>{{ number_format((float) $c->delivery_fee, 2) }}</td></tr>@endif
            @if ((float) $c->setup_fee > 0)<tr><td>خدمات التجهيز</td><td>{{ number_format((float) $c->setup_fee, 2) }}</td></tr>@endif
            @if ((float) $c->late_fee > 0)<tr><td>رسوم التأخير</td><td>{{ number_format((float) $c->late_fee, 2) }}</td></tr>@endif
            @if ((float) $c->damage_fee > 0)<tr><td>رسوم التلف والنقص</td><td>{{ number_format((float) $c->damage_fee, 2) }}</td></tr>@endif
            <tr><td class="font-bold">الإجمالي</td><td class="font-bold">{{ number_format($net, 2) }}</td></tr>
            <tr><td>المبلغ المدفوع</td><td>{{ number_format($paid, 2) }}</td></tr>
            @if ($security > 0.004)<tr><td class="font-bold">{{ $c->status === 'returned' ? 'التأمين المردود' : 'التأمين المسترد' }}</td><td class="font-bold">{{ number_format($security, 2) }}</td></tr>@endif
            @if ($c->rentInvoice)<tr><td>فاتورة الإيجار</td><td dir="ltr">{{ $c->rentInvoice->number }}</td></tr>@endif
            @if ($c->invoice && $c->invoice_id !== $c->rent_invoice_id)<tr><td>فاتورة الإرجاع</td><td dir="ltr">{{ $c->invoice->number }}</td></tr>@endif
        </table>
    </div>
    <p class="mt-1 text-end text-[11px]">المبالغ بالريال السعودي، وضريبة القيمة المضافة تُحسب في الفاتورة.</p>

    <div class="mt-5">
        <div class="mb-1 font-bold">الشروط والأحكام</div>
        <ol class="list-decimal space-y-1 ps-5 leading-relaxed">@foreach ($terms as $t)<li>{{ $t }}</li>@endforeach</ol>
    </div>
    @if ($c->notes)<div class="mt-3"><b>ملاحظات:</b> <span class="whitespace-pre-line">{{ $c->notes }}</span></div>@endif

    <div class="mt-12 grid grid-cols-2 gap-10 text-center">
        <div><div class="border-t border-black pt-1">المؤجر (الاسم والتوقيع والختم)</div></div>
        <div><div class="border-t border-black pt-1">المستأجر: {{ $c->party->name }} (التوقيع)</div></div>
    </div>
    <div class="mt-6 flex justify-center">{!! \App\Support\Barcode::code128Svg($c->number) !!}</div>
    @include('partials.print-brand', ['doc' => 'rental_contract', 'part' => 'bottom'])
</body>
</html>
