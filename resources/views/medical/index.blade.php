{{-- الاستقبال والزيارات (TAS-2979): أعداد الحالات، وتابات بالحالة (المفتوحة افتراضيًا)، وبحث بالرقم أو المريض أو الجوال،
     ومواعيد اليوم التي لم تبدأ زيارتها، وزيارة جديدة من نافذة (المريض، والعيادة والطبيب، وبطاقة التأمين، والشكوى) --}}
@php
    $tz = config('app.display_timezone');
    $st = \App\Models\MedicalVisit::STATUSES;
    $open = (int) collect($counts)->only(['waiting', 'in_room', 'done'])->sum();
    $ready = $clinics->isNotEmpty() && $doctors->isNotEmpty();
    $badge = fn ($s) => ['badge whitespace-nowrap', 'badge-warn' => $s === 'waiting', 'badge-good' => in_array($s, ['done', 'billed'], true), 'badge-bad' => $s === 'cancelled'];
    $policyData = $policies->map(fn ($list) => $list->map(fn ($p) => ['id' => $p->id, 'label' => $p->label()])->values());
@endphp
<x-layouts.app :title="__('الاستقبال والزيارات')">
    <x-slot:actions>
        <a href="{{ route('medical.patients.index') }}" class="btn btn-ghost">{{ __('ملفات المرضى') }}</a>
        @can('settings')<a href="{{ route('medical.setup.index') }}" class="btn btn-ghost">{{ __('العيادات والتأمين') }}</a>@endcan
        <button type="button" class="btn btn-primary" onclick='openForm("dlg-visit", {branch_id: @json($branches->first()?->id)})' @disabled(! $ready)>+ {{ __('زيارة') }}</button>
    </x-slot:actions>

    <div class="mb-4 grid grid-cols-2 gap-3 xl:grid-cols-4">
        <x-stat :label="__('في الانتظار')" :value="(int) ($counts['waiting'] ?? 0)" :tone="($counts['waiting'] ?? 0) ? 'warn' : null" />
        <x-stat :label="__('عند الطبيب')" :value="(int) ($counts['in_room'] ?? 0)" />
        <x-stat :label="__('انتهت ولم تُفوتر')" :value="(int) ($counts['done'] ?? 0)" :tone="($counts['done'] ?? 0) ? 'warn' : null" />
        <x-stat :label="__('مفوترة اليوم')" :value="(int) ($counts['billed'] ?? 0)" :tone="($counts['billed'] ?? 0) ? 'good' : null" />
    </div>

    @unless ($ready)
        <div class="card mb-4 text-center">
            <div class="font-bold">{{ __('أضف العيادات والأطباء أولًا') }}</div>
            <p class="mx-auto mt-1 max-w-lg text-sm text-slate-500">{{ __('لكل زيارة عيادة وطبيب، ورسوم الكشف والمتابعة تُؤخذ من ملف الطبيب. ابدأ بعيادات البداية ثم أضف الأطباء ورسومهم.') }}</p>
            @can('settings')<a href="{{ route('medical.setup.index') }}" class="btn btn-primary mt-3">{{ __('العيادات والتأمين') }}</a>@endcan
        </div>
    @endunless

    <div class="grid items-start gap-4 lg:grid-cols-[minmax(0,1fr)_20rem]">
        <div class="card min-w-0">
            <div class="mb-3 flex flex-wrap items-center gap-2">
                <div class="flex flex-wrap gap-1.5">
                    <a href="{{ route('medical.index') }}" data-ws="same" @class(['chip', 'chip-on' => ! $status && ! $q])>{{ __('المفتوحة') }} {{ $open }}</a>
                    @foreach ($st as $k => $l)
                        <a href="{{ request()->fullUrlWithQuery(['status' => $k, 'page' => null]) }}" data-ws="same" @class(['chip', 'chip-on' => $status === $k])>{{ __($l) }}@if ($counts[$k] ?? 0) {{ $counts[$k] }}@endif</a>
                    @endforeach
                </div>
                <form method="GET" class="ms-auto flex min-w-0 flex-1 basis-56 gap-2 sm:max-w-xs">
                    @if ($status)<input type="hidden" name="status" value="{{ $status }}">@endif
                    <input name="q" value="{{ $q }}" class="input" type="search" placeholder="{{ __('رقم الزيارة أو المريض أو الجوال') }}" aria-label="{{ __('بحث') }}">
                </form>
            </div>
            <div class="overflow-x-auto">
                <table class="table">
                    <thead><tr><th>{{ __('الرقم') }}</th><th>{{ __('المريض') }}</th><th>{{ __('العيادة والطبيب') }}</th><th>{{ __('النوع') }}</th><th>{{ __('التأمين الطبي') }}</th><th>{{ __('الحالة') }}</th></tr></thead>
                    <tbody>
                    @forelse ($visits as $v)
                        <tr class="cursor-pointer hover:bg-slate-50 dark:hover:bg-slate-800/50" onclick="if (!event.target.closest('a')) this.querySelector('a').click()">
                            <td dir="ltr" class="whitespace-nowrap text-start"><a href="{{ route('medical.visits.show', $v) }}" class="font-semibold hover:underline">{{ $v->number }}</a><div class="text-xs text-slate-500">{{ $v->created_at->timezone($tz)->format('Y-m-d H:i') }}</div></td>
                            <td>{{ $v->party?->name }}@if ($v->party?->phone)<div class="text-xs text-slate-500" dir="ltr">{{ $v->party->phone }}</div>@endif</td>
                            <td>{{ $v->clinic?->displayName() ?? '—' }}@if ($v->doctor)<div class="text-xs text-slate-500">{{ $v->doctor->name }}</div>@endif</td>
                            <td class="whitespace-nowrap">{{ __(\App\Models\MedicalVisit::TYPES[$v->type] ?? $v->type) }}</td>
                            <td class="text-sm">{{ $v->policy?->plan?->company ? $v->policy->label() : __('نقدي') }}</td>
                            <td><span @class($badge($v->status))>{{ __($st[$v->status] ?? $v->status) }}</span></td>
                        </tr>
                    @empty
                        <x-empty-row cols="6">{{ __('لا توجد زيارات.') }}</x-empty-row>
                    @endforelse
                    </tbody>
                </table>
            </div>
            <div class="mt-4">{{ $visits->links() }}</div>
        </div>

        <aside class="card space-y-3">
            <h2 class="font-bold">{{ __('مواعيد اليوم') }}</h2>
            @forelse ($appointments as $a)
                <div class="flex flex-wrap items-center gap-2 border-b border-slate-100 pb-2 last:border-0 last:pb-0 dark:border-slate-800">
                    <span class="font-semibold tabular-nums" dir="ltr">{{ $a->starts_at->copy()->timezone($tz)->format('H:i') }}</span>
                    <div class="min-w-0 flex-1">
                        <div class="truncate text-sm font-semibold">{{ $a->party?->name ?? $a->customer_name }}</div>
                        <div class="truncate text-xs text-slate-500">{{ $a->provider?->name }}@if ($a->status === 'arrived') · {{ __('حضر') }}@endif</div>
                    </div>
                    <button type="button" class="btn btn-ghost !py-1" @disabled(! $ready)
                        onclick='openForm("dlg-visit", {{ json_encode(['branch_id' => $a->branch_id, 'appointment_id' => $a->id, 'party_id' => $a->party_id, 'doctor_id' => $a->appointment_provider_id]) }})'>{{ __('بدء الزيارة') }}</button>
                </div>
            @empty
                <p class="text-sm text-slate-500">{{ __('لا مواعيد متبقية اليوم.') }}</p>
            @endforelse
        </aside>
    </div>

    <x-form-dialog id="dlg-visit" :label="__('زيارة')" :action="route('medical.store')" :title="__('زيارة جديدة')" :submit="__('بدء الزيارة')" wide>
        <input type="hidden" name="appointment_id">
        @if ($branches->count() > 1)
            <div class="sm:col-span-2"><label class="label" for="mv-branch">{{ __('الفرع') }}</label><select required id="mv-branch" name="branch_id" class="input">@foreach ($branches as $b)<option value="{{ $b->id }}">{{ $b->name }}</option>@endforeach</select></div>
        @else
            <input type="hidden" name="branch_id" value="{{ $branches->first()?->id }}">
        @endif
        <div class="sm:col-span-2"><label class="label" for="mv-party">{{ __('المريض') }}</label>
            <select id="mv-party" name="party_id" class="input" required data-picker="customer" data-on-open><option value="">{{ __('اختر المريض') }}</option>@foreach ($parties as $p)<option value="{{ $p->id }}">{{ $p->name }}@if ($p->phone) · {{ $p->phone }}@endif</option>@endforeach</select>
            <a href="{{ route('medical.patients.index', ['new' => 1]) }}" class="mt-1 inline-block text-xs font-semibold hover:underline">+ {{ __('ملف مريض جديد') }}</a></div>
        <div><label class="label" for="mv-clinic">{{ __('العيادة') }}</label>
            <select id="mv-clinic" name="clinic_id" class="input" data-on-open><option value="">{{ __('—') }}</option>@foreach ($clinics as $c)<option value="{{ $c->id }}">{{ $c->displayName() }}</option>@endforeach</select></div>
        <div><label class="label" for="mv-doctor">{{ __('الطبيب') }}</label>
            <select id="mv-doctor" name="doctor_id" class="input"><option value="">{{ __('—') }}</option>@foreach ($doctors as $d)<option value="{{ $d->id }}" data-clinic="{{ $d->medical_clinic_id }}">{{ $d->name }}@if ($d->title) — {{ $d->title }}@endif</option>@endforeach</select></div>
        <div><label class="label" for="mv-type">{{ __('نوع الزيارة') }}</label>
            <select id="mv-type" name="type" class="input"><option value="">{{ __('تلقائي (متابعة إن سبقها كشف خلال مدة المتابعة)') }}</option>@foreach (\App\Models\MedicalVisit::TYPES as $k => $l)<option value="{{ $k }}">{{ __($l) }}</option>@endforeach</select></div>
        <div><label class="label" for="mv-policy">{{ __('بطاقة التأمين') }}</label>
            <select id="mv-policy" name="policy_id" class="input"><option value="">{{ __('بدون تأمين (نقدي)') }}</option></select></div>
        <div class="sm:col-span-2"><label class="label" for="mv-complaint">{{ __('الشكوى') }}</label><input id="mv-complaint" name="complaint" class="input" maxlength="500"></div>
        <p class="text-xs text-slate-500 sm:col-span-2">{{ __('رسوم الكشف أو المتابعة تُضاف بندًا في الزيارة بسعر الطبيب.') }}</p>
    </x-form-dialog>

    <script>
        (() => {
            const POL = @json($policyData);
            const dlg = document.getElementById('dlg-visit'), f = dlg.querySelector('form');
            const party = f.elements.party_id, clinic = f.elements.clinic_id, doctor = f.elements.doctor_id, policy = f.elements.policy_id;
            // بطاقات المريض السارية: الأولى مختارة تلقائيًا، و«بدون تأمين» متاح دائمًا
            party.addEventListener('change', () => {
                [...policy.options].slice(1).forEach((o) => o.remove());
                (POL[party.value] || []).forEach((p, i) => policy.add(new Option(p.label, p.id, i === 0, i === 0)));
            });
            // العيادة تحصر الأطباء، واختيار الطبيب يختار عيادته
            clinic.addEventListener('change', () => {
                [...doctor.options].slice(1).forEach((o) => { o.hidden = !!clinic.value && !!o.dataset.clinic && o.dataset.clinic !== clinic.value; });
                if (doctor.selectedOptions[0]?.hidden) doctor.value = '';
            });
            doctor.addEventListener('change', () => { const c = doctor.selectedOptions[0]?.dataset.clinic; if (c && !clinic.value) { clinic.value = c; } });
        })();
    </script>
</x-layouts.app>
