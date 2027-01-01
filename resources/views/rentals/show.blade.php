{{-- عقد إيجار: الحالة ومراحلها، والعميل والمدة والتسليم، والمعدات، والمبالغ والتأمين، والتمديدات، والإجراءات حسب الحالة --}}
@php
    $st = \App\Models\RentalContract::STATUSES;
    $tz = config('app.display_timezone');
    $state = $c->state();
    $steps = ['reserved' => __('محجوز'), 'active' => __('مؤجَّر'), 'returned' => __('مُرجَع')];
    $order = array_keys($steps);
    $cur = array_search($c->status, $order, true);
    $lateNow = round(array_sum($late), 2);
    $rentNet = round((float) $c->rent_total - (float) $c->discount, 2);
    $secDue = round((float) $c->security_amount - (float) $c->security_paid, 2);
    $dt = fn ($d) => $d?->timezone($tz)->format('Y-m-d H:i');
@endphp
<x-layouts.app :title="__('عقد إيجار :number', ['number' => $c->number])">
    <x-slot:actions>
        <a href="{{ route('rentals.print', $c) }}" target="_blank" class="btn btn-ghost">{{ __('طباعة العقد') }}</a>
        @if (in_array($c->status, ['reserved', 'active'], true))
            <button type="button" class="btn btn-ghost" onclick="rentDialog('dlg-extend', @js(__('تمديد العقد')))">{{ __('تمديد') }}</button>
        @endif
        @if (in_array($c->status, ['reserved', 'active'], true) && $c->pendingLines()->isNotEmpty())
            <button type="button" @class(['btn', 'btn-primary' => $c->status === 'reserved', 'btn-ghost' => $c->status !== 'reserved']) onclick="rentDialog('dlg-pickup', @js(__('تسليم المعدات')))">{{ $c->status === 'active' ? __('تسليم الباقي') : __('تسليم المعدات') }}</button>
        @endif
        @if ($c->status === 'active')
            <button type="button" class="btn btn-primary" onclick="rentDialog('dlg-return', @js(__('إرجاع المعدات')))">{{ __('إرجاع المعدات') }}</button>
        @endif
    </x-slot:actions>

    <div class="card mb-4 !p-0 overflow-hidden">
        <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-200 px-5 py-4 dark:border-slate-800">
            <div class="min-w-0">
                <div class="flex flex-wrap items-center gap-2"><span class="badge {{ $c->badgeClass() }}">{{ __($st[$state]) }}</span>
                    @if ($state === 'overdue')<span class="text-sm font-semibold text-rose-600">{{ __('متأخر :time', ['time' => $c->ends_at->diffForHumans(now(), ['syntax' => \Carbon\CarbonInterface::DIFF_ABSOLUTE, 'parts' => 2, 'join' => [' '.__('و'), ' '.__('و')]])]) }}</span>@endif</div>
                <div class="mt-1 text-sm text-slate-500">{{ __('أنشأه :user في :date · :branch', ['user' => $c->user?->name ?? '—', 'date' => $dt($c->created_at), 'branch' => $c->branch->name]) }}</div>
            </div>
            <div class="text-end">
                <div class="text-xs text-slate-500">{{ __('الإيجار') }}</div>
                <div class="text-2xl font-bold tabular-nums">{{ number_format($rentNet, 2) }} <x-sar class="text-[0.6em] opacity-70" /></div>
            </div>
        </div>
        @if ($c->status !== 'cancelled')
            <ol class="grid grid-cols-3 text-center text-xs">
                @foreach ($steps as $k => $l)
                    @php $i = array_search($k, $order, true); @endphp
                    <li @class(['border-t-4 px-2 py-2', 'border-slate-900 font-semibold dark:border-white' => $i <= $cur, 'border-slate-200 text-slate-400 dark:border-slate-800' => $i > $cur])>{{ $l }}
                        <div class="font-normal text-slate-500" dir="ltr">{{ $k === 'reserved' ? $dt($c->created_at) : ($k === 'active' ? ($dt($c->picked_up_at) ?? '') : ($dt($c->returned_at) ?? '')) }}</div></li>
                @endforeach
            </ol>
        @endif
    </div>

    <div class="grid gap-4 lg:grid-cols-3">
        <div class="space-y-4 lg:col-span-2">
            <div class="card">
                <h2 class="mb-3 font-bold">{{ __('المعدات') }}</h2>
                <div class="overflow-x-auto">
                    <table class="table" data-cols="off">
                        <thead><tr><th>{{ __('المعدة') }}</th><th>{{ __('الكمية') }}</th><th>{{ __('التسعير') }}</th><th class="text-end">{{ __('الإيجار') }}</th><th class="text-end">{{ __('التأمين') }}</th>@if ($c->status === 'returned')<th>{{ __('عند الإرجاع') }}</th>@endif</tr></thead>
                        <tbody>
                        @foreach ($c->lines as $l)
                            <tr>
                                <td>{{ $l->item->displayName() }}@if ($l->unit)<div class="text-xs text-slate-500" dir="ltr">{{ $l->unit->serial }}</div>@endif
                                    @if ($c->status !== 'returned' && $c->status !== 'cancelled')<div class="mt-0.5 text-xs text-slate-500">{{ $l->fulfilmentText() }} · @if ($l->returned_at)<span class="font-semibold">{{ __('أُرجعت :time', ['time' => $dt($l->returned_at)]) }}</span>@elseif ($l->handed_at)<span class="text-emerald-700 dark:text-emerald-400">{{ __('سُلّمت :time', ['time' => $dt($l->handed_at)]) }}</span>@else<span class="font-semibold">{{ __('بانتظار التسليم') }}</span>@endif</div>@endif</td>
                                <td class="tabular-nums">{{ $l->quantity }}</td>
                                <td class="text-sm">{{ $l->periodText() }}<div class="text-xs text-slate-500">{{ $l->period === 'auto' ? __('أوفر سعر') : __('بسعر :period', ['period' => $l->item->pricing()[$l->period]['label'] ?? __(\App\Models\RentalItem::PERIODS[$l->period] ?? $l->period)]) }} · {{ number_format((float) $l->unit_rent, 2) }} / {{ __('قطعة') }}</div></td>
                                <td class="text-end tabular-nums">{{ number_format((float) $l->amount, 2) }}@if ((float) $l->discount > 0)<div class="text-xs text-emerald-700 dark:text-emerald-400">{{ __('خصم') }} −{{ number_format((float) $l->discount, 2) }}</div>@endif</td>
                                <td class="text-end tabular-nums">{{ number_format((float) $l->deposit, 2) }}</td>
                                @if ($c->status === 'returned')
                                    <td class="text-sm"><span @class(['badge', 'badge-good' => $l->condition === 'ok', 'badge-bad' => $l->condition !== 'ok'])>{{ __(\App\Models\RentalContractLine::CONDITIONS[$l->condition] ?? '—') }}@if ($l->missing_qty) ({{ $l->missing_qty }})@endif</span>
                                        @if ((float) $l->damage_fee > 0)<div class="text-xs">{{ __('رسوم') }} <span class="tabular-nums">{{ number_format((float) $l->damage_fee, 2) }}</span></div>@endif
                                        @if ((float) $l->late_fee > 0)<div class="text-xs">{{ __('تأخير') }} <span class="tabular-nums">{{ number_format((float) $l->late_fee, 2) }}</span></div>@endif
                                        @if ($l->condition_note)<div class="text-xs text-slate-500">{{ $l->condition_note }}</div>@endif</td>
                                @endif
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
            @if ($c->extensions)
                <div class="card">
                    <h2 class="mb-3 font-bold">{{ __('التمديدات') }}</h2>
                    <ul class="space-y-1 text-sm">
                        @foreach ($c->extensions as $e)
                            <li>{{ __('من :from إلى :to', ['from' => \Illuminate\Support\Carbon::parse($e['from'])->timezone($tz)->format('Y-m-d H:i'), 'to' => \Illuminate\Support\Carbon::parse($e['to'])->timezone($tz)->format('Y-m-d H:i')]) }}
                                <span class="text-slate-500">· +{{ number_format((float) $e['added'], 2) }} · {{ $e['by'] }}</span></li>
                        @endforeach
                    </ul>
                </div>
            @endif
            @if ($c->notes || $c->return_notes)
                <div class="card space-y-2 text-sm">
                    @if ($c->notes)<div><b>{{ __('ملاحظات') }}:</b> <span class="whitespace-pre-line">{{ $c->notes }}</span></div>@endif
                    @if ($c->return_notes)<div><b>{{ __('ملاحظات الإرجاع') }}:</b> <span class="whitespace-pre-line">{{ $c->return_notes }}</span></div>@endif
                </div>
            @endif
        </div>

        <div class="space-y-4">
            <div class="card text-sm">
                <h2 class="mb-3 font-bold">{{ __('العميل والمدة') }}</h2>
                <dl class="grid grid-cols-[auto_minmax(0,1fr)] gap-x-3 gap-y-2">
                    <dt class="text-slate-500">{{ __('العميل') }}</dt><dd>{{ $c->party->name }}@if ($c->party->phone) · <span dir="ltr">{{ $c->party->phone }}</span>@endif</dd>
                    @foreach ((array) $c->identity as $row)
                        <dt class="text-slate-500">{{ \App\Services\RentalIdentity::snapLabel($row) }}</dt><dd @if (in_array($row['key'], ['national_id', 'id_version', 'id_expiry', 'birth_date', 'license'], true)) dir="ltr" class="text-end" @endif>{{ \App\Services\RentalIdentity::snapValue($row) }}</dd>
                    @endforeach
                    <dt class="text-slate-500">{{ __('من') }}</dt><dd dir="ltr" class="text-end">{{ $dt($c->starts_at) }}</dd>
                    <dt class="text-slate-500">{{ __('إلى') }}</dt><dd dir="ltr" @class(['text-end', 'font-semibold text-rose-600' => $state === 'overdue'])>{{ $dt($c->ends_at) }}</dd>
                    <dt class="text-slate-500">{{ __('التسليم') }}</dt><dd>{{ $c->lines->map(fn ($l) => $l->fulfilmentKey())->unique()->count() > 1 ? __('لكل معدة طريقة استلامها') : __(\App\Models\RentalContract::FULFILMENT[$c->fulfilment]) }}@if ($c->delivery_address)<div class="whitespace-pre-line text-slate-500">{{ $c->delivery_address }}</div>@endif</dd>
                </dl>
            </div>
            <div class="card text-sm">
                <h2 class="mb-3 font-bold">{{ __('المبالغ') }}</h2>
                <dl class="grid grid-cols-[minmax(0,1fr)_auto] gap-y-1.5 tabular-nums">
                    <dt>{{ __('الإيجار') }}</dt><dd>{{ number_format((float) $c->rent_total, 2) }}</dd>
                    @if ((float) $c->discount > 0)<dt>{{ __('الخصم') }}</dt><dd>−{{ number_format((float) $c->discount, 2) }}</dd>@endif
                    @if ((float) $c->delivery_fee > 0)<dt>{{ __('التوصيل') }}</dt><dd>{{ number_format((float) $c->delivery_fee, 2) }}</dd>@endif
                    @if ((float) $c->setup_fee > 0)<dt title="{{ collect($c->services)->map(fn ($x) => \App\Services\Rentals::serviceName($x))->join('، ') }}">{{ __('خدمات التجهيز') }}</dt><dd>{{ number_format((float) $c->setup_fee, 2) }}</dd>@endif
                    @if ($c->status === 'returned' || (float) $c->late_fee > 0 || (float) $c->damage_fee > 0)
                        @if ((float) $c->late_fee > 0)<dt>{{ __('رسوم التأخير') }}</dt><dd>{{ number_format((float) $c->late_fee, 2) }}</dd>@endif
                        @if ((float) $c->damage_fee > 0)<dt>{{ __('رسوم التلف والنقص') }}</dt><dd>{{ number_format((float) $c->damage_fee, 2) }}</dd>@endif
                    @endif
                    @if ($c->status !== 'returned' && $lateNow > 0)
                        <dt class="text-rose-600">{{ __('تأخير حتى الآن') }}</dt><dd class="text-rose-600">{{ number_format($lateNow, 2) }}</dd>
                    @endif
                    <dt class="col-span-2 my-1 border-t border-slate-200 dark:border-slate-800"></dt>
                    {{-- طلب حسن #117: المدفوع فعلًا على العقد (العربون والتأمين وما دُفع من الفواتير) --}}
                    <dt class="font-semibold">{{ __('المبلغ المدفوع') }}</dt><dd class="font-semibold">{{ number_format($c->paidTotal(), 2) }}</dd>
                    @if ((float) $c->down_payment > 0)<dt class="text-slate-500">{{ __('منه عربون يُخصم من الفاتورة') }}</dt><dd class="text-slate-500">{{ number_format((float) $c->down_payment, 2) }}</dd>@endif
                    <dt>{{ __('التأمين المطلوب') }}</dt><dd>{{ number_format((float) $c->security_amount, 2) }}</dd>
                    <dt>{{ __('التأمين المحصّل') }}</dt><dd>{{ number_format((float) $c->security_paid, 2) }}</dd>
                    @if ((float) $c->security_applied > 0)<dt>{{ __('خُصم من التأمين') }}</dt><dd>{{ number_format((float) $c->security_applied, 2) }}</dd>@endif
                    @if ((float) $c->security_refunded > 0)<dt>{{ __('رُدّ للعميل') }}</dt><dd>{{ number_format((float) $c->security_refunded, 2) }}</dd>@endif
                    <dt class="font-semibold">{{ __('التأمين لدينا') }}</dt><dd class="font-semibold">{{ number_format($c->securityHeld(), 2) }}</dd>
                </dl>
                {{-- الضغط يطبع في نافذة الصفحة نفسها، و«فتح» ينقل إلى المستند. فاتورة الإيجار (TAS-3004) صدرت مع العقد، وفاتورة الإرجاع للرسوم --}}
                @if ($c->rentInvoice)
                    <div class="mt-3 flex gap-2"><a href="{{ route('invoices.print', $c->rentInvoice) }}" target="_blank" class="btn btn-ghost min-w-0 flex-1"><span class="truncate">{{ __('فاتورة الإيجار :number', ['number' => $c->rentInvoice->number]) }}</span></a>
                        <a href="{{ route('invoices.show', $c->rentInvoice) }}" class="btn btn-ghost shrink-0">{{ __('فتح') }}</a></div>
                @endif
                @if ($c->invoice)
                    <div class="mt-3 flex gap-2"><a href="{{ route('invoices.print', $c->invoice) }}" target="_blank" class="btn btn-ghost min-w-0 flex-1" title="{{ __('طباعة') }}"><svg class="size-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M6 9V3h12v6M6 18H4a1 1 0 01-1-1v-6a1 1 0 011-1h16a1 1 0 011 1v6a1 1 0 01-1 1h-2M6 14h12v7H6z"/></svg> <span class="truncate">{{ __('الفاتورة :number', ['number' => $c->invoice->number]) }}</span></a>
                        <a href="{{ route('invoices.show', $c->invoice) }}" class="btn btn-ghost shrink-0">{{ __('فتح') }}</a></div>
                @endif
                @if ($c->deposit)
                    <div class="mt-2 flex items-center justify-center gap-3 text-xs text-slate-500"><a href="{{ route('deposits.voucher', $c->deposit) }}" target="_blank" class="hover:underline">🖨 {{ __('سند العربون :number', ['number' => $c->deposit->number]) }}</a>
                        <a href="{{ route('deposits.index', ['q' => $c->deposit->number]) }}" class="underline">{{ __('فتح') }}</a></div>
                @endif
            </div>
            @if ($c->status === 'reserved')
                <form method="POST" action="{{ route('rentals.cancel', $c) }}" onsubmit="return confirm(@js(__('إلغاء الحجز؟')))">@csrf<button class="btn btn-ghost w-full text-rose-600">{{ __('إلغاء الحجز') }}</button></form>
            @endif
        </div>
    </div>

    @include('rentals._dialogs')
</x-layouts.app>
