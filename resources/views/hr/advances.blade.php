@php use App\Models\EmployeeAdvance; $fmt = fn ($v) => number_format((float) $v, 2); @endphp
<x-layouts.app :title="__('سلف الموظفين')" :subtitle="__('تُصرف من الصندوق أو البنك وتُسترد أقساطًا من الرواتب تلقائيًا أو نقدًا')">
    <x-slot:actions>
        <button type="button" class="btn btn-primary" onclick="openForm('dlg-advance'); advPlan()">{{ __('+ صرف سلفة') }}</button>
    </x-slot:actions>

    <div class="mb-4 grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
        <x-stat :label="__('الرصيد القائم')" :value="$stats['outstanding']" money :hint="__(':count سلفة · :employees موظف', ['count' => $stats['count'], 'employees' => $stats['employees']])" />
        <x-stat :label="__('أقساط هذا الشهر')" :value="$stats['due_month']" money :hint="__('تُخصم في مسير الشهر')" />
        <x-stat :label="__('صُرف هذا الشهر')" :value="$stats['this_month']" money />
        <x-stat :label="__('الحساب في الدفاتر')" value="1140" :hint="__('سلف وعهد الموظفين')" />
    </div>

    <form method="GET" class="card mb-4 flex flex-wrap items-end gap-2 !p-3">
        <div><label class="label !text-xs" for="f-status">{{ __('الحالة') }}</label><select id="f-status" name="status" class="input !w-36"><option value="all" @selected($status === 'all')>{{ __('الكل') }}</option>@foreach (EmployeeAdvance::STATUSES as $k => $l)<option value="{{ $k }}" @selected($status === $k)>{{ __($l) }}</option>@endforeach</select></div>
        <div><label class="label !text-xs" for="f-emp">{{ __('الموظف') }}</label><select id="f-emp" name="employee" class="input !w-56"><option value="">{{ __('الكل') }}</option>@foreach ($employees as $e)<option value="{{ $e->id }}" @selected(request('employee') == $e->id)>{{ $e->name }}</option>@endforeach</select></div>
        <button class="btn btn-primary">{{ __('عرض') }}</button>
    </form>

    <div class="card overflow-x-auto !p-0">
        <table class="table">
            <thead><tr><th>{{ __('السلفة') }}</th><th>{{ __('الموظف') }}</th><th class="text-end">{{ __('المبلغ') }}</th><th>{{ __('الأقساط') }}</th><th class="min-w-40">{{ __('المسترد') }}</th><th class="text-end">{{ __('الباقي') }}</th><th>{{ __('الحالة') }}</th><th class="text-end">{{ __('إجراء') }}</th></tr></thead>
            <tbody>
            @forelse ($advances as $a)
                @php $rec = $a->recovered(); $sch = $a->scheduled(); @endphp
                <tr>
                    <td class="whitespace-nowrap"><a href="{{ route('hr.advances.voucher', $a) }}" class="font-semibold hover:underline" dir="ltr">{{ $a->number }}</a><div class="text-xs text-slate-500"><bdi dir="ltr">{{ $a->issued_on->toDateString() }}</bdi> · {{ $a->account?->name }}</div></td>
                    <td class="min-w-40"><a href="{{ route('hr.employees.show', $a->employee) }}" class="font-medium hover:underline">{{ $a->employee->name }}</a><div class="text-xs text-slate-500">{{ $a->employee->branch?->name }}@if ($a->reason) · {{ $a->reason }}@endif</div></td>
                    <td class="whitespace-nowrap text-end font-semibold tabular-nums">{{ $fmt($a->amount) }}</td>
                    <td class="whitespace-nowrap text-sm"><span class="tabular-nums">{{ $a->installments }} × {{ $fmt($a->installment_amount) }}</span><div class="text-xs text-slate-500">{{ __('من') }} {{ $a->startMonthLabel() }}</div></td>
                    <td>
                        <div class="h-1.5 w-full overflow-hidden rounded-full bg-slate-200 dark:bg-slate-800"><div class="h-full rounded-full bg-slate-900 dark:bg-white" style="width: {{ $a->progress() }}%"></div></div>
                        <div class="mt-1 text-xs text-slate-500 tabular-nums">{{ $fmt($rec) }} ({{ $a->progress() }}%)@if ($sch > 0) · {{ __('مجدول') }} {{ $fmt($sch) }}@endif</div>
                    </td>
                    <td class="whitespace-nowrap text-end font-semibold tabular-nums">{{ $fmt($a->remaining()) }}</td>
                    <td><span class="{{ $a->statusBadge() }}">{{ __(EmployeeAdvance::STATUSES[$a->status]) }}</span></td>
                    <td class="whitespace-nowrap text-end text-sm">
                        @if ($a->status === 'active')
                            <button type="button" class="text-slate-600 hover:underline dark:text-slate-300" onclick='openForm("dlg-repay", {amount: {{ json_encode(max(0, round($a->remaining() - $sch, 2))) }}}, "{{ route('hr.advances.repay', $a) }}"); document.querySelector("#dlg-repay [data-title]").textContent = {{ json_encode(__('سداد السلفة :number', ['number' => $a->number]), JSON_UNESCAPED_UNICODE) }}'>{{ __('سداد') }}</button>
                            @if ($a->recoveries->isEmpty())
                                · <form method="POST" action="{{ route('hr.advances.cancel', $a) }}" class="inline" onsubmit="return confirm(@js(__('إلغاء السلفة :number؟ سيعود المبلغ إلى الحساب نفسه.', ['number' => $a->number])))">@csrf<button class="text-rose-600 hover:underline">{{ __('إلغاء') }}</button></form>
                            @endif
                            ·
                        @endif
                        <a href="{{ route('hr.advances.voucher', $a) }}" class="text-slate-600 hover:underline dark:text-slate-300">{{ __('السند') }}</a>
                    </td>
                </tr>
            @empty
                <tr><td colspan="8" class="py-10 text-center text-slate-500">{{ __('لا توجد سلف.') }}</td></tr>
            @endforelse
            </tbody>
        </table>
        <div class="p-4">{{ $advances->links() }}</div>
    </div>

    @include('hr._advance')
</x-layouts.app>
