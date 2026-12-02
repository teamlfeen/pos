@php
    use App\Models\Activity;
    use App\Models\Location;
    $isOwner = auth()->user()->isOwner();
    $est = $establishment;
    $branchesAll = $branches;
    $invoiceTerms = \App\Support\InvoiceTerms::for($est);
    // الرئيسي أولًا ثم الفرعية بترتيب الإنشاء
    $activeActs = $est->activities->where('is_active', true)->sortBy(fn ($a) => [$a->is_primary ? 0 : 1, $a->id])->values();
    $primaryAct = $activeActs->firstWhere('is_primary', true) ?? $activeActs->first();
    $modeDesc = ['retail' => 'بيع الأصناف من المعرض والمستودع: الباركود والميزان والمخزون.', 'restaurant' => 'الطاولات، والمحلي والسفري والتوصيل، وإرسال الطلب إلى المطبخ وشاشته.'];
@endphp
<x-layouts.app :title="__('بيانات المنشأة')">
    <div class="card mb-6 min-w-0">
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
                <dt class="text-slate-500">{{ __('نوع الكيان') }}</dt><dd>{{ __(\App\Models\Establishment::LEGAL_TYPES[$est->legal_type] ?? '') }}@if ($est->legal_type === 'freelance' && $est->freelance_number) · <bdi dir="ltr">{{ $est->freelance_number }}</bdi>@endif</dd>
                <dt class="text-slate-500">{{ __('التوثيق') }}</dt><dd data-legal-badge><span class="badge {{ $est->legalStateBadge() }}">{{ $est->legalStateLabel() }}</span>@if ($est->legal_status === 'rejected' && $est->legal_note)<span class="block text-xs text-slate-500">{{ $est->legal_note }}</span>@endif</dd>
            </dl>
            @if ($isOwner)
                <div class="flex gap-2">
                    <button type="button" class="btn btn-ghost" onclick='openForm("dlg-est", {{ json_encode($est->formValues(), JSON_HEX_APOS) }}, "{{ route('manage.establishment') }}")'>{{ __('تعديل المنشأة') }}</button>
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

        {{-- الوثائق داخل بطاقة المنشأة (TAS-2769) --}}
        @include('org-documents._tab')
    </div>

    @include('partials.payout-account')

    {{-- النطاقات والبيع والسياسات صارت صفحات مستقلة في القائمة (TAS-2769) --}}
    <div class="grid gap-4 sm:grid-cols-2">
        <a href="{{ route('domains.index') }}" class="card !p-4 transition hover:border-slate-400 dark:hover:border-slate-600" data-link="domains">
            <div class="font-bold">{{ __('النطاقات') }}</div>
            <div class="mt-1 text-sm text-slate-500">{{ $est->domains->isEmpty() ? __('لا نطاق خاص بعد — الروابط على نطاق المنصة') : $est->domains->pluck('domain')->implode(' · ') }}</div>
        </a>
        <a href="{{ route('sales-policies.index') }}" class="card !p-4 transition hover:border-slate-400 dark:hover:border-slate-600" data-link="sales-policies">
            <div class="font-bold">{{ __('البيع والسياسات') }}</div>
            <div class="mt-1 text-sm text-slate-500">{{ __('قواعد البيع، والخصم، والمرتجع والاستبدال، والتقريب، والضمان، وسياسات المتجر') }}</div>
        </a>
    </div>

    @include('partials.est-dialog')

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
