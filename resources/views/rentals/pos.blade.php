{{-- نقطة التأجير (TAS-2881، وبشكل نقطة بيع التجزئة في TAS-3004): تابات العقود المفتوحة، والبحث بالاسم أو الرقم التسلسلي، وبطاقات المعدات
     بتوفرها وسعرها للفترة، وسلة بجدول (التسعير والكمية والاستلام لكل سطر)، والملخص بالفترة والإجمالي، ثم نافذة الدفع: تصدر فاتورة الإيجار
     والعقد معًا (أو حجز بعربون)، ويُسلَّم ما يستلمه العميل الآن مع التأمين. والبحث برقم عقد يفتحه للتسليم أو التمديد أو الإرجاع. --}}
@php
    $tz = config('app.display_timezone');
    $st = \App\Models\RentalContract::STATUSES;
    $dt = fn ($d) => $d?->timezone($tz)->format('Y-m-d H:i');
    $since = $register->openSession?->opened_at->timezone($tz)->format('H:i');
    // وضع الشاشة كنقطة البيع: تفضيل المستخدم أو إعداد الصندوق (لمس = بطاقات، ولوحة المفاتيح = البحث وقائمته)
    $up = \App\Support\UserPrefs::get(auth()->user());
    $touch = ($up['pos_mode'] === 'register' ? \App\Platform\PosControls::registerMode($register) : $up['pos_mode']) === 'touch';
    // طرق الدفع بترتيب نقطة البيع (طلب حسن #70): نقد، وشبكة، وتحويل بنكي، ومحفظة إلكترونية، و«اشترِ الآن وادفع لاحقًا» (تابي وتمارا)، وعلى الحساب
    $accBy = $accounts->groupBy('type');
    $kinds = collect([
        ['k' => 'cash', 'm' => 'cash', 'n' => __('نقد')],
        $terminals->isNotEmpty() ? ['k' => 'card', 'm' => 'card', 'n' => __('شبكة')] : null,
        isset($accBy['bank']) ? ['k' => 'bank', 'm' => 'transfer', 'n' => __('تحويل بنكي'), 'acc' => __('إلى حساب'), 'ref' => __('رقم التحويل')] : null,
        isset($accBy['wallet']) ? ['k' => 'wallet', 'm' => 'transfer', 'n' => __('محفظة إلكترونية'), 'acc' => __('المحفظة'), 'ref' => __('رقم العملية')] : null,
        ($payPol['bnpl'] ?? true) && isset($accBy['bnpl']) ? ['k' => 'bnpl', 'm' => 'transfer', 'n' => __('اشترِ الآن وادفع لاحقًا'), 'acc' => __('المزود'), 'ref' => __('رقم الطلب')] : null,
        ($payPol['credit'] ?? true) ? ['k' => 'credit', 'm' => 'credit', 'n' => __('على الحساب')] : null,
    ])->filter()->values();
    // حقل طريقة الدفع كنقطة البيع (TAS-3039): أيقونة الطريقة ووصفها (الدرج، أو الأجهزة، أو الحسابات تحتها)
    $kindIcons = [
        'cash' => '<rect x="2.5" y="6" width="19" height="12" rx="2"/><circle cx="12" cy="12" r="2.5"/><path d="M6 9.5v5M18 9.5v5"/>',
        'card' => '<rect x="2.5" y="5" width="19" height="14" rx="2"/><path d="M2.5 10h19M6 15h4"/>',
        'bank' => '<path d="M3 10 12 4l9 6M5 10v8M9.5 10v8M14.5 10v8M19 10v8M3 20h18"/>',
        'wallet' => '<path d="M4 7h14a2 2 0 0 1 2 2v9a2 2 0 0 1-2 2H5a1 1 0 0 1-1-1V7Zm0 0 11-3v3"/><circle cx="16" cy="13.5" r="1.2"/>',
        'bnpl' => '<rect x="3.5" y="5" width="17" height="15" rx="2"/><path d="M3.5 10h17M8 3v4M16 3v4M8 14h2M12 14h2M16 14h0"/>',
        'credit' => '<circle cx="9" cy="8" r="3.5"/><path d="M3 20a6 6 0 0 1 12 0M17 8h4M19 6v4"/>',
    ];
    $kinds = $kinds->map(fn ($x) => $x + ['sub' => match ($x['m']) {
        'cash' => __('الدرج'),
        'card' => $terminals->count() > 1 ? $terminals->count().' '.__('أجهزة') : (string) $terminals->first()?->name,
        'transfer' => $accBy[$x['k']]->pluck('name')->implode(__('، ')),
        default => __('على حساب العميل'),
    }]);
    $mi = 'flex w-full items-center justify-between gap-3 rounded-xl px-3 py-2.5 text-start text-sm hover:bg-slate-100 focus-visible:bg-slate-100 focus-visible:outline-none dark:hover:bg-slate-800 dark:focus-visible:bg-slate-800';
    $menu = 'absolute end-0 z-40 mt-2 w-72 rounded-2xl border border-slate-200 bg-white p-1.5 shadow-xl dark:border-slate-700 dark:bg-slate-900';
    $chev = '<svg class="size-4 shrink-0 transition [[open]>summary>&]:rotate-180" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path d="M6 9l6 6 6-6"/></svg>';
    // وحدات المدة (طلب حسن #102): يوم وأسبوع وشهر فقط، والافتراضي يوم
    $durUnits = collect(\App\Models\RentalItem::HOURS)->only(['day', 'week', 'month'])->map(fn ($h, $k) => ['key' => $k, 'label' => \App\Models\RentalItem::periodLabel($k), 'hours' => $h])->values();
@endphp
<x-layouts.app :title="__('نقطة التأجير')">
    <x-slot:subtitle>{{ $register->branch->name }} · {{ $register->name }}</x-slot:subtitle>
    <x-slot:actions>
        {{-- الجوال: أزرار الرأس في قائمة واحدة بجانب العنوان كما في نقطة البيع --}}
        <details class="relative sm:hidden" data-dropdown data-rp-actions>
            <summary class="btn btn-ghost list-none !py-1.5 text-sm"><span class="size-2 rounded-full bg-emerald-500" aria-hidden="true"></span>{{ __('الإجراءات') }}{!! $chev !!}</summary>
            {{-- مرتبة في ثلاث مجموعات كقوائم الحاسوب: العقد الحالي، ثم العقود، ثم الصندوق والوردية.
                 تبدأ من طرف الزر (start-0) لأن الزر في بداية السطر، فلا تخرج عن الشاشة --}}
            <div class="{{ $menu }} !end-auto start-0 !w-64 max-w-[calc(100vw-2rem)] divide-y divide-slate-100 dark:divide-slate-800 [&>div]:py-1 [&>div:first-child]:pt-0 [&>div:last-child]:pb-0">
                <div>
                    <button type="button" class="{{ $mi }}" onclick="this.closest('details').open = false; RPC.open()">{{ __('العقود (تسليم، تمديد، إرجاع)') }}</button>
                    @unless ($c)
                        <button type="button" class="{{ $mi }}" onclick="this.closest('details').open = false; RP.park()">{{ __('تعليق العقد') }}</button>
                        <button type="button" class="{{ $mi }}" onclick="this.closest('details').open = false; RP.parked()"><span>{{ __('العقود المعلقة') }}</span><span class="badge !px-1.5 tabular-nums" data-park-count>0</span></button>
                    @endunless
                    @if ($menuOn)<button type="button" class="{{ $mi }}" onclick="this.closest('details').open = false; RP.requests()">{{ __('طلبات المنيو') }}</button>@endif
                </div>
                <div>
                    <a href="{{ route('rentals.index') }}" class="{{ $mi }}" data-ws="same" onclick="this.closest('details').open = false; return RP.frame(event)">{{ __('عقود الإيجار') }}</a>
                    <a href="{{ route('rentals.calendar') }}" class="{{ $mi }}" data-ws="same" onclick="this.closest('details').open = false; return RP.frame(event)">{{ __('تقويم التوفر') }}</a>
                    @if (auth()->user()->can('stock') || auth()->user()->can('settings'))<a href="{{ route('rentals.items') }}" class="{{ $mi }}" data-ws="same" onclick="this.closest('details').open = false; return RP.frame(event)">{{ __('المعدات وأسعارها') }}</a>@endif
                </div>
                <div>
                    <button type="button" class="{{ $mi }}" onclick="this.closest('details').open = false; RP.reprintLast()">{{ __('طباعة آخر فاتورة') }}</button>
                    <a href="{{ route('sessions.show', $register->openSession) }}" class="{{ $mi }}"><span>{{ __('تفاصيل الوردية') }}</span><span class="text-xs text-slate-500 tabular-nums">{{ $since }}</span></a>
                    <a href="{{ route('rentals.pos') }}" class="{{ $mi }}">{{ __('تغيير الصندوق') }}</a>
                </div>
            </div>
        </details>
    </x-slot:actions>

    {{-- صف واحد كما في نقطة البيع: تابات العقود و«+ عقد»، ثم «العقود» و«العمليات» والصندوق بحالة الوردية --}}
    <div class="mb-3 flex items-center gap-2 border-b border-slate-200 pb-3 dark:border-slate-800" id="posBar">
        <div id="invTabs" class="flex min-w-0 flex-1 items-center gap-1.5 overflow-x-auto py-0.5" role="tablist" aria-label="{{ __('العقود المفتوحة') }}"></div>
        @if ($menuOn && ! $c)
            <button type="button" class="btn btn-ghost shrink-0 !py-1.5 text-sm" onclick="RP.requests()" title="Alt+O">{{ __('طلبات المنيو') }} <span id="reqN" class="badge badge-warn hidden tabular-nums"></span></button>
        @endif
        {{-- «العقود» نافذة كالفواتير في نقطة البيع (طلب حسن 09/12): البحث والحالة وإجراء كل عقد --}}
        <button type="button" class="btn btn-ghost shrink-0 !py-1.5 text-sm max-sm:hidden" onclick="RPC.open()" title="Alt+R" data-contracts-open>{{ __('العقود') }}</button>
        <details class="relative shrink-0 max-sm:hidden" data-dropdown>
            <summary class="btn btn-ghost list-none !py-1.5 text-sm" aria-haspopup="menu">{{ __('العمليات') }}{!! $chev !!}</summary>
            <div class="{{ $menu }}" role="menu">
                <button type="button" role="menuitem" class="{{ $mi }}" onclick="this.closest('details').open = false; RP.reprintLast()"><span>{{ __('طباعة آخر فاتورة') }}</span><kbd class="kbd">Alt+P</kbd></button>
                <button type="button" role="menuitem" class="{{ $mi }}" onclick="this.closest('details').open = false; RP.keys()"><span>{{ __('اختصارات لوحة المفاتيح') }}</span><kbd class="kbd">F1</kbd></button>
            </div>
        </details>
        <details class="relative shrink-0 max-sm:hidden" data-dropdown>
            <summary class="btn btn-ghost list-none !py-1.5 text-sm" aria-haspopup="menu" title="{{ __('وردية مفتوحة منذ :time', ['time' => $since]) }}">
                <span class="size-2 rounded-full bg-emerald-500" aria-hidden="true"></span><span class="max-w-32 truncate">{{ $register->name }}</span><span class="text-xs text-slate-500 tabular-nums max-lg:hidden">{{ $since }}</span>{!! $chev !!}
            </summary>
            <div class="{{ $menu }}" role="menu">
                <div class="px-3 pb-2 pt-1.5 text-xs text-slate-500"><b class="text-sm text-slate-900 dark:text-white">{{ $register->name }}</b><br>{{ $register->branch->name }}<br><span class="text-emerald-700 dark:text-emerald-400">{{ __('وردية مفتوحة منذ :time', ['time' => $since]) }}</span></div>
                <a role="menuitem" href="{{ route('sessions.show', $register->openSession) }}" class="{{ $mi }}">{{ __('تفاصيل الوردية') }}</a>
                <a role="menuitem" href="{{ route('rentals.pos') }}" class="{{ $mi }}">{{ __('تغيير الصندوق') }}</a>
            </div>
        </details>
    </div>
    <style>@media (min-width: 640px) { #pageHead { display: none } }</style>

    @if (session('rental_print'))
        <script>addEventListener('load', () => window.open(@js(session('rental_print')), '_blank'));</script>
    @endif

    @if ($q !== '' && ! $c)
        <div class="card mb-4" data-found>
            <div class="mb-2 flex items-center justify-between gap-2"><h2 class="font-bold">{{ __('نتائج البحث') }}</h2><a href="{{ route('rentals.pos', ['register' => $register->id]) }}" class="text-sm text-slate-500 hover:underline">{{ __('رجوع للسلة') }}</a></div>
            @forelse ($found as $f)
                <a href="{{ route('rentals.pos', ['register' => $register->id, 'q' => $f->number]) }}" class="flex items-center justify-between gap-3 border-t border-slate-100 py-2 text-sm first:border-0 hover:bg-slate-50 dark:border-slate-800 dark:hover:bg-slate-800/50">
                    <span class="min-w-0"><b dir="ltr">{{ $f->number }}</b> · {{ $f->party?->name }}</span><span class="badge {{ $f->badgeClass() }}">{{ __($st[$f->state()]) }}</span></a>
            @empty
                <p class="text-sm text-slate-500">{{ __('لا يوجد عقد قائم بهذا الرقم في فرع الصندوق.') }}</p>
            @endforelse
        </div>
    @endif

    @if ($c)
        {{-- عقد قائم: ملخصه وإجراءاته على الصندوق نفسه --}}
        @php $state = $c->state(); $lateNow = round(array_sum($late), 2); $pend = in_array($c->status, ['reserved', 'active'], true) ? $c->pendingLines() : collect(); @endphp
        <div class="card mb-4 !p-0 overflow-hidden" data-contract="{{ $c->number }}">
            <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-200 px-5 py-4 dark:border-slate-800">
                <div class="min-w-0">
                    <div class="flex flex-wrap items-center gap-2"><b class="text-lg">{{ __('عقد :number', ['number' => $c->number]) }}</b><span class="badge {{ $c->badgeClass() }}">{{ __($st[$state]) }}</span></div>
                    <div class="mt-1 text-sm text-slate-500">{{ $c->party->name }}@if ($c->party->phone) · <bdi dir="ltr">{{ $c->party->phone }}</bdi>@endif · <bdi dir="ltr">{{ $dt($c->starts_at) }} → {{ $dt($c->ends_at) }}</bdi></div>
                </div>
                <div class="flex flex-wrap gap-2">
                    @if (in_array($c->status, ['reserved', 'active'], true))
                        <button type="button" class="btn btn-ghost" onclick="rentDialog('dlg-extend', @js(__('تمديد العقد')))">{{ __('تمديد') }}</button>
                    @endif
                    @if ($pend->isNotEmpty())
                        <button type="button" @class(['btn', 'btn-primary' => $c->status === 'reserved', 'btn-ghost' => $c->status !== 'reserved']) onclick="rentDialog('dlg-pickup', @js(__('تسليم المعدات')))">{{ $c->status === 'active' ? __('تسليم الباقي') : __('تسليم المعدات') }}</button>
                    @endif
                    @if ($c->status === 'active')
                        <button type="button" class="btn btn-primary" onclick="rentDialog('dlg-return', @js(__('إرجاع المعدات')))">{{ __('إرجاع المعدات') }}</button>
                    @endif
                    <a href="{{ route('rentals.print', $c) }}" target="_blank" class="btn btn-ghost">{{ __('طباعة العقد') }}</a>
                    @if ($c->rentInvoice)<a href="{{ route('invoices.print', $c->rentInvoice) }}" target="_blank" class="btn btn-ghost">{{ __('طباعة الفاتورة') }}</a>@endif
                    <a href="{{ route('rentals.show', $c) }}" class="btn btn-ghost">{{ __('فتح') }}</a>
                    <a href="{{ route('rentals.pos', ['register' => $register->id]) }}" class="btn btn-ghost">{{ __('رجوع للسلة') }}</a>
                </div>
            </div>
            <div class="grid gap-4 p-5 text-sm lg:grid-cols-[minmax(0,2fr)_minmax(0,1fr)]">
                <ul class="divide-y divide-slate-100 dark:divide-slate-800">
                    @foreach ($c->lines as $l)
                        <li class="flex items-center justify-between gap-3 py-2"><span class="min-w-0">{{ $l->label() }} × {{ $l->quantity }}<span class="block text-xs text-slate-500">{{ $l->periodText() }} · {{ $l->fulfilmentText() }} · {{ $l->handed_at ? __('سُلّمت') : __('بانتظار التسليم') }}</span></span><span class="tabular-nums">{{ number_format((float) $l->amount, 2) }}</span></li>
                    @endforeach
                </ul>
                <dl class="grid grid-cols-[minmax(0,1fr)_auto] gap-y-1.5 tabular-nums">
                    <dt>{{ __('الإيجار') }}</dt><dd>{{ number_format((float) $c->rent_total - (float) $c->discount, 2) }}</dd>
                    @if ($c->rentInvoice)<dt>{{ __('فاتورة الإيجار') }}</dt><dd dir="ltr">{{ $c->rentInvoice->number }}</dd>@endif
                    @if ($lateNow > 0)<dt class="text-rose-600">{{ __('تأخير حتى الآن') }}</dt><dd class="text-rose-600">{{ number_format($lateNow, 2) }}</dd>@endif
                    <dt>{{ __('المبلغ المدفوع') }}</dt><dd>{{ number_format($c->paidTotal(), 2) }}</dd>
                    <dt>{{ __('التأمين المطلوب') }}</dt><dd>{{ number_format((float) $c->security_amount, 2) }}</dd>
                    <dt class="font-semibold">{{ __('التأمين لدينا') }}</dt><dd class="font-semibold">{{ number_format($c->securityHeld(), 2) }}</dd>
                </dl>
            </div>
        </div>
        @include('rentals._dialogs', ['pos' => $register->id])
        {{-- من نافذة «العقود»: ?do=pickup|return|extend يفتح نافذة الإجراء مباشرة --}}
        @php $do = ['pickup' => [$pend->isNotEmpty(), __('تسليم المعدات')], 'return' => [$c->status === 'active', __('إرجاع المعدات')], 'extend' => [in_array($c->status, ['reserved', 'active'], true), __('تمديد العقد')]][request('do')] ?? null; @endphp
        @if ($do && $do[0])<script>addEventListener('load', () => rentDialog(@js('dlg-'.request('do')), @js($do[1])));</script>@endif
    @else
    <style>
        @media (min-width: 1024px) {
            #posGrid { height: calc(100dvh - var(--posTop, 12rem) - 1.5rem); min-height: 28rem; }
            #posMain { display: flex; flex-direction: column; min-height: 0; }
            #posMain > .card { flex-shrink: 0; }
            #posMain > #cartCard { flex: 1 1 0; min-height: 0; display: flex; flex-direction: column; }
            #cartBox { flex: 1 1 auto; min-height: 0; overflow-y: auto; }
            #sideCard { position: static; height: 100%; display: flex; flex-direction: column; overflow-y: auto; overscroll-behavior: contain; }
            #sideFoot { position: sticky; bottom: 0; margin-top: auto; padding-top: .25rem; background: inherit; }
        }
    </style>
    <div id="posGrid" class="grid gap-4 max-lg:pb-24 lg:grid-cols-[minmax(0,1fr)_19rem] xl:grid-cols-[minmax(0,1fr)_22rem] 2xl:grid-cols-[minmax(0,1fr)_25rem]">
        <section class="min-w-0" id="posMain">
            {{-- البحث: قائمة نتائج تحت الخانة (الأسهم + Enter)، والرقم التسلسلي المطابق يضيف القطعة نفسها --}}
            <div class="card relative z-20 mb-3 !p-3">
                <input id="scan" class="input text-lg" placeholder="{{ __('ابحث بالاسم أو امسح الرقم التسلسلي…') }}" autocomplete="off" autofocus role="combobox" aria-expanded="false" aria-controls="hits" aria-autocomplete="list" dir="auto">
                <div id="hits" role="listbox" aria-label="{{ __('نتائج البحث') }}" class="absolute inset-x-3 top-full z-30 -mt-1 hidden max-h-[60vh] overflow-y-auto rounded-xl border border-slate-200 bg-white p-1 shadow-xl dark:border-slate-700 dark:bg-slate-900"></div>
            </div>
            {{-- بطاقات المعدات بتوفرها وسعرها للفترة المختارة (لمسة = تُضاف) --}}
            {{-- كنقطة البيع (طلب حسن #67): البطاقات في وضع اللمس، وفي وضع لوحة المفاتيح البحث وقائمة نتائجه (تُفتح بالتركيز على الخانة) --}}
            <div id="tilesBox" @class(['card mb-3 !p-3', 'hidden' => ! $touch])>
                <div id="tileCats" class="mb-2 flex gap-1.5 overflow-x-auto pb-1" role="tablist" aria-label="{{ __('التصنيفات') }}"></div>
                <div id="tiles" class="grid max-h-[32vh] auto-rows-max grid-cols-[repeat(auto-fill,minmax(8.5rem,1fr))] gap-2 overflow-y-auto p-0.5"></div>
                @if (! count($items))
                    <div class="py-8 text-center text-sm text-slate-500">{{ __('لا توجد معدات للإيجار بعد.') }} @if (auth()->user()->can('stock') || auth()->user()->can('settings'))<a href="{{ route('rentals.items') }}" class="underline">{{ __('أضف المعدات وأسعارها') }}</a>@endif</div>
                @endif
            </div>
            {{-- السلة: سطر لكل معدة بالتسعير والكمية والاستلام --}}
            <div class="card !p-0" id="cartCard">
                <div id="cartBox" class="@container overflow-x-auto px-4 py-2">
                    <table class="table @max-3xl:[&_thead]:hidden @max-3xl:[&_tbody_tr]:grid @max-3xl:[&_tbody_tr]:grid-cols-[minmax(0,1fr)_auto] @max-3xl:[&_tbody_tr]:items-center @max-3xl:[&_tbody_tr]:gap-x-3 @max-3xl:[&_tbody_tr]:gap-y-2 @max-3xl:[&_tbody_tr]:border-b @max-3xl:[&_tbody_tr]:border-slate-100 @max-3xl:[&_tbody_tr]:py-3 dark:@max-3xl:[&_tbody_tr]:border-slate-800 @max-3xl:[&_tbody_td]:border-0 @max-3xl:[&_tbody_td]:p-0 [&_tbody_td]:align-top [&_tbody_td]:pt-3">
                        <thead><tr><th class="w-6">#</th><th class="min-w-44">{{ __('المعدة') }}</th><th class="w-36">{{ __('التسعير') }}</th><th class="w-28 text-center">{{ __('الكمية') }}</th><th class="w-36">{{ __('الاستلام') }}</th><th class="w-24 text-end">{{ __('الإيجار') }}</th><th class="w-6"></th></tr></thead>
                        <tbody id="cart"></tbody>
                    </table>
                    <x-empty id="empty" icon="receipt" :filtered="false" class="!py-12" :hint="__('اختر المعدات من البطاقات أو ابحث عنها، والفترة من الملخص.')">{{ __('العقد فارغ') }}<x-slot:action><span class="flex flex-wrap max-md:!hidden justify-center gap-x-3 gap-y-1 text-xs text-slate-500"><span><kbd class="kbd">F2</kbd> {{ __('البحث') }}</span><span><kbd class="kbd">F3</kbd> {{ __('العميل') }}</span><span><kbd class="kbd">F4</kbd> {{ __('الدفع') }}</span></span></x-slot:action></x-empty>
                </div>
                {{-- الملحقات المقترحة مع آخر معدة أُضيفت (TAS-3019) --}}
                <div id="accHint" hidden class="flex flex-wrap items-center gap-1.5 border-t border-slate-100 px-4 py-2.5 text-sm dark:border-slate-800" role="region" aria-live="polite"></div>
            </div>
        </section>

        <section id="posSide">
            <div class="card sticky top-[calc(var(--stick,0px)+1rem)]" id="sideCard">
                {{-- العميل ظاهرًا كما في نقطة بيع التجزئة، وخصم العقد (Alt+D) وملاحظته تحت الإجمالي (طلب حسن #66 و05/12) --}}
                <div class="mb-2"><select id="party" class="input" data-picker="customer"><option value="">{{ __('اختر العميل') }}</option>@foreach ($parties as $p)<option value="{{ $p->id }}" data-phone="{{ $p->phone }}">{{ $p->name }}{{ $p->phone ? ' · '.$p->phone : '' }}</option>@endforeach</select></div>
                {{-- فترة الإيجار: من وإلى، أو عدد ووحدة (الساعة واليوم والأسبوع والشهر ووحدات التاجر) --}}
                <fieldset class="mb-3 space-y-2 rounded-xl border border-slate-200 p-3 dark:border-slate-700">
                    <legend class="px-1 text-sm font-semibold">{{ __('فترة الإيجار') }}</legend>
                    <div class="grid grid-cols-1 gap-2 min-[420px]:grid-cols-2 lg:grid-cols-1 xl:grid-cols-2">
                        <div><label class="label" for="rp-from">{{ __('من') }}</label><input id="rp-from" type="datetime-local" class="input" dir="ltr"></div>
                        <div><label class="label" for="rp-to">{{ __('إلى') }}</label><input id="rp-to" type="datetime-local" class="input" dir="ltr"></div>
                    </div>
                    <div class="grid grid-cols-[5rem_minmax(0,1fr)] gap-2">
                        <input id="rp-n" type="number" min="1" max="999" class="input text-center tabular-nums" dir="ltr" value="1" aria-label="{{ __('عدد الوحدات') }}">
                        <select id="rp-unit" class="input" aria-label="{{ __('وحدة المدة') }}">@foreach ($durUnits as $u)<option value="{{ $u['hours'] }}" @selected($u['key'] === 'day')>{{ $u['label'] }}</option>@endforeach</select>
                    </div>
                    <p class="text-xs text-slate-500" id="rpSpan" aria-live="polite"></p>
                </fieldset>
                <div class="space-y-1 border-t border-slate-200 pt-3 text-sm dark:border-slate-800">
                    <div class="flex justify-between"><span>{{ __('الإيجار') }}</span><span class="whitespace-nowrap"><span id="tRent" class="tabular-nums">0.00</span> <x-sar class="text-[0.85em] opacity-70" /></span></div>
                    <div id="tDiscRow" class="hidden justify-between text-emerald-700 dark:text-emerald-400"><span>{{ __('الخصم') }}</span><span id="tDisc" class="tabular-nums">0.00</span></div>
                    <div id="tDelRow" class="hidden justify-between"><span>{{ __('التوصيل') }}</span><span id="tDel" class="tabular-nums">0.00</span></div>
                    <div id="tSetRow" class="hidden justify-between"><span>{{ __('خدمات التجهيز') }}</span><span id="tSet" class="tabular-nums">0.00</span></div>
                    <div id="tVatRow" class="flex justify-between"><span>{{ __('الضريبة') }}</span><span class="whitespace-nowrap"><span id="tVat" class="tabular-nums">0.00</span> <x-sar class="text-[0.85em] opacity-70" /></span></div>
                    <div class="flex justify-between text-2xl font-bold"><span>{{ __('الإجمالي') }}</span><span class="whitespace-nowrap"><span id="tTotal" class="tabular-nums">0.00</span> <x-sar class="text-[0.8em]" /></span></div>
                    <div class="flex justify-between text-xs text-slate-500"><span>{{ __('التأمين المسترد') }}</span><span id="tSec" class="tabular-nums">0.00</span></div>
                </div>
                {{-- خصم العقد وملاحظته في الملخص كما في نقطة البيع (طلب حسن 05/12): أثرهما يظهر على الإجمالي قبل الدفع --}}
                <div class="mt-2 flex min-h-10 flex-wrap items-center justify-between gap-2 border-t border-slate-100 px-1 py-1.5 text-sm dark:border-slate-800">
                    <button type="button" id="cdBtn" class="inline-flex items-center gap-1.5 font-medium text-slate-600 underline-offset-4 hover:text-slate-900 hover:underline dark:text-slate-300 dark:hover:text-white" onclick="RP.discount()" title="Alt+D">{{ __('+ خصم') }}</button>
                    <span class="flex items-center gap-1.5">
                        <span id="cdVal" class="hidden font-semibold tabular-nums text-emerald-700 dark:text-emerald-400" dir="ltr"></span><button type="button" id="cdX" class="hidden text-xs text-slate-400 hover:text-rose-600" onclick="RP.discountClear()" aria-label="{{ __('إزالة خصم العقد') }}" title="{{ __('إزالة الخصم') }}">✕</button>
                        <kbd class="kbd max-sm:hidden">Alt+D</kbd>
                    </span>
                </div>
                <button type="button" id="noteAdd" class="mt-1 inline-flex items-center gap-1.5 rounded-lg px-2 py-1 text-sm text-slate-500 hover:bg-slate-100 hover:text-slate-900 dark:hover:bg-slate-800 dark:hover:text-white" onclick="RP.note()">
                    <svg class="size-4 shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" d="M12 5v14M5 12h14"/></svg>{{ __('إضافة ملاحظة على العقد') }}
                </button>
                <div id="noteShow" class="mt-2 hidden items-center gap-2 rounded-xl border border-slate-200 px-3 py-1.5 text-sm dark:border-slate-700">
                    <svg class="size-4 shrink-0 text-slate-400" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M4 6h16M4 12h16M4 18h10"/></svg>
                    <button type="button" id="noteText" class="min-w-0 flex-1 truncate text-start" title="{{ __('تعديل الملاحظة') }}" onclick="RP.note()"></button>
                    <button type="button" class="grid size-7 shrink-0 place-items-center rounded-lg text-slate-400 hover:bg-slate-100 hover:text-slate-700 dark:hover:bg-slate-800 dark:hover:text-slate-200" onclick="RP.note()" aria-label="{{ __('تعديل الملاحظة') }}" title="{{ __('تعديل الملاحظة') }}"><svg class="size-4" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="m16.9 4.6 2.5 2.5L8.5 18H6v-2.5L16.9 4.6z"/></svg></button>
                    <button type="button" class="grid size-7 shrink-0 place-items-center rounded-lg text-slate-400 hover:bg-rose-50 hover:text-rose-600 dark:hover:bg-rose-950" onclick="RP.noteClear()" aria-label="{{ __('حذف الملاحظة') }}" title="{{ __('حذف الملاحظة') }}"><svg class="size-4" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" d="M6 6l12 12M18 6 6 18"/></svg></button>
                </div>
                <div id="err" class="mt-3 hidden rounded-xl bg-red-50 p-3 text-sm text-red-700 dark:bg-red-950 dark:text-red-300" role="alert"></div>
                <div id="sideFoot">
                    {{-- كنقطة البيع (طلب حسن #99): «+ عقد» في صف التابات وحده، وهنا «تعليق» العقد و«المعلقة» --}}
                    <div class="mt-4 grid grid-cols-3 gap-2 max-lg:hidden">
                        <button type="button" class="btn btn-ghost" onclick="RP.clearAsk()" title="Ctrl + Delete">{{ __('مسح') }}</button>
                        <button type="button" class="btn btn-ghost" onclick="RP.park()" title="F6 · Alt+H">{{ __('تعليق') }} <kbd class="kbd max-xl:hidden">F6</kbd></button>
                        <button type="button" class="btn btn-ghost" onclick="RP.parked()" title="F7 · Alt+L">{{ __('المعلقة') }} <span class="badge !px-1.5 tabular-nums" data-park-count>0</span></button>
                        <button type="button" id="payBtn" class="btn btn-primary col-span-3 py-3 text-base" onclick="RP.pay()">{{ __('الدفع') }} <kbd class="kbd !border-current/40 !bg-transparent !text-current">F4</kbd></button>
                    </div>
                    <div class="mt-2 flex items-center justify-between gap-2 text-xs text-slate-500 max-lg:!hidden">
                        <button type="button" class="underline-offset-2 hover:underline" onclick="RPC.open()">{{ __('العقود') }} <kbd class="kbd">Alt+R</kbd></button>
                        <button type="button" class="underline-offset-2 hover:underline" onclick="RP.keys()">{{ __('اختصارات لوحة المفاتيح') }} <kbd class="kbd">F1</kbd></button>
                    </div>
                </div>
            </div>
        </section>
    </div>
    {{-- الجوال: شريط سفلي بالإجمالي وزر الدفع بلون العلامة كزر الدفع على الحاسوب (طلب حسن 05/12) --}}
    <div class="fixed inset-x-3 bottom-3 z-30 flex items-center gap-2 rounded-2xl border border-slate-200 bg-white/95 p-2 ps-4 shadow-lg backdrop-blur lg:hidden dark:border-slate-700 dark:bg-slate-900/95" id="rpBar" style="margin-bottom: env(safe-area-inset-bottom)">
        <button type="button" class="min-w-0 flex-1 text-start text-sm" onclick="document.getElementById('posSide').scrollIntoView({behavior: 'smooth', block: 'start'})" title="{{ __('الملخص') }}"><span class="text-slate-500">{{ __('الإجمالي') }} <span id="rpBarCount" class="tabular-nums"></span></span><b class="block whitespace-nowrap text-lg"><span class="tabular-nums" id="rpBarTotal">0.00</span> <x-sar class="text-[0.8em]" /></b></button>
        <button type="button" class="btn btn-primary px-6 py-2.5 text-base" onclick="RP.pay()">{{ __('الدفع') }}</button>
    </div>

    {{-- نافذة الدفع (طلب حسن #116): يسارها المطلوب والعميل وتعديلات العقد والتوصيل، ويمينها الإصدار («إصدار عقد» افتراضيًا ثم «فاتورة وعقد»)
         وطرق الدفع كنقطة البيع: زر لكل طريقة، والمبلغ لكل طريقة، ودفعة جزئية ثم طريقة أخرى للباقي، وجهاز الشبكة ورقم الموافقة --}}
    @php $seg = 'rounded-lg px-2 py-2 text-sm font-semibold text-slate-600 aria-checked:bg-white aria-checked:text-slate-900 aria-checked:shadow-sm dark:text-slate-300 dark:aria-checked:bg-slate-950 dark:aria-checked:text-white'; @endphp
    <dialog id="payDlg" class="m-auto w-full max-w-lg rounded-2xl bg-white p-5 shadow-xl backdrop:bg-black/40 md:max-w-4xl md:p-6 dark:bg-slate-900 dark:text-slate-100" aria-labelledby="qTitle">
        <form id="payForm" class="space-y-4" novalidate>
            <div class="flex items-center justify-between"><h3 id="qTitle" class="text-lg font-bold">{{ __('الدفع وإصدار العقد') }}</h3><button type="button" class="grid size-8 place-items-center rounded-full text-slate-400 hover:bg-slate-100 hover:text-slate-900 dark:hover:bg-slate-800 dark:hover:text-white" onclick="this.closest('dialog').close()" aria-label="{{ __('إغلاق') }}">✕</button></div>
            {{-- نوع العقد (طلب حسن 08/12، TAS-3232): «تسليم فوري» = فاتورة الإيجار والعقد والتسليم الآن مع التأمين،
                 أو «حجز فقط» = تُحجز المعدات للفترة دون تسليم، والمدفوع عربون يُخصم من فاتورة الإيجار عند التسليم --}}
            @php $flowCard = 'flex items-start gap-3 rounded-xl border-2 border-slate-200 p-3 text-start transition hover:border-slate-400 aria-checked:border-slate-900 aria-checked:bg-slate-50 disabled:cursor-not-allowed disabled:opacity-50 dark:border-slate-700 dark:hover:border-slate-500 dark:aria-checked:border-white dark:aria-checked:bg-slate-800/60'; @endphp
            <div class="grid grid-cols-2 gap-2 md:gap-3" role="radiogroup" aria-label="{{ __('نوع العقد') }}" id="qFlow">
                <button type="button" role="radio" aria-checked="true" data-flow="deliver" class="{{ $flowCard }}">
                    <svg class="mt-0.5 size-5 shrink-0" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M3 7h11v9H3zM14 10h4l3 3v3h-7"/><circle cx="7" cy="17.5" r="1.5"/><circle cx="17" cy="17.5" r="1.5"/></svg>
                    <span class="min-w-0"><b class="block">{{ __('تسليم فوري') }}</b><span class="block text-xs text-slate-500">{{ __('الفاتورة والتسليم الآن') }}</span></span>
                </button>
                <button type="button" role="radio" aria-checked="false" data-flow="reserve" class="{{ $flowCard }}">
                    <svg class="mt-0.5 size-5 shrink-0" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true"><rect x="3.5" y="5" width="17" height="15" rx="2"/><path stroke-linecap="round" d="M8 3v4M16 3v4M3.5 10h17M9 15l2 2 4-4"/></svg>
                    <span class="min-w-0"><b class="block">{{ __('حجز فقط') }}</b><span class="block text-xs text-slate-500">{{ __('بلا تسليم، بعربون أو بدونه') }}</span></span>
                </button>
            </div>
            <p id="qModeNote" class="-mt-2 text-xs leading-relaxed text-slate-500" aria-live="polite"></p>
            <div class="grid gap-4 md:grid-cols-2 md:gap-6">
                <div class="space-y-4">
                    <div class="rounded-xl bg-slate-50 p-4 text-center dark:bg-slate-800/60">
                        <div id="qDueL" class="text-xs text-slate-500">{{ __('المطلوب') }}</div>
                        <div class="whitespace-nowrap text-4xl font-bold"><span id="qDue" class="tabular-nums">0.00</span> <x-sar class="text-[0.7em]" /></div>
                        <div id="qDueSub" class="mt-1 text-xs text-slate-500"></div>
                    </div>
                    <div class="rounded-xl border border-slate-200 px-3 py-2 text-sm dark:border-slate-700">
                        <div class="flex items-center gap-3">
                            <span class="grid size-9 shrink-0 place-items-center rounded-full bg-slate-100 text-slate-600 dark:bg-slate-800 dark:text-slate-300"><svg class="size-5" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="8" r="4"/><path stroke-linecap="round" d="M4 20a8 8 0 0 1 16 0"/></svg></span>
                            <button type="button" class="min-w-0 flex-1 text-start" onclick="RP.pickParty()"><span class="block text-xs text-slate-500">{{ __('العميل') }}</span><b id="qParty" class="block truncate"></b></button>
                            <button type="button" class="shrink-0 rounded-full border border-slate-200 px-3 py-1 text-xs font-semibold hover:border-slate-400 dark:border-slate-700" onclick="RP.pickParty()">{{ __('تغيير') }}</button>
                        </div>
                    </div>
                    {{-- بيانات هوية المستأجر (TAS-3005): الحقول التي يظهرها التاجر، من ملف العميل وتُحفظ فيه --}}
                    @if ($idFields)
                        <section class="space-y-3 rounded-xl border border-slate-200 p-3 dark:border-slate-700" aria-labelledby="qIdT">
                            <h4 id="qIdT" class="text-sm font-bold">{{ __('بيانات المستأجر') }}</h4>
                            <div class="grid grid-cols-2 gap-2" id="qId">
                                @foreach ($idFields as $fd)
                                    <div>
                                        <label class="label" for="qid-{{ $fd['key'] }}">{{ $fd['label'] }}</label>
                                        @if ($fd['type'] === 'select')
                                            <select id="qid-{{ $fd['key'] }}" data-idk="{{ $fd['key'] }}" class="input" @required($fd['required'])><option value="">—</option>@foreach ($fd['options'] as $i => $o)<option value="{{ $fd['values'][$i] }}">{{ $o }}</option>@endforeach</select>
                                        @else
                                            <input id="qid-{{ $fd['key'] }}" data-idk="{{ $fd['key'] }}" class="input" type="{{ $fd['type'] === 'date' ? 'date' : 'text' }}" @if (in_array($fd['type'], ['number', 'date'], true) || $fd['key'] === 'national_id') dir="ltr" @endif @if ($fd['type'] === 'number') inputmode="numeric" @endif maxlength="150" autocomplete="off" @required($fd['required'])>
                                        @endif
                                    </div>
                                @endforeach
                            </div>
                        </section>
                    @endif
                    {{-- التوصيل كما في نقطة البيع: عنوان من عناوين العميل أو عنوان جديد، ثم الرسوم --}}
                    <section id="qShip" class="hidden space-y-3 rounded-xl border border-slate-200 p-3 dark:border-slate-700" aria-labelledby="qShipT">
                        <div class="flex items-center justify-between gap-2">
                            <h4 id="qShipT" class="flex items-center gap-2 text-sm font-bold"><svg class="size-5" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M3 7h11v9H3zM14 10h4l3 3v3h-7"/><circle cx="7" cy="17.5" r="1.5"/><circle cx="17" cy="17.5" r="1.5"/></svg>{{ __('التوصيل') }}</h4>
                            <span id="qShipCount" class="text-xs text-slate-500"></span>
                        </div>
                        <p id="qShipNoParty" class="hidden text-sm text-slate-500">{{ __('اختر العميل أولًا لتحديد عنوان التوصيل.') }}</p>
                        <div id="qShipBody" class="space-y-3">
                            <div>
                                <div class="mb-1 flex items-center justify-between gap-2"><span class="label !mb-0" id="qAddrL">{{ __('عنوان التوصيل') }}</span><button type="button" id="qAddrNew" class="text-xs font-semibold hover:underline">{{ __('+ عنوان جديد') }}</button></div>
                                <div id="qAddrList" class="max-h-48 space-y-1.5 overflow-y-auto" role="radiogroup" aria-labelledby="qAddrL"></div>
                            </div>
                            <div class="w-40"><label class="label" for="q-fee">{{ __('رسوم التوصيل') }}</label><input id="q-fee" data-k="fee" class="input tabular-nums" inputmode="decimal" dir="ltr" placeholder="0.00" autocomplete="off"></div>
                        </div>
                    </section>
                    {{-- التأمين وخدمات التجهيز: كل تغيير يعيد حساب المطلوب. خصم العقد وملاحظته في الملخص الجانبي (طلب حسن 05/12) --}}
                    <section class="space-y-3 rounded-xl border border-slate-200 p-3 dark:border-slate-700">
                        <div class="w-44"><label class="label" for="q-sec">{{ __('التأمين المسترد') }}</label><input id="q-sec" data-k="sec" class="input tabular-nums" inputmode="decimal" dir="ltr" autocomplete="off"></div>
                        @if ($services)
                            <fieldset><legend class="label">{{ __('خدمات التجهيز') }}</legend>
                                <div class="flex flex-wrap gap-1.5" id="qSvc">@foreach ($services as $x)<label class="chip cursor-pointer"><input type="checkbox" class="sr-only" value="{{ $x['key'] }}">{{ $x['name'] }} <span class="tabular-nums opacity-70">{{ number_format($x['price'], 2) }}</span></label>@endforeach</div>
                            </fieldset>
                        @endif
                    </section>
                </div>
                <div class="space-y-4">
                    <label id="qInvRow" class="hidden items-start gap-2 rounded-xl border border-slate-200 p-3 text-sm dark:border-slate-700"><input type="checkbox" id="q-inv" class="mt-0.5">
                        <span>{{ __('إصدار فاتورة الإيجار الآن') }}<span class="block text-xs text-slate-500">{{ __('يُدفع الإيجار كاملًا الآن، وتُسلَّم المعدات لاحقًا من العقد.') }}</span></span></label>
                    <div id="qQuick" class="flex flex-wrap gap-1.5 text-xs"></div>
                    <div id="qPayBox" class="space-y-3">
                        {{-- طريقة الدفع (TAS-3039): حقل اختيار واحد كنقطة البيع (TAS-2900) بدل صف الأزرار. الأسهم ↑ ↓ تغيّر الطريقة، والمسافة أو Alt+↓ تفتح القائمة --}}
                        <div class="relative" id="qPickBox">
                            <div class="mb-1 flex items-center justify-between gap-2"><span class="label !mb-0" id="qKindL">{{ __('طريقة الدفع') }}</span><span class="hidden text-[11px] text-slate-500 sm:inline"><kbd class="kbd">Space</kbd> {{ __('القائمة') }}</span></div>
                            <button type="button" id="qPick" class="flex w-full items-center gap-3 rounded-xl border border-slate-300 bg-white px-3 py-2 text-start transition hover:border-slate-500 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-slate-900 dark:border-slate-600 dark:bg-slate-900 dark:hover:border-slate-400 dark:focus-visible:outline-white" aria-haspopup="listbox" aria-expanded="false" aria-controls="qKinds" aria-labelledby="qKindL qPickName">
                                <span id="qPickIco" class="grid size-9 shrink-0 place-items-center rounded-lg border border-slate-300 text-slate-700 dark:border-slate-600 dark:text-slate-200" aria-hidden="true"></span>
                                <span class="min-w-0 flex-1"><b id="qPickName" class="block truncate"></b><span id="qPickSub" class="block truncate text-xs text-slate-500"></span></span>
                                <svg class="size-4 shrink-0 text-slate-500 transition [[aria-expanded=true]>&]:rotate-180" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="m6 9 6 6 6-6"/></svg>
                            </button>
                            <div id="qKinds" class="absolute inset-x-0 top-full z-30 mt-1 hidden max-h-[22rem] overflow-y-auto rounded-xl border border-slate-200 bg-white p-1 shadow-xl dark:border-slate-700 dark:bg-slate-900" role="listbox" aria-labelledby="qKindL" tabindex="-1">
                                @foreach ($kinds as $x)
                                <div role="option" id="qKind-{{ $x['k'] }}" aria-selected="false" data-kind="{{ $x['k'] }}" data-m="{{ $x['m'] }}" class="flex cursor-pointer items-center gap-3 rounded-lg px-2.5 py-2 hover:bg-slate-50 data-[act]:bg-slate-100 dark:hover:bg-slate-800/60 dark:data-[act]:bg-slate-800">
                                    <span class="grid size-5 shrink-0 place-items-center"><svg class="hidden size-4 [[aria-selected=true]>*>&]:block" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="m5 12 5 5 9-10"/></svg></span>
                                    <span class="grid size-8 shrink-0 place-items-center rounded-lg bg-slate-100 text-slate-700 dark:bg-slate-800 dark:text-slate-200" data-ico><svg class="size-[18px]" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true">{!! $kindIcons[$x['k']] ?? $kindIcons['cash'] !!}</svg></span>
                                    <span class="min-w-0 flex-1"><span class="block truncate text-sm font-semibold" data-name>{{ $x['n'] }}</span>@if ($x['sub'])<span class="block truncate text-xs text-slate-500" data-sub>{{ $x['sub'] }}</span>@endif</span>
                                </div>
                                @endforeach
                            </div>
                        </div>
                        {{-- الدفعات المسجلة (جزئية بطرق أخرى): تُحذف بـ ✕، والمطلوب أدناه هو الباقي بعدها --}}
                        <div id="qPre" class="hidden overflow-hidden rounded-xl border border-slate-200 dark:border-slate-700"></div>
                        <div data-panel="cash" class="space-y-3">
                            <div><label class="label" for="qTender">{{ __('المبلغ المستلم') }}</label><input id="qTender" class="input text-center text-2xl font-bold tabular-nums" inputmode="decimal" autocomplete="off" dir="ltr"></div>
                            <div id="qNotes" class="flex flex-wrap gap-1.5"></div>
                            <div class="flex items-center justify-between rounded-xl border border-slate-200 px-4 py-3 dark:border-slate-700"><span class="font-semibold">{{ __('الباقي للعميل') }}</span><span class="whitespace-nowrap text-2xl font-bold"><span id="qChange" class="tabular-nums">0.00</span> <x-sar class="text-[0.7em] opacity-70" /></span></div>
                        </div>
                        <div data-panel="card" class="hidden grid-cols-2 gap-2">
                            <div class="col-span-2"><label class="label" for="qCardAmt">{{ __('المبلغ') }}</label><input id="qCardAmt" class="input text-center text-2xl font-bold tabular-nums" inputmode="decimal" autocomplete="off" dir="ltr"></div>
                            <div><label class="label" for="qTerm">{{ __('جهاز الشبكة') }}</label><select id="qTerm" class="input">@foreach ($terminals as $t)<option value="{{ $t->id }}">{{ $t->name }} · {{ $t->terminal_id }}</option>@endforeach</select></div>
                            <div><label class="label" for="qCardRef">{{ __('رقم الموافقة') }}</label><input id="qCardRef" class="input" dir="ltr" autocomplete="off"></div>
                        </div>
                        <div data-panel="transfer" class="hidden grid-cols-2 gap-2">
                            <div class="col-span-2"><label class="label" for="qTrAmt">{{ __('المبلغ') }}</label><input id="qTrAmt" class="input text-center text-2xl font-bold tabular-nums" inputmode="decimal" autocomplete="off" dir="ltr"></div>
                            <div><label class="label" for="qAcc" id="qAccL">{{ __('إلى حساب') }}</label><select id="qAcc" class="input"></select></div>
                            <div><label class="label" for="qTrRef" id="qTrRefL">{{ __('رقم التحويل') }}</label><input id="qTrRef" class="input" dir="ltr" autocomplete="off"></div>
                        </div>
                        <div data-panel="credit" class="hidden rounded-xl border border-slate-200 p-3 text-sm dark:border-slate-700" id="qCreditNote"></div>
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <button type="button" id="qAddPay" class="btn btn-ghost hidden !px-3 !py-1.5 text-sm">{{ __('+ إضافة طريقة دفع أخرى') }}</button>
                            <span id="qRest" class="ms-auto text-sm text-slate-500"></span>
                        </div>
                        <p class="text-center text-[11px] text-slate-500 max-sm:hidden"><kbd class="kbd">↑</kbd> <kbd class="kbd">↓</kbd> {{ __('تغيير طريقة الدفع · المبلغ الأقل من المطلوب يُكمَل بطريقة أخرى') }}</p>
                    </div>
                    <div id="qErr" class="hidden rounded-xl bg-red-50 p-3 text-sm text-red-700 dark:bg-red-950 dark:text-red-300" role="alert"></div>
                    <button id="qBtn" class="btn btn-primary w-full py-3 text-base"><span id="qBtnT">{{ __('إصدار العقد') }}</span> <kbd class="kbd !border-current/40 !bg-transparent !text-current">Enter</kbd></button>
                </div>
            </div>
        </form>
    </dialog>
    {{-- عنوان جديد للعميل من نافذة الدفع: حقول ملف العميل نفسها، ويُحفظ دون مغادرة نقطة التأجير --}}
    <x-form-dialog id="addrDlg" :label="__('عنوان')" action="#" wide>
        <div class="sm:col-span-2"><label class="label" for="pa-label">{{ __('التسمية') }}</label><input id="pa-label" name="label" class="input" required maxlength="100" placeholder="{{ __('المنزل، العمل، المستودع…') }}"></div>
        @include('partials.geo-address', ['id' => 'pa', 'prefix' => ''])
        <div><label class="label" for="pa-contact">{{ __('اسم المستلم') }}</label><input id="pa-contact" name="contact_name" class="input" maxlength="100"></div>
        <div><label class="label" for="pa-phone">{{ __('الجوال') }}</label><input id="pa-phone" name="phone" class="input" dir="ltr" inputmode="tel" placeholder="05xxxxxxxx"></div>
        <div class="sm:col-span-2"><label class="label" for="pa-details">{{ __('وصف أو رابط الموقع') }}</label><input id="pa-details" name="details" class="input" maxlength="255" placeholder="{{ __('بجوار…، أو رابط خرائط Google') }}"></div>
        <p id="paErr" class="hidden rounded-xl bg-red-50 p-3 text-sm text-red-700 sm:col-span-2 dark:bg-red-950 dark:text-red-300" role="alert"></p>
    </x-form-dialog>
    {{-- ملاحظة العقد في نافذة منبثقة كما في نقطة البيع (طلب حسن 05/12) --}}
    <dialog id="noteDlg" class="m-auto w-full max-w-md rounded-2xl bg-white p-5 shadow-xl backdrop:bg-black/40 dark:bg-slate-900 dark:text-slate-100" aria-labelledby="noteT">
        <form id="noteForm" class="space-y-3">
            <div class="flex items-center justify-between"><h3 id="noteT" class="text-lg font-bold">{{ __('ملاحظة العقد') }}</h3><button type="button" class="text-slate-400" onclick="this.closest('dialog').close()" aria-label="{{ __('إغلاق') }}">✕</button></div>
            <textarea id="noteInput" rows="4" maxlength="2000" class="input resize-none" placeholder="{{ __('مثل: التسليم عند البوابة، أو رقم طلب العميل') }}"></textarea>
            <p class="text-xs text-slate-500">{{ __('تظهر في العقد المطبوع') }}</p>
            <div class="flex justify-end gap-2"><button type="button" class="btn btn-ghost" onclick="this.closest('dialog').close()">{{ __('إلغاء') }}</button><button class="btn btn-primary">{{ __('حفظ') }}</button></div>
        </form>
    </dialog>
    {{-- خصم السطر (طلب حسن #100) وخصم العقد كله (من الملخص): نسبة أو مبلغ كما في نقطة البيع --}}
    <dialog id="ldDlg" class="m-auto w-full max-w-xs rounded-2xl bg-white p-5 shadow-xl backdrop:bg-black/40 dark:bg-slate-900 dark:text-slate-100" aria-labelledby="ldT">
        <form id="ldForm" class="space-y-3" novalidate>
            <div class="flex items-center justify-between"><h3 id="ldT" class="font-bold">{{ __('خصم على السطر') }}</h3><button type="button" class="text-slate-400" onclick="this.closest('dialog').close()" aria-label="{{ __('إغلاق') }}">✕</button></div>
            <p id="ldName" class="truncate text-sm text-slate-500"></p>
            <div class="grid grid-cols-2 gap-1 rounded-xl bg-slate-100 p-1 dark:bg-slate-800" role="radiogroup" aria-label="{{ __('نوع الخصم') }}" id="ldType">
                <button type="button" role="radio" data-dt="pct" class="{{ $seg }}">{{ __('نسبة %') }}</button>
                <button type="button" role="radio" data-dt="amount" class="{{ $seg }}">{{ __('مبلغ') }}</button>
            </div>
            <input id="ldVal" class="input text-center text-2xl font-bold tabular-nums" inputmode="decimal" dir="ltr" autocomplete="off" aria-label="{{ __('قيمة الخصم') }}">
            <div class="flex flex-wrap gap-1.5" id="ldQuick">@foreach ([5, 10, 15, 20, 25] as $n)<button type="button" class="chip tabular-nums" data-ldq="{{ $n }}">{{ $n }}%</button>@endforeach</div>
            <div class="grid grid-cols-2 gap-2"><button type="button" class="btn btn-ghost" id="ldClear">{{ __('إزالة الخصم') }}</button><button class="btn btn-primary">{{ __('تطبيق') }}</button></div>
        </form>
    </dialog>

    {{-- بعد الإصدار: الفاتورة والعقد وطباعتهما، والباقي للعميل --}}
    <dialog id="done" class="m-auto w-full max-w-md rounded-2xl bg-white p-6 text-center shadow-xl backdrop:bg-black/40 dark:bg-slate-900 dark:text-slate-100">
        <div class="text-lg font-bold" id="dTitle"></div>
        <div id="dChange" class="mt-2 hidden text-3xl font-bold text-emerald-600"></div>
        <div class="mt-4 grid grid-cols-2 gap-2">
            <a id="dInvPrint" target="_blank" class="btn btn-primary">{{ __('طباعة الفاتورة') }}</a>
            <a id="dConPrint" target="_blank" class="btn btn-ghost">{{ __('طباعة العقد') }}</a>
            <a id="dInvShow" class="btn btn-ghost">{{ __('عرض الفاتورة') }}</a>
            <a id="dConShow" class="btn btn-ghost">{{ __('فتح العقد') }}</a>
        </div>
        <button type="button" class="btn btn-ghost mt-4 w-full" onclick="document.getElementById('done').close()">{{ __('عقد جديد') }} <kbd class="kbd">Esc</kbd></button>
    </dialog>
    @endif

    @if ($menuOn && ! $c)
    {{-- طلبات منيو التأجير (TAS-3005): «فتح في عقد» يحمّل العميل والفترة والمعدات والخدمات في تبويب، ثم الدفع كالمعتاد --}}
    <dialog id="reqDlg" class="m-auto w-full max-w-2xl rounded-2xl bg-white p-5 shadow-xl backdrop:bg-black/40 dark:bg-slate-900 dark:text-slate-100" aria-labelledby="reqT">
        <div class="mb-3 flex items-center justify-between"><h3 id="reqT" class="text-lg font-bold">{{ __('طلبات منيو التأجير') }}</h3><button type="button" class="text-slate-400" onclick="this.closest('dialog').close()" aria-label="{{ __('إغلاق') }}">✕</button></div>
        <div id="reqList" class="max-h-[70vh] space-y-2 overflow-y-auto" aria-live="polite"></div>
    </dialog>
    @endif

    {{-- شاشات «العقود» (عقود الإيجار، وتقويم التوفر، والمعدات وأسعارها) في نافذة فوق نقطة التأجير (TAS-3039): الصفحة نفسها في إطار بلا قائمة ولا رأس
         (html.in-frame)، ويكمل الموظف منها ثم يغلقها فيُحدَّث التوفر (وبعد المعدات تُحمَّل الأسعار من جديد). Ctrl/⌘ يفتح الرابط في تبويب كالمعتاد --}}
    <dialog id="frameDlg" class="m-auto flex h-[min(92dvh,60rem)] w-[min(96vw,80rem)] max-w-none flex-col overflow-hidden rounded-2xl bg-slate-50 p-0 shadow-xl backdrop:bg-black/40 [&:not([open])]:hidden dark:bg-slate-950 dark:text-slate-100" aria-labelledby="frameT">
        <div class="flex shrink-0 items-center justify-between gap-3 border-b border-slate-200 bg-white px-4 py-2.5 dark:border-slate-800 dark:bg-slate-900">
            <h3 id="frameT" class="min-w-0 truncate font-bold"></h3>
            <div class="flex shrink-0 items-center gap-1">
                <a id="frameTab" href="#" class="btn btn-ghost !px-2.5 !py-1 text-xs" title="{{ __('فتح في تبويب') }}">{{ __('فتح في تبويب') }}</a>
                <button type="button" class="grid size-8 place-items-center rounded-lg text-slate-400 hover:bg-slate-100 hover:text-slate-900 dark:hover:bg-slate-800 dark:hover:text-white" onclick="this.closest('dialog').close()" aria-label="{{ __('إغلاق') }}">✕</button>
            </div>
        </div>
        <iframe id="frameBox" class="min-h-0 w-full flex-1 border-0 bg-slate-50 dark:bg-slate-950" title=""></iframe>
    </dialog>
    @include('rentals.partials.pos-contracts')

 @unless ($c)
    @if ($canItems)
    {{-- معدة جديدة من البحث (طلب حسن 09/12): الأساسيات هنا وتدخل العقد مباشرة، والإعداد الكامل (الصور والملحقات ووحدات المدة) في «المعدات وأسعارها» --}}
    <dialog id="niDlg" class="m-auto w-full max-w-lg rounded-2xl bg-white p-0 shadow-xl backdrop:bg-black/40 dark:bg-slate-900 dark:text-slate-100" aria-labelledby="niT">
        <form id="niForm" class="flex max-h-[90dvh] flex-col" novalidate>
            <div class="flex items-center justify-between gap-3 border-b border-slate-200 px-5 py-4 dark:border-slate-800">
                <div class="min-w-0"><h3 id="niT" class="text-lg font-bold">{{ __('معدة جديدة') }}</h3><p class="text-xs text-slate-500">{{ __('تُحفظ في المعدات وتُضاف إلى العقد الحالي.') }}</p></div>
                <button type="button" class="text-slate-400" onclick="this.closest('dialog').close()" aria-label="{{ __('إغلاق') }}">✕</button>
            </div>
            <div class="grid min-h-0 gap-3 overflow-y-auto px-5 py-4 sm:grid-cols-2">
                <div class="sm:col-span-2"><label class="label" for="ni-name">{{ __('الاسم') }}</label><input id="ni-name" name="name" class="input" required maxlength="150"><p class="mt-1 hidden text-xs text-rose-600" data-ni-err="name"></p></div>
                <div class="sm:col-span-2"><label class="label" for="ni-cat">{{ __('التصنيف') }}</label><input id="ni-cat" name="category" class="input" maxlength="80" list="ni-cats">
                    <datalist id="ni-cats">@foreach (collect($items)->pluck('cat')->filter()->unique() as $cat)<option value="{{ $cat }}">@endforeach</datalist></div>
                @foreach (['day', 'week', 'month'] as $p)
                    <div><label class="label" for="ni-{{ $p }}">{{ __('سعر :period', ['period' => \App\Models\RentalItem::periodLabel($p)]) }}</label><input id="ni-{{ $p }}" name="rate_{{ $p }}" type="number" min="0" step="0.01" class="input tabular-nums" dir="ltr" inputmode="decimal">@if ($p === 'day')<p class="mt-1 hidden text-xs text-rose-600" data-ni-err="rate_day"></p>@endif</div>
                @endforeach
                <div><label class="label" for="ni-dep">{{ __('التأمين لكل قطعة') }}</label><input id="ni-dep" name="deposit" type="number" min="0" step="0.01" class="input tabular-nums" dir="ltr" value="0" inputmode="decimal"></div>
                <fieldset class="sm:col-span-2">
                    <legend class="label">{{ __('القطع') }}</legend>
                    <div class="flex flex-wrap gap-1.5">@foreach (\App\Models\RentalItem::TRACKING as $k => $l)<label class="chip cursor-pointer has-[:checked]:border-slate-900 has-[:checked]:bg-slate-900 has-[:checked]:text-white dark:has-[:checked]:border-white dark:has-[:checked]:bg-white dark:has-[:checked]:text-slate-900"><input type="radio" name="tracking" value="{{ $k }}" class="sr-only" @checked($k === 'quantity')>{{ __($l) }}</label>@endforeach</div>
                </fieldset>
                <div data-ni="quantity"><label class="label" for="ni-qty">{{ __('عدد القطع') }}</label><input id="ni-qty" name="quantity" type="number" min="1" class="input tabular-nums" dir="ltr" value="1"><p class="mt-1 hidden text-xs text-rose-600" data-ni-err="quantity"></p></div>
                <div class="hidden sm:col-span-2" data-ni="serial"><label class="label" for="ni-ser">{{ __('الأرقام التسلسلية (رقم في كل سطر)') }}</label><textarea id="ni-ser" name="serials" rows="3" class="input" dir="ltr" placeholder="GEN-001&#10;GEN-002"></textarea><p class="mt-1 hidden text-xs text-rose-600" data-ni-err="serials"></p></div>
                <p class="hidden sm:col-span-2 rounded-xl bg-rose-50 p-3 text-sm text-rose-700 dark:bg-rose-950 dark:text-rose-300" data-ni-err="_"></p>
            </div>
            <div class="flex flex-wrap items-center gap-2 border-t border-slate-200 px-5 py-3 dark:border-slate-800">
                <a href="{{ route('rentals.items') }}" id="niFull" class="me-auto text-sm text-slate-500 underline-offset-4 hover:text-slate-900 hover:underline dark:hover:text-white">{{ __('الإعداد الكامل للمعدة') }}</a>
                <button type="button" class="btn btn-ghost" onclick="this.closest('dialog').close()">{{ __('إلغاء') }}</button>
                <button type="submit" class="btn btn-primary" id="niSave">{{ __('حفظ وإضافة للعقد') }}</button>
            </div>
        </form>
    </dialog>
    @endif
    {{-- العقود المعلقة (طلب حسن #99): على هذا الجهاز لكل صندوق، كما في نقطة البيع --}}
    <dialog id="parkDlg" class="m-auto w-full max-w-lg rounded-2xl bg-white p-5 shadow-xl backdrop:bg-black/40 dark:bg-slate-900 dark:text-slate-100" aria-labelledby="pkT">
        <div class="mb-3 flex items-center justify-between"><h3 id="pkT" class="text-lg font-bold">{{ __('العقود المعلقة') }}</h3><button type="button" class="text-slate-400" onclick="this.closest('dialog').close()" aria-label="{{ __('إغلاق') }}">✕</button></div>
        <div id="parkList" class="max-h-[60vh] space-y-2 overflow-y-auto"></div>
    </dialog>
    @endunless

    <dialog id="keysDlg" class="m-auto w-full max-w-md rounded-2xl bg-white p-5 shadow-xl backdrop:bg-black/40 dark:bg-slate-900 dark:text-slate-100" aria-labelledby="keysT">
        <div class="mb-3 flex items-center justify-between"><h3 id="keysT" class="text-lg font-bold">{{ __('اختصارات لوحة المفاتيح') }}</h3><button type="button" class="text-slate-400" onclick="this.closest('dialog').close()" aria-label="{{ __('إغلاق') }}">✕</button></div>
        <dl class="grid grid-cols-[auto_minmax(0,1fr)] gap-x-4 gap-y-2 text-sm">
            @foreach ([['F2 · Alt+S', 'البحث / المسح'], ['F3 · Alt+C', 'اختيار العميل'], ['F4', 'نافذة الدفع'], ['Alt+N', 'عقد جديد في تبويب'], ['F6 · Alt+H', 'تعليق العقد'], ['F7 · Alt+L', 'العقود المعلقة'], ['Alt+1..8', 'التنقل بين العقود المفتوحة'], ['Alt+R', 'العقود (تسليم، تمديد، إرجاع)'], ['Alt+D', 'خصم على العقد'], ['Alt+P', 'طباعة آخر فاتورة'], ['+ / −', 'زيادة/إنقاص آخر سطر'], ['Ctrl + Delete', 'مسح العقد كاملًا'], ['Esc', 'إغلاق النافذة'], ['F1 · ?', 'اختصارات لوحة المفاتيح']] as [$k, $label])
                <dt><kbd class="kbd whitespace-nowrap">{{ $k }}</kbd></dt><dd>{{ __($label) }}</dd>
            @endforeach
        </dl>
    </dialog>

    @unless ($c)
    @include('partials.na-pin-js')
    <script>
    window.RP = (() => {
        const ITEMS = @js($items), LOCS = @js($locations), REG = @js($register->public_id ?? $register->id), KEY = 'rentalTabs:' + {{ $register->id }}, MAX_TABS = 8;
        const PREVIEW = @js(route('rentals.pos.preview', $register)), CHECKOUT = @js(route('rentals.pos.checkout', $register)), AVAIL = @js(route('rentals.pos.availability'));
        const FUL = {now: __('يستلمه الآن'), later: __('يستلمه لاحقًا'), delivery: __('توصيل'), location: __('من موقع آخر')};
        const $ = (id) => document.getElementById(id);
        // المدة بالأيام (طلب حسن 05/12): «77 يومًا»، والساعات الباقية إن لم تكن أيامًا كاملة، بتمييز العدد العربي
        const countOf = (n, one, two, few, many) => n === 1 ? one : n === 2 ? two : (n % 100 >= 3 && n % 100 <= 10) ? few.replace(':n', n) : many.replace(':n', n);
        const spanText = (hours) => {
            const d = Math.floor(hours / 24), h = Math.round(hours - d * 24);
            const days = d ? countOf(d, __('يوم واحد'), __('يومان'), __(':n أيام'), __(':n يومًا')) : '', hrs = h ? countOf(h, __('ساعة واحدة'), __('ساعتان'), __(':n ساعات'), __(':n ساعة')) : '';
            return days && hrs ? __(':a و:b').replace(':a', days).replace(':b', hrs) : days || hrs || countOf(0, '', '', '', __(':n ساعة'));
        };
        const money = (n) => (Math.round((+n || 0) * 100) / 100).toLocaleString('en-US', {minimumFractionDigits: 2, maximumFractionDigits: 2});
        const esc = (s) => String(s ?? '').replace(/[&<>"']/g, (c) => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'}[c]));
        const byId = Object.fromEntries(ITEMS.map((i) => [i.id, i]));
        let hintFor = null; // آخر معدة أُضيفت ولها ملحقات (TAS-3019)
        const pad = (n) => String(n).padStart(2, '0');
        const local = (d) => `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}T${pad(d.getHours())}:${pad(d.getMinutes())}`;
        const startAt = () => { const d = new Date(); d.setSeconds(0, 0); d.setMinutes(Math.ceil(d.getMinutes() / 15) * 15); return d; };
        const blank = (n) => { const f = startAt(); return {id: Date.now() + Math.random(), n, cart: [], party: '', from: local(f), to: local(new Date(f.getTime() + 24 * 3600e3)), dn: 1, du: 24, disc: '', dt: 'amount', sec: '', addr: '', addrId: '', fee: '', notes: '', svc: [], idv: {}, idParty: '', req: null}; };
        const TOUCH = @js($touch), PAY_REQ = @js($contractPayment !== 'optional'), KINDS = @js($kinds), ACCS = @js($accounts->map(fn ($a) => ['id' => $a->id, 'name' => $a->name, 'type' => $a->type])->values());
        const ADDR = @js(route('pos.addresses', ['party' => '__P__'])), ADDR_NEW = @js(route('pos.addresses.store', ['party' => '__P__']));
        // التسعير بيوم أو أسبوع أو شهر فقط (طلب حسن #102)، والافتراضي يوم
        const PERIODS = ['day', 'week', 'month'];
        const defPeriod = (it) => it.pricing.day ? 'day' : (PERIODS.find((k) => it.pricing[k]) || 'auto');
        const IDF = @js($idFields), REQS = @js($menuOn ? route('rentals.requests', ['register' => $register->id]) : null), PARTY_ID = @js(route('rentals.party-identity'));

        // التابات: كل تبويب عقد مستقل (السلة والعميل والفترة والتعديلات)، محفوظة في الجلسة لكل صندوق
        let tabs;
        try { tabs = JSON.parse(sessionStorage.getItem(KEY) || 'null'); } catch { tabs = null; }
        if (!tabs?.list?.length) tabs = {cur: 0, list: [blank(1)]};
        tabs.list.forEach((t) => {
            t.cart = (t.cart || []).filter((l) => byId[l.id]);
            t.cart.forEach((l) => { if (!PERIODS.includes(l.period) && defPeriod(byId[l.id]) !== 'auto') l.period = defPeriod(byId[l.id]); });
            if (![24, 168, 720].includes(+t.du)) { t.du = 24; t.dn = 1; }
        });
        let T = tabs.list[Math.min(tabs.cur, tabs.list.length - 1)] || tabs.list[0];
        let avail = {}, pv = null, cat = '', hit = -1, lastInvoice = sessionStorage.getItem(KEY + ':last') || '';
        const save = () => { tabs.cur = tabs.list.indexOf(T); sessionStorage.setItem(KEY, JSON.stringify(tabs)); };
        const qtyOf = (l) => byId[l.id].serial && l.unit ? 1 : (+l.qty || 1);
        const free = (id) => avail[id]?.available ?? byId[id].fleet;
        const inCart = (id) => T.cart.filter((l) => l.id === id).reduce((s, l) => s + qtyOf(l), 0);

        function renderTabs() {
            $('invTabs').innerHTML = tabs.list.map((t, i) => {
                const on = t === T, amt = t === T && pv ? pv.total : null, lines = t.cart.length;
                return `<span class="inv-tab ${on ? 'inv-tab-on' : ''}"><button type="button" role="tab" aria-selected="${on}" data-tab-go="${i}" title="Alt+${i + 1}">${__('عقد')} ${t.n}${lines ? ` <span class="inv-tab-amt tabular-nums">${amt != null ? money(amt) : lines}</span>` : ''}</button>${tabs.list.length > 1 ? `<button type="button" data-tab-close="${i}" class="inv-tab-x" aria-label="${__('إغلاق')} ${t.n}">✕</button>` : ''}</span>`;
            }).join('') + (tabs.list.length < MAX_TABS ? `<button type="button" data-tab-new class="inv-tab-new" title="Alt+N">${__('+ عقد')}</button>` : '');
        }
        function newTab() {
            if (tabs.list.length >= MAX_TABS) return toast(__('أقصى عدد للعقود المفتوحة :n.').replace(':n', MAX_TABS), 'warning');
            T = blank(Math.max(...tabs.list.map((t) => t.n)) + 1); tabs.list.push(T); load();
        }
        function goTab(i) { if (tabs.list[i]) { T = tabs.list[i]; load(); } }
        function closeTab(i) {
            const t = tabs.list[i]; if (!t) return;
            if (t.cart.length && !confirm(__('إغلاق العقد :n وحذف سلته؟').replace(':n', t.n))) return;
            tabs.list.splice(i, 1); if (!tabs.list.length) tabs.list.push(blank(1));
            if (!tabs.list.includes(T)) T = tabs.list[Math.max(0, i - 1)];
            load();
        }
        $('invTabs').addEventListener('click', (e) => {
            const g = e.target.closest('[data-tab-go]'), x = e.target.closest('[data-tab-close]');
            if (x) return closeTab(+x.dataset.tabClose);
            if (g) return goTab(+g.dataset.tabGo);
            if (e.target.closest('[data-tab-new]')) newTab();
        });

        // التبويب الحالي إلى الشاشة: الفترة والعميل، ثم التوفر والمعاينة
        function load() {
            $('rp-from').value = T.from; $('rp-to').value = T.to; $('rp-n').value = T.dn || 1;
            if ([...$('rp-unit').options].some((o) => +o.value === +T.du)) $('rp-unit').value = T.du;
            const sel = $('party'); sel.value = T.party || ''; sel.dispatchEvent(new Event('change', {bubbles: true}));
            pv = null; avail = {}; hintFor = null; render(); refresh();
        }

        // ── البطاقات ──
        const cats = [...new Set(ITEMS.map((i) => i.cat).filter(Boolean))];
        if (cats.length > 1) $('tileCats').innerHTML = [['', __('الكل')], ...cats.map((c) => [c, c])].map(([k, l]) => `<button type="button" role="tab" data-cat="${esc(k)}" class="tile-cat ${k === '' ? 'tile-cat-on' : ''}" aria-selected="${k === ''}">${esc(l)}</button>`).join('');
        else $('tileCats').hidden = true;
        $('tileCats').addEventListener('click', (e) => { const b = e.target.closest('[data-cat]'); if (!b) return; cat = b.dataset.cat; $('tileCats').querySelectorAll('[data-cat]').forEach((x) => { x.classList.toggle('tile-cat-on', x === b); x.setAttribute('aria-selected', x === b); }); renderTiles(); });
        // صور بطاقات الأصناف (TAS-3019): بلا صورة لأي معدة تبقى البطاقات مضغوطة
        const withArt = ITEMS.some((i) => i.img);
        function renderTiles() {
            $('tiles').innerHTML = ITEMS.filter((i) => !cat || i.cat === cat).map((i) => {
                const left = free(i.id) - inCart(i.id), a = avail[i.id], st = left > 0 ? (left <= 1 ? 'low' : 'on') : 'out';
                const stTxt = left > 0 ? __('متاح :n').replace(':n', left) : __('غير متاح');
                return `<button type="button" class="ptile" data-add="${i.id}" data-st="${st}" ${left > 0 ? '' : 'aria-disabled="true"'}>
                    ${withArt ? `<span class="ptile-art${i.img ? '' : ' ptile-ph'}">${i.img ? `<img src="${esc(i.img)}" alt="" loading="lazy">` : `<span aria-hidden="true">${esc(i.name.trim().charAt(0))}</span>`}</span>` : ''}
                    ${inCart(i.id) ? `<span class="ptile-count">${inCart(i.id)}</span>` : ''}
                    <span class="ptile-body"><span class="ptile-name ${inCart(i.id) ? 'pe-5' : ''}">${esc(i.name)}</span>
                    <span class="ptile-st" data-st="${st === 'on' ? '' : st}">${stTxt}</span>
                    <span class="ptile-foot"><span class="min-w-0 truncate text-[11px] text-slate-500">${a?.breakdown ? esc(a.breakdown) : ''}</span><span class="ptile-price">${a?.amount != null ? money(a.amount) : '—'}</span></span></span></button>`;
            }).join('');
        }
        $('tiles').addEventListener('click', (e) => { const b = e.target.closest('[data-add]'); if (b) add(+b.dataset.add); });

        // ── السلة ──
        // لا متاح (طلب حسن #67): يُعاد طلب التوفر من الخادم قبل التنبيه (لا يُحكم ببيانات قديمة)، والرسالة تفرّق بين «كله في السلة» و«محجوز في الفترة»
        const busyMsg = (id) => inCart(id) > 0
            ? __('كل المتاح من «:name» في هذه الفترة (:n) في السلة.').replace(':name', byId[id].name).replace(':n', free(id))
            : __('«:name» محجوز أو مؤجَّر كله في هذه الفترة. غيّر الفترة أو راجع تقويم التوفر.').replace(':name', byId[id].name);
        async function add(id, unit = null) {
            const it = byId[id]; if (!it) return;
            if (free(id) - inCart(id) <= 0) { await refresh(); if (free(id) - inCart(id) <= 0) return toast(busyMsg(id), 'warning'); }
            const per = defPeriod(it), same = !it.serial && !unit && T.cart.find((l) => l.id === id && l.period === per && !l.dv && (l.ful || 'now') === 'now');
            same ? same.qty = (+same.qty || 1) + 1 : T.cart.push({id, qty: 1, period: per, unit, ful: 'now', loc: '', dv: 0, dk: 'pct'});
            if ((it.acc || []).length) hintFor = id;
            changed();
        }
        // الملحقات المقترحة (TAS-3019): ما لم يُضف بعد من ملحقات آخر معدة أُضيفت، بزر إضافة لكل ملحق
        function accHint() {
            const it = hintFor && byId[hintFor], acc = it && inCart(it.id) ? (it.acc || []).filter((a) => byId[a] && !inCart(a)) : [];
            $('accHint').hidden = !acc.length;
            $('accHint').innerHTML = acc.length ? `<span class="text-xs font-medium text-slate-500">${esc(__('يُستأجر مع «:name» عادة').replace(':name', it.name))}</span>`
                + acc.map((a) => `<button type="button" class="chip" data-acc-add="${a}">+ ${esc(byId[a].name)}</button>`).join('')
                + `<button type="button" class="ms-auto grid size-7 place-items-center rounded-full text-slate-400 hover:bg-slate-100 hover:text-slate-700 dark:hover:bg-slate-800" data-acc-x aria-label="${__('إخفاء')}">✕</button>` : '';
        }
        $('accHint').addEventListener('click', (e) => {
            const b = e.target.closest('[data-acc-add]');
            if (b) add(+b.dataset.accAdd); else if (e.target.closest('[data-acc-x]')) { hintFor = null; accHint(); }
        });
        function periodSel(l, i) {
            const it = byId[l.id];
            const opts = PERIODS.filter((k) => it.pricing[k]);
            if (!opts.length) return `<span class="text-xs text-slate-500">${__('أوفر سعر')}</span>`;
            return `<select class="input !h-8 min-w-32 !py-0 text-xs" data-f="period" data-i="${i}" aria-label="${__('التسعير')}">${opts.map((k) => `<option value="${k}" ${l.period === k ? 'selected' : ''}>${__('بـ:unit').replace(':unit', esc(it.pricing[k].label))} · ${money(it.pricing[k].price)}</option>`).join('')}</select>`;
        }
        function fulSel(l, i) {
            const cur = l.ful === 'location' ? 'loc:' + l.loc : (l.ful || 'now');
            const opts = ['now', 'later', 'delivery'].map((k) => `<option value="${k}" ${cur === k ? 'selected' : ''}>${FUL[k]}</option>`).join('')
                + (LOCS.length ? `<optgroup label="${__('من موقع آخر')}">${LOCS.map((x) => `<option value="loc:${x.id}" ${cur === 'loc:' + x.id ? 'selected' : ''}>${esc(x.name)}${x.branch ? ' · ' + esc(x.branch) : ''}</option>`).join('')}</optgroup>` : '');
            return `<select data-f="ful" data-i="${i}" aria-label="${__('الاستلام')}" class="pos-ful max-w-full @3xl:max-w-44 ${cur === 'now' ? '' : 'is-set'}">${opts}</select>`;
        }
        function render() {
            const lines = pv?.lines || [];
            $('empty').hidden = T.cart.length > 0;
            $('cart').innerHTML = T.cart.map((l, i) => {
                const it = byId[l.id], q = qtyOf(l), p = lines[i];
                const units = it.serial ? `<select class="input mt-1 !h-8 !py-0 text-xs" data-f="unit" data-i="${i}" aria-label="${__('القطعة')}"><option value="">${__('أول قطعة متاحة')}</option>${it.units.filter((u) => !avail[it.id] || avail[it.id].units.includes(u.id) || +l.unit === u.id).map((u) => `<option value="${u.id}" ${+l.unit === u.id ? 'selected' : ''}>${esc(u.serial)}</option>`).join('')}</select>` : '';
                const stepper = it.serial && l.unit ? `<span class="tabular-nums">1</span>` : `<div class="inline-flex items-center rounded-lg border border-slate-200 dark:border-slate-700"><button type="button" class="px-2.5 py-1" data-step="-1" data-i="${i}" aria-label="−">−</button><span class="min-w-8 text-center tabular-nums">${q}</span><button type="button" class="px-2.5 py-1" data-step="1" data-i="${i}" aria-label="+">+</button></div>`;
                return `<tr data-row="${i}">
                    <td class="tabular-nums text-slate-400 @max-3xl:hidden">${i + 1}</td>
                    <td class="min-w-0 @max-3xl:order-1"><b class="text-sm">${esc(it.name)}</b><span class="block text-xs text-slate-500">${p ? esc(p.breakdown) + ' · ' + money(p.unit_rent) + ' / ' + __('قطعة') : ''}${it.deposit ? ` · ${__('تأمين')} <bdi dir="ltr">${money(it.deposit * q)}</bdi>` : ''}</span>${units}
                        <button type="button" data-ld="${i}" class="mt-1 rounded-md px-1.5 py-0.5 text-xs font-semibold ${l.dv ? 'bg-emerald-50 text-emerald-700 dark:bg-emerald-950 dark:text-emerald-300' : 'text-slate-500 hover:bg-slate-100 hover:text-slate-900 dark:hover:bg-slate-800 dark:hover:text-white'}">${l.dv ? __('خصم') + ' ' + (l.dk === 'pct' ? `<bdi dir="ltr">${l.dv}%</bdi>` : money(l.dv)) : __('+ خصم')}</button></td>
                    <td class="@max-3xl:order-3">${periodSel(l, i)}</td>
                    <td class="text-center @max-3xl:order-4">${stepper}</td>
                    <td class="@max-3xl:order-5">${fulSel(l, i)}</td>
                    <td class="text-end font-semibold tabular-nums @max-3xl:order-6">${p ? (p.discount > 0 ? `<s class="block text-xs font-normal text-slate-400">${money(p.amount)}</s>` : '') + money(p.amount - (p.discount || 0)) : '—'}</td>
                    <td class="text-end @max-3xl:order-2 @max-3xl:self-start"><button type="button" class="text-slate-400 hover:text-rose-600" data-del="${i}" aria-label="${__('حذف')}">✕</button></td></tr>`;
            }).join('');
            totals(); renderTiles(); renderTabs(); accHint(); save();
        }
        function totals() {
            const t = pv || {rent: 0, discount: 0, delivery: 0, vat: 0, total: 0, security: 0};
            $('tRent').textContent = money(t.rent); $('tDisc').textContent = '−' + money(t.discount); $('tDel').textContent = money(t.delivery);
            $('tDiscRow').classList.toggle('hidden', !(t.discount > 0)); $('tDiscRow').classList.toggle('flex', t.discount > 0);
            $('tDelRow').classList.toggle('hidden', !(t.delivery > 0)); $('tDelRow').classList.toggle('flex', t.delivery > 0);
            $('tSet').textContent = money(t.setup || 0); $('tSetRow').classList.toggle('hidden', !(t.setup > 0)); $('tSetRow').classList.toggle('flex', t.setup > 0);
            $('tVat').textContent = money(t.vat); $('tTotal').textContent = $('rpBarTotal').textContent = money(t.total); $('tSec').textContent = money(t.security);
            $('rpBarCount').textContent = T.cart.length ? '(' + T.cart.length + ')' : '';
            // خصم العقد وملاحظته في الملخص
            const cd = +T.disc > 0, nt = (T.notes || '').trim();
            $('cdBtn').innerHTML = cd ? __('خصم العقد') + ' <span aria-hidden="true">✎</span>' : __('+ خصم');
            $('cdVal').textContent = cd ? (T.dt === 'pct' ? '−' + (+T.disc) + '%' : '−' + money(+T.disc)) : '';
            $('cdVal').classList.toggle('hidden', !cd); $('cdX').classList.toggle('hidden', !cd);
            $('noteAdd').hidden = !!nt; $('noteShow').classList.toggle('hidden', !nt); $('noteShow').classList.toggle('flex', !!nt); $('noteText').textContent = nt;
        }
        $('cart').addEventListener('click', (e) => {
            const d = e.target.closest('[data-del]'), s = e.target.closest('[data-step]'), ld = e.target.closest('[data-ld]');
            if (ld) return lineDisc(+ld.dataset.ld);
            if (d) { T.cart.splice(+d.dataset.del, 1); changed(); }
            if (s) step(+s.dataset.i, +s.dataset.step);
        });
        function step(i, by) {
            const l = T.cart[i]; if (!l) return;
            if (by > 0 && free(l.id) - inCart(l.id) <= 0) return toast(busyMsg(l.id), 'warning');
            const next = (+l.qty || 1) + by; next < 1 ? T.cart.splice(i, 1) : l.qty = next; changed();
        }
        $('cart').addEventListener('change', (e) => {
            const f = e.target.dataset.f, l = T.cart[+e.target.dataset.i]; if (!f || !l) return;
            if (f === 'ful') { const v = e.target.value; l.ful = v.startsWith('loc:') ? 'location' : v; l.loc = v.startsWith('loc:') ? v.slice(4) : ''; }
            else l[f] = e.target.value;
            changed();
        });

        // ── الفترة: من وإلى، أو عدد × وحدة ──
        const span = () => { const f = new Date($('rp-from').value); if (isNaN(f)) return; $('rp-to').value = local(new Date(f.getTime() + (+$('rp-n').value || 1) * (+$('rp-unit').value) * 3600e3)); };
        $('rp-n').addEventListener('input', () => { span(); periodChanged(); });
        $('rp-unit').addEventListener('change', () => { span(); periodChanged(); });
        $('rp-from').addEventListener('change', () => { span(); periodChanged(); });
        $('rp-to').addEventListener('change', periodChanged);
        function periodChanged() { T.from = $('rp-from').value; T.to = $('rp-to').value; T.dn = +$('rp-n').value || 1; T.du = +$('rp-unit').value; save(); refresh(); }

        // التوفر والأسعار لكل المعدات بطلب واحد، ثم معاينة السلة من الخادم (السعر والضريبة كما ستصدر الفاتورة)
        let aSeq = 0, pSeq = 0, pTimer = null, spanH = 0;
        async function refresh() {
            const my = ++aSeq, from = T.from, to = T.to;
            if (!from || !to) return;
            const res = await fetch(AVAIL + '?' + new URLSearchParams({from, to}), {headers: {Accept: 'application/json'}}).catch(() => null);
            const j = res ? await res.json().catch(() => ({})) : {};
            if (my !== aSeq) return;
            if (!res?.ok) { avail = {}; $('rpSpan').textContent = j.error || __('تحقق من الفترة.'); $('rpSpan').classList.add('text-rose-600'); }
            else { avail = j.items; spanH = +j.hours || 0; $('rpSpan').classList.remove('text-rose-600'); $('rpSpan').textContent = __('المدة :n · التوفر والأسعار للفترة المختارة.').replace(':n', spanText(j.hours)); }
            renderTiles(); preview();
            if (!$('hits').classList.contains('hidden')) renderHits(); // قائمة البحث المفتوحة تأخذ أسعار الفترة بعد وصولها (TAS-3072)
        }
        function payload(extra = {}) {
            return {party_id: T.party || null, starts_at: T.from, ends_at: T.to, discount: T.disc || 0, discount_type: T.dt || 'amount', security_amount: T.sec === '' ? null : T.sec,
                address_id: T.addrId || null, delivery_address: T.addrId ? null : (T.addr || null), delivery_fee: T.fee || 0, notes: T.notes || null, services: T.svc || [], request_id: T.req || null,
                identity: T.party && IDF.length && T.idParty === T.party ? Object.fromEntries(IDF.map((f) => [f.key, (T.idv || {})[f.key] || ''])) : null,
                lines: T.cart.map((l) => ({item_id: l.id, quantity: qtyOf(l), period: l.period, unit_id: l.unit || null, fulfilment: l.ful || 'now', location_id: l.ful === 'location' ? +l.loc : null, discount: l.dv || 0, discount_type: l.dk || 'pct'})), ...extra};
        }
        const post = (url, body) => fetch(url, {method: 'POST', headers: {'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content}, body: JSON.stringify(body)});
        function preview() {
            clearTimeout(pTimer);
            if (!T.cart.length) { pv = null; showErr(''); render(); return; }
            pTimer = setTimeout(async () => {
                const my = ++pSeq, res = await post(PREVIEW, payload()).catch(() => null), j = res ? await res.json().catch(() => ({})) : {};
                if (my !== pSeq) return;
                if (res?.ok) { pv = j; showErr(''); } else { pv = null; showErr(j.error || j.message || __('تعذر الاتصال بالخادم.')); }
                render(); if ($('payDlg').open) syncPay();
            }, 180);
        }
        const showErr = (m) => { $('err').textContent = m; $('err').classList.toggle('hidden', !m); };
        function changed() { save(); render(); preview(); }

        // ── العميل ──
        const pickParty = () => $('party-pk')?.click();
        $('party').addEventListener('change', () => { if (T.party !== $('party').value) { T.party = $('party').value; T.addrId = ''; save(); } totals(); loadIdentity(); if ($('payDlg').open) { shipLoad(); syncPay(); } });
        // بيانات الهوية من ملف العميل عند اختياره (ما كتبه الكاشير لهذا العميل في التبويب يبقى)
        async function loadIdentity() {
            if (!IDF.length || !T.party || T.idParty === T.party) return fillIdentity();
            const t = T, pid = T.party, j = await fetch(PARTY_ID + '?party=' + pid, {headers: {Accept: 'application/json'}}).then((r) => r.ok ? r.json() : null).catch(() => null);
            if (!j || t.party !== pid) return;
            t.idv = {...j.values, ...(t.idParty === '' && t.req ? t.idv : {})}; t.idParty = pid; save(); fillIdentity();
        }
        function fillIdentity() { document.querySelectorAll('[data-idk]').forEach((i) => i.value = (T.idv || {})[i.dataset.idk] || ''); }
        document.querySelectorAll('[data-idk]').forEach((i) => i.addEventListener('input', () => { T.idv = {...(T.idv || {}), [i.dataset.idk]: i.value}; save(); }));
        document.querySelectorAll('#qSvc input').forEach((c) => c.addEventListener('change', () => { T.svc = [...document.querySelectorAll('#qSvc input:checked')].map((x) => x.value); save(); preview(); }));

        // ── البحث كنقطة البيع (TAS-3232): بالاسم أو رمز الصنف أو الباركود أو الرقم التسلسلي، وصف لكل معدة بصورتها ورمزها وتوفرها وسعر الفترة.
        // «3*سقالة» أو «3 × سقالة» يضيف ثلاثًا. الإضافة تغلق القائمة وتُفرغ الخانة ويبقى التركيز فيها، وبلا نتيجة: «+ إضافة معدة جديدة» لمن يملك الصلاحية.
        const scan = $('scan'), CAN_ITEMS = @js($canItems), NEW_ITEM = @js(route('rentals.items'));
        const norm = (v) => String(v || '').trim().toLowerCase();
        const splitQty = (raw) => { const m = String(raw).match(/^\s*(\d{1,3})\s*[*×xX]\s*(.*)$/); return m && m[2].trim() ? {n: Math.max(1, +m[1]), q: m[2]} : {n: 1, q: raw}; };
        const codeOf = (i, v) => norm(i.sku) === v || (i.codes || []).some((c) => norm(c) === v);
        const serialOf = (v) => { for (const i of ITEMS) { const u = i.units.find((x) => norm(x.serial) === v); if (u) return {i, u}; } return null; };
        const matches = (v) => {
            v = norm(v); if (!v) return [];
            const exact = ITEMS.filter((i) => codeOf(i, v)); if (exact.length) return exact;
            const words = v.split(/\s+/);
            const score = (i) => { const n = norm(i.name); return n.startsWith(v) ? 0 : n.includes(v) ? 1 : 2; };
            return ITEMS.filter((i) => { const hay = [i.name, i.cat, i.sku, ...(i.codes || []), ...i.units.map((u) => u.serial)].map(norm).join(' '); return words.every((w) => hay.includes(w)); })
                .sort((x, y) => score(x) - score(y)).slice(0, 30);
        };
        // خانة فارغة: كل المعدات (عند التركيز أو بالأسهم في وضع لوحة المفاتيح، طلب حسن #67)، وتُغلق بعد كل إضافة
        let hitsAll = false;
        const hitList = () => { const q = splitQty(scan.value).q; return q.trim() ? matches(q) : (hitsAll ? ITEMS.slice(0, 50) : []); };
        function hitRow(i, k) {
            const left = free(i.id) - inCart(i.id), price = avail[i.id]?.amount;
            const sub = [i.sku ? `<span dir="ltr">${esc(i.sku)}</span>` : '', i.cat ? esc(i.cat) : '',
                left > 0 ? `${__('متاح :n').replace(':n', left)}` : `<span class="font-semibold text-rose-600 dark:text-rose-400">${__('غير متاح للفترة')}</span>`,
                i.deposit ? __('تأمين :amount').replace(':amount', money(i.deposit)) : ''].filter(Boolean).join(' · ');
            return `<div role="option" id="hit${k}" data-hit="${i.id}" aria-selected="${k === hit}" class="flex cursor-pointer items-center gap-3 rounded-lg px-3 py-2 ${k === hit ? 'bg-slate-100 dark:bg-slate-800' : 'hover:bg-slate-50 dark:hover:bg-slate-800/60'}">
                ${withArt ? (i.img ? `<img src="${esc(i.img)}" alt="" loading="lazy" class="size-10 shrink-0 rounded-md bg-white object-contain">` : `<div class="flex size-10 shrink-0 items-center justify-center rounded-md bg-slate-100 font-bold text-slate-400 dark:bg-slate-800">${esc(i.name.trim().charAt(0))}</div>`) : ''}
                <div class="min-w-0 flex-1"><div class="truncate font-medium">${esc(i.name)}${i.serial ? ` <span class="badge">${__('بأرقام تسلسلية')}</span>` : ''}</div><div class="truncate text-xs text-slate-500">${sub}</div></div>
                <div class="shrink-0 text-end"><div class="font-bold tabular-nums">${price != null ? money(price) : '—'}</div><div class="text-[10px] text-slate-500">${spanH ? esc(__('لمدة :n').replace(':n', spanText(spanH))) : ''}</div></div>
            </div>`;
        }
        function renderHits() {
            const raw = scan.value.trim(), q = splitQty(raw).q.trim(), list = hitList(), box = $('hits');
            hit = Math.min(Math.max(0, hit), Math.max(0, list.length - 1));
            const open = list.length > 0 || q.length > 1;
            box.classList.toggle('hidden', !open); scan.setAttribute('aria-expanded', open);
            if (!open) return;
            const short = esc(q.length > 24 ? q.slice(0, 24) + '…' : q);
            if (!list.length) {
                box.innerHTML = `<div class="flex flex-wrap items-center justify-between gap-2 px-3 py-2.5 text-sm"><span class="text-slate-500">${__('لا توجد معدة بـ«:q»').replace(':q', esc(q))}</span>${CAN_ITEMS ? `<button type="button" data-new class="btn btn-primary !py-1.5 text-sm">${__('+ إضافة «:q» كمعدة جديدة').replace(':q', short)}</button>` : ''}</div>`;
                return;
            }
            // بنتائج أيضًا: إضافة المكتوب معدةً جديدة في آخر القائمة (طلب حسن 09/12)
            box.innerHTML = list.map(hitRow).join('') + (CAN_ITEMS && q.length > 1 && !list.some((i) => norm(i.name) === norm(q))
                ? `<button type="button" data-new class="mt-1 flex w-full items-center gap-3 rounded-lg border-t border-slate-100 px-3 py-2.5 text-start text-sm font-semibold hover:bg-slate-50 dark:border-slate-800 dark:hover:bg-slate-800/60"><span class="grid size-10 shrink-0 place-items-center rounded-md border border-dashed border-slate-300 text-lg text-slate-500 dark:border-slate-600">+</span>${__('+ إضافة «:q» كمعدة جديدة').replace(':q', short).replace(/^\+\s*/, '')}</button>` : '');
            $('hit' + hit)?.scrollIntoView({block: 'nearest'});
        }
        // معدة جديدة (طلب حسن 09/12): نافذة سريعة بالاسم المكتوب، وبعد الحفظ تدخل المعدات والبطاقات وتُضاف إلى العقد مباشرة
        let quiet = false, quietUntil = 0;
        const ni = $('niDlg'), niForm = $('niForm');
        function newItem(name) {
            scan.value = ''; hitsAll = false; renderHits();
            if (!ni) return;
            niForm.reset(); niErr({}); niTrack();
            niForm.elements.name.value = name;
            $('niFull').href = NEW_ITEM + '?new=' + encodeURIComponent(name);
            ni.showModal(); (name ? niForm.elements.rate_day : niForm.elements.name).focus();
        }
        function niTrack() { const t = niForm?.elements.tracking.value; niForm?.querySelectorAll('[data-ni]').forEach((x) => x.classList.toggle('hidden', x.dataset.ni !== t)); }
        function niErr(errs) {
            niForm?.querySelectorAll('[data-ni-err]').forEach((p) => {
                const k = p.dataset.niErr, m = k === '_' ? Object.entries(errs).filter(([f]) => !niForm.querySelector(`[data-ni-err="${f}"]`)).map(([, v]) => v[0]).join(' ') : errs[k]?.[0];
                p.textContent = m || ''; p.classList.toggle('hidden', !m);
            });
        }
        if (ni) {
            niForm.addEventListener('change', (e) => { if (e.target.name === 'tracking') niTrack(); });
            $('niFull').addEventListener('click', (e) => { ni.close(); frame(e); });
            niForm.addEventListener('submit', async (e) => {
                e.preventDefault();
                const btn = $('niSave'), body = Object.fromEntries(new FormData(niForm)); body.is_active = 1;
                btn.disabled = true; niErr({});
                try {
                    const r = await post(NEW_ITEM, body), j = await r.json().catch(() => ({}));
                    if (r.status === 422) return niErr(j.errors || {_: [j.message]});
                    if (!r.ok || !j.item) return niErr({_: [j.message || __('تعذّر حفظ المعدة.')]});
                    ITEMS.push(j.item); byId[j.item.id] = j.item;
                    quietUntil = performance.now() + 400; ni.close(); toast(j.message, 'success');
                    await refresh(); await add(j.item.id); quiet = true; scan.focus(); quiet = false;
                } catch { niErr({_: [__('لا يوجد اتصال بالخادم.')]}); }
                finally { btn.disabled = false; }
            });
        }
        // بعد الاختيار تُغلق القائمة، والتركيز الذي يعود إلى الخانة لا يفتحها من جديد (طلب حسن 09/12)؛ تُفتح بالنقر أو الكتابة أو الأسهم
        async function pick(id, n = 1, unit = null) {
            scan.value = ''; hitsAll = false; hit = 0; renderHits();
            for (let k = 0; k < n; k++) await add(id, unit);
            quiet = true; scan.focus(); quiet = false;
        }
        scan.addEventListener('input', () => { hit = 0; hitsAll = false; renderHits(); });
        // إغلاق أي نافذة (العميل، والدفع، والمعدة الجديدة…) يعيد المتصفح بعده التركيز إلى الخانة: هذا لا يفتح القائمة (طلب حسن 09/12)
        document.addEventListener('close', () => { quietUntil = performance.now() + 400; }, true);
        ['pointerdown', 'keydown'].forEach((t) => document.addEventListener(t, (e) => { if (e.target.closest?.('dialog')) quietUntil = performance.now() + 1500; }, true));
        scan.addEventListener('focus', (e) => { if (quiet || performance.now() < quietUntil || e.relatedTarget?.closest('dialog') || TOUCH || scan.value.trim()) return; hitsAll = true; hit = 0; renderHits(); });
        scan.addEventListener('click', () => { if (!TOUCH && $('hits').classList.contains('hidden')) { hitsAll = true; renderHits(); } });
        scan.addEventListener('blur', () => setTimeout(() => { if (document.activeElement !== scan) { hitsAll = false; $('hits').classList.add('hidden'); scan.setAttribute('aria-expanded', false); } }, 150));
        $('hits').addEventListener('mousedown', (e) => {
            e.preventDefault();
            if (e.target.closest('[data-new]')) return newItem(splitQty(scan.value).q.trim());
            const b = e.target.closest('[data-hit]'); if (b) pick(+b.dataset.hit, splitQty(scan.value).n);
        });
        scan.addEventListener('keydown', (e) => {
            if (e.key === 'Escape') { if (!$('hits').classList.contains('hidden')) { e.stopPropagation(); } hitsAll = false; $('hits').classList.add('hidden'); scan.setAttribute('aria-expanded', false); return; }
            if ((e.key === 'ArrowDown' || e.key === 'ArrowUp') && !scan.value.trim()) hitsAll = true;
            const list = hitList();
            if (e.key === 'ArrowDown' || e.key === 'ArrowUp') { e.preventDefault(); hit = Math.max(0, Math.min(list.length - 1, hit + (e.key === 'ArrowDown' ? 1 : -1))); renderHits(); return; }
            if (e.key !== 'Enter') return; e.preventDefault();
            const {n, q} = splitQty(scan.value), v = norm(q);
            if (!v) { if (list[hit]) pick(list[hit].id); return; }
            const ser = serialOf(v);
            if (ser) { T.cart.some((l) => +l.unit === ser.u.id) ? (toast(__('القطعة في السلة.'), 'warning'), scan.value = '', renderHits()) : pick(ser.i.id, 1, ser.u.id); return; }
            if (list[hit]) return pick(list[hit].id, n);
            if (CAN_ITEMS && q.trim().length > 1) newItem(q.trim());
        });

        // ── نافذة الدفع (طلب حسن #116) ──
        const dlg = $('payDlg');
        let mode = 'contract', flow = 'reserve', kind = KINDS[0]?.k || 'cash', pays = [], goal = 'all';
        const KM = (k) => KINDS.find((x) => x.k === k) || KINDS[0];
        const meth = () => KM(kind).m;
        const r2 = (n) => Math.round((+n || 0) * 100) / 100;
        const hasNow = () => T.cart.some((l) => (l.ful || 'now') === 'now');
        const hasDelivery = () => T.cart.some((l) => l.ful === 'delivery');
        // «تسليم فوري»: فاتورة الإيجار والعقد الآن، وما يستلمه العميل من الصندوق يُسلَّم مع التأمين.
        // «حجز فقط»: العقد وحده بعربون اختياري، أو مع فاتورة الإيجار الآن (q-inv) والتسليم لاحقًا من العقد (TAS-3232)
        const handing = () => flow === 'deliver' && hasNow();
        const syncMode = () => { mode = flow === 'deliver' || $('q-inv').checked ? 'invoice' : 'contract'; };
        // المطلوب: الفاتورة (+ التأمين مع التسليم)، و«إصدار عقد» ما يختاره الكاشير (الإيجار والتأمين، أو الإيجار، أو نصفه، أو بلا دفع)
        function target() {
            if (!pv) return 0;
            if (mode === 'invoice') return r2(pv.total + (handing() ? pv.security : 0));
            return r2({all: pv.total + pv.security, rent: pv.total, half: pv.total / 2, none: 0}[goal] ?? pv.total + pv.security);
        }
        const paidRows = () => r2(pays.reduce((s, p) => s + p.amount, 0));
        const rest = () => r2(Math.max(0, target() - paidRows()));
        // الآجل للفاتورة وحدها: لا يغطي التأمين
        const creditCap = () => r2(Math.max(0, Math.min(rest(), (pv?.total || 0) - paidRows())));
        function curAmount() {
            const m = meth(), left = rest();
            if (m === 'cash') return r2(Math.min(+$('qTender').value || 0, left));
            if (m === 'card') return r2(Math.min(+$('qCardAmt').value || 0, left));
            if (m === 'transfer') return r2(Math.min(+$('qTrAmt').value || 0, left));
            return creditCap();
        }
        function curRow() {
            const x = KM(kind), m = x.m, amount = curAmount();
            const row = {k: x.k, m, name: x.n, amount};
            if (m === 'cash') row.tendered = r2(+$('qTender').value || 0);
            if (m === 'card') Object.assign(row, {terminal: +$('qTerm').value, ref: $('qCardRef').value.trim(), sub: $('qTerm').selectedOptions[0]?.textContent || ''});
            if (m === 'transfer') Object.assign(row, {account: +$('qAcc').value, ref: $('qTrRef').value.trim(), sub: $('qAcc').selectedOptions[0]?.textContent || ''});
            return row;
        }
        const untouch = () => ['qTender', 'qCardAmt', 'qTrAmt'].forEach((id) => delete $(id).dataset.touched);
        function setKind(k) {
            const x = KM(k); kind = x.k;
            dlg.querySelectorAll('[data-kind]').forEach((b) => b.setAttribute('aria-selected', b.dataset.kind === kind));
            const o = $('qKind-' + kind);
            $('qPickIco').innerHTML = o.querySelector('[data-ico]').innerHTML; $('qPickName').textContent = x.n; $('qPickSub').textContent = o.querySelector('[data-sub]')?.textContent || '';
            if (x.m === 'transfer') {
                $('qAcc').innerHTML = ACCS.filter((a) => (a.type || 'bank') === kind).map((a) => `<option value="${a.id}">${esc(a.name)}</option>`).join('');
                $('qAccL').textContent = x.acc; $('qTrRefL').textContent = x.ref;
            }
            untouch();
        }
        // القائمة: المتاح فقط (على الحساب مع «فاتورة وعقد»)، والتركيز يبقى على الحقل
        const kOpts = () => [...$('qKinds').querySelectorAll('[data-kind]')].filter((o) => !o.hidden);
        let kOpen = false, kAct = 0;
        function kList(on = !kOpen) {
            kOpen = on; $('qKinds').classList.toggle('hidden', !on); $('qPick').setAttribute('aria-expanded', on);
            if (on) kAct = Math.max(0, kOpts().findIndex((o) => o.dataset.kind === kind));
            kMark();
        }
        function kMark() {
            kOpts().forEach((o, i) => o.toggleAttribute('data-act', kOpen && i === kAct));
            const a = kOpen ? kOpts()[kAct] : null;
            a ? ($('qPick').setAttribute('aria-activedescendant', a.id), a.scrollIntoView({block: 'nearest'})) : $('qPick').removeAttribute('aria-activedescendant');
        }
        const kChoose = (o) => { if (!o) return; kList(false); setKind(o.dataset.kind); syncPay(); focusAmount(); };
        $('qPick').addEventListener('click', () => kList());
        $('qKinds').addEventListener('mousedown', (e) => e.preventDefault());
        $('qKinds').addEventListener('click', (e) => kChoose(e.target.closest('[data-kind]')));
        document.addEventListener('pointerdown', (e) => { if (kOpen && !$('qPickBox').contains(e.target)) kList(false); });
        dlg.addEventListener('cancel', (e) => { if (kOpen) { e.preventDefault(); kList(false); $('qPick').focus(); } }); // Esc يغلق القائمة لا النافذة
        dlg.addEventListener('keydown', (e) => {
            if (kOpen) {
                const n = kOpts().length;
                if (e.key === 'ArrowDown' || e.key === 'ArrowUp') { e.preventDefault(); kAct = (kAct + (e.key === 'ArrowDown' ? 1 : -1) + n) % n; return kMark(); }
                if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); return kChoose(kOpts()[kAct]); }
                if (e.key === 'Tab') kList(false);
                return;
            }
            if (e.target === $('qPick') && (e.key === ' ' || e.key === 'Enter' || (e.altKey && e.key === 'ArrowDown'))) { e.preventDefault(); return kList(true); }
            // الأسهم على الحقل أو خانة المبلغ تنتقل بين الطرق
            if ((e.key !== 'ArrowUp' && e.key !== 'ArrowDown') || ![$('qPick'), $('qTender'), $('qCardAmt'), $('qTrAmt')].includes(e.target)) return;
            e.preventDefault();
            const ok = kOpts(), i = ok.findIndex((o) => o.dataset.kind === kind);
            setKind(ok[(i + (e.key === 'ArrowDown' ? 1 : -1) + ok.length) % ok.length].dataset.kind); syncPay();
        });
        const focusAmount = () => ({cash: $('qTender'), card: $('qCardAmt'), transfer: $('qTrAmt')}[meth()] || $('qBtn')).focus();
        ['sec', 'fee'].forEach((k) => dlg.querySelector(`[data-k="${k}"]`).addEventListener('input', (e) => { T[k] = e.target.value; save(); preview(); }));

        function syncPay() {
            // كل فتح وكل تغيير يقرأ السلة الحالية من جديد (لا قيم قديمة من فتح سابق أو تبويب آخر)
            const p = $('party').selectedOptions[0];
            $('qParty').textContent = T.party && p ? p.textContent : __('اختر العميل');
            shipRender();
            $('q-sec').placeholder = money(pv?.deposit || 0);
            syncMode();
            dlg.querySelectorAll('[data-flow]').forEach((b) => b.setAttribute('aria-checked', b.dataset.flow === flow));
            const sec = pv?.security || 0, secTxt = sec > 0 ? ' ' + __('ويُحصَّل التأمين :amount ويُرد عند الإرجاع.').replace(':amount', money(sec)) : '';
            $('qModeNote').textContent = flow === 'deliver'
                ? (hasNow() ? __('تصدر فاتورة الإيجار والعقد، ويستلم العميل المعدات الآن.') + secTxt : __('تصدر فاتورة الإيجار والعقد الآن، وتُسلَّم المعدات بالتوصيل أو لاحقًا حسب طريقة استلام كل سطر.'))
                : mode === 'invoice' ? __('تُحجز المعدات للفترة، وتصدر فاتورة الإيجار الآن، والتسليم لاحقًا من العقد.')
                : __('تُحجز المعدات للفترة دون تسليم، والمدفوع عربون يُخصم من فاتورة الإيجار عند التسليم، وما زاد على الإيجار تأمين يُرد عند الإرجاع.');
            $('qInvRow').classList.toggle('hidden', flow !== 'reserve'); $('qInvRow').classList.toggle('flex', flow === 'reserve');
            // «إصدار عقد»: المبلغ المطلوب الآن باختيار الكاشير
            $('qQuick').innerHTML = mode === 'contract' && pv ? [['all', __('الإيجار والتأمين')], ['rent', __('الإيجار')], ['half', '50%'], ...(PAY_REQ ? [] : [['none', __('بلا دفع')]])]
                .filter(([k]) => k !== 'all' || pv.security > 0).map(([k, l]) => `<button type="button" class="chip aria-pressed:!border-slate-900 aria-pressed:!bg-slate-900 aria-pressed:!text-white dark:aria-pressed:!border-white dark:aria-pressed:!bg-white dark:aria-pressed:!text-slate-900" data-goal="${k}" aria-pressed="${goal === k || (k === 'rent' && goal === 'all' && !(pv.security > 0))}">${l}</button>`).join('') : '';
            $('qQuick').classList.toggle('hidden', mode !== 'contract');
            const cr = dlg.querySelector('[data-kind="credit"]'); if (cr) cr.hidden = mode !== 'invoice';
            if (mode !== 'invoice' && meth() === 'credit') setKind(KINDS.find((x) => x.m !== 'credit')?.k || 'cash');
            const m = meth(), left = rest();
            dlg.querySelectorAll('[data-panel]').forEach((x) => { const on = x.dataset.panel === m; x.classList.toggle('hidden', !on); if (['card', 'transfer'].includes(x.dataset.panel)) x.classList.toggle('grid', on); });
            for (const id of ['qCardAmt', 'qTrAmt']) if (!$(id).dataset.touched) $(id).value = left ? left.toFixed(2) : '';
            if (!$('qTender').dataset.touched) $('qTender').value = left ? left.toFixed(2) : '';
            $('qChange').textContent = money(Math.max(0, (+$('qTender').value || 0) - left));
            const bills = [...new Set([left, ...[10, 50, 100, 200, 500].map((n) => Math.ceil(left / n) * n)])].filter((n) => n >= left && n > 0).slice(0, 5);
            $('qNotes').innerHTML = bills.map((n) => `<button type="button" class="chip tabular-nums" data-tender="${n}">${money(n)}</button>`).join('');
            $('qCreditNote').textContent = __('يُسجَّل :amount من الفاتورة على حساب العميل.').replace(':amount', money(creditCap())) + (left - creditCap() > 0.004 ? ' ' + __('والتأمين :amount بطريقة أخرى.').replace(':amount', money(left - creditCap())) : '');
            // الدفعات المسجلة
            $('qPre').classList.toggle('hidden', !pays.length);
            $('qPre').innerHTML = pays.map((x, i) => `<div class="flex items-center justify-between gap-2 border-b border-slate-100 px-3 py-2 text-sm last:border-0 dark:border-slate-800"><span class="min-w-0 truncate"><b>${esc(x.name)}</b>${x.sub ? ` <span class="text-xs text-slate-500">${esc(x.sub)}</span>` : ''}${x.ref ? ` <bdi dir="ltr" class="text-xs text-slate-500">${esc(x.ref)}</bdi>` : ''}</span><span class="flex items-center gap-2"><b class="tabular-nums">${money(x.amount)}</b><button type="button" class="text-slate-400 hover:text-rose-600" data-pdel="${i}" aria-label="${__('حذف')}">✕</button></span></div>`).join('');
            const cur = curAmount(), after = r2(left - cur);
            $('qAddPay').classList.toggle('hidden', !(cur > 0 && after > 0.004) || m === 'credit');
            $('qRest').textContent = after > 0.004 && cur > 0 ? (mode === 'invoice' ? __('المتبقي :amount').replace(':amount', money(after)) : __('المتبقي :amount يُحصَّل عند التسليم').replace(':amount', money(after))) : '';
            $('qPayBox').classList.toggle('hidden', !(target() > 0));
            $('qDue').textContent = money(left);
            $('qDueL').textContent = pays.length ? __('المتبقي') : __('المطلوب');
            $('qDueSub').textContent = !pv ? '' : mode === 'invoice'
                ? __('الفاتورة :total').replace(':total', money(pv.total)) + (handing() && pv.security ? ' + ' + __('التأمين :amount').replace(':amount', money(pv.security)) : '')
                : __('الإيجار :total · التأمين :sec، وتصدر الفاتورة عند التسليم').replace(':total', money(pv.total)).replace(':sec', money(pv.security));
            $('qBtnT').textContent = flow === 'deliver' ? (handing() ? __('إصدار الفاتورة والعقد والتسليم') : __('إصدار الفاتورة والعقد'))
                : mode === 'invoice' ? __('إصدار الفاتورة وتأكيد الحجز') : __('تأكيد الحجز');
        }
        function pay() {
            if (!T.cart.length) return toast(__('أضف معدة واحدة على الأقل.'), 'warning');
            if (!T.party) { toast(__('اختر العميل.'), 'warning'); pickParty(); return; }
            if (!pv) return toast($('err').textContent || __('تحقق من المعدات.'), 'warning');
            ['sec', 'fee'].forEach((k) => dlg.querySelector(`[data-k="${k}"]`).value = T[k] || '');
            document.querySelectorAll('#qSvc input').forEach((c) => c.checked = (T.svc || []).includes(c.value)); fillIdentity();
            pays = []; goal = PAY_REQ || pv.security > 0 ? 'all' : 'rent'; untouch(); $('qErr').classList.add('hidden');
            $('qCardRef').value = $('qTrRef').value = ''; $('q-inv').checked = false;
            // الإيجار يبدأ خلال ساعة: «تسليم فوري» افتراضيًا، وإلا «حجز فقط»
            flow = new Date(T.from).getTime() - Date.now() < 3600e3 ? 'deliver' : 'reserve'; syncMode();
            setKind(KINDS.find((x) => x.m !== 'credit')?.k || 'cash'); kList(false); shipLoad(); syncPay(); dlg.showModal(); focusAmount();
        }
        dlg.addEventListener('click', (e) => {
            const md = e.target.closest('[data-flow]'), gl = e.target.closest('[data-goal]'), tn = e.target.closest('[data-tender]'), pd = e.target.closest('[data-pdel]');
            if (md) { flow = md.dataset.flow; syncMode(); pays = []; untouch(); }
            if (gl) { goal = gl.dataset.goal; pays = []; untouch(); }
            if (tn) { $('qTender').value = (+tn.dataset.tender).toFixed(2); $('qTender').dataset.touched = 1; }
            if (pd) { pays.splice(+pd.dataset.pdel, 1); untouch(); }
            if (md || gl || tn || pd) syncPay();
        });
        ['qTender', 'qCardAmt', 'qTrAmt'].forEach((id) => $(id).addEventListener('input', () => { $(id).dataset.touched = 1; syncPay(); }));
        [$('qCardRef'), $('qTrRef'), $('qTerm'), $('qAcc')].forEach((el) => el.addEventListener('change', () => syncPay()));
        $('q-inv').addEventListener('change', () => { syncMode(); pays = []; untouch(); syncPay(); });
        // دفعة جزئية بالطريقة الحالية، ثم طريقة أخرى للباقي (الشبكة تتكرر بأكثر من بطاقة)
        $('qAddPay').addEventListener('click', () => {
            const row = curRow(), bad = rowErr(row); if (bad) return payErr(bad);
            pays.push(row); $('qErr').classList.add('hidden'); $('qCardRef').value = $('qTrRef').value = '';
            setKind(row.m === 'cash' ? (KINDS.find((x) => x.m === 'card') || KINDS.find((x) => x.m !== 'cash' && x.m !== 'credit') || KM('cash')).k : kind);
            syncPay(); kList(true); $('qPick').focus();
        });
        const payErr = ([m, el]) => { $('qErr').textContent = m; $('qErr').classList.remove('hidden'); el?.focus(); };
        function rowErr(r) {
            if (r.m === 'transfer' && r.amount > 0 && !r.ref) return [__(':field مطلوب.').replace(':field', $('qTrRefL').textContent), $('qTrRef')];
            if (r.m === 'transfer' && r.amount > 0 && !r.account) return [__('اختر الحساب.'), $('qAcc')];
            return null;
        }
        const rowBody = (r) => ({method: r.m, amount: r.amount, ...(r.m === 'cash' ? {tendered: r.tendered} : {}), ...(r.m === 'card' ? {payment_terminal_id: r.terminal, reference: r.ref || null} : {}),
            ...(r.m === 'transfer' ? {financial_account_id: r.account, reference: r.ref} : {})});
        $('payForm').addEventListener('submit', async (e) => {
            e.preventDefault();
            const err = (m, el) => payErr([m, el]);
            if (hasDelivery() && !T.addrId && !T.addr) return err(__('اختر عنوان التوصيل أو أضف عنوانًا جديدًا.'), $('qAddrNew'));
            const miss = IDF.find((f) => f.required && !String((T.idv || {})[f.key] || '').trim());
            if (miss) return err(__('أدخل :field للمستأجر.').replace(':field', miss.label), $('qid-' + miss.key));
            const cur = target() > 0 ? curRow() : null, bad = cur && rowErr(cur); if (bad) return payErr(bad);
            const rows = [...pays, ...(cur && cur.amount > 0 ? [cur] : [])], paid = r2(rows.reduce((s, r) => s + r.amount, 0));
            if (mode === 'contract' && PAY_REQ && !(paid > 0)) return err(__('الدفع مطلوب لإصدار العقد: ادفع الإيجار أو عربونًا.'), $('qTender'));
            if (mode === 'invoice' && paid < target() - 0.004) return err(__('المدفوع أقل من المطلوب: أكمل الباقي بطريقة أخرى.'), $('qAddPay').classList.contains('hidden') ? $('qTender') : $('qAddPay'));
            if (cur?.m === 'cash' && cur.tendered < cur.amount - 0.004) return err(__('المبلغ المستلم أقل من المطلوب.'), $('qTender'));
            const body = payload({mode, pickup_now: handing() ? 1 : 0, with_security: 1, payments: rows.map(rowBody)});
            $('qBtn').disabled = true;
            const res = await post(CHECKOUT, body).catch(() => null), j = res ? await res.json().catch(() => ({})) : {};
            $('qBtn').disabled = false;
            if (!res?.ok) return err(j.errors ? Object.values(j.errors).flat()[0] : (j.message || __('تعذر الاتصال بالخادم.')));
            dlg.close();
            const change = r2(rows.filter((r) => r.m === 'cash').reduce((s, r) => s + Math.max(0, r.tendered - r.amount), 0));
            $('dTitle').textContent = j.message;
            $('dChange').textContent = __('الباقي للعميل') + ' ' + money(change); $('dChange').classList.toggle('hidden', !(change > 0));
            for (const [id, url] of [['dInvPrint', j.invoice?.print], ['dInvShow', j.invoice?.url], ['dConPrint', j.contract.print], ['dConShow', j.contract.url]]) { $(id).href = url || '#'; $(id).hidden = !url; }
            if (j.invoice) { lastInvoice = j.invoice.print; sessionStorage.setItem(KEY + ':last', lastInvoice); }
            // التبويب انتهى: يُفرَّغ ويبقى برقمه، والتوفر يُحدَّث
            const n = T.n, i = tabs.list.indexOf(T); T = tabs.list[i] = blank(n); load();
            $('done').showModal();
            // العقد يُطبع في الصفحة نفسها (طلب حسن #69): نافذة المعاينة والطباعة فوق نافذة الإصدار، والفاتورة من زرها
            if (window.lfeenPrint?.route(j.contract.print)) return;
            window.printDialog ? window.printDialog.open(j.contract.print) : window.open(j.contract.print, '_blank');
        });

        // ── التوصيل: عناوين العميل المحفوظة أو عنوان جديد، كما في نقطة البيع ──
        const ship = {party: null, list: null, err: false};
        async function shipLoad(force = false) {
            const pid = T.party;
            if (!pid || !hasDelivery()) return shipRender();
            if (!force && ship.party === pid && ship.list) return shipRender();
            Object.assign(ship, {party: pid, list: null, err: false}); shipRender();
            try {
                const res = await fetch(ADDR.replace('__P__', pid), {headers: {Accept: 'application/json'}});
                if (!res.ok) throw new Error();
                const data = await res.json();
                if (ship.party !== pid) return;
                ship.list = data.addresses || [];
                if (!ship.list.some((a) => a.id === T.addrId) && !T.addr) { T.addrId = (ship.list.find((a) => a.default) || ship.list[0])?.id || ''; save(); }
            } catch { if (ship.party === pid) { ship.list = []; ship.err = true; } }
            shipRender();
        }
        function shipRender() {
            const on = hasDelivery();
            $('qShip').classList.toggle('hidden', !on);
            if (!on) return;
            const n = T.cart.filter((l) => l.ful === 'delivery').length, hasP = !!T.party;
            $('qShipCount').textContent = n === 1 ? __('سطر واحد للتوصيل') : __(':n سطور للتوصيل').replace(':n', n);
            $('qShipNoParty').classList.toggle('hidden', hasP); $('qShipBody').classList.toggle('hidden', !hasP);
            if (!hasP) return;
            const L = ship.party === T.party ? ship.list : null, box = 'rounded-lg border border-dashed border-slate-300 p-3 text-sm text-slate-500 dark:border-slate-600';
            // عنوان طلب المنيو (نص كتبه العميل) يبقى خيارًا حتى يُختار عنوان محفوظ
            const fromReq = T.addr ? `<button type="button" role="radio" aria-checked="${!T.addrId}" data-addr="" class="flex w-full items-start gap-2.5 rounded-lg border px-3 py-2 text-start text-sm ${!T.addrId ? 'border-slate-900 dark:border-white' : 'border-slate-200 dark:border-slate-700'}"><span class="min-w-0 flex-1"><b class="block">${__('عنوان الطلب')}</b><span class="block text-xs text-slate-500">${esc(T.addr)}</span></span></button>` : '';
            $('qAddrList').innerHTML = fromReq + (L === null ? `<p class="py-2 text-sm text-slate-500">${__('جارٍ التحميل…')}</p>`
                : ship.err ? `<p class="${box}">${__('تعذّر تحميل العناوين، أضف عنوانًا جديدًا.')}</p>`
                : !L.length ? `<p class="${box}">${__('لا توجد عناوين لهذا العميل — أضف عنوانًا جديدًا.')}</p>`
                : L.map((a) => { const sel = a.id === T.addrId; return `<button type="button" role="radio" aria-checked="${sel}" data-addr="${esc(a.id)}" class="flex w-full items-start gap-2.5 rounded-lg border px-3 py-2 text-start text-sm transition ${sel ? 'border-slate-900 dark:border-white' : 'border-slate-200 hover:border-slate-400 dark:border-slate-700 dark:hover:border-slate-500'}">
                    <span class="mt-0.5 grid size-4 shrink-0 place-items-center rounded-full border ${sel ? 'border-slate-900 dark:border-white' : 'border-slate-300 dark:border-slate-600'}">${sel ? '<span class="size-2 rounded-full bg-slate-900 dark:bg-white"></span>' : ''}</span>
                    <span class="min-w-0 flex-1"><b class="block truncate">${esc(a.label)}${a.default ? ` <span class="ms-1 rounded-full border border-slate-300 px-1.5 text-[10px] font-medium text-slate-500 dark:border-slate-600">${__('افتراضي')}</span>` : ''}</b>
                    <span class="block text-xs text-slate-500">${naPin()} ${esc(a.line || '—')}</span>${a.contact || a.phone ? `<span class="block text-xs text-slate-500">${esc(a.contact || '')} <span dir="ltr">${esc(a.phone || '')}</span></span>` : ''}</span></button>`; }).join(''));
        }
        $('qAddrList').addEventListener('click', (e) => { const b = e.target.closest('[data-addr]'); if (!b) return; T.addrId = b.dataset.addr; save(); shipRender(); });
        $('qAddrNew').addEventListener('click', () => {
            $('paErr').classList.add('hidden');
            if (typeof openForm === 'function') openForm('addrDlg'); else { $('addrDlg').querySelector('form').reset(); $('addrDlg').showModal(); }
            const o = $('party').selectedOptions[0];
            if (o?.dataset.phone) $('pa-phone').value = o.dataset.phone;
            if (!ship.list?.length) $('pa-label').value = __('موقع العمل');
            $('pa-label').focus();
        });
        $('addrDlg').querySelector('form').addEventListener('submit', async (e) => {
            e.preventDefault();
            const f = e.target, btn = f.querySelector('button:not([type=button])'), pid = T.party;
            if (!pid) return;
            const body = Object.fromEntries([...new FormData(f)].filter(([k, v]) => !k.startsWith('_') && String(v).trim() !== ''));
            btn.disabled = true;
            try {
                const res = await post(ADDR_NEW.replace('__P__', pid), body), data = await res.json();
                if (!res.ok) throw new Error(data.errors ? Object.values(data.errors).flat()[0] : data.message);
                ship.party = pid; ship.list = [...(ship.list || []).filter((a) => a.id !== data.address.id), data.address]; ship.err = false; T.addrId = data.address.id; save();
                $('addrDlg').close(); shipRender(); toast(__('تمت إضافة العنوان «:label».').replace(':label', data.address.label), 'success');
            } catch (err) { $('paErr').textContent = err.message || __('تعذّر حفظ العنوان.'); $('paErr').classList.remove('hidden'); }
            finally { btn.disabled = false; }
        });

        // ── خصم السطر (طلب حسن #100) وخصم العقد (ldI = -1، من الملخص): نسبة أو مبلغ ──
        let ldI = -1, ldK = 'pct';
        const ldSync = () => $('ldType').querySelectorAll('[data-dt]').forEach((b) => b.setAttribute('aria-checked', b.dataset.dt === ldK));
        function ldOpen(i, title, name, v, k) { ldI = i; ldK = k; $('ldT').textContent = title; $('ldName').textContent = name; $('ldName').hidden = !name; $('ldVal').value = v || ''; ldSync(); $('ldDlg').showModal(); $('ldVal').select(); }
        function lineDisc(i) { const l = T.cart[i]; if (l) ldOpen(i, __('خصم على السطر'), byId[l.id].name, l.dv, l.dk || 'pct'); }
        function discount() {
            if (!T.cart.length) return toast(__('أضف معدة واحدة على الأقل.'), 'warning');
            ldOpen(-1, __('خصم على العقد'), '', +T.disc || '', +T.disc ? T.dt || 'amount' : 'pct');
        }
        function discountClear() { T.disc = ''; T.dt = 'amount'; changed(); }
        $('ldType').addEventListener('click', (e) => { const b = e.target.closest('[data-dt]'); if (b) { ldK = b.dataset.dt; ldSync(); $('ldVal').focus(); } });
        $('ldQuick').addEventListener('click', (e) => { const b = e.target.closest('[data-ldq]'); if (b) { ldK = 'pct'; $('ldVal').value = b.dataset.ldq; ldSync(); } });
        $('ldForm').addEventListener('submit', (e) => {
            e.preventDefault();
            const v = Math.max(0, +String($('ldVal').value).replace(/[٠-٩]/g, (d) => '٠١٢٣٤٥٦٧٨٩'.indexOf(d)) || 0);
            if (ldK === 'pct' && v > 100) return toast(__('النسبة بين 0 و100.'), 'warning');
            if (ldI === -1) { T.disc = v ? String(v) : ''; T.dt = ldK; }
            else { const l = T.cart[ldI]; if (!l) return; Object.assign(l, {dv: v, dk: ldK}); }
            $('ldDlg').close(); changed();
        });
        $('ldClear').addEventListener('click', () => { if (ldI === -1) { T.disc = ''; T.dt = 'amount'; } else if (T.cart[ldI]) T.cart[ldI].dv = 0; $('ldDlg').close(); changed(); });

        // ── ملاحظة العقد: نافذة منبثقة، والمحفوظة تظهر في الملخص وتُعدَّل منه ──
        function note() { $('noteInput').value = T.notes || ''; $('noteDlg').showModal(); $('noteInput').focus(); }
        function noteClear() { T.notes = ''; save(); totals(); }
        $('noteForm').addEventListener('submit', (e) => { e.preventDefault(); T.notes = $('noteInput').value.trim(); $('noteDlg').close(); save(); totals(); });

        // ── تعليق العقود (طلب حسن #99): على هذا الجهاز لكل صندوق، كما في نقطة البيع ──
        const PK = 'rentalParked:' + {{ $register->id }};
        const parkedList = () => { try { return JSON.parse(localStorage.getItem(PK) || '[]'); } catch { return []; } };
        const saveParked = (list) => { localStorage.setItem(PK, JSON.stringify(list)); document.querySelectorAll('[data-park-count]').forEach((b) => { b.textContent = list.length; b.classList.toggle('badge-warn', list.length > 0); }); };
        function park(silent = false) {
            if (!T.cart.length) return silent || toast(__('لا توجد معدات لتعليقها.'), 'warning');
            const p = $('party').selectedOptions[0];
            saveParked([...parkedList(), {...JSON.parse(JSON.stringify(T)), pk: Date.now(), at: new Date().toISOString(), partyName: T.party && p ? p.textContent.split(' · ')[0] : '', total: pv?.total || 0}]);
            const n = T.n, i = tabs.list.indexOf(T); T = tabs.list[i] = blank(n); load();
            if (!silent) toast(__('عُلّق العقد. استرجعه من «المعلقة» (F7).'), 'success');
        }
        function parked() {
            const list = parkedList(), when = (d) => new Date(d).toLocaleString('en-GB', {day: '2-digit', month: '2-digit', hour: '2-digit', minute: '2-digit', hourCycle: 'h23'});
            $('parkList').innerHTML = list.length ? list.slice().reverse().map((x) => `<div class="flex items-center gap-3 rounded-xl border border-slate-200 p-3 dark:border-slate-700">
                <div class="min-w-0 flex-1"><div class="truncate font-semibold">${esc(x.partyName || __('بلا عميل'))}</div>
                <div class="truncate text-xs text-slate-500">${x.cart.length} ${__('معدة')} · ${esc(x.cart.slice(0, 3).map((l) => byId[l.id]?.name || '').join(__('، ')))}${x.cart.length > 3 ? '…' : ''}</div>
                <div class="text-xs text-slate-500" dir="ltr">${when(x.at)}</div></div>
                <b class="tabular-nums">${money(x.total)}</b>
                <button type="button" data-restore="${x.pk}" class="btn btn-primary !px-3 !py-1.5">${__('استرجاع')}</button>
                <button type="button" data-drop="${x.pk}" class="text-rose-600" title="${__('حذف')}" aria-label="${__('حذف')}">✕</button></div>`).join('')
                : `<div class="py-8 text-center text-sm text-slate-500">${__('لا توجد عقود معلقة.')}</div>`;
            if (!$('parkDlg').open) $('parkDlg').showModal();
        }
        $('parkList').addEventListener('click', (e) => {
            const r = e.target.closest('[data-restore]'), d = e.target.closest('[data-drop]');
            if (d) { if (confirm(__('حذف العقد المعلق؟'))) { saveParked(parkedList().filter((y) => y.pk !== +d.dataset.drop)); parked(); } return; }
            if (!r) return;
            const x = parkedList().find((y) => y.pk === +r.dataset.restore); if (!x) return;
            saveParked(parkedList().filter((y) => y.pk !== x.pk));
            if (T.cart.length) park(true);
            const n = T.n, i = tabs.list.indexOf(T); const {pk, at, partyName, total, ...rest} = x;
            T = tabs.list[i] = {...blank(n), ...rest, n, cart: rest.cart.filter((l) => byId[l.id])}; load();
            $('parkDlg').close(); toast(__('استُرجع العقد. راجع الفترة والتوفر ثم الدفع.'), 'success');
        });
        saveParked(parkedList());

        function clearAsk() { if (!T.cart.length || confirm(__('مسح العقد كاملًا؟'))) { T.cart = []; T.disc = T.sec = T.addr = T.addrId = T.fee = T.notes = ''; T.dt = 'amount'; T.svc = []; T.req = null; changed(); } }

        // ── طلبات منيو التأجير ──
        async function requests() {
            if (!REQS) return;
            $('reqDlg').showModal(); $('reqList').innerHTML = `<p class="py-6 text-center text-sm text-slate-500">${__('جارٍ التحميل…')}</p>`;
            const j = await fetch(REQS, {headers: {Accept: 'application/json'}}).then((r) => r.json()).catch(() => null);
            if (!j) { $('reqList').innerHTML = `<p class="py-6 text-center text-sm text-red-600">${__('تعذر الاتصال بالخادم.')}</p>`; return; }
            badge(j.pending);
            $('reqList').innerHTML = j.requests.length ? j.requests.map((r) => `<article class="rounded-xl border border-slate-200 p-3 text-sm dark:border-slate-700">
                <div class="flex flex-wrap items-start justify-between gap-2"><div><b>${esc(r.name)}</b> · <bdi dir="ltr">${esc(r.phone)}</bdi><span class="block text-xs text-slate-500"><bdi dir="ltr">${esc(r.from)} → ${esc(r.to)}</bdi> · ${__('طلب')} <bdi dir="ltr">${esc(r.number)}</bdi> · <bdi dir="ltr">${esc(r.at)}</bdi></span></div>
                <span class="badge ${r.status === 'pending' ? 'badge-warn' : r.status === 'rejected' ? 'badge-bad' : 'badge-good'}">${esc(r.status_label)}</span></div>
                <div class="mt-2">${r.items.map((i) => `${i.quantity} × ${esc(i.name)}`).join('، ')}</div>
                <div class="mt-1 text-xs text-slate-500">${r.delivery ? __('توصيل') + ': ' + esc(r.address) : __('يستلمها من الفرع')}${r.services.length ? ' · ' + __('خدمات') + ': ' + r.services.map(esc).join('، ') : ''}${r.notes ? ' · ' + esc(r.notes) : ''}</div>
                <div class="mt-2 flex flex-wrap items-center justify-between gap-2"><b class="tabular-nums">${__('تقديري')} ${money(r.estimate)}</b>
                    <span class="flex gap-2">${r.contract ? `<a class="btn btn-ghost !py-1 text-xs" href="${r.contract.url}">${__('العقد')} <bdi dir="ltr">${esc(r.contract.number)}</bdi></a>` : ''}
                    ${['pending', 'accepted'].includes(r.status) ? `<button type="button" class="btn btn-ghost !py-1 text-xs" data-rq-reject="${esc(r.number)}">${__('رفض')}</button><button type="button" class="btn btn-primary !py-1 text-xs" data-rq-open="${esc(r.number)}">${__('فتح في عقد')}</button>` : ''}</span></div></article>`).join('')
                : `<p class="py-8 text-center text-sm text-slate-500">${__('لا توجد طلبات من المنيو.')}</p>`;
        }
        const badge = (n) => { const b = $('reqN'); if (!b) return; b.textContent = n; b.classList.toggle('hidden', !n); };
        $('reqList')?.addEventListener('click', async (e) => {
            const o = e.target.closest('[data-rq-open]'), x = e.target.closest('[data-rq-reject]');
            if (x) {
                const reason = prompt(__('سبب الرفض (يظهر للعميل في متابعة طلبه)')); if (reason === null) return;
                const r = await post(REQS.split('?')[0] + '/' + x.dataset.rqReject + '/reject', {reason});
                if (r.ok) { toast(__('رُفض الطلب.'), 'success'); requests(); } else toast(__('تعذر الاتصال بالخادم.'), 'error');
                return;
            }
            if (!o) return;
            const r = await post(REQS.split('?')[0] + '/' + o.dataset.rqOpen + '/open', {}), j = await r.json().catch(() => ({}));
            if (!r.ok) return toast(j.errors ? Object.values(j.errors).flat()[0] : (j.message || __('تعذر الاتصال بالخادم.')), 'error');
            // تبويب جديد (أو الحالي الفارغ) بالعميل والفترة والمعدات والخدمات
            if (T.cart.length) { if (tabs.list.length >= MAX_TABS) return toast(__('أقصى عدد للعقود المفتوحة :n.').replace(':n', MAX_TABS), 'warning'); T = blank(Math.max(...tabs.list.map((t) => t.n)) + 1); tabs.list.push(T); }
            const sel = $('party');
            if (![...sel.options].some((op) => op.value === String(j.party.id))) sel.add(new Option(j.party.name + (j.party.phone ? ' · ' + j.party.phone : ''), j.party.id));
            Object.assign(T, {party: String(j.party.id), from: j.from, to: j.to, cart: j.lines.filter((l) => byId[l.item_id]).map((l) => ({id: l.item_id, qty: l.quantity, period: defPeriod(byId[l.item_id]), unit: null, ful: j.delivery ? 'delivery' : 'now', loc: '', dv: 0, dk: 'pct'})), addrId: '',
                addr: j.address || '', fee: j.fee ? String(j.fee) : '', notes: j.notes || '', svc: j.services || [], idv: j.identity || {}, idParty: '', req: j.id});
            $('reqDlg').close(); load(); toast(__('حُمّل الطلب :n. راجع المعدات ثم الدفع.').replace(':n', j.number), 'success');
        });
        if (REQS) { const poll = () => fetch(REQS, {headers: {Accept: 'application/json'}}).then((r) => r.json()).then((j) => badge(j.pending)).catch(() => {}); poll(); setInterval(poll, 60000); }
        function reprintLast() { lastInvoice ? window.open(lastInvoice, '_blank') : toast(__('لا توجد فاتورة سابقة في هذه الجلسة.'), 'warning'); }
        // شاشة من «العقود» في نافذة (TAS-3039)
        let frameUrl = '';
        function frame(e) {
            if (e.ctrlKey || e.metaKey || e.shiftKey || e.button) return true;
            e.preventDefault();
            const a = e.currentTarget; frameUrl = a.href;
            $('frameT').textContent = $('frameBox').title = a.textContent.trim();
            $('frameTab').href = a.href; $('frameBox').src = a.href;
            $('frameDlg').showModal();
            return false;
        }
        $('frameDlg').addEventListener('close', () => {
            $('frameBox').src = 'about:blank';
            if (frameUrl.includes(@js(parse_url(route('rentals.items'), PHP_URL_PATH)))) return location.reload(); // أسعار أو معدات جديدة
            refresh();
        });
        $('frameTab').addEventListener('click', () => $('frameDlg').close());
        const findContract = () => RPC.open();
        const keys = () => $('keysDlg').showModal();

        // ── الاختصارات: مفاتيح F وبدائلها بـ Alt كما في نقطة البيع ──
        addEventListener('keydown', (e) => {
            const typing = e.target.matches('input, textarea, select, [contenteditable]'), open = document.querySelector('dialog[open]'), alt = e.altKey && !e.ctrlKey && !e.metaKey;
            const plainF = /^F\d+$/.test(e.key) && !e.altKey && !e.ctrlKey && !e.metaKey;
            if (open) return;
            if ((plainF && e.key === 'F1') || (['?', '؟'].includes(e.key) && !typing)) { e.preventDefault(); keys(); return; }
            const byF = {F2: () => scan.focus(), F3: pickParty, F4: pay, F6: () => park(), F7: parked};
            const byAlt = {KeyS: () => scan.focus(), KeyC: pickParty, KeyN: newTab, KeyR: findContract, KeyP: reprintLast, KeyD: discount, KeyO: requests, KeyH: () => park(), KeyL: parked};
            if (plainF && byF[e.key]) { e.preventDefault(); byF[e.key](); return; }
            if (alt && byAlt[e.code]) { e.preventDefault(); byAlt[e.code](); return; }
            if (alt && /^Digit[1-8]$/.test(e.code)) { e.preventDefault(); goTab(+e.code.slice(5) - 1); return; }
            if (e.ctrlKey && e.key === 'Delete') { e.preventDefault(); clearAsk(); return; }
            if (!typing && (e.key === '+' || e.key === '-') && T.cart.length) { e.preventDefault(); step(T.cart.length - 1, e.key === '+' ? 1 : -1); }
        });
        if (navigator.platform?.startsWith('Mac')) document.querySelectorAll('.kbd').forEach((k) => { if (k.textContent.startsWith('Alt+')) k.textContent = '⌥' + k.textContent.slice(4); });
        // على الشاشات من lg تملأ الشبكة الارتفاع حتى أسفل الشاشة
        const top = () => document.documentElement.style.setProperty('--posTop', Math.max(0, $('posGrid').getBoundingClientRect().top + scrollY) + 'px');
        addEventListener('resize', top); top();
        load();

        return {pay, pickParty, newTab, clearAsk, reprintLast, findContract, keys, discount, discountClear, note, noteClear, requests, park, parked, frame};
    })();
    </script>
    @else
    <script>window.RP = {findContract: () => RPC.open(), keys: () => document.getElementById('keysDlg').showModal(), reprintLast() {}, pay() {}, pickParty() {}, newTab() {}, clearAsk() {}, discount() {}, discountClear() {}, note() {}, noteClear() {}, requests() {}, park() {}, parked() {}, frame: () => true};</script>
    @endif
</x-layouts.app>
