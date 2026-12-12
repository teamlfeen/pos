@php
    use App\Models\CustomerDeposit;
    $f = fn ($v) => number_format((float) $v, 2);
@endphp
<x-layouts.app :title="__('العربون والدفعات المقدمة')" :subtitle="__('مبالغ يدفعها العميل مقدمًا لحجز طلبية أو بضاعة، تبقى التزامًا على المنشأة حتى تُخصم من فاتورته في نقطة البيع أو تُرد له.')">
    <x-slot:actions>@can('reports')<a href="{{ route('reports.show', 'deposit-aging') }}" class="btn btn-ghost">{{ __('أعمار العربون') }}</a>@endcan<button type="button" class="btn btn-primary" onclick="openForm('dlg-deposit')">+ {{ __('قبض عربون') }}</button></x-slot:actions>

    <div class="mb-4 grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
        <x-stat :label="__('العربون القائم (التزام)')" :value="$summary['open']" money :hint="__(':count سند · :customers عميل', ['count' => $summary['count'], 'customers' => $summary['customers']])" />
        <x-stat :label="__('خُصم من الفواتير هذا الشهر')" :value="$summary['month_used']" money />
        <x-stat :label="__('منتهية الصلاحية ولم تُستخدم')" :value="$summary['expired']" :tone="$summary['expired'] ? 'warn' : null" :hint="__('راجعها: تُستخدم أو تُرد')" />
        <x-stat :label="__('الحساب في الدفاتر')" value="2107" :hint="__('دفعات مقدمة من العملاء (خصوم متداولة)')" />
    </div>

    <form method="GET" class="card mb-4 flex flex-wrap items-end gap-2 !p-3">
        <div><label class="label !text-xs" for="dp-status">{{ __('الحالة') }}</label><select id="dp-status" name="status" class="input !w-40">
            @foreach (['open' => 'القائمة', 'used' => 'المستخدمة', 'refunded' => 'المردودة', 'all' => 'الكل'] as $k => $l)<option value="{{ $k }}" @selected($status === $k)>{{ __($l) }}</option>@endforeach
        </select></div>
        <div class="min-w-48 flex-1"><label class="label !text-xs" for="dp-q">{{ __('بحث') }}</label><input id="dp-q" name="q" value="{{ request('q') }}" class="input" placeholder="{{ __('رقم السند، العميل، الجوال، الغرض') }}"></div>
        <button class="btn btn-primary">{{ __('عرض') }}</button>
    </form>

    <div class="card overflow-x-auto">
        <table class="table">
            <thead><tr><th>{{ __('السند') }}</th><th>{{ __('التاريخ') }}</th><th>{{ __('العميل') }}</th><th>{{ __('الغرض') }}</th><th class="text-end">{{ __('المبلغ') }}</th><th class="text-end">{{ __('المستخدم') }}</th><th class="text-end">{{ __('المردود') }}</th><th class="text-end">{{ __('المتبقي') }}</th><th>{{ __('الحالة') }}</th><th></th></tr></thead>
            <tbody>
            @forelse ($list as $d)
                <tr @class(['bg-emerald-50/60 dark:bg-emerald-950/30' => session('print') === $d->id])>
                    <td dir="ltr" class="whitespace-nowrap text-start font-medium">{{ $d->number }}@if ($d->invoice)<a href="{{ route('invoices.show', $d->invoice) }}" class="block text-xs font-normal text-brand-600 hover:underline" title="{{ __('فاتورة الدفعة المقدمة') }}">{{ $d->invoice->number }}</a>@elseif ($vatRegistered)<div class="text-xs font-normal text-slate-500" dir="rtl">{{ __('غير خاضع') }}</div>@endif</td>
                    <td class="whitespace-nowrap tabular-nums text-slate-500">{{ $d->received_on->format('Y-m-d') }}<div class="text-xs">{{ $d->branch->code }}</div></td>
                    <td><a href="{{ route('parties.show', $d->party) }}" class="font-medium hover:underline">{{ $d->party->name }}</a>@if ($d->party->phone)<div class="text-xs text-slate-500" dir="ltr">{{ $d->party->phone }}</div>@endif</td>
                    <td class="max-w-56 text-sm">{{ $d->purpose ?? '—' }}@if ($d->expires_on)<div @class(['text-xs', 'text-rose-600' => $d->isExpired(), 'text-slate-500' => ! $d->isExpired()])>{{ __('صالح حتى') }} <bdi dir="ltr">{{ $d->expires_on->format('Y-m-d') }}</bdi></div>@endif</td>
                    <td class="text-end font-semibold tabular-nums">{{ $f($d->amount) }}</td>
                    <td class="text-end tabular-nums text-slate-500">{{ (float) $d->used_amount ? $f($d->used_amount) : '—' }}</td>
                    <td class="text-end tabular-nums text-slate-500">{{ (float) $d->refunded_amount ? $f($d->refunded_amount) : '—' }}</td>
                    <td class="text-end font-bold tabular-nums">{{ $f($d->remaining()) }}</td>
                    <td><span class="{{ CustomerDeposit::TONES[$d->status] }}">{{ __(CustomerDeposit::STATUSES[$d->status]) }}</span></td>
                    <td class="whitespace-nowrap text-sm">
                        <a href="{{ route('deposits.voucher', $d) }}" target="_blank" class="me-3 hover:underline">{{ __('السند') }}</a>
                        @if ($d->status === 'open' && auth()->user()->can('manage-cash'))
                            <button type="button" class="text-rose-600 hover:underline" onclick='openForm("dlg-refund", {amount: {{ $d->remaining() }}}, "{{ route('deposits.refund', $d) }}"); document.getElementById("refNo").textContent = {{ json_encode($d->number.' — '.$d->party->name.' — '.__('المتبقي :amount', ['amount' => $f($d->remaining())])) }}; document.querySelector("#dlg-refund [data-title]").textContent = {{ json_encode(__('رد عربون للعميل')) }}'>{{ __('رد') }}</button>
                        @endif
                    </td>
                </tr>
            @empty
                <x-empty-row cols="10">{{ $status === 'open' ? __('لا يوجد عربون قائم.') : __('لا يوجد عربون.') }}</x-empty-row>
            @endforelse
            </tbody>
        </table>
        <div class="mt-4">{{ $list->links() }}</div>
    </div>

    <x-form-dialog id="dlg-deposit" :label="__('عربون')" :action="route('deposits.store')" wide>
        <div class="sm:col-span-2"><label class="label" for="dp-party">{{ __('العميل') }}</label>
            <select id="dp-party" name="party_id" class="input" required data-picker="customer"><option value="">{{ __('اختر العميل…') }}</option>@foreach ($parties as $p)<option value="{{ $p->id }}" data-phone="{{ $p->phone }}" @selected(old('party_id') == $p->id)>{{ $p->name }}{{ $p->phone ? ' · '.$p->phone : '' }}</option>@endforeach</select>
            <div class="mt-1 text-xs text-slate-500">{{ __('عميل جديد؟ أضفه من') }} <a href="{{ route('customers') }}" class="underline">{{ __('العملاء') }}</a>.</div></div>
        <div><label class="label" for="dp-amount">{{ __('المبلغ') }}</label><input id="dp-amount" name="amount" type="number" step="0.01" min="0.01" class="input text-lg" required dir="ltr" value="{{ old('amount') }}"></div>
        <div><label class="label" for="dp-exp">{{ __('صالح حتى (اختياري)') }}</label><input id="dp-exp" name="expires_on" type="date" class="input" min="{{ now(config('app.display_timezone'))->toDateString() }}" value="{{ old('expires_on') }}"></div>
        <div class="sm:col-span-2"><label class="label" for="dp-purpose">{{ __('الغرض') }}</label><input id="dp-purpose" name="purpose" class="input" maxlength="255" placeholder="{{ __('مثال: حجز جوال آيفون 17 برو ماكس — يُستلم الأسبوع القادم') }}" value="{{ old('purpose') }}"></div>
        @if ($prepaymentInvoice)
            <div class="sm:col-span-2"><label class="label" for="dp-taxable">{{ __('نوع المبلغ') }}</label>
                <select id="dp-taxable" name="taxable" class="input">
                    <option value="1" @selected(old('taxable', '1') === '1')>{{ __('دفعة مقدمة على مبيعات — تصدر فاتورة ضريبية (الضريبة مستحقة وقت القبض)') }}</option>
                    <option value="0" @selected(old('taxable') === '0')>{{ __('تأمين مسترد — غير خاضع (بدون فاتورة)') }}</option>
                </select></div>
        @endif
        @include('partials.pay-fields', ['prefix' => 'dp'])
        <p class="text-xs text-slate-500 sm:col-span-2">{{ __('يدخل المبلغ الصندوق ويُقيَّد التزامًا على حساب العميل (2107)') }}@if ($prepaymentInvoice){{ __('، والدفعة المقدمة تصدر لها فاتورة ضريبية تُبلَّغ للهيئة وتُخصم ضريبتها من الفاتورة النهائية') }}@else{{ __('، ويُصدر له سند قبض فقط. وتصدر الفاتورة الضريبية عند البيع ويُخصم العربون منها') }}@endif. {{ __('عند البيع اختر العميل في نقطة البيع ثم «من العربون».') }}</p>
    </x-form-dialog>

    <x-form-dialog id="dlg-refund" :label="__('رد عربون')" :action="'#'" wide>
        <div class="sm:col-span-2 text-sm">{{ __('السند:') }} <b id="refNo"></b></div>
        <div><label class="label" for="rf-amount">{{ __('المبلغ المردود') }}</label><input id="rf-amount" name="amount" type="number" step="0.01" min="0.01" class="input text-lg" required dir="ltr"></div>
        <div><label class="label" for="rf-note">{{ __('السبب') }}</label><input id="rf-note" name="note" class="input" maxlength="255" placeholder="{{ __('مثال: ألغى العميل الطلب') }}"></div>
        @include('partials.pay-fields', ['prefix' => 'rf'])
    </x-form-dialog>
    @if ($errors->any() && old('party_id'))<script>addEventListener('DOMContentLoaded', () => document.getElementById('dlg-deposit').showModal())</script>@endif
    {{-- من ملف العميل (TAS-2950): «إضافة رصيد مقدم» يفتح السند والعميل محدد --}}
    @if (! $errors->any() && ($newFor = $parties->firstWhere('id', (int) request('new'))))<script>addEventListener('DOMContentLoaded', () => openForm('dlg-deposit', {party_id: {{ $newFor->id }}}))</script>@endif
    @if (session('print'))<script>addEventListener('DOMContentLoaded', () => window.printDialog.open(@js(route('deposits.voucher', session('print'), false))))</script>@endif
</x-layouts.app>
