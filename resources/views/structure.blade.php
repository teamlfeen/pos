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
    $modeDesc = ['retail' => 'بيع الأصناف من المعرض والمستودع: الباركود والميزان والمخزون.', 'restaurant' => 'الطاولات، والمحلي والسفري والتوصيل، وإرسال الطلب إلى المطبخ وشاشته.',
        'courier' => 'شبكة الفروع ومراكز الفرز ونقاط الاستلام والخزائن الذكية، وأنواع الشحن وقوائم الأسعار.'];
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
                {{-- العمل الحر بلا سجل تجاري ولا رقم ضريبي (BUG-4209، TAS-3558): وثيقته مكانهما --}}
                @if ($est->legal_type === 'freelance')
                    <dt class="text-slate-500">{{ __('وثيقة العمل الحر') }}</dt><dd class="tabular-nums"><bdi dir="ltr">{{ $est->freelance_number ?: '—' }}</bdi></dd>
                @else
                    <dt class="text-slate-500">{{ __('الرقم الضريبي') }}</dt><dd class="tabular-nums"><bdi dir="ltr">{{ $est->vat_number ?: '—' }}</bdi></dd>
                    <dt class="text-slate-500">{{ __('السجل التجاري') }}</dt><dd class="tabular-nums"><bdi dir="ltr">{{ $est->cr_number ?: '—' }}</bdi></dd>
                @endif
                <dt class="text-slate-500">{{ __('الضريبة') }}</dt><dd><a href="{{ route('taxes.index') }}" class="hover:underline">{{ $est->vat_number ? (float) $est->vat_rate.'%' : __('غير مسجل') }} · {{ $est->prices_include_vat ? __('الأسعار شاملة') : __('الأسعار غير شاملة') }}</a></dd>
                <dt class="text-slate-500">{{ __('العنوان الوطني') }}</dt><dd>{{ collect([$est->address['short_address'] ?? null, $est->address['building_number'] ?? null, $est->address['postal_code'] ?? null])->filter()->implode(' · ') ?: '—' }}</dd>
                <dt class="text-slate-500">{{ __('العملة') }}</dt><dd>{{ $est->currency }}</dd>
                <dt class="text-slate-500">{{ __('نوع الكيان') }}</dt><dd>{{ __(\App\Models\Establishment::LEGAL_TYPES[$est->legal_type] ?? '') ?: '—' }}</dd>
                <dt class="text-slate-500">{{ __('التوثيق') }}</dt><dd><a href="#legal" class="hover:underline"><span class="badge {{ $est->legalStateBadge() }}">{{ $est->legalStateLabel() }}</span></a></dd>
            </dl>
            @if ($isOwner)
                <div class="flex gap-2">
                    <button type="button" class="btn btn-ghost" onclick='openForm("dlg-est", {{ json_encode($est->formValues(), JSON_HEX_APOS) }}, "{{ route('manage.establishment') }}")'>{{ __('تعديل المنشأة') }}</button>
                </div>
            @endif
        </div>

        {{-- النشاط داخل بيانات المنشأة (TAS-2735): نشاط رئيسي واحد وأنشطة فرعية، والفئتان (التجزئة والمطاعم) تحددان السلوك وتُفعَّلان وتُوقفان هنا --}}
        @php
            // فئات النشاط المسموحة (TAS-2972): المقفلة تظهر بسببها، وطلب الفتح يصل إلى المنصة
            $aaLocked = \App\Platform\ActivityAccess::locked($est);
            $aaClosed = \App\Platform\ActivityAccess::lockedSectors($est);
            $aaRequests = $est->sectorRequests()->latest('id')->limit(10)->get();
            $aaPending = $aaRequests->where('status', 'pending')->pluck('sector')->all();
            // نشاط المنشأة مقفل (TAS-3141): لا إضافة ولا تغيير نوع ولا إيقاف إلا بطلب تراجعه المنصة، وطلب فتح الفئة يدخل فيه
            $aaFrozen = \App\Platform\ActivityAccess::frozen($est);
            $aaAskable = $aaFrozen ? [] : array_diff_key($aaClosed, array_flip($aaPending));
            $aaBusy = $aaRequests->where('status', 'pending')->pluck('activity_id')->filter()->all();
        @endphp
        <div id="activities" class="mt-5 scroll-mt-20 border-t border-slate-200 pt-4 dark:border-slate-800" data-activities>
            <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
                <span class="font-bold">{{ __('النشاط') }}</span>
                {{-- الفئات تظهر لمن يفعّلها بنفسه فقط؛ النشاط المحدد عند التسجيل (المقفل) تظهر فئته تحت اسمه، فلا تكرار ولا «غير مفعّلة» بلا فائدة --}}
                @unless ($aaFrozen)
                <div class="flex flex-wrap items-center gap-2 text-sm" data-activity-modes>
                    <span class="text-xs text-slate-500">{{ __('الفئات') }}</span>
                    @foreach (Activity::MODES as $mode => $label)
                        @php $on = $est->activities->where('mode', $mode)->contains('is_active', true); @endphp
                        <span @class(['inline-flex items-center gap-1.5 rounded-full border py-0.5 ps-3 pe-1', 'border-slate-900 dark:border-white' => $on, 'border-slate-200 text-slate-500 dark:border-slate-700' => ! $on]) data-activity-mode="{{ $mode }}" title="{{ __($modeDesc[$mode]) }}">
                            <span class="font-semibold">{{ __($label) }}</span>
                            <span class="text-xs">{{ $on ? __('مفعّلة') : __('غير مفعّلة') }}</span>
                            @if ($aaFrozen)
                            @elseif ($isOwner && ! $on && ! \App\Platform\ActivityAccess::allowsMode($est, $mode))
                                <span class="inline-flex items-center gap-1 rounded-full px-2 py-0.5 text-xs font-semibold text-slate-500" title="{{ __('غير مسموحة لمنشأتك حسب سجلها التجاري') }}" data-mode-locked>
                                    <svg class="size-3.5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" d="M7 11V8a5 5 0 0110 0v3M5 11h14v10H5z"/></svg>{{ __('مقفلة') }}</span>
                            @elseif ($isOwner)
                                <form method="POST" action="{{ route('manage.activity-mode', $mode) }}" @if ($on) onsubmit="return confirm(@js(__('إيقاف فئة «:name»؟ بياناتها محفوظة وتعود بالتفعيل.', ['name' => __($label)])))" @endif>
                                    @csrf @method('PUT')
                                    <input type="hidden" name="on" value="{{ $on ? 0 : 1 }}">
                                    <button @class(['rounded-full px-2 py-0.5 text-xs font-semibold', 'hover:bg-slate-100 dark:hover:bg-slate-800' => $on, 'bg-slate-900 text-white dark:bg-white dark:text-slate-900' => ! $on])>{{ $on ? __('إيقاف') : __('تفعيل') }}</button>
                                </form>
                            @endif
                        </span>
                    @endforeach
                </div>
                @endunless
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
                        @php $aaWait = $aaFrozen && in_array($activity->id, $aaBusy); @endphp
                        @if ($isOwner && $aaWait)<span class="badge shrink-0 border border-dashed border-slate-400 text-slate-600 dark:text-slate-300" data-activity-pending>{{ __('طلب قيد المراجعة') }}</span>@endif
                        @if ($isOwner)
                            {{-- إجراءات النشاط في قائمة واحدة بدل صف أزرار يلتف أو يُقص (طلب حسن 19/12) --}}
                            <x-menu :label="__('إجراءات')" class="shrink-0 [&>summary]:!px-2.5 [&>summary]:!py-1 [&>summary]:text-xs" data-activity-menu>
                                <button type="button" role="menuitem" class="menu-item" onclick='openForm("dlg-activity-{{ $activity->mode }}", {{ json_encode(["name" => $activity->name, "kind" => $activity->kind, "kind_label" => $activity->kindName(), "mode" => $activity->mode, "is_primary" => $activity->is_primary]) }}, "{{ route('manage.update', ['activity', $activity->id]) }}")'>{{ $aaFrozen ? __('تعديل الاسم أو جعله رئيسيًا') : __('تعديل') }}</button>
                                @if ($aaFrozen && ! $aaWait)
                                    <button type="button" role="menuitem" class="menu-item" onclick='openForm("dlg-act-change", {{ json_encode(["activity_id" => $activity->id, "current" => $activity->kindName()]) }})' data-activity-change>{{ __('طلب تغيير النشاط') }}<small>{{ __('تراجعه المنصة ثم يُطبَّق') }}</small></button>
                                    @unless (\App\Platform\ActivityChanges::stopBlocker($activity))<button type="button" role="menuitem" class="menu-item" onclick='openForm("dlg-act-stop", {{ json_encode(["activity_id" => $activity->id, "current" => $activity->kindName()]) }})' data-activity-stop>{{ __('طلب إيقاف النشاط') }}</button>@endunless
                                @endif
                            </x-menu>
                        @endif
                    </li>
                @endforeach
            </ul>
            @if ($isOwner && $aaFrozen)
                <div class="mt-2 flex flex-wrap items-center gap-x-4 gap-y-1">
                    <button type="button" class="text-xs font-semibold text-slate-600 hover:underline dark:text-slate-300" onclick='openForm("dlg-act-add", {})' data-activity-add-request>+ {{ __('طلب إضافة نشاط') }}</button>
                    <span class="text-xs text-slate-500" data-activity-frozen-note>{{ __('حُدد النشاط عند التسجيل، وتغييره بطلب تراجعه المنصة.') }}</span>
                </div>
            @elseif ($isOwner)
                <div class="mt-2 flex flex-wrap gap-x-4 gap-y-1">
                    @foreach (Activity::MODES as $mode => $label)
                        @if ($est->activities->where('mode', $mode)->contains('is_active', true))
                            <button type="button" class="text-xs font-semibold text-slate-600 hover:underline dark:text-slate-300" onclick='openForm("dlg-activity-{{ $mode }}", {{ json_encode(["mode" => $mode, "kind" => Activity::defaultKind($mode)]) }})'>+ {{ __('نشاط فرعي في :cat', ['cat' => __($label)]) }}</button>
                        @endif
                    @endforeach
                </div>
            @endif
        </div>

        @if ($aaFrozen && $aaRequests->isEmpty())
            <span id="activity-access" data-activity-access="frozen" hidden></span>
        @elseif ($aaFrozen || $aaLocked || $aaRequests->isNotEmpty())
            <div class="mt-3 rounded-xl border border-dashed border-slate-300 p-3 text-sm dark:border-slate-700" id="activity-access" data-activity-access="{{ $aaFrozen ? 'frozen' : ($aaLocked ? 'locked' : 'open') }}">
                <div class="flex flex-wrap items-start justify-between gap-2">
                    <div class="min-w-0 flex-1">
                        <span class="inline-flex items-center gap-1.5 font-semibold"><svg class="size-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" d="M7 11V8a5 5 0 0110 0v3M5 11h14v10H5z"/></svg>{{ $aaFrozen ? __('طلبات النشاط') : ($aaLocked ? __('فئات النشاط محددة من المنصة') : __('فئات النشاط مفتوحة')) }}</span>
                        @if ($aaFrozen)
                        @elseif ($aaLocked)
                            <p class="mt-1 text-xs text-slate-500">{{ __('تحدد المنصة فئات نشاط منشأتك حسب سجلها التجاري، فتظهر لك الأنشطة المسموحة فقط عند إضافة نشاط أو تغيير نوعه. أنشطتك الحالية تبقى كما هي.') }}</p>
                            <p class="mt-2 text-xs"><span class="text-slate-500">{{ __('المسموحة:') }}</span> {{ collect(\App\Platform\ActivityAccess::sectors($est))->map(fn ($k) => __(\App\Support\ActivityCatalog::SECTORS[$k]['label']))->implode('، ') }}</p>
                            @if ($aaClosed)<p class="mt-1 text-xs" data-locked-sectors><span class="text-slate-500">{{ __('المقفلة:') }}</span> {{ collect($aaClosed)->map(fn ($l) => __($l))->implode('، ') }}</p>@endif
                        @endif
                    </div>
                    @if ($isOwner && $aaAskable)
                        <button type="button" class="btn btn-ghost shrink-0 border border-slate-300 !py-1 text-xs max-sm:w-full dark:border-slate-700" onclick='openForm("dlg-sector-request", {})' data-sector-request-open>{{ __('طلب فتح فئة') }}</button>
                    @endif
                </div>
                @if ($aaRequests->isNotEmpty())
                    <ul class="mt-2 space-y-1 border-t border-slate-200 pt-2 text-xs dark:border-slate-800" data-sector-requests>
                        @foreach ($aaRequests->take(5) as $r)
                            <li class="flex flex-wrap items-center gap-x-2" data-sector-request="{{ $r->type }}"><span class="font-medium">{{ $r->summary() }}</span>
                                <span @class(['badge', 'border border-dashed border-slate-400 text-slate-600 dark:text-slate-300' => $r->status === 'pending', 'bg-slate-900 text-white dark:bg-white dark:text-slate-900' => $r->status === 'approved', 'border border-slate-300 text-slate-500 dark:border-slate-700' => $r->status === 'rejected'])>{{ __(\App\Models\SectorRequest::STATUSES[$r->status]) }}</span>
                                <bdi dir="ltr" class="text-slate-400">{{ $r->created_at->timezone(config('app.display_timezone'))->format('Y-m-d') }}</bdi>
                                @if ($r->status === 'rejected' && $r->note)<span class="w-full text-slate-500">{{ __('السبب:') }} {{ $r->note }}</span>@endif</li>
                        @endforeach
                    </ul>
                @endif
            </div>
        @endif

        {{-- الوثائق داخل بطاقة المنشأة (TAS-2769) --}}
        @include('org-documents._tab')
    </div>

    @include('partials.legal-request')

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
            @if ($aaFrozen)
                {{-- النوع ثابت، وتغييره بطلب (TAS-3141) --}}
                <div><label class="label" for="act-kl-{{ $mode }}">{{ __('النشاط') }}</label><input type="hidden" name="kind"><input id="act-kl-{{ $mode }}" name="kind_label" class="input" readonly>
                    <p class="mt-1 text-xs text-slate-500">{{ __('لتغيير النشاط استخدم «طلب تغيير».') }}</p></div>
            @else
            <div><label class="label">{{ __('النشاط') }}</label><select name="kind" class="input" required data-picker="activity" data-picker-add="0">@foreach (\App\Support\ActivityCatalog::sectors($mode) as $sk => $sector)@if (\App\Platform\ActivityAccess::allowsSector($est, $sk))<optgroup label="{{ __($sector['label']) }}">@foreach ($sector['kinds'] as $k => $d)<option value="{{ $k }}">{{ __($d[0]) }}</option>@endforeach</optgroup>@endif @endforeach
                @php $aaKept = $est->activities->where('mode', $mode)->pluck('kind')->unique()->reject(fn ($k) => \App\Platform\ActivityAccess::allowsKind($est, $k)); @endphp
                @if ($aaKept->isNotEmpty())<optgroup label="{{ __('أنشطتك الحالية (فئتها مقفلة)') }}">@foreach ($aaKept as $k)<option value="{{ $k }}">{{ __(\App\Models\Activity::kindLabel($k)) }}</option>@endforeach</optgroup>@endif</select>
                @if ($aaLocked && $aaClosed)<p class="mt-1 text-xs text-slate-500">{{ __('تظهر الفئات المسموحة لمنشأتك فقط. لغيرها استخدم «طلب فتح فئة».') }}</p>@endif</div>
            @endif
            <div><label class="label">{{ __('اسم مخصص (اختياري)') }}</label><input name="name" class="input" maxlength="100" placeholder="{{ __('مثل: قسم الإلكترونيات') }}"></div>
            <label class="fd-check sm:col-span-2"><input type="hidden" name="is_primary" value="0"><input type="checkbox" name="is_primary" value="1"><span><span class="block font-medium">{{ __('النشاط الرئيسي للمنشأة') }}</span><span class="text-xs text-slate-500">{{ __('للمنشأة نشاط رئيسي واحد، والباقي أنشطة فرعية. اختيار هذا النشاط يجعل السابق فرعيًا.') }}</span></span></label>
        </x-form-dialog>
    @endforeach

    {{-- طلبات النشاط بعد إنشاء المنشأة (TAS-3141): إضافة، وتغيير النوع (ولو إلى فئة أخرى)، وإيقاف --}}
    @if ($isOwner && $aaFrozen)
        <x-form-dialog id="dlg-act-add" :label="__('طلب إضافة نشاط')" :title="__('طلب إضافة نشاط')" :action="route('activity-access.change')" :submit="__('إرسال الطلب')"
            :hint="__('تراجع المنصة الطلب مع سجلك التجاري، ويُضاف النشاط بعد قبوله. تصلك النتيجة بالبريد وفي الإشعارات.')">
            <input type="hidden" name="type" value="add">
            <div class="sm:col-span-2"><label class="label" for="aa-add-kind">{{ __('النشاط المطلوب') }}</label>@include('partials.activity-kind-select', ['id' => 'aa-add-kind'])</div>
            <div class="sm:col-span-2"><label class="label" for="aa-add-name">{{ __('اسم مخصص (اختياري)') }}</label><input id="aa-add-name" name="name" class="input" maxlength="100" placeholder="{{ __('مثل: قسم الإلكترونيات') }}"></div>
            <div class="sm:col-span-2"><label class="label" for="aa-add-reason">{{ __('السبب') }}</label>
                <textarea id="aa-add-reason" name="reason" class="input" rows="3" maxlength="500" required placeholder="{{ __('مثل: أضفنا نشاط بيع القهوة إلى السجل التجاري') }}"></textarea></div>
        </x-form-dialog>
        <x-form-dialog id="dlg-act-change" :label="__('طلب تغيير النشاط')" :title="__('طلب تغيير النشاط')" :action="route('activity-access.change')" :submit="__('إرسال الطلب')"
            :hint="__('يتغير نوع النشاط بعد قبول المنصة، وتبقى فروعه وبياناته عليه. الانتقال إلى مطعم يجهّز الطاولات وشاشة المطبخ.')">
            <input type="hidden" name="type" value="change"><input type="hidden" name="activity_id">
            <div class="sm:col-span-2"><label class="label" for="aa-ch-current">{{ __('النشاط الحالي') }}</label><input id="aa-ch-current" name="current" class="input" readonly></div>
            <div class="sm:col-span-2"><label class="label" for="aa-ch-kind">{{ __('النشاط المطلوب') }}</label>@include('partials.activity-kind-select', ['id' => 'aa-ch-kind'])</div>
            <div class="sm:col-span-2"><label class="label" for="aa-ch-reason">{{ __('السبب') }}</label>
                <textarea id="aa-ch-reason" name="reason" class="input" rows="3" maxlength="500" required placeholder="{{ __('مثل: تحوّل المحل من بقالة إلى مقهى وعُدّل السجل التجاري') }}"></textarea></div>
        </x-form-dialog>
        <x-form-dialog id="dlg-act-stop" :label="__('طلب إيقاف نشاط')" :title="__('طلب إيقاف نشاط')" :action="route('activity-access.change')" :submit="__('إرسال الطلب')"
            :hint="__('يُوقف النشاط بعد قبول المنصة، وتبقى بياناته محفوظة.')">
            <input type="hidden" name="type" value="stop"><input type="hidden" name="activity_id">
            <div class="sm:col-span-2"><label class="label" for="aa-st-current">{{ __('النشاط') }}</label><input id="aa-st-current" name="current" class="input" readonly></div>
            <div class="sm:col-span-2"><label class="label" for="aa-st-reason">{{ __('السبب') }}</label>
                <textarea id="aa-st-reason" name="reason" class="input" rows="3" maxlength="500" required placeholder="{{ __('مثل: توقفنا عن هذا النشاط') }}"></textarea></div>
        </x-form-dialog>
    @endif

    {{-- طلب فتح فئة مقفلة (TAS-2972) --}}
    @if ($isOwner && $aaAskable)
        <x-form-dialog id="dlg-sector-request" :label="__('طلب فتح فئة نشاط')" :title="__('طلب فتح فئة نشاط')" :action="route('activity-access.request')" :submit="__('إرسال الطلب')"
            :hint="__('تراجع المنصة الطلب مع نشاط سجلك التجاري، وتصلك النتيجة بالبريد وفي الإشعارات.')">
            <div class="sm:col-span-2"><label class="label" for="sr-sector">{{ __('الفئة') }}</label>
                <select id="sr-sector" name="sector" class="input" required>@foreach ($aaAskable as $k => $label)<option value="{{ $k }}">{{ __($label) }}</option>@endforeach</select></div>
            <div class="sm:col-span-2"><label class="label" for="sr-reason">{{ __('السبب (اختياري)') }}</label>
                <textarea id="sr-reason" name="reason" class="input" rows="3" maxlength="500" placeholder="{{ __('مثل: أضفنا نشاط بيع القهوة إلى السجل التجاري') }}"></textarea></div>
        </x-form-dialog>
    @endif

</x-layouts.app>
