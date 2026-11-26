<x-layouts.app title="الصناديق وأجهزة الشبكة">
    @foreach ($branches as $branch)
        <section class="mb-8">
            <h2 class="mb-3 text-lg font-bold">{{ $branch->name }}</h2>

            <div class="mb-4 grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
                @foreach ($branch->cashRegisters as $register)
                    <div class="card">
                        <div class="flex items-center justify-between">
                            <div class="font-bold">{{ $register->name }} <span class="text-xs font-normal text-slate-500">{{ $register->code }}</span></div>
                            @if ($register->openSession)
                                <span class="badge bg-emerald-100 text-emerald-700 dark:bg-emerald-900/40 dark:text-emerald-300">وردية مفتوحة</span>
                            @else
                                <span class="badge bg-slate-100 text-slate-600 dark:bg-slate-800 dark:text-slate-300">مغلق</span>
                            @endif
                        </div>
                        <dl class="mt-3 grid grid-cols-2 gap-y-1 text-sm">
                            <dt class="text-slate-500">يبيع من</dt><dd>{{ $register->location?->name }}</dd>
                            <dt class="text-slate-500">حساب النقدية</dt><dd>{{ $register->cashAccount->name }}</dd>
                            <dt class="text-slate-500">الطابعة</dt><dd>{{ ['thermal58' => 'حراري 58mm', 'thermal80' => 'حراري 80mm', 'a4' => 'A4'][$register->printer_type] }}</dd>
                            @if ($register->openSession)
                                <dt class="text-slate-500">فتحها</dt><dd>{{ $register->openSession->opener->name }} · {{ $register->openSession->opened_at->format('H:i') }}</dd>
                                <dt class="text-slate-500">رصيد الفتح</dt><dd class="tabular-nums">{{ number_format($register->openSession->opening_cash, 2) }}</dd>
                            @endif
                        </dl>
                    </div>
                @endforeach
            </div>

            <div class="card overflow-x-auto">
                <h3 class="mb-3 font-bold">أجهزة الشبكة</h3>
                <table class="table">
                    <thead><tr><th>الجهاز</th><th>رقم الجهاز (TID)</th><th>رقم التاجر (MID)</th><th>المزود</th><th>السيريال</th><th>الصندوق</th><th>الحساب التابع له</th><th>العمولة</th></tr></thead>
                    <tbody>
                    @forelse ($branch->paymentTerminals as $terminal)
                        <tr>
                            <td class="font-medium">{{ $terminal->name }}</td>
                            <td class="tabular-nums" dir="ltr">{{ $terminal->terminal_id }}</td>
                            <td class="tabular-nums" dir="ltr">{{ $terminal->merchant_id }}</td>
                            <td>{{ $terminal->provider }}</td>
                            <td class="text-slate-500" dir="ltr">{{ $terminal->serial_number }}</td>
                            <td>{{ $terminal->cashRegister?->name ?? '—' }}</td>
                            <td>{{ $terminal->settlementAccount->name }}<div class="text-xs text-slate-500" dir="ltr">{{ $terminal->settlementAccount->iban }}</div></td>
                            <td class="tabular-nums">{{ (float) $terminal->fee_percent }}%</td>
                        </tr>
                    @empty
                        <tr><td colspan="8" class="py-6 text-center text-slate-500">لا توجد أجهزة.</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
        </section>
    @endforeach
</x-layouts.app>
