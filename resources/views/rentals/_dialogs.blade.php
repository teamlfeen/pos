{{-- نوافذ العقد: التمديد والتسليم والإرجاع — في صفحة العقد وفي نقطة التأجير ($pos = رقم الصندوق، فيعود إليها بعد الحفظ) --}}
@php
    $tz = config('app.display_timezone');
    $lateNow = round(array_sum($late), 2);
    $rentNet = round((float) $c->rent_total - (float) $c->discount, 2);
    $secDue = round((float) $c->security_amount - (float) $c->security_paid, 2);
    $posField = isset($pos) ? '<input type="hidden" name="pos" value="'.(int) $pos.'">' : '';
@endphp
@if (in_array($c->status, ['reserved', 'active'], true))
    <x-form-dialog id="dlg-extend" :label="__('تمديد')" :title="__('تمديد العقد')" :action="route('rentals.extend', $c)" :hint="__('يُفحص توفر القطع للمدة الإضافية، ويُعاد حساب الإيجار من بداية العقد.')">
        {!! $posField !!}
        <div class="sm:col-span-2"><label class="label" for="ex-to">{{ __('موعد الإرجاع الجديد') }}</label>
            <input id="ex-to" name="ends_at" type="datetime-local" class="input" dir="ltr" required min="{{ $c->ends_at->timezone($tz)->format('Y-m-d\TH:i') }}" value="{{ $c->ends_at->copy()->addDay()->timezone($tz)->format('Y-m-d\TH:i') }}"></div>
    </x-form-dialog>
@endif
@php $pending = in_array($c->status, ['reserved', 'active'], true) ? $c->lines->whereNull('handed_at') : collect(); @endphp
@if ($pending->isNotEmpty())
    {{-- التسليم لكل سطر (TAS-3004): المختار يُسلَّم الآن، والباقي يبقى بانتظار التسليم (لاحقًا أو من موقع آخر أو بالتوصيل) --}}
    <x-form-dialog id="dlg-pickup" :label="__('تسليم المعدات')" :title="__('تسليم المعدات')" :action="route('rentals.pickup', $c)" :hint="$secDue > 0 ? __('يُحصَّل التأمين المسترد الآن ويُقيَّد التزامًا يُرد عند الإرجاع.') : __('التأمين محصّل.')">
        {!! $posField !!}
        <fieldset class="sm:col-span-2 space-y-1.5"><legend class="label">{{ __('المعدات المسلَّمة الآن') }}</legend>
            @foreach ($pending as $l)
                <label class="flex items-start gap-2 rounded-xl border border-slate-200 px-3 py-2 text-sm dark:border-slate-700"><input type="checkbox" name="lines[]" value="{{ $l->id }}" checked class="mt-0.5">
                    <span class="min-w-0"><b>{{ $l->label() }} × {{ $l->quantity }}</b><span class="block text-xs text-slate-500">{{ $l->fulfilmentText() }}</span></span></label>
            @endforeach
        </fieldset>
        @php $rentBill = ! $c->rent_invoice_id && ! $c->invoice_id ? app(\App\Services\Rentals::class)->rentDue($c) : null; @endphp
        @if ($rentBill)
            {{-- الفاتورة تصدر عند توقيع الاستلام (طلب حسن #68): الإيجار بالضريبة، ناقص ما دُفع عند العقد --}}
            <div class="sm:col-span-2 space-y-1 rounded-xl bg-slate-50 p-3 text-sm dark:bg-slate-800/60">
                <div class="font-semibold">{{ __('تصدر فاتورة الإيجار الآن') }}</div>
                <div class="flex justify-between"><span>{{ __('الإجمالي') }}</span><span class="tabular-nums">{{ number_format($rentBill['total'], 2) }}</span></div>
                @if ($rentBill['deposit'] > 0)<div class="flex justify-between text-emerald-700 dark:text-emerald-400"><span>{{ __('المدفوع عند العقد') }}</span><span class="tabular-nums">−{{ number_format($rentBill['deposit'], 2) }}</span></div>@endif
                <div class="flex justify-between font-bold"><span>{{ __('يُحصَّل الآن') }}</span><span class="tabular-nums">{{ number_format($rentBill['left'], 2) }}</span></div>
            </div>
        @endif
        @if ($secDue > 0)
            <div class="sm:col-span-2"><label class="label" for="pu-amount">{{ __('التأمين') }}</label><input id="pu-amount" name="amount" type="number" step="0.01" min="{{ $secDue }}" value="{{ number_format($secDue, 2, '.', '') }}" class="input text-lg tabular-nums" dir="ltr" required></div>
        @endif
        @if ($secDue > 0 || ($rentBill['left'] ?? 0) > 0)
            @include('partials.pay-fields', ['prefix' => 'pu', 'branch' => $c->branch_id])
        @endif
        <p class="text-sm sm:col-span-2">{{ __('تأكد من حالة القطع مع العميل، واطبع العقد ليوقّعه.') }}</p>
    </x-form-dialog>
@endif
@if ($c->status === 'active')
    @php $openL = $c->openLines(); $backL = $c->lines->whereNotNull('returned_at'); @endphp
    {{-- الإرجاع كله أو بعضه (TAS-3029): المختار يُرجَع الآن (وبعض كمية السطر)، والباقي يبقى مؤجَّرًا ويُحسب تأخيره حتى إرجاعه --}}
    <x-form-dialog id="dlg-return" :label="__('إرجاع المعدات')" :title="__('إرجاع المعدات')" :action="route('rentals.return', $c)" :hint="__('اختر ما يُرجَع الآن وافحص حالته. التأخير يُحسب لكل سطر حتى تاريخ إرجاعه، ويبقى العقد على الباقي، ويُرد التأمين مع آخر إرجاع.')" wide>
        {!! $posField !!}
        <div class="fd-sec">{{ __('المعدات المُرجَعة الآن') }}</div>
        @if ($backL->isNotEmpty())
            <p class="text-xs text-slate-500 sm:col-span-2">{{ __('أُرجع من قبل: :list', ['list' => $backL->map(fn ($l) => $l->label().' × '.$l->quantity)->join('، ')]) }}</p>
        @endif
        @foreach ($openL as $l)
            <div class="sm:col-span-2 rounded-xl border border-slate-200 p-3 has-[[data-ret]:not(:checked)]:opacity-60 dark:border-slate-800" data-ret-line data-replace="{{ (float) $l->item->replacement_value }}" data-qty="{{ $l->quantity }}" data-late="{{ (float) ($late[$l->id] ?? 0) }}">
                <div class="mb-2 flex flex-wrap items-center justify-between gap-2 text-sm">
                    <label class="flex min-w-0 items-center gap-2"><input type="hidden" name="lines[{{ $l->id }}][return]" value="0"><input type="checkbox" name="lines[{{ $l->id }}][return]" value="1" checked data-ret>
                        <b class="min-w-0">{{ $l->label() }} × {{ $l->quantity }}</b>@if (! $l->handed_at)<span class="badge">{{ __('بانتظار التسليم') }}</span>@endif</label>
                    <span class="flex items-center gap-3">
                        @if (! $l->unit && $l->quantity > 1)<label class="flex items-center gap-1.5 text-xs">{{ __('العدد المُرجَع') }}<input name="lines[{{ $l->id }}][quantity]" type="number" min="1" max="{{ $l->quantity }}" value="{{ $l->quantity }}" class="input !h-8 w-20 !py-0 tabular-nums" dir="ltr" data-retq></label>@endif
                        @if ($late[$l->id] ?? 0)<span class="text-rose-600">{{ __('تأخير') }} <span class="tabular-nums">{{ number_format($late[$l->id], 2) }}</span></span>@endif
                    </span>
                </div>
                <div class="flex flex-wrap items-center gap-2">
                    <div class="flex flex-wrap gap-1.5">@foreach (\App\Models\RentalContractLine::CONDITIONS as $k => $lab)<label class="chip cursor-pointer"><input type="radio" name="lines[{{ $l->id }}][condition]" value="{{ $k }}" class="sr-only" @checked($k === 'ok') data-cond>{{ __($lab) }}</label>@endforeach</div>
                    <input name="lines[{{ $l->id }}][missing_qty]" type="number" min="1" max="{{ $l->quantity }}" value="{{ $l->quantity }}" class="input w-24 tabular-nums" dir="ltr" aria-label="{{ __('العدد الناقص') }}" title="{{ __('العدد الناقص') }}" data-missing hidden disabled>
                    <input name="lines[{{ $l->id }}][damage_fee]" type="number" min="0" step="0.01" class="input w-32 tabular-nums" dir="ltr" aria-label="{{ __('رسوم التلف أو النقص') }}" placeholder="{{ __('الرسوم') }}" data-fee hidden disabled>
                    <input name="lines[{{ $l->id }}][note]" maxlength="255" class="input min-w-40 flex-1" aria-label="{{ __('ملاحظة') }}" placeholder="{{ __('ملاحظة عن الحالة') }}">
                </div>
            </div>
        @endforeach
        <div class="fd-sec">{{ __('التسوية') }}</div>
        <div class="sm:col-span-2 rounded-xl border border-slate-200 p-3 text-sm dark:border-slate-800">
            <dl class="grid grid-cols-[minmax(0,1fr)_auto] gap-y-1 tabular-nums">
                @if ($c->rent_invoice_id)
                    {{-- الإيجار فُوتر مع العقد: هنا ما زاد بالتمديد فقط --}}
                    <dt>{{ __('الإيجار') }}</dt><dd class="text-slate-500">{{ __('مفوتر مع العقد') }}</dd>
                    @php $extra = round($c->lines->sum(fn ($l) => max(0, (float) $l->amount - (float) $l->invoiced)), 2); @endphp
                    @if ($extra > 0)<dt>{{ __('إيجار مدة التمديد') }}</dt><dd>{{ number_format($extra, 2) }}</dd>@endif
                @else
                    <dt>{{ __('الإيجار بعد الخصم + التوصيل') }}</dt><dd>{{ number_format($rentNet + (float) $c->delivery_fee, 2) }}</dd>
                @endif
                <dt>{{ __('رسوم التأخير') }}</dt><dd id="ret-late">{{ number_format($lateNow, 2) }}</dd>
                <dt>{{ __('رسوم التلف والنقص') }}</dt><dd id="ret-fees">0.00</dd>
                @if (! $c->rent_invoice_id && (float) $c->down_payment > 0)<dt>{{ __('المدفوع عند العقد') }}</dt><dd>−{{ number_format((float) $c->down_payment, 2) }}</dd>@endif
                <dt>{{ __('التأمين لدينا') }}</dt><dd>{{ number_format($c->securityHeld(), 2) }}</dd>
            </dl>
            <p class="mt-2 text-xs text-slate-500">{{ __('المبالغ قبل الضريبة إن كانت الأسعار بلا ضريبة؛ الفاتورة تحسبها.') }}</p>
        </div>
        <label class="flex items-center gap-2 text-sm sm:col-span-2"><input type="checkbox" name="use_security" value="1" checked> {{ __('اخصم المستحق من التأمين أولًا، ويُرد الباقي مع آخر إرجاع') }}</label>
        <div><label class="label" for="ret-amount">{{ __('يدفع العميل الآن (إن زاد المستحق)') }}</label><input id="ret-amount" name="amount" type="number" step="0.01" min="0" value="0" class="input tabular-nums" dir="ltr"></div>
        <div><label class="label" for="ret-refund">{{ __('رد التأمين المتبقي') }}</label><select id="ret-refund" name="refund_method" class="input"><option value="cash">{{ __('نقد') }}</option><option value="transfer">{{ __('تحويل') }}</option></select></div>
        @include('partials.pay-fields', ['prefix' => 'ret', 'branch' => $c->branch_id])
        <div class="sm:col-span-2"><label class="label" for="ret-notes">{{ __('ملاحظات الإرجاع') }}</label><textarea id="ret-notes" name="return_notes" rows="2" class="input" maxlength="2000"></textarea></div>
    </x-form-dialog>
    <script>
        (() => {
            const dlg = document.getElementById('dlg-return'), money = (n) => (Math.round(n * 100) / 100).toLocaleString('en-US', {minimumFractionDigits: 2});
            const sync = () => {
                let fees = 0;
                let late = 0;
                dlg.querySelectorAll('[data-ret-line]').forEach((row) => {
                    const on = row.querySelector('[data-ret]').checked, q = row.querySelector('[data-retq]');
                    row.querySelectorAll('[data-cond], [data-retq], [data-missing], [data-fee], input[name$="[note]"]').forEach((x) => x.disabled = !on);
                    if (!on) return;
                    late += +row.dataset.late * (q ? (+q.value || 0) / +row.dataset.qty : 1);
                    const cond = row.querySelector('[data-cond]:checked')?.value || 'ok', miss = row.querySelector('[data-missing]'), fee = row.querySelector('[data-fee]');
                    miss.hidden = miss.disabled = cond !== 'missing'; fee.hidden = fee.disabled = cond === 'ok';
                    if (cond === 'missing' && !fee.dataset.touched) fee.value = (+row.dataset.replace * (+miss.value || 1)).toFixed(2);
                    if (cond === 'ok') { fee.value = ''; delete fee.dataset.touched; }
                    fees += cond === 'ok' ? 0 : +fee.value || 0;
                });
                document.getElementById('ret-fees').textContent = money(fees);
                document.getElementById('ret-late').textContent = money(late);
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
