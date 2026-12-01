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
        @if ($c->status === 'reserved')
            <button type="button" class="btn btn-primary" onclick="rentDialog('dlg-pickup', @js(__('تسليم المعدات')))">{{ __('تسليم المعدات') }}</button>
        @elseif ($c->status === 'active')
            <button type="button" class="btn btn-primary" onclick="rentDialog('dlg-return', @js(__('إرجاع المعدات')))">{{ __('إرجاع المعدات') }}</button>
        @endif
    </x-slot:actions>

    <div class="card mb-4 !p-0 overflow-hidden">
        <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-200 px-5 py-4 dark:border-slate-800">
            <div class="min-w-0">
                <div class="flex flex-wrap items-center gap-2"><span class="badge {{ $c->badgeClass() }}">{{ __($st[$state]) }}</span>
                    @if ($state === 'overdue')<span class="text-sm font-semibold text-rose-600">{{ __('متأخر :time', ['time' => $c->ends_at->diffForHumans(now(), ['syntax' => \Carbon\CarbonInterface::DIFF_ABSOLUTE, 'parts' => 2])]) }}</span>@endif</div>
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
                                <td>{{ $l->item->displayName() }}@if ($l->unit)<div class="text-xs text-slate-500" dir="ltr">{{ $l->unit->serial }}</div>@endif</td>
                                <td class="tabular-nums">{{ $l->quantity }}</td>
                                <td class="text-sm">{{ $l->periodText() }}<div class="text-xs text-slate-500">{{ $l->period === 'auto' ? __('أوفر سعر') : __('بسعر :period', ['period' => __(\App\Models\RentalItem::PERIODS[$l->period])]) }} · {{ number_format((float) $l->unit_rent, 2) }} / {{ __('قطعة') }}</div></td>
                                <td class="text-end tabular-nums">{{ number_format((float) $l->amount, 2) }}</td>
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
                    <dt class="text-slate-500">{{ __('من') }}</dt><dd dir="ltr" class="text-end">{{ $dt($c->starts_at) }}</dd>
                    <dt class="text-slate-500">{{ __('إلى') }}</dt><dd dir="ltr" @class(['text-end', 'font-semibold text-rose-600' => $state === 'overdue'])>{{ $dt($c->ends_at) }}</dd>
                    <dt class="text-slate-500">{{ __('التسليم') }}</dt><dd>{{ __(\App\Models\RentalContract::FULFILMENT[$c->fulfilment]) }}@if ($c->delivery_address)<div class="whitespace-pre-line text-slate-500">{{ $c->delivery_address }}</div>@endif</dd>
                </dl>
            </div>
            <div class="card text-sm">
                <h2 class="mb-3 font-bold">{{ __('المبالغ') }}</h2>
                <dl class="grid grid-cols-[minmax(0,1fr)_auto] gap-y-1.5 tabular-nums">
                    <dt>{{ __('الإيجار') }}</dt><dd>{{ number_format((float) $c->rent_total, 2) }}</dd>
                    @if ((float) $c->discount > 0)<dt>{{ __('الخصم') }}</dt><dd>−{{ number_format((float) $c->discount, 2) }}</dd>@endif
                    @if ((float) $c->delivery_fee > 0)<dt>{{ __('التوصيل') }}</dt><dd>{{ number_format((float) $c->delivery_fee, 2) }}</dd>@endif
                    @if ($c->status === 'returned')
                        @if ((float) $c->late_fee > 0)<dt>{{ __('رسوم التأخير') }}</dt><dd>{{ number_format((float) $c->late_fee, 2) }}</dd>@endif
                        @if ((float) $c->damage_fee > 0)<dt>{{ __('رسوم التلف والنقص') }}</dt><dd>{{ number_format((float) $c->damage_fee, 2) }}</dd>@endif
                    @elseif ($lateNow > 0)
                        <dt class="text-rose-600">{{ __('تأخير حتى الآن') }}</dt><dd class="text-rose-600">{{ number_format($lateNow, 2) }}</dd>
                    @endif
                    <dt class="col-span-2 my-1 border-t border-slate-200 dark:border-slate-800"></dt>
                    <dt>{{ __('العربون المدفوع') }}</dt><dd>{{ number_format((float) $c->down_payment, 2) }}</dd>
                    <dt>{{ __('التأمين المطلوب') }}</dt><dd>{{ number_format((float) $c->security_amount, 2) }}</dd>
                    <dt>{{ __('التأمين المحصّل') }}</dt><dd>{{ number_format((float) $c->security_paid, 2) }}</dd>
                    @if ((float) $c->security_applied > 0)<dt>{{ __('خُصم من التأمين') }}</dt><dd>{{ number_format((float) $c->security_applied, 2) }}</dd>@endif
                    @if ((float) $c->security_refunded > 0)<dt>{{ __('رُدّ للعميل') }}</dt><dd>{{ number_format((float) $c->security_refunded, 2) }}</dd>@endif
                    <dt class="font-semibold">{{ __('التأمين لدينا') }}</dt><dd class="font-semibold">{{ number_format($c->securityHeld(), 2) }}</dd>
                </dl>
                {{-- الضغط يطبع في نافذة الصفحة نفسها، و«فتح» ينقل إلى المستند --}}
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

    @if (in_array($c->status, ['reserved', 'active'], true))
        <x-form-dialog id="dlg-extend" :label="__('تمديد')" :action="route('rentals.extend', $c)" :hint="__('يُفحص توفر القطع للمدة الإضافية، ويُعاد حساب الإيجار من بداية العقد.')">
            <div class="sm:col-span-2"><label class="label" for="ex-to">{{ __('موعد الإرجاع الجديد') }}</label>
                <input id="ex-to" name="ends_at" type="datetime-local" class="input" dir="ltr" required min="{{ $c->ends_at->timezone($tz)->format('Y-m-d\TH:i') }}" value="{{ $c->ends_at->copy()->addDay()->timezone($tz)->format('Y-m-d\TH:i') }}"></div>
        </x-form-dialog>
    @endif
    @if ($c->status === 'reserved')
        <x-form-dialog id="dlg-pickup" :label="__('تسليم المعدات')" :action="route('rentals.pickup', $c)" :hint="$secDue > 0 ? __('يُحصَّل التأمين المسترد الآن ويُقيَّد التزامًا يُرد عند الإرجاع.') : __('التأمين محصّل.')">
            @if ($secDue > 0)
                <div class="sm:col-span-2"><label class="label" for="pu-amount">{{ __('التأمين') }}</label><input id="pu-amount" name="amount" type="number" step="0.01" min="{{ $secDue }}" value="{{ number_format($secDue, 2, '.', '') }}" class="input text-lg tabular-nums" dir="ltr" required></div>
                @include('partials.pay-fields', ['prefix' => 'pu'])
            @endif
            <p class="text-sm sm:col-span-2">{{ __('تأكد من حالة القطع مع العميل، واطبع العقد ليوقّعه.') }}</p>
        </x-form-dialog>
    @endif
    @if ($c->status === 'active')
        <x-form-dialog id="dlg-return" :label="__('إرجاع المعدات')" :action="route('rentals.return', $c)" :hint="__('افحص كل قطعة. التأخير يُحسب تلقائيًا، وتصدر الفاتورة ويُخصم منها العربون والتأمين، ويُرد الباقي.')" wide>
            <div class="fd-sec">{{ __('فحص الحالة') }}</div>
            @foreach ($c->lines as $l)
                <div class="sm:col-span-2 rounded-xl border border-slate-200 p-3 dark:border-slate-800" data-ret-line data-replace="{{ (float) $l->item->replacement_value }}" data-qty="{{ $l->quantity }}">
                    <div class="mb-2 flex flex-wrap justify-between gap-2 text-sm"><b>{{ $l->label() }} × {{ $l->quantity }}</b>@if ($late[$l->id] ?? 0)<span class="text-rose-600">{{ __('تأخير') }} <span class="tabular-nums">{{ number_format($late[$l->id], 2) }}</span></span>@endif</div>
                    <div class="grid gap-2 sm:grid-cols-[auto_6rem_8rem_minmax(0,1fr)]">
                        <div class="flex flex-wrap gap-1.5">@foreach (\App\Models\RentalContractLine::CONDITIONS as $k => $lab)<label class="chip cursor-pointer"><input type="radio" name="lines[{{ $l->id }}][condition]" value="{{ $k }}" class="sr-only" @checked($k === 'ok') data-cond>{{ __($lab) }}</label>@endforeach</div>
                        <input name="lines[{{ $l->id }}][missing_qty]" type="number" min="1" max="{{ $l->quantity }}" value="{{ $l->quantity }}" class="input tabular-nums" dir="ltr" aria-label="{{ __('العدد الناقص') }}" title="{{ __('العدد الناقص') }}" data-missing hidden disabled>
                        <input name="lines[{{ $l->id }}][damage_fee]" type="number" min="0" step="0.01" class="input tabular-nums" dir="ltr" aria-label="{{ __('رسوم التلف أو النقص') }}" placeholder="{{ __('الرسوم') }}" data-fee hidden disabled>
                        <input name="lines[{{ $l->id }}][note]" maxlength="255" class="input" aria-label="{{ __('ملاحظة') }}" placeholder="{{ __('ملاحظة عن الحالة') }}">
                    </div>
                </div>
            @endforeach
            <div class="fd-sec">{{ __('التسوية') }}</div>
            <div class="sm:col-span-2 rounded-xl border border-slate-200 p-3 text-sm dark:border-slate-800">
                <dl class="grid grid-cols-[minmax(0,1fr)_auto] gap-y-1 tabular-nums">
                    <dt>{{ __('الإيجار بعد الخصم + التوصيل') }}</dt><dd>{{ number_format($rentNet + (float) $c->delivery_fee, 2) }}</dd>
                    <dt>{{ __('رسوم التأخير') }}</dt><dd>{{ number_format($lateNow, 2) }}</dd>
                    <dt>{{ __('رسوم التلف والنقص') }}</dt><dd id="ret-fees">0.00</dd>
                    <dt>{{ __('العربون المدفوع') }}</dt><dd>−{{ number_format((float) $c->down_payment, 2) }}</dd>
                    <dt>{{ __('التأمين لدينا') }}</dt><dd>{{ number_format($c->securityHeld(), 2) }}</dd>
                </dl>
                <p class="mt-2 text-xs text-slate-500">{{ __('المبالغ قبل الضريبة إن كانت الأسعار بلا ضريبة؛ الفاتورة تحسبها.') }}</p>
            </div>
            <label class="flex items-center gap-2 text-sm sm:col-span-2"><input type="checkbox" name="use_security" value="1" checked> {{ __('اخصم المستحق من التأمين أولًا ورُد الباقي') }}</label>
            <div><label class="label" for="ret-amount">{{ __('يدفع العميل الآن (إن زاد المستحق)') }}</label><input id="ret-amount" name="amount" type="number" step="0.01" min="0" value="0" class="input tabular-nums" dir="ltr"></div>
            <div><label class="label" for="ret-refund">{{ __('رد التأمين المتبقي') }}</label><select id="ret-refund" name="refund_method" class="input"><option value="cash">{{ __('نقد') }}</option><option value="transfer">{{ __('تحويل') }}</option></select></div>
            @include('partials.pay-fields', ['prefix' => 'ret'])
            <div class="sm:col-span-2"><label class="label" for="ret-notes">{{ __('ملاحظات الإرجاع') }}</label><textarea id="ret-notes" name="return_notes" rows="2" class="input" maxlength="2000"></textarea></div>
        </x-form-dialog>
        <script>
            (() => {
                const dlg = document.getElementById('dlg-return'), money = (n) => (Math.round(n * 100) / 100).toLocaleString('en-US', {minimumFractionDigits: 2});
                const sync = () => {
                    let fees = 0;
                    dlg.querySelectorAll('[data-ret-line]').forEach((row) => {
                        const cond = row.querySelector('[data-cond]:checked')?.value || 'ok', miss = row.querySelector('[data-missing]'), fee = row.querySelector('[data-fee]');
                        miss.hidden = miss.disabled = cond !== 'missing'; fee.hidden = fee.disabled = cond === 'ok';
                        if (cond === 'missing' && !fee.dataset.touched) fee.value = (+row.dataset.replace * (+miss.value || 1)).toFixed(2);
                        if (cond === 'ok') { fee.value = ''; delete fee.dataset.touched; }
                        fees += cond === 'ok' ? 0 : +fee.value || 0;
                    });
                    document.getElementById('ret-fees').textContent = money(fees);
                };
                dlg.addEventListener('input', (e) => { if (e.target.matches('[data-fee]')) e.target.dataset.touched = 1; sync(); });
                dlg.addEventListener('change', sync);
                dlg.querySelector('form').addEventListener('reset', () => setTimeout(sync));
                sync();
            })();
        </script>
    @endif
    <script>
        function rentDialog(id, title) { openForm(id); document.querySelector('#' + id + ' [data-title]').textContent = title; }
    </script>
</x-layouts.app>
