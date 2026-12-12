{{-- رسم التقرير المخصص (TAS-3128): أعمدة أو خطي أو دائري لأول بُعد وأول مقياس، بدرجات الرمادي ليناسب الوضعين --}}
@php
    use App\Support\ReportFormat as F;
    $data = collect($chart['data']);
    $max = max(0.0001, $data->max(fn ($d) => abs($d[1])));
    $fmt = fn ($v) => F::cell($v, $chart['money'] ? 'money' : 'qty');
    $shades = ['#0f172a', '#475569', '#94a3b8', '#1e293b', '#64748b', '#cbd5e1', '#334155', '#e2e8f0', '#020617', '#78716c', '#a8a29e', '#d6d3d1'];
@endphp
<div class="card mb-4 print:break-inside-avoid" data-chart="{{ $chart['type'] }}">
    <div class="mb-3 text-sm font-semibold">{{ $chart['title'] }}</div>
    @if ($chart['type'] === 'line')
        @php
            $n = max(1, $data->count() - 1);
            $min = min(0, $data->min(fn ($d) => $d[1]));
            $span = max(0.0001, $data->max(fn ($d) => $d[1]) - $min);
            $points = $data->values()->map(fn ($d, $i) => round($i / $n * 600, 1).','.round(190 - ($d[1] - $min) / $span * 180, 1))->implode(' ');
        @endphp
        <svg viewBox="0 0 600 200" class="h-48 w-full text-slate-900 dark:text-white" preserveAspectRatio="none" dir="ltr">
            <polyline points="{{ $points }}" fill="none" stroke="currentColor" stroke-width="2.5" vector-effect="non-scaling-stroke" stroke-linejoin="round"/>
        </svg>
        <div class="mt-1 flex justify-between text-xs text-slate-500" dir="ltr"><span>{{ $data->first()[0] }}</span><span>{{ $data->last()[0] }}</span></div>
    @elseif ($chart['type'] === 'pie')
        @php
            $data = $data->filter(fn ($d) => abs($d[1]) > 0.004)->values();
            $sum = max(0.0001, $data->sum(fn ($d) => abs($d[1])));
            $acc = 0;
            $stops = $data->values()->map(function ($d, $i) use (&$acc, $sum, $shades) { $a = $acc; $acc += abs($d[1]) / $sum * 100; return $shades[$i % 12].' '.round($a, 2).'% '.round($acc, 2).'%'; })->implode(', ');
        @endphp
        <div class="flex flex-wrap items-center gap-6">
            <div class="size-40 shrink-0 rounded-full border border-slate-200 dark:border-slate-700" style="background: conic-gradient({{ $stops }})"></div>
            <ul class="grid min-w-0 flex-1 gap-1 text-sm sm:grid-cols-2">
                @foreach ($data as $i => [$label, $value])
                    <li class="flex min-w-0 items-center gap-2"><span class="size-3 shrink-0 rounded-sm border border-slate-300 dark:border-slate-600" style="background: {{ $shades[$i % 12] }}"></span><span class="truncate">{{ $label }}</span><span class="ms-auto tabular-nums text-slate-500" dir="ltr">{{ round(abs($value) / $sum * 100, 1) }}%</span></li>
                @endforeach
            </ul>
        </div>
    @else
        <div class="space-y-2">
            @foreach ($data as [$label, $value])
                <div class="grid grid-cols-[minmax(0,8rem)_1fr_auto] items-center gap-3 text-sm sm:grid-cols-[minmax(0,12rem)_1fr_auto]">
                    <span class="truncate" title="{{ $label }}">{{ $label }}</span>
                    <div class="h-3 rounded-full bg-slate-100 dark:bg-slate-800"><div @class(['h-3 rounded-full', 'bg-slate-900 dark:bg-white' => $value >= 0, 'bg-rose-500' => $value < 0]) style="width: {{ round(abs($value) / $max * 100, 1) }}%"></div></div>
                    <span class="tabular-nums text-slate-600 dark:text-slate-300" dir="ltr">{{ $fmt($value) }}</span>
                </div>
            @endforeach
        </div>
    @endif
</div>
