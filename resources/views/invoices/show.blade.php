@php use App\Support\InvoiceView as V; $methods = \App\Models\CashMovement::METHODS + ['credit' => 'آجل', 'deposit' => 'من العربون', 'points' => 'نقاط الولاء', 'gift_card' => 'بطاقة هدية', 'voucher_clawback' => 'خصم قسيمة مستخدمة']; $isSale = $invoice->kind === 'sale'; $view = V::data($invoice); $taxFree = $view['taxFree']; $positive = in_array($invoice->kind, ['sale', 'prepayment'], true); $deposit = $invoice->isPrepayment() ? \App\Models\CustomerDeposit::find($invoice->meta['customer_deposit_id'] ?? 0) : null; @endphp
@php $returnState = $invoice->returnState(); $canReturn = $isSale && $returnState !== 'full' && $invoice->status === 'issued' && auth()->user()->can('return'); $dlgClass = 'm-auto w-full max-w-lg rounded-2xl border border-slate-200 bg-white p-0 text-slate-800 shadow-2xl backdrop:bg-black/50 backdrop:backdrop-blur-sm dark:border-slate-800 dark:bg-slate-900 dark:text-slate-100'; @endphp
@php $digital = \App\Models\DigitalDelivery::with('product', 'code:id,hint')->where('invoice_id', $invoice->id)->orderBy('id')->get(); @endphp
@php $freeLines = \App\Services\FreeItems::lines($invoice); $canFree = $isSale && $invoice->status === 'issued' && auth()->user()->can('free-items') && \App\Services\FreeItems::eligible($invoice->establishment_id)->exists(); @endphp
@php $receipt = $isSale ? \App\Models\DeliveryReceipt::with('signer:id,name')->where('invoice_id', $invoice->id)->first() : null; @endphp
<x-layouts.app :title="__($view['title']).' '.$invoice->number">
    <x-slot:actions>
        {{-- طلب حسن #75 و#76: لا زر رجوع (القائمة الجانبية وتبويبات الصفحات تكفي)، والمشاركة نافذة من زرها بدل بطاقة ثابتة --}}
        <button type="button" class="btn btn-ghost" onclick="document.getElementById('dlg-share').showModal()">{{ __('مشاركة') }}</button>
        @if ($canFree)<button type="button" class="btn btn-ghost" onclick="openForm('dlg-free')">{{ __('إضافة مجانية') }}</button>@endif
        @if ($canReturn)<button type="button" class="btn btn-ghost" onclick="document.getElementById('dlg-return').showModal()">{{ __('مرتجع (إشعار دائن)') }}</button>@endif
        {{-- كل الطباعة في قائمة واحدة: الفاتورة، ونسخة المحاسبة، وPDF، وأوامر الفسح --}}
        <x-menu :label="__('طباعة')" icon="print" primary>
            <div class="menu-sec">{{ __('الفاتورة') }}</div>
            <a role="menuitem" class="menu-item" href="{{ route('invoices.print', [$invoice, 'format' => 'thermal', 'width' => 80]) }}" target="_blank">{{ __('حرارية 80 مم') }}<small>{{ __('الافتراضية') }}</small></a>
            <a role="menuitem" class="menu-item" href="{{ route('invoices.print', [$invoice, 'format' => 'thermal', 'width' => 58]) }}" target="_blank">{{ __('حرارية 58 مم') }}</a>
            <a role="menuitem" class="menu-item" href="{{ route('invoices.print', [$invoice, 'format' => 'a4']) }}" target="_blank">A4</a>
            @if (\App\Support\InvoiceTerms::for($invoice->establishment)['accounting_copy'])
                <div class="menu-sep"></div><div class="menu-sec">{{ __('نسخة المحاسبة') }}</div>
                <a role="menuitem" class="menu-item" href="{{ route('invoices.print', [$invoice, 'copy' => 'accounting', 'format' => 'thermal', 'width' => 80]) }}" target="_blank">{{ __('حرارية 80 مم') }}</a>
                <a role="menuitem" class="menu-item" href="{{ route('invoices.print', [$invoice, 'copy' => 'accounting', 'format' => 'thermal', 'width' => 58]) }}" target="_blank">{{ __('حرارية 58 مم') }}</a>
                <a role="menuitem" class="menu-item" href="{{ route('invoices.print', [$invoice, 'copy' => 'accounting', 'format' => 'a4']) }}" target="_blank">A4</a>
            @endif
            <div class="menu-sep"></div><div class="menu-sec">{{ __('تنزيل PDF') }}</div>
            <a role="menuitem" class="menu-item" href="{{ route('invoices.pdf', $invoice) }}" target="_blank">A4</a>
            <a role="menuitem" class="menu-item" href="{{ route('invoices.pdf', [$invoice, 'format' => '80']) }}" target="_blank">{{ __('حراري') }}</a>
            @if ($releaseGroups->count() > 1)
                <div class="menu-sep"></div><div class="menu-sec">{{ __('أوامر الفسح') }}</div>
                <a role="menuitem" class="menu-item" href="{{ route('invoices.release-slip', [$invoice, 'format' => 'a4']) }}" target="_blank">{{ __('كل أوامر الفسح (A4)') }}</a>
            @endif
            @if ($receipt)
                <div class="menu-sep"></div><div class="menu-sec">{{ __('سند استلام العميل') }}</div>
                <a role="menuitem" class="menu-item" href="{{ route('invoices.receipt', [$invoice, 'format' => 'thermal', 'width' => 80]) }}" target="_blank">{{ __('حرارية 80 مم') }}</a>
                <a role="menuitem" class="menu-item" href="{{ route('invoices.receipt', [$invoice, 'format' => 'thermal', 'width' => 58]) }}" target="_blank">{{ __('حرارية 58 مم') }}</a>
                <a role="menuitem" class="menu-item" href="{{ route('invoices.receipt', [$invoice, 'format' => 'a4']) }}" target="_blank">A4</a>
            @elseif ($isSale && $invoice->status === 'issued')
                <div class="menu-sep"></div>
                <form method="POST" action="{{ route('invoices.receipt.store', $invoice) }}">@csrf<button role="menuitem" class="menu-item w-full">{{ __('إنشاء سند استلام') }}<small>{{ __('يوقّعه العميل عند الاستلام') }}</small></button></form>
            @endif
            @if ($digital->isNotEmpty())<div class="menu-sep"></div><a role="menuitem" class="menu-item" href="{{ route('invoices.digital', $invoice) }}" target="_blank" data-newtab>{{ __('قسيمة المنتجات الرقمية') }}<small>{{ __('حرارية، وواتساب') }}</small></a>@endif
        </x-menu>
    </x-slot:actions>
    @php
        $tz = config('app.display_timezone');
        $est = $invoice->establishment;
        // الدفعات بطريقتها الفعلية وتفاصيلها، والآجل المسدَّد لاحقًا بطريقة سداده (رابط الدفع أو سند قبض، TAS-3017)
        $payRows = V::payments($invoice, $methods);
        $paidTotal = round(collect($payRows)->where('kind', '!=', 'credit')->sum('amount'), 2);
        $onCredit = round(collect($payRows)->where('kind', 'credit')->sum('amount'), 2);
        $split = V::discountSplit($invoice);
        // أصناف الفاتورة حسب مكان الصرف (0 = تُسلَّم من نقطة البيع مباشرة)، بترتيب أوامر الفسح
        $ownWh = $invoice->location?->type === 'warehouse';
        $byPlace = $invoice->items->groupBy(fn ($i) => $i->product_id && ($i->needsRelease() || $ownWh) ? (int) ($i->location_id ?: $invoice->location_id) : 0);
        $grouped = $isSale && $byPlace->keys()->contains(fn ($k) => $k > 0);
        $order = $releaseGroups->map(fn ($g) => $g['location']->id)->merge($byPlace->keys()->filter()->sort())->unique()->push(0);
        $cols = 5 + ($taxFree ? 0 : 1) + ($isSale ? 1 : 0);
        $deliveredCount = $invoice->releaseSlips->whereNotNull('delivered_at')->whereIn('location_id', $releaseGroups->map(fn ($g) => $g['location']->id))->count();
        $reprints = $invoice->meta['reprints'] ?? [];
        $sec = 'text-xs font-bold uppercase tracking-wide text-slate-500';
    @endphp
    {{-- صفحة الفاتورة بتصميم المستند (طلب حسن #77): الترويسة، ثم العميل وتفاصيل البيع، ثم البنود والإجماليات، ثم الدفعات بتفاصيلها، والملاحظات، والتذييل --}}
    <div class="mx-auto max-w-5xl space-y-4" data-invoice-sheet>
        <section class="card !p-0 overflow-hidden" data-invoice-head>
            <div class="flex flex-wrap items-start justify-between gap-4 p-5 sm:p-6">
                <div class="min-w-0 space-y-1">
                    <div class="text-lg font-bold leading-tight">{{ $view['branchBrand'] ?? ($est->brand_name ?: $est->name) }}</div>
                    @if (($view['branchBrand'] ?? $est->brand_name) && ($view['branchBrand'] ?? $est->brand_name) !== $est->name)<div class="text-sm text-slate-500">{{ $est->name }}</div>@endif
                    <div class="text-sm text-slate-500">{{ $invoice->branch->name }}</div>
                    <div class="flex flex-wrap gap-x-4 gap-y-1 text-xs text-slate-500">
                        @if ($est->vat_number)<span>{{ __('الرقم الضريبي') }} <bdi dir="ltr" class="font-medium tabular-nums text-slate-700 dark:text-slate-300">{{ $est->vat_number }}</bdi></span>@endif
                        @if ($est->cr_number)<span>{{ __('السجل التجاري') }} <bdi dir="ltr" class="font-medium tabular-nums text-slate-700 dark:text-slate-300">{{ $est->cr_number }}</bdi></span>@endif
                    </div>
                </div>
                <div class="min-w-0 sm:text-end">
                    <div class="text-sm font-semibold text-slate-500">{{ __($view['title']) }}</div>
                    <div class="text-2xl font-bold tabular-nums" dir="ltr">{{ $invoice->number }}</div>
                    <div class="mt-2 flex flex-wrap gap-1.5 sm:justify-end">
                        @if ($isSale)@php [$stTone, $stLabel] = $invoice->statusBadge(); @endphp<span class="badge badge-{{ $stTone }}">{{ $stLabel }}</span>@endif
                        @if ($due = $invoice->dueBadge())<span @class(['badge', 'badge-'.$due[0] => $due[0]])>{{ $due[1] }}</span>@endif
                        @if ($releaseGroups->isNotEmpty())<span @class(['badge', 'badge-good' => $deliveredCount === $releaseGroups->count(), 'badge-warn' => $deliveredCount < $releaseGroups->count()])>{{ $deliveredCount === $releaseGroups->count() ? __('سُلّمت كل الأصناف') : __('الفسح: سُلّم :d من :n', ['d' => $deliveredCount, 'n' => $releaseGroups->count()]) }}</span>@endif
                        @if ($receipt)@php [$rTone, $rLabel] = $receipt->badge(); @endphp<a href="#receipt" class="badge badge-{{ $rTone }}">{{ __('سند استلام العميل') }}: {{ $rLabel }}</a>@endif
                        @if ($invoice->offline_at)<span class="badge whitespace-nowrap" title="{{ __('بِيعت والجهاز غير متصل، وصدر رقمها عند المزامنة') }}">{{ __('بدون اتصال') }} · {{ __('تزامنت') }} <bdi dir="ltr">{{ $invoice->created_at->timezone($tz)->format('Y-m-d H:i') }}</bdi></span>@endif
                    </div>
                </div>
            </div>
            <dl class="grid grid-cols-2 border-t border-slate-100 bg-slate-50/70 text-sm sm:grid-cols-4 dark:border-slate-800 dark:bg-slate-800/30">
                <div class="px-5 py-3 sm:px-6"><dt class="text-xs text-slate-500">{{ __('تاريخ الإصدار') }}</dt><dd class="font-semibold tabular-nums"><bdi dir="ltr">{{ $invoice->issued_at->timezone($tz)->format('Y-m-d H:i') }}</bdi></dd></div>
                <div class="px-5 py-3 sm:px-6"><dt class="text-xs text-slate-500">{{ __('تاريخ الاستحقاق') }}</dt><dd class="font-semibold tabular-nums">@if ($invoice->due_date)<bdi dir="ltr">{{ $invoice->due_date->format('Y-m-d') }}</bdi>@else{{ __('عند الإصدار') }}@endif</dd></div>
                <div class="px-5 py-3 sm:px-6"><dt class="text-xs text-slate-500">{{ $onCredit > 0 ? __('المتبقي') : __('المدفوع') }}</dt><dd class="font-semibold tabular-nums">{{ V::money($onCredit > 0 ? $onCredit : $paidTotal) }}</dd></div>
                <div class="px-5 py-3 sm:px-6"><dt class="text-xs text-slate-500">{{ __('الإجمالي') }}</dt><dd @class(['text-lg font-bold tabular-nums', 'text-rose-600' => ! $positive])>{{ V::money($invoice->total) }}</dd></div>
            </dl>
            @if ($isSale && ($payLink = \App\Services\PosPayLinks::latest($invoice)) && $payLink->state() !== 'paid')<div class="border-t border-slate-100 p-4 dark:border-slate-800">@include('invoices._pay-link', ['payLink' => $payLink])</div>@endif
        </section>

        <div class="grid gap-4 md:grid-cols-2">
            <section class="card space-y-3" data-invoice-buyer>
                <h2 class="{{ $sec }}">{{ __('العميل') }}</h2>
                <div>
                    <div class="text-base font-semibold">@if ($invoice->party)<button type="button" class="text-start hover:underline" data-peek="{{ route('parties.show', [$invoice->party, 'as' => 'customer']) }}">{{ $invoice->buyer_name ?? $invoice->party->name }}</button>@else{{ $invoice->buyer_name ?? __('عميل نقدي') }}@endif</div>
                    @if ($invoice->party?->phone)<div class="text-sm text-slate-500 tabular-nums"><bdi dir="ltr">{{ $invoice->party->phone }}</bdi></div>@endif
                </div>
                <dl class="grid grid-cols-2 gap-x-4 gap-y-2 text-sm">
                    @if ($invoice->buyer_vat_number)<div><dt class="text-xs text-slate-500">{{ __('الرقم الضريبي للعميل') }}</dt><dd class="tabular-nums"><bdi dir="ltr">{{ $invoice->buyer_vat_number }}</bdi></dd></div>@endif
                    @if ($tour = $invoice->tourist())<div><dt class="text-xs text-slate-500">{{ __('سائح — جواز') }}</dt><dd class="tabular-nums"><span dir="ltr">{{ $tour['passport'] }}</span>@if (! empty($tour['nationality'])) · {{ \App\Services\TouristSales::countryName($tour['nationality']) }}@endif</dd></div>@endif
                    @if ($ship = $invoice->meta['delivery'] ?? null)
                        {{-- التوصيل (TAS-2911): العنوان المختار ومنفذه من نافذة الدفع --}}
                        <div class="col-span-2"><dt class="text-xs text-slate-500">{{ __('التوصيل إلى') }}</dt><dd><x-na-pin /> @if ($ship['label'] ?? null)<b>{{ $ship['label'] }}</b> — @endif{{ $ship['address'] ?? '—' }}@if ($ship['phone'] ?? null) · <span dir="ltr" class="tabular-nums">{{ $ship['phone'] }}</span>@endif @if (isset($ship['lat'], $ship['lng']))<a class="text-brand-600 hover:underline" target="_blank" rel="noopener" href="https://www.google.com/maps?q={{ $ship['lat'] }},{{ $ship['lng'] }}">{{ __('الموقع') }}</a>@endif</dd></div>
                        @if ($via = \App\Services\PosDelivery::channelLine($ship))<div><dt class="text-xs text-slate-500">{{ __('منفذ التوصيل') }}</dt><dd>{{ $via }}</dd></div>@endif
                    @endif
                </dl>
            </section>
            <section class="card space-y-3" data-invoice-details>
                <h2 class="{{ $sec }}">{{ __('تفاصيل البيع') }}</h2>
                <dl class="grid grid-cols-2 gap-x-4 gap-y-2 text-sm">
                    <div><dt class="text-xs text-slate-500">{{ __('الفرع') }}</dt><dd>{{ $invoice->branch->name }}</dd></div>
                    <div><dt class="text-xs text-slate-500">{{ __('الصندوق') }}</dt><dd>{{ $invoice->cashRegister?->name ?? '—' }}</dd></div>
                    <div><dt class="text-xs text-slate-500">{{ __('البائع') }}</dt><dd>{{ $invoice->user->name }}</dd></div>
                    @if ($invoice->discount_approved_by)<div><dt class="text-xs text-slate-500">{{ __('الخصم فوق حد الكاشير') }}</dt><dd>🔑 {{ __('خصم بموافقة :name', ['name' => $invoice->discountApprover?->name]) }}</dd></div>@endif
                    @if ($deposit)<div><dt class="text-xs text-slate-500">{{ __('العربون') }}</dt><dd><a class="text-brand-600" dir="ltr" href="{{ route('deposits.voucher', $deposit) }}">{{ $deposit->number }}</a> · {{ __('المتبقي') }} {{ V::money($deposit->remaining()) }}</dd></div>@endif
                    @if ($invoice->quotation)<div><dt class="text-xs text-slate-500">{{ $invoice->quotation->order_number ? __('أمر البيع') : __('عرض السعر') }}</dt><dd>@can('quote')<a class="text-brand-600" dir="ltr" href="{{ route('quotations.show', $invoice->quotation) }}">{{ $invoice->quotation->displayNumber() }}</a>@else<span dir="ltr">{{ $invoice->quotation->displayNumber() }}</span>@endcan</dd></div>@endif
                    @if ($rx = $invoice->meta['prescription'] ?? null)<div><dt class="text-xs text-slate-500">{{ __('الوصفة الطبية') }}</dt><dd><span dir="ltr">{{ $rx['number'] }}</span>@if (! empty($rx['doctor'])) · {{ $rx['doctor'] }}@endif @if (! empty($rx['visit']))@can('sell')<a class="text-brand-600" href="{{ route('medical.visits.show', $rx['visit']) }}">{{ __('الزيارة') }}</a>@endcan @endif</dd></div>@endif
                    @if ($invoice->originalInvoice)<div><dt class="text-xs text-slate-500">{{ __($view['originalLabel']) }}</dt><dd><a class="text-brand-600" dir="ltr" href="{{ route('invoices.show', $invoice->originalInvoice) }}">{{ $invoice->originalInvoice->number }}</a></dd></div>@endif
                </dl>
            </section>
        </div>

        <section class="card min-w-0 space-y-4" data-invoice-items>
            <div class="flex items-center justify-between gap-2"><h2 class="{{ $sec }}">{{ __('البنود') }}</h2><span class="text-xs text-slate-500">{{ __('عدد البنود: :n', ['n' => $invoice->items->count()]) }}</span></div>
            <div class="overflow-x-auto">
                @if ($grouped)
                    <div class="mb-3 flex flex-wrap items-center justify-between gap-2" id="release-slips">
                        <p class="text-xs text-slate-500">{{ __('الأصناف مجمّعة حسب مكان صرفها. لكل مكان أمر فسح يستلم به العميل أصنافه، ويُسجَّل تسليمه هنا.') }}</p>
                        @if ($releaseGroups->count() > 1)<a href="{{ route('invoices.release-slip', [$invoice, 'format' => 'a4']) }}" target="_blank" class="btn btn-ghost !py-1.5 text-sm">{{ __('طباعة كل أوامر الفسح (A4)') }}</a>@endif
                    </div>
                @endif
                <table class="table">
                    <thead><tr><th>{{ __('الصنف') }}</th><th>{{ __('الكمية') }}</th><th>{{ $taxFree ? __('السعر') : __('السعر قبل الضريبة') }}</th><th>{{ __('الخصم') }}</th>@unless ($taxFree)<th>{{ __('الضريبة') }}</th>@endunless<th class="text-end">{{ __('الإجمالي') }}</th>@if ($isSale)<th>{{ __('مُرتجع') }}</th>@endif</tr></thead>
                    @if ($wo = $invoice->workOrder())
                        {{-- أمر الشغل سطر رئيسي بقيمته، وتحته بنوده --}}
                        <tbody><tr class="bg-slate-50 dark:bg-slate-800/50">
                            <td class="min-w-56"><div class="font-semibold">{{ __('أمر شغل') }} <a class="hover:underline" dir="ltr" href="{{ route('work-orders.show', $wo['public_id'] ?? $wo['id']) }}">{{ $wo['number'] }}</a> — {{ $wo['item'] }}</div>
                                @if ($wo['identifier'])<div class="text-xs text-slate-500">{{ $wo['identifier_label'] }}: <bdi dir="ltr">{{ $wo['identifier'] }}</bdi></div>@endif
                                @foreach ($wo['tasks'] as $t)<div class="text-xs text-slate-500">• {{ $t['type'] }}: {{ $t['text'] }}</div>@endforeach
                                @if (! empty($wo['report']))<div class="whitespace-pre-line text-xs text-slate-500">{{ __('الفحص وما تم إصلاحه') }}: {{ $wo['report'] }}</div>@endif
                                @if (! empty($wo['notes']))<div class="whitespace-pre-line text-xs text-slate-500">{{ __('ملاحظات') }}: {{ $wo['notes'] }}</div>@endif</td>
                            <td class="tabular-nums">1</td>
                            <td class="tabular-nums">{{ V::money($invoice->items->sum(fn ($x) => (float) $x->line_total - (float) $x->vat)) }}</td>
                            <td class="tabular-nums">{{ V::money($invoice->items->sum('discount')) }}</td>
                            @unless ($taxFree)<td class="tabular-nums">{{ V::money($invoice->items->sum('vat')) }}</td>@endunless
                            <td class="text-end font-bold tabular-nums">{{ V::money($invoice->items->sum('line_total')) }}</td>
                            @if ($isSale)<td></td>@endif
                        </tr></tbody>
                    @endif
                    @foreach ($grouped ? $order : [null] as $placeId)
                    @php $rows = $placeId === null ? $invoice->items : ($byPlace[$placeId] ?? collect()); @endphp
                    @continue($rows->isEmpty())
                    <tbody>
                    @if ($grouped)
                        @php
                            $g = $releaseGroups->first(fn ($g) => $g['location']->id === $placeId);
                            $place = $g['location'] ?? $rows->first()->location;
                            $slip = $placeId ? $invoice->releaseSlips->firstWhere('location_id', $placeId) : null;
                        @endphp
                        <tr class="bg-slate-50 dark:bg-slate-800/50" data-release="{{ $placeId }}">
                            <td colspan="{{ $cols }}" class="!py-2.5">
                                <div class="flex flex-wrap items-center justify-between gap-2">
                                    <div class="min-w-0">
                                        @if ($placeId)
                                            <div class="font-semibold">📦 {{ $place?->name ?? __('مكان صرف') }} @if ($place?->branch)<span class="text-xs font-normal text-slate-500">· {{ $place->branch->name }}</span>@endif</div>
                                            <div class="mt-0.5 flex flex-wrap items-center gap-1.5 text-xs text-slate-500">
                                                @if ($slip)<span>{{ __('أمر الفسح') }} <bdi dir="ltr" class="font-semibold text-slate-700 dark:text-slate-300">{{ $slip->number }}</bdi></span>@if ($slip->prints)<span title="{{ __('آخر طباعة') }} {{ $slip->last_printed_at?->timezone($tz)->format('Y-m-d H:i') }}">· {{ __('طُبع :n', ['n' => $slip->prints]) }}</span>@endif @else<span>{{ __('لم يُطبع أمر الفسح بعد') }}</span>@endif
                                                @if (! $g)<span class="badge">{{ __('أُرجعت كل أصنافه') }}</span>
                                                @elseif ($slip?->delivered_at)<span class="badge badge-good" title="{{ $slip->deliverer?->name }}">✓ {{ __('سُلّم') }}&nbsp;·&nbsp;<bdi dir="ltr">{{ $slip->delivered_at->timezone($tz)->format('m-d H:i') }}</bdi>@if ($slip->received_by) · {{ __('استلمه :name', ['name' => $slip->received_by]) }}@endif</span>
                                                @else<span class="badge badge-warn">{{ __('بانتظار التسليم') }}</span>@endif
                                            </div>
                                        @else
                                            <div class="font-semibold">{{ __('تُسلَّم من نقطة البيع') }}</div>
                                            <div class="text-xs text-slate-500">{{ __('بلا أمر فسح') }}</div>
                                        @endif
                                    </div>
                                    @if ($g)
                                        <div class="flex flex-wrap gap-1.5">
                                            <a href="{{ route('invoices.release-slip', [$invoice, 'location' => $placeId, 'format' => 'thermal', 'width' => 80]) }}" target="_blank" class="btn btn-ghost !px-3 !py-1 text-xs">{{ __('حرارية 80') }}</a>
                                            <a href="{{ route('invoices.release-slip', [$invoice, 'location' => $placeId, 'format' => 'thermal', 'width' => 58]) }}" target="_blank" class="btn btn-ghost !px-3 !py-1 text-xs">{{ __('حرارية 58') }}</a>
                                            <a href="{{ route('invoices.release-slip', [$invoice, 'location' => $placeId, 'format' => 'a4']) }}" target="_blank" class="btn btn-ghost !px-3 !py-1 text-xs">A4</a>
                                            @if (! $slip?->delivered_at)
                                                <button type="button" class="btn btn-primary !px-3 !py-1 text-xs" onclick="deliverRelease({{ $placeId }}, @js($place->name))">{{ __('تسليم') }}</button>
                                            @elsecan('approve')
                                                <form method="POST" action="{{ route('invoices.release-deliver', $invoice) }}">@csrf<input type="hidden" name="location" value="{{ $placeId }}"><input type="hidden" name="delivered" value="0"><button class="btn btn-ghost !px-3 !py-1 text-xs" onclick="return confirm(@js(__('إلغاء تسليم أصناف هذا المكان؟')))">{{ __('إلغاء التسليم') }}</button></form>
                                            @endif
                                        </div>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @endif
                    @foreach ($rows as $item)
                        <tr @class(['text-sm' => $wo])>
                            <td class="min-w-56 {{ $wo ? 'ps-6' : '' }}">@if ($wo)<span class="text-slate-400">↲</span> <span class="badge !px-1.5 !py-0 text-[11px]">{{ in_array($item->product_id, $wo['labour'] ?? [], true) ? __('عمل') : __('قطعة') }}</span> @endif{{ $item->name }}@if ($item->modifiers)<div class="text-xs font-medium">+ {{ $item->modifiersText() }}</div>@endif @if ($item->description)<div class="max-w-md whitespace-pre-line text-xs text-slate-500">{{ $item->description }}</div>@endif @if ($item->location && ! $grouped)<div class="text-xs text-slate-500">📦 {{ __('يُصرف من :place', ['place' => $item->location->name.($item->location->branch?->name ? ' · '.$item->location->branch->name : '')]) }}</div>@endif @if ($item->fulfilment)<div class="text-xs font-semibold">{{ $item->fulfilment === 'delivery' ? '🚚' : '🕓' }} {{ $item->fulfilmentLabel() }}@if ($item->fulfilment === 'delivery' && ($invoice->meta['delivery']['address'] ?? null))<span class="font-normal text-slate-500"> — {{ $invoice->meta['delivery']['address'] }}</span>@endif</div>@endif @if ($item->serials)<div class="flex flex-wrap gap-1 py-0.5" dir="ltr">@foreach ($item->serials as $sn)<a href="{{ route('serials.show', ['serial' => $sn]) }}" class="badge font-mono hover:underline">{{ $sn }}</a>@endforeach</div>@endif @if ($item->promotion_name)<div class="text-xs text-emerald-700 dark:text-emerald-400">🏷 {{ $item->promotion_name }} · −{{ V::money($item->promotion_discount) }}</div>@endif @if ($invoice->kind === 'sale' && $item->hasWarranty())<div class="text-xs text-slate-500">{{ $item->warrantyText() }}@if ($item->serial_number && ! $item->serials) · <span dir="ltr">S/N {{ $item->serial_number }}</span>@endif @if ($item->warranty_by === 'agent' && $item->warrantyAgent) · {{ $item->warrantyAgent->contactLine() }}@endif</div>@endif</td>
                            <td class="tabular-nums whitespace-nowrap">{{ V::qty($item->quantity) }}{{ $item->unitSuffix() }}</td>
                            <td class="tabular-nums">{{ V::money($item->unit_price) }}</td>
                            <td class="tabular-nums">{{ V::money($item->discount) }}</td>
                            @unless ($taxFree)<td class="tabular-nums">{{ V::money($item->vat) }}</td>@endunless
                            <td class="text-end font-semibold tabular-nums">{{ V::money($item->line_total) }}</td>
                            @if ($isSale)<td class="tabular-nums text-slate-500">{{ V::qty($returned[$item->id] ?? 0) }}</td>@endif
                        </tr>
                    @endforeach
                    </tbody>
                    @endforeach
                </table>
            </div>
            <dl class="ms-auto w-full max-w-sm space-y-1.5 border-t border-slate-100 pt-4 text-sm dark:border-slate-800" data-invoice-totals>
                @if ($split)
                    <div class="flex justify-between gap-4"><dt class="text-slate-500">{{ $taxFree ? __('المجموع') : __('المجموع قبل الضريبة') }}</dt><dd class="tabular-nums">{{ V::money($split['before']) }}</dd></div>
                    <div class="flex justify-between gap-4"><dt class="text-slate-500">{{ __('الخصم') }}</dt><dd class="tabular-nums"><bdi dir="ltr">−{{ V::money($split['discount']) }}</bdi></dd></div>
                @endif
                <div class="flex justify-between gap-4"><dt class="text-slate-500">{{ $taxFree ? __('الصافي') : __('الصافي قبل الضريبة') }}</dt><dd class="tabular-nums">{{ V::money($invoice->subtotal) }}</dd></div>
                @unless ($taxFree)<div class="flex justify-between gap-4"><dt class="text-slate-500">{{ __('ضريبة القيمة المضافة') }}</dt><dd class="tabular-nums">{{ V::money($invoice->vat) }}</dd></div>@endunless
                <div class="flex justify-between gap-4 border-t border-slate-200 pt-2 text-base font-bold dark:border-slate-700"><dt>{{ __('الإجمالي') }}</dt><dd @class(['tabular-nums', 'text-rose-600' => ! $positive])>{{ V::money($invoice->total) }}</dd></div>
                @if ($view['prepaidTotal'] > 0)<div class="flex justify-between gap-4"><dt class="text-slate-500">{{ __('يُخصم: دفعات مقدمة') }}</dt><dd class="tabular-nums"><bdi dir="ltr">−{{ V::money($view['prepaidTotal']) }}</bdi></dd></div>@endif
                @if ($payRows)<div class="flex justify-between gap-4"><dt class="text-slate-500">{{ __('المدفوع') }}</dt><dd class="tabular-nums">{{ V::money($paidTotal) }}</dd></div>@endif
                @if ($onCredit > 0)<div class="flex justify-between gap-4 font-semibold"><dt>{{ __('المتبقي على العميل') }}</dt><dd class="tabular-nums">{{ V::money($onCredit) }}</dd></div>@endif
                @if ((float) $invoice->change_due > 0)<div class="flex justify-between gap-4"><dt class="text-slate-500">{{ __('الباقي للعميل') }}</dt><dd class="tabular-nums">{{ V::money($invoice->change_due) }}</dd></div>@endif
            </dl>
        </section>

        <section class="card space-y-3" data-invoice-payments>
            <h2 class="{{ $sec }}">{{ __('الدفعات') }}</h2>
            @forelse ($payRows as $row)
                <div class="flex items-start justify-between gap-4 border-b border-slate-100 pb-3 last:border-0 last:pb-0 dark:border-slate-800" data-pay-row="{{ $row['kind'] }}">
                    <div class="min-w-0">
                        <div class="flex flex-wrap items-center gap-2 font-semibold">{{ __($row['label']) }}
                            @if ($row['kind'] === 'link')<span class="badge badge-good">{{ __('دفع إلكتروني') }}</span>@elseif ($row['kind'] === 'credit')<span class="badge badge-warn">{{ __('غير مسدَّد') }}</span>@endif
                        </div>
                        @if ($row['details'])
                            <dl class="mt-1 flex flex-wrap gap-x-4 gap-y-1 text-xs text-slate-500" data-pay-details>
                                @foreach ($row['details'] as $d)<div class="flex gap-1"><dt>{{ $d[0] }}:</dt><dd class="font-medium text-slate-700 dark:text-slate-300">@if ($d[2] ?? false)<bdi dir="ltr" class="tabular-nums">{{ $d[1] }}</bdi>@else{{ $d[1] }}@endif</dd></div>@endforeach
                            </dl>
                        @endif
                        @include('partials.pay-details', ['m' => $row['movement']])
                    </div>
                    <div class="shrink-0 font-semibold tabular-nums">{{ V::money($row['amount']) }}</div>
                </div>
            @empty
                <p class="text-sm text-slate-500">{{ __('لا دفعات على هذا المستند.') }}</p>
            @endforelse
        </section>

        @if ($freeLines)
            {{-- الإضافات المجانية من الخامات (TAS-3965): بلا سعر، خُصمت من المخزون وتكلفتها في تكلفة البيع --}}
            <section class="card space-y-2" data-invoice-free>
                <h2 class="{{ $sec }}">{{ __('إضافات مجانية') }}</h2>
                <ul class="space-y-1 text-sm">
                    @foreach ($freeLines as $f)
                        <li>@if ($f['for'])<span class="text-slate-500">{{ $f['for'] }}:</span> @endif{{ implode('، ', $f['items']) }}@if ($f['after']) <span class="badge !text-[11px]">{{ __('بعد الإصدار') }}</span>@endif</li>
                    @endforeach
                </ul>
            </section>
        @endif

        @if ($invoice->notes)
            <section class="card space-y-2" data-invoice-notes>
                <h2 class="{{ $sec }}">{{ __('ملاحظات') }}</h2>
                <p class="whitespace-pre-line text-sm">{{ $invoice->notes }}</p>
            </section>
        @endif

            @if ($receipt)
                {{-- سند استلام العميل (TAS-2757) --}}
                <div class="card space-y-3" id="receipt">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <div class="min-w-0">
                            <div class="flex flex-wrap items-center gap-2"><span class="font-bold">{{ __('سند استلام العميل') }}</span> <bdi dir="ltr" class="text-sm text-slate-500">{{ $receipt->number }}</bdi> <span class="badge badge-{{ $rTone }}">{{ $rLabel }}</span></div>
                            <div class="text-xs text-slate-500">{{ __(\App\Models\DeliveryReceipt::REASONS[$receipt->reason] ?? $receipt->reason) }}@if ($receipt->prints) · {{ __('عدد مرات الطباعة: :n', ['n' => $receipt->prints]) }}@endif</div>
                        </div>
                        <div class="flex flex-wrap gap-1.5">
                            @if (! $receipt->isSigned())
                                <a href="{{ route('invoices.receipt.sign', $invoice) }}" class="btn btn-primary !py-1.5 text-sm">{{ __('توقيع العميل') }}</a>
                            @elseif (auth()->user()->can('approve'))
                                <form method="POST" action="{{ route('invoices.receipt.reset', $invoice) }}">@csrf<button class="btn btn-ghost !py-1.5 text-sm" onclick="return confirm(@js(__('إلغاء الاستلام وحذف التوقيع؟ يرجع السند غير مستلم.')))">{{ __('إلغاء الاستلام') }}</button></form>
                            @endif
                            <a href="{{ route('invoices.receipt', [$invoice, 'format' => 'a4']) }}" target="_blank" class="btn btn-ghost !py-1.5 text-sm">{{ __('طباعة سند الاستلام') }}</a>
                        </div>
                    </div>
                    @if ($receipt->isSigned())
                        <dl class="grid grid-cols-2 gap-x-4 gap-y-2 border-t border-slate-100 pt-3 text-sm sm:grid-cols-4 dark:border-slate-800">
                            <div><dt class="text-xs text-slate-500">{{ __('المستلم') }}</dt><dd class="font-semibold">{{ $receipt->recipient_name }}</dd></div>
                            <div><dt class="text-xs text-slate-500">{{ __('رقم الهوية') }}</dt><dd class="tabular-nums" dir="ltr" style="text-align:start">{{ $receipt->recipient_id_number ?: '—' }}</dd></div>
                            <div><dt class="text-xs text-slate-500">{{ __('الجوال') }}</dt><dd class="tabular-nums" dir="ltr" style="text-align:start">{{ $receipt->recipient_phone ?: '—' }}</dd></div>
                            <div><dt class="text-xs text-slate-500">{{ __('وقت الاستلام') }}</dt><dd class="tabular-nums"><bdi dir="ltr">{{ $receipt->signed_at->timezone($tz)->format('Y-m-d H:i') }}</bdi>@if ($receipt->signer)<div class="text-xs text-slate-500">{{ __('سلّمها :name', ['name' => $receipt->signer->name]) }}</div>@endif</dd></div>
                        </dl>
                        <div class="flex flex-wrap items-end gap-3">
                            @if ($receipt->signature_path)<img src="{{ route('invoices.receipt.file', [$invoice, 'signature']) }}" alt="{{ __('توقيع المستلم') }}" class="h-20 max-w-xs rounded-lg border border-slate-200 bg-white p-1 dark:border-slate-700">@endif
                            @if ($receipt->photo_path)<a data-preview href="{{ route('invoices.receipt.file', [$invoice, 'photo']) }}" target="_blank" class="btn btn-ghost !py-1.5 text-sm">{{ __('صورة السند الموقّع') }}</a>@endif
                        </div>
                    @else
                        <p class="text-sm text-slate-500">{{ __('لم يوقّع العميل بعد: افتح شاشة التوقيع أمامه، أو اطبع السند ثم ارفع صورته بعد التوقيع.') }}</p>
                    @endif
                </div>
            @endif

        <div class="card min-w-0 !pt-2" data-tabs="invoice">
            <div class="tabs mb-4" role="tablist" aria-label="{{ __('أقسام الفاتورة') }}">
                @if ($view['prepaid']->isNotEmpty())<button type="button" role="tab" class="tab" data-tab="prepaid">{{ __('الدفعات المقدمة') }} <span class="tab-count">{{ $view['prepaid']->count() }}</span></button>@endif
                @if ($digital->isNotEmpty())<button type="button" role="tab" class="tab" data-tab="digital">{{ __('المنتجات الرقمية') }} <span class="tab-count">{{ $digital->count() }}</span></button>@endif
                @if ($creditNotes->isNotEmpty())<button type="button" role="tab" class="tab" data-tab="returns">{{ __('المرتجعات') }} <span class="tab-count">{{ $creditNotes->count() }}</span></button>@endif
                @if ($reprints)<button type="button" role="tab" class="tab" data-tab="reprints">{{ __('سجل الطباعة') }} <span class="tab-count">{{ count($reprints) }}</span></button>@endif
                <button type="button" role="tab" class="tab" data-tab="zatca">{{ __('الفوترة الإلكترونية') }}</button>
            </div>
                @if ($view['prepaid']->isNotEmpty())
                <section data-panel="prepaid" role="tabpanel" hidden>
                    <div class="mb-2 font-bold">{{ __('الدفعات المقدمة المخصومة') }}</div>
                    @foreach ($view['prepaid'] as $pp)
                        <div class="flex justify-between gap-3 border-b border-slate-100 py-2 text-sm last:border-0 dark:border-slate-800">
                            <span>{{ __('فاتورة دفعة مقدمة') }} <span dir="ltr">{{ $pp['number'] }}</span> @unless ($taxFree)<span class="text-slate-500">· {{ __('خاضع') }} {{ V::money($pp['net']) }} · {{ __('ضريبة') }} {{ V::money($pp['vat']) }}</span>@endunless</span>
                            <span class="font-semibold tabular-nums">({{ V::money($pp['amount']) }})</span>
                        </div>
                    @endforeach
                    <div class="mt-2 flex justify-between text-sm font-bold"><span>{{ __('المستحق بعد الدفعات المقدمة') }}</span><span class="tabular-nums">{{ V::money((float) $invoice->total - $view['prepaidTotal']) }}</span></div>
                </section>
                @endif

                @if ($digital->isNotEmpty())
                <section data-panel="digital" role="tabpanel" hidden class="overflow-x-auto" data-invoice-digital>
                    <div class="mb-2 flex flex-wrap items-center justify-between gap-2"><p class="text-sm text-slate-500">{{ __('ما سُلِّم للعميل في هذه الفاتورة. صفحة التسليم فيها الرمز أو التحميل.') }}</p><a href="{{ route('invoices.digital', $invoice) }}" target="_blank" data-newtab class="btn btn-ghost !py-1.5 text-sm">{{ __('القسيمة الحرارية') }}</a></div>
                    <table class="table"><tbody>
                    @foreach ($digital as $d)
                        <tr><td>{{ $d->product?->name }}</td><td class="whitespace-nowrap text-sm">@if ($d->kind === 'codes')<span class="font-mono" dir="ltr">•••• {{ $d->code?->hint }}</span>@elseif ($d->kind === 'file'){{ __(':n من :max تحميل', ['n' => $d->downloads, 'max' => $d->max_downloads ?? '∞']) }}@else{{ __('ترخيص') }}@endif</td><td><span class="badge whitespace-nowrap">{{ $d->statusLabel() }}</span></td><td class="text-end">@unless ($d->isRevoked())<a href="{{ $d->url() }}" target="_blank" rel="noopener" class="text-sm text-brand-600 hover:underline">{{ __('الصفحة') }}</a>@endunless</td></tr>
                    @endforeach
                    </tbody></table>
                </section>
                @endif

                @if ($creditNotes->isNotEmpty())
                <section data-panel="returns" role="tabpanel" hidden>
                    <p class="mb-2 text-sm text-slate-500">{{ __('إشعارات دائنة صدرت على هذه الفاتورة.') }}</p>
                    @foreach ($creditNotes as $cn)
                        <a href="{{ route('invoices.show', $cn) }}" class="flex justify-between py-1 text-sm hover:text-brand-600"><span dir="ltr">{{ $cn->number }}</span><span class="tabular-nums text-rose-600">{{ V::money($cn->total) }}</span></a>
                    @endforeach
                </section>
                @endif

                {{-- إعادة الطباعة من نقطة البيع (TAS-2892): من طبع النسخة ومتى وبأي مقاس --}}
                @if ($reprints)
                <section data-panel="reprints" role="tabpanel" hidden>
                    <p class="mb-2 text-sm text-slate-500">{{ __('نُسخ أُعيدت طباعتها بعلامة «نسخة».') }}</p>
                    <table class="w-full text-sm"><tbody>
                        @foreach (array_reverse($reprints) as $r)
                            <tr class="border-b border-slate-100 dark:border-slate-800"><td class="py-1.5">{{ $r['name'] }}</td><td class="py-1.5 text-slate-500">{{ $r['format'] === 'a4' ? 'A4' : __('حراري') }}</td><td class="py-1.5 text-end tabular-nums" dir="ltr">{{ \Carbon\Carbon::parse($r['at'])->timezone(config('app.display_timezone'))->format('Y-m-d H:i') }}</td></tr>
                        @endforeach
                    </tbody></table>
                </section>
                @endif

                <section data-panel="zatca" role="tabpanel" hidden class="space-y-2 text-sm">
            @php [$zl, $zc] = $invoice->zatcaBadge(); $zr = $invoice->zatca_response ?? []; @endphp
            <div class="space-y-2 text-sm">
                <div class="flex items-center justify-between"><span class="font-bold">{{ __('الهيئة (فاتورة)') }}</span><span class="badge {{ $zc }}">{{ __($zl) }}</span></div>
                @if ($invoice->zatca_xml)
                    <dl class="grid grid-cols-2 gap-2 text-xs">
                        <div><dt class="text-slate-500">{{ __('العدّاد ICV') }}</dt><dd class="tabular-nums">{{ $invoice->zatca_icv }}</dd></div>
                        <div><dt class="text-slate-500">{{ __('المحاولات') }}</dt><dd class="tabular-nums">{{ $invoice->zatca_attempts }}</dd></div>
                        <div class="col-span-2"><dt class="text-slate-500">{{ __('البصمة') }}</dt><dd class="truncate font-mono" dir="ltr" title="{{ $invoice->zatca_hash }}">{{ $invoice->zatca_hash }}</dd></div>
                        @if ($invoice->zatca_reported_at)<div class="col-span-2"><dt class="text-slate-500">{{ __('وقت القبول') }}</dt><dd>{{ $invoice->zatca_reported_at->timezone(config('app.display_timezone'))->format('Y-m-d H:i') }}</dd></div>@endif
                    </dl>
                    @foreach (array_merge($zr['errors'] ?? [], $zr['warnings'] ?? []) as $m)
                        <div @class(['rounded-lg px-2 py-1 text-xs', 'bg-rose-50 text-rose-700 dark:bg-rose-950 dark:text-rose-300' => in_array($m, $zr['errors'] ?? [], true), 'bg-amber-50 text-amber-800 dark:bg-amber-950 dark:text-amber-200' => ! in_array($m, $zr['errors'] ?? [], true)]) dir="auto">{{ $m }}</div>
                    @endforeach
                    <div class="flex gap-2 pt-1">
                        <a href="{{ route('invoices.zatca-xml', $invoice) }}" class="btn btn-ghost flex-1">{{ __('تحميل XML') }}</a>
                        @if (auth()->user()->can('settings') && in_array($invoice->zatca_status, ['rejected', 'pending_report', 'pending_clearance'], true))
                            <form method="POST" action="{{ route('invoices.zatca-resubmit', $invoice) }}" class="flex-1">@csrf<button class="btn btn-primary w-full">{{ __('إعادة الإرسال') }}</button></form>
                        @endif
                    </div>
                @else
                    <p class="text-xs text-slate-500">{{ __('الفرع غير مفعّل على المرحلة الثانية — الفاتورة بـ QR المرحلة الأولى.') }}@can('settings') <a href="{{ route('zatca.index') }}" class="underline">{{ __('تفعيل الفوترة الإلكترونية') }}</a>@endcan</p>
                @endif
            </div>
                </section>
        </div>

        <footer class="flex flex-wrap items-center gap-4 px-1 text-xs text-slate-500" data-invoice-footer>
            @if ($invoice->zatca_qr)<img src="{{ $view['zatcaQr'] }}" alt="{{ __('رمز الفاتورة الإلكترونية') }}" class="size-20 rounded bg-white p-1">@endif
            <div class="min-w-0 flex-1 space-y-0.5">
                <div>{{ __('أصدرها :name في :time', ['name' => $invoice->user->name, 'time' => '']) }}<bdi dir="ltr" class="tabular-nums">{{ $invoice->issued_at->timezone($tz)->format('Y-m-d H:i') }}</bdi></div>
                <div>{{ __('رمز الاستجابة السريعة للفاتورة الإلكترونية حسب متطلبات هيئة الزكاة والضريبة والجمارك.') }}</div>
            </div>
        </footer>
    </div>


    @if ($releaseGroups->isNotEmpty())
        <dialog id="dlg-deliver" class="{{ $dlgClass }}">
            <form method="POST" action="{{ route('invoices.release-deliver', $invoice) }}" class="space-y-3 p-6">
                @csrf
                <input type="hidden" name="location"><input type="hidden" name="delivered" value="1">
                <div class="flex items-center justify-between gap-3"><h3 class="text-lg font-bold">{{ __('تسليم الأصناف') }} — <span data-place></span></h3><button type="button" class="text-slate-400" onclick="this.closest('dialog').close()" aria-label="{{ __('إغلاق') }}">✕</button></div>
                <p class="text-sm text-slate-500">{{ __('يُسجَّل أن العميل استلم أصناف هذا المكان، مع وقت التسليم واسم من سلّمها.') }}</p>
                <div><label class="label">{{ __('اسم المستلم (اختياري)') }}</label><input name="received_by" class="input" maxlength="120" value="{{ $invoice->buyer_name }}"></div>
                <button class="btn btn-primary w-full">{{ __('تأكيد التسليم') }}</button>
            </form>
        </dialog>
        <script>
            function deliverRelease(id, name) {
                const d = document.getElementById('dlg-deliver');
                d.querySelector('[name=location]').value = id;
                d.querySelector('[data-place]').textContent = name;
                d.showModal();
            }
        </script>
    @endif

    @if ($canReturn)
        @if ($canFree)
            @php $freeMaterials = \App\Services\FreeItems::eligible($invoice->establishment_id)->orderBy('name')->get(['id', 'name', 'name_en', 'unit']); @endphp
            <x-form-dialog id="dlg-free" :label="__('إضافة مجانية')" :title="__('إضافة مجانية على الفاتورة :number', ['number' => $invoice->number])" :action="route('invoices.free-items', $invoice)" :submit="__('صرف بلا سعر')"
                :hint="__('خامة يطلبها العميل زيادة بلا سعر، مثل ظرف سكر أو ثلج زيادة. تُخصم من المخزون وتدخل تكلفتها في تكلفة البيع، ولا يتغير مبلغ الفاتورة.')">
                <div class="sm:col-span-2"><label class="label" for="fr-product">{{ __('الخامة') }}</label><select required id="fr-product" name="free[0][product_id]" class="input">@foreach ($freeMaterials as $m)<option value="{{ $m->id }}">{{ $m->label() }} ({{ __($m->unit) }})</option>@endforeach</select></div>
                <div><label class="label" for="fr-qty">{{ __('الكمية') }}</label><input required id="fr-qty" name="free[0][quantity]" type="number" min="0.001" step="any" value="1" class="input tabular-nums" dir="ltr"></div>
                <div><label class="label" for="fr-item">{{ __('على') }}</label><select id="fr-item" name="free[0][invoice_item_id]" class="input"><option value="">{{ __('الفاتورة كلها') }}</option>@foreach ($invoice->items as $it)<option value="{{ $it->id }}">{{ $it->name }}</option>@endforeach</select></div>
            </x-form-dialog>
        @endif
        <dialog id="dlg-return" class="{{ $dlgClass }}">
            <form method="POST" action="{{ route('invoices.returns', $invoice) }}" class="max-h-[90vh] space-y-3 overflow-y-auto p-6">
                <div class="flex items-center justify-between gap-3"><h3 class="text-lg font-bold">{{ __('مرتجع (إشعار دائن)') }} — <span dir="ltr">{{ $invoice->number }}</span></h3><button type="button" class="text-slate-400" onclick="this.closest('dialog').close()" aria-label="{{ __('إغلاق') }}">✕</button></div>
                    @csrf
                    <div class="flex items-center justify-between">
                        <div class="font-semibold text-sm">{{ __('الأصناف والكميات') }}</div>
                        <button type="button" class="btn btn-ghost !px-3 !py-1 text-xs" onclick="this.form.querySelectorAll('input[name$=\'[quantity]\']:not(:disabled)').forEach(i => i.value = i.max)">{{ __('إرجاع الكل') }}</button>
                    </div>
                    <p class="text-xs text-slate-500">{{ __('اختر كمية لكل صنف، أو «إرجاع الكل» لإرجاع كامل المتبقي من الفاتورة.') }}</p>
                    @php $goalCards = \App\Models\GiftCard::whereIn('id', \App\Models\CustomerGoalReward::where('invoice_id', $invoice->id)->whereNotNull('gift_card_id')->pluck('gift_card_id'))->where('status', 'active')->get(); @endphp
                    @if ($goalCards->isNotEmpty())
                        @php $gcUsed = $goalCards->sum(fn ($c) => max(0, -(float) $c->transactions()->whereIn('type', ['redeem', 'refund'])->sum('amount'))); @endphp
                        <div class="rounded-xl border border-amber-300 bg-amber-50 p-3 text-xs text-amber-900 dark:border-amber-800 dark:bg-amber-950/40 dark:text-amber-200">
                            {{ __('هذه الفاتورة أصدرت قسيمة هدف الشراء :code. المرتجع يلغي القسيمة، والمستخدم منها (:used ر.س) يُخصم من مبلغ الرد.', ['code' => $goalCards->map->displayCode()->join('، '), 'used' => number_format($gcUsed, 2)]) }}
                        </div>
                    @endif
                    @if ($recallContact)
                        <input type="hidden" name="recall_id" value="{{ $recallContact->product_recall_id }}">
                        <div class="rounded-xl border border-violet-200 bg-violet-50 p-3 text-xs text-violet-800 dark:border-violet-900 dark:bg-violet-950 dark:text-violet-200">{{ __('مرتجع ضمن الاستدعاء') }} <bdi dir="ltr">{{ $recallContact->recall->number }}</bdi>: {{ __('حُدّدت القطعة المتأثرة، وبعد الإصدار تصبح حالة العميل «أرجع القطعة» ويُربط بها إشعار الدائن.') }}</div>
                    @endif
                    @foreach ($invoice->items as $i => $item)
                        @php $left = (float) $item->quantity - (float) ($returned[$item->id] ?? 0); $fromRecall = $recallContact?->invoice_item_id === $item->id; @endphp
                        <div class="flex items-center gap-2 text-sm">
                            <input type="hidden" name="items[{{ $i }}][invoice_item_id]" value="{{ $item->id }}">
                            @if ($fromRecall && $recallContact->serial)<input type="hidden" name="items[{{ $i }}][serials]" value="{{ $recallContact->serial }}">@endif
                            <span class="flex-1">{{ $item->name }} <span class="text-slate-500">({{ __('متاح') }} {{ V::qty($left) }}{{ $item->unitSuffix() }})</span>@if ($fromRecall && $recallContact->serial)<span class="block text-xs text-slate-500" dir="ltr">S/N {{ $recallContact->serial }}</span>@endif</span>
                            <input type="number" name="items[{{ $i }}][quantity]" min="0" max="{{ $left }}" step="any" value="{{ $fromRecall ? min((float) $recallContact->quantity, max($left, 0)) + 0 : (request()->boolean('all') ? max($left, 0) + 0 : 0) }}" class="input w-24" @disabled($left <= 0)>
                        </div>
                    @endforeach
                    @php $openReg = $registers->first(fn ($r) => $r->openSession || $r->is_channel); @endphp
                    <div><label class="label">{{ __('صندوق الاسترداد') }}</label>
                    <select name="cash_register_id" class="input" required>
                        <option value="" disabled @selected(! $openReg)>{{ $openReg ? __('اختر الصندوق…') : __('لا يوجد صندوق بوردية مفتوحة في الفرع') }}</option>
                        @foreach ($registers as $r)<option value="{{ $r->id }}" @disabled(! $r->openSession && ! $r->is_channel) @selected($openReg?->id === $r->id)>{{ $r->is_channel ? __($r->name) : $r->name }}{{ $r->openSession || $r->is_channel ? '' : ' ('.__('مغلق').')' }}</option>@endforeach
                    </select></div>
                    @php $bnplPaid = \App\Services\ReturnService::bnplPayments($invoice); $bnplName = implode(__(' و'), array_unique(array_column($bnplPaid, 'name'))); @endphp
                    <select name="refund[method]" class="input" required onchange="document.getElementById('rT').hidden=this.value!=='card';document.getElementById('rA').hidden=this.value!=='transfer'">
                        @if ($bnplPaid)<option value="bnpl" selected>{{ __('استرداد عبر :provider', ['provider' => $bnplName]) }}</option>@endif
                        @php $cardPaid = \App\Services\ReturnService::cardPayments($invoice); $cardLeft = array_sum(array_column($cardPaid, 'left')); @endphp
                        @if ($cardPaid)<option value="online" @selected(! $bnplPaid) @disabled($cardLeft <= 0)>{{ __('إلى البطاقة') }} — {{ implode(__('، '), array_column($cardPaid, 'name')) }} ({{ __('المتاح') }} {{ number_format($cardLeft, 2) }})</option>@endif
                        <option value="cash">{{ __('استرداد نقدي') }}</option><option value="card">{{ __('استرداد على الشبكة') }}</option><option value="transfer">{{ __('تحويل') }}</option>@if ($invoice->party_id)<option value="credit">{{ __('رصيد للعميل') }}</option>@endif<option value="gift_card">{{ $invoice->payments->contains('method', 'gift_card') ? __('إرجاع لبطاقة الهدية') : __('رصيد استرجاع (قسيمة بالمبلغ)') }}</option>
                    </select>
                    @if ($bnplPaid && \App\Support\SalesPolicy::for($invoice->establishment)['returns']['bnpl_refund'] !== 'any')<p class="text-xs text-slate-500">{{ __('سياسة المنشأة: ما دُفع بـ:provider يُرد عبره تلقائيًا بنسبته، أو استبدال من نقطة البيع.', ['provider' => $bnplName]) }}</p>@endif
                    @if ($invoice->payments->contains('method', 'gift_card'))<p class="text-xs text-slate-500">{{ __('الجزء المسدَّد ببطاقة هدية يُردّ إلى البطاقة نفسها تلقائيًا بنسبته، والباقي بالطريقة المختارة.') }}</p>@endif
                    <select id="rT" hidden name="refund[payment_terminal_id]" class="input">@foreach ($registers->flatMap->terminals as $t)<option value="{{ $t->id }}">{{ $t->name }} · {{ $t->terminal_id }}</option>@endforeach</select>
                    <select id="rA" hidden name="refund[financial_account_id]" class="input">@foreach ($accounts as $a)<option value="{{ $a->id }}">{{ $a->name }}</option>@endforeach</select>
                    <input name="refund[reference]" class="input" placeholder="{{ __('مرجع العملية (اختياري)') }}">
                    @if ($digital->whereNull('revoked_at')->where('kind', 'codes')->isNotEmpty())<label class="flex items-start gap-2 text-sm"><input type="checkbox" name="restock_codes" value="1" class="mt-1"><span>{{ __('إعادة رموز المنتجات الرقمية المرتجعة إلى المخزون') }}<span class="block text-xs text-slate-500">{{ __('بدونها يُلغى الرمز. لا يعود الرمز الذي عرضه العميل في صفحة التسليم.') }}</span></span></label>@endif
                    @if ($digital->where('kind', 'file')->where('downloads', '>', 0)->isNotEmpty())<p class="text-xs text-amber-700 dark:text-amber-400">{{ __('ملف رقمي في الفاتورة حُمِّل، والمنتج الرقمي لا يُسترد بعد استعماله.') }}</p>@endif
                    <input name="reason" class="input" placeholder="{{ __('سبب الإرجاع') }}" maxlength="255" value="{{ $recallContact ? mb_substr(__('استدعاء').' '.$recallContact->recall->number.': '.__(\App\Models\ProductRecall::REASONS[$recallContact->recall->reason] ?? $recallContact->recall->reason), 0, 255) : mb_substr((string) request('reason'), 0, 255) }}">
                    <button class="btn btn-primary w-full" onclick="return confirm(@js(__('تأكيد إصدار إشعار دائن؟')))">{{ __('إصدار المرتجع') }}</button>
            </form>
        </dialog>
        {{-- «استرجاع» من صفحة الطلب يفتح المرتجع مباشرة: صنف أو بعض الأصناف أو كلها (TAS-3928) --}}
        @if (($recallContact || request()->boolean('return')) && ! $errors->any())<script>addEventListener('DOMContentLoaded', () => document.getElementById('dlg-return').showModal())</script>@endif
        @if ($errors->any() && old('items') !== null)<script>addEventListener('DOMContentLoaded', () => document.getElementById('dlg-return').showModal())</script>@endif
    @endif

    {{-- مشاركة الفاتورة (طلب حسن #75): الرابط العام ونسخه، وPDF عبر واتساب، والبريد، وQR الرابط ليمسحه العميل من الشاشة.
         QR الزكاة والباركود في الفاتورة المطبوعة --}}
    <dialog id="dlg-share" class="m-auto w-full max-w-md rounded-2xl bg-white p-5 shadow-xl backdrop:bg-black/40 dark:bg-slate-900 dark:text-slate-100" aria-labelledby="shareT">
        <div class="mb-3 flex items-center justify-between"><h3 id="shareT" class="text-lg font-bold">{{ __('مشاركة الفاتورة') }}</h3><button type="button" class="grid size-8 place-items-center rounded-full text-slate-400 hover:bg-slate-100 hover:text-slate-900 dark:hover:bg-slate-800 dark:hover:text-white" onclick="this.closest('dialog').close()" aria-label="{{ __('إغلاق') }}">✕</button></div>
        <div class="space-y-4">
                <div>
                <label class="label">{{ __('الرابط العام للعميل') }}</label>
                <div class="flex gap-2">
                    <input id="plink" readonly value="{{ \App\Support\StoreDomain::route('invoices.public', $invoice->public_token) }}" class="input text-xs" dir="ltr">
                    <button type="button" class="btn btn-ghost" onclick="navigator.clipboard.writeText(document.getElementById('plink').value);this.textContent='✓'">{{ __('نسخ') }}</button>
                </div>
                <button type="button" class="mt-2 inline-block text-sm text-emerald-600" data-wa-pdf="{{ json_encode(['phone' => preg_replace('/^0/', '966', preg_replace('/\D/', '', (string) $invoice->party?->phone)), 'text' => \App\Http\Controllers\PosController::shareText($invoice), 'file' => route('invoices.pdf', [$invoice, 'format' => 'a4']), 'download' => route('invoices.pdf', [$invoice, 'format' => 'a4', 'download' => 1]), 'name' => $invoice->number.'.pdf'], JSON_UNESCAPED_UNICODE) }}">{{ __('إرسال PDF عبر واتساب') }}</button>
                <div class="mt-2 flex flex-wrap items-center gap-2">@include('partials.mail-send', ['doc' => $invoice, 'action' => route('invoices.email', $invoice), 'btnClass' => 'text-sm font-semibold underline-offset-4 hover:underline'])</div>
                <script>
                    // ملف PDF مرفق لا رابط: قائمة المشاركة في الجهاز إن كانت تشارك الملفات، وإلا محادثة واتساب بالرسالة مع تنزيل الملف ليُرفق
                    document.querySelector('[data-wa-pdf]').addEventListener('click', async (e) => {
                        const d = JSON.parse(e.currentTarget.dataset.waPdf);
                        try {
                            const probe = new File([''], 'x.pdf', {type: 'application/pdf'});
                            if (navigator.canShare?.({files: [probe]})) {
                                const blob = await fetch(d.file, {credentials: 'same-origin'}).then((r) => r.blob());
                                await navigator.share({files: [new File([blob], d.name, {type: 'application/pdf'})], text: d.text});
                                return;
                            }
                        } catch (err) { if (err?.name === 'AbortError') return; }
                        window.open(`https://wa.me/${d.phone}?text=${encodeURIComponent(d.text)}`, '_blank', 'noopener');
                        const a = Object.assign(document.createElement('a'), {href: d.download, download: d.name});
                        document.body.append(a); a.click(); a.remove();
                        window.toast?.(@js(__('نُزّل ملف PDF للفاتورة: أرفقه في محادثة واتساب.')), 'success');
                    });
                </script>
            </div>
            <div class="text-center"><img src="{{ \App\Support\Barcode::qrDataUri(\App\Support\StoreDomain::route('invoices.public', $invoice->public_token), 160) }}" class="mx-auto rounded bg-white p-1" alt="link QR"><div class="mt-1 text-xs text-slate-500">{{ __('QR رابط الفاتورة') }}</div></div>
        </div>
    </dialog>
</x-layouts.app>
