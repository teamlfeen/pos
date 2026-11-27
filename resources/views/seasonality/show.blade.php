@php
    use App\Services\Seasonality as S;
    $qty = fn ($v) => rtrim(rtrim(number_format((float) $v, 1), '0'), '.') ?: '0';
    $months = fn (array $ms) => collect($ms)->map(fn ($m) => S::MONTHS[$m])->join('، ');
    $ok = $p['status'] === 'ok';
    $cur = (int) now(config('app.display_timezone'))->format('n');
    $maxAvg = $ok ? max(0.01, max($p['avg'])) : 1;
    $tail = array_slice($series, -25, 25, true);
    $maxTail = max(0.01, ...array_values($tail ?: [0]));
    $curYm = now(config('app.display_timezone'))->format('Y-m');
    $ym = fn (string $k) => S::MONTHS[(int) substr($k, 5, 2)].' '.substr($k, 0, 4);
@endphp
<x-layouts.app :title="'موسمية: '.$product->name">
    <x-slot:actions><a href="{{ route('seasonality.index', ['location' => $location?->id]) }}" class="btn btn-ghost">← موسمية المبيعات</a></x-slot:actions>

    <form class="mb-4 flex flex-wrap items-end gap-2">
        <div><label class="label">الموقع</label><select name="location" class="input !py-1.5 text-sm" onchange="this.form.submit()"><option value="">كل المواقع</option>@foreach ($locations as $l)<option value="{{ $l->id }}" @selected($location?->id === $l->id)>{{ $l->branch->code }} · {{ $l->name }}</option>@endforeach</select></div>
    </form>

    <div class="mb-4 grid grid-cols-2 gap-3 xl:grid-cols-4">
        <x-stat label="المتوسط الشهري" :value="$qty($p['monthly'])" :hint="$p['span'] ? 'من '.$p['span'].' '.($p['span'] > 10 ? 'شهرًا' : 'أشهر').' مكتملة' : 'لا توجد أشهر مكتملة'" />
        <x-stat label="أشهر الذروة" :value="$p['peaks'] ? $months($p['peaks']) : '—'" :hint="$ok ? 'أعلى من المعتاد بـ 30% فأكثر' : 'تلزم 12 شهرًا'" />
        <x-stat label="أفضل وقت للطلب" :value="$p['order_months'] ? $months($p['order_months']) : '—'" hint="الشهر الذي يسبق الذروة" />
        <x-stat label="مقارنة بالعام الماضي" :value="$p['yoy'] === null ? '—' : ($p['yoy'] > 0 ? '+' : '').$p['yoy'].'%'" hint="آخر 3 أشهر مقابل نفسها قبل عام" />
    </div>

    <div class="grid gap-4 lg:grid-cols-5">
        <div class="card min-w-0 lg:col-span-2">
            <h2 class="mb-3 font-bold">التوصيات</h2>
            @if ($ok)
                <ul class="space-y-3 text-sm leading-6">
                    <li><span class="font-semibold">الإجراء الآن:</span> {{ S::ACTIONS[$p['action']] }}@if ($p['action_note']) — {{ $p['action_note'] }}@endif.</li>
                    @if ($p['peaks'])
                        <li><span class="font-semibold">يُباع أكثر في</span> {{ $months($p['peaks']) }}، بمتوسط {{ $qty(collect($p['peaks'])->avg(fn ($m) => $p['avg'][$m])) }} شهريًا مقابل {{ $qty($p['monthly']) }} في الشهر المعتاد.</li>
                        <li><span class="font-semibold">اطلبه في</span> {{ $months($p['order_months']) }} لتصل البضاعة قبل بداية الذروة، ووفّر مخزونًا أكبر طوال أشهر الذروة.</li>
                    @else
                        <li>لا توجد أشهر ذروة واضحة — الطلب على الصنف مستقر نسبيًا طوال السنة.</li>
                    @endif
                    @foreach ($p['hijri'] as $e => $l)
                        <li><span class="font-semibold">مرتبط بموسم {{ \App\Support\HijriSeasons::EVENTS[$e] }}:</span> يرتفع البيع فيه {{ round(($l['lift'] - 1) * 100) }}% عن الأشهر العادية. الموسم القادم يبدأ نحو {{ S::day($l['start']) }}، فاطلب قبل {{ S::day($l['order_by']) }}.</li>
                    @endforeach
                    @if ($p['lows'])
                        <li><span class="font-semibold">خفّض الكميات في</span> {{ $months($p['lows']) }}، فالمتوسط فيها {{ $qty(collect($p['lows'])->avg(fn ($m) => $p['avg'][$m])) }} شهريًا فقط.</li>
                    @endif
                </ul>
            @else
                <p class="text-sm text-slate-500">{{ $p['status'] === 'short' ? 'لا تكفي البيانات لتحديد الموسمية: توجد مبيعات '.$p['span'].' '.($p['span'] > 10 ? 'شهرًا' : 'أشهر').' فقط، وتلزم 12 شهرًا مكتملة. استورد مبيعات الأشهر السابقة من نظامك القديم لتظهر النتيجة الآن.' : 'لا توجد مبيعات مكتملة لهذا الصنف بعد.' }}</p>
            @endif
            @if ($p['forecast'])
                <h3 class="mb-2 mt-5 text-sm font-semibold text-slate-500">التوقع للأشهر القادمة</h3>
                <table class="table text-sm">
                    <tbody>
                    @foreach ($p['forecast'] as $k => $v)
                        <tr><td>{{ $ym($k) }}</td><td class="text-end font-semibold tabular-nums">{{ $qty($v) }}</td></tr>
                    @endforeach
                    </tbody>
                </table>
            @endif
        </div>

        <div class="card min-w-0 lg:col-span-3">
            <h2 class="mb-1 font-bold">متوسط المبيعات في كل شهر</h2>
            <p class="mb-3 text-xs text-slate-500">متوسط الكمية المباعة في الشهر نفسه عبر السنوات، والمستوى مقارنة بالمتوسط العام.</p>
            @if ($ok)
                <div class="space-y-1.5 text-slate-900 dark:text-white">
                    @foreach (S::MONTHS as $m => $name)
                        <div class="grid grid-cols-[4.5rem_1fr_3rem_3.5rem] items-center gap-2 text-sm" title="{{ $name }}: متوسط {{ $qty($p['avg'][$m]) }} (×{{ number_format($p['index'][$m], 2) }})">
                            <span @class(['font-semibold' => $m === $cur])>{{ $name }}</span>
                            <span class="h-4 rounded-sm bg-slate-100 dark:bg-slate-800"><span class="block h-full rounded-sm" style="width: {{ max(2, round($p['avg'][$m] / $maxAvg * 100)) }}%; background: color-mix(in srgb, currentColor {{ in_array($p['levels'][$m], ['peak', 'high'], true) ? 100 : 45 }}%, transparent)"></span></span>
                            <span class="text-end tabular-nums">{{ $qty($p['avg'][$m]) }}</span>
                            <span @class(['text-xs', 'font-semibold' => $p['levels'][$m] === 'peak', 'text-slate-500' => $p['levels'][$m] !== 'peak'])>{{ S::LEVELS[$p['levels'][$m]] }}</span>
                        </div>
                    @endforeach
                </div>
            @else
                <p class="text-sm text-slate-500">يظهر بعد 12 شهرًا من المبيعات.</p>
            @endif
        </div>
    </div>

    @if ($tail)
        <div class="card mt-4 min-w-0">
            <h2 class="mb-3 font-bold">المبيعات الشهرية الفعلية</h2>
            <div class="flex h-36 items-end gap-1 text-slate-900 dark:text-white" role="img" aria-label="المبيعات الشهرية">
                @foreach ($tail as $k => $v)
                    <span class="group relative flex h-full flex-1 items-end" title="{{ $ym($k) }}: {{ $qty($v) }}">
                        <span class="block w-full rounded-t" style="height: {{ max(1, round(max(0, $v) / $maxTail * 100)) }}%; background: color-mix(in srgb, currentColor {{ $k === $curYm ? 35 : 85 }}%, transparent)"></span>
                    </span>
                @endforeach
            </div>
            <div class="mt-1 flex justify-between text-[11px] text-slate-500"><span>{{ $ym(array_key_first($tail)) }}</span><span>{{ $ym(array_key_last($tail)) }}{{ array_key_last($tail) === $curYm ? ' (حتى الآن)' : '' }}</span></div>
        </div>
    @endif
</x-layouts.app>
