@php
    use App\Models\Purchase;
    $f = fn ($v) => number_format((float) $v, 2);
    $q = fn ($v) => rtrim(rtrim(number_format((float) $v, 3, '.', ''), '0'), '.');
    $tz = config('app.display_timezone');
    $isReturn = $p->isReturn();
    $statusLabels = ['paid' => 'مدفوعة', 'partial' => 'مدفوعة جزئيًا', 'unpaid' => 'آجل', 'credit' => 'خصم من رصيد المورد'];
@endphp
<x-layouts.app :title="($isReturn ? __('مردود مشتريات') : __('فاتورة مشتريات')).' '.$p->number">
    <x-slot:actions>
        <a href="{{ route('purchases.voucher', $p) }}" target="_blank" class="btn btn-ghost">{{ $isReturn ? __('طباعة إشعار المردود') : __('طباعة الفاتورة') }}</a>
        @if (! $isReturn && $p->status === 'received')<a href="{{ route('labels.index', ['purchase' => $p->id]) }}" class="btn btn-ghost">{{ __('ملصقات الأصناف') }}</a>@endif
        @if ($canReturn)<button type="button" class="btn btn-primary" onclick="document.getElementById('dlg-return').showModal()">{{ __('مردود مشتريات') }}</button>@endif
    </x-slot:actions>

    <div class="mb-4 grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
        <div class="card !p-5">
            <div class="text-xs font-medium text-slate-500">{{ $isReturn ? __('قيمة المردود') : __('إجمالي الفاتورة') }}</div>
            <div @class(['mt-2 text-3xl font-bold tabular-nums', 'text-rose-600 dark:text-rose-400' => $isReturn])>{{ $f($p->total) }}</div>
            <div class="mt-1 text-xs text-slate-500 tabular-nums">{{ __('قبل الضريبة') }} {{ $f($p->subtotal) }} · {{ __('ضريبة') }} {{ $f($p->vat) }}</div>
        </div>
        <div class="card !p-5">
            <div class="text-xs font-medium text-slate-500">{{ $isReturn ? __('التسوية') : __('الدفع') }}</div>
            <div class="mt-2"><span @class(['badge', 'badge-good' => $p->payment_status === 'paid', 'badge-warn' => in_array($p->payment_status, ['partial', 'unpaid']), 'badge' => $p->payment_status === 'credit'])>{{ __($isReturn ? Purchase::REFUND_METHODS[$p->refund_method] ?? '—' : $statusLabels[$p->payment_status] ?? $p->payment_status) }}</span></div>
            @unless ($isReturn)<div class="mt-2 text-xs text-slate-500 tabular-nums">{{ __('مدفوع') }} {{ $f($p->paid) }} · {{ __('متبقي') }} {{ $f($p->total - $p->paid) }}</div>@if ($p->advance_applied > 0)<div class="text-xs text-slate-500 tabular-nums">{{ __('منها خصم من الدفعة المقدمة') }} {{ $f($p->advance_applied) }}</div>@endif @endunless
        </div>
        <div class="card !p-5">
            <div class="text-xs font-medium text-slate-500">{{ __('المورد') }}</div>
            <div class="mt-2 font-bold"><a href="{{ route('parties.show', $p->supplier) }}" class="hover:underline">{{ $p->supplier->name }}</a></div>
            <div class="mt-1 text-xs text-slate-500 tabular-nums">@if ($p->supplier->vat_number)<span dir="ltr">{{ $p->supplier->vat_number }}</span> · @endif {{ __('رصيده') }} <bdi dir="ltr">{{ $f($p->supplier->balance) }}</bdi> <span class="text-slate-400">({{ __('السالب مستحق له') }})</span></div>
        </div>
        <div class="card !p-5">
            <div class="text-xs font-medium text-slate-500">{{ $isReturn ? __('خرج من') : __('استلم في') }}</div>
            <div class="mt-2 font-bold">{{ $p->location->branch->name }} · {{ $p->location->name }}</div>
            <div class="mt-1 text-xs text-slate-500 tabular-nums">{{ $p->purchase_date->format('Y-m-d') }} · {{ $p->user->name }}</div>
        </div>
    </div>

    @php
        $details = array_filter([
            $p->order ? [__('أمر الشراء'), '<a href="'.route('purchase-orders.show', $p->order).'" class="font-semibold underline" dir="ltr">'.e($p->order->number).'</a> — '.e(__(\App\Models\PurchaseOrder::STATUSES[$p->order->status]))] : null,
            $isReturn ? [__('الفاتورة الأصلية'), '<a href="'.route('purchases.show', $p->original).'" dir="ltr" class="font-medium underline">'.e($p->original->number).'</a>'] : null,
            $isReturn ? [__('سبب المردود'), e(__(Purchase::RETURN_REASONS[$p->return_reason] ?? $p->return_reason))] : null,
            $p->supplier_invoice_number ? [$isReturn ? __('مرجع المورد (إشعار دائن)') : __('رقم فاتورة المورد'), '<span dir="ltr">'.e($p->supplier_invoice_number).'</span>'] : null,
            [__('تاريخ الشراء'), '<span dir="ltr">'.$p->purchase_date->format('Y-m-d').'</span>'],
            [__('أدخلها'), e($p->user->name).' · <span dir="ltr">'.$p->created_at->timezone($tz)->format('Y-m-d H:i').'</span>'],
            [__('الموقع'), e($p->location->branch->name.' · '.$p->location->name)],
            $p->notes ? [__('ملاحظات'), e($p->notes)] : null,
        ]);
    @endphp
    <div class="card min-w-0 !pt-2" data-tabs="purchase">
        <div class="tabs mb-4" role="tablist" aria-label="{{ __('أقسام :n', ['n' => $p->number]) }}">
            <button type="button" role="tab" class="tab" data-tab="items">{{ __('الأصناف') }} <span class="tab-count">{{ $p->items->count() }}</span></button>
            <button type="button" role="tab" class="tab" data-tab="payments">{{ $isReturn ? __('الاسترداد') : __('المدفوعات') }} <span class="tab-count">{{ $p->movements->count() }}</span></button>
            @unless ($isReturn)<button type="button" role="tab" class="tab" data-tab="returns">{{ __('المرتجعات') }} <span class="tab-count">{{ $p->returns->count() }}</span></button>@endunless
            <button type="button" role="tab" class="tab" data-tab="details">{{ __('التفاصيل') }}</button>
        </div>

        <section data-panel="items" role="tabpanel" class="overflow-x-auto">
            <table class="table">
                <thead><tr><th>{{ __('الصنف') }}</th><th class="text-end">{{ __('الكمية') }}</th><th>{{ __('الوحدة') }}</th><th class="text-end">{{ __('التكلفة') }}</th><th class="text-end">{{ __('الضريبة') }}</th><th class="text-end">{{ __('الإجمالي') }}</th>@unless ($isReturn)<th class="text-end">{{ __('المرتجع') }}</th>@endunless</tr></thead>
                <tbody>
                @foreach ($p->items as $i)
                    <tr>
                        <td><div class="font-medium">{{ $i->product->name }}</div><div class="text-xs text-slate-500" dir="ltr">{{ $i->product->sku }}</div>@if ($i->batch_no)<div class="text-xs text-slate-500">{{ __('دفعة') }} <span dir="ltr">{{ $i->batch_no }}</span> · {{ __('ينتهي') }} <bdi dir="ltr">{{ $i->expires_on?->format('Y-m-d') }}</bdi></div>@endif
                            @if ($i->serials)<details class="mt-1 text-xs"><summary class="cursor-pointer text-slate-500">{{ __(':n رقم تسلسلي', ['n' => count($i->serials)]) }}</summary><div class="mt-1 flex flex-wrap gap-1" dir="ltr">@foreach ($i->serials as $sn)<a href="{{ route('serials.show', ['serial' => $sn]) }}" class="badge font-mono hover:underline">{{ $sn }}</a>@endforeach</div></details>@endif</td>
                        <td class="text-end tabular-nums">{{ $q($i->quantity) }}</td>
                        <td class="text-slate-500">{{ $i->unit_name }}</td>
                        <td class="text-end tabular-nums">{{ number_format((float) $i->unit_cost, 2) }}</td>
                        <td class="text-end tabular-nums text-slate-500">{{ $f($i->vat) }} <span class="text-xs">({{ (float) $i->vat_rate }}%)</span></td>
                        <td class="text-end font-semibold tabular-nums">{{ $f($i->line_total) }}</td>
                        @unless ($isReturn)<td class="text-end tabular-nums {{ ($returned[$i->id] ?? 0) > 0 ? 'text-rose-600 dark:text-rose-400' : 'text-slate-400' }}">{{ ($returned[$i->id] ?? 0) > 0 ? $q($returned[$i->id]) : '—' }}</td>@endunless
                    </tr>
                @endforeach
                </tbody>
                <tfoot>
                    <tr class="text-slate-500"><td colspan="5">{{ __('قبل الضريبة') }}</td><td class="text-end tabular-nums">{{ $f($p->subtotal) }}</td>@unless ($isReturn)<td></td>@endunless</tr>
                    <tr class="text-slate-500"><td colspan="5">{{ __('الضريبة') }}</td><td class="text-end tabular-nums">{{ $f($p->vat) }}</td>@unless ($isReturn)<td></td>@endunless</tr>
                    <tr class="font-bold"><td colspan="5">{{ __('الإجمالي') }}</td><td class="text-end tabular-nums">{{ $f($p->total) }}</td>@unless ($isReturn)<td></td>@endunless</tr>
                </tfoot>
            </table>
        </section>

        <section data-panel="payments" role="tabpanel" hidden>
            @forelse ($p->movements as $m)
                <div class="flex items-start justify-between gap-3 border-b border-slate-100 py-2.5 text-sm last:border-0 dark:border-slate-800">
                    <span>{{ __(\App\Models\CashMovement::VOUCHER_METHODS[$m->method]) }} · <span class="text-slate-500">{{ $m->financialAccount->name }}</span>
                        <div class="text-xs text-slate-500"><bdi dir="ltr">{{ $m->created_at->timezone($tz)->format('Y-m-d H:i') }}</bdi>@if ($m->reference) · <span dir="ltr">{{ $m->reference }}</span>@endif</div></span>
                    <span @class(['font-semibold tabular-nums', 'text-emerald-600 dark:text-emerald-400' => $m->direction === 'in'])>{{ $m->direction === 'in' ? '+' : '−' }}{{ $f($m->amount) }}</span>
                </div>
            @empty
                <div class="py-6 text-center text-sm text-slate-500">{{ $isReturn ? __('خُصم المبلغ من رصيد المورد بدون حركة نقدية.') : __('لا مدفوعات — الفاتورة آجلة على المورد.') }}</div>
            @endforelse
            @unless ($isReturn)
                <div class="mt-3 flex flex-wrap justify-between gap-2 rounded-xl bg-slate-50 p-3 text-sm tabular-nums dark:bg-slate-800/60">
                    <span>{{ __('مدفوع') }} <b>{{ $f($p->paid) }}</b></span><span>{{ __('متبقي') }} <b @class(['text-amber-600' => $p->total - $p->paid > 0.005])>{{ $f($p->total - $p->paid) }}</b></span>
                    @if ($p->total - $p->paid > 0.005)<a href="{{ route('parties.show', $p->supplier) }}" class="underline">{{ __('سداد من صفحة المورد') }}</a>@endif
                </div>
            @endunless
        </section>

        @unless ($isReturn)
            <section data-panel="returns" role="tabpanel" hidden>
                @forelse ($p->returns as $r)
                    <a href="{{ route('purchases.show', $r) }}" class="flex justify-between border-b border-slate-100 py-2.5 text-sm last:border-0 hover:underline dark:border-slate-800">
                        <span><span dir="ltr" class="font-medium">{{ $r->number }}</span><div class="text-xs text-slate-500">{{ $r->purchase_date->format('Y-m-d') }} · {{ __(Purchase::RETURN_REASONS[$r->return_reason] ?? '') }}</div></span>
                        <span class="font-semibold tabular-nums text-rose-600 dark:text-rose-400"><bdi dir="ltr">-{{ $f($r->total) }}</bdi></span>
                    </a>
                @empty
                    <div class="py-6 text-center text-sm text-slate-500">{{ __('لا توجد مرتجعات على هذه الفاتورة.') }}@if ($canReturn) <button type="button" class="underline" onclick="document.getElementById('dlg-return').showModal()">{{ __('مردود مشتريات') }}</button>@endif</div>
                @endforelse
            </section>
        @endunless

        <section data-panel="details" role="tabpanel" hidden>
            <dl class="grid gap-x-6 gap-y-3 text-sm sm:grid-cols-2">
                @foreach ($details as [$label, $html])
                    <div class="border-b border-slate-100 pb-2 dark:border-slate-800"><dt class="text-xs text-slate-500">{{ $label }}</dt><dd class="mt-0.5">{!! $html !!}</dd></div>
                @endforeach
            </dl>
        </section>
    </div>

    @if ($canReturn)
        <dialog id="dlg-return" class="m-auto w-full max-w-3xl rounded-2xl border border-slate-200 bg-white p-0 text-slate-800 shadow-2xl backdrop:bg-black/50 backdrop:backdrop-blur-sm dark:border-slate-800 dark:bg-slate-900 dark:text-slate-100">
            <form method="POST" action="{{ route('purchases.returns', $p) }}" class="max-h-[90vh] space-y-4 overflow-y-auto p-6">
                @csrf
                <div class="flex items-center justify-between"><h3 class="text-lg font-bold">{{ __('مردود مشتريات من :n', ['n' => $p->number]) }}</h3><button type="button" class="text-slate-400 hover:text-slate-900 dark:hover:text-white" onclick="this.closest('dialog').close()" aria-label="{{ __('إغلاق') }}">✕</button></div>
                <div class="overflow-x-auto">
                    <table class="table">
                        <thead><tr><th>{{ __('الصنف') }}</th><th class="hidden text-end sm:table-cell">{{ __('المشترى') }}</th><th class="text-end">{{ __('المتبقي') }}</th><th class="text-end">{{ __('المتوفر') }}</th><th class="w-28">{{ __('المردود') }}</th></tr></thead>
                        <tbody>
                        @foreach ($p->items as $i)
                            @php $left = round((float) $i->quantity - ($returned[$i->id] ?? 0), 3); $avail = (float) ($stock[$i->product_id] ?? 0) / max(1, (float) $i->unit_factor); @endphp
                            <tr>
                                <td class="min-w-28"><div class="font-medium">{{ $i->product->name }}</div><div class="text-xs text-slate-500">{{ $i->unit_name }} · {{ number_format((float) $i->unit_cost, 2) }} + {{ (float) $i->vat_rate }}%</div></td>
                                <td class="hidden text-end tabular-nums sm:table-cell">{{ $q($i->quantity) }}</td>
                                <td class="text-end tabular-nums">{{ $q($left) }}</td>
                                <td @class(['text-end tabular-nums', 'text-rose-600 dark:text-rose-400' => $avail < $left])>{{ $q($avail) }}</td>
                                <td><input name="lines[{{ $i->id }}]" type="number" step="any" min="0" max="{{ min($left, max(0, $avail)) }}" class="input !w-20 text-center tabular-nums sm:!w-28" dir="ltr" placeholder="0" @disabled($left <= 0) data-cost="{{ (float) $i->unit_cost }}" data-vat="{{ (float) $i->vat_rate }}" oninput="retTotal()"></td>
                            </tr>
                            @if ($i->product->track_serials && ($serialsInStock[$i->product_id] ?? collect())->isNotEmpty())
                                <tr><td colspan="5" class="!pt-0"><div class="flex flex-wrap gap-1.5 rounded-lg bg-slate-50 p-2 text-xs dark:bg-slate-800/60" dir="ltr" data-ret-serials="{{ $i->id }}" data-factor="{{ max(1, (float) $i->unit_factor) }}">
                                    <span class="w-full text-slate-500" dir="rtl">{{ __('اختر القطع المردودة (بدون اختيار = الأقدم):') }}</span>
                                    @foreach ($serialsInStock[$i->product_id] as $sn)
                                        <label class="inline-flex items-center gap-1 rounded border border-slate-200 px-1.5 py-0.5 font-mono dark:border-slate-700"><input type="checkbox" name="serials[{{ $i->id }}][]" value="{{ $sn->serial }}" onchange="retSerial(this)"> {{ $sn->serial }}</label>
                                    @endforeach
                                </div></td></tr>
                            @endif
                        @endforeach
                        </tbody>
                    </table>
                </div>
                <div class="grid gap-3 sm:grid-cols-2">
                    <div><label class="label">{{ __('سبب المردود') }}</label><select name="reason" class="input" required>@foreach (Purchase::RETURN_REASONS as $k => $l)<option value="{{ $k }}">{{ __($l) }}</option>@endforeach</select></div>
                    <div><label class="label">{{ __('التسوية مع المورد') }}</label><select required name="refund_method" class="input" onchange="retMethod(this.value)">@foreach (Purchase::REFUND_METHODS as $k => $l)<option value="{{ $k }}">{{ __($l) }}</option>@endforeach</select></div>
                    <div data-for="cash" class="hidden"><label class="label">{{ __('الصندوق المستلم') }}</label><select name="cash_register_id" class="input">@foreach ($registers as $r)<option value="{{ $r->id }}">{{ $r->name }}</option>@endforeach</select></div>
                    <div data-for="transfer" class="hidden"><label class="label">{{ __('الحساب المستلم') }}</label><select name="financial_account_id" class="input">@foreach ($accounts as $a)<option value="{{ $a->id }}">{{ $a->name }}</option>@endforeach</select></div>
                    <div data-for="transfer" class="hidden"><label class="label">{{ __('رقم التحويل') }}</label><input name="reference" class="input" dir="ltr" maxlength="100"></div>
                    <div><label class="label">{{ __('مرجع المورد (إشعار دائن)') }}</label><input name="supplier_reference" class="input" dir="ltr" maxlength="50"></div>
                    <div><label class="label">{{ __('تاريخ المردود') }}</label><input name="return_date" type="date" class="input" value="{{ now($tz)->toDateString() }}" max="{{ now($tz)->toDateString() }}"></div>
                    <div class="sm:col-span-2"><label class="label">{{ __('ملاحظات') }}</label><input name="notes" class="input" maxlength="500" placeholder="{{ __('مثال: وصل الكرتون مكسورًا') }}"></div>
                </div>
                <div class="flex flex-wrap items-center justify-between gap-2 border-t border-slate-200 pt-4 dark:border-slate-800">
                    <div class="text-sm">{{ __('قيمة المردود:') }} <b id="retTotal" class="tabular-nums">0.00</b> <span class="text-xs text-slate-500">{{ __('شامل الضريبة') }}</span></div>
                    <div class="flex gap-2"><button type="button" class="btn btn-ghost" onclick="this.closest('dialog').close()">{{ __('إلغاء') }}</button><button class="btn btn-primary">{{ __('إصدار إشعار المردود') }}</button></div>
                </div>
                <p class="text-xs text-slate-500">{{ __('يخرج من :loc (موقع الاستلام نفسه) بتكلفة الشراء، ويُعدّل متوسط التكلفة، ويدخل في إقرار الضريبة كتخفيض لضريبة المدخلات.', ['loc' => $p->location->branch->name.' · '.$p->location->name]) }}</p>
            </form>
        </dialog>
        @if ($errors->any())<script>addEventListener('DOMContentLoaded', () => document.getElementById('dlg-return').showModal())</script>@endif
        <script>
            // اختيار القطع يحدد كمية المردود (القطع بالوحدة الأساسية)
            function retSerial(cb) {
                const box = cb.closest('[data-ret-serials]'), input = document.querySelector(`#dlg-return [name="lines[${box.dataset.retSerials}]"]`);
                input.value = (box.querySelectorAll('input:checked').length / box.dataset.factor) || '';
                retTotal();
            }
            function retTotal() {
                let t = 0;
                document.querySelectorAll('#dlg-return [data-cost]').forEach(i => { const n = Math.round((parseFloat(i.value) || 0) * i.dataset.cost * 100) / 100; t += n + Math.round(n * i.dataset.vat) / 100; });
                document.getElementById('retTotal').textContent = t.toLocaleString('en', {minimumFractionDigits: 2, maximumFractionDigits: 2});
            }
            function retMethod(v) { document.querySelectorAll('#dlg-return [data-for]').forEach(el => el.classList.toggle('hidden', el.dataset.for !== v)); }
        </script>
    @endif
</x-layouts.app>
