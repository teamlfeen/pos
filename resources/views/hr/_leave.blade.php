@php use App\Models\EmployeeLeave; @endphp
{{-- نافذة إجازة: $fixed = موظف محدد، وإلا $employeesList --}}
<x-form-dialog id="dlg-leave" label="إجازة" :action="route('hr.leaves.store')">
    @isset($fixed)
        <input type="hidden" name="employee_id" value="{{ $fixed->id }}">
        <div class="sm:col-span-2 text-sm text-slate-500">رصيد الإجازة السنوية: <b class="text-slate-800 dark:text-slate-100">{{ $fixed->leaveBalance()['balance'] }} يوم</b></div>
    @else
        <div class="sm:col-span-2"><label class="label">الموظف</label><select name="employee_id" class="input" required>@foreach ($employeesList as $emp)<option value="{{ $emp->id }}">{{ $emp->name }} ({{ $emp->code }})</option>@endforeach</select></div>
    @endisset
    <div class="sm:col-span-2"><label class="label">النوع</label><select name="type" class="input">@foreach (EmployeeLeave::TYPES as $k => [$l, $paid])<option value="{{ $k }}">{{ $l }}{{ $paid ? '' : ' (تخصم من الراتب)' }}</option>@endforeach</select></div>
    <div><label class="label">من</label><input name="starts_on" type="date" class="input" required></div>
    <div><label class="label">إلى</label><input name="ends_on" type="date" class="input" required></div>
    <div class="sm:col-span-2"><label class="label">السبب</label><input name="reason" class="input"></div>
    <label class="sm:col-span-2 flex items-center gap-2 text-sm"><input type="hidden" name="approve" value="0"><input type="checkbox" name="approve" value="1" checked> اعتماد مباشرة</label>
</x-form-dialog>
