{{-- تقرير الفحص عند الاستلام PDF (mPDF): جداول بسيطة، والرسمة SVG مستقلة، والصور JPEG مضمّنة لأن mPDF لا يقرأ WebP --}}
@php
    $tz = config('app.display_timezone');
    $in = $order->intake ?? [];
    $damage = array_values($in['damage'] ?? []);
    $jpeg = function (string $path) {
        $img = @imagecreatefromstring((string) \Illuminate\Support\Facades\Storage::disk('local')->get($path));
        if (! $img) {
            return null;
        }
        ob_start();
        imagejpeg($img, null, 78);
        imagedestroy($img);

        return 'data:image/jpeg;base64,'.base64_encode(ob_get_clean());
    };
    $sign = $order->approved_signature && \Illuminate\Support\Facades\Storage::disk('local')->exists($order->approved_signature)
        ? 'data:image/png;base64,'.base64_encode(\Illuminate\Support\Facades\Storage::disk('local')->get($order->approved_signature)) : null;
@endphp
<html dir="{{ app()->getLocale() === 'ar' ? 'rtl' : 'ltr' }}">
<head>
<style>
    body { font-family: cairo; font-size: 10pt; color: #111; }
    h1 { font-size: 15pt; margin: 0; }
    h2 { font-size: 11pt; margin: 12pt 0 4pt; border-bottom: 1px solid #000; padding-bottom: 2pt; }
    table { width: 100%; border-collapse: collapse; }
    td, th { padding: 3pt 4pt; vertical-align: top; text-align: {{ app()->getLocale() === 'ar' ? 'right' : 'left' }}; }
    .grid td { border: 1px solid #ccc; }
    .muted { color: #666; font-size: 8.5pt; }
    .tag { font-weight: bold; }
    .ltr { direction: ltr; }
</style>
</head>
<body>
<table>
    <tr>
        <td style="width:65%"><h1>{{ $h['name'] }}</h1><div class="muted">{{ $order->branch->name }}</div></td>
        <td style="text-align:{{ app()->getLocale() === 'ar' ? 'left' : 'right' }}">@if ($h['logo'])<img src="{{ $h['logo'] }}" style="max-height:50pt; max-width:120pt">@endif</td>
    </tr>
</table>
<h2>{{ __('تقرير الفحص عند الاستلام') }} — <span class="ltr">{{ $order->number }}</span></h2>
<table class="grid">
    <tr><th style="width:25%">{{ $order->itemLabel() }}</th><td>{{ $order->item }}</td><th style="width:20%">{{ $order->identifierLabel() }}</th><td>{{ $order->identifier ?: '—' }}</td></tr>
    @if ($order->kind === 'vehicle')<tr><th>{{ __('قراءة العداد (كم)') }}</th><td>{{ isset($in['odometer']) ? number_format($in['odometer']) : '—' }}</td><th>{{ __('مستوى الوقود') }}</th><td>{{ isset($in['fuel']) ? __(\App\Models\WorkOrder::FUEL[$in['fuel']]) : '—' }}</td></tr>@endif
    <tr><th>{{ __('تاريخ الاستلام') }}</th><td colspan="3">{{ $order->created_at->timezone($tz)->format('Y-m-d H:i') }}</td></tr>
    @if ($order->problem)<tr><th>{{ __('المطلوب') }}</th><td colspan="3">{{ $order->problem }}</td></tr>@endif
</table>

@if (! empty($in['checks']))
    <h2>{{ __('قائمة الفحص') }}</h2>
    <table class="grid">
        @foreach (\App\Models\WorkOrder::orderedChecks($in['checks'], $order->kind) as $k => $c)
            <tr><td style="width:40%">{{ \App\Models\WorkOrder::checkLabel($k, $order->kind) }}</td><td style="width:20%" class="tag">{{ __(\App\Models\WorkOrder::CHECK_STATES[$c['s']]) }}</td><td>{{ $c['note'] ?? '' }}</td></tr>
        @endforeach
    </table>
@endif

@if ($damage)
    <h2>{{ __('الخدوش والأضرار') }}</h2>
    <table>
        @foreach (array_chunk(array_keys(\App\Models\WorkOrder::svgFor($order->kind)), 2) as $pair)
            <tr>
                @foreach ($pair as $v)
                    <td style="width:50%; text-align:center"><div class="muted">{{ \App\Models\WorkOrder::viewLabel($v) }}</div><img src="data:image/svg+xml;base64,{{ base64_encode(\App\Models\WorkOrder::carSvg($v, $damage)) }}" style="width:220pt"></td>
                @endforeach
            </tr>
        @endforeach
    </table>
    <table class="grid">
        @foreach ($damage as $i => $d)<tr><td style="width:8%" class="tag">{{ $i + 1 }}</td><td style="width:22%">{{ \App\Models\WorkOrder::viewLabel($d['v']) }}</td><td>{{ $d['note'] ?: '—' }}</td></tr>@endforeach
    </table>
@endif

@if (! empty($in['accessories']) || ! empty($in['condition']))
    <h2>{{ __('الحالة والملحقات') }}</h2>
    @if (! empty($in['accessories']))<p><b>{{ __('الملحقات المستلمة') }}:</b> {{ collect($in['accessories'])->map(fn ($a) => __($a))->join('، ') }}</p>@endif
    @if (! empty($in['condition']))<p><b>{{ __('الحالة عند الاستلام') }}:</b> {{ $in['condition'] }}</p>@endif
@endif

@if ($photos->isNotEmpty())
    <h2>{{ __('صور الاستلام') }}</h2>
    <table>
        @foreach ($photos->chunk(3) as $row)
            <tr>
                @foreach ($row as $p)
                    @php $src = $jpeg($p->path); @endphp
                    <td style="width:33%; text-align:center">@if ($src)<img src="{{ $src }}" style="width:160pt">@endif<div class="muted">{{ $p->caption }}</div></td>
                @endforeach
            </tr>
        @endforeach
    </table>
@endif

<h2>{{ __('إقرار العميل') }}</h2>
@if ($order->approved_at)
    <p>{{ $order->kind === 'vehicle' ? __('أقرّ :name بحالة المركبة الموضحة أعلاه عند تسليمها للمركز.', ['name' => $order->approved_name]) : __('أقرّ :name بحالة الجهاز الموضحة أعلاه عند تسليمه للمركز.', ['name' => $order->approved_name]) }}</p>
    @if ($sign)<img src="{{ $sign }}" style="height:60pt">@endif
    <div class="muted">{{ $order->approved_at->timezone($tz)->format('Y-m-d H:i') }}</div>
@else
    <p class="muted">{{ __('لم يوقّع العميل على حالة الاستلام بعد.') }}</p>
@endif
@if ($h['footer'])<p class="muted" style="text-align:center">{{ $h['footer'] }}</p>@endif
</body>
</html>
