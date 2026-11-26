<x-layouts.app title="الصناديق وأجهزة الشبكة">
    @if ($errors->any())
        <div class="mb-4 rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-800 dark:border-rose-900 dark:bg-rose-950 dark:text-rose-200">{{ $errors->first() }}</div>
    @endif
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
                    <thead><tr><th>الجهاز</th><th>رقم الجهاز (TID)</th><th>رقم التاجر (MID)</th><th>المزود</th><th>السيريال</th><th>الصندوق</th><th>الحساب التابع له</th><th>العمولة</th><th>الربط بالصندوق</th></tr></thead>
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
                            <td class="min-w-56">
                                @if ($terminal->isIntegrated())
                                    <span class="badge bg-emerald-100 text-emerald-700 dark:bg-emerald-900/40 dark:text-emerald-300">مربوط · {{ \App\Payments\Terminals\TerminalManager::DRIVERS[$terminal->driver] ?? $terminal->driver }}</span>
                                    <form method="POST" action="{{ route('terminals.charge', $terminal) }}" class="mt-2 flex gap-1">
                                        @csrf
                                        <input name="amount" type="number" step="0.01" min="0.01" class="input py-1" placeholder="المبلغ" required dir="ltr">
                                        <button class="btn btn-primary shrink-0 py-1">إرسال للجهاز</button>
                                    </form>
                                @else
                                    <span class="badge bg-slate-100 text-slate-600 dark:bg-slate-800 dark:text-slate-300">يدوي</span>
                                    <div class="mt-1 text-xs text-slate-500">الكاشير يدخل المبلغ في الجهاز ويسجّل رقم العملية.</div>
                                @endif
                            </td>
                        </tr>
                        @if ($terminal->transactions->isNotEmpty())
                            <tr>
                                <td colspan="9" class="bg-slate-50 dark:bg-slate-950/40">
                                    <div class="mb-1 text-xs font-semibold text-slate-500">آخر عمليات {{ $terminal->name }}</div>
                                    <div class="flex flex-wrap gap-2 text-xs">
                                        @foreach ($terminal->transactions as $tx)
                                            <span @class(['badge px-2 py-1', 'bg-emerald-100 text-emerald-700 dark:bg-emerald-900/40 dark:text-emerald-300' => $tx->status === 'approved', 'bg-rose-100 text-rose-700 dark:bg-rose-900/40 dark:text-rose-300' => $tx->status !== 'approved'])>
                                                {{ $tx->created_at->format('H:i') }} · {{ number_format($tx->amount, 2) }} · {{ \App\Models\TerminalTransaction::STATUSES[$tx->status] }}@if ($tx->rrn) · RRN {{ $tx->rrn }}@endif
                                            </span>
                                        @endforeach
                                    </div>
                                </td>
                            </tr>
                        @endif
                    @empty
                        <tr><td colspan="9" class="py-6 text-center text-slate-500">لا توجد أجهزة.</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
        </section>
    @endforeach
</x-layouts.app>
