@php
    use App\Support\InvoiceView as V;
    $tz = config('app.display_timezone');
    $taxFree = $view['taxFree'];
    // الشارة: حالة الإرجاع أولًا (مرتجعة بالكامل أو جزئيًا)، ثم السداد
    $invoice->setAttribute('returned_total', $invoice->creditNotes->sum('total'));
    [$tone, $badge] = $invoice->statusBadge();
    $returned = (float) $invoice->returned_total;
    $due = $invoice->dueBadge();
    $open = round((float) $invoice->total - (float) $invoice->paid, 2);
    [$zl, $zc] = $invoice->zatcaBadge();
@endphp
<x-peek :title="__($view['title']).' '.$invoice->number" :badge="$badge" :tone="$tone"
    :subtitle="$invoice->issued_at->timezone($tz)->format('Y-m-d H:i').' · '.$invoice->branch->name.($invoice->cashRegister ? ' · '.$invoice->cashRegister->name : '').' · '.$invoice->user->name" :href="route('invoices.show', $invoice)">
    <section class="grid grid-cols-2 gap-2 text-center sm:grid-cols-3">
        <div class="rounded-xl bg-slate-50 p-3 dark:bg-slate-800/50"><div class="text-xs text-slate-500">{{ __('الإجمالي') }}</div><b class="text-lg tabular-nums">{{ V::money($invoice->total) }}</b>@unless ($taxFree)<div class="text-[11px] text-slate-500">{{ __('ضريبة') }} {{ V::money($invoice->vat) }}</div>@endunless</div>
        <div class="rounded-xl bg-slate-50 p-3 dark:bg-slate-800/50"><div class="text-xs text-slate-500">{{ __('المدفوع') }}</div><b class="text-lg tabular-nums">{{ V::money($invoice->paid) }}</b></div>
        <div class="col-span-2 rounded-xl bg-slate-50 p-3 sm:col-span-1 dark:bg-slate-800/50"><div class="text-xs text-slate-500">{{ __('المتبقي') }}</div><b @class(['text-lg tabular-nums', 'text-amber-600 dark:text-amber-400' => $open > 0.004])>{{ V::money(max(0, $open)) }}</b>@if ($due)<div class="mt-0.5"><span @class(['badge', 'badge-'.$due[0] => $due[0]])>{{ $due[1] }}</span></div>@endif</div>
    </section>

    <section class="grid gap-x-6 gap-y-5 sm:grid-cols-2">
        <div>
            <h4 class="mb-2 font-bold">{{ __('العميل') }}</h4>
            <dl class="peek-dl">
                <dt>{{ __('الاسم') }}</dt><dd>@if ($invoice->party)<a href="{{ route('parties.show', $invoice->party) }}" class="hover:underline">{{ $invoice->buyer_name ?? $invoice->party->name }}</a>@else{{ $invoice->buyer_name ?? __('عميل نقدي') }}@endif</dd>
                @if ($invoice->buyer_vat_number)<dt>{{ __('الرقم الضريبي') }}</dt><dd dir="ltr">{{ $invoice->buyer_vat_number }}</dd>@endif
                @if ($invoice->party?->phone)<dt>{{ __('الجوال') }}</dt><dd dir="ltr">{{ $invoice->party->phone }}</dd>@endif
                @if ($invoice->originalInvoice)<dt>{{ __($view['originalLabel']) }}</dt><dd dir="ltr">{{ $invoice->originalInvoice->number }}</dd>@endif
            </dl>
        </div>
        <div>
            <h4 class="mb-2 font-bold">{{ __('الدفع') }}</h4>
            <dl class="peek-dl">
                @forelse ($invoice->payments as $p)
                    <dt>{{ __($view['methods'][$p->method] ?? $p->method) }}</dt><dd class="tabular-nums">{{ V::money($p->amount) }}</dd>
                @empty
                    <dt>{{ __('الدفعات') }}</dt><dd>—</dd>
                @endforelse
                @unless ($taxFree)<dt>{{ __('الهيئة') }}</dt><dd><span class="badge whitespace-nowrap {{ $zc }}">{{ $invoice->zatca_status === 'not_applicable' ? 'QR' : __($zl) }}</span></dd>@endunless
            </dl>
        </div>
    </section>

    <section>
        <h4 class="mb-2 font-bold">{{ __('الأصناف') }} <span class="text-sm font-normal text-slate-500">({{ $invoice->items->count() }})</span></h4>
        <div class="divide-y divide-slate-100 text-sm dark:divide-slate-800">
            @foreach ($invoice->items->take(8) as $item)
                <div class="flex items-start justify-between gap-3 py-1.5">
                    <span class="min-w-0">{{ $item->name }} <span class="text-slate-500 tabular-nums">× {{ V::qty($item->quantity) }}{{ $item->unitSuffix() }}</span></span>
                    <b class="shrink-0 tabular-nums">{{ V::money($item->line_total) }}</b>
                </div>
            @endforeach
            @if ($invoice->items->count() > 8)<div class="py-1.5 text-xs text-slate-500">{{ __('و:count صنف آخر في الفاتورة الكاملة', ['count' => $invoice->items->count() - 8]) }}</div>@endif
        </div>
    </section>
    @if ($invoice->creditNotes->isNotEmpty())
        {{-- المرتجعات: إشعارات الدائن الصادرة عن الفاتورة، ومجموعها والصافي بعدها --}}
        <section>
            <h4 class="mb-2 font-bold">{{ __('المرتجعات') }} <span class="text-sm font-normal text-slate-500">({{ $invoice->creditNotes->count() }})</span></h4>
            <div class="divide-y divide-slate-100 text-sm dark:divide-slate-800">
                @foreach ($invoice->creditNotes as $cn)
                    <div class="flex items-center justify-between gap-3 py-1.5">
                        <a href="{{ route('invoices.show', $cn) }}" class="min-w-0 hover:underline"><span dir="ltr">{{ $cn->number }}</span> <span class="text-xs text-slate-500">{{ $cn->issued_at->timezone($tz)->format('Y-m-d H:i') }}</span></a>
                        <b dir="ltr" class="shrink-0 tabular-nums text-rose-600 dark:text-rose-400">−{{ V::money($cn->total) }}</b>
                    </div>
                @endforeach
                <div class="flex items-center justify-between gap-3 py-1.5"><span class="text-slate-500">{{ __('الصافي بعد المرتجعات') }}</span><b class="tabular-nums">{{ V::money(max(0, (float) $invoice->total - $returned)) }}</b></div>
            </div>
        </section>
    @endif
    @foreach (\App\Services\FreeItems::lines($invoice) as $f)<div class="rounded-xl border border-slate-200 px-3 py-2 text-sm dark:border-slate-800"><span class="text-slate-500">{{ __('مجانًا:') }}</span> @if ($f['for']){{ $f['for'] }}: @endif{{ implode('، ', $f['items']) }}</div>@endforeach
    @if ($invoice->notes)<div class="whitespace-pre-line rounded-xl border border-slate-200 px-3 py-2 text-sm dark:border-slate-800"><span class="text-slate-500">{{ __('ملاحظة:') }}</span> {{ $invoice->notes }}</div>@endif

    <x-slot:actions>
        <a href="{{ route('invoices.print', [$invoice, 'format' => 'thermal', 'width' => 80]) }}" target="_blank" class="btn btn-ghost border border-slate-200 dark:border-slate-700">{{ __('طباعة') }}</a>
    </x-slot:actions>
</x-peek>
