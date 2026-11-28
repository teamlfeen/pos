@php
    $tz = config('app.display_timezone');
    $tot = $t->totals();
    $q = fn ($v) => rtrim(rtrim(number_format((float) $v, 3, '.', ''), '0'), '.');
    $tone = ['sent' => 'badge-warn', 'received' => 'badge-good', 'cancelled' => 'badge-bad'][$t->status] ?? '';
@endphp
<x-layouts.app :title="__('تحويل :n', ['n' => $t->number])">
    <a href="{{ route('transfers.index') }}" class="mb-3 inline-block text-sm text-slate-500 hover:text-brand-600">→ {{ __('تحويل المخزون') }}</a>

    <div class="mb-4 flex flex-wrap items-center gap-2">
        <span class="badge {{ $tone }}">{{ $t->status === 'sent' ? __('بانتظار الاستلام') : __(\App\Models\StockTransfer::STATUSES[$t->status]) }}</span>
        <div class="ms-auto flex gap-2">
            <a href="{{ route('transfers.voucher', [$t, 'issue']) }}" target="_blank" class="btn btn-ghost">{{ __('طباعة سند الصرف') }}</a>
            @if ($t->status === 'received')<a href="{{ route('transfers.voucher', [$t, 'receipt']) }}" target="_blank" class="btn btn-ghost">{{ __('طباعة سند الاستلام') }}</a>@endif
            @if ($canCancel)
                <form method="POST" action="{{ route('transfers.cancel', $t) }}" onsubmit="return confirm({{ json_encode(__('إلغاء التحويل وإرجاع الكميات للمصدر؟')) }})">@csrf<button class="btn btn-ghost text-rose-600">{{ __('إلغاء التحويل') }}</button></form>
            @endif
        </div>
    </div>

    <div class="mb-4 grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
        <div class="card !p-4">
            <div class="text-xs text-slate-500">{{ __('من (سند صرف)') }}</div>
            <div class="mt-1 font-bold">{{ $t->fromLocation->branch->name }} · {{ $t->fromLocation->name }}</div>
            <div class="mt-1 text-xs text-slate-500"><span dir="ltr">{{ $t->number }}</span> · {{ $t->created_at->timezone($tz)->format('Y-m-d H:i') }} · {{ $t->creator?->name }}</div>
        </div>
        <div class="card !p-4">
            <div class="text-xs text-slate-500">{{ __('إلى (سند استلام)') }}</div>
            <div class="mt-1 font-bold">{{ $t->toLocation->branch->name }} · {{ $t->toLocation->name }}</div>
            <div class="mt-1 text-xs text-slate-500">
                @if ($t->received_at)<span dir="ltr">{{ $t->receipt_number }}</span> · {{ $t->received_at->timezone($tz)->format('Y-m-d H:i') }} · {{ $t->receiver?->name }}
                @elseif ($t->cancelled_at) {{ __('ألغي') }} {{ $t->cancelled_at->timezone($tz)->format('Y-m-d H:i') }} · {{ $t->canceller?->name }}
                @else {{ __('لم يُستلم بعد') }} @endif
            </div>
        </div>
        <x-stat :label="__('الكمية المرسلة')" :value="$q($tot['sent'])" :hint="__(':n صنف', ['n' => count($t->items)])" />
        <x-stat :label="__('قيمة التحويل (بالتكلفة)')" :value="$tot['value']" money :hint="$tot['shortage'] > 0 ? __('عجز :n وحدة', ['n' => $q($tot['shortage'])]) : null" :tone="$tot['shortage'] > 0 ? 'bad' : null" />
    </div>

    <form method="POST" action="{{ route('transfers.receive', $t) }}" class="card overflow-x-auto" id="receiveForm">
        @csrf
        <table class="table">
            <thead><tr>
                <th>#</th><th>{{ __('الرمز') }}</th><th>{{ __('الصنف') }}</th><th>{{ __('الوحدة') }}</th><th class="text-end">{{ __('المرسل') }}</th>
                <th class="text-end">{{ __('المستلم سليم') }}</th><th class="text-end">{{ __('المرفوض') }}</th><th class="text-end">{{ __('العجز') }}</th>
                <th class="text-end">{{ __('التكلفة') }}</th><th class="text-end">{{ __('القيمة') }}</th><th></th>
            </tr></thead>
            <tbody>
            @foreach ($t->items as $n => $i)
                @php
                    $pid = $i['product_id'];
                    $short = \App\Models\StockTransfer::shortage($i);
                    $rej = (float) ($i['rejected_quantity'] ?? 0);
                    $old = old('lines.'.$pid, []);
                @endphp
                <tr data-line="{{ $pid }}" data-sent="{{ $i['quantity'] }}">
                    <td class="text-slate-500">{{ $n + 1 }}</td>
                    <td dir="ltr" class="text-start text-slate-500">{{ $i['sku'] ?? '' }}</td>
                    <td>
                        <div class="font-medium">{{ $i['name'] ?? ('#'.$pid) }}</div>
                        @if (! empty($i['serials']))<div class="mt-1 flex flex-wrap gap-1">@foreach ($i['serials'] as $sn)<a href="{{ route('serials.show', $sn) }}" class="rounded-md border border-slate-200 px-1.5 py-0.5 font-mono text-xs hover:bg-slate-50 dark:border-slate-700 dark:hover:bg-slate-800" dir="ltr">{{ $sn }}</a>@endforeach</div>@endif
                        @if (! $canReceive && ($rej > 0 || ! empty($i['note'])))
                            <div class="mt-0.5 text-xs text-slate-500">
                                @if ($rej > 0)<span class="badge badge-bad">{{ __(\App\Models\StockTransfer::REJECT_REASONS[$i['reject_reason']] ?? '') }} · {{ __(\App\Models\StockTransfer::REJECT_ACTIONS[$i['reject_action']] ?? '') }}</span>@endif
                                {{ $i['note'] ?? '' }}
                            </div>
                        @endif
                    </td>
                    <td>{{ \App\Models\Product::unitLabel($i['unit'] ?? null) }}</td>
                    <td class="text-end tabular-nums">{{ $q($i['quantity']) }}</td>
                    @if ($canReceive)
                        <td class="text-end"><input name="lines[{{ $pid }}][received]" data-f="received" type="number" step="any" min="0" max="{{ $i['quantity'] }}" value="{{ $old['received'] ?? $q($i['quantity']) }}" class="input !w-24 text-end" dir="ltr"></td>
                        <td class="text-end"><input name="lines[{{ $pid }}][rejected]" data-f="rejected" type="number" step="any" min="0" max="{{ $i['quantity'] }}" value="{{ $old['rejected'] ?? 0 }}" class="input !w-24 text-end" dir="ltr"></td>
                        <td class="text-end tabular-nums" data-short>—</td>
                    @else
                        <td class="text-end tabular-nums">{{ isset($i['received_quantity']) ? $q($i['received_quantity']) : '—' }}</td>
                        <td @class(['text-end tabular-nums', 'font-semibold text-rose-600' => $rej > 0])>{{ $rej > 0 ? $q($rej) : '—' }}</td>
                        <td @class(['text-end tabular-nums', 'font-semibold text-rose-600' => $short > 0])>{{ $short > 0 ? $q($short) : '—' }}</td>
                    @endif
                    <td class="text-end tabular-nums text-slate-500">{{ number_format((float) ($i['cost'] ?? 0), 2) }}</td>
                    <td class="text-end tabular-nums">{{ number_format((float) ($i['cost'] ?? 0) * $i['quantity'], 2) }}</td>
                    <td class="text-end">
                        @if ($canReceive)
                            <input type="hidden" name="lines[{{ $pid }}][reason]" data-f="reason" value="{{ $old['reason'] ?? '' }}">
                            <input type="hidden" name="lines[{{ $pid }}][action]" data-f="action" value="{{ $old['action'] ?? 'return' }}">
                            <input type="hidden" name="lines[{{ $pid }}][note]" data-f="note" value="{{ $old['note'] ?? '' }}">
                            <button type="button" class="btn btn-ghost whitespace-nowrap !px-3 !py-1 text-sm" onclick="openLineNote({{ $pid }})"><span data-note-dot class="hidden text-rose-600">●</span> {{ __('ملاحظة') }}</button>
                        @endif
                    </td>
                </tr>
            @endforeach
            </tbody>
        </table>
        @if ($t->notes)<p class="mt-3 text-sm"><span class="text-slate-500">{{ __('ملاحظات الإرسال:') }}</span> {{ $t->notes }}</p>@endif
        @if ($t->receive_notes)<p class="mt-1 text-sm"><span class="text-slate-500">{{ __('ملاحظات الاستلام:') }}</span> {{ $t->receive_notes }}</p>@endif
        @if ($canReceive)
            <div class="mt-4 grid gap-3 border-t border-slate-200 pt-4 sm:grid-cols-[1fr_auto] dark:border-slate-800">
                <div><label class="label">{{ __('ملاحظات الاستلام العامة') }}</label><input name="receive_notes" value="{{ old('receive_notes') }}" class="input" placeholder="{{ __('مثلًا: وصلت الشحنة متأخرة يومًا') }}"></div>
                <button class="btn btn-primary self-end">{{ __('تأكيد الاستلام وإصدار السند') }}</button>
            </div>
            <p class="mt-2 text-xs text-slate-500">{{ __('يدخل السليم مخزون :location. ويعود المرفوض إلى المرسل أو يُتلف حسب اختيارك في الملاحظة، ويُسجَّل الفرق المتبقي عجزًا.', ['location' => $t->toLocation->name]) }}</p>
        @endif
    </form>

    @if ($canReceive)
        <dialog id="dlg-line" class="m-auto w-full max-w-lg rounded-2xl border border-slate-200 bg-white p-0 text-slate-800 shadow-2xl backdrop:bg-black/50 backdrop:backdrop-blur-sm dark:border-slate-800 dark:bg-slate-900 dark:text-slate-100">
            <div class="space-y-4 p-6">
                <div class="flex items-center justify-between">
                    <h3 class="text-lg font-bold">{{ __('ملاحظة الصنف:') }} <span data-name></span></h3>
                    <button type="button" class="text-slate-400 hover:text-slate-900 dark:hover:text-white" onclick="this.closest('dialog').close()" aria-label="{{ __('إغلاق') }}">✕</button>
                </div>
                <div class="grid gap-3 sm:grid-cols-2">
                    <div><label class="label">{{ __('الكمية المرفوضة') }}</label><input id="ln-rejected" type="number" step="any" min="0" class="input" dir="ltr"></div>
                    <div><label class="label">{{ __('سبب الرفض') }}</label><select id="ln-reason" class="input"><option value="">—</option>@foreach (\App\Models\StockTransfer::REJECT_REASONS as $k => $l)<option value="{{ $k }}">{{ __($l) }}</option>@endforeach</select></div>
                    <div class="sm:col-span-2"><label class="label">{{ __('مصير الكمية المرفوضة') }}</label>
                        <div class="flex gap-4 text-sm">@foreach (\App\Models\StockTransfer::REJECT_ACTIONS as $k => $l)<label class="flex items-center gap-2"><input type="radio" name="ln-action" value="{{ $k }}"> {{ __($l) }}</label>@endforeach</div>
                    </div>
                    <div class="sm:col-span-2"><label class="label">{{ __('التفاصيل') }}</label><textarea id="ln-note" rows="4" maxlength="500" class="input" placeholder="{{ __('اكتب كل التفاصيل: حالة الكرتون، رقم التشغيلة، اسم الناقل…') }}"></textarea></div>
                </div>
                <div class="flex justify-end gap-2 border-t border-slate-200 pt-4 dark:border-slate-800">
                    <button type="button" class="btn btn-ghost" onclick="this.closest('dialog').close()">{{ __('إلغاء') }}</button>
                    <button type="button" class="btn btn-primary" onclick="saveLineNote()">{{ __('حفظ الملاحظة') }}</button>
                </div>
            </div>
        </dialog>
        <script>
            const fmt = n => (Math.round(n * 1000) / 1000).toString();
            const row = id => document.querySelector(`[data-line="${id}"]`);
            const f = (r, k) => r.querySelector(`[data-f="${k}"]`);
            // العجز يتحدث مباشرة، والنقطة الحمراء = في السطر رفض أو ملاحظة
            function refresh(r) {
                const short = +r.dataset.sent - (+f(r, 'received').value || 0) - (+f(r, 'rejected').value || 0);
                const cell = r.querySelector('[data-short]');
                cell.textContent = short > 0.0001 ? fmt(short) : (short < -0.0001 ? @js(__('أكثر من المرسل')) : '—');
                cell.className = 'text-end tabular-nums ' + (Math.abs(short) > 0.0001 ? 'font-semibold text-rose-600' : '');
                r.querySelector('[data-note-dot]').classList.toggle('hidden', !(+f(r, 'rejected').value > 0 || f(r, 'note').value));
            }
            let current = null;
            function openLineNote(id) {
                const r = row(id), d = document.getElementById('dlg-line');
                current = id;
                d.querySelector('[data-name]').textContent = r.querySelector('.font-medium').textContent;
                document.getElementById('ln-rejected').value = f(r, 'rejected').value;
                document.getElementById('ln-reason').value = f(r, 'reason').value;
                document.getElementById('ln-note').value = f(r, 'note').value;
                d.querySelectorAll('[name="ln-action"]').forEach(x => x.checked = x.value === (f(r, 'action').value || 'return'));
                d.showModal();
            }
            function saveLineNote() {
                const r = row(current), rej = +document.getElementById('ln-rejected').value || 0, reason = document.getElementById('ln-reason').value;
                if (rej > 0 && !reason) { alert(@js(__('اختر سبب الرفض.'))); return; }
                const before = +f(r, 'rejected').value || 0;
                f(r, 'rejected').value = rej;
                // اللي انرفض ينقص من السليم تلقائيًا
                f(r, 'received').value = fmt(Math.max(0, (+f(r, 'received').value || 0) - (rej - before)));
                f(r, 'reason').value = rej > 0 ? reason : '';
                f(r, 'action').value = document.querySelector('[name="ln-action"]:checked')?.value || 'return';
                f(r, 'note').value = document.getElementById('ln-note').value.trim();
                refresh(r);
                document.getElementById('dlg-line').close();
            }
            document.querySelectorAll('[data-line]').forEach(r => { refresh(r); r.addEventListener('input', () => refresh(r)); });
        </script>
    @endif
</x-layouts.app>
