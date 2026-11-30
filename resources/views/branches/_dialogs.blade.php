{{-- نوافذ الفرع والموقع والقسم (صفحة الفروع ونافذة معاينة الفرع). يحتاج \$est و\$employees و\$deptLocs و\$locTypes --}}
@php use App\Models\Location; @endphp
@include('partials.branch-dialog')

<x-form-dialog id="dlg-location" :label="__('موقع')" :action="route('manage.store', 'location')" :hint="__('المعرض يُباع منه، والمستودع للتخزين، ومركز الصيانة يستقبل أوامر الشغل وتُصرف منه قطعها.')">
    <input type="hidden" name="branch_id">
    <div><label class="label">{{ __('النوع') }}</label><select required name="type" class="input" data-on-open onchange="this.form.querySelectorAll('[data-svc]').forEach((d) => { d.hidden = this.value !== 'service_center'; d.querySelector('select').disabled = d.hidden; })">@foreach (Location::TYPES as $k => $l)<option value="{{ $k }}">{{ __($l) }}</option>@endforeach</select></div>
    <div data-svc hidden><label class="label">{{ __('نوع الخدمة') }}</label><select name="service_kind" class="input" disabled>@foreach (\App\Models\WorkOrder::KINDS as $k => $l)<option value="{{ $k }}">{{ __($l) }}</option>@endforeach</select></div>
    <div><label class="label">{{ __('الرمز') }}</label><input name="code" class="input" required dir="ltr" placeholder="WH3"></div>
    <div class="sm:col-span-2"><label class="label">{{ __('الاسم') }}</label><input name="name" class="input" required></div>
    <label class="flex items-center gap-2 text-sm"><input type="hidden" name="is_sellable" value="0"><input type="checkbox" name="is_sellable" value="1" checked> {{ __('يُباع منه') }}</label>
    <label class="flex items-center gap-2 text-sm"><input type="hidden" name="is_active" value="0"><input type="checkbox" name="is_active" value="1" checked> {{ __('مفعّل') }}</label>
</x-form-dialog>

{{-- القسم: البيانات (الفرع ثم المكان من معارض الفرع ومستودعاته، والنوع والوصف) ثم الفريق (المدير والأعضاء) --}}
<x-form-dialog id="dlg-department" :label="__('قسم')" :action="route('manage.store', 'department')" wide :tabs="true">
    <div class="fd-sec">{{ __('البيانات') }}</div>
    <div><label class="label" for="dept-branch">{{ __('الفرع') }}</label><select id="dept-branch" name="branch_id" class="input" required data-on-open onchange="deptBranch(this.value)">@foreach ($branchesAll as $b)<option value="{{ $b->id }}">{{ $b->name }}</option>@endforeach</select></div>
    <div><label class="label">{{ __('نوع القسم') }}</label><select name="type" class="input" required>@foreach (\App\Models\Department::TYPES as $k => $l)<option value="{{ $k }}">{{ __($l) }}</option>@endforeach</select></div>
    <div><label class="label">{{ __('الرمز') }}</label><input name="code" class="input" required dir="ltr" placeholder="D3"></div>
    <div><label class="label">{{ __('الاسم') }}</label><input name="name" class="input" required></div>
    <div class="sm:col-span-2"><label class="label" for="dept-loc">{{ __('المكان') }}</label>
        <select id="dept-loc" name="location_id" class="input"><option value="">{{ __('بلا مكان محدد') }}</option>@foreach ($branchesAll as $b)@foreach ($b->locations as $l)<option value="{{ $l->id }}">{{ $l->name }}</option>@endforeach @endforeach</select>
        <p class="mt-1 text-xs text-slate-500">{{ __('المعرض أو المستودع الذي يعمل منه القسم ويبيع منه، من مواقع الفرع المختار.') }}</p></div>
    <div class="sm:col-span-2"><label class="label">{{ __('الوصف') }} <span class="text-xs font-normal text-slate-400">({{ __('اختياري') }})</span></label><textarea name="description" rows="2" maxlength="500" class="input" placeholder="{{ __('مهام القسم أو ما يبيعه') }}"></textarea></div>
    <label class="fd-check sm:col-span-2"><input type="hidden" name="is_active" value="0"><input type="checkbox" name="is_active" value="1" checked><span><span class="block font-medium">{{ __('مفعّل') }}</span><span class="text-xs text-slate-500">{{ __('القسم الموقوف لا يظهر في الصناديق والتقارير الجديدة') }}</span></span></label>
    <div class="fd-sec">{{ __('الفريق') }}</div>
    @if ($employees->isEmpty())
        <p class="rounded-xl border border-dashed border-slate-300 p-4 text-sm text-slate-500 sm:col-span-2 dark:border-slate-700">{{ __('لا يوجد موظفون بعد. أضفهم من الموارد البشرية ثم اختر مدير القسم وأعضاءه هنا.') }} @can('hr')<a href="{{ route('hr.index') }}" class="font-medium text-slate-900 underline dark:text-white">{{ __('الموظفون') }}</a>@endcan</p>
    @else
        <div class="sm:col-span-2"><label class="label" for="dept-mgr">{{ __('مدير القسم') }}</label>
            <select id="dept-mgr" name="manager_employee_id" class="input"><option value="">—</option>@foreach ($employees->groupBy(fn ($e) => $e->branch?->name ?? '') as $bn => $group)<optgroup label="{{ $bn }}">@foreach ($group as $e)<option value="{{ $e->id }}">{{ $e->name }}{{ $e->job_title ? ' · '.$e->job_title : '' }}</option>@endforeach</optgroup>@endforeach</select></div>
        <div class="sm:col-span-2">
            <div class="mb-1.5 flex items-center justify-between gap-2"><span class="label !mb-0">{{ __('أعضاء القسم') }} <span class="text-xs font-normal text-slate-500" data-dept-count></span></span>
                <input type="search" class="input !w-48 !py-1 text-sm" placeholder="{{ __('بحث بالاسم أو الرقم') }}" oninput="deptFind(this.value)" aria-label="{{ __('بحث في الموظفين') }}"></div>
            <div class="grid max-h-64 gap-1 overflow-y-auto rounded-xl border border-slate-200 p-1.5 sm:grid-cols-2 dark:border-slate-700" onchange="deptCount()">
                @foreach ($employees as $e)
                    <label data-emp="{{ mb_strtolower($e->name.' '.$e->code) }}" class="flex cursor-pointer items-center gap-2 rounded-lg px-2 py-1.5 text-sm hover:bg-slate-50 has-[:checked]:bg-slate-100 dark:hover:bg-slate-800 dark:has-[:checked]:bg-slate-800">
                        <input type="checkbox" name="members[]" value="{{ $e->id }}" class="rounded">
                        <span class="min-w-0"><span class="block truncate font-medium">{{ $e->name }}</span><span class="block truncate text-xs text-slate-500">{{ collect([$e->job_title, $e->branch?->name])->filter()->join(' · ') }}</span></span>
                    </label>
                @endforeach
            </div>
            <p class="mt-1 text-xs text-slate-500">{{ __('الموظف يمكن أن يكون عضوًا أو مديرًا في أكثر من قسم.') }}</p>
        </div>
    @endif
</x-form-dialog>
<script>
    // المكان من مواقع الفرع المختار فقط، مجمّعة: المعارض ثم المستودعات (يُعاد بناء القائمة لأن إخفاء الخيارات لا يعمل في Safari)
    const DEPT_LOCS = {{ Illuminate\Support\Js::from($deptLocs) }};
    const LOC_TYPES = {{ Illuminate\Support\Js::from($locTypes) }};
    function deptBranch(branchId) {
        const sel = document.getElementById('dept-loc'), keep = sel.value, locs = DEPT_LOCS[branchId] || [];
        const groups = Object.entries(LOC_TYPES).map(([t, label]) => [label, locs.filter(l => l.type === t)]).filter(([, l]) => l.length);
        sel.innerHTML = `<option value="">${__('بلا مكان محدد')}</option>` + groups.map(([label, list]) => `<optgroup label="${label}">${list.map(l => `<option value="${l.id}">${l.name.replace(/</g, '&lt;')}${l.active ? '' : ' (' + __('موقوف') + ')'}</option>`).join('')}</optgroup>`).join('');
        sel.value = locs.some(l => String(l.id) === keep) ? keep : (locs.length === 1 ? String(locs[0].id) : '');
        deptCount();
    }
    function deptFind(q) { q = q.trim().toLowerCase(); document.querySelectorAll('#dlg-department [data-emp]').forEach(l => l.hidden = !!q && !l.dataset.emp.includes(q)); }
    function deptCount() { const n = document.querySelectorAll('#dlg-department [name="members[]"]:checked').length, c = document.querySelector('#dlg-department [data-dept-count]'); if (c) c.textContent = n ? '(' + n + ')' : ''; }
</script>
