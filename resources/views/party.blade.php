@php
    $f = fn ($v) => number_format((float) $v, 2);
    $u = auth()->user();
    $back = $party->is_supplier && ! $party->is_customer ? ['suppliers', 'الموردين'] : ['customers', 'العملاء'];
    $ledgerAcc = $u->can('accounting') ? \App\Models\LedgerAccount::where('establishment_id', $party->establishment_id)->where('system_key', $back[0] === 'suppliers' ? 'payable' : 'receivable')->first() : null;
    $depositBalance = $party->is_customer ? app(\App\Services\PrepaymentService::class)->available($party) : 0;
    $aging = \App\Services\Aging::forParty($party);
    $loySettings = \App\Services\Loyalty::settings($u->establishment);
    $loyTx = $party->is_customer ? \App\Models\LoyaltyTransaction::with('invoice:id,number')->where('party_id', $party->id)->latest('id')->limit(20)->get() : collect();
    $loyExpiring = $party->is_customer ? \App\Models\LoyaltyTransaction::where('party_id', $party->id)->where('remaining', '>', 0)->whereNotNull('expires_on')->orderBy('expires_on')->first() : null;
    $showLoyalty = $party->is_customer && ($loySettings['enabled'] || $loyTx->isNotEmpty());
    $showPerf = $party->is_supplier && ! empty($perf['orders']);
    $stUrl = $party->statementUrl();
    $stPhone = preg_replace('/^05/', '9665', preg_replace('/\D+/', '', (string) $party->phone));
    // تابات العناوين (للعميل) والفروع (للمورد) — الطرف اللي هو الاثنين يشوف التابين
    $addrTabs = array_filter([
        'addresses' => $party->is_customer ? ['address', 'العناوين', 'عنوان', 'عناوين التوصيل — يُختار منها في أمر البيع وعرض السعر'] : null,
        'branches' => $party->is_supplier ? ['branch', 'الفروع', 'فرع', 'فروع المورد ونقاط التواصل — يُختار منها في أمر الشراء'] : null,
    ]);
    $editRole = $party->is_customer ? 'customer' : 'supplier';
    $dlgClass = 'm-auto w-full max-w-lg rounded-2xl border border-slate-200 bg-white p-0 text-slate-800 shadow-2xl backdrop:bg-black/50 backdrop:backdrop-blur-sm dark:border-slate-800 dark:bg-slate-900 dark:text-slate-100';
@endphp
<x-layouts.app :title="$party->name" :subtitle="\App\Models\Party::KINDS[$party->kind].' · '.$party->code.($party->is_customer && $party->is_supplier ? ' · عميل ومورد' : ($party->is_supplier ? ' · مورد' : ' · عميل'))">
    <x-slot:actions>
        <a href="{{ route($back[0]) }}" class="btn btn-ghost">→ {{ $back[1] }}</a>
        @if ($ledgerAcc)<a href="{{ route('accounting.statement', ['account' => $ledgerAcc->id, 'party' => $party->id, 'from' => now(config('app.display_timezone'))->startOfYear()->toDateString()]) }}" class="btn btn-ghost">كشف الحساب في الدفاتر</a>@endif
        @if ($party->is_customer && $u->can('quote'))<a href="{{ route('quotations.create', ['party' => $party->id]) }}" class="btn btn-ghost">+ عرض سعر</a>@endif
        <button type="button" class="btn btn-ghost" onclick='openForm("dlg-{{ $editRole }}", {{ json_encode($party->formValues($editRole)) }}, "{{ route('parties.update', $party) }}")'>تعديل البيانات</button>
        @can('manage-cash')<button type="button" class="btn btn-primary" onclick="document.getElementById('dlg-pay').showModal()">سند قبض / صرف</button>@endcan
    </x-slot:actions>

    {{-- الملخص: الهوية والأرقام المهمة في سطر واحد --}}
    <div class="mb-4 grid grid-cols-2 gap-3 xl:grid-cols-4">
        <div class="card col-span-2 !p-4 sm:!p-5 xl:col-span-1">
            <div class="text-xs font-medium text-slate-500">التواصل</div>
            <div class="mt-2 space-y-1 text-sm">
                <div>@if ($party->phone)<a href="tel:{{ $party->phone }}" dir="ltr" class="font-semibold hover:underline">{{ $party->phone }}</a>@else<span class="text-slate-400">بدون جوال</span>@endif</div>
                @if ($party->vat_number)<div class="text-slate-500">الرقم الضريبي <span dir="ltr" class="tabular-nums">{{ $party->vat_number }}</span></div>@endif
                @if ($party->iban)<div class="text-slate-500">الآيبان <span dir="ltr" class="tabular-nums">{{ trim(chunk_split($party->iban, 4, ' ')) }}</span></div>@endif
                @php $mainAddr = $party->addresses->firstWhere('is_default', true); @endphp
                @if ($mainAddr && $mainAddr->line())<div class="truncate text-slate-500" title="{{ $mainAddr->label }}: {{ $mainAddr->line() }}">{{ $mainAddr->label }}: {{ $mainAddr->line() }}</div>
                @elseif ($party->address)<div class="truncate text-slate-500" title="{{ collect($party->address)->filter()->implode('، ') }}">{{ collect($party->address)->filter()->implode('، ') }}</div>@endif
                @php $cfShown = collect(['customer' => $party->is_customer, 'supplier' => $party->is_supplier])->filter()->keys()->flatMap(fn ($e) => \App\Models\CustomField::shown(\App\Models\CustomField::for($party->establishment_id, $e), $party->custom_fields))->all(); @endphp
                @foreach ($cfShown as $cfLabel => $cfValue)<div class="truncate text-slate-500">{{ $cfLabel }}: <span class="font-medium text-slate-700 dark:text-slate-200">{{ $cfValue }}</span></div>@endforeach
            </div>
        </div>
        <div class="card !p-4 sm:!p-5">
            <div class="text-xs font-medium text-slate-500">{{ $party->balance >= 0 ? 'الرصيد — مستحق لنا' : 'الرصيد — مستحق له' }}</div>
            <div @class(['mt-2 text-2xl font-bold tabular-nums sm:text-3xl', 'text-amber-600' => $party->balance > 0, 'text-rose-600' => $party->balance < 0])>{{ $f(abs($party->balance)) }}</div>
            <div class="mt-1 text-xs text-slate-500">حد الائتمان {{ (float) $party->credit_limit > 0 ? $f($party->credit_limit) : 'بدون حد' }} · السداد {{ $party->payment_terms_days ? $party->payment_terms_days.' يوم' : 'فوري' }}</div>
        </div>
        <div class="card !p-4 sm:!p-5">
            <div class="text-xs font-medium text-slate-500">المتأخر عن الاستحقاق</div>
            <div @class(['mt-2 text-2xl font-bold tabular-nums sm:text-3xl', 'text-rose-600' => ($aging['overdue'] ?? 0) > 0])>{{ $f($aging['overdue'] ?? 0) }}</div>
            <div class="mt-1 text-xs text-slate-500">{{ $aging ? count($aging['docs']).' مستند مفتوح' : 'لا توجد مستندات مفتوحة' }}</div>
        </div>
        <div class="card col-span-2 !p-4 sm:!p-5 xl:col-span-1">
            @if ($party->is_customer)
                <div class="text-xs font-medium text-slate-500">العربون والولاء</div>
                <div class="mt-2 text-2xl font-bold tabular-nums sm:text-3xl">{{ $f($depositBalance) }}</div>
                <div class="mt-1 text-xs text-slate-500">عربون قائم @if ($showLoyalty)· {{ number_format($party->loyalty_points) }} نقطة ولاء @endif @if ($depositBalance > 0)· <a href="{{ route('deposits.index', ['q' => $party->name]) }}" class="underline">السندات</a>@endif</div>
            @else
                <div class="text-xs font-medium text-slate-500">أداء المورد (12 شهرًا)</div>
                <div class="mt-2 text-2xl font-bold sm:text-3xl">{{ $perf['rating'] ?? '—' }}</div>
                <div class="mt-1 text-xs text-slate-500">{{ ($perf['orders'] ?? 0) }} أمر شراء{{ ! empty($perf['open']) ? ' · '.$perf['open'].' مفتوح' : '' }}</div>
            @endif
        </div>
    </div>

    <div class="card min-w-0 !pt-2" data-tabs="party">
        <div class="tabs mb-4" role="tablist" aria-label="أقسام {{ $party->name }}">
            <button type="button" role="tab" class="tab" data-tab="moves">الحركات <span class="tab-count">{{ count($rows) }}</span></button>
            @if ($aging)<button type="button" role="tab" class="tab" data-tab="aging">أعمار الرصيد <span class="tab-count">{{ count($aging['docs']) }}</span></button>@endif
            @if ($quotes->isNotEmpty() || ($party->is_customer && $u->can('quote')))<button type="button" role="tab" class="tab" data-tab="quotes">عروض وأوامر البيع @if ($quotes->isNotEmpty())<span class="tab-count">{{ $quotes->count() }}</span>@endif</button>@endif
            @if ($showLoyalty)<button type="button" role="tab" class="tab" data-tab="loyalty">نقاط الولاء</button>@endif
            @if ($showPerf)<button type="button" role="tab" class="tab" data-tab="perf">أداء المورد</button>@endif
            @foreach ($addrTabs as $tabKey => [$aKind, $aTitle])<button type="button" role="tab" class="tab" data-tab="{{ $tabKey }}">{{ $aTitle }} <span class="tab-count">{{ $party->addresses->where('kind', $aKind)->count() }}</span></button>@endforeach
            <button type="button" role="tab" class="tab" data-tab="share">رابط الكشف</button>
        </div>

        <section data-panel="moves" role="tabpanel" class="overflow-x-auto">
            <div class="mb-3 flex items-center justify-between gap-2"><div class="text-sm text-slate-500">كل الفواتير والسندات والمرتجعات بالرصيد التراكمي</div><button type="button" class="btn btn-ghost !px-3 !py-1 text-xs" onclick="print()">طباعة الكشف</button></div>
            <table class="table">
                <thead><tr><th>التاريخ</th><th>المستند</th><th>البيان</th><th class="text-end">مدين</th><th class="text-end">دائن</th><th class="text-end">الرصيد</th></tr></thead>
                <tbody>
                @forelse ($rows as $r)
                    <tr>
                        <td class="whitespace-nowrap tabular-nums text-slate-500">{{ $r['date']->format('Y-m-d H:i') }}</td>
                        <td dir="ltr" class="whitespace-nowrap text-start">@if ($r['url'])<a class="hover:underline" href="{{ $r['url'] }}">{{ $r['doc'] }}</a>@else{{ $r['doc'] }}@endif</td>
                        <td>{{ $r['desc'] }}</td>
                        <td class="text-end tabular-nums">{{ $r['debit'] ? $f($r['debit']) : '' }}</td>
                        <td class="text-end tabular-nums">{{ $r['credit'] ? $f($r['credit']) : '' }}</td>
                        <td class="text-end font-semibold tabular-nums">{{ $f($r['balance']) }}</td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="py-6 text-center text-slate-500">لا توجد حركات.</td></tr>
                @endforelse
                </tbody>
            </table>
        </section>

        @if ($aging)
            <section data-panel="aging" role="tabpanel" hidden>
                <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
                    <div><div class="font-semibold">أعمار الرصيد</div><div class="text-xs text-slate-500">مدة السداد: {{ $party->payment_terms_days ? $party->payment_terms_days.' يوم' : 'فوري (يستحق يوم الفاتورة)' }} · يُسدَّد الأقدم أولًا</div></div>
                    <div class="flex flex-wrap items-center gap-2 whitespace-nowrap">
                        @if ($aging['overdue'] > 0)<span class="badge">متأخر {{ $f($aging['overdue']) }}</span>@endif
                        @if ($remind = \App\Services\Aging::reminderUrl($party, $aging, $party->establishment->name))<a href="{{ $remind }}" target="_blank" rel="noopener" class="btn btn-ghost">تذكير بالسداد</a>@endif
                        @can('reports')<a href="{{ route('reports.show', ['receivables-aging', 'party_type' => $aging['side']]) }}" class="btn btn-ghost">تقرير الأعمار</a>@endcan
                    </div>
                </div>
                <div class="grid grid-cols-2 gap-3 sm:grid-cols-6">
                    @foreach (\App\Services\Aging::BUCKETS as $k => $label)
                        <div class="rounded-xl border border-slate-200 p-3 dark:border-slate-700"><div class="text-xs text-slate-500">{{ $label }}</div><div @class(['text-lg font-bold tabular-nums', 'text-amber-600' => $k !== 'current' && $aging['buckets'][$k] > 0 && $k !== 'over', 'text-rose-600' => $k === 'over' && $aging['buckets'][$k] > 0])>{{ $f($aging['buckets'][$k]) }}</div></div>
                    @endforeach
                    <div class="rounded-xl border border-slate-200 p-3 dark:border-slate-700"><div class="text-xs text-slate-500">غير مرتبط بفاتورة</div><div class="text-lg font-bold tabular-nums">{{ $f($aging['unlinked']) }}</div></div>
                </div>
                @if ($aging['docs'])
                    <div class="mt-4 overflow-x-auto">
                        <table class="table text-sm">
                            <thead><tr><th>المستند</th><th>التاريخ</th><th>الاستحقاق</th><th class="text-end">القائم منه</th><th>الحالة</th></tr></thead>
                            <tbody>
                                @foreach ($aging['docs'] as $d)
                                    <tr>
                                        <td dir="ltr" class="text-start font-medium">@if ($d['type'] === 'invoice')<a href="{{ route('invoices.show', $d['id']) }}" class="hover:underline">{{ $d['number'] }}</a>@else{{ $d['number'] }}@endif</td>
                                        <td class="tabular-nums text-slate-500">{{ $d['date'] }}</td>
                                        <td class="tabular-nums">{{ $d['due'] }}</td>
                                        <td class="text-end tabular-nums">{{ $f($d['open']) }}</td>
                                        <td>@if ($d['days'] > 0)<span @class(['badge', '!text-rose-600' => $d['days'] > 90])>متأخر {{ $d['days'] }} يوم</span>@elseif ($d['days'] === 0)<span class="badge">يستحق اليوم</span>@else<span class="text-slate-500">يستحق بعد {{ -$d['days'] }} يوم</span>@endif</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </section>
        @endif

        @if ($quotes->isNotEmpty() || ($party->is_customer && $u->can('quote')))
            <section data-panel="quotes" role="tabpanel" hidden class="overflow-x-auto">
                <table class="table">
                    <thead><tr><th>الرقم</th><th>التاريخ</th><th class="text-end">الإجمالي</th><th>الحالة</th></tr></thead>
                    <tbody>
                    @forelse ($quotes as $q)
                        @php $st = $q->displayStatus(); @endphp
                        <tr>
                            <td dir="ltr" class="whitespace-nowrap text-start"><a href="{{ route('quotations.show', $q) }}" class="font-medium hover:underline">{{ $q->displayNumber() }}</a>@if ($q->order_number)<div class="text-xs text-slate-500">{{ $q->number }}</div>@endif</td>
                            <td class="whitespace-nowrap tabular-nums text-slate-500">{{ $q->issued_on->format('Y-m-d') }}</td>
                            <td class="text-end font-semibold tabular-nums">{{ $f($q->total) }}</td>
                            <td class="whitespace-nowrap"><span class="{{ \App\Models\Quotation::TONES[$st] }}">{{ \App\Models\Quotation::STATUSES[$st] }}</span></td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="py-6 text-center text-slate-500">لا توجد عروض أسعار لهذا العميل. <a href="{{ route('quotations.create', ['party' => $party->id]) }}" class="underline">أنشئ عرض سعر</a>.</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </section>
        @endif

        @if ($showLoyalty)
            <section data-panel="loyalty" role="tabpanel" hidden>
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <div class="flex flex-wrap items-end gap-6">
                        <div><div class="text-sm text-slate-500">نقاط الولاء</div><div @class(['text-2xl font-bold tabular-nums', 'text-rose-600' => $party->loyalty_points < 0])><bdi dir="ltr">{{ number_format($party->loyalty_points) }}</bdi></div></div>
                        <div><div class="text-sm text-slate-500">قيمتها</div><div class="text-lg font-semibold tabular-nums">{{ $f(max(0, $party->loyalty_points) * $loySettings['point_value']) }}</div></div>
                        @if ($loyExpiring)<div><div class="text-sm text-slate-500">أقرب انتهاء</div><div class="text-sm"><span class="tabular-nums">{{ number_format($loyExpiring->remaining) }}</span> نقطة في <span dir="ltr" class="tabular-nums">{{ substr((string) $loyExpiring->expires_on, 0, 10) }}</span></div></div>@endif
                    </div>
                    @can('settings')<button type="button" class="btn btn-ghost" onclick='openForm("dlg-points", {direction: "add"})'>تعديل النقاط</button>@endcan
                </div>
                @if ($loyTx->isNotEmpty())
                    <div class="mt-3 overflow-x-auto">
                        <table class="table min-w-[36rem]">
                            <thead><tr><th>التاريخ</th><th>الحركة</th><th>المستند</th><th class="text-end">النقاط</th><th class="text-end">الرصيد</th></tr></thead>
                            <tbody>
                            @foreach ($loyTx as $t)
                                <tr>
                                    <td class="whitespace-nowrap tabular-nums text-slate-500">{{ $t->created_at->timezone(config('app.display_timezone'))->format('Y-m-d H:i') }}</td>
                                    <td>{{ $t->label() }}@if ($t->note)<span class="text-xs text-slate-500"> — {{ $t->note }}</span>@endif @if ($t->points > 0 && $t->expires_on)<div class="text-xs text-slate-500">تنتهي <span dir="ltr">{{ substr((string) $t->expires_on, 0, 10) }}</span>@if ($t->remaining < $t->points) · المتبقي {{ number_format($t->remaining) }}@endif</div>@endif</td>
                                    <td dir="ltr" class="whitespace-nowrap text-start">@if ($t->invoice)<a href="{{ route('invoices.show', $t->invoice_id) }}" class="hover:underline">{{ $t->invoice->number }}</a>@else<span class="text-slate-400">—</span>@endif</td>
                                    <td @class(['text-end font-semibold tabular-nums', 'text-emerald-600 dark:text-emerald-400' => $t->points > 0, 'text-rose-600 dark:text-rose-400' => $t->points < 0])><bdi dir="ltr">{{ ($t->points > 0 ? '+' : '').number_format($t->points) }}</bdi></td>
                                    <td class="text-end tabular-nums"><bdi dir="ltr">{{ number_format($t->balance_after) }}</bdi></td>
                                </tr>
                            @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </section>
        @endif

        @if ($showPerf)
            @php $pct = fn ($v) => $v === null ? '—' : number_format($v, 1).'%'; @endphp
            <section data-panel="perf" role="tabpanel" hidden>
                <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
                    <div><div class="font-semibold">أداء المورد</div><div class="text-xs text-slate-500">آخر 12 شهرًا · {{ $perf['orders'] }} أمر شراء{{ $perf['open'] ? ' · '.$perf['open'].' مفتوح' : '' }}</div></div>
                    <div class="flex items-center gap-2">
                        <span class="badge">{{ $perf['rating'] }}</span>
                        @can('reports')<a href="{{ route('reports.show', ['supplier-performance', 'supplier' => $party->id, 'from' => $perf['range']->from->toDateString(), 'to' => $perf['range']->to->toDateString()]) }}" class="btn btn-ghost">التقرير</a>@endcan
                        <a href="{{ route('purchase-orders.index', ['tab' => 'all', 'supplier' => $party->id]) }}" class="btn btn-ghost">أوامر الشراء</a>
                    </div>
                </div>
                <div class="grid grid-cols-2 gap-4 sm:grid-cols-5">
                    <div><div class="text-sm text-slate-500">الالتزام بالموعد</div><div @class(['text-xl font-bold tabular-nums', 'text-amber-600' => ($perf['on_time_rate'] ?? 100) < 80])><bdi dir="ltr">{{ $pct($perf['on_time_rate']) }}</bdi></div><div class="text-xs text-slate-500">{{ $perf['late'] }} متأخر</div></div>
                    <div><div class="text-sm text-slate-500">نسبة التوريد</div><div @class(['text-xl font-bold tabular-nums', 'text-amber-600' => ($perf['fill_rate'] ?? 100) < 90])><bdi dir="ltr">{{ $pct($perf['fill_rate']) }}</bdi></div><div class="text-xs text-slate-500">{{ $f($perf['received']) }} من {{ $f($perf['ordered']) }}</div></div>
                    <div><div class="text-sm text-slate-500">مدة التوريد</div><div class="text-xl font-bold tabular-nums">{{ $perf['lead_days'] }} <span class="text-sm font-normal text-slate-500">يوم</span></div></div>
                    <div><div class="text-sm text-slate-500">فرق السعر عن الأوامر</div><div @class(['text-xl font-bold tabular-nums', 'text-rose-600' => $perf['price_diff'] > 0.004, 'text-emerald-600' => $perf['price_diff'] < -0.004])><bdi dir="ltr">{{ $f($perf['price_diff']) }}</bdi></div><div class="text-xs text-slate-500"><bdi dir="ltr">{{ $pct($perf['price_diff_pct']) }}</bdi></div></div>
                    <div><div class="text-sm text-slate-500">المرتجعات</div><div class="text-xl font-bold tabular-nums"><bdi dir="ltr">{{ $pct($perf['return_rate']) }}</bdi></div></div>
                </div>
            </section>
        @endif

        @foreach ($addrTabs as $tabKey => [$aKind, $aTitle, $aOne, $aHint])
            @php $list = $party->addresses->where('kind', $aKind); @endphp
            <section data-panel="{{ $tabKey }}" role="tabpanel" hidden>
                <div class="mb-3 flex items-center justify-between gap-2">
                    <div class="text-sm text-slate-500">{{ $aHint }}</div>
                    <button type="button" class="btn btn-primary shrink-0 whitespace-nowrap !px-3 !py-1.5 text-sm" onclick='openForm("dlg-{{ $aKind }}")'>+ {{ $aOne }}</button>
                </div>
                @if ($list->isEmpty())
                    <div class="rounded-xl border border-dashed border-slate-300 py-8 text-center text-sm text-slate-500 dark:border-slate-700">لا توجد {{ $aTitle }} بعد.</div>
                @else
                    <div class="grid gap-3 md:grid-cols-2 xl:grid-cols-3">
                        @foreach ($list as $a)
                            <div @class(['flex flex-col rounded-xl border p-4', 'border-slate-900 dark:border-white' => $a->is_default, 'border-slate-200 dark:border-slate-800' => ! $a->is_default])>
                                <div class="flex items-center gap-2">
                                    <div class="min-w-0 flex-1 truncate font-semibold">{{ $a->label }}</div>
                                    @if ($a->is_default)<span class="badge">الافتراضي</span>@endif
                                </div>
                                <div class="mt-1 text-sm text-slate-600 dark:text-slate-300">{{ $a->line() ?: 'بدون تفاصيل عنوان' }}</div>
                                @if ($a->contact_name || $a->phone)
                                    <div class="mt-1 text-xs text-slate-500">{{ $a->contact_name }}{{ $a->contact_name && $a->phone ? ' · ' : '' }}@if ($a->phone)<a href="tel:{{ $a->phone }}" dir="ltr" class="tabular-nums hover:underline">{{ $a->phone }}</a>@endif</div>
                                @endif
                                <div class="mt-3 flex flex-wrap items-center gap-3 border-t border-slate-100 pt-2 text-sm dark:border-slate-800">
                                    <button type="button" class="text-slate-500 hover:text-slate-900 dark:hover:text-white" onclick='openForm("dlg-{{ $aKind }}", {{ json_encode($a->only(\App\Models\PartyAddress::FIELDS) + ['is_default' => $a->is_default]) }}, "{{ route('parties.addresses.update', [$party, $a]) }}")'>تعديل</button>
                                    @unless ($a->is_default)
                                        <form method="POST" action="{{ route('parties.addresses.update', [$party, $a]) }}">@csrf @method('PUT')
                                            @foreach ($a->only(\App\Models\PartyAddress::FIELDS) as $k => $v)<input type="hidden" name="{{ $k }}" value="{{ $v }}">@endforeach
                                            <input type="hidden" name="is_default" value="1"><button class="text-slate-500 hover:text-slate-900 dark:hover:text-white">اجعله الافتراضي</button>
                                        </form>
                                    @endunless
                                    <form method="POST" action="{{ route('parties.addresses.destroy', [$party, $a]) }}" class="ms-auto" onsubmit="return confirm('حذف «{{ $a->label }}»؟')">@csrf @method('DELETE')<button class="text-rose-600 hover:underline">حذف</button></form>
                                </div>
                            </div>
                        @endforeach
                    </div>
                @endif
            </section>
        @endforeach

        <section data-panel="share" role="tabpanel" hidden class="flex flex-wrap items-center justify-between gap-3">
            <div class="min-w-0">
                <div class="font-semibold">رابط كشف الحساب</div>
                @if ($stUrl)
                    <div class="mt-1 flex gap-2"><input id="st-link" class="input !py-1.5 text-xs sm:w-96" dir="ltr" readonly value="{{ $stUrl }}"><button type="button" class="btn btn-ghost !px-3 text-sm" onclick="navigator.clipboard?.writeText(document.getElementById('st-link').value).then(() => this.textContent = 'تم النسخ ✓')">نسخ</button></div>
                    <div class="mt-1 text-xs text-slate-500">يفتحه {{ $party->is_supplier && ! $party->is_customer ? 'المورد' : 'العميل' }} بدون دخول: الرصيد والفواتير المفتوحة والحركات، مع طباعة وPDF.</div>
                @else
                    <div class="text-xs text-slate-500">رابط آمن يرسل {{ $party->is_supplier && ! $party->is_customer ? 'للمورد' : 'للعميل' }} يعرض رصيده المحدّث دائمًا وفواتيره المفتوحة وحركاته، مع طباعة وPDF.</div>
                @endif
            </div>
            <div class="flex flex-wrap items-center gap-2">
                @if ($stUrl)
                    @if ($stPhone)<a href="https://wa.me/{{ $stPhone }}?text={{ rawurlencode('السلام عليكم '.$party->name.'، كشف حسابكم لدى '.$party->establishment->name.' (الرصيد الحالي '.number_format(abs((float) $party->balance), 2).' ر.س): '.$stUrl) }}" target="_blank" rel="noopener" class="btn btn-ghost">إرسال واتساب</a>@endif
                    <a href="{{ $stUrl }}" target="_blank" rel="noopener" class="btn btn-ghost">معاينة</a>
                    <form method="POST" action="{{ route('parties.statement-link', $party) }}" onsubmit="return confirm('الرابط الحالي سيتوقف عن العمل. متابعة؟')">@csrf<button class="btn btn-ghost">رابط جديد</button></form>
                    <form method="POST" action="{{ route('parties.statement-link.revoke', $party) }}" onsubmit="return confirm('إيقاف رابط الكشف؟')">@csrf @method('DELETE')<button class="btn btn-ghost">إيقاف الرابط</button></form>
                @else
                    <form method="POST" action="{{ route('parties.statement-link', $party) }}">@csrf<button class="btn btn-primary">إنشاء رابط الكشف</button></form>
                @endif
            </div>
        </section>
    </div>

    @include($editRole === 'customer' ? 'partials.customer-dialog' : 'partials.supplier-dialog')
    @foreach ($addrTabs as [$aKind, $aTitle, $aOne])
        <x-form-dialog :id="'dlg-'.$aKind" :label="$aOne" :action="route('parties.addresses.store', $party)" wide>
            <input type="hidden" name="kind" value="{{ $aKind }}">
            <div class="sm:col-span-2"><label class="label" for="ad-{{ $aKind }}-label">{{ $aKind === 'branch' ? 'اسم الفرع' : 'التسمية' }}</label><input id="ad-{{ $aKind }}-label" name="label" class="input" required maxlength="100" placeholder="{{ $aKind === 'branch' ? 'فرع جدة، المستودع الرئيسي…' : 'المنزل، العمل، المستودع…' }}"></div>
            <div><label class="label" for="ad-{{ $aKind }}-city">المدينة</label><input id="ad-{{ $aKind }}-city" name="city" class="input"></div>
            <div><label class="label" for="ad-{{ $aKind }}-dist">الحي</label><input id="ad-{{ $aKind }}-dist" name="district" class="input"></div>
            <div><label class="label" for="ad-{{ $aKind }}-street">الشارع</label><input id="ad-{{ $aKind }}-street" name="street" class="input"></div>
            <div class="grid grid-cols-2 gap-2"><div><label class="label" for="ad-{{ $aKind }}-bld">المبنى</label><input id="ad-{{ $aKind }}-bld" name="building" class="input" dir="ltr"></div><div><label class="label" for="ad-{{ $aKind }}-zip">الرمز البريدي</label><input id="ad-{{ $aKind }}-zip" name="postal_code" class="input" dir="ltr" inputmode="numeric" maxlength="5"></div></div>
            <div><label class="label" for="ad-{{ $aKind }}-contact">{{ $aKind === 'branch' ? 'مسؤول التواصل' : 'اسم المستلم' }}</label><input id="ad-{{ $aKind }}-contact" name="contact_name" class="input"></div>
            <div><label class="label" for="ad-{{ $aKind }}-phone">الجوال</label><input id="ad-{{ $aKind }}-phone" name="phone" class="input" dir="ltr" inputmode="tel" placeholder="05xxxxxxxx"></div>
            <div class="sm:col-span-2"><label class="label" for="ad-{{ $aKind }}-details">وصف أو رابط الموقع</label><input id="ad-{{ $aKind }}-details" name="details" class="input" maxlength="255" placeholder="بجوار…، أو رابط خرائط Google"></div>
            <label class="fd-check sm:col-span-2"><input type="hidden" name="is_default" value="0"><input type="checkbox" name="is_default" value="1"><span><span class="block font-medium">{{ $aKind === 'branch' ? 'الفرع الافتراضي' : 'العنوان الافتراضي' }}</span><span class="text-xs text-slate-500">يُختار تلقائيًا في {{ $aKind === 'branch' ? 'أوامر الشراء' : 'أوامر البيع' }}</span></span></label>
        </x-form-dialog>
    @endforeach

    @if ($showLoyalty)
    @can('settings')
        <x-form-dialog id="dlg-points" label="نقاط" :action="route('parties.loyalty', $party)">
            <div><label class="label">العملية</label><select name="direction" class="input"><option value="add">إضافة نقاط</option><option value="deduct">خصم نقاط</option></select></div>
            <div><label class="label">عدد النقاط</label><input name="points" type="number" min="1" class="input tabular-nums" required></div>
            <div class="sm:col-span-2"><label class="label">السبب</label><input name="note" class="input" required maxlength="200" placeholder="مثلًا: تعويض عن تأخير طلب"></div>
        </x-form-dialog>
    @endcan
    @endif

    @can('manage-cash')
        <dialog id="dlg-pay" class="{{ $dlgClass }}">
            <form method="POST" action="{{ route('parties.payment', $party) }}" class="max-h-[90vh] space-y-3 overflow-y-auto p-6">
                <div class="flex items-center justify-between"><h3 class="text-lg font-bold">سند قبض / صرف — {{ $party->name }}</h3><button type="button" class="text-slate-400" onclick="this.closest('dialog').close()" aria-label="إغلاق">✕</button></div>
                @csrf
                <select name="direction" class="input">
                    <option value="in" @selected($party->balance >= 0)>سند قبض (العميل يدفع لنا)</option>
                    <option value="out" @selected($party->balance < 0)>سند صرف (ندفع للمورد)</option>
                </select>
                <select name="cash_register_id" class="input">@foreach ($registers as $r)<option value="{{ $r->id }}">{{ $r->branch->code }} · {{ $r->name }}{{ $r->openSession ? '' : ' (بدون وردية)' }}</option>@endforeach</select>
                <select name="method" class="input" onchange="document.getElementById('pT').hidden=this.value!=='card';document.getElementById('pA').hidden=this.value!=='transfer';const c=document.getElementById('pC');c.hidden=this.value!=='cheque';c.querySelectorAll('input').forEach(i=>i.disabled=c.hidden);this.form.reference.hidden=!c.hidden">
                    @foreach (\App\Models\CashMovement::VOUCHER_METHODS as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach
                </select>
                <div id="pC" hidden class="grid grid-cols-2 gap-2">
                    <input name="cheque_number" class="input" required disabled placeholder="رقم الشيك" dir="ltr" maxlength="40">
                    <input name="cheque_bank" class="input" required disabled placeholder="البنك" maxlength="100">
                    <label class="col-span-2 text-xs text-slate-500">تاريخ الاستحقاق<input name="due_date" type="date" class="input mt-1" required disabled dir="ltr" value="{{ now(config('app.display_timezone'))->toDateString() }}"></label>
                </div>
                <select id="pT" hidden name="payment_terminal_id" class="input">@foreach ($registers->flatMap->terminals as $t)<option value="{{ $t->id }}">{{ $t->name }} · {{ $t->terminal_id }}</option>@endforeach</select>
                <select id="pA" hidden name="financial_account_id" class="input">@foreach ($accounts as $a)<option value="{{ $a->id }}">{{ $a->name }}</option>@endforeach</select>
                <input name="amount" type="number" step="0.01" min="0.01" class="input text-lg" required placeholder="المبلغ" value="{{ abs((float) $party->balance) ?: '' }}">
                @if ($aging && count($aging['docs']))
                    <details class="rounded-xl border border-slate-200 p-2 text-sm dark:border-slate-700" id="pDocs">
                        <summary class="cursor-pointer font-medium">تسديد فواتير محددة <span class="text-xs font-normal text-slate-500" data-hint>(وإلا يُوزَّع على الأقدم)</span></summary>
                        <div class="mt-2 max-h-48 space-y-1 overflow-auto">
                            @foreach ($aging['docs'] as $d)
                                <label class="flex items-center gap-2">
                                    <input type="checkbox" class="h-4 w-4 shrink-0" data-open="{{ $d['open'] }}" onchange="const a=this.parentElement.querySelector('[type=number]');a.disabled=!this.checked;a.value=this.checked?this.dataset.open:'';pDocsSum()">
                                    <span class="min-w-0 flex-1"><bdi dir="ltr" class="font-medium">{{ $d['number'] }}</bdi> <span @class(['text-xs', 'font-semibold text-rose-600' => $d['days'] > 0, 'text-slate-500' => $d['days'] <= 0])>{{ $d['days'] > 0 ? 'متأخرة '.$d['days'].' يوم' : 'تستحق '.$d['due'] }}</span></span>
                                    <input type="number" name="allocations[{{ $d['id'] }}]" step="0.01" min="0.01" max="{{ $d['open'] }}" disabled class="input !w-28 !py-1 text-end" dir="ltr" placeholder="{{ $f($d['open']) }}" oninput="pDocsSum()">
                                </label>
                            @endforeach
                        </div>
                    </details>
                    <script>
                        function pDocsSum() {
                            const box = document.getElementById('pDocs'), picked = [...box.querySelectorAll('input[type=number]:not(:disabled)')];
                            const sum = picked.reduce((t, i) => t + (+i.value || 0), 0);
                            box.closest('form').amount.value = picked.length ? sum.toFixed(2) : @js(abs((float) $party->balance) ?: '');
                            box.querySelector('[data-hint]').textContent = picked.length ? '(' + picked.length + ' فاتورة · ' + sum.toFixed(2) + ')' : '(وإلا يُوزَّع على الأقدم)';
                        }
                    </script>
                @endif
                <input name="reference" class="input" placeholder="رقم العملية / التحويل">
                <input name="description" class="input" placeholder="البيان">
                <button class="btn btn-primary w-full">تسجيل وطباعة السند</button>
                <a href="{{ route('vouchers.index', ['q' => $party->name, 'from' => now(config('app.display_timezone'))->subYear()->toDateString()]) }}" class="block text-center text-sm text-slate-500 hover:underline">كل سندات {{ $party->name }}</a>
            </form>
        </dialog>
        @if ($errors->any() && old('amount') !== null)<script>addEventListener('DOMContentLoaded', () => document.getElementById('dlg-pay').showModal())</script>@endif
    @endcan
    @if (session('print_voucher'))<script>addEventListener('DOMContentLoaded', () => window.open(@js(route('vouchers.show', session('print_voucher'), false)), '_blank'))</script>@endif
</x-layouts.app>
