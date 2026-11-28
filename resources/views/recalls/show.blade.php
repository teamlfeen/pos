@php
    use App\Models\ProductRecall;
    $canManage = auth()->user()->can('stock');
    $total = $byStatus->sum();
    $done = ($byStatus['returned'] ?? 0) + ($byStatus['resolved'] ?? 0);
@endphp
<x-layouts.app :title="__('استدعاء :number', ['number' => $recall->number])" :subtitle="$recall->product->name.' — '.__(ProductRecall::REASONS[$recall->reason] ?? '')">
    <x-slot:actions>
        <a href="{{ route('recalls.index') }}" class="btn btn-ghost">← {{ __('الاستدعاءات') }}</a>
        @if ($canManage)
            @if ($recall->isOpen())<form method="POST" action="{{ route('recalls.refresh', $recall) }}">@csrf<button class="btn btn-ghost" title="{{ __('يضيف العملاء الذين اشتروا من النطاق نفسه بعد إنشاء الاستدعاء') }}">{{ __('تحديث العملاء') }}</button></form>@endif
            <form method="POST" action="{{ route('recalls.toggle', $recall) }}" @if ($recall->isOpen() && ($byStatus['pending'] ?? 0)) onsubmit="return confirm({{ json_encode(__('يوجد :n عميل لم تتواصل معهم بعد. هل تريد إغلاق الاستدعاء؟', ['n' => $byStatus['pending'] ?? 0])) }})" @endif>@csrf<button @class(['btn', 'btn-primary' => $recall->isOpen(), 'btn-ghost' => ! $recall->isOpen()])>{{ $recall->isOpen() ? __('إغلاق الاستدعاء') : __('إعادة فتح') }}</button></form>
        @endif
    </x-slot:actions>

    @if ($recall->isOpen() && $recall->block_sales)
        <div class="mb-4 rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-700 dark:border-rose-900 dark:bg-rose-950/50 dark:text-rose-300">{{ __('بيع «:name» ومتغيراته موقوف في نقطة البيع حتى يُغلق الاستدعاء.', ['name' => $recall->product->name]) }}</div>
    @endif

    <div class="mb-4 grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
        <x-stat :label="__('عملاء متأثرون')" :value="$total" :hint="__(':n قطعة مباعة', ['n' => number_format((float) $contacts->sum('quantity'), 0)])" />
        <x-stat :label="__('بانتظار التواصل')" :value="$byStatus['pending'] ?? 0" :tone="($byStatus['pending'] ?? 0) ? 'bad' : 'good'" />
        <x-stat :label="__('تمت المعالجة / أرجعوا القطعة')" :value="$done" :hint="$total ? round($done / $total * 100).'%' : null" tone="good" />
        <x-stat :label="__('قطع في المخزون (محجوزة)')" :value="rtrim(rtrim(number_format((float) $stock->sum('quantity'), 3, '.', ''), '0'), '.') ?: '0'" :tone="$stock->sum('quantity') > 0 ? 'warn' : null" />
    </div>

    <div class="card min-w-0 !pt-2" data-tabs="recall">
        <div class="tabs mb-4" role="tablist" aria-label="{{ __('أقسام الاستدعاء') }}">
            <button type="button" role="tab" class="tab" data-tab="customers">{{ __('العملاء') }} <span class="tab-count">{{ $total }}</span></button>
            <button type="button" role="tab" class="tab" data-tab="stock">{{ __('المخزون المتأثر') }} <span class="tab-count">{{ $stock->count() }}</span></button>
            <button type="button" role="tab" class="tab" data-tab="details">{{ __('التفاصيل') }}</button>
        </div>

        <section data-panel="customers" role="tabpanel">
            <div class="mb-3 flex flex-wrap gap-1 text-sm">
                <a href="{{ route('recalls.show', $recall) }}" @class(['btn !px-3 !py-1', 'btn-primary' => ! request('c'), 'btn-ghost' => request('c')])>{{ __('الكل') }}</a>
                @foreach (ProductRecall::CONTACT_STATUSES as $k => [$l])
                    @if ($byStatus[$k] ?? 0)<a href="{{ route('recalls.show', [$recall, 'c' => $k]) }}" @class(['btn !px-3 !py-1', 'btn-primary' => request('c') === $k, 'btn-ghost' => request('c') !== $k])>{{ __($l) }} <span class="text-xs tabular-nums opacity-70">{{ $byStatus[$k] }}</span></a>@endif
                @endforeach
            </div>
            <div class="overflow-x-auto">
                <table class="table">
                    <thead><tr><th>{{ __('العميل') }}</th><th>{{ __('الفاتورة') }}</th><th>{{ __('القطعة') }}</th><th>{{ __('الحالة') }}</th><th>{{ __('تحديث') }}</th></tr></thead>
                    <tbody>
                    @php $canReturn = auth()->user()->can('return'); @endphp
                    @forelse ($contacts as $c)
                        @php [$sl, $sc] = ProductRecall::CONTACT_STATUSES[$c->status] ?? [$c->status, '']; @endphp
                        <tr>
                            <td class="min-w-40"><div class="font-medium">{{ $c->party?->name ?? ($c->invoice->buyer_name ?: __('عميل نقدي')) }}</div>
                                @if ($c->party?->phone)<div class="mt-0.5 flex flex-wrap items-center gap-x-3 text-xs"><a href="tel:{{ $c->party->phone }}" dir="ltr" class="text-slate-500 hover:underline">{{ $c->party->phone }}</a>@if ($url = $wa($c))<a href="{{ $url }}" target="_blank" rel="noopener" class="font-medium text-emerald-700 hover:underline dark:text-emerald-400">{{ __('واتساب برسالة الاستدعاء') }}</a>@endif</div>
                                @else<div class="text-xs text-amber-700 dark:text-amber-400">{{ __('بدون جوال — تواصل عبر الفاتورة أو عند زيارته') }}</div>@endif</td>
                            <td class="whitespace-nowrap"><a href="{{ route('invoices.show', $c->invoice) }}" class="hover:underline" dir="ltr">{{ $c->invoice->number }}</a><div class="text-xs text-slate-500">{{ $c->invoice->issued_at?->timezone(config('app.display_timezone'))->format('Y-m-d') }}</div></td>
                            <td class="min-w-36 text-sm">{{ $c->item?->name }} <span class="tabular-nums text-slate-500">× {{ rtrim(rtrim(number_format((float) $c->quantity, 3, '.', ''), '0'), '.') }}</span>
                                @if ($c->serial)<div class="text-xs text-slate-500" dir="ltr">S/N {{ $c->serial }}</div>@endif @if ($c->batch_no)<div class="text-xs text-slate-500">{{ __('دفعة') }} <bdi dir="ltr">{{ $c->batch_no }}</bdi></div>@endif</td>
                            <td class="min-w-28"><span class="badge whitespace-nowrap {{ $sc }}">{{ __($sl) }}</span>@if ($c->note)<div class="mt-1 text-xs text-slate-500">{{ $c->note }}</div>@endif @if ($c->contacted_at)<div class="text-[11px] text-slate-400">{{ $c->contacted_at->timezone(config('app.display_timezone'))->format('Y-m-d H:i') }}</div>@endif</td>
                            <td class="min-w-60">
                                <form method="POST" action="{{ route('recalls.contact', [$recall, $c]) }}" class="flex flex-wrap gap-1.5">@csrf @method('PUT')
                                    <select name="status" class="input !w-36 !py-1 text-sm" aria-label="{{ __('حالة التواصل') }}">@foreach (ProductRecall::CONTACT_STATUSES as $k => [$l])<option value="{{ $k }}" @selected($c->status === $k)>{{ __($l) }}</option>@endforeach</select>
                                    <input name="note" value="{{ $c->note }}" class="input min-w-0 flex-1 !py-1 text-sm" placeholder="{{ __('ملاحظة') }}" maxlength="255">
                                    <button class="btn btn-ghost !px-3 !py-1 text-sm">{{ __('حفظ') }}</button>
                                </form>
                                @if ($c->creditNote)<a href="{{ route('invoices.show', $c->creditNote) }}" class="mt-1.5 inline-block text-xs text-slate-500 hover:underline">{{ __('إشعار الدائن') }} <bdi dir="ltr">{{ $c->creditNote->number }}</bdi></a>
                                @elseif ($canReturn && $recall->isOpen() && ! in_array($c->status, ['returned', 'resolved'], true))<a href="{{ route('invoices.show', [$c->invoice, 'recall' => $c->id]) }}" class="mt-1.5 inline-block text-xs font-medium hover:underline">{{ __('إصدار مرتجع للقطعة') }} ←</a>@endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="py-10 text-center text-slate-500">{{ request('c') ? __('لا توجد مبيعات ضمن نطاق الاستدعاء بهذه الحالة.') : __('لا توجد مبيعات ضمن نطاق الاستدعاء.') }}</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
        </section>

        <section data-panel="stock" role="tabpanel" hidden>
            <p class="mb-3 text-sm text-slate-500">{{ __('القطع المتأثرة الموجودة في المخزون: اعزلها عن الرف، ثم أرجعها للمورد بمرتجع مشتريات أو أتلفها بأمر إتلاف.') }}</p>
            <div class="overflow-x-auto">
                <table class="table">
                    <thead><tr><th>{{ __('الصنف') }}</th><th>{{ __('الفرع / الموقع') }}</th><th>{{ $recall->serials ? __('الرقم التسلسلي') : ($recall->batches ? __('الدفعة / الرقم') : __('الدفعة')) }}</th><th class="text-end">{{ __('الكمية') }}</th></tr></thead>
                    <tbody>
                    @forelse ($stock as $s)
                        <tr><td>{{ $s->product }}</td><td class="text-sm">{{ $s->branch }} · {{ $s->location }}</td><td dir="ltr" class="text-start text-sm">{{ $s->ref ?? '—' }}@if ($s->batch_no && $s->batch_no !== $s->ref)<div class="text-xs text-slate-500">Lot {{ $s->batch_no }}</div>@endif</td><td class="text-end font-semibold tabular-nums">{{ rtrim(rtrim(number_format((float) $s->quantity, 3, '.', ''), '0'), '.') }}</td></tr>
                    @empty
                        <tr><td colspan="4" class="py-8 text-center text-slate-500">{{ __('لا توجد قطع متأثرة في المخزون.') }}</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
            @if ($canManage && $stock->sum('quantity') > 0)
                <div class="mt-3 flex flex-wrap gap-2"><a href="{{ route('purchases.index') }}" class="btn btn-ghost">{{ __('مرتجع للمورد') }}</a><a href="{{ route('stock-orders.index') }}" class="btn btn-ghost">{{ __('أمر إتلاف') }}</a></div>
            @endif
        </section>

        <section data-panel="details" role="tabpanel" hidden>
            <dl class="grid gap-x-6 gap-y-3 text-sm sm:grid-cols-2">
                <div><dt class="text-slate-500">{{ __('الصنف') }}</dt><dd class="font-medium">{{ $recall->product->name }} <span class="text-slate-500" dir="ltr">#{{ $recall->product->sku }}</span></dd></div>
                <div><dt class="text-slate-500">{{ __('السبب') }}</dt><dd>{{ __(ProductRecall::REASONS[$recall->reason] ?? $recall->reason) }}</dd></div>
                <div><dt class="text-slate-500">{{ __('الإجراء للعميل') }}</dt><dd>{{ __(ProductRecall::ACTIONS[$recall->action] ?? $recall->action) }}</dd></div>
                <div><dt class="text-slate-500">{{ __('الوكيل / المورد المسؤول') }}</dt><dd>{{ $recall->agent?->name ?? '—' }}@if ($recall->agent)<div class="text-xs text-slate-500">{{ $recall->agent->contactLine(false) }}</div>@endif</dd></div>
                <div class="sm:col-span-2"><dt class="text-slate-500">{{ __('النطاق') }}</dt><dd>{{ $recall->scopeLine() }}</dd></div>
                @if ($recall->serials)<div class="sm:col-span-2"><dt class="text-slate-500">{{ __('الأرقام التسلسلية') }}</dt><dd dir="ltr" class="text-start font-mono text-xs">{{ implode(', ', $recall->serials) }}</dd></div>@endif
                @if ($recall->description)<div class="sm:col-span-2"><dt class="text-slate-500">{{ __('وصف العيب') }}</dt><dd class="whitespace-pre-line">{{ $recall->description }}</dd></div>@endif
                <div class="sm:col-span-2"><dt class="text-slate-500">{{ __('رسالة العميل') }}</dt><dd class="whitespace-pre-line rounded-xl bg-slate-50 p-3 dark:bg-slate-800/60">{{ $recall->message ?: \App\Services\RecallService::defaultMessage() }}</dd></div>
                <div><dt class="text-slate-500">{{ __('إيقاف البيع') }}</dt><dd>{{ $recall->block_sales ? __('نعم') : __('لا') }}</dd></div>
                <div><dt class="text-slate-500">{{ __('أنشأه') }}</dt><dd>{{ $recall->creator?->name ?? '—' }} · {{ $recall->created_at->timezone(config('app.display_timezone'))->format('Y-m-d H:i') }}</dd></div>
                @if ($recall->closed_at)<div><dt class="text-slate-500">{{ __('أُغلق في') }}</dt><dd>{{ $recall->closed_at->timezone(config('app.display_timezone'))->format('Y-m-d H:i') }}</dd></div>@endif
            </dl>
        </section>
    </div>
</x-layouts.app>
