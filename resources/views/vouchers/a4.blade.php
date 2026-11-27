@php
    use App\Models\CashMovement;
    use App\Support\Barcode;
    $tz = config('app.display_timezone');
    $f = fn ($v) => number_format((float) $v, 2);
    $in = $v->direction === 'in';
    $title = $v->voucherTitle();
    $branch = $v->cashRegister?->branch;
    $allocs = collect($v->allocations ?? []);
    $onAccount = round((float) $v->amount - $allocs->sum('applied'), 2);
    $method = $v->methodLabel();
    if ($v->cheque) $method .= ' رقم '.$v->cheque->number.' — '.$v->cheque->bank_name.' — استحقاق '.$v->cheque->due_date->format('Y-m-d');
    if ($v->method === 'card' && $v->terminal) $method .= ' — '.$v->terminal->name.' (TID '.$v->terminal->terminal_id.')';
    if ($v->method === 'transfer' && $v->financialAccount) $method .= ' — '.$v->financialAccount->name;
    if ($v->method === 'cash' && $v->financialAccount?->custodian_id) $method .= ' — تحصيل ميداني';
    $publicUrl = $v->voucherPublicUrl();
@endphp
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>{{ $title }} {{ $v->voucher_number }}</title>
<style>
    @unless ($forPdf) @page { size: A4; margin: 12mm; } * { box-sizing: border-box; } @endunless
    body { font-family: {!! $forPdf ? 'xbriyaz, dejavusans' : "'IBM Plex Sans Arabic', system-ui, -apple-system, 'Segoe UI', Tahoma, sans-serif" !!}; color: #18181b; font-size: 12px; margin: 0; background: {{ $forPdf ? '#fff' : '#f4f4f5' }}; }
    .page { background: #fff; max-width: 210mm; margin: 0 auto; padding: {{ $forPdf ? '0' : '14mm' }}; }
    table { width: 100%; border-collapse: collapse; }
    .head td { vertical-align: top; }
    .brand { font-size: 18px; font-weight: bold; }
    .muted { color: #71717a; }
    .title { font-size: 20px; font-weight: bold; border: 2px solid #09090b; padding: 4px 18px; white-space: nowrap; }
    .stamp { color: #be123c; border: 2px solid #be123c; padding: 3px 12px; font-weight: bold; }
    .amount { margin: 14px 0; border: 2px solid #09090b; }
    .amount td { padding: 10px 14px; vertical-align: middle; }
    .big { font-size: 22px; font-weight: bold; direction: ltr; text-align: left; white-space: nowrap; }
    .info td { border: 1px solid #e4e4e7; padding: 7px 10px; width: 50%; vertical-align: top; }
    .info b { display: block; margin-top: 2px; font-size: 13px; }
    .items { margin-top: 14px; }
    .items th { background: #f4f4f5; color: #52525b; padding: 7px 6px; border-bottom: 1px solid #d4d4d8; text-align: right; font-weight: normal; }
    .items td { padding: 7px 6px; border-bottom: 1px solid #e4e4e7; }
    .num { text-align: left; direction: ltr; white-space: nowrap; }
    .items th.num { text-align: left; }
    .totals td { padding: 6px; font-weight: bold; border-top: 2px solid #09090b; }
    .cancel { margin-top: 12px; border: 1px solid #be123c; color: #be123c; padding: 8px 10px; }
    .sign { margin-top: 36px; }
    .sign td { text-align: center; width: 33%; padding: 0 10px; }
    .sign div { border-top: 1px solid #a1a1aa; padding-top: 6px; }
    .foot { margin-top: 18px; font-size: 10px; color: #a1a1aa; }
    .toolbar { max-width: 210mm; margin: 12px auto; text-align: left; }
    .toolbar a, .toolbar button { display: inline-block; margin-inline-start: 6px; margin-bottom: 6px; padding: 8px 14px; border-radius: 10px; border: 1px solid #d4d4d8; background: #fff; color: #18181b; text-decoration: none; font: inherit; cursor: pointer; }
    .toolbar .primary { background: #09090b; color: #fff; border-color: #09090b; }
    @media print { body { background: #fff; } .toolbar { display: none; } .page { padding: 0; } }
    @media screen and (max-width: 640px) {
        .page { padding: 16px; }
        .toolbar { padding: 0 12px; }
        .head td, .info td { display: block; width: 100% !important; text-align: right !important; }
        .head td { margin-bottom: 10px; }
        .amount td { display: block; text-align: right; }
        .items { display: block; overflow-x: auto; }
        .sign td { padding: 0 4px; }
        .foot td { display: block; width: 100% !important; text-align: right !important; }
    }
    .url { word-break: break-all; }
</style>
</head>
<body>
@unless ($forPdf)
<div class="toolbar">
    <button class="primary" onclick="print()">طباعة A4</button>
    <a href="{{ $links['thermal'] }}">حراري</a>
    <a href="{{ $links['pdf'] }}">PDF</a>
    @if ($publicUrl)<button type="button" onclick="navigator.clipboard.writeText({{ json_encode($publicUrl) }}).then(() => this.textContent = 'تم نسخ الرابط')">نسخ الرابط</button>@endif
    @if (! $public)
        @php $phone = preg_replace('/^05/', '9665', preg_replace('/\D+/', '', (string) $party->phone)); @endphp
        @if ($phone && $publicUrl && ! $v->isCancelled())
            <a target="_blank" href="https://wa.me/{{ $phone }}?text={{ rawurlencode('السلام عليكم '.$party->name.'، '.$title.' '.$v->voucher_number.' بمبلغ '.$f($v->amount).' ر.س: '.$publicUrl) }}">واتساب</a>
        @endif
        <a href="{{ route('vouchers.index', ['type' => $v->direction]) }}">السندات</a>
        <a href="{{ route('parties.show', $party) }}">حساب {{ $party->is_customer && $in ? 'العميل' : 'الطرف' }}</a>
    @endif
</div>
@endunless
<div class="page">
    <table class="head">
        <tr>
            <td style="width:38%">
                <div class="brand">{{ $est->name }}</div>
                <div class="muted">{{ $branch?->name }}@if ($est->vat_number) · الرقم الضريبي {{ $est->vat_number }}@endif @if ($est->cr_number) · السجل التجاري {{ $est->cr_number }}@endif</div>
            </td>
            <td style="text-align:center;width:28%">
                <span class="title">{{ $title }}</span>
                @if ($v->isCancelled())<div style="margin-top:10px"><span class="stamp">ملغي</span></div>@endif
            </td>
            <td style="text-align:left">
                <img src="{{ Barcode::code128DataUri($v->voucher_number, 40) }}" alt="{{ $v->voucher_number }}" style="height:40px;width:200px">
                <div class="num" style="font-weight:bold">{{ $v->voucher_number }}</div>
                <div class="muted num">{{ $v->created_at->timezone($tz)->format('Y-m-d H:i') }}</div>
            </td>
        </tr>
    </table>

    <table class="amount">
        <tr>
            <td><span class="muted">{{ $in ? 'استلمنا من السيد/ة' : 'صرفنا للسيد/ة' }} {{ $party->name }} مبلغًا وقدره</span><div style="font-weight:bold;margin-top:3px">{{ \App\Support\Tafqeet::sar((float) $v->amount) }}</div></td>
            <td class="big">{{ $f($v->amount) }} SAR</td>
        </tr>
    </table>

    <table class="info">
        <tr>
            <td><span class="muted">{{ $in ? 'العميل' : 'المورد' }}</span><b>{{ $party->name }}</b><span class="muted">{{ $party->code }}@if ($party->phone) · <bdi dir="ltr">{{ $party->phone }}</bdi>@endif @if ($party->vat_number) · ض {{ $party->vat_number }}@endif</span></td>
            <td><span class="muted">طريقة {{ $in ? 'القبض' : 'الصرف' }}</span><b>{{ $method }}</b>@if ($v->reference && ! $v->cheque)<span class="muted">المرجع: <bdi dir="ltr">{{ $v->reference }}</bdi></span>@endif @if ($v->cheque && $v->cheque->status !== 'pending')<span class="muted">حالة الشيك: {{ $v->cheque->statusLabel() }}</span>@endif</td>
        </tr>
        <tr>
            <td><span class="muted">الفرع / الصندوق</span><b>{{ $branch?->name }} — {{ $v->cashRegister?->name }}</b></td>
            <td><span class="muted">البيان</span><b>{{ $v->description ?: ($in ? 'سداد من الحساب' : 'سداد مستحقات') }}</b></td>
        </tr>
    </table>

    @if ($allocs->isNotEmpty())
        <table class="items">
            <thead><tr><th>{{ $in ? 'الفاتورة' : 'فاتورة المورد' }}</th><th>التاريخ</th><th>الاستحقاق</th><th class="num">المستحق قبل السند</th><th class="num">المسدد بهذا السند</th><th class="num">المتبقي</th></tr></thead>
            <tbody>
            @foreach ($allocs as $a)
                <tr>
                    <td dir="ltr" style="text-align:right;white-space:nowrap">{{ $a['number'] }}</td>
                    <td class="num" style="text-align:right">{{ $a['date'] }}</td>
                    <td class="num" style="text-align:right">{{ $a['due'] }}</td>
                    <td class="num">{{ $f($a['open']) }}</td>
                    <td class="num" style="font-weight:bold">{{ $f($a['applied']) }}</td>
                    <td class="num">{{ round($a['open'] - $a['applied'], 2) > 0 ? $f($a['open'] - $a['applied']) : 'مسددة' }}</td>
                </tr>
            @endforeach
            @if ($onAccount > 0.004)
                <tr><td colspan="4">دفعة على الحساب (غير مرتبطة بفاتورة)</td><td class="num" style="font-weight:bold">{{ $f($onAccount) }}</td><td></td></tr>
            @endif
            </tbody>
            <tfoot class="totals"><tr><td colspan="4">الإجمالي</td><td class="num">{{ $f($v->amount) }}</td><td></td></tr></tfoot>
        </table>
        <div class="muted" style="margin-top:6px;font-size:11px">التوزيع على أقدم الفواتير المفتوحة وقت إصدار السند.</div>
    @endif

    @if ($v->isCancelled())
        <div class="cancel">أُلغي هذا السند {{ $v->cancelled_at->timezone($tz)->format('Y-m-d H:i') }}@if ($v->cancelledBy) بواسطة {{ $v->cancelledBy->name }}@endif — السبب: {{ $v->cancel_reason }}. لا يُعتد به في السداد.</div>
    @endif

    <table class="sign">
        <tr>
            <td><div>{{ $in ? 'المستلم' : 'أمين الصندوق' }}<br><span class="muted">{{ $v->user?->name }}</span></div></td>
            <td><div>{{ $in ? 'الدافع' : 'المستلم' }}<br><span class="muted">{{ $party->name }}</span></div></td>
            <td><div>الختم<br><span class="muted">&nbsp;</span></div></td>
        </tr>
    </table>

    <table class="foot">
        <tr>
            <td>أُنشئ {{ $v->created_at->timezone($tz)->format('Y-m-d H:i') }} · طُبع {{ now()->timezone($tz)->format('Y-m-d H:i') }}@if ($publicUrl)<br>تحقق من السند: <span dir="ltr" class="url">{{ $publicUrl }}</span>@endif</td>
            @if ($publicUrl)<td style="text-align:left;width:80px"><img src="{{ Barcode::qrDataUri($publicUrl, 140) }}" style="width:70px;height:70px" alt="QR"></td>@endif
        </tr>
    </table>
</div>
</body>
</html>
