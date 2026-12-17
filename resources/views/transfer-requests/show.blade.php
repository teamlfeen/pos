@php
    use App\Models\TransferRequest as TRQ;
    $qty = fn ($v) => rtrim(rtrim(number_format((float) $v, 3), '0'), '.');
    $tz = config('app.display_timezone');
    $canDispatch = $dispatcher && $req->status === 'pending';
@endphp
<x-layouts.app :title="__('طلب تحويل :n', ['n' => $req->number])">
    <x-slot:actions>
        <a href="{{ route('transfer-requests.index') }}" class="btn btn-ghost">{{ __('رجوع') }}</a>
        <a href="{{ route('transfer-requests.print', $req) }}" target="_blank" class="btn btn-ghost" title="A4 / PDF">{{ $req->status === 'pending' ? __('طباعة قائمة التجهيز') : __('طباعة السند') }}</a>
        @if ($req->transfer && auth()->user()->can('stock'))
            <a href="{{ route('transfers.show', $req->transfer) }}" @class(['btn', 'btn-primary' => $receiver && $req->status === 'sent', 'btn-ghost' => ! ($receiver && $req->status === 'sent')])>{{ $receiver && $req->status === 'sent' ? __('استلام التحويل :n', ['n' => $req->transfer->number]) : __('التحويل :n', ['n' => $req->transfer->number]) }}</a>
        @endif
        @if ($req->status === 'pending' && ($req->requested_by === auth()->id() || auth()->user()->can('stock')))
            <form method="POST" action="{{ route('transfer-requests.cancel', $req) }}" onsubmit="return confirm(@js(__('إلغاء الطلب؟')))">@csrf<button class="btn btn-ghost text-rose-600">{{ __('إلغاء الطلب') }}</button></form>
        @endif
    </x-slot:actions>

    @if ($errors->any())<div class="mb-4 rounded-lg bg-rose-50 p-3 text-sm text-rose-700 dark:bg-rose-950 dark:text-rose-300">{{ $errors->first() }}</div>@endif

    @php $steps = ['pending' => 'تم الطلب', 'sent' => 'صُرف وفي الطريق', 'received' => 'استُلم']; $at = array_search($req->status, array_keys($steps), true); @endphp
    <div class="card mb-4 !py-3">
        @if (in_array($req->status, ['rejected', 'cancelled'], true))
            <div class="flex flex-wrap items-center gap-2"><span class="badge {{ TRQ::TONES[$req->status] }}">{{ __(TRQ::STATUSES[$req->status]) }}</span>
                @if ($req->review_note)<span class="text-sm">{{ $req->review_note }}</span>@endif
                @if ($req->reviewer && $req->status === 'rejected')<span class="text-xs text-slate-500">— {{ $req->reviewer->name }} · {{ $req->reviewed_at?->timezone($tz)->format('Y-m-d H:i') }}</span>@endif</div>
        @else
            <ol class="flex items-center gap-2 text-xs sm:text-sm">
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
        <form method="POST" action="{{ route('transfer-requests.dispatch', $req) }}" data-once class="card overflow-x-auto !p-0 lg:col-span-2">
            @csrf
            <div class="flex items-center justify-between border-b border-slate-100 p-4 dark:border-slate-800">
                <span class="font-semibold">{{ __('الأصناف') }} <span class="text-sm font-normal text-slate-400">{{ $req->items->count() }}</span></span>
                @if ($canDispatch)<span class="text-xs text-slate-500">{{ __('«المصروف» يبدأ بالأقل من المطلوب والمتوفر (صفر = بدون)') }}</span>@endif
            </div>
            <table class="table max-sm:[&_td]:px-1.5 max-sm:[&_th]:px-1.5">
                <thead><tr><th>{{ __('الصنف') }}</th><th class="text-end">{{ __('المطلوب') }}</th><th class="text-end">{{ __('عند :name', ['name' => $req->fromLocation->name]) }}</th><th class="text-end max-sm:hidden">{{ __('عند :name', ['name' => $req->toLocation->name]) }}</th><th @class(['text-end', 'w-28' => $canDispatch])>{{ __('المصروف') }}</th></tr></thead>
                <tbody>
                    @foreach ($req->items as $i)
                        @php $have = (float) ($src[$i->product_id] ?? 0); @endphp
                        <tr>
                            <td>{{ $i->product->name }}<span class="text-xs text-slate-500"> · {{ App\Models\Product::unitLabel($i->product->unit) }}</span>@if ($st = $i->product->storageLabel())<span class="badge ms-1" title="{{ __('ظروف التخزين') }}">{{ $st }}</span>@endif @if ($i->note)<div class="text-xs text-slate-500">{{ $i->note }}</div>@endif</td>
                            <td class="text-end tabular-nums">{{ $qty($i->quantity) }}</td>
                            <td @class(['text-end tabular-nums', 'font-semibold text-rose-600' => $req->status === 'pending' && $have < $i->quantity, 'text-slate-500' => ! ($req->status === 'pending' && $have < $i->quantity)])>{{ $qty($have) }}</td>
                            <td class="text-end tabular-nums text-slate-500 max-sm:hidden">{{ $qty($dst[$i->product_id] ?? 0) }}</td>
                            <td class="text-end tabular-nums">
                                @if ($canDispatch)
                                    <input name="quantities[{{ $i->id }}]" type="number" step="any" min="0" max="{{ max(0, $have) }}" value="{{ $qty(max(0, min($i->quantity, $have))) }}" class="input !px-2 !py-1 text-end text-sm" dir="ltr" aria-label="{{ __('الكمية المصروفة لـ :name', ['name' => $i->product->name]) }}">
                                @elseif ($i->sent_quantity !== null)
                                    <span @class(['font-semibold', 'text-amber-600' => $i->sent_quantity + 0.0005 < $i->quantity])>{{ $qty($i->sent_quantity) }}</span>
                                @else — @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
            @if ($canDispatch)
                <div class="grid gap-2 border-t border-slate-100 p-4 sm:grid-cols-[1fr_auto_auto] dark:border-slate-800">
                    <input name="review_note" class="input" maxlength="500" placeholder="{{ __('ملاحظة للطالب (اختياري)') }}">
                    <button class="btn btn-primary">{{ __('صرف وإرسال التحويل') }}</button>
                    <button type="button" class="btn btn-ghost text-rose-600" onclick="document.getElementById('dlg-reject').showModal()">{{ __('رفض') }}</button>
                </div>
            @elseif ($req->status === 'pending')
                <p class="border-t border-slate-100 p-4 text-sm text-slate-500 dark:border-slate-800">{{ __('بانتظار صرف الطلب من أمين مخزون :branch.', ['branch' => $req->fromLocation->branch->name]) }}</p>
            @endif
        </form>

        <div class="card">
            <dl class="space-y-2 text-sm">
                <div class="flex gap-2"><dt class="w-24 shrink-0 text-slate-500">{{ __('الحالة') }}</dt><dd><span class="badge {{ TRQ::TONES[$req->status] }}">{{ __(TRQ::STATUSES[$req->status]) }}</span>@if ($req->priority === 'urgent') <span class="badge badge-bad">{{ __('عاجل') }}</span>@endif</dd></div>
                <div class="flex gap-2"><dt class="w-24 shrink-0 text-slate-500">{{ __('من') }}</dt><dd>{{ $req->fromLocation->branch->name }} — {{ $req->fromLocation->name }}</dd></div>
                <div class="flex gap-2"><dt class="w-24 shrink-0 text-slate-500">{{ __('إلى') }}</dt><dd>{{ $req->toLocation->branch->name }} — {{ $req->toLocation->name }}</dd></div>
                <div class="flex gap-2"><dt class="w-24 shrink-0 text-slate-500">{{ __('الطالب') }}</dt><dd>{{ $req->requester->name }}{{ $req->source === 'app' ? ' ('.__('من التطبيق').')' : '' }}</dd></div>
                <div class="flex gap-2"><dt class="w-24 shrink-0 text-slate-500">{{ __('التاريخ') }}</dt><dd class="tabular-nums">{{ $req->created_at->timezone($tz)->format('Y-m-d H:i') }}</dd></div>
                <div class="flex gap-2"><dt class="w-24 shrink-0 text-slate-500">{{ __('مطلوب قبل') }}</dt><dd class="tabular-nums">{{ $req->needed_by?->toDateString() ?? '—' }}</dd></div>
                @if ($req->notes)<div class="flex gap-2"><dt class="w-24 shrink-0 text-slate-500">{{ __('ملاحظات') }}</dt><dd class="whitespace-pre-line">{{ $req->notes }}</dd></div>@endif
                @if ($req->transfer)
                    <div class="flex gap-2"><dt class="w-24 shrink-0 text-slate-500">{{ __('صرفه') }}</dt><dd>{{ $req->reviewer?->name }} · <span class="tabular-nums">{{ $req->reviewed_at?->timezone($tz)->format('Y-m-d H:i') }}</span>@if ($req->review_note)<div class="text-slate-500">{{ $req->review_note }}</div>@endif</dd></div>
                    <div class="flex gap-2"><dt class="w-24 shrink-0 text-slate-500">{{ __('التحويل') }}</dt><dd><span dir="ltr">{{ $req->transfer->number }}</span> · {{ __(App\Models\StockTransfer::STATUSES[$req->transfer->status]) }}@if ($req->transfer->receipt_number) · {{ __('استلام') }} <span dir="ltr">{{ $req->transfer->receipt_number }}</span>@endif</dd></div>
                @endif
            </dl>
        </div>
    </div>

    @if ($canDispatch)
        <x-form-dialog id="dlg-reject" :label="__('رفض')" :action="route('transfer-requests.reject', $req)">
            <div class="sm:col-span-2"><label class="label" for="rj-note">{{ __('سبب الرفض') }}</label><textarea id="rj-note" name="review_note" rows="3" class="input" required maxlength="500" placeholder="{{ __('مثال: الكمية محجوزة لطلب عميل — اطلبها من المستودع') }}"></textarea></div>
        </x-form-dialog>
        <script>document.querySelector('#dlg-reject [data-title]').textContent = @js(__('رفض الطلب :n', ['n' => $req->number]));</script>
    @endif
</x-layouts.app>
