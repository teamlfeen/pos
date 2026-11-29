@php $isOwner = auth()->user()->isOwner(); $embedded ??= false; @endphp
{{-- embedded: داخل صف التفاصيل في جدول الفروع، بلا إطار ولا رأس (الاسم والتعديل في الصف نفسه) --}}
<div @class(['card' => ! $embedded, 'grid gap-4 md:grid-cols-2' => $embedded])>
    @unless ($embedded)
    <div class="mb-4 flex items-center justify-between">
        <div>
            <div class="font-bold">{{ $branch->name }} @unless ($branch->is_active)<span class="text-xs text-rose-600">{{ __('موقوف') }}</span>@endunless</div>
            <div class="text-xs text-slate-500">{{ __('رمز الفرع :code', ['code' => $branch->code]) }} · {{ $branch->phone }}</div>
            <div class="text-xs text-slate-500">{{ $branch->hasOwnAddress() ? \App\Models\Branch::addressLine((array) $branch->address) : __('العنوان: عنوان المنشأة') }}</div>
        </div>
        <div class="flex items-center gap-2">
            <span class="badge bg-slate-100 text-slate-700 dark:bg-slate-800 dark:text-slate-300">{{ __(':count صناديق', ['count' => $branch->cashRegisters->count()]) }}</span>
            @if ($isOwner)<button type="button" class="text-sm text-slate-500 hover:text-brand-600" onclick='openForm("dlg-branch", {{ json_encode($branch->only(["activity_id", "code", "name", "phone", "is_active"]) + collect(\App\Models\Branch::ADDRESS_KEYS)->mapWithKeys(fn ($k) => ["address[$k]" => $branch->address[$k] ?? ""])->all()) }}, "{{ route('manage.update', ['branch', $branch->id]) }}")'>{{ __('تعديل') }}</button>@endif
        </div>
    </div>
    @endunless

    <div @class(['mb-4' => ! $embedded])>
        <div class="mb-2 flex items-center justify-between text-sm font-semibold text-slate-500">
            <span>{{ __('المعارض والمستودعات ومراكز الصيانة') }}</span>
            <button type="button" class="shrink-0 whitespace-nowrap font-normal hover:text-brand-600" onclick='openForm("dlg-location", {branch_id: {{ $branch->id }}, type: "warehouse", is_sellable: 0, is_active: 1})'>+ {{ __('إضافة') }}</button>
        </div>
        <div class="flex flex-wrap gap-2">
            @foreach ($branch->locations as $location)
                <button type="button" onclick='openForm("dlg-location", {{ json_encode($location->only(["branch_id", "type", "service_kind", "code", "name", "is_sellable", "is_active"])) }}, "{{ route('manage.update', ['location', $location->id]) }}")' @class(['badge px-3 py-1 hover:ring-1 hover:ring-slate-400', 'bg-emerald-100 text-emerald-700 dark:bg-emerald-900/40 dark:text-emerald-300' => $location->type === 'showroom', 'bg-slate-100 text-slate-700 dark:bg-slate-800 dark:text-slate-300' => $location->type === 'warehouse', 'border border-slate-400 dark:border-slate-500' => $location->type === 'service_center', 'line-through opacity-60' => ! $location->is_active])>
                    {{ __(\App\Models\Location::TYPES[$location->type]) }}@if ($location->service_kind) ({{ __(\App\Models\WorkOrder::KINDS[$location->service_kind] ?? '') }})@endif: {{ $location->name }} ({{ $location->code }})
                </button>
            @endforeach
        </div>
    </div>

    <div>
        <div class="mb-2 flex items-center justify-between text-sm font-semibold text-slate-500">
            <span>{{ __('الأقسام') }}</span>
            <button type="button" class="shrink-0 whitespace-nowrap font-normal hover:text-brand-600" onclick='openForm("dlg-department", {branch_id: {{ $branch->id }}, type: "sales", is_active: 1})'>+ {{ __('إضافة') }}</button>
        </div>
        <div class="flex flex-wrap gap-2">
            @forelse ($branch->departments as $department)
                @php($mgr = $department->managerEmployee())
                <button type="button" onclick='openForm("dlg-department", {{ json_encode($department->only(["branch_id", "location_id", "type", "description", "code", "name", "is_active"]) + ["manager_employee_id" => $mgr?->id, "members" => $department->members->where("pivot.role", "member")->pluck("id")->values()]) }}, "{{ route('manage.update', ['department', $department->id]) }}")' class="flex min-w-0 flex-col items-start rounded-xl border border-slate-200 px-3 py-1.5 text-start text-sm hover:ring-1 hover:ring-slate-400 dark:border-slate-700 {{ $department->is_active ? '' : 'opacity-60' }}">
                    <span class="font-medium">{{ $department->name }} <span class="ms-1 text-xs font-normal text-slate-500">{{ $department->typeLabel() }}</span></span>
                    <span class="text-xs text-slate-500">{{ collect([$department->location?->name, $mgr ? __('المدير: :name', ['name' => $mgr->name]) : null, $department->members->count() ? __(':n موظف', ['n' => $department->members->count()]) : null])->filter()->join(' · ') ?: __('بلا مكان ولا فريق بعد') }}</span>
                </button>
            @empty
                <span class="text-sm text-slate-400">{{ __('لا توجد أقسام') }}</span>
            @endforelse
        </div>
    </div>
</div>
