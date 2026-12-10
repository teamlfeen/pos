{{-- رسمة السيارة أو الجهاز بمناظرها: النقر يضيف نقطة ضرر مرقّمة (x وy نسبة مئوية من المنظر)، ولكل نقطة ملاحظة.
     $kind: نوع الأمر (vehicle افتراضيًا، وnull = مناظر النوعين بـ data-k لنافذة الأمر الجديد)، و$damage: النقاط، و$editable: نقر وحذف وحقول مخفية intake[damage][…] --}}
@php
    $damage = array_values($damage ?? []);
    $editable ??= false;
    $kind = array_key_exists('kind', get_defined_vars()) ? $kind : 'vehicle';
    $views = $kind ? \App\Models\WorkOrder::svgFor($kind) : array_map(fn ($s) => $s + [2 => 'vehicle'], \App\Models\WorkOrder::CAR_SVG) + array_map(fn ($s) => $s + [2 => 'device'], \App\Models\WorkOrder::DEVICE_SVG);
@endphp
<div class="wo-car" @if ($editable) data-car @endif>
    <div class="grid grid-cols-2 gap-2">
        @foreach ($views as $v => $sv)
            @php [$box, $paths] = $sv; @endphp
            <figure @isset($sv[2]) data-k="{{ $sv[2] }}" @endisset class="relative aspect-[2/1] rounded-xl border border-slate-200 p-1.5 pt-4 dark:border-slate-700 {{ $editable ? 'cursor-crosshair' : '' }}">
                <figcaption class="absolute start-2 top-1 text-[11px] text-slate-500">{{ \App\Models\WorkOrder::viewLabel($v) }}</figcaption>
                <svg viewBox="{{ $box }}" class="block h-full w-full text-slate-700 dark:text-slate-300" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linejoin="round" data-view="{{ $v }}" role="img" aria-label="{{ \App\Models\WorkOrder::viewLabel($v) }}">
                    {!! $paths !!}
                    <g data-pts>
                        @foreach ($damage as $i => $d)
                            @if ($d['v'] === $v)
                                @php [$x0, $y0, $w, $h] = array_map('floatval', explode(' ', $box)); $cx = $x0 + $d['x'] * $w / 100; $cy = $y0 + $d['y'] * $h / 100; @endphp
                                <g class="text-rose-600"><circle cx="{{ $cx }}" cy="{{ $cy }}" r="7" fill="currentColor" stroke="none"/><text x="{{ $cx }}" y="{{ $cy + 3.2 }}" text-anchor="middle" font-size="9" font-weight="700" fill="#fff" stroke="none">{{ $i + 1 }}</text></g>
                            @endif
                        @endforeach
                    </g>
                </svg>
            </figure>
        @endforeach
    </div>
    @if ($editable)
        <p class="mt-2 text-xs text-slate-500">{{ __('انقر على مكان الخدش أو الضرر في الرسمة لتضيف نقطة مرقّمة، ثم اكتب وصفها.') }}</p>
        <ol class="mt-2 space-y-1.5" data-car-list></ol>
        <script type="application/json" data-car-init>@json($damage)</script>
    @elseif ($damage)
        <ol class="mt-2 grid gap-x-4 gap-y-0.5 text-sm sm:grid-cols-2">
            @foreach ($damage as $i => $d)<li><b class="tabular-nums">{{ $i + 1 }}.</b> {{ \App\Models\WorkOrder::viewLabel($d['v']) }}@if ($d['note']) — <bdi>{{ $d['note'] }}</bdi>@endif</li>@endforeach
        </ol>
    @endif
</div>
