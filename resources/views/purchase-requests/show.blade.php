@php
    use App\Models\PurchaseRequest as PR;
    $qty = fn ($v) => rtrim(rtrim(number_format((float) $v, 3), '0'), '.');
    $tz = config('app.display_timezone');
    $canApprove = $reviewer && $req->status === 'pending';
@endphp
<x-layouts.app :title="__('طلب شراء').' '.$req->number">
    <x-slot:actions>
        <a href="{{ route('purchase-requests.index') }}" class="btn btn-ghost">{{ __('رجوع') }}</a>
        @if ($reviewer && $req->status === 'approved')
            <a href="{{ route('purchase-orders.create', ['requests' => [$req->id]]) }}" class="btn btn-primary">{{ __('إنشاء أمر شراء') }}</a>
        @endif
        @if ($req->forCustomer() && ! in_array($req->status, ['rejected', 'cancelled'], true))
            <button type="button" class="btn btn-ghost" onclick="window.printDialog ? window.printDialog.open(@js(route('purchase-requests.slip', $req))) : window.open(@js(route('purchase-requests.slip', $req)))">{{ __('طباعة إيصال العميل') }}</button>
        @endif
        @if ($reviewer && in_array($req->status, ['approved', 'ordered', 'transfer'], true))
            <form method="POST" action="{{ route('purchase-requests.arrived', $req) }}" onsubmit="return confirm(@js($req->forCustomer() ? __('تسجيل وصول الصنف وإبلاغ العميل؟') : __('تسجيل وصول الصنف؟')))">@csrf<button class="btn btn-ghost">{{ __('وصل الصنف') }}</button></form>
        @endif
        @if ($req->forCustomer() && $req->status === 'received')
            <form method="POST" action="{{ route('purchase-requests.delivered', $req) }}">@csrf<button class="btn btn-primary">{{ __('سُلّم للعميل') }}</button></form>
        @endif
        @if ($req->status === 'pending' && ($req->requested_by === auth()->id() || $reviewer))
            <form method="POST" action="{{ route('purchase-requests.cancel', $req) }}" onsubmit="return confirm(@js(__('إلغاء الطلب؟')))">@csrf<button class="btn btn-ghost text-rose-600">{{ __('إلغاء الطلب') }}</button></form>
        @endif
    </x-slot:actions>

    @if ($errors->any())<div class="mb-4 rounded-lg bg-rose-50 p-3 text-sm text-rose-700 dark:bg-rose-950 dark:text-rose-300">{{ $errors->first() }}</div>@endif

    {{-- مسار الحالة --}}
    @php
        $steps = ['pending' => 'تم الطلب', 'approved' => 'الاعتماد'] + ($req->transfer_request_id ? ['transfer' => 'طُلب من فرع'] : ['ordered' => 'أمر شراء للمورد']) + ['received' => 'وصل'] + ($req->forCustomer() ? ['delivered' => 'سُلّم للعميل'] : []);
        $at = array_search($req->status, array_keys($steps), true);
    @endphp
    <div class="card mb-4 !py-3">
        @if (in_array($req->status, ['rejected', 'cancelled'], true))
            <div class="flex flex-wrap items-center gap-2"><span class="badge {{ PR::TONES[$req->status] }}">{{ __(PR::STATUSES[$req->status]) }}</span>
                @if ($req->review_note)<span class="text-sm">{{ $req->review_note }}</span>@endif
                @if ($req->reviewer)<span class="text-xs text-slate-500">— {{ $req->reviewer->name }} · {{ $req->reviewed_at?->timezone($tz)->format('Y-m-d H:i') }}</span>@endif</div>
        @else
            <ol class="flex flex-wrap items-center gap-2 text-xs sm:text-sm">
                @foreach ($steps as $k => $l)
                    <li class="flex flex-1 items-center gap-2">
                        <span @class(['grid size-6 shrink-0 place-items-center rounded-full text-xs font-bold', 'bg-slate-900 text-white dark:bg-white dark:text-slate-900' => $loop->index <= $at, 'bg-slate-100 text-slate-400 dark:bg-slate-800' => $loop->index > $at])>{{ $loop->iteration }}</span>
                        <span @class(['whitespace-nowrap', 'font-semibold' => $loop->index === $at, 'text-slate-400' => $loop->index > $at])>{{ __($l) }}</span>
                        @unless ($loop->last)<span class="h-px flex-1 bg-slate-200 max-sm:hidden dark:bg-slate-700"></span>@endunless
                    </li>
                @endforeach
            </ol>
        @endif
    </div>

    <div class="grid gap-4 lg:grid-cols-3">
        <form method="POST" action="{{ route('purchase-requests.approve', $req) }}" class="card overflow-x-auto !p-0 lg:col-span-2" id="pr-approve">
            @csrf
            <div class="flex items-center justify-between border-b border-slate-100 p-4 dark:border-slate-800">
                <span class="font-semibold">{{ __('الأصناف') }} <span class="text-sm font-normal text-slate-400">{{ $req->items->count() }}</span></span>
                @if ($canApprove)<span class="text-xs text-slate-500">{{ __('عدّل «المعتمد» إن أردت كمية أقل (صفر = بدون)') }}</span>@endif
            </div>
            <table class="table max-sm:[&_td]:px-1.5 max-sm:[&_th]:px-1.5">
                <thead><tr><th>{{ __('الصنف') }}</th><th class="max-sm:hidden">{{ __('الوحدة') }}</th><th class="text-end">{{ __('المطلوب') }}</th><th class="text-end">{{ __('الرصيد') }}</th><th @class(['text-end', 'w-28' => $canApprove])>{{ __('المعتمد') }}</th></tr></thead>
                <tbody>
                    @foreach ($req->items as $i)
                        <tr>
                            <td>{{ $i->product->name }}<span class="text-xs text-slate-500 sm:hidden"> · {{ $i->unit_name }}</span>@if ($i->note)<div class="text-xs text-slate-500">{{ $i->note }}</div>@endif</td>
                            <td class="text-sm max-sm:hidden">{{ $i->unit_name }}</td>
                            <td class="text-end tabular-nums">{{ $qty($i->quantity) }}</td>
                            <td class="text-end tabular-nums text-slate-500">{{ $qty(($stock[$i->product_id] ?? 0) / max(1, $i->unit_factor)) }}</td>
                            <td class="text-end tabular-nums">
                                @if ($canApprove)
                                    <input name="quantities[{{ $i->id }}]" type="number" step="any" min="0" max="{{ $i->quantity }}" value="{{ $qty($i->quantity) }}" class="input !px-2 !py-1 text-end text-sm" dir="ltr" aria-label="{{ __('الكمية المعتمدة لـ :name', ['name' => $i->product->name]) }}">
                                @elseif (in_array($req->status, ['approved', 'ordered', 'transfer', 'received', 'delivered'], true))
                                    <span @class(['font-semibold', 'text-amber-600' => $i->approved_quantity !== null])>{{ $qty($i->finalQuantity()) }}</span>
                                @else — @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
            @if ($canApprove)
                <div class="grid gap-2 border-t border-slate-100 p-4 sm:grid-cols-[1fr_auto_auto] dark:border-slate-800">
                    <input name="review_note" class="input" maxlength="500" placeholder="{{ __('ملاحظة الاعتماد (اختياري)') }}">
                    <button class="btn btn-primary">{{ __('اعتماد') }}</button>
                    <button type="button" class="btn btn-ghost text-rose-600" onclick="document.getElementById('dlg-reject').showModal()">{{ __('رفض') }}</button>
                </div>
            @endif
        </form>

        <div class="space-y-4">
            <div class="card">
                <dl class="space-y-2 text-sm">
                    <div class="flex gap-2"><dt class="w-28 shrink-0 text-slate-500">{{ __('الحالة') }}</dt><dd><span class="badge {{ PR::TONES[$req->status] }}">{{ __(PR::STATUSES[$req->status]) }}</span>@if ($req->priority === 'urgent') <span class="badge badge-bad">{{ __('عاجل') }}</span>@endif</dd></div>
                    <div class="flex gap-2"><dt class="w-28 shrink-0 text-slate-500">{{ __('السبب') }}</dt><dd>{{ __(PR::REASONS[$req->reason] ?? PR::REASONS['restock']) }}</dd></div>
                    <div class="flex gap-2"><dt class="w-28 shrink-0 text-slate-500">{{ __('الموقع') }}</dt><dd>{{ $req->location->branch->name }} — {{ $req->location->name }}</dd></div>
                    <div class="flex gap-2"><dt class="w-28 shrink-0 text-slate-500">{{ __('الطالب') }}</dt><dd>{{ $req->requester->name }}{{ $req->source === 'app' ? ' ('.__('من التطبيق').')' : ($req->source === 'pos' ? ' ('.__('من نقطة البيع').')' : '') }}</dd></div>
                    <div class="flex gap-2"><dt class="w-28 shrink-0 text-slate-500">{{ __('التاريخ') }}</dt><dd class="tabular-nums">{{ $req->created_at->timezone($tz)->format('Y-m-d H:i') }}</dd></div>
                    <div class="flex gap-2"><dt class="w-28 shrink-0 text-slate-500">{{ __('مطلوب قبل') }}</dt><dd class="tabular-nums">{{ $req->needed_by?->toDateString() ?? '—' }}</dd></div>
                    @if ($req->notes)<div class="flex gap-2"><dt class="w-28 shrink-0 text-slate-500">{{ __('ملاحظات') }}</dt><dd class="whitespace-pre-line">{{ $req->notes }}</dd></div>@endif
                    @if ($req->reviewer && ! in_array($req->status, ['rejected', 'cancelled'], true))
                        <div class="flex gap-2"><dt class="w-28 shrink-0 text-slate-500">{{ __('اعتمده') }}</dt><dd>{{ $req->reviewer->name }} · <span class="tabular-nums">{{ $req->reviewed_at?->timezone($tz)->format('Y-m-d H:i') }}</span>@if ($req->review_note)<div class="text-slate-500">{{ $req->review_note }}</div>@endif</dd></div>
                    @endif
                    @if ($req->transferRequest)<div class="flex gap-2"><dt class="w-28 shrink-0 text-slate-500">{{ __('طلب التحويل') }}</dt><dd><a href="{{ route('transfer-requests.show', $req->transferRequest) }}" class="font-medium hover:underline" dir="ltr">{{ $req->transferRequest->number }}</a> · {{ $req->transferRequest->fromLocation->branch->name }} — {{ $req->transferRequest->fromLocation->name }} · {{ __(App\Models\TransferRequest::STATUSES[$req->transferRequest->status]) }}</dd></div>@endif
                    @if ($req->purchaseOrder)<div class="flex gap-2"><dt class="w-28 shrink-0 text-slate-500">{{ __('أمر الشراء') }}</dt><dd>@if ($reviewer)<a href="{{ route('purchase-orders.show', $req->purchaseOrder) }}" class="font-medium hover:underline" dir="ltr">{{ $req->purchaseOrder->number }}</a>@else<span dir="ltr">{{ $req->purchaseOrder->number }}</span>@endif · {{ __(App\Models\PurchaseOrder::STATUSES[$req->purchaseOrder->status]) }}</dd></div>@endif
                </dl>
            </div>
            @if ($sources->isNotEmpty())
                <form method="POST" action="{{ route('purchase-requests.to-branch', $req) }}" class="card text-sm">
                    @csrf
                    <div class="mb-1 font-semibold">{{ __('متوفر في فرع آخر') }}</div>
                    <p class="mb-2 text-xs text-slate-500">{{ __('اطلبه من الفرع بطلب تحويل بدل الشراء من المورد. يصبح «وصل» عند استلام التحويل.') }}</p>
                    <div class="space-y-1.5">
                        @foreach ($sources as $src)
                            <label class="flex cursor-pointer items-center justify-between gap-2 rounded-lg border border-slate-200 px-3 py-2 has-[:checked]:border-slate-900 dark:border-slate-700 dark:has-[:checked]:border-white"><span class="flex items-center gap-2"><input type="radio" name="from_location_id" value="{{ $src['location']->id }}" required @checked($loop->first)>{{ $src['location']->branch->name }} — {{ $src['location']->name }}</span><span class="tabular-nums text-slate-500">{{ __('متاح :n', ['n' => $qty($src['available'])]) }}</span></label>
                        @endforeach
                    </div>
                    <button class="btn btn-ghost mt-3 w-full">{{ __('طلب من الفرع') }}</button>
                    @error('from_location_id')<p class="mt-1 text-rose-600">{{ $message }}</p>@enderror
                </form>
            @endif
            @if ($req->forCustomer())
                <div class="card">
                    <div class="mb-2 flex items-center justify-between gap-2"><span class="font-semibold">{{ __('طلب عميل') }}</span>
                        @if ($req->customer_notified_at)<span class="badge {{ $req->notify_channel === 'failed' ? 'badge-bad' : 'badge-good' }}">{{ $req->notify_channel === 'failed' ? __('تعذّر الإبلاغ') : ($req->notify_channel === 'wallet' ? __('أُبلغ على بطاقة المحفظة') : __('أُبلغ برسالة')) }}</span>@endif</div>
                    <dl class="space-y-2 text-sm">
                        <div class="flex gap-2"><dt class="w-28 shrink-0 text-slate-500">{{ __('العميل') }}</dt><dd>@if ($req->party)<a href="{{ route('parties.show', $req->party) }}" class="font-medium hover:underline">{{ $req->customer_name }}</a>@else{{ $req->customer_name }}@endif</dd></div>
                        <div class="flex gap-2"><dt class="w-28 shrink-0 text-slate-500">{{ __('الجوال') }}</dt><dd><a href="tel:{{ $req->customer_phone }}" class="tabular-nums hover:underline" dir="ltr">{{ $req->customer_phone }}</a></dd></div>
                        @if ($req->register)<div class="flex gap-2"><dt class="w-28 shrink-0 text-slate-500">{{ __('الصندوق') }}</dt><dd>{{ $req->register->name }}</dd></div>@endif
                        @if ($req->arrived_at)<div class="flex gap-2"><dt class="w-28 shrink-0 text-slate-500">{{ __('وصل في') }}</dt><dd class="tabular-nums">{{ $req->arrived_at->timezone($tz)->format('Y-m-d H:i') }}</dd></div>@endif
                        @if ($req->delivered_at)<div class="flex gap-2"><dt class="w-28 shrink-0 text-slate-500">{{ __('سُلّم في') }}</dt><dd class="tabular-nums">{{ $req->delivered_at->timezone($tz)->format('Y-m-d H:i') }}</dd></div>@endif
                        @if ($req->invoice)<div class="flex gap-2"><dt class="w-28 shrink-0 text-slate-500">{{ __('فاتورة الاستلام') }}</dt><dd><a href="{{ route('invoices.show', $req->invoice) }}" class="hover:underline" dir="ltr">{{ $req->invoice->number }}</a></dd></div>@endif
                    </dl>
                    <div class="mt-3 border-t border-slate-100 pt-3 text-sm dark:border-slate-800">
                        <div class="flex items-center justify-between gap-2"><span class="text-slate-500">{{ __('العربون') }}</span>
                            <span class="font-semibold tabular-nums">{{ $deposits->isNotEmpty() ? number_format((float) $deposits->sum('amount'), 2) : __('لا يوجد') }}</span></div>
                        @foreach ($deposits as $dep)<div class="mt-1 flex justify-between text-xs text-slate-500"><a href="{{ route('deposits.voucher', $dep) }}" target="_blank" class="hover:underline" dir="ltr">{{ $dep->number }}</a><span class="tabular-nums">{{ number_format((float) $dep->amount, 2) }} · {{ __(App\Models\CustomerDeposit::STATUSES[$dep->status] ?? $dep->status) }}</span></div>@endforeach
                        @if ($canDeposit)<button type="button" class="btn btn-ghost mt-2 w-full" onclick="document.getElementById('dlg-pr-deposit').showModal()">{{ __('قبض عربون') }}</button>@endif
                        <p class="mt-1 text-xs text-slate-500">{{ __('يُخصم العربون تلقائيًا من فاتورة العميل في نقطة البيع عند الاستلام.') }}</p>
                    </div>
                    @if ($req->status === 'received')
                        <form method="POST" action="{{ route('purchase-requests.notify', $req) }}" class="mt-3">@csrf<button class="btn btn-ghost w-full">{{ $req->customer_notified_at ? __('إبلاغ العميل مرة أخرى') : __('إبلاغ العميل') }}</button></form>
                    @endif
                </div>
            @endif
            @if ($siblings->isNotEmpty() && $reviewer)
                <div class="card text-sm">
                    <div class="mb-2 text-slate-500">{{ __('طلبات معتمدة أخرى للموقع نفسه — اجمعها في أمر واحد:') }}</div>
                    <a href="{{ route('purchase-orders.create', ['requests' => [$req->id, ...$siblings->pluck('id')]]) }}" class="btn btn-ghost w-full">{{ __('أمر شراء من :n طلبات', ['n' => $siblings->count() + 1]) }} ({{ $siblings->pluck('number')->implode(__('، ')) }})</a>
                </div>
            @endif
        </div>
    </div>

    @if ($canDeposit)
        <dialog id="dlg-pr-deposit" class="m-auto w-full max-w-lg rounded-2xl border border-slate-200 bg-white p-0 text-slate-800 shadow-2xl backdrop:bg-black/50 dark:border-slate-800 dark:bg-slate-900 dark:text-slate-100">
            <form method="POST" action="{{ route('deposits.store') }}" class="space-y-4 p-6">
                @csrf
                <input type="hidden" name="party_id" value="{{ $req->party_id }}"><input type="hidden" name="purchase_request_id" value="{{ $req->id }}">
                <input type="hidden" name="purpose" value="{{ __('طلب مسبق :number', ['number' => $req->number]) }}">
                <div class="flex items-center justify-between gap-2"><h3 class="text-lg font-bold">{{ __('قبض عربون') }} — {{ $req->customer_name }}</h3><button type="button" class="text-slate-400" onclick="this.closest('dialog').close()" aria-label="{{ __('إغلاق') }}">✕</button></div>
                <div class="grid gap-3 sm:grid-cols-2">
                    <div class="sm:col-span-2"><label class="label" for="pd-amount">{{ __('المبلغ') }}</label><input id="pd-amount" name="amount" type="number" step="0.01" min="0.01" class="input text-lg tabular-nums" dir="ltr" required></div>
                    @include('partials.pay-fields', ['prefix' => 'pd', 'registers' => $payRegisters, 'branch' => $req->branch_id])
                </div>
                <div class="flex justify-end gap-2 border-t border-slate-200 pt-4 dark:border-slate-800"><button type="button" class="btn btn-ghost" onclick="this.closest('dialog').close()">{{ __('إلغاء') }}</button><button class="btn btn-primary">{{ __('قبض وطباعة السند') }}</button></div>
            </form>
        </dialog>
    @endif
    @if (session('print_deposit'))<script>addEventListener('DOMContentLoaded', () => window.printDialog?.open(@js(route('deposits.voucher', \App\Models\CustomerDeposit::find(session('print_deposit')), false))))</script>@endif

    @if ($canApprove)
        <x-form-dialog id="dlg-reject" :label="__('رفض')" :action="route('purchase-requests.reject', $req)">
            <div class="sm:col-span-2"><label class="label" for="rj-note">{{ __('سبب الرفض') }}</label><textarea id="rj-note" name="review_note" rows="3" class="input" required maxlength="500" placeholder="{{ __('مثال: متوفر في المستودع الرئيسي — اطلب تحويلًا') }}"></textarea></div>
        </x-form-dialog>
        <script>document.querySelector('#dlg-reject [data-title]').textContent = @js(__('رفض الطلب :n', ['n' => $req->number]));</script>
    @endif
</x-layouts.app>
