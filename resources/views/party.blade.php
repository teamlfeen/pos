@php
    $f = fn ($v) => number_format((float) $v, 2);
    $u = auth()->user();
    $back = $party->is_supplier && ! $party->is_customer ? ['suppliers', __('الموردين')] : ['customers', __('العملاء')];
    $ledgerAcc = $u->can('accounting') ? \App\Models\LedgerAccount::where('establishment_id', $party->establishment_id)->where('system_key', $back[0] === 'suppliers' ? 'payable' : 'receivable')->first() : null;
    $depositBalance = $party->is_customer ? app(\App\Services\PrepaymentService::class)->available($party) : 0;
    $aging = \App\Services\Aging::forParty($party);
    // عمود الفرع (الذي أصدر المستند) يظهر فقط للمنشأة متعددة الفروع
    $multiBranch = \App\Models\Branch::where('establishment_id', $party->establishment_id)->count() > 1;
    $loySettings = \App\Services\Loyalty::settings($u->establishment);
    $loyTx = $party->is_customer ? \App\Models\LoyaltyTransaction::with('invoice:id,public_id,number')->where('party_id', $party->id)->latest('id')->limit(20)->get() : collect();
    $loyExpiring = $party->is_customer ? \App\Models\LoyaltyTransaction::where('party_id', $party->id)->where('remaining', '>', 0)->whereNotNull('expires_on')->orderBy('expires_on')->first() : null;
    $partyTier = \App\Services\Loyalty::tierFor($party, $u->establishment);
    $showLoyalty = $party->is_customer && ($loySettings['enabled'] || $loyTx->isNotEmpty() || $partyTier);
    // الكاش باك (TAS-3373): تبويب مستقل عن النقاط حين يفعّله المتجر أو للعميل حركات سابقة
    $cbTx = $party->is_customer ? \App\Models\CashbackTransaction::with('invoice:id,public_id,number')->where('party_id', $party->id)->latest('id')->limit(20)->get() : collect();
    $cbExpiring = $cbTx->isNotEmpty() ? \App\Models\CashbackTransaction::where('party_id', $party->id)->where('remaining', '>', 0)->whereNotNull('expires_on')->orderBy('expires_on')->first() : null;
    $showCashback = $party->is_customer && (\App\Services\Cashback::enabled($u->establishment) || $cbTx->isNotEmpty());
    $showPerf = $party->is_supplier && ! empty($perf['orders']);
    $stUrl = $party->statementUrl();
    $stPhone = preg_replace('/^05/', '9665', preg_replace('/\D+/', '', (string) $party->phone));
    // تابات العناوين (للعميل) والفروع (للمورد) — الطرف اللي هو الاثنين يشوف التابين
    $addrTabs = array_filter([
        'addresses' => $party->is_customer ? ['address', __('العناوين'), __('عنوان'), __('عناوين التوصيل — يُختار منها في أمر البيع وعرض السعر'), __('لا توجد عناوين بعد.')] : null,
        'branches' => $party->is_supplier ? ['branch', __('الفروع'), __('فرع'), __('فروع المورد ونقاط التواصل — يُختار منها في أمر الشراء'), __('لا توجد فروع بعد.')] : null,
    ]);
    $editRole = $party->is_customer ? 'customer' : 'supplier';
    $dlgClass = 'm-auto w-full max-w-lg rounded-2xl border border-slate-200 bg-white p-0 text-slate-800 shadow-2xl backdrop:bg-black/50 backdrop:backdrop-blur-sm dark:border-slate-800 dark:bg-slate-900 dark:text-slate-100';
@endphp
<x-layouts.app :title="$party->name" :subtitle="__(\App\Models\Party::KINDS[$party->kind]).' · '.$party->code.($party->legacy_code ? ' · '.__('الرمز السابق').' '.$party->legacy_code : '').' · '.($party->is_customer && $party->is_supplier ? __('عميل ومورد') : ($party->is_supplier ? __('مورد') : __('عميل')))">
    <x-slot:actions>
        <a href="{{ route($back[0]) }}" class="btn btn-ghost">→ {{ $back[1] }}</a>
        @if ($party->is_customer && \App\Support\Addons::on(auth()->user()->establishment, 'messages') && auth()->user()->can('inbox.create'))
            <a href="{{ route('inbox.index', ['party' => $party->public_id]) }}" class="btn btn-ghost" data-party-chat>{{ __('مراسلة') }}</a>
        @endif
        {{-- المشاركة والكشوف في قائمة واحدة حتى لا تلتف الأزرار --}}
        @if ($ledgerAcc || $party->is_customer)
            <x-menu :label="__('مشاركة')">
                @if ($party->is_customer)
                    <div class="menu-sec">{{ __('بطاقة العميل') }}</div>
                    {{-- بطاقة العميل العامة (رمزه ونقاطه، وتُضاف إلى Apple Wallet وGoogle Wallet) --}}
                    <a role="menuitem" class="menu-item" href="{{ route('parties.wallet-card', $party) }}" target="_blank" rel="noopener">{{ __('فتح بطاقة العميل') }}<small>{{ __('تُضاف إلى محفظة الجوال') }}</small></a>
                    @if ($party->phone)<a role="menuitem" class="menu-item" href="{{ route('parties.wallet-card', [$party, 'via' => 'whatsapp']) }}" target="_blank" rel="noopener">{{ __('إرسال البطاقة عبر واتساب') }}</a>@endif
                @endif
                @if ($ledgerAcc)
                    @if ($party->is_customer)<div class="menu-sep"></div>@endif
                    <div class="menu-sec">{{ __('الحساب') }}</div>
                    <a role="menuitem" class="menu-item" href="{{ route('accounting.statement', ['account' => $ledgerAcc->id, 'party' => $party->id, 'from' => now(config('app.display_timezone'))->startOfYear()->toDateString()]) }}">{{ __('كشف الحساب في الدفاتر') }}</a>
                @endif
            </x-menu>
        @endif
        @if ($party->is_customer && $u->can('quote'))<a href="{{ route('quotations.create', ['party' => $party->id]) }}" class="btn btn-ghost">+ {{ __('عرض سعر') }}</a>@endif
        <button type="button" class="btn btn-ghost" onclick='openForm("dlg-{{ $editRole }}", {{ json_encode($party->formValues($editRole)) }}, "{{ route('parties.update', $party) }}")'>{{ __('تعديل البيانات') }}</button>
        @can('manage-cash')<button type="button" class="btn btn-primary" onclick="document.getElementById('dlg-pay').showModal()">{{ __('سند قبض / صرف') }}</button>@endcan
    </x-slot:actions>

    {{-- الملخص: الهوية والأرقام المهمة في سطر واحد --}}
    <div class="mb-4 grid grid-cols-2 gap-3 xl:grid-cols-4">
        <div class="card col-span-2 !p-4 sm:!p-5 xl:col-span-1">
            <div class="text-xs font-medium text-slate-500">{{ __('التواصل') }}</div>
            <div class="mt-2 space-y-1 text-sm">
                <div>@if ($party->phone)<a href="tel:{{ $party->phone }}" dir="ltr" class="font-semibold hover:underline">{{ $party->phone }}</a>@else<span class="text-slate-400">{{ __('بدون جوال') }}</span>@endif</div>
                @if ($party->vat_number)<div class="text-slate-500">{{ __('الرقم الضريبي') }} <span dir="ltr" class="tabular-nums">{{ $party->vat_number }}</span></div>@endif
                @php $mainPm = $party->paymentMethods->first(); @endphp
                @if ($mainPm)<div class="truncate text-slate-500" title="{{ $mainPm->typeLabel() }} {{ $mainPm->line() }}">{{ $mainPm->typeLabel() }}@if ($mainPm->line()): <span dir="ltr" class="tabular-nums">{{ $mainPm->line() }}</span>@endif</div>@endif
                @php $mainAddr = $party->addresses->firstWhere('is_default', true); @endphp
                @if ($mainAddr && $mainAddr->line())<div class="truncate text-slate-500" title="{{ $mainAddr->label }}: {{ $mainAddr->line() }}"><x-na-pin /> {{ $mainAddr->label }}: {{ $mainAddr->line() }}@if ($mainAddr->lat !== null) · <a href="https://www.google.com/maps?q={{ $mainAddr->lat }},{{ $mainAddr->lng }}" target="_blank" rel="noopener" class="font-medium text-slate-700 underline-offset-2 hover:underline dark:text-slate-300">{{ __('الخريطة') }}</a>@endif</div>@endif
                @php $natLine = \App\Support\NationalAddress::line($party->address); $geo = $party->address['lat'] ?? null ? $party->address['lat'].','.$party->address['lng'] : null; @endphp
                @if ($natLine !== '')<div class="truncate text-slate-500" title="{{ __('العنوان الوطني') }}: {{ $natLine }}"><x-na-pin /> {{ __('العنوان الوطني') }}: {{ $natLine }}@if ($geo) · <a href="https://www.google.com/maps?q={{ $geo }}" target="_blank" rel="noopener" class="font-medium text-slate-700 underline-offset-2 hover:underline dark:text-slate-300">{{ __('الخريطة') }}</a>@endif</div>@endif
                @php $cfShown = collect(['customer' => $party->is_customer, 'supplier' => $party->is_supplier])->filter()->keys()->flatMap(fn ($e) => \App\Models\CustomField::shown(\App\Models\CustomField::for($party->establishment_id, $e), $party->custom_fields))->all(); @endphp
                @foreach ($cfShown as $cfLabel => $cfValue)<div class="truncate text-slate-500">{{ $cfLabel }}: <span class="font-medium text-slate-700 dark:text-slate-200">{{ $cfValue }}</span></div>@endforeach
                {{-- بيانات هوية المستأجر المحفوظة من عقود الإيجار (TAS-3005) --}}
                @if ($party->is_customer && \App\Support\Addons::on($party->establishment, 'rental') && ($idVals = \App\Services\RentalIdentity::values($party)))
                    @foreach (\App\Services\RentalIdentity::fields($party->establishment) as $idf)
                        @if (isset($idVals[$idf['key']]))
                            <div class="truncate text-slate-500">{{ \App\Services\RentalIdentity::label($idf, app()->getLocale() === 'en') }}: <span class="font-medium text-slate-700 dark:text-slate-200" @if (in_array($idf['type'], ['number', 'date'], true) || $idf['key'] === 'national_id') dir="ltr" @endif>{{ $idf['key'] === 'id_type' ? __($idVals[$idf['key']]) : $idVals[$idf['key']] }}</span></div>
                        @endif
                    @endforeach
                @endif
            </div>
        </div>
        <div class="card !p-4 sm:!p-5">
            <div class="text-xs font-medium text-slate-500">{{ $party->balance >= 0 ? __('الرصيد — مستحق لنا') : __('الرصيد — مستحق له') }}</div>
            <div @class(['mt-2 text-2xl font-bold tabular-nums sm:text-3xl', 'text-amber-600' => $party->balance > 0, 'text-rose-600' => $party->balance < 0])>{{ $f(abs($party->balance)) }}</div>
            <div class="mt-1 text-xs text-slate-500">{{ __('حد الائتمان') }} {{ (float) $party->credit_limit > 0 ? $f($party->credit_limit) : __('بدون حد') }} · {{ __('السداد') }} {{ $party->payment_terms_days ? __(':days يوم', ['days' => $party->payment_terms_days]) : __('فوري') }}</div>
        </div>
        <div class="card !p-4 sm:!p-5">
            <div class="text-xs font-medium text-slate-500">{{ __('المتأخر عن الاستحقاق') }}</div>
            <div @class(['mt-2 text-2xl font-bold tabular-nums sm:text-3xl', 'text-rose-600' => ($aging['overdue'] ?? 0) > 0])>{{ $f($aging['overdue'] ?? 0) }}</div>
            <div class="mt-1 text-xs text-slate-500">{{ $aging ? __(':count مستند مفتوح', ['count' => count($aging['docs'])]) : __('لا توجد مستندات مفتوحة') }}</div>
        </div>
        <div class="card col-span-2 !p-4 sm:!p-5 xl:col-span-1">
            @if ($party->is_customer)
                <div class="flex items-center justify-between gap-2"><span class="text-xs font-medium text-slate-500">{{ __('رصيد العميل المقدم') }}</span>@if (\App\Support\Addons::on(auth()->user()->establishment, 'deposits') && auth()->user()->canAny(['sell', 'manage-cash']))<a href="{{ route('deposits.index', ['new' => $party->id]) }}" class="text-xs font-medium underline" data-add-balance>+ {{ __('إضافة رصيد مقدم') }}</a>@endif</div>
                <div class="mt-2 text-2xl font-bold tabular-nums sm:text-3xl" data-customer-balance>{{ $f($depositBalance) }}</div>
                <div class="mt-1 text-xs text-slate-500">{{ __('يُخصم منه في نقطة البيع') }} @if ($showLoyalty)· {{ __(':points نقطة ولاء', ['points' => number_format($party->loyalty_points)]) }} @endif @if ($depositBalance > 0)· <a href="{{ route('deposits.index', ['q' => $party->name]) }}" class="underline">{{ __('السندات') }}</a>@endif</div>
            @else
                <div class="text-xs font-medium text-slate-500">{{ __('أداء المورد (12 شهرًا)') }}</div>
                <div class="mt-2 text-2xl font-bold sm:text-3xl">{{ $perf['rating'] ?? '—' }}</div>
                <div class="mt-1 text-xs text-slate-500">{{ __(':count أمر شراء', ['count' => $perf['orders'] ?? 0]) }}{{ ! empty($perf['open']) ? ' · '.__(':count مفتوح', ['count' => $perf['open']]) : '' }}</div>
            @endif
        </div>
    </div>

    <div class="card min-w-0 !pt-2" data-tabs="party">
        <div class="tabs mb-4" role="tablist" aria-label="{{ __('أقسام :name', ['name' => $party->name]) }}">
            <button type="button" role="tab" class="tab" data-tab="moves">{{ __('الحركات') }} <span class="tab-count">{{ count($rows) }}</span></button>
            @if ($aging)<button type="button" role="tab" class="tab" data-tab="aging">{{ __('أعمار الرصيد') }} <span class="tab-count">{{ count($aging['docs']) }}</span></button>@endif
            @if ($quotes->isNotEmpty() || ($party->is_customer && $u->can('quote')))<button type="button" role="tab" class="tab" data-tab="quotes">{{ __('عروض وأوامر البيع') }} @if ($quotes->isNotEmpty())<span class="tab-count">{{ $quotes->count() }}</span>@endif</button>@endif
            @if ($showLoyalty)<button type="button" role="tab" class="tab" data-tab="loyalty">{{ __('نقاط الولاء') }}</button>@endif
            @if ($showCashback)<button type="button" role="tab" class="tab" data-tab="cashback">{{ __('الكاش باك') }}</button>@endif
            @if ($showPerf)<button type="button" role="tab" class="tab" data-tab="perf">{{ __('أداء المورد') }}</button>@endif
            @foreach ($addrTabs as $tabKey => [$aKind, $aTitle])<button type="button" role="tab" class="tab" data-tab="{{ $tabKey }}">{{ $aTitle }} <span class="tab-count">{{ $party->addresses->where('kind', $aKind)->count() }}</span></button>@endforeach
            @if ($tailoring)<button type="button" role="tab" class="tab" data-tab="measurements">{{ __('المقاسات') }} <span class="tab-count">{{ $measurements->count() }}</span></button>@endif
            <button type="button" role="tab" class="tab" data-tab="payment-methods">{{ __('طرق الدفع') }} <span class="tab-count">{{ $party->paymentMethods->count() }}</span></button>
            <button type="button" role="tab" class="tab" data-tab="share">{{ __('رابط الكشف') }}</button>
        </div>

        <section data-panel="moves" role="tabpanel" class="overflow-x-auto">
            <div class="mb-3 flex items-center justify-between gap-2"><div class="text-sm text-slate-500">{{ __('كل الفواتير والسندات والمرتجعات بالرصيد التراكمي') }}</div><button type="button" class="btn btn-ghost !px-3 !py-1 text-xs" onclick="print()">{{ __('طباعة الكشف') }}</button></div>
            <table class="table">
                <thead><tr><th>{{ __('التاريخ') }}</th><th>{{ __('المستند') }}</th>@if ($multiBranch)<th>{{ __('الفرع') }}</th>@endif<th>{{ __('البيان') }}</th><th class="text-end">{{ __('مدين') }}</th><th class="text-end">{{ __('دائن') }}</th><th class="text-end">{{ __('الرصيد') }}</th></tr></thead>
                <tbody>
                @forelse ($rows as $r)
                    <tr>
                        <td class="whitespace-nowrap tabular-nums text-slate-500">{{ $r['date']->format('Y-m-d H:i') }}</td>
                        <td dir="ltr" class="whitespace-nowrap text-start">@if ($r['url'])<a class="hover:underline" href="{{ $r['url'] }}">{{ $r['doc'] }}</a>@else{{ $r['doc'] }}@endif</td>
                        @if ($multiBranch)<td class="whitespace-nowrap text-slate-500">{{ $r['branch'] ?? '' }}</td>@endif
                        <td>{{ $r['desc'] }}</td>
                        <td class="text-end tabular-nums">{{ $r['debit'] ? $f($r['debit']) : '' }}</td>
                        <td class="text-end tabular-nums">{{ $r['credit'] ? $f($r['credit']) : '' }}</td>
                        <td class="text-end font-semibold tabular-nums">{{ $f($r['balance']) }}</td>
                    </tr>
                @empty
                    <x-empty-row :cols="$multiBranch ? 7 : 6">{{ __('لا توجد حركات.') }}</x-empty-row>
                @endforelse
                </tbody>
            </table>
        </section>

        @if ($aging)
            <section data-panel="aging" role="tabpanel" hidden>
                <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
                    <div><div class="font-semibold">{{ __('أعمار الرصيد') }}</div><div class="text-xs text-slate-500">{{ __('مدة السداد:') }} {{ $party->payment_terms_days ? __(':days يوم', ['days' => $party->payment_terms_days]) : __('فوري (يستحق يوم الفاتورة)') }} · {{ __('يُسدَّد الأقدم أولًا') }}</div></div>
                    <div class="flex flex-wrap items-center gap-2 whitespace-nowrap">
                        @if ($aging['overdue'] > 0)<span class="badge">{{ __('متأخر') }} {{ $f($aging['overdue']) }}</span>@endif
                        @if ($remind = \App\Services\Aging::reminderUrl($party, $aging, $party->establishment->displayBrand()))<a href="{{ $remind }}" target="_blank" rel="noopener" class="btn btn-ghost">{{ __('تذكير بالسداد') }}</a>@endif
                        @can('reports')<a href="{{ route('reports.show', ['receivables-aging', 'party_type' => $aging['side']]) }}" class="btn btn-ghost">{{ __('تقرير الأعمار') }}</a>@endcan
                    </div>
                </div>
                <div class="grid grid-cols-2 gap-3 sm:grid-cols-6">
                    @foreach (\App\Services\Aging::BUCKETS as $k => $label)
                        <div class="rounded-xl border border-slate-200 p-3 dark:border-slate-700"><div class="text-xs text-slate-500">{{ __($label) }}</div><div @class(['text-lg font-bold tabular-nums', 'text-amber-600' => $k !== 'current' && $aging['buckets'][$k] > 0 && $k !== 'over', 'text-rose-600' => $k === 'over' && $aging['buckets'][$k] > 0])>{{ $f($aging['buckets'][$k]) }}</div></div>
                    @endforeach
                    <div class="rounded-xl border border-slate-200 p-3 dark:border-slate-700"><div class="text-xs text-slate-500">{{ __('غير مرتبط بفاتورة') }}</div><div class="text-lg font-bold tabular-nums">{{ $f($aging['unlinked']) }}</div></div>
                </div>
                @if ($aging['docs'])
                    <div class="mt-4 overflow-x-auto">
                        <table class="table text-sm">
                            <thead><tr><th>{{ __('المستند') }}</th>@if ($multiBranch)<th>{{ __('الفرع') }}</th>@endif<th>{{ __('التاريخ') }}</th><th>{{ __('الاستحقاق') }}</th><th class="text-end">{{ __('القائم منه') }}</th><th>{{ __('الحالة') }}</th></tr></thead>
                            <tbody>
                                @foreach ($aging['docs'] as $d)
                                    <tr>
                                        <td dir="ltr" class="text-start font-medium">@if ($d['type'] === 'invoice')<a href="{{ route('invoices.show', $d['public_id']) }}" class="hover:underline">{{ $d['number'] }}</a>@else{{ $d['number'] }}@endif</td>
                                        @if ($multiBranch)<td class="whitespace-nowrap text-slate-500">{{ $d['branch'] }}</td>@endif
                                        <td class="tabular-nums text-slate-500">{{ $d['date'] }}</td>
                                        <td class="tabular-nums">{{ $d['due'] }}</td>
                                        <td class="text-end tabular-nums">{{ $f($d['open']) }}</td>
                                        <td>@if ($d['days'] > 0)<span @class(['badge', '!text-rose-600' => $d['days'] > 90])>{{ __('متأخر :days يوم', ['days' => $d['days']]) }}</span>@elseif ($d['days'] === 0)<span class="badge">{{ __('يستحق اليوم') }}</span>@else<span class="text-slate-500">{{ __('يستحق بعد :days يوم', ['days' => -$d['days']]) }}</span>@endif</td>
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
                    <thead><tr><th>{{ __('الرقم') }}</th><th>{{ __('التاريخ') }}</th><th class="text-end">{{ __('الإجمالي') }}</th><th>{{ __('الحالة') }}</th></tr></thead>
                    <tbody>
                    @forelse ($quotes as $q)
                        @php $st = $q->displayStatus(); @endphp
                        <tr>
                            <td dir="ltr" class="whitespace-nowrap text-start"><a href="{{ route('quotations.show', $q) }}" class="font-medium hover:underline">{{ $q->displayNumber() }}</a>@if ($q->order_number)<div class="text-xs text-slate-500">{{ $q->number }}</div>@endif</td>
                            <td class="whitespace-nowrap tabular-nums text-slate-500">{{ $q->issued_on->format('Y-m-d') }}</td>
                            <td class="text-end font-semibold tabular-nums">{{ $f($q->total) }}</td>
                            <td class="whitespace-nowrap"><span class="{{ \App\Models\Quotation::TONES[$st] }}">{{ __(\App\Models\Quotation::STATUSES[$st]) }}</span></td>
                        </tr>
                    @empty
                        <x-empty-row cols="4">{{ __('لا توجد عروض أسعار لهذا العميل.') }} <a href="{{ route('quotations.create', ['party' => $party->id]) }}" class="underline">{{ __('أنشئ عرض سعر') }}</a>.</x-empty-row>
                    @endforelse
                    </tbody>
                </table>
            </section>
        @endif

        @if ($showLoyalty)
            <section data-panel="loyalty" role="tabpanel" hidden>
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <div class="flex flex-wrap items-end gap-6">
                        <div><div class="text-sm text-slate-500">{{ __('نقاط الولاء') }}</div><div @class(['text-2xl font-bold tabular-nums', 'text-rose-600' => $party->loyalty_points < 0])><bdi dir="ltr">{{ number_format($party->loyalty_points) }}</bdi></div></div>
                        <div><div class="text-sm text-slate-500">{{ __('قيمتها') }}</div><div class="text-lg font-semibold tabular-nums">{{ $f(max(0, $party->loyalty_points) * $loySettings['point_value']) }}</div></div>
                        @if ($partyTier)<div><div class="text-sm text-slate-500">{{ __('المستوى') }}</div><div class="text-lg font-semibold">★ {{ $partyTier['name'] }}</div>
                            <div class="text-xs text-slate-500">@if ($partyTier['discount'] > 0){{ __('خصم :x%', ['x' => (float) $partyTier['discount']]) }}@endif @if ($partyTier['multiplier'] > 1)· {{ __('النقاط × :x', ['x' => (float) $partyTier['multiplier']]) }}@endif</div></div>@endif
                        @if ($loyExpiring)<div><div class="text-sm text-slate-500">{{ __('أقرب انتهاء') }}</div><div class="text-sm"><span class="tabular-nums">{{ number_format($loyExpiring->remaining) }}</span> {{ __('نقطة في') }} <span dir="ltr" class="tabular-nums">{{ substr((string) $loyExpiring->expires_on, 0, 10) }}</span></div></div>@endif
                    </div>
                    @can('settings')<button type="button" class="btn btn-ghost" onclick='openForm("dlg-points", {direction: "add"})'>{{ __('تعديل النقاط') }}</button>@endcan
                </div>
                {{-- بطاقة الولاء: تُنشأ لكل عميل مع تفعيل البرنامج، وتُفتح أو تُرسل ليضيفها إلى محفظة جواله --}}
                @if ($memberPass = \App\Models\WalletPass::where('party_id', $party->id)->first())
                    <div class="mt-4 flex flex-wrap items-center gap-4 rounded-2xl border border-slate-200 p-3 dark:border-slate-800" data-member-card>
                        <div class="flex h-24 w-40 shrink-0 flex-col justify-between rounded-xl bg-slate-950 p-2.5 text-white ring-1 ring-white/10">
                            <div class="line-clamp-2 text-[11px] font-bold leading-snug">{{ $party->establishment->brand_name ?: $party->establishment->name }}</div>
                            <div><div class="text-[9px] opacity-60">{{ __('بطاقة العميل') }}</div><div class="font-mono text-xs tracking-wider" dir="ltr" style="text-align:start">{{ $party->code }}</div></div>
                        </div>
                        <div class="min-w-0 flex-1">
                            <div class="font-semibold">{{ __('بطاقة الولاء') }}</div>
                            <p class="text-xs text-slate-500">{{ __('يعرضها العميل عند الدفع، وتتحدث نقاطها تلقائيًا في محفظة جواله.') }}</p>
                        </div>
                        <div class="flex flex-wrap gap-2">
                            <a href="{{ route('parties.wallet-card', $party) }}" target="_blank" rel="noopener" class="btn btn-ghost !py-1.5 text-sm">{{ __('فتح البطاقة') }}</a>
                            @if ($party->phone)<a href="{{ route('parties.wallet-card', [$party, 'via' => 'whatsapp']) }}" target="_blank" rel="noopener" class="btn btn-primary !py-1.5 text-sm">{{ __('إرسال عبر واتساب') }}</a>@endif
                        </div>
                    </div>
                @endif
                @foreach (\App\Services\CustomerGoals::progressAll($party) as $goalP)
                    <div class="mt-4 rounded-xl border border-slate-200 p-3 dark:border-slate-700">
                        <div class="mb-1.5 flex flex-wrap items-center justify-between gap-2 text-sm">
                            <span class="font-semibold">{{ $goalP['metric'] === 'spend' ? '🎯' : '🎟' }} {{ $goalP['name'] ?: ($goalP['metric'] === 'spend' ? __('هدف الشراء') : __('بطاقة الأختام')) }} <span class="font-normal text-slate-500">({{ $goalP['period_label'] }} · {{ __('المكافأة: :r', ['r' => $goalP['reward']]) }})</span></span>
                            @unless ($goalP['period'] === 'invoice')<span class="tabular-nums text-slate-500">{{ $goalP['metric'] === 'spend' ? number_format($goalP['into'], 2).' / '.number_format($goalP['goal'], 2) : (float) $goalP['into'].' / '.(float) $goalP['goal'].' '.$goalP['unit'] }}</span>@endunless
                        </div>
                        @if ($goalP['period'] === 'invoice')
                            <div class="text-xs text-slate-500">{{ $goalP['metric'] === 'items' ? __('كل فاتورة فيها :x أو أكثر تُكافأ مرة.', ['x' => (float) $goalP['goal'].' '.$goalP['unit']]) : __('كل فاتورة بقيمة :x ر.س أو أكثر تُكافأ مرة.', ['x' => number_format($goalP['goal'], 2)]) }}</div>
                        @elseif ($goalP['stamps'])
                            {{-- بطاقة الأختام: دائرة لكل ختم، والمملوءة ما جمعه العميل في البطاقة الحالية --}}
                            <div class="flex flex-wrap gap-1.5" role="img" aria-label="{{ __(':n من :of', ['n' => (int) $goalP['into'], 'of' => $goalP['stamps']]) }}">
                                @for ($i = 1; $i <= $goalP['stamps']; $i++)
                                    <span @class(['grid size-7 place-items-center rounded-full border text-xs', 'border-brand-600 bg-brand-600 text-on-brand' => $i <= $goalP['into'], 'border-dashed border-slate-300 text-slate-400 dark:border-slate-600' => $i > $goalP['into']])>{{ $i <= $goalP['into'] ? '✓' : $i }}</span>
                                @endfor
                                <span class="grid size-7 place-items-center rounded-full border border-dashed border-slate-300 text-sm dark:border-slate-600" title="{{ $goalP['reward'] }}">🎁</span>
                            </div>
                            <div class="mt-1.5 text-xs text-slate-500">{{ __('باقي :x على المكافأة', ['x' => (float) $goalP['remaining'].' '.$goalP['unit']]) }}@if ($goalP['rewarded']) · {{ __('اكتملت :n بطاقة', ['n' => $goalP['rewarded']]) }}@endif @if (! empty($goalP['today']['counted'])) · {{ __('زيارة اليوم محسوبة') }}@endif</div>
                        @else
                            <div class="h-2 overflow-hidden rounded-full bg-slate-100 dark:bg-slate-800"><div class="h-full rounded-full bg-brand-600" style="width: {{ $goalP['pct'] }}%"></div></div>
                            <div class="mt-1.5 text-xs text-slate-500">{{ $goalP['metric'] === 'spend' ? __('باقي :x ر.س على المكافأة التالية', ['x' => number_format($goalP['remaining'], 2)]) : __('باقي :x على المكافأة', ['x' => (float) $goalP['remaining'].' '.$goalP['unit']]) }}@if ($goalP['rewarded']) · {{ __('حصل على :n مكافأة في هذه الفترة', ['n' => $goalP['rewarded']]) }}@endif</div>
                        @endif
                    </div>
                @endforeach
                {{-- مكافآت «صنف مجاني» لم تُستبدل بعد (TAS-3407) --}}
                @if ($freeItems = \App\Services\CustomerGoals::pendingItems($party))
                    <div class="mt-4 rounded-xl border border-slate-200 p-3 text-sm dark:border-slate-700"><span class="font-semibold">🎁 {{ __('مكافآت بانتظار الاستبدال') }}:</span> {{ collect($freeItems)->pluck('label')->join('، ') }}</div>
                @endif
                @if ($loyTx->isNotEmpty())
                    <div class="mt-3 overflow-x-auto">
                        <table class="table min-w-[36rem]">
                            <thead><tr><th>{{ __('التاريخ') }}</th><th>{{ __('الحركة') }}</th><th>{{ __('المستند') }}</th><th class="text-end">{{ __('النقاط') }}</th><th class="text-end">{{ __('الرصيد') }}</th></tr></thead>
                            <tbody>
                            @foreach ($loyTx as $t)
                                <tr>
                                    <td class="whitespace-nowrap tabular-nums text-slate-500">{{ $t->created_at->timezone(config('app.display_timezone'))->format('Y-m-d H:i') }}</td>
                                    <td>{{ $t->label() }}@if ($t->note)<span class="text-xs text-slate-500"> — {{ $t->note }}</span>@endif @if ($t->points > 0 && $t->expires_on)<div class="text-xs text-slate-500">{{ __('تنتهي') }} <span dir="ltr">{{ substr((string) $t->expires_on, 0, 10) }}</span>@if ($t->remaining < $t->points) · {{ __('المتبقي') }} {{ number_format($t->remaining) }}@endif</div>@endif</td>
                                    <td dir="ltr" class="whitespace-nowrap text-start">@if ($t->invoice)<a href="{{ route('invoices.show', $t->invoice) }}" class="hover:underline">{{ $t->invoice->number }}</a>@else<span class="text-slate-400">—</span>@endif</td>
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

        @if ($showCashback)
            <section data-panel="cashback" role="tabpanel" hidden>
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <div class="flex flex-wrap items-end gap-6">
                        <div><div class="text-sm text-slate-500">{{ __('رصيد الكاش باك') }}</div><div @class(['text-2xl font-bold tabular-nums', 'text-rose-600' => $party->cashback_balance < 0])>{{ $f($party->cashback_balance) }}</div></div>
                        @if ($cbExpiring)<div><div class="text-sm text-slate-500">{{ __('أقرب انتهاء') }}</div><div class="text-sm"><span class="tabular-nums">{{ $f($cbExpiring->remaining) }}</span> {{ __('في') }} <span dir="ltr" class="tabular-nums">{{ substr((string) $cbExpiring->expires_on, 0, 10) }}</span></div></div>@endif
                    </div>
                    @can('settings')<button type="button" class="btn btn-ghost" onclick='openForm("dlg-cashback", {direction: "add"})'>{{ __('تعديل الكاش باك') }}</button>@endcan
                </div>
                @if ($cbTx->isNotEmpty())
                    <div class="mt-3 overflow-x-auto">
                        <table class="table min-w-[36rem]">
                            <thead><tr><th>{{ __('التاريخ') }}</th><th>{{ __('الحركة') }}</th><th>{{ __('المستند') }}</th><th class="text-end">{{ __('المبلغ') }}</th><th class="text-end">{{ __('الرصيد') }}</th></tr></thead>
                            <tbody>
                            @foreach ($cbTx as $t)
                                <tr>
                                    <td class="whitespace-nowrap tabular-nums text-slate-500">{{ $t->created_at->timezone(config('app.display_timezone'))->format('Y-m-d H:i') }}</td>
                                    <td>{{ $t->label() }}@if ($t->note)<span class="text-xs text-slate-500"> — {{ $t->note }}</span>@endif @if ($t->amount > 0 && $t->expires_on)<div class="text-xs text-slate-500">{{ __('ينتهي') }} <span dir="ltr">{{ substr((string) $t->expires_on, 0, 10) }}</span>@if ($t->remaining < $t->amount) · {{ __('المتبقي') }} {{ number_format((float) $t->remaining, 2) }}@endif</div>@endif</td>
                                    <td dir="ltr" class="whitespace-nowrap text-start">@if ($t->invoice)<a href="{{ route('invoices.show', $t->invoice) }}" class="hover:underline">{{ $t->invoice->number }}</a>@else<span class="text-slate-400">—</span>@endif</td>
                                    <td @class(['text-end font-semibold tabular-nums', 'text-emerald-600 dark:text-emerald-400' => $t->amount > 0, 'text-rose-600 dark:text-rose-400' => $t->amount < 0])><bdi dir="ltr">{{ ($t->amount > 0 ? '+' : '').number_format((float) $t->amount, 2) }}</bdi></td>
                                    <td class="text-end tabular-nums"><bdi dir="ltr">{{ number_format((float) $t->balance_after, 2) }}</bdi></td>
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
                    <div><div class="font-semibold">{{ __('أداء المورد') }}</div><div class="text-xs text-slate-500">{{ __('آخر 12 شهرًا') }} · {{ __(':count أمر شراء', ['count' => $perf['orders']]) }}{{ $perf['open'] ? ' · '.__(':count مفتوح', ['count' => $perf['open']]) : '' }}</div></div>
                    <div class="flex items-center gap-2">
                        <span class="badge">{{ $perf['rating'] }}</span>
                        @can('reports')<a href="{{ route('reports.show', ['supplier-performance', 'supplier' => $party->id, 'from' => $perf['range']->from->toDateString(), 'to' => $perf['range']->to->toDateString()]) }}" class="btn btn-ghost">{{ __('التقرير') }}</a>@endcan
                        <a href="{{ route('purchase-orders.index', ['tab' => 'all', 'supplier' => $party->id]) }}" class="btn btn-ghost">{{ __('أوامر الشراء') }}</a>
                    </div>
                </div>
                <div class="grid grid-cols-2 gap-4 sm:grid-cols-5">
                    <div><div class="text-sm text-slate-500">{{ __('الالتزام بالموعد') }}</div><div @class(['text-xl font-bold tabular-nums', 'text-amber-600' => ($perf['on_time_rate'] ?? 100) < 80])><bdi dir="ltr">{{ $pct($perf['on_time_rate']) }}</bdi></div><div class="text-xs text-slate-500">{{ __(':count متأخر', ['count' => $perf['late']]) }}</div></div>
                    <div><div class="text-sm text-slate-500">{{ __('نسبة التوريد') }}</div><div @class(['text-xl font-bold tabular-nums', 'text-amber-600' => ($perf['fill_rate'] ?? 100) < 90])><bdi dir="ltr">{{ $pct($perf['fill_rate']) }}</bdi></div><div class="text-xs text-slate-500">{{ __(':received من :ordered', ['received' => $f($perf['received']), 'ordered' => $f($perf['ordered'])]) }}</div></div>
                    <div><div class="text-sm text-slate-500">{{ __('مدة التوريد') }}</div><div class="text-xl font-bold tabular-nums">{{ $perf['lead_days'] }} <span class="text-sm font-normal text-slate-500">{{ __('يوم') }}</span></div></div>
                    <div><div class="text-sm text-slate-500">{{ __('فرق السعر عن الأوامر') }}</div><div @class(['text-xl font-bold tabular-nums', 'text-rose-600' => $perf['price_diff'] > 0.004, 'text-emerald-600' => $perf['price_diff'] < -0.004])><bdi dir="ltr">{{ $f($perf['price_diff']) }}</bdi></div><div class="text-xs text-slate-500"><bdi dir="ltr">{{ $pct($perf['price_diff_pct']) }}</bdi></div></div>
                    <div><div class="text-sm text-slate-500">{{ __('المرتجعات') }}</div><div class="text-xl font-bold tabular-nums"><bdi dir="ltr">{{ $pct($perf['return_rate']) }}</bdi></div></div>
                </div>
            </section>
        @endif

        @foreach ($addrTabs as $tabKey => [$aKind, $aTitle, $aOne, $aHint, $aEmpty])
            @php $list = $party->addresses->where('kind', $aKind); @endphp
            <section data-panel="{{ $tabKey }}" role="tabpanel" hidden>
                <div class="mb-3 flex items-center justify-between gap-2">
                    <div class="text-sm text-slate-500">{{ $aHint }}</div>
                    <button type="button" class="btn btn-primary shrink-0 whitespace-nowrap !px-3 !py-1.5 text-sm" onclick='openForm("dlg-{{ $aKind }}")'>+ {{ $aOne }}</button>
                </div>
                @if ($list->isEmpty())
                    <div class="rounded-xl border border-dashed border-slate-300 py-8 text-center text-sm text-slate-500 dark:border-slate-700">{{ $aEmpty }}</div>
                @else
                    <div class="grid gap-3 md:grid-cols-2 xl:grid-cols-3">
                        @foreach ($list as $a)
                            <div @class(['flex flex-col rounded-xl border p-4', 'border-slate-900 dark:border-white' => $a->is_default, 'border-slate-200 dark:border-slate-800' => ! $a->is_default])>
                                <div class="flex items-center gap-2">
                                    <div class="min-w-0 flex-1 truncate font-semibold">{{ $a->label }}</div>
                                    @if ($a->is_default)<span class="badge">{{ __('الافتراضي') }}</span>@endif
                                </div>
                                <div class="mt-1 text-sm text-slate-600 dark:text-slate-300"><x-na-pin /> {{ $a->line() ?: __('بدون تفاصيل عنوان') }}@if ($a->lat !== null) · <a href="https://www.google.com/maps?q={{ $a->lat }},{{ $a->lng }}" target="_blank" rel="noopener" class="font-medium text-slate-700 underline-offset-2 hover:underline dark:text-slate-200"><x-pin /> {{ __('الخريطة') }}</a>@endif</div>
                                @if ($a->contact_name || $a->phone)
                                    <div class="mt-1 text-xs text-slate-500">{{ $a->contact_name }}{{ $a->contact_name && $a->phone ? ' · ' : '' }}@if ($a->phone)<a href="tel:{{ $a->phone }}" dir="ltr" class="tabular-nums hover:underline">{{ $a->phone }}</a>@endif</div>
                                @endif
                                <div class="mt-3 flex flex-wrap items-center gap-3 border-t border-slate-100 pt-2 text-sm dark:border-slate-800">
                                    <button type="button" class="text-slate-500 hover:text-slate-900 dark:hover:text-white" onclick='openForm("dlg-{{ $aKind }}", {{ json_encode($a->only(\App\Models\PartyAddress::FIELDS) + ['is_default' => $a->is_default]) }}, "{{ route('parties.addresses.update', [$party, $a]) }}")'>{{ __('تعديل') }}</button>
                                    @unless ($a->is_default)
                                        <form method="POST" action="{{ route('parties.addresses.update', [$party, $a]) }}">@csrf @method('PUT')
                                            @foreach ($a->only(\App\Models\PartyAddress::FIELDS) as $k => $v)<input type="hidden" name="{{ $k }}" value="{{ $v }}">@endforeach
                                            <input type="hidden" name="is_default" value="1"><button class="text-slate-500 hover:text-slate-900 dark:hover:text-white">{{ __('اجعله الافتراضي') }}</button>
                                        </form>
                                    @endunless
                                    <form method="POST" action="{{ route('parties.addresses.destroy', [$party, $a]) }}" class="ms-auto" onsubmit="return confirm(@js(__('حذف «:label»؟', ['label' => $a->label])))">@csrf @method('DELETE')<button class="text-rose-600 hover:underline">{{ __('حذف') }}</button></form>
                                </div>
                            </div>
                        @endforeach
                    </div>
                @endif
            </section>
        @endforeach

        <section data-panel="payment-methods" role="tabpanel" hidden>
            <div class="mb-3 flex items-center justify-between gap-2">
                <div class="text-sm text-slate-500">{{ $party->is_supplier && ! $party->is_customer ? __('كيف ندفع للمورد: حساباته البنكية ومحافظه وغيرها — الافتراضية تظهر في ملخصه') : __('كيف يدفع العميل أو نرد له المبالغ: حساباته البنكية ومحافظه وغيرها') }}</div>
                <button type="button" class="btn btn-primary shrink-0 whitespace-nowrap !px-3 !py-1.5 text-sm" onclick='openForm("dlg-pm")'>+ {{ __('طريقة دفع') }}</button>
            </div>
            @if ($party->paymentMethods->isEmpty())
                <div class="rounded-xl border border-dashed border-slate-300 py-8 text-center text-sm text-slate-500 dark:border-slate-700">{{ __('لا توجد طرق دفع بعد.') }}</div>
            @else
                <div class="grid gap-3 md:grid-cols-2 xl:grid-cols-3">
                    @foreach ($party->paymentMethods as $pm)
                        <div @class(['flex flex-col rounded-xl border p-4', 'border-slate-900 dark:border-white' => $pm->is_default, 'border-slate-200 dark:border-slate-800' => ! $pm->is_default])>
                            <div class="flex items-center gap-2">
                                <div class="min-w-0 flex-1 truncate font-semibold">{{ $pm->typeLabel() }}@if ($pm->type === 'bank' && ($pm->iban || $pm->provider)) · <x-bank :iban="$pm->iban" :name="$pm->provider" size="sm" class="font-normal" />@elseif ($pm->provider) · {{ $pm->provider }}@endif</div>
                                @if ($pm->is_default)<span class="badge">{{ __('الافتراضية') }}</span>@endif
                            </div>
                            @if ($pm->iban)<div class="mt-1 text-sm tabular-nums" dir="ltr">{{ trim(chunk_split($pm->iban, 4, ' ')) }}</div>@endif
                            @if ($pm->account_number)<div class="mt-1 text-xs text-slate-500">{{ $pm->type === 'wallet' ? __('رقم المحفظة') : __('رقم الحساب') }} <span dir="ltr" class="tabular-nums">{{ $pm->account_number }}</span></div>@endif
                            @if ($pm->account_name)<div class="mt-1 text-xs text-slate-500">{{ $pm->type === 'cheque' ? __('يُكتب الشيك باسم') : __('صاحب الحساب') }}: {{ $pm->account_name }}</div>@endif
                            @if ($pm->notes)<div class="mt-1 text-xs text-slate-500">{{ $pm->notes }}</div>@endif
                            <div class="mt-3 flex flex-wrap items-center gap-3 border-t border-slate-100 pt-2 text-sm dark:border-slate-800">
                                <button type="button" class="text-slate-500 hover:text-slate-900 dark:hover:text-white" onclick='openForm("dlg-pm", {{ json_encode($pm->only(\App\Models\PartyPaymentMethod::FIELDS) + ['is_default' => $pm->is_default]) }}, "{{ route('parties.payment-methods.update', [$party, $pm]) }}")'>{{ __('تعديل') }}</button>
                                @if ($pm->iban)<button type="button" class="text-slate-500 hover:text-slate-900 dark:hover:text-white" onclick="navigator.clipboard?.writeText(@js($pm->iban)).then(() => this.textContent = __('تم النسخ ✓'))">{{ __('نسخ الآيبان') }}</button>@endif
                                @unless ($pm->is_default)
                                    <form method="POST" action="{{ route('parties.payment-methods.update', [$party, $pm]) }}">@csrf @method('PUT')
                                        @foreach ($pm->only(\App\Models\PartyPaymentMethod::FIELDS) as $k => $v)<input type="hidden" name="{{ $k }}" value="{{ $v }}">@endforeach
                                        <input type="hidden" name="is_default" value="1"><button class="text-slate-500 hover:text-slate-900 dark:hover:text-white">{{ __('اجعلها الافتراضية') }}</button>
                                    </form>
                                @endunless
                                <form method="POST" action="{{ route('parties.payment-methods.destroy', [$party, $pm]) }}" class="ms-auto" onsubmit="return confirm(@js(__('حذف طريقة الدفع «:type»؟', ['type' => $pm->typeLabel()])))">@csrf @method('DELETE')<button class="text-rose-600 hover:underline">{{ __('حذف') }}</button></form>
                            </div>
                        </div>
                    @endforeach
                </div>
            @endif
        </section>

        @if ($tailoring)
            @include('parties._measurements')
        @endif

        <section data-panel="share" role="tabpanel" hidden class="flex flex-wrap items-center justify-between gap-3">
            <div class="min-w-0">
                <div class="font-semibold">{{ __('رابط كشف الحساب') }}</div>
                @if ($stUrl)
                    <div class="mt-1 flex gap-2"><input id="st-link" class="input !py-1.5 text-xs sm:w-96" dir="ltr" readonly value="{{ $stUrl }}"><button type="button" class="btn btn-ghost !px-3 text-sm" onclick="navigator.clipboard?.writeText(document.getElementById('st-link').value).then(() => this.textContent = __('تم النسخ ✓'))">{{ __('نسخ') }}</button></div>
                    <div class="mt-1 text-xs text-slate-500">{{ $party->is_supplier && ! $party->is_customer ? __('يفتحه المورد بدون دخول: الرصيد والفواتير المفتوحة والحركات، مع طباعة وPDF.') : __('يفتحه العميل بدون دخول: الرصيد والفواتير المفتوحة والحركات، مع طباعة وPDF.') }}</div>
                @else
                    <div class="text-xs text-slate-500">{{ $party->is_supplier && ! $party->is_customer ? __('رابط آمن يرسل للمورد يعرض رصيده المحدّث دائمًا وفواتيره المفتوحة وحركاته، مع طباعة وPDF.') : __('رابط آمن يرسل للعميل يعرض رصيده المحدّث دائمًا وفواتيره المفتوحة وحركاته، مع طباعة وPDF.') }}</div>
                @endif
            </div>
            <div class="flex flex-wrap items-center gap-2">
                @if ($stUrl)
                    @if ($stPhone)<a href="https://wa.me/{{ $stPhone }}?text={{ rawurlencode(__('السلام عليكم :name، كشف حسابكم لدى :store (الرصيد الحالي :balance ر.س): :url', ['name' => $party->name, 'store' => $party->establishment->displayBrand(), 'balance' => number_format(abs((float) $party->balance), 2), 'url' => $stUrl])) }}" target="_blank" rel="noopener" class="btn btn-ghost">{{ __('إرسال واتساب') }}</a>@endif
                    <a href="{{ $stUrl }}" target="_blank" rel="noopener" class="btn btn-ghost">{{ __('معاينة') }}</a>
                    <form method="POST" action="{{ route('parties.statement-link', $party) }}" onsubmit="return confirm(@js(__('الرابط الحالي سيتوقف عن العمل. متابعة؟')))">@csrf<button class="btn btn-ghost">{{ __('رابط جديد') }}</button></form>
                    <form method="POST" action="{{ route('parties.statement-link.revoke', $party) }}" onsubmit="return confirm(@js(__('إيقاف رابط الكشف؟')))">@csrf @method('DELETE')<button class="btn btn-ghost">{{ __('إيقاف الرابط') }}</button></form>
                @else
                    <form method="POST" action="{{ route('parties.statement-link', $party) }}">@csrf<button class="btn btn-primary">{{ __('إنشاء رابط الكشف') }}</button></form>
                @endif
                @include('partials.mail-send', ['doc' => $party, 'action' => route('parties.email', $party), 'btnClass' => 'btn btn-ghost'])
                @if (\App\Models\MailMessage::where('party_id', $party->id)->exists())<a href="{{ route('mail.index', ['tab' => 'all', 'party' => $party->public_id]) }}" class="btn btn-ghost">{{ __('المراسلات بالبريد') }}</a>@endif
            </div>
        </section>
    </div>

    @include($editRole === 'customer' ? 'partials.customer-dialog' : 'partials.supplier-dialog')
    @foreach ($addrTabs as [$aKind, $aTitle, $aOne])
        <x-form-dialog :id="'dlg-'.$aKind" :label="$aOne" :action="route('parties.addresses.store', $party)" wide>
            <input type="hidden" name="kind" value="{{ $aKind }}">
            <div class="sm:col-span-2"><label class="label" for="ad-{{ $aKind }}-label">{{ $aKind === 'branch' ? __('اسم الفرع') : __('التسمية') }}</label><input id="ad-{{ $aKind }}-label" name="label" class="input" required maxlength="100" placeholder="{{ $aKind === 'branch' ? __('فرع جدة، المستودع الرئيسي…') : __('المنزل، العمل، المستودع…') }}"></div>
            @include('partials.geo-address', ['id' => 'ad-'.$aKind, 'prefix' => ''])
            <div><label class="label" for="ad-{{ $aKind }}-contact">{{ $aKind === 'branch' ? __('مسؤول التواصل') : __('اسم المستلم') }}</label><input id="ad-{{ $aKind }}-contact" name="contact_name" class="input"></div>
            <div><label class="label" for="ad-{{ $aKind }}-phone">{{ __('الجوال') }}</label><input id="ad-{{ $aKind }}-phone" name="phone" class="input" dir="ltr" inputmode="tel" placeholder="05xxxxxxxx"></div>
            <div class="sm:col-span-2"><label class="label" for="ad-{{ $aKind }}-details">{{ __('وصف أو رابط الموقع') }}</label><input id="ad-{{ $aKind }}-details" name="details" class="input" maxlength="255" placeholder="{{ __('بجوار…، أو رابط خرائط Google') }}"></div>
            <label class="fd-check sm:col-span-2"><input type="hidden" name="is_default" value="0"><input type="checkbox" name="is_default" value="1"><span><span class="block font-medium">{{ $aKind === 'branch' ? __('الفرع الافتراضي') : __('العنوان الافتراضي') }}</span><span class="text-xs text-slate-500">{{ $aKind === 'branch' ? __('يُختار تلقائيًا في أوامر الشراء') : __('يُختار تلقائيًا في أوامر البيع') }}</span></span></label>
        </x-form-dialog>
    @endforeach

    {{-- طريقة الدفع: الحقول حسب النوع — البنك (الآيبان إلزامي، واسم البنك يُعرف من الآيبان)، والمحفظة (المزود والرقم)، والشيك (المستفيد) --}}
    <x-form-dialog id="dlg-pm" :label="__('طريقة دفع')" :action="route('parties.payment-methods.store', $party)">
        <div class="sm:col-span-2"><label class="label" for="pm-type">{{ __('النوع') }}</label><select required id="pm-type" name="type" class="input">@foreach (\App\Models\PartyPaymentMethod::TYPES as $k => $l)<option value="{{ $k }}">{{ __($l) }}</option>@endforeach</select></div>
        <div class="hidden sm:col-span-2 [form:has(select[name=type]_option[value=bank]:checked)_&]:block"><label class="label" for="pm-iban">{{ __('الآيبان') }} <span class="text-rose-500">*</span></label><input id="pm-iban" name="iban" class="input" dir="ltr" maxlength="34" placeholder="SA00 0000 0000 0000 0000 0000"></div>
        <div class="hidden [form:has(select[name=type]_option[value=bank]:checked)_&]:block [form:has(select[name=type]_option[value=wallet]:checked)_&]:block"><label class="label" for="pm-provider"><span class="[form:has(select[name=type]_option[value=wallet]:checked)_&]:hidden">{{ __('البنك') }}</span><span class="hidden [form:has(select[name=type]_option[value=wallet]:checked)_&]:inline">{{ __('مزود المحفظة') }}</span></label><input id="pm-provider" name="provider" class="input" maxlength="100" placeholder="{{ __('مثل: الراجحي، STC Pay') }}"></div>
        <div class="hidden [form:has(select[name=type]_option[value=bank]:checked)_&]:block [form:has(select[name=type]_option[value=wallet]:checked)_&]:block"><label class="label" for="pm-number"><span class="[form:has(select[name=type]_option[value=wallet]:checked)_&]:hidden">{{ __('رقم الحساب (اختياري)') }}</span><span class="hidden [form:has(select[name=type]_option[value=wallet]:checked)_&]:inline">{{ __('رقم المحفظة') }} <span class="text-rose-500">*</span></span></label><input id="pm-number" name="account_number" class="input" dir="ltr" maxlength="40"></div>
        <div class="hidden sm:col-span-2 [form:has(select[name=type]_option[value=bank]:checked)_&]:block [form:has(select[name=type]_option[value=wallet]:checked)_&]:block [form:has(select[name=type]_option[value=cheque]:checked)_&]:block"><label class="label" for="pm-holder"><span class="[form:has(select[name=type]_option[value=cheque]:checked)_&]:hidden">{{ __('اسم صاحب الحساب') }}</span><span class="hidden [form:has(select[name=type]_option[value=cheque]:checked)_&]:inline">{{ __('يُكتب الشيك باسم') }}</span></label><input id="pm-holder" name="account_name" class="input" maxlength="150" placeholder="{{ $party->name }}"></div>
        <div class="sm:col-span-2"><label class="label" for="pm-notes">{{ __('ملاحظات') }}</label><input id="pm-notes" name="notes" class="input" maxlength="255" placeholder="{{ __('مثل: للدفعات فوق 10,000 فقط') }}"></div>
        <label class="fd-check sm:col-span-2"><input type="hidden" name="is_default" value="0"><input type="checkbox" name="is_default" value="1"><span><span class="block font-medium">{{ __('طريقة الدفع الافتراضية') }}</span><span class="text-xs text-slate-500">{{ __('تظهر في ملخص الطرف وتصدير القائمة') }}</span></span></label>
    </x-form-dialog>

    @if ($showLoyalty)
    @can('settings')
        <x-form-dialog id="dlg-points" :label="__('نقاط')" :action="route('parties.loyalty', $party)">
            <div><label class="label">{{ __('العملية') }}</label><select required name="direction" class="input"><option value="add">{{ __('إضافة نقاط') }}</option><option value="deduct">{{ __('خصم نقاط') }}</option></select></div>
            <div><label class="label">{{ __('عدد النقاط') }}</label><input name="points" type="number" min="1" class="input tabular-nums" required></div>
            <div class="sm:col-span-2"><label class="label">{{ __('السبب') }}</label><input name="note" class="input" required maxlength="200" placeholder="{{ __('مثلًا: تعويض عن تأخير طلب') }}"></div>
        </x-form-dialog>
    @endcan
    @endif

    @if ($showCashback)
    @can('settings')
        <x-form-dialog id="dlg-cashback" :label="__('كاش باك')" :action="route('parties.cashback', $party)">
            <div><label class="label">{{ __('العملية') }}</label><select required name="direction" class="input"><option value="add">{{ __('إضافة كاش باك') }}</option><option value="deduct">{{ __('خصم من الكاش باك') }}</option></select></div>
            <div><label class="label">{{ __('المبلغ') }}</label><input name="amount" type="number" min="0.01" step="0.01" class="input tabular-nums" required></div>
            <div class="sm:col-span-2"><label class="label">{{ __('السبب') }}</label><input name="note" class="input" required maxlength="200" placeholder="{{ __('مثلًا: تعويض عن تأخير طلب') }}"></div>
        </x-form-dialog>
    @endcan
    @endif

    @can('manage-cash')
        <dialog id="dlg-pay" class="{{ $dlgClass }}">
            <form method="POST" action="{{ route('parties.payment', $party) }}" enctype="multipart/form-data" class="max-h-[90vh] space-y-3 overflow-y-auto p-6">
                <div class="flex items-center justify-between"><h3 class="text-lg font-bold">{{ __('سند قبض / صرف') }} — {{ $party->name }}</h3><button type="button" class="text-slate-400" onclick="this.closest('dialog').close()" aria-label="{{ __('إغلاق') }}">✕</button></div>
                @csrf
                <select name="direction" class="input" required>
                    <option value="in" @selected($party->balance >= 0)>{{ __('سند قبض (العميل يدفع لنا)') }}</option>
                    <option value="out" @selected($party->balance < 0)>{{ __('سند صرف (ندفع للمورد)') }}</option>
                </select>
                <select name="cash_register_id" class="input" required>@foreach ($registers as $r)<option value="{{ $r->id }}">{{ $r->branch->code }} · {{ $r->name }}{{ $r->openSession ? '' : ' ('.__('بدون وردية').')' }}</option>@endforeach</select>
                <select name="method" class="input" required onchange="document.getElementById('pT').hidden=this.value!=='card';document.getElementById('pA').hidden=this.value!=='transfer';const c=document.getElementById('pC');c.hidden=this.value!=='cheque';c.querySelectorAll('input').forEach(i=>i.disabled=c.hidden)">
                    @foreach (\App\Models\CashMovement::VOUCHER_METHODS as $k => $l)<option value="{{ $k }}">{{ __($l) }}</option>@endforeach
                </select>
                <div id="pC" hidden class="grid grid-cols-2 gap-2">
                    <input name="cheque_number" class="input" required disabled placeholder="{{ __('رقم الشيك') }}" dir="ltr" maxlength="40">
                    <input name="cheque_bank" class="input" required disabled placeholder="{{ __('البنك') }}" maxlength="100">
                    <label class="col-span-2 text-xs text-slate-500">{{ __('تاريخ الاستحقاق') }}<input name="due_date" type="date" class="input mt-1" required disabled dir="ltr" value="{{ now(config('app.display_timezone'))->toDateString() }}"></label>
                </div>
                <select id="pT" hidden name="payment_terminal_id" class="input">@foreach ($registers->flatMap->terminals as $t)<option value="{{ $t->id }}">{{ $t->name }} · {{ $t->terminal_id }}</option>@endforeach</select>
                <select id="pA" hidden name="financial_account_id" class="input">@foreach ($accounts as $a)<option value="{{ $a->id }}">{{ $a->name }}</option>@endforeach</select>
                <input name="amount" type="number" step="0.01" min="0.01" class="input text-lg" required placeholder="{{ __('المبلغ') }}" value="{{ abs((float) $party->balance) ?: '' }}">
                @if ($aging && count($aging['docs']))
                    <details class="rounded-xl border border-slate-200 p-2 text-sm dark:border-slate-700" id="pDocs">
                        <summary class="cursor-pointer font-medium">{{ __('تسديد فواتير محددة') }} <span class="text-xs font-normal text-slate-500" data-hint>({{ __('وإلا يُوزَّع على الأقدم') }})</span></summary>
                        <div class="mt-2 max-h-48 space-y-1 overflow-auto">
                            @foreach ($aging['docs'] as $d)
                                <label class="flex items-center gap-2">
                                    <input type="checkbox" class="h-4 w-4 shrink-0" data-open="{{ $d['open'] }}" onchange="const a=this.parentElement.querySelector('[type=number]');a.disabled=!this.checked;a.value=this.checked?this.dataset.open:'';pDocsSum()">
                                    <span class="min-w-0 flex-1"><bdi dir="ltr" class="font-medium">{{ $d['number'] }}</bdi> <span @class(['text-xs', 'font-semibold text-rose-600' => $d['days'] > 0, 'text-slate-500' => $d['days'] <= 0])>{{ $d['days'] > 0 ? __('متأخرة :days يوم', ['days' => $d['days']]) : __('تستحق :date', ['date' => $d['due']]) }}</span></span>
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
                            box.querySelector('[data-hint]').textContent = picked.length ? '(' + picked.length + ' ' + __('فاتورة') + ' · ' + sum.toFixed(2) + ')' : '(' + __('وإلا يُوزَّع على الأقدم') + ')';
                        }
                    </script>
                @endif
                <div><label class="label" for="pRef">{{ __('رقم العملية / التحويل') }}</label><input id="pRef" name="reference" class="input" dir="auto" maxlength="100"></div>
                <div class="space-y-3">@include('partials.pay-requirements', ['terminals' => $registers->flatMap->terminals, 'accounts' => $accounts])</div>
                <input name="description" class="input" placeholder="{{ __('البيان') }}">
                <button class="btn btn-primary w-full">{{ __('تسجيل وطباعة السند') }}</button>
                <a href="{{ route('vouchers.index', ['q' => $party->name, 'from' => now(config('app.display_timezone'))->subYear()->toDateString()]) }}" class="block text-center text-sm text-slate-500 hover:underline">{{ __('كل سندات :name', ['name' => $party->name]) }}</a>
            </form>
        </dialog>
        @if ($errors->any() && old('amount') !== null)<script>addEventListener('DOMContentLoaded', () => document.getElementById('dlg-pay').showModal())</script>@endif
    @endcan
    @if (session('print_voucher'))<script>addEventListener('DOMContentLoaded', () => window.printDialog.open(@js(route('vouchers.show', session('print_voucher'), false))))</script>@endif
</x-layouts.app>
