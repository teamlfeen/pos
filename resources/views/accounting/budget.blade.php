@php
    use App\Models\Budget;
    use App\Support\Money;
    $pct = fn ($v) => $v === null ? '—' : ($v > 0 ? '+' : '').$v.'%';
    $tone = fn ($r) => ['text-emerald-600 dark:text-emerald-400' => $r['favorable'] === true, 'text-rose-600 dark:text-rose-400' => $r['favorable'] === false];
    $net = $report['net'];
    $periodLabel = match ($period) {
        'month' => Budget::MONTHS[$from].' '.$budget->year,
        'quarter' => 'الربع '.intdiv($from + 2, 3).' — '.$budget->year,
        'year' => 'سنة '.$budget->year.' كاملة',
        default => 'من بداية '.$budget->year.' حتى '.Budget::MONTHS[$to],
    };
@endphp
<x-layouts.app :title="$budget->name" :subtitle="'الموازنة مقابل الفعلي — '.$periodLabel.($center !== null ? ' — '.$centers[$center] : ' — كل المراكز')">
    <x-slot:actions>
        <a href="{{ route('accounting.budgets') }}" class="btn btn-ghost">→ الموازنات</a>
        <a href="{{ request()->fullUrlWithQuery(['export' => 'xlsx']) }}" class="btn btn-ghost">تصدير Excel</a>
        <button type="button" onclick="print()" class="btn btn-ghost">طباعة</button>
        <a href="{{ route('accounting.budgets.edit', $budget) }}" class="btn btn-primary">{{ $budget->isApproved() ? 'البنود' : 'تعديل البنود' }}</a>
    </x-slot:actions>
    @include('accounting._tabs')

    <form method="GET" class="card mb-4 flex flex-wrap items-end gap-2 !p-3 print:hidden">
        <div><label class="label !text-xs" for="b-center">مركز التكلفة</label><select id="b-center" name="center" class="input !w-60"><option value="">كل المراكز</option>@foreach ($centers as $k => $n)<option value="{{ $k }}" @selected($center === (string) $k)>{{ $n }}</option>@endforeach</select></div>
        <div><label class="label !text-xs" for="b-period">الفترة</label><select id="b-period" name="period" class="input !w-40">
            @foreach (['ytd' => 'من بداية السنة', 'month' => 'شهر', 'quarter' => 'ربع سنة', 'year' => 'السنة كاملة'] as $k => $l)<option value="{{ $k }}" @selected($period === $k)>{{ $l }}</option>@endforeach
        </select></div>
        <div><label class="label !text-xs" for="b-month">حتى / الشهر</label><select id="b-month" name="month" class="input !w-36">@foreach (Budget::MONTHS as $k => $l)<option value="{{ $k }}" @selected($month === $k)>{{ $l }}</option>@endforeach</select></div>
        <button class="btn btn-primary">عرض</button>
        <span class="ms-auto"><span class="{{ $budget->statusBadge() }}">{{ Budget::STATUSES[$budget->status] }}</span></span>
    </form>

    <form method="POST" action="{{ route('accounting.budgets.control', $budget) }}" class="card mb-4 flex flex-wrap items-end gap-2 !p-3 print:hidden">
        @csrf
        <div class="me-2"><div class="font-semibold">رقابة المصروفات</div><div class="text-xs text-slate-500">{{ $budget->isApproved() ? 'تعمل الآن على تسجيل المصروفات في الصندوق.' : 'تبدأ بعد اعتماد الموازنة.' }}</div></div>
        <div><label class="label !text-xs" for="b-control">عند تجاوز موازنة الشهر</label><select id="b-control" name="control" class="input !w-72">@foreach (App\Accounting\Budgets::CONTROLS as $k => $l)<option value="{{ $k }}" @selected($budget->control === $k)>{{ $l }}</option>@endforeach</select></div>
        <div><label class="label !text-xs" for="b-tol">نسبة السماح %</label><input id="b-tol" name="tolerance_pct" type="number" step="0.5" min="0" max="100" value="{{ (float) $budget->tolerance_pct }}" class="input !w-28" dir="ltr"></div>
        <button class="btn btn-ghost">حفظ الرقابة</button>
        @if ($overrides)<a href="{{ route('cash.index', ['category' => 'expense']) }}" class="ms-auto text-sm underline">{{ $overrides }} مصروف سُجّل رغم التجاوز هذه السنة</a>@endif
    </form>

    <div class="mb-4 grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
        <x-stat label="الإيرادات الفعلية" :value="$report['income']['actual']" money :hint="'المخطط '.number_format($report['income']['budget'], 2).' · '.$pct($report['income']['pct'])" :tone="$report['income']['favorable'] === false ? 'bad' : null" />
        <x-stat label="التكاليف والمصروفات الفعلية" :value="$report['cost']['actual']" money :hint="'المخطط '.number_format($report['cost']['budget'], 2).' · '.$pct($report['cost']['pct'])" :tone="$report['cost']['favorable'] === false ? 'bad' : null" />
        <x-stat label="صافي الربح الفعلي" :value="$net['actual']" money :hint="'المخطط '.number_format($net['budget'], 2)" :tone="$net['actual'] < 0 ? 'bad' : 'good'" />
        <x-stat label="انحراف صافي الربح" :value="$net['variance']" money :hint="$pct($net['pct']).($net['favorable'] === null ? '' : ($net['favorable'] ? ' · في صالحك' : ' · ضدك'))" :tone="$net['favorable'] === null ? null : ($net['favorable'] ? 'good' : 'bad')" />
    </div>

    <div class="card mb-6 overflow-x-auto !p-0">
        <table class="table !text-sm">
            <thead><tr><th class="min-w-52">البند</th><th class="text-end">الموازنة</th><th class="text-end">الفعلي</th><th class="text-end">الانحراف</th><th class="text-end">%</th><th class="min-w-36">المحقق من الموازنة</th></tr></thead>
            <tbody>
            @foreach ($report['rows'] as $r)
                @if (isset($r['heading']))
                    <tr><td colspan="6" class="!pt-4 text-xs font-semibold text-slate-500">{{ $r['heading'] }}</td></tr>
                    @continue
                @endif
                <tr @class(['font-semibold bg-slate-50 dark:bg-slate-800/40' => $r['style'] === 'subtotal', 'font-bold border-t-2 border-slate-900 dark:border-white' => $r['style'] === 'total'])>
                    <td @class(['!ps-7' => $r['style'] === 'detail'])>
                        @if ($r['account'])<a href="{{ route('accounting.statement', ['account' => $r['account']->id, 'from' => $report['from'], 'to' => $report['to']]) }}" class="hover:underline">{{ $r['label'] }}</a>@else{{ $r['label'] }}@endif
                    </td>
                    <td class="whitespace-nowrap text-end tabular-nums">{{ Money::show($r['budget']) }}</td>
                    <td class="whitespace-nowrap text-end tabular-nums">{{ Money::show($r['actual']) }}</td>
                    <td @class(['whitespace-nowrap text-end tabular-nums', ...$tone($r)])>{{ Money::show($r['variance']) }}</td>
                    <td @class(['whitespace-nowrap text-end tabular-nums', ...$tone($r)])><bdi dir="ltr">{{ $pct($r['pct']) }}</bdi></td>
                    <td>
                        @if ($r['used'] !== null && $r['style'] !== 'total')
                            <div class="flex items-center gap-2">
                                <div class="h-1.5 flex-1 overflow-hidden rounded-full bg-slate-200 dark:bg-slate-800"><div @class(['h-full rounded-full', 'bg-rose-500' => $r['favorable'] === false && $r['kind'] === 'cost', 'bg-slate-900 dark:bg-white' => ! ($r['favorable'] === false && $r['kind'] === 'cost')]) style="width: {{ min(100, max(0, $r['used'])) }}%"></div></div>
                                <bdi dir="ltr" class="w-12 text-end text-xs text-slate-500 tabular-nums">{{ $r['used'] }}%</bdi>
                            </div>
                        @endif
                    </td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>

    <div class="grid gap-6 xl:grid-cols-2">
        @if ($center === null && count($report['summary']) > 1)
            <div class="card overflow-x-auto !p-0">
                <h2 class="border-b border-slate-200 p-4 font-bold dark:border-slate-800">صافي الربح حسب {{ $budget->scope === 'branch' ? 'الفرع' : 'القسم' }}</h2>
                <table class="table !text-sm">
                    <thead><tr><th>المركز</th><th class="text-end">المخطط</th><th class="text-end">الفعلي</th><th class="text-end">الانحراف</th></tr></thead>
                    <tbody>
                    @foreach (collect($report['summary'])->sortBy('variance') as $s)
                        <tr>
                            <td class="min-w-40"><a href="{{ request()->fullUrlWithQuery(['center' => $s['key']]) }}" class="hover:underline">{{ $s['label'] }}</a></td>
                            <td class="whitespace-nowrap text-end tabular-nums">{{ Money::show($s['budget']) }}</td>
                            <td class="whitespace-nowrap text-end tabular-nums">{{ Money::show($s['actual']) }}</td>
                            <td @class(['whitespace-nowrap text-end tabular-nums', ...$tone($s)])>{{ Money::show($s['variance']) }} <span class="text-xs"><bdi dir="ltr">{{ $pct($s['pct']) }}</bdi></span></td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        @endif
        @if (count($report['months']) > 1)
            <div class="card overflow-x-auto !p-0">
                <h2 class="border-b border-slate-200 p-4 font-bold dark:border-slate-800">صافي الربح شهرياً</h2>
                <table class="table !text-sm">
                    <thead><tr><th>الشهر</th><th class="text-end">المخطط</th><th class="text-end">الفعلي</th><th class="text-end">الانحراف</th></tr></thead>
                    <tbody>
                    @foreach ($report['months'] as $m => $v)
                        @php $d = round($v['actual'] - $v['budget'], 2); @endphp
                        <tr>
                            <td>{{ Budget::MONTHS[$m] }}</td>
                            <td class="whitespace-nowrap text-end tabular-nums">{{ Money::show($v['budget']) }}</td>
                            <td class="whitespace-nowrap text-end tabular-nums">{{ Money::show($v['actual']) }}</td>
                            <td @class(['whitespace-nowrap text-end tabular-nums', 'text-emerald-600 dark:text-emerald-400' => $d > 0, 'text-rose-600 dark:text-rose-400' => $d < 0])>{{ Money::show($d) }}</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>
    <p class="mt-3 text-xs text-slate-500">الانحراف = الفعلي − الموازنة. الأخضر في صالحك (إيراد أعلى أو مصروف أقل)، والأحمر ضدك. الفعلي من قيود الدفاتر (بدون قيود الإقفال)، والقسم/الفرع من سطر القيد.</p>
</x-layouts.app>
