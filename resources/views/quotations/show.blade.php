@php
    use App\Models\Quotation;
    use App\Services\Reservations;
    $f = fn ($v) => number_format((float) $v, 2);
    $n = fn ($v) => Reservations::fmt((float) $v);
    $tz = config('app.display_timezone');
    $st = $q->displayStatus();
    $u = auth()->user();
    $isOpen = in_array($q->status, Quotation::OPEN, true);
    $partly = $q->isPartlyDelivered();
    $remainingTotal = round($q->items->sum(fn ($i) => (float) $i->quantity > 0 ? (float) $i->line_total * $i->remaining() / (float) $i->quantity : 0), 2);
    $short = $q->location_id ? collect($needs)->filter(fn ($need, $pid) => $need - ($stock[$pid]['available'] ?? 0) > 0.0001) : collect();
    $canDeposit = $q->party && in_array($q->status, ['sent', 'accepted', 'order_draft', 'ordered'], true) && ($u->can('sell') || $u->can('manage-cash'));
    $isDraftOrder = $q->status === 'order_draft';
    $steps = [
        ['أُنشئ', $q->created_at, true],
        ['أُرسل للعميل', $q->sent_at, (bool) $q->sent_at],
        [$q->accepted_via === 'link' ? 'قبِله العميل من الرابط' : 'قبول العميل', $q->accepted_at, (bool) $q->accepted_at],
        ['أمر بيع مسودة', $q->drafted_at, (bool) $q->drafted_at || (bool) $q->ordered_at],
        ['تأكيد وحجز '.($q->ordered_at ? $q->order_number : ''), $q->ordered_at, (bool) $q->ordered_at],
        [$partly && $q->status === 'ordered' ? 'تسليم جزئي ('.$q->invoices->count().' فاتورة)' : 'فاتورة '.($q->invoice?->number ?? ''), $q->status === 'invoiced' ? $q->closed_at : $q->invoice?->issued_at, $q->status === 'invoiced' || $partly],
    ];
    $dlgClass = 'm-auto w-full max-w-lg rounded-2xl border border-slate-200 bg-white p-0 text-slate-800 shadow-2xl backdrop:bg-black/50 backdrop:backdrop-blur-sm dark:border-slate-800 dark:bg-slate-900 dark:text-slate-100';
@endphp
<x-layouts.app :title="($q->order_number ? 'أمر بيع ' : 'عرض سعر ').$q->displayNumber()" :subtitle="$isDraftOrder ? 'أمر بيع مسودة — يمكن تعديله بحرية ولا يحجز المخزون حتى تأكيده.' : null">
    <x-slot:actions>
        <a href="{{ route('quotations.print', $q) }}" target="_blank" class="btn btn-ghost">طباعة</a>
        <a href="{{ route('quotations.pdf', $q) }}" target="_blank" class="btn btn-ghost">PDF</a>
        <a href="{{ route('quotations.show', [$q, 'export' => 'xlsx']) }}" class="btn btn-ghost">Excel</a>
        @if ($q->isEditable())<a href="{{ route('quotations.edit', $q) }}" class="btn btn-ghost">تعديل</a>@endif
        @if ($q->status === 'draft')
            <form method="POST" action="{{ route('quotations.send', $q) }}">@csrf<button class="btn btn-ghost">جاهز للإرسال</button></form>
        @endif
        @if ($isOpen)
            <form method="POST" action="{{ route('quotations.to-order', $q) }}">@csrf<button class="btn {{ $q->isExpired() ? 'btn-primary' : 'btn-ghost' }}" title="يأخذ رقم أمر بيع ويبقى قابلًا للتعديل — الحجز عند التأكيد">تحويل لأمر بيع مسودة</button></form>
        @endif
        @if (($isOpen && ! $q->isExpired()) || $isDraftOrder)<button type="button" class="btn btn-primary" onclick="document.getElementById('dlg-confirm').showModal()">{{ $isDraftOrder ? 'تأكيد الأمر وحجز الكميات' : 'تأكيد كأمر بيع' }}</button>@endif
        @if (in_array($q->status, ['accepted', 'ordered'], true) && $u->can('sell'))<button type="button" class="btn btn-primary" onclick="document.getElementById('dlg-invoice').showModal()">إصدار الفاتورة</button>@endif
    </x-slot:actions>

    <div class="mb-4 grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
        <div class="card !p-5">
            <div class="text-xs font-medium text-slate-500">الإجمالي شامل الضريبة</div>
            <div class="mt-2 text-3xl font-bold tabular-nums">{{ $f($q->total) }}</div>
            <div class="mt-1 text-xs text-slate-500 tabular-nums">قبل الضريبة {{ $f($q->subtotal) }} · ضريبة {{ $f($q->vat) }}@if ((float) $q->discount) · خصم {{ $f($q->discount) }}@endif</div>
        </div>
        <div class="card !p-5">
            <div class="text-xs font-medium text-slate-500">الحالة</div>
            <div class="mt-2"><span class="{{ Quotation::TONES[$st] }}">{{ Quotation::STATUSES[$st] }}</span></div>
            <div class="mt-2 text-xs text-slate-500">
                @if ($q->status === 'ordered')التسليم: {{ $q->delivery_on?->format('Y-m-d') ?? 'غير محدد' }} · الحجز من {{ $q->location?->name }}
                @elseif ($isDraftOrder)بدون حجز بعد · التسليم {{ $q->delivery_on?->format('Y-m-d') ?? 'غير محدد' }}
                @elseif ($q->valid_until)صالح حتى <bdi dir="ltr">{{ $q->valid_until->format('Y-m-d') }}</bdi>@endif
                @if ($q->close_reason)<div>السبب: {{ $q->close_reason }}</div>@endif
            </div>
        </div>
        <div class="card !p-5">
            <div class="text-xs font-medium text-slate-500">العميل</div>
            <div class="mt-2 font-bold">@if ($q->party)<a href="{{ route('parties.show', $q->party) }}" class="hover:underline">{{ $q->party->name }}</a>@else{{ $q->buyer_name }} <span class="badge">غير مسجل</span>@endif</div>
            <div class="mt-1 text-xs text-slate-500">@if ($q->customerPhone())<span dir="ltr">{{ $q->customerPhone() }}</span>@endif @if ($q->party?->vat_number) · ضريبي <span dir="ltr">{{ $q->party->vat_number }}</span>@endif</div>
        </div>
        <div class="card !p-5">
            <div class="text-xs font-medium text-slate-500">العربون على الطلب</div>
            <div class="mt-2 text-2xl font-bold tabular-nums">{{ $f($orderDeposit) }}</div>
            <div class="mt-1 text-xs text-slate-500">@if ($q->party)رصيد العميل الكلي {{ $f($depositAvailable) }} · المتبقي بعد العربون {{ $f(max(0, $remainingTotal - $orderDeposit)) }}@else يتطلب عميلًا مسجلًا @endif</div>
            @if ($canDeposit)
                <button type="button" class="mt-2 text-sm font-medium underline" onclick="document.getElementById('dlg-deposit').showModal()">+ قبض عربون</button>
            @endif
        </div>
    </div>

    {{-- مسار العرض --}}
    <div class="card mb-4 !p-4">
        <ol class="flex flex-wrap gap-x-6 gap-y-2 text-sm">
            @foreach ($steps as [$label, $at, $done])
                <li class="flex items-center gap-2">
                    <span @class(['flex size-6 items-center justify-center rounded-full text-xs', 'bg-slate-900 text-white dark:bg-white dark:text-slate-900' => $done, 'border border-slate-300 text-slate-400 dark:border-slate-700' => ! $done])>{{ $done ? '✓' : $loop->iteration }}</span>
                    <span @class(['font-medium' => $done, 'text-slate-400' => ! $done])>{{ $label }}</span>
                    @if ($at)<span class="text-xs text-slate-500 tabular-nums" dir="ltr">{{ $at->timezone($tz)->format('m-d H:i') }}</span>@endif
                </li>
            @endforeach
            @if (in_array($q->status, ['rejected', 'cancelled'], true))<li><span class="{{ Quotation::TONES[$q->status] }}">{{ Quotation::STATUSES[$q->status] }}</span> <span class="text-xs text-slate-500" dir="ltr">{{ $q->closed_at?->timezone($tz)->format('m-d H:i') }}</span></li>@endif
        </ol>
    </div>

    <div class="grid gap-4 xl:grid-cols-3">
        <div class="card min-w-0 !pt-2 xl:col-span-2" data-tabs="quote">
            <div class="tabs mb-4" role="tablist" aria-label="أقسام {{ $q->order_number ? 'أمر البيع' : 'العرض' }}">
                <button type="button" role="tab" class="tab" data-tab="items">الأصناف <span class="tab-count">{{ $q->items->count() }}</span></button>
                @if ($q->order_number)<button type="button" role="tab" class="tab" data-tab="delivery">التسليم والفواتير @if ($q->invoices->isNotEmpty())<span class="tab-count">{{ $q->invoices->count() }}</span>@endif</button>@endif
                <button type="button" role="tab" class="tab" data-tab="deposits">العربون @if ($q->deposits->isNotEmpty())<span class="tab-count">{{ $q->deposits->count() }}</span>@endif</button>
                @if ($q->status !== 'draft')<button type="button" role="tab" class="tab" data-tab="share">المشاركة</button>@endif
                <button type="button" role="tab" class="tab" data-tab="terms">الملاحظات والشروط</button>
            </div>

            <section data-panel="items" role="tabpanel" class="overflow-x-auto">
                @if ($q->location && $q->status !== 'invoiced')<div class="mb-2 text-xs text-slate-500">التوفر في {{ $q->location->name }}{{ $q->status === 'ordered' ? ' — الكمية محجوزة لهذا الأمر' : '' }}</div>@endif
                <table class="table">
                    <thead><tr><th>#</th><th>الصنف</th><th class="text-end">الكمية</th><th class="text-end">السعر</th><th class="text-end">الخصم</th><th class="text-end">الضريبة</th><th class="text-end">الإجمالي</th>@if ($partly)<th class="text-end">المسلَّم</th>@endif @if ($stock && $q->status !== 'invoiced')<th class="text-end">المتاح</th>@endif</tr></thead>
                    <tbody>
                    @foreach ($q->items as $i)
                        @php $s = $stock[$i->product_id] ?? null; @endphp
                        <tr>
                            <td class="text-slate-500">{{ $loop->iteration }}</td>
                            <td><div class="font-medium">{{ $i->name }}</div>
                                @if ($i->description)<div class="text-xs text-slate-500">{{ $i->description }}</div>@endif
                                @if ($i->promotion_name)<div class="text-xs text-emerald-600 dark:text-emerald-400">عرض: {{ $i->promotion_name }} (−{{ $f($i->promotion_discount) }})</div>@endif
                                @if ($i->price_locked)<div class="text-xs text-amber-600">سعر خاص</div>@endif</td>
                            <td class="text-end tabular-nums">{{ $n($i->quantity) }}{{ $i->unitSuffix() }}</td>
                            <td class="text-end tabular-nums">{{ $f($i->unit_price) }}</td>
                            <td class="text-end tabular-nums text-slate-500">{{ (float) ($i->discount + $i->promotion_discount) ? $f($i->discount + $i->promotion_discount) : '—' }}</td>
                            <td class="text-end tabular-nums text-slate-500">{{ $f($i->vat) }}</td>
                            <td class="text-end font-semibold tabular-nums">{{ $f($i->line_total) }}</td>
                            @if ($partly)<td @class(['text-end tabular-nums', 'text-emerald-600 dark:text-emerald-400' => $i->remaining() <= 0])>{{ $n($i->delivered_quantity) }}@if ($i->remaining() > 0)<div class="text-xs text-slate-500">باقي {{ $n($i->remaining()) }}</div>@endif</td>@endif
                            @if ($stock && $q->status !== 'invoiced')
                                <td class="whitespace-nowrap text-end text-xs tabular-nums">
                                    @if ($s)
                                        <span @class(['font-semibold', 'text-rose-600 dark:text-rose-400' => $short->has($i->product_id), 'text-emerald-600 dark:text-emerald-400' => ! $short->has($i->product_id)])>{{ $n(max(0, $s['available'])) }}</span>
                                        @if ($s['reserved'] > 0)<div class="text-slate-500">محجوز لغيره {{ $n($s['reserved']) }}</div>@endif
                                    @else <span class="text-slate-400">خدمة</span> @endif
                                </td>
                            @endif
                        </tr>
                    @endforeach
                    </tbody>
                </table>
                @if ($short->isNotEmpty() && ($isOpen || $isDraftOrder))
                    <div class="mt-3 rounded-xl border border-amber-300 bg-amber-50 p-3 text-sm text-amber-800 dark:border-amber-800 dark:bg-amber-950/40 dark:text-amber-300">بعض الأصناف لا تكفي الكمية المتاحة منها في {{ $q->location->name }} — سيُرفض التأكيد كأمر بيع حتى يتوفر المخزون (اشترِ أو حوّل من مستودع آخر، أو اختر مستودعًا آخر عند التأكيد).</div>
                @endif
            </section>

            @if ($q->order_number)
                <section data-panel="delivery" role="tabpanel" hidden class="space-y-4 text-sm">
                    <dl class="grid gap-3 sm:grid-cols-3">
                        <div class="rounded-xl border border-slate-200 p-3 dark:border-slate-800"><dt class="text-xs text-slate-500">موعد التسليم</dt><dd class="mt-1 font-semibold tabular-nums">{{ $q->delivery_on?->format('Y-m-d') ?? 'غير محدد' }}</dd></div>
                        <div class="rounded-xl border border-slate-200 p-3 dark:border-slate-800"><dt class="text-xs text-slate-500">المستودع</dt><dd class="mt-1 font-semibold">{{ $q->location?->name ?? '—' }}</dd></div>
                        <div class="rounded-xl border border-slate-200 p-3 dark:border-slate-800"><dt class="text-xs text-slate-500">الباقي للتسليم</dt><dd class="mt-1 font-semibold tabular-nums">{{ $f($remainingTotal) }}</dd></div>
                        @if ($q->delivery_address)<div class="rounded-xl border border-slate-200 p-3 sm:col-span-3 dark:border-slate-800"><dt class="text-xs text-slate-500">عنوان التسليم</dt><dd class="mt-1 font-semibold">{{ $q->delivery_address }}</dd></div>@endif
                    </dl>
                    @if ($isDraftOrder)
                        <p class="text-slate-500">الأمر مسودة: أكّده لتُحجز الكميات ويمكنك التسليم والفوترة (كاملًا أو على دفعات).</p>
                    @endif
                    <table class="table">
                        <thead><tr><th>الفاتورة</th><th>التاريخ</th><th class="text-end">المبلغ</th></tr></thead>
                        <tbody>
                        @forelse ($q->invoices as $inv)
                            <tr><td dir="ltr" class="text-start"><a href="{{ route('invoices.show', $inv) }}" class="font-medium hover:underline">{{ $inv->number }}</a></td><td class="tabular-nums text-slate-500" dir="ltr">{{ $inv->issued_at?->timezone($tz)->format('Y-m-d H:i') }}</td><td class="text-end tabular-nums">{{ $f($inv->total) }}</td></tr>
                        @empty
                            <tr><td colspan="3" class="py-6 text-center text-slate-500">لم تصدر فواتير من هذا الأمر بعد.</td></tr>
                        @endforelse
                        </tbody>
                    </table>
                </section>
            @endif

            <section data-panel="deposits" role="tabpanel" hidden class="text-sm">
                @forelse ($q->deposits as $d)
                    <div class="flex items-center justify-between border-b border-slate-100 py-2 last:border-0 dark:border-slate-800">
                        <a href="{{ route('deposits.voucher', $d) }}" target="_blank" class="font-medium hover:underline" dir="ltr">{{ $d->number }}</a>
                        <span class="tabular-nums">{{ $f($d->amount) }} <span class="{{ \App\Models\CustomerDeposit::TONES[$d->status] }}">{{ \App\Models\CustomerDeposit::STATUSES[$d->status] }}</span></span>
                    </div>
                @empty
                    <p class="py-6 text-center text-slate-500">لا يوجد عربون على هذا الطلب.@if ($canDeposit) <button type="button" class="font-medium underline" onclick="document.getElementById('dlg-deposit').showModal()">قبض عربون</button>@endif</p>
                @endforelse
            </section>

            @if ($q->status !== 'draft')
                <section data-panel="share" role="tabpanel" hidden>
                    <div class="flex flex-wrap gap-4">
                        <img src="{{ \App\Support\Barcode::qrDataUri($publicUrl, 160) }}" alt="QR" class="size-32 rounded-lg bg-white p-1">
                        <div class="min-w-0 flex-1 space-y-2 text-sm">
                            <input readonly value="{{ $publicUrl }}" class="input !py-1 text-xs" dir="ltr" onclick="this.select()" id="pubUrl">
                            <div class="flex flex-wrap gap-2">
                                <button type="button" class="btn btn-ghost !px-3 !py-1 text-xs" onclick="navigator.clipboard.writeText(document.getElementById('pubUrl').value); this.textContent = 'تم النسخ ✓'">نسخ الرابط</button>
                                @if ($wa = $q->whatsappUrl())<a href="{{ $wa }}" target="_blank" class="btn btn-ghost !px-3 !py-1 text-xs">واتساب</a>@endif
                                <a href="{{ $publicUrl }}" target="_blank" class="btn btn-ghost !px-3 !py-1 text-xs">فتح</a>
                            </div>
                            @if ($q->canRespond())<div class="text-xs text-slate-500">يمكن للعميل قبول العرض أو رفضه من الرابط.</div>@endif
                        </div>
                    </div>
                </section>
            @endif

            <section data-panel="terms" role="tabpanel" hidden class="space-y-4 text-sm">
                <div><div class="mb-1 font-semibold">ملاحظات</div>@if ($q->notes){!! nl2br(e($q->notes)) !!}@else<span class="text-slate-500">—</span>@endif</div>
                <div><div class="mb-1 font-semibold">الشروط</div>@if ($q->terms)<div class="text-slate-500">{!! nl2br(e($q->terms)) !!}</div>@else<span class="text-slate-500">—</span>@endif</div>
                @if ($q->isEditable())<a href="{{ route('quotations.edit', $q) }}" class="btn btn-ghost !px-3 !py-1 text-xs">تعديل</a>@endif
            </section>
        </div>

        <div class="space-y-4">
            <div class="card text-sm">
                <div class="mb-2 font-semibold">التفاصيل</div>
                <dl class="grid grid-cols-[auto_1fr] gap-x-4 gap-y-1.5">
                    <dt class="text-slate-500">رقم العرض</dt><dd dir="ltr" class="text-start">{{ $q->number }}</dd>
                    @if ($q->order_number)<dt class="text-slate-500">أمر البيع</dt><dd dir="ltr" class="text-start">{{ $q->order_number }}</dd>@endif
                    <dt class="text-slate-500">الفرع</dt><dd>{{ $q->branch->name }}</dd>
                    <dt class="text-slate-500">المستودع</dt><dd>{{ $q->location?->name ?? '—' }}</dd>
                    <dt class="text-slate-500">التاريخ</dt><dd class="tabular-nums">{{ $q->issued_on->format('Y-m-d') }}</dd>
                    <dt class="text-slate-500">أنشأه</dt><dd>{{ $q->user?->name }}</dd>
                    @if ($q->orderedBy)<dt class="text-slate-500">{{ $isDraftOrder ? 'حوّله لأمر' : 'أكّده' }}</dt><dd>{{ $q->orderedBy->name }}</dd>@endif
                    @if ($q->source)<dt class="text-slate-500">منسوخ من</dt><dd><a href="{{ route('quotations.show', $q->source) }}" class="hover:underline" dir="ltr">{{ $q->source->number }}</a></dd>@endif
                    @if ($q->invoices->isNotEmpty())<dt class="text-slate-500">{{ $q->invoices->count() > 1 ? 'الفواتير' : 'الفاتورة' }}</dt>
                        <dd>@foreach ($q->invoices as $inv)<div><a href="{{ route('invoices.show', $inv) }}" class="font-medium hover:underline" dir="ltr">{{ $inv->number }}</a> <span class="text-xs text-slate-500 tabular-nums">{{ $f($inv->total) }}</span></div>@endforeach</dd>@endif
                </dl>
            </div>

            <div class="card flex flex-wrap gap-2 text-sm">
                @if (in_array($q->status, ['draft', 'sent'], true) && ! $q->isExpired())
                    <form method="POST" action="{{ route('quotations.accept', $q) }}">@csrf<button class="btn btn-ghost">العميل وافق</button></form>
                @endif
                @if ($isOpen)
                    <button type="button" class="btn btn-ghost" onclick="openReason('reject')">العميل رفض</button>
                @endif
                @if (! in_array($q->status, ['invoiced', 'cancelled'], true))
                    <button type="button" class="btn btn-ghost text-rose-600" onclick="openReason('cancel')">{{ $q->status === 'ordered' ? 'إلغاء الأمر وفك الحجز' : ($isDraftOrder ? 'إلغاء الأمر' : 'إلغاء') }}</button>
                @endif
                <form method="POST" action="{{ route('quotations.duplicate', $q) }}">@csrf<button class="btn btn-ghost">نسخ لعرض جديد</button></form>
            </div>
        </div>
    </div>

    {{-- تأكيد كأمر بيع --}}
    <dialog id="dlg-confirm" class="{{ $dlgClass }}">
        <form method="POST" action="{{ route('quotations.confirm', $q) }}" class="space-y-4 p-6">
            @csrf
            <div class="flex items-center justify-between"><h3 class="text-lg font-bold">تأكيد أمر بيع</h3><button type="button" class="text-slate-400" onclick="this.closest('dialog').close()" aria-label="إغلاق">✕</button></div>
            <p class="text-sm text-slate-500">يأخذ رقم أمر بيع، وتُحجز الكميات في المستودع فلا تُباع من نقطة البيع لغير هذا العميل حتى الفوترة أو الإلغاء.</p>
            <div class="grid gap-3 sm:grid-cols-2">
                <div><label class="label" for="cf-loc">الحجز من</label><select id="cf-loc" name="location_id" class="input">@foreach ($locations as $l)<option value="{{ $l->id }}" @selected($q->location_id === $l->id)>{{ $l->name }}</option>@endforeach</select></div>
                <div><label class="label" for="cf-date">تاريخ التسليم</label><input id="cf-date" type="date" name="delivery_on" class="input" min="{{ now($tz)->toDateString() }}" value="{{ $q->delivery_on && $q->delivery_on->toDateString() >= now($tz)->toDateString() ? $q->delivery_on->toDateString() : '' }}"></div>
            </div>
            <div class="flex justify-end gap-2 border-t border-slate-200 pt-4 dark:border-slate-800"><button type="button" class="btn btn-ghost" onclick="this.closest('dialog').close()">إلغاء</button><button class="btn btn-primary">تأكيد وحجز</button></div>
        </form>
    </dialog>

    {{-- إصدار الفاتورة --}}
    <dialog id="dlg-invoice" class="{{ $dlgClass }}">
        <form method="POST" action="{{ route('quotations.invoice', $q) }}" class="space-y-4 p-6" id="invForm">
            @csrf
            <div class="flex items-center justify-between"><h3 class="text-lg font-bold">إصدار فاتورة {{ $q->displayNumber() }}</h3><button type="button" class="text-slate-400" onclick="this.closest('dialog').close()" aria-label="إغلاق">✕</button></div>
            @if ($q->status === 'ordered')
                <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="partial" value="1" id="iv-partial" class="size-4"> تسليم جزئي (فاتورة لجزء من الأمر والباقي يبقى محجوزًا)</label>
                <div id="iv-lines" hidden class="max-h-56 overflow-y-auto rounded-xl border border-slate-200 dark:border-slate-700">
                    <table class="w-full text-sm">
                        <thead><tr class="text-xs text-slate-500"><th class="p-2 text-start">الصنف</th><th class="p-2 text-end">الباقي</th><th class="w-28 p-2">يُسلَّم الآن</th></tr></thead>
                        <tbody>
                        @foreach ($q->items as $i)
                            <tr class="border-t border-slate-100 dark:border-slate-800">
                                <td class="p-2">{{ $i->name }}</td>
                                <td class="p-2 text-end tabular-nums">{{ $n($i->remaining()) }}{{ $i->unitSuffix() }}</td>
                                <td class="p-2"><input name="quantities[{{ $i->id }}]" type="number" step="any" min="0" max="{{ $i->remaining() }}" value="{{ $i->remaining() }}" class="input !py-1 tabular-nums" dir="ltr"
                                    data-unit-total="{{ (float) $i->quantity > 0 ? (float) $i->line_total / (float) $i->quantity : 0 }}" @disabled($i->remaining() <= 0)></td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
            <div class="flex items-center justify-between rounded-xl bg-slate-50 p-3 dark:bg-slate-800/60"><span class="text-sm text-slate-500">إجمالي الفاتورة</span><b class="text-xl tabular-nums" id="iv-total">{{ $f($remainingTotal) }}</b></div>
            @if ($registers->whereNotNull('openSession')->isEmpty())
                <div class="rounded-xl border border-amber-300 bg-amber-50 p-3 text-sm text-amber-800 dark:border-amber-800 dark:bg-amber-950/40 dark:text-amber-300">لا توجد وردية مفتوحة على صناديق فرع {{ $q->branch->name }} — افتح وردية أولًا من <a href="{{ route('sessions.index') }}" class="underline">الورديات</a>.</div>
            @endif
            <div class="grid gap-3 sm:grid-cols-2">
                <div><label class="label" for="iv-reg">الصندوق</label><select id="iv-reg" name="cash_register_id" class="input" required>@foreach ($registers as $r)<option value="{{ $r->id }}" @disabled(! $r->openSession)>{{ $r->name }}{{ $r->openSession ? '' : ' (بدون وردية)' }}</option>@endforeach</select></div>
                <div><label class="label" for="iv-type">نوع الفاتورة</label><select id="iv-type" name="type" class="input"><option value="simplified">مبسطة</option><option value="standard" @selected($q->party?->vat_number) @disabled(! $q->party?->vat_number)>ضريبية (للمنشآت)</option></select></div>
                @if ($depositAvailable > 0)
                    <div class="sm:col-span-2"><label class="label" for="iv-dep">من العربون (المتاح {{ $f($depositAvailable) }})</label><input id="iv-dep" name="deposit_amount" type="number" step="0.01" min="0" max="{{ min($depositAvailable, $remainingTotal) }}" value="{{ min($orderDeposit > 0 ? $orderDeposit : $depositAvailable, $depositAvailable, $remainingTotal) }}" class="input tabular-nums" dir="ltr">
                        @if ($orderDeposit > 0 && $depositAvailable > $orderDeposit)<div class="mt-1 text-xs text-slate-500">عربون هذا الطلب {{ $f($orderDeposit) }}، والباقي عربونات أخرى للعميل.</div>@endif</div>
                @endif
                <div><label class="label" for="iv-method">الباقي <b id="iv-rest" class="tabular-nums"></b> بـ</label><select id="iv-method" name="method" class="input">
                    @foreach (\App\Models\CashMovement::METHODS as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach
                    @if ($q->party)<option value="credit">آجل على العميل</option>@endif
                </select></div>
                <div data-m="cash"><label class="label" for="iv-tend">المستلم نقدًا (للباقي)</label><input id="iv-tend" name="tendered" type="number" step="0.01" min="0" class="input tabular-nums" dir="ltr"></div>
                <div data-m="card"><label class="label" for="iv-tid">جهاز الشبكة</label><select id="iv-tid" name="payment_terminal_id" class="input">@foreach ($terminals->where('branch_id', $q->branch_id) as $t)<option value="{{ $t->id }}">{{ $t->name }} · TID {{ $t->terminal_id }}</option>@endforeach</select></div>
                <div data-m="transfer"><label class="label" for="iv-acc">الحساب المحوَّل إليه</label><select id="iv-acc" name="financial_account_id" class="input">@foreach ($accounts as $a)<option value="{{ $a->id }}">{{ $a->name }}</option>@endforeach</select></div>
                <div data-m="card transfer"><label class="label" for="iv-ref">رقم العملية / التحويل</label><input id="iv-ref" name="reference" class="input" dir="ltr" maxlength="100"></div>
            </div>
            <p class="text-xs text-slate-500">الفاتورة تصدر بالأسعار المثبتة في العرض، والمخزون يُخصم من {{ $q->location?->name ?? 'مستودع الصندوق' }}.</p>
            <div class="flex justify-end gap-2 border-t border-slate-200 pt-4 dark:border-slate-800"><button type="button" class="btn btn-ghost" onclick="this.closest('dialog').close()">إلغاء</button><button class="btn btn-primary">إصدار الفاتورة</button></div>
        </form>
    </dialog>

    {{-- قبض عربون على الطلب --}}
    @if ($q->party)
        <dialog id="dlg-deposit" class="{{ $dlgClass }}">
            <form method="POST" action="{{ route('deposits.store') }}" class="space-y-4 p-6">
                @csrf
                <input type="hidden" name="party_id" value="{{ $q->party_id }}"><input type="hidden" name="quotation_id" value="{{ $q->id }}">
                <input type="hidden" name="purpose" value="{{ ($q->order_number ? 'أمر بيع ' : 'عرض سعر ').$q->displayNumber() }}">
                <div class="flex items-center justify-between"><h3 class="text-lg font-bold">قبض عربون — {{ $q->party->name }}</h3><button type="button" class="text-slate-400" onclick="this.closest('dialog').close()" aria-label="إغلاق">✕</button></div>
                <div class="grid gap-3 sm:grid-cols-2">
                    <div><label class="label" for="qd-amount">المبلغ</label><input id="qd-amount" name="amount" type="number" step="0.01" min="0.01" class="input text-lg tabular-nums" dir="ltr" required value="{{ round(max(0, (float) $q->total - $orderDeposit) / 2, 2) }}"></div>
                    <div><label class="label" for="qd-exp">صالح حتى</label><input id="qd-exp" name="expires_on" type="date" class="input" min="{{ now($tz)->toDateString() }}"></div>
                    @include('partials.pay-fields', ['prefix' => 'qd', 'registers' => $allRegisters])
                </div>
                <p class="text-xs text-slate-500">يُخصم هذا العربون أولًا عند إصدار فاتورة الطلب.@if ($q->establishment?->vat_number ?? auth()->user()->establishment->vat_number) تصدر له فاتورة دفعة مقدمة ضريبية، والفاتورة النهائية تخصمها.@endif</p>
                <div class="flex justify-end gap-2 border-t border-slate-200 pt-4 dark:border-slate-800"><button type="button" class="btn btn-ghost" onclick="this.closest('dialog').close()">إلغاء</button><button class="btn btn-primary">قبض وطباعة السند</button></div>
            </form>
        </dialog>
    @endif

    {{-- رفض / إلغاء مع السبب --}}
    <dialog id="dlg-reason" class="{{ $dlgClass }}">
        <form method="POST" class="space-y-4 p-6" id="reasonForm">
            @csrf
            <div class="flex items-center justify-between"><h3 class="text-lg font-bold" id="reasonTitle"></h3><button type="button" class="text-slate-400" onclick="this.closest('dialog').close()" aria-label="إغلاق">✕</button></div>
            <div><label class="label" for="rs-reason">السبب</label><input id="rs-reason" name="reason" class="input" maxlength="255" placeholder="مثال: السعر أعلى من المنافس"></div>
            <div class="flex justify-end gap-2 border-t border-slate-200 pt-4 dark:border-slate-800"><button type="button" class="btn btn-ghost" onclick="this.closest('dialog').close()">رجوع</button><button class="btn btn-primary">تأكيد</button></div>
        </form>
    </dialog>

    <script>
        function openReason(kind) {
            const f = document.getElementById('reasonForm');
            f.action = kind === 'reject' ? @js(route('quotations.reject', $q)) : @js(route('quotations.cancel', $q));
            document.getElementById('reasonTitle').textContent = kind === 'reject' ? 'تسجيل رفض العميل' : @js($q->status === 'ordered' ? 'إلغاء أمر البيع وفك الحجز' : 'إلغاء العرض');
            f.closest('dialog').showModal();
        }
        (() => {
            const full = {{ $remainingTotal }}, dep = document.getElementById('iv-dep'), method = document.getElementById('iv-method');
            const partial = document.getElementById('iv-partial'), qtys = [...document.querySelectorAll('#iv-lines input')];
            const total = () => partial?.checked ? Math.round(qtys.reduce((t, i) => t + (+i.value || 0) * +i.dataset.unitTotal, 0) * 100) / 100 : full;
            const sync = () => {
                if (partial) document.getElementById('iv-lines').hidden = !partial.checked;
                document.getElementById('iv-total').textContent = total().toFixed(2);
                const rest = Math.max(0, total() - (+dep?.value || 0));
                document.getElementById('iv-rest').textContent = rest.toFixed(2);
                method.disabled = rest <= 0;
                document.querySelectorAll('#invForm [data-m]').forEach(el => {
                    el.hidden = rest <= 0 || !el.dataset.m.split(' ').includes(method.value);
                    el.querySelectorAll('input,select').forEach(i => i.disabled = el.hidden);
                });
            };
            dep?.addEventListener('input', sync); method.addEventListener('change', sync); partial?.addEventListener('change', sync);
            qtys.forEach(i => i.addEventListener('input', sync)); sync();
        })();
    </script>
    @if (session('print_deposit'))<script>addEventListener('DOMContentLoaded', () => window.open(@js(route('deposits.voucher', session('print_deposit'), false)), '_blank'))</script>@endif
</x-layouts.app>
