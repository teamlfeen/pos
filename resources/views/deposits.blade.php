@php
    use App\Models\CustomerDeposit;
    $f = fn ($v) => number_format((float) $v, 2);
@endphp
<x-layouts.app title="العربون والدفعات المقدمة" subtitle="مبالغ يدفعها العميل مقدمًا لحجز طلبية أو بضاعة، تبقى التزامًا على المنشأة حتى تُخصم من فاتورته في نقطة البيع أو تُرد له.">
    <x-slot:actions>@can('reports')<a href="{{ route('reports.show', 'deposit-aging') }}" class="btn btn-ghost">أعمار العربون</a>@endcan<button type="button" class="btn btn-primary" onclick="openForm('dlg-deposit')">+ قبض عربون</button></x-slot:actions>

    <div class="mb-4 grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
        <x-stat label="العربون القائم (التزام)" :value="$summary['open']" money :hint="$summary['count'].' سند · '.$summary['customers'].' عميل'" />
        <x-stat label="خُصم من الفواتير هذا الشهر" :value="$summary['month_used']" money />
        <x-stat label="منتهية الصلاحية ولم تُستخدم" :value="$summary['expired']" :tone="$summary['expired'] ? 'warn' : null" hint="راجعها: تُستخدم أو تُرد" />
        <x-stat label="الحساب في الدفاتر" value="2107" hint="دفعات مقدمة من العملاء (خصوم متداولة)" />
    </div>

    <form method="GET" class="card mb-4 flex flex-wrap items-end gap-2 !p-3">
        <div><label class="label !text-xs" for="dp-status">الحالة</label><select id="dp-status" name="status" class="input !w-40">
            @foreach (['open' => 'القائمة', 'used' => 'المستخدمة', 'refunded' => 'المردودة', 'all' => 'الكل'] as $k => $l)<option value="{{ $k }}" @selected($status === $k)>{{ $l }}</option>@endforeach
        </select></div>
        <div class="min-w-48 flex-1"><label class="label !text-xs" for="dp-q">بحث</label><input id="dp-q" name="q" value="{{ request('q') }}" class="input" placeholder="رقم السند، العميل، الجوال، الغرض"></div>
        <button class="btn btn-primary">عرض</button>
    </form>

    <div class="card overflow-x-auto">
        <table class="table">
            <thead><tr><th>السند</th><th>التاريخ</th><th>العميل</th><th>الغرض</th><th class="text-end">المبلغ</th><th class="text-end">المستخدم</th><th class="text-end">المردود</th><th class="text-end">المتبقي</th><th>الحالة</th><th></th></tr></thead>
            <tbody>
            @forelse ($list as $d)
                <tr @class(['bg-emerald-50/60 dark:bg-emerald-950/30' => session('print') === $d->id])>
                    <td dir="ltr" class="whitespace-nowrap text-start font-medium">{{ $d->number }}@if ($d->invoice)<a href="{{ route('invoices.show', $d->invoice) }}" class="block text-xs font-normal text-brand-600 hover:underline" title="فاتورة الدفعة المقدمة">{{ $d->invoice->number }}</a>@elseif ($vatRegistered)<div class="text-xs font-normal text-slate-500" dir="rtl">غير خاضع</div>@endif</td>
                    <td class="whitespace-nowrap tabular-nums text-slate-500">{{ $d->received_on->format('Y-m-d') }}<div class="text-xs">{{ $d->branch->code }}</div></td>
                    <td><a href="{{ route('parties.show', $d->party) }}" class="font-medium hover:underline">{{ $d->party->name }}</a>@if ($d->party->phone)<div class="text-xs text-slate-500" dir="ltr">{{ $d->party->phone }}</div>@endif</td>
                    <td class="max-w-56 text-sm">{{ $d->purpose ?? '—' }}@if ($d->expires_on)<div @class(['text-xs', 'text-rose-600' => $d->isExpired(), 'text-slate-500' => ! $d->isExpired()])>صالح حتى <bdi dir="ltr">{{ $d->expires_on->format('Y-m-d') }}</bdi></div>@endif</td>
                    <td class="text-end font-semibold tabular-nums">{{ $f($d->amount) }}</td>
                    <td class="text-end tabular-nums text-slate-500">{{ (float) $d->used_amount ? $f($d->used_amount) : '—' }}</td>
                    <td class="text-end tabular-nums text-slate-500">{{ (float) $d->refunded_amount ? $f($d->refunded_amount) : '—' }}</td>
                    <td class="text-end font-bold tabular-nums">{{ $f($d->remaining()) }}</td>
                    <td><span class="{{ CustomerDeposit::TONES[$d->status] }}">{{ CustomerDeposit::STATUSES[$d->status] }}</span></td>
                    <td class="whitespace-nowrap text-sm">
                        <a href="{{ route('deposits.voucher', $d) }}" target="_blank" class="me-3 hover:underline">السند</a>
                        @if ($d->status === 'open' && auth()->user()->can('manage-cash'))
                            <button type="button" class="text-rose-600 hover:underline" onclick='openForm("dlg-refund", {amount: {{ $d->remaining() }}}, "{{ route('deposits.refund', $d) }}"); document.getElementById("refNo").textContent = {{ json_encode($d->number.' — '.$d->party->name.' — المتبقي '.$f($d->remaining())) }}; document.querySelector("#dlg-refund [data-title]").textContent = "رد عربون للعميل"'>رد</button>
                        @endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="10" class="py-8 text-center text-slate-500">لا يوجد عربون {{ $status === 'open' ? 'قائم' : '' }}.</td></tr>
            @endforelse
            </tbody>
        </table>
        <div class="mt-4">{{ $list->links() }}</div>
    </div>

    <x-form-dialog id="dlg-deposit" label="عربون" :action="route('deposits.store')" wide>
        <div class="sm:col-span-2"><label class="label" for="dp-party">العميل</label>
            <select id="dp-party" name="party_id" class="input" required data-picker="customer"><option value="">اختر العميل…</option>@foreach ($parties as $p)<option value="{{ $p->id }}" @selected(old('party_id') == $p->id)>{{ $p->name }}{{ $p->phone ? ' · '.$p->phone : '' }}</option>@endforeach</select>
            <div class="mt-1 text-xs text-slate-500">عميل جديد؟ أضفه من <a href="{{ route('customers') }}" class="underline">العملاء</a>.</div></div>
        <div><label class="label" for="dp-amount">المبلغ</label><input id="dp-amount" name="amount" type="number" step="0.01" min="0.01" class="input text-lg" required dir="ltr" value="{{ old('amount') }}"></div>
        <div><label class="label" for="dp-exp">صالح حتى (اختياري)</label><input id="dp-exp" name="expires_on" type="date" class="input" min="{{ now(config('app.display_timezone'))->toDateString() }}" value="{{ old('expires_on') }}"></div>
        <div class="sm:col-span-2"><label class="label" for="dp-purpose">الغرض</label><input id="dp-purpose" name="purpose" class="input" maxlength="255" placeholder="مثال: حجز جوال آيفون 17 برو ماكس — يُستلم الأسبوع القادم" value="{{ old('purpose') }}"></div>
        @if ($vatRegistered)
            <div class="sm:col-span-2"><label class="label" for="dp-taxable">نوع المبلغ</label>
                <select id="dp-taxable" name="taxable" class="input">
                    <option value="1" @selected(old('taxable', '1') === '1')>دفعة مقدمة على مبيعات — تصدر فاتورة ضريبية (الضريبة مستحقة وقت القبض)</option>
                    <option value="0" @selected(old('taxable') === '0')>تأمين مسترد — غير خاضع (بدون فاتورة)</option>
                </select></div>
        @endif
        @include('partials.pay-fields', ['prefix' => 'dp'])
        <p class="text-xs text-slate-500 sm:col-span-2">يدخل المبلغ الصندوق ويُقيَّد التزامًا على حساب العميل (2107)@if ($vatRegistered)، والدفعة المقدمة تصدر لها فاتورة ضريبية تُبلَّغ للهيئة وتُخصم ضريبتها من الفاتورة النهائية@endif. عند البيع اختر العميل في نقطة البيع ثم «من العربون».</p>
    </x-form-dialog>

    <x-form-dialog id="dlg-refund" label="رد عربون" :action="'#'" wide>
        <div class="sm:col-span-2 text-sm">السند: <b id="refNo"></b></div>
        <div><label class="label" for="rf-amount">المبلغ المردود</label><input id="rf-amount" name="amount" type="number" step="0.01" min="0.01" class="input text-lg" required dir="ltr"></div>
        <div><label class="label" for="rf-note">السبب</label><input id="rf-note" name="note" class="input" maxlength="255" placeholder="مثال: ألغى العميل الطلب"></div>
        @include('partials.pay-fields', ['prefix' => 'rf'])
    </x-form-dialog>
    @if ($errors->any() && old('party_id'))<script>addEventListener('DOMContentLoaded', () => document.getElementById('dlg-deposit').showModal())</script>@endif
    @if (session('print'))<script>addEventListener('DOMContentLoaded', () => window.open(@js(route('deposits.voucher', session('print'), false)), '_blank'))</script>@endif
</x-layouts.app>
