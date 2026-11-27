@php
    use App\Models\PurchaseOrder as PO;
    $f = fn ($v) => number_format((float) $v, 2);
    $q = fn ($v) => rtrim(rtrim(number_format((float) $v, 3), '0'), '.');
    $canReceive = in_array($po->status, ['draft', 'sent', 'partial'], true);
    $steps = ['draft' => 'مسودة', 'sent' => 'مرسل', 'partial' => 'استلام جزئي', 'received' => 'مستلم'];
    $order = array_keys($steps);
    $at = array_search($po->status, $order, true);
    $canCost = auth()->user()->can('settings');
    $wa = $link && $po->supplier->phone ? 'https://wa.me/'.preg_replace('/^0/', '966', preg_replace('/\D/', '', $po->supplier->phone)).'?text='.rawurlencode('السلام عليكم، مرفق أمر الشراء '.$po->number.' من '.$po->branch->establishment->name.': '.$link) : null;
@endphp
<x-layouts.app :title="'أمر الشراء '.$po->number">
    <x-slot:actions>
        @if ($po->isEditable())<a href="{{ route('purchase-orders.edit', $po) }}" class="btn btn-ghost">تعديل</a>@endif
        <a href="{{ route('purchase-orders.print', $po) }}" target="_blank" class="btn btn-ghost">طباعة</a>
        <a href="{{ route('purchase-orders.pdf', $po) }}" target="_blank" class="btn btn-ghost">PDF</a>
        <a href="{{ route('purchase-orders.show', [$po, 'export' => 'xlsx']) }}" class="btn btn-ghost">Excel</a>
        <a href="{{ route('purchase-orders.create', ['from' => $po->id]) }}" class="btn btn-ghost">نسخ لأمر جديد</a>
        @if ($canReceive)<button type="button" class="btn btn-primary" onclick="document.getElementById('dlg-receive').showModal()">استلام بضاعة</button>@endif
    </x-slot:actions>

    <div class="mb-4 grid gap-4 lg:grid-cols-3">
        <div class="card lg:col-span-2">
            <div class="flex flex-wrap items-start justify-between gap-2">
                <div>
                    <div class="text-lg font-bold"><a href="{{ route('parties.show', $po->supplier) }}" class="hover:underline">{{ $po->supplier->name }}</a></div>
                    <div class="text-sm text-slate-500">يستلم في {{ $po->location->branch->name }} — {{ $po->location->name }}</div>
                </div>
                <span class="badge {{ PO::TONES[$po->status] }}">{{ PO::STATUSES[$po->status] }}</span>
            </div>
            @if (in_array($po->status, ['closed', 'cancelled'], true))
                <p class="mt-3 rounded-lg bg-slate-50 p-2 text-sm text-slate-600 dark:bg-slate-800 dark:text-slate-300">{{ $po->status === 'closed' ? 'أُغلق الأمر بعد استلام جزئي — لن يُنتظر الباقي.' : 'الأمر ملغي.' }}{{ $po->close_reason ? ' السبب: '.$po->close_reason : '' }}</p>
            @else
                <ol class="mt-4 flex items-center gap-1 text-xs">
                    @foreach ($steps as $k => $l)
                        @php $i = array_search($k, $order, true); @endphp
                        <li class="flex flex-1 items-center gap-1">
                            <span @class(['grid size-6 shrink-0 place-items-center rounded-full border text-[11px] font-bold', 'border-slate-900 bg-slate-900 text-white dark:border-white dark:bg-white dark:text-slate-900' => $i <= $at, 'border-slate-300 text-slate-400 dark:border-slate-600' => $i > $at])>{{ $i + 1 }}</span>
                            <span @class(['whitespace-nowrap', 'font-semibold' => $i === $at, 'text-slate-400' => $i > $at])>{{ $l }}</span>
                            @if (! $loop->last)<span class="h-px flex-1 bg-slate-200 dark:bg-slate-700"></span>@endif
                        </li>
                    @endforeach
                </ol>
            @endif
            <dl class="mt-4 grid gap-x-6 gap-y-1 text-sm sm:grid-cols-2">
                <div class="flex gap-2"><dt class="w-28 shrink-0 text-slate-500">تاريخ الأمر</dt><dd class="tabular-nums">{{ $po->order_date->toDateString() }}</dd></div>
                @if ($po->supplier_branch)<div class="flex gap-2"><dt class="w-28 shrink-0 text-slate-500">فرع المورد</dt><dd>{{ $po->supplier_branch }}</dd></div>@endif
                <div class="flex gap-2"><dt class="w-28 shrink-0 text-slate-500">التسليم المتوقع</dt><dd @class(['tabular-nums', 'font-semibold text-rose-600' => $po->isLate()])>{{ $po->expected_on?->toDateString() ?? '—' }}{{ $po->isLate() ? ' (متأخر)' : '' }}</dd></div>
                <div class="flex gap-2"><dt class="w-28 shrink-0 text-slate-500">شروط الدفع</dt><dd>{{ $po->payment_terms ?? '—' }}</dd></div>
                <div class="flex gap-2"><dt class="w-28 shrink-0 text-slate-500">عرض المورد</dt><dd dir="ltr" class="text-end sm:text-start">{{ $po->supplier_reference ?? '—' }}</dd></div>
                @if ($po->requests->isNotEmpty())<div class="flex gap-2"><dt class="w-28 shrink-0 text-slate-500">طلبات الشراء</dt><dd>@foreach ($po->requests as $r)<a href="{{ route('purchase-requests.show', $r) }}" class="hover:underline" dir="ltr">{{ $r->number }}</a>@if (! $loop->last)، @endif @endforeach</dd></div>@endif
                <div class="flex gap-2"><dt class="w-28 shrink-0 text-slate-500">أنشأه</dt><dd>{{ $po->user->name }}</dd></div>
                <div class="flex gap-2"><dt class="w-28 shrink-0 text-slate-500">المورد اطّلع</dt><dd class="tabular-nums">{{ $po->supplier_seen_at ? $po->supplier_seen_at->timezone(config('app.display_timezone'))->format('Y-m-d H:i') : 'لم يفتح الرابط بعد' }}</dd></div>
            </dl>
        </div>
        <div class="card space-y-3">
            <div class="font-semibold">إرسال للمورد</div>
            @if ($link)
                <div class="flex gap-2"><input id="po-link" class="input !py-1.5 text-xs" dir="ltr" readonly value="{{ $link }}"><button type="button" class="btn btn-ghost !px-3 text-sm" onclick="navigator.clipboard.writeText(document.getElementById('po-link').value); this.textContent = 'تم'">نسخ</button></div>
                <div class="flex flex-wrap gap-2">
                    @if ($wa)<a href="{{ $wa }}" target="_blank" rel="noopener" class="btn btn-ghost text-sm">واتساب المورد</a>@endif
                    <a href="{{ route('purchase-orders.pdf', $po) }}" target="_blank" class="btn btn-ghost text-sm">PDF للبريد الإلكتروني</a>
                </div>
                <p class="text-xs text-slate-500">الرابط يعرض الأمر للمورد بدون دخول ويسجّل وقت اطّلاعه.</p>
            @elseif ($po->status === 'draft')
                <p class="text-sm text-slate-500">الأمر مسودة. جهّزه للإرسال ليظهر رابط المورد.</p>
                <form method="POST" action="{{ route('purchase-orders.send', $po) }}">@csrf<button class="btn btn-primary w-full">تجهيز للإرسال</button></form>
            @else
                <p class="text-sm text-slate-500">—</p>
            @endif
            @if ($canReceive)
                <form method="POST" action="{{ route('purchase-orders.cancel', $po) }}" class="border-t border-slate-100 pt-3 dark:border-slate-800" onsubmit="return confirm(@js($po->status === 'partial' ? 'إغلاق الأمر؟ لن يُنتظر الباقي.' : 'إلغاء أمر الشراء؟'))">
                    @csrf
                    <input name="reason" class="input mb-2 !py-1.5 text-sm" maxlength="255" placeholder="السبب (اختياري)">
                    <button class="text-sm text-rose-600 hover:underline">{{ $po->status === 'partial' ? 'إغلاق الباقي' : 'إلغاء الأمر' }}</button>
                </form>
            @endif
        </div>
    </div>

    @php $canCash = auth()->user()->can('manage-cash'); $AK = \App\Models\PurchaseOrderAdvance::KINDS; @endphp
    @php $showAdv = ($advance['paid'] > 0 || ($canReceive && $canCash)); @endphp
    <div class="card min-w-0 !p-0" data-tabs="po">
        <div class="tabs px-4 pt-2" role="tablist" aria-label="أقسام أمر الشراء">
            <button type="button" role="tab" class="tab" data-tab="items">الأصناف <span class="tab-count">{{ $po->items->count() }}</span></button>
            <button type="button" role="tab" class="tab" data-tab="receipts">الاستلامات <span class="tab-count">{{ $po->purchases->count() }}</span></button>
            @if ($showAdv)<button type="button" role="tab" class="tab" data-tab="advance">الدفعة المقدمة @if ($advance['paid'] > 0)<span class="tab-count">{{ $f($advance['balance']) }}</span>@endif</button>@endif
        </div>

        <section data-panel="items" role="tabpanel" class="overflow-x-auto">
        <table class="table">
            <thead><tr><th>#</th><th>الصنف</th><th>الوحدة</th><th class="text-end">المطلوب</th><th class="text-end">المستلم</th><th class="text-end">الباقي</th><th class="text-end">التكلفة</th><th class="text-end">الضريبة</th><th class="text-end">الإجمالي</th></tr></thead>
            <tbody>
                @foreach ($po->items as $i)
                    <tr>
                        <td class="tabular-nums text-slate-400">{{ $loop->iteration }}</td>
                        <td><div class="font-medium">{{ $i->name }}</div>@if ($i->description)<div class="text-xs text-slate-500">{{ $i->description }}</div>@endif</td>
                        <td class="whitespace-nowrap">{{ $i->unit_name }}</td>
                        <td class="text-end tabular-nums">{{ $q($i->quantity) }}</td>
                        <td class="text-end tabular-nums">{{ $q($i->received_quantity) }}</td>
                        <td @class(['text-end tabular-nums', 'font-semibold text-amber-600' => $i->remaining() > 0 && $canReceive, 'text-slate-400' => $i->remaining() <= 0])>{{ $q($i->remaining()) }}</td>
                        <td class="text-end tabular-nums">{{ $f($i->unit_cost) }}</td>
                        <td class="text-end tabular-nums text-slate-500">{{ $q($i->vat_rate) }}%</td>
                        <td class="text-end font-semibold tabular-nums">{{ $f($i->line_total) }}</td>
                    </tr>
                @endforeach
            </tbody>
            <tfoot>
                <tr><td colspan="8" class="text-end text-slate-500">قبل الضريبة</td><td class="text-end tabular-nums">{{ $f($po->subtotal) }}</td></tr>
                <tr><td colspan="8" class="text-end text-slate-500">الضريبة</td><td class="text-end tabular-nums">{{ $f($po->vat) }}</td></tr>
                <tr><td colspan="8" class="text-end font-bold">الإجمالي</td><td class="text-end font-bold tabular-nums">{{ $f($po->total) }}</td></tr>
            </tfoot>
        </table>
        </section>

        <section data-panel="receipts" role="tabpanel" hidden class="overflow-x-auto">
            <table class="table">
                <thead><tr><th>الفاتورة</th><th>التاريخ</th><th>فاتورة المورد</th><th>استلمها</th><th class="text-end">الإجمالي</th><th>الدفع</th></tr></thead>
                <tbody>
                    @forelse ($po->purchases as $p)
                        <tr>
                            <td><a href="{{ route('purchases.show', $p) }}" class="font-medium hover:underline" dir="ltr">{{ $p->number }}</a></td>
                            <td class="tabular-nums">{{ \Illuminate\Support\Carbon::parse($p->purchase_date)->toDateString() }}</td>
                            <td dir="ltr" class="text-end sm:text-start">{{ $p->supplier_invoice_number ?? '—' }}</td>
                            <td>{{ $p->user?->name }}</td>
                            <td class="text-end tabular-nums">{{ $f($p->total) }}</td>
                            <td><span class="badge">{{ ['paid' => 'مدفوع', 'partial' => 'جزئي', 'unpaid' => 'آجل'][$p->payment_status] ?? $p->payment_status }}</span>@if ($p->advance_applied > 0)<div class="mt-0.5 text-xs text-slate-500">منها دفعة مقدمة {{ $f($p->advance_applied) }}</div>@endif</td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="py-6 text-center text-sm text-slate-500">لم يُستلم شيء بعد. عند وصول البضاعة اضغط «استلام بضاعة» — يمكنك الاستلام على دفعات.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </section>

        @if ($showAdv)
        <section data-panel="advance" role="tabpanel" hidden>
            <div class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-100 p-4 dark:border-slate-800">
                <div class="font-semibold">الدفعة المقدمة للمورد</div>
                @if ($canCash)
                    <div class="flex flex-wrap gap-2">
                        @if ($canReceive && $advance['limit'] > 0)<button type="button" class="btn btn-ghost text-sm" onclick="advDlg('pay', {{ $advance['limit'] }})">دفع مقدم</button>@endif
                        @if ($advance['balance'] > 0)
                            <button type="button" class="btn btn-ghost text-sm" onclick="advDlg('refund', {{ $advance['balance'] }})">استرداد من المورد</button>
                            <form method="POST" action="{{ route('purchase-orders.advance', $po) }}" onsubmit="return confirm(@js('تحويل '.$f($advance['balance']).' لرصيد المورد؟ يُخصم من المستحق له في الفواتير القادمة.'))">@csrf<input type="hidden" name="action" value="credit"><button class="btn btn-ghost text-sm">تحويل الباقي لرصيد المورد</button></form>
                        @endif
                    </div>
                @endif
            </div>
            <div class="grid grid-cols-3 divide-x divide-slate-100 border-b border-slate-100 text-center dark:divide-slate-800 dark:border-slate-800">
                <div class="p-3"><div class="text-xs text-slate-500">المدفوع مقدمًا</div><div class="text-lg font-bold tabular-nums">{{ $f($advance['paid']) }}</div></div>
                <div class="p-3"><div class="text-xs text-slate-500">خُصم من الاستلامات</div><div class="text-lg font-bold tabular-nums">{{ $f($advance['applied']) }}</div></div>
                <div class="p-3"><div class="text-xs text-slate-500">المتبقي لدى المورد</div><div class="text-lg font-bold tabular-nums">{{ $f($advance['balance']) }}</div></div>
            </div>
            @if ($po->advances->isNotEmpty())
                <div class="overflow-x-auto">
                    <table class="table text-sm">
                        <thead><tr><th>التاريخ</th><th>العملية</th><th>الطريقة</th><th>بواسطة</th><th class="text-end">المبلغ</th></tr></thead>
                        <tbody>
                            @foreach ($po->advances as $a)
                                <tr>
                                    <td class="whitespace-nowrap tabular-nums">{{ $a->created_at->timezone(config('app.display_timezone'))->format('Y-m-d H:i') }}</td>
                                    <td>{{ $AK[$a->kind] }}{{ $a->note ? ' — '.$a->note : '' }}</td>
                                    <td class="whitespace-nowrap">{{ $a->movement ? \App\Models\CashMovement::VOUCHER_METHODS[$a->movement->method].($a->movement->reference ? ' · '.$a->movement->reference : '') : 'قيد على حساب المورد' }}</td>
                                    <td class="whitespace-nowrap">{{ $a->user->name }}</td>
                                    <td @class(['text-end tabular-nums', 'text-rose-600' => $a->kind !== 'paid'])>{{ $a->kind === 'paid' ? '' : '−' }}{{ $f($a->amount) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @else
                <p class="p-4 text-sm text-slate-500">إذا طلب المورد دفعة قبل التوريد فسجّلها هنا — تُصرف من الصندوق أو الحساب، وتُخصم تلقائيًا من فاتورة الاستلام.</p>
            @endif
        </section>
        @endif
    </div>

    @if ($showAdv)
        @if ($canCash)
            <dialog id="dlg-advance" class="m-auto w-full max-w-lg rounded-2xl border border-slate-200 bg-white p-0 text-slate-800 shadow-2xl backdrop:bg-black/50 dark:border-slate-800 dark:bg-slate-900 dark:text-slate-100">
                <form method="POST" action="{{ route('purchase-orders.advance', $po) }}" class="space-y-4 p-6">
                    @csrf
                    <input type="hidden" name="action" value="pay">
                    <div class="flex items-center justify-between"><h3 data-title class="text-lg font-bold">دفعة مقدمة</h3><button type="button" class="text-slate-400" onclick="this.closest('dialog').close()" aria-label="إغلاق">✕</button></div>
                    <div class="grid gap-3 sm:grid-cols-2">
                        <div><label class="label">المبلغ</label><input name="amount" type="number" step="0.01" min="0.01" class="input tabular-nums" dir="ltr" required><p data-hint class="mt-1 text-xs text-slate-500"></p></div>
                        <div><label class="label">الصندوق</label><select name="cash_register_id" class="input">@foreach ($registers as $r)<option value="{{ $r->id }}">{{ $r->name }}{{ $r->openSession ? '' : ' (بدون وردية)' }}</option>@endforeach</select></div>
                        <div><label class="label">الطريقة</label><select name="method" class="input" onchange="this.form.querySelectorAll('[data-m]').forEach(el => el.hidden = el.dataset.m !== this.value)"><option value="transfer">تحويل بنكي</option><option value="cash">نقدًا</option><option value="card">شبكة</option></select></div>
                        <div data-m="transfer"><label class="label">الحساب</label><select name="financial_account_id" class="input">@foreach ($accounts as $a)<option value="{{ $a->id }}">{{ $a->name }}</option>@endforeach</select></div>
                        <div data-m="card" hidden><label class="label">جهاز الشبكة</label><select name="payment_terminal_id" class="input">@foreach ($registers->flatMap->terminals as $t)<option value="{{ $t->id }}">{{ $t->name }} · {{ $t->terminal_id }}</option>@endforeach</select></div>
                        <div><label class="label">المرجع</label><input name="reference" class="input" dir="ltr" maxlength="100" placeholder="رقم التحويل"></div>
                        <div class="sm:col-span-2"><label class="label">ملاحظة</label><input name="note" class="input" maxlength="255"></div>
                    </div>
                    @if ($errors->hasAny(['amount', 'advance', 'cash_register_id', 'financial_account_id', 'payments']))<div class="rounded-lg bg-rose-50 p-2 text-sm text-rose-700 dark:bg-rose-950 dark:text-rose-300">{{ $errors->first() }}</div>@endif
                    <div class="flex justify-end gap-2 border-t border-slate-200 pt-4 dark:border-slate-800"><button type="button" class="btn btn-ghost" onclick="this.closest('dialog').close()">إلغاء</button><button class="btn btn-primary">حفظ</button></div>
                </form>
            </dialog>
            <script>
                function advDlg(action, max) {
                    const d = document.getElementById('dlg-advance'), f = d.querySelector('form');
                    f.elements.action.value = action;
                    f.elements.amount.max = max; f.elements.amount.value = action === 'refund' ? max : '';
                    d.querySelector('[data-title]').textContent = action === 'pay' ? 'دفعة مقدمة للمورد' : 'استرداد دفعة مقدمة من المورد';
                    d.querySelector('[data-hint]').textContent = (action === 'pay' ? 'الحد الأقصى ' : 'المتبقي لدى المورد ') + Number(max).toFixed(2);
                    d.showModal();
                }
                @if ($errors->hasAny(['amount', 'advance', 'financial_account_id']) && old('action'))addEventListener('DOMContentLoaded', () => advDlg(@js(old('action')), {{ old('action') === 'pay' ? $advance['limit'] : $advance['balance'] }}));@endif
            </script>
        @endif
    @endif

    @if ($canReceive)
        <dialog id="dlg-receive" class="m-auto w-full max-w-3xl rounded-2xl border border-slate-200 bg-white p-0 text-slate-800 shadow-2xl backdrop:bg-black/50 dark:border-slate-800 dark:bg-slate-900 dark:text-slate-100">
            <form method="POST" action="{{ route('purchase-orders.receive', $po) }}" class="space-y-4 p-6">
                @csrf
                <div class="flex items-center justify-between"><h3 class="text-lg font-bold">استلام بضاعة — {{ $po->number }}</h3><button type="button" class="text-slate-400" onclick="this.closest('dialog').close()" aria-label="إغلاق">✕</button></div>
                <div class="overflow-x-auto">
                    <table class="table text-sm">
                        <thead><tr><th>الصنف</th><th class="text-end">الباقي</th><th class="w-28">المستلم الآن</th>@if ($canCost)<th class="w-28">التكلفة الفعلية</th>@endif</tr></thead>
                        <tbody>
                            @foreach ($po->items as $i)
                                @continue($i->remaining() <= 0)
                                <tr>
                                    <td><div class="font-medium">{{ $i->name }}</div><div class="text-xs text-slate-500">{{ $i->unit_name }} · {{ $f($i->unit_cost) }}</div>
                                        @if ($i->product?->track_batches)
                                            <div class="mt-1 grid grid-cols-2 gap-1"><input name="batches[{{ $i->id }}][batch_no]" class="input !px-2 !py-1 text-xs" placeholder="رقم الدفعة" dir="ltr"><input name="batches[{{ $i->id }}][expires_on]" type="date" class="input !px-2 !py-1 text-xs" dir="ltr" title="تاريخ الانتهاء"></div>
                                        @elseif ($i->product?->track_serials)
                                            <input name="batches[{{ $i->id }}][batch_no]" class="input mt-1 !px-2 !py-1 text-xs" placeholder="رقم الدفعة (اختياري)" dir="ltr" maxlength="40">
                                        @endif
                                        @if ($i->product?->track_serials)
                                            <textarea name="serials[{{ $i->id }}]" rows="2" class="input mt-1 !px-2 !py-1 font-mono text-xs placeholder:font-sans" dir="ltr" placeholder="الأرقام التسلسلية / IMEI — رقم لكل قطعة" aria-label="الأرقام التسلسلية"></textarea>
                                        @endif</td>
                                    <td class="text-end tabular-nums">{{ $q($i->remaining()) }}</td>
                                    <td><input name="lines[{{ $i->id }}]" type="number" step="any" min="0" max="{{ $i->remaining() }}" value="{{ $i->remaining() }}" class="input !px-2 !py-1" dir="ltr"></td>
                                    @if ($canCost)<td><input name="costs[{{ $i->id }}]" type="number" step="0.0001" min="0" class="input !px-2 !py-1" dir="ltr" placeholder="{{ $f($i->unit_cost) }}"></td>@endif
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                @if ($advance['balance'] > 0)
                    <label class="flex items-center gap-2 rounded-lg border border-slate-200 p-3 text-sm dark:border-slate-700"><input type="checkbox" name="use_advance" value="1" checked class="size-4"> خصم من الدفعة المقدمة — المتاح <b class="tabular-nums">{{ $f($advance['balance']) }}</b> <span class="text-slate-500">(الباقي حسب طريقة الدفع)</span></label>
                @endif
                <div class="grid gap-3 sm:grid-cols-3">
                    <div><label class="label">رقم فاتورة المورد</label><input name="supplier_invoice_number" class="input" dir="ltr" maxlength="50"></div>
                    <div><label class="label">تاريخ الاستلام</label><input name="purchase_date" type="date" class="input" dir="ltr" value="{{ now(config('app.display_timezone'))->toDateString() }}" max="{{ now(config('app.display_timezone'))->toDateString() }}"></div>
                    <div><label class="label">الدفع</label><select name="pay_method" class="input" onchange="document.querySelectorAll('#dlg-receive [data-pay]').forEach(el => el.hidden = !el.dataset.pay.split(' ').includes(this.value))"><option value="credit">آجل على المورد</option><option value="cash">نقدًا من الصندوق</option><option value="transfer">تحويل بنكي</option></select></div>
                    <div data-pay="cash transfer" hidden><label class="label">المبلغ المدفوع</label><input name="pay_amount" type="number" step="0.01" min="0" class="input" dir="ltr" placeholder="الباقي آجل"></div>
                    <div data-pay="cash" hidden><label class="label">الصندوق</label><select name="cash_register_id" class="input">@foreach ($registers as $r)<option value="{{ $r->id }}">{{ $r->name }}{{ $r->openSession ? '' : ' (بدون وردية)' }}</option>@endforeach</select></div>
                    <div data-pay="transfer" hidden><label class="label">من حساب</label><select name="financial_account_id" class="input">@foreach ($accounts as $a)<option value="{{ $a->id }}">{{ $a->name }}</option>@endforeach</select></div>
                    <div data-pay="transfer" hidden><label class="label">مرجع التحويل</label><input name="reference" class="input" dir="ltr" maxlength="100"></div>
                </div>
                <p class="text-xs text-slate-500">يصدر فاتورة مشتريات بأسعار الأمر ويدخل الكميات {{ $po->location->name }} ويحدّث متوسط التكلفة.{{ $canCost ? ' التكلفة الفعلية (اختياري) إن اختلفت فاتورة المورد عن الأمر.' : '' }}</p>
                @if ($errors->any())<div class="rounded-lg bg-rose-50 p-2 text-sm text-rose-700 dark:bg-rose-950 dark:text-rose-300">{{ $errors->first() }}</div>@endif
                <div class="flex justify-end gap-2 border-t border-slate-200 pt-4 dark:border-slate-800"><button type="button" class="btn btn-ghost" onclick="this.closest('dialog').close()">إلغاء</button><button class="btn btn-primary">استلام وإصدار فاتورة المشتريات</button></div>
            </form>
        </dialog>
        @if ($errors->has('lines') || $errors->has('items') || $errors->has('payments') || $errors->has('cash_register_id'))<script>addEventListener('DOMContentLoaded', () => document.getElementById('dlg-receive').showModal())</script>@endif
    @endif
</x-layouts.app>
