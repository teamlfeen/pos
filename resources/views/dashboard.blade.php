<x-layouts.app title="الرئيسية">
    @php $methods = \App\Models\CashMovement::METHODS; @endphp
    <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <div class="card">
            <div class="text-sm text-slate-500">الداخل اليوم</div>
            <div class="mt-1 text-2xl font-bold text-emerald-600">{{ number_format($stats['in'], 2) }} <span class="text-sm">ر.س</span></div>
        </div>
        <div class="card">
            <div class="text-sm text-slate-500">الطالع اليوم</div>
            <div class="mt-1 text-2xl font-bold text-rose-600">{{ number_format($stats['out'], 2) }} <span class="text-sm">ر.س</span></div>
        </div>
        <div class="card">
            <div class="text-sm text-slate-500">الفروع / المواقع / الصناديق</div>
            <div class="mt-1 text-2xl font-bold">{{ $stats['branches'] }} / {{ $stats['locations'] }} / {{ $stats['registers'] }}</div>
        </div>
        <a href="{{ route('products') }}" class="card hover:border-amber-400">
            <div class="text-sm text-slate-500">أصناف وصلت حد الطلب</div>
            <div class="mt-1 text-2xl font-bold text-amber-600">{{ $stats['low_stock'] }}</div>
        </a>
    </div>

    <div class="mt-6 grid gap-4 lg:grid-cols-3">
        <div class="card">
            <h2 class="mb-4 font-bold">الداخل اليوم حسب طريقة الدفع</h2>
            @php $max = max(1, $byMethod->max() ?? 0); @endphp
            <div class="space-y-4">
                @foreach ($methods as $key => $label)
                    @php $value = (float) ($byMethod[$key] ?? 0); @endphp
                    <div>
                        <div class="mb-1 flex justify-between text-sm"><span>{{ $label }}</span><span class="font-semibold tabular-nums">{{ number_format($value, 2) }}</span></div>
                        <div class="h-2 rounded-full bg-slate-100 dark:bg-slate-800"><div class="h-2 rounded-full bg-brand-600" style="width: {{ $value / $max * 100 }}%"></div></div>
                    </div>
                @endforeach
            </div>
        </div>

        <div class="card lg:col-span-2">
            <div class="mb-3 flex items-center justify-between">
                <h2 class="font-bold">آخر الحركات</h2>
                <a href="{{ route('cash.index') }}" class="text-sm text-brand-600 hover:underline">عرض الكل</a>
            </div>
            <div class="overflow-x-auto">
                <table class="table">
                    <thead><tr><th>الوقت</th><th>الصندوق</th><th>الطريقة</th><th>الحساب</th><th>البيان</th><th class="text-end">المبلغ</th></tr></thead>
                    <tbody>
                    @forelse ($recent as $m)
                        <tr>
                            <td class="tabular-nums text-slate-500">{{ $m->created_at->format('H:i') }}</td>
                            <td>{{ $m->cashRegister?->name ?? '—' }}</td>
                            <td>{{ $methods[$m->method] }}@if ($m->terminal) <span class="text-xs text-slate-500">({{ $m->terminal->terminal_id }})</span>@endif</td>
                            <td class="text-slate-500">{{ $m->financialAccount->name }}</td>
                            <td>{{ $m->description }}</td>
                            <td @class(['text-end font-semibold tabular-nums', 'text-emerald-600' => $m->direction === 'in', 'text-rose-600' => $m->direction === 'out'])>
                                {{ $m->direction === 'in' ? '+' : '−' }}{{ number_format($m->amount, 2) }}
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="py-6 text-center text-slate-500">لا توجد حركات بعد.</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</x-layouts.app>
