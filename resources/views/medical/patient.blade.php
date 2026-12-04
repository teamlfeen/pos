{{-- ملف المريض (TAS-2979): البيانات والهوية وتنبيه الحساسية والأمراض المزمنة، وبطاقات التأمين بصلاحيتها،
     وسجل الزيارات وطلبات الفحص، والمرفقات (صور وتقارير PDF) --}}
@php
    $tz = config('app.display_timezone');
    $cur = \App\Support\Currency::symbol(auth()->user()->establishment->currency);
    $money = fn ($v) => rtrim(rtrim(number_format((float) $v, 2), '0'), '.');
    $st = \App\Models\MedicalVisit::STATUSES;
    $age = $patient->birth_date ? (int) $patient->birth_date->diffInYears(now()) : null;
    $values = ['name' => $patient->name, 'phone' => $patient->phone, 'gender' => $patient->gender, 'birth_date' => $patient->birth_date?->toDateString(), 'national_id' => $patient->national_id]
        + $profile->only(['id_type', 'nationality', 'occupation', 'marital', 'blood_type', 'allergies', 'chronic', 'medications', 'notes', 'emergency_name', 'emergency_phone']);
    $byCompany = $plans->groupBy(fn ($p) => $p->company->displayName());
@endphp
<x-layouts.app :title="$patient->name">
    <x-slot:actions>
        <a href="{{ route('medical.patients.index') }}" class="btn btn-ghost">{{ __('ملفات المرضى') }}</a>
        <button type="button" class="btn btn-ghost" onclick='openForm("dlg-patient", {{ json_encode($values, JSON_HEX_APOS | JSON_UNESCAPED_UNICODE) }}, {{ json_encode(route('medical.patients.update', $patient->id)) }})'>{{ __('تعديل الملف') }}</button>
        <a href="{{ route('medical.index') }}" class="btn btn-primary">{{ __('الاستقبال والزيارات') }}</a>
    </x-slot:actions>

    <div class="grid items-start gap-4 lg:grid-cols-[minmax(0,1fr)_20rem]">
        <div class="min-w-0 space-y-4">
            <section class="card">
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div class="min-w-0">
                        <div class="text-lg font-bold">{{ $patient->name }}</div>
                        <div class="mt-0.5 flex flex-wrap gap-x-3 text-sm text-slate-500">
                            <span>{{ __('رقم الملف') }} <span dir="ltr" class="font-semibold text-slate-700 dark:text-slate-200">{{ $profile->file_no }}</span></span>
                            <span>{{ $patient->gender ? __(\App\Models\Party::GENDERS[$patient->gender]) : __('الجنس غير محدد') }}</span>
                            <span>{{ $age !== null ? __(':n سنة', ['n' => $age]) : __('العمر غير محدد') }}</span>
                            @if ($profile->blood_type)<span>{{ __('فصيلة الدم') }} <span dir="ltr">{{ $profile->blood_type }}</span></span>@endif
                            @if ($patient->phone)<a href="tel:{{ $patient->phone }}" dir="ltr" class="hover:underline">{{ $patient->phone }}</a>@endif
                        </div>
                        @if ($patient->national_id)
                            <div class="mt-1 text-sm">{{ $profile->id_type ? __(\App\Models\PatientProfile::ID_TYPES[$profile->id_type]) : __('رقم الهوية') }}: <span dir="ltr" class="tabular-nums">{{ $patient->national_id }}</span>@if ($profile->nationality) · {{ $profile->nationality }}@endif</div>
                        @endif
                    </div>
                    <a href="{{ route('parties.show', $patient) }}" class="text-sm underline">{{ __('حساب العميل') }}</a>
                </div>
                @if ($profile->allergies || $profile->chronic)
                    <div class="mt-3 space-y-1 rounded-xl border-2 border-rose-300 bg-rose-50 px-3 py-2 text-sm text-rose-800 dark:border-rose-800 dark:bg-rose-950 dark:text-rose-200" role="alert">
                        @if ($profile->allergies)<div><span class="font-bold">{{ __('حساسية:') }}</span> {{ $profile->allergies }}</div>@endif
                        @if ($profile->chronic)<div><span class="font-bold">{{ __('أمراض مزمنة:') }}</span> {{ $profile->chronic }}</div>@endif
                    </div>
                @endif
                @if ($profile->medications || $profile->notes || $profile->emergency_name)
                    <dl class="mt-3 grid gap-x-4 gap-y-1 text-sm sm:grid-cols-[8rem_minmax(0,1fr)]">
                        @if ($profile->medications)<dt class="text-slate-500">{{ __('الأدوية الحالية') }}</dt><dd>{{ $profile->medications }}</dd>@endif
                        @if ($profile->notes)<dt class="text-slate-500">{{ __('ملاحظات') }}</dt><dd>{{ $profile->notes }}</dd>@endif
                        @if ($profile->emergency_name)<dt class="text-slate-500">{{ __('الطوارئ') }}</dt><dd>{{ $profile->emergency_name }}@if ($profile->emergency_phone) · <a href="tel:{{ $profile->emergency_phone }}" dir="ltr" class="hover:underline">{{ $profile->emergency_phone }}</a>@endif</dd>@endif
                    </dl>
                @endif
            </section>

            <section class="card">
                <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
                    <h2 class="font-bold">{{ __('بطاقات التأمين') }}</h2>
                    <button type="button" class="btn btn-ghost !py-1.5" onclick='openForm("dlg-policy")' @disabled($plans->isEmpty())>+ {{ __('بطاقة تأمين') }}</button>
                </div>
                @if ($plans->isEmpty())<p class="mb-2 text-sm text-slate-500">{{ __('لا شركات تأمين بفئات مفعّلة.') }} @can('settings')<a href="{{ route('medical.setup.index', ['tab' => 'insurance']) }}" class="underline">{{ __('إعداد شركات التأمين') }}</a>@endcan</p>@endif
                <div class="overflow-x-auto">
                    <table class="table">
                        <thead><tr><th>{{ __('الشركة') }}</th><th>{{ __('الفئة') }}</th><th>{{ __('رقم العضوية') }}</th><th>{{ __('تنتهي في') }}</th><th>{{ __('الحالة') }}</th><th></th></tr></thead>
                        <tbody>
                        @forelse ($policies as $pol)
                            <tr>
                                <td>{{ $pol->plan?->company?->displayName() }}</td>
                                <td>{{ $pol->plan?->name }}</td>
                                <td dir="ltr" class="whitespace-nowrap text-start tabular-nums">{{ $pol->member_no }}@if ($pol->policy_no)<div class="text-xs text-slate-500">{{ $pol->policy_no }}</div>@endif</td>
                                <td dir="ltr" class="whitespace-nowrap text-start tabular-nums">{{ $pol->expires_on?->format('Y-m-d') ?? '—' }}</td>
                                <td>@if ($pol->valid())<span class="badge badge-good">{{ __('سارية') }}</span>@elseif (! $pol->is_active)<span class="badge">{{ __('موقوفة') }}</span>@else<span class="badge badge-bad">{{ __('غير سارية') }}</span>@endif</td>
                                <td class="text-end"><button type="button" class="btn btn-ghost !py-1" onclick='openForm("dlg-policy-edit", {{ json_encode($pol->only(['insurance_plan_id', 'member_no', 'policy_no']) + ['expires_on' => $pol->expires_on?->toDateString(), 'is_active' => $pol->is_active ? 1 : 0], JSON_HEX_APOS | JSON_UNESCAPED_UNICODE) }}, {{ json_encode(route('medical.patients.policies.update', [$patient->id, $pol])) }})'>{{ __('تعديل') }}</button></td>
                            </tr>
                        @empty
                            <x-empty-row cols="6" compact>{{ __('لا بطاقات تأمين؛ يدفع المريض نقدًا.') }}</x-empty-row>
                        @endforelse
                        </tbody>
                    </table>
                </div>
            </section>

            <section class="card">
                <h2 class="mb-3 font-bold">{{ __('الزيارات') }}</h2>
                <div class="overflow-x-auto">
                    <table class="table">
                        <thead><tr><th>{{ __('الرقم') }}</th><th>{{ __('العيادة والطبيب') }}</th><th>{{ __('التشخيص') }}</th><th>{{ __('الفاتورة') }}</th><th>{{ __('الحالة') }}</th></tr></thead>
                        <tbody>
                        @forelse ($visits as $v)
                            <tr>
                                <td dir="ltr" class="whitespace-nowrap text-start"><a href="{{ route('medical.visits.show', $v) }}" class="font-semibold hover:underline">{{ $v->number }}</a><div class="text-xs text-slate-500">{{ $v->created_at->timezone($tz)->format('Y-m-d H:i') }}</div></td>
                                <td>{{ $v->clinic?->displayName() ?? '—' }}@if ($v->doctor)<div class="text-xs text-slate-500">{{ $v->doctor->name }}</div>@endif</td>
                                <td class="text-sm">{{ \Illuminate\Support\Str::limit($v->diagnosis, 80) ?: '—' }}@if ($v->icd)<div class="text-xs text-slate-500" dir="ltr">{{ collect($v->icd)->pluck('code')->implode(', ') }}</div>@endif</td>
                                <td class="whitespace-nowrap">@if ($v->invoice)<a href="{{ route('invoices.show', $v->invoice) }}" class="hover:underline" dir="ltr">{{ $v->invoice->number }}</a><div class="text-xs tabular-nums text-slate-500">{{ $money($v->invoice->total) }} {{ $cur }}</div>@else — @endif</td>
                                <td><span @class(['badge whitespace-nowrap', 'badge-warn' => $v->status === 'waiting', 'badge-good' => in_array($v->status, ['done', 'billed'], true), 'badge-bad' => $v->status === 'cancelled'])>{{ __($st[$v->status] ?? $v->status) }}</span></td>
                            </tr>
                        @empty
                            <x-empty-row cols="5" compact>{{ __('لا زيارات بعد.') }}</x-empty-row>
                        @endforelse
                        </tbody>
                    </table>
                </div>
            </section>
        </div>

        <aside class="space-y-4">
            <section class="card space-y-2">
                <h2 class="font-bold">{{ __('طلبات الفحص') }}</h2>
                @forelse ($labOrders as $o)
                    <a href="{{ route('lab.orders.show', $o) }}" class="flex items-center justify-between gap-2 text-sm hover:underline">
                        <span dir="ltr" class="font-semibold">{{ $o->number }}</span>
                        <span class="text-xs text-slate-500">{{ $o->created_at->timezone($tz)->format('Y-m-d') }}</span>
                        <span class="badge whitespace-nowrap">{{ __(\App\Models\LabOrder::STATUSES[$o->status] ?? $o->status) }}</span>
                    </a>
                @empty
                    <p class="text-sm text-slate-500">{{ __('لا طلبات فحص.') }}</p>
                @endforelse
            </section>

            <section class="card space-y-3">
                <h2 class="font-bold">{{ __('المرفقات') }}</h2>
                @forelse ($files as $f)
                    <div class="flex items-center gap-2 text-sm">
                        <a href="{{ route('medical.patients.file', [$patient->id, $f]) }}" target="_blank" class="min-w-0 flex-1 truncate underline">{{ $f->title }}</a>
                        <span class="shrink-0 text-xs text-slate-500">{{ $f->created_at->timezone($tz)->format('Y-m-d') }}</span>
                        <form method="POST" action="{{ route('medical.patients.remove', [$patient->id, $f]) }}" onsubmit="return confirm(@js(__('حذف المرفق؟')))">@csrf @method('DELETE')<button class="text-rose-600" aria-label="{{ __('حذف') }}">×</button></form>
                    </div>
                @empty
                    <p class="text-sm text-slate-500">{{ __('لا مرفقات.') }}</p>
                @endforelse
                <form method="POST" action="{{ route('medical.patients.upload', $patient->id) }}" enctype="multipart/form-data" class="space-y-2 border-t border-slate-100 pt-3 dark:border-slate-800">@csrf
                    <div><label class="label" for="pf-title">{{ __('عنوان المرفق') }}</label><input id="pf-title" name="title" class="input" required maxlength="160" placeholder="{{ __('مثل: تقرير أشعة سابق') }}"></div>
                    @if ($visits->isNotEmpty())
                        <div><label class="label" for="pf-visit">{{ __('الزيارة') }}</label><select id="pf-visit" name="medical_visit_id" class="input"><option value="">—</option>@foreach ($visits as $v)<option value="{{ $v->id }}">{{ $v->number }} · {{ $v->created_at->timezone($tz)->format('Y-m-d') }}</option>@endforeach</select></div>
                    @endif
                    <input type="file" name="file" accept="image/jpeg,image/png,image/webp,application/pdf" class="w-full text-sm" required aria-label="{{ __('الملف') }}">
                    <button class="btn btn-ghost w-full">{{ __('رفع') }}</button>
                </form>
            </section>
        </aside>
    </div>

    <x-form-dialog id="dlg-patient" :label="__('ملف المريض')" :action="route('medical.patients.store')" wide :tabs="true">
        @include('medical._patient-fields', ['px' => 'pe'])
    </x-form-dialog>

    @foreach (['dlg-policy' => false, 'dlg-policy-edit' => true] as $dlg => $edit)
        <x-form-dialog :id="$dlg" :label="__('بطاقة تأمين')" :action="route('medical.patients.policies.store', $patient->id)">
            <div class="sm:col-span-2"><label class="label" for="{{ $dlg }}-plan">{{ __('الشركة والفئة') }}</label>
                <select id="{{ $dlg }}-plan" name="insurance_plan_id" class="input" required><option value="">{{ __('اختر') }}</option>
                    @foreach ($byCompany as $company => $list)<optgroup label="{{ $company }}">@foreach ($list as $pl)<option value="{{ $pl->id }}">{{ $company }} — {{ $pl->name }} ({{ __('تحمل :p%', ['p' => $money($pl->copay_percent)]) }})</option>@endforeach</optgroup>@endforeach
                </select></div>
            <div><label class="label" for="{{ $dlg }}-member">{{ __('رقم العضوية') }}</label><input id="{{ $dlg }}-member" name="member_no" class="input" dir="ltr" required maxlength="40"></div>
            <div><label class="label" for="{{ $dlg }}-policy">{{ __('رقم الوثيقة') }}</label><input id="{{ $dlg }}-policy" name="policy_no" class="input" dir="ltr" maxlength="40"></div>
            <div><label class="label" for="{{ $dlg }}-exp">{{ __('تنتهي في') }}</label><input id="{{ $dlg }}-exp" name="expires_on" type="date" class="input"></div>
            @if ($edit)
                <label class="flex items-center gap-2 self-end text-sm"><input type="hidden" name="is_active" value="0"><input type="checkbox" name="is_active" value="1"> {{ __('البطاقة فعّالة') }}</label>
            @endif
        </x-form-dialog>
    @endforeach
</x-layouts.app>
