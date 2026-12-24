@php
    use App\Models\Location;
    $isOwner = auth()->user()->isOwner();
    $act = $branch->activity;
    $sellsPos = \App\Platform\PosControls::sellsPos(auth()->user()->establishment); // بلا محل لا صناديق ولا أجهزة شبكة (TAS-3927)
    $tabs = [
        'departments' => [__('الأقسام'), $branch->departments->count()],
        'property' => [__('الملكية والإيجار'), null],
        'utilities' => [__('الخدمات'), $branch->utilities->count()],
        'documents' => [__('الوثائق'), $documents->count()],
        ...($sellsPos ? ['registers' => [__('الصناديق والأجهزة'), $branch->cashRegisters->count() + $branch->paymentTerminals->count()]] : []),
        'locations' => [__('المواقع والمخازن'), $branch->locations->count()],
        'staff' => [__('الموظفون'), $staff->count()],
    ];
    if ($branch->isCloud()) {
        unset($tabs['property']); // الفرع السحابي بلا مقر (TAS-2866)
    }
    if ($profit) {
        $tabs['profit'] = [__('الربح والخسارة'), null];
    }
    // هوية الفرع (TAS-2971): لمنشأة منحتها المنصة الميزة فقط
    $bbEnabled = \App\Support\BranchBrand::enabled($est);
    if ($bbEnabled) {
        $tabs = ['brand' => [__('هوية الفرع'), null]] + $tabs;
    }
    $canPay = auth()->user()->can('accounting');
    $lease = $branch->currentLease();
    $oldLeases = $branch->leases->reject(fn ($l) => $l->is($lease));
    $money = fn ($v) => '<bdi dir="ltr">'.number_format((float) $v, 2).'</bdi>';
    $leaseAlerts = $branch->leases->where('status', 'active')->sum(fn ($l) => $l->payments->filter(fn ($p) => in_array($p->state()[0], ['late', 'soon'], true))->count() + ($l->state()[0] === 'soon' || $l->state()[0] === 'expired' ? 1 : 0));
    $billsDue = $branch->utilities->where('is_active', true)->filter(fn ($u) => ! $u->bills->contains('period', $expectedPeriod))->count();
    $docAlerts = $documents->filter(fn ($d) => in_array($d->state()[0], ['expired', 'soon'], true))->count();
    $ownAddress = $branch->hasOwnAddress();
    $address = \App\Models\Branch::addressLine($ownAddress ? (array) $branch->address : (array) ($est->address ?? []));
    $cell = fn ($label, $value, $wide = false) => '<div class="min-w-0 bg-white px-3 py-2.5 dark:bg-slate-900'.($wide ? ' col-span-full' : '').'"><dt class="text-xs text-slate-500">'.e($label).'</dt><dd class="mt-0.5 break-words text-sm font-semibold">'.$value.'</dd></div>';
    $empty = fn ($text) => '<p class="rounded-xl border border-dashed border-slate-300 p-6 text-center text-sm text-slate-500 dark:border-slate-700">'.e($text).'</p>';
@endphp
<x-peek :title="$branch->name" wide :badge="$branch->is_active ? __('يعمل') : __('موقوف')" :tone="$branch->is_active ? 'good' : 'bad'">
    <section aria-label="{{ __('البيانات الأساسية') }}">
        <dl class="grid grid-cols-2 gap-px sm:grid-cols-4 overflow-hidden rounded-xl border border-slate-200 bg-slate-200 dark:border-slate-800 dark:bg-slate-800">
            {!! $cell(__('رمز الفرع'), '<span class="font-mono" dir="ltr">'.e($branch->code).'</span>') !!}
            {!! $cell(__('الهاتف'), $branch->phone ? '<span dir="ltr">'.e($branch->phone).'</span>' : '<span class="font-normal text-slate-400">—</span>') !!}
            {!! $cell(__('فئة النشاط'), e($act?->categoryLabel() ?? '—')) !!}
            {!! $cell(__('النشاط'), $act ? e($act->name) : '<span class="font-normal text-slate-400">'.e(__('بدون نشاط')).'</span>') !!}
            {{-- قنوات البيع (TAS-3866) --}}
            {!! $cell(__('قنوات البيع'), e(implode('، ', \App\Services\BranchChannels::labels($branch))), true) !!}
            {!! $cell(__('العنوان الوطني'), ($address !== '' ? e($address) : '<span class="font-normal text-slate-400">'.e(__('لم يُكتب بعد')).'</span>')
                .($ownAddress ? '' : '<span class="ms-1 text-xs font-normal text-slate-500">('.e($branch->isCloud() ? __('فرع بلا محل: عنوان المنشأة') : __('عنوان المنشأة')).')</span>')
                .(filled($branch->address['note'] ?? null) ? '<span class="mt-0.5 block text-xs font-normal text-slate-500">'.e($branch->address['note']).'</span>' : ''), true) !!}
        </dl>
    </section>

    <div data-btabs data-branch-peek="{{ route('branches.show', $branch, false) }}" class="md:flex md:items-start md:gap-6">
        <div class="tabs side-tabs -mx-5 mb-4 px-5" role="tablist" aria-label="{{ __('أقسام الفرع') }}">
            @foreach ($tabs as $key => [$label, $count])
                <button type="button" role="tab" class="tab whitespace-nowrap" data-btab="{{ $key }}">{{ $label }}@if ($key === 'utilities' && $billsDue)<span class="tab-count !bg-amber-500 !text-white" title="{{ __('فواتير لم تُسجَّل') }}">{{ $billsDue }}</span>@elseif ($count !== null) <span @class(['tab-count', '!bg-rose-600 !text-white' => $key === 'documents' && $docAlerts])>{{ $key === 'documents' && $docAlerts ? $docAlerts : $count }}</span>@elseif ($key === 'property' && $leaseAlerts)<span class="tab-count !bg-rose-600 !text-white">{{ $leaseAlerts }}</span>@endif</button>
            @endforeach
        </div>

        @if ($bbEnabled)
            @php
                $bb = \App\Support\BranchBrand::get($branch);
                $bbOwn = $bb['on'];
                $bbLogo = \App\Support\InvoiceTerms::logoUri(\App\Support\BranchBrand::logoPath($branch, false, $est));
                $bbDark = \App\Support\InvoiceTerms::logoUri(\App\Support\BranchBrand::logoPath($branch, true, $est));
            @endphp
            <section class="min-w-0 md:flex-1" data-bpanel="brand" role="tabpanel" hidden>
                <div class="mb-3 flex items-center justify-between gap-2">
                    <p class="text-xs text-slate-500">{{ $bbOwn ? __('لهذا الفرع هوية خاصة تظهر لعملائه.') : __('يتبع الفرع هوية المنشأة.') }}</p>
                    <button type="button" class="btn btn-ghost shrink-0 !px-3 !py-1 text-sm" onclick='openBranchBrand(@json(\App\Support\BranchBrand::formValues($branch)), @json(route('branches.brand', $branch)))'>{{ __('تعديل الهوية') }}</button>
                </div>
                <div class="flex flex-wrap items-center gap-4 rounded-xl border border-slate-200 p-4 dark:border-slate-800">
                    <div class="grid size-20 shrink-0 place-items-center overflow-hidden rounded-xl border border-slate-200 bg-white p-2 dark:border-slate-700">
                        @if ($bbLogo)<img src="{{ $bbLogo }}" alt="" class="max-h-full max-w-full object-contain">@else<span class="text-2xl font-bold">{{ mb_substr(\App\Support\BranchBrand::name($branch, $est), 0, 1) }}</span>@endif
                    </div>
                    @if ($bbOwn && $bb['logo_dark'])
                        <div class="grid size-20 shrink-0 place-items-center overflow-hidden rounded-xl border border-slate-700 bg-slate-900 p-2"><img src="{{ $bbDark }}" alt="" class="max-h-full max-w-full object-contain"></div>
                    @endif
                    <dl class="min-w-0 flex-1 space-y-1 text-sm">
                        <div><dt class="inline text-slate-500">{{ __('العلامة') }}:</dt> <dd class="inline font-semibold">{{ \App\Support\BranchBrand::name($branch, $est, 'ar') }}</dd></div>
                        <div><dt class="inline text-slate-500">{{ __('بالإنجليزية') }}:</dt> <dd class="inline font-semibold" dir="ltr">{{ \App\Support\BranchBrand::name($branch, $est, 'en') }}</dd></div>
                        <div class="flex items-center gap-2"><dt class="text-slate-500">{{ __('لون الفرع') }}:</dt>
                            <dd>@if ($bbOwn && $bb['color'])<span class="inline-flex items-center gap-1.5"><span class="size-4 rounded-full border border-slate-300 dark:border-slate-600" style="background: {{ $bb['color'] }}"></span><span dir="ltr" class="font-mono text-xs">{{ $bb['color'] }}</span></span>@else<span class="text-slate-500">{{ __('ألوان المنشأة') }}</span>@endif</dd></div>
                    </dl>
                </div>
            </section>
        @endif

        <section class="min-w-0 md:flex-1" data-bpanel="departments" role="tabpanel" hidden>
            <div class="mb-3 flex items-center justify-between gap-2">
                <p class="text-xs text-slate-500">{{ __('كل قسم يبيع من مكانه، وله مدير وفريق من الموظفين.') }}</p>
                <button type="button" class="btn btn-ghost shrink-0 !px-3 !py-1 text-sm" onclick='openForm("dlg-department", {branch_id: {{ $branch->id }}, type: "sales", is_active: 1})'>+ {{ __('قسم') }}</button>
            </div>
            <div class="grid gap-2 sm:grid-cols-2">
                @forelse ($branch->departments as $department)
                    @php($mgr = $department->managerEmployee())
                    <button type="button" onclick='openForm("dlg-department", {{ json_encode($department->only(["branch_id", "location_id", "type", "description", "code", "name", "is_active"]) + ["manager_employee_id" => $mgr?->id, "members" => $department->members->where("pivot.role", "member")->pluck("id")->values()]) }}, "{{ route('manage.update', ['department', $department->id]) }}")' class="flex min-w-0 flex-col items-start rounded-xl border border-slate-200 px-3 py-2 text-start text-sm hover:border-slate-400 dark:border-slate-800 dark:hover:border-slate-600">
                        <span class="flex w-full items-center gap-2"><span class="min-w-0 flex-1 truncate font-semibold">{{ $department->name }}</span>@unless ($department->is_active)<span class="badge badge-bad">{{ __('موقوف') }}</span>@endunless</span>
                        <span class="text-xs text-slate-500">{{ $department->typeLabel() }} · <span class="font-mono" dir="ltr">{{ $department->code }}</span></span>
                        <span class="mt-0.5 text-xs text-slate-500">{{ collect([$department->location?->name, $mgr ? __('المدير: :name', ['name' => $mgr->name]) : null, $department->members->count() ? __(':n موظف', ['n' => $department->members->count()]) : null])->filter()->join(' · ') ?: __('بلا مكان ولا فريق بعد') }}</span>
                    </button>
                @empty
                    <div class="sm:col-span-2">{!! $empty(__('لا توجد أقسام في هذا الفرع بعد.')) !!}</div>
                @endforelse
            </div>
        </section>

        @include('branches._costs')

        <section class="min-w-0 md:flex-1" data-bpanel="documents" role="tabpanel" hidden>
            <div class="mb-3 flex items-center justify-between gap-2">
                <p class="text-xs text-slate-500">{{ __('السجل التجاري الفرعي، ورخصة البلدية، والدفاع المدني… مع تنبيه قبل الانتهاء.') }}</p>
                <a href="{{ route('structure', ['doc_owner' => $branch->id]) }}#documents" class="btn btn-ghost shrink-0 !px-3 !py-1 text-sm">{{ __('إدارة الوثائق') }}</a>
            </div>
            @if ($documents->isEmpty())
                {!! $empty(__('لا توجد وثائق لهذا الفرع بعد.')) !!}
            @else
                <ul class="divide-y divide-slate-200 rounded-xl border border-slate-200 text-sm dark:divide-slate-800 dark:border-slate-800">
                    @foreach ($documents as $doc)
                        @php([$k, $tone, $stateText] = $doc->state())
                        <li class="flex flex-wrap items-center gap-x-3 gap-y-1 px-3 py-2">
                            <span class="min-w-0 flex-1"><span class="font-semibold">{{ $doc->label() }}</span>@if ($doc->number)<span class="ms-1 font-mono text-xs text-slate-500" dir="ltr">{{ $doc->number }}</span>@endif
                                @if ($doc->expires_on)<span class="block text-xs text-slate-500">{{ __('تنتهي :date', ['date' => $doc->expires_on->format('Y-m-d')]) }}</span>@endif</span>
                            <span @class(['badge', 'badge-'.$tone => $tone])>{{ $stateText }}</span>
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>

        @if ($sellsPos)
        <section class="min-w-0 md:flex-1" data-bpanel="registers" role="tabpanel" hidden>
            <div class="mb-3 flex items-center justify-between gap-2">
                <span class="text-sm font-semibold">{{ __('الصناديق') }}</span>
                <a href="{{ route('registers') }}" class="btn btn-ghost shrink-0 !px-3 !py-1 text-sm">{{ __('إدارة الصناديق والأجهزة') }}</a>
            </div>
            @if ($branch->cashRegisters->isEmpty())
                {!! $empty(__('لا توجد صناديق في هذا الفرع بعد.')) !!}
            @else
                <ul class="divide-y divide-slate-200 rounded-xl border border-slate-200 text-sm dark:divide-slate-800 dark:border-slate-800">
                    @foreach ($branch->cashRegisters as $reg)
                        <li class="flex flex-wrap items-center gap-x-3 gap-y-1 px-3 py-2">
                            <span class="min-w-0 flex-1"><span class="font-semibold">{{ $reg->name }}</span> <span class="font-mono text-xs text-slate-500" dir="ltr">{{ $reg->code }}</span>
                                <span class="block text-xs text-slate-500">{{ collect([$reg->location?->name, $reg->department?->name])->filter()->join(' · ') ?: '—' }}</span></span>
                            <span @class(['badge', 'badge-good' => $reg->is_active, 'badge-bad' => ! $reg->is_active])>{{ $reg->is_active ? __('يعمل') : __('موقوف') }}</span>
                        </li>
                    @endforeach
                </ul>
            @endif
            <div class="mb-3 mt-5 text-sm font-semibold">{{ __('أجهزة الشبكة') }}</div>
            @if ($branch->paymentTerminals->isEmpty())
                {!! $empty(__('لا توجد أجهزة شبكة في هذا الفرع.')) !!}
            @else
                <ul class="divide-y divide-slate-200 rounded-xl border border-slate-200 text-sm dark:divide-slate-800 dark:border-slate-800">
                    @foreach ($branch->paymentTerminals as $t)
                        <li class="flex flex-wrap items-center gap-x-3 gap-y-1 px-3 py-2">
                            <span class="min-w-0 flex-1"><span class="font-semibold">{{ $t->name }}</span>@if ($t->provider)<span class="text-xs text-slate-500"> · {{ $t->provider }}</span>@endif
                                <span class="block text-xs text-slate-500">TID <span class="font-mono" dir="ltr">{{ $t->terminal_id }}</span>@if ($t->cashRegister) · {{ $t->cashRegister->name }}@endif</span></span>
                            <span @class(['badge', 'badge-good' => $t->is_active, 'badge-bad' => ! $t->is_active])>{{ $t->is_active ? __('يعمل') : __('موقوف') }}</span>
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>
        @endif

        <section class="min-w-0 md:flex-1" data-bpanel="locations" role="tabpanel" hidden>
            <div class="mb-3 flex items-center justify-between gap-2">
                <p class="text-xs text-slate-500">{{ __('المعرض يُباع منه، والمستودع للتخزين، ومركز الصيانة يستقبل أوامر الشغل.') }}</p>
                <button type="button" class="btn btn-ghost shrink-0 !px-3 !py-1 text-sm" onclick='openForm("dlg-location", {branch_id: {{ $branch->id }}, type: "warehouse", is_sellable: 0, is_active: 1})'>+ {{ __('موقع') }}</button>
            </div>
            @if ($branch->locations->isEmpty())
                {!! $empty(__('لا توجد مواقع في هذا الفرع بعد.')) !!}
            @else
                <ul class="divide-y divide-slate-200 rounded-xl border border-slate-200 text-sm dark:divide-slate-800 dark:border-slate-800">
                    @foreach ($branch->locations->sortBy('type') as $location)
                        <li>
                            <button type="button" class="flex w-full flex-wrap items-center gap-x-3 gap-y-1 px-3 py-2 text-start hover:bg-slate-50 dark:hover:bg-slate-800/50" onclick='openForm("dlg-location", {{ json_encode($location->only(["branch_id", "type", "service_kind", "code", "name", "is_sellable", "is_active"])) }}, "{{ route('manage.update', ['location', $location->id]) }}")'>
                                <span class="min-w-0 flex-1"><span class="font-semibold">{{ $location->name }}</span> <span class="font-mono text-xs text-slate-500" dir="ltr">{{ $location->code }}</span>
                                    <span class="block text-xs text-slate-500">{{ __(Location::TYPES[$location->type] ?? $location->type) }}@if ($location->service_kind) ({{ __(\App\Models\WorkOrder::KINDS[$location->service_kind] ?? '') }})@endif · {{ $location->is_sellable ? __('يُباع منه') : __('لا يُباع منه') }}</span></span>
                                <span @class(['badge', 'badge-good' => $location->is_active, 'badge-bad' => ! $location->is_active])>{{ $location->is_active ? __('يعمل') : __('موقوف') }}</span>
                            </button>
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>

        <section class="min-w-0 md:flex-1" data-bpanel="staff" role="tabpanel" hidden>
            @if ($staff->isEmpty())
                {!! $empty(__('لا يوجد موظفون نشطون في هذا الفرع.')) !!}
            @else
                <ul class="divide-y divide-slate-200 rounded-xl border border-slate-200 text-sm dark:divide-slate-800 dark:border-slate-800">
                    @foreach ($staff as $e)
                        <li class="flex items-center gap-3 px-3 py-2">
                            <span class="grid size-8 shrink-0 place-items-center rounded-full bg-slate-100 text-xs font-bold dark:bg-slate-800">{{ mb_substr($e->name, 0, 1) }}</span>
                            <span class="min-w-0 flex-1"><span class="block truncate font-semibold">@if (auth()->user()->canRoute('hr.employees.show'))<a href="{{ route('hr.employees.show', $e) }}" class="hover:underline">{{ $e->name }}</a>@else{{ $e->name }}@endif</span>
                                <span class="block truncate text-xs text-slate-500">{{ collect([$e->job_title, $e->department?->name])->filter()->join(' · ') ?: '—' }}</span></span>
                            <span class="shrink-0 font-mono text-xs text-slate-500" dir="ltr">{{ $e->code }}</span>
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>
    </div>
    @if ($isOwner)
        <x-slot:actions>
            <button type="button" class="btn btn-primary" onclick='openForm("dlg-branch", {{ json_encode($branch->formValues()) }}, "{{ route('manage.update', ['branch', $branch->id]) }}")'>{{ __('تعديل الفرع') }}</button>
        </x-slot:actions>
    @endif
</x-peek>
