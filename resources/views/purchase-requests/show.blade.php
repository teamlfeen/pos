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
        @if ($req->status === 'pending' && ($req->requested_by === auth()->id() || $reviewer))
            <form method="POST" action="{{ route('purchase-requests.cancel', $req) }}" onsubmit="return confirm(@js(__('إلغاء الطلب؟')))">@csrf<button class="btn btn-ghost text-rose-600">{{ __('إلغاء الطلب') }}</button></form>
        @endif
    </x-slot:actions>

    @if ($errors->any())<div class="mb-4 rounded-lg bg-rose-50 p-3 text-sm text-rose-700 dark:bg-rose-950 dark:text-rose-300">{{ $errors->first() }}</div>@endif

    {{-- مسار الحالة --}}
    @php $steps = ['pending' => 'تم الطلب', 'approved' => 'الاعتماد', 'ordered' => 'أمر شراء للمورد']; $at = array_search($req->status, array_keys($steps), true); @endphp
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
                                @elseif (in_array($req->status, ['approved', 'ordered'], true))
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
                    <div class="flex gap-2"><dt class="w-28 shrink-0 text-slate-500">{{ __('الموقع') }}</dt><dd>{{ $req->location->branch->name }} — {{ $req->location->name }}</dd></div>
                    <div class="flex gap-2"><dt class="w-28 shrink-0 text-slate-500">{{ __('الطالب') }}</dt><dd>{{ $req->requester->name }}{{ $req->source === 'app' ? ' ('.__('من التطبيق').')' : '' }}</dd></div>
                    <div class="flex gap-2"><dt class="w-28 shrink-0 text-slate-500">{{ __('التاريخ') }}</dt><dd class="tabular-nums">{{ $req->created_at->timezone($tz)->format('Y-m-d H:i') }}</dd></div>
                    <div class="flex gap-2"><dt class="w-28 shrink-0 text-slate-500">{{ __('مطلوب قبل') }}</dt><dd class="tabular-nums">{{ $req->needed_by?->toDateString() ?? '—' }}</dd></div>
                    @if ($req->notes)<div class="flex gap-2"><dt class="w-28 shrink-0 text-slate-500">{{ __('ملاحظات') }}</dt><dd class="whitespace-pre-line">{{ $req->notes }}</dd></div>@endif
                    @if ($req->reviewer && ! in_array($req->status, ['rejected', 'cancelled'], true))
                        <div class="flex gap-2"><dt class="w-28 shrink-0 text-slate-500">{{ __('اعتمده') }}</dt><dd>{{ $req->reviewer->name }} · <span class="tabular-nums">{{ $req->reviewed_at?->timezone($tz)->format('Y-m-d H:i') }}</span>@if ($req->review_note)<div class="text-slate-500">{{ $req->review_note }}</div>@endif</dd></div>
                    @endif
                    @if ($req->purchaseOrder)<div class="flex gap-2"><dt class="w-28 shrink-0 text-slate-500">{{ __('أمر الشراء') }}</dt><dd>@if ($reviewer)<a href="{{ route('purchase-orders.show', $req->purchaseOrder) }}" class="font-medium hover:underline" dir="ltr">{{ $req->purchaseOrder->number }}</a>@else<span dir="ltr">{{ $req->purchaseOrder->number }}</span>@endif · {{ __(App\Models\PurchaseOrder::STATUSES[$req->purchaseOrder->status]) }}</dd></div>@endif
                </dl>
            </div>
            @if ($siblings->isNotEmpty() && $reviewer)
                <div class="card text-sm">
                    <div class="mb-2 text-slate-500">{{ __('طلبات معتمدة أخرى للموقع نفسه — اجمعها في أمر واحد:') }}</div>
                    <a href="{{ route('purchase-orders.create', ['requests' => [$req->id, ...$siblings->pluck('id')]]) }}" class="btn btn-ghost w-full">{{ __('أمر شراء من :n طلبات', ['n' => $siblings->count() + 1]) }} ({{ $siblings->pluck('number')->implode(__('، ')) }})</a>
                </div>
            @endif
        </div>
    </div>

    @if ($canApprove)
        <x-form-dialog id="dlg-reject" :label="__('رفض')" :action="route('purchase-requests.reject', $req)">
            <div class="sm:col-span-2"><label class="label" for="rj-note">{{ __('سبب الرفض') }}</label><textarea id="rj-note" name="review_note" rows="3" class="input" required maxlength="500" placeholder="{{ __('مثال: متوفر في المستودع الرئيسي — اطلب تحويلًا') }}"></textarea></div>
        </x-form-dialog>
        <script>document.querySelector('#dlg-reject [data-title]').textContent = @js(__('رفض الطلب :n', ['n' => $req->number]));</script>
    @endif
</x-layouts.app>
