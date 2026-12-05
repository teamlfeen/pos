{{-- الزيارة (TAS-2979): المريض وتنبيه الحساسية، والحالة (انتظار ← عند الطبيب ← انتهت)، والملاحظات السريرية (العلامات الحيوية والشكوى والتشخيص ICD-10 والخطة)،
     والخدمات بحاجتها إلى موافقة، وبطاقة التأمين والموافقة المسبقة، وتقسيم المبلغ بين المريض وشركة التأمين، ثم الفاتورة --}}
@php
    $tz = config('app.display_timezone');
    $cur = \App\Support\Currency::symbol(auth()->user()->establishment->currency);
    $money = fn ($v) => rtrim(rtrim(number_format((float) $v, 2), '0'), '.');
    $st = \App\Models\MedicalVisit::STATUSES;
    $open = $visit->open();
    $profile = $visit->party?->patientProfile;
    $plan = $visit->policy?->plan;
    $badge = fn ($s) => ['badge whitespace-nowrap', 'badge-warn' => $s === 'waiting', 'badge-good' => in_array($s, ['done', 'billed'], true), 'badge-bad' => $s === 'cancelled'];
    $why = ['excluded' => __('مستثنى من التغطية'), 'pending' => __('بانتظار الموافقة'), 'rejected' => __('رُفضت الموافقة'), 'partial' => __('موافقة جزئية')];
    $needsRequest = $open && $visit->policy && collect($lines)->contains(fn ($l) => $l['item']->needs_approval && ! $l['item']->insurance_approval_id);
    $icd = collect($visit->icd ?? [])->values();
    $icdRows = min(12, max($icd->count() + 1, 3));
    $bankAccounts = \App\Models\FinancialAccount::where('establishment_id', auth()->user()->establishment_id)->where('type', 'bank')->orderBy('name')->get(['id', 'name']);
    $dt = fn ($d) => $d ? "\u{2066}".$d->timezone($tz)->format('Y-m-d H:i')."\u{2069}" : '';
@endphp
<x-layouts.app :title="__('زيارة :number', ['number' => $visit->number])">
    <x-slot:actions>
        <a href="{{ route('medical.index') }}" class="btn btn-ghost">{{ __('الاستقبال والزيارات') }}</a>
        @if ($visit->party)<a href="{{ route('medical.patients.show', $visit->party_id) }}" class="btn btn-ghost">{{ __('ملف المريض') }}</a>@endif
    </x-slot:actions>

    <div class="grid items-start gap-4 lg:grid-cols-[minmax(0,1fr)_20rem]">
        <div class="min-w-0 space-y-4">
            <section class="card">
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div class="min-w-0">
                        <div class="flex flex-wrap items-center gap-2">
                            <a href="{{ route('medical.patients.show', $visit->party_id) }}" class="text-lg font-bold hover:underline">{{ $visit->party?->name }}</a>
                            @if ($profile)<span class="text-sm text-slate-500">{{ __('ملف') }} <span dir="ltr">{{ $profile->file_no }}</span></span>@endif
                        </div>
                        <div class="mt-0.5 flex flex-wrap gap-x-3 text-sm text-slate-500">
                            <span dir="ltr">{{ $visit->number }}</span>
                            <span>{{ __(\App\Models\MedicalVisit::TYPES[$visit->type] ?? $visit->type) }}</span>
                            <span>{{ $visit->clinic?->displayName() ?? __('بلا عيادة') }}</span>
                            <span>{{ $visit->doctor ? __('د. :name', ['name' => $visit->doctor->name]) : __('بلا طبيب') }}</span>
                            @if ($visit->appointment)<span>{{ __('من الموعد :number', ['number' => $visit->appointment->number]) }}</span>@endif
                            <span>{{ $dt($visit->created_at) }}</span>
                        </div>
                    </div>
                    <span @class($badge($visit->status))>{{ __($st[$visit->status] ?? $visit->status) }}</span>
                </div>
                @if ($profile && ($profile->allergies || $profile->chronic))
                    <div class="mt-3 space-y-1 rounded-xl border-2 border-rose-300 bg-rose-50 px-3 py-2 text-sm text-rose-800 dark:border-rose-800 dark:bg-rose-950 dark:text-rose-200" role="alert">
                        @if ($profile->allergies)<div><span class="font-bold">{{ __('حساسية:') }}</span> {{ $profile->allergies }}</div>@endif
                        @if ($profile->chronic)<div><span class="font-bold">{{ __('أمراض مزمنة:') }}</span> {{ $profile->chronic }}</div>@endif
                    </div>
                @endif
                @if ($open)
                    <div class="mt-3 flex flex-wrap gap-2">
                        @if ($visit->status === 'waiting')
                            <form method="POST" action="{{ route('medical.visits.status', $visit) }}">@csrf<input type="hidden" name="status" value="in_room"><button class="btn btn-primary !py-1.5">{{ __('إدخال للطبيب') }}</button></form>
                        @elseif ($visit->status === 'in_room')
                            <form method="POST" action="{{ route('medical.visits.status', $visit) }}">@csrf<input type="hidden" name="status" value="done"><button class="btn btn-primary !py-1.5">{{ __('إنهاء الزيارة') }}</button></form>
                            <form method="POST" action="{{ route('medical.visits.status', $visit) }}">@csrf<input type="hidden" name="status" value="waiting"><button class="btn btn-ghost !py-1.5">{{ __('إرجاع للانتظار') }}</button></form>
                        @elseif ($visit->status === 'done')
                            <form method="POST" action="{{ route('medical.visits.status', $visit) }}">@csrf<input type="hidden" name="status" value="in_room"><button class="btn btn-ghost !py-1.5">{{ __('إعادة للطبيب') }}</button></form>
                        @endif
                        <form method="POST" action="{{ route('medical.visits.status', $visit) }}" onsubmit="return confirm(@js(__('إلغاء الزيارة؟')))">@csrf<input type="hidden" name="status" value="cancelled"><button class="btn btn-ghost !py-1.5 !text-rose-600">{{ __('إلغاء الزيارة') }}</button></form>
                    </div>
                @endif
            </section>

            <section class="card">
                <h2 class="mb-3 font-bold">{{ __('الملاحظات السريرية') }}</h2>
                <form method="POST" action="{{ route('medical.visits.clinical', $visit) }}">@csrf @method('PUT')
                    <fieldset class="space-y-4" @disabled(! $open)>
                        <div class="grid grid-cols-2 gap-3 sm:grid-cols-4 xl:grid-cols-7">
                            @foreach (\App\Models\MedicalVisit::VITALS as $k => $l)
                                {{-- الحقول على خط واحد ولو التفت التسمية، وعلامة LRM تبقي الوحدة «°C» و«/min» بترتيبها في الواجهة العربية --}}
                                <div class="flex flex-col justify-end"><label class="label" for="vt-{{ $k }}">{{ __($l) }}</label><input id="vt-{{ $k }}" name="vitals[{{ $k }}]" value="{{ old('vitals.'.$k, $visit->vitals[$k] ?? '') }}" class="input tabular-nums" dir="ltr" maxlength="20" placeholder="&lrm;{{ ['bp' => '120/80', 'pulse' => 'bpm', 'rr' => '/min', 'temp' => '°C', 'spo2' => '%', 'weight' => 'kg', 'height' => 'cm'][$k] ?? '' }}"></div>
                            @endforeach
                        </div>
                        <div><label class="label" for="cl-complaint">{{ __('الشكوى') }}</label><input id="cl-complaint" name="complaint" value="{{ old('complaint', $visit->complaint) }}" class="input" maxlength="500"></div>
                        <div class="grid gap-3 sm:grid-cols-2">
                            <div><label class="label" for="cl-history">{{ __('قصة المرض الحالي') }}</label><textarea id="cl-history" name="history" rows="2" class="input" maxlength="1000">{{ old('history', $visit->history) }}</textarea></div>
                            <div><label class="label" for="cl-exam">{{ __('الفحص السريري') }}</label><textarea id="cl-exam" name="exam" rows="2" class="input" maxlength="1000">{{ old('exam', $visit->exam) }}</textarea></div>
                        </div>
                        <div><label class="label" for="cl-diagnosis">{{ __('التشخيص') }}</label><textarea id="cl-diagnosis" name="diagnosis" rows="2" class="input" maxlength="1000">{{ old('diagnosis', $visit->diagnosis) }}</textarea></div>
                        <div>
                            <div class="label">{{ __('رموز التشخيص (ICD-10)') }}</div>
                            <div class="space-y-2">
                                @for ($i = 0; $i < $icdRows; $i++)
                                    <div class="grid grid-cols-[7rem_minmax(0,1fr)] gap-2">
                                        <input name="icd[{{ $i }}][code]" value="{{ old("icd.$i.code", $icd[$i]['code'] ?? '') }}" class="input uppercase" dir="ltr" maxlength="10" placeholder="J06.9" aria-label="{{ __('الرمز') }}">
                                        <input name="icd[{{ $i }}][name]" value="{{ old("icd.$i.name", $icd[$i]['name'] ?? '') }}" class="input" maxlength="160" placeholder="{{ __('وصف التشخيص') }}" aria-label="{{ __('الوصف') }}">
                                    </div>
                                @endfor
                            </div>
                            @error('icd.*')<p class="mt-1 text-xs text-rose-600 dark:text-rose-400">{{ $message }}</p>@enderror
                        </div>
                        <div><label class="label" for="cl-plan">{{ __('الخطة العلاجية والوصفة') }}</label><textarea id="cl-plan" name="plan" rows="5" class="input" maxlength="5000">{{ old('plan', $visit->plan) }}</textarea></div>
                        @if ($open)<button class="btn btn-primary">{{ __('حفظ الملاحظات') }}</button>@endif
                    </fieldset>
                </form>
            </section>

            <section class="card">
                <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
                    <h2 class="font-bold">{{ __('الخدمات') }}</h2>
                    @if ($open)<button type="button" class="btn btn-ghost !py-1.5" onclick='openForm("dlg-item", {quantity: 1})'>+ {{ __('خدمة') }}</button>@endif
                </div>
                <div class="overflow-x-auto">
                    <table class="table">
                        <thead><tr><th>{{ __('الخدمة') }}</th><th>{{ __('الكمية') }}</th><th>{{ __('السعر') }}</th><th>{{ __('المبلغ') }}</th><th>{{ __('الموافقة') }}</th><th class="w-8"></th></tr></thead>
                        <tbody>
                        @forelse ($lines as $l)
                            @php $item = $l['item']; @endphp
                            <tr>
                                <td>{{ $l['name'] }}</td>
                                <td class="tabular-nums">{{ $money($l['quantity']) }}</td>
                                <td class="whitespace-nowrap tabular-nums">{{ $money($l['price']) }}</td>
                                <td class="whitespace-nowrap tabular-nums">{{ $money($l['amount']) }} {{ $cur }}</td>
                                <td class="whitespace-nowrap text-sm">
                                    @if (! $item->needs_approval) <span class="text-slate-400">—</span>
                                    @elseif ($item->approved_amount !== null) <span @class(['badge', 'badge-good' => (float) $item->approved_amount + 0.004 >= $item->total(), 'badge-warn' => (float) $item->approved_amount > 0 && (float) $item->approved_amount + 0.004 < $item->total(), 'badge-bad' => (float) $item->approved_amount <= 0])>{{ __('موافق على :amount', ['amount' => $money($item->approved_amount)]) }}</span>
                                    @elseif ($item->insurance_approval_id) <span class="badge badge-warn">{{ __('بانتظار الرد') }}</span>
                                    @else <span class="badge badge-warn">{{ __('تحتاج موافقة') }}</span>
                                    @endif
                                </td>
                                <td class="!px-1 text-end">
                                    @if ($open && ! $item->insurance_approval_id)
                                        <form method="POST" action="{{ route('medical.visits.items.destroy', [$visit, $item]) }}" onsubmit="return confirm(@js(__('حذف الخدمة؟')))">@csrf @method('DELETE')<button class="text-rose-600" aria-label="{{ __('حذف') }}">×</button></form>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <x-empty-row cols="6" compact>{{ __('لا خدمات في الزيارة.') }}</x-empty-row>
                        @endforelse
                        </tbody>
                    </table>
                </div>
            </section>

            {{-- الوصفة الطبية (TAS-2980): أدوية تُصرف من نقطة البيع برقم الزيارة، والمصروف يُربط بفاتورته --}}
            @php $rxOpen = $visit->status !== 'cancelled'; $rxLeft = $visit->drugs->whereNull('invoice_id')->whereNotNull('product_id')->count(); @endphp
            <section class="card">
                <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
                    <h2 class="font-bold">{{ __('الوصفة الطبية') }}</h2>
                    <div class="flex flex-wrap gap-2">
                        @if ($rxOpen)<button type="button" class="btn btn-ghost !py-1.5" onclick='openForm("dlg-drug", {quantity: 1})'>+ {{ __('دواء') }}</button>@endif
                        @if ($rxLeft)<a href="{{ \App\Support\Brand::posUrl(route('pos', ['rx' => $visit->number])) }}" class="btn btn-primary !py-1.5">{{ __('صرف في نقطة البيع') }}</a>@endif
                    </div>
                </div>
                <div class="overflow-x-auto">
                    <table class="table">
                        <thead><tr><th>{{ __('الدواء') }}</th><th>{{ __('طريقة الاستعمال') }}</th><th>{{ __('الكمية') }}</th><th>{{ __('الصرف') }}</th><th class="w-8"></th></tr></thead>
                        <tbody>
                        @forelse ($visit->drugs as $d)
                            <tr>
                                <td><span class="font-medium">{{ $d->product?->name ?? $d->name }}</span>@if ($d->product?->drug_ingredient)<span class="block text-xs text-slate-500" dir="auto">{{ $d->product->drugLabel() }}</span>@endif</td>
                                <td class="text-sm">{{ $d->usage() ?: '—' }}@if ($d->note)<span class="block text-xs text-slate-500">{{ $d->note }}</span>@endif</td>
                                <td class="tabular-nums">{{ $money($d->quantity) }}</td>
                                <td class="whitespace-nowrap text-sm">
                                    @if ($d->invoice)<a class="badge badge-good" href="{{ route('invoices.show', $d->invoice) }}" dir="ltr">{{ $d->invoice->number }}</a>
                                    @elseif (! $d->product_id)<span class="badge" title="{{ __('ليس صنفًا في المخزون، فيُصرف من خارج الصيدلية') }}">{{ __('من خارج الصيدلية') }}</span>
                                    @else<span class="badge badge-warn">{{ __('لم يُصرف') }}</span>@endif
                                </td>
                                <td class="!px-1 text-end">
                                    @if ($rxOpen && ! $d->invoice_id)
                                        <form method="POST" action="{{ route('medical.visits.drugs.destroy', [$visit, $d]) }}" onsubmit="return confirm(@js(__('حذف الدواء من الوصفة؟')))">@csrf @method('DELETE')<button class="text-rose-600" aria-label="{{ __('حذف') }}">×</button></form>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <x-empty-row cols="5" compact>{{ __('لا أدوية في الوصفة.') }}</x-empty-row>
                        @endforelse
                        </tbody>
                    </table>
                </div>
                @if ($visit->drugs->isNotEmpty())<p class="mt-2 text-xs text-slate-500">{{ __('رقم الوصفة في نقطة البيع هو رقم الزيارة :number، والأصناف تُضاف إلى السلة تلقائيًا.', ['number' => $visit->number]) }}</p>@endif
            </section>

            <section class="card space-y-3">
                <h2 class="font-bold">{{ __('التأمين الطبي') }}</h2>
                @if ($open)
                    <form method="POST" action="{{ route('medical.visits.policy', $visit) }}" class="flex flex-wrap gap-2">@csrf @method('PUT')
                        <select name="policy_id" class="input min-w-0 flex-1 basis-64" aria-label="{{ __('بطاقة التأمين') }}" onchange="this.form.requestSubmit()">
                            <option value="">{{ __('بدون تأمين (نقدي)') }}</option>
                            @foreach ($policies as $pol)<option value="{{ $pol->id }}" @selected($pol->id === $visit->patient_policy_id)>{{ $pol->label() }}</option>@endforeach
                            @if ($visit->policy && ! $policies->contains('id', $visit->patient_policy_id))<option value="{{ $visit->patient_policy_id }}" selected>{{ $visit->policy->label() }}</option>@endif
                        </select>
                        <noscript><button class="btn btn-ghost">{{ __('حفظ') }}</button></noscript>
                    </form>
                    @if ($policies->isEmpty())<p class="text-sm text-slate-500">{{ __('لا بطاقة تأمين سارية للمريض.') }} <a href="{{ route('medical.patients.show', $visit->party_id) }}" class="underline">{{ __('إضافة بطاقة') }}</a></p>@endif
                @else
                    <p class="text-sm">{{ $visit->policy ? $visit->policy->label() : __('نقدي') }}</p>
                @endif
                @if ($plan)
                    <div class="flex flex-wrap gap-x-4 gap-y-1 text-sm text-slate-600 dark:text-slate-300">
                        <span>{{ __('نسبة التحمل :p%', ['p' => $money($plan->copay_percent)]) }}</span>
                        @if ($plan->copay_max !== null)<span>{{ __('بحد أعلى :amount :cur للزيارة', ['amount' => $money($plan->copay_max), 'cur' => $cur]) }}</span>@endif
                        @if ($plan->approval_over !== null)<span>{{ __('موافقة مسبقة لما يتجاوز :amount :cur', ['amount' => $money($plan->approval_over), 'cur' => $cur]) }}</span>@endif
                        @if ($plan->network)<span>{{ __('الشبكة: :n', ['n' => $plan->network]) }}</span>@endif
                    </div>
                @endif

                @if ($visit->approvals->isNotEmpty() || $needsRequest)
                    <div class="border-t border-slate-100 pt-3 dark:border-slate-800">
                        <div class="mb-2 flex flex-wrap items-center justify-between gap-2">
                            <span class="text-sm font-semibold">{{ __('الموافقات المسبقة') }}</span>
                            @if ($needsRequest)
                                <form method="POST" action="{{ route('medical.visits.approvals.store', $visit) }}">@csrf<button class="btn btn-primary !py-1.5">{{ __('طلب موافقة مسبقة') }}</button></form>
                            @endif
                        </div>
                        <div class="divide-y divide-slate-100 dark:divide-slate-800">
                            @foreach ($visit->approvals as $a)
                                <div class="flex flex-wrap items-center gap-x-3 gap-y-1 py-2 text-sm">
                                    <span dir="ltr" class="font-semibold">{{ $a->number }}</span>
                                    <span class="{{ \App\Models\InsuranceApproval::STATUSES[$a->status][1] ?? 'badge' }}">{{ __(\App\Models\InsuranceApproval::STATUSES[$a->status][0] ?? $a->status) }}</span>
                                    <span class="tabular-nums">{{ __('المطلوب :amount', ['amount' => $money($a->requested)]) }}@if ($a->status !== 'pending') · {{ __('الموافق عليه :amount', ['amount' => $money($a->approved)]) }}@endif</span>
                                    @if ($a->reference)<span>{{ __('رقم الموافقة') }} <span dir="ltr">{{ $a->reference }}</span></span>@endif
                                    @if ($a->note)<span class="text-slate-500">{{ $a->note }}</span>@endif
                                    @if ($open && $a->status === 'pending')
                                        <button type="button" class="btn btn-ghost ms-auto !py-1" onclick='openForm("dlg-decide-{{ $a->id }}")'>{{ __('تسجيل رد الشركة') }}</button>
                                    @endif
                                </div>
                            @endforeach
                        </div>
                    </div>
                @endif

                {{-- رسائل نفيس (TAS-3063): تُعرض وتُنزَّل بمعيار المنصة، وما ينقص كل رسالة تحتها --}}
                @if ($nphies)
                    <div class="border-t border-slate-100 pt-3 dark:border-slate-800">
                        <div class="mb-2 text-sm font-semibold">{{ __('رسائل نفيس') }} <span class="font-normal text-slate-500">· {{ \App\Nphies\Client::enabled() ? __('الإرسال مفعّل') : __('الإرسال غير مفعّل بعد') }}</span></div>
                        <div class="divide-y divide-slate-100 dark:divide-slate-800">
                            @foreach ($nphies as $type => $missing)
                                <div class="py-2 text-sm">
                                    <div class="flex flex-wrap items-center gap-2">
                                        <span class="font-medium">{{ __(\App\Nphies\Codes::MESSAGES[$type]['label']) }}</span>
                                        <span @class(['badge', 'badge-good' => ! $missing, 'badge-warn' => $missing])>{{ $missing ? __('ينقصها :count', ['count' => count($missing)]) : __('جاهزة') }}</span>
                                        <span class="ms-auto flex gap-1">
                                            <a href="{{ route('medical.visits.nphies', [$visit, $type]) }}" target="_blank" rel="noopener" class="btn btn-ghost !py-1">{{ __('عرض') }}</a>
                                            <a href="{{ route('medical.visits.nphies', [$visit, $type, 'download' => 1]) }}" class="btn btn-ghost !py-1">{{ __('تنزيل') }}</a>
                                        </span>
                                    </div>
                                    @if ($missing)
                                        <ul class="mt-1 list-disc space-y-0.5 ps-5 text-xs text-slate-500">@foreach ($missing as $m)<li>{{ $m }}</li>@endforeach</ul>
                                    @endif
                                </div>
                            @endforeach
                        </div>
                    </div>
                @endif
            </section>

            @if ($split)
                <section class="card space-y-3">
                    <h2 class="font-bold">{{ __('تقسيم المبلغ') }}</h2>
                    @if ($split['pending'])
                        <p class="rounded-lg border border-amber-300 bg-amber-50 px-3 py-2 text-sm text-amber-800 dark:border-amber-800 dark:bg-amber-950 dark:text-amber-200">{{ __('بنود تنتظر رد شركة التأمين على الموافقة المسبقة؛ لا تصدر الفاتورة حتى يُسجّل الرد.') }}</p>
                    @endif
                    <dl class="grid grid-cols-[minmax(0,1fr)_auto] gap-x-4 gap-y-1.5 text-sm">
                        <dt>{{ __('الإجمالي') }}</dt><dd class="text-end tabular-nums">{{ $money($split['gross']) }} {{ $cur }}</dd>
                        @if ($plan)
                            <dt>{{ __('المغطى بالتأمين') }}</dt><dd class="text-end tabular-nums">{{ $money($split['covered']) }} {{ $cur }}</dd>
                            <dt>{{ __('نسبة التحمل') }}</dt><dd class="text-end tabular-nums">{{ $money($split['copay']) }} {{ $cur }}</dd>
                            <dt>{{ __('حصة شركة التأمين') }}</dt><dd class="text-end tabular-nums">{{ $money($split['insurer']) }} {{ $cur }}</dd>
                        @endif
                        <dt class="border-t border-slate-200 pt-1.5 font-bold dark:border-slate-700">{{ __('حصة المريض') }}</dt><dd class="border-t border-slate-200 pt-1.5 text-end font-bold tabular-nums dark:border-slate-700">{{ $money($split['patient']) }} {{ $cur }}</dd>
                    </dl>
                    @php $notes = collect($split['lines'])->filter(fn ($l) => $l['why']); @endphp
                    @if ($notes->isNotEmpty())
                        <ul class="space-y-1 text-xs text-slate-500">
                            @foreach ($notes as $n)<li>{{ $n['name'] }}: {{ $why[$n['why']] ?? $n['why'] }}@if ($n['why'] === 'partial') ({{ __('المغطى :amount', ['amount' => $money($n['covered'])]) }})@endif</li>@endforeach
                        </ul>
                    @endif
                </section>
            @endif

            <section class="card space-y-2">
                <h2 class="font-bold">{{ __('الفاتورة') }}</h2>
                @if ($visit->invoice)
                    <p class="text-sm">{{ __('صدرت الفاتورة') }} <a href="{{ route('invoices.show', $visit->invoice) }}" class="font-semibold underline" dir="ltr">{{ $visit->invoice->number }}</a> · <span class="tabular-nums">{{ $money($visit->invoice->total) }} {{ $cur }}</span></p>
                @elseif (! $open)
                    <p class="text-sm text-slate-500">{{ __('الزيارة ملغاة.') }}</p>
                @elseif (! $lines)
                    <p class="text-sm text-slate-500">{{ __('أضف خدمات الزيارة أولًا.') }}</p>
                @elseif ($registers->isEmpty())
                    <p class="text-sm text-slate-500">{{ __('لا صندوق فعّال في فرع الزيارة.') }}</p>
                @else
                    <p class="text-sm text-slate-500">{{ __('يدفع المريض حصته الآن، وتُسجّل حصة شركة التأمين ذمةً عليها وتدخل في مطالبتها.') }}</p>
                    <button type="button" class="btn btn-primary" onclick='openForm("dlg-invoice", {method: "cash", cash_register_id: @json($registers->first()->id)})' @disabled($split['pending'] ?? false)>{{ __('إصدار الفاتورة') }}</button>
                @endif
            </section>
        </div>

        <aside class="space-y-4">
            <section class="card space-y-2">
                <h2 class="font-bold">{{ __('الزيارات السابقة') }}</h2>
                @forelse ($history as $h)
                    <a href="{{ route('medical.visits.show', $h) }}" class="block rounded-lg px-2 py-1.5 text-sm hover:bg-slate-50 dark:hover:bg-slate-800/50">
                        <div class="flex items-center justify-between gap-2"><span dir="ltr" class="font-semibold">{{ $h->number }}</span><span class="text-xs text-slate-500">{{ $h->created_at->timezone($tz)->format('Y-m-d') }}</span></div>
                        <div class="truncate text-xs text-slate-500">{{ $h->doctor?->name }}@if ($h->diagnosis) · {{ $h->diagnosis }}@endif</div>
                    </a>
                @empty
                    <p class="text-sm text-slate-500">{{ __('أول زيارة للمريض.') }}</p>
                @endforelse
            </section>
            <section class="card space-y-2">
                <h2 class="font-bold">{{ __('المرفقات') }}</h2>
                @forelse ($files as $f)
                    <div class="flex items-center gap-2 text-sm">
                        <a href="{{ route('medical.patients.file', [$visit->party_id, $f]) }}" target="_blank" class="min-w-0 flex-1 truncate underline">{{ $f->title }}</a>
                        <span class="shrink-0 text-xs text-slate-500">{{ $f->created_at->timezone($tz)->format('Y-m-d') }}</span>
                    </div>
                @empty
                    <p class="text-sm text-slate-500">{{ __('لا مرفقات.') }}</p>
                @endforelse
                <a href="{{ route('medical.patients.show', $visit->party_id) }}" class="inline-block text-xs font-semibold hover:underline">+ {{ __('رفع مرفق من ملف المريض') }}</a>
            </section>
        </aside>
    </div>

    @if ($open)
        <x-form-dialog id="dlg-item" :label="__('خدمة')" :action="route('medical.visits.items.store', $visit)">
            <div class="sm:col-span-2"><label class="label" for="it-product">{{ __('الخدمة أو الصنف') }}</label>
                <select id="it-product" name="product_id" class="input" required onchange="const o = this.selectedOptions[0]; this.form.price.value = o?.dataset.price ?? ''"><option value="">{{ __('اختر') }}</option>
                    @foreach ($products as $p)<option value="{{ $p->id }}" data-price="{{ (float) $p->price }}">{{ $p->name }}@if ($p->sku) ({{ $p->sku }})@endif</option>@endforeach
                </select></div>
            <div><label class="label" for="it-qty">{{ __('الكمية') }}</label><input id="it-qty" name="quantity" type="number" step="0.01" min="0.01" class="input tabular-nums" required></div>
            <div><label class="label" for="it-price">{{ __('السعر') }}</label><input id="it-price" name="price" type="number" step="0.01" min="0" class="input tabular-nums"></div>
            @if ($plan && $plan->approval_over !== null)<p class="text-xs text-slate-500 sm:col-span-2">{{ __('البند الذي يتجاوز :amount :cur يحتاج موافقة مسبقة من شركة التأمين.', ['amount' => $money($plan->approval_over), 'cur' => $cur]) }}</p>@endif
        </x-form-dialog>

        <x-form-dialog id="dlg-drug" :label="__('دواء')" :action="route('medical.visits.drugs.store', $visit)" :hint="__('اختر الدواء من أصناف الصيدلية، أو اكتب اسمه إن لم يكن متوفرًا فيها.')">
            <div class="sm:col-span-2"><label class="label" for="dr-product">{{ __('الدواء') }}</label>
                <select id="dr-product" name="product_id" class="input" data-picker="product" data-picker-add="0"><option value="">{{ __('اختر') }}</option>
                    @foreach ($drugProducts as $p)<option value="{{ $p->id }}">{{ $p->name }}@if ($p->drug_ingredient) — {{ $p->drugLabel() }}@endif</option>@endforeach
                </select></div>
            <div class="sm:col-span-2"><label class="label" for="dr-name">{{ __('أو اسم الدواء') }} <span class="text-xs font-normal text-slate-400">({{ __('اختياري') }})</span></label><input id="dr-name" name="name" class="input" maxlength="190" dir="auto"></div>
            <div><label class="label" for="dr-dose">{{ __('الجرعة') }}</label><input id="dr-dose" name="dose" class="input" maxlength="60" placeholder="{{ __('مثال: قرص واحد') }}"></div>
            <div><label class="label" for="dr-freq">{{ __('التكرار') }}</label><input id="dr-freq" name="frequency" class="input" maxlength="60" placeholder="{{ __('مثال: كل 8 ساعات') }}"></div>
            <div><label class="label" for="dr-days">{{ __('المدة (أيام)') }}</label><input id="dr-days" name="days" type="number" min="1" max="365" class="input tabular-nums" dir="ltr"></div>
            <div><label class="label" for="dr-qty">{{ __('الكمية المصروفة') }}</label><input id="dr-qty" name="quantity" type="number" step="0.001" min="0.001" class="input tabular-nums" required dir="ltr"></div>
            <div class="sm:col-span-2"><label class="label" for="dr-note">{{ __('ملاحظة') }} <span class="text-xs font-normal text-slate-400">({{ __('اختياري') }})</span></label><input id="dr-note" name="note" class="input" maxlength="300" placeholder="{{ __('مثال: بعد الأكل') }}"></div>
        </x-form-dialog>

        @foreach ($visit->approvals->where('status', 'pending') as $a)
            <x-form-dialog :id="'dlg-decide-'.$a->id" :label="__('رد الشركة')" :action="route('medical.visits.approvals.decide', [$visit, $a])" :title="__('رد الشركة على الموافقة :number', ['number' => $a->number])" wide>
                <div class="sm:col-span-2 overflow-x-auto">
                    <table class="table">
                        <thead><tr><th>{{ __('الخدمة') }}</th><th>{{ __('المطلوب') }}</th><th>{{ __('الموافق عليه') }}</th></tr></thead>
                        <tbody>
                        @foreach ($a->items as $it)
                            <tr>
                                <td>{{ $it->name }}</td>
                                <td class="whitespace-nowrap tabular-nums">{{ $money($it->total()) }}</td>
                                <td><input name="amounts[{{ $it->id }}]" type="number" step="0.01" min="0" max="{{ $it->total() }}" value="{{ $it->total() }}" class="input !py-1 w-28 tabular-nums" aria-label="{{ __('الموافق عليه') }}"></td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
                <p class="text-xs text-slate-500 sm:col-span-2">{{ __('صفر = مرفوض، وأقل من المطلوب = موافقة جزئية.') }}</p>
                <div><label class="label" for="dc-ref-{{ $a->id }}">{{ __('رقم الموافقة') }}</label><input id="dc-ref-{{ $a->id }}" name="reference" class="input" dir="ltr" maxlength="40"></div>
                <div><label class="label" for="dc-note-{{ $a->id }}">{{ __('ملاحظة') }}</label><input id="dc-note-{{ $a->id }}" name="note" class="input" maxlength="500"></div>
            </x-form-dialog>
        @endforeach

        @if ($lines && $registers->isNotEmpty())
            <x-form-dialog id="dlg-invoice" :label="__('الفاتورة')" :action="route('medical.visits.invoice', $visit)" :title="__('إصدار الفاتورة')" :submit="__('إصدار الفاتورة')">
                <div class="sm:col-span-2 rounded-xl bg-slate-50 px-4 py-3 dark:bg-slate-800/60">
                    <div class="text-sm text-slate-500">{{ __('المطلوب من المريض') }}</div>
                    <div class="text-2xl font-extrabold tabular-nums">{{ $money($split['patient'] ?? 0) }} {{ $cur }}</div>
                    @if ($plan && ($split['insurer'] ?? 0) > 0)<div class="text-xs text-slate-500">{{ __('وحصة شركة التأمين :amount :cur', ['amount' => $money($split['insurer']), 'cur' => $cur]) }}</div>@endif
                </div>
                @if ($registers->count() > 1)
                    <div class="sm:col-span-2"><label class="label" for="iv-register">{{ __('الصندوق') }}</label><select id="iv-register" name="cash_register_id" class="input" required>@foreach ($registers as $r)<option value="{{ $r->id }}">{{ $r->name }}</option>@endforeach</select></div>
                @else
                    <input type="hidden" name="cash_register_id" value="{{ $registers->first()->id }}">
                @endif
                <div class="sm:col-span-2"><div class="label">{{ __('طريقة الدفع') }}</div>
                    <div class="flex flex-wrap gap-1.5">@foreach (['cash' => 'نقد', 'card' => 'شبكة', 'transfer' => 'تحويل بنكي', 'credit' => 'آجل'] as $k => $l)<label class="chip cursor-pointer"><input type="radio" name="method" value="{{ $k }}" class="sr-only" required> {{ __($l) }}</label>@endforeach</div></div>
                <div data-when="method=transfer"><label class="label" for="iv-account">{{ __('الحساب البنكي') }}</label><select id="iv-account" name="financial_account_id" class="input" required><option value="">{{ __('اختر') }}</option>@foreach ($bankAccounts as $acc)<option value="{{ $acc->id }}">{{ $acc->name }}</option>@endforeach</select></div>
                <div data-when="method=transfer"><label class="label" for="iv-ref">{{ __('رقم التحويل') }}</label><input id="iv-ref" name="reference" class="input" dir="ltr" maxlength="100" required></div>
            </x-form-dialog>
            <script>
                // حقول التحويل تظهر (وتُرسل) فقط عند اختيار «تحويل بنكي»
                (() => {
                    const f = document.getElementById('dlg-invoice').querySelector('form');
                    const apply = () => f.querySelectorAll('[data-when]').forEach((box) => {
                        const [k, v] = box.dataset.when.split('='), on = f.elements[k]?.value === v;
                        box.hidden = !on; box.querySelectorAll('input,select').forEach((el) => (el.disabled = !on));
                    });
                    f.addEventListener('change', apply); f.addEventListener('reset', () => setTimeout(apply));
                    new MutationObserver(apply).observe(f.closest('dialog'), { attributes: true, attributeFilter: ['open'] });
                    apply();
                })();
            </script>
        @endif
    @endif
</x-layouts.app>
