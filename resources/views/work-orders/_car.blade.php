{{-- رسمة السيارة بأربعة مناظر: النقر يضيف نقطة ضرر مرقّمة (x وy نسبة مئوية من المنظر)، ولكل نقطة ملاحظة.
     $damage: النقاط، و$editable: نقر وحذف وحقول مخفية intake[damage][…]، و$print: بلا تفاعل للطباعة --}}
@php
    $damage = array_values($damage ?? []);
    $editable ??= false;
    $views = \App\Models\WorkOrder::CAR_SVG;
@endphp
<div class="wo-car" @if ($editable) data-car @endif>
    <div class="grid grid-cols-2 gap-2">
        @foreach ($views as $v => [$box, $paths])
            <figure class="relative aspect-[2/1] rounded-xl border border-slate-200 p-1.5 pt-4 dark:border-slate-700 {{ $editable ? 'cursor-crosshair' : '' }}">
                <figcaption class="absolute start-2 top-1 text-[11px] text-slate-500">{{ __(\App\Models\WorkOrder::VIEWS[$v]) }}</figcaption>
                <svg viewBox="{{ $box }}" class="block h-full w-full text-slate-700 dark:text-slate-300" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linejoin="round" data-view="{{ $v }}" role="img" aria-label="{{ __(\App\Models\WorkOrder::VIEWS[$v]) }}">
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
            @foreach ($damage as $i => $d)<li><b class="tabular-nums">{{ $i + 1 }}.</b> {{ __(\App\Models\WorkOrder::VIEWS[$d['v']]) }}@if ($d['note']) — {{ $d['note'] }}@endif</li>@endforeach
        </ol>
    @endif
</div>
