@php
    use App\Models\Activity;
    use App\Models\Location;
    $isOwner = auth()->user()->isOwner();
    $est = $establishment;
    $branchesAll = $branches;
    $scale = \App\Support\ScaleBarcode::settings($est);
    // باركود الميزان يظهر فقط لمن فعّل إضافته
    $scaleOn = \App\Support\Addons::on($est, 'scale');
    $salesForm = ['allow_negative_stock' => $est->settings['allow_negative_stock'] ?? false, 'block_below_cost' => $est->settings['block_below_cost'] ?? false, 'cross_branch_payments' => $est->settings['cross_branch_payments'] ?? false];
    // حالة التفعيل المحفوظة (لا المشروطة بالإضافة) حتى لا يُطفئها حفظ النافذة
    $scaleForm = collect($scale)->mapWithKeys(fn ($v, $k) => ["scale[$k]" => $v])->all() + ['scale[enabled]' => (bool) ($est->settings['scale']['enabled'] ?? false)];
    $yes = fn ($on) => $on ? __('مفعّل') : __('غير مفعّل');
    $invoiceTerms = \App\Support\InvoiceTerms::for($est);
    // الرئيسي أولًا ثم الفرعية بترتيب الإنشاء
    $activeActs = $est->activities->where('is_active', true)->sortBy(fn ($a) => [$a->is_primary ? 0 : 1, $a->id])->values();
    $primaryAct = $activeActs->firstWhere('is_primary', true) ?? $activeActs->first();
    $modeDesc = ['retail' => 'بيع الأصناف من المعرض والمستودع: الباركود والميزان والمخزون.', 'restaurant' => 'الطاولات، والمحلي والسفري والتوصيل، وإرسال الطلب إلى المطبخ وشاشته.'];
@endphp
<x-layouts.app :title="__('بيانات المنشأة')">
    <div class="card mb-6">
        <div class="flex flex-wrap items-start justify-between gap-4">
            <div class="flex items-center gap-3">
                @if ($invoiceTerms['logo'])<img src="{{ $invoiceTerms['logo'] }}" alt="{{ __('الشعار') }}" class="logo-img {{ $est->logoMono() ? 'logo-mono' : '' }} h-14 max-w-40 object-contain">@endif
                <div>
                    {{-- الاسم بلغة الواجهة أولًا، والآخر تحته --}}
                    <h2 class="text-xl font-bold">{{ $est->displayName() }}</h2>
                    @if ($estOther = collect([$est->name, $est->name_en])->filter()->first(fn ($n) => $n !== $est->displayName()))<div class="text-sm text-slate-500">{{ $estOther }}</div>@endif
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
                    <button type="button" class="btn btn-ghost" onclick='openForm("dlg-est", {{ json_encode(["name" => $est->name, "name_en" => $est->name_en, "brand_name" => $est->brand_name, "brand_name_en" => $est->brand_name_en, "vat_number" => $est->vat_number, "cr_number" => $est->cr_number, "address[city]" => $est->address["city"] ?? "", "address[district]" => $est->address["district"] ?? "", "address[street]" => $est->address["street"] ?? ""] + $est->activityFormValues() + collect(["building_number", "additional_number", "postal_code", "short_address", "business_category_en", "note"])->mapWithKeys(fn ($k) => ["address[$k]" => $est->address[$k] ?? ""])->all()) }}, "{{ route('manage.establishment') }}")'>{{ __('تعديل المنشأة') }}</button>
                </div>
            @endif
        </div>

        {{-- النشاط داخل بيانات المنشأة (TAS-2735): نشاط رئيسي واحد وأنشطة فرعية، والفئتان (التجزئة والمطاعم) تحددان السلوك وتُفعَّلان وتُوقفان هنا --}}
        <div class="mt-5 border-t border-slate-200 pt-4 dark:border-slate-800" data-activities>
            <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
                <span class="font-bold">{{ __('النشاط') }}</span>
                <div class="flex flex-wrap items-center gap-2 text-sm" data-activity-modes>
                    <span class="text-xs text-slate-500">{{ __('الفئات') }}</span>
                    @foreach (Activity::MODES as $mode => $label)
                        @php $on = $est->activities->where('mode', $mode)->contains('is_active', true); @endphp
                        <span @class(['inline-flex items-center gap-1.5 rounded-full border py-0.5 ps-3 pe-1', 'border-slate-900 dark:border-white' => $on, 'border-slate-200 text-slate-500 dark:border-slate-700' => ! $on]) data-activity-mode="{{ $mode }}" title="{{ __($modeDesc[$mode]) }}">
                            <span class="font-semibold">{{ __($label) }}</span>
                            <span class="text-xs">{{ $on ? __('مفعّلة') : __('غير مفعّلة') }}</span>
                            @if ($isOwner)
                                <form method="POST" action="{{ route('manage.activity-mode', $mode) }}" @if ($on) onsubmit="return confirm(@js(__('إيقاف فئة «:name»؟ بياناتها محفوظة وتعود بالتفعيل.', ['name' => __($label)])))" @endif>
                                    @csrf @method('PUT')
                                    <input type="hidden" name="on" value="{{ $on ? 0 : 1 }}">
                                    <button @class(['rounded-full px-2 py-0.5 text-xs font-semibold', 'hover:bg-slate-100 dark:hover:bg-slate-800' => $on, 'bg-slate-900 text-white dark:bg-white dark:text-slate-900' => ! $on])>{{ $on ? __('إيقاف') : __('تفعيل') }}</button>
                                </form>
                            @endif
                        </span>
                    @endforeach
                </div>
            </div>
            <ul class="divide-y divide-slate-200 rounded-xl border border-slate-200 text-sm dark:divide-slate-800 dark:border-slate-800">
                @foreach ($activeActs as $activity)
                    <li class="flex flex-wrap items-center gap-x-3 gap-y-1 px-3 py-2.5" data-activity="{{ $activity->id }}" @if ($activity->is_primary) data-primary @endif>
                        <span class="min-w-0 flex-1">
                            <span class="font-semibold">{{ $activity->kindName() }}</span>
                            @if ($activity->name !== Activity::kindLabel($activity->kind))<span class="text-slate-500"> · {{ $activity->name }}</span>@endif
                            <span class="block text-xs text-slate-500">{{ $activity->categoryLabel() }}</span>
                        </span>
                        <span @class(['badge shrink-0', 'bg-slate-900 text-white dark:bg-white dark:text-slate-900' => $activity->is_primary, 'bg-slate-100 text-slate-600 dark:bg-slate-800 dark:text-slate-300' => ! $activity->is_primary])>{{ $activity->is_primary ? __('رئيسي') : __('فرعي') }}</span>
                        <a href="{{ route('branches.index', ['activity' => $activity->id]) }}" class="shrink-0 text-xs text-slate-500 hover:underline">{{ __(':n فرع', ['n' => $activity->branches_count]) }}</a>
                        @if ($isOwner)<button type="button" class="btn btn-ghost shrink-0 !px-2 !py-0.5 text-xs" onclick='openForm("dlg-activity-{{ $activity->mode }}", {{ json_encode(["name" => $activity->name, "kind" => $activity->kind, "mode" => $activity->mode, "is_primary" => $activity->is_primary]) }}, "{{ route('manage.update', ['activity', $activity->id]) }}")'>{{ __('تعديل') }}</button>@endif
                    </li>
                @endforeach
            </ul>
            @if ($isOwner)
                <div class="mt-2 flex flex-wrap gap-x-4 gap-y-1">
                    @foreach (Activity::MODES as $mode => $label)
                        @if ($est->activities->where('mode', $mode)->contains('is_active', true))
                            <button type="button" class="text-xs font-semibold text-slate-600 hover:underline dark:text-slate-300" onclick='openForm("dlg-activity-{{ $mode }}", {{ json_encode(["mode" => $mode, "kind" => Activity::defaultKind($mode)]) }})'>+ {{ __('نشاط فرعي في :cat', ['cat' => __($label)]) }}</button>
                        @endif
                    @endforeach
                </div>
            @endif
        </div>
    </div>

    <div class="card min-w-0 !pt-2" data-tabs="structure">
        <div class="tabs mb-4" role="tablist" aria-label="{{ __('أقسام المنشأة') }}">
            @php $docAlerts = $documents->filter(fn ($d) => in_array($d->state()[0], ['expired', 'soon'], true))->count(); @endphp
            <button type="button" role="tab" class="tab" data-tab="documents">{{ __('الوثائق') }} <span @class(['tab-count', '!bg-rose-600 !text-white' => $docAlerts])>{{ $docAlerts ?: $documents->count() }}</span></button>
            <button type="button" role="tab" class="tab" data-tab="domain">{{ __('النطاق') }}@if ($est->domains->isNotEmpty()) @php $pending = $est->domains->whereNull('verified_at')->count(); @endphp<span @class(['tab-count', '!bg-amber-500 !text-white' => $pending])>{{ $pending ? '!' : $est->domains->count() }}</span>@endif</button>
            <button type="button" role="tab" class="tab" data-tab="sales">{{ __('البيع') }}</button>
            @if ($scaleOn)<button type="button" role="tab" class="tab" data-tab="scale">{{ __('الميزان') }}</button>@endif
        </div>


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

    {{-- نافذة نشاط لكل فئة: النوع من أنواعها، والاسم اختياري (فارغ = تسمية النوع). الفئة لا تتغير بعد الإنشاء --}}
    @foreach (\App\Models\Activity::MODES as $mode => $modeLabel)
        <x-form-dialog id="dlg-activity-{{ $mode }}" :label="__('نشاط — :cat', ['cat' => __(\App\Models\Activity::MODES[$mode])])" :action="route('manage.store', 'activity')" :hint="__('النشاط يحدد التسمية وتصنيفات البداية، والفئة تحدد طريقة البيع.')">
            <input type="hidden" name="mode" value="{{ $mode }}">
            {{-- الأنشطة مجمّعة حسب قطاعات الدليل، وتُختار من نافذة بحث بتصميم النظام --}}
            <div><label class="label">{{ __('النشاط') }}</label><select name="kind" class="input" required data-picker="activity" data-picker-add="0">@foreach (\App\Support\ActivityCatalog::sectors($mode) as $sector)<optgroup label="{{ __($sector['label']) }}">@foreach ($sector['kinds'] as $k => $d)<option value="{{ $k }}">{{ __($d[0]) }}</option>@endforeach</optgroup>@endforeach</select></div>
            <div><label class="label">{{ __('اسم مخصص (اختياري)') }}</label><input name="name" class="input" maxlength="100" placeholder="{{ __('مثل: قسم الإلكترونيات') }}"></div>
            <label class="fd-check sm:col-span-2"><input type="hidden" name="is_primary" value="0"><input type="checkbox" name="is_primary" value="1"><span><span class="block font-medium">{{ __('النشاط الرئيسي للمنشأة') }}</span><span class="text-xs text-slate-500">{{ __('للمنشأة نشاط رئيسي واحد، والباقي أنشطة فرعية. اختيار هذا النشاط يجعل السابق فرعيًا.') }}</span></span></label>
        </x-form-dialog>
    @endforeach

</x-layouts.app>
