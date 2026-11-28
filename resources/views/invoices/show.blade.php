@php use App\Support\InvoiceView as V; $methods = \App\Models\CashMovement::METHODS + ['credit' => 'آجل', 'deposit' => 'من العربون', 'points' => 'نقاط الولاء', 'gift_card' => 'بطاقة هدية']; $isSale = $invoice->kind === 'sale'; $view = V::data($invoice); $taxFree = $view['taxFree']; $positive = in_array($invoice->kind, ['sale', 'prepayment'], true); $deposit = $invoice->isPrepayment() ? \App\Models\CustomerDeposit::find($invoice->meta['customer_deposit_id'] ?? 0) : null; @endphp
@php $canReturn = $isSale && auth()->user()->can('return'); $dlgClass = 'm-auto w-full max-w-lg rounded-2xl border border-slate-200 bg-white p-0 text-slate-800 shadow-2xl backdrop:bg-black/50 backdrop:backdrop-blur-sm dark:border-slate-800 dark:bg-slate-900 dark:text-slate-100'; @endphp
<x-layouts.app :title="__($view['title']).' '.$invoice->number">
    <x-slot:actions>
        <a href="{{ route('invoices.index') }}" class="btn btn-ghost">→ {{ __('الفواتير') }}</a>
        @if ($canReturn)<button type="button" class="btn btn-ghost" onclick="document.getElementById('dlg-return').showModal()">{{ __('مرتجع (إشعار دائن)') }}</button>@endif
        <a href="{{ route('invoices.print', [$invoice, 'format' => 'thermal', 'width' => 80]) }}" target="_blank" class="btn btn-primary">{{ __('طباعة') }}</a>
    </x-slot:actions>
    <div class="grid gap-6 xl:grid-cols-3">
        <div class="min-w-0 space-y-4 xl:col-span-2">
            <div class="card">
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <div class="text-sm text-slate-500">{{ __($view['title']) }}</div>
                        <div class="text-2xl font-bold" dir="ltr">{{ $invoice->number }}</div>
                        <div class="mt-1 text-sm text-slate-500">{{ $invoice->issued_at->timezone(config('app.display_timezone'))->format('Y-m-d H:i') }}@if ($invoice->due_date && (float) $invoice->total - (float) $invoice->paid > 0.004) · {{ __('يستحق') }} <span dir="ltr">{{ $invoice->due_date->format('Y-m-d') }}</span>@endif · {{ $invoice->branch->name }} · {{ $invoice->cashRegister?->name }} · {{ $invoice->user->name }}@if ($invoice->discount_approved_by) · <span title="{{ __('الخصم فوق حد الكاشير') }}">🔑 {{ __('خصم بموافقة :name', ['name' => $invoice->discountApprover?->name]) }}</span>@endif</div>
                        @if ($invoice->notes)<div class="mt-2 whitespace-pre-line rounded-lg border border-slate-200 px-3 py-2 text-sm dark:border-slate-700"><span class="text-slate-500">{{ __('ملاحظة:') }}</span> {{ $invoice->notes }}</div>@endif
                        @if ($invoice->offline_at)<div class="mt-1"><span class="badge whitespace-nowrap" title="{{ __('بِيعت والجهاز غير متصل، وصدر رقمها عند المزامنة') }}">{{ __('بدون اتصال') }} · {{ __('تزامنت') }} <bdi dir="ltr">{{ $invoice->created_at->timezone(config('app.display_timezone'))->format('Y-m-d H:i') }}</bdi></span></div>@endif
                        @if ($deposit)<div class="mt-1 text-sm">{{ __('العربون') }} <a class="text-brand-600" dir="ltr" href="{{ route('deposits.voucher', $deposit) }}">{{ $deposit->number }}</a> · {{ __('المتبقي') }} {{ V::money($deposit->remaining()) }}</div>@endif
                        @if ($invoice->originalInvoice)<div class="mt-1 text-sm">{{ __($view['originalLabel']) }} <a class="text-brand-600" dir="ltr" href="{{ route('invoices.show', $invoice->originalInvoice) }}">{{ $invoice->originalInvoice->number }}</a></div>@endif
                    </div>
                    <div class="text-end">
                        <div class="text-sm text-slate-500">{{ __('الإجمالي') }}</div>
                        <div @class(['text-3xl font-bold tabular-nums', 'text-rose-600' => ! $positive])>{{ V::money($invoice->total) }}</div>
                        @unless ($taxFree)<div class="text-sm text-slate-500">{{ __('ضريبة') }} {{ V::money($invoice->vat) }}</div>@endunless
                    </div>
                </div>
                <div class="mt-4 text-sm">{{ __('العميل:') }} <b>{{ $invoice->buyer_name ?? __('عميل نقدي') }}</b> @if ($invoice->buyer_vat_number)<span class="text-slate-500">· {{ __('ض') }} {{ $invoice->buyer_vat_number }}</span>@endif</div>
            </div>

            <div class="card min-w-0 !pt-2" data-tabs="invoice">
                <div class="tabs mb-4" role="tablist" aria-label="{{ __('أقسام الفاتورة') }}">
                    <button type="button" role="tab" class="tab" data-tab="items">{{ __('الأصناف') }} <span class="tab-count">{{ $invoice->items->count() }}</span></button>
                    <button type="button" role="tab" class="tab" data-tab="payments">{{ __('الدفعات') }} <span class="tab-count">{{ $invoice->payments->count() }}</span></button>
                    @if ($view['prepaid']->isNotEmpty())<button type="button" role="tab" class="tab" data-tab="prepaid">{{ __('الدفعات المقدمة') }} <span class="tab-count">{{ $view['prepaid']->count() }}</span></button>@endif
                    @if ($creditNotes->isNotEmpty())<button type="button" role="tab" class="tab" data-tab="returns">{{ __('المرتجعات') }} <span class="tab-count">{{ $creditNotes->count() }}</span></button>@endif
                    <button type="button" role="tab" class="tab" data-tab="zatca">{{ __('الفوترة الإلكترونية') }}</button>
                </div>

                <section data-panel="items" role="tabpanel" class="overflow-x-auto">
                <table class="table">
                    <thead><tr><th>{{ __('الصنف') }}</th><th>{{ __('الكمية') }}</th><th>{{ $taxFree ? __('السعر') : __('السعر قبل الضريبة') }}</th><th>{{ __('الخصم') }}</th>@unless ($taxFree)<th>{{ __('الضريبة') }}</th>@endunless<th class="text-end">{{ __('الإجمالي') }}</th>@if ($isSale)<th>{{ __('مُرتجع') }}</th>@endif</tr></thead>
                    <tbody>
                    @foreach ($invoice->items as $item)
                        <tr>
                            <td>{{ $item->name }}@if ($item->description)<div class="max-w-md whitespace-pre-line text-xs text-slate-500">{{ $item->description }}</div>@endif @if ($item->location)<div class="text-xs text-slate-500">📦 {{ __('يُصرف من :place', ['place' => $item->location->name.($item->location->branch?->name ? ' · '.$item->location->branch->name : '')]) }}</div>@endif @if ($item->serials)<div class="flex flex-wrap gap-1 py-0.5" dir="ltr">@foreach ($item->serials as $sn)<a href="{{ route('serials.show', ['serial' => $sn]) }}" class="badge font-mono hover:underline">{{ $sn }}</a>@endforeach</div>@endif @if ($item->promotion_name)<div class="text-xs text-emerald-700 dark:text-emerald-400">🏷 {{ $item->promotion_name }} · −{{ V::money($item->promotion_discount) }}</div>@endif @if ($invoice->kind === 'sale' && $item->hasWarranty())<div class="text-xs text-slate-500">{{ $item->warrantyText() }}@if ($item->serial_number && ! $item->serials) · <span dir="ltr">S/N {{ $item->serial_number }}</span>@endif @if ($item->warranty_by === 'agent' && $item->warrantyAgent) · {{ $item->warrantyAgent->contactLine() }}@endif</div>@endif</td>
                            <td class="tabular-nums whitespace-nowrap">{{ V::qty($item->quantity) }}{{ $item->unitSuffix() }}</td>
                            <td class="tabular-nums">{{ V::money($item->unit_price) }}</td>
                            <td class="tabular-nums">{{ V::money($item->discount) }}</td>
                            @unless ($taxFree)<td class="tabular-nums">{{ V::money($item->vat) }}</td>@endunless
                            <td class="text-end font-semibold tabular-nums">{{ V::money($item->line_total) }}</td>
                            @if ($isSale)<td class="tabular-nums text-slate-500">{{ V::qty($returned[$item->id] ?? 0) }}</td>@endif
                        </tr>
                    @endforeach
                    </tbody>
                </table>
                </section>

                <section data-panel="payments" role="tabpanel" hidden>
                @foreach ($invoice->payments as $p)
                    <div class="flex justify-between border-b border-slate-100 py-2 text-sm last:border-0 dark:border-slate-800">
                        <span>{{ __($methods[$p->method] ?? $p->method) }}
                            @if ($p->terminal)<span class="text-slate-500">· {{ $p->terminal->name }} (TID {{ $p->terminal->terminal_id }})</span>@endif
                            @if ($p->financialAccount)<span class="text-slate-500">· {{ $p->financialAccount->name }}</span>@endif
                            @if ($p->giftCard)<a href="{{ route('gift-cards.show', $p->giftCard) }}" class="text-slate-500 hover:underline" dir="ltr">· {{ $p->giftLabel() }}</a>@endif
                            @if ($p->reference)<span class="text-slate-500" dir="ltr">· {{ $p->reference }}</span>@endif
                        </span>
                        <span class="font-semibold tabular-nums">{{ V::money($p->amount) }}</span>
                    </div>
                @endforeach
                @if ((float) $invoice->change_due > 0)<div class="mt-2 text-sm text-slate-500">{{ __('الباقي للعميل:') }} {{ V::money($invoice->change_due) }}</div>@endif
                </section>

                @if ($view['prepaid']->isNotEmpty())
                <section data-panel="prepaid" role="tabpanel" hidden>
                    <div class="mb-2 font-bold">{{ __('الدفعات المقدمة المخصومة') }}</div>
                    @foreach ($view['prepaid'] as $pp)
                        <div class="flex justify-between gap-3 border-b border-slate-100 py-2 text-sm last:border-0 dark:border-slate-800">
                            <span>{{ __('فاتورة دفعة مقدمة') }} <span dir="ltr">{{ $pp['number'] }}</span> @unless ($taxFree)<span class="text-slate-500">· {{ __('خاضع') }} {{ V::money($pp['net']) }} · {{ __('ضريبة') }} {{ V::money($pp['vat']) }}</span>@endunless</span>
                            <span class="font-semibold tabular-nums">({{ V::money($pp['amount']) }})</span>
                        </div>
                    @endforeach
                    <div class="mt-2 flex justify-between text-sm font-bold"><span>{{ __('المستحق بعد الدفعات المقدمة') }}</span><span class="tabular-nums">{{ V::money((float) $invoice->total - $view['prepaidTotal']) }}</span></div>
                </section>
                @endif

                @if ($creditNotes->isNotEmpty())
                <section data-panel="returns" role="tabpanel" hidden>
                    <p class="mb-2 text-sm text-slate-500">{{ __('إشعارات دائنة صدرت على هذه الفاتورة.') }}</p>
                    @foreach ($creditNotes as $cn)
                        <a href="{{ route('invoices.show', $cn) }}" class="flex justify-between py-1 text-sm hover:text-brand-600"><span dir="ltr">{{ $cn->number }}</span><span class="tabular-nums text-rose-600">{{ V::money($cn->total) }}</span></a>
                    @endforeach
                </section>
                @endif

                <section data-panel="zatca" role="tabpanel" hidden class="space-y-2 text-sm">
            @php [$zl, $zc] = $invoice->zatcaBadge(); $zr = $invoice->zatca_response ?? []; @endphp
            <div class="card space-y-2 text-sm">
                <div class="flex items-center justify-between"><span class="font-bold">{{ __('الهيئة (فاتورة)') }}</span><span class="badge {{ $zc }}">{{ __($zl) }}</span></div>
                @if ($invoice->zatca_xml)
                    <dl class="grid grid-cols-2 gap-2 text-xs">
                        <div><dt class="text-slate-500">{{ __('العدّاد ICV') }}</dt><dd class="tabular-nums">{{ $invoice->zatca_icv }}</dd></div>
                        <div><dt class="text-slate-500">{{ __('المحاولات') }}</dt><dd class="tabular-nums">{{ $invoice->zatca_attempts }}</dd></div>
                        <div class="col-span-2"><dt class="text-slate-500">{{ __('البصمة') }}</dt><dd class="truncate font-mono" dir="ltr" title="{{ $invoice->zatca_hash }}">{{ $invoice->zatca_hash }}</dd></div>
                        @if ($invoice->zatca_reported_at)<div class="col-span-2"><dt class="text-slate-500">{{ __('وقت القبول') }}</dt><dd>{{ $invoice->zatca_reported_at->timezone(config('app.display_timezone'))->format('Y-m-d H:i') }}</dd></div>@endif
                    </dl>
                    @foreach (array_merge($zr['errors'] ?? [], $zr['warnings'] ?? []) as $m)
                        <div @class(['rounded-lg px-2 py-1 text-xs', 'bg-rose-50 text-rose-700 dark:bg-rose-950 dark:text-rose-300' => in_array($m, $zr['errors'] ?? [], true), 'bg-amber-50 text-amber-800 dark:bg-amber-950 dark:text-amber-200' => ! in_array($m, $zr['errors'] ?? [], true)]) dir="auto">{{ $m }}</div>
                    @endforeach
                    <div class="flex gap-2 pt-1">
                        <a href="{{ route('invoices.zatca-xml', $invoice) }}" class="btn btn-ghost flex-1">{{ __('تحميل XML') }}</a>
                        @if (auth()->user()->can('settings') && in_array($invoice->zatca_status, ['rejected', 'pending_report', 'pending_clearance'], true))
                            <form method="POST" action="{{ route('invoices.zatca-resubmit', $invoice) }}" class="flex-1">@csrf<button class="btn btn-primary w-full">{{ __('إعادة الإرسال') }}</button></form>
                        @endif
                    </div>
                @else
                    <p class="text-xs text-slate-500">{{ __('الفرع غير مفعّل على المرحلة الثانية — الفاتورة بـ QR المرحلة الأولى.') }}@can('settings') <a href="{{ route('zatca.index') }}" class="underline">{{ __('تفعيل الفوترة الإلكترونية') }}</a>@endcan</p>
                @endif
                </section>
            </div>
        </div>

        <div class="space-y-4">
            @if ($releaseGroups->isNotEmpty())
                <div class="card space-y-3" id="release-slips">
                    <div>
                        <div class="font-bold">{{ __('أوراق الفسح') }}</div>
                        <p class="text-xs text-slate-500">{{ __('يستلم بها العميل الأصناف من مكان صرفها، ورقة لكل مكان.') }}</p>
                    </div>
                    @foreach ($releaseGroups as $g)
                        @php $slip = $invoice->releaseSlips->firstWhere('location_id', $g['location']->id); @endphp
                        <div class="rounded-xl border border-slate-200 p-3 dark:border-slate-700">
                            <div class="font-semibold">{{ $g['location']->name }}</div>
                            <div class="text-xs text-slate-500">{{ $g['location']->branch?->name }} · {{ __('عدد الأصناف :n', ['n' => $g['items']->count()]) }}</div>
                            @if ($slip)<div class="mt-1 text-xs text-slate-500" title="{{ __('آخر طباعة') }} {{ $slip->last_printed_at?->timezone(config('app.display_timezone'))->format('Y-m-d H:i') }}"><bdi dir="ltr" class="font-semibold text-slate-700 dark:text-slate-300">{{ $slip->number }}</bdi> · {{ __('طُبعت :n', ['n' => $slip->prints]) }}</div>@endif
                            <div class="mt-2 grid grid-cols-2 gap-2">
                                <a href="{{ route('invoices.release-slip', [$invoice, 'location' => $g['location']->id, 'format' => 'thermal']) }}" target="_blank" class="btn btn-ghost !py-1.5 text-sm">{{ __('حرارية') }}</a>
                                <a href="{{ route('invoices.release-slip', [$invoice, 'location' => $g['location']->id, 'format' => 'a4']) }}" target="_blank" class="btn btn-ghost !py-1.5 text-sm">A4</a>
                            </div>
                        </div>
                    @endforeach
                    @if ($releaseGroups->count() > 1)<a href="{{ route('invoices.release-slip', [$invoice, 'format' => 'a4']) }}" target="_blank" class="btn btn-ghost w-full text-sm">{{ __('طباعة كل الأوراق (A4)') }}</a>@endif
                </div>
            @endif
            <div class="card space-y-2">
                <div class="font-bold">{{ __('إخراج الفاتورة') }}</div>
                <a href="{{ route('invoices.print', [$invoice, 'format' => 'thermal', 'width' => 80]) }}" target="_blank" class="btn btn-primary w-full">{{ __('طباعة حرارية 80 ملم') }}</a>
                <a href="{{ route('invoices.print', [$invoice, 'format' => 'thermal', 'width' => 58]) }}" target="_blank" class="btn btn-ghost w-full">{{ __('طباعة حرارية 58 ملم') }}</a>
                <a href="{{ route('invoices.print', [$invoice, 'format' => 'a4']) }}" target="_blank" class="btn btn-ghost w-full">{{ __('طباعة A4') }}</a>
                <a href="{{ route('invoices.pdf', $invoice) }}" target="_blank" class="btn btn-ghost w-full">PDF (A4)</a>
                <a href="{{ route('invoices.pdf', [$invoice, 'format' => '80']) }}" target="_blank" class="btn btn-ghost w-full">{{ __('PDF حراري') }}</a>
                <div class="pt-2">
                    <label class="label">{{ __('الرابط العام للعميل') }}</label>
                    <div class="flex gap-2">
                        <input id="plink" readonly value="{{ route('invoices.public', $invoice->public_token) }}" class="input text-xs" dir="ltr">
                        <button type="button" class="btn btn-ghost" onclick="navigator.clipboard.writeText(document.getElementById('plink').value);this.textContent='✓'">{{ __('نسخ') }}</button>
                    </div>
                    <a class="mt-2 inline-block text-sm text-emerald-600" target="_blank" href="https://wa.me/{{ preg_replace('/^0/', '966', preg_replace('/\D/', '', (string) $invoice->party?->phone)) }}?text={{ rawurlencode(__('فاتورتك رقم :number: :url', ['number' => $invoice->number, 'url' => route('invoices.public.pdf', $invoice->public_token)])) }}">{{ __('إرسال عبر واتساب') }}</a>
                </div>
                <div @class(['grid gap-3 pt-3', 'grid-cols-2' => ! $taxFree])>
                    @unless ($taxFree)<div class="text-center"><img src="{{ \App\Support\Barcode::qrDataUri($invoice->zatca_qr ?? '', 160) }}" class="mx-auto rounded bg-white p-1" alt="ZATCA QR"><div class="mt-1 text-xs text-slate-500">{{ __('QR الزكاة والضريبة') }}</div></div>@endunless
                    <div class="text-center"><img src="{{ \App\Support\Barcode::qrDataUri(route('invoices.public', $invoice->public_token), 160) }}" class="mx-auto rounded bg-white p-1" alt="link QR"><div class="mt-1 text-xs text-slate-500">{{ __('QR رابط الفاتورة') }}</div></div>
                </div>
                <img src="{{ \App\Support\Barcode::code128DataUri($invoice->number, 44) }}" class="mt-2 h-12 w-full rounded bg-white p-1" alt="barcode">
            </div>
        </div>
    </div>

    @if ($canReturn)
        <dialog id="dlg-return" class="{{ $dlgClass }}">
            <form method="POST" action="{{ route('invoices.returns', $invoice) }}" class="max-h-[90vh] space-y-3 overflow-y-auto p-6">
                <div class="flex items-center justify-between gap-3"><h3 class="text-lg font-bold">{{ __('مرتجع (إشعار دائن)') }} — <span dir="ltr">{{ $invoice->number }}</span></h3><button type="button" class="text-slate-400" onclick="this.closest('dialog').close()" aria-label="{{ __('إغلاق') }}">✕</button></div>
                    @csrf
                    <div class="flex items-center justify-between">
                        <div class="font-semibold text-sm">{{ __('الأصناف والكميات') }}</div>
                        <button type="button" class="btn btn-ghost !px-3 !py-1 text-xs" onclick="this.form.querySelectorAll('input[name$=\'[quantity]\']:not(:disabled)').forEach(i => i.value = i.max)">{{ __('إرجاع الكل') }}</button>
                    </div>
                    <p class="text-xs text-slate-500">{{ __('اختر كمية لكل صنف، أو «إرجاع الكل» لإرجاع كامل المتبقي من الفاتورة.') }}</p>
                    @if ($recallContact)
                        <input type="hidden" name="recall_id" value="{{ $recallContact->product_recall_id }}">
                        <div class="rounded-xl border border-violet-200 bg-violet-50 p-3 text-xs text-violet-800 dark:border-violet-900 dark:bg-violet-950 dark:text-violet-200">{{ __('مرتجع ضمن الاستدعاء') }} <bdi dir="ltr">{{ $recallContact->recall->number }}</bdi>: {{ __('حُدّدت القطعة المتأثرة، وبعد الإصدار تصبح حالة العميل «أرجع القطعة» ويُربط بها إشعار الدائن.') }}</div>
                    @endif
                    @foreach ($invoice->items as $i => $item)
                        @php $left = (float) $item->quantity - (float) ($returned[$item->id] ?? 0); $fromRecall = $recallContact?->invoice_item_id === $item->id; @endphp
                        <div class="flex items-center gap-2 text-sm">
                            <input type="hidden" name="items[{{ $i }}][invoice_item_id]" value="{{ $item->id }}">
                            @if ($fromRecall && $recallContact->serial)<input type="hidden" name="items[{{ $i }}][serials]" value="{{ $recallContact->serial }}">@endif
                            <span class="flex-1">{{ $item->name }} <span class="text-slate-500">({{ __('متاح') }} {{ V::qty($left) }}{{ $item->unitSuffix() }})</span>@if ($fromRecall && $recallContact->serial)<span class="block text-xs text-slate-500" dir="ltr">S/N {{ $recallContact->serial }}</span>@endif</span>
                            <input type="number" name="items[{{ $i }}][quantity]" min="0" max="{{ $left }}" step="any" value="{{ $fromRecall ? min((float) $recallContact->quantity, max($left, 0)) + 0 : 0 }}" class="input w-24" @disabled($left <= 0)>
                        </div>
                    @endforeach
                    @php $openReg = $registers->first(fn ($r) => $r->openSession); @endphp
                    <div><label class="label">{{ __('صندوق الاسترداد') }}</label>
                    <select name="cash_register_id" class="input" required>
                        <option value="" disabled @selected(! $openReg)>{{ $openReg ? __('اختر الصندوق…') : __('لا يوجد صندوق بوردية مفتوحة في الفرع') }}</option>
                        @foreach ($registers as $r)<option value="{{ $r->id }}" @disabled(! $r->openSession) @selected($openReg?->id === $r->id)>{{ $r->name }}{{ $r->openSession ? '' : ' ('.__('مغلق').')' }}</option>@endforeach
                    </select></div>
                    <select name="refund[method]" class="input" onchange="document.getElementById('rT').hidden=this.value!=='card';document.getElementById('rA').hidden=this.value!=='transfer'">
                        <option value="cash">{{ __('استرداد نقدي') }}</option><option value="card">{{ __('استرداد على الشبكة') }}</option><option value="transfer">{{ __('تحويل') }}</option>@if ($invoice->party_id)<option value="credit">{{ __('رصيد للعميل') }}</option>@endif<option value="gift_card">{{ $invoice->payments->contains('method', 'gift_card') ? __('إرجاع لبطاقة الهدية') : __('رصيد استرجاع (قسيمة بالمبلغ)') }}</option>
                    </select>
                    @if ($invoice->payments->contains('method', 'gift_card'))<p class="text-xs text-slate-500">{{ __('الجزء المسدَّد ببطاقة هدية يُردّ إلى البطاقة نفسها تلقائيًا بنسبته، والباقي بالطريقة المختارة.') }}</p>@endif
                    <select id="rT" hidden name="refund[payment_terminal_id]" class="input">@foreach ($registers->flatMap->terminals as $t)<option value="{{ $t->id }}">{{ $t->name }} · {{ $t->terminal_id }}</option>@endforeach</select>
                    <select id="rA" hidden name="refund[financial_account_id]" class="input">@foreach ($accounts as $a)<option value="{{ $a->id }}">{{ $a->name }}</option>@endforeach</select>
                    <input name="refund[reference]" class="input" placeholder="{{ __('مرجع العملية (اختياري)') }}">
                    <input name="reason" class="input" placeholder="{{ __('سبب الإرجاع') }}" maxlength="255" value="{{ $recallContact ? mb_substr(__('استدعاء').' '.$recallContact->recall->number.': '.__(\App\Models\ProductRecall::REASONS[$recallContact->recall->reason] ?? $recallContact->recall->reason), 0, 255) : '' }}">
                    <button class="btn btn-primary w-full" onclick="return confirm(@js(__('تأكيد إصدار إشعار دائن؟')))">{{ __('إصدار المرتجع') }}</button>
            </form>
        </dialog>
        @if ($recallContact && ! $errors->any())<script>addEventListener('DOMContentLoaded', () => document.getElementById('dlg-return').showModal())</script>@endif
        @if ($errors->any() && old('items') !== null)<script>addEventListener('DOMContentLoaded', () => document.getElementById('dlg-return').showModal())</script>@endif
    @endif
</x-layouts.app>
