{{-- تبويبات نافذة الفرع: الملكية والإيجار، والخدمات، والربح والخسارة (TAS-2865). النوافذ في branches/_dialogs --}}
@php
    use App\Models\Branch;
    use App\Models\BranchLease;
    $na = '<span class="font-normal text-slate-400">—</span>';
    $iso = fn ($v) => "\u{2066}".$v."\u{2069}";
    $isoDate = fn ($d) => "\u{2066}".str_replace('-', "\u{2011}", $d->toDateString())."\u{2069}";
    $txt = fn ($v, $ltr = false) => filled($v) ? ($ltr ? '<bdi dir="ltr">'.e($v).'</bdi>' : e($v)) : $na;
    $ownerValues = ['ownership' => $branch->ownership, 'owned_since' => $branch->owned_since?->toDateString(), 'property_value' => $branch->property_value, 'deed_number' => $branch->deed_number, 'fixed_asset_id' => $branch->fixed_asset_id];
    $newLease = ['frequency' => 'annual', 'notice_days' => 60, 'starts_on' => now(config('app.display_timezone'))->startOfMonth()->toDateString(), 'ends_on' => now(config('app.display_timezone'))->startOfMonth()->addYear()->subDay()->toDateString(), 'status' => 'active'];
@endphp

<section class="min-w-0 md:flex-1" data-bpanel="property" role="tabpanel" hidden>
    <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
        <p class="text-sm">{{ __('مقر الفرع') }}:
            @if ($branch->ownership)<span class="badge {{ $branch->ownership === 'owned' ? 'badge-good' : '' }}">{{ __(Branch::OWNERSHIP[$branch->ownership]) }}</span>@else<span class="badge badge-warn">{{ __('لم تُحدَّد الملكية') }}</span>@endif</p>
        <div class="flex gap-2">
            <button type="button" class="btn btn-ghost !px-3 !py-1 text-sm" onclick='openForm("dlg-ownership", @json($ownerValues), "{{ route('branches.ownership', $branch) }}")'>{{ __('الملكية') }}</button>
            <button type="button" class="btn btn-ghost !px-3 !py-1 text-sm" onclick='openForm("dlg-lease", @json($newLease), "{{ route('branches.leases.store', $branch) }}", "POST")'>+ {{ __('عقد إيجار') }}</button>
        </div>
    </div>

    @if ($branch->ownership === 'owned')
        <dl class="mb-4 grid grid-cols-2 gap-px overflow-hidden rounded-xl border border-slate-200 bg-slate-200 sm:grid-cols-4 dark:border-slate-800 dark:bg-slate-800">
            {!! $cell(__('تاريخ التملك'), $txt($branch->owned_since?->toDateString(), true)) !!}
            {!! $cell(__('قيمة العقار'), $branch->property_value !== null ? $money($branch->property_value) : $na) !!}
            {!! $cell(__('رقم الصك'), $txt($branch->deed_number, true)) !!}
            {!! $cell(__('الأصل الثابت'), $branch->fixedAsset ? (auth()->user()->can('accounting') ? '<a class="underline" href="'.e(route('accounting.assets.show', $branch->fixedAsset)).'">'.e($branch->fixedAsset->code.' · '.$branch->fixedAsset->name).'</a>' : e($branch->fixedAsset->name)) : '<span class="font-normal text-slate-500">'.e(__('غير مربوط — سجّله في الأصول الثابتة ليُهلَك')).'</span>') !!}
        </dl>
    @endif

    @if ($lease)
        @php [$lk, $ltone, $ltext] = $lease->state(); @endphp
        <article class="rounded-xl border border-slate-200 dark:border-slate-800" data-lease="{{ $lease->public_id }}">
            <header class="flex flex-wrap items-center gap-2 border-b border-slate-200 px-3 py-2 dark:border-slate-800">
                <span class="min-w-0 flex-1 font-semibold">{{ __('عقد الإيجار') }}@if ($lease->contract_number) <span class="font-mono text-xs text-slate-500" dir="ltr">{{ $lease->contract_number }}</span>@endif</span>
                <span @class(['badge', 'badge-'.$ltone => $ltone])>{{ $ltext }}</span>
                @if ($lease->file_path)<a data-preview href="{{ route('branch-leases.file', $lease) }}" target="_blank" class="btn btn-ghost !px-3 !py-1 text-sm">{{ __('ملف العقد') }}</a>@endif
                <button type="button" class="btn btn-ghost !px-3 !py-1 text-sm" onclick='openForm("dlg-lease", @json($lease->formValues()), "{{ route('branch-leases.update', $lease) }}")'>{{ __('تعديل') }}</button>
            </header>
            <dl class="grid grid-cols-2 gap-px bg-slate-200 sm:grid-cols-4 dark:bg-slate-800">
                {!! $cell(__('المؤجر'), e($lease->landlord_name).($lease->landlord_phone ? '<span class="block text-xs font-normal text-slate-500" dir="ltr" style="text-align:start">'.e($lease->landlord_phone).'</span>' : '')) !!}
                {!! $cell(__('الإيجار السنوي'), $money($lease->annual_rent).'<span class="block text-xs font-normal text-slate-500">'.e($lease->frequencyLabel()).($lease->annual_increase > 0 ? ' · '.e(__('زيادة :p% سنويًا', ['p' => rtrim(rtrim($lease->annual_increase, '0'), '.')])) : '').'</span>') !!}
                {!! $cell(__('المدة'), '<bdi dir="ltr">'.$lease->starts_on->toDateString().'</bdi> – <bdi dir="ltr">'.$lease->ends_on->toDateString().'</bdi>') !!}
                {!! $cell(__('التجديد'), e($lease->auto_renew ? __('تلقائي') : __('يدوي')).'<span class="block text-xs font-normal text-slate-500">'.e(__('الإشعار قبل :date', ['date' => $isoDate($lease->noticeBy())])).'</span>') !!}
                {!! $cell(__('رقم عقد إيجار'), $txt($lease->ejar_number, true)) !!}
                {!! $cell(__('التأمين'), $lease->security_deposit > 0 ? $money($lease->security_deposit) : $na) !!}
                {!! $cell(__('هوية المؤجر / السجل'), $txt($lease->landlord_id_number, true)) !!}
                {!! $cell(__('الآيبان'), $txt($lease->landlord_iban, true)) !!}
            </dl>
            <div class="overflow-x-auto">
                <table class="table !text-sm">
                    <thead><tr><th>#</th><th>{{ __('الفترة') }}</th><th>{{ __('الاستحقاق') }}</th><th class="text-end">{{ __('المبلغ') }}</th><th>{{ __('الحالة') }}</th><th class="w-px"></th></tr></thead>
                    <tbody>
                        @foreach ($lease->payments as $p)
                            @php [$pk, $ptone, $ptext] = $p->state(); @endphp
                            <tr data-lease-payment="{{ $p->id }}">
                                <td class="tabular-nums">{{ $p->seq }}</td>
                                <td class="whitespace-nowrap"><bdi dir="ltr">{{ $p->period_start->toDateString() }}</bdi> – <bdi dir="ltr">{{ $p->period_end->toDateString() }}</bdi></td>
                                <td class="whitespace-nowrap"><bdi dir="ltr">{{ $p->due_on->toDateString() }}</bdi></td>
                                <td class="text-end">{!! $money($p->amount) !!}</td>
                                <td><span @class(['badge', 'badge-'.$ptone => $ptone])>{{ $ptext }}</span></td>
                                <td class="whitespace-nowrap text-end">
                                    @if ($p->status === 'paid' && $p->prepaid)
                                        @if ($canPay)<a href="{{ route('accounting.prepaids.show', $p->prepaid) }}" class="font-mono text-xs underline" dir="ltr">{{ $p->prepaid->number }}</a>@else<span class="font-mono text-xs" dir="ltr">{{ $p->prepaid->number }}</span>@endif
                                    @elseif ($p->status === 'due' && $canPay)
                                        @php
                                            $payArgs = [route('branch-lease-payments.pay', $p->id), __('دفع الدفعة :seq من إيجار :branch', ['seq' => $p->seq, 'branch' => $branch->name]),
                                                __(':amount ر.س عن الفترة :from إلى :to — تُسجَّل مصروفًا مقدمًا يُطفأ على :n شهر', ['amount' => number_format((float) $p->amount, 2), 'from' => $isoDate($p->period_start), 'to' => $isoDate($p->period_end), 'n' => $p->months()]), $branch->id];
                                        @endphp
                                        <button type="button" class="btn btn-ghost !px-3 !py-1 text-sm" onclick="bcPay('dlg-lease-pay', ...{{ json_encode($payArgs) }})">{{ __('دفع') }}</button>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            @if ($lease->notes)<p class="border-t border-slate-200 px-3 py-2 text-xs text-slate-500 dark:border-slate-800">{{ $lease->notes }}</p>@endif
        </article>
        <p class="mt-2 text-xs text-slate-500">{{ __('كل دفعة تُسجَّل عند دفعها مصروفًا مقدمًا (1150)، ويُطفأ قسط كل شهر تلقائيًا على مصروف الإيجار لهذا الفرع.') }}</p>
    @elseif ($branch->ownership !== 'owned')
        {!! $empty(__('لا يوجد عقد إيجار ساري. إذا كان المقر مستأجرًا فأضف العقد ليُبنى جدول دفعاته، وإن كان ملكًا فحدّد ذلك من «الملكية».')) !!}
    @endif

    @if ($oldLeases->isNotEmpty())
        <details class="mt-4 rounded-xl border border-slate-200 dark:border-slate-800">
            <summary class="cursor-pointer px-3 py-2 text-sm font-semibold">{{ __('العقود السابقة') }} ({{ $oldLeases->count() }})</summary>
            <ul class="divide-y divide-slate-200 border-t border-slate-200 text-sm dark:divide-slate-800 dark:border-slate-800">
                @foreach ($oldLeases as $l)
                    <li class="flex flex-wrap items-center gap-x-3 gap-y-1 px-3 py-2">
                        <span class="min-w-0 flex-1">{{ $l->landlord_name }} · {!! $money($l->annual_rent) !!} <span class="text-xs text-slate-500"><bdi dir="ltr">{{ $l->starts_on->toDateString() }}</bdi> – <bdi dir="ltr">{{ $l->ends_on->toDateString() }}</bdi></span></span>
                        <span class="badge">{{ __(BranchLease::STATUSES[$l->status] ?? $l->status) }}</span>
                        <button type="button" class="btn btn-ghost !px-3 !py-1 text-sm" onclick='openForm("dlg-lease", @json($l->formValues()), "{{ route('branch-leases.update', $l) }}")'>{{ __('تعديل') }}</button>
                    </li>
                @endforeach
            </ul>
        </details>
    @endif
</section>

<section class="min-w-0 md:flex-1" data-bpanel="utilities" role="tabpanel" hidden>
    <div class="mb-3 flex items-center justify-between gap-2">
        <p class="text-xs text-slate-500">{{ __('الكهرباء والماء والصرف الصحي والاتصالات: الحساب والعداد، وتُسجَّل فاتورة كل شهر مصروفًا على الفرع.') }}</p>
        <button type="button" class="btn btn-ghost shrink-0 !px-3 !py-1 text-sm" onclick='openForm("dlg-utility", {type: "electricity", is_active: 1, due_day: 10}, "{{ route('branches.utilities.store', $branch) }}", "POST")'>+ {{ __('خدمة') }}</button>
    </div>
    @if ($branch->utilities->isEmpty())
        {!! $empty(__('لم تُضف خدمات لهذا الفرع بعد.')) !!}
    @else
        <ul class="divide-y divide-slate-200 rounded-xl border border-slate-200 text-sm dark:divide-slate-800 dark:border-slate-800">
            @foreach ($branch->utilities as $u)
                @php
                    $last = $u->bills->first();
                    $missing = $u->is_active && ! $u->bills->contains('period', $expectedPeriod);
                @endphp
                <li class="px-3 py-2" data-utility="{{ $u->public_id }}">
                    <div class="flex flex-wrap items-center gap-x-3 gap-y-1">
                        <span class="min-w-60 flex-1"><span class="font-semibold">{{ $u->typeLabel() }}</span>@if ($u->provider)<span class="text-xs text-slate-500"> · {{ $u->provider }}</span>@endif
                            <span class="block text-xs text-slate-500">{!! collect([
                                $u->account_number ? e(__('الحساب')).' <bdi dir="ltr" class="font-mono">'.e($u->account_number).'</bdi>' : null,
                                $u->meter_number ? e(__('العداد')).' <bdi dir="ltr" class="font-mono">'.e($u->meter_number).'</bdi>' : null,
                                $u->subscriber_name ? e($u->subscriber_name) : null,
                                $u->avg_bill ? e(__('المتوسط')).' '.$money($u->avg_bill) : null,
                            ])->filter()->join(' · ') ?: '—' !!}</span>
                            <span class="block text-xs text-slate-500">{{ $last ? __('آخر فاتورة: :period (:amount)', ['period' => $iso($last->period), 'amount' => number_format((float) $last->amount, 2)]) : __('لا فواتير بعد') }}</span></span>
                        @if (! $u->is_active)<span class="badge">{{ __('موقوفة') }}</span>@elseif ($missing)<span class="badge badge-warn">{{ __('فاتورة :period لم تُسجَّل', ['period' => $iso($expectedPeriod)]) }}</span>@endif
                        @if ($canPay && $u->is_active)
                            @php
                                $billArgs = [route('branch-utilities.bills.store', $u), __('فاتورة :type — :branch', ['type' => $u->typeLabel(), 'branch' => $branch->name]),
                                    $u->avg_bill ? __('متوسط الفاتورة :amount ر.س', ['amount' => number_format((float) $u->avg_bill, 2)]) : '', $branch->id,
                                    ['period' => $missing ? $expectedPeriod : now(config('app.display_timezone'))->format('Y-m'), 'amount' => $u->avg_bill]];
                            @endphp
                            <button type="button" class="btn btn-ghost !px-3 !py-1 text-sm" onclick="bcPay('dlg-bill', ...{{ json_encode($billArgs) }})">{{ __('تسجيل فاتورة') }}</button>
                        @endif
                        <button type="button" class="btn btn-ghost !px-3 !py-1 text-sm" onclick='openForm("dlg-utility", @json($u->formValues()), "{{ route('branch-utilities.update', $u) }}")'>{{ __('تعديل') }}</button>
                    </div>
                    @if ($u->bills->isNotEmpty())
                        <details class="mt-1"><summary class="cursor-pointer text-xs text-slate-500">{{ __('الفواتير') }} ({{ $u->bills->count() }})</summary>
                            <ul class="mt-1 grid gap-x-4 text-xs sm:grid-cols-2">
                                @foreach ($u->bills->take(12) as $bill)
                                    <li class="flex justify-between gap-2 border-b border-dashed border-slate-200 py-1 dark:border-slate-800"><bdi dir="ltr">{{ $bill->period }}</bdi><span>{!! $money($bill->amount) !!}@if ($bill->bill_number) <span class="text-slate-500" dir="ltr">#{{ $bill->bill_number }}</span>@endif</span></li>
                                @endforeach
                            </ul>
                        </details>
                    @endif
                </li>
            @endforeach
        </ul>
    @endif
</section>

@if ($profit)
    <section class="min-w-0 md:flex-1" data-bpanel="profit" role="tabpanel" hidden>
        <div class="mb-3 flex items-center justify-between gap-2">
            <p class="text-xs text-slate-500">{{ __('من القيود المحاسبية للفرع. المصروفات العامة غير الموزعة على فرع لا تظهر هنا (وزّعها في التقرير).') }}</p>
            <a href="{{ route('accounting.branch-profit') }}" class="btn btn-ghost shrink-0 !px-3 !py-1 text-sm">{{ __('تقرير الفروع') }}</a>
        </div>
        <div class="overflow-x-auto rounded-xl border border-slate-200 dark:border-slate-800">
            <table class="table !text-sm">
                <thead><tr><th>{{ __('البند') }}</th><th class="text-end">{{ __('هذا الشهر') }}</th><th class="text-end">{{ __('الشهر السابق') }}</th></tr></thead>
                <tbody>
                    @foreach (\App\Http\Controllers\BranchCostController::LINES as $f => $label)
                        <tr @class(['font-semibold bg-slate-50 dark:bg-slate-800/40' => in_array($f, ['gross', 'fixed'], true), 'font-bold border-t-2 border-slate-900 dark:border-white' => $f === 'net'])>
                            <td>{{ __($label) }}</td>
                            @foreach (['month', 'last'] as $p)<td class="whitespace-nowrap text-end">{{ \App\Support\Money::show($profit[$p][$f]) }}</td>@endforeach
                        </tr>
                    @endforeach
                    <tr class="text-slate-500"><td>{{ __('هامش صافي الربح') }}</td>@foreach (['month', 'last'] as $p)<td class="text-end"><bdi dir="ltr">{{ $profit[$p]['margin'] !== null ? $profit[$p]['margin'].'%' : '—' }}</bdi></td>@endforeach</tr>
                    <tr class="text-slate-500"><td>{{ __('مبيعات التعادل') }}</td>@foreach (['month', 'last'] as $p)<td class="text-end">{{ $profit[$p]['break_even'] !== null ? \App\Support\Money::show($profit[$p]['break_even']) : '—' }}</td>@endforeach</tr>
                </tbody>
            </table>
        </div>
    </section>
@endif
