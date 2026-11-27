@php
    use App\Models\Activity;
    use App\Models\Location;
    $isOwner = auth()->user()->isOwner();
    $est = $establishment;
    $branchesAll = $est->activities->flatMap->branches->merge($orphanBranches);
@endphp
<x-layouts.app title="المنشأة والفروع">
    <div class="card mb-6">
        <div class="flex flex-wrap items-start justify-between gap-4">
            <div>
                <h2 class="text-xl font-bold">{{ $est->name }}</h2>
                <div class="text-sm text-slate-500">{{ $est->name_en }}</div>
            </div>
            <dl class="grid grid-cols-2 gap-x-8 gap-y-1 text-sm sm:grid-cols-4">
                <dt class="text-slate-500">الرقم الضريبي</dt><dd class="tabular-nums">{{ $est->vat_number }}</dd>
                <dt class="text-slate-500">السجل التجاري</dt><dd class="tabular-nums">{{ $est->cr_number }}</dd>
                <dt class="text-slate-500">الضريبة</dt><dd><a href="{{ route('taxes.index') }}" class="hover:underline">{{ $est->vat_number ? (float) $est->vat_rate.'%' : 'غير مسجل' }} · {{ $est->prices_include_vat ? 'الأسعار شاملة' : 'الأسعار غير شاملة' }}</a></dd>
                <dt class="text-slate-500">العنوان الوطني</dt><dd>{{ collect([$est->address['short_address'] ?? null, $est->address['building_number'] ?? null, $est->address['postal_code'] ?? null])->filter()->implode(' · ') ?: '—' }}</dd>
                <dt class="text-slate-500">العملة</dt><dd>{{ $est->currency }}</dd>
            </dl>
            @if ($isOwner)
                <div class="flex gap-2">
                    <button type="button" class="btn btn-ghost" onclick='openForm("dlg-est", {{ json_encode(["name" => $est->name, "name_en" => $est->name_en, "vat_number" => $est->vat_number, "cr_number" => $est->cr_number, "allow_negative_stock" => $est->settings["allow_negative_stock"] ?? false, "block_below_cost" => $est->settings["block_below_cost"] ?? false, "scale[enabled]" => \App\Support\ScaleBarcode::settings($est)["enabled"], "scale[prefix]" => \App\Support\ScaleBarcode::settings($est)["prefix"], "scale[plu_digits]" => \App\Support\ScaleBarcode::settings($est)["plu_digits"], "scale[mode]" => \App\Support\ScaleBarcode::settings($est)["mode"], "address[city]" => $est->address["city"] ?? "", "address[district]" => $est->address["district"] ?? "", "address[street]" => $est->address["street"] ?? ""] + collect(["building_number", "additional_number", "postal_code", "short_address", "business_category_en"])->mapWithKeys(fn ($k) => ["address[$k]" => $est->address[$k] ?? ""])->all()) }}, "{{ route('manage.establishment') }}")'>تعديل المنشأة</button>
                    <button type="button" class="btn btn-ghost" onclick='openForm("dlg-activity", {mode: "retail", is_active: 1})'>+ نشاط</button>
                    <button type="button" class="btn btn-primary" onclick='openForm("dlg-branch", {is_active: 1})'>+ فرع</button>
                </div>
            @endif
        </div>
    </div>

    @foreach ($est->activities as $activity)
        <section class="mb-8">
            <div class="mb-3 flex items-center gap-2">
                <h3 class="text-lg font-bold">نشاط: {{ $activity->name }}</h3>
                <span class="badge bg-slate-100 text-slate-600 dark:bg-slate-800 dark:text-slate-300">{{ Activity::MODES[$activity->mode] }}</span>
                @unless ($activity->is_active)<span class="badge bg-amber-100 text-amber-700 dark:bg-amber-900/40 dark:text-amber-300">غير مفعّل</span>@endunless
                @if ($isOwner)<button type="button" class="text-sm text-slate-500 hover:text-brand-600" onclick='openForm("dlg-activity", {{ json_encode($activity->only(["name", "mode", "is_active"])) }}, "{{ route('manage.update', ['activity', $activity->id]) }}")'>تعديل</button>@endif
            </div>
            <div class="grid gap-4 lg:grid-cols-2">
                @forelse ($activity->branches as $branch)
                    @include('partials.branch-card', ['branch' => $branch])
                @empty
                    <div class="card text-sm text-slate-500">لا توجد فروع لهذا النشاط.</div>
                @endforelse
            </div>
        </section>
    @endforeach
    @if ($orphanBranches->isNotEmpty())
        <section class="mb-8"><h3 class="mb-3 text-lg font-bold">فروع بدون نشاط</h3><div class="grid gap-4 lg:grid-cols-2">@foreach ($orphanBranches as $branch)@include('partials.branch-card', ['branch' => $branch])@endforeach</div></section>
    @endif

    <x-form-dialog id="dlg-est" label="المنشأة" :action="route('manage.establishment')" wide>
        <div><label class="label">الاسم</label><input name="name" class="input" required></div>
        <div><label class="label">الاسم بالإنجليزي</label><input name="name_en" class="input" dir="ltr"></div>
        <div><label class="label">الرقم الضريبي (15 رقم)</label><input name="vat_number" class="input" dir="ltr" inputmode="numeric"></div>
        <div><label class="label">السجل التجاري</label><input name="cr_number" class="input" dir="ltr"></div>
        <div><label class="label">النشاط بالإنجليزي (للهيئة)</label><input name="address[business_category_en]" class="input" dir="ltr" placeholder="Retail"></div>
        <div><label class="label">المدينة</label><input name="address[city]" class="input"></div>
        <div><label class="label">الحي</label><input name="address[district]" class="input"></div>
        <div><label class="label">الشارع</label><input name="address[street]" class="input"></div>
        <div><label class="label">رقم المبنى</label><input name="address[building_number]" class="input" dir="ltr" inputmode="numeric" maxlength="4" placeholder="2322"></div>
        <div><label class="label">الرقم الإضافي</label><input name="address[additional_number]" class="input" dir="ltr" inputmode="numeric" maxlength="4" placeholder="8228"></div>
        <div><label class="label">الرمز البريدي</label><input name="address[postal_code]" class="input" dir="ltr" inputmode="numeric" maxlength="5" placeholder="12214"></div>
        <div><label class="label">العنوان المختصر</label><input name="address[short_address]" class="input uppercase" dir="ltr" maxlength="8" placeholder="RRRD2929"></div>
        <div class="fd-sec">البيع والميزان</div>
        <label class="fd-check"><input type="hidden" name="allow_negative_stock" value="0"><input type="checkbox" name="allow_negative_stock" value="1"><span><span class="block font-medium">السماح بالبيع بدون رصيد</span><span class="text-xs text-slate-500">الرصيد ينزل تحت الصفر لين يوصل الشراء</span></span></label>
        <label class="fd-check"><input type="hidden" name="block_below_cost" value="0"><input type="checkbox" name="block_below_cost" value="1"><span><span class="block font-medium">منع البيع بأقل من التكلفة</span><span class="text-xs text-slate-500">السعر بعد الخصم ما ينزل تحت تكلفة الصنف إلا بموافقة مدير</span></span></label>
        <label class="fd-check sm:col-span-2"><input type="hidden" name="scale[enabled]" value="0"><input type="checkbox" name="scale[enabled]" value="1"><span><span class="block font-medium">قراءة باركود الميزان</span><span class="text-xs text-slate-500">ملصق الميزان (13 رقم): البادئة + رقم الصنف + الوزن أو السعر + رقم تحقق</span></span></label>
        <div><label class="label">بادئة الباركود</label><input name="scale[prefix]" class="input" dir="ltr" inputmode="numeric" maxlength="2" placeholder="2"></div>
        <div><label class="label">خانات رقم الصنف</label><select name="scale[plu_digits]" class="input"><option value="4">4</option><option value="5">5</option><option value="6">6</option></select></div>
        <div><label class="label">الملصق يحمل</label><select name="scale[mode]" class="input">@foreach (\App\Support\ScaleBarcode::MODES as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach</select></div>
    </x-form-dialog>

    <x-form-dialog id="dlg-activity" label="نشاط" :action="route('manage.store', 'activity')">
        <div class="sm:col-span-2"><label class="label">الاسم</label><input name="name" class="input" required placeholder="التجزئة / المطعم"></div>
        <div><label class="label">النوع</label><select name="mode" class="input">@foreach (Activity::MODES as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach</select></div>
        <label class="flex items-center gap-2 text-sm"><input type="hidden" name="is_active" value="0"><input type="checkbox" name="is_active" value="1" checked> مفعّل</label>
    </x-form-dialog>

    <x-form-dialog id="dlg-branch" label="فرع" :action="route('manage.store', 'branch')">
        <div><label class="label">النشاط</label><select name="activity_id" class="input">@foreach ($est->activities as $a)<option value="{{ $a->id }}">{{ $a->name }}</option>@endforeach</select></div>
        <div><label class="label">رمز الفرع</label><input name="code" class="input" required dir="ltr" placeholder="DMM"></div>
        <div class="sm:col-span-2"><label class="label">الاسم</label><input name="name" class="input" required></div>
        <div><label class="label">الهاتف</label><input name="phone" class="input" dir="ltr"></div>
        <label class="flex items-center gap-2 text-sm"><input type="hidden" name="is_active" value="0"><input type="checkbox" name="is_active" value="1" checked> مفعّل</label>
    </x-form-dialog>

    <x-form-dialog id="dlg-location" label="معرض / مستودع" :action="route('manage.store', 'location')">
        <input type="hidden" name="branch_id">
        <div><label class="label">النوع</label><select name="type" class="input">@foreach (Location::TYPES as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach</select></div>
        <div><label class="label">الرمز</label><input name="code" class="input" required dir="ltr" placeholder="WH3"></div>
        <div class="sm:col-span-2"><label class="label">الاسم</label><input name="name" class="input" required></div>
        <label class="flex items-center gap-2 text-sm"><input type="hidden" name="is_sellable" value="0"><input type="checkbox" name="is_sellable" value="1" checked> يُباع منه</label>
        <label class="flex items-center gap-2 text-sm"><input type="hidden" name="is_active" value="0"><input type="checkbox" name="is_active" value="1" checked> مفعّل</label>
    </x-form-dialog>

    <x-form-dialog id="dlg-department" label="قسم" :action="route('manage.store', 'department')">
        <input type="hidden" name="branch_id">
        <div><label class="label">الرمز</label><input name="code" class="input" required dir="ltr" placeholder="D3"></div>
        <div><label class="label">الاسم</label><input name="name" class="input" required></div>
        <div><label class="label">يبيع من</label><select name="location_id" class="input"><option value="">—</option>@foreach ($branchesAll as $b)@foreach ($b->locations as $l)<option value="{{ $l->id }}" data-branch="{{ $b->id }}">{{ $b->code }} · {{ $l->name }}</option>@endforeach @endforeach</select></div>
        <div><label class="label">مدير القسم</label><select name="manager_id" class="input"><option value="">—</option>@foreach ($users as $u)<option value="{{ $u->id }}">{{ $u->name }}</option>@endforeach</select></div>
        <label class="flex items-center gap-2 text-sm"><input type="hidden" name="is_active" value="0"><input type="checkbox" name="is_active" value="1" checked> مفعّل</label>
    </x-form-dialog>
</x-layouts.app>
