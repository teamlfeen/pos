@php use App\Models\EmployeeAdvance; $fmt = fn ($v) => number_format((float) $v, 2); @endphp
<x-layouts.app title="سلف الموظفين" subtitle="تُصرف من الصندوق أو البنك وتُسترد أقساطًا من الرواتب تلقائيًا أو نقدًا">
    <x-slot:actions>
        <button type="button" class="btn btn-primary" onclick="openForm('dlg-advance'); advPlan()">+ صرف سلفة</button>
    </x-slot:actions>

    <div class="mb-4 grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
        <x-stat label="الرصيد القائم" :value="$stats['outstanding']" money :hint="$stats['count'].' سلفة · '.$stats['employees'].' موظف'" />
        <x-stat label="أقساط هذا الشهر" :value="$stats['due_month']" money hint="تُخصم في مسير الشهر" />
        <x-stat label="صُرف هذا الشهر" :value="$stats['this_month']" money />
        <x-stat label="الحساب في الدفاتر" value="1140" hint="سلف وعهد الموظفين" />
    </div>

    <form method="GET" class="card mb-4 flex flex-wrap items-end gap-2 !p-3">
        <div><label class="label !text-xs" for="f-status">الحالة</label><select id="f-status" name="status" class="input !w-36"><option value="all" @selected($status === 'all')>الكل</option>@foreach (EmployeeAdvance::STATUSES as $k => $l)<option value="{{ $k }}" @selected($status === $k)>{{ $l }}</option>@endforeach</select></div>
        <div><label class="label !text-xs" for="f-emp">الموظف</label><select id="f-emp" name="employee" class="input !w-56"><option value="">الكل</option>@foreach ($employees as $e)<option value="{{ $e->id }}" @selected(request('employee') == $e->id)>{{ $e->name }}</option>@endforeach</select></div>
        <button class="btn btn-primary">عرض</button>
    </form>

    <div class="card overflow-x-auto !p-0">
        <table class="table">
            <thead><tr><th>السلفة</th><th>الموظف</th><th class="text-end">المبلغ</th><th>الأقساط</th><th class="min-w-40">المسترد</th><th class="text-end">الباقي</th><th>الحالة</th><th class="text-end">إجراء</th></tr></thead>
            <tbody>
            @forelse ($advances as $a)
                @php $rec = $a->recovered(); $sch = $a->scheduled(); @endphp
                <tr>
                    <td class="whitespace-nowrap"><a href="{{ route('hr.advances.voucher', $a) }}" class="font-semibold hover:underline" dir="ltr">{{ $a->number }}</a><div class="text-xs text-slate-500"><bdi dir="ltr">{{ $a->issued_on->toDateString() }}</bdi> · {{ $a->account?->name }}</div></td>
                    <td class="min-w-40"><a href="{{ route('hr.employees.show', $a->employee) }}" class="font-medium hover:underline">{{ $a->employee->name }}</a><div class="text-xs text-slate-500">{{ $a->employee->branch?->name }}@if ($a->reason) · {{ $a->reason }}@endif</div></td>
                    <td class="whitespace-nowrap text-end font-semibold tabular-nums">{{ $fmt($a->amount) }}</td>
                    <td class="whitespace-nowrap text-sm"><span class="tabular-nums">{{ $a->installments }} × {{ $fmt($a->installment_amount) }}</span><div class="text-xs text-slate-500">من {{ $a->startMonthLabel() }}</div></td>
                    <td>
                        <div class="h-1.5 w-full overflow-hidden rounded-full bg-slate-200 dark:bg-slate-800"><div class="h-full rounded-full bg-slate-900 dark:bg-white" style="width: {{ $a->progress() }}%"></div></div>
                        <div class="mt-1 text-xs text-slate-500 tabular-nums">{{ $fmt($rec) }} ({{ $a->progress() }}%)@if ($sch > 0) · مجدول {{ $fmt($sch) }}@endif</div>
                    </td>
                    <td class="whitespace-nowrap text-end font-semibold tabular-nums">{{ $fmt($a->remaining()) }}</td>
                    <td><span class="{{ $a->statusBadge() }}">{{ EmployeeAdvance::STATUSES[$a->status] }}</span></td>
                    <td class="whitespace-nowrap text-end text-sm">
                        @if ($a->status === 'active')
                            <button type="button" class="text-slate-600 hover:underline dark:text-slate-300" onclick='openForm("dlg-repay", {amount: {{ json_encode(max(0, round($a->remaining() - $sch, 2))) }}}, "{{ route('hr.advances.repay', $a) }}"); document.querySelector("#dlg-repay [data-title]").textContent = "سداد السلفة {{ $a->number }}"'>سداد</button>
                            @if ($a->recoveries->isEmpty())
                                · <form method="POST" action="{{ route('hr.advances.cancel', $a) }}" class="inline" onsubmit="return confirm('إلغاء السلفة {{ $a->number }}؟ سيعود المبلغ إلى الحساب نفسه.')">@csrf<button class="text-rose-600 hover:underline">إلغاء</button></form>
                            @endif
                            ·
                        @endif
                        <a href="{{ route('hr.advances.voucher', $a) }}" class="text-slate-600 hover:underline dark:text-slate-300">السند</a>
                    </td>
                </tr>
            @empty
                <tr><td colspan="8" class="py-10 text-center text-slate-500">لا توجد سلف.</td></tr>
            @endforelse
            </tbody>
        </table>
        <div class="p-4">{{ $advances->links() }}</div>
    </div>

    @include('hr._advance')
</x-layouts.app>
