@php
    // طباعة الشيك الصادر على ورقة البنك: الحقول بمواقعها بالمليمتر (مقاس الشيك السعودي الشائع 178×82)،
    // والإزاحة/الخط تنضبط من اللوحة وتنحفظ في المتصفح لكل بنك (كل طابعة تسحب الورقة بشكل مختلف)
    $amount = number_format((float) $c->amount, 2);
    $words = \App\Support\Tafqeet::sar((float) $c->amount);
@endphp
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>{{ __('شيك :n', ['n' => $c->number]) }}</title>
<style>
    @page { size: 178mm 82mm; margin: 0; }
    * { box-sizing: border-box; }
    body { margin: 0; background: #e4e4e7; font-family: 'SaudiRiyal', 'IBM Plex Sans Arabic', system-ui, -apple-system, 'Segoe UI', Tahoma, sans-serif; color: #000; }
    .panel { max-width: 178mm; margin: 16px auto; background: #fff; border: 1px solid #d4d4d8; border-radius: 12px; padding: 12px 14px; font-size: 13px; }
    .panel h1 { margin: 0 0 4px; font-size: 16px; }
    .panel .muted { color: #52525b; font-size: 12px; }
    .row { display: flex; flex-wrap: wrap; gap: 10px 14px; align-items: end; margin-top: 10px; }
    .row label { display: flex; flex-direction: column; gap: 3px; font-size: 12px; color: #3f3f46; }
    .row input[type=number] { width: 78px; padding: 5px 7px; border: 1px solid #a1a1aa; border-radius: 8px; font: inherit; direction: ltr; }
    .row .chk { flex-direction: row; align-items: center; gap: 6px; color: #000; }
    .row input[type=checkbox] { accent-color: #000; width: 16px; height: 16px; }
    .btn { padding: 7px 16px; border-radius: 10px; border: 1px solid #000; background: #000; color: #fff; font: inherit; font-weight: 600; cursor: pointer; }
    .btn.ghost { background: #fff; color: #000; }
    .sheet { position: relative; width: 178mm; height: 82mm; margin: 0 auto 24px; background: #fff; overflow: hidden; }
    .sheet.frame { outline: 1px dashed #71717a; }
    .sheet.frame .guide { display: block; }
    .guide { display: none; position: absolute; font-size: 8px; color: #a1a1aa; }
    .f { position: absolute; white-space: nowrap; line-height: 1.25; }
    .date { top: 10mm; left: 14mm; direction: ltr; letter-spacing: .5mm; }
    .payee { top: 25mm; right: 32mm; max-width: 100mm; overflow: hidden; text-overflow: ellipsis; }
    .num { top: 24mm; left: 12mm; direction: ltr; font-weight: 700; }
    .words { top: 36mm; right: 32mm; width: 118mm; white-space: normal; }
    .cross { display: none; position: absolute; top: 9mm; left: 66mm; padding: 1.2mm 3mm; border-top: .45mm solid #000; border-bottom: .45mm solid #000; transform: rotate(-22deg);
        font-size: 2.6mm; font-weight: 700; white-space: nowrap; }
    .sheet.crossed .cross { display: block; }
    @media print {
        body { background: #fff; }
        .panel { display: none; }
        .sheet { margin: 0; outline: none !important; }
        .guide { display: none !important; }
    }
</style>
@include('partials.sar-font')
</head>
<body>
<div class="panel">
    <h1>{{ __('طباعة شيك :n', ['n' => $c->number]) }} — {{ $c->bank_name }}</h1>
    <div class="muted">{{ __('لـ:name بمبلغ :amount', ['name' => $c->party?->name, 'amount' => $amount]) }} ⃁ · {{ __('استحقاق') }} {{ $c->due_date->format('Y-m-d') }} · {{ __('سند') }} {{ $c->voucher?->voucher_number }}</div>
    <div class="muted">{{ __('ضع ورقة الشيك في الطابعة (عرض 178مم)، واطبع دون هوامش وبمقاس 100%. إذا ظهرت الكتابة منحرفة فعدّل الإزاحة — تُحفظ لهذا البنك على هذا الجهاز.') }}</div>
    <div class="row">
        <label>{{ __('إزاحة أفقية (مم)') }}<input type="number" id="dx" step="0.5" value="0"></label>
        <label>{{ __('إزاحة رأسية (مم)') }}<input type="number" id="dy" step="0.5" value="0"></label>
        <label>{{ __('حجم الخط (pt)') }}<input type="number" id="fs" step="0.5" min="8" max="16" value="11"></label>
        <label class="chk"><input type="checkbox" id="crossed" checked> {{ __('يصرف للمستفيد الأول') }}</label>
        <label class="chk"><input type="checkbox" id="frame" checked> {{ __('إطار المعاينة') }}</label>
        <button type="button" class="btn ghost" onclick="reset()">{{ __('افتراضي') }}</button>
        <button type="button" class="btn" onclick="window.print()">{{ __('طباعة الشيك') }}</button>
    </div>
</div>

<div class="sheet frame crossed" id="sheet">
    <div id="layer" style="position:absolute;inset:0">
        <span class="guide" style="top:5mm;left:14mm">{{ __('التاريخ') }}</span>
        <span class="guide" style="top:20mm;right:32mm">{{ __('ادفعوا لأمر') }}</span>
        <span class="guide" style="top:19mm;left:12mm">{{ __('المبلغ') }}</span>
        <span class="guide" style="top:31mm;right:32mm">{{ __('مبلغ وقدره') }}</span>
        <div class="f date">{{ $c->due_date->format('d/m/Y') }}</div>
        <div class="f payee">{{ $c->party?->name }}</div>
        <div class="f num">#{{ $amount }}#</div>
        <div class="f words">{{ $words }}</div>
        <div class="cross">{{ __('يصرف للمستفيد الأول') }}</div>
    </div>
</div>

<script>
    const key = 'chq-layout:' + @js($c->bank_name), ids = ['dx', 'dy', 'fs'], sheet = document.getElementById('sheet'), layer = document.getElementById('layer');
    const saved = JSON.parse(localStorage.getItem(key) || '{}');
    ids.forEach(id => { if (saved[id] !== undefined) document.getElementById(id).value = saved[id]; });
    ['crossed', 'frame'].forEach(id => { if (saved[id] !== undefined) document.getElementById(id).checked = saved[id]; });
    function apply() {
        const v = Object.fromEntries(ids.map(id => [id, +document.getElementById(id).value || 0]));
        layer.style.transform = `translate(${v.dx}mm, ${v.dy}mm)`;
        layer.style.fontSize = (v.fs || 11) + 'pt';
        sheet.classList.toggle('crossed', document.getElementById('crossed').checked);
        sheet.classList.toggle('frame', document.getElementById('frame').checked);
        localStorage.setItem(key, JSON.stringify({...v, crossed: document.getElementById('crossed').checked, frame: document.getElementById('frame').checked}));
    }
    function reset() { ids.forEach(id => document.getElementById(id).value = id === 'fs' ? 11 : 0); apply(); }
    document.querySelectorAll('.panel input').forEach(i => i.addEventListener('input', apply));
    apply();
</script>
</body>
</html>
