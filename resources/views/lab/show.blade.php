{{-- طلب الفحص (TAS-2982): المريض وجهة الطلب، والعينات بباركودها وحالاتها، ولكل تحليل نموذج نتيجة بالمدى المرجعي للمريض وإبراز غير الطبيعي،
     ولكل أشعة تقرير بالقالب ومرفقات ورابط PACS، ثم الاعتماد (lab.approve) والتسليم برابط آمن أو رسالة أو واتساب، والفاتورة إلى الصندوق --}}
@php
    $tz = config('app.display_timezone');
    $st = \App\Models\LabOrderItem::STATUSES;
    $cur = \App\Support\Currency::symbol(auth()->user()->establishment->currency);
    $money = fn ($v) => rtrim(rtrim(number_format((float) $v, 2), '0'), '.');
    $age = $order->ageYears();
    $open = $order->isOpen();
    $items = $order->items->where('status', '!=', 'cancelled');
    $tubes = $items->where('kind', 'lab')->groupBy('barcode');
    $fmt = fn ($v) => $v === null ? null : rtrim(rtrim(number_format((float) $v, 4, '.', ''), '0'), '.');
    $refLabel = fn ($r) => $r ? (($r['low'] !== null && $r['high'] !== null) ? $fmt($r['low']).' – '.$fmt($r['high']) : ($r['low'] !== null ? '≥ '.$fmt($r['low']) : ($r['high'] !== null ? '≤ '.$fmt($r['high']) : ($r['text'] ?? '')))) : '—';
    $badge = fn ($s) => ['badge whitespace-nowrap', 'badge-warn' => in_array($s, ['ordered', 'ready'], true), 'badge-good' => $s === 'approved', 'badge-bad' => $s === 'cancelled'];
    $dt = fn ($d) => $d ? "\u{2066}".$d->timezone($tz)->format('Y-m-d H:i')."\u{2069}" : '';
    $delivered = in_array($order->status, ['approved', 'delivered'], true);
@endphp
<x-layouts.app :title="__('طلب فحص :number', ['number' => $order->number])">
    <x-slot:actions>
        <a href="{{ route('lab.index') }}" class="btn btn-ghost">{{ __('الطلبات') }}</a>
        @if ($tubes->isNotEmpty())<a href="{{ route('lab.orders.label', $order) }}" target="_blank" class="btn btn-ghost">{{ __('ملصقات العينات') }}</a>@endif
        <a href="{{ route('lab.orders.print', $order) }}" target="_blank" class="btn btn-ghost">{{ __('طباعة التقرير') }}</a>
        @if ($delivered)<a href="{{ route('lab.orders.pdf', $order) }}" target="_blank" class="btn btn-ghost">PDF</a>@endif
    </x-slot:actions>

    <div class="grid gap-4 lg:grid-cols-[minmax(0,1fr)_20rem]">
        <div class="space-y-4">
            <section class="card">
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div class="min-w-0">
                        <div class="text-lg font-bold">{{ $order->patient_name }}</div>
                        <div class="mt-0.5 flex flex-wrap gap-x-3 text-sm text-slate-500">
                            <span>{{ $order->patient_sex ? __(\App\Models\Party::GENDERS[$order->patient_sex]) : __('الجنس غير محدد') }}</span>
                            <span>{{ $age !== null ? \App\Services\Lab::ageLabel($age) : __('العمر غير محدد') }}</span>
                            @if ($order->patient_phone)<span dir="ltr">{{ $order->patient_phone }}</span>@endif
                            @if ($order->party)<a href="{{ route('parties.show', $order->party) }}" class="underline">{{ __('ملف العميل') }}</a>@endif
                        </div>
                        <div class="mt-1 text-sm">{{ $order->doctor_name ? __('بطلب د. :name', ['name' => $order->doctor_name]) : __(\App\Models\LabOrder::SOURCES[$order->source]) }}@if ($order->referrer) · {{ $order->referrer }}@endif · {{ $order->branch?->name }}</div>
                        @if ($order->notes)<div class="mt-1 text-sm text-slate-600 dark:text-slate-300">{{ $order->notes }}</div>@endif
                    </div>
                    <span @class($badge($order->status))>{{ __(\App\Models\LabOrder::STATUSES[$order->status]) }}</span>
                </div>
                @if (! $order->patient_sex || $age === null)
                    <p class="mt-3 rounded-lg border border-dashed border-slate-300 px-3 py-2 text-sm dark:border-slate-600">{{ __('بلا جنس أو تاريخ ميلاد تُطبق القيم المرجعية العامة فقط.') }}</p>
                @endif
            </section>

            @if ($tubes->isNotEmpty())
                <section class="card">
                    <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
                        <h2 class="font-bold">{{ __('العينات') }}</h2>
                        @if ($open)
                            <div class="flex flex-wrap gap-1.5">
                                @if ($items->where('kind', 'lab')->where('status', 'ordered')->isNotEmpty())
                                    <form method="POST" action="{{ route('lab.orders.advance', $order) }}">@csrf<input type="hidden" name="to" value="collected"><button class="btn btn-ghost !py-1.5">{{ __('سُحبت كل العينات') }}</button></form>
                                @endif
                                @if ($items->where('kind', 'lab')->whereIn('status', ['ordered', 'collected'])->isNotEmpty())
                                    <form method="POST" action="{{ route('lab.orders.advance', $order) }}">@csrf<input type="hidden" name="to" value="in_lab"><button class="btn btn-ghost !py-1.5">{{ __('استُلمت في المختبر') }}</button></form>
                                @endif
                            </div>
                        @endif
                    </div>
                    <div class="divide-y divide-slate-100 dark:divide-slate-800">
                        @foreach ($tubes as $barcode => $lines)
                            @php $s = $lines->sortBy(fn ($l) => \App\Models\LabOrderItem::ORDER[$l->status] ?? 0)->first(); @endphp
                            <div class="flex flex-wrap items-center gap-3 py-2.5">
                                <span class="font-mono text-sm font-semibold" dir="ltr">{{ $barcode }}</span>
                                <span class="badge">{{ __(\App\Models\LabTest::SAMPLES[$s->sample] ?? 'أخرى') }}</span>
                                <span class="order-last min-w-0 basis-full text-sm text-slate-500 sm:order-none sm:basis-0 sm:flex-1">{{ $lines->map->displayName()->implode(app()->getLocale() === 'ar' ? '، ' : ', ') }}</span>
                                <span class="flex-1 sm:hidden"></span>
                                <span class="text-xs text-slate-500">@if ($s->received_at){{ __('استُلمت :t', ['t' => $s->received_at->timezone($tz)->format('H:i')]) }}@elseif ($s->collected_at){{ __('سُحبت :t', ['t' => $s->collected_at->timezone($tz)->format('H:i')]) }}@endif</span>
                                <span @class($badge($s->status))>{{ __($st[$s->status]) }}</span>
                                @if ($open && in_array($s->status, ['ordered', 'collected'], true))
                                    <form method="POST" action="{{ route('lab.orders.advance', $order) }}">@csrf<input type="hidden" name="barcode" value="{{ $barcode }}"><input type="hidden" name="to" value="{{ $s->status === 'ordered' ? 'collected' : 'in_lab' }}">
                                        <button class="btn btn-ghost !py-1">{{ $s->status === 'ordered' ? __('سُحبت') : __('استلام') }}</button></form>
                                @endif
                            </div>
                        @endforeach
                    </div>
                </section>
            @endif

            @foreach ($items as $item)
                @php $locked = ! $open || $item->status === 'approved' || ($item->kind === 'lab' && in_array($item->status, ['ordered', 'collected'], true)); @endphp
                <section class="card scroll-mt-20" id="i{{ $item->id }}" data-lab-item>
                    <div class="mb-3 flex flex-wrap items-center gap-2">
                        <h2 class="min-w-0 flex-1 font-bold">{{ $item->displayName() }} <span class="text-sm font-normal text-slate-500" dir="ltr">{{ $item->code }}</span>
                            @if ($item->kind === 'radiology')<span class="badge">{{ __(\App\Models\LabTest::MODALITIES[$item->modality] ?? 'أشعة') }}</span>@endif</h2>
                        <span @class($badge($item->status))>{{ __($st[$item->status]) }}</span>
                    </div>

                    @if ($item->kind === 'lab' && in_array($item->status, ['ordered', 'collected'], true))
                        <p class="text-sm text-slate-500">{{ __('تُدخل النتيجة بعد استلام العينة في المختبر.') }}</p>
                    @else
                        <form method="POST" action="{{ route('lab.orders.items.result', [$order, $item]) }}" class="space-y-3">@csrf @method('PUT')
                            @if ($item->kind === 'lab')
                                @php $params = $item->test?->params ?? collect(); $saved = $item->results->keyBy('lab_test_param_id'); @endphp
                                <div class="overflow-x-auto">
                                    <table class="table">
                                        <thead><tr><th>{{ __('الفحص') }}</th><th>{{ __('النتيجة') }}</th><th class="max-sm:hidden">{{ __('الوحدة') }}</th><th class="max-sm:hidden">{{ __('المدى المرجعي') }}</th><th class="w-8 !px-1"></th></tr></thead>
                                        <tbody>
                                        @if ($params->isEmpty())
                                            @php $r0 = $item->results->first(); @endphp
                                            <tr><td>{{ $item->displayName() }}</td><td><input name="values[main]" value="{{ $r0?->value }}" class="input !py-1 w-32 min-w-24" dir="auto" maxlength="120" @disabled($locked)></td><td class="max-sm:hidden"></td><td class="max-sm:hidden">—</td><td></td></tr>
                                        @endif
                                        @foreach ($params as $p)
                                            @php
                                                $r = $saved[$p->id] ?? null;
                                                $range = $r ? ['low' => $r->low, 'high' => $r->high, 'text' => $r->ref_text] : \App\Services\Lab::rangeFor($p, $order->patient_sex, $age);
                                            @endphp
                                            <tr data-ref-low="{{ $range['low'] ?? '' }}" data-ref-high="{{ $range['high'] ?? '' }}" data-ref-text="{{ $range['text'] ?? '' }}">
                                                <td>{{ $p->name }}<span class="block text-xs text-slate-500 sm:hidden"><span dir="ltr">{{ $refLabel($range) }} {{ $p->unit }}</span></span></td>
                                                <td><input name="values[{{ $p->id }}]" value="{{ $r?->value }}" @class(['input !py-1 w-20 tabular-nums sm:w-32', 'font-bold' => $r?->flag]) dir="ltr" maxlength="120" @if ($p->type === 'number') inputmode="decimal" @endif oninput="labFlag(this)" @disabled($locked)></td>
                                                <td dir="ltr" class="text-sm text-slate-500 max-sm:hidden">{{ $p->unit }}</td>
                                                <td dir="ltr" class="whitespace-nowrap text-sm max-sm:hidden">{{ $refLabel($range) }}</td>
                                                <td class="!px-1"><span data-flag @class(['min-w-6 place-items-center rounded-md bg-slate-900 px-1.5 py-0.5 text-xs font-bold text-white dark:bg-white dark:text-slate-900', 'inline-grid' => $r?->flag, 'hidden' => ! $r?->flag]) title="{{ $r?->flag ? __(\App\Models\LabResult::FLAGS[$r->flag]) : '' }}">{{ $r?->flag }}</span></td>
                                            </tr>
                                        @endforeach
                                        </tbody>
                                    </table>
                                </div>
                                <div><label class="label" for="rp{{ $item->id }}">{{ __('ملاحظة على النتيجة') }}</label><input id="rp{{ $item->id }}" name="report" value="{{ $item->report }}" class="input" maxlength="500" @disabled($locked)></div>
                            @else
                                <div><label class="label" for="rp{{ $item->id }}">{{ __('التقرير') }}</label><textarea id="rp{{ $item->id }}" name="report" rows="10" class="input font-[inherit] leading-relaxed" maxlength="20000" @disabled($locked)>{{ $item->report }}</textarea></div>
                                <div><label class="label" for="px{{ $item->id }}">{{ __('رابط الصور في PACS (اختياري)') }}</label><input id="px{{ $item->id }}" name="pacs_url" type="url" value="{{ $item->pacs_url }}" class="input" dir="ltr" maxlength="500" placeholder="https://" @disabled($locked)></div>
                            @endif
                            @unless ($locked)
                                <div class="flex flex-wrap gap-2">
                                    <button class="btn btn-primary" name="ready" value="1">{{ __('النتيجة جاهزة') }}</button>
                                    <button class="btn btn-ghost" name="ready" value="0">{{ __('حفظ مسودة') }}</button>
                                </div>
                            @endunless
                        </form>

                        @if ($item->kind === 'radiology')
                            <div class="mt-4 border-t border-slate-100 pt-3 dark:border-slate-800">
                                <div class="label">{{ __('الصور والمرفقات') }}</div>
                                <div class="flex flex-wrap gap-2">
                                    @foreach ($item->attachments ?? [] as $k => $f)
                                        <div class="flex items-center gap-2 rounded-lg border border-slate-200 px-2 py-1 text-sm dark:border-slate-700">
                                            <a href="{{ route('lab.orders.items.file', [$order, $item, $k]) }}" target="_blank" class="max-w-48 truncate underline">{{ $f['name'] }}</a>
                                            @unless ($locked)<form method="POST" action="{{ route('lab.orders.items.remove', [$order, $item, $k]) }}" onsubmit="return confirm(@js(__('حذف المرفق؟')))">@csrf @method('DELETE')<button class="text-rose-600" aria-label="{{ __('حذف') }}">×</button></form>@endunless
                                        </div>
                                    @endforeach
                                    @if (! $item->attachments)<span class="text-sm text-slate-500">{{ __('لا مرفقات.') }}</span>@endif
                                </div>
                                @unless ($locked)
                                    <form method="POST" action="{{ route('lab.orders.items.upload', [$order, $item]) }}" enctype="multipart/form-data" class="mt-2 flex flex-wrap items-center gap-2">@csrf
                                        <input type="file" name="files[]" multiple accept="image/jpeg,image/png,image/webp,application/pdf" class="text-sm" required>
                                        <button class="btn btn-ghost !py-1.5">{{ __('رفع') }}</button>
                                    </form>
                                @endunless
                            </div>
                        @endif
                    @endif

                    <div class="mt-3 flex flex-wrap items-center gap-2 text-sm">
                        @if ($item->status === 'ready' && $open)
                            @if ($canApprove)
                                <form method="POST" action="{{ route('lab.orders.items.approve', [$order, $item]) }}">@csrf<button class="btn btn-primary !py-1.5">{{ __('اعتماد النتيجة') }}</button></form>
                            @else
                                <span class="text-slate-500">{{ __('بانتظار اعتماد المسؤول.') }}</span>
                            @endif
                        @endif
                        @if ($item->status === 'approved')
                            <span class="text-slate-500">{{ __('اعتمدها :name في :t', ['name' => $item->approver?->name ?? '—', 't' => $dt($item->approved_at)]) }}</span>
                            @if ($canApprove && $order->status !== 'delivered')
                                <form method="POST" action="{{ route('lab.orders.items.reopen', [$order, $item]) }}" onsubmit="return confirm(@js(__('إلغاء الاعتماد لتصحيح النتيجة؟')))">@csrf<button class="btn btn-ghost !py-1">{{ __('إلغاء الاعتماد') }}</button></form>
                            @endif
                        @endif
                    </div>
                </section>
            @endforeach
        </div>

        <aside class="space-y-4">
            <section class="card space-y-2">
                <h2 class="font-bold">{{ __('المبلغ') }}</h2>
                @foreach ($order->panels ?? [] as $p)
                    <div class="flex justify-between gap-2 text-sm"><span>{{ app()->getLocale() === 'en' && ! empty($p['name_en']) ? $p['name_en'] : $p['name'] }}</span><span class="tabular-nums">{{ $money($p['price']) }}</span></div>
                @endforeach
                @foreach ($items->whereNull('panel_id') as $i)
                    <div class="flex justify-between gap-2 text-sm"><span>{{ $i->displayName() }}</span><span class="tabular-nums">{{ $money($i->price) }}</span></div>
                @endforeach
                <div class="flex justify-between border-t border-slate-200 pt-2 font-bold dark:border-slate-700"><span>{{ __('الإجمالي') }}</span><span class="tabular-nums">{{ $money($order->total) }} {{ $cur }}</span></div>
                @if ($order->invoiceRequest)
                    <p class="text-sm text-slate-500">{{ __('طلب الفاتورة :number', ['number' => $order->invoiceRequest->number]) }} — {{ $order->invoiceRequest->status === 'accepted' ? __('مفوتر') : __('بانتظار الصندوق') }}</p>
                @endif
                @if ($order->invoice_id)
                    <p class="text-sm"><a href="{{ route('invoices.show', $order->invoice) }}" class="font-semibold hover:underline">{{ __('الفاتورة :number', ['number' => $order->invoice->number]) }}</a></p>
                @endif
                @php
                    // فوترة التأمين (TAS-2979): للمريض المسجل ببطاقة سارية، وإضافة المجمع الطبي مفعّلة
                    $policies = $order->party_id && ! $order->invoice_id && \App\Support\Addons::on($order->establishment, 'medical')
                        ? \App\Models\PatientPolicy::with('plan.company')->where('party_id', $order->party_id)->where('is_active', true)->get()->filter->valid() : collect();
                @endphp
                @if ($order->status !== 'cancelled' && ! $order->invoice_id && (! $order->invoiceRequest || ! in_array($order->invoiceRequest->status, ['pending', 'accepted'], true)) && $registers->isNotEmpty())
                    @if ($policies->isNotEmpty())
                        <form method="POST" action="{{ route('medical.lab-invoice', $order) }}" class="grid gap-2 rounded-lg border border-slate-200 p-3 dark:border-slate-700">@csrf
                            <div class="text-sm font-semibold">{{ __('فاتورة بالتأمين') }}</div>
                            <select name="policy_id" class="input" aria-label="{{ __('بطاقة التأمين') }}">@foreach ($policies as $pp)<option value="{{ $pp->id }}">{{ $pp->label() }}</option>@endforeach</select>
                            @if ($registers->count() > 1)
                                <select name="cash_register_id" class="input" aria-label="{{ __('الصندوق') }}">@foreach ($registers as $r)<option value="{{ $r->id }}">{{ $r->name }}</option>@endforeach</select>
                            @else
                                <input type="hidden" name="cash_register_id" value="{{ $registers->first()->id }}">
                            @endif
                            <select name="method" class="input" aria-label="{{ __('دفع حصة المريض') }}"><option value="cash">{{ __('حصة المريض نقدًا') }}</option><option value="card">{{ __('حصة المريض بالشبكة') }}</option><option value="credit">{{ __('حصة المريض آجلة') }}</option></select>
                            <button class="btn btn-primary">{{ __('إصدار الفاتورة') }}</button>
                        </form>
                    @endif
                    <form method="POST" action="{{ route('lab.orders.invoice', $order) }}" class="flex gap-2">@csrf
                        @if ($registers->count() > 1)
                            <select name="cash_register_id" class="input" aria-label="{{ __('الصندوق') }}">@foreach ($registers as $r)<option value="{{ $r->id }}">{{ $r->name }}</option>@endforeach</select>
                        @else
                            <input type="hidden" name="cash_register_id" value="{{ $registers->first()->id }}">
                        @endif
                        <button class="btn btn-ghost shrink-0">{{ __('إرسال للصندوق') }}</button>
                    </form>
                @endif
            </section>

            <section class="card space-y-3">
                <h2 class="font-bold">{{ __('تسليم النتيجة') }}</h2>
                @if ($delivered)
                    <div class="flex gap-2"><input class="input text-xs" dir="ltr" readonly value="{{ $resultUrl }}" onfocus="this.select()" aria-label="{{ __('رابط النتيجة') }}">
                        <button type="button" class="btn btn-ghost shrink-0" onclick="navigator.clipboard.writeText(@js($resultUrl)).then(() => toast(@js(__('نُسخ الرابط.')), 'success'))">{{ __('نسخ') }}</button></div>
                    <p class="text-xs text-slate-500">{{ $order->patient_phone ? __('يفتحه المريض بآخر 4 أرقام من جواله.') : __('بلا جوال يفتح الرابط مباشرة، فسلّمه للمريض وحده.') }}</p>
                    <form method="POST" action="{{ route('lab.orders.deliver', $order) }}" class="space-y-2">@csrf
                        @if ($order->patient_phone)<label class="flex items-center gap-2 text-sm"><input type="checkbox" name="sms" value="1" checked> {{ __('أرسل الرابط برسالة نصية') }}</label>@endif
                        <button class="btn btn-primary w-full">{{ $order->status === 'delivered' ? __('إعادة التسليم') : __('تسليم النتيجة') }}</button>
                    </form>
                    @if ($wa = \App\Services\Lab::whatsappUrl($order))<a href="{{ $wa }}" target="_blank" rel="noopener" class="btn btn-ghost w-full">{{ __('إرسال عبر واتساب') }}</a>@endif
                    @if ($order->delivered_at)<p class="text-xs text-slate-500">{{ __('سُلّمت :t', ['t' => $dt($order->delivered_at)]) }}@if ($order->viewed_at) · {{ __('فتحها المريض :t', ['t' => $dt($order->viewed_at)]) }}@endif</p>@endif
                @else
                    <p class="text-sm text-slate-500">{{ __('يظهر رابط النتيجة بعد اعتماد كل الفحوص.') }}</p>
                @endif
            </section>

            @if ($open && ! in_array($order->status, ['approved'], true))
                <form method="POST" action="{{ route('lab.orders.cancel', $order) }}" onsubmit="return confirm(@js(__('إلغاء طلب الفحص؟')))">@csrf<button class="btn btn-ghost w-full !text-rose-600">{{ __('إلغاء الطلب') }}</button></form>
            @endif
        </aside>
    </div>

    <script>
        // إبراز غير الطبيعي أثناء الإدخال بالمدى المرجعي للمريض (الخادم يحسب العلامة نفسها عند الحفظ)
        function labFlag(inp) {
            const tr = inp.closest('tr'), b = tr.querySelector('[data-flag]');
            const v = inp.value.trim().replace(/[٠-٩]/g, d => '٠١٢٣٤٥٦٧٨٩'.indexOf(d)).replace('٫', '.').replace(/^[<>=≤≥ ]+/, '');
            const low = tr.dataset.refLow === '' ? null : +tr.dataset.refLow, high = tr.dataset.refHigh === '' ? null : +tr.dataset.refHigh, text = tr.dataset.refText;
            let f = '';
            if (v !== '' && !isNaN(+v) && (low !== null || high !== null)) f = low !== null && +v < low ? 'L' : (high !== null && +v > high ? 'H' : '');
            else if (v !== '' && text && v.toLowerCase() !== text.toLowerCase()) f = 'A';
            b.textContent = f; b.classList.toggle('hidden', !f); b.classList.toggle('inline-grid', !!f); inp.classList.toggle('font-bold', !!f);
        }
    </script>
</x-layouts.app>
