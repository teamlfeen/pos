@php
    use App\Models\Activity;
    use App\Models\Location;
    $isOwner = auth()->user()->isOwner();
    $est = $establishment;
    $branchesAll = $est->activities->flatMap->branches->merge($orphanBranches);
    // نافذة القسم: مواقع كل فرع (معارض ثم مستودعات) لبناء قائمة «المكان» حسب الفرع المختار
    $deptLocs = $branchesAll->mapWithKeys(fn ($b) => [$b->id => $b->locations->sortBy('type')->map(fn ($l) => ['id' => $l->id, 'name' => $l->name, 'type' => $l->type, 'active' => (bool) $l->is_active])->values()]);
    $locTypes = collect(Location::TYPES)->map(fn ($l) => __($l));
    $scale = \App\Support\ScaleBarcode::settings($est);
    // باركود الميزان يظهر فقط لمن فعّل إضافته
    $scaleOn = \App\Support\Addons::on($est, 'scale');
    $salesForm = ['allow_negative_stock' => $est->settings['allow_negative_stock'] ?? false, 'block_below_cost' => $est->settings['block_below_cost'] ?? false, 'cross_branch_payments' => $est->settings['cross_branch_payments'] ?? false];
    // حالة التفعيل المحفوظة (لا المشروطة بالإضافة) حتى لا يُطفئها حفظ النافذة
    $scaleForm = collect($scale)->mapWithKeys(fn ($v, $k) => ["scale[$k]" => $v])->all() + ['scale[enabled]' => (bool) ($est->settings['scale']['enabled'] ?? false)];
    $yes = fn ($on) => $on ? __('مفعّل') : __('غير مفعّل');
    $invoiceTerms = \App\Support\InvoiceTerms::for($est);
@endphp
<x-layouts.app :title="__('المنشأة والفروع')">
    <div class="card mb-6">
        <div class="flex flex-wrap items-start justify-between gap-4">
            <div class="flex items-center gap-3">
                @if ($invoiceTerms['logo'])<img src="{{ $invoiceTerms['logo'] }}" alt="{{ __('الشعار') }}" class="logo-img {{ $est->logoMono() ? 'logo-mono' : '' }} h-14 max-w-40 object-contain">@endif
                <div>
                    <h2 class="text-xl font-bold">{{ $est->name }}</h2>
                    <div class="text-sm text-slate-500">{{ $est->name_en }}</div>
                </div>
            </div>
            <dl class="grid grid-cols-2 gap-x-8 gap-y-1 text-sm sm:grid-cols-4">
                <dt class="text-slate-500">{{ __('الرقم الضريبي') }}</dt><dd class="tabular-nums">{{ $est->vat_number }}</dd>
                <dt class="text-slate-500">{{ __('السجل التجاري') }}</dt><dd class="tabular-nums">{{ $est->cr_number }}</dd>
                <dt class="text-slate-500">{{ __('الضريبة') }}</dt><dd><a href="{{ route('taxes.index') }}" class="hover:underline">{{ $est->vat_number ? (float) $est->vat_rate.'%' : __('غير مسجل') }} · {{ $est->prices_include_vat ? __('الأسعار شاملة') : __('الأسعار غير شاملة') }}</a></dd>
                <dt class="text-slate-500">{{ __('العنوان الوطني') }}</dt><dd>{{ collect([$est->address['short_address'] ?? null, $est->address['building_number'] ?? null, $est->address['postal_code'] ?? null])->filter()->implode(' · ') ?: '—' }}</dd>
                <dt class="text-slate-500">{{ __('العملة') }}</dt><dd>{{ $est->currency }}</dd>
            </dl>
            @if ($isOwner)
                <div class="flex gap-2">
                    <button type="button" class="btn btn-ghost" onclick='openForm("dlg-est", {{ json_encode(["name" => $est->name, "name_en" => $est->name_en, "brand_name" => $est->brand_name, "vat_number" => $est->vat_number, "cr_number" => $est->cr_number, "address[city]" => $est->address["city"] ?? "", "address[district]" => $est->address["district"] ?? "", "address[street]" => $est->address["street"] ?? ""] + collect(["building_number", "additional_number", "postal_code", "short_address", "business_category_en", "note"])->mapWithKeys(fn ($k) => ["address[$k]" => $est->address[$k] ?? ""])->all()) }}, "{{ route('manage.establishment') }}")'>{{ __('تعديل المنشأة') }}</button>
                    <button type="button" class="btn btn-primary" onclick='openForm("dlg-branch", {is_active: 1})'>+ {{ __('فرع') }}</button>
                </div>
            @endif
        </div>
    </div>

    {{-- الأنشطة ثابتة: تُفعَّل وتُوقف (لا تُضاف ولا تُحذف)، وكل فرع يتبع نشاطًا فعّالًا --}}
    <div class="mb-6 grid gap-3 sm:grid-cols-2" data-activities>
        @foreach ([
            'retail' => ['التجزئة', 'بيع الأصناف من المعرض والمستودع: الباركود والميزان والمخزون.', 'M3 9l1.5-5h15L21 9M3 9h18M3 9a3 3 0 006 0 3 3 0 006 0 3 3 0 006 0M5 12v8h14v-8M10 20v-5h4v5'],
            'restaurant' => ['المطعم والمقهى', 'الطاولات، والمحلي والسفري والتوصيل، وإرسال الطلب إلى المطبخ وشاشته.', 'M7 3v8a2 2 0 002 2v8M5 3v5a2 2 0 002 2M9 3v5a2 2 0 01-2 2M17 21V3c-2 0-4 2-4 6v5h4'],
        ] as $mode => [$label, $desc, $icon])
            @php
                $acts = $est->activities->where('mode', $mode);
                $on = $acts->contains('is_active', true);
                $branchCount = $acts->sum(fn ($a) => $a->branches->count());
            @endphp
            <div @class(['card flex items-start gap-3 !p-4', 'opacity-70' => ! $on])>
                <svg class="mt-0.5 size-6 shrink-0" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><path d="{{ $icon }}"/></svg>
                <div class="min-w-0 flex-1">
                    <div class="flex flex-wrap items-center gap-2"><span class="font-bold">{{ __($label) }}</span>
                        <span @class(['badge', 'border border-current' => $on])>{{ $on ? __('مفعّل') : __('غير مفعّل') }}</span>
                        @if ($on)<span class="text-xs text-slate-500">{{ __(':n فرع', ['n' => $branchCount]) }}</span>@endif</div>
                    <p class="mt-1 text-xs text-slate-500">{{ __($desc) }}</p>
                    @if ($isOwner && $on)
                        @foreach ($acts as $activity)
                            <button type="button" class="mt-1.5 text-xs text-slate-500 underline-offset-2 hover:text-slate-900 hover:underline dark:hover:text-white" onclick='openForm("dlg-activity", {{ json_encode($activity->only(["name", "mode"]) + ["is_active" => $activity->is_active ? 1 : 0]) }}, "{{ route('manage.update', ['activity', $activity->id]) }}")'>{{ $acts->count() > 1 ? __('تعديل «:name»', ['name' => $activity->name]) : __('تعديل اسم النشاط') }}</button>
                        @endforeach
                    @endif
                </div>
                @if ($isOwner)
                    <form method="POST" action="{{ route('manage.activity-mode', $mode) }}" class="shrink-0" @if ($on) onsubmit="return confirm(@js(__('إيقاف نشاط «:name»؟ بياناته محفوظة ويعود بالتفعيل.', ['name' => __($label)])))" @endif>
                        @csrf @method('PUT')
                        <input type="hidden" name="on" value="{{ $on ? 0 : 1 }}">
                        <button @class(['btn !py-1.5 text-sm', 'btn-ghost' => $on, 'btn-primary' => ! $on])>{{ $on ? __('إيقاف') : __('تفعيل') }}</button>
                    </form>
                @endif
            </div>
        @endforeach
    </div>

    @php
        // جدول الفروع: فلتر (بحث، نشاط، حالة) وترتيب بالأعمدة عبر رابط الصفحة، والصفحة تعود إلى تبويب الفروع
        $actById = $est->activities->keyBy('id');
        $cityOf = fn ($b) => ($b->address['city'] ?? null) ?: ($est->address['city'] ?? '');
        $rows = $branchesAll->map(fn ($b) => [
            'b' => $b, 'name' => $b->name, 'code' => $b->code, 'city' => $cityOf($b), 'own_city' => filled($b->address['city'] ?? null),
            'activity' => $actById[$b->activity_id] ?? null, 'registers' => $b->cashRegisters->count(),
            'employees' => (int) ($employeeCounts[$b->id] ?? 0), 'locations' => $b->locations->count(), 'departments' => $b->departments->count(),
        ]);
        $q = trim((string) request('q'));
        $fAct = request('activity'); $fStatus = request('status');
        $rows = $rows->filter(fn ($r) => ($q === '' || collect([$r['name'], $r['code'], $r['city'], $r['b']->phone])->contains(fn ($v) => $v && mb_stripos($v, $q) !== false))
            && (! $fAct || ($fAct === 'none' ? ! $r['activity'] : (string) $r['b']->activity_id === (string) $fAct))
            && (! $fStatus || ($fStatus === 'active') === $r['b']->is_active));
        $sortable = ['name' => 'الفرع', 'code' => 'الرمز', 'city' => 'المدينة', 'registers' => 'الصناديق', 'employees' => 'الموظفون'];
        $sort = array_key_exists(request('sort'), $sortable) ? request('sort') : 'code';
        $dir = request('dir') === 'desc' ? 'desc' : 'asc';
        $rows = $rows->sortBy(fn ($r) => $r[$sort], in_array($sort, ['registers', 'employees'], true) ? SORT_NUMERIC : SORT_NATURAL | SORT_FLAG_CASE, $dir === 'desc')->values();
        $sortUrl = fn ($k) => request()->fullUrlWithQuery(['sort' => $k, 'dir' => $sort === $k && $dir === 'asc' ? 'desc' : 'asc']).'#tab-branches';
        $filtered = $q !== '' || $fAct || $fStatus;
    @endphp
    <div class="card min-w-0 !pt-2" data-tabs="structure">
        <div class="tabs mb-4" role="tablist" aria-label="{{ __('أقسام المنشأة') }}">
            <button type="button" role="tab" class="tab" data-tab="branches">{{ __('الفروع') }} <span class="tab-count">{{ $branchesAll->count() }}</span></button>
            @php $docAlerts = $documents->filter(fn ($d) => in_array($d->state()[0], ['expired', 'soon'], true))->count(); @endphp
            <button type="button" role="tab" class="tab" data-tab="documents">{{ __('الوثائق') }} <span @class(['tab-count', '!bg-rose-600 !text-white' => $docAlerts])>{{ $docAlerts ?: $documents->count() }}</span></button>
            <button type="button" role="tab" class="tab" data-tab="domain">{{ __('النطاق') }}@if ($est->custom_domain) <span @class(['tab-count', '!bg-amber-500 !text-white' => ! $est->domain_verified_at])>{{ $est->domain_verified_at ? '✓' : '!' }}</span>@endif</button>
            <button type="button" role="tab" class="tab" data-tab="sales">{{ __('البيع') }}</button>
            @if ($scaleOn)<button type="button" role="tab" class="tab" data-tab="scale">{{ __('الميزان') }}</button>@endif
        </div>

        <section data-panel="branches" role="tabpanel">
            <form method="GET" action="{{ route('structure') }}#tab-branches" class="mb-4 flex flex-wrap items-end gap-2" data-branch-filters>
                <div class="min-w-48 flex-1"><label class="label !text-xs">{{ __('بحث') }}</label><input name="q" value="{{ $q }}" class="input" placeholder="{{ __('الاسم، الرمز، المدينة، الجوال') }}"></div>
                <div><label class="label !text-xs">{{ __('النشاط') }}</label><select name="activity" class="input !w-40"><option value="">{{ __('الكل') }}</option>
                    @foreach ($est->activities as $a)<option value="{{ $a->id }}" @selected((string) $fAct === (string) $a->id)>{{ $a->name }}</option>@endforeach
                    @if ($orphanBranches->isNotEmpty())<option value="none" @selected($fAct === 'none')>{{ __('بدون نشاط') }}</option>@endif</select></div>
                <div><label class="label !text-xs">{{ __('الحالة') }}</label><select name="status" class="input !w-32"><option value="">{{ __('الكل') }}</option><option value="active" @selected($fStatus === 'active')>{{ __('يعمل') }}</option><option value="inactive" @selected($fStatus === 'inactive')>{{ __('موقوف') }}</option></select></div>
                <input type="hidden" name="sort" value="{{ request('sort') }}"><input type="hidden" name="dir" value="{{ request('dir') }}">
                <button class="btn btn-primary">{{ __('تطبيق') }}</button>
                @if ($filtered)<a href="{{ route('structure') }}#tab-branches" class="btn btn-ghost">{{ __('مسح') }}</a>@endif
                <div class="ms-auto" data-cols-slot="structure-branches"></div>
            </form>

            <div class="relative overflow-x-auto rounded-xl border border-slate-200 dark:border-slate-800">
                <table class="table" data-cols="structure-branches">
                    <thead><tr>
                        @foreach (['name', 'code', 'city'] as $k)
                            <th data-col-label="{{ __($sortable[$k]) }}"><a href="{{ $sortUrl($k) }}" class="inline-flex items-center gap-1 hover:text-slate-900 dark:hover:text-white" @if ($sort === $k) aria-sort="{{ $dir === 'asc' ? 'ascending' : 'descending' }}" @endif>{{ __($sortable[$k]) }}<span class="text-[10px] {{ $sort === $k ? '' : 'opacity-0' }}" aria-hidden="true">{{ $sort === $k && $dir === 'desc' ? '▼' : '▲' }}</span></a></th>
                        @endforeach
                        <th>{{ __('النشاط') }}</th>
                        @foreach (['registers', 'employees'] as $k)
                            <th class="text-center" data-col-label="{{ __($sortable[$k]) }}"><a href="{{ $sortUrl($k) }}" class="inline-flex items-center gap-1 hover:text-slate-900 dark:hover:text-white" @if ($sort === $k) aria-sort="{{ $dir === 'asc' ? 'ascending' : 'descending' }}" @endif>{{ __($sortable[$k]) }}<span class="text-[10px] {{ $sort === $k ? '' : 'opacity-0' }}" aria-hidden="true">{{ $sort === $k && $dir === 'desc' ? '▼' : '▲' }}</span></a></th>
                        @endforeach
                        <th class="text-center" data-col-hidden>{{ __('المواقع') }}</th>
                        <th class="text-center" data-col-hidden>{{ __('الأقسام') }}</th>
                        <th>{{ __('الحالة') }}</th>
                        <th class="w-px"><span class="sr-only">{{ __('إجراءات') }}</span></th>
                    </tr></thead>
                    <tbody>
                        @forelse ($rows as $r)
                            @php $b = $r['b']; @endphp
                            <tr class="cursor-pointer hover:bg-slate-50 dark:hover:bg-slate-800/40" data-branch-row="{{ $b->id }}" onclick="if (! event.target.closest('a,button')) branchDetails({{ $b->id }})">
                                <td><div class="font-semibold">{{ $b->name }}</div>@if ($b->phone)<div class="text-xs text-slate-500" dir="ltr" style="text-align:start">{{ $b->phone }}</div>@endif</td>
                                <td class="font-mono text-sm" dir="ltr" style="text-align:start">{{ $b->code }}</td>
                                <td>{{ $r['city'] ?: '—' }}@if ($r['city'] && ! $r['own_city'])<div class="text-xs text-slate-500">{{ __('عنوان المنشأة') }}</div>@endif</td>
                                <td>@if ($r['activity'])<span class="badge bg-slate-100 text-slate-700 dark:bg-slate-800 dark:text-slate-300">{{ $r['activity']->name }}</span>@else<span class="badge badge-warn">{{ __('بدون نشاط') }}</span>@endif</td>
                                <td class="text-center tabular-nums">{{ $r['registers'] }}</td>
                                <td class="text-center tabular-nums">{{ $r['employees'] }}</td>
                                <td class="text-center tabular-nums">{{ $r['locations'] }}</td>
                                <td class="text-center tabular-nums">{{ $r['departments'] }}</td>
                                <td><span @class(['badge', 'badge-good' => $b->is_active, 'badge-bad' => ! $b->is_active])>{{ $b->is_active ? __('يعمل') : __('موقوف') }}</span></td>
                                <td class="whitespace-nowrap text-end">
                                    @if ($isOwner)<button type="button" class="btn btn-ghost !px-3 !py-1 text-sm" onclick='openForm("dlg-branch", {{ json_encode($b->formValues()) }}, "{{ route('manage.update', ['branch', $b->id]) }}")'>{{ __('تعديل') }}</button>@endif
                                    <button type="button" class="btn btn-ghost !px-3 !py-1 text-sm" aria-expanded="false" aria-controls="branch-more-{{ $b->id }}" data-branch-toggle="{{ $b->id }}" onclick="branchDetails({{ $b->id }})">{{ __('التفاصيل') }} <span aria-hidden="true" class="inline-block transition-transform">▾</span></button>
                                </td>
                            </tr>
                            <tr id="branch-more-{{ $b->id }}" hidden class="bg-slate-50/60 dark:bg-slate-900/40">
                                <td colspan="10" class="!p-4">
                                    {{-- على الشاشة الضيقة يبقى المحتوى بعرض الإطار الظاهر مهما مُرّر الجدول أفقيًا --}}
                                    <div class="sticky start-4 max-w-[calc(100vw-8rem)] md:static md:max-w-none">
                                    <div class="mb-3 flex flex-wrap items-center justify-between gap-2 text-xs text-slate-500"><span>{{ $b->hasOwnAddress() ? \App\Models\Branch::addressLine((array) $b->address) : __('العنوان: عنوان المنشأة') }}</span>
                                        <a href="{{ route('structure', ['doc_owner' => $b->id]) }}#tab-documents" class="font-semibold text-slate-700 hover:underline dark:text-slate-200">{{ __('الوثائق (:n)', ['n' => (int) ($docCounts[$b->id] ?? 0)]) }}</a></div>
                                    @include('partials.branch-card', ['branch' => $b, 'embedded' => true])
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="10" class="py-8 text-center text-sm text-slate-500">{{ $filtered ? __('لا توجد فروع تطابق الفلتر.') : __('لا توجد فروع بعد.') }}</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>

        @include('org-documents._tab')
        @include('structure._domain')

        <section data-panel="sales" role="tabpanel" hidden>
            <div class="grid gap-4 md:grid-cols-2">
                <div class="rounded-xl border border-slate-200 p-4 dark:border-slate-800">
                    <div class="mb-3 font-bold">{{ __('البيع') }}</div>
                    <dl class="space-y-2 text-sm">
                        <div class="flex justify-between gap-3"><dt class="text-slate-500">{{ __('البيع بدون رصيد') }}</dt><dd class="font-medium">{{ ($est->settings['allow_negative_stock'] ?? false) ? __('مسموح') : __('ممنوع') }}</dd></div>
                        <div class="flex justify-between gap-3"><dt class="text-slate-500">{{ __('البيع بأقل من التكلفة') }}</dt><dd class="font-medium">{{ ($est->settings['block_below_cost'] ?? false) ? __('ممنوع إلا بموافقة مدير') : __('مسموح') }}</dd></div>
                        <div class="flex justify-between gap-3"><dt class="text-slate-500">{{ __('تسديد ديون الفروع من الفروع') }}</dt><dd class="font-medium">{{ ($est->settings['cross_branch_payments'] ?? false) ? __('مسموح') : __('كل فرع يسدد فواتيره') }}</dd></div>
                    </dl>
                </div>
            </div>
            @if ($isOwner)<div class="mt-4 flex justify-end"><button type="button" class="btn btn-primary" onclick='openForm("dlg-sales", {{ json_encode($salesForm) }}, "{{ route('manage.sales-settings') }}")'>{{ __('تعديل إعدادات البيع') }}</button></div>@endif
        </section>
        @if ($scaleOn)
        <section data-panel="scale" role="tabpanel" hidden>
            <div class="grid gap-4 md:grid-cols-2">
                <div class="rounded-xl border border-slate-200 p-4 dark:border-slate-800">
                    <div class="mb-3 flex items-center justify-between gap-2"><span class="font-bold">{{ __('باركود الميزان') }}</span><span @class(['badge', 'bg-slate-900 text-white dark:bg-white dark:text-slate-900' => $scale['enabled'], 'bg-slate-100 text-slate-500 dark:bg-slate-800' => ! $scale['enabled']])>{{ $yes($scale['enabled']) }}</span></div>
                    <dl class="space-y-2 text-sm">
                        <div class="flex justify-between gap-3"><dt class="text-slate-500">{{ __('البادئة') }}</dt><dd class="font-mono" dir="ltr">{{ $scale['prefix'] }}</dd></div>
                        <div class="flex justify-between gap-3"><dt class="text-slate-500">{{ __('خانات رقم الصنف') }}</dt><dd class="tabular-nums">{{ $scale['plu_digits'] }}</dd></div>
                        <div class="flex justify-between gap-3"><dt class="text-slate-500">{{ __('الملصق يحمل') }}</dt><dd>{{ __(\App\Support\ScaleBarcode::MODES[$scale['mode']] ?? $scale['mode']) }}</dd></div>
                    </dl>
                </div>
                <p class="self-center text-sm text-slate-500">{{ __('اربط الصنف الموزون برقمه في الميزان من نافذة الصنف («منتج موزون»)، فيُقرأ وزنه أو سعره من ملصق الميزان في نقطة البيع.') }}</p>
            </div>
            @if ($isOwner)<div class="mt-4 flex justify-end"><button type="button" class="btn btn-primary" onclick='openForm("dlg-scale", {{ json_encode($scaleForm) }}, "{{ route('manage.sales-settings') }}")'>{{ __('تعديل إعدادات الميزان') }}</button></div>@endif
        </section>
        @endif

    </div>

    @include('partials.est-dialog')

    <x-form-dialog id="dlg-sales" :label="__('إعدادات البيع')" :action="route('manage.sales-settings')">
        <label class="fd-check sm:col-span-2"><input type="hidden" name="allow_negative_stock" value="0"><input type="checkbox" name="allow_negative_stock" value="1"><span><span class="block font-medium">{{ __('السماح بالبيع بدون رصيد') }}</span><span class="text-xs text-slate-500">{{ __('يمكن أن ينخفض الرصيد إلى ما دون الصفر حتى وصول المشتريات') }}</span></span></label>
        <label class="fd-check sm:col-span-2"><input type="hidden" name="block_below_cost" value="0"><input type="checkbox" name="block_below_cost" value="1"><span><span class="block font-medium">{{ __('منع البيع بأقل من التكلفة') }}</span><span class="text-xs text-slate-500">{{ __('لا يقل السعر بعد الخصم عن تكلفة الصنف إلا بموافقة مدير') }}</span></span></label>
        <label class="fd-check sm:col-span-2"><input type="hidden" name="cross_branch_payments" value="0"><input type="checkbox" name="cross_branch_payments" value="1"><span><span class="block font-medium">{{ __('السماح بتسديد ديون الفروع من الفروع') }}</span><span class="text-xs text-slate-500">{{ __('سند القبض أو الصرف في فرع يسدد فواتير الطرف في الفروع الأخرى. بدونه يسدد فواتير فرع الصندوق فقط، والباقي دفعة على الحساب.') }}</span></span></label>
    </x-form-dialog>

    @if ($scaleOn)
    <x-form-dialog id="dlg-scale" :label="__('إعدادات الميزان')" :action="route('manage.sales-settings')">
        <label class="fd-check sm:col-span-2"><input type="hidden" name="scale[enabled]" value="0"><input type="checkbox" name="scale[enabled]" value="1"><span><span class="block font-medium">{{ __('قراءة باركود الميزان') }}</span><span class="text-xs text-slate-500">{{ __('ملصق الميزان (13 رقم): البادئة + رقم الصنف + الوزن أو السعر + رقم تحقق') }}</span></span></label>
        <div><label class="label">{{ __('بادئة الباركود') }}</label><input name="scale[prefix]" class="input" dir="ltr" inputmode="numeric" maxlength="2" placeholder="2"></div>
        <div><label class="label">{{ __('خانات رقم الصنف') }}</label><select name="scale[plu_digits]" class="input"><option value="4">4</option><option value="5">5</option><option value="6">6</option></select></div>
        <div><label class="label">{{ __('الملصق يحمل') }}</label><select name="scale[mode]" class="input">@foreach (\App\Support\ScaleBarcode::MODES as $k => $l)<option value="{{ $k }}">{{ __($l) }}</option>@endforeach</select></div>
    </x-form-dialog>
    @endif

    <x-form-dialog id="dlg-activity" :label="__('نشاط')" :action="route('manage.store', 'activity')">
        {{-- الاسم فقط: النوع ثابت، والتفعيل والإيقاف من بطاقة النشاط أعلى الصفحة --}}
        <div class="sm:col-span-2"><label class="label">{{ __('الاسم') }}</label><input name="name" class="input" required placeholder="{{ __('التجزئة / المطعم') }}"></div>
        <input type="hidden" name="mode"><input type="hidden" name="is_active">
    </x-form-dialog>

    @include('partials.branch-dialog')

    <x-form-dialog id="dlg-location" :label="__('موقع')" :action="route('manage.store', 'location')" :hint="__('المعرض يُباع منه، والمستودع للتخزين، ومركز الصيانة يستقبل أوامر الشغل وتُصرف منه قطعها.')">
        <input type="hidden" name="branch_id">
        <div><label class="label">{{ __('النوع') }}</label><select name="type" class="input" data-on-open onchange="this.form.querySelectorAll('[data-svc]').forEach((d) => { d.hidden = this.value !== 'service_center'; d.querySelector('select').disabled = d.hidden; })">@foreach (Location::TYPES as $k => $l)<option value="{{ $k }}">{{ __($l) }}</option>@endforeach</select></div>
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
        // صف تفاصيل الفرع (المواقع والأقسام) يُفتح من الجدول، ويبقى مفتوحًا بعد حفظ نافذة من داخله
        function branchDetails(id, open) {
            const row = document.getElementById('branch-more-' + id), btn = document.querySelector(`[data-branch-toggle="${id}"]`);
            if (! row) return;
            row.hidden = open === undefined ? ! row.hidden : ! open;
            btn?.setAttribute('aria-expanded', String(! row.hidden));
            btn?.querySelector('span')?.classList.toggle('rotate-180', ! row.hidden);
            const ids = new Set(JSON.parse(sessionStorage.branchOpen || '[]').map(String));
            row.hidden ? ids.delete(String(id)) : ids.add(String(id));
            sessionStorage.branchOpen = JSON.stringify([...ids]);
        }
        JSON.parse(sessionStorage.branchOpen || '[]').forEach((id) => branchDetails(id, true));
        function deptCount() { const n = document.querySelectorAll('#dlg-department [name="members[]"]:checked').length, c = document.querySelector('#dlg-department [data-dept-count]'); if (c) c.textContent = n ? '(' + n + ')' : ''; }
    </script>
</x-layouts.app>
