@php $m = \App\Models\CashMovement::METHODS; $f = fn ($v) => number_format((float) $v, 2); @endphp
<x-layouts.app :title="'وردية '.$session->cashRegister->name">
    <div class="mb-4 text-sm text-slate-500">{{ $session->cashRegister->branch->name }} · فتحها {{ $session->opener->name }} {{ $session->opened_at->timezone(config('app.display_timezone'))->format('Y-m-d H:i') }}
        @if ($session->closed_at) · أغلقها {{ $session->closer?->name }} {{ $session->closed_at->timezone(config('app.display_timezone'))->format('Y-m-d H:i') }}@endif</div>
    @if ($errors->any())<div class="mb-4 rounded-xl bg-red-50 p-3 text-sm text-red-700 dark:bg-red-950 dark:text-red-300">@foreach ($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>@endif

    <div class="mb-6 grid gap-4 sm:grid-cols-4">
        <div class="card"><div class="text-sm text-slate-500">المبيعات</div><div class="text-2xl font-bold tabular-nums">{{ $f($summary['sales']['total']) }}</div><div class="text-xs text-slate-500">{{ $summary['sales']['count'] }} فاتورة · ضريبة {{ $f($summary['sales']['vat']) }}</div></div>
        <div class="card"><div class="text-sm text-slate-500">المرتجعات</div><div class="text-2xl font-bold tabular-nums text-rose-600">{{ $f($summary['returns']['total']) }}</div><div class="text-xs text-slate-500">{{ $summary['returns']['count'] }} إشعار</div></div>
        <div class="card"><div class="text-sm text-slate-500">العهدة الافتتاحية</div><div class="text-2xl font-bold tabular-nums">{{ $f($summary['opening_cash']) }}</div></div>
        <div class="card"><div class="text-sm text-slate-500">النقد المتوقع بالدرج</div><div class="text-2xl font-bold tabular-nums">{{ $f($summary['expected_cash']) }}</div>
            @isset($summary['difference'])<div @class(['text-sm font-semibold', 'text-rose-600' => $summary['difference'] < 0, 'text-emerald-600' => $summary['difference'] >= 0])>الفرق {{ $f($summary['difference']) }}</div>@endisset</div>
    </div>

    <div class="grid gap-6 xl:grid-cols-3">
        <div class="card xl:col-span-2">
            <div class="mb-2 font-bold">حسب طريقة الدفع</div>
            <table class="table">
                <thead><tr><th>الطريقة</th><th>داخل</th><th>طالع</th><th class="text-end">الصافي</th></tr></thead>
                <tbody>@foreach ($summary['methods'] as $k => $row)<tr><td>{{ $m[$k] }}</td><td class="tabular-nums text-emerald-600">{{ $f($row['in']) }}</td><td class="tabular-nums text-rose-600">{{ $f($row['out']) }}</td><td class="text-end font-semibold tabular-nums">{{ $f($row['net']) }}</td></tr>@endforeach</tbody>
            </table>
            <div class="mb-2 mt-6 font-bold">أجهزة الشبكة</div>
            <table class="table">
                <thead><tr><th>الجهاز</th><th>TID</th><th>عدد العمليات</th><th class="text-end">الصافي</th></tr></thead>
                <tbody>
                @forelse ($summary['terminals'] as $t)<tr><td>{{ $t['terminal'] }}</td><td dir="ltr" class="text-start">{{ $t['tid'] }}</td><td>{{ $t['count'] }}</td><td class="text-end font-semibold tabular-nums">{{ $f($t['in'] - $t['out']) }}</td></tr>
                @empty<tr><td colspan="4" class="py-4 text-center text-slate-500">لا توجد عمليات شبكة.</td></tr>@endforelse
                </tbody>
            </table>
        </div>

        @if ($session->isOpen())
            <form method="POST" action="{{ route('sessions.close', $session) }}" class="card h-fit space-y-3">
                @csrf
                <div class="font-bold">إغلاق الوردية</div>
                <div><label class="label">النقد المعدود فعلياً</label><input name="counted_cash" type="number" step="0.01" min="0" required class="input text-lg"></div>
                <div><label class="label">ملاحظات</label><textarea name="notes" class="input" rows="2"></textarea></div>
                <button class="btn btn-primary w-full" onclick="return confirm('إغلاق الوردية؟')">إغلاق وطباعة الملخص</button>
            </form>
        @else
            <div class="card h-fit space-y-2">
                <div class="font-bold">ملخص الإغلاق</div>
                <div class="flex justify-between text-sm"><span>المعدود</span><span class="tabular-nums">{{ $f($session->counted_cash) }}</span></div>
                <div class="flex justify-between text-sm"><span>المتوقع</span><span class="tabular-nums">{{ $f($session->expected_cash) }}</span></div>
                @if ($session->notes)<div class="text-sm text-slate-500">{{ $session->notes }}</div>@endif
                <button type="button" class="btn btn-ghost w-full" onclick="print()">طباعة</button>
            </div>
        @endif
    </div>
</x-layouts.app>
