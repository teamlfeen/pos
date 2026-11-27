@php use App\Support\Money; @endphp
<x-layouts.app title="المحاسبة" subtitle="تُسجَّل القيود تلقائيًا من البيع والمرتجعات والمشتريات وحركات الصندوق والرواتب والمخزون — ويمكنك إضافة قيود يدوية.">
    <x-slot:actions>
        <a href="{{ route('accounting.journal', ['new' => 1]) }}" class="btn btn-primary">+ قيد يدوي</a>
        @if (auth()->user()->isOwner())
            <form method="POST" action="{{ route('accounting.rebuild') }}" onsubmit="return confirm('إعادة ترحيل كل القيود التلقائية من المستندات؟ لن تتأثر القيود اليدوية.')">@csrf<button class="btn btn-ghost">إعادة الترحيل</button></form>
        @endif
    </x-slot:actions>
    @include('accounting._tabs')

    <x-filter-bar :range="$range" :keep="['branch' => request('branch')]" />

    <div class="mb-4 grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
        <x-stat label="صافي المبيعات" :value="$income['sales']['total']" money :hint="$range->label()" />
        <x-stat label="مجمل الربح" :value="$income['gross']" money :hint="$income['margin'] !== null ? 'هامش '.$income['margin'].'%' : null" />
        <x-stat label="المصروفات التشغيلية" :value="$income['opex']['total'] + $income['bank']['total']" money />
        <x-stat label="صافي الربح" :value="$income['netProfit']" money :tone="$income['netProfit'] < 0 ? 'bad' : 'good'" :hint="$income['netMargin'] !== null ? 'هامش صافي '.$income['netMargin'].'%' : null" />
    </div>

    <h2 class="mb-2 text-sm font-semibold text-slate-500">الأرصدة في {{ $range->to->toDateString() }}</h2>
    <div class="mb-6 grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
        @foreach ([
            ['النقدية والمحافظ', $kpi['cash'], '1101', null],
            ['البنوك', $kpi['bank'], '1102', null],
            ['العملاء (مستحق لنا)', $kpi['receivable'], 'receivable', null],
            ['الموردون (مستحق علينا)', $kpi['payable'], 'payable', null],
            ['المخزون بالتكلفة', $kpi['inventory'], 'inventory', null],
            ['ضريبة القيمة المضافة المستحقة', $kpi['vat'], null, 'المخرجات − المدخلات'],
            ['رواتب وتأمينات مستحقة', $kpi['salaries'], 'salaries_payable', null],
        ] as [$label, $value, $key, $hint])
            @php $acc = $key ? \App\Models\LedgerAccount::where('establishment_id', auth()->user()->establishment_id)->where(fn ($q) => $q->where('system_key', $key)->orWhere('code', $key))->first() : null; @endphp
            <a @if ($acc) href="{{ route('accounting.statement', ['account' => $acc->id] + request()->only('branch')) }}" @endif class="card !p-4 transition hover:border-slate-400">
                <div class="text-xs font-medium text-slate-500">{{ $label }}</div>
                <div class="mt-1 text-xl font-bold">{{ Money::show($value, false) }}</div>
                <div class="mt-0.5 text-xs text-slate-500">{{ $hint ?? ($acc ? 'كشف الحساب ←' : '') }}</div>
            </a>
        @endforeach
        <div @class(['card !p-4', '!border-rose-400' => ! $sheet['balanced']])>
            <div class="text-xs font-medium text-slate-500">توازن الميزانية</div>
            <div class="mt-1 text-xl font-bold">{{ $sheet['balanced'] ? 'متوازنة ✓' : 'غير متوازنة' }}</div>
            <div class="mt-0.5 text-xs text-slate-500">الأصول {{ number_format($sheet['assets']['total'], 2) }}</div>
        </div>
    </div>

    @php $bad = collect($audit)->where('ok', false); @endphp
    <details @class(['card mb-4 !p-4', '!border-rose-400' => $bad->isNotEmpty()]) @if ($bad->isNotEmpty()) open @endif>
        <summary class="flex cursor-pointer list-none items-center justify-between gap-2">
            <span class="font-bold">سلامة الدفاتر</span>
            <span @class(['badge whitespace-nowrap', 'badge-good' => $bad->isEmpty(), 'badge-bad' => $bad->isNotEmpty()])>{{ $bad->isEmpty() ? 'كل الفحوص سليمة ✓ ('.count($audit).')' : $bad->count().' فحص يحتاج مراجعة' }}</span>
        </summary>
        <p class="mt-2 text-xs text-slate-500">مقارنة الدفاتر بالأرصدة الفعلية في النظام (كل الفروع): توازن القيود، والمستندات بدون قيد، والذمم، والمخزون، وبطاقات الهدايا، والعربون.
            {{ $auditLast ? 'آخر فحص تلقائي: '.\Illuminate\Support\Carbon::parse($auditLast['at'])->timezone(config('app.display_timezone'))->format('Y-m-d H:i').'.' : '' }} يعمل الفحص تلقائيًا كل يوم الساعة 3:00 فجرًا، ويصل إشعار إلى أصحاب صلاحية المحاسبة عند ظهور فرق.</p>
        <div class="mt-3 overflow-x-auto">
            <table class="table">
                <thead><tr><th>الفحص</th><th class="text-end">الدفاتر</th><th class="text-end">الفعلي</th><th class="text-end">الفرق</th><th>النتيجة</th></tr></thead>
                <tbody>
                @foreach ($audit as $c)
                    <tr>
                        <td class="min-w-48"><div class="font-medium">{{ $c['label'] }}</div><div class="text-xs text-slate-500">{{ $c['note'] }}</div></td>
                        <td class="whitespace-nowrap text-end tabular-nums">{{ $c['ledger'] !== null ? number_format($c['ledger'], 2) : '—' }}</td>
                        <td class="whitespace-nowrap text-end tabular-nums">{{ $c['actual'] !== null ? number_format($c['actual'], 2) : '—' }}</td>
                        <td @class(['whitespace-nowrap text-end tabular-nums', 'font-semibold text-rose-600 dark:text-rose-400' => ! $c['ok'] && $c['diff'] !== null])>{{ $c['diff'] !== null ? number_format($c['diff'], 2) : '—' }}</td>
                        <td><span @class(['badge whitespace-nowrap', 'badge-good' => $c['ok'], 'badge-bad' => ! $c['ok']])>{{ $c['ok'] ? 'سليم' : 'راجع' }}</span></td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
    </details>

    <div class="grid gap-4 lg:grid-cols-3">
        <div class="card lg:col-span-2">
            <div class="mb-3 flex items-center justify-between"><h2 class="font-bold">آخر القيود</h2><a href="{{ route('accounting.journal', request()->only('branch')) }}" class="text-sm text-slate-500 hover:underline">دفتر اليومية ←</a></div>
            <div class="overflow-x-auto">
                <table class="table">
                    <thead><tr><th>القيد</th><th>التاريخ</th><th>البيان</th><th class="text-end">المبلغ</th></tr></thead>
                    <tbody>
                    @forelse ($recent as $e)
                        <tr>
                            <td class="whitespace-nowrap"><a href="{{ route('accounting.entries.show', $e) }}" class="font-medium hover:underline" dir="ltr">{{ $e->number }}</a><div class="text-xs text-slate-500">{{ $e->typeLabel() }}</div></td>
                            <td class="whitespace-nowrap tabular-nums text-slate-500">{{ $e->entry_date->toDateString() }}</td>
                            <td class="max-w-md"><div class="truncate">{{ $e->description }}</div></td>
                            <td class="text-end font-semibold">{{ Money::show($e->total) }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="py-6 text-center text-slate-500">لا توجد قيود بعد.</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
        </div>
        <div class="space-y-4">
            <div class="card">
                <h2 class="mb-3 font-bold">قيود الفترة</h2>
                <dl class="space-y-2 text-sm">
                    @foreach (\App\Models\JournalEntry::KINDS as $k => $label)
                        <div class="flex justify-between"><dt class="text-slate-500">{{ $label }}</dt><dd class="font-semibold tabular-nums">{{ $counts[$k] ?? 0 }}</dd></div>
                    @endforeach
                </dl>
            </div>
            <div class="card">
                <h2 class="mb-1 font-bold">إقفال الدفاتر</h2>
                <p class="mb-3 text-xs text-slate-500">بعد الإقفال لا يمكن إضافة قيد يدوي أو عكس قيد بتاريخ يسبق التاريخ المحدد (مثلًا بعد تقديم إقرار الضريبة).</p>
                @if (auth()->user()->isOwner())
                    <form method="POST" action="{{ route('accounting.lock') }}" class="flex flex-wrap items-end gap-2">@csrf
                        <div class="flex-1"><label class="label !text-xs">مقفلة حتى</label><input type="date" name="books_locked_until" value="{{ $locked ? \Illuminate\Support\Carbon::parse($locked)->toDateString() : '' }}" max="{{ now(config('app.display_timezone'))->toDateString() }}" class="input"></div>
                        <button class="btn btn-ghost">حفظ</button>
                    </form>
                @else
                    <div class="text-sm">{{ $locked ? 'مقفلة حتى '.\Illuminate\Support\Carbon::parse($locked)->toDateString() : 'غير مقفلة' }}</div>
                @endif
            </div>
        </div>
    </div>
</x-layouts.app>
