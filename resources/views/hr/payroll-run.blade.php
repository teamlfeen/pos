@php
    use App\Models\Attendance;
    use App\Models\FinancialAccount;
    use App\Models\PayrollRun;
    $draft = $run->status === 'draft';
    $iso = fn ($t) => "\u{2066}{$t}\u{2069}";
    $ml = fn ($l) => preg_replace_callback('/^\S+/u', fn ($m) => __($m[0]), (string) $l);
@endphp
<x-layouts.app :title="__('مسير رواتب :month', ['month' => $ml($run->monthLabel())])" :subtitle="$run->number.' · '.($run->branch?->name ?? __('كل الفروع')).' · '.__(PayrollRun::STATUSES[$run->status]).($run->paid_at ? ' '.__('من :account في :date', ['account' => $run->account?->name, 'date' => $iso($run->paid_at->timezone(config('app.display_timezone'))->format('Y-m-d'))]) : '')">
    <x-slot:actions>
        <a href="{{ route('hr.payroll') }}" class="btn btn-ghost">{{ __('→ المسيرات') }}</a>
        <a href="{{ route('hr.payroll.slips', $run) }}" target="_blank" class="btn btn-ghost border border-slate-200 dark:border-slate-700">{{ __('طباعة القسائم') }}</a>
        @if ($draft)
            <form method="POST" action="{{ route('hr.payroll.action', [$run, 'recalculate']) }}">@csrf<button class="btn btn-ghost border border-slate-200 dark:border-slate-700">{{ __('إعادة الحساب') }}</button></form>
            <form method="POST" action="{{ route('hr.payroll.action', [$run, 'delete']) }}" onsubmit="return confirm(@js(__('حذف المسودة؟')))">@csrf<button class="btn btn-ghost">{{ __('حذف') }}</button></form>
            <form method="POST" action="{{ route('hr.payroll.action', [$run, 'approve']) }}" onsubmit="return confirm(@js(__('اعتماد المسير؟ لن يمكنك التعديل بعد ذلك.')))">@csrf<button class="btn btn-primary">{{ __('اعتماد') }}</button></form>
        @elseif ($run->status === 'approved')
            <button type="button" class="btn btn-primary" onclick="document.getElementById('dlg-pay').showModal()">{{ __('صرف الرواتب') }}</button>
        @endif
    </x-slot:actions>

    <div class="mb-4 grid gap-3 sm:grid-cols-2 xl:grid-cols-5">
        <x-stat :label="__('الموظفين')" :value="$items->count()" />
        <x-stat :label="__('إجمالي الرواتب')" :value="$run->total_gross" money />
        <x-stat :label="__('الاستقطاعات')" :value="$run->total_deductions" money />
        <x-stat :label="__('صافي المستحق')" :value="$run->total_net" money tone="good" />
        <x-stat :label="__('تأمينات على المنشأة')" :value="$run->total_employer_gosi" money :hint="__('تكلفة المنشأة :amount', ['amount' => number_format((float) $run->total_gross + (float) $run->total_employer_gosi, 2)])" />
    </div>

    <div class="card overflow-x-auto !p-0">
        <table class="table text-sm">
            <thead><tr>
                <th>{{ __('الموظف') }}</th><th class="text-end">{{ __('الأساسي') }}</th><th class="text-end">{{ __('البدلات') }}</th><th>{{ __('الحضور') }}</th><th class="text-end">{{ __('الإضافي') }}</th><th class="text-end">{{ __('إضافات') }}</th>
                <th class="text-end">{{ __('غياب') }}</th><th class="text-end">{{ __('تأخير') }}</th><th class="text-end">{{ __('تأمينات') }}</th><th class="text-end">{{ __('استقطاعات') }}</th><th class="text-end">{{ __('أقساط سلف') }}</th><th class="text-end">{{ __('الصافي') }}</th><th></th>
            </tr></thead>
            <tbody>
            @foreach ($items as $i)
                <tr>
                    <td class="min-w-40"><a href="{{ route('hr.employees.show', [$i->employee, 'month' => $run->month]) }}" data-peek="{{ route('hr.employees.show', [$i->employee, 'month' => $run->month]) }}" class="font-semibold hover:underline">{{ $i->employee->name }}</a><div class="text-xs text-slate-500"><span dir="ltr">{{ $i->employee->code }}</span> · {{ $i->employee->branch->name }}</div></td>
                    <td class="text-end tabular-nums">{{ number_format((float) $i->basic, 2) }}</td>
                    <td class="text-end tabular-nums">{{ number_format((float) $i->housing + (float) $i->transport + (float) $i->other_allowance, 2) }}</td>
                    <td class="whitespace-nowrap text-xs">{{ $i->present_days }}/{{ $i->work_days }} {{ __('يوم') }}@if ($i->absent_days)<div class="text-rose-600">{{ __('غياب') }} {{ $i->absent_days }}</div>@endif @if ($i->unpaid_leave_days)<div class="text-slate-500">{{ __('بدون راتب') }} {{ $i->unpaid_leave_days }}</div>@endif @if ($i->late_minutes)<div class="text-amber-600">{{ __('تأخير') }} {{ Attendance::minutesLabel($i->late_minutes) }}</div>@endif</td>
                    <td class="text-end tabular-nums">{{ (float) $i->overtime_amount ? number_format((float) $i->overtime_amount, 2) : '—' }}@if ($i->overtime_minutes)<div class="text-xs text-slate-500">{{ Attendance::minutesLabel($i->overtime_minutes) }}</div>@endif</td>
                    <td class="text-end tabular-nums">{{ (float) $i->additions ? number_format((float) $i->additions, 2) : '—' }}@if ($i->additions_note)<div class="text-xs text-slate-500">{{ $i->additions_note }}</div>@endif</td>
                    <td class="text-end tabular-nums">{{ (float) $i->absence_deduction ? number_format((float) $i->absence_deduction, 2) : '—' }}</td>
                    <td class="text-end tabular-nums">{{ (float) $i->late_deduction ? number_format((float) $i->late_deduction, 2) : '—' }}</td>
                    <td class="text-end tabular-nums">{{ (float) $i->gosi_employee ? number_format((float) $i->gosi_employee, 2) : '—' }}</td>
                    <td class="text-end tabular-nums">{{ (float) $i->other_deductions ? number_format((float) $i->other_deductions, 2) : '—' }}@if ($i->deductions_note)<div class="text-xs text-slate-500">{{ $i->deductions_note }}</div>@endif</td>
                    <td class="text-end tabular-nums">@if ((float) $i->advance_deduction)<a href="{{ route('hr.advances', ['employee' => $i->employee_id]) }}" class="hover:underline">{{ number_format((float) $i->advance_deduction, 2) }}</a>@else — @endif</td>
                    <td class="text-end tabular-nums text-base font-bold">{{ number_format((float) $i->net, 2) }}</td>
                    <td class="whitespace-nowrap">
                        @if ($draft)<button type="button" class="act" title="{{ __('تعديل') }}" aria-label="{{ __('تعديل') }}" onclick='openForm("dlg-item", {{ json_encode(['additions' => (float) $i->additions ?: null, 'additions_note' => $i->additions_note, 'other_deductions' => (float) $i->other_deductions ?: null, 'deductions_note' => $i->deductions_note]) }}, "{{ route('hr.payroll.items.update', $i) }}")'><x-icon name="edit" class="size-4" /></button>@endif
                        <a href="{{ route('hr.payroll.slips', [$run, 'employee' => $i->employee_id]) }}" target="_blank" class="ms-1 text-slate-500 hover:underline">{{ __('قسيمة') }}</a>
                    </td>
                </tr>
            @endforeach
            </tbody>
            <tfoot><tr class="font-bold">
                <td>{{ __('الإجمالي') }}</td>
                <td class="text-end tabular-nums">{{ number_format($items->sum(fn ($i) => (float) $i->basic), 2) }}</td>
                <td class="text-end tabular-nums">{{ number_format($items->sum(fn ($i) => (float) $i->housing + (float) $i->transport + (float) $i->other_allowance), 2) }}</td>
                <td></td>
                <td class="text-end tabular-nums">{{ number_format($items->sum(fn ($i) => (float) $i->overtime_amount), 2) }}</td>
                <td class="text-end tabular-nums">{{ number_format($items->sum(fn ($i) => (float) $i->additions), 2) }}</td>
                <td class="text-end tabular-nums">{{ number_format($items->sum(fn ($i) => (float) $i->absence_deduction), 2) }}</td>
                <td class="text-end tabular-nums">{{ number_format($items->sum(fn ($i) => (float) $i->late_deduction), 2) }}</td>
                <td class="text-end tabular-nums">{{ number_format($items->sum(fn ($i) => (float) $i->gosi_employee), 2) }}</td>
                <td class="text-end tabular-nums">{{ number_format($items->sum(fn ($i) => (float) $i->other_deductions), 2) }}</td>
                <td class="text-end tabular-nums">{{ number_format($items->sum(fn ($i) => (float) $i->advance_deduction), 2) }}</td>
                <td class="text-end tabular-nums text-base">{{ number_format((float) $run->total_net, 2) }}</td>
                <td></td>
            </tr></tfoot>
        </table>
    </div>

    @if ($draft)
        <x-form-dialog id="dlg-item" :label="__('إضافات واستقطاعات')" action="#">
            <div><label class="label">{{ __('مكافأة / إضافة') }}</label><input name="additions" type="number" step="0.01" min="0" class="input" placeholder="0"></div>
            <div><label class="label">{{ __('بيان الإضافة') }}</label><input name="additions_note" class="input" placeholder="{{ __('مكافأة أداء، عمولة…') }}"></div>
            <div><label class="label">{{ __('جزاء / استقطاع آخر') }}</label><input name="other_deductions" type="number" step="0.01" min="0" class="input" placeholder="0"></div>
            <div><label class="label">{{ __('بيان الاستقطاع') }}</label><input name="deductions_note" class="input" placeholder="{{ __('جزاء، تلفيات…') }}"></div>
            <p class="text-xs text-slate-500 sm:col-span-2">{{ __('تُخصم أقساط السلف تلقائيًا من «السلف»، فلا حاجة إلى كتابتها هنا.') }}</p>
        </x-form-dialog>
    @endif

    @if ($run->status === 'approved')
        <dialog id="dlg-pay" class="m-auto w-full max-w-md rounded-2xl border border-slate-200 bg-white p-0 text-slate-800 shadow-2xl backdrop:bg-black/50 dark:border-slate-800 dark:bg-slate-900 dark:text-slate-100">
            <form method="POST" action="{{ route('hr.payroll.action', [$run, 'pay']) }}" class="space-y-4 p-6">
                @csrf
                <h3 class="text-lg font-bold">{{ __('صرف رواتب :month', ['month' => $ml($run->monthLabel())]) }}</h3>
                <p class="text-sm text-slate-500">{{ __('يُسجَّل صافي كل موظف (:amount إجمالًا) كمصروف «رواتب» من الحساب المختار، على فرع الموظف وقسمه.', ['amount' => number_format((float) $run->total_net, 2)]) }}</p>
                <div><label class="label">{{ __('الصرف من حساب') }}</label><select name="financial_account_id" class="input" required>@foreach ($accounts as $a)<option value="{{ $a->id }}">{{ $a->name }} ({{ __(FinancialAccount::LABELS[$a->type] ?? $a->type) }}) — {{ __('رصيد') }} {{ number_format((float) $a->balance, 2) }}</option>@endforeach</select></div>
                <div class="flex justify-end gap-2 border-t border-slate-200 pt-4 dark:border-slate-800">
                    <button type="button" class="btn btn-ghost" onclick="this.closest('dialog').close()">{{ __('إلغاء') }}</button>
                    <button class="btn btn-primary">{{ __('تأكيد الصرف') }}</button>
                </div>
            </form>
        </dialog>
    @endif
</x-layouts.app>
