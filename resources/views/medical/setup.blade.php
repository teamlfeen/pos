{{-- إعداد المجمع الطبي (TAS-2979): العيادات بتخصصاتها، والأطباء ورسوم الكشف والمتابعة، وشركات التأمين وفئات بطاقاتها
     (نسبة التحمل وحدها الأعلى، وحد الموافقة المسبقة، والاستثناءات) --}}
@php
    $cur = \App\Support\Currency::symbol(auth()->user()->establishment->currency);
    $money = fn ($v) => rtrim(rtrim(number_format((float) $v, 2), '0'), '.');
    $sp = \App\Services\Medical::SPECIALTIES;
    $hoursRoute = \Illuminate\Support\Facades\Route::has('appointments.setup') ? route('appointments.setup', ['tab' => 'providers']) : null;
    $clinicValues = fn ($c) => $c->only(['name', 'name_en', 'specialty', 'branch_id', 'sort']) + ['is_active' => $c->is_active ? 1 : 0];
    $doctorValues = fn ($d) => $d->only(['name', 'name_en', 'title', 'branch_id', 'medical_clinic_id', 'specialty', 'license_no', 'phone', 'consult_fee', 'followup_fee', 'followup_days']);
    $companyValues = fn ($c) => $c->only(['name', 'name_en', 'payer_code', 'tpa', 'claim_days']) + ['is_active' => $c->is_active ? 1 : 0];
    $planValues = fn ($p) => $p->only(['name', 'network', 'copay_percent', 'copay_max', 'approval_over']) + ['is_active' => $p->is_active ? 1 : 0,
        'excluded_categories' => array_map('intval', $p->excluded['categories'] ?? []), 'excluded_products' => array_map('intval', $p->excluded['products'] ?? [])];
    $js = fn ($v) => json_encode($v, JSON_HEX_APOS | JSON_UNESCAPED_UNICODE);
@endphp
<x-layouts.app :title="__('العيادات والتأمين')">
    <x-slot:actions>
        <a href="{{ route('medical.index') }}" class="btn btn-ghost">{{ __('الاستقبال والزيارات') }}</a>
        @if ($tab === 'clinics')<button type="button" class="btn btn-primary" onclick='openForm("dlg-clinic", {sort: {{ $clinics->count() }}, branch_id: ""})'>+ {{ __('عيادة') }}</button>@endif
        @if ($tab === 'doctors')<button type="button" class="btn btn-primary" onclick='openForm("dlg-doctor", {branch_id: @json($branches->first()?->id), followup_days: 14})' @disabled($branches->isEmpty())>+ {{ __('طبيب') }}</button>@endif
        @if ($tab === 'insurance')<button type="button" class="btn btn-primary" onclick='openForm("dlg-company", {claim_days: 30})'>+ {{ __('شركة تأمين') }}</button>@endif
    </x-slot:actions>

    <div class="mb-4 flex flex-wrap gap-1.5" role="tablist">
        @foreach (['clinics' => __('العيادات'), 'doctors' => __('الأطباء'), 'insurance' => __('شركات التأمين')] as $k => $l)
            <a href="{{ route('medical.setup.index', ['tab' => $k]) }}" data-ws="same" role="tab" @class(['chip', 'chip-on' => $tab === $k]) @if ($tab === $k) aria-selected="true" @endif>{{ $l }}</a>
        @endforeach
    </div>

    @if ($tab === 'clinics')
        <div class="card">
            <div class="overflow-x-auto">
                <table class="table">
                    <thead><tr><th>{{ __('العيادة') }}</th><th>{{ __('التخصص') }}</th><th>{{ __('الفرع') }}</th><th>{{ __('الأطباء') }}</th><th>{{ __('الحالة') }}</th><th></th></tr></thead>
                    <tbody>
                    @forelse ($clinics as $c)
                        <tr @class(['opacity-60' => ! $c->is_active])>
                            <td class="font-semibold">{{ $c->name }}@if ($c->name_en)<div class="text-xs font-normal text-slate-500" dir="ltr">{{ $c->name_en }}</div>@endif</td>
                            <td>{{ $c->specialty ? __($sp[$c->specialty] ?? $c->specialty) : '—' }}</td>
                            <td>{{ $c->branch_id ? $branches->firstWhere('id', $c->branch_id)?->name : __('كل الفروع') }}</td>
                            <td class="tabular-nums">{{ $c->doctors_count }}</td>
                            <td>@if ($c->is_active)<span class="badge badge-good">{{ __('فعّالة') }}</span>@else<span class="badge">{{ __('موقوفة') }}</span>@endif</td>
                            <td class="text-end"><button type="button" class="btn btn-ghost !py-1" onclick='openForm("dlg-clinic-edit", {{ $js($clinicValues($c)) }}, {{ $js(route('medical.setup.clinics.update', $c)) }})'>{{ __('تعديل') }}</button></td>
                        </tr>
                    @empty
                        <tr class="empty-row"><td colspan="6">
                            <div class="py-10 text-center">
                                <div class="font-bold">{{ __('لا عيادات بعد') }}</div>
                                <p class="mx-auto mt-1 max-w-md text-sm text-slate-500">{{ __('عيادات البداية تُضاف حسب نشاطك (عيادة، أو مجمع طبي، أو مستشفى) مع خدمتي الكشف والمتابعة، ثم عدّلها.') }}</p>
                                <form method="POST" action="{{ route('medical.setup.starter') }}" class="mt-3">@csrf<button class="btn btn-primary">{{ __('عيادات البداية') }}</button></form>
                            </div>
                        </td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    @elseif ($tab === 'doctors')
        <div class="card">
            @if ($hoursRoute)<p class="mb-3 text-sm text-slate-500">{{ __('يُضاف الطبيب بساعات عمل افتراضية (الأحد إلى الخميس، فترتان).') }} <a href="{{ $hoursRoute }}" class="underline">{{ __('تعديل ساعات العمل من إعداد المواعيد') }}</a></p>@endif
            <div class="overflow-x-auto">
                <table class="table">
                    <thead><tr><th>{{ __('الطبيب') }}</th><th>{{ __('العيادة') }}</th><th>{{ __('التخصص') }}</th><th>{{ __('رقم التصنيف المهني') }}</th><th>{{ __('رسوم الكشف') }}</th><th>{{ __('رسوم المتابعة') }}</th><th>{{ __('مدة المتابعة') }}</th><th></th></tr></thead>
                    <tbody>
                    @forelse ($doctors as $d)
                        <tr @class(['opacity-60' => ! $d->is_active])>
                            <td class="font-semibold">{{ $d->name }}<div class="text-xs font-normal text-slate-500">{{ $d->branch?->name }}@if ($d->title) · {{ $d->title }}@endif</div></td>
                            <td>{{ $d->clinic?->displayName() ?? '—' }}</td>
                            <td>{{ $d->specialty ? __($sp[$d->specialty] ?? $d->specialty) : '—' }}</td>
                            <td dir="ltr" class="text-start tabular-nums">{{ $d->license_no ?: '—' }}</td>
                            <td class="whitespace-nowrap tabular-nums">{{ $d->consult_fee !== null ? $money($d->consult_fee).' '.$cur : '—' }}</td>
                            <td class="whitespace-nowrap tabular-nums">{{ $d->followup_fee !== null ? $money($d->followup_fee).' '.$cur : '—' }}</td>
                            <td class="whitespace-nowrap">{{ $d->followup_days ? __(':n يوم', ['n' => $d->followup_days]) : '—' }}</td>
                            <td class="text-end"><button type="button" class="btn btn-ghost !py-1" onclick='openForm("dlg-doctor", {{ $js($doctorValues($d)) }}, {{ $js(route('medical.setup.doctors.update', $d->id)) }})'>{{ __('تعديل') }}</button></td>
                        </tr>
                    @empty
                        <x-empty-row cols="8">{{ __('لا أطباء بعد. أضف كل طبيب بعيادته ورسوم الكشف والمتابعة.') }}</x-empty-row>
                    @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    @else
        @if ($companies->isEmpty())
            <div class="card py-12 text-center">
                <div class="font-bold">{{ __('لا شركات تأمين بعد') }}</div>
                <p class="mx-auto mt-1 max-w-md text-sm text-slate-500">{{ __('أضف الشركات الشائعة في السوق السعودي بأسمائها، ثم أضف لكل شركة فئات بطاقاتها ونسبها حسب عقدك معها.') }}</p>
                <form method="POST" action="{{ route('medical.setup.insurers.starter') }}" class="mt-3">@csrf<button class="btn btn-primary">{{ __('الشركات الشائعة') }}</button></form>
            </div>
        @endif
        <div class="space-y-4">
            @foreach ($companies as $co)
                <section @class(['card', 'opacity-60' => ! $co->is_active])>
                    <div class="mb-3 flex flex-wrap items-start justify-between gap-3">
                        <div class="min-w-0">
                            <div class="font-bold">{{ $co->displayName() }}@if ($co->name_en) <span class="text-sm font-normal text-slate-500">· {{ $co->displayName() === $co->name ? $co->name_en : $co->name }}</span>@endif @unless ($co->is_active)<span class="badge">{{ __('موقوفة') }}</span>@endunless</div>
                            <div class="mt-0.5 flex flex-wrap gap-x-3 text-sm text-slate-500">
                                <span>{{ __('رمز الدافع في نفيس') }}: <span dir="ltr">{{ $co->payer_code ?: '—' }}</span></span>
                                @if ($co->tpa)<span>{{ __('إدارة المطالبات: :name', ['name' => $co->tpa]) }}</span>@endif
                                <span>{{ __('مهلة المطالبة :n يوم', ['n' => $co->claim_days]) }}</span>
                            </div>
                        </div>
                        <div class="flex shrink-0 gap-1.5">
                            <button type="button" class="btn btn-ghost !py-1.5" onclick='openForm("dlg-plan", {copay_percent: 20}, {{ $js(route('medical.setup.plans.store', $co)) }}, "POST")'>+ {{ __('فئة') }}</button>
                            <button type="button" class="btn btn-ghost !py-1.5" onclick='openForm("dlg-company-edit", {{ $js($companyValues($co)) }}, {{ $js(route('medical.setup.companies.update', $co)) }})'>{{ __('تعديل') }}</button>
                        </div>
                    </div>
                    <div class="overflow-x-auto">
                        <table class="table">
                            <thead><tr><th>{{ __('الفئة') }}</th><th>{{ __('الشبكة') }}</th><th>{{ __('نسبة التحمل') }}</th><th>{{ __('الحد الأعلى للتحمل') }}</th><th>{{ __('موافقة مسبقة فوق') }}</th><th>{{ __('الاستثناءات') }}</th><th>{{ __('الحالة') }}</th><th></th></tr></thead>
                            <tbody>
                            @forelse ($co->plans as $pl)
                                <tr @class(['opacity-60' => ! $pl->is_active])>
                                    <td class="font-semibold">{{ $pl->name }}</td>
                                    <td>{{ $pl->network ?: '—' }}</td>
                                    <td class="tabular-nums">{{ $money($pl->copay_percent) }}%</td>
                                    <td class="whitespace-nowrap tabular-nums">{{ $pl->copay_max !== null ? $money($pl->copay_max).' '.$cur : '—' }}</td>
                                    <td class="whitespace-nowrap tabular-nums">{{ $pl->approval_over !== null ? $money($pl->approval_over).' '.$cur : '—' }}</td>
                                    <td class="tabular-nums">{{ count($pl->excluded['categories'] ?? []) + count($pl->excluded['products'] ?? []) ?: '—' }}</td>
                                    <td>@if ($pl->is_active)<span class="badge badge-good">{{ __('فعّالة') }}</span>@else<span class="badge">{{ __('موقوفة') }}</span>@endif</td>
                                    <td class="text-end"><button type="button" class="btn btn-ghost !py-1" onclick='openForm("dlg-plan-edit", {{ $js($planValues($pl)) }}, {{ $js(route('medical.setup.plans.update', $pl)) }})'>{{ __('تعديل') }}</button></td>
                                </tr>
                            @empty
                                <x-empty-row cols="8" compact>{{ __('لا فئات؛ أضف فئات البطاقات (مثل VIP وA وB) بنسبها.') }}</x-empty-row>
                            @endforelse
                            </tbody>
                        </table>
                    </div>
                </section>
            @endforeach
            {{-- منصة نفيس (TAS-3063): ترخيص المنشأة هو مرسل رسائل الأهلية والموافقات والمطالبات --}}
            @php $nphies = auth()->user()->establishment->settings['nphies'] ?? []; @endphp
            <section class="card">
                <div class="mb-3">
                    <h2 class="font-bold">{{ __('منصة نفيس') }}</h2>
                    <p class="text-sm text-slate-500">{{ __('تُبنى رسائل الأهلية والموافقة المسبقة والمطالبة من الزيارة بمعيار نفيس، ويبدأ الإرسال المباشر بعد التسجيل في البوابة وتركيب شهادة الربط.') }}</p>
                </div>
                <form method="POST" action="{{ route('medical.setup.nphies') }}" class="grid items-end gap-3 sm:grid-cols-2 xl:grid-cols-4">
                    @csrf @method('PUT')
                    <div><label class="label" for="np-license">{{ __('رقم ترخيص المنشأة في نفيس') }}</label><input id="np-license" name="license" class="input" maxlength="30" dir="ltr" value="{{ old('license', $nphies['license'] ?? '') }}"></div>
                    <div><label class="label" for="np-moh">{{ __('ترخيص وزارة الصحة') }}</label><input id="np-moh" name="moh_license" class="input" maxlength="30" dir="ltr" value="{{ old('moh_license', $nphies['moh_license'] ?? '') }}"></div>
                    <div><label class="label" for="np-type">{{ __('نوع المنشأة في نفيس') }}</label><select id="np-type" name="provider_type" class="input">@php $pt = old('provider_type', \App\Nphies\Codes::providerType(auth()->user()->establishment)); @endphp @foreach (\App\Nphies\Codes::PROVIDER_TYPES as $k => $l)<option value="{{ $k }}" @selected((string) $pt === (string) $k)>{{ __($l) }}</option>@endforeach</select></div>
                    <div class="flex flex-wrap items-center gap-2">
                        <button class="btn btn-primary">{{ __('حفظ') }}</button>
                        <span @class(['badge', 'badge-good' => \App\Nphies\Client::enabled()])>{{ \App\Nphies\Client::enabled() ? __('الإرسال مفعّل') : __('الإرسال غير مفعّل بعد') }}</span>
                    </div>
                </form>
                <p class="mt-2 text-xs text-slate-500">{{ __('رمز الدافع لكل شركة في نافذة تعديلها، ورموز SBS للخدمات في الأصناف ← الترميز لمنصة نفيس.') }}</p>
            </section>
        </div>
    @endif

    {{-- العيادة --}}
    @foreach (['dlg-clinic' => false, 'dlg-clinic-edit' => true] as $dlg => $edit)
        <x-form-dialog :id="$dlg" :label="__('عيادة')" :action="route('medical.setup.clinics.store')">
            <div><label class="label" for="{{ $dlg }}-name">{{ __('الاسم') }}</label><input id="{{ $dlg }}-name" name="name" class="input" required maxlength="120"></div>
            <div><label class="label" for="{{ $dlg }}-en">{{ __('الاسم بالإنجليزية') }}</label><input id="{{ $dlg }}-en" name="name_en" class="input" dir="ltr" maxlength="120"></div>
            <div><label class="label" for="{{ $dlg }}-sp">{{ __('التخصص') }}</label><select id="{{ $dlg }}-sp" name="specialty" class="input"><option value="">—</option>@foreach ($sp as $k => $l)<option value="{{ $k }}">{{ __($l) }}</option>@endforeach</select></div>
            <div><label class="label" for="{{ $dlg }}-branch">{{ __('الفرع') }}</label><select id="{{ $dlg }}-branch" name="branch_id" class="input"><option value="">{{ __('كل الفروع') }}</option>@foreach ($branches as $b)<option value="{{ $b->id }}">{{ $b->name }}</option>@endforeach</select></div>
            <div><label class="label" for="{{ $dlg }}-sort">{{ __('الترتيب') }}</label><input id="{{ $dlg }}-sort" name="sort" type="number" min="0" max="999" class="input tabular-nums"></div>
            @if ($edit)<label class="flex items-center gap-2 self-end text-sm"><input type="hidden" name="is_active" value="0"><input type="checkbox" name="is_active" value="1"> {{ __('العيادة فعّالة') }}</label>@endif
        </x-form-dialog>
    @endforeach

    {{-- الطبيب --}}
    <x-form-dialog id="dlg-doctor" :label="__('طبيب')" :action="route('medical.setup.doctors.store')" wide :tabs="true">
        <div class="fd-sec">{{ __('البيانات') }}</div>
        <div><label class="label" for="dr-name">{{ __('الاسم') }}</label><input id="dr-name" name="name" class="input" required maxlength="120"></div>
        <div><label class="label" for="dr-en">{{ __('الاسم بالإنجليزية') }}</label><input id="dr-en" name="name_en" class="input" dir="ltr" maxlength="120"></div>
        <div><label class="label" for="dr-branch">{{ __('الفرع') }}</label><select id="dr-branch" name="branch_id" class="input" required>@foreach ($branches as $b)<option value="{{ $b->id }}">{{ $b->name }}</option>@endforeach</select></div>
        <div><label class="label" for="dr-clinic">{{ __('العيادة') }}</label><select id="dr-clinic" name="medical_clinic_id" class="input"><option value="">—</option>@foreach ($clinics as $c)<option value="{{ $c->id }}">{{ $c->name }}</option>@endforeach</select></div>
        <div><label class="label" for="dr-sp">{{ __('التخصص') }}</label><select id="dr-sp" name="specialty" class="input"><option value="">—</option>@foreach ($sp as $k => $l)<option value="{{ $k }}">{{ __($l) }}</option>@endforeach</select></div>
        <div><label class="label" for="dr-title">{{ __('المسمى') }}</label><input id="dr-title" name="title" class="input" maxlength="120" placeholder="{{ __('مثل: استشاري باطنة') }}"></div>
        <div><label class="label" for="dr-license">{{ __('رقم التصنيف المهني') }}</label><input id="dr-license" name="license_no" class="input" dir="ltr" maxlength="30"></div>
        <div><label class="label" for="dr-phone">{{ __('الجوال') }}</label><input id="dr-phone" name="phone" class="input" dir="ltr" inputmode="tel" maxlength="20"></div>
        <div class="fd-sec">{{ __('الرسوم') }}</div>
        <div><label class="label" for="dr-consult">{{ __('رسوم الكشف') }}</label><input id="dr-consult" name="consult_fee" type="number" step="0.01" min="0" class="input tabular-nums"></div>
        <div><label class="label" for="dr-follow">{{ __('رسوم المتابعة') }}</label><input id="dr-follow" name="followup_fee" type="number" step="0.01" min="0" class="input tabular-nums"></div>
        <div><label class="label" for="dr-days">{{ __('مدة المتابعة (أيام)') }}</label><input id="dr-days" name="followup_days" type="number" min="1" max="90" class="input tabular-nums"></div>
        <p class="text-xs text-slate-500 sm:col-span-2">{{ __('الزيارة خلال مدة المتابعة من آخر كشف عند الطبيب نفسه تُحسب متابعة بسعرها. اترك الرسوم فارغة إن لم تُضف تلقائيًا.') }}</p>
    </x-form-dialog>

    {{-- شركة التأمين --}}
    @foreach (['dlg-company' => false, 'dlg-company-edit' => true] as $dlg => $edit)
        <x-form-dialog :id="$dlg" :label="__('شركة تأمين')" :action="route('medical.setup.companies.store')" :hint="__('تُنشأ للشركة حساب عميل تُسجّل عليه حصتها من الفواتير.')">
            <div><label class="label" for="{{ $dlg }}-name">{{ __('الاسم') }}</label><input id="{{ $dlg }}-name" name="name" class="input" required maxlength="120"></div>
            <div><label class="label" for="{{ $dlg }}-en">{{ __('الاسم بالإنجليزية') }}</label><input id="{{ $dlg }}-en" name="name_en" class="input" dir="ltr" maxlength="120"></div>
            <div><label class="label" for="{{ $dlg }}-payer">{{ __('رمز الدافع في نفيس') }}</label><input id="{{ $dlg }}-payer" name="payer_code" class="input" dir="ltr" maxlength="30"></div>
            <div><label class="label" for="{{ $dlg }}-tpa">{{ __('شركة إدارة المطالبات') }}</label><input id="{{ $dlg }}-tpa" name="tpa" class="input" maxlength="120"></div>
            <div><label class="label" for="{{ $dlg }}-days">{{ __('مهلة رفع المطالبة (أيام)') }}</label><input id="{{ $dlg }}-days" name="claim_days" type="number" min="1" max="365" class="input tabular-nums" required></div>
            @if ($edit)<label class="flex items-center gap-2 self-end text-sm"><input type="hidden" name="is_active" value="0"><input type="checkbox" name="is_active" value="1"> {{ __('الشركة فعّالة') }}</label>@endif
        </x-form-dialog>
    @endforeach

    {{-- فئة البطاقة: الإضافة على رابط الشركة (openForm بـ POST) --}}
    @foreach (['dlg-plan' => false, 'dlg-plan-edit' => true] as $dlg => $edit)
        @php
            // الرابط الفعلي يضعه openForm؛ والافتراضي مسار حقيقي (أول شركة أو أول فئة) لا صفحة الإعداد
            $firstPlan = $companies->flatMap->plans->first();
            $planAction = $edit ? ($firstPlan ? route('medical.setup.plans.update', $firstPlan) : null) : ($companies->first() ? route('medical.setup.plans.store', $companies->first()) : null);
        @endphp
        @continue(! $planAction)
        <x-form-dialog :id="$dlg" :label="__('فئة')" :action="$planAction" wide :tabs="true">
            <div class="fd-sec">{{ __('التغطية') }}</div>
            <div><label class="label" for="{{ $dlg }}-name">{{ __('اسم الفئة') }}</label><input id="{{ $dlg }}-name" name="name" class="input" required maxlength="60" placeholder="VIP، A، B"></div>
            <div><label class="label" for="{{ $dlg }}-net">{{ __('الشبكة') }}</label><input id="{{ $dlg }}-net" name="network" class="input" maxlength="60"></div>
            <div><label class="label" for="{{ $dlg }}-copay">{{ __('نسبة التحمل (%)') }}</label><input id="{{ $dlg }}-copay" name="copay_percent" type="number" step="0.01" min="0" max="100" class="input tabular-nums" required></div>
            <div><label class="label" for="{{ $dlg }}-max">{{ __('الحد الأعلى للتحمل في الزيارة') }}</label><input id="{{ $dlg }}-max" name="copay_max" type="number" step="0.01" min="0" class="input tabular-nums"></div>
            <div><label class="label" for="{{ $dlg }}-over">{{ __('موافقة مسبقة للبند فوق') }}</label><input id="{{ $dlg }}-over" name="approval_over" type="number" step="0.01" min="0" class="input tabular-nums"></div>
            @if ($edit)<label class="flex items-center gap-2 self-end text-sm"><input type="hidden" name="is_active" value="0"><input type="checkbox" name="is_active" value="1"> {{ __('الفئة فعّالة') }}</label>@endif
            <p class="text-xs text-slate-500 sm:col-span-2">{{ __('اترك الحد الأعلى فارغًا إن لم يكن للتحمل حد، وحد الموافقة فارغًا إن لم تشترط الشركة موافقة مسبقة.') }}</p>
            <div class="fd-sec">{{ __('الاستثناءات') }}</div>
            <div class="sm:col-span-2"><div class="label">{{ __('تصنيفات غير مغطاة') }}</div>
                <div class="grid max-h-48 gap-1 overflow-y-auto sm:grid-cols-2">@forelse ($categories as $c)<label class="flex items-center gap-2 text-sm"><input type="checkbox" name="excluded_categories[]" value="{{ $c->id }}"> {{ $c->name }}</label>@empty<p class="text-sm text-slate-500">{{ __('لا تصنيفات.') }}</p>@endforelse</div></div>
            <div class="sm:col-span-2"><div class="label">{{ __('خدمات غير مغطاة') }}</div>
                <div class="grid max-h-64 gap-1 overflow-y-auto sm:grid-cols-2">@forelse ($services as $s)<label class="flex items-center gap-2 text-sm"><input type="checkbox" name="excluded_products[]" value="{{ $s->id }}"> {{ $s->name }}@if ($s->sku) <span class="text-xs text-slate-500" dir="ltr">{{ $s->sku }}</span>@endif</label>@empty<p class="text-sm text-slate-500">{{ __('لا خدمات.') }}</p>@endforelse</div></div>
        </x-form-dialog>
    @endforeach
</x-layouts.app>
