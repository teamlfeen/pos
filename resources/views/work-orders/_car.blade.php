{{-- رسمة السيارة بأربعة مناظر: النقر يضيف نقطة ضرر مرقّمة (x وy نسبة مئوية من المنظر)، ولكل نقطة ملاحظة.
     $damage: النقاط، و$editable: نقر وحذف وحقول مخفية intake[damage][…]، و$print: بلا تفاعل للطباعة --}}
@php
    $damage = array_values($damage ?? []);
    $editable ??= false;
    $views = [
        'side' => ['0 0 240 110', '<path d="M8 78V62q2-9 22-12l40-6q22-22 52-24h34q22 2 38 22l26 5q12 3 12 14v17z"/><path d="M78 44q18-16 42-17h12v17zM138 27h16q14 1 26 17h-42z"/><path d="M134 27v51M70 78V50"/><circle cx="56" cy="80" r="15"/><circle cx="56" cy="80" r="6"/><circle cx="192" cy="80" r="15"/><circle cx="192" cy="80" r="6"/><path d="M222 58h10M8 64h8"/>'],
        'front' => ['-45 0 240 110', '<path d="M38 18h74l14 32H24z"/><path d="M44 24h62l9 22H35z"/><path d="M14 52h122q6 0 6 8v28H8V60q0-8 6-8z"/><rect x="50" y="64" width="50" height="14" rx="3"/><path d="M16 62h24v8H16zM110 62h24v8h-24z"/><path d="M14 88v14h18V88M118 88v14h18V88"/><path d="M8 52l-6-4M142 52l6-4"/>'],
        'back' => ['-45 0 240 110', '<path d="M38 18h74l14 32H24z"/><path d="M46 24h58l8 20H38z"/><path d="M14 52h122q6 0 6 8v28H8V60q0-8 6-8z"/><rect x="55" y="68" width="40" height="12" rx="2"/><path d="M14 60h28v10H14zM108 60h28v10h-28z"/><path d="M14 88v14h18V88M118 88v14h18V88"/>'],
        'top' => ['0 0 240 110', '<rect x="8" y="14" width="224" height="82" rx="36"/><path d="M62 22q-14 33 0 66M178 22q12 33 0 66"/><path d="M78 20h86v70H78z"/><path d="M62 22l16-2M62 88l16 2M178 22l-14-2M178 88l-14 2"/><path d="M30 30q-10 25 0 50"/>'],
    ];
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
