@php
    // ملصقات الطلب (TAS-3948): صفحة لكل ملصق بمقاس لفة الملصقات (58×40 أو 50×30) أو جزء من الورق الحراري 80 ملم
    [$pw, $ph] = match ($size) { '50x30' => [50, 30], '80' => [80, 50], default => [58, 40] };
    $small = $size === '50x30';
    $lw = $size === '80' ? 72 : $pw; // عرض المحتوى: الورق الحراري يطبع 72 ملم
    $tz = config('app.display_timezone');
    $h = $head;
    $who = $h['customer'] ?: $h['number'];
    $time = $h['at'] ? \Illuminate\Support\Carbon::parse($h['at'])->timezone($tz)->format('H:i') : null;
    $bar = \App\Support\Barcode::code128Svg($h['code'], 40, 1);
    $packs = \App\Support\OrderLabels::PACKS;
@endphp
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" dir="{{ \App\Support\Locales::dir() }}">
<head>
    @include('partials.pd-frame')
<meta charset="utf-8">
    @include('partials.print-fonts')
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>{{ __('ملصقات الطلب :n', ['n' => $h['number']]) }}</title>
<style>
    @page { size: {{ $pw }}mm {{ $ph }}mm; margin: 0; }
    * { box-sizing: border-box; }
    body { margin: 0; background: #e4e4e7; font-family: 'Cairo', system-ui, -apple-system, 'Segoe UI', Tahoma, sans-serif; color: #000; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
    .sheet { width: {{ $pw }}mm; height: {{ $ph }}mm; margin: 4mm auto; background: #fff; overflow: hidden; display: flex; justify-content: center; page-break-after: always; break-after: page; }
    .sheet:last-of-type { page-break-after: auto; break-after: auto; }
    .lb { width: {{ $lw }}mm; height: 100%; padding: {{ $small ? '1.2mm 1.6mm' : '1.8mm 2.2mm' }}; display: flex; flex-direction: column; gap: {{ $small ? '.5mm' : '.9mm' }}; line-height: 1.15; font-size: {{ $small ? 8 : 9.5 }}pt; }
    .top { display: flex; align-items: center; gap: 1.5mm; }
    .who { flex: 1; min-width: 0; font-size: {{ $small ? 13 : 17 }}pt; font-weight: 800; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
    .of { flex-shrink: 0; background: #000; color: #fff; border-radius: 1.4mm; padding: .3mm 1.6mm; font-weight: 800; font-size: {{ $small ? 9 : 11 }}pt; white-space: nowrap; }
    .item { font-weight: 800; font-size: {{ $small ? 10 : 12.5 }}pt; overflow: hidden; display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; }
    .mods { font-weight: 700; line-height: 1.35; overflow: hidden; display: -webkit-box; -webkit-line-clamp: {{ $small ? 1 : 2 }}; -webkit-box-orient: vertical; }
    .note { font-weight: 600; line-height: 1.35; overflow: hidden; white-space: nowrap; text-overflow: ellipsis; }
    .grow { flex: 1; min-height: 0; overflow: hidden; display: flex; flex-direction: column; gap: .4mm; }
    .foot { display: flex; align-items: flex-end; gap: 1.5mm; border-top: .5mm solid #000; padding-top: {{ $small ? '.6mm' : '1mm' }}; }
    .bc { height: {{ $small ? 6 : 8.5 }}mm; width: {{ $small ? 22 : 27 }}mm; flex-shrink: 0; }
    .bc svg { width: 100%; height: 100%; display: block; }
    .meta { flex: 1; min-width: 0; font-weight: 700; font-size: {{ $small ? 7 : 8 }}pt; }
    .meta div { white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
    .logo { max-height: {{ $small ? 6 : 8.5 }}mm; max-width: 14mm; object-fit: contain; flex-shrink: 0; }
    .tag { display: inline-block; border: .4mm solid #000; border-radius: 1mm; padding: 0 1mm; font-weight: 800; font-size: {{ $small ? 6.5 : 7.5 }}pt; }
    /* الكوب: الاسم في الوسط بخط أكبر، فالملصق يُقرأ ملفوفًا على جانب الكوب */
    .cup .top { justify-content: center; }
    .cup .who { flex: 0 1 auto; font-size: {{ $small ? 15 : 20 }}pt; }
    .cup .item, .cup .mods, .cup .note { text-align: center; }
    /* العلبة والبوكس والكيس: شريط أسود بالاسم والترقيم */
    .band { background: #000; color: #fff; margin: {{ $small ? '-1.2mm -1.6mm 0' : '-1.8mm -2.2mm 0' }}; padding: {{ $small ? '.8mm 1.6mm' : '1.2mm 2.2mm' }}; }
    .band .of { background: #fff; color: #000; }
    /* ختم إغلاق الكيس */
    .seal { text-align: center; justify-content: center; border: .8mm solid #000; }
    .seal .who { flex: none; font-size: {{ $small ? 15 : 19 }}pt; white-space: normal; }
    .seal .cnt { font-size: {{ $small ? 10 : 12 }}pt; font-weight: 800; }
    .seal .bc { margin: 0 auto; }
    .toolbar { text-align: center; padding: 10px; font-family: 'Cairo', system-ui, sans-serif; }
    .toolbar button, .toolbar a { display: inline-block; padding: 8px 14px; border-radius: 10px; border: 1px solid #a1a1aa; background: #fff; color: #000; text-decoration: none; font: inherit; cursor: pointer; margin: 0 3px; }
    .toolbar a[aria-current] { background: #000; color: #fff; border-color: #000; }
    .empty { text-align: center; padding: 30px; color: #52525b; }
    @media print { body { background: #fff; } .toolbar { display: none; } .sheet { margin: 0; } }
</style>
</head>
<body>
<div class="toolbar">
    <button type="button" onclick="window.print()">{{ __('طباعة') }}</button>
    @foreach (\App\Support\OrderLabels::SIZES as $k => $l)<a href="?{{ http_build_query(array_merge(request()->query(), ['size' => $k, 'autoprint' => null])) }}" @if ($k === $size) aria-current="true" @endif>{{ __($l) }}</a>@endforeach
    <div style="margin-top:6px;font-size:13px;color:#52525b">{{ trans_choice('{0} لا ملصقات|{1} ملصق واحد|{2} ملصقان|[3,10] :count ملصقات|[11,*] :count ملصقًا', count($labels) + ($seal ? 1 : 0)) }}</div>
</div>
@forelse ($labels as $l)
    @php $boxy = $l['pack'] !== 'cup'; @endphp
    <div class="sheet" data-label="{{ $l['n'] }}" data-pack="{{ $l['pack'] }}">
        <div class="lb {{ $boxy ? 'box' : 'cup' }}">
            <div class="top {{ $boxy ? 'band' : '' }}">
                <div class="who">{{ $who }}</div>
                <div class="of">{{ __(':n من :t', ['n' => $l['n'], 't' => $total]) }}</div>
            </div>
            <div class="grow">
                <div class="item">@if ($l['qty']){{ $l['qty'] }} × @endif{{ $l['name'] }}</div>
                @if ($l['mods'])<div class="mods">+ {{ $l['mods'] }}</div>@endif
                @if ($l['note'])<div class="note">← {{ $l['note'] }}</div>@endif
            </div>
            <div class="foot">
                <div class="bc">{!! $bar !!}</div>
                <div class="meta">
                    <div>{{ $h['customer'] ? $h['number'] : '' }}@if ($h['service']) {{ $h['customer'] ? '·' : '' }} {{ $h['service'] }}@endif @if ($h['place'])· {{ $h['place'] }}@endif</div>
                    <div>@if ($time)<span dir="ltr">{{ $time }}</span> · @endif<span class="tag">{{ __($packs[$l['pack']]) }}</span></div>
                </div>
                @if ($h['logo'])<img class="logo" src="{{ $h['logo'] }}" alt="">@endif
            </div>
        </div>
    </div>
@empty
    @unless ($seal)<p class="empty">{{ __('لا أصناف تحتاج ملصقًا في هذا الطلب. نوع التغليف لكل تصنيف من «أقسام المطبخ ← ملصقات الطلب».') }}</p>@endunless
@endforelse
@if ($seal)
    <div class="sheet" data-label="seal">
        <div class="lb seal">
            @if ($h['logo'])<img class="logo" style="margin:0 auto" src="{{ $h['logo'] }}" alt="">@endif
            <div class="who">{{ $who }}</div>
            <div class="cnt">{{ $h['customer'] ? $h['number'].' · ' : '' }}{{ trans_choice('{1} قطعة واحدة|{2} قطعتان|[3,10] :count قطع|[11,*] :count قطعة', $seal['count']) }}@if ($h['service']) · {{ $h['service'] }}@endif</div>
            <div class="bc">{!! $bar !!}</div>
            <div class="meta" style="flex:0">{{ __('حُضّر لك خصيصًا') }}@if ($h['store']) · {{ $h['store'] }}@endif</div>
        </div>
    </div>
@endif
@if (request()->boolean('autoprint') && ($labels || $seal))<script>addEventListener('load', () => (document.fonts?.ready ?? Promise.resolve()).then(() => print()))</script>@endif
</body>
</html>
