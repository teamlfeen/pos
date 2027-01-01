{{-- نوافذ الفرع والموقع والقسم (صفحة الفروع ونافذة معاينة الفرع). يحتاج \$est و\$employees و\$deptLocs و\$locTypes --}}
@php use App\Models\Location; @endphp
@include('partials.branch-dialog')

<x-form-dialog id="dlg-location" :label="__('موقع')" :action="route('manage.store', 'location')" :hint="__('المعرض يُباع منه، والمستودع للتخزين، ومركز الصيانة يستقبل أوامر الشغل وتُصرف منه قطعها.')">
    <input type="hidden" name="branch_id">
    <div><label class="label">{{ __('النوع') }}</label><select required name="type" class="input" data-on-open data-loc-sites="{{ json_encode($est->branches()->with('activity')->get()->mapWithKeys(fn ($b) => [$b->id => array_values(array_filter(array_keys(Location::TYPES), fn ($t) => $t !== 'service_center' || \App\Support\Addons::chosen($est, 'workshop') || \App\Support\ActivityCatalog::allowsSite($t, $b->activityKinds())))])) }}" onchange="const s = JSON.parse(this.dataset.locSites)[this.form.elements.branch_id.value]; if (s) [...this.options].forEach((o) => { o.hidden = o.disabled = !s.includes(o.value) && o.value !== this.value; }); this.form.querySelectorAll('[data-svc]').forEach((d) => { d.hidden = this.value !== 'service_center'; d.querySelector('select').disabled = d.hidden; })">@foreach (Location::TYPES as $k => $l)<option value="{{ $k }}">{{ __($l) }}</option>@endforeach</select></div>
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
    <label class="fd-check sm:col-span-2"><input type="hidden" name="is_active" value="0"><input type="checkbox" name="is_active" value="1" checked><span><span class="block font-medium">{{ __('مفعّل') }}</span><span class="text-xs text-slate-500">{{ \App\Platform\PosControls::words(__('القسم الموقوف لا يظهر في الصناديق والتقارير الجديدة'), __('القسم الموقوف لا يظهر في التقارير الجديدة')) }}</span></span></label>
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

{{-- ملكية الفرع وعقد الإيجار والخدمات والدفع (TAS-2865). يحتاج \$suppliers و\$assets، وحقول الدفع \$registers لمن له صلاحية المحاسبة --}}
<x-form-dialog id="dlg-ownership" :label="__('ملكية الفرع')" action="#" :hint="__('الملك يُسجَّل في الأصول الثابتة ليُهلَك المبنى على الفرع، والإيجار يُضاف عقده من «+ عقد إيجار».')">
    <div class="sm:col-span-2"><label class="label">{{ __('ملكية المقر') }}</label>
        <div class="flex flex-wrap gap-4 pt-1">@foreach (\App\Models\Branch::OWNERSHIP as $k => $l)<label class="flex items-center gap-2 text-sm"><input type="radio" name="ownership" value="{{ $k }}" data-on-open onchange="this.form.querySelectorAll('[data-owned]').forEach((d) => { d.hidden = this.form.ownership.value !== 'owned'; })"> {{ __($l) }}</label>@endforeach</div></div>
    <div data-owned><label class="label" for="own-since">{{ __('تاريخ التملك') }}</label><input id="own-since" name="owned_since" type="date" class="input" dir="ltr"></div>
    <div data-owned><label class="label" for="own-value">{{ __('قيمة العقار') }}</label><input id="own-value" name="property_value" type="number" step="0.01" min="0" class="input" dir="ltr"></div>
    <div data-owned><label class="label" for="own-deed">{{ __('رقم الصك') }}</label><input id="own-deed" name="deed_number" class="input" dir="ltr" maxlength="60"></div>
    <div data-owned><label class="label" for="own-asset">{{ __('الأصل الثابت') }}</label><select id="own-asset" name="fixed_asset_id" class="input"><option value="">{{ __('غير مربوط') }}</option>@foreach ($assets as $a)<option value="{{ $a->id }}">{{ $a->code }} · {{ $a->name }}</option>@endforeach</select></div>
</x-form-dialog>

<x-form-dialog id="dlg-lease" :label="__('عقد إيجار')" action="#" wide :tabs="true" :multipart="true">
    <div class="fd-sec">{{ __('العقد') }}</div>
    <div><label class="label" for="ls-annual">{{ __('الإيجار السنوي') }}</label><input id="ls-annual" name="annual_rent" type="number" step="0.01" min="0.01" class="input text-lg" required dir="ltr" oninput="leasePlan()"></div>
    <div><label class="label" for="ls-freq">{{ __('دورية الدفع') }}</label><select id="ls-freq" name="frequency" class="input" required data-on-open onchange="leasePlan()">@foreach (\App\Models\BranchLease::FREQUENCY_LABELS as $k => $l)<option value="{{ $k }}">{{ __($l) }}</option>@endforeach</select></div>
    <div><label class="label" for="ls-start">{{ __('تاريخ البداية') }}</label><input id="ls-start" name="starts_on" type="date" class="input" required dir="ltr" oninput="leasePlan()"></div>
    <div><label class="label" for="ls-end">{{ __('تاريخ النهاية') }}</label><input id="ls-end" name="ends_on" type="date" class="input" required dir="ltr" oninput="leasePlan()"></div>
    <div><label class="label" for="ls-inc">{{ __('الزيادة السنوية %') }}</label><input id="ls-inc" name="annual_increase" type="number" step="0.01" min="0" max="100" class="input" dir="ltr" placeholder="0" oninput="leasePlan()"></div>
    <div><label class="label" for="ls-dep">{{ __('التأمين') }}</label><input id="ls-dep" name="security_deposit" type="number" step="0.01" min="0" class="input" dir="ltr" placeholder="0"></div>
    <div><label class="label" for="ls-no">{{ __('رقم العقد') }}</label><input id="ls-no" name="contract_number" class="input" dir="ltr" maxlength="60"></div>
    <div><label class="label" for="ls-ejar">{{ __('رقم عقد إيجار') }}</label><input id="ls-ejar" name="ejar_number" class="input" dir="ltr" maxlength="60" placeholder="{{ __('من منصة إيجار إن وُجد') }}"></div>
    <div><label class="label" for="ls-notice">{{ __('مدة الإشعار (يوم)') }}</label><input id="ls-notice" name="notice_days" type="number" min="0" max="365" class="input" required dir="ltr"></div>
    <div><label class="label" for="ls-status">{{ __('الحالة') }}</label><select id="ls-status" name="status" class="input">@foreach (\App\Models\BranchLease::STATUSES as $k => $l)<option value="{{ $k }}">{{ __($l) }}</option>@endforeach</select></div>
    <label class="flex items-center gap-2 text-sm sm:col-span-2"><input type="hidden" name="auto_renew" value="0"><input type="checkbox" name="auto_renew" value="1"> {{ __('يتجدد تلقائيًا ما لم يُشعَر المؤجر قبل مدة الإشعار') }}</label>
    <div id="leasePlan" class="rounded-xl bg-slate-50 p-3 text-sm dark:bg-slate-800 sm:col-span-2"></div>
    <div class="fd-sec">{{ __('المؤجر') }}</div>
    <div class="sm:col-span-2"><label class="label" for="ls-name">{{ __('اسم المؤجر') }}</label><input id="ls-name" name="landlord_name" class="input" required maxlength="150"></div>
    <div><label class="label" for="ls-idn">{{ __('هوية المؤجر / السجل') }}</label><input id="ls-idn" name="landlord_id_number" class="input" dir="ltr" maxlength="30"></div>
    <div><label class="label" for="ls-phone">{{ __('جوال المؤجر') }}</label><input id="ls-phone" name="landlord_phone" class="input" dir="ltr" maxlength="30"></div>
    <div><label class="label" for="ls-iban">{{ __('الآيبان') }}</label><input id="ls-iban" name="landlord_iban" class="input font-mono" dir="ltr" maxlength="34" placeholder="SA…"></div>
    <div><label class="label" for="ls-party">{{ __('المؤجر في الموردين') }}</label><select id="ls-party" name="party_id" class="input"><option value="">—</option>@foreach ($suppliers as $s)<option value="{{ $s->id }}">{{ $s->name }}</option>@endforeach</select></div>
    <div class="fd-sec">{{ __('المرفقات والملاحظات') }}</div>
    <div class="sm:col-span-2"><label class="label" for="ls-file">{{ __('ملف العقد') }}</label><input id="ls-file" name="file" type="file" accept=".pdf,image/*" class="input"><p class="mt-1 text-xs text-slate-500">{{ __('PDF أو صورة حتى 10 ميجابايت. رفع ملف جديد يستبدل السابق.') }}</p></div>
    <div class="sm:col-span-2"><label class="label" for="ls-notes">{{ __('ملاحظات') }}</label><textarea id="ls-notes" name="notes" rows="3" class="input" maxlength="2000"></textarea></div>
</x-form-dialog>

<x-form-dialog id="dlg-utility" :label="__('خدمة')" action="#">
    <div><label class="label" for="ut-type">{{ __('النوع') }}</label><select id="ut-type" name="type" class="input" required data-on-open onchange="document.getElementById('ut-providers').innerHTML = (@js(\App\Models\BranchUtility::PROVIDERS)[this.value] || []).map((p) => `<option value='${p}'>`).join('')">@foreach (\App\Models\BranchUtility::TYPES as $k => $l)<option value="{{ $k }}">{{ __($l) }}</option>@endforeach</select></div>
    <div><label class="label" for="ut-provider">{{ __('الجهة') }}</label><input id="ut-provider" name="provider" class="input" maxlength="120" list="ut-providers"><datalist id="ut-providers"></datalist></div>
    <div><label class="label" for="ut-acc">{{ __('رقم الحساب') }}</label><input id="ut-acc" name="account_number" class="input font-mono" dir="ltr" maxlength="60"></div>
    <div><label class="label" for="ut-meter">{{ __('رقم العداد') }}</label><input id="ut-meter" name="meter_number" class="input font-mono" dir="ltr" maxlength="60"></div>
    <div class="sm:col-span-2"><label class="label" for="ut-sub">{{ __('اسم المشترك') }}</label><input id="ut-sub" name="subscriber_name" class="input" maxlength="150"></div>
    <div><label class="label" for="ut-avg">{{ __('متوسط الفاتورة الشهرية') }}</label><input id="ut-avg" name="avg_bill" type="number" step="0.01" min="0" class="input" dir="ltr"></div>
    <div><label class="label" for="ut-day">{{ __('يوم التذكير في الشهر') }}</label><input id="ut-day" name="due_day" type="number" min="1" max="28" class="input" dir="ltr"></div>
    <div class="sm:col-span-2"><label class="label" for="ut-notes">{{ __('ملاحظات') }}</label><textarea id="ut-notes" name="notes" rows="2" class="input" maxlength="1000"></textarea></div>
    <label class="flex items-center gap-2 text-sm"><input type="hidden" name="is_active" value="0"><input type="checkbox" name="is_active" value="1" checked> {{ __('مفعّلة') }}</label>
</x-form-dialog>

@if (isset($registers))
    <x-form-dialog id="dlg-lease-pay" :label="__('دفعة إيجار')" action="#">
        <p class="rounded-xl bg-slate-50 p-3 text-sm sm:col-span-2 dark:bg-slate-800" data-pay-info></p>
        @include('partials.pay-fields', ['prefix' => 'lp'])
    </x-form-dialog>
    <x-form-dialog id="dlg-bill" :label="__('فاتورة خدمة')" action="#">
        <p class="rounded-xl bg-slate-50 p-3 text-sm sm:col-span-2 dark:bg-slate-800" data-pay-info></p>
        <div><label class="label" for="bl-period">{{ __('شهر الفاتورة') }}</label><input id="bl-period" name="period" type="month" class="input" required dir="ltr"></div>
        <div><label class="label" for="bl-amount">{{ __('المبلغ') }}</label><input id="bl-amount" name="amount" type="number" step="0.01" min="0.01" class="input text-lg" required dir="ltr"></div>
        <div class="sm:col-span-2"><label class="label" for="bl-no">{{ __('رقم الفاتورة') }}</label><input id="bl-no" name="bill_number" class="input" dir="ltr" maxlength="60"></div>
        @include('partials.pay-fields', ['prefix' => 'bl'])
    </x-form-dialog>
@endif
<script>
    // نافذة دفع: عنوان وبيان خاصان، والصندوق الأول من فرع الدفعة إن وُجد
    function bcPay(id, url, title, info, branchId, values = {}) {
        openForm(id, values, url, 'POST');
        const dlg = document.getElementById(id), reg = dlg.querySelector('[data-pay-reg]');
        dlg.querySelector('[data-title]').textContent = title;
        dlg.querySelector('[data-pay-info]').textContent = info;
        dlg.querySelector('[data-pay-info]').hidden = ! info;
        dlg.querySelector('form .btn-primary').textContent = __('دفع');
        const own = reg && [...reg.options].find((o) => o.dataset.branch == branchId);
        if (own) { reg.value = own.value; reg.dispatchEvent(new Event('change')); }
    }
    // معاينة جدول الدفعات في نافذة العقد (الحساب النهائي في الخادم)
    function leasePlan() {
        const f = document.querySelector('#dlg-lease form'), box = document.getElementById('leasePlan');
        const annual = +f.annual_rent.value || 0, step = {monthly: 1, quarterly: 3, semiannual: 6, annual: 12}[f.frequency.value], inc = (+f.annual_increase.value || 0) / 100;
        const s = f.starts_on.value && new Date(f.starts_on.value), e = f.ends_on.value && new Date(f.ends_on.value);
        if (! annual || ! s || ! e || e <= s) { box.textContent = __('اكتب الإيجار السنوي والمدة لتظهر الدفعات.'); return; }
        const months = (e.getFullYear() - s.getFullYear()) * 12 + e.getMonth() - s.getMonth() + (e.getDate() >= s.getDate() - 1 ? 1 : 0);
        const n = Math.ceil(months / step), first = annual / 12 * step;
        let total = 0;
        for (let i = 0; i < n; i++) total += annual / 12 * Math.min(step, months - i * step) * Math.pow(1 + inc, Math.floor(i * step / 12));
        const fmt = (v) => v.toLocaleString('en', {minimumFractionDigits: 2, maximumFractionDigits: 2});
        box.textContent = __(':n دفعة، الأولى :first ر.س، وإجمالي العقد :total ر.س.').replace(':n', n).replace(':first', fmt(Math.min(first, annual / 12 * months))).replace(':total', fmt(total));
    }
</script>
