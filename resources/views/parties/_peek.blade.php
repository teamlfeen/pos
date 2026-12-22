@php
    use App\Models\Party;
    $f = fn ($v) => number_format((float) $v, 2);
    $role = $party->is_customer && $party->is_supplier ? __('عميل ومورد') : ($party->is_supplier ? __('مورد') : __('عميل'));
    $bal = (float) $party->balance;
    $limit = (float) $party->credit_limit;
    $over = $party->is_customer && $limit > 0 && $bal > $limit;
    $overdue = (float) ($aging['overdue'] ?? 0);
    $mainAddr = $party->addresses->firstWhere('is_default', true);
    $editRole = in_array(request('as'), ['customer', 'supplier'], true) && $party->{'is_'.request('as')} ? request('as') : ($party->is_customer ? 'customer' : 'supplier');
    $tz = config('app.display_timezone');
    $loyExpiring = $party->is_customer ? \App\Models\LoyaltyTransaction::where('party_id', $party->id)->where('remaining', '>', 0)->whereNotNull('expires_on')->orderBy('expires_on')->first() : null;
    $bdLeft = null;
    if ($party->birth_date) {
        $today = now($tz)->startOfDay();
        $next = $party->birth_date->copy()->year($today->year);
        if ($next->lt($today)) { $next->addYear(); }
        $bdLeft = (int) $today->diffInDays($next);
    }
@endphp
<x-peek :title="$party->name" :avatar="mb_substr($party->name, 0, 1)" :badge="$over ? __('تجاوز حد الائتمان') : ($overdue > 0 ? __('عليه متأخرات') : null)" :tone="($over || $overdue > 0) ? 'bad' : null"
    :subtitle="$party->code.' · '.__(Party::KINDS[$party->kind]).' · '.$role.($party->legacy_code ? ' · '.__('الرمز السابق').' '.$party->legacy_code : '')" :href="route('parties.show', $party)">
    <section class="grid grid-cols-2 gap-2 text-center sm:grid-cols-3">
        <div class="rounded-xl bg-slate-50 p-3 dark:bg-slate-800/50">
            <div class="text-xs text-slate-500">{{ $bal >= 0 ? __('الرصيد — مستحق لنا') : __('الرصيد — مستحق له') }}</div>
            <b @class(['text-lg tabular-nums', 'text-amber-600 dark:text-amber-400' => $bal > 0, 'text-rose-600 dark:text-rose-400' => $bal < 0])>{{ $f(abs($bal)) }}</b>
        </div>
        <div class="rounded-xl bg-slate-50 p-3 dark:bg-slate-800/50">
            <div class="text-xs text-slate-500">{{ __('المتأخر عن الاستحقاق') }}</div>
            <b @class(['text-lg tabular-nums', 'text-rose-600 dark:text-rose-400' => $overdue > 0])>{{ $f($overdue) }}</b>
        </div>
        <div class="col-span-2 rounded-xl bg-slate-50 p-3 sm:col-span-1 dark:bg-slate-800/50">
            <div class="text-xs text-slate-500">{{ __('حد الائتمان') }}</div>
            <b @class(['text-lg tabular-nums', 'text-rose-600 dark:text-rose-400' => $over])>{{ $limit > 0 ? $f($limit) : __('بدون حد') }}</b>
        </div>
    </section>

    @if ($aging && $aging['docs'])
        <section>
            <h4 class="mb-2 font-bold">{{ __('المستندات المفتوحة') }}</h4>
            <div class="space-y-1.5">
                @foreach (array_slice($aging['docs'], 0, 5) as $d)
                    <div class="flex items-center justify-between gap-2 rounded-xl border border-slate-200 px-3 py-2 text-sm dark:border-slate-800">
                        <span class="min-w-0"><span dir="ltr" class="font-medium">{{ $d['number'] }}</span> <span class="text-xs text-slate-500">· {{ __('الاستحقاق') }} <span dir="ltr" class="tabular-nums">{{ $d['due'] }}</span></span></span>
                        <span class="flex shrink-0 items-center gap-2">
                            <b class="tabular-nums">{{ $f($d['open']) }}</b>
                            @if ($d['days'] > 0)<span class="badge badge-bad">{{ __('متأخر :days يوم', ['days' => $d['days']]) }}</span>@elseif ($d['days'] === 0)<span class="badge badge-warn">{{ __('يستحق اليوم') }}</span>@else<span @class(['badge', 'badge-warn' => $d['days'] >= -7])>{{ __('يستحق بعد :days يوم', ['days' => -$d['days']]) }}</span>@endif
                        </span>
                    </div>
                @endforeach
                @if (count($aging['docs']) > 5)<div class="text-xs text-slate-500">{{ __('و:count مستند آخر في الملف الكامل', ['count' => count($aging['docs']) - 5]) }}</div>@endif
            </div>
        </section>
    @endif

    <section class="grid gap-x-6 gap-y-5 sm:grid-cols-2">
        <div>
            <h4 class="mb-2 font-bold">{{ __('التواصل') }}</h4>
            <dl class="peek-dl">
                <dt>{{ __('الجوال') }}</dt><dd dir="ltr">@if ($party->phone)<a href="tel:{{ $party->phone }}" class="hover:underline">{{ $party->phone }}</a>@else—@endif</dd>
                @if ($party->email)<dt>{{ __('البريد') }}</dt><dd dir="ltr">{{ $party->email }}</dd>@endif
                <dt>{{ __('الرقم الضريبي') }}</dt><dd dir="ltr">{{ $party->vat_number ?? '—' }}</dd>
                @if ($mainAddr && $mainAddr->line())<dt>{{ __('العنوان') }}</dt><dd><x-na-pin /> {{ $mainAddr->line() }}@if ($mainAddr->lat !== null) · <a href="https://www.google.com/maps?q={{ $mainAddr->lat }},{{ $mainAddr->lng }}" target="_blank" rel="noopener" class="font-medium underline-offset-2 hover:underline"><x-pin /> {{ __('الخريطة') }}</a>@endif</dd>
                @elseif ($party->address)<dt>{{ __('العنوان') }}</dt><dd><x-na-pin /> {{ \App\Support\NationalAddress::line($party->address) }}</dd>@endif
                @foreach ($party->paymentMethods->take(2) as $pm)<dt>{{ $pm->typeLabel() }}</dt><dd dir="ltr">{{ $pm->line() ?: '—' }}</dd>@endforeach
            </dl>
        </div>
        <div>
            <h4 class="mb-2 font-bold">{{ __('التعامل') }}</h4>
            <dl class="peek-dl">
                <dt>{{ __('السداد') }}</dt><dd>{{ $party->payment_terms_days ? __(':days يوم', ['days' => $party->payment_terms_days]) : __('فوري') }}</dd>
                @if ($party->group)<dt>{{ __('المجموعة') }}</dt><dd>{{ $party->group->name }}</dd>@endif
                @if ($party->priceList)<dt>{{ __('قائمة الأسعار') }}</dt><dd>{{ $party->priceList->name }}</dd>@endif
                @if ($party->is_customer && $party->loyalty_points)<dt>{{ __('نقاط الولاء') }}</dt><dd>{{ number_format($party->loyalty_points) }}
                    @if ($loyExpiring)@php $ll = (int) now($tz)->startOfDay()->diffInDays($loyExpiring->expires_on, false); @endphp <span @class(['badge', 'badge-warn' => $ll <= 30, 'badge-bad' => $ll < 0])>{{ __(':points تنتهي :date', ['points' => number_format($loyExpiring->remaining), 'date' => $loyExpiring->expires_on->format('Y-m-d')]) }}</span>@endif</dd>@endif
                @if ($party->birth_date)<dt>{{ __('الميلاد') }}</dt><dd><span dir="ltr" class="tabular-nums">{{ $party->birth_date->format('Y-m-d') }}</span> @if ($bdLeft !== null && $bdLeft <= 7)<span class="badge badge-warn">🎂 {{ $bdLeft === 0 ? __('اليوم') : __('بعد :count يوم', ['count' => $bdLeft]) }}</span>@endif</dd>@endif
            </dl>
        </div>
    </section>

    @if ($recent->isNotEmpty())
        <section>
            <h4 class="mb-2 font-bold">{{ __('آخر الفواتير') }}</h4>
            <div class="divide-y divide-slate-100 text-sm dark:divide-slate-800">
                @foreach ($recent as $inv)
                    <a href="{{ route('invoices.show', $inv) }}" class="flex items-center justify-between gap-2 py-1.5 hover:bg-slate-50 dark:hover:bg-slate-800/40">
                        <span><span dir="ltr" class="font-medium">{{ $inv->number }}</span> <span class="text-xs text-slate-500 tabular-nums" dir="ltr">{{ $inv->issued_at?->timezone($tz)->format('Y-m-d') }}</span></span>
                        <b class="tabular-nums">{{ $f($inv->total) }}</b>
                    </a>
                @endforeach
            </div>
        </section>
    @endif

    <x-slot:actions>
        <button type="button" class="btn btn-ghost border border-slate-200 dark:border-slate-700" data-peek-close onclick='document.getElementById("dlg-{{ $editRole }}") ? openForm("dlg-{{ $editRole }}", {{ json_encode($party->formValues($editRole)) }}, "{{ route('parties.update', $party) }}") : location.assign("{{ route('parties.show', $party) }}")'>{{ __('تعديل البيانات') }}</button>
    </x-slot:actions>
</x-peek>
