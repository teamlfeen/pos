@php use App\Models\EmployeeLeave; @endphp
<x-layouts.app :title="__('الإجازات')" :subtitle="$pending ? __(':count طلب بانتظار الاعتماد', ['count' => $pending]) : __('لا توجد طلبات معلّقة')">
    <x-slot:actions>
        <button type="button" class="btn btn-primary" onclick="openForm('dlg-leave')">{{ __('+ إجازة') }}</button>
    </x-slot:actions>

    <form method="GET" class="card mb-4 flex flex-wrap items-end gap-2 !p-3">
        <div><label class="label !text-xs">{{ __('الحالة') }}</label><select name="status" class="input !w-44"><option value="">{{ __('الكل') }}</option>@foreach (EmployeeLeave::STATUSES as $k => $l)<option value="{{ $k }}" @selected(request('status') === $k)>{{ __($l) }}</option>@endforeach</select></div>
        <div><label class="label !text-xs">{{ __('النوع') }}</label><select name="type" class="input !w-40"><option value="">{{ __('الكل') }}</option>@foreach (EmployeeLeave::TYPES as $k => [$l])<option value="{{ $k }}" @selected(request('type') === $k)>{{ __($l) }}</option>@endforeach</select></div>
        <button class="btn btn-primary">{{ __('عرض') }}</button>
    </form>

    <div class="card overflow-x-auto !p-0">
        <table class="table">
            <thead><tr><th>{{ __('الموظف') }}</th><th>{{ __('النوع') }}</th><th>{{ __('الفترة') }}</th><th>{{ __('الأيام') }}</th><th>{{ __('السبب') }}</th><th>{{ __('الحالة') }}</th><th class="text-end">{{ __('إجراء') }}</th></tr></thead>
            <tbody>
            @forelse ($leaves as $l)
                <tr>
                    <td class="min-w-40"><a href="{{ route('hr.employees.show', $l->employee) }}" data-peek="{{ route('hr.employees.show', $l->employee) }}" class="font-semibold hover:underline">{{ $l->employee->name }}</a><div class="text-xs text-slate-500">{{ $l->employee->branch->name }}</div></td>
                    <td class="whitespace-nowrap">{{ __($l->typeLabel()) }}@unless ($l->isPaid()) <span class="text-xs text-slate-500">{{ __('(بدون راتب)') }}</span>@endunless</td>
                    <td class="whitespace-nowrap tabular-nums">{{ $l->starts_on->format('Y-m-d') }} ← {{ $l->ends_on->format('Y-m-d') }}</td>
                    <td class="tabular-nums">{{ $l->days }}</td>
                    <td class="min-w-32 text-sm">{{ $l->reason ?? '—' }}@if ($l->decision_note)<div class="text-xs text-slate-500">{{ $l->decision_note }}</div>@endif</td>
                    <td class="whitespace-nowrap"><span class="badge {{ $l->statusBadge() }}">{{ __(EmployeeLeave::STATUSES[$l->status]) }}</span>@if ($l->decider)<div class="text-xs text-slate-500">{{ $l->decider->name }}</div>@endif</td>
                    <td class="whitespace-nowrap text-end">
                        @if ($l->status === 'pending')
                            <form method="POST" action="{{ route('hr.leaves.decide', [$l, 'approved']) }}" class="inline">@csrf<button class="btn btn-primary !px-3 !py-1 text-sm">{{ __('اعتماد') }}</button></form>
                            <form method="POST" action="{{ route('hr.leaves.decide', [$l, 'rejected']) }}" class="inline" onsubmit="const n = prompt(@js(__('سبب الرفض'))); if (n === null) return false; this.note.value = n;">@csrf<input type="hidden" name="note"><button class="btn btn-ghost !px-3 !py-1 text-sm">{{ __('رفض') }}</button></form>
                        @elseif ($l->status === 'approved' && $l->starts_on->isFuture())
                            <form method="POST" action="{{ route('hr.leaves.decide', [$l, 'cancelled']) }}" class="inline" onsubmit="return confirm(@js(__('إلغاء الإجازة؟')))">@csrf<button class="text-sm text-slate-500 hover:underline">{{ __('إلغاء') }}</button></form>
                        @endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="7" class="py-10 text-center text-slate-500">{{ __('لا توجد إجازات.') }}</td></tr>
            @endforelse
            </tbody>
        </table>
        <div class="p-4">{{ $leaves->links() }}</div>
    </div>

    @include('hr._leave')
</x-layouts.app>
