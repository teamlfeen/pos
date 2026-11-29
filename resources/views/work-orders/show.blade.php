{{-- أمر شغل: البيانات، وتقرير الفني، والقطع والأجور، والصور، والحالة، وطلب الفاتورة، وإبلاغ العميل --}}
@php
    $st = \App\Models\WorkOrder::STATUSES;
    $steps = ['new', 'in_progress', 'ready', 'delivered'];
    $cur = array_search($order->status, $steps, true);
    $req = $order->invoiceRequest;
    $invoice = $req?->invoice;
    $locked = $req && in_array($req->status, ['pending', 'accepted'], true);
    $phone = $order->phone();
    $wa = $phone ? '966'.ltrim(preg_replace('/\D/', '', $phone), '0') : null;
    $tz = config('app.display_timezone');
    $btnLabel = ['in_progress' => __('بدء العمل'), 'ready' => __('جاهز للتسليم'), 'delivered' => __('تسليم للعميل'), 'new' => __('إرجاع إلى جديد'), 'cancelled' => __('إلغاء الأمر')];
@endphp
<x-layouts.app :title="__('أمر شغل :number', ['number' => $order->number])">
    <x-slot:actions>
        <a href="{{ route('work-orders.print', $order) }}" target="_blank" class="btn btn-ghost">{{ __('إيصال الاستلام') }}</a>
        <a href="{{ route('work-orders.approval', $order) }}" target="_blank" class="btn btn-ghost">{{ __('ورقة الموافقة') }}</a>
        @if ($wa)
            <a class="btn btn-ghost" target="_blank" rel="noopener" href="https://wa.me/{{ $wa }}?text={{ rawurlencode($order->status === 'ready'
                ? __('السلام عليكم :name، :item جاهز للاستلام من :store (أمر الشغل :number).', ['name' => $order->customerLabel(), 'item' => $order->item, 'store' => auth()->user()->establishment->name, 'number' => $order->number])
                : __('السلام عليكم :name، استلمنا :item في :store برقم أمر الشغل :number، وسنبلغك عند الانتهاء.', ['name' => $order->customerLabel(), 'item' => $order->item, 'store' => auth()->user()->establishment->name, 'number' => $order->number])) }}">{{ __('واتساب العميل') }}</a>
        @endif
    </x-slot:actions>

    {{-- مراحل الأمر --}}
    <div class="card mb-4 !p-4">
        @if ($order->status === 'cancelled')
            <div class="flex items-center gap-2 text-rose-600"><span class="badge badge-bad">{{ __('ملغي') }}</span> {{ __('أُلغي هذا الأمر.') }}</div>
        @else
            <ol class="grid grid-cols-4 gap-2 text-center text-xs sm:text-sm">
                @foreach ($steps as $i => $s)
                    <li class="flex flex-col items-center gap-1.5">
                        <span @class(['grid size-8 place-items-center rounded-full border-2 font-bold tabular-nums', 'border-brand-600 bg-brand-600 text-on-brand' => $i <= $cur, 'border-slate-300 text-slate-400 dark:border-slate-600' => $i > $cur])>{{ $i < $cur ? '✓' : $i + 1 }}</span>
                        <span @class(['font-semibold' => $i === $cur, 'text-slate-500' => $i !== $cur])>{{ __($st[$s]) }}</span>
                        @if ($s === 'ready' && $order->ready_at)<span class="text-[11px] text-slate-400">{{ $order->ready_at->timezone($tz)->format('m-d H:i') }}</span>@endif
                        @if ($s === 'delivered' && $order->delivered_at)<span class="text-[11px] text-slate-400">{{ $order->delivered_at->timezone($tz)->format('m-d H:i') }}</span>@endif
                    </li>
                @endforeach
            </ol>
        @endif
        @if (\App\Models\WorkOrder::NEXT[$order->status])
            <div class="mt-4 flex flex-wrap justify-center gap-2 border-t border-slate-200 pt-4 dark:border-slate-800">
                @foreach (\App\Models\WorkOrder::NEXT[$order->status] as $n)
                    <form method="POST" action="{{ route('work-orders.status', $order) }}" @if ($n === 'cancelled') onsubmit="return confirm('{{ __('إلغاء أمر الشغل؟') }}')" @endif>
                        @csrf <input type="hidden" name="status" value="{{ $n }}">
                        <button @class(['btn', 'btn-primary' => in_array($n, ['in_progress', 'ready', 'delivered'], true), 'btn-ghost' => ! in_array($n, ['in_progress', 'ready', 'delivered'], true), '!text-rose-600' => $n === 'cancelled'])>{{ $btnLabel[$n] }}</button>
                    </form>
                @endforeach
            </div>
        @endif
        @error('status')<p class="mt-2 text-center text-sm text-rose-600">{{ $message }}</p>@enderror
        @error('report')<p class="mt-2 text-center text-sm text-rose-600">{{ $message }}</p>@enderror
    </div>

    <div class="grid gap-4 xl:grid-cols-[minmax(0,1fr)_22rem]">
        <div class="min-w-0 space-y-4">
            {{-- البيانات --}}
            <div class="card grid gap-4 sm:grid-cols-2">
                <div><div class="text-xs text-slate-500">{{ __('العميل') }}</div><div class="font-semibold">@if ($order->party)<a class="hover:underline" href="{{ route('parties.show', $order->party) }}">{{ $order->party->name }}</a>@else{{ $order->customerLabel() }}@endif</div>@if ($phone)<div class="text-sm text-slate-500" dir="ltr">{{ $phone }}</div>@endif</div>
                <div><div class="text-xs text-slate-500">{{ __('الجهاز / المركبة') }}</div><div class="font-semibold">{{ $order->item }}</div>@if ($order->identifier)<div class="text-sm text-slate-500" dir="auto">{{ $order->identifier }}</div>@endif</div>
                <div class="sm:col-span-2"><div class="text-xs text-slate-500">{{ __('العطل كما وصفه العميل') }}</div><div class="whitespace-pre-line">{{ $order->problem }}</div></div>
                <div class="text-sm text-slate-500 sm:col-span-2">{{ __('استلمه :user في :date · :branch', ['user' => $order->user->name, 'date' => $order->created_at->timezone($tz)->format('Y-m-d H:i'), 'branch' => $order->branch->name]) }}</div>
            </div>

            {{-- بنود العمل: لكل بند نوع وشرح --}}
            <form method="POST" action="{{ route('work-orders.update', $order) }}" class="card space-y-3" id="tasks">
                @csrf @method('PUT') <input type="hidden" name="task_rows" value="1">
                <div class="flex items-center justify-between gap-2"><div class="font-bold">{{ __('البنود') }}</div><span class="text-xs text-slate-500">{{ __('عطل، أو إضافة، أو إصلاح، أو غيره، ولكل بند شرحه.') }}</span></div>
                @error('tasks')<p class="text-sm text-rose-600">{{ $message }}</p>@enderror
                <div id="woTasks" class="space-y-2"></div>
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <button type="button" class="btn btn-ghost" onclick="woTask()">+ {{ __('بند') }}</button>
                    <button class="btn btn-primary">{{ __('حفظ البنود') }}</button>
                </div>
            </form>

            {{-- تقرير الفني --}}
            <form method="POST" action="{{ route('work-orders.update', $order) }}" class="card space-y-3">
                @csrf @method('PUT')
                <div class="font-bold">{{ __('تقرير الفني') }}</div>
                <div class="grid gap-3 sm:grid-cols-3">
                    <div><label class="label" for="wo-tech">{{ __('الفني') }}</label><select id="wo-tech" name="technician_id" class="input"><option value="">—</option>@foreach ($technicians as $t)<option value="{{ $t->id }}" @selected($order->technician_id === $t->id)>{{ $t->name }}</option>@endforeach</select></div>
                    <div><label class="label" for="wo-date">{{ __('موعد التسليم المتوقع') }}</label><input id="wo-date" name="promised_on" type="date" class="input" value="{{ $order->promised_on?->format('Y-m-d') }}"></div>
                    <div><label class="label" for="wo-est">{{ __('التكلفة التقديرية') }}</label><input id="wo-est" name="estimate" type="number" min="0" step="0.01" class="input tabular-nums" dir="ltr" value="{{ $order->estimate }}"></div>
                </div>
                <div><label class="label" for="wo-report">{{ __('الفحص وما تم إصلاحه') }}</label><textarea id="wo-report" name="report" rows="4" class="input" maxlength="5000" placeholder="{{ __('السبب، والقطع المستبدلة، والاختبار بعد الإصلاح…') }}">{{ old('report', $order->report) }}</textarea></div>
                <div><label class="label" for="wo-notes">{{ __('ملاحظات') }}</label><textarea id="wo-notes" name="notes" rows="2" class="input" maxlength="2000">{{ old('notes', $order->notes) }}</textarea></div>
                <div class="flex justify-end"><button class="btn btn-primary">{{ __('حفظ') }}</button></div>
            </form>

            {{-- القطع والأجور --}}
            <form method="POST" action="{{ route('work-orders.update', $order) }}" class="card space-y-3">
                @csrf @method('PUT') <input type="hidden" name="lines" value="1">
                <div class="flex items-center justify-between gap-2"><div class="font-bold">{{ __('القطع والأجور') }}</div><span class="text-xs text-slate-500">{{ __('الأجور صنف من نوع «خدمة» في الأصناف.') }}</span></div>
                @error('items')<p class="text-sm text-rose-600">{{ $message }}</p>@enderror
                <div id="woItems" class="space-y-2"></div>
                <div class="flex flex-wrap items-center justify-between gap-2">
                    @unless ($locked)<button type="button" class="btn btn-ghost" onclick="woAdd()">+ {{ __('قطعة أو أجر') }}</button>@endunless
                    <div class="text-sm">{{ __('الإجمالي التقريبي') }} <span id="woTotal" class="font-bold tabular-nums">0.00</span> <x-sar class="text-[0.85em] opacity-70" /></div>
                </div>
                @unless ($locked)<div class="flex justify-end"><button class="btn btn-primary">{{ __('حفظ القطع والأجور') }}</button></div>@endunless
            </form>

            {{-- الصور --}}
            <div class="card space-y-3" id="photos">
                @if ($order->isOpen() && $order->photos->count() < \App\Services\WorkOrderService::MAX_PHOTOS)
                    <div class="flex flex-wrap items-center gap-3 rounded-xl border border-slate-200 p-3 dark:border-slate-700">
                        @if ($order->uploadOpen())
                            <img src="{{ \App\Support\Barcode::qrDataUri(route('work-orders.upload', $order->upload_token), 160) }}" alt="{{ __('رمز رفع الصور') }}" class="size-28 rounded-lg bg-white p-1">
                            <div class="min-w-0 flex-1 text-sm">
                                <div class="font-semibold">{{ __('ارفع من الهاتف') }}</div>
                                <p class="text-slate-500">{{ __('امسح الرمز بكاميرا الهاتف، وصوّر، وارفع. تظهر الصور هنا بعد تحديث الصفحة. الرابط صالح حتى :time.', ['time' => $order->upload_expires_at->timezone($tz)->format('H:i')]) }}</p>
                                <button type="button" class="mt-1 text-xs text-slate-500 underline" onclick="navigator.clipboard?.writeText(@js(route('work-orders.upload', $order->upload_token))); this.textContent = @js(__('نُسخ الرابط'))">{{ __('نسخ الرابط') }}</button>
                            </div>
                        @else
                            <div class="min-w-0 flex-1 text-sm"><div class="font-semibold">{{ __('ارفع من الهاتف') }}</div><p class="text-slate-500">{{ __('رمز QR يمسحه الهاتف ليرفع الصور مباشرة إلى هذا الأمر بلا دخول (صالح ساعتين).') }}</p></div>
                        @endif
                        <form method="POST" action="{{ route('work-orders.upload-link', $order) }}">@csrf<button class="btn btn-ghost">{{ $order->uploadOpen() ? __('رمز جديد') : __('إظهار الرمز') }}</button></form>
                    </div>
                @endif
                <div class="flex items-center justify-between gap-2"><div class="font-bold">{{ __('الصور') }} <span class="text-sm font-normal text-slate-500 tabular-nums">{{ $order->photos->count() }}/{{ \App\Services\WorkOrderService::MAX_PHOTOS }}</span></div></div>
                @if ($order->photos->count() < \App\Services\WorkOrderService::MAX_PHOTOS)
                    <form method="POST" action="{{ route('work-orders.photos.store', $order) }}" enctype="multipart/form-data" class="flex flex-wrap items-end gap-2">
                        @csrf
                        <div class="min-w-0 flex-1 basis-52"><label class="label" for="wo-ph">{{ __('صور قبل أو بعد الإصلاح') }}</label><input id="wo-ph" name="photos[]" type="file" accept="image/*" capture="environment" multiple required class="input !py-1.5 text-sm"></div>
                        <div class="min-w-0 flex-1 basis-40"><label class="label" for="wo-cap">{{ __('وصف') }}</label><input id="wo-cap" name="caption" class="input" maxlength="120" placeholder="{{ __('قبل الإصلاح، القطعة التالفة…') }}"></div>
                        <button class="btn btn-primary">{{ __('رفع') }}</button>
                    </form>
                    @error('photos')<p class="text-sm text-rose-600">{{ $message }}</p>@enderror @error('photos.*')<p class="text-sm text-rose-600">{{ $message }}</p>@enderror @error('photo')<p class="text-sm text-rose-600">{{ $message }}</p>@enderror
                @endif
                @if ($order->photos->isNotEmpty())
                    <div class="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-4">
                        @foreach ($order->photos as $ph)
                            <figure class="group relative overflow-hidden rounded-xl border border-slate-200 dark:border-slate-700">
                                <a href="{{ route('work-orders.photos.show', [$order, $ph]) }}" target="_blank"><img src="{{ route('work-orders.photos.show', [$order, $ph]) }}" alt="{{ $ph->caption ?? __('صورة') }}" class="aspect-square w-full object-cover" loading="lazy"></a>
                                <figcaption class="px-2 py-1.5 text-xs"><span class="block truncate">{{ $ph->caption ?? '—' }}</span><span class="text-slate-500">{{ $ph->user->name }} · {{ $ph->created_at->timezone($tz)->format('m-d H:i') }}</span></figcaption>
                                <form method="POST" action="{{ route('work-orders.photos.destroy', [$order, $ph]) }}" class="absolute end-1.5 top-1.5" onsubmit="return confirm('{{ __('حذف الصورة؟') }}')">@csrf @method('DELETE')<button class="grid size-7 place-items-center rounded-full bg-black/60 text-xs text-white opacity-80 hover:opacity-100" aria-label="{{ __('حذف الصورة') }}">✕</button></form>
                            </figure>
                        @endforeach
                    </div>
                @else
                    <p class="py-4 text-center text-sm text-slate-500">{{ __('لا توجد صور بعد. صوّر الجهاز عند الاستلام وبعد الإصلاح.') }}</p>
                @endif
            </div>
        </div>

        {{-- الفاتورة والموافقة --}}
        <aside class="space-y-4">
            <div class="card space-y-3">
                <div class="flex items-center justify-between gap-2"><div class="font-bold">{{ __('موافقة العميل') }}</div><a href="{{ route('work-orders.approval', $order) }}" target="_blank" class="text-sm text-slate-500 hover:underline">{{ __('طباعة الورقة') }}</a></div>
                @if ($order->approved_at)
                    <div class="rounded-xl border border-emerald-300 bg-emerald-50 p-3 text-sm text-emerald-800 dark:border-emerald-800 dark:bg-emerald-950/40 dark:text-emerald-300">
                        {{ __('وقّع :name في :date', ['name' => $order->approved_name, 'date' => $order->approved_at->timezone($tz)->format('Y-m-d H:i')]) }}
                    </div>
                    <form method="POST" action="{{ route('work-orders.approve', $order) }}" onsubmit="return confirm('{{ __('إلغاء تسجيل الموافقة؟') }}')">@csrf<input type="hidden" name="undo" value="1"><button class="text-xs text-slate-500 hover:text-rose-600">{{ __('إلغاء التسجيل') }}</button></form>
                @else
                    <p class="text-sm text-slate-500">{{ __('اختياري: اطبع الورقة بالبنود وشروط المركز ليوقّعها العميل، ثم سجّل اسمه هنا.') }}</p>
                    <form method="POST" action="{{ route('work-orders.approve', $order) }}" class="flex gap-2">
                        @csrf
                        <input name="name" class="input min-w-0 flex-1" maxlength="120" value="{{ old('name', $order->customerLabel()) }}" aria-label="{{ __('اسم من وقّع') }}" required>
                        <button class="btn btn-primary shrink-0">{{ __('وقّع') }}</button>
                    </form>
                    @error('name')<p class="text-sm text-rose-600">{{ $message }}</p>@enderror
                @endif
            </div>
            <div class="card space-y-3 xl:sticky xl:top-[calc(var(--stick2,0px)+1rem)]">
                <div class="font-bold">{{ __('الفاتورة') }}</div>
                @if ($invoice)
                    <div class="rounded-xl border border-emerald-300 bg-emerald-50 p-3 text-sm text-emerald-800 dark:border-emerald-800 dark:bg-emerald-950/40 dark:text-emerald-300">
                        {{ __('صدرت الفاتورة') }} <a class="font-bold underline" dir="ltr" href="{{ route('invoices.show', $invoice) }}">{{ $invoice->number }}</a> · <span class="tabular-nums">{{ number_format((float) $invoice->total, 2) }}</span> <x-sar class="text-[0.85em]" />
                    </div>
                @elseif ($req && $req->status === 'pending')
                    <div class="rounded-xl border border-slate-300 p-3 text-sm dark:border-slate-600">{{ __('طلب الفاتورة :number بانتظار التحصيل في الصندوق.', ['number' => $req->number]) }}</div>
                @else
                    @if ($req)<div class="text-sm text-rose-600">{{ __('طلب الفاتورة السابق :status.', ['status' => __(\App\Models\InvoiceRequest::STATUSES[$req->status] ?? $req->status)]) }}</div>@endif
                    <p class="text-sm text-slate-500">{{ __('بعد إضافة القطع والأجور أرسل طلب الفاتورة إلى الصندوق، ويحصّل الكاشير ويصدر الفاتورة.') }}</p>
                    @if ($order->items && $order->isOpen())
                        <form method="POST" action="{{ route('work-orders.invoice', $order) }}" class="space-y-2">
                            @csrf
                            <select name="cash_register_id" class="input" aria-label="{{ __('الصندوق') }}">@foreach ($registers as $r)<option value="{{ $r->id }}">{{ $r->name }}{{ $r->openSession ? '' : ' ('.__('مغلق').')' }}</option>@endforeach</select>
                            <button class="btn btn-primary w-full">{{ __('إرسال طلب الفاتورة') }}</button>
                        </form>
                    @endif
                @endif
                @if ($order->estimate)<div class="flex justify-between border-t border-slate-200 pt-3 text-sm dark:border-slate-800"><span>{{ __('التكلفة التقديرية') }}</span><span class="tabular-nums">{{ number_format((float) $order->estimate, 2) }} <x-sar class="text-[0.85em] opacity-70" /></span></div>@endif
            </div>
        </aside>
    </div>

    <script>
        const woProducts = @json($products), woLines = @json($order->items ?? []), woLocked = @json($locked);
        let woN = 0;
        const esc = (t) => String(t ?? '').replace(/[&<>"]/g, (c) => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;'}[c]));
        function woTotal() {
            let t = 0;
            document.querySelectorAll('#woItems [data-line]').forEach((row) => {
                const p = woProducts.find((x) => x.id === +row.querySelector('[data-p]').value); if (!p) return;
                const u = p.units.find((x) => x.id === +row.querySelector('[data-u]').value);
                t += (u ? +u.price : +p.price) * (+row.querySelector('[data-q]').value || 0) - (+row.querySelector('[data-d]').value || 0);
            });
            document.getElementById('woTotal').textContent = t.toFixed(2);
        }
        function woAdd(line = null) {
            const i = woN++, row = document.createElement('div');
            row.dataset.line = 1; row.className = 'grid grid-cols-[minmax(0,1fr)_6rem_5rem_2rem] gap-2 max-sm:grid-cols-[minmax(0,1fr)_5rem_2rem]';
            row.innerHTML = `<select name="items[${i}][product_id]" class="input" data-p data-picker="product" data-picker-add="0" ${woLocked ? 'disabled' : ''}>${woProducts.map((p) => `<option value="${p.id}">${esc(p.name)} · ${(+p.price).toFixed(2)}</option>`).join('')}</select>
                <select name="items[${i}][unit_id]" class="input max-sm:hidden" data-u ${woLocked ? 'disabled' : ''}></select>
                <input name="items[${i}][quantity]" type="number" min="0.001" step="0.001" value="${line?.quantity ?? 1}" class="input tabular-nums" data-q aria-label="${__('الكمية')}" ${woLocked ? 'disabled' : ''}>
                <input type="hidden" name="items[${i}][discount]" value="${line?.discount ?? 0}" data-d>
                ${woLocked ? '<span></span>' : `<button type="button" class="text-slate-400 hover:text-rose-600" aria-label="${__('حذف')}" onclick="this.parentElement.remove(); woTotal()">✕</button>`}`;
            const [ps, us] = row.querySelectorAll('select');
            if (line) ps.value = line.product_id;
            const fill = () => { const p = woProducts.find((x) => x.id === +ps.value); if (!p) return; us.innerHTML = `<option value="">${esc(p.unit)}</option>` + p.units.map((u) => `<option value="${u.id}">${esc(u.name)} — ${(+u.price).toFixed(2)}</option>`).join(''); if (line?.unit_id) us.value = line.unit_id; woTotal(); };
            ps.addEventListener('change', () => { line = null; fill(); }); us.onchange = woTotal; row.querySelector('[data-q]').oninput = woTotal;
            document.getElementById('woItems').append(row); fill();
            window.picker?.enhance(ps);
        }
        woLines.forEach((l) => woAdd(l));
        const woTypes = @json(collect(\App\Models\WorkOrder::TASK_TYPES)->map(fn ($l) => __($l))), woTaskRows = @json($order->tasks ?? []);
        let woT = 0;
        function woTask(t = null) {
            const i = woT++, row = document.createElement('div');
            row.className = 'grid grid-cols-[7rem_minmax(0,1fr)_2rem] items-start gap-2';
            row.innerHTML = `<select name="tasks[${i}][type]" class="input" aria-label="${__('النوع')}">${Object.entries(woTypes).map(([k, l]) => `<option value="${k}" ${t?.type === k ? 'selected' : ''}>${esc(l)}</option>`).join('')}</select>
                <textarea name="tasks[${i}][text]" rows="1" maxlength="500" class="input" placeholder="${__('الشرح')}" aria-label="${__('الشرح')}">${esc(t?.text ?? '')}</textarea>
                <button type="button" class="mt-2 text-slate-400 hover:text-rose-600" aria-label="${__('حذف')}" onclick="this.parentElement.remove()">✕</button>`;
            document.getElementById('woTasks').append(row);
        }
        woTaskRows.forEach((t) => woTask(t));
        if (!woTaskRows.length) woTask();
        if (!woLines.length && !woLocked && woProducts.length) document.getElementById('woTotal').textContent = '0.00';
    </script>
</x-layouts.app>
