@php use App\Models\EmployeeLeave; @endphp
<x-layouts.app title="الإجازات" :subtitle="$pending ? $pending.' طلب بانتظار الاعتماد' : 'لا توجد طلبات معلّقة'">
    <x-slot:actions>
        <button type="button" class="btn btn-primary" onclick="openForm('dlg-leave')">+ إجازة</button>
    </x-slot:actions>

    <form method="GET" class="card mb-4 flex flex-wrap items-end gap-2 !p-3">
        <div><label class="label !text-xs">الحالة</label><select name="status" class="input !w-44"><option value="">الكل</option>@foreach (EmployeeLeave::STATUSES as $k => $l)<option value="{{ $k }}" @selected(request('status') === $k)>{{ $l }}</option>@endforeach</select></div>
        <div><label class="label !text-xs">النوع</label><select name="type" class="input !w-40"><option value="">الكل</option>@foreach (EmployeeLeave::TYPES as $k => [$l])<option value="{{ $k }}" @selected(request('type') === $k)>{{ $l }}</option>@endforeach</select></div>
        <button class="btn btn-primary">عرض</button>
    </form>

    <div class="card overflow-x-auto !p-0">
        <table class="table">
            <thead><tr><th>الموظف</th><th>النوع</th><th>الفترة</th><th>الأيام</th><th>السبب</th><th>الحالة</th><th class="text-end">إجراء</th></tr></thead>
            <tbody>
            @forelse ($leaves as $l)
                <tr>
                    <td class="min-w-40"><a href="{{ route('hr.employees.show', $l->employee) }}" class="font-semibold hover:underline">{{ $l->employee->name }}</a><div class="text-xs text-slate-500">{{ $l->employee->branch->name }}</div></td>
                    <td class="whitespace-nowrap">{{ $l->typeLabel() }}@unless ($l->isPaid()) <span class="text-xs text-slate-500">(بدون راتب)</span>@endunless</td>
                    <td class="whitespace-nowrap tabular-nums">{{ $l->starts_on->format('Y-m-d') }} ← {{ $l->ends_on->format('Y-m-d') }}</td>
                    <td class="tabular-nums">{{ $l->days }}</td>
                    <td class="min-w-32 text-sm">{{ $l->reason ?? '—' }}@if ($l->decision_note)<div class="text-xs text-slate-500">{{ $l->decision_note }}</div>@endif</td>
                    <td class="whitespace-nowrap"><span class="badge {{ $l->statusBadge() }}">{{ EmployeeLeave::STATUSES[$l->status] }}</span>@if ($l->decider)<div class="text-xs text-slate-500">{{ $l->decider->name }}</div>@endif</td>
                    <td class="whitespace-nowrap text-end">
                        @if ($l->status === 'pending')
                            <form method="POST" action="{{ route('hr.leaves.decide', [$l, 'approved']) }}" class="inline">@csrf<button class="btn btn-primary !px-3 !py-1 text-sm">اعتماد</button></form>
                            <form method="POST" action="{{ route('hr.leaves.decide', [$l, 'rejected']) }}" class="inline" onsubmit="const n = prompt('سبب الرفض'); if (n === null) return false; this.note.value = n;">@csrf<input type="hidden" name="note"><button class="btn btn-ghost !px-3 !py-1 text-sm">رفض</button></form>
                        @elseif ($l->status === 'approved' && $l->starts_on->isFuture())
                            <form method="POST" action="{{ route('hr.leaves.decide', [$l, 'cancelled']) }}" class="inline" onsubmit="return confirm('إلغاء الإجازة؟')">@csrf<button class="text-sm text-slate-500 hover:underline">إلغاء</button></form>
                        @endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="7" class="py-10 text-center text-slate-500">لا توجد إجازات.</td></tr>
            @endforelse
            </tbody>
        </table>
        <div class="p-4">{{ $leaves->links() }}</div>
    </div>

    @include('hr._leave')
</x-layouts.app>
