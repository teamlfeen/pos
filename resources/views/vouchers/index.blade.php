@php
    use App\Models\CashMovement;
    $f = fn ($v) => number_format((float) $v, 2);
    $tz = config('app.display_timezone');
    $canCash = auth()->user()->can('manage-cash');
    $tabs = ['' => 'الكل', 'in' => 'سندات القبض', 'out' => 'سندات الصرف'];
@endphp
<x-layouts.app title="سندات القبض والصرف" subtitle="مدفوعات العملاء ومدفوعات الموردين على الحساب: كل سند برقم وطريقة وصندوق، يتوزع على أقدم الفواتير المفتوحة، ويُطبع A4 أو حراري أو يُرسل برابط.">
    @if ($canCash)
        <x-slot:actions>
            <button type="button" class="btn btn-ghost" onclick="openForm('dlg-pv')">+ سند صرف لمورد</button>
            <button type="button" class="btn btn-primary" onclick="openForm('dlg-rv')">+ سند قبض من عميل</button>
        </x-slot:actions>
    @endif

    <div class="mb-4 flex flex-wrap gap-1 rounded-xl bg-slate-100 p-1 text-sm w-fit dark:bg-slate-800">
        @foreach ($tabs as $k => $l)
            <a href="{{ route('vouchers.index', array_filter(['type' => $k] + request()->except('type', 'page'))) }}" @class(['rounded-lg px-4 py-1.5', 'bg-white font-semibold shadow-sm dark:bg-slate-950' => (string) $type === $k, 'text-slate-500 hover:text-slate-900 dark:hover:text-white' => (string) $type !== $k])>{{ $l }}</a>
        @endforeach
    </div>

    <div class="mb-4 grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
        <x-stat label="المقبوض من العملاء" :value="$summary['in']" money :hint="$range->label()" />
        <x-stat label="المصروف للموردين" :value="$summary['out']" money :hint="$range->label()" />
        <x-stat label="الصافي" :value="$summary['in'] - $summary['out']" money :hint="$summary['count'].' سند فعّال'.($summary['cancelled'] ? ' · '.$summary['cancelled'].' ملغي' : '')" />
        <div class="card !p-4">
            <div class="text-xs text-slate-500">حسب الطريقة</div>
            <div class="mt-2 space-y-1 text-sm">
                @forelse ($summary['by_method'] as $m => $t)
                    <div class="flex justify-between gap-2"><span>{{ CashMovement::VOUCHER_METHODS[$m] ?? $m }}</span><span class="tabular-nums" dir="ltr">@if ($t['in'])<span>+{{ $f($t['in']) }}</span>@endif @if ($t['out'])<span class="text-slate-500">−{{ $f($t['out']) }}</span>@endif</span></div>
                @empty
                    <div class="text-slate-500">—</div>
                @endforelse
            </div>
        </div>
    </div>

    <x-filter-bar :range="$range" search="رقم السند، الطرف، الجوال، المرجع" :keep="['type' => $type]">
        <div><label class="label !text-xs" for="vf-status">الحالة</label><select id="vf-status" name="status" class="input !w-32">
            @foreach (['active' => 'الفعّالة', 'cancelled' => 'الملغية', 'all' => 'الكل'] as $k => $l)<option value="{{ $k }}" @selected($status === $k)>{{ $l }}</option>@endforeach
        </select></div>
        <div><label class="label !text-xs" for="vf-method">الطريقة</label><select id="vf-method" name="method" class="input !w-28">
            <option value="">الكل</option>@foreach (CashMovement::VOUCHER_METHODS as $k => $l)<option value="{{ $k }}" @selected(request('method') === $k)>{{ $l }}</option>@endforeach
        </select></div>
        <div><label class="label !text-xs" for="vf-channel">المصدر</label><select id="vf-channel" name="channel" class="input !w-36">
            @foreach (['' => 'الكل', 'office' => 'الصندوق/المكتب', 'app' => 'تحصيل ميداني'] as $k => $l)<option value="{{ $k }}" @selected(request('channel', '') === $k)>{{ $l }}</option>@endforeach
        </select></div>
    </x-filter-bar>

    <div class="card overflow-x-auto">
        <table class="table">
            <thead><tr><th>السند</th><th>التاريخ</th><th>الطرف</th><th>الطريقة</th><th>البيان</th><th class="text-end">المبلغ</th><th></th></tr></thead>
            <tbody>
            @forelse ($list as $v)
                <tr @class(['opacity-60' => $v->isCancelled(), 'bg-slate-100/70 dark:bg-slate-800/50' => session('print_voucher') === $v->id])>
                    <td class="whitespace-nowrap">
                        <a href="{{ route('vouchers.show', $v) }}" target="_blank" class="font-medium hover:underline" dir="ltr">{{ $v->voucher_number }}</a>
                        <div class="text-xs text-slate-500">{{ $v->voucherTitle() }}@if ($v->isCancelled()) · <span class="font-semibold text-rose-600">ملغي</span>@endif</div>
                    </td>
                    <td class="whitespace-nowrap tabular-nums text-slate-500"><bdi dir="ltr">{{ $v->created_at->timezone($tz)->format('Y-m-d H:i') }}</bdi><div class="text-xs">{{ $v->cashRegister?->branch?->code }} · {{ $v->cashRegister?->name }}</div><div class="text-xs">{{ $v->user?->name }}</div></td>
                    <td class="min-w-32">@if ($v->party)<a href="{{ route('parties.show', $v->party) }}" class="font-medium hover:underline">{{ $v->party->name }}</a>@if ($v->party->phone)<div class="text-xs text-slate-500" dir="ltr">{{ $v->party->phone }}</div>@endif @endif</td>
                    <td class="whitespace-nowrap text-sm">{{ $v->methodLabel() }}
                        <div class="text-xs text-slate-500">@if ($v->cheque)<bdi dir="ltr">{{ $v->cheque->number }}</bdi> · {{ $v->cheque->bank_name }} · <bdi dir="ltr">{{ $v->cheque->due_date->format('Y-m-d') }}</bdi><div><a href="{{ route('cheques.index', ['dir' => $v->direction, 'status' => 'all', 'q' => $v->cheque->number]) }}" class="hover:underline">{{ $v->cheque->statusLabel() }}</a></div>@elseif ($v->terminal)TID <bdi dir="ltr">{{ $v->terminal->terminal_id }}</bdi>@elseif ($v->method === 'transfer'){{ $v->financialAccount?->name }}@elseif ($v->channel === 'app')عهدة ميدانية@endif @if ($v->reference && ! $v->cheque) · <bdi dir="ltr">{{ $v->reference }}</bdi>@endif</div></td>
                    <td class="min-w-48 max-w-72 text-sm">{{ $v->description }}
                        @if ($v->allocations)<div class="text-xs text-slate-500">سداد: @foreach (collect($v->allocations)->take(3) as $a)<bdi dir="ltr" class="whitespace-nowrap">{{ $a['number'] }}</bdi>{{ $loop->last ? '' : '، ' }}@endforeach{{ count($v->allocations) > 3 ? ' +'.(count($v->allocations) - 3) : '' }}</div>@endif
                        @if ($v->isCancelled())<div class="text-xs text-rose-600">السبب: {{ $v->cancel_reason }}</div>@endif</td>
                    <td @class(['whitespace-nowrap text-end font-semibold tabular-nums', 'line-through' => $v->isCancelled()]) dir="ltr">{{ $v->direction === 'in' ? '+' : '−' }}{{ $f($v->amount) }}</td>
                    <td class="whitespace-nowrap text-sm">
                        <a href="{{ route('vouchers.show', $v) }}" target="_blank" class="me-2 hover:underline">A4</a>
                        <a href="{{ route('vouchers.show', [$v, 'format' => 'thermal']) }}" target="_blank" class="me-2 hover:underline">حراري</a>
                        <button type="button" class="me-2 hover:underline" onclick="navigator.clipboard.writeText({{ json_encode($v->voucherPublicUrl()) }}).then(() => this.textContent = 'نُسخ')">الرابط</button>
                        @if ($canCash && ! $v->isCancelled() && ! $v->custody_transfer_id && (! $v->cheque || $v->cheque->status === 'pending'))
                            <button type="button" class="text-rose-600 hover:underline" onclick='openForm("dlg-cancel", {}, {{ json_encode(route('vouchers.cancel', $v)) }}, "POST"); document.getElementById("cvNo").textContent = {{ json_encode($v->voucherTitle().' '.$v->voucher_number.' — '.$v->party?->name.' — '.$f($v->amount)) }}; document.querySelector("#dlg-cancel [data-title]").textContent = "إلغاء سند"'>إلغاء</button>
                        @endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="7" class="py-8 text-center text-slate-500">لا توجد سندات في هذه الفترة.</td></tr>
            @endforelse
            </tbody>
        </table>
        <div class="mt-4">{{ $list->links() }}</div>
    </div>

    @if ($canCash)
        @foreach (['rv' => ['in', 'سند قبض من عميل', 'العميل', $customers, 1], 'pv' => ['out', 'سند صرف لمورد', 'المورد', $suppliers, -1]] as $px => [$dir, $label, $who, $parties, $sign])
            <x-form-dialog :id="'dlg-'.$px" :label="$label" :action="route('vouchers.store')" wide>
                <input type="hidden" name="direction" value="{{ $dir }}">
                <div class="sm:col-span-2"><label class="label" for="{{ $px }}-party">{{ $who }}</label>
                    <select id="{{ $px }}-party" name="party_id" class="input" required data-picker="{{ $dir === 'in' ? 'customer' : 'supplier' }}" onchange="vchParty('{{ $px }}', '{{ $dir }}', this)">
                        <option value="">اختر {{ $who }}…</option>
                        @foreach ($parties as $p)@php $due = round($sign * (float) $p->balance, 2); @endphp<option value="{{ $p->id }}" data-due="{{ max($due, 0) }}" @selected(old('party_id') == $p->id && old('direction') === $dir)>{{ $p->name }}{{ $p->phone ? ' · '.$p->phone : '' }}{{ $due > 0 ? ' — مستحق '.$f($due) : '' }}</option>@endforeach
                    </select>
                    <div id="{{ $px }}-due" class="mt-1 text-xs text-slate-500"></div></div>
                <div><label class="label" for="{{ $px }}-amount">المبلغ</label><input id="{{ $px }}-amount" name="amount" type="number" step="0.01" min="0.01" class="input text-lg" required dir="ltr" value="{{ old('direction') === $dir ? old('amount') : '' }}"></div>
                <div><label class="label" for="{{ $px }}-desc">البيان</label><input id="{{ $px }}-desc" name="description" class="input" maxlength="255" placeholder="{{ $dir === 'in' ? 'سداد دفعة من الحساب' : 'سداد مستحقات' }}"></div>
                <div id="{{ $px }}-docs" class="sm:col-span-2" hidden>
                    <div class="mb-1 flex flex-wrap items-baseline justify-between gap-2">
                        <span class="label !mb-0">{{ $dir === 'in' ? 'الفواتير المفتوحة' : 'فواتير المشتريات المفتوحة' }}</span>
                        <span class="text-xs text-slate-500" data-hint>اختر الفواتير اللي يسددها السند، أو اتركها ويتوزع على الأقدم.</span>
                    </div>
                    <div class="max-h-56 overflow-auto rounded-xl border border-slate-200 dark:border-slate-700">
                        <table class="table !text-sm"><thead><tr><th class="w-8"></th><th>الفاتورة</th><th>الاستحقاق</th><th class="text-end">المتبقي</th><th class="w-32 text-end">يُسدد</th></tr></thead><tbody data-rows></tbody></table>
                    </div>
                </div>
                @include('partials.pay-fields', ['prefix' => $px, 'cheque' => true, 'chequeBooks' => $dir === 'out' ? $books : null])
                <p class="text-xs text-slate-500 sm:col-span-2">الفواتير المختارة تُسدد بمبالغها، والباقي من المبلغ يتوزع على الأقدم، والزائد يبقى دفعة على الحساب. التوزيع يظهر في السند وكشف الحساب.</p>
            </x-form-dialog>
        @endforeach

        <script>
            const vchDocsUrl = @js(route('vouchers.open-docs', '__ID__'));
            const vchMoney = v => (+v).toLocaleString('en', {minimumFractionDigits: 2, maximumFractionDigits: 2});
            async function vchParty(px, dir, sel, keep = false) {
                const o = sel.selectedOptions[0], d = +(o?.dataset.due || 0), box = document.getElementById(px + '-docs'), rows = box.querySelector('[data-rows]');
                if (!keep) sel.form.amount.value = d > 0 ? d.toFixed(2) : '';
                document.getElementById(px + '-due').textContent = o?.value ? (d > 0 ? 'المستحق: ' + vchMoney(d) + ' ر.س' : 'لا يوجد مستحق — يُسجل دفعة على الحساب') : '';
                box.hidden = true; rows.innerHTML = '';
                if (!o?.value || d <= 0) return;
                const res = await fetch(vchDocsUrl.replace('__ID__', o.value) + '?direction=' + dir, {headers: {Accept: 'application/json'}});
                if (!res.ok || sel.value !== o.value) return;
                const {data} = await res.json();
                for (const doc of data.docs) {
                    const tr = document.createElement('tr');
                    const late = doc.days > 0 ? '<div class="text-xs font-semibold text-rose-600">متأخرة ' + doc.days + ' يوم</div>' : '';
                    tr.innerHTML = '<td><input type="checkbox" class="h-4 w-4" aria-label="اختيار ' + doc.number + '"></td>'
                        + '<td class="whitespace-nowrap"><bdi dir="ltr" class="font-medium">' + doc.number + '</bdi><div class="text-xs text-slate-500" dir="ltr">' + doc.date + '</div></td>'
                        + '<td class="whitespace-nowrap"><bdi dir="ltr">' + doc.due + '</bdi>' + late + '</td>'
                        + '<td class="whitespace-nowrap text-end tabular-nums" dir="ltr">' + vchMoney(doc.open) + '</td>'
                        + '<td><input type="number" step="0.01" min="0.01" max="' + doc.open + '" class="input !py-1 text-end" dir="ltr" disabled name="allocations[' + doc.id + ']"></td>';
                    const [chk, amt] = tr.querySelectorAll('input');
                    chk.onchange = () => { amt.disabled = !chk.checked; amt.value = chk.checked ? doc.open.toFixed(2) : ''; vchSum(px, d); };
                    amt.oninput = () => vchSum(px, d);
                    rows.append(tr);
                }
                if (data.unlinked > 0.004) rows.insertAdjacentHTML('beforeend', '<tr><td></td><td colspan="2" class="text-xs text-slate-500">رصيد غير مرتبط بفاتورة (افتتاحي/تسوية)</td><td class="text-end tabular-nums" dir="ltr">' + vchMoney(data.unlinked) + '</td><td></td></tr>');
                box.hidden = !data.docs.length;
            }
            function vchSum(px, due) {
                const box = document.getElementById(px + '-docs'), picked = [...box.querySelectorAll('input[type=number]:not(:disabled)')];
                const sum = picked.reduce((t, i) => t + (+i.value || 0), 0);
                document.getElementById(px + '-amount').value = picked.length ? sum.toFixed(2) : (due > 0 ? due.toFixed(2) : '');
                box.querySelector('[data-hint]').textContent = picked.length ? picked.length + ' فاتورة · ' + vchMoney(sum) + ' ر.س' : 'اختر الفواتير اللي يسددها السند، أو اتركها ويتوزع على الأقدم.';
            }
            // بعد خطأ تحقق: يرجع جدول الفواتير بدون ما يغيّر المبلغ المكتوب
            addEventListener('DOMContentLoaded', () => [['rv', 'in'], ['pv', 'out']].forEach(([px, dir]) => { const s = document.getElementById(px + '-party'); if (s?.value) vchParty(px, dir, s, true); }));
        </script>

        <x-form-dialog id="dlg-cancel" label="إلغاء سند" :action="'#'">
            <div class="sm:col-span-2 text-sm">السند: <b id="cvNo"></b></div>
            <div class="sm:col-span-2"><label class="label" for="cv-reason">سبب الإلغاء</label><input id="cv-reason" name="reason" class="input" required maxlength="255" placeholder="مثال: الشيك ارتد / تسجيل مكرر"></div>
            <p class="text-xs text-slate-500 sm:col-span-2">يُسجل حركة عكسية بنفس الطريقة والحساب (النقد يطلع من الصندوق أو العهدة)، ويرجع رصيد الطرف كما كان. السند يبقى بالرقم نفسه مختوماً «ملغي».</p>
        </x-form-dialog>
        @if ($errors->any() && old('direction'))<script>addEventListener('DOMContentLoaded', () => document.getElementById(@js(old('direction') === 'in' ? 'dlg-rv' : 'dlg-pv')).showModal())</script>@endif
    @endif
    @if (session('print_voucher'))<script>addEventListener('DOMContentLoaded', () => window.open(@js(route('vouchers.show', session('print_voucher'), false)), '_blank'))</script>@endif
</x-layouts.app>
