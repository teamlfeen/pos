@php
    $f = fn ($v) => number_format((float) $v, 2);
    $delta = function ($cur, $prev) {
        if ($prev == 0) { return null; }
        return ($cur - $prev) / abs($prev) * 100;
    };
    $maxDay = max(1, $chart->max('total'));
    $methodMax = max(1, $methods->max('in'));
@endphp
<x-layouts.app title="لوحة المعلومات">
    {{-- الفلاتر في صف واحد فوق كل شي --}}
    <form method="GET" class="card mb-6 flex flex-wrap items-center gap-2 !p-3">
        <div class="flex flex-wrap gap-1 rounded-xl bg-slate-100 p-1 dark:bg-slate-800">
            @foreach ($presets as $key => $label)
                <a href="{{ route('dashboard', array_filter(['range' => $key, 'branch_id' => $filters['branch_id']])) }}" @class(['rounded-lg px-3 py-1.5 text-sm', 'bg-white font-semibold shadow-sm dark:bg-slate-950' => $filters['range'] === $key, 'text-slate-500 hover:text-slate-900 dark:hover:text-white' => $filters['range'] !== $key])>{{ $label }}</a>
            @endforeach
        </div>
        <input type="date" name="from" value="{{ $filters['from'] }}" class="input w-40" title="من">
        <input type="date" name="to" value="{{ $filters['to'] }}" class="input w-40" title="إلى">
        <select name="branch_id" class="input w-52" onchange="this.form.submit()">
            <option value="">كل الفروع</option>
            @foreach ($branches as $b)<option value="{{ $b->id }}" @selected($filters['branch_id'] == $b->id)>{{ $b->name }}</option>@endforeach
        </select>
        <button class="btn btn-primary">عرض</button>
    </form>

    {{-- المؤشرات --}}
    <div class="mb-6 grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        @foreach ([
            ['صافي المبيعات', $current['net'], $previous['net'], true],
            ['عدد الفواتير', $current['count'], $previous['count'], false],
            ['متوسط الفاتورة', $current['avg'], $previous['avg'], true],
            ['مجمل الربح', $grossProfit, null, true],
        ] as [$label, $value, $prev, $money])
            @php $d = $prev !== null ? $delta($value, $prev) : null; @endphp
            <div class="card !p-5">
                <div class="text-xs font-medium text-slate-500">{{ $label }}</div>
                <div class="mt-2 text-3xl font-bold tabular-nums tracking-tight">{{ $money ? $f($value) : $value }}</div>
                <div class="mt-1 text-xs text-slate-500">
                    @if ($label === 'مجمل الربح')
                        هامش {{ $margin !== null ? number_format($margin, 1).'%' : '—' }} · قبل الضريبة
                    @elseif ($d !== null)
                        <span @class(['font-semibold', 'text-emerald-600 dark:text-emerald-400' => $d >= 0, 'text-rose-600 dark:text-rose-400' => $d < 0])>{{ $d >= 0 ? '▲' : '▼' }} {{ number_format(abs($d), 1) }}%</span> عن الفترة السابقة
                    @else
                        لا توجد فترة سابقة للمقارنة
                    @endif
                </div>
            </div>
        @endforeach
    </div>
    <div class="mb-6 grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <x-stat label="المرتجعات" :value="$current['returns']" money tone="bad" />
        <x-stat label="ضريبة القيمة المضافة المستحقة" :value="$current['vat']" money />
        <x-stat label="مستحق لنا من العملاء" :value="$receivables" money tone="warn" :hint="'مستحق للموردين '.$f($payables)" />
        <x-stat label="طلبات فواتير بانتظار الصندوق" :value="$pendingRequests" :tone="$pendingRequests ? 'warn' : null" />
    </div>

    <div class="mb-6 grid gap-6 xl:grid-cols-3">
        {{-- اتجاه المبيعات: سلسلة وحدة، فالعنوان يسمّيها بدون مفتاح ألوان --}}
        <div class="card xl:col-span-2">
            <div class="mb-4 flex items-baseline justify-between">
                <h2 class="font-bold">المبيعات اليومية</h2>
                <span class="text-xs text-slate-500">{{ $chart->first()['label'] }} — {{ $chart->last()['label'] }}</span>
            </div>
            <div class="relative h-56">
                <div class="pointer-events-none absolute inset-0 flex flex-col justify-between">
                    @foreach ([1, 0.5, 0] as $g)
                        <div class="flex items-center gap-2 text-[10px] text-slate-400"><span class="w-12 text-start tabular-nums">{{ number_format($maxDay * $g, 0) }}</span><div class="h-px flex-1 bg-slate-100 dark:bg-slate-800"></div></div>
                    @endforeach
                </div>
                <div class="absolute inset-y-0 end-0 start-14 flex items-end gap-[2px]">
                    @foreach ($chart as $day)
                        <div class="group relative flex h-full flex-1 items-end justify-center">
                            <div class="w-full max-w-7 rounded-t-[4px] bg-brand-600 transition-opacity group-hover:opacity-70" style="height: {{ max($day['total'] > 0 ? 2 : 0, $day['total'] / $maxDay * 100) }}%"></div>
                            <div class="pointer-events-none absolute bottom-full z-10 mb-1 hidden whitespace-nowrap rounded-lg border border-slate-200 bg-white px-3 py-2 text-xs shadow-lg group-hover:block dark:border-slate-700 dark:bg-slate-900">
                                <div class="font-semibold">{{ $day['date'] }}</div>
                                <div class="tabular-nums">{{ $f($day['total']) }} · {{ $day['count'] }} فاتورة</div>
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>
            <div class="ms-14 mt-2 flex gap-[2px] text-[10px] text-slate-400">
                @foreach ($chart as $i => $day)<div class="flex-1 text-center">{{ $i % max(1, intdiv($chart->count(), 7)) === 0 ? $day['label'] : '' }}</div>@endforeach
            </div>
        </div>

        <div class="card">
            <h2 class="mb-4 font-bold">الداخل حسب طريقة الدفع</h2>
            <div class="space-y-4">
                @foreach ($methods as $m)
                    <div>
                        <div class="mb-1 flex justify-between text-sm"><span>{{ $m['label'] }}</span><span class="font-semibold tabular-nums">{{ $f($m['in']) }}</span></div>
                        <div class="h-2 rounded-full bg-slate-100 dark:bg-slate-800"><div class="h-2 rounded-full bg-brand-600" style="width: {{ $m['in'] / $methodMax * 100 }}%"></div></div>
                        @if ($m['out'] > 0)<div class="mt-1 text-xs text-slate-500">طالع {{ $f($m['out']) }} · صافي {{ $f($m['in'] - $m['out']) }}</div>@endif
                    </div>
                @endforeach
            </div>
            <div class="mt-6 border-t border-slate-200 pt-4 dark:border-slate-800">
                <div class="mb-2 text-sm font-semibold">الورديات المفتوحة ({{ $openSessions->count() }})</div>
                @forelse ($openSessions as $s)
                    <a href="{{ route('sessions.show', $s) }}" class="flex justify-between py-1 text-sm hover:underline"><span>{{ $s->cashRegister->branch->code }} · {{ $s->cashRegister->name }}</span><span class="text-slate-500">{{ $s->opener->name }} · {{ $s->opened_at->format('H:i') }}</span></a>
                @empty
                    <div class="text-sm text-slate-500">لا توجد ورديات مفتوحة.</div>
                @endforelse
            </div>
        </div>
    </div>

    <div class="mb-6 grid gap-6 lg:grid-cols-3">
        <div class="card">
            <h2 class="mb-3 font-bold">المبيعات حسب الفرع</h2>
            <table class="table"><tbody>
                @forelse ($byBranch as $r)<tr><td>{{ $r->n }}</td><td class="text-slate-500">{{ $r->c }} فاتورة</td><td class="text-end font-semibold tabular-nums">{{ $f($r->t) }}</td></tr>
                @empty<tr><td class="py-4 text-center text-slate-500">لا توجد مبيعات في الفترة.</td></tr>@endforelse
            </tbody></table>
        </div>
        <div class="card">
            <h2 class="mb-3 font-bold">الأصناف الأكثر مبيعاً</h2>
            <table class="table"><tbody>
                @forelse ($topProducts as $r)<tr><td>{{ $r->n }}</td><td class="text-slate-500 tabular-nums">{{ (float) $r->q }}</td><td class="text-end font-semibold tabular-nums">{{ $f($r->t) }}</td></tr>
                @empty<tr><td class="py-4 text-center text-slate-500">لا توجد مبيعات في الفترة.</td></tr>@endforelse
            </tbody></table>
        </div>
        <div class="card">
            <h2 class="mb-3 font-bold">أداء الكاشير</h2>
            <table class="table"><tbody>
                @forelse ($byCashier as $r)<tr><td>{{ $r->n }}</td><td class="text-slate-500">{{ $r->c }} فاتورة</td><td class="text-end font-semibold tabular-nums">{{ $f($r->t) }}</td></tr>
                @empty<tr><td class="py-4 text-center text-slate-500">لا توجد مبيعات في الفترة.</td></tr>@endforelse
            </tbody></table>
        </div>
    </div>

    <div class="grid gap-6 xl:grid-cols-3">
        <div class="card overflow-x-auto xl:col-span-2">
            <div class="mb-3 flex items-center justify-between"><h2 class="font-bold">آخر حركات الصندوق</h2><a href="{{ route('cash.index') }}" class="text-sm text-slate-500 hover:underline">عرض الكل</a></div>
            <table class="table">
                <thead><tr><th>الوقت</th><th>الصندوق</th><th>الطريقة</th><th>الحساب</th><th>البيان</th><th class="text-end">المبلغ</th></tr></thead>
                <tbody>
                @forelse ($recent as $m)
                    <tr>
                        <td class="whitespace-nowrap tabular-nums text-slate-500">{{ $m->created_at->format('m-d H:i') }}</td>
                        <td>{{ $m->cashRegister?->name ?? '—' }}</td>
                        <td>{{ \App\Models\CashMovement::METHODS[$m->method] }}@if ($m->terminal)<div class="text-xs text-slate-500" dir="ltr">{{ $m->terminal->terminal_id }}</div>@endif</td>
                        <td class="text-slate-500">{{ $m->financialAccount->name }}</td>
                        <td>{{ $m->description ?? \App\Models\CashMovement::CATEGORIES[$m->category] }}</td>
                        <td @class(['whitespace-nowrap text-end font-semibold tabular-nums', 'text-emerald-600 dark:text-emerald-400' => $m->direction === 'in', 'text-rose-600 dark:text-rose-400' => $m->direction === 'out'])>{{ $m->direction === 'in' ? '+' : '−' }}{{ $f($m->amount) }}</td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="py-6 text-center text-slate-500">لا توجد حركات.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        <div class="card">
            <div class="mb-3 flex items-center justify-between"><h2 class="font-bold">تنبيهات المخزون</h2><a href="{{ route('products', ['low' => 1]) }}" class="text-sm text-slate-500 hover:underline">الكل</a></div>
            @forelse ($lowStock as $s)
                <div class="flex items-center justify-between border-b border-slate-100 py-2 text-sm last:border-0 dark:border-slate-800">
                    <div><div class="font-medium">{{ $s->product }}</div><div class="text-xs text-slate-500">{{ $s->location }} · حد الطلب {{ (float) $s->reorder_level }}</div></div>
                    <span class="badge bg-amber-100 text-amber-700 dark:bg-amber-900/40 dark:text-amber-300">⚠ {{ (float) $s->quantity }}</span>
                </div>
            @empty
                <div class="text-sm text-slate-500">كل الأصناف فوق حد الطلب.</div>
            @endforelse
        </div>
    </div>
</x-layouts.app>
