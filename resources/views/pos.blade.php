<x-layouts.app :title="__('نقطة البيع')">
    @if (! $register)
        <div class="card text-center text-slate-500">{{ __('لا يوجد صندوق متاح لك. اطلب من المدير ربطك بفرع.') }}</div>
    @else
    <x-slot:subtitle>{{ $register->branch->name }} · {{ __('البيع من: :location', ['location' => $register->location?->name]) }}</x-slot:subtitle>
    <x-slot:actions>
        @if ($register->openSession)
        {{-- الجوال (طلب حسن 01/12): كل أزرار الرأس في قائمة واحدة «الإجراءات» بجانب العنوان، والشاشات الأوسع كما هي --}}
        <details class="relative sm:hidden" data-dropdown>
            <summary class="btn btn-ghost list-none !py-1.5 text-sm" aria-label="{{ __('الإجراءات') }}">
                <span class="size-2 rounded-full bg-emerald-500" aria-hidden="true"></span>{{ __('الإجراءات') }}
                <svg class="size-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path d="M6 9l6 6 6-6"/></svg>
            </summary>
            <div class="absolute end-0 z-40 mt-2 w-64 rounded-2xl border border-slate-200 bg-white p-1.5 shadow-xl dark:border-slate-700 dark:bg-slate-900" data-pos-actions>
                <div class="px-3 pb-2 pt-1.5 text-xs text-slate-500"><b class="text-sm text-slate-900 dark:text-white">{{ $register->name }}</b><br>{{ __('وردية مفتوحة منذ :time', ['time' => $register->openSession->opened_at->timezone(config('app.display_timezone'))->format('H:i')]) }}</div>
                <a href="{{ route('pos') }}" class="flex w-full items-center justify-between gap-2 rounded-xl px-3 py-2.5 text-start text-sm hover:bg-slate-100 dark:hover:bg-slate-800" data-ws="same">{{ __('تغيير الصندوق') }}</a>
                <button type="button" class="flex w-full items-center justify-between gap-2 rounded-xl px-3 py-2.5 text-start text-sm hover:bg-slate-100 dark:hover:bg-slate-800" onclick="this.closest('details').open = false; POS.invoices()">{{ __('الفواتير') }}</button>
                <button type="button" class="flex w-full items-center justify-between gap-2 rounded-xl px-3 py-2.5 text-start text-sm hover:bg-slate-100 dark:hover:bg-slate-800" onclick="this.closest('details').open = false; POS.reprintLast()">{{ __('طباعة آخر فاتورة') }}</button>
                @can('return')<button type="button" class="flex w-full items-center justify-between gap-2 rounded-xl px-3 py-2.5 text-start text-sm hover:bg-slate-100 dark:hover:bg-slate-800" onclick="this.closest('details').open = false; POS.returns()">{{ __('مرتجع / استبدال') }}</button>@endcan
                @can('manage-cash')<button type="button" class="flex w-full items-center justify-between gap-2 rounded-xl px-3 py-2.5 text-start text-sm hover:bg-slate-100 dark:hover:bg-slate-800" onclick="this.closest('details').open = false; POS.cashDlg()">{{ __('حركة نقدية') }}</button>@endcan
                <button type="button" class="flex w-full items-center justify-between gap-2 rounded-xl px-3 py-2.5 text-start text-sm hover:bg-slate-100 dark:hover:bg-slate-800" onclick="this.closest('details').open = false; POS.screens()">{{ __('شاشة العميل') }}</button>
                <a href="{{ route('pos.devices', ['register' => $register->id]) }}" class="flex w-full items-center justify-between gap-2 rounded-xl px-3 py-2.5 text-start text-sm hover:bg-slate-100 dark:hover:bg-slate-800">{{ __('إعداد الأجهزة') }}</a>
                <a href="{{ route('sessions.show', $register->openSession) }}" class="flex w-full items-center justify-between gap-2 rounded-xl px-3 py-2.5 text-start text-sm hover:bg-slate-100 dark:hover:bg-slate-800">{{ __('الوردية / الإغلاق') }}</a>
                @if ($priceLists->isNotEmpty())
                {{-- على الجوال قائمة «الصندوق» مخفية، فهذه نسخة من قائمة الأسعار مربوطة بـ #plSel --}}
                <label class="mt-1 block border-t border-slate-100 px-3 pb-2 pt-2.5 text-sm dark:border-slate-800"><span class="mb-1 block text-xs text-slate-500">{{ __('قائمة الأسعار') }}</span>
                    <select id="plSelM" class="input !py-1.5 text-sm" @disabled(! $canPriceList)>
                        <option value="">{{ __('أسعار حسب العميل') }}</option>
                        @foreach ($priceLists as $pl)<option value="{{ $pl['id'] }}">{{ $pl['name'] }}</option>@endforeach
                    </select>
                </label>
                @endif
            </div>
        </details>
        @endif
        @unless ($register->openSession)
        <div class="contents">
        {{-- الصندوق الحالي، والتبديل من شاشة اختيار الصناديق --}}
        <a href="{{ route('pos') }}" class="btn btn-ghost" data-ws="same" title="{{ __('تغيير الصندوق') }}">
            <svg class="size-4" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24"><path d="M3 7h18v12H3zM3 11h18M7 15h2M16 3H8l-2 4h12z"/></svg>{{ $register->name }}
        </a>
            @if ($register->is_locked)
                <span class="badge badge-bad self-center">🔒 {{ __('الصندوق مقفل من الإدارة') }}</span>
            @elseif (auth()->user()->can('open-registers'))
                <a href="{{ route('pos', ['open' => $register->id]) }}" class="btn btn-primary" data-ws="same">{{ __('فتح وردية بجرد الدرج') }}</a>
            @endif
        </div>
        @endunless
    </x-slot:actions>
    {{-- تابات الفواتير: أكثر من فاتورة مفتوحة على نفس الصندوق (Alt+N جديدة، Alt+1..8 تنقل) --}}
    @php
        $reqBtns = [
            ...($restaurant ? [['onclick' => 'POS.tables()', 'title' => 'Alt+T', 'label' => $restaurant['dining'] ? __('الطاولات والطلبات') : __('الطلبات المفتوحة'), 'badge' => '<span class="badge !px-1.5 tabular-nums" data-rest-count>0</span>']] : []),
            ['onclick' => 'POS.parked()', 'title' => 'F7', 'label' => __('الفواتير المعلقة'), 'badge' => '<span class="badge !px-1.5 tabular-nums" data-park-count>0</span>'],
            ['onclick' => 'POS.staffRequests()', 'title' => '', 'label' => __('طلبات الموظفين'), 'badge' => '<span class="badge !px-1.5 tabular-nums'.($requests->isNotEmpty() ? ' badge-warn' : '').'">'.$requests->count().'</span>'],
        ];
        // الطلب المسبق لصنف غير متوفر (TAS-3661): في التجزئة لمن يطلب الشراء
        $preorder = ! $restaurant && auth()->user()->can('request-purchase') && $register->location_id;
        if ($preorder) $reqBtns[] = ['onclick' => 'POS.preorder()', 'title' => '', 'label' => __('طلب مسبق لصنف غير متوفر'), 'badge' => ''];
        if (auth()->user()->can('sell')) $reqBtns[] = ['onclick' => 'POS.salesOrders()', 'title' => '', 'label' => __('أوامر البيع'), 'badge' => '<span class="badge !px-1.5 tabular-nums" data-so-count>0</span>'];
        if ($payLink) $reqBtns[] = ['onclick' => 'POS.payLinks()', 'title' => '', 'label' => __('روابط الدفع'), 'badge' => '<span class="badge !px-1.5 tabular-nums" data-link-count>0</span>'];
        if (auth()->user()->can('sell')) $reqBtns[] = ['onclick' => 'POS.onlineOrders()', 'title' => '', 'label' => __('طلبات المتجر الإلكتروني'), 'badge' => '<span class="badge !px-1.5 tabular-nums" data-online-count>0</span>'];
    @endphp
    @php
        $since = $register->openSession?->opened_at->timezone(config('app.display_timezone'))->format('H:i');
        $mi = 'flex w-full items-center justify-between gap-3 rounded-xl px-3 py-2.5 text-start text-sm hover:bg-slate-100 focus-visible:bg-slate-100 focus-visible:outline-none dark:hover:bg-slate-800 dark:focus-visible:bg-slate-800';
        $menu = 'absolute end-0 z-40 mt-2 w-72 rounded-2xl border border-slate-200 bg-white p-1.5 shadow-xl dark:border-slate-700 dark:bg-slate-900';
        $chev = '<svg class="size-4 shrink-0 transition [[open]>summary>&]:rotate-180" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path d="M6 9l6 6 6-6"/></svg>';
    @endphp
    {{-- صف واحد (TAS-2891): تابات الفواتير و«+ فاتورة» أولًا، ثم القوائم: «الطلبات» بمجموع عداداتها، و«العمليات»، والصندوق مع حالة الوردية
         شارة واحدة تفتح قائمة «الوردية». على الجوال يبقى «المزيد» هنا و«الإجراءات» بجانب العنوان. القوائم تُفتح بـ Enter وتُتنقل بالأسهم --}}
    @php $est = auth()->user()->establishment; $posLogo = $est?->logoUrl(); @endphp
    {{-- شريط وضع ملء الشاشة: هوية المتجر والصندوق والوردية والكاشير، وزر الخروج (مخفي خارج الوضع) --}}
    <div id="focusBar" class="mb-3 hidden items-center gap-3 border-b border-slate-200 pb-3 dark:border-slate-800">
        @if ($posLogo)<img src="{{ $posLogo }}" alt="" class="logo-img {{ $est->logoTone() }} h-9 w-12 shrink-0 object-contain">@endif
        <div class="min-w-0">
            <b class="block truncate text-base leading-tight">{{ $est?->name }}</b>
            <span class="block truncate text-xs text-slate-500">{{ $register->branch->name }} · {{ $register->name }}@if ($since) · {{ __('وردية منذ :time', ['time' => $since]) }}@endif</span>
        </div>
        <span class="ms-auto flex min-w-0 items-center gap-2 text-sm">
            <span class="grid size-8 shrink-0 place-items-center rounded-full bg-slate-900 text-xs font-bold text-white dark:bg-white dark:text-slate-900" aria-hidden="true">{{ mb_substr(auth()->user()->name, 0, 1) }}</span>
            <span class="truncate max-sm:hidden"><span class="text-xs text-slate-500">{{ __('الكاشير') }}</span> <b>{{ auth()->user()->name }}</b></span>
        </span>
        <button type="button" class="btn btn-ghost shrink-0 !py-1.5 text-sm" onclick="POS.focusMode(false)">
            <svg class="size-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M9 4v5H4M15 4v5h5M9 20v-5H4M15 20v-5h5"/></svg>{{ __('خروج من ملء الشاشة') }} <kbd class="kbd" data-key="Alt+Enter">Alt+Enter</kbd>
        </button>
    </div>
    <div class="mb-3 flex items-center gap-2 border-b border-slate-200 pb-3 dark:border-slate-800" id="posBar">
        <div id="invTabs" class="flex min-w-0 flex-1 items-center gap-1.5 overflow-x-auto py-0.5" role="tablist" aria-label="{{ __('الفواتير المفتوحة') }}"></div>
        @if ($register->openSession)<button type="button" id="netBadge" class="badge hidden shrink-0 items-center gap-1.5 whitespace-nowrap" onclick="POS.syncDlg()" aria-live="polite"></button>@endif
        {{-- الطلبات: المعلقة وطلبات الموظفين وأوامر البيع والمتجر الإلكتروني (والطاولات في المطعم) --}}
        <details class="relative shrink-0" data-dropdown data-pos-menu="requests">
            <summary class="btn btn-ghost list-none !py-1.5 text-sm" aria-haspopup="menu"><span class="max-sm:hidden">{{ __('الطلبات') }}</span><span class="sm:hidden">{{ __('المزيد') }}</span> <span class="badge !px-1.5 tabular-nums" data-req-total>0</span>{!! $chev !!}</summary>
            <div class="{{ $menu }}" role="menu">
                @foreach ($reqBtns as $b)
                    <button type="button" role="menuitem" class="{{ $mi }}" onclick="this.closest('details').open = false; {{ $b['onclick'] }}"><span>{{ $b['label'] }}@if ($b['title']) <kbd class="kbd ms-1">{{ $b['title'] }}</kbd>@endif</span> {!! $b['badge'] !!}</button>
                @endforeach
            </div>
        </details>
        @if ($register->openSession)
            {{-- العمليات: الفواتير السابقة وإعادة الطباعة (TAS-2892)، والمرتجع، والحركة النقدية، وشاشة العميل --}}
            <details class="relative shrink-0 max-sm:hidden" data-dropdown data-pos-menu="ops">
                <summary class="btn btn-ghost list-none !py-1.5 text-sm" aria-haspopup="menu">{{ __('العمليات') }}{!! $chev !!}</summary>
                <div class="{{ $menu }}" role="menu">
                    <button type="button" role="menuitem" class="{{ $mi }}" onclick="this.closest('details').open = false; POS.invoices()"><span>{{ __('الفواتير') }}</span><kbd class="kbd">Alt+I</kbd></button>
                    <button type="button" role="menuitem" class="{{ $mi }}" onclick="this.closest('details').open = false; POS.reprintLast()"><span>{{ __('طباعة آخر فاتورة') }}</span><kbd class="kbd">Alt+P</kbd></button>
                    @if ($freeCfg)<button type="button" role="menuitem" class="{{ $mi }}" onclick="this.closest('details').open = false; POS.free()"><span>{{ __('إضافة مجانية') }}</span><kbd class="kbd">Alt+A</kbd></button>@endif
                    <div class="my-1 border-t border-slate-100 dark:border-slate-800"></div>
                    @can('return')<button type="button" role="menuitem" class="{{ $mi }}" onclick="this.closest('details').open = false; POS.returns()"><span>{{ __('مرتجع / استبدال') }}</span><kbd class="kbd">F10</kbd></button>@endcan
                    @can('manage-cash')<button type="button" role="menuitem" class="{{ $mi }}" onclick="this.closest('details').open = false; POS.cashDlg()"><span>{{ __('حركة نقدية') }}</span><kbd class="kbd">F12</kbd></button>@endcan
                    <button type="button" role="menuitem" class="{{ $mi }}" onclick="this.closest('details').open = false; POS.screens()"><span>{{ __('شاشة العميل') }}</span><span id="scrBadge" class="{{ $remoteScreens ? '' : 'hidden' }} badge badge-good">{{ __('مربوطة') }}</span></button>
                    @can('manage-cash')<button type="button" role="menuitem" class="{{ $mi }}" onclick="this.closest('details').open = false; lfeenPrint.drawer().then(r => window.toast?.(r.message, r.ok ? 'success' : 'error'))"><span>{{ __('فتح الدرج') }}</span></button>@endcan
                    <a role="menuitem" href="{{ route('pos.devices', ['register' => $register->id]) }}" class="{{ $mi }}">{{ __('إعداد الأجهزة') }}</a>
                </div>
            </details>
            {{-- الصندوق وحالة الوردية شارة واحدة، ومنها تفاصيل الوردية وإغلاقها وتغيير الصندوق --}}
            <details class="relative shrink-0 max-sm:hidden" data-dropdown data-pos-menu="shift">
                <summary class="btn btn-ghost list-none !py-1.5 text-sm" aria-haspopup="menu" title="{{ __('وردية مفتوحة منذ :time', ['time' => $since]) }}">
                    <span class="size-2 rounded-full bg-emerald-500" aria-hidden="true"></span><span class="max-w-32 truncate">{{ $register->name }}</span><span class="text-xs text-slate-500 tabular-nums max-lg:hidden">{{ $since }}</span>{!! $chev !!}
                </summary>
                <div class="{{ $menu }}" role="menu">
                    <div class="px-3 pb-2 pt-1.5 text-xs text-slate-500"><b class="text-sm text-slate-900 dark:text-white">{{ $register->name }}</b><br>{{ $register->branch->name }} · {{ __('البيع من: :location', ['location' => $register->location?->name]) }}<br><span class="text-emerald-700 dark:text-emerald-400">{{ __('وردية مفتوحة منذ :time', ['time' => $since]) }}</span></div>
                    <a role="menuitem" href="{{ route('sessions.show', $register->openSession) }}" class="{{ $mi }}">{{ __('تفاصيل الوردية') }}</a>
                    <a role="menuitem" href="{{ route('sessions.show', $register->openSession) }}#close-form" class="{{ $mi }}">{{ __('إغلاق الوردية') }}</a>
                    <a role="menuitem" href="{{ route('pos') }}" class="{{ $mi }}" data-ws="same">{{ __('تغيير الصندوق') }}</a>
                    @if ($priceLists->isNotEmpty())
                    {{-- قائمة الأسعار لهذه الفاتورة (TAS-3039): الأسعار تتبع العميل (قائمته أو قائمة مجموعته) تلقائيًا، ومن له صلاحية قوائم الأسعار يغيّرها --}}
                    <div class="my-1 border-t border-slate-100 dark:border-slate-800"></div>
                    <label class="block px-3 pb-2 pt-1.5 text-sm"><span class="mb-1 block text-xs text-slate-500">{{ __('قائمة الأسعار') }}</span>
                        <select id="plSel" class="input !py-1.5 text-sm" @disabled(! $canPriceList)>
                            <option value="">{{ __('أسعار حسب العميل') }}</option>
                            @foreach ($priceLists as $pl)<option value="{{ $pl['id'] }}">{{ $pl['name'] }}</option>@endforeach
                        </select>
                    </label>
                    @endif
                </div>
            </details>
        @endif
        {{-- تحميل تطبيق سطح المكتب لكل مستخدم (TAS-3273): ملف نظام الجهاز مباشرة، ويختفي داخل التطبيق وعلى الآيباد --}}
        @php $deskOs = \App\Platform\DesktopLicenses::platformFor(request()->userAgent()); @endphp
        @if ($deskOs && \App\Platform\DesktopLicenses::file($deskOs))
            <a href="{{ route('desktop-app.download', ['platform' => $deskOs]) }}" id="deskApp" class="btn btn-ghost shrink-0 !py-1.5 text-sm max-sm:hidden" data-desktop-get="{{ $deskOs }}"
               title="{{ __('تحميل تطبيق سطح المكتب لـ:os', ['os' => __(\App\Models\DesktopDevice::PLATFORMS[$deskOs])]) }}">
                <svg class="size-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M3 4h18v12H3zM8 20h8M12 7v6m-3-3l3 3 3-3"/></svg><span class="max-xl:hidden">{{ __('تطبيق سطح المكتب') }}</span>
            </a>
            {{-- بعد تحميله على هذا الجهاز (BUG-3710، «حملته ولسا يجي تحميل»): الزر يذكّر بفتح التطبيق المثبت، فالطباعة المباشرة فيه لا في المتصفح.
                 والتحميل من جديد يبقى بالضغط مع Shift --}}
            <script>(() => {
                const a = document.getElementById('deskApp'), KEY = 'lfeen.desktop.downloaded';
                if (window.sabeelDesktop || (navigator.maxTouchPoints > 1 && /Mac/.test(navigator.platform))) return a.remove();
                const opened = () => { a.querySelector('span').textContent = @json(__('افتح التطبيق')); a.title = @json(__('التطبيق محمّل على هذا الجهاز: افتح «LFEEN POS» من سطح المكتب أو قائمة ابدأ. التحميل من جديد: Shift مع الضغط.')); };
                if (localStorage.getItem(KEY)) opened();
                a.addEventListener('click', e => {
                    if (localStorage.getItem(KEY) && !e.shiftKey) { e.preventDefault(); return window.toast?.(@json(__('التطبيق محمّل على هذا الجهاز. افتح «LFEEN POS» من أيقونته على سطح المكتب أو من قائمة ابدأ، وبيع منه لا من المتصفح، فتصل الفواتير إلى الطابعة مباشرة بلا نوافذ.')), 'warning'); }
                    localStorage.setItem(KEY, Date.now()); setTimeout(opened, 500);
                });
            })();</script>
        @endif
        {{-- وضع ملء الشاشة (TAS-2908): الكاشير وحده بلا قائمة جانبية ولا رأس --}}
        <button type="button" id="focusBtn" class="btn btn-ghost shrink-0 !px-2 !py-1.5 max-lg:hidden" onclick="POS.focusMode()" title="{{ __('ملء الشاشة') }} (Alt+Enter)" aria-pressed="false" aria-label="{{ __('ملء الشاشة') }}">
            <svg class="size-4 [[aria-pressed=true]>&]:hidden" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M4 9V4h5M20 9V4h-5M4 15v5h5M20 15v5h-5"/></svg>
            <svg class="size-4 [[aria-pressed=false]>&]:hidden" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M9 4v5H4M15 4v5h5M9 20v-5H4M15 20v-5h5"/></svg>
        </button>
    </div>
    {{-- مع وردية مفتوحة يغني هذا الصف عن رأس الصفحة على الشاشات من sm (العنوان في تبويب مساحة العمل) --}}
    @if ($register->openSession)<style>@media (min-width: 640px) { #pageHead { display: none } }</style>@endif
    {{-- TAS-2908: على الشاشات من lg تملأ البطاقتان الارتفاع حتى أسفل الشاشة (--posTop من السكربت)، والسلة تتمرر داخل بطاقتها،
         وأزرار الدفع ثابتة في أسفل بطاقة الملخص. ووضع ملء الشاشة يخفي القائمة الجانبية والرأس ويُظهر #focusBar --}}
    <style>
        @media (min-width: 1024px) {
            #posGrid { height: calc(100dvh - var(--posTop, 14rem) - 1.5rem); min-height: 26rem; }
            #posMain { display: flex; flex-direction: column; min-height: 0; }
            #posMain > .card { flex-shrink: 0; }
            #posMain > #cartCard { flex: 1 1 0; min-height: 0; display: flex; flex-direction: column; }
            #cartBox { flex: 1 1 auto; min-height: 0; overflow-y: auto; }
            #posSide { min-height: 0; }
            #sideCard { position: static; height: 100%; display: flex; flex-direction: column; overflow-y: auto; overscroll-behavior: contain; }
            #sideFoot { position: sticky; bottom: 0; margin-top: auto; padding-top: .25rem; background: inherit; }
        }
        html.pos-focus .side-rail, html.pos-focus #topBar, html.pos-focus #pageHead, html.pos-focus [data-sub-banner] { display: none !important; }
        html.pos-focus main { padding-top: .75rem; }
        html.pos-focus #focusBar { display: flex; }
    </style>
    <script>try { if (matchMedia('(min-width: 1024px)').matches && localStorage.getItem('pos.focus') === '1') document.documentElement.classList.add('pos-focus'); } catch (e) {}</script>

    {{-- تصنيفات المطعم صف أفقي فوق الأصناف (TAS-3112) --}}
    @php
        $catTop = $restaurant && ($register?->cat_layout ?? 'side') === 'top';
    @endphp
    @if ($restaurant)
    {{-- كاشير المطعم والمقهى (TAS-2968): الفئات عمود بجوار القائمة الجانبية، ثم أصناف الفئة بالاسم والسعر، ثم لوحة الطلب (السلة والملخص والأزرار).
         الشكل نفسه في وضعي اللمس ولوحة المفاتيح، وكاشير التجزئة لا يتغير --}}
    <style>
        #rCats { display: flex; gap: .375rem; overflow-x: auto; }
        @media (min-width: 1024px) {
            #rCats { flex-direction: column; overflow-x: hidden; overflow-y: auto; min-height: 0; overscroll-behavior: contain; }
            .pos-rest #posMain > #tilesBox { flex: 1 1 0; min-height: 0; display: flex; flex-direction: column; margin-bottom: 0; }
            .pos-rest #tiles { flex: 1 1 auto; min-height: 0; max-height: none; align-content: start; }
            .pos-rest #sideCard { overflow: hidden; }
            .pos-rest #sideTop { flex: 1 1 0; min-height: 0; display: flex; flex-direction: column; overflow-y: auto; overscroll-behavior: contain; }
            .pos-rest #sideTop > * { flex-shrink: 0; }
            .pos-rest #sideTop > #cartCard { flex: 1 1 auto; min-height: 7rem; display: flex; flex-direction: column; }
            .pos-rest #sideFoot > .grid { margin-top: .75rem; }
            .pos-rest #cartBox { flex: 1 1 auto; min-height: 0; overflow-y: auto; }
            #rCats.rcats-top { flex-direction: row; overflow-x: auto; overflow-y: hidden; flex-shrink: 0; }
        }
        #rCats.rcats-top > div { display: none; }
        #rCats.rcats-top .r-cat { width: auto; white-space: nowrap; border: 1px solid rgb(226 232 240); padding-block: .5rem; }
        html.dark #rCats.rcats-top .r-cat { border-color: rgb(51 65 85); }
        #rCats.rcats-top .r-cat-on { border-color: transparent; }
    </style>
    @endif
    <div id="posGrid" @class(['grid gap-4 max-lg:pb-24',
        'lg:grid-cols-[minmax(0,1fr)_19rem] xl:grid-cols-[minmax(0,1fr)_22rem] 2xl:grid-cols-[minmax(0,1fr)_25rem]' => ! $restaurant,
        'pos-rest lg:grid-cols-[9.5rem_minmax(0,1fr)_20rem] xl:grid-cols-[11rem_minmax(0,1fr)_24rem] 2xl:grid-cols-[12rem_minmax(0,1fr)_27rem]' => $restaurant && ! $catTop,
        'pos-rest lg:grid-cols-[minmax(0,1fr)_20rem] xl:grid-cols-[minmax(0,1fr)_24rem] 2xl:grid-cols-[minmax(0,1fr)_27rem]' => $catTop])>
        @if ($restaurant && ! $catTop)
        <nav id="rCats" class="card !p-2 max-lg:!px-3" aria-label="{{ __('الفئات') }}"></nav>
        @endif
        <section class="min-w-0" id="posMain">
            {{-- البحث: قائمة نتائج تحت الخانة (الأسهم + Enter)، ومسح الباركود يضيف مباشرة. المعرض بالصور للمطاعم (مرحلة ثانية) --}}
            <div class="card relative z-20 mb-3 !p-3">
                <div class="relative"><input id="scan" class="input text-lg" data-cam-scan placeholder="{{ __('امسح الباركود أو اكتب اسم الصنف أو رقمه…') }}" autocomplete="off" autofocus role="combobox" aria-expanded="false" aria-controls="hits" aria-autocomplete="list"></div>
                <div id="hits" role="listbox" aria-label="{{ __('نتائج البحث') }}" class="absolute inset-x-3 top-full z-30 -mt-1 hidden max-h-[60vh] overflow-y-auto rounded-xl border border-slate-200 bg-white p-1 shadow-xl dark:border-slate-700 dark:bg-slate-900"></div>
            </div>
            @if ($catTop)
            <nav id="rCats" class="rcats-top card mb-3 !p-2" aria-label="{{ __('الفئات') }}"></nav>
            @endif
            {{-- الأكثر استخدامًا (TAS-3111): المثبتة ثم الأكثر مبيعًا في الفرع، لمسة أو Shift+F1…F9 تضيف الصنف --}}
            <div id="favBox" class="card mb-3 hidden !px-3 !py-2" data-fav-box>
                <div class="flex items-center gap-2">
                    <span class="shrink-0 text-xs font-semibold text-slate-500 max-sm:hidden">{{ __('الأكثر استخدامًا') }}</span>
                    <div id="favBar" class="flex min-w-0 flex-1 gap-1.5 overflow-x-auto py-0.5" role="toolbar" aria-label="{{ __('الأكثر استخدامًا') }}"></div>
                    @if ($canPin)<button type="button" id="favEdit" class="shrink-0 rounded-full px-2 py-1 text-xs text-slate-500 underline hover:text-slate-900 dark:hover:text-white">{{ __('تخصيص') }}</button>@endif
                </div>
            </div>
            {{-- وضع اللمس: شبكة الأصناف بالتصنيفات (لمسة = يضاف) --}}
            <div id="tilesBox" @class(['card mb-3 !p-3', 'hidden' => ! $restaurant])>
                <div id="tileCats" @class(['mb-2 flex gap-1.5 overflow-x-auto pb-1', 'hidden' => $restaurant]) role="tablist" aria-label="{{ __('التصنيفات') }}"></div>
                <div id="tiles" class="grid max-h-[40vh] auto-rows-max grid-cols-[repeat(auto-fill,minmax(8.5rem,1fr))] gap-2 overflow-y-auto p-0.5"></div>
            </div>
            @unless ($restaurant) @include('pos.cart') @endunless
        </section>

        <section id="posSide">
            <div class="card sticky top-[calc(var(--stick,0px)+1rem)]" id="sideCard">
                {{-- في المطعم يتمرر هذا الجزء (النوع والطاولة والعميل والطلب) وحده، ويبقى الملخص والأزرار ظاهرين في الأسفل؛ وفي التجزئة لا أثر له --}}
                <div id="sideTop" @class(['contents' => ! $restaurant])>
                @if ($restaurant) @vite('resources/js/menu-map.js') @include('pos.restaurant-bar') @include('pos.cart') @endif
                {{-- TAS-3001: الملخص مختصر — العميل وقائمة الأسعار وتغييرها والخصومات والملاحظة في نافذة الدفع (F4).
                     هنا سطر صغير يظهر فقط حين يُختار عميل أو تُفعَّل قائمة أسعار، ويفتح اختيار العميل (F3). الحقل الأصلي مخفي ويبقى مصدر القيمة --}}
                {{-- التجزئة: حقل العميل ظاهر (#64)، والخصم في نافذة الدفع (Alt+D)، والملاحظة تحت الإجمالي (#66). المطعم: سطر صغير بعد الاختيار --}}
                <div id="partyBox" @class(['hidden' => $restaurant, 'mb-2' => ! $restaurant])>
                    <select id="party" class="input" data-picker="customer">
                        <option value="">{{ __('عميل نقدي') }}</option>
                        @foreach ($parties as $p)
                            <option value="{{ $p->id }}" data-phone="{{ $p->phone }}" data-kind="{{ $p->kind }}" data-vat="{{ $p->vat_number }}" @if ($p->kind === 'company' && ! ($taxFree ?? false)) data-gaps="{{ implode(__('، و'), \App\Services\Tax::buyerGaps($p)) }}" data-file="{{ route('parties.show', $p) }}" @endif data-deposit="{{ (float) $p->deposit_balance }}" @if ($p->prepaid_code) data-prepaid="{{ $p->prepaid_code }}" @endif data-terms="{{ (int) $p->payment_terms_days }}" data-points="{{ (int) $p->loyalty_points }}" @if ($cashback && (float) $p->cashback_balance > 0) data-cashback="{{ (float) $p->cashback_balance }}" @endif @if ($lfeenPoints && (int) $p->lfeen_points > 0) data-lfeen="{{ (int) $p->lfeen_points }}" @endif data-pl="{{ $p->price_list_id ?: $p->group_price_list_id }}" @isset($partyTiers[$p->id]) data-tier="{{ $partyTiers[$p->id]['name'] }}" data-tier-pct="{{ $partyTiers[$p->id]['discount'] }}" data-tier-mult="{{ $partyTiers[$p->id]['multiplier'] }}" @endisset>{{ $p->name }}{{ $p->kind === 'company' ? ' ('.__('شركة').')' : '' }}{{ (float) $p->deposit_balance > 0 ? ' · '.__('رصيد').' '.number_format((float) $p->deposit_balance, 2) : '' }}{{ $loyalty && $p->loyalty_points > 0 ? ' · '.number_format($p->loyalty_points).' '.__('نقطة') : '' }}</option>
                        @endforeach
                    </select>
                    {{-- نوع الفاتورة يُحدَّد في نافذة الدفع: ضريبية (B2B) تلقائيًا للشركة، ومبسطة للفرد والعميل النقدي --}}
                    <input type="hidden" id="type" value="simplified">
                </div>
                <div id="sideMeta" @class(['hidden flex-wrap items-center gap-1.5 text-sm', 'mb-3' => ! $restaurant, 'mb-1' => $restaurant])>
                    <span id="sideParty" class="hidden min-w-0 max-w-full items-center rounded-full border border-slate-200 dark:border-slate-700">
                        <button type="button" class="flex min-w-0 items-center gap-1.5 rounded-full py-1 pe-1 ps-2.5 hover:text-slate-900 dark:hover:text-white" onclick="document.getElementById('party-pk')?.click()" title="{{ __('تغيير العميل') }} (F3)">
                            <svg class="size-4 shrink-0 text-slate-500" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="8" r="4"/><path stroke-linecap="round" d="M4 20a8 8 0 0 1 16 0"/></svg>
                            <b id="sidePartyName" class="min-w-0 truncate"></b>
                        </button>
                        <button type="button" id="sidePartyX" class="me-1 grid size-6 shrink-0 place-items-center rounded-full text-slate-400 hover:bg-slate-100 hover:text-rose-600 dark:hover:bg-slate-800" aria-label="{{ __('إزالة العميل') }}" title="{{ __('إزالة العميل') }}">✕</button>
                    </span>
                    @if ($priceLists->isNotEmpty())<span id="plBadge" class="badge hidden whitespace-nowrap"></span>@endif
                </div>
 @if ($loyalty)<div id="loyInfo" class="mb-2 hidden flex-wrap items-center justify-between gap-x-2 gap-y-1 rounded-lg border border-slate-200 px-3 py-1.5 text-xs dark:border-slate-700"></div>@endif
                @if ($goalOn)<div id="goalInfo" class="mb-2 hidden rounded-lg border border-slate-200 px-3 py-2 text-xs dark:border-slate-700"></div>@endif
                <div id="reqBadge" class="mb-2 hidden rounded-lg bg-brand-50 px-3 py-2 text-sm text-brand-700"></div>
                <div id="joinNote" class="mb-2 hidden rounded-lg border border-emerald-300 bg-emerald-50 px-3 py-2 text-sm text-emerald-800 dark:border-emerald-800 dark:bg-emerald-950/40 dark:text-emerald-300" role="status" aria-live="polite"></div>
                @unless ($restaurant) @include('pos.totals') @endunless
                {{-- التجزئة (طلب حسن 03/12 #91): الخصم وكوده والسائح وقائمة الأسعار تحت الإجمالي كما كانت، وفي المطعم داخل نافذة الدفع --}}
                @unless ($restaurant)<div class="mt-3">@include('pos.adjust')</div>@endunless

                <div id="exBadge" class="mt-4 hidden items-center gap-2 rounded-xl border border-dashed border-slate-400 px-3 py-2 text-sm dark:border-slate-500"></div>
                <div id="apBadge" class="mt-3 hidden items-center gap-2 rounded-xl border border-slate-300 px-3 py-2 text-sm dark:border-slate-600"></div>
                <div id="paySum" class="mt-3 hidden flex-wrap gap-1.5 text-xs"></div>
                {{-- ملاحظة الفاتورة تحت الإجمالي (طلب حسن #66): زر يفتح نافذتها، وبعد الحفظ سطر صغير للتعديل أو الحذف (القيمة في #note المخفي)، ولها حقل في نافذة الدفع أيضًا --}}
                {{-- الوصفة الطبية (TAS-2980): تظهر مع الأصناف التي تُصرف بوصفة، ورقم زيارة المجمع الطبي يربطها بالزيارة --}}
                <div id="rxBox" class="mt-3 hidden rounded-xl border border-slate-300 p-3 dark:border-slate-600">
                    <div class="mb-2 text-sm font-semibold">{{ __('الوصفة الطبية') }} <span id="rxItems" class="text-xs font-normal text-slate-500"></span></div>
                    <div class="grid grid-cols-2 gap-2">
                        <input id="rxNo" class="input" maxlength="40" dir="ltr" placeholder="{{ __('رقم الوصفة') }}" aria-label="{{ __('رقم الوصفة') }}">
                        <input id="rxDoc" class="input" maxlength="120" placeholder="{{ __('الطبيب (اختياري)') }}" aria-label="{{ __('اسم الطبيب') }}">
                    </div>
                </div>
                <textarea id="note" hidden maxlength="500"></textarea>
                    @unless ($restaurant)
                    <button type="button" id="noteAdd" class="mt-2 inline-flex items-center gap-1.5 rounded-lg px-2 py-1 text-sm text-slate-500 hover:bg-slate-100 hover:text-slate-900 dark:hover:bg-slate-800 dark:hover:text-white">
                        <svg class="size-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" d="M12 5v14M5 12h14"/></svg>{{ __('إضافة ملاحظة على الفاتورة') }}
                    </button>
                    @endunless
                    <div id="noteShow" @class(['hidden items-center gap-2 rounded-xl border border-slate-200 px-3 py-1.5 text-sm dark:border-slate-700', 'mt-3' => ! $restaurant, 'mb-1' => $restaurant])>
                        <svg class="size-4 shrink-0 text-slate-400" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M4 6h16M4 12h16M4 18h10"/></svg>
                        <button type="button" id="noteText" class="min-w-0 flex-1 truncate text-start" title="{{ __('تعديل الملاحظة') }}"></button>
                        <button type="button" id="noteEditBtn" class="grid size-7 shrink-0 place-items-center rounded-lg text-slate-400 hover:bg-slate-100 hover:text-slate-700 dark:hover:bg-slate-800 dark:hover:text-slate-200" aria-label="{{ __('تعديل الملاحظة') }}" title="{{ __('تعديل الملاحظة') }}"><svg class="size-4" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="m16.9 4.6 2.5 2.5L8.5 18H6v-2.5L16.9 4.6z"/></svg></button>
                        <button type="button" id="noteDel" class="grid size-7 shrink-0 place-items-center rounded-lg text-slate-400 hover:bg-rose-50 hover:text-rose-600 dark:hover:bg-rose-950" aria-label="{{ __('حذف الملاحظة') }}" title="{{ __('حذف الملاحظة') }}"><svg class="size-4" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24"><path stroke-linecap="round" d="M6 6l12 12M18 6 6 18"/></svg></button>
                    </div>
                <div id="termSt" class="mt-3 hidden rounded-xl border border-slate-200 p-3 text-sm dark:border-slate-700" role="status" aria-live="polite"></div>
                {{-- أسطر بأقل من التكلفة (TAS-3219): تنبيه أو منع قبل نافذة الدفع، والأسطر معلَّمة في السلة --}}
                <div id="belowBox" class="mt-3 hidden items-start gap-2 rounded-xl border p-3 text-sm" role="status" aria-live="polite"></div>
                <div id="err" class="mt-3 hidden rounded-xl bg-red-50 p-3 text-sm text-red-700 dark:bg-red-950 dark:text-red-300"></div>
                {{-- على الشاشات الأصغر من lg تنتقل هذه الأزرار كلها إلى الشريط الثابت أسفل الشاشة (بلا تكرار) --}}
                </div>
                <div id="sideFoot">
                @if ($restaurant) @include('pos.totals') @endif
                {{-- في المطعم ستة أعمدة: «إرسال للمطبخ» و«الدفع» في صف واحد ليبقى الملخص ظاهرًا --}}
                <div @class(['mt-4 grid gap-2 max-lg:hidden', 'grid-cols-3' => ! $restaurant, 'grid-cols-6 [&>*]:col-span-2' => $restaurant])>
                    <button type="button" @class(['btn btn-ghost', '!py-1.5' => $restaurant]) onclick="POS.clearAsk()" title="Ctrl + Delete">{{ __('مسح') }}</button>
                    <button type="button" @class(['btn btn-ghost', '!py-1.5' => $restaurant]) onclick="POS.park()" title="F6 · Alt+H">{{ __('تعليق') }} <kbd class="kbd">F6</kbd></button>
                    <button type="button" @class(['btn btn-ghost', '!py-1.5' => $restaurant]) onclick="POS.parked()" title="F7 · Alt+L">{{ __('المعلقة') }} <span class="badge !px-1.5 tabular-nums" data-park-count>0</span></button>
                    @if ($restaurant)
                    <button type="button" id="rSend" @class(['btn btn-ghost !col-span-3 border-2 !border-current py-3 font-bold whitespace-nowrap', mb_strlen(__('إرسال للمطبخ')) > 14 ? '!px-2 text-sm' : 'text-base']) onclick="POS.rSend()" title="Alt+K"><span id="rSendTxt">{{ __('إرسال للمطبخ') }}</span> <kbd class="kbd max-xl:hidden">Alt+K</kbd></button>
                    @endif
                    <button type="button" id="payBtn" @class(['btn btn-primary', 'col-span-3' => ! $restaurant, '!col-span-3' => $restaurant, 'py-3 text-base']) onclick="POS.quickPay()" @disabled(! $register->openSession)>{{ __('الدفع') }} <kbd class="kbd !border-current/40 !bg-transparent !text-current">F4</kbd></button>
                </div>
                <div class="pos-keys-only mt-2 flex items-center justify-between gap-2 text-xs text-slate-500 max-lg:!hidden">
                    <button type="button" class="underline-offset-2 hover:underline" onclick="POS.direct()">{{ __('إصدار مباشر نقدًا') }} <kbd class="kbd">F9</kbd></button>
                    <button type="button" class="underline-offset-2 hover:underline" onclick="POS.priceCheck()">{{ __('فحص السعر') }} <kbd class="kbd">F11</kbd></button>
                    <button type="button" class="underline-offset-2 hover:underline" onclick="POS.keys()">{{ __('اختصارات لوحة المفاتيح') }} <kbd class="kbd">F1</kbd></button>
                </div>
                </div>
            </div>
        </section>
    </div>

    {{-- التابلت العمودي والجوال (طلب حسن 01/12): صف واحد — الإجمالي، و«المزيد» (العميل وتعليق والمعلقة والإصدار المباشر نقدًا
         وفحص السعر ومسح الفاتورة، وفي المطعم «للمطبخ»)، و«الدفع». الملخص (العميل، الدفعات، الملاحظة) تحت السلة --}}
    <div class="fixed inset-x-0 bottom-0 z-30 flex items-center gap-2 border-t border-slate-200 bg-white/95 px-4 pt-2.5 backdrop-blur lg:hidden dark:border-slate-800 dark:bg-slate-950/95" style="padding-bottom: max(.625rem, env(safe-area-inset-bottom))" data-pos-bar>
        <button type="button" class="min-w-0 flex-1 text-start" onclick="document.getElementById('posSide').scrollIntoView({behavior: 'smooth', block: 'start'})" title="{{ __('العميل والدفعات والملاحظة') }}">
            <span class="flex items-center gap-1 text-xs text-slate-500"><span>{{ __('الأصناف') }} <span id="mCount" class="tabular-nums">0</span></span><span aria-hidden="true">·</span><span class="underline underline-offset-2">{{ __('الملخص') }}</span></span>
            <span class="block whitespace-nowrap text-2xl font-bold leading-tight"><span id="mTotal" class="tabular-nums">0.00</span> <x-sar class="text-[0.8em]" /></span>
        </button>
        <details class="relative shrink-0" data-dropdown>
            <summary class="btn btn-ghost relative list-none !min-h-0 py-3 text-base">{{ __('المزيد') }}
                <span class="badge !min-w-0 !px-1.5 !py-0 !text-[10px] tabular-nums [&:not(.badge-warn)]:hidden" data-park-count>0</span>
                <svg class="size-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path d="M6 15l6-6 6 6"/></svg></summary>
            <div class="fixed inset-x-4 bottom-[calc(env(safe-area-inset-bottom)+5rem)] z-40 rounded-2xl sm:absolute sm:inset-x-auto sm:bottom-full sm:end-0 sm:mb-2 sm:w-72 border border-slate-200 bg-white p-1.5 shadow-xl dark:border-slate-700 dark:bg-slate-900" data-pos-more>
                <button type="button" class="flex w-full items-center gap-3 rounded-xl px-3 py-3 text-start text-sm font-medium hover:bg-slate-100 dark:hover:bg-slate-800" onclick="this.closest('details').open = false; document.getElementById('party-pk')?.click()">
                    <svg class="size-5 shrink-0 text-slate-500" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true"><circle cx="10" cy="8" r="4"/><path stroke-linecap="round" d="M3 20a7 7 0 0 1 14 0M19 8v6M16 11h6"/></svg>{{ __('العميل: اختيار أو إضافة') }}</button>
                @if ($restaurant)
                <button type="button" class="flex w-full items-center gap-3 rounded-xl px-3 py-3 text-start text-sm font-medium hover:bg-slate-100 dark:hover:bg-slate-800" onclick="this.closest('details').open = false; POS.rSend()">
                    <svg class="size-5 shrink-0 text-slate-500" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M4 19h16M5 16a7 7 0 0 1 14 0zM12 6v3"/></svg>{{ __('إرسال للمطبخ') }}</button>
                @endif
                <button type="button" class="flex w-full items-center gap-3 rounded-xl px-3 py-3 text-start text-sm font-medium hover:bg-slate-100 dark:hover:bg-slate-800" onclick="this.closest('details').open = false; POS.park()">
                    <svg class="size-5 shrink-0 text-slate-500" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path stroke-linecap="round" d="M10 9v6M14 9v6"/></svg>{{ __('تعليق الفاتورة') }}</button>
                <button type="button" class="flex w-full items-center gap-3 rounded-xl px-3 py-3 text-start text-sm font-medium hover:bg-slate-100 dark:hover:bg-slate-800" onclick="this.closest('details').open = false; POS.parked()">
                    <svg class="size-5 shrink-0 text-slate-500" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" d="M4 6h16M4 12h16M4 18h10"/></svg><span class="flex-1">{{ __('الفواتير المعلقة') }}</span><span class="badge !px-1.5 tabular-nums" data-park-count>0</span></button>
                <button type="button" class="flex w-full items-center gap-3 rounded-xl px-3 py-3 text-start text-sm font-medium hover:bg-slate-100 dark:hover:bg-slate-800" onclick="this.closest('details').open = false; POS.direct()" @disabled(! $register->openSession)>
                    <svg class="size-5 shrink-0 text-slate-500" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true"><rect x="2.5" y="6" width="19" height="12" rx="2"/><circle cx="12" cy="12" r="2.5"/></svg>{{ __('إصدار مباشر نقدًا') }}</button>
                <button type="button" class="flex w-full items-center gap-3 rounded-xl px-3 py-3 text-start text-sm font-medium hover:bg-slate-100 dark:hover:bg-slate-800" onclick="this.closest('details').open = false; POS.priceCheck()">
                    <svg class="size-5 shrink-0 text-slate-500" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M3 12V4a1 1 0 0 1 1-1h8l9 9-9 9-9-9z"/><circle cx="7.5" cy="7.5" r="1.5"/></svg>{{ __('فحص السعر') }}</button>
                @if ($preorder)
                <button type="button" class="flex w-full items-center gap-3 rounded-xl px-3 py-3 text-start text-sm font-medium hover:bg-slate-100 dark:hover:bg-slate-800" onclick="this.closest('details').open = false; POS.preorder()">
                    <svg class="size-5 shrink-0 text-slate-500" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M12 8v4l3 2M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0z"/></svg>{{ __('طلب مسبق لصنف غير متوفر') }}</button>
                @endif
                <div class="my-1 border-t border-slate-100 dark:border-slate-800"></div>
                <button type="button" class="flex w-full items-center gap-3 rounded-xl px-3 py-3 text-start text-sm font-medium hover:bg-slate-100 dark:hover:bg-slate-800 text-rose-600 dark:text-rose-400" onclick="this.closest('details').open = false; POS.clearAsk()">
                    <svg class="size-5 shrink-0" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M4 7h16M9 7V4h6v3M6 7l1 13h10l1-13M10 11v6M14 11v6"/></svg>{{ __('مسح الفاتورة الحالية') }}</button>
            </div>
        </details>
        <button type="button" id="mPayBtn" class="btn btn-primary min-w-28 shrink-0 !min-h-0 py-3 text-base font-bold" onclick="POS.quickPay()" @disabled(! $register->openSession)>{{ __('الدفع') }}</button>
    </div>

    {{-- شاشة العميل: نافذة على هذا الجهاز، أو ربط جهاز آخر برمز QR ثم اختيار الرقم الظاهر عليه من ثلاثة أرقام --}}
    <dialog id="scrDlg" class="m-auto w-full max-w-md rounded-2xl bg-white p-5 shadow-xl backdrop:bg-black/40 dark:bg-slate-900 dark:text-slate-100" aria-labelledby="scrTitle">
        <div class="flex items-center justify-between"><h3 id="scrTitle" class="text-lg font-bold">{{ __('شاشة العميل') }}</h3><button type="button" class="text-slate-400" onclick="this.closest('dialog').close()" aria-label="{{ __('إغلاق') }}">✕</button></div>
        <div id="scrHome" class="mt-4 space-y-4">
            <div class="grid grid-cols-2 gap-3">
                <button type="button" id="scrLocal" class="rounded-2xl border border-slate-200 p-4 text-start hover:border-slate-400 dark:border-slate-700 dark:hover:border-slate-500">
                    <div class="font-bold">{{ __('على هذا الجهاز') }}</div>
                    <div class="mt-1 text-xs text-slate-500">{{ __('نافذة تسحبها إلى شاشة ثانية موصولة بالجهاز') }}</div>
                </button>
                <button type="button" id="scrLink" class="rounded-2xl border border-slate-200 p-4 text-start hover:border-slate-400 dark:border-slate-700 dark:hover:border-slate-500">
                    <div class="font-bold">{{ __('ربط جهاز آخر') }}</div>
                    <div class="mt-1 text-xs text-slate-500">{{ __('امسح الرمز منه أو اكتب فيه كود الصندوق') }}</div>
                </button>
            </div>
            <form id="scrClaim" class="rounded-2xl border border-slate-200 p-4 dark:border-slate-700">
                <label for="scrClaimCode" class="font-bold">{{ __('كود الشاشة') }}</label>
                <p class="mt-1 text-xs text-slate-500">{!! __('افتح :url على الجهاز الآخر واكتب هنا الكود الظاهر عليه.', ['url' => '<bdi dir="ltr">'.e(preg_replace('#^https?://#', '', route('screens.code'))).'</bdi>']) !!}</p>
                <div class="mt-3 flex gap-2">
                    <input id="scrClaimCode" name="code" inputmode="numeric" autocomplete="off" maxlength="7" dir="ltr" placeholder="000000" class="input flex-1 text-center text-xl font-bold tracking-[0.3em] tabular-nums">
                    <button class="btn btn-primary">{{ __('ربط') }}</button>
                </div>
            </form>
            <div>
                <div class="mb-2 text-sm font-semibold">{{ __('الشاشات المربوطة') }}</div>
                <div id="scrList" class="divide-y divide-slate-100 rounded-xl border border-slate-200 text-sm dark:divide-slate-800 dark:border-slate-700"></div>
            </div>
        </div>
        <div id="scrQr" class="mt-4 hidden text-center">
            <div class="mx-auto w-fit rounded-2xl bg-white p-3"><img id="scrQrImg" alt="{{ __('رمز الربط') }}" class="size-56"></div>
            <p class="mt-3 font-semibold">{{ __('امسح الرمز بكاميرا الجهاز الآخر') }}</p>
            <p class="mt-1 text-sm text-slate-500">{{ __('سيظهر عليه رقم تختاره هنا. الرمز صالح :m دقائق.', ['m' => \App\Models\DisplayPairing::TTL_MINUTES]) }}</p>
            <div class="mt-4 border-t border-slate-200 pt-4 dark:border-slate-700">
                <p class="text-sm text-slate-500">{!! __('أو افتح :url على الجهاز الآخر واكتب كود الصندوق', ['url' => '<bdi dir="ltr">'.e(preg_replace('#^https?://#', '', route('screens.code'))).'</bdi>']) !!}</p>
                <div id="scrCode" dir="ltr" class="mt-2 text-4xl font-black tracking-[0.3em] tabular-nums"></div>
            </div>
            <button type="button" class="btn btn-ghost mt-4" data-scr-back>{{ __('رجوع') }}</button>
        </div>
        <div id="scrPick" class="mt-4 hidden text-center">
            <p class="text-sm text-slate-500">{{ __('طلب ربط من جهاز آخر') }}</p>
            <p class="mt-1 font-semibold">{{ __('اختر الرقم الظاهر على الجهاز الآخر') }}</p>
            <p class="mt-1 text-sm text-slate-500">{{ __('الاختيار الخطأ يلغي الربط حمايةً من ربط جهاز غريب.') }}</p>
            <div id="scrChoices" class="mt-4 grid grid-cols-3 gap-3"></div>
            <button type="button" class="btn btn-ghost mt-4" data-scr-back>{{ __('رفض') }}</button>
        </div>
    </dialog>

    <dialog id="apDlg" class="m-auto w-full max-w-sm rounded-2xl bg-white p-5 shadow-xl backdrop:bg-black/40 dark:bg-slate-900 dark:text-slate-100" aria-labelledby="apTitle">
        <form id="apForm" class="space-y-3">
            <div class="flex items-center justify-between"><h3 id="apTitle" class="text-lg font-bold">{{ __('موافقة المدير') }}</h3><button type="button" class="text-slate-400" onclick="this.closest('dialog').close()" aria-label="{{ __('إغلاق') }}">✕</button></div>
            <p id="apInfo" class="text-sm text-slate-600 dark:text-slate-300"></p>
            <div><label class="label" for="apPin">{{ __('رمز المدير') }}</label><input id="apPin" type="password" class="input text-center text-2xl tracking-[0.5em]" dir="ltr" inputmode="numeric" maxlength="6" autocomplete="off" required></div>
            <div><label class="label" for="apReason">{{ __('السبب (اختياري)') }}</label><input id="apReason" class="input" maxlength="200" placeholder="{{ __('عميل دائم، تلف بسيط…') }}"></div>
            <div id="apErr" class="hidden rounded-xl bg-red-50 p-3 text-sm text-red-700 dark:bg-red-950 dark:text-red-300"></div>
            <div class="flex justify-end gap-2"><button type="button" class="btn btn-ghost" onclick="this.closest('dialog').close()">{{ __('إلغاء') }}</button><button id="apBtn" class="btn btn-primary">{{ __('موافقة') }}</button></div>
        </form>
    </dialog>

    <dialog id="bcDlg" class="m-auto w-full max-w-md rounded-2xl bg-white p-5 shadow-xl backdrop:bg-black/40 dark:bg-slate-900 dark:text-slate-100" aria-labelledby="bcTitle">
        <div class="space-y-3">
            <div class="flex items-center justify-between"><h3 id="bcTitle" class="text-lg font-bold">{{ __('البيع بأقل من التكلفة') }}</h3><button type="button" class="text-slate-400" onclick="this.closest('dialog').close()" aria-label="{{ __('إغلاق') }}">✕</button></div>
            <ul id="bcInfo" class="list-disc space-y-1 rounded-xl bg-amber-50 py-3 pe-3 ps-7 text-sm text-amber-900 dark:bg-amber-950/40 dark:text-amber-200"></ul>
            <p class="text-sm text-slate-600 dark:text-slate-300">{{ __('ستصدر الفاتورة بخسارة في هذه الأصناف. راجع السعر والخصم، أو تابع إن كان البيع مقصودًا.') }}</p>
            <div class="flex justify-end gap-2"><button type="button" class="btn btn-ghost" onclick="this.closest('dialog').close()">{{ __('مراجعة الأسعار') }}</button><button type="button" id="bcBtn" class="btn btn-primary">{{ __('متابعة البيع') }}</button></div>
        </div>
    </dialog>

    @can('manage-cash')
    <dialog id="cashDlg" class="m-auto w-full max-w-md rounded-2xl bg-white p-5 shadow-xl backdrop:bg-black/40 dark:bg-slate-900 dark:text-slate-100" aria-labelledby="cashTitle">
        <form id="cashForm" class="space-y-3">
            <div class="flex items-center justify-between"><h3 id="cashTitle" class="text-lg font-bold">{{ __('حركة نقدية على الدرج') }}</h3><button type="button" class="text-slate-400" onclick="this.closest('dialog').close()" aria-label="{{ __('إغلاق') }}">✕</button></div>
            <div class="grid grid-cols-3 gap-1 rounded-xl bg-slate-100 p-1 text-sm dark:bg-slate-800" role="radiogroup" aria-label="{{ __('نوع الحركة') }}">
                @foreach (['drop' => __('سحب من الدرج'), 'pay_in' => __('إيداع في الدرج'), 'expense' => __('صرف نثري')] as $k => $l)
                    <label class="cursor-pointer"><input type="radio" name="kind" value="{{ $k }}" class="peer sr-only" @checked($k === 'drop')><span class="block whitespace-nowrap rounded-lg px-1 py-1.5 text-center max-sm:text-xs peer-checked:bg-white peer-checked:font-semibold peer-checked:shadow-sm peer-focus-visible:ring-2 peer-focus-visible:ring-brand-500 dark:peer-checked:bg-slate-950">{{ $l }}</span></label>
                @endforeach
            </div>
            {{-- الصرف النثري: على من؟ المحل (مصروف)، أو موظف بسلفة تُخصم من راتبه، أو عهدة تُسوّى لاحقًا --}}
            <div id="cashOnBox" class="hidden">
                <div class="label">{{ __('على من؟') }}</div>
                @php $cashOn = array_filter(['shop' => __('مصروف أو شراء'), 'supplier' => $cashSuppliers->isNotEmpty() ? __('دفعة لمورد') : null, 'advance' => $advanceEmployees->isNotEmpty() ? __('سلفة موظف') : null, 'custody' => __('عهدة')]); @endphp
                <div @class(['grid gap-1 rounded-xl border border-slate-200 p-1 text-sm dark:border-slate-700', 'grid-cols-2' => count($cashOn) === 4, 'grid-cols-3' => count($cashOn) !== 4]) role="radiogroup" aria-label="{{ __('على من؟') }}">
                    @foreach ($cashOn as $k => $l)
                        <label class="cursor-pointer"><input type="radio" name="on" value="{{ $k }}" class="peer sr-only" @checked($k === 'shop')><span class="block whitespace-nowrap rounded-lg px-1 py-1.5 text-center max-sm:text-xs peer-checked:bg-brand-600 peer-checked:font-semibold peer-checked:text-on-brand peer-focus-visible:ring-2 peer-focus-visible:ring-brand-500">{{ $l }}</span></label>
                    @endforeach
                </div>
            </div>
            <p id="cashHint" class="text-xs text-slate-500"></p>
            <div><label class="label" for="cashAmt">{{ __('المبلغ') }}</label><input id="cashAmt" type="number" min="0.01" step="0.01" class="input text-lg tabular-nums" inputmode="decimal" required></div>
            <div id="cashAccBox"><label class="label" for="cashAcc" id="cashAccLbl">{{ __('إلى') }}</label>
                <select id="cashAcc" class="input">@foreach ($drawerAccounts as $a)<option value="{{ $a->id }}">{{ $a->name }} · {{ __(\App\Models\FinancialAccount::TYPES[$a->type] ?? $a->type) }}</option>@endforeach
                    @if ($custodyAccounts->isNotEmpty())<optgroup data-custody label="{{ __('استرداد عهدة') }}">@foreach ($custodyAccounts as $a)<option value="{{ $a->id }}">{{ $a->name }} · {{ __('رصيد') }} {{ number_format((float) $a->balance, 2) }}</option>@endforeach</optgroup>@endif
                </select></div>
            <div id="cashEmpBox" class="hidden grid grid-cols-[minmax(0,1fr)_6rem] gap-2">
                <div><label class="label" for="cashEmp">{{ __('الموظف') }}</label><select id="cashEmp" class="input">@foreach ($advanceEmployees as $e)<option value="{{ $e->id }}">{{ $e->name }}{{ $e->code ? ' · '.$e->code : '' }}</option>@endforeach</select></div>
                <div><label class="label" for="cashInst">{{ __('الأقساط') }}</label><input id="cashInst" type="number" min="1" max="{{ \App\Services\AdvanceService::MAX_INSTALLMENTS }}" value="1" class="input tabular-nums" inputmode="numeric"></div>
            </div>
            <div id="cashSupBox" class="hidden"><label class="label" for="cashSup">{{ __('المورد') }}</label>
                <select id="cashSup" class="input">@foreach ($cashSuppliers as $s)<option value="{{ $s->id }}">{{ $s->name }}{{ (float) $s->balance < 0 ? ' · '.__('مستحق').' '.number_format(-(float) $s->balance, 2) : '' }}</option>@endforeach</select></div>
            <div id="cashCusBox" class="hidden"><label class="label" for="cashCus">{{ __('المستلم') }}</label>
                <select id="cashCus" class="input">@foreach ($custodians as $c)<option value="{{ $c->id }}" @selected($c->id === auth()->id())>{{ $c->name }}</option>@endforeach</select></div>
            <div id="cashExpBox" class="hidden"><label class="label" for="cashExp">{{ __('نوع المصروف') }}</label>
                <select id="cashExp" class="input">@foreach (\App\Models\CashMovement::EXPENSE_TYPES as $k => $l)<option value="{{ $k }}" @selected($k === 'hospitality')>{{ __($l) }}</option>@endforeach</select></div>
            <div><label class="label" for="cashNote">{{ __('ملاحظة') }}</label><input id="cashNote" class="input" maxlength="255" placeholder="{{ __('مثال: تسليم للخزنة، فكة من الإدارة، ماء للمحل') }}"></div>
            <div id="cashErr" class="hidden rounded-xl bg-red-50 p-3 text-sm text-red-700 dark:bg-red-950 dark:text-red-300"></div>
            <div id="cashOk" class="hidden rounded-xl border border-slate-300 p-3 text-sm dark:border-slate-600"></div>
            <div class="flex justify-end gap-2"><button type="button" class="btn btn-ghost" onclick="this.closest('dialog').close()">{{ __('إغلاق') }}</button><button id="cashBtn" class="btn btn-primary">{{ __('تسجيل') }}</button></div>
        </form>
    </dialog>
    @endcan

    <dialog id="noteDlg" class="m-auto w-full max-w-md rounded-2xl bg-white p-5 shadow-xl backdrop:bg-black/40 dark:bg-slate-900 dark:text-slate-100" aria-labelledby="noteTitle">
        <form id="noteForm" class="space-y-3">
            <div class="flex items-center justify-between"><h3 id="noteTitle" class="text-lg font-bold">{{ __('ملاحظة الفاتورة') }}</h3><button type="button" class="text-slate-400" onclick="this.closest('dialog').close()" aria-label="{{ __('إغلاق') }}">✕</button></div>
            <textarea id="noteInput" rows="4" maxlength="500" class="input resize-none" placeholder="{{ __('مثل: التسليم غدًا، أو رقم طلب العميل') }}"></textarea>
            <p class="text-xs text-slate-500">{{ __('تظهر في الفاتورة المطبوعة.') }}</p>
            <div class="flex justify-end gap-2"><button type="button" class="btn btn-ghost" onclick="this.closest('dialog').close()">{{ __('إلغاء') }}</button><button class="btn btn-primary">{{ __('حفظ') }}</button></div>
        </form>
    </dialog>

    <dialog id="codeDlg" class="m-auto w-full max-w-sm rounded-2xl bg-white p-5 shadow-xl backdrop:bg-black/40 dark:bg-slate-900 dark:text-slate-100" aria-labelledby="codeTitle">
        <form id="codeForm" class="space-y-3">
            <div class="flex items-center justify-between"><h3 id="codeTitle" class="text-lg font-bold">{{ __('كود الخصم') }}</h3><button type="button" class="text-slate-400" onclick="this.closest('dialog').close()" aria-label="{{ __('إغلاق') }}">✕</button></div>
            <input id="codeInput" class="input text-center font-mono text-lg uppercase tracking-widest" dir="ltr" maxlength="40" autocomplete="off" required placeholder="WINTER25">
            <p id="codeErr" class="hidden text-sm font-semibold text-rose-600" role="alert"></p>
            <p class="text-xs text-slate-500">{{ __('يُطبَّق العرض على الأصناف المشمولة في السلة، ويُتحقق من صلاحيته وحد استخدامه عند الدفع.') }}</p>
            <button type="button" class="text-sm font-medium text-slate-600 underline underline-offset-4 hover:text-slate-900 dark:text-slate-300 dark:hover:text-white" onclick="this.closest('dialog').close(); POS.discount()" @if (! ($discounts['invoice'] ?? true)) hidden @endif>{{ __('خصم بنسبة أو مبلغ بدل الكود') }}</button>
            <div class="flex justify-end gap-2"><button type="button" class="btn btn-ghost" onclick="this.closest('dialog').close()">{{ __('إلغاء') }}</button><button class="btn btn-primary" id="codeOk">{{ __('تطبيق') }}</button></div>
        </form>
    </dialog>
    @if ($tourist ?? null)
    <dialog id="tourDlg" class="m-auto w-full max-w-md rounded-2xl bg-white p-5 shadow-xl backdrop:bg-black/40 dark:bg-slate-900 dark:text-slate-100" aria-labelledby="tourTitle">
        <form id="tourForm" class="space-y-3">
            <div class="flex items-center justify-between"><h3 id="tourTitle" class="text-lg font-bold">{{ __('فاتورة سائح') }}</h3><button type="button" class="text-slate-400" onclick="this.closest('dialog').close()" aria-label="{{ __('إغلاق') }}">✕</button></div>
            <p class="text-xs text-slate-500">{{ __('تُصدر بلا ضريبة على السلع التي يخرج بها السائح، وتبقى الضريبة على المستثنى (الخدمات والمستهلَك داخل المملكة). اكتب البيانات كما في جوازه.') }}</p>
            <div><label class="label" for="tourN">{{ __('الاسم') }}</label><input id="tourN" class="input" maxlength="120" required autocomplete="off"></div>
            <div class="grid gap-3 sm:grid-cols-2">
                <div><label class="label" for="tourP">{{ __('رقم الجواز') }}</label><input id="tourP" class="input font-mono uppercase" dir="ltr" maxlength="30" required autocomplete="off"></div>
                <div><label class="label" for="tourC">{{ __('الجنسية') }}</label><select id="tourC" class="input" @required($tourist['nationality'])><option value="">{{ __('اختر…') }}</option>@foreach ($tourist['countries'] as $code => $name)<option value="{{ $code }}">{{ $name }}</option>@endforeach</select></div>
            </div>
            <div class="flex justify-end gap-2"><button type="button" class="btn btn-ghost" onclick="this.closest('dialog').close()">{{ __('إلغاء') }}</button><button class="btn btn-primary">{{ __('تطبيق') }}</button></div>
        </form>
    </dialog>
    @endif
    <dialog id="clrDlg" class="m-auto w-full max-w-sm rounded-2xl bg-white p-5 shadow-xl backdrop:bg-black/40 dark:bg-slate-900 dark:text-slate-100" aria-labelledby="clrTitle">
        <form id="clrForm" class="space-y-3">
            <div class="flex items-center justify-between"><h3 id="clrTitle" class="text-lg font-bold">{{ __('مسح الفاتورة الحالية') }}</h3><button type="button" class="text-slate-400" onclick="this.closest('dialog').close()" aria-label="{{ __('إغلاق') }}">✕</button></div>
            <p id="clrInfo" class="text-sm text-slate-600 dark:text-slate-300"></p>
            <div class="flex flex-wrap gap-1.5" id="clrChips">@foreach (\App\Models\PosVoid::REASONS as $r)<button type="button" data-r="{{ __($r) }}" class="rounded-full border border-slate-300 px-3 py-1 text-xs hover:border-brand-500 aria-pressed:border-brand-600 aria-pressed:bg-brand-600 aria-pressed:text-on-brand dark:border-slate-600" aria-pressed="false">{{ __($r) }}</button>@endforeach</div>
            <div><label class="label" for="clrReason">{{ __('السبب') }}</label><input id="clrReason" class="input" maxlength="200" placeholder="{{ __('اختر من الأعلى أو اكتب') }}"></div>
            <p class="text-xs text-slate-500">{{ __('يُسجَّل المسح في «الإلغاءات قبل الإصدار» باسمك مع الأصناف والقيمة.') }}</p>
            <div class="flex justify-end gap-2"><button type="button" class="btn btn-ghost" onclick="this.closest('dialog').close()">{{ __('رجوع') }}</button><button class="btn bg-rose-600 text-white hover:bg-rose-700">{{ __('مسح الفاتورة كاملة') }}</button></div>
        </form>
    </dialog>

    <dialog id="giftDlg" class="m-auto w-full max-w-md overflow-hidden rounded-2xl border border-slate-200 bg-white p-0 shadow-2xl backdrop:bg-black/50 dark:border-slate-800 dark:bg-slate-900 dark:text-slate-100" aria-labelledby="gTitle">
        <form id="giftForm">
            <div class="flex items-center justify-between gap-3 border-b border-slate-200 px-6 py-4 dark:border-slate-800"><h3 id="gTitle" class="text-lg font-bold">{{ __('الدفع ببطاقة هدية') }}</h3><button type="button" class="grid size-8 shrink-0 place-items-center rounded-full text-slate-400 hover:bg-slate-100 hover:text-slate-900 dark:hover:bg-slate-800 dark:hover:text-white" onclick="this.closest('dialog').close()" aria-label="{{ __('إغلاق') }}">✕</button></div>
            <div class="space-y-3 px-6 py-5">
                <div><label class="label" for="gCode">{{ __('رقم البطاقة') }}</label><input id="gCode" class="input text-lg tracking-wider" dir="ltr" autocomplete="off" placeholder="{{ __('امسح الباركود أو اكتب الرقم') }}" required></div>
                <div id="gPinBox" class="hidden"><label class="label" for="gPin">{{ __('الرمز السري') }}</label><input id="gPin" class="input" dir="ltr" inputmode="numeric" maxlength="8" autocomplete="off"></div>
                <div id="gInfo" class="hidden rounded-xl border border-slate-200 p-3 text-sm dark:border-slate-700"></div>
                <div id="gErr" class="hidden rounded-xl bg-red-50 p-3 text-sm text-red-700 dark:bg-red-950 dark:text-red-300"></div>
            </div>
            <div class="flex items-center justify-end gap-2 border-t border-slate-200 bg-slate-50 px-6 py-3 dark:border-slate-800 dark:bg-slate-900/60"><button type="button" class="btn btn-ghost" onclick="this.closest('dialog').close()">{{ __('إلغاء') }}</button><button id="gBtn" class="btn btn-primary min-w-28">{{ __('تحقق وأضف') }}</button></div>
        </form>
    </dialog>

    {{-- المنتج الموزون بدون ملصق ميزان: الكاشير يدخل الوزن --}}
    <dialog id="weighDlg" class="m-auto w-full max-w-sm rounded-2xl bg-white p-5 shadow-xl backdrop:bg-black/40 dark:bg-slate-900 dark:text-slate-100" aria-labelledby="wTitle">
        <form id="weighForm" class="space-y-3">
            <div class="flex items-center justify-between gap-3"><h3 id="wTitle" class="text-lg font-bold"></h3><button type="button" class="text-slate-400" onclick="this.closest('dialog').close()" aria-label="{{ __('إغلاق') }}">✕</button></div>
            <div><label class="label" for="wKg">{{ __('الوزن (كجم)') }}</label><input id="wKg" type="number" step="0.001" min="0.001" class="input text-2xl tabular-nums" dir="ltr" required></div>
            <div class="flex gap-1.5">@foreach ([0.25, 0.5, 1, 2] as $kg)<button type="button" data-kg="{{ $kg }}" class="btn btn-ghost flex-1 !py-1 tabular-nums">{{ $kg }}</button>@endforeach</div>
            <div class="flex items-center justify-between rounded-xl bg-slate-100 px-3 py-2 dark:bg-slate-800"><span id="wRate" class="text-sm text-slate-500"></span><b id="wTotal" class="text-xl tabular-nums"></b></div>
            <button class="btn btn-primary w-full">{{ __('إضافة') }}</button>
        </form>
    </dialog>

    @can('stock')
    {{-- صنف جديد من البحث: البحث ما لقى الصنف → إضافة سريعة وينضاف للفاتورة مباشرة --}}
    <dialog id="newDlg" class="m-auto w-full max-w-md rounded-2xl bg-white p-0 shadow-xl backdrop:bg-black/40 dark:bg-slate-900 dark:text-slate-100" aria-labelledby="nTitle">
        <form id="newForm" class="space-y-4 p-5" novalidate>
            <div class="flex items-center justify-between gap-3"><h3 id="nTitle" class="text-lg font-bold">{{ __('صنف جديد') }}</h3><button type="button" class="text-slate-400" onclick="this.closest('dialog').close()" aria-label="{{ __('إغلاق') }}">✕</button></div>
            <div class="grid grid-cols-2 gap-1 rounded-xl bg-slate-100 p-1 text-sm dark:bg-slate-800" role="radiogroup" aria-label="{{ __('النوع') }}">
                <label class="pk-seg"><input type="radio" name="type" value="stock" class="sr-only" checked><span>{{ __('صنف مخزني') }}</span></label>
                <label class="pk-seg"><input type="radio" name="type" value="service" class="sr-only"><span>{{ __('خدمة') }}</span></label>
            </div>
            <div><label class="label" for="nName">{{ __('اسم الصنف') }}</label><input id="nName" name="name" class="input" maxlength="255" required><p class="pk-err" data-err="name"></p></div>
            <div class="grid grid-cols-2 gap-3">
                <div><label class="label" for="nPrice">{{ __('سعر البيع') }} @unless ($taxFree ?? false)<span class="text-xs font-normal text-slate-500">({{ $pricesIncludeVat ? __('شامل الضريبة') : __('قبل الضريبة') }})</span>@endunless</label><input id="nPrice" name="price" type="number" step="0.01" min="0" class="input tabular-nums" dir="ltr" required><p class="pk-err" data-err="price"></p></div>
                <div><label class="label" for="nCost">{{ __('التكلفة') }} <span class="text-xs font-normal text-slate-500">{{ __('(اختياري)') }}</span></label><input id="nCost" name="cost" type="number" step="0.01" min="0" class="input tabular-nums" dir="ltr"><p class="pk-err" data-err="cost"></p></div>
                <div><label class="label" for="nBarcode">{{ __('الباركود') }}</label><div class="relative"><input id="nBarcode" name="barcode" class="input tabular-nums" data-cam-scan="fill" dir="ltr" maxlength="64" placeholder="{{ __('امسحه أو اتركه فارغًا') }}"></div><p class="pk-err" data-err="barcodes"></p></div>
                <div><label class="label" for="nUnit">{{ __('الوحدة') }}</label><input id="nUnit" name="unit" class="input" maxlength="20" placeholder="{{ __('حبة') }}" list="nUnits"><datalist id="nUnits">@foreach (['حبة', 'علبة', 'كرتون', 'كجم', 'لتر', 'متر', 'باكت'] as $u)<option value="{{ $u }}">@endforeach</datalist><p class="pk-err" data-err="unit"></p></div>
                <div class="col-span-2" data-n-stock><label class="label" for="nQty">{{ __('الكمية المتوفرة في «:location»', ['location' => $register->location?->name]) }}</label><input id="nQty" name="opening_qty" type="number" step="any" min="0" class="input tabular-nums" dir="ltr" placeholder="0"><p class="pk-err" data-err="opening_qty"></p>
                    @unless ($allowNegative)<p class="mt-1 text-xs text-slate-500">{{ __('تُضاف إلى رصيد الموقع (تعبئة يدوية). بدونها لا يمكن بيعه لأن البيع بالسالب غير مسموح.') }}</p>@endunless
                </div>
            </div>
            <div class="flex items-center justify-between rounded-xl bg-slate-100 px-3 py-2 text-sm dark:bg-slate-800"><span class="text-slate-500">{{ __('السعر للعميل') }}</span><b id="nShown" class="text-lg tabular-nums">0.00</b></div>
            <button id="nSave" class="btn btn-primary w-full">{{ __('حفظ وإضافة للفاتورة') }}</button>
        </form>
    </dialog>
    {{-- صنف من مكتبة المنتجات بلا سعر مقترح (TAS-2983): يكتب التاجر سعره ثم يُضاف إلى أصنافه وإلى الفاتورة --}}
    <dialog id="libDlg" class="m-auto w-full max-w-md rounded-2xl bg-white p-0 shadow-xl backdrop:bg-black/40 dark:bg-slate-900 dark:text-slate-100" aria-labelledby="lTitle">
        <form id="libForm" class="space-y-4 p-5" novalidate>
            <div class="flex items-center justify-between gap-3"><h3 id="lTitle" class="text-lg font-bold">{{ __('إضافة صنف من المكتبة') }}</h3><button type="button" class="text-slate-400" onclick="this.closest('dialog').close()" aria-label="{{ __('إغلاق') }}">✕</button></div>
            <div class="flex items-center gap-3 rounded-xl border border-slate-200 p-3 dark:border-slate-700">
                <img id="lImg" src="data:," alt="" class="size-14 shrink-0 rounded-lg bg-white object-contain" hidden>
                <div class="min-w-0 flex-1"><div id="lName" class="font-semibold"></div><div id="lMeta" class="text-xs text-slate-500"></div></div>
            </div>
            <div><label class="label" for="lPrice">{{ __('سعر البيع') }} @unless ($taxFree ?? false)<span class="text-xs font-normal text-slate-500">({{ $pricesIncludeVat ? __('شامل الضريبة') : __('قبل الضريبة') }})</span>@endunless</label><input id="lPrice" name="price" type="number" step="0.01" min="0" class="input tabular-nums" dir="ltr" required><p class="pk-err" data-err="price"></p>
                <p class="mt-1 text-xs text-slate-500">{{ __('لا سعر مقترح لهذا الصنف. يُضاف إلى أصنافك بسعرك، وتعدّله متى شئت.') }}</p></div>
            <button id="lSave" class="btn btn-primary w-full">{{ __('حفظ وإضافة للفاتورة') }}</button>
        </form>
    </dialog>
    @endcan

    {{-- لوحة أرقام: خصم الفاتورة (نسبة/مبلغ)، والكمية والخصم في وضع اللمس --}}
    <dialog id="padDlg" class="m-auto w-full max-w-sm rounded-2xl bg-white p-0 shadow-xl backdrop:bg-black/40 dark:bg-slate-900 dark:text-slate-100" aria-labelledby="padTitle">
        <form id="padForm" class="space-y-3 p-5" novalidate>
            <div class="flex items-center justify-between gap-3"><h3 id="padTitle" class="text-lg font-bold"></h3><button type="button" class="text-slate-400" onclick="this.closest('dialog').close()" aria-label="{{ __('إغلاق') }}">✕</button></div>
            <div id="padSeg" class="grid grid-cols-2 gap-1 rounded-xl bg-slate-100 p-1 text-sm dark:bg-slate-800" role="radiogroup" aria-label="{{ __('نوع الخصم') }}">
                <label class="pk-seg"><input type="radio" name="ptype" value="pct" class="sr-only" checked><span>{{ __('نسبة %') }}</span></label>
                <label class="pk-seg"><input type="radio" name="ptype" value="amt" class="sr-only"><span>{{ __('مبلغ (⃁)') }}</span></label>
            </div>
            <div class="relative"><input id="padVal" class="input !py-3 text-center text-3xl font-bold tabular-nums" dir="ltr" inputmode="decimal" autocomplete="off" aria-label="{{ __('القيمة') }}"><span id="padUnit" class="pointer-events-none absolute inset-y-0 start-4 flex items-center text-2xl font-semibold text-slate-400"></span></div>
            <p id="padHint" class="-mt-1 text-xs text-slate-500" hidden></p>
            <div id="padChipsBox"><div id="padChipsHead" class="mb-1 text-xs font-medium text-slate-500" hidden></div><div id="padChips" class="flex flex-wrap gap-1.5"></div></div>
            <div id="padKeys" class="grid grid-cols-3 gap-2" dir="ltr">
                @foreach (['7', '8', '9', '4', '5', '6', '1', '2', '3', '.', '0', '⌫'] as $k)<button type="button" class="pad-key" data-k="{{ $k }}" @if ($k === '⌫') aria-label="{{ __('مسح رقم') }}" @endif>{{ $k }}</button>@endforeach
            </div>
            <div id="padInfo" class="space-y-1 rounded-xl bg-slate-100 px-3 py-2 text-sm dark:bg-slate-800"></div>
            <p id="padErr" class="pk-err"></p>
            @if ($promoCodes ?? false)<button type="button" id="padCode" class="-mt-1 text-sm font-medium text-slate-600 underline underline-offset-4 hover:text-slate-900 dark:text-slate-300 dark:hover:text-white" hidden>{{ __('لدى العميل كود خصم؟') }}</button>@endif
            <div class="grid grid-cols-2 gap-2"><button type="button" id="padClear" class="btn btn-ghost">{{ __('إزالة الخصم') }}</button><button class="btn btn-primary">{{ __('تطبيق') }}</button></div>
        </form>
    </dialog>

    <dialog id="variantDlg" class="m-auto w-full max-w-lg rounded-2xl bg-white p-5 shadow-xl backdrop:bg-black/40 dark:bg-slate-900 dark:text-slate-100" aria-labelledby="vTitle">
        <div class="mb-3 flex items-center justify-between gap-3"><h3 id="vTitle" class="text-lg font-bold"></h3><button type="button" class="text-slate-400" onclick="this.closest('dialog').close()" aria-label="{{ __('إغلاق') }}">✕</button></div>
        <div id="vList" class="grid max-h-[60vh] grid-cols-2 gap-2 overflow-y-auto sm:grid-cols-3"></div>
    </dialog>

    {{-- الدفع السريع: طريقة واحدة للمتبقي بعد العربون/النقاط/البطاقات، والفئات النقدية تحسب الباقي للعميل --}}
    {{-- عمودان على سطح المكتب (TAS-2911): الأول للمطلوب والعميل والتوصيل، والثاني لطريقة الدفع والمبلغ والإصدار. وعمود واحد على الجوال --}}
    {{-- «شبكة — على شاشة العميل» (TAS-4036): المبلغ والتعليمات والحالة الحية حتى ترد الشاشة، وعند الفشل يرجع الكاشير إلى الدفع --}}
    <dialog id="tapDlg" class="m-auto w-full max-w-md rounded-2xl bg-white p-6 shadow-xl backdrop:bg-black/50 dark:bg-slate-900 dark:text-slate-100" aria-labelledby="tapTitle">
        <div class="flex items-start justify-between gap-3">
            <div class="min-w-0">
                <div id="tapTitle" class="text-lg font-bold">{{ __('الدفع بالبطاقة على شاشة العميل') }}</div>
                <div id="tapTerm" class="truncate text-sm text-slate-500"></div>
            </div>
            <span id="tapBadge" class="badge badge-warn shrink-0" aria-live="polite">{{ __('بانتظار العميل') }}</span>
        </div>
        <div class="mt-4 flex items-center justify-center gap-4">
            <span id="tapIco" class="grid size-16 shrink-0 place-items-center rounded-2xl bg-slate-100 dark:bg-slate-800" aria-hidden="true">
                <svg class="size-9" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24"><rect x="3" y="6" width="13" height="9" rx="1.5"/><path d="M3 9.5h13M17.5 8.5a4 4 0 0 1 0 6M20 6.5a7 7 0 0 1 0 10"/></svg>
            </span>
            <div><div class="text-sm text-slate-500">{{ __('المبلغ') }}</div><div id="tapAmt" class="text-4xl font-bold tabular-nums"></div></div>
        </div>
        <p id="tapHint" class="mt-4 rounded-xl bg-slate-100 p-3 text-center text-sm font-semibold dark:bg-slate-800">{{ __('اطلب من العميل أن يقرّب بطاقته أو جواله من شاشة العميل.') }}</p>
        {{-- المراحل: بانتظار البطاقة، ثم القراءة، ثم موافقة البنك --}}
        <ol id="tapSteps" class="mt-4 grid grid-cols-3 gap-2 text-center text-xs" aria-label="{{ __('مراحل الدفع') }}">
            <li data-step="0" class="rounded-lg border border-slate-200 px-1 py-2 dark:border-slate-700">{{ __('بانتظار البطاقة') }}</li>
            <li data-step="1" class="rounded-lg border border-slate-200 px-1 py-2 dark:border-slate-700">{{ __('جارٍ القراءة') }}</li>
            <li data-step="2" class="rounded-lg border border-slate-200 px-1 py-2 dark:border-slate-700">{{ __('بانتظار البنك') }}</li>
        </ol>
        <p id="tapSt" class="mt-3 min-h-5 text-center text-sm text-slate-600 dark:text-slate-300" role="status" aria-live="polite"></p>
        <p id="tapErr" class="mt-3 hidden rounded-xl bg-red-50 p-3 text-sm text-red-700 dark:bg-red-950/40 dark:text-red-300" role="alert"></p>
        <div id="tapWaitAct" class="mt-4 grid">
            <button type="button" id="tapCancel" class="btn btn-ghost">{{ __('إلغاء') }}</button>
        </div>
        {{-- بعد الرفض أو الإلغاء أو انتهاء المهلة: إعادة المحاولة، أو مبلغ أقل والباقي بطريقة أخرى، أو طريقة أخرى --}}
        <div id="tapFailAct" class="mt-4 hidden grid-cols-3 gap-2">
            <button type="button" id="tapRetry" class="btn btn-primary">{{ __('إعادة المحاولة') }}</button>
            <button type="button" id="tapAmount" class="btn btn-ghost">{{ __('تعديل المبلغ') }}</button>
            <button type="button" id="tapOther" class="btn btn-ghost">{{ __('طريقة أخرى') }}</button>
        </div>
    </dialog>

    <dialog id="payDlg" class="m-auto w-full max-w-lg rounded-2xl bg-white p-5 shadow-xl backdrop:bg-black/40 md:max-w-4xl md:p-6 dark:bg-slate-900 dark:text-slate-100" aria-labelledby="qTitle">
        <form id="payForm" class="space-y-4">
            <div class="flex items-center justify-between"><h3 id="qTitle" class="text-lg font-bold">{{ __('الدفع') }}</h3><button type="button" class="grid size-8 place-items-center rounded-full text-slate-400 hover:bg-slate-100 hover:text-slate-900 dark:hover:bg-slate-800 dark:hover:text-white" onclick="this.closest('dialog').close()" aria-label="{{ __('إغلاق') }}">✕</button></div>
            <div class="grid gap-4 md:grid-cols-2 md:gap-6">
            <div class="space-y-4">
            <div class="rounded-xl bg-slate-50 p-4 text-center dark:bg-slate-800/60">
                <div id="qDueL" class="text-xs text-slate-500">{{ __('المطلوب') }}</div>
                <div class="whitespace-nowrap text-4xl font-bold"><span id="qDue" class="tabular-nums"></span> <x-sar class="text-[0.7em]" /></div>
                {{-- تجاهل الكسور: خصم على الفاتورة بقدر الهللات فيصير الإجمالي رقمًا صحيحًا --}}
                <button type="button" id="fracBtn" class="mt-1 hidden text-xs text-slate-500 underline-offset-2 hover:underline" onclick="POS.ignoreFraction()"></button>
            </div>
            {{-- العميل في نافذة الدفع (طلب حسن 01/12): يُختار أو يُضاف هنا أيضًا، لأن الكاشير يتذكره غالبًا عند الدفع --}}
            {{-- الاسم بجانب عنوانه في بداية السطر (لا في الطرف المقابل)، وزر التغيير في النهاية --}}
            {{-- وتحت الاسم جواله ونقاطه وعربونه، وزرّا «استخدام النقاط» و«استخدام العربون» حين تسمح إعدادات الولاء (طلب حسن 02/12) --}}
            <div class="rounded-xl border border-slate-200 px-3 py-2 text-sm dark:border-slate-700">
                <div class="flex items-center gap-3">
                    <span class="grid size-9 shrink-0 place-items-center rounded-full bg-slate-100 text-slate-600 dark:bg-slate-800 dark:text-slate-300"><svg class="size-5" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="8" r="4"/><path stroke-linecap="round" d="M4 20a8 8 0 0 1 16 0"/></svg></span>
                    <button type="button" class="min-w-0 flex-1 text-start" onclick="document.getElementById('party-pk')?.click()"><span class="block text-xs text-slate-500">{{ __('العميل') }}</span><b id="qParty" class="block truncate"></b><span id="qPartyMeta" class="block truncate text-xs text-slate-500"></span></button>
                    <button type="button" class="shrink-0 rounded-full border border-slate-200 px-3 py-1 text-xs font-semibold hover:border-slate-400 dark:border-slate-700 dark:hover:border-slate-500" onclick="document.getElementById('party-pk')?.click()" aria-label="{{ __('تغيير العميل') }}">{{ __('تغيير') }}</button>
                </div>
                <div id="qPartyUse" class="mt-2 hidden flex-wrap gap-1.5 border-t border-slate-100 pt-2 dark:border-slate-800"></div>
            </div>
            {{-- الطباعة (طلب حسن 09/12، BUG-3705): يختارها الكاشير قبل الإصدار، فتُطبع الفاتورة مرة واحدة ولا تظهر نافذة ثانية بعد البيع.
                 الاختيار يُحفظ لهذا الصندوق على الجهاز، وأول مرة يتبع إعداد الطباعة التلقائية --}}
            <div>
                <span class="label" id="qPrL">{{ __('الطباعة') }}</span>
                <div id="qPr" class="grid grid-cols-3 gap-1 rounded-xl bg-slate-100 p-1 dark:bg-slate-800" role="radiogroup" aria-labelledby="qPrL">
                    @foreach (['thermal' => __('حرارية'), 'a4' => 'A4', 'none' => __('بدون طباعة')] as $k => $l)<button type="button" role="radio" aria-checked="false" data-pk="{{ $k }}" class="rounded-lg px-2 py-1.5 text-xs font-semibold leading-tight text-slate-600 transition aria-checked:bg-white aria-checked:text-slate-900 aria-checked:shadow-sm dark:text-slate-300 dark:aria-checked:bg-slate-950 dark:aria-checked:text-white">{{ $l }}</button>@endforeach
                </div>
            </div>
            @if ($restaurant) @include('pos.adjust') @endif
            {{-- نوع الفاتورة: العميل الشركة لمنشأة مسجلة ضريبيًا فاتورته ضريبية (B2B) دائمًا (Tax::invoiceType)، ويظهر هنا مع ما ينقص ملفه. الفرد والعميل النقدي مبسطة --}}
            <div id="qType" class="hidden rounded-xl border border-slate-200 px-3 py-2 dark:border-slate-700">
                <div class="flex items-center justify-between gap-2 text-sm"><span class="text-slate-500">{{ __('نوع الفاتورة') }}</span><b>{{ __('فاتورة ضريبية (B2B)') }}</b></div>
                <div id="qTypeHint" class="mt-1.5 hidden text-xs text-amber-700 dark:text-amber-400"><span id="qTypeGaps"></span> <a id="qTypeFile" class="font-semibold underline underline-offset-2" target="_blank" rel="noopener">{{ __('فتح ملف العميل') }}</a></div>
            </div>
            {{-- التوصيل (TAS-2911): يظهر حين في السلة سطر «توصيل». عنوان من عناوين العميل أو عنوان جديد، ثم المنفذ ورسومه --}}
            @if ($delivery)
            <section id="qShip" class="hidden space-y-3 rounded-xl border border-slate-200 p-3 dark:border-slate-700" aria-labelledby="qShipT">
                <div class="flex items-center justify-between gap-2">
                    <h4 id="qShipT" class="flex items-center gap-2 text-sm font-bold"><svg class="size-5" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M3 7h11v9H3zM14 10h4l3 3v3h-7"/><circle cx="7" cy="17.5" r="1.5"/><circle cx="17" cy="17.5" r="1.5"/></svg>{{ __('التوصيل') }}</h4>
                    <span id="qShipCount" class="text-xs text-slate-500"></span>
                </div>
                <p id="qShipNoParty" class="hidden text-sm text-slate-500">{{ __('اختر العميل أولًا لتحديد عنوان التوصيل.') }}</p>
                <div id="qShipBody" class="space-y-3">
                    <div>
                        <div class="mb-1 flex items-center justify-between gap-2"><span class="label !mb-0" id="qAddrL">{{ __('عنوان التوصيل') }}</span><button type="button" id="qAddrNew" class="text-xs font-semibold hover:underline">{{ __('+ عنوان جديد') }}</button></div>
                        <div id="qAddrList" class="max-h-60 space-y-1.5 overflow-y-auto" role="radiogroup" aria-labelledby="qAddrL"></div>
                    </div>
                    <div>
                        <span class="label" id="qViaL">{{ __('منفذ التوصيل') }}</span>
                        <div id="qVia" class="grid grid-cols-3 gap-1 rounded-xl bg-slate-100 p-1 dark:bg-slate-800" role="radiogroup" aria-labelledby="qViaL">
                            @foreach ($delivery['channels'] as $k => $l)<button type="button" role="radio" aria-checked="false" data-via="{{ $k }}" class="rounded-lg px-2 py-1.5 text-xs font-semibold leading-tight text-slate-600 transition aria-checked:bg-white aria-checked:text-slate-900 aria-checked:shadow-sm disabled:opacity-40 dark:text-slate-300 dark:aria-checked:bg-slate-950 dark:aria-checked:text-white">{{ $l }}</button>@endforeach
                        </div>
                    </div>
                    <div id="qDrvRow" class="hidden"><label class="label" for="qDrv">{{ __('المندوب') }}</label><select id="qDrv" class="input">@foreach ($delivery['drivers'] as $d)<option value="{{ $d['id'] }}">{{ $d['name'] }}</option>@endforeach</select></div>
                    <div id="qCarRow" class="hidden"><label class="label" for="qCar">{{ __('شركة التوصيل') }}</label><select id="qCar" class="input">@foreach ($delivery['carriers'] as $c)<option value="{{ $c['id'] }}">{{ $c['name'] }}</option>@endforeach</select></div>
                    <p id="qViaHint" class="hidden text-xs text-slate-500"></p>
                    <div class="grid grid-cols-2 gap-2">
                        <div><label class="label" for="qFee">{{ __('رسوم التوصيل') }}</label><input id="qFee" class="input tabular-nums" inputmode="decimal" autocomplete="off" dir="ltr" placeholder="0.00"></div>
                        <div><label class="label" for="qShipNote">{{ __('ملاحظة للتوصيل') }}</label><input id="qShipNote" class="input" maxlength="300" autocomplete="off"></div>
                    </div>
                </div>
            </section>
            @endif
            </div>
            <div class="space-y-4">
            {{-- طريقة الدفع (TAS-2900): حقل اختيار واحد بدل صف الأزرار، يعرض المتاح فقط بترتيب أنواع الحسابات، ومنه «تقسيم على أكثر من طريقة».
                 الأسهم ↑ ↓ تغيّر الطريقة والقائمة مغلقة، والمسافة أو Alt+↓ تفتحها. أرصدة العميل (بطاقة هدية، نقاط، عربون) مجموعة في آخرها --}}
            <div class="relative" id="qPickBox">
                <div class="mb-1 flex items-center justify-between gap-2"><span class="label !mb-0" id="qPickL">{{ __('طريقة الدفع') }}</span><span class="hidden text-[11px] text-slate-500 sm:inline"><kbd class="kbd">Space</kbd> {{ __('القائمة') }}</span></div>
                <button type="button" id="qPick" class="flex w-full items-center gap-3 rounded-xl border border-slate-300 bg-white px-3 py-2 text-start transition hover:border-slate-500 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-slate-900 dark:border-slate-600 dark:bg-slate-900 dark:hover:border-slate-400 dark:focus-visible:outline-white" aria-haspopup="listbox" aria-expanded="false" aria-controls="qList" aria-labelledby="qPickL qPickName">
                    <span id="qPickIco" class="grid size-9 shrink-0 place-items-center rounded-lg border border-slate-300 text-slate-700 dark:border-slate-600 dark:text-slate-200" aria-hidden="true"></span>
                    <span class="min-w-0 flex-1"><b id="qPickName" class="block truncate"></b><span id="qPickSub" class="block truncate text-xs text-slate-500"></span></span>
                    <svg class="size-4 shrink-0 text-slate-500 transition [[aria-expanded=true]>&]:rotate-180" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="m6 9 6 6 6-6"/></svg>
                </button>
                <div id="qList" class="absolute inset-x-0 top-full z-30 mt-1 hidden max-h-[22rem] overflow-y-auto rounded-xl border border-slate-200 bg-white p-1 shadow-xl dark:border-slate-700 dark:bg-slate-900" role="listbox" aria-labelledby="qPickL" tabindex="-1"></div>
                {{-- أزرار الأرصدة باقية مخفية: syncPoints وsyncDeposit تحدد ظهورها، والقائمة تقرأ حالتها --}}
                <div class="hidden" aria-hidden="true">
                    @if (\App\Support\Addons::on(auth()->user()->establishment, 'gift_cards'))<button type="button" id="giftBtn" tabindex="-1" onclick="POS.giftDialog()"></button>@endif
                    <button type="button" id="ptsBtn" class="hidden" tabindex="-1" onclick="POS.addPay('points')"></button>
                    <button type="button" id="cbBtn" class="hidden" tabindex="-1" onclick="POS.addPay('cashback')"></button>
                    <button type="button" id="lpBtn" class="hidden" tabindex="-1" onclick="POS.addPay('lfeen_points')"></button>
                    <button type="button" id="depBtn" class="hidden" tabindex="-1" onclick="POS.addPay('deposit')"></button>
                </div>
            </div>
            <div id="qQuick" class="space-y-4">
            {{-- طرق النوع المختار (البنوك تحت التحويل، والأجهزة تحت الشبكة، وتابي وتمارا تحت «اشترِ الآن وادفع لاحقًا») --}}
            <div id="qLeaf" class="hidden flex-wrap gap-1.5 rounded-xl bg-slate-100 p-1 dark:bg-slate-800" role="radiogroup" aria-label="{{ __('الطريقة') }}"></div>
            {{-- جدول الدفعات المسجلة تحت طرق الدفع (بطاقة، نقاط، عربون، أو مبلغ جزئي): تُحذف بـ ✕، والمطلوب أعلاه هو الباقي بعدها --}}
            <div id="qPre" class="hidden overflow-hidden rounded-xl border border-slate-200 dark:border-slate-700"></div>
            <div data-panel="cash" class="space-y-3">
                <div><label class="label" for="qTender">{{ __('المبلغ المستلم') }}</label><input id="qTender" class="input text-center text-2xl font-bold tabular-nums" inputmode="decimal" autocomplete="off" dir="ltr"></div>
                <div id="qNotes" class="flex flex-wrap gap-1.5"></div>
                <div class="flex items-center justify-between rounded-xl border border-slate-200 px-4 py-3 dark:border-slate-700"><span id="qChangeL" class="font-semibold">{{ __('الباقي للعميل') }}</span><span class="whitespace-nowrap text-2xl font-bold"><span id="qChange" class="tabular-nums">0.00</span> <x-sar class="text-[0.7em] opacity-70" /></span></div>
            </div>
            <div data-panel="card" class="hidden grid-cols-2 gap-2">
                <div class="col-span-2"><label class="label" for="qCardAmt">{{ __('المبلغ') }}</label><input id="qCardAmt" class="input text-center text-2xl font-bold tabular-nums" inputmode="decimal" autocomplete="off" dir="ltr"></div>
                <div class="hidden"><label class="label" for="qTerm">{{ __('جهاز الشبكة') }}</label><select id="qTerm" class="input">@foreach ($terminals as $t)<option value="{{ $t['id'] }}">{{ $t['name'] }} · {{ $t['terminal_id'] }}{{ $t['integration'] === 'integrated' ? ' ('.__('مربوط').')' : '' }}</option>@endforeach @if ($screenCard['id'] ?? null)<option value="{{ $screenCard['id'] }}">{{ $screenCard['name'] }}</option>@endif</select></div>
                <div class="col-span-2" id="qCardRefRow"><label class="label" for="qCardRef" id="qCardRefL">{{ __('رقم الموافقة') }}</label><input id="qCardRef" class="input" dir="ltr" autocomplete="off"></div>
            </div>
            <div data-panel="transfer" class="hidden grid-cols-2 gap-2">
                <div class="col-span-2"><label class="label" for="qTrAmt">{{ __('المبلغ') }}</label><input id="qTrAmt" class="input text-center text-2xl font-bold tabular-nums" inputmode="decimal" autocomplete="off" dir="ltr"></div>
                <div id="qAccRow" class="hidden"><label class="label" for="qAcc" id="qAccL">{{ __('إلى حساب') }}</label><select id="qAcc" class="input"></select></div>
                <div class="col-span-2" id="qTrRefRow"><label class="label" for="qTrRef" id="qTrRefL">{{ __('رقم التحويل') }}</label><input id="qTrRef" class="input" dir="ltr" autocomplete="off"></div>
            </div>
            <div data-panel="credit" class="hidden rounded-xl border border-slate-200 p-3 text-sm dark:border-slate-700"></div>
            {{-- رابط دفع (TAS-3003): الطرق المسموحة للعميل في الرابط وجواله، والفاتورة على حسابه حتى يدفع --}}
            <div data-panel="link" class="hidden space-y-3 rounded-xl border border-slate-200 p-3 text-sm dark:border-slate-700" id="qLinkPanel"></div>
            {{-- حقول الطريقة ومرفقاتها كما حددها المالك في «طرق الدفع» --}}
            <div id="qReq" class="hidden grid-cols-2 gap-2"></div>
            </div>
            {{-- تقسيم المبلغ على أكثر من طريقة: سطر لكل طريقة مختارة بمبلغها، وآخر سطر لم يُكتب مبلغه يأخذ الباقي تلقائيًا --}}
            <div id="qSplit" class="hidden space-y-2">
                <div class="space-y-2" id="pays"></div>
                <div class="space-y-1 rounded-xl border border-slate-200 px-4 py-3 text-sm dark:border-slate-700">
                    <div class="flex justify-between"><span>{{ __('المدفوع') }}</span><span class="whitespace-nowrap"><span id="tPaid" class="tabular-nums">0.00</span> <x-sar class="opacity-70" /></span></div>
                    <div class="flex justify-between text-base font-semibold"><span id="lRest">{{ __('المتبقي') }}</span><span class="whitespace-nowrap"><span id="tRest" class="tabular-nums">0.00</span> <x-sar class="opacity-70" /></span></div>
                </div>
            </div>
            {{-- دفعة جزئية بالطريقة الحالية ثم طريقة أخرى للباقي (الشبكة تتكرر بأكثر من بطاقة) --}}
            <div id="qMore" class="flex flex-wrap items-center justify-between gap-2">
                <button type="button" id="qAddPay" class="btn btn-ghost !px-3 !py-1.5 text-sm">{{ __('+ إضافة طريقة دفع أخرى') }}</button>
                <span id="qMoreHint" class="hidden text-sm text-slate-500">{{ __('لباقي المبلغ: اختر عميلًا للدفع «على الحساب».') }}</span>
                <button type="button" id="qNoteBtn" class="text-sm text-slate-500 hover:underline">{{ __('+ ملاحظة على الفاتورة') }}</button>
            </div>
            <div id="qNoteRow" class="hidden"><label class="label" for="qNote">{{ __('ملاحظة على الفاتورة') }}</label><input id="qNote" class="input" maxlength="500" autocomplete="off" placeholder="{{ __('تظهر في الفاتورة المطبوعة') }}"></div>
            <div id="qTermSt" class="hidden rounded-xl border border-slate-200 p-3 text-sm dark:border-slate-700" role="status" aria-live="polite"></div>
            <div id="qErr" class="hidden rounded-xl bg-red-50 p-3 text-sm text-red-700 dark:bg-red-950 dark:text-red-300"></div>
            <div class="flex items-center gap-2">
                <button id="qBtn" class="btn btn-primary flex-1 py-3 text-base">{{ __('إصدار الفاتورة') }} <kbd class="kbd !border-current/40 !bg-transparent !text-current">Enter</kbd></button>
            </div>
            <p id="qHint" class="text-center text-[11px] text-slate-500"><kbd class="kbd">↑</kbd> <kbd class="kbd">↓</kbd> {{ __('تغيير طريقة الدفع · المبلغ الأقل من المطلوب يُكمَل بطريقة أخرى') }}</p>
            </div>
            </div>
        </form>
    </dialog>
    @if ($delivery)
        {{-- عنوان جديد للعميل من نافذة الدفع: حقول ملف العميل نفسها، ويُحفظ دون مغادرة نقطة البيع --}}
        <x-form-dialog id="addrDlg" :label="__('عنوان')" action="#" wide>
            <div class="sm:col-span-2"><label class="label" for="pa-label">{{ __('التسمية') }}</label><input id="pa-label" name="label" class="input" required maxlength="100" placeholder="{{ __('المنزل، العمل، المستودع…') }}"></div>
            @include('partials.geo-address', ['id' => 'pa', 'prefix' => ''])
            <div><label class="label" for="pa-contact">{{ __('اسم المستلم') }}</label><input id="pa-contact" name="contact_name" class="input" maxlength="100"></div>
            <div><label class="label" for="pa-phone">{{ __('الجوال') }}</label><input id="pa-phone" name="phone" class="input" dir="ltr" inputmode="tel" placeholder="05xxxxxxxx"></div>
            <div class="sm:col-span-2"><label class="label" for="pa-details">{{ __('وصف أو رابط الموقع') }}</label><input id="pa-details" name="details" class="input" maxlength="255" placeholder="{{ __('بجوار…، أو رابط خرائط Google') }}"></div>
            <p id="paErr" class="hidden rounded-xl bg-red-50 p-3 text-sm text-red-700 sm:col-span-2 dark:bg-red-950 dark:text-red-300" role="alert"></p>
        </x-form-dialog>
    @endif

    {{-- الفواتير (TAS-2892): آخر فاتورة على الصندوق بزر طباعة بارز، ثم فواتير الوردية الحالية (أو اليوم أو الصندوق كله) مع البحث.
         إعادة الطباعة تحمل علامة «نسخة» وتُسجَّل في سجل الفاتورة --}}
    <dialog id="invDlg" class="m-auto w-full max-w-2xl rounded-2xl bg-white p-5 shadow-xl backdrop:bg-black/40 dark:bg-slate-900 dark:text-slate-100" aria-labelledby="ivTitle">
        <div class="mb-3 flex items-center justify-between gap-3"><h3 id="ivTitle" class="text-lg font-bold">{{ __('الفواتير') }}</h3><button type="button" class="text-slate-400" onclick="this.closest('dialog').close()" aria-label="{{ __('إغلاق') }}">✕</button></div>
        <div id="ivLast" class="mb-4 hidden items-center gap-3 rounded-xl border border-slate-200 bg-slate-50 p-3 dark:border-slate-700 dark:bg-slate-800/60"></div>
        <div class="mb-3 flex flex-wrap items-center gap-2">
            <div class="relative min-w-0 flex-1 basis-56">
                <svg class="pointer-events-none absolute start-3 top-1/2 size-4 -translate-y-1/2 text-slate-400" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path stroke-linecap="round" d="m20 20-3.5-3.5"/></svg>
                <input id="ivQ" type="search" class="input !ps-9" autocomplete="off" placeholder="{{ __('رقم الفاتورة أو العميل أو الجوال') }}" aria-label="{{ __('بحث في الفواتير') }}">
            </div>
            <div class="flex shrink-0 gap-1 rounded-xl bg-slate-100 p-1 dark:bg-slate-800" role="radiogroup" aria-label="{{ __('النطاق') }}" id="ivScope">
                @foreach (['shift' => 'الوردية', 'today' => 'اليوم', 'register' => 'الصندوق'] as $k => $l)
                    <button type="button" role="radio" data-scope="{{ $k }}" class="rounded-lg px-3 py-1.5 text-sm text-slate-500 aria-checked:bg-white aria-checked:font-semibold aria-checked:text-slate-900 aria-checked:shadow-sm dark:aria-checked:bg-slate-950 dark:aria-checked:text-white">{{ __($l) }}</button>
                @endforeach
            </div>
        </div>
        <div id="ivList" class="max-h-[50vh] divide-y divide-slate-100 overflow-y-auto rounded-xl border border-slate-200 dark:divide-slate-800 dark:border-slate-700" aria-live="polite"></div>
        <button type="button" id="ivMore" class="btn btn-ghost mt-2 hidden w-full text-sm">{{ __('عرض المزيد') }}</button>
    </dialog>

    {{-- الدفع بلا عميل (TAS-2889): خطوة قصيرة قبل نافذة الدفع حسب «الدفع في نقطة البيع». Enter يتابع، وA يفتح البحث عن عميل أو إضافته --}}
    {{-- القفل التلقائي بعد الخمول (TAS-3280): يفتحه المستخدم نفسه برمزه السري، أو كلمة مروره إن لم يكن له رمز --}}
    <dialog id="lockDlg" class="m-auto w-full max-w-sm rounded-2xl bg-white p-5 shadow-xl backdrop:bg-black/80 backdrop:backdrop-blur dark:bg-slate-900 dark:text-slate-100" aria-labelledby="lkTitle">
        <form id="lkForm" class="grid gap-3">
            <div class="flex items-start gap-3">
                <span class="grid size-11 shrink-0 place-items-center rounded-full bg-slate-100 text-slate-700 dark:bg-slate-800 dark:text-slate-200"><svg class="size-6" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true"><rect x="5" y="11" width="14" height="10" rx="2"/><path d="M8 11V7a4 4 0 0 1 8 0v4"/></svg></span>
                <div class="min-w-0"><h3 id="lkTitle" class="text-lg font-bold">{{ __('نقطة البيع مقفلة') }}</h3><p class="mt-1 text-sm text-slate-500">{{ __(':name، أدخل :secret للمتابعة. السلة كما تركتها.', ['name' => auth()->user()->name, 'secret' => auth()->user()->pos_pin ? __('رمزك السري') : __('كلمة مرورك')]) }}</p></div>
            </div>
            <input id="lkSecret" type="password" class="input text-center text-lg tracking-widest" dir="ltr" autocomplete="off" @if (auth()->user()->pos_pin) inputmode="numeric" maxlength="6" @endif required aria-label="{{ auth()->user()->pos_pin ? __('رمزك السري') : __('كلمة مرورك') }}">
            <p id="lkErr" class="hidden text-sm text-red-600" role="alert"></p>
            <button class="btn btn-primary w-full py-3">{{ __('فتح') }}</button>
        </form>
    </dialog>

    <dialog id="custAsk" class="m-auto w-full max-w-sm rounded-2xl bg-white p-5 shadow-xl backdrop:bg-black/40 dark:bg-slate-900 dark:text-slate-100" aria-labelledby="caTitle" aria-describedby="caText">
        <div class="mb-4 flex items-start gap-3">
            <span class="grid size-11 shrink-0 place-items-center rounded-full bg-slate-100 text-slate-700 dark:bg-slate-800 dark:text-slate-200"><svg class="size-6" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true"><circle cx="10" cy="8" r="4"/><path stroke-linecap="round" d="M3 20a7 7 0 0 1 12.5-4.3M19 14v6M16 17h6"/></svg></span>
            <div class="min-w-0"><h3 id="caTitle" class="text-lg font-bold">{{ __('لم تُضف عميلًا للفاتورة') }}</h3><p id="caText" class="mt-1 text-sm text-slate-500">{{ __('أضف العميل لتظهر الفاتورة في سجله ويكسب نقاطه، أو تابع الدفع كعميل نقدي.') }}</p></div>
        </div>
        <div class="grid gap-2">
            <button type="button" id="caGo" class="btn btn-primary w-full justify-between py-3">{{ __('متابعة بلا عميل') }} <kbd class="kbd !border-current/40 !bg-transparent !text-current">Enter</kbd></button>
            <button type="button" id="caAdd" class="btn btn-ghost w-full justify-between py-3">{{ __('إضافة عميل') }} <kbd class="kbd">A</kbd></button>
        </div>
    </dialog>

    @if ($restaurant) @include('pos.restaurant-dialog') @endif
    <dialog id="parkDlg" class="m-auto w-full max-w-lg rounded-2xl bg-white p-5 shadow-xl backdrop:bg-black/40 dark:bg-slate-900 dark:text-slate-100" aria-labelledby="pTitle">
        <div class="mb-3 flex items-center justify-between"><h3 id="pTitle" class="text-lg font-bold">{{ __('الفواتير المعلقة') }}</h3><button type="button" class="text-slate-400" onclick="this.closest('dialog').close()" aria-label="{{ __('إغلاق') }}">✕</button></div>
        <p class="mb-3 text-xs text-slate-500">{{ __('محفوظة على هذا الجهاز لهذا الصندوق. الاسترجاع يعلّق الفاتورة الحالية تلقائيًا إذا كانت فيها أصناف.') }}</p>
        <div id="parkList" class="max-h-[60vh] space-y-2 overflow-y-auto"></div>
    </dialog>

    {{-- طلبات الموظفين: فاتورة يجهزها موظف ويحصّلها الكاشير --}}
    <dialog id="staffDlg" class="m-auto w-full max-w-lg rounded-2xl bg-white p-5 shadow-xl backdrop:bg-black/40 dark:bg-slate-900 dark:text-slate-100" aria-labelledby="staffTitle">
        <div class="mb-3 flex items-center justify-between"><h3 id="staffTitle" class="text-lg font-bold">{{ __('طلبات الموظفين') }}</h3><button type="button" class="text-slate-400" onclick="this.closest('dialog').close()" aria-label="{{ __('إغلاق') }}">✕</button></div>
        <p class="mb-3 text-xs text-slate-500">{{ __('طلبات جهّزها الموظفون لهذا الصندوق. اختر طلبًا لتحميل أصنافه في الفاتورة وتحصيله.') }}</p>
        <div class="max-h-[60vh] space-y-2 overflow-y-auto">
            @forelse ($requests as $req)
                <button type="button" data-req="r{{ $req->id }}" data-request="{{ json_encode(['key' => 'r'.$req->id, 'accept' => route('invoice-requests.accept', $req), 'id' => $req->id, 'number' => $req->number, 'party_id' => $req->party_id, 'items' => $req->items]) }}" class="flex w-full items-center justify-between gap-3 rounded-xl border border-slate-200 p-3 text-start hover:bg-slate-50 dark:border-slate-700 dark:hover:bg-slate-800" onclick="this.closest('dialog').close(); POS.loadRequest(JSON.parse(this.dataset.request))">
                    <span class="min-w-0"><span class="block font-semibold" dir="ltr">{{ $req->number }}</span><span class="block text-xs text-slate-500">{{ $req->requester->name }}{{ $req->party ? ' · '.$req->party->name : '' }} · {{ $req->created_at->diffForHumans() }}</span></span>
                    <span class="badge shrink-0">{{ count($req->items) }} {{ __('صنف') }}</span>
                </button>
            @empty
                <p class="rounded-xl border border-dashed border-slate-200 p-6 text-center text-sm text-slate-500 dark:border-slate-700">{{ __('لا توجد طلبات من الموظفين الآن.') }}</p>
            @endforelse
        </div>
        @can('request-invoice')<a href="{{ route('invoice-requests.index') }}" class="mt-3 inline-block text-sm text-slate-500 hover:underline">{{ __('كل طلبات الفواتير') }}</a>@endcan
    </dialog>

    {{-- طلبات المتجر الإلكتروني: القائمة، ثم بطاقة الطلب بحالته وإجراءاته. لا تصير فاتورة إلا عند التسليم والتحصيل --}}
    <dialog id="onlineDlg" class="m-auto w-full max-w-lg rounded-2xl bg-white p-5 shadow-xl backdrop:bg-black/40 dark:bg-slate-900 dark:text-slate-100" aria-labelledby="onlineTitle">
        <div class="mb-3 flex items-center justify-between gap-2">
            <h3 id="onlineTitle" class="text-lg font-bold">{{ __('طلبات المتجر الإلكتروني') }}</h3>
            <div class="flex items-center gap-3"><a href="{{ route('online-orders.index') }}" class="text-sm text-slate-500 hover:underline">{{ __('لوحة الطلبات') }}</a><button type="button" class="text-slate-400" onclick="this.closest('dialog').close()" aria-label="{{ __('إغلاق') }}">✕</button></div>
        </div>
        <div id="onlineList" class="max-h-[65vh] space-y-2 overflow-y-auto"></div>
        <div id="onlineCard" class="hidden"></div>
    </dialog>

    <div id="discMenu" role="menu" hidden class="fixed z-50 w-40 rounded-xl border border-slate-200 bg-white p-1 shadow-xl dark:border-slate-700 dark:bg-slate-900"></div>

    {{-- أوامر البيع المؤكدة لفرع الصندوق: الأمر يُقفل هنا بكل بنوده أو بالبنود المختارة، والفاتورة تتبع الأمر --}}
    <dialog id="soDlg" class="m-auto w-full max-w-xl rounded-2xl bg-white p-5 shadow-xl backdrop:bg-black/40 dark:bg-slate-900 dark:text-slate-100" aria-labelledby="soTitle">
        <div class="mb-3 flex items-center justify-between gap-2">
            <h3 id="soTitle" class="text-lg font-bold">{{ __('أوامر البيع') }}</h3>
            <div class="flex items-center gap-3">@can('quote')<a href="{{ route('quotations.index', ['tab' => 'orders']) }}" class="text-sm text-slate-500 hover:underline">{{ __('كل أوامر البيع') }}</a>@endcan<button type="button" class="text-slate-400" onclick="this.closest('dialog').close()" aria-label="{{ __('إغلاق') }}">✕</button></div>
        </div>
        <div id="soList" class="max-h-[65vh] space-y-2 overflow-y-auto"></div>
        <div id="soCard" class="hidden"></div>
    </dialog>

    <dialog id="priceDlg" class="m-auto max-h-[90dvh] w-full max-w-md overflow-y-auto rounded-2xl bg-white p-5 shadow-xl backdrop:bg-black/40 dark:bg-slate-900 dark:text-slate-100" aria-labelledby="pcTitle">
        <div class="mb-3 flex items-center justify-between"><h3 id="pcTitle" class="text-lg font-bold">{{ __('فحص السعر') }}</h3><button type="button" class="text-slate-400" onclick="this.closest('dialog').close()" aria-label="{{ __('إغلاق') }}">✕</button></div>
        <p class="mb-2 text-xs text-slate-500">{{ __('امسح الباركود أو اكتب الاسم — لن يُضاف الصنف إلى الفاتورة.') }}</p>
        <div class="relative"><input id="pcScan" class="input w-full" data-cam-scan="fill" placeholder="{{ __('باركود / رقم الصنف / الاسم') }}" autocomplete="off" aria-label="{{ __('بحث فحص السعر') }}"></div>
        <div id="pcHits" class="mt-2 hidden max-h-40 space-y-1 overflow-y-auto"></div>
        <div id="pcOut" class="mt-3"></div>
    </dialog>

    {{-- «غير متوفر — البدائل المتاحة» (TAS-2980) --}}
    <dialog id="altDlg" class="m-auto max-h-[90dvh] w-full max-w-md overflow-y-auto rounded-2xl bg-white p-5 shadow-xl backdrop:bg-black/40 dark:bg-slate-900 dark:text-slate-100" aria-labelledby="altTitle">
        <div class="mb-1 flex items-start justify-between gap-3"><h3 id="altTitle" class="text-lg font-bold"></h3><button type="button" class="text-slate-400" onclick="this.closest('dialog').close()" aria-label="{{ __('إغلاق') }}">✕</button></div>
        <p id="altIng" class="mb-2 hidden text-sm text-slate-500" dir="auto"></p>
        <div id="altList" class="divide-y divide-slate-100 dark:divide-slate-800"></div>
        <div class="mt-4 flex flex-wrap justify-end gap-2">@if ($preorder)<button type="button" id="altPre" class="btn btn-ghost">{{ __('طلب مسبق') }}</button>@endif<button type="button" id="altAnyway" class="btn btn-ghost"></button></div>
    </dialog>

    @if ($preorder)
    {{-- الطلب المسبق (TAS-3661): نافذة عرضية بعمودين، رأسها وزر الحفظ ظاهران دائمًا --}}
    <dialog id="preDlg" class="m-auto w-full max-w-3xl overflow-hidden rounded-2xl bg-white p-0 shadow-xl backdrop:bg-black/40 dark:bg-slate-900 dark:text-slate-100" aria-labelledby="preTitle">
        <form id="preForm" class="flex max-h-[90dvh] flex-col" novalidate>
            <div class="flex items-start justify-between gap-3 border-b border-slate-100 px-5 py-4 dark:border-slate-800">
                <div><h3 id="preTitle" class="text-lg font-bold">{{ __('طلب مسبق لصنف غير متوفر') }}</h3>
                <p class="text-xs text-slate-500">{{ __('يصل مسؤولَ المشتريات طلبَ شراء إلى «:location»، ويُبلَّغ العميل برسالة عند وصول الصنف.', ['location' => $register->location?->name]) }}</p></div>
                <button type="button" class="text-slate-400" onclick="this.closest('dialog').close()" aria-label="{{ __('إغلاق') }}">✕</button>
            </div>
            <div class="grid flex-1 gap-5 overflow-y-auto px-5 py-4 sm:grid-cols-2">
                <div class="space-y-3">
                    <div class="relative"><label class="label" for="preQ">{{ __('الصنف') }}</label>
                        <input id="preQ" class="input" data-cam-scan="fill" placeholder="{{ __('باركود / رقم الصنف / الاسم') }}" autocomplete="off">
                        <div id="preHits" class="mt-1 hidden max-h-44 space-y-1 overflow-y-auto rounded-xl border border-slate-200 p-1 dark:border-slate-700"></div>
                        <div id="prePick" class="mt-2 hidden rounded-xl border border-slate-200 p-3 text-sm dark:border-slate-700"></div>
                        <p class="pk-err" data-pre-err="product_id"></p></div>
                    <div class="grid grid-cols-2 gap-3">
                        <div><label class="label" for="preQty">{{ __('الكمية') }}</label><input id="preQty" type="number" step="any" min="0.001" value="1" class="input tabular-nums" dir="ltr"><p class="pk-err" data-pre-err="quantity"></p></div>
                        <div><label class="label" for="preUnit">{{ __('الوحدة') }}</label><select id="preUnit" class="input"></select></div>
                    </div>
                    <div><label class="label" for="preBy">{{ __('مطلوب قبل') }} <span class="text-xs font-normal text-slate-400">({{ __('اختياري') }})</span></label><input id="preBy" type="date" class="input" dir="ltr"><p class="pk-err" data-pre-err="needed_by"></p></div>
                </div>
                <div class="space-y-3">
                    <fieldset><legend class="label">{{ __('سبب الطلب') }}</legend>
                        <div class="grid grid-cols-2 gap-2">
                            @foreach (\App\Models\PurchaseRequest::REASONS as $k => $l)
                                <label class="flex cursor-pointer items-center gap-2 rounded-lg border border-slate-200 px-3 py-2.5 text-sm has-[:checked]:border-slate-900 has-[:checked]:bg-slate-100 dark:border-slate-700 dark:has-[:checked]:border-slate-100 dark:has-[:checked]:bg-slate-800"><input type="radio" name="preReason" value="{{ $k }}" @checked($k === 'customer')><span class="font-semibold">{{ __($l) }}</span></label>
                            @endforeach
                        </div></fieldset>
                    <div id="preCust" class="space-y-3">
                        <p id="preParty" class="hidden rounded-lg bg-slate-100 px-3 py-2 text-sm dark:bg-slate-800"></p>
                        <div><label class="label" for="preName">{{ __('اسم العميل') }}</label><input id="preName" class="input" maxlength="120" autocomplete="off"><p class="pk-err" data-pre-err="customer_name"></p></div>
                        <div><label class="label" for="prePhone">{{ __('جوال العميل') }}</label><input id="prePhone" type="tel" class="input" dir="ltr" maxlength="20" placeholder="05XXXXXXXX" autocomplete="off"><p class="pk-err" data-pre-err="customer_phone"></p></div>
                    </div>
                    <div><label class="label" for="preNote">{{ __('ملاحظة') }} <span class="text-xs font-normal text-slate-400">({{ __('اختياري') }})</span></label><textarea id="preNote" rows="2" maxlength="1000" class="input" placeholder="{{ __('مثال: اللون الأسود، المقاس 42') }}"></textarea></div>
                </div>
            </div>
            <div class="flex justify-end gap-2 border-t border-slate-100 px-5 py-3 dark:border-slate-800">
                <button type="button" class="btn btn-ghost" onclick="this.closest('dialog').close()">{{ __('إلغاء') }}</button>
                <button id="preSave" class="btn btn-primary">{{ __('تسجيل الطلب المسبق') }}</button>
            </div>
        </form>
        {{-- بعد التسجيل: رقم الطلب للعميل وإيصاله، فلا يقبض الكاشير شيئًا --}}
        <div id="preDone" class="hidden p-6 text-center">
            <div class="mx-auto grid size-12 place-items-center rounded-full bg-slate-900 text-xl text-white dark:bg-white dark:text-slate-900" aria-hidden="true">✓</div>
            <p class="mt-3 text-sm text-slate-500">{{ __('رقم الطلب المسبق') }}</p>
            <p id="preNum" class="text-3xl font-bold tabular-nums" dir="ltr"></p>
            <p id="preMsg" class="mx-auto mt-2 max-w-md text-sm"></p>
            <div class="mt-5 flex flex-wrap justify-center gap-2">
                <button type="button" id="preSlip" class="btn btn-primary">{{ __('طباعة إيصال العميل') }}</button>
                <button type="button" class="btn btn-ghost" onclick="this.closest('dialog').close()">{{ __('تم') }}</button>
            </div>
        </div>
    </dialog>
    @endif

    @if ($canPin)
    <dialog id="favDlg" class="m-auto w-full max-w-lg rounded-2xl bg-white p-5 shadow-xl backdrop:bg-black/40 dark:bg-slate-900 dark:text-slate-100" aria-labelledby="favTitle">
        <div class="mb-1 flex items-center justify-between"><h3 id="favTitle" class="text-lg font-bold">{{ __('الأصناف المثبتة') }}</h3><button type="button" class="text-slate-400" onclick="this.closest('dialog').close()" aria-label="{{ __('إغلاق') }}">✕</button></div>
        <p class="text-xs text-slate-500">{{ __('تظهر أولًا بهذا الترتيب، ثم يكمل الشريط بالأكثر مبيعًا في الفرع خلال 30 يومًا. أول تسعة لها الاختصارات Shift+F1 إلى Shift+F9.') }}</p>
        <ol id="favPinned" class="mt-3 space-y-1"></ol>
        <input id="favQ" class="input mt-3" placeholder="{{ __('ابحث عن صنف لتثبيته…') }}" autocomplete="off">
        <div id="favHits" class="mt-1 max-h-48 overflow-y-auto"></div>
        <div class="mt-4 flex justify-end gap-2"><button type="button" class="btn btn-ghost" onclick="this.closest('dialog').close()">{{ __('إلغاء') }}</button><button type="button" class="btn btn-primary" id="favSave">{{ __('حفظ') }}</button></div>
    </dialog>
    @endif
    <dialog id="keysDlg" class="m-auto w-full max-w-2xl rounded-2xl bg-white p-5 shadow-xl backdrop:bg-black/40 dark:bg-slate-900 dark:text-slate-100" aria-labelledby="kTitle">
        <div class="mb-3 flex items-center justify-between"><h3 id="kTitle" class="text-lg font-bold">{{ __('اختصارات لوحة المفاتيح') }}</h3><button type="button" class="text-slate-400" onclick="this.closest('dialog').close()" aria-label="{{ __('إغلاق') }}">✕</button></div>
        <div class="grid gap-x-6 sm:grid-cols-2">
            {{-- لكل مفتاح F بديل بـ Alt يعمل على ويندوز حتى لو حجز المتصفح مفتاح F (TAS-2908) --}}
            @foreach ([['F2', 'Alt+S', 'البحث / المسح'], ['F3', 'Alt+C', 'اختيار العميل'], ['F4', '', 'نافذة الدفع'], ['F6', 'Alt+H', 'تعليق الفاتورة'], ['F7', 'Alt+L', 'الفواتير المعلقة'], ['F8', 'Alt+G', 'بطاقة هدية'], ['F9', '', 'إصدار مباشر (الباقي نقدًا)'], ['F10', 'Alt+R', 'مرتجع / استبدال'], ['F11', 'Alt+Q', 'فحص السعر والتوفر'], ['F12', 'Alt+M', 'حركة نقدية (سحب/إيداع/مصروف)'], ['Alt+N', '', 'فاتورة جديدة في تبويب'], ['Alt+1..8', '', 'التنقل بين الفواتير المفتوحة'], ['Shift+F1..F9', '', 'إضافة صنف من «الأكثر استخدامًا»'], ['Alt+D', '', 'خصم على إجمالي الفاتورة'], ...($freeCfg ? [['Alt+A', '', 'إضافة مجانية (خامة بلا سعر)']] : []), ['Alt+I', '', 'الفواتير السابقة'], ['Alt+P', '', 'طباعة آخر فاتورة'], ['Alt+Enter', '', 'ملء الشاشة'], ['F1', '?', 'اختصارات لوحة المفاتيح'], ['Ctrl + Delete', '', 'مسح الفاتورة كاملة'], ['3*1002', '', 'الصنف 1002 بكمية 3'], [__('5 ثم Enter'), '', 'كمية البند الحالي = 5'], ['2*', '', 'اختيار البند رقم 2'], ['2*5', '', 'زيادة البند 2 بمقدار 5'], ['+ / −', '', 'زيادة/إنقاص البند الحالي'], ['Delete', '', 'حذف البند الحالي (وخانة البحث فارغة)'], ['Esc', '', 'إغلاق النافذة'], ...($restaurant ? [['Alt+K', '', 'إرسال الطلب إلى المطبخ'], ['Alt+T', '', 'الطاولات والطلبات']] : [])] as [$k, $k2, $label])
                <div class="flex items-center justify-between gap-3 border-b border-slate-100 py-2 text-sm dark:border-slate-800"><span>{{ __($label) }}</span><span class="flex shrink-0 items-center gap-1" dir="ltr"><kbd class="kbd whitespace-nowrap">{{ $k }}</kbd>@if ($k2)<span class="text-[10px] text-slate-400">/</span><kbd class="kbd whitespace-nowrap">{{ $k2 }}</kbd>@endif</span></div>
            @endforeach
        </div>
        <p class="mt-3 text-xs text-slate-500">{{ __('في نافذة الدفع: الأسهم لتغيير الطريقة، Enter للإصدار. بعد الإصدار: P للطباعة الحرارية وEsc لفاتورة جديدة.') }}</p>
        <p class="mt-1 text-xs text-slate-500">{{ __('إذا فتح المتصفح شيئًا آخر عند الضغط على مفتاح F (مثل F1 أو F7 أو F10 أو F11 في ويندوز)، فاستخدم البديل بـ Alt. وفي وضع ملء الشاشة تعمل مفاتيح F كلها.') }}</p>
    </dialog>

    @if ($freeCfg)
    {{-- الإضافة المجانية من الخامات (TAS-3965): عرضية بعمودين، ورأسها وزرها ظاهران دائمًا والمحتوى يتمرر --}}
    <dialog id="freeDlg" class="m-auto w-full max-w-3xl rounded-2xl border border-slate-200 bg-white p-0 text-slate-800 shadow-2xl backdrop:bg-black/50 dark:border-slate-800 dark:bg-slate-900 dark:text-slate-100" aria-labelledby="frTitle">
        <div class="flex max-h-[90vh] flex-col">
            <div class="flex items-start justify-between gap-3 border-b border-slate-200 px-5 py-3 dark:border-slate-800">
                <div class="min-w-0">
                    <h3 id="frTitle" class="text-lg font-bold">{{ __('إضافة مجانية') }}</h3>
                    <p class="mt-0.5 text-xs text-slate-500">{{ __('خامة يطلبها العميل زيادة بلا سعر، مثل ظرف سكر أو ثلج زيادة. تُخصم من المخزون وتدخل تكلفتها في تكلفة البيع، ولا يتغير مبلغ الفاتورة.') }}</p>
                </div>
                <button type="button" class="grid size-8 shrink-0 place-items-center rounded-full text-slate-400 hover:bg-slate-100 hover:text-slate-900 dark:hover:bg-slate-800 dark:hover:text-white" onclick="this.closest('dialog').close()" aria-label="{{ __('إغلاق') }}">✕</button>
            </div>
            <div class="grid flex-1 content-start gap-5 overflow-y-auto px-5 py-4 sm:grid-cols-2">
                <div class="space-y-3">
                    <div><label class="label" for="frFor">{{ __('على') }}</label><select id="frFor" class="input"></select></div>
                    <div>
                        <div class="label">{{ __('اختيار سريع') }}</div>
                        <div id="frQuick" class="grid grid-cols-2 gap-2"></div>
                    </div>
                </div>
                <div class="space-y-3">
                    <form id="frForm" class="space-y-3">
                        <div><label class="label" for="frProd">{{ __('خامة أخرى') }}</label><select id="frProd" class="input"></select></div>
                        <div class="flex items-end gap-2">
                            <div class="min-w-0 flex-1"><label class="label" for="frQty">{{ __('الكمية') }}</label>
                                <div class="flex items-center gap-2"><input id="frQty" type="number" min="0.001" step="any" value="1" class="input tabular-nums" dir="ltr" required><span id="frUnit" class="shrink-0 text-sm text-slate-500"></span></div>
                            </div>
                            <button class="btn btn-ghost shrink-0 border border-slate-300 dark:border-slate-700">{{ __('إضافة') }}</button>
                        </div>
                    </form>
                    <div>
                        <div class="label">{{ __('المضاف') }}</div>
                        <ul id="frList" class="divide-y divide-slate-100 rounded-xl border border-slate-200 text-sm dark:divide-slate-800 dark:border-slate-700"></ul>
                    </div>
                </div>
            </div>
            <div class="flex items-center justify-between gap-2 border-t border-slate-200 bg-slate-50 px-5 py-3 dark:border-slate-800 dark:bg-slate-900/60">
                <span class="hidden text-xs text-slate-400 sm:inline"><span class="kbd">Esc</span> {{ __('إغلاق') }}</span>
                <button type="button" class="btn btn-primary ms-auto min-w-24" onclick="this.closest('dialog').close()">{{ __('تم') }}</button>
            </div>
        </div>
    </dialog>
    @endif

    @can('return')
    <dialog id="retDlg" class="m-auto w-full max-w-2xl rounded-2xl bg-white p-5 shadow-xl backdrop:bg-black/40 dark:bg-slate-900 dark:text-slate-100" aria-labelledby="rTitle">
        <div class="mb-3 flex items-center justify-between"><h3 id="rTitle" class="text-lg font-bold">{{ __('مرتجع / استبدال') }}</h3><button type="button" class="text-slate-400" onclick="this.closest('dialog').close()" aria-label="{{ __('إغلاق') }}">✕</button></div>
        <form id="rFind" class="flex gap-2">
            <input id="rQ" class="input text-lg" dir="ltr" placeholder="1-000035" autocomplete="off" aria-label="{{ __('رقم الفاتورة أو باركود الإيصال') }}">
            <button class="btn btn-ghost whitespace-nowrap">{{ __('بحث') }}</button>
        </form>
        <p id="rHint" class="mt-1 text-xs text-slate-500">{{ __('امسح باركود الإيصال أو QR الرابط، أو اكتب رقم الفاتورة (تكفي الأرقام الأخيرة إذا لم تتكرر).') }}</p>
        <div id="rErr" class="mt-3 hidden rounded-xl bg-red-50 p-3 text-sm text-red-700 dark:bg-red-950 dark:text-red-300"></div>
        <form id="rForm" class="mt-3 hidden space-y-3">
            <div id="rHead" class="rounded-xl border border-slate-200 p-3 text-sm dark:border-slate-700"></div>
            <div class="max-h-[38vh] space-y-2 overflow-y-auto" id="rItems"></div>
            <div class="grid gap-2 sm:grid-cols-2">
                <div><label class="label" for="rReason">{{ __('السبب') }}</label><select id="rReason" class="input">@foreach (\App\Http\Controllers\PosReturnController::REASONS as $r)<option value="{{ $r }}">{{ __($r) }}</option>@endforeach<option value="">{{ __('أخرى…') }}</option></select></div>
                <div id="rReasonOther" class="hidden"><label class="label" for="rReasonText">{{ __('اكتب السبب') }}</label><input id="rReasonText" class="input" maxlength="255"></div>
            </div>
            <div>
                <div class="label">{{ __('طريقة الرد') }}</div>
                <div id="rMethods" class="grid grid-cols-3 gap-2 sm:grid-cols-6" role="tablist"></div>
            </div>
            <div id="rCard" class="hidden grid-cols-2 gap-2">
                <select id="rTerm" class="input" aria-label="{{ __('جهاز الشبكة') }}">@foreach ($terminals as $t)<option value="{{ $t['id'] }}">{{ $t['name'] }} · {{ $t['terminal_id'] }}</option>@endforeach</select>
                <input id="rCardRef" class="input" dir="ltr" placeholder="{{ __('رقم العملية') }}" autocomplete="off">
            </div>
            <div id="rTransfer" class="hidden grid-cols-2 gap-2">
                <select id="rAcc" class="input" aria-label="{{ __('من حساب') }}">@foreach ($accounts as $a)<option value="{{ $a['id'] }}">{{ $a['name'] }}</option>@endforeach</select>
                <input id="rTrRef" class="input" dir="ltr" placeholder="{{ __('رقم التحويل') }}" autocomplete="off">
            </div>
            <p id="rNote" class="text-xs text-slate-500"></p>
            <div class="flex items-center justify-between gap-3 rounded-xl bg-slate-50 p-3 dark:bg-slate-800"><span class="font-semibold">{{ __('المبلغ المرتجع') }}</span><b id="rTotal" class="text-2xl tabular-nums">0.00</b></div>
            <button id="rBtn" class="btn btn-primary w-full py-3 text-base">{{ __('تنفيذ المرتجع') }}</button>
        </form>
        <div id="rDone" class="mt-3 hidden text-center"></div>
    </dialog>
    @endcan

    <dialog id="syncDlg" class="m-auto w-full max-w-lg rounded-2xl bg-white p-5 shadow-xl backdrop:bg-black/40 dark:bg-slate-900 dark:text-slate-100" aria-labelledby="sTitle">
        <div class="mb-1 flex items-center justify-between"><h3 id="sTitle" class="text-lg font-bold">{{ __('فواتير على الجهاز') }}</h3><button type="button" class="text-slate-400" onclick="this.closest('dialog').close()" aria-label="{{ __('إغلاق') }}">✕</button></div>
        <p id="sState" class="mb-3 text-xs text-slate-500"></p>
        <div id="sLogin" class="mb-3 hidden rounded-lg border border-slate-300 p-3 text-sm dark:border-slate-600">
            <p>{{ __('انتهت جلسة الدخول أثناء الانقطاع. الفواتير محفوظة على الجهاز، وتُرفع تلقائيًا بعد تسجيل الدخول.') }}</p>
            <a href="{{ route('pos', ['register' => $register->id]) }}" class="btn btn-primary mt-2 w-full">{{ __('تسجيل الدخول') }}</a>
        </div>
        <p id="sZatca" class="mb-3 hidden rounded-lg bg-rose-50 p-2 text-xs text-rose-700 dark:bg-rose-950 dark:text-rose-300" role="alert"></p>
        <div id="syncList" class="max-h-[55vh] space-y-2 overflow-y-auto"></div>
        <div class="mt-3 flex gap-2">
            <button type="button" id="syncBtn" class="btn btn-primary flex-1" onclick="POS.syncNow()">{{ __('مزامنة الآن') }}</button>
            <button type="button" class="btn btn-ghost" onclick="this.closest('dialog').close()">{{ __('إغلاق') }}</button>
        </div>
    </dialog>

    <dialog id="offDone" class="m-auto w-full max-w-md rounded-2xl bg-white p-6 text-center shadow-xl backdrop:bg-black/40 dark:bg-slate-900 dark:text-slate-100">
        <div class="mx-auto mb-2 w-fit rounded-full border border-slate-300 px-3 py-1 text-xs font-medium dark:border-slate-600">{{ __('بدون اتصال') }}</div>
        <div class="text-lg font-bold">{{ __('حُفظت الفاتورة على الجهاز') }} <span id="oNum" dir="ltr"></span></div>
        <div id="oChange" class="mt-2 text-3xl font-bold text-emerald-600"></div>
        <p id="oHint" class="mt-2 text-sm text-slate-500">{{ __('تأخذ رقمها الضريبي تلقائيًا فور عودة الاتصال. يحتوي الإيصال المؤقت على رقم المرجع لطلب الفاتورة لاحقًا.') }}</p>
        <div class="mt-4 grid grid-cols-2 gap-2">
            <button type="button" id="oPrint" class="btn btn-primary"><span id="oPrintText">{{ __('إيصال مؤقت') }}</span> <kbd class="kbd !border-current/40 !bg-transparent !text-current">P</kbd></button>
            <button type="button" class="btn btn-ghost" onclick="document.getElementById('offDone').close()">{{ __('فاتورة جديدة') }} <kbd class="kbd">Esc</kbd></button>
        </div>
    </dialog>

    {{-- إضافات الصنف: تُختار عند إضافته (الحجم، الإضافات، بدون…)، وسعر كل خيار يزيد سعر الوحدة --}}
    <dialog id="modDlg" class="m-auto max-h-[90dvh] w-full max-w-lg overflow-hidden rounded-2xl bg-white p-0 shadow-xl backdrop:bg-black/40 dark:bg-slate-900 dark:text-slate-100" aria-labelledby="modTitle">
        <form id="modForm" class="flex max-h-[90dvh] flex-col">
            <div class="flex items-start justify-between gap-3 border-b border-slate-200 px-5 py-4 dark:border-slate-800">
                <div class="min-w-0">
                    <h2 id="modTitle" class="truncate text-lg font-bold"></h2>
                    <p class="text-sm text-slate-500"><span id="modBase" class="tabular-nums"></span></p>
                </div>
                <button type="button" class="text-slate-500" onclick="this.closest('dialog').close()" aria-label="{{ __('إغلاق') }}">✕</button>
            </div>
            <div id="modBody" class="flex-1 space-y-4 overflow-y-auto px-5 py-4"></div>
            <div class="flex items-center gap-3 border-t border-slate-200 bg-slate-50 px-5 py-3 dark:border-slate-800 dark:bg-slate-900/60">
                <p id="modErr" class="hidden min-w-0 flex-1 text-sm font-semibold text-rose-600" role="alert"></p>
                <div class="ms-auto flex gap-2">
                    <button type="button" class="btn btn-ghost" onclick="this.closest('dialog').close()">{{ __('إلغاء') }}</button>
                    <button class="btn btn-primary min-w-32"><span id="modOk"></span></button>
                </div>
            </div>
        </form>
    </dialog>

    <dialog id="locDlg" class="m-auto max-h-[90dvh] w-full max-w-md overflow-y-auto rounded-2xl bg-white p-5 shadow-xl backdrop:bg-black/40 dark:bg-slate-900 dark:text-slate-100" aria-labelledby="locTitle">
        <div class="flex items-start justify-between gap-3">
            <div class="min-w-0">
                <h2 id="locTitle" class="text-lg font-bold">{{ __('مكان الصرف') }}</h2>
                <p id="locName" class="truncate text-sm text-slate-500"></p>
            </div>
            <button type="button" class="text-slate-500" onclick="this.closest('dialog').close()" aria-label="{{ __('إغلاق') }}">✕</button>
        </div>
        <p class="mt-2 text-xs text-slate-500">{{ __('اختر مستودعًا أو فرعًا آخر إن كان العميل سيستلم الصنف من هناك، وتُطبع له ورقة فسح مع الفاتورة.') }}</p>
        <div id="locList" class="mt-3 space-y-2"></div>
    </dialog>

    <dialog id="done" class="m-auto w-full max-w-md rounded-2xl bg-white p-6 text-center shadow-xl backdrop:bg-black/40 dark:bg-slate-900 dark:text-slate-100">
        <div class="text-lg font-bold">{{ __('تم إصدار الفاتورة') }} <span id="dNum" dir="ltr"></span></div>
        <div id="dChange" class="mt-2 text-3xl font-bold text-emerald-600"></div>
        <div id="dPts" class="mt-1 hidden text-sm text-slate-500"></div>
        <div id="dRel" class="mt-4 hidden rounded-xl border border-slate-300 p-3 text-start dark:border-slate-600"></div>
        <div class="mt-4 grid grid-cols-2 gap-2">
            <a id="dPrint" target="_blank" class="btn btn-primary">{{ __('طباعة حرارية') }} <kbd class="kbd !border-current/40 !bg-transparent !text-current">P</kbd></a>
            <a id="dPdf" target="_blank" class="btn btn-ghost">PDF</a>
            <button type="button" id="dLink" class="btn btn-ghost">{{ __('مشاركة PDF') }}</button>
            <a id="dShow" class="btn btn-ghost">{{ __('عرض الفاتورة') }}</a>
            {{-- ملصقات الطلب (TAS-3948): ملصق لكل كوب وعلبة على طابعة الملصقات --}}
            <a id="dLabels" target="_blank" class="btn btn-ghost col-span-2 hidden" data-labels>{{ __('طباعة ملصقات الطلب') }}</a>
        </div>
        <form id="waForm" class="mt-2 flex gap-2">
            <input id="waPhone" type="tel" class="input" dir="ltr" placeholder="05xxxxxxxx" aria-label="{{ __('جوال العميل') }}" autocomplete="off">
            <button class="btn btn-ghost whitespace-nowrap">{{ __('إرسال واتساب') }}</button>
        </form>
        <button type="button" class="btn btn-ghost mt-4 w-full" onclick="document.getElementById('done').close()">{{ __('فاتورة جديدة') }} <kbd class="kbd">Esc</kbd></button>
    </dialog>

    {{-- نافذة رابط الدفع (TAS-3016): الإرسال بالوسيلة المختارة، ورمز QR، والحالة تتحدث تلقائيًا. «متابعة البيع» يغلقها
         والمتابعة مستمرة في الخلفية («الطلبات» ← «روابط الدفع»)، ولا طباعة قبل التحقق من نجاح الدفع --}}
    <dialog id="linkWait" class="m-auto w-full max-w-md rounded-2xl bg-white p-6 shadow-xl backdrop:bg-black/40 dark:bg-slate-900 dark:text-slate-100" aria-labelledby="lwTitle">
        <div class="flex items-start justify-between gap-3">
            <div class="min-w-0">
                <div id="lwTitle" class="text-lg font-bold">{{ __('رابط الدفع') }}</div>
                <div class="text-sm text-slate-500"><bdi id="lwRef" dir="ltr" class="tabular-nums"></bdi><span id="lwPhoneSep"> · </span><bdi id="lwPhone" dir="ltr" class="tabular-nums"></bdi></div>
            </div>
            <span id="lwState" class="badge badge-warn shrink-0" aria-live="polite">{{ __('بانتظار الدفع') }}</span>
        </div>
        <div id="lwAmt" class="mt-3 text-center text-3xl font-bold tabular-nums"></div>
        <p id="lwLeft" class="mt-1 hidden text-center text-sm text-slate-500"><span>{{ __('ينتهي الرابط خلال') }}</span> <bdi dir="ltr" class="font-semibold tabular-nums"></bdi></p>
        <p id="lwSent" class="mt-3 flex items-center justify-center gap-1.5 rounded-xl bg-slate-100 p-2 text-center text-sm font-semibold dark:bg-slate-800" aria-live="polite"></p>
        <div id="lwQr" class="mt-3 hidden text-center">
            <img alt="{{ __('رمز QR لرابط الدفع') }}" class="mx-auto size-48 rounded-xl border border-slate-200 bg-white p-2 dark:border-slate-700">
            <p class="mt-1 text-xs text-slate-500">{{ __('يمسحه العميل بكاميرا جواله ويدفع.') }}</p>
        </div>
        <div id="dPayLink" class="mt-3 space-y-2 rounded-xl border border-slate-300 p-3 text-start dark:border-slate-600" data-pay-link>
            <div class="text-xs font-semibold text-slate-500">{{ __('أرسل بوسيلة أخرى') }}</div>
            <div id="lwVia" class="flex flex-wrap gap-1.5"></div>
            <input id="lwTel" type="tel" class="input hidden !py-1 text-sm" dir="ltr" placeholder="05xxxxxxxx" autocomplete="off" aria-label="{{ __('جوال العميل للرسالة أو واتساب') }}">
            <div class="flex gap-1.5"><input id="dPayUrl" class="input !py-1 text-xs" dir="ltr" readonly aria-label="{{ __('رابط الدفع') }}"><button type="button" id="dPayCopy" class="btn btn-ghost shrink-0 !px-3 !py-1 text-xs">{{ __('نسخ') }}</button></div>
            <p id="dPayNote" class="text-xs text-slate-500"></p>
        </div>
        <p id="lwErr" class="mt-3 hidden rounded-xl bg-red-50 p-2 text-sm text-red-700 dark:bg-red-950/40 dark:text-red-300"></p>
        <p class="mt-3 text-xs text-slate-500">{{ __('لا تصدر الفاتورة ولا يُخصم المخزون ولا يُطبع شيء إلا بعد نجاح الدفع. تابع البيع، ويصلك تنبيه عند الدفع.') }}</p>
        <div class="mt-4 grid grid-cols-2 gap-2">
            <button type="button" id="lwCancel" class="btn btn-ghost">{{ __('إلغاء الرابط') }}</button>
            {{-- لم يكتمل الدفع (TAS-3279): الطلب مسودة «لم يتم الدفع» يُكمل دفعها الآن بطريقة أخرى --}}
            <button type="button" id="lwResume" class="btn btn-ghost hidden" data-draft-resume>{{ __('إكمال الدفع') }}</button>
            <button type="button" class="btn btn-primary col-start-2" onclick="this.closest('dialog').close()">{{ __('متابعة البيع') }} <kbd class="kbd !border-current/40 !bg-transparent !text-current">Esc</kbd></button>
        </div>
    </dialog>

    {{-- روابط الدفع على هذا الصندوق: المنتظرة وما حُسم مؤخرًا (TAS-3016) --}}
    <dialog id="linksDlg" class="m-auto w-full max-w-lg rounded-2xl bg-white p-5 shadow-xl backdrop:bg-black/40 dark:bg-slate-900 dark:text-slate-100" aria-labelledby="linksTitle">
        <div class="mb-3 flex items-center justify-between gap-2">
            <h3 id="linksTitle" class="text-lg font-bold">{{ __('روابط الدفع') }}</h3>
            <div class="flex items-center gap-3"><a href="{{ route('invoices.index') }}" class="text-sm text-slate-500 hover:underline">{{ __('الفواتير') }}</a><button type="button" class="text-slate-400" onclick="this.closest('dialog').close()" aria-label="{{ __('إغلاق') }}">✕</button></div>
        </div>
        <p class="mb-3 text-xs text-slate-500">{{ __('الطلب الذي لم يكتمل دفعه يبقى هنا مسودة «لم يتم الدفع» حتى تكمل دفعه أو تحذفه.') }}</p>
        <div id="linksList" class="max-h-[65vh] space-y-2 overflow-y-auto"></div>
    </dialog>

    @include('partials.na-pin-js')
    <script>
    window.__ ??= s => (window.I18N && window.I18N[s]) || s; // app.js (module) يُحمَّل بعد هذا السكربت
    const POS = (() => {
        const products = @json($products);
        // طلبات العملاء المسبقة التي وصلت (TAS-3661)
        const PRE_READY = @json($preordersReady);
        let preLink = null;
        const preOf = () => PRE_READY.filter(r => String(r.party) === $('party').value);
        const RX_LOAD = @json($rxLoad ?? null); // وصفة زيارة المجمع الطبي (?rx=)
        const CAT_ART = @json((object) $catArt);
        const TOURIST = @json($tourist ?? null); // وضع السائح: {countries, nationality, min} أو null
        let tourist = null; // {name, passport, nationality} لفاتورة السائح الحالية
        const terminals = @json($terminals);
        // «شبكة — على شاشة العميل» بنير باي (TAS-4036): {id, name, off = سبب التعطيل} أو null. تُحدَّث حالتها مع كل إرسال لشاشة العميل
        let SCREEN_CARD = @json($screenCard);
        if (SCREEN_CARD?.id) terminals.push(SCREEN_CARD);
        const cardTerms = terminals.filter(t => !t.screen), isScreenT = id => !!SCREEN_CARD?.id && +id === SCREEN_CARD.id;
        const BRIDGE = @json(route('terminals.bridge.start', '__T__'));
        const accounts = @json($accounts);
        const PAY_LINK = @json($payLink); // رابط الدفع (TAS-3003): {methods: [{key,label}], minutes, minutesLabel, minutesOptions} أو null
        // «اشترِ الآن وادفع لاحقًا» قسم مستقل عن رابط البطاقات (TAS-3180): مزود واحد (later) يرسل رسالته إلى جوال العميل بنفسه
        const linkDefault = () => (PAY_LINK?.methods || []).map(m => m.key);
        const LATER = PAY_LINK?.later || [], laterName = k => LATER.find(m => m.key === k)?.label || k;
        let linkDraft = {methods: PAY_LINK ? linkDefault() : [], later: LATER[0]?.key || null, phone: '', minutes: PAY_LINK?.minutes || null, via: PAY_LINK ? (PAY_LINK.send.find(v => v.key === localStorage.getItem('plVia')) || PAY_LINK.send[0]).key : null};
        // حقول طريقة الدفع ومرفقاتها (req = {fields: [{key,label,input,required}], attachments: [{key,label,required}]})
        const CASH_REQ = @json($cashReq), ATT_URL = @json(route('payment-attachments.store'));
        const promos = @json($promotions), TZ = @json(config('app.display_timezone'));
        const VAT = {{ $vatRate }}, TAX_FREE = {{ ($taxFree ?? false) ? 'true' : 'false' }}, INCL = {{ $pricesIncludeVat ? 'true' : 'false' }}, ALLOW_NEG = {{ $allowNegative ? 'true' : 'false' }};
        const register = {{ $register->id }}, OPEN = {{ $register->openSession ? 'true' : 'false' }};
        const REG_LOC = {{ (int) $register->location_id }}; // موقع الصندوق: غيره يُصرف بورقة فسح
        const REG_LOC_NAME = {{ Js::from($register->location?->name ?? __('الصندوق')) }};
        const LOY = @json($loyalty);
        const CB = @json($cashback); // الكاش باك (TAS-3373): رصيد مالي مستقل عن النقاط
        const LP = @json($lfeenPoints); // نقاط لفين (TAS-3375): رصيد العميل على حسابه الموحّد، ويظهر فقط والمتجر مشارك
        const LISTS = @json($priceLists);
        const CAN_PRICE = @json($canPriceList); // تعديل سعر السطر (والصنف بلا سعر يكتب سعره أي بائع)
        const BELOW_MODE = @json(\App\Services\BelowCost::mode(auth()->user()->establishment)), BELOW_WARN = BELOW_MODE === 'warn'; // البيع بأقل من التكلفة (TAS-3045)
        const DISC = @json($discounts ?? ['line' => true, 'invoice' => true, 'codes' => true]); // أزرار الخصم الظاهرة من سياسات البيع (TAS-3702)
        const DISC_LIMIT = @json($discountLimit); // أعلى خصم يعطيه الكاشير على السطر (%)، null = بدون حد
        const PAY_POL = @json(\App\Support\SalesPolicy::for(auth()->user()->establishment)['pos']); // إظهار «على الحساب» و«اشترِ الآن وادفع لاحقًا» وتنبيه الدفع بلا عميل (TAS-2900، TAS-2889)
        // نوع الدفعة في القائمة (التحويل حسب نوع حسابه: بنك أو محفظة أو آجل)
        const kOf = p => p.k || (p.method === 'card' && isScreenT(p.payment_terminal_id) ? 'screen' : p.method === 'transfer' ? (accounts.find(a => a.id === +p.financial_account_id)?.type || 'bank') : p.method);
        const ICONS = {
            cash: '<rect x="2.5" y="6" width="19" height="12" rx="2"/><circle cx="12" cy="12" r="2.5"/><path d="M6 9.5v5M18 9.5v5"/>',
            card: '<rect x="2.5" y="5" width="19" height="14" rx="2"/><path d="M2.5 10h19M6 15h4"/>',
            screen: '<rect x="4" y="3" width="16" height="12" rx="1.5"/><path d="M9 19h6M12 15v4M8.5 9.5a4 4 0 0 1 7 0M10.5 11a1.6 1.6 0 0 1 3 0"/>',
            bank: '<path d="M3 10 12 4l9 6M5 10v8M9.5 10v8M14.5 10v8M19 10v8M3 20h18"/>',
            wallet: '<path d="M4 7h14a2 2 0 0 1 2 2v9a2 2 0 0 1-2 2H5a1 1 0 0 1-1-1V7Zm0 0 11-3v3"/><circle cx="16" cy="13.5" r="1.2"/>',
            bnpl: '<rect x="3.5" y="5" width="17" height="15" rx="2"/><path d="M3.5 10h17M8 3v4M16 3v4M8 14h2M12 14h2M16 14h0"/>',
            credit: '<circle cx="9" cy="8" r="3.5"/><path d="M3 20a6 6 0 0 1 12 0M17 8h4M19 6v4"/>',
            split: '<path d="M4 6h7l3 6-3 6H4M14 12h6M17 9l3 3-3 3"/>',
            gift: '<rect x="3.5" y="9" width="17" height="11" rx="1.5"/><path d="M12 9v11M3.5 13h17M12 9S10.5 4 8 5s0 4 4 4Zm0 0s1.5-5 4-4 0 4-4 4Z"/>',
            lfeen_points: '<path d="M12 2.5l2.9 5.9 6.6 1-4.8 4.6 1.1 6.5L12 17.4l-5.8 3.1 1.1-6.5L2.5 9.4l6.6-1z"/>',
            cashback: '<path d="M20 12a8 8 0 1 1-2.3-5.6M20 4v4h-4"/><path d="M12 8v8M9.5 10.5c0-1 1-1.5 2.5-1.5s2.5.6 2.5 1.6c0 2.4-5 1-5 3.4 0 1 1 1.5 2.5 1.5s2.5-.5 2.5-1.5"/>',
            points: '<path d="m12 3.5 2.6 5.3 5.9.9-4.3 4.1 1 5.8-5.2-2.7-5.2 2.7 1-5.8-4.3-4.1 5.9-.9L12 3.5Z"/>',
            deposit: '<path d="M12 3v12m0 0-4-4m4 4 4-4M4 17v2a1 1 0 0 0 1 1h14a1 1 0 0 0 1-1v-2"/>',
            later: '<rect x="6.5" y="2.5" width="11" height="19" rx="2"/><path d="M11 18.5h2M9.5 8h5M9.5 11.5h3.5"/>', // رسالة المزود إلى جوال العميل
            link: '<path d="M10 14a4.5 4.5 0 0 0 6.4 0l3-3a4.5 4.5 0 0 0-6.4-6.4l-1 1"/><path d="M14 10a4.5 4.5 0 0 0-6.4 0l-3 3a4.5 4.5 0 0 0 6.4 6.4l1-1"/>',
        };
        const ico = (k, cls = 'size-5') => `<svg class="${cls}" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true">${ICONS[k] || ICONS.cash}</svg>`;
        let custOk = false, custWait = false; // تنبيه الدفع بلا عميل: قرار الفاتورة الحالية، وانتظار اختيار عميل
        @php $rounding = \App\Support\SalesPolicy::for(auth()->user()->establishment)['rounding']; @endphp
        const FRACTION_OK = {{ $rounding['fraction'] ? 'true' : 'false' }}; // زر «تجاهل الكسور» من «البيع والسياسات»
        const FRACTION_STEP = {{ (float) $rounding['step'] }}; // خطوته: الإجمالي يُنزَّل إلى أقرب مضاعف لها (TAS-3280)
        // بيانات البائع في الفاتورة الضريبية التي تصدر دون اتصال (BUG-5335)، كما في رأس الإيصال الحراري
        const SHOP = {{ \Illuminate\Support\Js::from(['name' => $register->branch->establishment?->name, 'place' => $register->branch->name.' · '.$register->name,
            'vat' => $register->branch->establishment?->vat_number, 'address' => \App\Models\Branch::addressLine($register->branch->sellerAddress()),
            'brand' => \App\Support\BranchBrand::active($register->branch) ? \App\Support\BranchBrand::name($register->branch, $register->branch->establishment, 'ar') : null,
            // وقت الإصدار في رمز QR كما يكتبه الخادم: بتوقيت السعودية للفرع المسجّل في المرحلة الثانية، وبتوقيت UTC في الأولى
            'phase2' => \App\Models\ZatcaEgsUnit::where('branch_id', $register->branch_id)->where('status', 'active')->whereNotNull('production_token')->exists()]) }};
        // وضع الشاشة (لمس أو لوحة مفاتيح) والطباعة الفورية: من تفضيلات المستخدم إن اختارها، وإلا من إعدادات الصندوق (TAS-2768)
        @php $up = \App\Support\UserPrefs::get(auth()->user()); @endphp
        const REST = @json((bool) $restaurant); // كاشير المطعم (TAS-2968): الفئات والأصناف ظاهرة دائمًا
        let TOUCH = @json(($up['pos_mode'] === 'register' ? \App\Platform\PosControls::registerMode($register) : $up['pos_mode']) === 'touch');
        // إعداد الطباعة لهذا الصندوق (TAS-2886): الطابعة والنسخ والمقاس والطريقة لكل مستند، وطابور الفرع
        window.PRINT_CFG = {{ \Illuminate\Support\Js::from(\App\Services\Printing::client($register, auth()->user())) }};
        // أول فتح لنقطة البيع على هذا الجهاز (TAS-3383): شاشة إعداد الأجهزة مرة واحدة حتى «إنهاء» أو «لاحقًا»، والجوال أيضًا (أجهزة سونمي اليدوية بعرض 360). لا دون اتصال
        // داخل تطبيق «لفين plus» لا تظهر (BUG-4671): أجهزته من إعدادات التطبيق، وأول فتح بعد إعادة تثبيته كان يحوّل إلى إعداد أجهزة المتصفح
        if (!localStorage.getItem('lfeen.devices.setup') && navigator.onLine && !new URLSearchParams(location.search).has('order') && !window.LfeenApp && !window.LfeenPrint) {
            window.POS_LEAVING = true; // لا يُحمَّل ?rx الآن، فهو يُحمَّل بعد العودة من next (TAS-2980)
            location.replace({{ \Illuminate\Support\Js::from(route('pos.devices', ['register' => $register->id, 'first' => 1])) }} + '&next=' + encodeURIComponent(location.pathname + location.search));
        }
        const AUTO_PRINT = @json($up['pos_auto_print'] === 'register' ? (bool) $register->auto_print : $up['pos_auto_print'] === 'on');
        const SOUNDS = @json($up['pos_sounds']); // أصوات نقطة البيع: طلب جديد، وإتمام البيع، والرمز غير الموجود
        function focusScan() { if (!TOUCH) $('scan').focus(); } // في اللمس ما نفتح كيبورد الشاشة بدون طلب
        const SCALE = @json($scale), byCode = {}, byPlu = {}, CAN_ADD = @json(auth()->user()->can('stock') && auth()->user()->canRoute('products.quick', 'POST')); // الإضافة السريعة بصلاحية «إضافة صنف» نفسها التي يفحصها الحفظ (طلب حسن #122)
        // مكتبة المنتجات (TAS-2978): البحث فيها بعد أصناف المتجر، والاختيار ينشئ الصنف في الحساب بسعره المقترح
        const LIB = {{ Js::from(($libraryOn ?? false) ? ['search' => route('products.library.search'), 'add' => route('pos.library', [$register, '__ID__']), 'names' => $libraryNames] : null) }}, libCache = {};
        // رقم الصنف والباركود بلا حساسية لحالة الأحرف وبالأرقام العربية أيضًا (ch-20w = CH-20W، ١٠٠١ = 1001)
        const normCode = v => String(v ?? '').trim().replace(/[٠-٩]/g, d => d.charCodeAt(0) - 1632).toLowerCase();
        const codeHit = v => byCode[v] || byCode[normCode(v)];
        const SHORT_QTY = /^\d{1,2}(?:[.,]\d{1,3})?$/; // خانة أو خانتان (مع كسر اختياري) = كمية
        const indexProduct = p => {
            byCode[p.sku] = {p, qty: 1};
            p.barcodes.forEach(b => byCode[b.code] = {p, qty: b.qty, price: b.price});
            p.units.forEach(u => { if (u.code) byCode[u.code] = {p, qty: 1, unit: u}; }); // باركود الكرتون يضيف كرتون
            byCode[normCode(p.sku)] ??= byCode[p.sku];
            p.sn.forEach(sn => byCode[sn] = {p, qty: 1, serial: sn}); // مسح IMEI/الرقم التسلسلي يضيف القطعة نفسها
            if (p.plu) byPlu[p.plu] = p;
        };
        // أصناف رسوم تُضاف من الطلبات فقط، لا تظهر في الشبكة والبحث: التوصيل، وأجرة أمر الشغل
        const FEE_SKUS = ['DELIVERY', 'WO-LABOUR', 'HS-VISIT', 'HS-MIN'];
        products.forEach(indexProduct);
        // باركود الميزان (نفس ScaleBarcode::parse): البادئة + رقم الصنف + الوزن بالجرام أو السعر بالهللة + رقم تحقق
        function scaleHit(v) {
            if (!SCALE.enabled || !/^\d{13}$/.test(v) || !v.startsWith(SCALE.prefix)) return null;
            const at = SCALE.prefix.length, plu = v.substr(at, SCALE.plu_digits).replace(/^0+(?=\d)/, ''), raw = +v.substring(at + SCALE.plu_digits, 12);
            const p = byPlu[plu];
            if (!p) return {miss: plu};
            const qty = SCALE.mode === 'weight' ? raw / 1000 : Math.round(raw / 100 / p.price * 1000) / 1000;
            return qty > 0 ? {p, qty} : {miss: plu};
        }
        let weighing = null;
        function askWeight(p) {
            weighing = p; $('wTitle').textContent = p.name; $('wRate').textContent = `${money(p.price)} / ${p.unit}`;
            $('wKg').value = ''; $('wTotal').textContent = money(0); $('weighDlg').showModal(); $('wKg').focus();
        }
        // يشتغل قبل تعريف $ تحت، فالربط بـ getElementById
        document.getElementById('wKg').addEventListener('input', () => $('wTotal').textContent = money((+$('wKg').value || 0) * weighing.price));
        document.querySelectorAll('[data-kg]').forEach(b => b.addEventListener('click', () => { $('wKg').value = b.dataset.kg; $('wKg').dispatchEvent(new Event('input')); $('wKg').focus(); }));
        document.getElementById('weighForm').addEventListener('submit', e => { e.preventDefault(); const kg = Math.round(+$('wKg').value * 1000) / 1000; if (kg > 0) { add(weighing, kg); $('weighDlg').close(); focusScan(); } });
        const HAS_IMG = products.some(p => p.img);
        let belowOk = false; // أكّد الكاشير البيع بأقل من التكلفة لهذه الفاتورة
        let below = {key: '', okKey: '', rows: [], blocked: false, timer: 0, seq: 0}; // نتيجة فحص السلة (TAS-3219)
        let approval = null, apPending = null; // موافقة المدير للفاتورة الحالية {token, approver, percent}
        let RST = null; // وضع المطعم (pos/restaurant-js)، وnull في التجزئة
        let soNow = []; // أوامر البيع المؤكدة لفرع الصندوق (requestId = q<id> عند إقفال أحدها)
        const soCur = () => requestId?.startsWith('q') ? soNow.find(o => o.key === requestId) || null : null;
        let cart = [], pays = [], requestId = null, acceptUrl = null, hold = {}, draft = null; // draft = مسودة «لم يتم الدفع» يُكمل دفعها (TAS-3279): {id, code} // requestId = مفتاح الطلب المحمّل (r = موظف، w = أونلاين)، hold = المحجوز له
        const $ = id => document.getElementById(id);
        const money = n => (Math.round(n * 100) / 100).toFixed(2);
        // مبلغ برمز الريال (HTML) ونسبة مختصرة للعرض
        const sarHtml = (n, sign = '') => `<span class="inline-block whitespace-nowrap" dir="rtl"><span class="tabular-nums" dir="ltr">${sign}${money(n)}</span> <span class="sar text-[0.85em] opacity-70" aria-label="${__('ريال سعودي')}">\u20C1</span></span>`;
        const pctOf = (part, whole) => whole > 0 ? Math.round(part / whole * 1000) / 10 : 0;
        const pctBadge = p => p > 0 ? `<span class="rounded-md bg-emerald-100 px-1.5 py-0.5 text-xs font-semibold tabular-nums text-emerald-700 dark:bg-emerald-900/40 dark:text-emerald-300">${p}%</span>` : '';
        const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));

        // العروض: نفس حساب الخادم (Promotion::discountFor) — أفضل عرض للسطر بدون تراكم
        function promoRuns(p, now = new Date()) {
            if ((p.starts && now < p.starts) || (p.ends && now > p.ends)) return false;
            const k = Object.fromEntries(new Intl.DateTimeFormat('en-US', {timeZone: TZ, weekday: 'short', hour: '2-digit', minute: '2-digit', hourCycle: 'h23'}).formatToParts(now).map(x => [x.type, x.value]));
            if (p.weekdays && !p.weekdays.includes(['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'].indexOf(k.weekday))) return false;
            if (p.from && p.to) { const t = k.hour + ':' + k.minute; return p.from <= p.to ? t >= p.from && t <= p.to : t >= p.from || t <= p.to; }
            return true;
        }
        // قائمة الأسعار: نفس PriceList::priceFor في الخادم (سطر الصنف/القالب بنفس الوحدة ← الوحدة الأساسية × المعامل ← التصنيف ← النسبة العامة)
        const activeList = () => LISTS.find(x => x.id === (+($('plSel')?.value) || +($('party').selectedOptions[0]?.dataset.pl || 0))) ?? null;
        function listPrice(L, p, unit, qty, base) {
            const f = unit?.factor ?? 1;
            const adj = (b, pct) => { let v = b * (1 + pct / 100); if (L.rounding > 0) v = Math.round(v / L.rounding) * L.rounding; return Math.round(Math.max(0, v) * 100) / 100; };
            const pick = (rows, q) => rows.filter(r => r.q <= q + 0.0005).sort((a, b) => b.q - a.q)[0];
            const val = (r, ff, b) => r.price != null ? Math.round(r.price * ff * 100) / 100 : adj(b, r.pct);
            let r;
            for (const pid of [p.id, p.parent_id].filter(Boolean)) {
                const rows = L.items.filter(x => x.p === pid);
                if (unit && (r = pick(rows.filter(x => x.u === unit.id), qty))) return val(r, 1, base);
                if ((r = pick(rows.filter(x => x.u == null), qty * f))) return val(r, f, base);
            }
            for (const c of p.cat_ids || [p.category_id].filter(Boolean)) if ((r = pick(L.items.filter(x => x.c === c && x.p == null), qty * f))) return adj(base, r.pct);
            return L.pct ? adj(base, L.pct) : null;
        }
        const shownPrice = (p, u = null) => { const L = activeList(), base = u ? u.price : p.price; return L ? listPrice(L, p, u, 1, base) ?? base : base; };
        function reprice() {
            const L = activeList();
            cart.forEach(l => {
                if (l.fixed) return;
                const p = products.find(x => x.id === l.id), u = p?.units.find(x => x.id === l.unit_id) ?? null, lp = L && p ? listPrice(L, p, u, +l.qty || 0, l.base) : null;
                l.price = (lp ?? l.base) + (l.mx || 0); l.listed = lp != null;
            });
            const b = $('plBadge');
            if ($('plSelM')) $('plSelM').value = $('plSel').value;
            if (b) { b.textContent = L ? __('الأسعار: ') + L.name : ''; b.classList.toggle('hidden', !L); }
        }
        function promoFor(l) {
            if (l.locked || l.manual) return null; // سطر طلب أونلاين: العرض محسوب وقت الطلب ومثبّت كخصم؛ والسعر المعدّل يدويًا بلا عرض (مثل الخادم)
            if (l.listed && !activeList()?.promos) return null; // قائمة الأسعار ما تجتمع مع العروض إلا لو مسموح
            const prod = products.find(p => p.id === l.id), gross = Math.round(l.qty * l.price * 100) / 100, baseQty = l.qty * (l.factor || 1), basePrice = l.price / (l.factor || 1);
            let best = null;
            // خصم مستوى العميل المختار: عرض نسبة على كل الأصناف بنفس منافسة الخادم
            const po = $('party').selectedOptions[0], tp = +(po?.dataset.tierPct || 0);
            const tier = tp > 0 ? {name: __('خصم :tier').replace(':tier', po.dataset.tier), summary: po.dataset.tier, scope: 'all', type: 'percent', value: tp, products: [], categories: []} : null;
            for (const p of [...promos, ...(codePromo ? [codePromo] : []), ...(tier ? [tier] : [])]) {
                if (!(p.scope === 'all' || (p.scope === 'categories' ? inCats(prod, p.categories) : p.products.includes(l.id))) || !promoRuns(p)) continue;
                if (p.type !== 'bxgy' && p.min_qty && baseQty + 0.0005 < p.min_qty) continue;
                const tierPct = (p.tiers || []).reduce((m, t) => t.percent > 0 && baseQty + 0.0005 >= t.min ? t.percent : m, 0);
                // شرائح بسعر إجمالي (TAS-3959): تُجمع من الأكبر والباقي بسعر الوحدة، والأوفر من النسبة أو السعر (Promotion::tierDiscount)
                let left = baseQty, paid = 0;
                for (const t of (p.tiers || []).filter(t => t.price && t.price < t.min * basePrice - 0.004).reverse()) { const n = Math.floor((left + 0.0005) / t.min); paid += n * t.price; left -= n * t.min; }
                let d = {percent: gross * Math.min(100, p.value) / 100, qty_tiers: Math.max(gross * tierPct / 100, gross - paid - Math.max(0, left) * basePrice), amount: p.value * baseQty, fixed_price: gross - p.value * baseQty,
                    bxgy: p.buy && p.get ? Math.floor((baseQty + 0.0005) / (p.buy + p.get)) * p.get * basePrice * Math.min(100, p.get_pct) / 100 : 0}[p.type] || 0;
                d = Math.round(Math.max(0, Math.min(gross, d)) * 100) / 100;
                if (d > (best?.d ?? 0) + 0.0001) best = {d, name: p.name, summary: p.summary};
            }
            if (best) best.d = Math.round(Math.min(best.d, Math.max(0, l.qty * l.price - (l.discount || 0))) * 100) / 100;
            return best?.d > 0 ? best : null;
        }
        // نسبة كل صنف حسب نوع ضريبته (صفرية/معفاة = 0)
        function line(l, inv = true) {
            // التقريب نفسه الذي يحسب به الخادم (Pricing::line): كل سطر إلى هللتين، فيتطابق الإجمالي مع الفاتورة
            const r100 = n => Math.round((n + Number.EPSILON) * 100) / 100;
            const gross = r100(l.qty * l.price - r100((l.discount || 0) + (inv ? l.idisc || 0 : 0)) - (promoFor(l)?.d || 0) - (inv ? l.cdisc || 0 : 0)), r = (l.vat ?? products.find(p => p.id === l.id)?.vat ?? VAT) / 100;
            if (INCL) { const net = r100(gross / (1 + r)); return touristFree(l, r) ? {net, vat: 0, total: net} : {net, vat: r100(gross - net), total: gross}; }
            if (touristFree(l, r)) return {net: gross, vat: 0, total: gross};
            const vat = r100(gross * r);
            return {net: gross, vat, total: r100(gross + vat)};
        }
        // السائح: السلعة غير المستثناة (tfx) بسعرها قبل الضريبة، مثل SaleService
        function touristFree(l, r) { return !!tourist && r > 0 && !products.find(p => p.id === l.id)?.tfx; }
        const totals = (inv = true) => cart.reduce((t, l) => { const x = line(l, inv); t.net += x.net; t.vat += x.vat; t.total += x.total; return t; }, {net: 0, vat: 0, total: 0});

        // خصم الفاتورة: invDisc = {type: 'pct'|'amt', value}. النسبة على صافي كل بند، والمبلغ من الإجمالي يتوزع بنسبة إجمالي البنود
        // (بأساس السعر: شامل أو قبل الضريبة)، والفرق من التقريب على أكبر بند. idisc يضاف لخصم السطر عند الإصدار.
        let invDisc = null, codePromo = null; // codePromo = عرض الكود المُدخل (شكل forPos)
        const r2 = n => Math.round(n * 100) / 100;
        const floor2 = n => Math.floor(n * 100 + 1e-6) / 100; // لأسفل بلا خطأ الكسور: 71.1 × 100 = 7109.99… فتصير 71.09 (BUG-4253)
        function applyInvDisc() { manualInvDisc(); applyOrderCode(); }
        // كود خصم الفاتورة (TAS-3702): نفس Promotion::orderShares في الخادم — على أساس كل سطر مشمول بعد خصمه (بلا عرض آخر ولا سعر يدوي أو نهائي)،
        // النسبة من كل سطر، والمبلغ (أو سقف النسبة) يتوزع بنسبة الأساس والفرق من التقريب على أكبر سطر. أقل من الحد الأدنى = بلا خصم
        let codeBase = 0;
        function applyOrderCode() {
            cart.forEach(l => l.cdisc = 0); codeBase = 0;
            const p = codePromo;
            if (!p || !String(p.type).startsWith('order_')) return;
            const ok = l => !l.locked && !l.manual && !nodOf(l) && !promoFor(l) && !(l.listed && !activeList()?.promos)
                && (p.scope === 'all' || (p.scope === 'categories' ? inCats(products.find(x => x.id === l.id), p.categories) : p.products.includes(l.id)));
            const rows = cart.filter(ok).map(l => ({l, b: r2(Math.max(0, l.qty * l.price - r2((+l.discount || 0) + (l.idisc || 0))))})).filter(x => x.b > 0);
            codeBase = r2(rows.reduce((t, x) => t + x.b, 0));
            if (!rows.length || (p.min_total && codeBase + 0.004 < p.min_total)) return;
            if (p.type === 'order_percent') {
                rows.forEach(x => x.l.cdisc = r2(x.b * Math.min(100, p.value) / 100));
                if (!p.max_discount || rows.reduce((t, x) => t + x.l.cdisc, 0) <= p.max_discount + 0.004) return;
            }
            const A = p.type === 'order_percent' ? p.max_discount : Math.min(p.value, codeBase);
            rows.forEach(x => x.l.cdisc = Math.min(x.b, r2(A * x.b / codeBase)));
            const big = rows.reduce((a, x) => x.b > a.b ? x : a, rows[0]);
            big.l.cdisc = r2(Math.max(0, Math.min(big.b, big.l.cdisc + r2(A) - r2(rows.reduce((t, x) => t + x.l.cdisc, 0)))));
        }
        function manualInvDisc() {
            cart.forEach(l => l.idisc = 0);
            if (!invDisc || !cart.length) return;
            const rows = cart.filter(l => !nodOf(l)).map(l => ({l, base: Math.max(0, l.qty * l.price - (l.discount || 0) - (promoFor(l)?.d || 0)), tot: line(l, false).total, r: (l.vat ?? VAT) / 100}));
            const T = rows.reduce((s, x) => s + x.tot, 0);
            if (T <= 0) return;
            if (invDisc.type === 'pct') { const pc = Math.min(100, invDisc.value); rows.forEach(x => x.l.idisc = r2(x.base * pc / 100)); return; }
            const A = Math.min(invDisc.value, T);
            let want = 0;
            rows.forEach(x => { const sh = A * x.tot / T, free = touristFree(x.l, x.r), b = INCL ? (free ? sh * (1 + x.r) : sh) : (free ? sh : sh / (1 + x.r)); want += b; x.l.idisc = Math.min(x.base, r2(b)); });
            const big = rows.reduce((a, x) => x.base > a.base ? x : a, rows[0]);
            big.l.idisc = Math.max(0, Math.min(big.base, r2(big.l.idisc + r2(want) - r2(rows.reduce((s, x) => s + x.l.idisc, 0)))));
        }
        function renderInvDisc() {
            const off = r2(totals(false).total - totals().total), on = (!!invDisc || cart.some(l => l.cdisc > 0)) && cart.length > 0;
            const pct = invDisc?.type === 'pct' ? r2(invDisc.value) : pctOf(off, totals(false).total);
            // خصم الفاتورة مخفي: الزر لكود الخصم وحده، أو لا زر (TAS-3702)
            $('discBtn').closest('div').hidden = !DISC.invoice && !DISC.codes;
            $('discBtn').innerHTML = !DISC.invoice ? (codePromo ? __('كود الخصم') + ' <span aria-hidden="true">✎</span>' : __('+ كود خصم'))
                : invDisc ? `${__('خصم الفاتورة')} ${pctBadge(pct)} <span aria-hidden="true">✎</span>` : __('+ خصم');
            $('tDisc').innerHTML = sarHtml(off, '−');
            $('tDisc').classList.toggle('hidden', !on); $('discX').classList.toggle('hidden', !invDisc);
            if ($('codeTag')) {
                $('codeTag').classList.toggle('hidden', !codePromo); $('codeTag').classList.toggle('flex', !!codePromo);
                if (codePromo) { $('codeVal').textContent = codePromo.code; $('codeName').textContent = codePromo.name; $('codeTag').title = codePromo.summary; }
            }
            if ($('tourTag')) {
                $('tourTag').classList.toggle('hidden', !tourist); $('tourTag').classList.toggle('flex', !!tourist); $('tourBtn').textContent = tourist ? __('فاتورة سائح') : __('+ سائح (بلا ضريبة)');
                if (tourist) { $('tourName').textContent = tourist.name; $('tourPass').textContent = tourist.passport; }
                const taxed = tourist ? cart.filter(l => products.find(p => p.id === l.id)?.tfx && (l.vat ?? VAT) > 0) : [];
                $('tourNote').textContent = taxed.length ? __('تبقى الضريبة على: :x').replace(':x', taxed.map(l => l.name).join(__('، '))) : '';
                $('tourNote').classList.toggle('hidden', !taxed.length);
            }
        }
        function discountDlg() {
            if (!DISC.invoice) return DISC.codes && promoCodeDlg();
            if (!cart.length) return flash(__('أضف أصنافًا أولًا'));
            const before = () => totals(false).total;
            openPad({
                title: __('خصم على إجمالي الفاتورة'), seg: true, type: invDisc?.type || 'pct', value: invDisc ? String(invDisc.value) : '',
                chips: t => t === 'pct' ? [5, 10, 15, 20, 25, 50].map(v => ({label: v + '%', value: v}))
                    : [1, 5, 10, 50].map(u => r2(before() - Math.floor(before() / u) * u)).filter((v, i, a) => v > 0.004 && a.indexOf(v) === i).map(v => ({value: v,
                        html: `<span class="font-semibold">${sarHtml(before() - v)}</span> <span class="text-xs text-emerald-700 dark:text-emerald-400">${__('خصم')} ${money(v)}</span>`})),
                chipsHead: t => t === 'pct' ? __('نسب جاهزة') : __('تقريب الإجمالي إلى'),
                hint: t => t === 'pct' ? __('اكتب نسبة الخصم من إجمالي الفاتورة — مثلًا 10 تعني 10%') : __('اكتب مبلغ الخصم بالريال — يُطرح من إجمالي الفاتورة'),
                info: (t, v) => { const b = before(), d = t === 'pct' ? b * Math.min(100, v) / 100 : Math.min(v, b);
                    return `<div class="flex items-center justify-between"><span class="text-slate-500">${__('الإجمالي قبل الخصم')}</span><b>${sarHtml(b)}</b></div><div class="flex items-center justify-between text-emerald-700 dark:text-emerald-400"><span class="flex items-center gap-1.5">${__('الخصم')} ${pctBadge(pctOf(d, b))}</span><b>${sarHtml(d, '−')}</b></div><div class="flex items-center justify-between border-t border-slate-200 pt-1 text-base dark:border-slate-700"><span>${__('بعد الخصم')}</span><b>${sarHtml(b - d)}</b></div>`
                        + (DISC_LIMIT !== null && (t === 'pct' ? v : b > 0 ? v / b * 100 : 0) > DISC_LIMIT + 0.005 ? `<div class="text-xs text-amber-700 dark:text-amber-400">${__('أعلى من حدك :x% — يحتاج موافقة المدير عند الدفع').replace(':x', pctTxt(DISC_LIMIT))}</div>` : ''); },
                validate: (t, v) => !(v > 0) ? __('اكتب قيمة الخصم') : t === 'pct' && v > 100 ? __('النسبة لا تتجاوز 100%') : t === 'amt' && v > before() + 0.004 ? __('الخصم أكبر من إجمالي الفاتورة') : null,
                onOk: (t, v) => { invDisc = {type: t, value: v}; render(); },
                onClear: invDisc ? () => { invDisc = null; render(); } : null,
                code: true,
            });
        }

        // لوحة الأرقام العامة
        let pad = null, padFresh = true;
        function openPad(cfg) {
            pad = cfg; padFresh = true;
            $('padTitle').textContent = cfg.title;
            $('padSeg').hidden = !cfg.seg;
            if (cfg.seg) $('padForm').ptype.value = cfg.type;
            $('padVal').value = cfg.value ?? '';
            $('padClear').hidden = !cfg.onClear;
            if ($('padCode')) $('padCode').hidden = !cfg.code;
            $('padErr').textContent = '';
            padDraw();
            $('padDlg').showModal();
            if (!TOUCH) { $('padVal').focus(); $('padVal').select(); }
        }
        const padType = () => pad?.seg ? $('padForm').ptype.value : null;
        function padDraw() {
            const t = padType(), v = +($('padVal').value.replace(',', '.')) || 0;
            $('padUnit').textContent = t === 'pct' ? '%' : t === 'amt' ? '⃁' : (pad.unit || '');
            const chips = pad.chips?.(t) || [], head = pad.chipsHead?.(t) || '', hint = pad.hint?.(t) || '';
            $('padChips').innerHTML = chips.map(c => `<button type="button" class="btn btn-ghost !px-3 !py-1 text-sm tabular-nums" data-chip="${c.value}">${c.html || esc(c.label)}</button>`).join('');
            $('padChipsBox').hidden = !chips.length; $('padChipsHead').textContent = head; $('padChipsHead').hidden = !head;
            $('padHint').textContent = hint; $('padHint').hidden = !hint;
            const info = pad.info?.(t, v) || '';
            $('padInfo').innerHTML = info; $('padInfo').hidden = !info;
        }
        $('padKeys').addEventListener('click', e => {
            const k = e.target.closest('[data-k]')?.dataset.k; if (!k) return;
            const el = $('padVal'); let v = padFresh ? '' : el.value; padFresh = false;
            if (k === '⌫') v = v.slice(0, -1); else if (k === '.') { if (!v.includes('.')) v = (v || '0') + '.'; } else v = v === '0' ? k : v + k;
            el.value = v; $('padErr').textContent = ''; padDraw();
        });
        $('padVal').addEventListener('input', () => { padFresh = false; $('padErr').textContent = ''; padDraw(); });
        $('padSeg').addEventListener('change', padDraw);
        $('padChips').addEventListener('click', e => { const c = e.target.closest('[data-chip]'); if (c) { $('padVal').value = c.dataset.chip; padFresh = false; padDraw(); } });
        $('padClear').addEventListener('click', () => { pad.onClear?.(); $('padDlg').close(); });
        $('padCode')?.addEventListener('click', () => { $('padDlg').close(); POS.promoCode(); });
        $('padForm').addEventListener('submit', e => {
            e.preventDefault();
            const t = padType(), v = Math.round(+($('padVal').value.replace(',', '.').replace(/[٠-٩]/g, d => d.charCodeAt(0) - 1632)) * 1000) / 1000, er = pad.validate?.(t, v);
            if (er) { $('padErr').textContent = er; return; }
            $('padDlg').close(); pad.onOk(t, v);
        });
        $('padDlg').addEventListener('close', () => { if (!TOUCH) focusScan(); });

        // نتائج البحث: صف لكل صنف (المتغيرات تحت صنفها الأب)، hi = الصف المحدد بالأسهم
        let hitList = [], hi = 0;
        // توحيد النص للبحث: الأرقام العربية والهمزات والتاء المربوطة والألف المقصورة والتشكيل والمسافات
        const fold = v => String(v ?? '').replace(/[٠-٩]/g, d => d.charCodeAt(0) - 1632).replace(/[۰-۹]/g, d => d.charCodeAt(0) - 1776)
            .toLowerCase().replace(/[\u064B-\u065F\u0670\u0640]/g, '').replace(/[أإآٱ]/g, 'ا').replace(/ة/g, 'ه').replace(/ى/g, 'ي').replace(/ؤ/g, 'و').replace(/ئ/g, 'ي')
            .replace(/\s+/g, ' ').trim();
        // نص البحث لكل صنف: الاسم والاسم الإنجليزي والرقم والباركودات والماركة والتصنيف والصنف الأب والوصف
        const hay = p => p._h ??= fold([p.name, p.en, p.sku, ...(p.barcodes || []).map(b => b.code), ...(p.units || []).map(u => u.code), p.brand, p.category, p.group, p.variant, p.desc, p.ing].filter(Boolean).join(' | '));
        function searchList(q) {
            q = fold(q);
            if (!q) return [];
            // كل كلمة يجب أن توجد، بأي ترتيب
            const words = q.split(' ');
            const hits = products.filter(p => !FEE_SKUS.includes(p.sku) && words.every(w => hay(p).includes(w)));
            const list = groupList(hits);
            // رقم الصنف المطابق أولًا، ثم ما يبدأ رقمه أو اسمه بالنص، ثم ما فيه النص متصلًا، ثم الباقي بالترتيب
            const rank = p => { const sku = fold(p.sku), name = fold(p.name); return sku === q ? 4 : sku.startsWith(q) ? 3 : name.startsWith(q) ? 2 : hay(p).includes(q) ? 1 : 0; };
            return list.sort((x, y) => rank(y) - rank(x)).slice(0, 30);
        }
        // المتغيرات تتجمع تحت صنفها الأب (بطاقة وحدة بنطاق السعر ومجموع الرصيد)
        function groupList(hits) {
            const seen = new Set(), list = [];
            for (const p of hits) {
                if (!p.parent_id) { list.push(p); continue; }
                if (seen.has(p.parent_id)) continue;
                seen.add(p.parent_id);
                const vs = hits.filter(x => x.parent_id === p.parent_id), prices = vs.map(x => shownPrice(x));
                // المخزون يُتتبّع للمجموعة فقط إن تتبّعته كل أحجامها؛ صنف يُحضَّر عند البيع (TAS-3404) لا «نفد» له، و«نفد اليوم» حين نفدت كلها
                list.push({group: true, id: p.parent_id, name: p.group, img: vs.find(x => x.img)?.img, count: vs.length, min: Math.min(...prices), max: Math.max(...prices), stocked: vs.every(x => x.stocked), out: vs.every(x => x.out), stock: Math.round(vs.reduce((s, x) => s + (x.stocked ? Math.max(0, x.stock) : 0), 0) * 1000) / 1000, unit: p.unit});
            }
            return list;
        }
        // عدد المتغيرات بصيغة الجمع العربية (مثل Product::variantsLabel)
        function variantsTxt(n) {
            const r = n % 100;
            return n === 1 ? __('متغير واحد') : n === 2 ? __('متغيران') : (r >= 3 && r <= 10 ? __(':n متغيرات') : r >= 11 ? __(':n متغيرًا') : __(':n متغير')).replace(':n', n);
        }
        // نتائج المكتبة: من الذاكرة، أو تُطلب بعد توقف الكتابة ثم تُعرض القائمة من جديد
        let libTimer;
        function libHits(q) {
            const k = fold(q);
            if (!LIB?.names || k.length < 2) return [];
            if (k in libCache) return libCache[k];
            clearTimeout(libTimer);
            libTimer = setTimeout(async () => {
                try {
                    const r = await fetch(LIB.search + '?q=' + encodeURIComponent(q), {credentials: 'same-origin', headers: {Accept: 'application/json'}});
                    libCache[k] = r.ok ? ((await r.json()).items || []).map(x => ({...x, lib: true})) : [];
                } catch { libCache[k] = []; }
                if (fold($('scan').value.trim().replace(/^\d+(?:[.,]\d+)?\s*[*×xX]\s*/, '')) === k) renderHits();
            }, 250);
            return [];
        }
        // صنف بلا سعر مقترح (من Open Food Facts): نافذة السعر أولًا
        let libPending = null;
        function libPrice(x, times) {
            const f = $('libForm'); libPending = {x, times};
            f.reset(); f.querySelectorAll('.pk-err').forEach(p => p.textContent = '');
            $('lName').textContent = x.name;
            $('lMeta').innerHTML = [x.brand, x.size, x.category].filter(Boolean).map(v => `<bdi>${esc(v)}</bdi>`).concat(x.barcode ? [`<bdi dir="ltr">${esc(x.barcode)}</bdi>`] : []).join(' · ');
            $('lImg').hidden = !x.img; if (x.img) $('lImg').src = x.img;
            $('libDlg').showModal(); f.price.focus();
        }
        $('libForm')?.addEventListener('submit', e => {
            e.preventDefault();
            const f = e.target;
            if (f.price.value === '') { f.querySelector('[data-err="price"]').textContent = __('اكتب سعر البيع.'); return f.price.focus(); }
            if (libPending) adoptLib(libPending.x, libPending.times, f.price.value);
        });
        async function adoptLib(x, times = 1, price = null) {
            $('scan').value = ''; hi = 0; renderHits();
            if (x.needs_price && price === null) return libPrice(x, times);
            try {
                const r = await fetch(LIB.add.replace('__ID__', x.id), {method: 'POST', credentials: 'same-origin', headers: {'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content}, body: JSON.stringify(price === null ? {} : {price})});
                const d = await r.json().catch(() => ({}));
                if (!r.ok) {
                    if (price !== null && $('libDlg').open) { $('libForm').querySelector('[data-err="price"]').textContent = Object.values(d.errors || {})[0]?.[0] || d.message || __('لم يُحفظ — حاول مرة أخرى.'); return; }
                    return flash(Object.values(d.errors || {})[0]?.[0] || d.message || __('لم يُحفظ — حاول مرة أخرى.'));
                }
                if ($('libDlg')?.open) $('libDlg').close();
                let p = products.find(y => y.id === d.product.id);
                if (!p) { p = d.product; products.push(p); indexProduct(p); }
                Object.keys(libCache).forEach(k => delete libCache[k]);
                add(p, times); focusScan();
                window.toast?.(__('أُضيف «:x» إلى أصنافك بسعر :p. عدّل السعر من صفحة الصنف متى شئت.').replace(':x', p.name).replace(':p', money(p.price)), 'success');
            } catch { flash(__('لا يوجد اتصال بالخادم — إضافة الأصناف تحتاج إلى اتصال بالإنترنت.')); }
        }
        // باركود غير معروف: يُبحث عنه في المكتبة أولًا، وإلا نافذة الصنف الجديد
        async function libScan(v, times) {
            $('scan').value = ''; renderHits();
            try {
                const r = await fetch(LIB.search + '?q=' + encodeURIComponent(v), {credentials: 'same-origin', headers: {Accept: 'application/json'}});
                const x = r.ok ? ((await r.json()).items || [])[0] : null;
                if (x) return adoptLib(x, times > 0 ? times : 1);
            } catch {}
            newProduct(v);
        }
        function renderHits() {
            const raw = $('scan').value.trim(), q = raw.replace(/^\d+(?:[.,]\d+)?\s*[*×xX]\s*/, '').trim(), exact = codeHit(q);
            // الرمز الكامل (رقم الصنف أو الباركود) يظهر صنفه وحده، وEnter يضيفه
            // رقم قصير والفاتورة فيها بنود = كمية، فلا قائمة بحث له
            const qtyOnly = cart.length && (SHORT_QTY.test(normCode(raw)) || /^\d{1,3}\s*[*×xX]\s*(\d{1,2}(?:[.,]\d{1,3})?)?$/.test(normCode(raw)));
            hitList = qtyOnly ? [] : exact ? [exact.p] : searchList(q);
            if (!qtyOnly && !exact && !/^\d{6,}$/.test(q)) hitList = [...hitList, ...libHits(q).filter(x => !products.some(p => p.name === x.name))];
            if (qtyOnly) { $('hits').classList.add('hidden'); $('scan').setAttribute('aria-expanded', false); return; }
            hi = Math.min(hi, Math.max(0, hitList.length - 1));
            const box = $('hits'), open = raw !== '' && (hitList.length > 0 || q.length > 1);
            box.classList.toggle('hidden', !open); $('scan').setAttribute('aria-expanded', open);
            if (!open) return;
            if (!hitList.length) { box.innerHTML = `<div class="flex flex-wrap items-center justify-between gap-2 px-3 py-2.5 text-sm"><span class="text-slate-500">${__('لا يوجد صنف بـ«:q»').replace(':q', esc(q))}</span>${CAN_ADD ? `<button type="button" data-new class="btn btn-primary !py-1.5 text-sm">${__('+ إضافة «:q» كصنف جديد').replace(':q', esc(q.length > 24 ? q.slice(0, 24) + '…' : q))} <kbd class="kbd">Enter</kbd></button>` : ''}</div>`; return; }
            const stockTxt = p => !p.stocked ? `<span class="text-slate-400">${__('خدمة')}</span>` : `<span class="${p.stock <= 0 ? 'font-semibold text-rose-600' : ''}">${__('متوفر')} ${p.stock} ${esc(p.unit)}</span>${p.reserved ? ` · ${__('محجوز')} ${p.reserved}` : ''}`;
            const libRow = (p, i) => `${hitList[i - 1]?.lib ? '' : `<div class="${i ? 'mt-1 border-t pt-2' : 'pt-1'} border-slate-200 px-3 pb-1 text-[11px] font-bold text-slate-500 dark:border-slate-700" data-lib-head>${__('من مكتبة المنتجات — يُضاف إلى أصنافك عند اختياره')}</div>`}
                <div role="option" id="hit${i}" data-hit="${i}" data-lib-item aria-selected="${i === hi}" class="flex cursor-pointer items-center gap-3 rounded-lg px-3 py-2 ${i === hi ? 'bg-slate-100 dark:bg-slate-800' : 'hover:bg-slate-50 dark:hover:bg-slate-800/60'}">
                    ${HAS_IMG ? (p.img ? `<img src="${esc(p.img)}" alt="" loading="lazy" class="size-10 shrink-0 rounded-md bg-white object-contain">` : `<div class="flex size-10 shrink-0 items-center justify-center rounded-md border border-dashed border-slate-300 font-bold text-slate-400 dark:border-slate-600">${esc(p.name.trim().charAt(0))}</div>`) : ''}
                    <div class="min-w-0 flex-1">
                        <div class="truncate font-medium">${esc(p.name)} <span class="badge">${__('المكتبة')}</span></div>
                        <div class="truncate text-xs text-slate-500">${[p.size, p.category, p.barcode ? `<span dir="ltr">${esc(p.barcode)}</span>` : ''].filter(Boolean).map(x => x.startsWith?.('<') ? x : esc(x)).join(' · ')}</div>
                    </div>
                    <div class="shrink-0 text-end">${p.needs_price ? `<div class="text-xs font-semibold">${__('أدخل سعرك')}</div>` : `<div class="font-bold tabular-nums">${money(p.price)}</div><div class="text-[10px] text-slate-500">${__('سعر مقترح')}</div>`}</div>
                </div>`;
            box.innerHTML = hitList.map((p, i) => p.lib ? libRow(p, i) : `
                <div role="option" id="hit${i}" data-hit="${i}" aria-selected="${i === hi}" class="flex cursor-pointer items-center gap-3 rounded-lg px-3 py-2 ${i === hi ? 'bg-slate-100 dark:bg-slate-800' : 'hover:bg-slate-50 dark:hover:bg-slate-800/60'}">
                    ${HAS_IMG ? (p.img ? `<img src="${esc(p.img)}" alt="" loading="lazy" class="size-10 shrink-0 rounded-md bg-white object-contain">` : `<div class="flex size-10 shrink-0 items-center justify-center rounded-md bg-slate-100 font-bold text-slate-400 dark:bg-slate-800">${esc(p.name.trim().charAt(0))}</div>`) : ''}
                    <div class="min-w-0 flex-1">
                        <div class="truncate font-medium">${esc(p.name)}${p.group === true ? ` <span class="badge" dir="auto">${variantsTxt(p.count)}</span>` : ''}</div>
                        <div class="truncate text-xs text-slate-500">${p.group === true ? '' : `<span dir="ltr">${esc(p.sku)}</span> · `}${stockTxt(p)}${!p.group && p.units.length ? ' · ' + p.units.map(u => esc(u.name) + ' ' + money(shownPrice(p, u))).join(' · ') : ''}</div>
                    </div>
                    <div class="shrink-0 text-end font-bold tabular-nums">${p.group === true ? (p.min === p.max ? money(p.min) : __('من :n').replace(':n', money(p.min))) : money(shownPrice(p))}</div>
                </div>`).join('');
            $('hit' + hi)?.scrollIntoView({block: 'nearest'});
        }
        function pickHit(i, times = 1) {
            const p = hitList[i]; if (!p) return;
            if (p.lib) return adoptLib(p, times);
            if (p.group === true) pickVariant(p.id);
            else if (p.track) { add(p); for (let k = 1; k < Math.round(times); k++) addSerial(p); }
            else if (p.weighed && times === 1) { $('scan').value = ''; hi = 0; renderHits(); return askWeight(p); }
            else add(p, times);
            $('scan').value = ''; hi = 0; renderHits();
            if (p.group !== true) focusScan();
        }
        const usedSerials = () => new Set(cart.flatMap(l => l.serials || []));
        function addSerial(p, serial = null) {
            let l = cart.find(x => x.id === p.id && x.track);
            const used = usedSerials();
            if (serial && used.has(serial)) return flash(__('الرقم :x مضاف للفاتورة مسبقًا').replace(':x', serial));
            serial ??= p.sn.find(s => !used.has(s)) ?? null; // بدون مسح = الأقدم المتوفر (يقدر يبدّله)
            curLine = l;
            if (!l) cart.push(curLine = l = {id: p.id, name: p.name, unit_id: null, unit: p.unit, factor: 1, price: p.price, base: p.price, fixed: false, qty: 0, discount: 0, vat: p.vat, warranty: p.warranty, serial: '', track: true, serials: [], loose: 0});
            if (serial) l.serials.push(serial); else if (p.stock - l.qty > 0 || !p.stocked) l.loose++; else return flash(__('لا توجد قطع متوفرة من «:x»').replace(':x', p.name));
            l.qty = l.serials.length + l.loose;
            render();
        }
        // البند الحالي: آخر صنف انضاف أو اللي اخترته (نقرة على السطر أو «رقم البند*») — عليه «رقم + Enter» و+ / − / Delete
        let curLine = null;
        const SCAN_PH = $('scan').placeholder;
        const cur = () => cart.includes(curLine) ? curLine : cart[cart.length - 1];
        let altSkip = false; // إضافة الصنف بلا عرض البدائل (اختيار من النافذة نفسها أو «على أي حال»)
        const ALT_ORDER = {alternative: 0, generic: 1, similar: 2, suggested: 3};
        const ALT_LABEL = {alternative: __('بديل'), generic: __('بديل جنيس'), similar: __('مشابه'), suggested: __('مقترح')};
        const availOf = p => !p.stocked ? Infinity : Math.round((p.stock - cart.filter(l => l.id === p.id && !l.loc).reduce((s, l) => s + l.qty * l.factor, 0)) * 1000) / 1000;
        // تنبيه عائم في الزاوية (window.toast من app.js)، والصندوق داخل الصفحة احتياطي
        function flash(msg, type = 'warning') { if (window.toast) return void window.toast(msg, type); $('err').textContent = msg; $('err').classList.remove('hidden'); setTimeout(() => $('err').classList.add('hidden'), 3500); }
        const serialCell = (l, i) => {
            const p = products.find(x => x.id === l.id), used = usedSerials(), free = p.sn.filter(s => !used.has(s));
            return `<div class="mt-1.5 flex flex-wrap items-center gap-1.5 text-[11px]">
                <span class="text-slate-500">${__('الرقم التسلسلي / IMEI')}${l.qty > 1 ? ` (${l.qty} ${__('قطع')})` : ''}:</span>
                ${l.serials.map(s => `<span class="inline-flex items-center gap-1.5 rounded-md border border-slate-300 bg-slate-50 py-0.5 pe-1 ps-2 dark:border-slate-600 dark:bg-slate-800"><span dir="ltr" class="font-mono tabular-nums">${esc(s)}</span><button type="button" data-snrm="${i}" data-sn="${esc(s)}" class="leading-none text-slate-400 hover:text-rose-600" title="${__('أزل هذه القطعة من الفاتورة')}" aria-label="${__('إزالة القطعة')} ${esc(s)}">✕</button></span>`).join('')}
                ${l.loose ? `<span class="badge">${l.loose} ${__('بدون رقم')}</span>` : ''}
                ${free.length ? `<select data-snadd="${i}" class="input !w-auto !py-0.5 !ps-2 !pe-7 text-[11px]" aria-label="${__('إضافة قطعة أخرى برقمها')}"><option value="">${__('＋ إضافة قطعة أخرى')}</option>${free.map(s => `<option value="${esc(s)}">${esc(s)}</option>`).join('')}</select>` : ''}</div>`;
        };
        // mods: undefined = تُفتح نافذة الإضافات للصنف الذي له إضافات، null = بلا إضافات (فاتورة محمّلة من عرض سعر أو طلب)
        function add(p, qty = 1, price = null, unit = null, serial = null, mods = undefined) {
            if (p.out) return flash(__('«:x» نفد اليوم.').replace(':x', p.name));
            // الصنف غير المتوفر يعرض بدائله المتوفرة أولًا (TAS-2980)، لا عند تحميل فاتورة أو طلب (mods = null)
            if (!altSkip && mods === undefined && p.stocked && !p.bundle && !p.digital && availOf(p) - qty < 0 && offerAlts(p, () => { altSkip = true; add(p, qty, price, unit, serial, mods); altSkip = false; })) return;
            const so = soCur();
            if (so && !so.items.some(i => i.product_id === p.id)) return flash(__('«:x» ليس من بنود أمر البيع :n — أقفل الأمر أولًا ثم أضفه في فاتورة جديدة.').replace(':x', p.name).replace(':n', so.number));
            if (p.track) return addSerial(p, serial);
            if (mods === undefined && p.mods?.length) return pickMods(p, null, m => add(p, qty, price, unit, serial, m));
            const uid = unit?.id ?? null, pr = price ?? unit?.price ?? p.price;
            mods = p.mods?.length && mods ? mods : null;
            const mx = modsExtra(mods), mk = modsKey(mods);
            const found = cart.find(l => l.id === p.id && l.unit_id === uid && l.base === pr && !l.kn && !l.gr && modsKey(l.mods) === mk); // السطر بملاحظة مطبخ يبقى وحده
            if (found) { found.qty += qty; curLine = found; } else cart.push(curLine = {id: p.id, name: p.name, unit_id: uid, unit: unit?.name ?? p.unit, factor: unit?.factor ?? 1, price: price !== null ? pr : pr + mx, base: pr, fixed: price !== null, qty, discount: 0, vat: p.vat, warranty: p.warranty, serial: '', mods, mx});
            render();
        }
        // ===== إضافات الصنف =====
        // المسح بالباركود لا يوقفه صنف إضافاته كلها اختيارية (TAS-3072): يُضاف بالخيارات الافتراضية، وتُعدَّل من السطر. والإجبارية تفتح النافذة
        const scanMods = p => p.mods?.length && !p.mods.some(g => g.min > 0) ? p.mods.flatMap(g => g.options.filter(o => o.def).map(o => ({id: o.id, name: o.name, price: o.price}))) : undefined;
        const modsExtra = m => Math.round((m || []).reduce((s, o) => s + (+o.price || 0), 0) * 100) / 100;
        const modsKey = m => (m || []).map(o => o.id).sort((a, b) => a - b).join(',');
        // الخيار المكرر بعدد (TAS-3640) يتكرر في القائمة، فيُعرض مرة واحدة بعدده «ماربل ×3»
        const modsText = m => Object.values((m || []).reduce((a, o) => ((a[o.id] ??= {name: o.name, n: 0}).n++, a), {})).map(x => x.name + (x.n > 1 ? ' ×' + x.n : '')).join(__('، '));
        const modsCount = m => (m || []).reduce((c, o) => c.set(o.id, (c.get(o.id) || 0) + 1), new Map());
        let modCtx = null;
        // نافذة الاختيار: خيار واحد = أزرار اختيار، وأكثر = مربعات؛ والإجباري لا يُحفظ قبل اختياره. l = سطر يُعدَّل
        // sizes (TAS-3404): أحجام الصنف قسم أول بأزرار اختيار وأسعارها، وتبديل الحجم يعيد رسم إضافاته ويبقي ما اختير منها
        function pickMods(p, l, done, sizes = null) {
            const chosen = modsCount(l ? l.mods || [] : (p.mods || []).flatMap(g => g.options.filter(o => o.def).map(o => o)));
            modCtx = {p, l, done, sizes};
            $('modTitle').textContent = sizes ? p.group : p.name;
            modRender(chosen);
            $('modErr').classList.add('hidden');
            modQty(); modPaint();
            $('modDlg').showModal();
            ($('modBody').querySelector('input:checked') || $('modBody').querySelector('input'))?.focus(); // لوحة المفاتيح: الأسهم والمسافة ثم Enter للإضافة
        }
        const sizeName = v => document.documentElement.lang === 'en' && v.ven ? v.ven : v.variant;
        function modRender(chosen) {
            const {p, sizes} = modCtx;
            const sizeBox = sizes ? `<fieldset data-msize class="rounded-xl border border-slate-200 p-3 dark:border-slate-700">
                    <legend class="px-1 text-sm font-bold">${esc(sizes[0].vtitle ? __(sizes[0].vtitle) : __('الحجم'))} <span class="ms-1 text-xs font-normal text-rose-600">${__('إجباري')} · ${__('خيار واحد')}</span></legend>
                    <div class="grid gap-2 sm:grid-cols-3">${sizes.map(v => { const out = v.out || (v.stocked && v.stock <= 0); return `<label class="flex cursor-pointer items-center gap-2 rounded-lg border border-slate-200 px-3 py-2.5 has-[:checked]:border-slate-900 has-[:checked]:bg-slate-100 dark:border-slate-700 dark:has-[:checked]:border-slate-100 dark:has-[:checked]:bg-slate-800 ${out ? 'opacity-60' : ''}">
                        <input type="radio" name="msize" value="${v.id}" ${v.id === p.id ? 'checked' : ''} ${v.out ? 'disabled' : ''}>
                        <span class="min-w-0 flex-1 font-semibold">${esc(sizeName(v))}</span><span class="whitespace-nowrap text-sm tabular-nums" dir="ltr">${money(v.price)}</span></label>`; }).join('')}</div></fieldset>` : '';
            $('modBody').innerHTML = sizeBox + (p.mods || []).map(g => {
                const one = g.max === 1 && !g.qty, rule = [g.min > 0 ? (g.min > 1 ? __('إجباري (:n على الأقل)').replace(':n', g.min) : __('إجباري')) : __('اختياري'), one ? __('خيار واحد') : g.max ? __('حتى :n').replace(':n', g.max) : ''].filter(Boolean).join(' · ');
                const qrule = g.min > 0 && g.min === g.max ? __('اختر :n').replace(':n', g.min) + ' · ' + __('بالعدد') : rule + ' · ' + __('بالعدد');
                // التكرار بعدد: لكل خيار − والعدد و+، والعدّاد «اخترت 4 من 6» في رأس المجموعة
                if (g.qty) return `<fieldset data-mg="${g.id}" data-qty class="rounded-xl border border-slate-200 p-3 dark:border-slate-700">
                    <legend class="px-1 text-sm font-bold">${esc(g.name)} <span class="ms-1 text-xs font-normal ${g.min > 0 ? 'text-rose-600' : 'text-slate-500'}">${qrule}</span></legend>
                    <div data-qc class="mb-2 text-xs font-semibold tabular-nums text-slate-600 dark:text-slate-300" aria-live="polite"></div>
                    <div class="grid gap-2 sm:grid-cols-2">${g.options.map(o => `<div data-mo="${o.id}" class="flex items-center gap-2 rounded-lg border border-slate-200 px-3 py-1.5 dark:border-slate-700">
                        ${o.img ? `<img src="${esc(o.img)}" alt="" loading="lazy" class="h-9 w-9 shrink-0 rounded-md bg-white object-contain">` : ''}<span class="min-w-0 flex-1">${esc(o.name)}${o.price ? ` <span class="whitespace-nowrap text-sm tabular-nums text-slate-500" dir="ltr">+${money(o.price)}</span>` : ''}</span>
                        <button type="button" data-step="-1" class="grid h-9 w-9 place-items-center rounded-lg border border-slate-300 text-lg font-bold disabled:opacity-30 dark:border-slate-600" aria-label="${__('إنقاص')} ${esc(o.name)}">−</button>
                        <output class="w-6 text-center font-bold tabular-nums">${chosen.get(o.id) || 0}</output>
                        <button type="button" data-step="1" class="grid h-9 w-9 place-items-center rounded-lg border border-slate-300 text-lg font-bold disabled:opacity-30 dark:border-slate-600" aria-label="${__('زيادة')} ${esc(o.name)}">+</button></div>`).join('')}</div></fieldset>`;
                return `<fieldset data-mg="${g.id}" class="rounded-xl border border-slate-200 p-3 dark:border-slate-700">
                    <legend class="px-1 text-sm font-bold">${esc(g.name)} <span class="ms-1 text-xs font-normal ${g.min > 0 ? 'text-rose-600' : 'text-slate-500'}">${rule}</span></legend>
                    <div class="grid gap-2 sm:grid-cols-2">${g.options.map(o => `<label class="flex cursor-pointer items-center gap-2 rounded-lg border border-slate-200 px-3 py-2.5 has-[:checked]:border-slate-900 has-[:checked]:bg-slate-100 dark:border-slate-700 dark:has-[:checked]:border-slate-100 dark:has-[:checked]:bg-slate-800">
                        <input type="${one && g.min > 0 ? 'radio' : 'checkbox'}" name="mg${g.id}" value="${o.id}" ${chosen.has(o.id) ? 'checked' : ''} class="${one && g.min > 0 ? '' : 'rounded'}">
                        ${o.img ? `<img src="${esc(o.img)}" alt="" loading="lazy" class="h-9 w-9 shrink-0 rounded-md bg-white object-contain">` : ''}<span class="min-w-0 flex-1">${esc(o.name)}</span>${o.price ? `<span class="whitespace-nowrap text-sm tabular-nums text-slate-500" dir="ltr">+${money(o.price)}</span>` : ''}</label>`).join('')}</div></fieldset>`;
            }).join('');
        }
        function modRead() {
            const out = [];
            (modCtx.p.mods || []).forEach(g => g.options.forEach(o => {
                const n = g.qty ? +($('modBody').querySelector(`[data-mg="${g.id}"] [data-mo="${o.id}"] output`)?.value || 0) : $('modBody').querySelector(`[name="mg${g.id}"][value="${o.id}"]`)?.checked ? 1 : 0;
                for (let i = 0; i < n; i++) out.push({id: o.id, name: o.name, price: o.price});
            }));
            return out;
        }
        // عدّاد مجموعة التكرار: «اخترت 4 من 6»، و+ يتعطل عند الحد الأقصى للمجموعة أو للخيار
        function modQty() {
            (modCtx.p.mods || []).filter(g => g.qty).forEach(g => {
                const fs = $('modBody').querySelector(`[data-mg="${g.id}"]`); if (!fs) return;
                const rows = [...fs.querySelectorAll('[data-mo]')], n = rows.reduce((s, r) => s + +r.querySelector('output').value, 0);
                rows.forEach(r => { const o = g.options.find(x => x.id === +r.dataset.mo), v = +r.querySelector('output').value;
                    r.querySelector('[data-step="-1"]').disabled = !v; r.querySelector('[data-step="1"]').disabled = (g.max && n >= g.max) || (o?.max && v >= o.max);
                    r.classList.toggle('border-slate-900', v > 0); r.classList.toggle('dark:border-slate-100', v > 0); });
                fs.querySelector('[data-qc]').textContent = g.max ? __('اخترت :n من :max').replace(':n', n).replace(':max', g.max) : __('اخترت :n').replace(':n', n);
            });
        }
        $('modBody').addEventListener('click', e => {
            const b = e.target.closest('[data-step]'); if (!b || b.disabled) return;
            const out = b.closest('[data-mo]').querySelector('output'); out.value = Math.max(0, +out.value + +b.dataset.step);
            $('modErr').classList.add('hidden'); modQty(); modPaint();
        });
        function modPaint() {
            const {p, l} = modCtx, base = l ? l.base : p.price;
            $('modBase').textContent = money(base) + (modsExtra(modRead()) ? ' + ' + money(modsExtra(modRead())) : '');
            $('modOk').textContent = (l ? __('حفظ') : __('إضافة')) + ' · ' + money(base + modsExtra(modRead()));
        }
        $('modBody').addEventListener('change', e => {
            if (e.target.name === 'msize') {
                const keep = modsCount(modRead());
                modCtx.p = products.find(x => x.id === +e.target.value) || modCtx.p;
                modRender(keep); $('modErr').classList.add('hidden'); modQty(); modPaint();
                $('modBody').querySelector('[name=msize]:checked')?.focus();
                return;
            }
            // الحد الأعلى للمربعات: لا يزيد الاختيار عن حد المجموعة
            const fs = e.target.closest('[data-mg]'), g = (modCtx.p.mods || []).find(x => x.id === +fs?.dataset.mg);
            // كما في المنيو (TAS-3603): الدائري للإجباري بخيار واحد فقط، والاختيارية مربعات، وفي مجموعة الخيار الواحد يلغي الاختيار ما قبله ويمكن إلغاؤه
            if (g?.max === 1 && !g.qty && e.target.checked) fs.querySelectorAll(':checked').forEach(c => { if (c !== e.target) c.checked = false; });
            if (g?.max > 1 && e.target.checked && fs.querySelectorAll(':checked').length > g.max) { e.target.checked = false; $('modErr').textContent = __('«:g»: :n خيارات على الأكثر.').replace(':g', g.name).replace(':n', g.max); $('modErr').classList.remove('hidden'); }
            modPaint();
        });
        $('modForm').addEventListener('submit', e => {
            e.preventDefault();
            const m = modRead(), cnt = g => m.filter(o => g.options.some(x => x.id === o.id)).length, miss = (modCtx.p.mods || []).find(g => cnt(g) < g.min);
            if (miss) { $('modErr').textContent = miss.qty && miss.min > 1 ? __('«:g»: اختر :min (اخترت :n).').replace(':g', miss.name).replace(':min', miss.min).replace(':n', cnt(miss)) : __('اختر «:g».').replace(':g', miss.name); $('modErr').classList.remove('hidden'); return; }
            const {done, p} = modCtx; $('modDlg').close(); done(m, p);
        });
        $('modDlg').addEventListener('close', () => { modCtx = null; focusScan(); });
        // تعديل إضافات سطر في السلة: السعر يتبع الإضافات الجديدة (إلا السعر المعدّل يدويًا)
        function editMods(i) {
            const l = cart[i], p = products.find(x => x.id === l?.id);
            if (!p?.mods?.length) return;
            pickMods(p, l, m => { const old = l.mx || 0; l.mods = m; l.mx = modsExtra(m); if (!l.manual) l.price = Math.round((l.price - old + l.mx) * 100) / 100; render(); });
        }
        $('cart').addEventListener('click', e => { const b = e.target.closest('[data-mod]'); if (b) editMods(+b.dataset.mod); });
        function setUnit(i, uid) {
            const l = cart[i], p = products.find(x => x.id === l.id), u = p.units.find(x => x.id === +uid) ?? null;
            Object.assign(l, {unit_id: u?.id ?? null, unit: u?.name ?? p.unit, factor: u?.factor ?? 1, price: (u?.price ?? p.price) + (l.mx || 0), base: u?.price ?? p.price, manual: false});
            render();
        }
        // أقل سعر بيع للصنف (للوحدة الأساسية): السعر بعد الخصم اليدوي لا ينزل تحته — والخادم يتحقق أيضًا
        const minErr = (l, price, disc) => {
            const min = products.find(p => p.id === l.id)?.min, q = (+l.qty || 0) * (l.factor || 1);
            if (!min || q <= 0 || (!l.manual && price === l.price && !disc)) return null;
            const unit = ((+l.qty || 0) * price - (disc || 0)) / q;
            return unit < min - 0.005 ? __('أقل سعر بيع لـ«:name» هو :min').replace(':name', l.name).replace(':min', money(min * (l.factor || 1))) : null;
        };
        const canEditPrice = l => CAN_PRICE || l.base <= 0;
        const priceCell = (l, i) => canEditPrice(l)
            ? `<input type="number" min="0" step="0.01" value="${money(l.price)}" data-i="${i}" data-f="price"${TOUCH ? ' readonly inputmode="none"' : ''} aria-label="${__('السعر')}" title="${__('تعديل السعر')}" class="input w-[5.25rem] !px-1.5 !py-1 text-end text-sm tabular-nums ${l.manual ? 'font-semibold' : ''}" dir="ltr">`
            : `<div class="pt-1">${money(l.price)}</div>`;
        function setPrice(l, v) {
            const e = minErr(l, v, +l.discount || 0);
            if (e) { flash(e); render(); return false; }
            Object.assign(l, {price: v, manual: true, fixed: true, listed: false});
            render(); return true;
        }
        const unitPicker = (l, i) => {
            const p = products.find(x => x.id === l.id);
            if (!p?.units.length) return `<div class="truncate pt-1 text-sm">${esc(l.unit)}</div>`;
            return `<select data-u="${i}" class="input !py-1 !ps-2 text-xs sm:text-sm" aria-label="${__('الوحدة')}"><option value="">${esc(p.unit)}</option>${p.units.map(u => `<option value="${u.id}" ${u.id === l.unit_id ? 'selected' : ''}>${esc(u.name)} · ${u.factor}</option>`).join('')}</select>`;
        };

        // الكمية المطلوبة بالوحدة الأساسية لكل صنف مقابل المتوفر في موقع الصندوق (نفس فحص الخادم)
        function shortages() {
            if (ALLOW_NEG) return {};
            const need = {};
            cart.forEach(l => { if (!l.loc) need[l.id] = (need[l.id] || 0) + l.qty * (l.factor || 1); }); // سطر من مستودع آخر يفحصه الخادم
            return Object.fromEntries(products.filter(p => need[p.id] && p.stocked && need[p.id] > p.stock + (hold[p.id] || 0) + 0.0005).map(p => [p.id, p]));
        }
        // مكان الصرف (TAS-2903): اسم الموقع الفعلي ورصيده تحت الصنف، والضغط يغيّره (غير موقع الصندوق = ورقة فسح)
        const qtyFmt = n => (+n).toLocaleString('en-US', {maximumFractionDigits: 3});
        function relBtn(l, i) {
            const p = products.find(x => x.id === l.id);
            if (!p?.stocked || p.digital) return '';
            const name = l.loc ? l.loc.name : REG_LOC_NAME, avail = l.loc ? l.loc.avail : p.stock;
            const txt = `📦 ${esc(name)}${avail == null ? '' : ` <span class="font-normal tabular-nums text-slate-500">(${qtyFmt(Math.max(0, avail))})</span>`}`;
            if (p.bundle || l.track) return `<span class="whitespace-nowrap text-slate-600 dark:text-slate-300" title="${__('يُصرف من')} ${esc(name)}">${txt}</span>`;
            return `<button type="button" data-loc="${i}" class="${l.loc ? 'badge gap-1 border border-slate-400 !text-[11px] dark:border-slate-500' : 'text-slate-600 underline-offset-2 hover:underline dark:text-slate-300'} whitespace-nowrap font-semibold" title="${__('يُصرف من')} ${esc(name)} · ${__('تغيير مكان الصرف')}">${txt}</button>`;
        }
        // طريقة الاستلام لكل سطر (TAS-2903): المتاحة للصنف فقط، والافتراضي «استلام الآن» أو أول طريقة متاحة
        const FUL = {now: __('استلام الآن'), later: __('استلام لاحقًا'), delivery: __('توصيل')};
        const fulOf = l => { const w = products.find(x => x.id === l.id)?.ful; return !w ? null : (w.includes(l.ful) ? l.ful : (w.includes('now') ? 'now' : w[0])); };
        function fulBtn(l, i) {
            const w = products.find(x => x.id === l.id)?.ful, cur = fulOf(l);
            if (!w || (w.length === 1 && cur === 'now')) return '';
            if (w.length === 1) return `<span class="badge !text-[11px] font-semibold">${FUL[cur]}</span>`;
            return `<select data-ful="${i}" aria-label="${__('طريقة الاستلام')}" class="pos-ful ${cur === 'now' ? '' : 'is-set'}">${w.map(k => `<option value="${k}" ${k === cur ? 'selected' : ''}>${FUL[k]}</option>`).join('')}</select>`;
        }
        let locLine = null;
        function pickLoc(i) {
            const l = cart[i]; if (!l) return;
            locLine = l;
            const qtyTxt = n => (+n).toLocaleString('en-US', {maximumFractionDigits: 3}), need = l.qty * (l.factor || 1);
            $('locName').textContent = l.name + ' · ' + qtyTxt(l.qty) + ' ' + l.unit;
            $('locList').innerHTML = `<p class="text-sm text-slate-500">${__('جارٍ تحميل التوفر…')}</p>`;
            $('locDlg').showModal();
            const row = (id, title, sub, avail, cur) => `<button type="button" data-lid="${id}" data-lname="${esc(title)}" data-lavail="${avail ?? ''}" class="flex w-full items-center justify-between gap-3 rounded-xl border px-3 py-2.5 text-start ${cur ? 'border-slate-900 ring-1 ring-slate-900 dark:border-slate-100 dark:ring-slate-100' : 'border-slate-200 hover:border-slate-400 dark:border-slate-700 dark:hover:border-slate-500'}">
                <span class="min-w-0"><span class="block font-semibold">${esc(title)}</span><span class="block text-xs text-slate-500">${esc(sub)}</span></span>
                ${avail === null ? '' : `<span class="whitespace-nowrap tabular-nums ${avail + 0.0005 < need ? 'text-rose-600' : 'font-semibold'}">${qtyTxt(avail)} ${esc(products.find(x => x.id === l.id)?.unit || '')}</span>`}</button>`;
            fetch(`{{ url('/pos/availability') }}/${l.id}`, {headers: {Accept: 'application/json'}})
                .then(r => r.ok ? r.json() : Promise.reject())
                .then(d => {
                    if (locLine !== l) return;
                    const others = d.locations.filter(x => x.location_id !== REG_LOC && x.available > 0);
                    $('locList').innerHTML = row('', __('من الصندوق'), __('موقع الفاتورة، بلا ورقة فسح'), d.locations.find(x => x.location_id === REG_LOC)?.available ?? 0, !l.loc)
                        + (others.length ? others.map(x => row(x.location_id, x.location, [x.branch, x.type].filter(Boolean).join(' · '), x.available, l.loc?.id === x.location_id)).join('') : `<p class="text-sm text-slate-500">${__('لا يوجد هذا الصنف في مكان آخر.')}</p>`);
                })
                .catch(() => { $('locList').innerHTML = `<p class="text-sm text-rose-600">${online ? __('تعذّر تحميل توفر الفروع.') : __('عرض توفر الفروع يحتاج إلى اتصال.')}</p>`; });
        }
        $('locList').addEventListener('click', e => {
            const b = e.target.closest('[data-lid]'); if (!b || !locLine) return;
            locLine.loc = b.dataset.lid ? {id: +b.dataset.lid, name: b.dataset.lname, avail: b.dataset.lavail === '' ? null : +b.dataset.lavail} : null;
            $('locDlg').close(); render();
        });

        // ملاحظة الفاتورة: زر «إضافة» أو سطر الملاحظة المحفوظة
        function syncNote() {
            const v = $('note').value.trim();
            $('noteShow').classList.toggle('hidden', !v); $('noteShow').classList.toggle('flex', !!v);
            $('noteText').textContent = v;
            if ($('noteAdd')) $('noteAdd').hidden = !!v;
        }
        function editNote() { $('noteInput').value = $('note').value; $('noteDlg').showModal(); $('noteInput').focus(); }
        $('noteAdd')?.addEventListener('click', editNote);
        $('noteText').addEventListener('click', editNote);
        $('noteEditBtn').addEventListener('click', editNote);

        // ===== الإضافة المجانية من الخامات (TAS-3965): ظرف سكر أو ثلج زيادة بلا سعر، على سطر أو على الفاتورة كلها، أو على فاتورة صادرة (بصلاحية) =====
        // السطر يحملها في l.free والفاتورة كلها في freeAll، وتُرسل مع البيع (free) فيخصمها الخادم من المخزون بلا سعر
        const FREE = @json($freeCfg ?? null);
        let freeAll = [], frIssued = {}; // frIssued: ما سُجّل على فاتورة صادرة في هذه الجلسة، للعرض في النافذة
        const FR_COUNTED = ['حبة', 'قطعة', 'ظرف', 'علبة', 'كوب', 'عبوة', 'pc', 'pcs', 'piece', 'unit'];
        const frQty = x => (+x).toLocaleString('en', {maximumFractionDigits: 3});
        const frText = f => FR_COUNTED.includes((f.unit || '').trim().toLowerCase()) ? `${f.name} ×${frQty(f.qty)}` : `${f.name} ${frQty(f.qty)} ${f.unit}`;
        const freeTxt = list => (list || []).map(frText).join(__('، '));
        function freeTag(l, i, plain = false) {
            if (plain) return l.free?.length ? `<span class="block truncate text-[11px] font-semibold leading-4 text-slate-600 dark:text-slate-300">${__('مجانًا:')} ${esc(freeTxt(l.free))}</span>` : ''; // داخل زر السطر في المطعم
            return l.free?.length ? `<button type="button" data-free="${i}" class="mt-0.5 block text-start text-[11px] font-semibold leading-4 text-slate-600 underline-offset-2 hover:underline dark:text-slate-300" title="${__('تعديل الإضافة المجانية')}">${__('مجانًا:')} ${esc(freeTxt(l.free))}</button>` : '';
        }
        const freePayload = () => FREE ? [...cart.flatMap((l, i) => (l.free || []).map(f => ({product_id: f.id, quantity: +f.qty, line: i}))), ...freeAll.map(f => ({product_id: f.id, quantity: +f.qty}))] : undefined;
        function freePaint() {
            if (!$('freeBar')) return;
            $('freeBar').textContent = freeAll.length ? __('مجانًا على الفاتورة:') + ' ' + freeTxt(freeAll) : '';
        }
        const frMerge = (list, f) => { const x = list.find(y => y.id === f.id); x ? x.qty = Math.round((+x.qty + +f.qty) * 1000) / 1000 : list.push({...f}); return list; };
        async function frLoadIssued(sel) {
            if (!FREE.after) return;
            const r = await fetch(`{{ route('pos.invoices') }}?register=${register}&scope=shift`, {headers: {Accept: 'application/json'}}).catch(() => null);
            const d = r?.ok ? await r.json().catch(() => null) : null;
            const rows = (d?.items || []).filter(i => i.free_url).slice(0, 10);
            if (!rows.length || !$('freeDlg').open) return;
            const g = document.createElement('optgroup'); g.label = __('فاتورة صادرة');
            g.innerHTML = rows.map(i => `<option value="i:${i.id}" data-url="${esc(i.free_url)}">${esc(i.number)} · ${esc(i.time)}${i.party ? ' · ' + esc(i.party) : ''} · ${money(i.total)}</option>`).join('');
            $('frFor').append(g);
            if (sel) { $('frFor').value = sel === 'first' ? 'i:' + rows[0].id : sel; frPaintList(); }
        }
        function frTarget() {
            const v = $('frFor').value || '';
            if (v.startsWith('l:')) return {kind: 'line', line: cart[+v.slice(2)]};
            if (v.startsWith('i:')) return {kind: 'issued', id: v.slice(2), url: $('frFor').selectedOptions[0]?.dataset.url};
            return {kind: 'all'};
        }
        function frPaintList() {
            const t = frTarget();
            const list = t.kind === 'line' ? (t.line?.free || []) : t.kind === 'all' ? freeAll : (frIssued[t.id] || []);
            const del = t.kind !== 'issued';
            $('frList').innerHTML = list.length ? list.map((f, k) => `<li class="flex items-center justify-between gap-2 px-3 py-2"><span class="min-w-0">${esc(frText(f))}</span>${del ? `<button type="button" data-frdel="${k}" class="text-rose-600" aria-label="${__('حذف')}" title="${__('حذف')}">✕</button>` : `<span class="badge !text-[11px]">${__('سُجّلت')}</span>`}</li>`).join('')
                : `<li class="px-3 py-3 text-center text-slate-500">${t.kind === 'issued' ? __('أضف خامة فتُسجَّل على الفاتورة الصادرة فورًا.') : __('لم تُضف خامة بعد.')}</li>`;
        }
        async function frAdd(id, qty) {
            const m = FREE.list.find(x => x.id === +id); qty = Math.round(+qty * 1000) / 1000;
            if (!m || !(qty > 0)) return window.toast?.(__('اختر الخامة واكتب كميتها.'), 'warning');
            const f = {id: m.id, name: m.name, unit: m.unit, qty}, t = frTarget();
            if (t.kind === 'issued') {
                const r = await post(t.url, {free: [{product_id: f.id, quantity: f.qty}]}).catch(() => null), d = r ? await r.json().catch(() => ({})) : {};
                if (!r?.ok) return window.toast?.(r ? errText(d) : __('تعذّر الاتصال، حاول مرة أخرى.'), 'error');
                frMerge(frIssued[t.id] ||= [], f); window.toast?.(d.message, 'success');
            } else if (t.kind === 'line' && t.line) {
                frMerge(t.line.free ||= [], f);
            } else {
                frMerge(freeAll, f);
            }
            frPaintList(); render();
        }
        // target: رقم السطر، أو 'all'، وبلا قيمة = السطر الحالي إن وُجد، وإلا آخر فاتورة صادرة
        function freeDlg(target) {
            if (!FREE) return;
            const c = cur(), opts = [];
            if (cart.length) {
                opts.push(`<optgroup label="${__('الفاتورة الحالية')}"><option value="all">${__('الفاتورة كلها')}</option>${cart.map((l, i) => `<option value="l:${i}">${i + 1}. ${esc(l.name)}${l.mods?.length ? ' (' + esc(modsText(l.mods)) + ')' : ''}</option>`).join('')}</optgroup>`);
            }
            $('frFor').innerHTML = opts.join('');
            const sel = target === 'all' ? 'all' : Number.isInteger(target) ? 'l:' + target : c ? 'l:' + cart.indexOf(c) : cart.length ? 'all' : null;
            if (sel) $('frFor').value = sel;
            $('frQuick').innerHTML = FREE.quick.length ? FREE.quick.map(q => `<button type="button" data-frq="${q.id}" data-qty="${q.qty}" class="flex min-h-12 flex-col items-start justify-center rounded-xl border border-slate-200 px-3 py-2 text-start hover:border-slate-900 hover:bg-slate-50 dark:border-slate-700 dark:hover:border-white dark:hover:bg-slate-800"><span class="text-sm font-semibold leading-5">${esc(q.name)}</span><span class="text-xs text-slate-500 tabular-nums">${esc(frText(q).slice(q.name.length).trim())}</span></button>`).join('')
                : `<p class="col-span-2 text-sm text-slate-500">${__('تظهر هنا الخامات الأكثر إضافة في هذا الفرع.')}</p>`;
            $('frProd').innerHTML = FREE.list.map(m => `<option value="${m.id}">${esc(m.name)}</option>`).join('');
            frUnit(); frPaintList();
            $('freeDlg').showModal();
            if (!cart.length && !FREE.after) $('frList').innerHTML = `<li class="px-3 py-3 text-center text-slate-500">${__('أضف صنفًا إلى الفاتورة أولًا.')}</li>`;
            frLoadIssued(sel ? null : 'first');
        }
        function frUnit() { $('frUnit').textContent = FREE.list.find(x => x.id === +$('frProd').value)?.unit || ''; }
        if (FREE) {
            $('frProd').addEventListener('change', frUnit);
            $('frFor').addEventListener('change', frPaintList);
            $('frQuick').addEventListener('click', e => { const b = e.target.closest('[data-frq]'); if (b) frAdd(b.dataset.frq, b.dataset.qty); });
            $('frForm').addEventListener('submit', e => { e.preventDefault(); frAdd($('frProd').value, $('frQty').value); });
            $('frList').addEventListener('click', e => {
                const b = e.target.closest('[data-frdel]'); if (!b) return;
                const t = frTarget(), list = t.kind === 'line' ? t.line?.free : freeAll;
                list?.splice(+b.dataset.frdel, 1); if (t.kind === 'line' && t.line && !t.line.free.length) delete t.line.free;
                frPaintList(); render();
            });
            document.addEventListener('click', e => { const b = e.target.closest('[data-free]'); if (b && cart[+b.dataset.free]) { e.stopPropagation(); freeDlg(+b.dataset.free); } }, true);
        }
        $('noteDel').addEventListener('click', () => { $('note').value = ''; syncNote(); });
        $('noteForm').addEventListener('submit', (e) => { e.preventDefault(); $('note').value = $('noteInput').value.trim(); $('noteDlg').close(); syncNote(); });

        // خصم السطر زر: «+ خصم» يفتح لوحة الخصم (نسبة أو مبلغ)، والخصم المطبّق يفتح قائمة «تعديل / حذف».
        // الصنف بسعر نهائي بلا زر، وسطر الطلب (أونلاين/أمر بيع) خصمه مثبّت يُعرض فقط
        const nodOf = l => !!products.find(p => p.id === l.id)?.nod;
        function discCell(l, i) {
            const d = +l.discount || 0;
            if (l.locked) return d > 0 ? `<span class="block text-center text-xs tabular-nums text-emerald-700 dark:text-emerald-400" title="${__('خصم مثبّت من الطلب')}">−${money(d)}</span>` : '';
            if (nodOf(l)) return `<span class="block text-center text-[11px] text-slate-400" title="${__('سعر نهائي لا يقبل الخصم')}">${__('سعر نهائي')}</span>`;
            if (!DISC.line) return d > 0 ? `<span class="block text-center text-xs tabular-nums text-emerald-700 dark:text-emerald-400">−${money(d)}</span>` : '';
            if (!(d > 0)) return `<button type="button" data-disc="${i}" class="btn btn-ghost w-full whitespace-nowrap !px-2 !py-1 text-xs text-slate-500" aria-label="${__('خصم على السطر')}">${__('+ خصم')}</button>`;
            return `<button type="button" data-dmenu="${i}" aria-haspopup="menu" class="w-full rounded-lg border border-emerald-300 bg-emerald-50 px-2 py-1 text-xs font-semibold tabular-nums text-emerald-700 dark:border-emerald-800 dark:bg-emerald-950/40 dark:text-emerald-300"><span class="whitespace-nowrap">−${money(d)}</span>${l.dtype === 'pct' ? ` <span class="whitespace-nowrap font-normal">(${pctTxt(l.dval)}%)</span>` : ''}</button>`;
        }
        // النسبة تتبع الكمية والسعر، والصنف بسعر نهائي لا يحمل خصمًا
        function discSync() { cart.forEach(l => { if (l.locked) return; if (nodOf(l)) { l.discount = 0; l.dtype = null; return; } if (l.dtype === 'pct') l.discount = r2(l.qty * l.price * Math.min(100, l.dval) / 100); }); }
        function lineDisc(l) {
            if (!DISC.line) return; // خصم السطر مخفي في سياسات البيع (TAS-3702)
            const b = () => l.qty * l.price;
            openPad({title: __('خصم السطر — ') + l.name, seg: true, type: l.dtype || 'amt', value: l.discount ? String(l.dtype === 'pct' ? l.dval : l.discount) : '',
                chips: t => t === 'pct' ? [5, 10, 15, 20, 25, 50].map(v => ({label: v + '%', value: v})) : [],
                chipsHead: t => t === 'pct' ? __('نسب جاهزة') : '',
                hint: t => t === 'pct' ? __('اكتب نسبة الخصم من قيمة السطر — مثلًا 10 تعني 10%') : __('اكتب مبلغ الخصم على هذا السطر بالريال'),
                info: (t, v) => { const d = t === 'pct' ? b() * Math.min(100, Math.max(0, v)) / 100 : Math.min(Math.max(0, v), b());
                    return `<div class="flex items-center justify-between"><span class="text-slate-500">${__('قيمة السطر')}</span><b>${sarHtml(b())}</b></div><div class="flex items-center justify-between text-emerald-700 dark:text-emerald-400"><span class="flex items-center gap-1.5">${__('الخصم')} ${pctBadge(pctOf(d, b()))}</span><b>${sarHtml(d, '−')}</b></div><div class="flex items-center justify-between border-t border-slate-200 pt-1 text-base dark:border-slate-700"><span>${__('بعد الخصم')}</span><b>${sarHtml(b() - d)}</b></div>`
                        + (DISC_LIMIT !== null && (t === 'pct' ? v : pctOf(v, b())) > DISC_LIMIT + 0.005 ? `<div class="text-xs text-amber-700 dark:text-amber-400">${__('أعلى من حدك :x% — يحتاج موافقة المدير').replace(':x', pctTxt(DISC_LIMIT))}</div>` : ''); },
                validate: (t, v) => !(v > 0) ? __('اكتب قيمة الخصم') : t === 'pct' && v > 100 ? __('النسبة لا تتجاوز 100%') : t === 'amt' && v > b() + 0.004 ? __('الخصم أكبر من قيمة السطر') : minErr(l, l.price, t === 'pct' ? r2(b() * v / 100) : v),
                onOk: (t, v) => { const prev = {discount: l.discount, dtype: l.dtype, dval: l.dval}; Object.assign(l, {dtype: t, dval: v, discount: t === 'pct' ? r2(b() * v / 100) : v}); render(); if (needsApproval()) askApproval(cart.indexOf(l), prev); },
                onClear: l.discount ? () => dropDisc(l) : null});
        }
        function dropDisc(l) { Object.assign(l, {discount: 0, dtype: null, dval: null}); render(); }
        // قائمة الخصم المطبّق: عنصر واحد عائم فوق السلة (لا تقصّه حاوية التمرير)
        function discMenu(btn, l) {
            const m = $('discMenu'), r = btn.getBoundingClientRect();
            m.innerHTML = `<button type="button" role="menuitem" data-dm="edit" class="flex w-full items-center gap-2 rounded-lg px-3 py-2 text-start text-sm hover:bg-slate-100 dark:hover:bg-slate-800">${__('تعديل الخصم')}</button><button type="button" role="menuitem" data-dm="del" class="flex w-full items-center gap-2 rounded-lg px-3 py-2 text-start text-sm text-rose-600 hover:bg-rose-50 dark:hover:bg-rose-950/40">${__('حذف الخصم')}</button>`;
            m.hidden = false;
            const w = m.offsetWidth, h = m.offsetHeight;
            m.style.top = Math.min(innerHeight - h - 8, r.bottom + 4) + 'px';
            m.style.left = Math.max(8, Math.min(innerWidth - w - 8, r.left + r.width / 2 - w / 2)) + 'px';
            m.onclick = e => { const a = e.target.closest('[data-dm]')?.dataset.dm; if (!a) return; m.hidden = true; a === 'edit' ? lineDisc(l) : dropDisc(l); };
            m.querySelector('button').focus();
        }
        document.addEventListener('click', e => { const m = $('discMenu'); if (!m.hidden && !m.contains(e.target) && !e.target.closest('[data-dmenu]')) m.hidden = true; });
        document.addEventListener('keydown', e => { if (e.key === 'Escape') $('discMenu').hidden = true; });
        addEventListener('scroll', () => { $('discMenu').hidden = true; }, true);
        function render() {
            rxSync();
            soApply(); discSync(); syncNote(); reprice(); renderApproval(); renderGoal();
            const short = shortages();
            const c = cur();
            const compact = $('cartBox').clientWidth < 768; // عرض الصفّين (@max-3xl): بلا عناوين أعمدة، فالخصم يُكتب في خانته
            $('cart').innerHTML = RST ? cart.map((l, i) => RST.row(l, i, l === c, short[l.id] && !l.loc ? short[l.id] : null)).join('') : cart.map((l, i) => `
                <tr data-row="${i}" class="${l === c ? 'pos-cur' : ''}">
                    <td class="tabular-nums text-xs text-slate-400 @max-3xl:hidden">${i + 1}</td>
                    <td class="min-w-0 break-words @max-3xl:col-span-6 @max-3xl:pb-1.5 @max-md:col-span-5">
                        <div class="font-medium leading-5">${esc(l.name)}</div>
                        ${l.mods ? `<button type="button" data-mod="${i}" class="mt-0.5 block text-start text-xs font-semibold leading-4 text-slate-700 underline-offset-2 hover:underline dark:text-slate-200" title="${__('تعديل الإضافات')}">${l.mods.length ? '+ ' + esc(modsText(l.mods)) + (l.mx ? ` <span class="font-normal tabular-nums text-slate-500">(<bdi dir="ltr">+${money(l.mx)}</bdi>)</span>` : '') : __('+ اختر الإضافات')}</button>` : ''}
                        ${freeTag(l, i)}
                        ${(d => d ? `<div dir="auto" class="mt-0.5 line-clamp-3 max-w-md whitespace-pre-line text-xs leading-4 text-slate-500">${esc(d)}</div>` : '')(l.desc || products.find(p => p.id === l.id)?.desc)}
                        <div class="mt-0.5 flex flex-wrap items-center gap-x-2 gap-y-0.5 text-[11px] leading-4">
                            <span class="hidden tabular-nums text-slate-500 @max-md:inline">${money(l.price)} / ${esc(l.unit)}</span>
                            ${relBtn(l, i)}
                            ${fulBtn(l, i)}
                            ${short[l.id] && !l.loc ? `<span class="font-semibold text-rose-600">${__('المتوفر :x فقط').replace(':x', Math.max(0, short[l.id].stock) + ' ' + esc(short[l.id].unit))}</span>` : ''}
                            ${(pr => pr ? `<span class="font-semibold text-emerald-700 dark:text-emerald-400" title="${esc(pr.summary)}">🏷 ${esc(pr.name)} <span class="whitespace-nowrap tabular-nums">−${money(pr.d)}</span></span>` : '')(promoFor(l))}
                            ${l.warranty ? `<span class="badge !text-[11px]">${__('ضمان :x شهر').replace(':x', l.warranty.months)} · ${l.warranty.by === 'agent' ? __('الوكيل') : __('المحل')}</span>` : ''}
                        </div>
                        ${l.track ? serialCell(l, i) : l.warranty ? `<input value="${esc(l.serial || '')}" data-s="${i}" class="input mt-1 max-w-xs !px-2 !py-1 text-xs" placeholder="${__('الرقم التسلسلي (اختياري)')}" dir="ltr">` : ''}
                    </td>
                    <td>${unitPicker(l, i)}</td>
                    <td class="text-end tabular-nums @max-md:hidden">${priceCell(l, i)}${l.listed && Math.abs(l.base + (l.mx || 0) - l.price) > 0.004 ? `<s class="text-xs text-slate-400">${money(l.base + (l.mx || 0))}</s>` : ''}</td>
                    <td><div class="flex items-stretch overflow-hidden rounded-lg border border-slate-300 dark:border-slate-600">
                        <button type="button" data-step="-1" data-si="${i}" class="px-2 text-lg leading-none text-slate-500 hover:bg-slate-100 disabled:opacity-40 dark:hover:bg-slate-800" aria-label="${__('إنقاص')}" ${l.track ? 'disabled' : ''}>−</button>
                        <input type="number" min="0.001" step="any" value="${l.qty}" ${l.track ? `readonly title="${__('الكمية = عدد القطع')}"` : `data-i="${i}" data-f="qty"${TOUCH ? ' readonly inputmode="none"' : ''}`} aria-label="${__('الكمية')}" class="w-full min-w-0 border-0 bg-transparent px-0 py-1 text-center tabular-nums focus:ring-0 [appearance:textfield] [&::-webkit-inner-spin-button]:appearance-none">
                        <button type="button" data-step="1" data-si="${i}" class="px-2 text-lg leading-none text-slate-500 hover:bg-slate-100 disabled:opacity-40 dark:hover:bg-slate-800" aria-label="${__('زيادة')}" ${l.track ? 'disabled' : ''}>+</button>
                    </div></td>
                    <td>${discCell(l, i)}</td>
                    <td class="text-end font-semibold tabular-nums"><div class="pt-1">${money(line(l, false).total)}</div></td>
                    <td><button type="button" data-del="${i}" class="pt-1 text-rose-600" title="${__('حذف')}" aria-label="${__('حذف')}">✕</button></td>
                </tr>`).join('');
            $('empty').classList.toggle('hidden', cart.length > 0);
            freePaint();
            applyInvDisc(); renderInvDisc();
            belowCheck(); belowPaint();
            const t = totals();
            $('tNet').textContent = money(t.net); $('tVat').textContent = money(t.vat); $('tTotal').textContent = money(t.total);
            // الإجمالي قبل الخصم (قبل الضريبة) والخصم كله: خصم السطر والعروض وخصم الفاتورة
            const base = cart.reduce((sum, l) => { const r = (l.vat ?? products.find(p => p.id === l.id)?.vat ?? VAT) / 100, g = Math.round(l.qty * l.price * 100) / 100; return sum + (INCL && !touristFree(l, r) ? r2(g / (1 + r)) : g); }, 0); // تقريب كل سطر مثل line()، فلا يظهر فرق التقريب خصمًا
            const off = Math.round((base - t.net) * 100) / 100;
            ['tBaseRow', 'tDiscRow'].forEach(id => { $(id).classList.toggle('hidden', !(off >= 0.01)); $(id).classList.toggle('flex', off >= 0.01); });
            $('tBase').textContent = money(base); $('tDiscAll').textContent = '−' + money(off);
            $('tNetLbl').textContent = off >= 0.01 ? (TAX_FREE ? __('الإجمالي بعد الخصم') : __('بعد الخصم (قبل الضريبة)')) : __('قبل الضريبة');
            $('mTotal').textContent = money(t.total); $('mCount').textContent = cart.length;
            if (pays.length === 1 && !pays[0].touched) pays[0].amount = money(t.total);
            applyExchange();
            renderPays();
            renderTabs();
            if ((TOUCH || REST) && tileList.length) renderTiles();
            sideMeta();
            if ($('payDlg').open && !split && money(qDue()) !== $('qDue').textContent) { qRefresh(); qMethod(qm); }
        }
        // سطر العميل وقائمة الأسعار في الملخص (TAS-3001): يظهر فقط حين يُختار عميل أو تُفعَّل قائمة
        function sideMeta() {
            // التجزئة: الحقل نفسه ظاهر فلا سطر للعميل هنا، وقيمة الخصم على زرّه
            const o = $('party').selectedOptions[0], on = REST && !!o?.value && !RST?.contact?.(), pl = !$('plBadge')?.classList.contains('hidden') && !!$('plBadge');
            if ($('sideDiscV')) { const t = $('tDisc').classList.contains('hidden') ? '' : $('tDisc').textContent; $('sideDiscV').textContent = t; $('sideDiscV').classList.toggle('hidden', !t); }
            $('sidePartyName').textContent = on ? o.textContent.split(' · ')[0].trim() : '';
            $('sideParty').classList.toggle('hidden', !on); $('sideParty').classList.toggle('flex', on);
            $('sideMeta').classList.toggle('hidden', !on && !pl); $('sideMeta').classList.toggle('flex', on || pl);
        }
        $('sidePartyX').addEventListener('click', () => { $('party').value = ''; $('party').dispatchEvent(new Event('change', {bubbles: true})); });

        function renderPays() {
            const opt = (list, sel, label) => list.map(x => `<option value="${x.id}" ${+sel === x.id ? 'selected' : ''}>${esc(label(x))}</option>`).join('');
            const names = {cash: __('نقد'), card: __('شبكة'), transfer: __('تحويل'), credit: __('على الحساب'), deposit: __('رصيد العميل'), points: __('نقاط'), cashback: __('كاش باك'), lfeen_points: __('نقاط لفين'), gift_card: __('بطاقة'), online: __('مدفوع في المتجر'), link: __('رابط دفع')};
            const owe = Math.round((totals().total - pays.reduce((s, p) => s + (+p.amount || 0), 0)) * 100) / 100; // المتبقي قبل الرسم: زر «الباقي» يكمّل عليه
            $('pays').innerHTML = pays.map((p, i) => `
                <div class="flex flex-wrap items-center gap-2 rounded-xl border border-slate-200 p-2 dark:border-slate-700">
                    <span class="flex min-w-12 items-center gap-1.5 whitespace-nowrap text-sm font-semibold">${['deposit', 'points', 'cashback', 'lfeen_points', 'gift_card', 'online'].includes(p.method) ? '' : ico(kOf(p), 'size-4 text-slate-500')}${esc(p.method === 'gift_card' && p.label ? p.label : p.k && QMx(p.k).k === p.k ? QMx(p.k).n : names[p.method])}</span>${p.method === 'deposit' ? `<span class="text-xs text-slate-500">${__('المتاح')} ${money(depositOf())}</span>` : ''}${p.method === 'points' ? `<span class="text-xs text-slate-500">${__('الحد')} ${money(pointsMax())}</span>` : ''}${p.method === 'cashback' ? `<span class="text-xs text-slate-500">${__('الحد')} ${money(cashbackMax())}</span>` : ''}${p.method === 'gift_card' ? `<span class="text-xs text-slate-500" dir="ltr">${esc(p.masked)} · ${__('الرصيد')} ${money(p.balance)}</span>` : ''}
                    <input type="number" min="0" step="0.01" value="${p.amount}" data-p="${i}" data-f="amount" class="input w-28 !py-1 tabular-nums" ${p.method === 'online' ? 'readonly' : ''}>
                    ${p.method === 'card' && terminals.length > 1 ? `<select data-p="${i}" data-f="payment_terminal_id" class="input w-48 !py-1">${opt(terminals, p.payment_terminal_id, t => t.name + ' · ' + t.terminal_id + (t.integration === 'integrated' ? __(' (مربوط)') : ''))}</select>` : ''}
                    ${p.method === 'transfer' ? (() => { const accs = (p.k && QMx(p.k).accs) || accounts.filter(a => PAY_POL.bnpl || a.type !== 'bnpl'); return accs.length > 1 ? `<select data-p="${i}" data-f="financial_account_id" class="input w-48 !py-1">${opt(accs, p.financial_account_id, a => a.name)}</select>` : `<span class="text-xs text-slate-500">${esc(accs[0]?.name || '')}</span>`; })() : ''}
                    ${p.method === 'credit' ? `<label class="flex items-center gap-1.5 text-xs text-slate-500">${__('يستحق في')}<input type="date" data-p="${i}" data-f="due_date" value="${esc(p.due_date || dueDefault())}" min="${todayIso()}" class="input w-36 !py-1 tabular-nums" dir="ltr" data-due></label>` : ''}
                    ${['cash', 'card', 'transfer'].includes(p.method) ? reqHtml(reqOf(p), p, i, true) : ''}
                    ${owe > 0.004 && !["deposit", "points", "gift_card"].includes(p.method) ? `<button type="button" data-pfill="${i}" class="rounded-md border border-dashed border-slate-300 px-2 py-0.5 text-xs text-slate-600 hover:border-slate-500 dark:border-slate-600 dark:text-slate-300" title="${__('إضافة المتبقي لهذه الدفعة')}">${__('+ الباقي')} <span class="tabular-nums">${money(owe)}</span></button>` : ''}
                    ${p.method === 'online' ? '' : `<button type="button" data-pdel="${i}" class="ms-auto text-rose-600" aria-label="${__('حذف الدفعة')}">✕</button>`}
                </div>`).join('');
            payTotals();
            syncPoints();
            cast();
        }
        function payTotals() {
            const names = {cash: __('نقد'), card: __('شبكة'), transfer: __('تحويل'), credit: __('على الحساب'), deposit: __('رصيد العميل'), points: __('نقاط'), cashback: __('كاش باك'), lfeen_points: __('نقاط لفين'), gift_card: __('بطاقة'), online: __('مدفوع في المتجر'), link: __('رابط دفع')};
            const t = totals().total, paid = pays.reduce((s, p) => s + (+p.amount || 0), 0);
            $('tPaid').textContent = money(paid);
            // الجانب: ملخص الدفعات لو فيها أكثر من طريقة أو دفعة مسبقة
            const showSum = pays.length > 1 || pays.some(p => p.method !== 'cash');
            $('paySum').classList.toggle('hidden', !showSum); $('paySum').classList.toggle('flex', showSum);
            $('paySum').innerHTML = showSum ? pays.filter(p => +p.amount > 0).map(p => `<span class="badge gap-1 border border-slate-200 dark:border-slate-700">${names[p.method]} <b class="tabular-nums">${money(p.amount)}</b></span>`).join('') : '';
            const rest = t - paid;
            $('lRest').textContent = rest < 0 ? __('الباقي للعميل') : __('المتبقي');
            $('tRest').textContent = money(Math.abs(rest));
            $('tRest').className = 'tabular-nums ' + (rest < -0.004 ? 'text-emerald-600' : rest > 0.004 ? 'text-rose-600' : '');
        }

        // شاشة العميل: نافذة ثانية على نفس الجهاز (BroadcastChannel)، وشاشات مربوطة على أجهزة أخرى عبر الخادم
        const screen2 = 'BroadcastChannel' in window ? new BroadcastChannel('pos-display-' + register) : null;
        let REMOTE = @json((bool) $remoteScreens), pushT = null, pushMsg = null;
        function send(m) {
            screen2?.postMessage(m);
            if (!REMOTE) return;
            pushMsg = m; clearTimeout(pushT);
            pushT = setTimeout(async () => {
                try {
                    const r = await post(`{{ route('pos.screens.push') }}`, {register, state: pushMsg}, 8000);
                    const d = r.ok ? await r.json() : null;
                    if (d && !d.screens) { REMOTE = false; $('scrBadge').classList.add('hidden'); }
                    if (d && 'screen_card' in d) screenCardSync(d.screen_card);
                } catch {}
            }, m.type === 'done' ? 0 : 250);
        }
        function cast() {
            if (!screen2 && !REMOTE) return;
            const t = totals(), opt = $('party').selectedOptions[0], methods = castPays(), paid = methods.reduce((s, p) => s + p.amount, 0);
            const byPts = pays.filter(p => p.method === 'points').reduce((s, p) => s + (+p.amount || 0), 0);
            send({type: 'cart', party: opt?.value ? opt.textContent.split(' · ')[0] : '', goal: goalText(), net: t.net, vat: t.vat, total: t.total, paid, rest: t.total - paid,
                paying: $('payDlg').open, methods,
                save: cart.reduce((s, l) => s + (l.discount || 0) + (l.idisc || 0) + (promoFor(l)?.d || 0) + (l.listed ? Math.max(0, (l.base + (l.mx || 0) - l.price) * l.qty) : 0), 0),
                points: LOY && opt?.value ? {balance: pointsOf(), earn: loyEarn(t.total - byPts)} : null,
                lines: cart.map(l => { const pr = promoFor(l); return {name: l.name + (l.mods?.length ? ' (' + modsText(l.mods) + ')' : ''), unit: l.unit, qty: l.qty, price: l.price, total: line(l).total, promo: pr?.name || null, save: (pr?.d || 0) + (+l.discount || 0)}; })});
        }
        screen2?.addEventListener('message', e => { if (e.data?.type === 'hello') cast(); });
        // ما يظهر للعميل من الدفع: الدفعات المسجلة فعلًا فقط (الافتراضي «نقد بكامل المبلغ» لا يُعد مدفوعًا)،
        // ومع نافذة الدفع الطريقة المختارة، والنقد بالمبلغ الذي استلمه الكاشير بعد كتابته
        function payName(p) {
            const names = {cash: __('نقد'), card: __('شبكة'), transfer: __('تحويل'), credit: __('على الحساب'), deposit: __('رصيد العميل'), points: __('نقاط'), cashback: __('كاش باك'), lfeen_points: __('نقاط لفين'), gift_card: __('بطاقة هدية'), online: __('مدفوع في المتجر'), link: __('رابط دفع')};
            return p.method === 'transfer' ? (accounts.find(a => a.id === +p.financial_account_id)?.name || names.transfer) : (p.method === 'gift_card' && p.label ? p.label : names[p.method]);
        }
        function castPays() {
            const dlg = $('payDlg').open;
            const list = (dlg && split ? pays : pays.filter(p => isPre(p) || p.touched)).filter(p => +p.amount > 0).map(p => ({name: payName(p), amount: +p.amount}));
            if (dlg && !split && qDue() > 0) {
                const x = QMx(qm);
                list.push({name: x.n, amount: x.m === 'cash' && qTouched ? num($('qTender').value || 0) : 0, current: true});
            }
            return list;
        }
        // العميل سجّل نفسه من رمز شاشة العميل: يُضاف إلى القائمة ويُختار في الفاتورة الحالية إن لم يكن فيها عميل
        // هدف الشراء للعميل المختار: التقدّم الحالي + أثر هذه الفاتورة (ويُرسل لشاشة العميل)
        var goal = null, goalFor = null, freeItems = []; // var: تُقرأ من render/cast قبل الوصول لهذا السطر
        async function loadGoal() {
            const id = $('party').value;
            if (!$('goalInfo') || id === goalFor) return renderGoal();
            goalFor = id; goal = null; freeItems = []; renderGoal();
            if (!id) return;
            try { const r = await fetch(`{{ route('pos.goal') }}?party=${id}`, {headers: {Accept: 'application/json'}, credentials: 'same-origin'}); if (r.ok && goalFor === id) { const d = await r.json(); goal = d.goal; freeItems = d.free_items || []; renderGoal(); } } catch {}
        }
        // مكافأة «صنف مجاني» معلّقة للعميل (TAS-3407): سطر بسعر صفر يحمل رقم المكافأة، والخادم يتحقق منها ويعلّمها مستبدلة
        function addFreeItem(rid) {
            const r = freeItems.find(x => x.id === rid), p = r && products.find(x => x.id === r.product_id);
            if (!r) return;
            if (!p) return flash(__('صنف المكافأة غير متاح في هذا الصندوق.'));
            if (cart.some(l => l.gr === rid)) return flash(__('المكافأة في السلة بالفعل.'));
            cart.push(curLine = {id: p.id, name: '🎁 ' + p.name, unit_id: null, unit: p.unit, factor: 1, price: 0, base: 0, fixed: true, qty: r.quantity, discount: 0, vat: p.vat, warranty: p.warranty, serial: '', mods: null, mx: 0, gr: rid});
            render();
        }
        window.addFreeItem = addFreeItem; // يُستدعى من زر الشريحة
        // أثر الفاتورة الحالية على الهدف: مبلغها، أو ختم واحد للزيارة، أو قطع الأصناف المشمولة
        function goalAdd() {
            if (!goal) return 0;
            const t = totals().total;
            // زيارة واحدة يوميًا (TAS-3407): لا ختم إن حُسبت زيارة اليوم، والحد بمجموع اليوم يضيف مشتريات اليوم السابقة
            if (goal.metric === 'visits' && goal.today) return !cart.length || goal.today.counted ? 0 : ((goal.min_basis === 'day' ? goal.today.net + t : t) + 0.004 >= (goal.min || 0.01) ? 1 : 0);
            if (goal.metric === 'visits') return cart.length && t + 0.004 >= (goal.min || 0) ? 1 : 0;
            if (goal.metric === 'items') return cart.reduce((s, l) => { const p = products.find(x => x.id === l.id);
                return s + ((goal.scope === 'all' || (goal.scope === 'categories' ? inCats(p, goal.ids) : goal.ids.includes(l.id))) ? l.qty * (l.factor || 1) : 0); }, 0);
            return t;
        }
        const goalNum = v => goal.metric === 'spend' ? money(v) : String(Math.round(v * 1000) / 1000);
        function goalText() {
            if (!goal) return null;
            const left = goal.remaining - goalAdd();
            if (goal.metric !== 'spend') return left <= 0.0005 ? __('🎉 هذه الفاتورة تُكمل بطاقة الأختام — المكافأة: :r').replace(':r', goal.reward)
                : __('باقي :x :u للحصول على :r').replace(':x', goalNum(left)).replace(':u', goal.unit).replace(':r', goal.reward);
            return left <= 0.004 ? __('🎉 هذه الفاتورة تُكمل هدف الشراء — المكافأة: :r').replace(':r', goal.reward)
                : __('باقي :x ر.س للحصول على :r').replace(':x', money(left)).replace(':r', goal.reward);
        }
        function renderGoal() {
            const box = $('goalInfo'); if (!box) return;
            box.classList.toggle('hidden', !goal && !freeItems.length);
            const free = freeItems.length ? `<div class="${goal ? 'mt-2 border-t border-slate-200 pt-2 dark:border-slate-700' : ''} flex flex-wrap items-center gap-1.5"><span class="font-semibold">🎁 ${__('مكافآت العميل')}</span>${freeItems.map(r => `<button type="button" onclick="addFreeItem(${r.id})" class="btn btn-ghost !px-2.5 !py-1 text-xs ${cart.some(l => l.gr === r.id) ? 'opacity-50' : ''}">+ ${esc(r.label)}</button>`).join('')}</div>` : '';
            if (!goal) { box.innerHTML = free; return; }
            const pct = Math.min(100, Math.floor((goal.into + goalAdd()) / goal.goal * 100)), stamp = goal.metric !== 'spend';
            box.innerHTML = `<div class="mb-1 flex items-center justify-between gap-2"><span class="font-semibold">${stamp ? '🎟 ' + esc(goal.name || __('بطاقة الأختام')) : '🎯 ' + __('هدف الشراء')} <span class="font-normal text-slate-500">(${esc(goal.period_label)})</span></span><span class="tabular-nums text-slate-500">${goalNum(goal.into)} / ${goalNum(goal.goal)}${stamp ? ' ' + esc(goal.unit) : ''}</span></div>
                <div class="h-1.5 overflow-hidden rounded-full bg-slate-100 dark:bg-slate-800"><div class="h-full rounded-full bg-brand-600" style="width:${pct}%"></div></div>
                <div class="mt-1 text-slate-600 dark:text-slate-300">${esc(goalText())}</div>` + free;
        }

        let joinTimer = null;
        const joinNote = (msg) => { const n = $('joinNote'); n.textContent = msg; n.classList.remove('hidden'); clearTimeout(joinTimer); joinTimer = setTimeout(() => n.classList.add('hidden'), 10000); };
        async function pollSignups() {
            if (document.hidden || !OPEN) return;
            try {
                const r = await fetch(`{{ route('pos.signups') }}?register=${register}`, {headers: {Accept: 'application/json'}, credentials: 'same-origin'});
                if (!r.ok) return;
                const {signups} = await r.json();
                signups.forEach(s => {
                    const sel = $('party');
                    let o = [...sel.options].find(x => x.value === String(s.id));
                    if (!o) { o = new Option(s.phone ? `${s.name} · ${s.phone}` : s.name, s.id); Object.assign(o.dataset, {vat: s.vat || '', deposit: s.deposit, points: s.points, pl: s.pl || ''}); sel.add(o); }
                    if (!sel.value) {
                        sel.value = String(s.id); sel.dispatchEvent(new Event('change', {bubbles: true}));
                        joinNote((s.is_new ? __('✓ سجّل :name من شاشة العميل وأُضيف إلى الفاتورة.') : __('✓ :name (عميل مسجل) اختار نفسه من شاشة العميل وأُضيف إلى الفاتورة.')).replace(':name', s.name));
                    } else joinNote(__('سجّل :name من شاشة العميل — الفاتورة الحالية لها عميل، فاختره من قائمة العملاء إن أردت.').replace(':name', s.name));
                });
            } catch {}
        }
        setInterval(pollSignups, 6000);
        const display = () => window.open(`{{ route('pos.display') }}?register=${register}`, 'pos-display-' + register, 'popup,width=1280,height=800');

        // ربط جهاز آخر: رمز QR ← الجهاز يعرض رقمًا ← الكاشير يختاره من ثلاثة أرقام (pos.screens.*)
        const scrUrl = (name, key) => name.replace('__K__', key);
        const SCR = {create: `{{ route('pos.screens.create') }}`, list: `{{ route('pos.screens') }}?register=${register}`,
            show: `{{ route('pos.screens.show', '__K__') }}`, confirm: `{{ route('pos.screens.confirm', '__K__') }}`, destroy: `{{ route('pos.screens.destroy', '__K__') }}`, claim: `{{ route('pos.screens.claim') }}`};
        let scrKey = null, scrPoll = null;
        const scrStep = id => ['scrHome', 'scrQr', 'scrPick'].forEach(x => $(x).classList.toggle('hidden', x !== id));
        const scrTime = iso => iso ? new Intl.DateTimeFormat('en-GB', {timeZone: TZ, dateStyle: 'short', timeStyle: 'short'}).format(new Date(iso)) : '—';
        function scrRender(list) {
            REMOTE = list.length > 0; $('scrBadge').classList.toggle('hidden', !REMOTE);
            $('scrList').innerHTML = list.length ? list.map(x => `<div class="flex items-center justify-between gap-3 px-3 py-2">
                <div><div class="font-semibold">${esc(x.device)}</div><div class="text-xs text-slate-500">${__('آخر ظهور')} <span dir="ltr">${scrTime(x.last_seen_at)}</span></div></div>
                <button type="button" class="btn btn-ghost !px-3 !py-1 text-xs" data-scr-del="${esc(x.key)}">${__('إلغاء الربط')}</button></div>`).join('')
                : `<div class="px-3 py-4 text-center text-slate-500">${__('لا توجد شاشات مربوطة')}</div>`;
        }
        const scrStop = () => { clearTimeout(scrPoll); scrPoll = null; };
        const scrCancel = () => { scrStop(); if (scrKey) fetch(scrUrl(SCR.destroy, scrKey), {method: 'DELETE', headers: {Accept: 'application/json', 'X-CSRF-TOKEN': csrf}}).catch(() => {}); scrKey = null; scrStep('scrHome'); };
        async function screens() {
            scrStop(); scrKey = null; scrStep('scrHome'); $('scrDlg').showModal();
            try { const r = await fetch(SCR.list, {headers: {Accept: 'application/json'}}); if (r.ok) scrRender((await r.json()).screens); } catch {}
        }
        async function scrLink() {
            try {
                const r = await post(SCR.create, {register});
                if (!r.ok) return flash(__('تعذّر إنشاء رمز الربط'), 'error');
                const d = await r.json();
                scrKey = d.key; $('scrQrImg').src = d.qr; $('scrCode').textContent = d.code || ''; scrStep('scrQr'); scrRender(d.screens);
                const until = Date.now() + d.expires_in * 1000;
                const tick = async () => {
                    if (!$('scrDlg').open || !scrKey) return;
                    if (Date.now() > until) { scrKey = null; scrStep('scrHome'); return flash(__('انتهت صلاحية رمز الربط. أنشئ رمزًا جديدًا.'), 'warning'); }
                    try {
                        const s = await (await fetch(scrUrl(SCR.show, scrKey), {headers: {Accept: 'application/json'}, cache: 'no-store'})).json();
                        if (s.status === 'scanned') {
                            $('scrChoices').innerHTML = s.choices.map(n => `<button type="button" class="rounded-2xl border border-slate-300 py-5 text-4xl font-black tabular-nums hover:bg-slate-100 dark:border-slate-600 dark:hover:bg-slate-800" data-scr-code="${n}">${n}</button>`).join('');
                            return scrStep('scrPick');
                        }
                        if (s.status !== 'pending') { scrKey = null; scrStep('scrHome'); return flash(__('انتهت صلاحية رمز الربط. أنشئ رمزًا جديدًا.'), 'warning'); }
                    } catch {}
                    scrPoll = setTimeout(tick, 1500);
                };
                scrPoll = setTimeout(tick, 1500);
            } catch { flash(__('تعذّر إنشاء رمز الربط'), 'error'); }
        }
        async function scrPick(code) {
            const key = scrKey; scrKey = null;
            try {
                const r = await post(scrUrl(SCR.confirm, key), {code});
                const d = await r.json();
                scrStep('scrHome');
                if (!r.ok) return flash(d.errors?.code?.[0] || d.message || __('تعذّر الربط'), 'error');
                scrRender(d.screens); flash(d.message, 'success');
                cast(); // الشاشة الجديدة تبدأ بالسلة الحالية
            } catch { scrStep('scrHome'); flash(__('تعذّر الربط'), 'error'); }
        }
        $('scrLocal').addEventListener('click', () => { $('scrDlg').close(); display(); });
        $('scrLink').addEventListener('click', scrLink);
        // الكاشير يكتب الكود الظاهر على شاشة العميل من الرابط الموحد (TAS-3406)
        $('scrClaim').addEventListener('submit', async e => {
            e.preventDefault();
            const input = $('scrClaimCode'), btn = e.submitter;
            if (btn) btn.disabled = true;
            try {
                const r = await post(SCR.claim, {register, code: input.value});
                const d = await r.json();
                if (!r.ok) return flash(d.errors?.code?.[0] || d.message || __('تعذّر الربط'), 'error');
                input.value = ''; scrRender(d.screens); flash(d.message, 'success');
                cast();
            } catch { flash(__('تعذّر الربط'), 'error'); } finally { if (btn) btn.disabled = false; }
        });
        $('scrDlg').addEventListener('click', async e => {
            const b = e.target.closest('[data-scr-back],[data-scr-code],[data-scr-del]');
            if (!b) return;
            if (b.dataset.scrCode) return scrPick(+b.dataset.scrCode);
            if (b.hasAttribute('data-scr-back')) return scrCancel();
            const r = await fetch(scrUrl(SCR.destroy, b.dataset.scrDel), {method: 'DELETE', headers: {Accept: 'application/json', 'X-CSRF-TOKEN': csrf}});
            if (r.ok) { scrRender((await r.json()).screens); flash(__('أُلغي ربط الشاشة'), 'success'); }
        });
        $('scrDlg').addEventListener('close', () => { if (scrKey) scrCancel(); scrStop(); });

        // رصيد عربون العميل المختار
        const depositOf = () => +($('party').selectedOptions[0]?.dataset.deposit || 0);
        // تاريخ استحقاق البيع على الحساب (TAS-2950): مدة السداد في ملف العميل، وإلا المدة الافتراضية في الإعداد، وإلا يوم الفاتورة
        const todayIso = (days = 0) => { const d = new Date(Date.now() + days * 864e5); return new Intl.DateTimeFormat('en-CA', {timeZone: TZ}).format(d); };
        const dueDefault = () => todayIso(+($('party').selectedOptions[0]?.dataset.terms || 0) || +(PAY_POL.credit_days || 0));
        // نقاط الولاء: الحد = الأقل من قيمة الرصيد ونسبة الفاتورة، وبشرط أقل رصيد للاستبدال
        const pointsOf = () => +($('party').selectedOptions[0]?.dataset.points || 0);
        function pointsMax() {
            if (!LOY || pointsOf() < Math.max(1, LOY.min_redeem)) return 0;
            return floor2(Math.min(pointsOf() * LOY.point_value, totals().total * LOY.max_redeem_pct / 100));
        }
        // الكاش باك: الحد = الأقل من الرصيد ونسبة الفاتورة
        const cashbackOf = () => +($('party').selectedOptions[0]?.dataset.cashback || 0);
        function cashbackMax() {
            if (!CB) return 0;
            return floor2(Math.min(cashbackOf(), totals().total * CB.max_redeem_pct / 100));
        }
        // نقاط لفين: الحد = الأقل من قيمة الرصيد ونسبة الفاتورة، ولا شيء تحت الحد الأدنى
        const lfeenOf = () => +($('party').selectedOptions[0]?.dataset.lfeen || 0);
        function lfeenMax() {
            if (!LP || lfeenOf() < Math.max(1, LP.min_redeem)) return 0;
            return floor2(Math.min(lfeenOf() * LP.point_value, totals().total * LP.max_redeem_pct / 100));
        }
        function syncLfeen() {
            if (!LP) return;
            $('lpBtn').classList.toggle('hidden', lfeenMax() <= 0);
            if (lfeenMax() <= 0 && pays.some(p => p.method === 'lfeen_points')) { pays = pays.filter(p => p.method !== 'lfeen_points'); renderPays(); }
        }
        function syncCashback() {
            syncLfeen();
            if (!CB) return;
            $('cbBtn').classList.toggle('hidden', cashbackMax() <= 0);
            if (cashbackMax() <= 0 && pays.some(p => p.method === 'cashback')) { pays = pays.filter(p => p.method !== 'cashback'); renderPays(); }
        }
        // نقاط الفاتورة بحساب Loyalty::forInvoice (TAS-3374): نقاط الصنف ثم التصنيف ثم العامة موزونة بالأسطر، × مضاعف المستوى × أعلى فترة مضاعفة سارية
        // نقاط التصنيف: الأساسي ثم الإضافية (TAS-3751)
        function loyCat(p) { if (!p) return undefined; for (const c of [p.category_id, ...(p.cpaths || []).map(cp => cp[cp.length - 1]?.[0])]) if (c && LOY.categories?.[c] != null) return LOY.categories[c]; }
        function loyEarn(base) {
            if (!LOY) return 0;
            const ls = cart.map(l => [l, line(l).total]), gross = ls.reduce((s, [, v]) => s + v, 0);
            const rate = gross > 0 ? ls.reduce((s, [l, v]) => s + v * (LOY.products[l.id] ?? loyCat(products.find(p => p.id === l.id)) ?? LOY.earn_rate), 0) / gross : LOY.earn_rate;
            const d = new Date(), day = `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;
            const boost = Math.max(1, ...(LOY.boosts || []).filter(b => b.from <= day && day <= b.to && (!b.days.length || b.days.includes(d.getDay()))).map(b => b.multiplier));
            return Math.floor(Math.round(Math.max(0, base) * rate * (+($('party').selectedOptions[0]?.dataset.tierMult || 1)) * boost * 1e4) / 1e4);
        }
        function syncPoints() {
            syncCashback();
            if (!LOY) return;
            const box = $('loyInfo'), pts = pointsOf(), byPts = pays.filter(p => p.method === 'points').reduce((s, p) => s + (+p.amount || 0), 0);
            const po = $('party').selectedOptions[0], earn = loyEarn(totals().total - byPts);
            box.classList.toggle('hidden', !$('party').value); box.classList.toggle('flex', !!$('party').value);
            box.innerHTML = (po?.dataset.tier ? `<span class="badge whitespace-nowrap">★ ${esc(po.dataset.tier)}</span>` : '') + `<span class="whitespace-nowrap">${__('رصيد النقاط')} <b class="tabular-nums">${pts.toLocaleString('en')}</b> <span class="text-slate-500">(${money(pts * LOY.point_value)})</span></span><span class="whitespace-nowrap text-slate-500">${__('يكسب')} <b class="tabular-nums text-slate-900 dark:text-white">${earn.toLocaleString('en')}</b> ${__('نقطة')}</span>`;
            $('ptsBtn').classList.toggle('hidden', pointsMax() <= 0);
            if (!$('party').value && pays.some(p => p.method === 'points')) { pays = pays.filter(p => p.method !== 'points'); renderPays(); }
        }
        function syncDeposit() {
            syncPoints();
            $('depBtn').classList.toggle('hidden', depositOf() <= 0);
            if (depositOf() <= 0 && pays.some(p => p.method === 'deposit')) { pays = pays.filter(p => p.method !== 'deposit'); renderPays(); }
        }

        function addPay(method) {
            const t = totals().total, paid = pays.reduce((s, p) => s + (+p.amount || 0), 0);
            if (method === 'deposit' || method === 'points' || method === 'cashback' || method === 'lfeen_points') {
                if (pays.some(p => p.method === method)) return;
                // العربون/النقاط أولًا: يحل محل الدفعة التلقائية الوحيدة لو ما انلمست
                const amount = Math.min(method === 'points' ? pointsMax() : method === 'cashback' ? cashbackMax() : method === 'lfeen_points' ? lfeenMax() : depositOf(), $('payDlg').open ? qDue() : t);
                if (pays.length === 1 && !pays[0].touched) pays[0].amount = money(Math.max(0, t - amount));
                pays.forEach(p => p.touched = true);
                pays.unshift({method, amount: money(amount), touched: true});
                renderPays(); if ($('payDlg').open && !split) qRefresh();
                return;
            }
            pays.forEach(p => p.touched = true);
            pays.push({method, amount: money(Math.max(0, t - paid)), payment_terminal_id: terminals[0]?.id, financial_account_id: accounts[0]?.id, touched: pays.length > 0});
            renderPays();
        }

        // بطاقة هدية: فحص الرصيد من السيرفر ثم تُضاف أول الدفعات بالأقل من رصيدها والمتبقي
        let giftCard = null;
        function giftDialog() {
            if (!cart.length) return;
            giftCard = null; $('giftForm').reset(); ['gPinBox', 'gInfo', 'gErr'].forEach(id => $(id).classList.add('hidden'));
            // بطاقة الرصيد المدفوع مسبقًا للعميل المختار (TAS-3372)
            const pp = $('party').selectedOptions[0]?.dataset.prepaid;
            if (pp && !pays.some(p => p.method === 'gift_card' && p.gift_card === pp)) $('gCode').value = pp;
            $('gBtn').textContent = __('تحقق وأضف'); $('giftDlg').showModal(); $('gCode').focus();
        }
        $('giftForm')?.addEventListener('submit', async e => {
            e.preventDefault();
            const code = $('gCode').value.replace(/[^0-9A-Za-z]/g, ''), pin = $('gPin').value.trim();
            $('gErr').classList.add('hidden');
            if (pays.some(p => p.method === 'gift_card' && p.gift_card === code)) { $('gErr').textContent = __('البطاقة مضافة في الدفعات.'); return $('gErr').classList.remove('hidden'); }
            try {
                const res = await fetch(`{{ route('gift-cards.lookup') }}?code=${encodeURIComponent(code)}&pin=${encodeURIComponent(pin)}`, {headers: {'Accept': 'application/json'}});
                const data = await res.json();
                if (!res.ok) {
                    if (res.status === 422 && /الرمز السري|\bPIN\b/i.test(JSON.stringify(data.errors || {})) && $('gPinBox').classList.contains('hidden')) { $('gPinBox').classList.remove('hidden'); $('gPin').focus(); return; }
                    throw new Error(data.errors ? Object.values(data.errors).flat().join(' ') : (data.message || __('تعذّر فحص البطاقة')));
                }
                $('gInfo').innerHTML = `<div class="flex justify-between"><span>${esc(data.type_label)} <span dir="ltr">${esc(data.masked)}</span></span><b class="tabular-nums">${money(data.balance)}</b></div><div class="text-xs text-slate-500">${esc(data.holder || '')} ${data.expires_on ? __('· صالحة حتى ') + data.expires_on : ''}</div>`;
                $('gInfo').classList.remove('hidden');
                if (data.problem) throw new Error(data.problem);
                // البطاقة قبل النقد: تأخذ الأقل من رصيدها والباقي بعد الدفعات غير النقدية، والنقد ينقص بقدرها
                const t = totals().total, nonCash = pays.filter(p => p.method !== 'cash').reduce((s, p) => s + (+p.amount || 0), 0);
                const amount = floor2(Math.min(data.balance, $('payDlg').open ? qDue() : Math.max(0, t - nonCash)));
                if (amount <= 0) throw new Error(__('المبلغ مغطى بالكامل بطرق أخرى — لا حاجة إلى بطاقة.'));
                let over = pays.reduce((s, p) => s + (+p.amount || 0), 0) + amount - t;
                pays.filter(p => p.method === 'cash' && !p.fixed).forEach(p => { const take = Math.min(over, +p.amount || 0); if (take > 0) { p.amount = money((+p.amount || 0) - take); over -= take; } });
                pays = pays.filter(p => p.method !== 'cash' || +p.amount > 0);
                pays.forEach(p => p.touched = true);
                pays.unshift({method: 'gift_card', amount: money(amount), gift_card: data.code, gift_card_pin: pin || null, masked: data.masked, balance: data.balance, label: data.type_label, touched: true});
                renderPays(); $('giftDlg').close();
                if ($('payDlg').open && !split) qRefresh();
            } catch (err) { $('gErr').textContent = err.message; $('gErr').classList.remove('hidden'); }
        });


        // ===== المرتجع والاستبدال السريع =====
        let rInv = null, rM = 'exchange', exCredit = null;
        // استرداد نير باي المقبول على البطاقة (BUG-5211): يبقى للمرتجع فلا يُسترد مرتين إن رُفض الإصدار لسبب آخر
        let rTap = null;
        const rTapLeft = () => (rInv?.tap || []).reduce((s, t) => s + t.left, 0);
        const RM = [{k: 'exchange', n: __('استبدال')}, {k: 'cash', n: __('نقد')}, {k: 'card', n: __('شبكة')}, {k: 'transfer', n: __('تحويل')}, {k: 'credit', n: __('على الحساب')}, {k: 'gift_card', n: __('قسيمة رصيد')}];
        const qty3 = n => String(Math.round(n * 1000) / 1000);
        function returns(number = null) {
            if (!$('retDlg')) return;
            rInv = null; $('rFind').reset(); ['rErr', 'rForm', 'rDone'].forEach(id => $(id).classList.add('hidden')); $('rFind').classList.remove('hidden'); $('rHint').classList.remove('hidden');
            $('retDlg').showModal(); $('rQ').focus();
            if (typeof number === 'string' && number) { $('rQ').value = number; $('rFind').requestSubmit(); } // من نافذة الفواتير
        }

        // ===== الفواتير وإعادة الطباعة (TAS-2892) =====
        let ivScope = 'shift', ivPage = 1, ivT = null, ivRows = [];
        const ivUrl = (extra = {}) => `{{ route('pos.invoices') }}?` + new URLSearchParams({register, scope: ivScope, q: $('ivQ').value.trim(), page: ivPage, ...extra});
        const ivFetch = async url => { const r = await fetch(url, {headers: {Accept: 'application/json'}}); if (!r.ok) throw new Error(__('تعذّر تحميل الفواتير')); return r.json(); };
        const ivBtn = 'rounded-lg border border-slate-200 px-2.5 py-1 text-xs font-semibold hover:border-slate-400 dark:border-slate-700 dark:hover:border-slate-500';
        function ivRow(v) {
            const i = ivRows.push(v) - 1;
            return `<div class="flex flex-wrap items-center gap-x-3 gap-y-2 px-3 py-2.5">
                <div class="min-w-0 flex-1 basis-40"><div class="flex items-center gap-2"><b dir="ltr" class="tabular-nums">${esc(v.number)}</b>${v.kind === 'credit_note' ? `<span class="badge">${__('إشعار دائن')}</span>` : ''}${v.reprints ? `<span class="text-[11px] text-slate-500">${__('طُبعت نسخة')} ×${v.reprints}</span>` : ''}</div>
                    <div class="truncate text-xs text-slate-500">${v.today ? '' : esc(v.date) + ' · '}<span class="tabular-nums">${esc(v.time)}</span> · ${esc(v.party || __('عميل نقدي'))}${v.phone ? ' · <span dir="ltr">' + esc(v.phone) + '</span>' : ''}${ivScope === 'shift' ? '' : ' · ' + esc(v.register || '')}</div></div>
                <div class="shrink-0 text-end font-bold">${sarHtml(v.total)}</div>
                {{-- الإجراءات قائمة واحدة لكل فاتورة (طلب حسن 18/12 بعد TAS-3608): الطباعة بالمعاينة، والعرض، وواتساب، والمرتجع --}}
                <details class="shrink-0" data-dropdown data-iv-menu>
                    <summary class="${ivBtn} inline-flex list-none items-center gap-1 [&::-webkit-details-marker]:hidden" aria-label="${__('إجراءات الفاتورة :n').replace(':n', esc(v.number))}">${__('الإجراءات')}<svg class="size-3.5 opacity-70" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24" aria-hidden="true"><path d="M6 9l6 6 6-6"/></svg></summary>
                    <div class="fixed z-50 w-48 rounded-xl border border-slate-200 bg-white p-1 shadow-xl dark:border-slate-700 dark:bg-slate-900" role="menu" data-iv-pop>
                        ${[['preview', __('طباعة'), 'M7 9V3h10v6M7 17H5a2 2 0 01-2-2v-4a2 2 0 012-2h14a2 2 0 012 2v4a2 2 0 01-2 2h-2M7 14h10v7H7z'], ['show', __('عرض'), 'M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12zM12 15a3 3 0 100-6 3 3 0 000 6z'], ['wa', __('واتساب'), 'M4 20l1.3-3.9A8 8 0 1112 20a8 8 0 01-4.1-1.1z'], ...(v.can_return ? [['ret', __('مرتجع'), 'M9 14L4 9l5-5M4 9h11a5 5 0 010 10h-3']] : [])]
                            .map(([k, t, d]) => `<button type="button" role="menuitem" class="flex w-full items-center gap-2.5 rounded-lg px-3 py-2.5 text-start text-sm font-medium hover:bg-slate-100 dark:hover:bg-slate-800" data-iv="${i}" data-do="${k}"><svg class="size-4 shrink-0 text-slate-500" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><path d="${d}"/></svg>${t}</button>`).join('')}
                    </div>
                </details></div></div>`;
        }
        async function ivLoad(append = false) {
            if (!append) { ivPage = 1; ivRows = []; $('ivList').innerHTML = `<p class="p-6 text-center text-sm text-slate-500">${__('جارٍ التحميل…')}</p>`; }
            document.querySelectorAll('#ivScope [data-scope]').forEach(b => b.setAttribute('aria-checked', b.dataset.scope === ivScope));
            try {
                const d = await ivFetch(ivUrl());
                if (d.last && !append) {
                    const l = d.last, li = ivRows.push(l) - 1;
                    $('ivLast').innerHTML = `<span class="grid size-10 shrink-0 place-items-center rounded-lg bg-slate-900 text-white dark:bg-white dark:text-slate-900"><svg class="size-5" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linejoin="round" d="M7 9V3h10v6M7 17H4v-7h16v7h-3M7 14h10v7H7z"/></svg></span>
                        <div class="min-w-0 flex-1"><div class="text-xs text-slate-500">${__('آخر فاتورة على هذا الصندوق')}</div><div class="truncate"><b dir="ltr" class="tabular-nums">${esc(l.number)}</b> · <span class="tabular-nums">${esc(l.time)}</span> · ${esc(l.party || __('عميل نقدي'))} · <b>${sarHtml(l.total)}</b></div></div>
                        <button type="button" class="btn btn-primary shrink-0 !px-4" data-iv="${li}" data-do="print">${__('طباعة آخر فاتورة')} <kbd class="kbd !border-current/40 !bg-transparent !text-current max-sm:hidden">Alt+P</kbd></button>`;
                }
                if (!append) { $('ivLast').classList.toggle('hidden', !d.last); $('ivLast').classList.toggle('flex', !!d.last); }
                const html = d.items.map(ivRow).join('');
                if (append) $('ivList').insertAdjacentHTML('beforeend', html);
                else $('ivList').innerHTML = html || `<p class="p-6 text-center text-sm text-slate-500">${$('ivQ').value.trim() ? __('لا توجد فواتير مطابقة.') : ivScope === 'shift' ? __('لا فواتير في هذه الوردية بعد.') : __('لا توجد فواتير.')}</p>`;
                $('ivMore').classList.toggle('hidden', !d.more);
            } catch (e) { $('ivList').innerHTML = `<p class="p-6 text-center text-sm text-rose-600">${esc(e.message)}</p>`; }
        }
        function invoices() { $('ivQ').value = ''; ivScope = OPEN ? 'shift' : 'register'; $('invDlg').showModal(); $('ivQ').focus(); ivLoad(); }
        // الفاتورة ثم أوراق الفسح معها تلقائيًا (طلب حسن: «الفسح ينطبع مع الفاتورة»)، كلٌّ بإعداد مستنده في الصندوق
        async function printSale(data) {
            const st = await lfeenPrint('invoice', data.print_url, {title: __('فاتورة :n').replace(':n', data.number), html: data.print_html, htmlFormat: data.print_format});
            for (const r of data.release_slips || []) {
                await new Promise(ok => setTimeout(ok, st === 'sent' ? 2500 : 400));
                await lfeenPrint('release_slip', r.url + '&format=thermal', {fallback: 'frame', title: __('ورقة فسح :n').replace(':n', data.number) + ' · ' + r.name});
            }
        }
        window.posPrintSale = printSale;
        // درج النقود مع البيع النقدي إن فُعّل على هذا الجهاز من «إعداد الأجهزة»، والفشل تنبيه لا يوقف البيع
        function cashDrawer() { if (lfeenPrint.drawerAuto()) lfeenPrint.drawer().then(r => { if (!r.ok) window.toast?.(r.message, 'warning'); }); }
        // التأكيد فقط حين تطبع الطابعة فعلًا دون نافذة (الوسيط أو تطبيق سطح المكتب). في المتصفح نافذة الطباعة نفسها هي التأكيد،
        // وكان التنبيه يسبقها فيبدو أن الطباعة تمت ثم تأتي النافذة متأخرة (BUG-3858)
        function ivPrint(url, number) { lfeenPrint('invoice', url, {title: __('فاتورة :n').replace(':n', number)}).then(st => { if (st === 'printed' || (st === 'sent' && window.sabeelDesktop)) window.toast?.(__('أُرسلت نسخة الفاتورة :n إلى الطابعة.').replace(':n', number), 'success'); }); }
        async function reprintLast() {
            try {
                const d = await ivFetch(`{{ route('pos.invoices') }}?` + new URLSearchParams({register, scope: 'register', page: 1}));
                if (!d.last) return window.toast?.(__('لا توجد فاتورة سابقة على هذا الصندوق.'), 'warning');
                ivPrint(d.last.print_url, d.last.number);
            } catch (e) { window.toast?.(e.message, 'error'); }
        }
        $('ivQ').addEventListener('input', () => { clearTimeout(ivT); ivT = setTimeout(() => ivLoad(), 300); });
        $('ivQ').addEventListener('keydown', e => { if (e.key === 'Enter') { e.preventDefault(); clearTimeout(ivT); ivLoad(); } });
        $('ivScope').addEventListener('click', e => { const b = e.target.closest('[data-scope]'); if (b) { ivScope = b.dataset.scope; ivLoad(); } });
        $('ivMore').addEventListener('click', () => { ivPage++; ivLoad(true); });
        // قائمة الإجراءات فوق القائمة المتمررة: موضع ثابت تحت زرها (أو فوقه إن لم يتسع ما تحته)، وتُغلق مع التمرير
        $('invDlg').addEventListener('toggle', e => {
            const d = e.target; if (!d.matches?.('[data-iv-menu]') || !d.open) return;
            $('invDlg').querySelectorAll('[data-iv-menu][open]').forEach(o => { if (o !== d) o.open = false; });
            const r = d.querySelector('summary').getBoundingClientRect(), pop = d.querySelector('[data-iv-pop]'), h = pop.offsetHeight;
            pop.style.top = (r.bottom + 4 + h > innerHeight - 8 ? r.top - 4 - h : r.bottom + 4) + 'px';
            pop.style.left = Math.max(8, document.dir === 'rtl' ? r.left : r.right - pop.offsetWidth) + 'px';
        }, true);
        $('ivList').addEventListener('scroll', () => $('invDlg').querySelectorAll('[data-iv-menu][open]').forEach(o => { o.open = false; }), {passive: true});
        $('invDlg').addEventListener('click', e => {
            const b = e.target.closest('[data-iv]'); if (!b) return;
            b.closest('[data-iv-menu]')?.removeAttribute('open');
            const v = ivRows[+b.dataset.iv];
            if (b.dataset.do === 'print') return ivPrint(v.print_url, v.number);
            // «طباعة» واحدة (طلب حسن، TAS-3608): المعاينة بمقاس طابعة الصندوق، ومنها يختار الكاشير حراريًا أو A4 ثم يطبع،
            // في نافذة منبثقة فوق «الفواتير» دون مغادرة نقطة البيع (TAS-3387)، والتفاصيل في نافذة الفاتورة
            if (b.dataset.do === 'preview') return window.printDialog.open(v.preview_url);
            if (b.dataset.do === 'show') return window.peek.open(v.show_url);
            if (b.dataset.do === 'wa') return window.open(`https://wa.me/${v.wa.phone}?text=${encodeURIComponent(v.wa.text)}`, '_blank', 'noopener');
            if (b.dataset.do === 'ret') { $('invDlg').close(); returns(v.number); }
        });
        $('rFind')?.addEventListener('submit', async e => {
            e.preventDefault();
            const q = $('rQ').value.trim(); if (!q) return;
            $('rErr').classList.add('hidden');
            try {
                const res = await fetch(`{{ route('pos.returns.lookup') }}?q=${encodeURIComponent(q)}`, {headers: {'Accept': 'application/json'}});
                const data = await res.json();
                if (!res.ok) throw new Error(errText(data));
                rInv = data; rTap = null; rM = data.bnpl.some(b => b.left > 0) && data.bnpl_refund !== 'any' ? 'bnpl' : data.cards.some(c => c.left > 0) ? 'online' : 'exchange'; renderReturn(); $('rForm').classList.remove('hidden'); $('rHint').classList.add('hidden');
                $('rItems').querySelector('input[data-rq]:not([disabled])')?.focus();
            } catch (err) { $('rErr').textContent = err.message === 'Failed to fetch' ? __('المرتجع يحتاج إلى اتصال بالخادم.') : err.message; $('rErr').classList.remove('hidden'); $('rForm').classList.add('hidden'); $('rQ').select(); }
        });
        function renderReturn() {
            const v = rInv;
            $('rHead').innerHTML = `<div class="flex flex-wrap items-center justify-between gap-2"><a href="${v.show_url}" target="_blank" class="font-bold" dir="ltr">${esc(v.number)}</a><b class="tabular-nums">${money(v.total)}</b></div>
                <div class="mt-0.5 text-xs text-slate-500"><bdi dir="ltr">${esc(v.issued_at)}</bdi> · ${v.age_days === 0 ? __('اليوم') : __('منذ :x يوم').replace(':x', v.age_days)} · ${esc(v.branch || '')} · ${esc(v.party?.name || v.buyer || __('عميل نقدي'))}</div>
                ${v.returns.length ? `<div class="mt-1 text-xs">${__('مرتجعات سابقة:')} ${v.returns.map(r => `<a href="${r.url}" target="_blank" dir="ltr" class="underline">${esc(r.number)}</a> (${money(r.total)})`).join(__('، '))}</div>` : ''}`;
            $('rItems').innerHTML = v.items.map((it, i) => `<div class="rounded-xl border border-slate-200 p-2.5 text-sm dark:border-slate-700 ${it.available <= 0 ? 'opacity-50' : ''}">
                <div class="flex items-center gap-3">
                    <div class="min-w-0 flex-1"><div class="font-medium">${esc(it.name)}${it.return_note ? ` <span class="ms-1 rounded-full border border-slate-300 px-1.5 text-[11px] font-normal text-slate-600 dark:border-slate-600 dark:text-slate-300">${esc(it.return_note)}</span>` : ''}</div><div class="text-xs text-slate-500">${__('المباع')} ${qty3(it.quantity)}${it.returned ? ' · ' + __('أُرجع') + ' ' + qty3(it.returned) : ''} · <span class="tabular-nums">${money(it.unit_refund)}</span> ${__('للقطعة')}</div></div>
                    ${it.track ? '' : `<div class="flex items-center gap-1"><input type="number" min="0" max="${it.available}" step="any" value="0" data-rq="${i}" ${it.available <= 0 ? 'disabled' : ''} aria-label="${__('كمية المرتجع')}" class="input w-20 !px-2 !py-1 text-center tabular-nums"><button type="button" data-rall="${i}" class="btn btn-ghost !px-2 !py-1 text-xs" ${it.available <= 0 ? 'disabled' : ''}>${__('الكل')} ${qty3(it.available)}</button></div>`}
                </div>
                ${it.track ? `<div class="mt-2 flex flex-wrap gap-1.5" dir="ltr">${it.serials.length ? it.serials.map(sn => `<label class="badge cursor-pointer gap-1 font-mono has-[:checked]:bg-brand-600 has-[:checked]:text-on-brand"><input type="checkbox" data-rsn="${i}" value="${esc(sn)}" class="sr-only">${esc(sn)}</label>`).join('') : `<span class="text-xs text-slate-500">${__('أُرجعت كل القطع')}</span>`}</div>` : ''}
            </div>`).join('');
            // تابي وتمارا (TAS-3200): الرد عبر المزود، والسياسة تحدد هل يُتاح الاستبدال وغيره
            const bLeft = v.bnpl.reduce((s, b) => s + b.left, 0), bName = [...new Set(v.bnpl.map(b => b.name))].join(__(' و'));
            const bOnly = v.bnpl.length && v.bnpl_refund !== 'any' && v.bnpl.reduce((s, b) => s + b.amount, 0) >= v.total - 0.01;
            // رابط الدفع بالبطاقة (TAS-3358): الرد إلى البطاقة نفسها عبر البوابة، وهو الافتراضي
            const cLeft = v.cards.reduce((s, c) => s + c.left, 0), cName = v.cards.map(c => c.name).join(__('، '));
            // نير باي (BUG-5211): «شبكة» تُرد إلى البطاقة نفسها على شاشة العميل، وإلا تُسجَّل على جهاز يدوي
            const tLeft = rTapLeft(), tCard = (v.tap || []).find(t => t.left > 0);
            const off = {credit: !v.party, card: !cardTerms.length && tLeft <= 0, transfer: !accounts.length, bnpl: bLeft <= 0, online: cLeft <= 0};
            if (bOnly) ['cash', 'card', 'transfer', 'credit', 'gift_card', ...(v.bnpl_refund === 'same' ? ['exchange'] : [])].forEach(k => off[k] = 'policy');
            if (off[rM]) rM = bLeft > 0 ? 'bnpl' : cLeft > 0 ? 'online' : 'exchange';
            const RMs = [...(v.bnpl.length ? [{k: 'bnpl', n: bName}] : []), ...(v.cards.length ? [{k: 'online', n: __('إلى البطاقة')}] : []), ...RM];
            $('rMethods').innerHTML = RMs.map(x => `<button type="button" role="tab" data-rm="${x.k}" aria-selected="${x.k === rM}" ${off[x.k] ? 'disabled title="' + (off[x.k] === 'policy' ? __('سياسة المنشأة: يُرد المبلغ عبر :x').replace(':x', bName) : x.k === 'credit' ? __('الفاتورة بدون عميل') : x.k === 'online' ? __('رُدّ كل ما دُفع بالبطاقة') : __('غير متاح')) + '"' : ''} class="btn ${x.k === rM ? 'btn-primary' : 'btn-ghost'} !px-2 disabled:opacity-40">${x.n}</button>`).join('');
            const manualCard = rM === 'card' && tLeft <= 0;
            $('rCard').classList.toggle('hidden', !manualCard); $('rCard').classList.toggle('grid', manualCard);
            $('rTransfer').classList.toggle('hidden', rM !== 'transfer'); $('rTransfer').classList.toggle('grid', rM === 'transfer');
            const pre = v.paid_by.filter(m => ['points', 'cashback', 'lfeen_points', 'gift_card'].includes(m)).map(m => m === 'points' ? __('النقاط') : m === 'cashback' ? __('الكاش باك') : m === 'lfeen_points' ? __('نقاط لفين') : __('بطاقة الهدية'));
            if (bLeft > 0 && rM !== 'bnpl' && v.bnpl_refund !== 'any' && !(rM === 'exchange' && v.bnpl_refund === 'same_or_exchange')) pre.push(bName);
            const bOnline = v.bnpl.some(b => b.online && b.left > 0);
            $('rNote').textContent = ({bnpl: bOnline ? __('يُسترد المبلغ آليًا عبر :x، وتُخفَّض أقساط العميل بقدره.').replace(':x', bName) : __('يُسجَّل ردًا على حساب :x. نفّذ الاسترداد من بوابة :x.').replaceAll(':x', bName),online: __('يُسترد المبلغ آليًا إلى :x عبر بوابة الدفع، بحد أقصى :y، ويصل إلى العميل حسب بنكه.').replace(':x', cName).replace(':y', money(cLeft)), exchange: __('يصدر إشعار دائن ويتحول المبلغ رصيدًا يُخصم من السلة الحالية — أضف الأصناف البديلة بعدها. الزيادة يدفعها العميل، والباقي يبقى على قسيمة.'), gift_card: __('يصدر قسيمة رصيد استرجاع بالمبلغ يستخدمها العميل لاحقًا.'), credit: __('يُخصم المبلغ من رصيد العميل.'), cash: __('يُصرف من درج هذا الصندوق.'), card: tLeft > 0 ? __('يُرد المبلغ إلى البطاقة نفسها :x على شاشة العميل، بحد أقصى :y. يقرّب العميل بطاقته عند التنفيذ.').replace(':x', [tCard?.label, tCard?.masked_pan ? '⁦' + tCard.masked_pan.slice(-4) + '⁩' : ''].filter(Boolean).join(' ')).replace(':y', money(tLeft)) : __('يُسجَّل ردًا على البطاقة من جهاز الشبكة.'), transfer: __('يُسجَّل تحويلًا من الحساب المختار.')}[rM])
                + (pre.length ? ' ' + __('ما سُدِّد بـ:x يُردّ إليها تلقائيًا بنسبته.').replace(':x', pre.join(__(' و'))) : '');
            rSum();
        }
        function rLines() {
            return rInv.items.map((it, i) => {
                const sn = [...document.querySelectorAll(`#rItems input[data-rsn="${i}"]:checked`)].map(x => x.value);
                const q = it.track ? sn.length : Math.min(it.available, Math.max(0, num(document.querySelector(`#rItems input[data-rq="${i}"]`)?.value || 0)));
                return {invoice_item_id: it.id, quantity: q, serials: it.track ? sn : undefined, refund: q > 0 && it.quantity > 0 ? Math.round(it.line_total * Math.min(1, (it.returned + q) / it.quantity) * 100) / 100 - it.refunded : 0};
            }).filter(l => l.quantity > 0);
        }
        function rSum() { const ls = rLines(); $('rTotal').textContent = money(ls.reduce((s, l) => s + l.refund, 0)); $('rBtn').disabled = !ls.length; $('rBtn').textContent = rM === 'exchange' ? __('تنفيذ الاستبدال') : __('تنفيذ المرتجع'); }
        $('rItems')?.addEventListener('input', rSum);
        $('rItems')?.addEventListener('change', rSum);
        $('rItems')?.addEventListener('click', e => { const b = e.target.closest('[data-rall]'); if (b) { const i = +b.dataset.rall; document.querySelector(`#rItems input[data-rq="${i}"]`).value = rInv.items[i].available; rSum(); } });
        $('rMethods')?.addEventListener('click', e => { const b = e.target.closest('[data-rm]'); if (b && !b.disabled) { rM = b.dataset.rm; const keep = rLines(); renderReturn(); keep.forEach(l => { const i = rInv.items.findIndex(x => x.id === l.invoice_item_id); const el = document.querySelector(`#rItems input[data-rq="${i}"]`); if (el) el.value = l.quantity; (l.serials || []).forEach(sn => { const c = [...document.querySelectorAll(`#rItems input[data-rsn="${i}"]`)].find(x => x.value === sn); if (c) c.checked = true; }); }); rSum(); } });
        $('rReason')?.addEventListener('change', e => $('rReasonOther').classList.toggle('hidden', e.target.value !== ''));
        $('rForm')?.addEventListener('submit', async e => {
            e.preventDefault();
            const items = rLines(); if (!items.length) return;
            if (!OPEN) { $('rErr').textContent = __('افتح وردية على الصندوق أولًا.'); return $('rErr').classList.remove('hidden'); }
            const refund = {method: rM};
            if (rM === 'card' && rTapLeft() > 0) {
                // نير باي (BUG-5211): الاسترداد على شاشة العميل أولًا، ثم يصدر المرتجع بعمليته
                const amt = Math.round(items.reduce((s, l) => s + l.refund, 0) * 100) / 100;
                if (rTap && Math.abs(rTap.amount - amt) > 0.004) { $('rErr').textContent = __('استُرد :x إلى بطاقة العميل في محاولة سابقة. أعد الكميات لتطابقه.').replace(':x', money(rTap.amount)); return $('rErr').classList.remove('hidden'); }
                if (!rTap) {
                    $('rBtn').disabled = true; $('rErr').classList.add('hidden');
                    try {
                        const r = await tapRun({}, {terminal_id: SCREEN_CARD?.terminal_id, name: __('شبكة — على شاشة العميل')}, amt, {url: rInv.tap_url, refund: true});
                        rTap = {uuid: r.uuid, amount: amt};
                    } catch (err) {
                        $('rBtn').disabled = false;
                        if (err.tap === 'retry') return setTimeout(() => $('rForm').requestSubmit(), 0);
                        $('rErr').textContent = err.message; return $('rErr').classList.remove('hidden');
                    }
                }
                refund.terminal_transaction = rTap.uuid;
            } else if (rM === 'card') Object.assign(refund, {payment_terminal_id: +$('rTerm').value, reference: $('rCardRef').value || null});
            if (rM === 'transfer') Object.assign(refund, {financial_account_id: +$('rAcc').value, reference: $('rTrRef').value || null});
            const reason = $('rReason').value || $('rReasonText').value.trim() || null;
            $('rBtn').disabled = true; $('rErr').classList.add('hidden');
            try {
                const res = await post(`{{ route('pos.returns.store') }}`, {cash_register_id: register, invoice_id: rInv.id, items: items.map(({refund, ...l}) => l), refund, reason});
                const data = await res.json();
                if (!res.ok) throw new Error(errText(data));
                // المخزون المعروض يرجع (الصنف من موقع هذا الصندوق)
                items.forEach(l => {
                    const it = rInv.items.find(x => x.id === l.invoice_item_id), p = it && products.find(x => x.id === it.product_id);
                    if (!p) return;
                    if (p.stocked) p.stock = Math.round((p.stock + l.quantity * it.factor) * 1000) / 1000;
                    if (p.track) p.sn = [...new Set([...p.sn, ...(l.serials || [])])];
                });
                renderHits();
                const names = {cash: __('نقد'), card: __('شبكة'), transfer: __('تحويل'), credit: __('على الحساب'), points: __('نقاط'), cashback: __('كاش باك'), lfeen_points: __('نقاط لفين'), gift_card: __('قسيمة')};
                $('rForm').classList.add('hidden'); $('rFind').classList.add('hidden');
                $('rDone').innerHTML = `<div class="text-lg font-bold">${__('تم إصدار إشعار دائن')} <a href="${data.show_url}" target="_blank" dir="ltr" class="underline">${esc(data.number)}</a></div>
                    <div class="mt-1 text-3xl font-bold tabular-nums">${money(data.total)}</div>
                    <div class="mt-1 text-sm text-slate-500">${data.refunds.filter(r => r.amount > 0).map(r => (r.label || names[r.method]) + ' ' + money(r.amount)).join(' · ')}</div>
                    ${data.credit ? `<div class="mx-auto mt-3 max-w-sm rounded-xl border border-dashed border-slate-400 p-3 text-sm dark:border-slate-500">${__('القسيمة')} <b dir="ltr">${esc(data.credit.masked)}</b> · ${__('الرصيد')} <b class="tabular-nums">${money(data.credit.balance)}</b>${data.credit.pin ? ` · ${__('الرمز')} <b dir="ltr">${esc(data.credit.pin)}</b>` : ''}${data.exchange ? `<div class="mt-1 text-xs text-slate-500">${__('أُضيفت للسلة — أضف الأصناف البديلة ثم ادفع.')}</div>` : ''}</div>` : ''}
                    <div class="mt-4 grid grid-cols-2 gap-2"><button type="button" class="btn btn-primary" data-print-refund>${__('طباعة الإشعار')}</button>${data.credit ? `<a href="${data.credit.print_url}?format=80" target="_blank" class="btn btn-ghost">${__('طباعة القسيمة')}</a>` : `<a href="${data.pdf_url}" target="_blank" class="btn btn-ghost">PDF</a>`}</div>
                    <button type="button" class="btn btn-ghost mt-2 w-full" onclick="document.getElementById('retDlg').close()">${data.exchange ? __('متابعة الاستبدال') : __('تم')} <kbd class="kbd">Esc</kbd></button>`;
                $('rDone').classList.remove('hidden');
                // إشعار الدائن بإعداد «المرتجع» في الصندوق، ويُطبع فورًا إن كانت الطباعة الفورية مفعّلة
                const refundTitle = __('إشعار دائن :n').replace(':n', data.number);
                $('rDone').querySelector('[data-print-refund]').onclick = () => lfeenPrint('refund', data.print_url, {title: refundTitle});
                if (AUTO_PRINT) lfeenPrint('refund', data.print_url, {title: refundTitle});
                if (data.exchange && data.credit) {
                    exCredit = {...data.credit, from: rInv.number, added: false};
                    if (data.party_id && !$('party').value && !cart.length) { $('party').value = data.party_id; $('party').dispatchEvent(new Event('change')); }
                    render();
                }
            } catch (err) { $('rErr').textContent = err.message === 'Failed to fetch' ? __('المرتجع يحتاج إلى اتصال بالخادم.') : err.message; $('rErr').classList.remove('hidden'); }
            finally { $('rBtn').disabled = false; }
        });
        // رصيد الاستبدال: دفعة بطاقة على السلة بالأقل من رصيدها والإجمالي، والنقد غير المعدّل يأخذ الباقي
        function applyExchange() {
            const b = $('exBadge');
            if (!exCredit) { b?.classList.add('hidden'); b?.classList.remove('flex'); return; }
            let p = pays.find(x => x.method === 'gift_card' && x.gift_card === exCredit.code);
            if (!p && exCredit.added) { exCredit = null; return applyExchange(); } // الكاشير شالها من الدفعات = تبقى رصيدًا على القسيمة
            const t = totals().total, others = pays.filter(x => x !== p && !['cash'].includes(x.method)).reduce((s, x) => s + (+x.amount || 0), 0);
            const amt = floor2(Math.min(exCredit.balance, Math.max(0, t - others)));
            if (!p && amt > 0) { p = {method: 'gift_card', gift_card: exCredit.code, gift_card_pin: exCredit.pin, masked: exCredit.masked, balance: exCredit.balance, touched: true}; pays.unshift(p); exCredit.added = true; }
            if (p) p.amount = money(amt);
            const cash = pays.filter(x => x.method === 'cash');
            if (cash.length === 1 && !cash[0].touched) cash[0].amount = money(Math.max(0, t - amt - others));
            const rest = t > exCredit.balance + 0.004 ? `${__('يدفع العميل الفرق')} <b class="tabular-nums">${money(t - exCredit.balance)}</b>` : t > 0 ? `${__('يبقى على القسيمة')} <b class="tabular-nums">${money(exCredit.balance - amt)}</b>` : __('أضف الأصناف البديلة');
            b.innerHTML = `<div class="min-w-0 flex-1"><div class="font-semibold">${__('استبدال من')} <bdi dir="ltr" class="whitespace-nowrap">${esc(exCredit.from)}</bdi></div><div class="text-xs text-slate-500">${__('رصيد')} <b class="tabular-nums">${money(exCredit.balance)}</b> · ${rest}</div></div><button type="button" class="text-slate-400" onclick="POS.dropExchange()" aria-label="${__('إلغاء الاستبدال')}" title="${__('إلغاء الاستبدال (يبقى الرصيد على القسيمة)')}">✕</button>`;
            b.classList.remove('hidden'); b.classList.add('flex');
        }
        function dropExchange() {
            if (!exCredit) return;
            flash(__('الرصيد باقٍ على القسيمة :x').replace(':x', exCredit.masked));
            pays = pays.filter(x => !(x.method === 'gift_card' && x.gift_card === exCredit.code)); exCredit = null;
            if (!pays.length) pays = [{method: 'cash', amount: '0.00'}];
            render();
        }

        function clear() { freeAll = []; qm = QM_START(); preLink = null; if ($('rxNo')) { $('rxNo').value = ''; $('rxDoc').value = ''; } custOk = false; invDisc = null; codePromo = null; tourist = null; approval = null; $('note').value = ''; cart = []; pays = [{method: 'cash', amount: '0.00'}]; requestId = null; acceptUrl = null; hold = {}; draft = null; $('reqBadge').classList.add('hidden'); $('party').value = ''; $('type').value = 'simplified'; if ($('plSel')) $('plSel').value = ''; $('err').classList.add('hidden'); RST?.reset(); syncDeposit(); render(); }

        // ===== الإصدار (ومع انقطاع الشبكة: طابور على الجهاز يتزامن تلقائيًا) =====
        // كل محاولة لها معرّف ثابت client_uuid، فلو الرد ضاع والخادم سجّلها ما تتكرر عند المزامنة
        const uuid = () => crypto.randomUUID ? crypto.randomUUID() : '10000000-1000-4000-8000-100000000000'.replace(/[018]/g, c => (c ^ crypto.getRandomValues(new Uint8Array(1))[0] & 15 >> c / 4).toString(16));
        const OFFLINE_OK = ['cash', 'card', 'transfer', 'credit']; // العربون والنقاط والبطاقات تحتاج رصيد الخادم
        const integrated = id => { const t = terminals.find(x => x.id === +id); return t && t.integration === 'integrated' && t.driver; };
        let csrf = '{{ csrf_token() }}';
        const post = (url, body, ms = 15000) => fetch(url, {method: 'POST', signal: AbortSignal.timeout ? AbortSignal.timeout(ms) : undefined, headers: {'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf}, body: JSON.stringify(body)});

        // سجل الرقابة: الحذف/التنقيص/المسح ينحفظ محليًا أول (يشتغل أوفلاين) وينرسل دفعات
        const VK = 'pos.voids.' + register;
        const voidQueue = () => { try { return JSON.parse(localStorage.getItem(VK) || '[]'); } catch { return []; } };
        let voidBusy = false;
        function audit(action, o = {}) {
            const q = voidQueue();
            q.push({id: Date.now().toString(36) + Math.random().toString(36).slice(2, 10), action, at: new Date().toISOString(), ...o, amount: Math.round((o.amount || 0) * 100) / 100});
            localStorage.setItem(VK, JSON.stringify(q.slice(-1000)));
            flushVoids();
        }
        async function flushVoids() {
            const batch = voidQueue().slice(0, 100);
            if (voidBusy || !batch.length) return;
            voidBusy = true;
            try {
                const r = await post(`{{ route('pos.voids') }}`, {cash_register_id: register, events: batch});
                // 422 = حدث تالف ما راح ينقبل أبدًا، فينشال بدل ما يعلّق الطابور
                if (r.ok || r.status === 422) { const sent = new Set(batch.map(x => x.id)); localStorage.setItem(VK, JSON.stringify(voidQueue().filter(x => !sent.has(x.id)))); }
            } catch {}
            voidBusy = false;
        }
        const snap = l => ({qty: +l.qty || 0, total: line(l).total});
        function auditLine(l, before) {
            const q = +l.qty || 0, dq = Math.round((before.qty - q) * 1000) / 1000;
            if (dq <= 0) return;
            audit(q ? 'qty_reduced' : 'line_removed', {product_id: l.id, item: l.name + (l.unit ? ' · ' + l.unit : ''), quantity: dq, amount: Math.max(0, before.total - (q ? line(l).total : 0))});
        }
        const errText = data => data.errors ? Object.values(data.errors).flat().join(' ') : (data.message || __('تعذّر إصدار الفاتورة'));
        class NetError extends Error {}

        function afterSale(data) {
            if (data.labels_auto) setTimeout(() => lfeenPrint('label', data.labels_auto, {fallback: 'frame'}), 2600); // بعد الإيصال وتذاكر المطبخ (TAS-3948)
            const sold = usedSerials(); products.forEach(p => { if (p.track) p.sn = p.sn.filter(s => !sold.has(s)); });
            products.forEach(p => { const l = cart.filter(c => c.id === p.id && !c.loc).reduce((s, c) => s + c.qty * c.factor, 0); if (l && p.stocked) p.stock = Math.round((p.stock - l + (hold[p.id] || 0)) * 1000) / 1000; });
            const usedDep = pays.filter(p => p.method === 'deposit').reduce((s, p) => s + (+p.amount || 0), 0), opt = $('party').selectedOptions[0];
            if (usedDep && opt) opt.dataset.deposit = Math.max(0, depositOf() - usedDep).toFixed(2);
            if (opt && data.points_balance != null) opt.dataset.points = data.points_balance;
            if (requestId) document.querySelector(`[data-req="${requestId}"]`)?.remove();
            if (requestId?.startsWith('q')) { renderOrders(soNow.filter(o => o.key !== requestId)); setTimeout(pollOnline, 300); }
            if (exCredit && pays.some(p => p.method === 'gift_card' && p.gift_card === exCredit.code)) exCredit = null;
            RST?.afterSale(data);
            const done = {type: 'done', methods: pays.filter(p => +p.amount > 0).map(payName).filter((v, i, a) => a.indexOf(v) === i), number: data.number, total: data.total, change: data.change_due, qr: data.public_qr || null, points_earned: data.points_earned || 0, points_balance: data.points_balance ?? null};
            clear(); renderHits();
            send(done); // بعد clear عشان الشاشة تبقى على «شكرًا» لين يبدأ صنف جديد
            if ($('payDlg').open) $('payDlg').close();
        }

        // حد الخصم: نسبة الخصم اليدوي من قيمة السطر، وفوق الحد يحتاج رمز المدير (نفس حساب الخادم)
        const discPct = l => { const g = l.qty * l.price; return g > 0 ? Math.round(((+l.discount || 0) + (l.idisc || 0)) / g * 10000) / 100 : 0; };
        const maxDisc = () => Math.max(0, ...cart.map(discPct));
        const pctTxt = v => String(Math.round(v * 100) / 100);
        const needsApproval = () => DISC_LIMIT !== null && maxDisc() > DISC_LIMIT + 0.005 && !(approval && maxDisc() <= approval.percent + 0.005);
        function renderApproval() {
            const b = $('apBadge'); if (!b) return;
            b.classList.toggle('hidden', !approval); b.classList.toggle('flex', !!approval);
            if (approval) b.innerHTML = `<span>🔑</span><span class="flex-1">${__('خصم بموافقة')} <b>${esc(approval.approver)}</b> ${__('حتى')} <bdi class="whitespace-nowrap tabular-nums">${pctTxt(approval.percent)}%</bdi></span><button type="button" class="text-slate-400" onclick="POS.dropApproval()" title="${__('إلغاء الموافقة')}" aria-label="${__('إلغاء الموافقة')}">✕</button>`;
        }
        function askApproval(i = null, prev = 0) {
            apPending = i === null ? null : {i, prev};
            const l = i === null ? cart.reduce((a, x) => discPct(x) > discPct(a) ? x : a, cart[0]) : cart[i];
            $('apInfo').innerHTML = `${__('خصم «:x»').replace(':x', esc(l.name))} <bdi class="font-semibold tabular-nums">${pctTxt(discPct(l))}%</bdi> ${__('أعلى من حدك (')}<bdi class="tabular-nums">${pctTxt(DISC_LIMIT)}%</bdi>). ${__('اطلب من المدير إدخال رمزه للموافقة.')}`;
            $('apPin').value = ''; $('apErr').classList.add('hidden');
            $('apDlg').showModal(); $('apPin').focus();
        }
        $('apDlg').addEventListener('close', () => {
            // ما تمت الموافقة: الخصم يرجع لقيمته قبل التعديل
            if (apPending && cart[apPending.i]) { const p = apPending.prev; Object.assign(cart[apPending.i], typeof p === 'object' && p ? p : {discount: p, dtype: null, dval: null}); render(); }
            apPending = null; focusScan();
        });
        $('apForm').addEventListener('submit', async e => {
            e.preventDefault();
            $('apBtn').disabled = true; $('apErr').classList.add('hidden');
            try {
                let res;
                try { res = await post(`{{ route('pos.approve') }}`, {cash_register_id: register, pin: $('apPin').value, percent: maxDisc(), amount: cart.reduce((s, l) => s + (+l.discount || 0), 0), reason: $('apReason').value || null}); } catch { throw new Error(__('موافقة المدير تحتاج إلى اتصال بالخادم.')); }
                const data = await res.json();
                if (!res.ok) throw new Error(errText(data));
                approval = data; apPending = null; $('apReason').value = '';
                $('apDlg').close(); render();
            } catch (err) { $('apErr').textContent = err.message; $('apErr').classList.remove('hidden'); $('apPin').select(); }
            finally { $('apBtn').disabled = false; }
        });

        // تنبيه البيع بأقل من التكلفة: الأصناف وخسارتها، ثم المتابعة بتأكيد أو الرجوع لمراجعة الأسعار
        let bcThen = null;
        function askBelowCost(msgs, then = submit) {
            bcThen = then;
            $('bcInfo').innerHTML = msgs.map(m => `<li>${esc(m)}</li>`).join('');
            $('bcDlg').showModal(); $('bcBtn').focus();
        }
        $('bcBtn').addEventListener('click', () => { belowOk = true; below.okKey = below.key; $('bcDlg').close(); bcThen(); });

        // فحص السلة قبل الدفع (TAS-3219): الخادم يسعّر السلة كما في البيع ويرد الأسطر التي سعرها بعد الخصم أقل من تكلفتها
        const saleItems = () => cart.map(l => ({qid: l.so?.qid, product_id: l.id, unit_id: l.unit_id, location_id: l.loc?.id || null, fulfilment: (f => f && f !== 'now' ? f : undefined)(fulOf(l)), quantity: +l.qty, price: l.manual ? +l.price : undefined, discount: r2((+l.discount || 0) + (l.idisc || 0)), serial_number: l.track ? null : (l.serial || null), serials: l.track ? l.serials : undefined, modifiers: l.mods ? l.mods.map(o => o.id) : undefined, goal_reward_id: l.gr || undefined}));
        const belowBody = () => ({cash_register_id: register, party_id: $('party').value || null, price_list_id: $('plSel')?.value || null, promo_code: codePromo?.code || null, tourist: tourist || undefined,
            items: saleItems().map(({product_id, unit_id, quantity, price, discount, modifiers}) => ({product_id, unit_id, quantity, price, discount, modifiers}))});
        const belowNow = () => BELOW_MODE !== 'allow' && cart.length ? JSON.stringify(belowBody()) : '';
        function belowCheck() {
            const key = belowNow();
            if (key === below.key) return;
            clearTimeout(below.timer);
            if (!key) { Object.assign(below, {key: '', rows: [], blocked: false}); return; }
            below.timer = setTimeout(async () => {
                const seq = ++below.seq;
                try {
                    const res = await post(`{{ route('pos.below-cost') }}`, JSON.parse(key));
                    if (!res.ok || seq !== below.seq) return;
                    const d = await res.json();
                    Object.assign(below, {key, rows: d.lines || [], blocked: !!d.blocked});
                    if (below.okKey !== key) belowOk = false;
                    belowPaint();
                } catch { /* بلا اتصال: يبقى التحقق عند الدفع */ }
            }, 350);
        }
        // تعليم الأسطر وتنبيه فوق زر الدفع، لنتيجة السلة الحالية فقط
        function belowPaint() {
            const rows = below.key && below.key === belowNow() ? below.rows : [], box = $('belowBox');
            $('cart').querySelectorAll('[data-below]').forEach(el => el.remove());
            $('cart').querySelectorAll('.pos-below').forEach(el => el.classList.remove('pos-below'));
            rows.forEach(r => {
                const el = $('cart').querySelector(`[data-row="${r.index}"]`);
                if (!el) return;
                el.classList.add('pos-below');
                (el.querySelector('td.min-w-0') || el.querySelector('.min-w-0') || el).insertAdjacentHTML('beforeend', `<div data-below class="mt-1 flex items-center gap-1 text-xs font-semibold text-rose-700 dark:text-rose-400"><svg class="size-3.5 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><path d="M12 9v4M12 17h.01M10.3 3.9 1.8 18a2 2 0 0 0 1.7 3h17a2 2 0 0 0 1.7-3L13.7 3.9a2 2 0 0 0-3.4 0z"/></svg>${esc(__('أقل من التكلفة'))}: <span class="tabular-nums">${esc(__('الصافي :net والتكلفة :cost').replace(':net', money(r.net)).replace(':cost', money(r.cost)))}</span></div>`);
            });
            const stop = below.blocked && !approval;
            box.className = `mt-3 ${rows.length ? 'flex' : 'hidden'} items-start gap-2 rounded-xl border p-3 text-sm ` + (stop ? 'border-rose-300 bg-rose-50 text-rose-800 dark:border-rose-800 dark:bg-rose-950/40 dark:text-rose-200' : 'border-amber-300 bg-amber-50 text-amber-900 dark:border-amber-800 dark:bg-amber-950/40 dark:text-amber-200');
            if (rows.length) {
                const n = rows.length, what = n === 1 ? __('سطر واحد سعره أقل من تكلفته') : __(':n أسطر سعرها أقل من تكلفتها').replace(':n', n);
                box.innerHTML = `<svg class="mt-0.5 size-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><path d="M12 9v4M12 17h.01M10.3 3.9 1.8 18a2 2 0 0 0 1.7 3h17a2 2 0 0 0 1.7-3L13.7 3.9a2 2 0 0 0-3.4 0z"/></svg><div><b>${esc(what)}</b>${esc(__('، '))}${esc(__('وهو معلَّم في السلة.'))} ${esc(stop ? __('البيع بخسارة ممنوع في إعدادات المنشأة: عدّل السعر أو الخصم، أو اطلب موافقة مدير.') : __('راجعه قبل الدفع، أو تابع إن كان البيع مقصودًا.'))}</div>`;
            }
        }
        $('bcDlg').addEventListener('close', () => { if (!belowOk) focusScan(); });

        async function submit() {
            if (!cart.length || !OPEN) return;
            if (needsApproval()) { if ($('payDlg').open) $('payDlg').close(); askApproval(); return; }
            $('payBtn').disabled = true; $('mPayBtn').disabled = true; $('qBtn').disabled = true; $('err').classList.add('hidden');
            // رابط الدفع بواتساب: النافذة تُفتح الآن من نقرة الكاشير ثم تُوجَّه للرسالة بعد إنشاء الرابط، فلا يحجبها المتصفح
            const isLink = pays.some(p => p.method === 'link' && +p.amount > 0), isLater = isLink && pays.some(p => p.k === 'later');
            const waWin = isLink && !isLater && linkDraft.via === 'whatsapp' ? window.open('', '_blank') : null;
            if (waWin) waWin.opener = null;
            if (!isLink && printKind() === 'thermal') lfeenPrint.prime?.('invoice', receiptFormat()); // الطابعة تبدأ برأس الإيصال الآن (TAS-3643)
            try { await chargeLocal(); } catch (e) {
                waWin?.close();
                const box = $('payDlg').open ? $('qErr') : $('err');
                box.textContent = e.message; box.classList.remove('hidden');
                $('payBtn').disabled = false; $('mPayBtn').disabled = false; $('qBtn').disabled = false;
                tapAfter(e.tap);
                return;
            }
            const body = {
                client_uuid: uuid(),
                cash_register_id: register,
                approval_token: approval?.token || null,
                below_cost_ok: BELOW_WARN ? belowOk : undefined,
                notes: $('note').value.trim() || null,
                prescription: rxPayload(),
                party_id: $('party').value || null,
                price_list_id: $('plSel')?.value || null,
                promo_code: codePromo?.code || null,
                tourist: tourist || undefined,
                type: $('type').value,
                restaurant: RST ? RST.payload() : undefined,
                preorder_id: ($('party').value && preNow()?.id) || undefined,
                delivery: shipPayload(),
                items: saleItems(),
                free: freePayload(),
                draft_id: draft?.id || undefined,
                receipt: isLink ? undefined : receiptFormat(),
                pos_state: isLink ? snapshot() : undefined, // تُستعاد السلة كما هي إن لم يكتمل الدفع (TAS-3279)
                pay_link: isLink ? (isLater ? {methods: [linkDraft.later], phone: linkDraft.phone} : {methods: linkDraft.methods, phone: linkNeedsPhone() ? linkDraft.phone : null, via: linkDraft.via, minutes: linkDraft.minutes}) : undefined,
                payments: pays.map(p => ({method: p.method, amount: +p.amount || 0, payment_terminal_id: p.method === 'card' ? p.payment_terminal_id : null, terminal_transaction: p.method === 'card' && p.tx?.amount === (+p.amount || 0) ? p.tx.uuid : null, financial_account_id: p.method === 'transfer' ? p.financial_account_id : null, reference: p.reference || null, due_date: p.method === 'credit' ? (p.due_date || dueDefault()) : null, gift_card: p.gift_card, gift_card_pin: p.gift_card_pin, ...(['cash', 'card', 'transfer'].includes(p.method) ? payExtras(p) : {})})),
            };
            const url = requestId ? acceptUrl : `{{ route('pos.store') }}`;
            // البيع المتصل يأخذ أول رقم محجوز للجهاز فيتسلسل الجهاز متصلًا ودون اتصال (BUG-5335). يُعلَّم مستخدمًا أثناء الإرسال،
            // ويعود للجهاز إن رفض الخادم البيع أو انقطع الاتصال
            const devNum = !requestId && !isLink ? numPool()[0] || null : null;
            if (devNum) { body.offline_number = devNum; markUsed(devNum); }
            try {
                let res;
                try { res = await post(url, body); } catch { throw new NetError(); }
                if (res.status >= 502 && res.status <= 504) throw new NetError(); // الخادم وراء بروكسي ما يرد
                if (!res.ok && devNum) unmarkUsed(devNum);
                const data = await res.json();
                if (res.status === 422 && data.errors?.below_cost) { waWin?.close(); askBelowCost(data.errors.below_cost); return; }
                if (!res.ok) throw new Error(errText(data));
                setNet(true);
                if (data.pay_request_id) { // رابط الدفع: لا فاتورة قبل نجاح الدفع (TAS-3017)، والإرسال بالوسيلة المختارة (TAS-3016)
                    linkCreated(data, waWin);
                    clear(); renderHits();
                    if ($('payDlg').open) $('payDlg').close();
                    linkDraft = {methods: linkDefault(), later: linkDraft.later, phone: '', minutes: PAY_LINK.minutes, via: linkDraft.via};
                    return;
                }
                showDone(data);
                if (body.draft_id) setTimeout(linkPoll, 300); // أُغلقت المسودة بفاتورتها
                if (queue().length) syncNow(); // الاتصال شغال: نرسل اللي على الجهاز
                else refillNumbers();
            } catch (e) {
                waWin?.close();
                let msg = e.message;
                if (e instanceof NetError) {
                    setNet(false);
                    // الرقم يعود للجهاز فيطبع به البيع دون اتصال: client_uuid واحد، فإن كان الخادم سجّله أرجع الفاتورة نفسها برقمها
                    if (devNum) unmarkUsed(devNum);
                    msg = offlineBlock();
                    if (!msg) { saveOffline(body); return; }
                }
                const box = $('payDlg').open ? $('qErr') : $('err');
                box.textContent = msg; box.classList.remove('hidden');
            } finally { belowOk = false; $('payBtn').disabled = false; $('mPayBtn').disabled = false; $('qBtn').disabled = false; }
        }

        function showDone(data, fromLink = false) {
            $('dNum').textContent = data.number;
            $('dChange').textContent = data.change_due > 0 ? __('الباقي للعميل: ') + money(data.change_due) : __('الإجمالي ') + money(data.total);
            $('dPrint').href = data.print_url; $('dPrint').onclick = e => { e.preventDefault(); printSale(data); }; $('dShow').href = data.show_url; $('dPdf').href = data.pdf_url;
            $('dLabels').classList.toggle('hidden', !data.labels_url); $('dLabels').href = data.labels_url || '#'; $('dLabels').onclick = e => { e.preventDefault(); lfeenPrint('label', data.labels_url, {fallback: 'frame'}); };
            sharePdf(data);
            $('waPhone').value = data.phone || ''; share = data.share_text; sharePdfDownload = data.download_pdf_url; shareNumber = data.number;
            $('dPts').textContent = data.points_earned > 0 ? __('كسب العميل :x نقطة · الرصيد :y').replace(':x', data.points_earned.toLocaleString('en')).replace(':y', (+data.points_balance).toLocaleString('en')) : '';
            if (data.goal_rewards?.length) $('dPts').textContent = [$('dPts').textContent, ...data.goal_rewards].filter(Boolean).join(' · ');
            $('dPts').classList.toggle('hidden', !(data.points_earned > 0 || data.goal_rewards?.length));
            if (data.goal_rewards?.length) { goalFor = null; }
            const rel = data.release_slips || [];
            const acc = data.accounting_url ? `<div class="${rel.length ? 'mt-3 border-t border-slate-200 pt-3 dark:border-slate-700 ' : ''}flex items-center justify-between gap-2"><span class="text-sm font-bold">${__('نسخة المحاسبة')}</span><span class="flex shrink-0 gap-1"><button type="button" data-rel="${esc(data.accounting_url)}&format=thermal" class="btn btn-primary !px-3 !py-1 text-xs">${__('حرارية')}</button><a href="${esc(data.accounting_url)}&format=a4" target="_blank" class="btn btn-ghost !px-3 !py-1 text-xs">A4</a></span></div>` : '';
            const dig = data.digital_url ? `<div class="mb-3 flex items-center justify-between gap-2 border-b border-slate-200 pb-3 dark:border-slate-700" data-digital-voucher><span class="min-w-0 text-sm"><b>${__('قسيمة المنتجات الرقمية')}</b> <span class="text-xs text-slate-500">${__('عدد الأصناف :n').replace(':n', data.digital_count)}</span></span><span class="flex shrink-0 gap-1"><button type="button" data-rel="${esc(data.digital_url)}?print=1" class="btn btn-primary !px-3 !py-1 text-xs">${__('حرارية')}</button><a href="${esc(data.digital_url)}" target="_blank" data-newtab class="btn btn-ghost !px-3 !py-1 text-xs">${__('واتساب')}</a></span></div>` : '';
            const rcp = data.receipt ? `<div class="mb-3 flex items-center justify-between gap-2 border-b border-slate-200 pb-3 dark:border-slate-700" data-delivery-receipt><span class="min-w-0 text-sm"><b>${__('سند استلام العميل')}</b> <span class="text-xs text-slate-500">${__('يوقّعه العميل عند الاستلام')}</span></span><span class="flex shrink-0 gap-1"><a href="${esc(data.receipt.sign_url)}" target="_blank" data-newtab class="btn btn-primary !px-3 !py-1 text-xs">${__('توقيع العميل')}</a><button type="button" data-rel="${esc(data.receipt.print_url)}&format=thermal" class="btn btn-ghost !px-3 !py-1 text-xs">${__('حرارية')}</button><a href="${esc(data.receipt.print_url)}&format=a4" target="_blank" class="btn btn-ghost !px-3 !py-1 text-xs">A4</a></span></div>` : '';
            $('dRel').classList.toggle('hidden', !rel.length && !acc && !dig && !rcp);
            $('dRel').innerHTML = rcp + dig + (rel.length ? `<div class="text-sm font-bold">${__('ورقة فسح')}</div><p class="text-xs text-slate-500">${__('يستلم بها العميل الأصناف من مكان صرفها.')}</p>` + rel.map(r => `<div class="mt-2 flex items-center justify-between gap-2"><span class="min-w-0 text-sm"><b>${esc(r.name)}</b> <span class="text-xs text-slate-500">${esc(r.branch || '')} · ${__('عدد الأصناف :n').replace(':n', r.lines)}</span></span><span class="flex shrink-0 gap-1"><button type="button" data-rel="${esc(r.url)}&format=thermal" class="btn btn-primary !px-3 !py-1 text-xs">${__('حرارية')}</button><a href="${esc(r.url)}&format=a4" target="_blank" class="btn btn-ghost !px-3 !py-1 text-xs">A4</a></span></div>`).join('') + acc : acc);
            if (!fromLink && pays.some(p => p.method === 'cash' && +p.amount > 0)) cashDrawer();
            if (!fromLink) afterSale(data);
            if (SOUNDS) window.prefBeep?.('ok');
            // الطباعة المختارة في نافذة الدفع، مرة واحدة. والنافذة الثانية تظهر فقط حين يلزم ما فيها (ورقة فسح، قسيمة رقمية،
            // سند استلام، نسخة المحاسبة) أو للفاتورة المدفوعة برابط، وإلا تنبيه بالرقم والباقي ويبدأ البيع التالي (طلب حسن 09/12)
            const kind = fromLink ? (AUTO_PRINT ? 'thermal' : 'none') : printKind();
            if (kind === 'thermal') printSale(data);
            else if (kind === 'a4') printFrame(data.a4_url, data.print_format === 'a4' ? data.print_html : null);
            if (kind === 'thermal' && data.digital_url) setTimeout(() => printFrame(data.digital_url + '?print=1'), 2500);
            if (fromLink || rel.length || acc || dig || rcp) return $('done').showModal();
            window.toast?.(__('تم إصدار الفاتورة') + ' \u2066' + data.number + '\u2069 · ' + $('dChange').textContent, 'success');
            focusScan();
        }
        // نوع الطباعة لهذا الصندوق على الجهاز (حرارية، A4، بدون)
        const PK_KEY = 'pos.printKind.' + register;
        const printKind = () => { const v = localStorage.getItem(PK_KEY); return ['thermal', 'a4', 'none'].includes(v) ? v : (AUTO_PRINT ? 'thermal' : 'none'); };
        // مقاس الإيصال الذي سيُطبع بعد الإصدار، فيعود جاهزًا مع رد الإصدار ويُطبع لحظة وصوله بلا طلب ثانٍ (TAS-3643)
        const receiptFormat = () => { const k = printKind(), d = window.PRINT_CFG?.docs?.invoice; return k === 'a4' ? 'a4' : k === 'thermal' && d?.mode !== 'preview' && ['80', '58', 'a4'].includes(d?.format) ? d.format : undefined; };
        const renderPk = () => document.querySelectorAll('#qPr [data-pk]').forEach(b => b.setAttribute('aria-checked', String(b.dataset.pk === printKind())));
        $('qPr').addEventListener('click', e => { const b = e.target.closest('[data-pk]'); if (!b) return; localStorage.setItem(PK_KEY, b.dataset.pk); renderPk(); });
        renderPk();

        // رابط الدفع (TAS-3016): نافذة الرابط بوسيلة إرساله، ومتابعة روابط الصندوق كلها في الخلفية حتى تُحسم،
        // فيكمل الكاشير البيع ويصله تنبيه عند الدفع، ثم ما يحدده إعداد المتجر (الفاتورة بخيارات الطباعة، أو طباعة تلقائية، أو تنبيه فقط)
        const LINKS_URL = `{{ route('pos.pay-links.index', ['register' => $register->id]) }}`, LINK_KNOWN = 'plKnown:' + register;
        let links = [], linkCur = null;
        const linkUrl = (name, id) => ({show: `{{ route('pos.pay-links.show', '__ID__') }}`, send: `{{ route('pos.pay-links.send', '__ID__') }}`, cancel: `{{ route('pos.pay-links.cancel', '__ID__') }}`,resume: `{{ route('pos.pay-links.resume', '__ID__') }}`, discard: `{{ route('pos.pay-links.discard', '__ID__') }}`})[name].replace('__ID__', id);
        const linkKnown = () => { try { return JSON.parse(localStorage.getItem(LINK_KNOWN)) || {}; } catch { return {}; } };
        const viaOf = k => PAY_LINK?.send.find(v => v.key === k);
        const icon = d => `<svg class="size-4 shrink-0" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="${d}"/></svg>`;
        const OK_ICON = icon('m5 12 5 5 9-10'), WARN_ICON = icon('M12 8v5m0 3h.01M10.3 3.9 1.8 18a2 2 0 0 0 1.7 3h17a2 2 0 0 0 1.7-3L13.7 3.9a2 2 0 0 0-3.4 0z');
        // تنفيذ الوسيلة على الجهاز: واتساب يُفتح بالرسالة، والرسالة النصية من الجهاز (إن لم ترسلها المنصة)، والنسخ
        function linkAct(d, via, win) {
            if (via === 'whatsapp') { if (win) { win.location.href = d.pay_link.whatsapp; return true; } const w = window.open(d.pay_link.whatsapp, '_blank'); if (w) w.opener = null; return !!w; }
            if (via === 'sms' && !viaOf('sms')?.auto) { location.href = d.pay_link.sms; return true; }
            if (via === 'copy') { navigator.clipboard?.writeText(d.pay_link.url).catch(() => {}); return true; }
            return true;
        }
        function linkSentLine(d, sent) {
            const ph = esc(d.pay_link.phone || ''), line = $('lwSent');
            const msg = !sent ? [WARN_ICON, __('لم يُرسل بعد. اختر وسيلة الإرسال.')]
                : !sent.ok ? [WARN_ICON, __('تعذّر إرسال الرسالة النصية. أرسله بوسيلة أخرى.')]
                : sent.via === 'sms' ? [OK_ICON, sent.auto ? __('أُرسلت رسالة نصية إلى :p').replace(':p', `<bdi dir="ltr">${ph}</bdi>`) : __('فُتح تطبيق الرسائل بالرابط. اضغط «إرسال» فيه.')]
                : sent.via === 'whatsapp' ? (sent.blocked ? [WARN_ICON, `${__('افتح واتساب لإرسال الرابط:')} <a href="${esc(d.pay_link.whatsapp)}" target="_blank" rel="noopener" class="underline">${__('فتح واتساب')}</a>`] : [OK_ICON, __('فُتح واتساب بالرسالة إلى :p. اضغط «إرسال» فيه.').replace(':p', `<bdi dir="ltr">${ph}</bdi>`)])
                : d.pay_link.direct ? [OK_ICON, __('أرسلت :name رسالة الدفع إلى :p').replace(':name', esc(laterName(d.pay_link.direct))).replace(':p', `<bdi dir="ltr">${ph}</bdi>`)]
                : sent.via === 'qr' ? [OK_ICON, __('اعرض الرمز للعميل ليمسحه ويدفع.')]
                : [OK_ICON, __('نُسخ الرابط. الصقه للعميل.')];
            line.innerHTML = msg.join(''); line.classList.toggle('text-red-700', !sent || !sent.ok); line.classList.toggle('dark:text-red-300', !sent || !sent.ok);
        }
        // عدّاد صلاحية الرابط (TAS-2851) بفرق ساعة الخادم عن الجهاز
        let lwTimer = null;
        function linkCountdown(d) {
            clearInterval(lwTimer);
            const box = $('lwLeft'), open = d.pay_link.state === 'open' && d.pay_link.expires_ts && !d.pay_link.direct; // جلسة تمارا مدتها عندها
            box.classList.toggle('hidden', !open);
            if (!open) return;
            const skew = d.pay_link.now_ts ? d.pay_link.now_ts * 1000 - Date.now() : 0;
            const draw = () => {
                const s = Math.max(0, Math.round((d.pay_link.expires_ts * 1000 - (Date.now() + skew)) / 1000));
                const h = Math.floor(s / 3600), m = Math.floor(s % 3600 / 60), x = s % 60, p = n => String(n).padStart(2, '0');
                box.querySelector('bdi').textContent = (h ? h + ':' + p(m) : m) + ':' + p(x);
                box.classList.toggle('text-red-700', s < 300); box.classList.toggle('dark:text-red-300', s < 300);
                if (!s) clearInterval(lwTimer);
            };
            draw(); lwTimer = setInterval(draw, 1000);
        }
        function linkState(d) {
            const st = d.pay_link.state, b = $('lwState');
            b.textContent = d.pay_link.paying ? __('قيد تأكيد الدفع') : d.pay_link.state_label; b.className = 'badge shrink-0 ' + (st === 'open' ? 'badge-warn' : st === 'paid' ? 'badge-good' : '');
            const err = d.error || linkFailText(d); $('lwErr').textContent = err; $('lwErr').classList.toggle('hidden', !err);
            $('lwCancel').classList.toggle('hidden', st !== 'open' || !!d.pay_link.paying);
            $('lwResume').classList.toggle('hidden', !d.draft); $('lwResume').onclick = () => { $('linkWait').close(); draftResume(d.pay_request_id); };
            linkCountdown(d);
            $('dPayNote').textContent = __('صالح حتى :t. تصدر الفاتورة تلقائيًا بعد نجاح الدفع.').replace(':t', d.pay_link.expires_at);
            $('dPayLink').classList.toggle('hidden', st !== 'open' || !!d.pay_link.direct);
            $('lwTitle').textContent = d.pay_link.direct ? __('الدفع عبر :name').replace(':name', laterName(d.pay_link.direct)) : __('رابط الدفع'); $('lwCancel').textContent = d.pay_link.direct ? __('إلغاء طلب :name').replace(':name', laterName(d.pay_link.direct)) : __('إلغاء الرابط');
        }
        // نافذة الرابط: من الإصدار (مع نتيجة الإرسال) أو من قائمة «روابط الدفع»
        function linkOpen(d, sent) {
            linkCur = d.pay_request_id;
            $('lwRef').textContent = d.reference; $('lwPhone').textContent = d.pay_link.phone || ''; $('lwPhoneSep').classList.toggle('hidden', !d.pay_link.phone); $('lwAmt').textContent = money(d.total);
            $('dPayUrl').value = d.pay_link.url;
            $('dPayNote').textContent = __('صالح حتى :t. تصدر الفاتورة تلقائيًا بعد نجاح الدفع.').replace(':t', d.pay_link.expires_at);
            $('dPayCopy').onclick = async () => { try { await navigator.clipboard.writeText(d.pay_link.url); } catch { $('dPayUrl').select(); document.execCommand('copy'); } window.toast?.(__('نُسخ رابط الدفع.'), 'success'); };
            const via = sent?.via || d.pay_link.via;
            $('lwQr').classList.toggle('hidden', !(via === 'qr' && d.pay_link.qr));
            if (d.pay_link.qr) $('lwQr').querySelector('img').src = d.pay_link.qr;
            else if (via === 'qr' && d.pay_link.state === 'open') fetch(linkUrl('show', d.pay_request_id), {headers: {Accept: 'application/json'}}).then(r => r.ok ? r.json() : null).then(x => {
                if (x?.pay_link.qr && linkCur === d.pay_request_id) { $('lwQr').querySelector('img').src = x.pay_link.qr; $('lwQr').classList.remove('hidden'); }
            }).catch(() => {});
            $('lwVia').innerHTML = (PAY_LINK?.send || []).map(v => `<button type="button" data-via="${v.key}" class="btn ${v.key === via ? 'btn-primary' : 'btn-ghost'} !px-3 !py-1 text-xs">${esc(v.label)}</button>`).join('');
            $('lwVia').querySelectorAll('[data-via]').forEach(b => b.onclick = () => linkResend(d, b.dataset.via, b));
            $('lwTel').classList.toggle('hidden', !!d.pay_link.phone); $('lwTel').value = ''; // رابط بلا جوال (QR أو نسخ): يُكتب للرسالة أو واتساب (TAS-3361)
            linkSentLine(d, sent === undefined ? (d.pay_link.via ? {via: d.pay_link.via, ok: true, auto: !!viaOf(d.pay_link.via)?.auto} : null) : sent);
            linkState(d);
            $('lwCancel').onclick = async () => {
                if (!confirm(__('إلغاء رابط الدفع؟ يبقى الطلب مسودة «لم يتم الدفع» تكمل دفعها بطريقة أخرى.'))) return;
                const r = await post(linkUrl('cancel', d.pay_request_id), {});
                const x = await r.json().catch(() => null);
                if (r.ok) { linkRemember(x.pay_request_id, x.pay_link.state); linkState(x); linkPoll(); }
                else { if (x?.pay_link) linkState(x); flash(errText(x || {}), 'error'); }
            };
            $('linkWait').open || $('linkWait').showModal();
        }
        // إرسال بوسيلة أخرى: واتساب يُفتح فورًا من نقرة الكاشير (قبل الرد) فلا يحجبه المتصفح
        async function linkResend(d, via, btn) {
            const phone = d.pay_link.phone ? null : $('lwTel').value.trim();
            if (['sms', 'whatsapp'].includes(via) && !d.pay_link.phone && phone.replace(/\D/g, '').length < 9) { flash(__('اكتب جوال العميل الذي يصله رابط الدفع.'), 'error'); $('lwTel').focus(); return; }
            const win = via === 'whatsapp' ? window.open('', '_blank') : null;
            if (win) win.opener = null;
            btn.disabled = true;
            try {
                const r = await post(linkUrl('send', d.pay_request_id), phone ? {via, phone} : {via});
                const x = await r.json();
                if (!r.ok) { win?.close(); throw new Error(errText(x)); }
                const done = x.sent.ok ? linkAct(x, via, win) : (win?.close(), true);
                linkOpen(x, {...x.sent, blocked: !done});
            } catch (e) { flash(e.message, 'error'); } finally { btn.disabled = false; }
        }
        // بعد إنشاء الرابط من نافذة الدفع (الرد فيه نتيجة الإرسال)
        function linkCreated(d, win) {
            linkRemember(d.pay_request_id, 'open');
            links = [d, ...links.filter(l => l.pay_request_id !== d.pay_request_id)]; linkRender2();
            const sent = d.sent || null;
            const done = sent?.ok ? linkAct(d, sent.via, win) : (win?.close(), true);
            linkOpen(d, sent ? {...sent, blocked: !done} : null);
            if (sent?.via) localStorage.setItem('plVia', sent.via);
        }
        function linkRemember(id, st) { const k = linkKnown(); k[id] = st; localStorage.setItem(LINK_KNOWN, JSON.stringify(k)); }
        // رابط حُسم بعد أن كان منتظرًا: تنبيه، ثم ما يحدده إعداد المتجر. لا طباعة إلا بفاتورة صدرت بعد نجاح الدفع
        function linkSettled(l) {
            if (l.invoice) {
                if (SOUNDS) beep();
                flash(__('دُفع الرابط :r (:a) وصدرت الفاتورة :n.').replace(':r', '\u2066' + l.code + '\u2069').replace(':a', money(l.total)).replace(':n', '\u2066' + l.invoice.number + '\u2069'), 'success');
                const here = $('linkWait').open && linkCur === l.pay_request_id;
                if (PAY_LINK.after === 'print') { if (here) $('linkWait').close(); printSale(l.invoice); return; }
                if (PAY_LINK.after === 'dialog' && (here || (!document.querySelector('dialog[open]') && !cart.length))) { if (here) $('linkWait').close(); showDone(l.invoice, true); }
                return;
            }
            flash(`\u2066${l.code}\u2069: ${l.pay_link.state_label}${l.error ? ' — ' + l.error : ''}` + (l.draft ? ' — ' + __('بقي مسودة في «روابط الدفع»، أكمل دفعه منها.') : ''), 'warning');
        }
        // العميل لم يستطع الدفع (رفض البنك أو البوابة) والرابط ما زال صالحًا (TAS-3361)
        // retrying = رفض لم يُنهِ الدفعة، والعميل يجرّب بطاقة أخرى في صفحة الدفع نفسها (TAS-3425)
        const linkFailText = l => { const f = l.pay_link?.failed; if (!f) return '';
            return (f.retrying ? __('رُفضت بطاقة العميل (:t) وهو يحاول مرة أخرى: :r').replace(':r', f.reason + ' ' + __('المحاولات الباقية: :n').replace(':n', f.left)) : __('لم يستطع العميل الدفع (:t): :r').replace(':r', f.reason)).replace(':t', f.at); };
        function linkFailNotify(l) {
            const f = l.pay_link?.failed; if (!f) return;
            const seen = JSON.parse(localStorage.getItem('plFails') || '{}'), key = f.key || f.id;
            if (seen[key]) return;
            seen[key] = 1; localStorage.setItem('plFails', JSON.stringify(Object.fromEntries(Object.entries(seen).slice(-50))));
            if (Date.now() / 1000 - f.ts > 1800) return; // رفض قديم: لا تنبيه عند فتح الشاشة
            if (SOUNDS) beep();
            flash(`⁦${l.code}⁩: ${linkFailText(l)}`, 'warning');
        }
        async function linkPoll() {
            let data;
            try { const r = await fetch(LINKS_URL, {headers: {Accept: 'application/json'}}); if (!r.ok) return; data = await r.json(); } catch { return; }
            const known = linkKnown(), next = {};
            links = data.links;
            for (const l of links) {
                const st = l.invoice ? 'paid' : l.pay_link.state;
                next[l.pay_request_id] = st;
                if (st === 'open') linkFailNotify(l);
                if (known[l.pay_request_id] === 'open' && st !== 'open') linkSettled(l);
                if ($('linkWait').open && linkCur === l.pay_request_id) linkState(l);
            }
            for (const [id, st] of Object.entries(known)) if (!(id in next) && st === 'open') next[id] = st; // لم يعد في القائمة بعد (مثل طلب للتو)
            localStorage.setItem(LINK_KNOWN, JSON.stringify(next));
            linkRender2();
        }
        function linkRender2() {
            const open = links.filter(l => !l.invoice && (l.pay_link.state === 'open' || l.draft));
            document.querySelectorAll('[data-link-count]').forEach(b => { b.textContent = open.length; b.classList.toggle('badge-warn', open.length > 0); }); reqTotal();
            $('linksList').innerHTML = links.length ? links.map((l, i) => {
                const st = l.invoice || l.completed ? 'paid' : l.pay_link.state, tone = st === 'open' ? 'badge-warn' : st === 'paid' ? 'badge-good' : '';
                return `<div class="flex flex-wrap items-center justify-between gap-x-3 gap-y-2 rounded-xl border border-slate-200 p-3 dark:border-slate-700" data-link-row="${l.pay_request_id}">
                    <span class="min-w-0"><span class="block whitespace-nowrap font-semibold tabular-nums" dir="ltr">${esc(l.code)}</span><span class="block truncate text-xs text-slate-500">${esc(l.customer || '')}${l.customer ? ' · ' : ''}<bdi dir="ltr">${esc(l.pay_link.phone || '')}</bdi> · ${esc(l.created_at || '')}</span></span>
                    <span class="ms-auto flex shrink-0 items-center gap-2"><span class="tabular-nums">${money(l.total)}</span><span class="badge ${tone}">${esc(l.invoice ? __('مدفوع') : l.pay_link.state_label)}</span>
                    ${l.invoice || l.completed ? `<button type="button" data-link-inv="${i}" class="btn btn-primary !px-3 !py-1 text-xs">${__('الفاتورة')}</button>` : st === 'open' ? `<button type="button" data-link-open="${i}" class="btn btn-ghost !px-3 !py-1 text-xs">${__('فتح')}</button>`
                        : l.draft ? `<button type="button" data-draft-resume="${l.pay_request_id}" class="btn btn-primary !px-3 !py-1 text-xs">${__('إكمال الدفع')}</button><button type="button" data-draft-discard="${l.pay_request_id}" class="btn btn-ghost !px-3 !py-1 text-xs">${__('حذف')}</button>` : ''}</span></div>`;
            }).join('') : `<p class="rounded-xl border border-dashed border-slate-200 p-6 text-center text-sm text-slate-500 dark:border-slate-700">${__('لا توجد روابط دفع على هذا الصندوق.')}</p>`;
            $('linksList').querySelectorAll('[data-link-open]').forEach(b => b.onclick = () => { $('linksDlg').close(); linkOpen(links[+b.dataset.linkOpen]); });
            $('linksList').querySelectorAll('[data-link-inv]').forEach(b => b.onclick = () => { $('linksDlg').close(); showDone(links[+b.dataset.linkInv].invoice || links[+b.dataset.linkInv].completed, true); });
            $('linksList').querySelectorAll('[data-draft-resume]').forEach(b => b.onclick = () => { $('linksDlg').close(); draftResume(+b.dataset.draftResume); });
            $('linksList').querySelectorAll('[data-draft-discard]').forEach(b => b.onclick = () => draftDiscard(+b.dataset.draftDiscard, b));
        }
        // مسودة «لم يتم الدفع» (TAS-3279): يُلغى رابطها، وتعود سلتها كما كانت لتُدفع بأي طريقة (أو برابط جديد)، وتُغلق بفاتورتها
        function draftBadge(x) { draft = x; $('reqBadge').textContent = __('إكمال دفع ') + x.code; $('reqBadge').classList.remove('hidden'); }
        async function draftResume(id) {
            const r = await post(linkUrl('resume', id), {});
            const x = await r.json().catch(() => null);
            if (!r.ok) { flash(errText(x || {}), 'error'); linkPoll(); return; }
            if (cart.length && draft?.id !== id) park(true); // الفاتورة الحالية تُعلّق ولا تضيع
            if (x.cart?.cart) restoreSnap(x.cart);
            else loadRequest({key: null, party_id: x.party_id, items: (x.items || []).map(i => ({...i, price: null}))});
            if (!x.cart?.cart && x.notes) $('note').value = x.notes;
            requestId = null; acceptUrl = null; hold = {};
            draftBadge({id, code: x.code});
            if (PAY_LINK) linkDraft.phone = x.pay_link.phone || ''; // رابط جديد يذهب إلى الجوال نفسه
            linkRemember(id, x.pay_link.state); linkPoll();
            window.toast?.(__('استُعيدت المسودة :r. اختر طريقة الدفع.').replace(':r', '\u2066' + x.code + '\u2069'), 'success');
            focusScan();
        }
        async function draftDiscard(id, btn) {
            if (!confirm(__('حذف المسودة؟ لن تصدر لها فاتورة.'))) return;
            if (btn) btn.disabled = true;
            const r = await post(linkUrl('discard', id), {});
            const x = await r.json().catch(() => null);
            if (r.ok) { if (draft?.id === id) clear(); window.toast?.(__('حُذفت المسودة.'), 'success'); } else flash(errText(x || {}), 'error');
            if (btn) btn.disabled = false;
            linkPoll();
        }
        function payLinks() { linkRender2(); $('linksDlg').open || $('linksDlg').showModal(); linkPoll(); }
        if (new URLSearchParams(location.search).has('draft')) { // «إكمال الدفع» من صفحة الفواتير
            const u = new URL(location.href), id = +u.searchParams.get('draft'); u.searchParams.delete('draft'); history.replaceState(history.state, '', u);
            if (id) draftResume(id);
        }
        if (PAY_LINK) {
            linkPoll();
            setInterval(() => { if (links.some(l => !l.invoice && l.pay_link.state === 'open') || Object.values(linkKnown()).includes('open')) linkPoll(); }, 5000);
            document.addEventListener('visibilitychange', () => { if (!document.hidden) linkPoll(); });
        }

        // جهاز الشبكة المحلي: المتصفح يرسل المبلغ للجهاز قبل الإصدار. الموافقة تبقى على السطر،
        // فلو رُفضت الفاتورة لسبب آخر (المخزون مثلًا) لا يُخصم من العميل مرة ثانية عند إعادة المحاولة
        const localTerm = id => { const t = terminals.find(x => x.id === +id); return t && t.integration === 'integrated' && window.Terminals?.local(t.driver) ? t : null; };
        async function chargeLocal() {
            const st = $('payDlg').open ? $('qTermSt') : $('termSt');
            try {
                for (const p of pays) {
                    const amt = +p.amount || 0, t = p.method === 'card' && amt > 0 ? localTerm(p.payment_terminal_id) : null;
                    if (!t || (p.tx && p.tx.amount === amt && p.tx.terminal === t.id)) continue;
                    if (p.tx) throw new Error(__('وافق الجهاز سابقًا على :x لهذه الدفعة. أعد المبلغ نفسه، أو ألغِ العملية من الجهاز ثم ابدأ فاتورة جديدة.').replace(':x', money(p.tx.amount)));
                    if (t.screen) { await tapRun(p, t, amt); continue; } // نير باي على شاشة العميل: نافذة الانتظار (TAS-4036)
                    st.textContent = __('جارٍ إرسال :x إلى «:y»…').replace(':x', money(amt)).replace(':y', t.name); st.classList.remove('hidden');
                    let r;
                    // شاشة العميل (SoftPOS): زر «إلغاء» ما دام العميل لم يبدأ الدفع
                    const say = m => {
                        st.textContent = `${t.name}: ${m} `;
                        if (!Terminals.waiting()) return;
                        const b = document.createElement('button'); b.type = 'button'; b.className = 'font-semibold underline'; b.textContent = __('إلغاء');
                        b.onclick = async () => { b.disabled = true; const c = await Terminals.cancel().catch(() => null); if (c?.message && c.status === 'pending') st.textContent = c.message; };
                        st.append(b);
                    };
                    try { r = await Terminals.pay(BRIDGE.replace('__T__', t.id), register, amt, say); } catch (e) { throw new Error(e.message || __('تعذّر الاتصال بالخادم.')); }
                    if (!r.approved) throw new Error(__('عملية الشبكة لم تكتمل: ') + (r.message || r.status));
                    p.tx = {uuid: r.uuid, amount: amt, terminal: t.id}; p.reference = r.rrn;
                }
            } finally { st.classList.add('hidden'); }
        }

        // ===== «شبكة — على شاشة العميل» بنير باي (TAS-4036) =====
        // نافذة الانتظار: المبلغ والتعليمات والمرحلة الحية من الشاشة (بانتظار البطاقة، ثم القراءة، ثم البنك) و«إلغاء» قبل أن يبدأ العميل.
        // الموافقة تبقى على الدفعة (p.tx) فلا يُخصم مرتين، وعند الفشل يختار الكاشير: إعادة المحاولة، أو تعديل المبلغ، أو طريقة أخرى
        const TAP_STEP = {waiting: 0, reading: 1, pin: 1, processing: 2};
        const TAP_TEXT = {sent: __('أُرسل المبلغ إلى شاشة العميل. بانتظار أن يبدأ العميل…'), waiting: __('بانتظار أن يقرّب العميل بطاقته…'), reading: __('جارٍ قراءة البطاقة… اطلب من العميل ألا يبعدها.'), pin: __('العميل يُدخل الرقم السري…'), processing: __('بانتظار موافقة البنك…')};
        const TAP_WHY = {cancelled: __('أُلغي الدفع.'), timeout: __('انتهت المهلة قبل أن يدفع العميل.'), declined: __('رُفضت البطاقة.'), failed: __('لم تكتمل العملية.')};
        function tapSteps(cur) {
            document.querySelectorAll('#tapSteps [data-step]').forEach(li => {
                const i = +li.dataset.step;
                li.className = 'rounded-lg border px-1 py-2 ' + (i < cur ? 'border-slate-900 bg-slate-900 text-white dark:border-white dark:bg-white dark:text-slate-900'
                    : i === cur ? 'border-slate-900 font-semibold dark:border-white' : 'border-slate-200 text-slate-400 dark:border-slate-700 dark:text-slate-500');
                li.setAttribute('aria-current', i === cur ? 'step' : 'false');
            });
        }
        function tapBadge(text, kind) { $('tapBadge').textContent = text; $('tapBadge').className = 'badge shrink-0 badge-' + kind; }
        // o.refund: استرداد مرتجع إلى البطاقة نفسها (BUG-5211) برابط بدئه o.url، وبعد الفشل: إعادة المحاولة أو طريقة أخرى
        async function tapRun(p, t, amt, o = {}) {
            const d = $('tapDlg');
            $('tapTitle').textContent = o.refund ? __('الاسترداد إلى البطاقة على شاشة العميل') : __('الدفع بالبطاقة على شاشة العميل');
            $('tapHint').textContent = o.refund ? __('اطلب من العميل أن يقرّب البطاقة التي دفع بها من شاشة العميل.') : __('اطلب من العميل أن يقرّب بطاقته أو جواله من شاشة العميل.');
            $('tapAmount').classList.toggle('hidden', !!o.refund); $('tapFailAct').classList.toggle('grid-cols-3', !o.refund); $('tapFailAct').classList.toggle('grid-cols-2', !!o.refund);
            $('tapAmt').textContent = money(amt); $('tapTerm').textContent = t.terminal_id ? __('نير باي · جهاز :t').replace(':t', t.terminal_id) : t.name;
            $('tapErr').classList.add('hidden'); $('tapWaitAct').classList.remove('hidden'); $('tapFailAct').classList.add('hidden'); $('tapFailAct').classList.remove('grid');
            $('tapHint').classList.remove('hidden'); tapBadge(__('بانتظار العميل'), 'warn'); tapSteps(-1); $('tapSt').textContent = TAP_TEXT.sent;
            const c = $('tapCancel'); c.disabled = false; c.textContent = __('إلغاء');
            // الإلغاء للكاشير في كل مرحلة (BUG-5211): بعد أن يبدأ العميل يُرسل إلى الشاشة فتوقف القراءة
            c.onclick = async () => { c.disabled = true; c.textContent = __('جارٍ الإلغاء…'); const x = await Terminals.cancel().catch(() => null); if (x?.status === 'pending' && x.message) $('tapSt').textContent = x.message; };
            d.oncancel = e => e.preventDefault(); // Esc لا يغلقها أثناء الانتظار
            d.showModal();
            let r;
            try {
                r = await Terminals.pay(o.url || BRIDGE.replace('__T__', t.id), register, amt, (m, x) => {
                    if (x?.resumed) { $('tapSt').textContent = m; return; }
                    const stage = x?.claimed ? (x.stage || 'waiting') : null;
                    tapSteps(stage ? TAP_STEP[stage] : -1);
                    $('tapSt').textContent = stage ? TAP_TEXT[stage] : TAP_TEXT.sent;
                    if (x?.amount) $('tapAmt').textContent = money(x.amount);
                    tapBadge(stage ? (o.refund ? __('جارٍ الاسترداد') : __('العميل يدفع')) : __('بانتظار العميل'), 'warn');
                });
            } catch (e) { r = {status: 'failed', message: e.message || __('تعذّر الاتصال بالخادم.')}; }
            if (r.approved) {
                tapSteps(3); tapBadge(__('تمت الموافقة'), 'good'); $('tapHint').classList.add('hidden');
                $('tapSt').textContent = [r.card_label, r.rrn ? __('رقم العملية') + ' ⁦' + r.rrn + '⁩' : ''].filter(Boolean).join(' · ') || __('تمت الموافقة');
                $('tapWaitAct').classList.add('hidden');
                await new Promise(ok => setTimeout(ok, 900));
                d.close();
                if (o.refund) return r;
                const got = +(r.amount ?? amt);
                p.tx = {uuid: r.uuid, amount: got, terminal: t.id}; p.reference = r.rrn;
                // وافق العميل على مبلغ محاولة سابقة: تُسجَّل دفعة به، والباقي بطريقة أخرى
                if (Math.abs(got - amt) > 0.004) { p.amount = money(got); p.fixed = true; renderPays(); throw new Error(__('وافقت البطاقة على :x من المحاولة السابقة، وسُجّلت دفعة به. أكمل الباقي.').replace(':x', money(got))); }
                return;
            }
            tapBadge(o.refund ? __('لم يتم الاسترداد') : __('لم يتم الدفع'), 'bad'); $('tapHint').classList.add('hidden');
            $('tapSt').textContent = '';
            $('tapErr').textContent = (TAP_WHY[r.status] || TAP_WHY.failed) + (r.message && r.message !== TAP_WHY[r.status] ? ' ' + r.message : '');
            $('tapErr').classList.remove('hidden'); $('tapWaitAct').classList.add('hidden'); $('tapFailAct').classList.remove('hidden'); $('tapFailAct').classList.add('grid');
            $('tapRetry').focus();
            const choice = await new Promise(ok => { $('tapRetry').onclick = () => ok('retry'); $('tapAmount').onclick = () => ok('amount'); $('tapOther').onclick = () => ok('other'); d.oncancel = e => { e.preventDefault(); ok('other'); }; });
            d.close();
            const err = new Error((o.refund ? __('لم يتم الاسترداد على شاشة العميل: ') : __('لم يتم الدفع على شاشة العميل: ')) + $('tapErr').textContent); err.tap = choice; throw err;
        }
        // بعد الفشل: إعادة المحاولة بالمبلغ نفسه، أو مبلغ أقل بالبطاقة (والباقي بطريقة أخرى)، أو اختيار طريقة أخرى
        function tapAfter(choice) {
            if (!$('payDlg').open || !choice) return;
            if (choice === 'retry') return setTimeout(() => $('payForm').requestSubmit(), 0);
            if (choice === 'amount') {
                const row = split ? [...document.querySelectorAll('#pays input[data-f="amount"]')].find(el => isScreenT(pays[+el.dataset.p]?.payment_terminal_id)) : null;
                if (!split) qMethod('screen');
                $('qErr').textContent = __('اكتب المبلغ الذي يدفعه العميل بالبطاقة، والباقي يُدفع بطريقة أخرى.'); $('qErr').classList.remove('hidden');
                const f = row || $('qCardAmt'); f.focus(); f.select?.();
                return;
            }
            qListOpen(true); $('qPick').focus();
        }
        // حالة الطريقة من الخادم مع كل إرسال لشاشة العميل: الشاشة اتصلت أو انقطعت، أو NFC تغيّر
        function screenCardSync(x) {
            if (!SCREEN_CARD) return;
            SCREEN_CARD.off = x ? x.off : __('لا توجد شاشة عميل مربوطة بهذا الصندوق.');
            if (x?.id && !SCREEN_CARD.id) { SCREEN_CARD.id = x.id; SCREEN_CARD.terminal_id = x.terminal_id; terminals.push(SCREEN_CARD); $('qTerm').add(new Option(SCREEN_CARD.name, x.id)); }
            if ($('payDlg').open) { qPickRender(); if (qm === 'screen' && qOff(QMx('screen')) && !split) qMethod('cash'); }
        }

        // يرجّع سبب منع البيع بدون اتصال (أو null لو مسموح)
        function offlineBlock() {
            const lead = __('لا يوجد اتصال بالخادم. ');
            if (requestId) return lead + (requestId.startsWith('w') ? __('تسليم الطلب الإلكتروني') : requestId.startsWith('q') ? __('إقفال أمر البيع') : __('طلب الفاتورة من الموظف')) + __(' يحتاج إلى اتصال — علّقه وأكمله لاحقًا.');
            const bad = pays.filter(p => (+p.amount || 0) > 0 && !OFFLINE_OK.includes(p.method));
            if (bad.length) return lead + __('العربون والنقاط وبطاقات الهدايا تحتاج إلى اتصال. ادفع نقدًا أو بالشبكة.');
            if (pays.some(p => p.method === 'card' && (+p.amount || 0) > 0 && integrated(p.payment_terminal_id))) return lead + __('جهاز الشبكة المربوط يحتاج إلى اتصال — اختر جهازًا يدويًا واكتب رقم الموافقة.');
            if (pays.some(p => p.method === 'credit' && (+p.amount || 0) > 0) && !$('party').value) return lead + __('البيع الآجل يتطلب اختيار عميل.');
            const t = totals().total, paid = pays.reduce((s, p) => s + (+p.amount || 0), 0);
            if (paid - t < -0.009) return lead + __('المدفوع أقل من الإجمالي.');
            return null;
        }

        // ===== الطابور على الجهاز =====
        const QKEY = 'pos.queue.' + register, SKEY = 'pos.offseq.' + register, DKEY = 'pos.synced.' + register;
        const queue = () => { try { return JSON.parse(localStorage.getItem(QKEY) || '[]'); } catch { return []; } };
        // تطبيق سطح المكتب ينسخ الطابور إلى ملف على الجهاز، ويعيده إن فرغ التخزين المحلي (مسح الكاش أو إعادة الربط)
        const DESK_Q = window.sabeelDesktop?.queue;
        const saveQueue = q => { const j = JSON.stringify(q); localStorage.setItem(QKEY, j); DESK_Q?.save(QKEY, j); renderNet(); };
        // الهيئة تطلب الإبلاغ عن الفاتورة المبسطة خلال 24 ساعة من البيع: تنبيه من 12 ساعة، وتحذير من 20
        const ZATCA_WARN_H = 12, ZATCA_LATE_H = 20;
        const oldestHours = q => q.length ? Math.floor((Date.now() - Math.min(...q.map(x => Date.parse(x.at) || Date.now()))) / 3600000) : 0;
        const synced = () => { try { return JSON.parse(localStorage.getItem(DKEY) || '[]'); } catch { return []; } };
        const PAY_NAMES = {cash: __('نقد'), card: __('شبكة'), transfer: __('تحويل'), credit: __('على الحساب')};
        let lastOff = null;

        // أرقام فواتير محجوزة لهذا الجهاز (BUG-5335): يأخذها وهو متصل، فإن انقطع الاتصال صدرت الفاتورة الضريبية المبسطة
        // برقمها النهائي ورمز QR وطُبعت فورًا، ثم تُسجَّل بالرقم نفسه وتُرفع إلى الهيئة عند المزامنة
        const NKEY = 'pos.offnums.' + register, UKEY = 'pos.offused.' + register;
        const DEVICE = localStorage.getItem('pos.device') || (() => { const d = uuid(); localStorage.setItem('pos.device', d); return d; })();
        const jget = k => { try { return JSON.parse(localStorage.getItem(k) || '[]'); } catch { return []; } };
        // المستخدم على الجهاز ولم يصل الخادم بعد لا يُعاد استخدامه، ولو رجع في قائمة الخادم
        const numPool = () => { const used = new Set([...jget(UKEY), ...queue().map(x => x.number).filter(Boolean)]); return jget(NKEY).filter(n => !used.has(n)); };
        let numLoading = false;
        async function refillNumbers(force = false) {
            if (numLoading || authLost || (!force && numPool().length >= 10)) return;
            numLoading = true;
            try {
                const r = await post(`{{ route('pos.offline-numbers', $register) }}`, {device: DEVICE}, 15000);
                if (r.ok) { const d = await r.json(); if (Array.isArray(d.numbers)) { localStorage.setItem(NKEY, JSON.stringify(d.numbers)); } }
            } catch {} finally { numLoading = false; }
        }
        const markUsed = n => { if (n) localStorage.setItem(UKEY, JSON.stringify([n, ...jget(UKEY).filter(x => x !== n)].slice(0, 200))); };
        const unmarkUsed = n => localStorage.setItem(UKEY, JSON.stringify(jget(UKEY).filter(x => x !== n)));

        function saveOffline(body) {
            const t = totals(), paid = pays.reduce((s, p) => s + (+p.amount || 0), 0);
            // العداد قد يضيع مع التخزين المحلي (انقطاع الكهرباء)، فيُكمل من أكبر رقم معروف على الجهاز ولا يتكرر المرجع
            const seqOf = r => +(String(r).match(/-(\d+)$/)?.[1] || 0);
            const seq = Math.max(+localStorage.getItem(SKEY) || 0, ...queue().map(x => seqOf(x.ref)), ...synced().map(x => seqOf(x.ref))) + 1; localStorage.setItem(SKEY, seq);
            // الفاتورة المبسطة تصدر برقمها النهائي؛ والضريبية (لعميل له رقم ضريبي) تحتاج اعتماد الهيئة قبل إصدارها فتبقى إيصالًا مؤقتًا
            const number = body.type !== 'standard' ? numPool()[0] || null : null;
            const at = new Date(Math.floor(Date.now() / 1000) * 1000).toISOString(); // الثانية نفسها في الفاتورة المطبوعة ورمزها وعلى الخادم
            const r2 = v => Math.round(v * 100) / 100;
            const entry = {
                uuid: body.client_uuid, ref: `OFF-${register}-${String(seq).padStart(4, '0')}`, number, at,
                body: {...body, offline_at: at, offline_number: number || undefined, expected_total: r2(t.total)},
                total: r2(t.total), vat: r2(t.vat), change: Math.max(0, paid - t.total), party: $('party').value ? $('party').selectedOptions[0].textContent.split(' · ')[0] : '',
                cashier: @json(auth()->user()->name),
                lines: cart.map(l => ({n: l.name + (l.mods?.length ? ' (' + modsText(l.mods) + ')' : '') + (l.unit ? ' — ' + l.unit : ''), q: +l.qty, t: line(l).total})),
                pays: pays.filter(p => (+p.amount || 0) > 0).map(p => ({m: p.method, a: +p.amount, r: p.reference || ''})),
                status: 'pending', error: null,
            };
            const q = queue(); q.push(entry);
            try { saveQueue(q); } catch { const box = $('payDlg').open ? $('qErr') : $('err'); box.textContent = __('ذاكرة الجهاز ممتلئة — لم تُحفظ الفاتورة.'); box.classList.remove('hidden'); return; }
            markUsed(number);
            lastOff = entry;
            if (entry.pays.some(p => p.m === 'cash')) cashDrawer();
            afterSale({number: number || entry.ref, total: entry.total, change_due: entry.change});
            const change = entry.change > 0 ? __('الباقي للعميل: ') + money(entry.change) : __('الإجمالي ') + money(entry.total);
            // كالبيع المتصل: الفاتورة تُطبع مباشرة بخيار الطباعة المحدد ويبدأ البيع التالي
            if (number && printKind() !== 'none') {
                printReceipt(entry);
                if (SOUNDS) window.prefBeep?.('ok');
                window.toast?.(__('تم إصدار الفاتورة') + ' \u2066' + number + '\u2069 · ' + change + ' · ' + __('تُرفع إلى الهيئة عند عودة الاتصال'), 'success');
                return focusScan();
            }
            $('oNum').textContent = number || entry.ref;
            $('oChange').textContent = change;
            $('oHint').textContent = number ? __('فاتورة ضريبية مبسطة برقمها ورمز QR، تُرفع إلى الهيئة تلقائيًا عند عودة الاتصال.') : __('تأخذ رقمها الضريبي تلقائيًا فور عودة الاتصال. يحتوي الإيصال المؤقت على رقم المرجع لطلب الفاتورة لاحقًا.');
            $('oPrintText').textContent = number ? (TAX_FREE ? __('طباعة الفاتورة') : __('طباعة الفاتورة الضريبية')) : __('إيصال مؤقت');
            $('offDone').showModal();
        }

        // الفاتورة الحرارية 80مم التي تصدر دون اتصال: فاتورة ضريبية مبسطة برقمها النهائي ورمز QR (وسوم الهيئة 1-5) إن كان لها رقم
        // محجوز (BUG-5335)، وإلا إيصال مؤقت. تُطبع من الصفحة نفسها (عنصر للطباعة فقط) لا من نافذة منبثقة يحجبها المتصفح (BUG-3705)،
        // وبمقاس الإيصال نفسه: صفحة 80 ملم والمحتوى في وسطها داخل رأس الطابعة، وتطبيق سطح المكتب يقرأ المقاس من data-print-page
        const ksaStamp = iso => { const k = Object.fromEntries(new Intl.DateTimeFormat('en-GB', {timeZone: 'Asia/Riyadh', year: 'numeric', month: '2-digit', day: '2-digit', hour: '2-digit', minute: '2-digit', second: '2-digit', hourCycle: 'h23'}).formatToParts(new Date(iso)).map(x => [x.type, x.value])); return `${k.year}-${k.month}-${k.day}T${k.hour}:${k.minute}:${k.second}`; };
        function offlineQr(e) {
            if (TAX_FREE || !e.number || !window.zatcaQr) return '';
            try { return window.zatcaQr([SHOP.name, SHOP.vat || '', SHOP.phase2 ? ksaStamp(e.at) : e.at.slice(0, 19) + 'Z', e.total.toFixed(2), e.vat.toFixed(2)]).svg; } catch { return ''; }
        }
        function printReceipt(e) {
            if (!e) return;
            const d = new Intl.DateTimeFormat('en-GB', {timeZone: TZ, dateStyle: 'short', timeStyle: 'short'}).format(new Date(e.at));
            document.getElementById('offRcpt')?.remove(); document.getElementById('offRcptCss')?.remove();
            const css = document.createElement('style'); css.id = 'offRcptCss';
            css.textContent = `#offRcpt{position:absolute;inset-inline-start:-9999px;top:0;width:72mm;box-sizing:border-box;padding:2mm 4.5mm;background:#fff;color:#000;font-family:'Cairo',system-ui,sans-serif;font-size:12px;direction:rtl}
                #offRcpt h1{font-size:15px;text-align:center;margin:0} #offRcpt .c{text-align:center} #offRcpt .muted{font-size:11px} #offRcpt table{width:100%;border-collapse:collapse}
                #offRcpt td{padding:2px 0;vertical-align:top} #offRcpt .n{text-align:left;white-space:nowrap;font-variant-numeric:tabular-nums} #offRcpt hr{border:0;border-top:1px dashed #000;margin:6px 0}
                #offRcpt .box{border:1px solid #000;padding:4px;text-align:center;font-weight:700;margin:6px 0} #offRcpt .big{font-size:15px;font-weight:700} #offRcpt .qr svg{width:30mm;height:30mm;display:block;margin:4px auto 0}
                @media print{html,body{width:80mm!important;min-width:0!important;margin:0!important;background:#fff!important} body>*:not(#offRcpt){display:none!important}
                #offRcpt{position:static;margin:0 4mm}}`;
            const r = document.createElement('div'); r.id = 'offRcpt';
            const rows = e.lines.map(l => `<tr><td>${esc(l.n)}<div class="muted" dir="ltr" style="text-align:right">× ${l.q}</div></td><td class="n">${money(l.t)}</td></tr>`).join('');
            // الإيصال الحراري يُطبع بالعربية دائمًا كما يطبعه الخادم (BUG-3685)
            const paid = e.pays.map(p => `<tr><td>${(e.number ? {cash: 'نقد', card: 'شبكة', transfer: 'تحويل', credit: 'على الحساب'}[p.m] : PAY_NAMES[p.m]) || p.m}${p.r ? ' · ' + esc(p.r) : ''}</td><td class="n">${money(p.a)}</td></tr>`).join('') + (e.change > 0 ? `<tr><td>${__('الباقي')}</td><td class="n">${money(e.change)}</td></tr>` : '');
            if (e.number) { // الفاتورة نفسها كما يطبعها الخادم: البائع ورقمه الضريبي، والرقم والتاريخ، والأصناف، والضريبة، ورمز الهيئة
                r.innerHTML = (SHOP.brand ? `<h1>${esc(SHOP.brand)}</h1><div class="c muted">${esc(SHOP.name)}</div>` : `<h1>${esc(SHOP.name)}</h1>`)
                    + `<div class="c">${esc(SHOP.place)}</div>${SHOP.address ? `<div class="c muted">${esc(SHOP.address)}</div>` : ''}${!TAX_FREE && SHOP.vat ? `<div class="c">الرقم الضريبي: <span dir="ltr">${esc(SHOP.vat)}</span></div>` : ''}
                    <div class="box">${TAX_FREE ? 'فاتورة' : 'فاتورة ضريبية مبسطة'}</div>
                    <table><tr><td>رقم</td><td class="n">${esc(e.number)}</td></tr><tr><td>التاريخ</td><td class="n">${esc(new Intl.DateTimeFormat('sv-SE', {timeZone: TZ, year: 'numeric', month: '2-digit', day: '2-digit', hour: '2-digit', minute: '2-digit', hourCycle: 'h23'}).format(new Date(e.at)))}</td></tr>
                    ${e.cashier ? `<tr><td>الكاشير</td><td style="text-align:left">${esc(e.cashier)}</td></tr>` : ''}${e.party ? `<tr><td>العميل</td><td style="text-align:left">${esc(e.party)}</td></tr>` : ''}</table><hr>
                    <table>${rows}</table><hr>
                    <table>${TAX_FREE ? '' : `<tr><td>قبل الضريبة</td><td class="n">${money(e.total - e.vat)}</td></tr><tr><td>ضريبة القيمة المضافة</td><td class="n">${money(e.vat)}</td></tr>`}
                    <tr class="big"><td>الإجمالي</td><td class="n">${money(e.total)}</td></tr>${paid}</table>
                    ${offlineQr(e) ? `<div class="qr">${offlineQr(e)}</div>` : ''}`;
            } else {
                r.innerHTML = `<h1>${esc(SHOP.name)}</h1><div class="c muted">${esc(SHOP.place)}</div>
                    <div class="box">${__('إيصال مؤقت — بيع بدون اتصال')}</div>
                    <div class="c"><b dir="ltr">${esc(e.ref)}</b></div><div class="c muted" dir="ltr">${esc(d)}</div>${e.party ? `<div class="c">${__('العميل:')} ${esc(e.party)}</div>` : ''}<hr>
                    <table>${rows}</table><hr>
                    <table>${TAX_FREE ? '' : `<tr><td>${__('الضريبة (مشمولة)')}</td><td class="n">${money(e.vat)}</td></tr>`}<tr class="big"><td>${__('الإجمالي')}</td><td class="n">${money(e.total)}</td></tr>${paid}</table><hr>
                    <p class="c muted">${__('هذا ليس فاتورة ضريبية. تصدر الفاتورة الضريبية برقمها ورمز QR تلقائيًا عند عودة الاتصال، واطلبها من الفرع بالرقم أعلاه.')}</p>`;
            }
            document.head.append(css); document.body.append(r);
            const root = document.documentElement, prevPage = root.dataset.printPage, h = Math.ceil(r.offsetHeight * 25.4 / 96) + 4;
            css.append(`@page{size:80mm ${h}mm;margin:0}`);
            root.dataset.printPage = '80x' + h;
            // التنظيف بعد الطباعة: تطبيق سطح المكتب يطبع الصفحة بعد عودة window.print، فلا يُزال الإيصال قبل afterprint
            const done = () => { r.remove(); css.remove(); if (prevPage === undefined) delete root.dataset.printPage; else root.dataset.printPage = prevPage; };
            addEventListener('afterprint', done, {once: true});
            setTimeout(() => document.getElementById('offRcpt') === r && done(), 120000);
            window.print();
        }

        // ===== حالة الاتصال والمزامنة =====
        // authLost: الخادم يرد لكن الجلسة انتهت (انقطاع طويل أو دخول من جهاز آخر): لا مزامنة حتى يدخل الكاشير من جديد،
        // والطابور يبقى على الجهاز ويُرفع بعد الدخول (صفحة الدخول تعيده إلى هذا الصندوق)
        let online = true, syncing = false, authLost = false;
        function setAuth(v) { if (authLost !== v) { authLost = v; renderNet(); } }
        function setNet(v) { if (online !== v) { online = v; renderNet(); if (v) syncNow(); } }
        function renderNet() {
            const q = queue(), failed = q.filter(x => x.status === 'failed').length, b = $('netBadge');
            if (!b) return;
            const age = oldestHours(q), late = age >= ZATCA_LATE_H || (authLost && q.length > 0);
            b.className = 'badge items-center gap-1.5 whitespace-nowrap ' + (online && !q.length ? 'hidden ' : 'inline-flex ') + (failed || late ? ' bg-rose-100 text-rose-700 dark:bg-rose-900/40 dark:text-rose-300' : online ? ' bg-slate-100 text-slate-700 dark:bg-slate-800 dark:text-slate-200' : ' bg-slate-900 text-white dark:bg-white dark:text-slate-900');
            const parts = [
                authLost && q.length ? __('سجّل الدخول لرفع :n فاتورة').replace(':n', q.length) : '',
                online ? '' : __('بدون اتصال'),
                q.length && !authLost ? `${syncing ? __('مزامنة') : __('على الجهاز')} ${q.length}` : '',
                failed ? `${failed} ${__('تحتاج مراجعة')}` : '',
                age >= ZATCA_WARN_H ? __('أقدمها منذ :h ساعة').replace(':h', age) : '',
            ];
            b.innerHTML = `<span class="size-2 rounded-full ${online ? 'bg-emerald-500' : 'bg-current'} ${syncing ? 'animate-pulse' : ''}"></span>` + parts.filter(Boolean).join(' · ');
            if ($('syncDlg').open) renderSync();
        }
        function renderSync() {
            const q = queue(), ok = synced();
            const age = oldestHours(q);
            $('sState').textContent = (online ? __('متصل بالخادم.') : __('لا يوجد اتصال — البيع النقدي والشبكة اليدوية يُحفظ هنا ويتزامن تلقائيًا.')) + (DESK_Q ? __(' الفواتير محفوظة على هذا الجهاز، ومعها نسخة احتياطية في التطبيق.') : __(' الفواتير محفوظة في متصفح هذا الجهاز فقط.'));
            $('sZatca').textContent = age >= ZATCA_WARN_H ? __('أقدم فاتورة على الجهاز بيعت منذ :h ساعة. الهيئة تطلب الإبلاغ عن الفاتورة المبسطة خلال 24 ساعة من البيع، فصِل الجهاز بالإنترنت لرفعها.').replace(':h', age) : '';
            $('sZatca').classList.toggle('hidden', age < ZATCA_WARN_H);
            $('sLogin').classList.toggle('hidden', !(authLost && q.length));
            $('syncList').innerHTML = (q.length ? q.map((e, i) => `<div class="rounded-xl border p-3 text-sm ${e.status === 'failed' ? 'border-rose-300 dark:border-rose-800' : 'border-slate-200 dark:border-slate-700'}">
                    <div class="flex items-center justify-between gap-2"><b dir="ltr">${esc(e.number || e.ref)}</b><span class="tabular-nums font-bold">${money(e.total)}</span></div>
                    <div class="mt-0.5 text-xs text-slate-500"><bdi dir="ltr">${new Intl.DateTimeFormat('en-GB', {timeZone: TZ, dateStyle: 'short', timeStyle: 'short'}).format(new Date(e.at))}</bdi> · ${e.lines.length} ${__('صنف')}${e.party ? ' · ' + esc(e.party) : ''} · ${e.pays.map(p => PAY_NAMES[p.m] || p.m).join(' + ')}</div>
                    ${e.status === 'failed' ? `<div class="mt-2 rounded-lg bg-rose-50 p-2 text-xs text-rose-700 dark:bg-rose-950 dark:text-rose-300">${esc(e.error)}</div>` : ''}
                    <div class="mt-2 flex flex-wrap gap-2"><button type="button" class="btn btn-ghost !px-2 !py-1 text-xs" data-qprint="${i}">${e.number ? __('إعادة طباعة الفاتورة') : __('إيصال مؤقت')}</button>
                    ${e.status === 'failed' ? `<button type="button" class="btn btn-ghost !px-2 !py-1 text-xs" data-qretry="${i}">${__('إعادة المحاولة')}</button><button type="button" class="btn btn-ghost !px-2 !py-1 text-xs text-rose-600" data-qdel="${i}">${__('حذف من الجهاز')}</button>` : `<span class="self-center text-xs text-slate-500">${__('بانتظار المزامنة')}</span>`}</div>
                </div>`).join('') : `<p class="py-4 text-center text-sm text-slate-500">${__('لا توجد فواتير بانتظار المزامنة.')}</p>`)
                + (ok.length ? `<div class="pt-2 text-xs font-medium text-slate-500">${__('تمت مزامنتها مؤخرًا')}</div>` + ok.slice(0, 8).map((x, i) => `<div class="flex items-center gap-2 rounded-lg px-3 py-1.5 text-sm hover:bg-slate-50 dark:hover:bg-slate-800"><a href="${x.url}" class="flex min-w-0 flex-1 items-center justify-between gap-2">${(x.off || x.ref) !== x.number ? `<span dir="ltr" class="text-slate-500">${esc(x.off || x.ref)}</span><span aria-hidden="true">←</span>` : ''}<b dir="ltr">${esc(x.number)}</b></a>${x.print ? `<button type="button" class="btn btn-ghost !px-2 !py-1 text-xs" data-sprint="${i}">${TAX_FREE ? __('الفاتورة') : __('الفاتورة الضريبية')}</button>` : ''}</div>`).join('') : '');
            $('syncBtn').disabled = syncing || authLost || !q.some(x => x.status === 'pending');
        }
        $('syncList').addEventListener('click', ev => {
            const q = queue(), t = ev.target.closest('button'); if (!t) return;
            if (t.dataset.qprint) printReceipt(q[+t.dataset.qprint]);
            // بعد المزامنة: الفاتورة الضريبية برقمها من الخادم ورمز QR الموقّع، بدل الإيصال المؤقت
            if (t.dataset.sprint) { const x = synced()[+t.dataset.sprint]; if (x?.print) lfeenPrint('invoice', x.print, {title: __('فاتورة :n').replace(':n', x.number)}); }
            if (t.dataset.qretry) { q[+t.dataset.qretry].status = 'pending'; q[+t.dataset.qretry].error = null; saveQueue(q); syncNow(); }
            if (t.dataset.qdel && confirm(__('حذف الفاتورة من الجهاز؟ لن تُسجَّل في النظام — سجّلها يدويًا إذا بِيعت فعلًا.'))) { q.splice(+t.dataset.qdel, 1); saveQueue(q); }
        });

        // يرسل الطابور بالترتيب. 422 = تحتاج مراجعة (تبقى وتكمل اللي بعدها)، الشبكة/الخادم = نوقف ونعيد بعدين
        async function syncNow() {
            if (syncing || authLost || !queue().some(x => x.status === 'pending')) return;
            syncing = true; renderNet();
            try {
                for (const e of queue().filter(x => x.status === 'pending')) {
                    let res;
                    try { res = await post(`{{ route('pos.store') }}`, e.body, 20000); } catch { setNet(false); break; }
                    if (res.status === 419 && await refreshCsrf()) { try { res = await post(`{{ route('pos.store') }}`, e.body, 20000); } catch { setNet(false); break; } }
                    if (res.status === 401 || res.status === 419) { setAuth(true); flash(__('انتهت الجلسة — سجّل الدخول من جديد لإكمال المزامنة')); break; }
                    if (res.status >= 500 || res.status === 429) { break; }
                    setNet(true);
                    const data = await res.json().catch(() => ({}));
                    const q = queue(), k = q.findIndex(x => x.uuid === e.uuid);
                    if (k < 0) continue;
                    if (res.ok) {
                        q.splice(k, 1);
                        localStorage.setItem(DKEY, JSON.stringify([{ref: e.ref, off: e.number, number: data.number, url: data.show_url, print: data.print_url}, ...synced()].slice(0, 30)));
                    } else { q[k].status = 'failed'; q[k].error = errText(data); }
                    saveQueue(q);
                }
            } finally { syncing = false; renderNet(); }
            if (online) refillNumbers();
        }
        async function refreshCsrf() {
            try {
                const r = await fetch(`{{ route('pos.ping') }}`, {headers: {'Accept': 'application/json'}, cache: 'no-store'});
                if (r.status === 401) { setAuth(true); return false; }
                if (!r.ok) return false;
                csrf = (await r.json()).csrf; setAuth(false); return true;
            } catch { return false; }
        }
        async function ping() {
            if (online && !queue().some(x => x.status === 'pending')) return;
            const ok = await refreshCsrf(); setNet(ok || authLost); if (ok) syncNow();
        }
        addEventListener('online', ping);
        addEventListener('offline', () => setNet(false));
        setInterval(ping, 20000);
        addEventListener('beforeunload', ev => { if (queue().some(x => x.status === 'pending') && !online) { ev.preventDefault(); ev.returnValue = ''; } });
        // الطابور فارغ هنا وله نسخة في تطبيق سطح المكتب: تُستعاد ثم تُزامن (الخادم يرفض التكرار بـ client_uuid)
        if (DESK_Q && !queue().length) DESK_Q.load(QKEY).then(j => {
            let b; try { b = JSON.parse(j || '[]'); } catch { return; }
            if (Array.isArray(b) && b.length && !queue().length) { localStorage.setItem(QKEY, j); renderNet(); ping(); }
        }).catch(() => {});
        if ('serviceWorker' in navigator) navigator.serviceWorker.register('/pos-sw.js', {scope: '/pos'}).catch(() => {}); // تفتح الشاشة من الكاش لو انقطع الاتصال (https أو localhost فقط)
        $('oPrint').addEventListener('click', () => printReceipt(lastOff));
        refillNumbers(true); // أرقام الفواتير دون اتصال جاهزة على الجهاز قبل أي انقطاع، وبآخر شكل من الخادم
        const syncDlg = () => { renderSync(); $('syncDlg').showModal(); if (online) syncNow(); else ping(); };

        // ===== حقول طريقة الدفع ومرفقاتها (كما حددها المالك في «طرق الدفع») =====
        const NO_REQ = {fields: [], attachments: []};
        const reqOf = p => (p.method === 'card' ? terminals.find(t => t.id === +p.payment_terminal_id)?.req : p.method === 'transfer' ? accounts.find(a => a.id === +p.financial_account_id)?.req : p.method === 'cash' ? CASH_REQ : null) || NO_REQ;
        const REQ_IN = {date: 'type="date" dir="ltr"', phone: 'type="tel" dir="ltr" inputmode="tel" maxlength="14" placeholder="05xxxxxxxx"', last4: 'dir="ltr" inputmode="numeric" maxlength="4"', id: 'dir="ltr" inputmode="numeric" maxlength="10"', text: 'dir="auto" maxlength="100"'};
        const CLIP = '<svg class="size-4 shrink-0" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><path d="M21 11.5l-8.5 8.5a5 5 0 01-7-7l9-9a3.5 3.5 0 015 5l-9 9a2 2 0 01-3-3l8-8"/></svg>';
        // حقول الدفعة p ومرفقاتها (scope = q لنافذة الدفع أو رقم الدفعة في التقسيم). المرجع للشبكة والتحويل حقل ثابت في النافذة، وللنقد يُرسم هنا
        function reqHtml(req, p, scope, small = false) {
            const ref = p.method === 'cash' || small;
            return req.fields.filter(f => ref || f.key !== 'reference').map(f => { const v = f.key === 'reference' ? p.reference : p.details?.[f.key];
                // نوع البطاقة (TAS-4134): شرائح اختيار بتصميم النظام، لا قائمة الجهاز
                if (f.input === 'card_scheme') return `<div class="${small ? '' : 'col-span-2'}" role="radiogroup" aria-label="${esc(f.label)}">${small ? '' : `<div class="label">${esc(f.label)}${f.required ? ' <span class="text-rose-500">*</span>' : ''}</div>`}<div class="flex flex-wrap gap-1.5">`
                    + (f.options || []).map(o => `<label class="cursor-pointer"><input type="radio" class="peer sr-only" name="rq-${scope}-${f.key}" data-rq="${scope}" data-d="${f.key}" value="${esc(o.value)}" ${v === o.value ? 'checked' : ''}><span class="block rounded-lg border border-slate-300 ${small ? 'px-2 py-0.5 text-xs' : 'px-3 py-1.5 text-sm'} peer-checked:border-slate-900 peer-checked:bg-slate-900 peer-checked:text-white peer-focus-visible:ring-2 peer-focus-visible:ring-slate-400 dark:border-slate-600 dark:peer-checked:border-white dark:peer-checked:bg-white dark:peer-checked:text-slate-900">${esc(o.label)}</span></label>`).join('') + '</div></div>';
                return small
                    ? `<input data-rq="${scope}" data-d="${f.key}" class="input w-36 !py-1 text-sm" ${REQ_IN[f.input] || REQ_IN.text} placeholder="${esc(f.label)}${f.required ? ' *' : ''}" aria-label="${esc(f.label)}" value="${esc(v || '')}">`
                    : `<div class="${req.fields.length === 1 ? 'col-span-2' : ''}"><label class="label" for="rq-${scope}-${f.key}">${esc(f.label)}${f.required ? ' <span class="text-rose-500">*</span>' : ''}</label><input id="rq-${scope}-${f.key}" data-rq="${scope}" data-d="${f.key}" class="input" autocomplete="off" ${REQ_IN[f.input] || REQ_IN.text} value="${esc(v || '')}"></div>`; }).join('')
              + req.attachments.map(a => { const got = p.attachments?.[a.key];
                return `<label class="${small ? '' : 'col-span-2 '}flex cursor-pointer items-center gap-2 rounded-xl border border-dashed ${got ? 'border-emerald-500 text-emerald-700 dark:text-emerald-400' : 'border-slate-300 text-slate-600 hover:border-slate-500 dark:border-slate-600 dark:text-slate-300'} px-3 ${small ? 'py-1 text-xs' : 'py-2.5 text-sm'}">
                    <input type="file" class="sr-only" accept="image/*,application/pdf" data-rq="${scope}" data-a="${a.key}">${CLIP}
                    <span class="min-w-0 flex-1 truncate">${got ? esc(a.label) + ': ' + esc(got.name) : esc(a.label) + (a.required ? ' <span class="text-rose-500">*</span>' : ' <span class="text-xs text-slate-400">(' + __('اختياري') + ')</span>')}</span>
                    <span class="shrink-0 text-xs ${got ? '' : 'text-slate-400'}">${got ? '✓ ' + __('تغيير') : __('صورة أو PDF')}</span>
                </label>`; }).join('');
        }
        // أول نقص في الدفعة: المرجع (إلا الجهاز المربوط فيرجعه بنفسه) ثم الحقول ثم المرفقات (دون اتصال تُكمل لاحقًا)
        function reqMissing(p) {
            const req = reqOf(p), linked = p.method === 'card' && terminals.find(t => t.id === +p.payment_terminal_id)?.integration === 'integrated';
            for (const f of req.fields) {
                const v = f.key === 'reference' ? p.reference : p.details?.[f.key];
                if (f.required && !String(v || '').trim() && !(f.key === 'reference' && linked)) return __(f.input === 'card_scheme' ? 'اختر :x.' : 'اكتب :x.').replace(':x', f.label);
            }
            for (const a of req.attachments) if (a.required && !p.attachments?.[a.key] && online) return __('أرفق :x.').replace(':x', a.label);
            return null;
        }
        async function uploadAtt(file, kind) {
            const fd = new FormData(); fd.append('kind', kind); fd.append('file', file);
            let r; try { r = await fetch(ATT_URL, {method: 'POST', headers: {Accept: 'application/json', 'X-CSRF-TOKEN': csrf}, body: fd}); } catch { throw new Error(__('رفع المرفق يحتاج اتصالًا بالإنترنت.')); }
            const d = await r.json().catch(() => ({}));
            if (!r.ok) throw new Error(d.errors ? Object.values(d.errors)[0][0] : (d.message || __('تعذّر رفع المرفق.')));
            return {id: d.data.id, name: d.data.name};
        }
        // للخادم: details بلا فراغ، وattachments = أرقام المرفقات المرفوعة
        const payExtras = p => ({details: Object.fromEntries(Object.entries(p.details || {}).filter(([, v]) => String(v).trim())), attachments: Object.fromEntries(Object.entries(p.attachments || {}).map(([k, v]) => [k, v.id]))});
        // قيمة حقل أو مرفق في الدفعة p من عنصر data-d / data-a
        async function reqInput(el, p, after) {
            if (el.dataset.d) { el.dataset.d === 'reference' ? p.reference = el.value : (p.details ??= {})[el.dataset.d] = el.value; return; }
            const file = el.files?.[0]; if (!file) return;
            const box = $('payDlg').open ? $('qErr') : $('err');
            try { (p.attachments ??= {})[el.dataset.a] = await uploadAtt(file, el.dataset.a); box.classList.add('hidden'); } catch (e) { box.textContent = e.message; box.classList.remove('hidden'); }
            after();
        }

        // ===== الدفع السريع =====
        const PRE = ['deposit', 'points', 'cashback', 'lfeen_points', 'gift_card', 'online']; // دفعات محجوزة مسبقًا تبقى كما هي (online = دفعه العميل في المتجر، TAS-2878)
        const isPre = p => PRE.includes(p.method) || p.fixed; // fixed = مبلغ جزئي سجّله الكاشير بطريقة، والباقي بطريقة أخرى
        // طرق الدفع المتاحة فعلًا بترتيب أنواع الحسابات: نقد، شبكة (إن وُجد جهاز)، تحويل بنكي، محفظة إلكترونية،
        // ثم زر لكل مزود «اشترِ الآن وادفع لاحقًا» (تابي، تمارا)، ثم الآجل عند اختيار عميل. لا يظهر غير المتاح
        const accOf = (...types) => accounts.filter(a => types.includes(a.type));
        const QM_ALL = [
            {k: 'cash', m: 'cash', n: __('نقد')},
            ...(SCREEN_CARD ? [{k: 'screen', m: 'card', n: __('شبكة — على شاشة العميل'), screen: true}] : []),
            ...(cardTerms.length ? [{k: 'card', m: 'card', n: __('شبكة')}] : []),
            ...(accOf('bank').length ? [{k: 'bank', m: 'transfer', n: __('تحويل بنكي'), accs: accOf('bank'), acc: __('إلى حساب'), ref: __('رقم التحويل')}] : []),
            ...(accOf('wallet').length ? [{k: 'wallet', m: 'transfer', n: __('محفظة إلكترونية'), accs: accOf('wallet'), acc: __('المحفظة'), ref: __('رقم العملية')}] : []),
            ...(PAY_POL.bnpl && accOf('bnpl').length ? [{k: 'bnpl', m: 'transfer', n: __('اشترِ الآن وادفع لاحقًا'), accs: accOf('bnpl'), acc: __('المزود'), ref: __('رقم الطلب')}] : []),
            // رابط الدفع يغطي المطلوب كله، فلا يدخل في تقسيم المبلغ على أكثر من طريقة. البطاقات في «رابط دفع»، و«اشترِ الآن وادفع لاحقًا» قسم مستقل بمزود واحد (TAS-3180)
            ...(PAY_LINK?.methods.length ? [{k: 'link', m: 'link', n: __('رابط دفع'), solo: true}] : []),
            ...(LATER.length ? [{k: 'later', m: 'link', n: __('رابط اشترِ الآن وادفع لاحقًا'), solo: true}] : []),
            ...(PAY_POL.credit ? [{k: 'credit', m: 'credit', n: __('على الحساب'), party: true}] : []),
        ];
        const qmList = () => QM_ALL.filter(x => !x.party || $('party').value);
        const QMx = k => QM_ALL.find(x => x.k === k) || QM_ALL[0];
        // طريقة البدء في الصندوق (TAS-3280): تعود إليها النافذة في كل بيع جديد، والنقد إن لم تكن متاحة
        const QM_START = () => QM_ALL.some(x => x.k === @json($register->default_pay ?: 'cash')) ? @json($register->default_pay ?: 'cash') : 'cash';
        let qm = QM_START(), qTouched = false, qDraft = {details: {}, attachments: {}}, qDraftKey = null; // qDraft = حقول الطريقة ومرفقاتها في النافذة // qTouched = كتب الكاشير المبلغ المستلم نقدًا (يظهر للعميل)
        const preSum = () => pays.filter(isPre).reduce((s, p) => s + (+p.amount || 0), 0);
        const qDue = () => Math.max(0, Math.round((totals().total - preSum()) * 100) / 100);
        // حرف أو نص غير رقمي يُعامل كصفر (لا «NaN» في الباقي أو المجموع)
        const num = v => { const n = +String(v).replace(/[٠-٩]/g, d => '٠١٢٣٤٥٦٧٨٩'.indexOf(d)).replace(',', '.'); return Number.isFinite(n) ? n : 0; };
        // فئات الريال: المبلغ نفسه ثم أقرب تقريب لأعلى بفئات 5/10/50/100/500
        function notes(due) {
            const set = new Set([due]);
            [5, 10, 50, 100, 200, 500].forEach(n => { const v = Math.ceil((due + 0.001) / n) * n; if (v > due) set.add(v); });
            return [...set].sort((a, b) => a - b).slice(0, 6);
        }
        // الطريقة المعطّلة (شاشة العميل بلا قارئ جاهز) تظهر بسببها ولا تُختار
        const qOff = x => !!(x?.screen && (SCREEN_CARD?.off || !SCREEN_CARD?.id));
        function qMethod(k) {
            if (!qmList().some(x => x.k === k) || qOff(QMx(k))) k = 'cash';
            qm = k; const x = QMx(k), panel = x.m;
            // «شبكة» تختار جهازًا من أجهزة الشبكة، و«على شاشة العميل» جهاز نير باي للشاشة
            if (panel === 'card') { if (x.screen) $('qTerm').value = SCREEN_CARD.id; else if (isScreenT($('qTerm').value) || !$('qTerm').value) $('qTerm').value = cardTerms[0]?.id ?? ''; }
            qPickRender();
            document.querySelectorAll('#payDlg [data-panel]').forEach(el => { const on = el.dataset.panel === panel; el.classList.toggle('hidden', !on); if (!['cash', 'credit', 'link'].includes(el.dataset.panel)) el.classList.toggle('grid', on); });
            if (panel === 'transfer') {
                const keep = $('qAcc').value;
                $('qAcc').innerHTML = x.accs.map(a => `<option value="${a.id}">${esc(a.name)}</option>`).join('');
                if (x.accs.some(a => String(a.id) === keep)) $('qAcc').value = keep;
                $('qAccL').textContent = x.acc;
            }
            if (k !== qDraftKey) { qDraft = {details: {}, attachments: {}}; qDraftKey = k; }
            qReqRender();
            qMoreSync();
            if (qm === 'credit') document.querySelector('#payDlg [data-panel="credit"]').innerHTML = `${__('يُسجَّل المبلغ')} <b class="tabular-nums">${money(qDue())}</b> ${__('على حساب')} <b>${esc($('party').selectedOptions[0]?.textContent.split(' · ')[0])}</b>.<label class="mt-2 flex items-center gap-2 text-slate-500">${__('يستحق في')}<input type="date" id="qDueDate" value="${esc(qDraft.due_date || dueDefault())}" min="${todayIso()}" class="input w-40 !py-1 tabular-nums" dir="ltr" data-due oninput="POS.qDueSet(this.value)"></label>`;
            if (panel === 'link') linkRender();
            $('qErr').classList.add('hidden');
            const f = panel === 'cash' ? $('qTender') : panel === 'card' ? $('qCardAmt') : panel === 'transfer' ? $('qTrAmt') : panel === 'link' && !linkDraft.phone && $('qLinkPhone') ? $('qLinkPhone') : $('qBtn');
            f.focus(); if (f.select) f.select();
            cast();
        }
        // الجوال لرسالة أو واتساب أو لمزود «ادفع لاحقًا»؛ رمز QR والنسخ بلا جوال (TAS-3361)
        const linkNeedsPhone = () => qm === 'later' || !['qr', 'copy'].includes(linkDraft.via);
        // رابط الدفع: الطرق المسموحة (كلها مختارة أولًا)، ثم وسيلة الإرسال، ثم الجوال إن احتاجته. الصلاحية من إعداد المتجر وتُغيَّر من نافذة الرابط بعد الإرسال
        function linkRender() {
            const ph = $('party').selectedOptions[0]?.dataset.phone || '';
            if (!linkDraft.phone || linkDraft.party !== $('party').value) { linkDraft.phone = ph || (linkDraft.party === $('party').value ? linkDraft.phone : ''); linkDraft.party = $('party').value; }
            const chk = '<svg class="size-3.5" fill="none" stroke="currentColor" stroke-width="3" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="m5 12 5 5 9-10"/></svg>';
            const pill = on => `flex items-center gap-1.5 rounded-full border px-3 py-1.5 text-xs font-semibold ${on ? 'border-slate-900 bg-slate-900 text-white dark:border-white dark:bg-white dark:text-slate-900' : 'border-slate-300 text-slate-600 dark:border-slate-600 dark:text-slate-300'}`;
            const newParty = $('party').value || !linkNeedsPhone() ? '' : ' ' + __('(يُنشأ له ملف عميل بجواله)');
            const phoneField = `<div><label class="label" for="qLinkPhone">${__('جوال العميل')}</label><input id="qLinkPhone" type="tel" class="input" dir="ltr" placeholder="05xxxxxxxx" autocomplete="off" value="${esc(linkDraft.phone)}"></div>`;
            if (qm === 'later') {
                // مزود واحد يرسل رسالة الدفع إلى جوال العميل من واجهته، لا رابط من المتجر (TAS-3180)
                const nm = esc(laterName(linkDraft.later));
                $('qLinkPanel').innerHTML = `<p>${__('تصل العميل رسالة من :name لدفع').replace(':name', nm)} <b class="tabular-nums">${money(qDue())}</b>${newParty}.</p>
                    <fieldset><legend class="label">${__('المزود')}</legend><div class="flex flex-wrap gap-1.5" role="radiogroup">${LATER.map(m => { const on = linkDraft.later === m.key; return `<button type="button" role="radio" aria-checked="${on}" data-ll="${m.key}" class="${pill(on)}">${on ? chk : ''}${esc(m.label)}</button>`; }).join('')}</div></fieldset>
                    ${phoneField}
                    <p class="rounded-xl bg-slate-100 p-2 text-xs text-slate-600 dark:bg-slate-800 dark:text-slate-300">${__('ترسل :name رسالة الدفع إلى جوال العميل مباشرة، ولا يُرسل المتجر رابطًا. تصدر الفاتورة بعد موافقة :name.').replaceAll(':name', nm)}</p>`;
                $('qLinkPanel').querySelectorAll('[data-ll]').forEach(b => b.onclick = () => { linkDraft.later = b.dataset.ll; linkRender(); $('qLinkPanel').querySelector(`[data-ll="${b.dataset.ll}"]`)?.focus(); });
            } else {
                $('qLinkPanel').innerHTML = `<p>${__('يصل العميل رابط لدفع')} <b class="tabular-nums">${money(qDue())}</b>${newParty}. ${__('لا تصدر الفاتورة إلا بعد نجاح الدفع، ثم تصدر تلقائيًا بالطريقة التي دفع بها.')}</p>
                    <fieldset><legend class="label">${__('طرق الدفع المسموحة في الرابط')}</legend><div class="flex flex-wrap gap-1.5">${PAY_LINK.methods.map(m => { const on = linkDraft.methods.includes(m.key); return `<button type="button" role="checkbox" aria-checked="${on}" data-lm="${m.key}" class="${pill(on)}">${on ? chk : ''}${esc(m.label)}</button>`; }).join('')}</div></fieldset>
                    <fieldset><legend class="label">${__('أرسل الرابط عبر')}</legend><div class="flex flex-wrap gap-1.5" role="radiogroup">${PAY_LINK.send.map(v => { const on = linkDraft.via === v.key; return `<button type="button" role="radio" aria-checked="${on}" data-lv="${v.key}" class="${pill(on)}">${on ? chk : ''}${esc(v.label)}</button>`; }).join('')}</div>
                        <p class="mt-1 text-xs text-slate-500">${esc({whatsapp: __('يُفتح واتساب بالرسالة جاهزة للعميل.'), sms: viaOf('sms')?.auto ? __('تُرسل الرسالة تلقائيًا إلى جوال العميل.') : __('يُفتح تطبيق الرسائل على الجهاز بالرسالة جاهزة.'), qr: __('يظهر رمز يمسحه العميل بجواله.'), copy: __('يُنسخ الرابط لتلصقه في أي تطبيق.')}[linkDraft.via] || '')}</p></fieldset>
                    ${linkNeedsPhone() ? phoneField : ''}`;
                $('qLinkPanel').querySelectorAll('[data-lm]').forEach(b => b.onclick = () => { const k = b.dataset.lm; linkDraft.methods = linkDraft.methods.includes(k) ? linkDraft.methods.filter(x => x !== k) : [...linkDraft.methods, k]; linkRender(); });
                $('qLinkPanel').querySelectorAll('[data-lv]').forEach(b => b.onclick = () => { linkDraft.via = b.dataset.lv; linkRender(); $('qLinkPanel').querySelector(`[data-lv="${b.dataset.lv}"]`)?.focus(); });
            }
            if (!$('qLinkPhone')) return;
            $('qLinkPhone').oninput = e => { linkDraft.phone = e.target.value.trim(); };
            $('qLinkPhone').onkeydown = e => { if (e.key === 'Enter') { e.preventDefault(); $('payForm').requestSubmit(); } };
        }
        // الطرق تحت النوع المختار (أزرار)، ورقم المرجع وحقول الطريقة ومرفقاتها حسب إعدادها
        const qCur = () => ({method: QMx(qm).m, payment_terminal_id: +$('qTerm').value, financial_account_id: +$('qAcc').value, ...qDraft});
        function qReqRender() {
            const x = QMx(qm), sel = x.m === 'card' ? $('qTerm') : $('qAcc');
            const leaves = x.m === 'card' ? (x.screen ? [] : cardTerms).map(t => ({id: t.id, n: t.name + (t.integration === 'integrated' ? ' · ' + __('مربوط') : '')})) : x.m === 'transfer' ? x.accs.map(a => ({id: a.id, n: a.name})) : [];
            $('qLeaf').innerHTML = leaves.map(l => `<button type="button" role="radio" aria-checked="${+sel.value === l.id}" data-leaf="${l.id}" class="min-w-0 flex-1 truncate rounded-lg px-3 py-1.5 text-sm ${+sel.value === l.id ? 'bg-white font-semibold text-slate-900 shadow-sm dark:bg-slate-950 dark:text-white' : 'text-slate-500 hover:text-slate-900 dark:hover:text-white'}">${esc(l.n)}</button>`).join('');
            $('qLeaf').classList.toggle('hidden', leaves.length < 2); $('qLeaf').classList.toggle('flex', leaves.length > 1);
            const req = ['cash', 'card', 'transfer'].includes(x.m) ? reqOf(qCur()) : NO_REQ, rf = req.fields.find(f => f.key === 'reference');
            if (x.m === 'card' || x.m === 'transfer') {
                (x.m === 'card' ? $('qCardRefRow') : $('qTrRefRow')).classList.toggle('hidden', !rf);
                if (rf) (x.m === 'card' ? $('qCardRefL') : $('qTrRefL')).innerHTML = esc(rf.label) + (rf.required ? ' <span class="text-rose-500">*</span>' : ` <span class="text-xs font-normal text-slate-400">(${__('اختياري')})</span>`);
            }
            const html = ['cash', 'card', 'transfer'].includes(x.m) ? reqHtml(req, {method: x.m, ...qDraft}, 'q') : '';
            $('qReq').innerHTML = html; $('qReq').classList.toggle('hidden', !html); $('qReq').classList.toggle('grid', !!html);
        }
        $('qLeaf').addEventListener('click', e => {
            const b = e.target.closest('[data-leaf]'); if (!b) return;
            (QMx(qm).m === 'card' ? $('qTerm') : $('qAcc')).value = b.dataset.leaf;
            qDraft = {details: {}, attachments: {}}; qReqRender(); cast();
        });
        $('qReq').addEventListener('input', e => { if (e.target.dataset.d) reqInput(e.target, qDraft, () => {}); });
        $('qReq').addEventListener('change', e => { if (e.target.dataset.a) reqInput(e.target, qDraft, qReqRender); });
        function qChange() {
            const due = qDue(), got = num($('qTender').value || 0), d = Math.round((got - due) * 100) / 100;
            $('qChangeL').textContent = d < 0 ? __('ناقص') : __('الباقي للعميل');
            $('qChange').textContent = money(Math.abs(d));
            $('qChange').className = 'text-2xl font-bold tabular-nums ' + (d < -0.004 ? 'text-rose-600' : d > 0.004 ? 'text-emerald-600' : '');
            qMoreSync();
            cast();
        }
        // «+ إضافة طريقة دفع أخرى» يظهر فقط حين يكون المبلغ المكتوب أقل من المطلوب، ويختفي حين يغطيه (طلب حسن 02/12)
        function qAmt() { const m = QMx(qm).m; return m === 'cash' ? num($('qTender').value || 0) : m === 'card' ? num($('qCardAmt').value || 0) : m === 'transfer' ? num($('qTrAmt').value || 0) : qDue(); }
        // ولا يظهر حين لا توجد طريقة ثانية يمكن إضافتها، ويظهر بدله تلميح «على الحساب» إن كان يحتاج عميلًا فقط
        const qOthers = () => qmList().filter(o => !o.solo && o.k !== qm).length + qExtras().length;
        function qMoreSync() {
            const due = qDue(), need = !split && !['credit', 'link'].includes(QMx(qm).m) && due > 0 && qAmt() + 0.004 < due, others = qOthers();
            $('qAddPay').classList.toggle('hidden', !need || !others);
            $('qMoreHint').classList.toggle('hidden', !need || !!others || !PAY_POL.credit || !!$('party').value);
        }
        // المبالغ أرقام فقط: يُحذف الحرف المكتوب فورًا
        ['qTender', 'qCardAmt', 'qTrAmt'].forEach(id => $(id).addEventListener('input', e => { const v = e.target.value, c = v.replace(/[^0-9٠-٩.,٫]/g, ''); if (c !== v) e.target.value = c; }));
        ['qCardAmt', 'qTrAmt'].forEach(id => $(id).addEventListener('input', qMoreSync));
        // تجاهل المبالغ العشرية: خصم مبلغ على الفاتورة بقدر الكسر (مع تصحيح هللة التقريب إن لزم)
        const fracOf = () => { const t = r2(totals().total); return r2(t - r2(Math.floor(t / FRACTION_STEP + 0.0001) * FRACTION_STEP)); };
        function ignoreFraction() {
            const frac = fracOf(), target = r2(r2(totals().total) - frac);
            if (!FRACTION_OK || frac <= 0 || invDisc?.type === 'pct') return;
            const base = invDisc?.value || 0;
            for (const d of [0, 0.01, -0.01, 0.02, -0.02]) {
                invDisc = {type: 'amt', value: r2(base + frac + d)}; render();
                if (Math.abs(r2(totals().total) - target) < 0.001) break;
            }
            renderPays(); qRefresh(); qMethod(qm);
        }
        // تنبيه الدفع بلا عميل (TAS-2889): دائمًا، أو من مبلغ معين، أو لا. القرار يُحفظ للفاتورة الحالية (يُمسح مع clear)
        const custAskNeeded = () => !custOk && !$('party').value && PAY_POL.customer_prompt !== 'off'
            && (PAY_POL.customer_prompt === 'always' || totals().total + 0.004 >= (PAY_POL.customer_prompt_min || 0));
        $('caGo').addEventListener('click', () => { custOk = true; $('custAsk').close(); quickPay(); });
        $('caAdd').addEventListener('click', () => { custWait = true; $('custAsk').close(); document.getElementById('party-pk')?.click(); });
        $('custAsk').addEventListener('keydown', e => {
            if (e.key === 'a' || e.key === 'A' || e.key === 'ش') { e.preventDefault(); $('caAdd').click(); }
        });
        // بعد اختيار العميل من البحث تكمل نافذة الدفع مباشرة
        $('party').addEventListener('change', () => { if (custWait && $('party').value) { custWait = false; queueMicrotask(quickPay); } });
        function quickPay() {
            qParty();
            if (!cart.length) return flash(__('السلة فارغة'));
            // التوصيل لعنوان العميل (TAS-2903): لا يُتابع بلا عميل
            if (!$('payBtn').disabled && !$('party').value && cart.some(l => fulOf(l) === 'delivery')) { flash(__('التوصيل يحتاج إلى عميل: اختر العميل أولًا.')); custWait = true; return document.getElementById('party-pk')?.click(); }
            if (!$('payBtn').disabled && RST?.needPhone?.()) return flash(__('اختر العميل أو اكتب جواله لطلب الاستلام.'), 'error');
            // أسطر بأقل من التكلفة (TAS-3219): المنع يوقف هنا، والتنبيه يُسأل عنه أولًا: قبل سؤال العميل ونافذة الدفع
            if (below.rows.length && below.key === belowNow()) {
                if (below.blocked && !approval) { flash(below.rows[0].message + ' ' + __('عدّل السعر أو الخصم، أو اطلب موافقة مدير.'), 'error'); return $('cart').querySelector('.pos-below')?.scrollIntoView({block: 'nearest'}); }
                if (BELOW_WARN && !belowOk) return askBelowCost(below.rows.map(r => r.message), quickPay);
            }
            if (!$('payBtn').disabled && custAskNeeded() && !Object.keys(shortages()).length) { custWait = false; $('custAsk').showModal(); return $('caGo').focus(); }
            if ($('payBtn').disabled) return flash(__('افتح وردية أولًا'));
            const short = Object.values(shortages());
            if (short.length) { if (!offerAlts(short[0], null)) flash(__('الكمية غير كافية: ') + short.map(p => `${p.name} (${__('المتوفر')} ${Math.max(0, p.stock)})`).join(__('، '))); else $('altAnyway').classList.add('hidden'); return; }
            if (rxItems().length && !$('rxNo').value.trim()) { flash(__('هذه الأصناف تُصرف بوصفة طبية: :names. اكتب رقم الوصفة.').replace(':names', rxItems().join(__('، '))), 'error'); return $('rxNo').focus(); }
            setSplit(false);
            pays = pays.filter(p => PRE.includes(p.method)); // العربون/النقاط/البطاقة تبقى، والمبالغ الجزئية تُدخل من جديد
            qDraft = {details: {}, attachments: {}}; qDraftKey = null; $('qCardRef').value = ''; $('qTrRef').value = '';
            if (!pays.length) pays = [{method: 'cash', amount: money(totals().total)}];
            const pre = $('party').value ? preNow() : null; // عربون الطلب المسبق المستلم يُخصم تلقائيًا
            if (pre && pre.deposit > 0 && depositOf() > 0 && !pays.some(p => p.method === 'deposit')) {
                const a = Math.min(pre.deposit, depositOf(), totals().total);
                if (pays.length === 1 && pays[0].method === 'cash' && !pays[0].touched) pays[0].amount = money(Math.max(0, totals().total - a));
                pays.unshift({method: 'deposit', amount: money(a), touched: true});
            }
            qRefresh();
            syncType();
            $('qNote').value = $('note').value; $('qNoteRow').classList.toggle('hidden', !$('note').value.trim()); $('qNoteBtn').classList.toggle('hidden', !!$('note').value.trim());
            if (DLV) { if (!shipOn() && cart.some(l => l.dfee)) { cart.splice(cart.findIndex(l => l.dfee), 1); render(); qRefresh(); } $('qFee').value = cart.find(l => l.dfee) ? money(cart.find(l => l.dfee).price) : ''; shipLoad(); }
            $('payDlg').showModal();
            qMethod(qDue() <= 0 ? 'cash' : qm === 'credit' && !$('party').value ? QM_START() : draft && QMx(qm).m === 'link' ? QM_START() : qm); qChange(); // المسودة لم يكتمل دفعها بالرابط: تبدأ بالنقد
        }
        // المطلوب بعد الدفعات المسبقة (عربون/نقاط/بطاقة) وأزرار الفئات
        function qRefresh() {
            const due = qDue(), pre = pays.filter(isPre);
            qParty();
            $('qDue').textContent = money(due);
            const frac = fracOf(); $('fracBtn').classList.toggle('hidden', !(FRACTION_OK && frac > 0 && invDisc?.type !== 'pct'));
            $('fracBtn').textContent = __('تجاهل الكسور') + ' (' + money(frac) + ')';
            $('qDueL').textContent = pre.length ? __('المتبقي') : __('المطلوب');
            const names = {deposit: __('رصيد العميل'), points: __('نقاط'), cashback: __('كاش باك'), lfeen_points: __('نقاط لفين'), gift_card: __('بطاقة'), cash: __('نقد'), card: __('شبكة'), transfer: __('تحويل'), online: __('مدفوع في المتجر'), link: __('رابط دفع')};
            const paidPre = pre.reduce((t, p) => t + (+p.amount || 0), 0);
            $('qPre').innerHTML = pre.length ? `<table class="w-full text-sm"><tbody>${pre.map(p => `<tr class="border-b border-slate-100 dark:border-slate-800">
                    <td class="px-3 py-2 font-medium">${p.method === 'transfer' ? esc(accounts.find(a => a.id === +p.financial_account_id)?.name || names.transfer) : esc(p.method === 'gift_card' && p.label ? p.label : names[p.method])}${p.masked ? ' <span class="text-xs text-slate-500" dir="ltr">' + esc(p.masked) + '</span>' : ''}${p.method === 'card' && terminals.length > 1 ? ' <span class="text-xs text-slate-500">' + esc(terminals.find(t => t.id === +p.payment_terminal_id)?.name || '') + '</span>' : ''}${p.reference ? ' <span class="text-xs text-slate-500" dir="ltr">#' + esc(p.reference) + '</span>' : ''}</td>
                    <td class="px-3 py-2 text-end font-semibold">${sarHtml(+p.amount)}</td>
                    <td class="w-10 px-2 text-center">${p.method === 'online' ? '' : `<button type="button" data-qdel="${pays.indexOf(p)}" class="text-rose-600" aria-label="${__('حذف الدفعة')}">✕</button>`}</td></tr>`).join('')}</tbody>
                <tfoot class="bg-slate-50 dark:bg-slate-800/60"><tr><td class="px-3 py-1.5 text-slate-500">${__('الإجمالي')}</td><td class="px-3 py-1.5 text-end">${sarHtml(totals().total)}</td><td></td></tr>
                <tr><td class="px-3 py-1.5 text-slate-500">${__('المدفوع')}</td><td class="px-3 py-1.5 text-end">${sarHtml(paidPre)}</td><td></td></tr>
                <tr class="font-bold"><td class="px-3 py-1.5">${__('المتبقي')}</td><td class="px-3 py-1.5 text-end">${sarHtml(due)}</td><td></td></tr></tfoot></table>` : '';
            $('qPre').classList.toggle('hidden', !pre.length);
            $('qTender').value = money(due); $('qCardAmt').value = money(due); $('qTrAmt').value = money(due); qTouched = false;
            $('qNotes').innerHTML = notes(due).map(v => `<button type="button" data-note="${v}" class="btn btn-ghost !px-3 !py-1.5 tabular-nums">${v === due ? __('المبلغ نفسه') : money(v).replace('.00', '')}</button>`).join('');
            $('qCardRef').value = ''; $('qTrRef').value = '';
            qChange();
        }
        // F9: يصدر بدون النافذة — الدفعات المسبقة كما هي والباقي نقد
        function direct() {
            if ($('payDlg').open && split) return $('payForm').requestSubmit();
            const pre = pays.filter(isPre), rest = Math.round((totals().total - preSum()) * 100) / 100;
            pays = [...pre, ...(rest > 0 || !pre.length ? [{method: 'cash', amount: money(Math.max(0, rest)), touched: true}] : [])];
            renderPays(); submit();
        }
        let split = false;
        function setSplit(on) {
            split = on;
            $('qQuick').classList.toggle('hidden', on); $('qSplit').classList.toggle('hidden', !on);
            $('qHint').classList.toggle('hidden', on);
            $('qErr').classList.add('hidden');
            qMoreSync();
            cast();
        }
        // ===== حقل طريقة الدفع (TAS-2900) =====
        // الوصف تحت اسم الطريقة: الحسابات أو الأجهزة المتاحة تحتها، أو العميل للآجل
        const qSub = x => x.screen ? (SCREEN_CARD.off || __('يقرّب العميل بطاقته من شاشة العميل')) : x.m === 'card' ? (cardTerms.length > 1 ? cardTerms.length + ' ' + __('أجهزة') : cardTerms[0]?.name || '')
            : x.k === 'later' ? __('رسالة إلى جوال العميل من :p').replace(':p', LATER.map(m => m.label).join(__(' أو '))) : x.m === 'link' ? PAY_LINK.methods.map(m => m.label).join(__('، '))
            : x.accs ? x.accs.map(a => a.name).join(__('، ')) : x.m === 'credit' ? __('على حساب') + ' ' + ($('party').selectedOptions[0]?.textContent.split(' · ')[0] || '') : __('الدرج');
        const splitRows = () => pays.filter(p => !PRE.includes(p.method));
        // أرصدة العميل في آخر القائمة: تظهر حين تظهر أزرارها (syncPoints وsyncDeposit)، والمضاف منها يظهر في الجدول أعلاه
        const qExtras = () => [
            ...($('giftBtn') ? [{a: 'gift', n: __('بطاقة هدية'), sub: 'F8'}] : []),
            ...(!$('ptsBtn').classList.contains('hidden') && !pays.some(p => p.method === 'points') ? [{a: 'points', n: __('نقاط الولاء'), sub: __('حتى') + ' ' + money(pointsMax())}] : []),
            ...(!$('cbBtn').classList.contains('hidden') && !pays.some(p => p.method === 'cashback') ? [{a: 'cashback', n: __('الكاش باك'), sub: __('حتى') + ' ' + money(cashbackMax())}] : []),
            ...(!$('lpBtn').classList.contains('hidden') && !pays.some(p => p.method === 'lfeen_points') ? [{a: 'lfeen_points', n: __('نقاط لفين'), sub: __('حتى') + ' ' + money(lfeenMax())}] : []),
            ...(!$('depBtn').classList.contains('hidden') && !pays.some(p => p.method === 'deposit') ? [{a: 'deposit', n: __('رصيد العميل'), sub: __('المتاح') + ' ' + money(depositOf())}] : []),
        ];
        let qOpen = false, qAct = 0, qFromAdd = false; // qFromAdd = فُتحت القائمة من «+ إضافة طريقة دفع أخرى»: تُغلق بعد اختيار الطريقة الثانية
        function qPickRender() {
            const rows = splitRows(), x = QMx(qm);
            if (split && rows.length) {
                const ks = [...new Set(rows.map(kOf))];
                $('qPickIco').innerHTML = ico(ks.length > 1 ? 'split' : ks[0]);
                $('qPickName').textContent = ks.map(k => QMx(k).k === k ? QMx(k).n : k).join(' + ');
                $('qPickSub').textContent = (rows.length === 1 ? __('أكثر من طريقة: اختر الطريقة الثانية') : rows.length === 2 ? __('مقسّم على طريقتين') : __('مقسّم على :n طرق').replace(':n', rows.length));
            } else {
                $('qPickIco').innerHTML = ico(x.k);
                $('qPickName').textContent = x.n;
                $('qPickSub').textContent = qSub(x);
            }
            if (qOpen) qListRender();
        }
        function qListRender() {
            const sel = split ? new Set(splitRows().map(kOf)) : new Set([qm]), list = qmList().filter(o => !split || !o.solo), ex = qExtras();
            const box = c => c === null ? '<span class="size-5 shrink-0"></span>' : split
                ? `<span class="grid size-5 shrink-0 place-items-center rounded border ${c ? 'border-slate-900 bg-slate-900 text-white dark:border-white dark:bg-white dark:text-slate-900' : 'border-slate-300 dark:border-slate-600'}">${c ? '<svg class="size-3.5" fill="none" stroke="currentColor" stroke-width="3" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="m5 12 5 5 9-10"/></svg>' : ''}</span>`
                : `<span class="grid size-5 shrink-0 place-items-center">${c ? '<svg class="size-4" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="m5 12 5 5 9-10"/></svg>' : ''}</span>`;
            const opt = (i, attrs, k, n, sub, on) => `<div role="option" id="qOpt${i}" ${attrs} aria-selected="${!!on}" class="flex cursor-pointer items-center gap-3 rounded-lg px-2.5 py-2 ${attrs.includes('aria-disabled') ? 'opacity-50 ' : ''}${i === qAct ? 'bg-slate-100 dark:bg-slate-800' : 'hover:bg-slate-50 dark:hover:bg-slate-800/60'}">
                    ${box(on)}<span class="grid size-8 shrink-0 place-items-center rounded-lg bg-slate-100 text-slate-700 dark:bg-slate-800 dark:text-slate-200">${ico(k, 'size-[18px]')}</span>
                    <span class="min-w-0 flex-1"><span class="block truncate text-sm font-semibold">${esc(n)}</span>${sub ? `<span class="block truncate text-xs text-slate-500">${esc(sub)}</span>` : ''}</span></div>`;
            let i = 0;
            $('qList').setAttribute('aria-multiselectable', split ? 'true' : 'false');
            $('qList').innerHTML =
                `<button type="button" role="switch" aria-checked="${split}" data-qsplit class="mb-1 flex w-full items-center justify-between gap-3 rounded-lg border-b border-slate-100 px-2.5 py-2 text-start text-sm dark:border-slate-800">
                    <span><span class="block font-semibold">${__('أكثر من طريقة دفع')}</span><span class="block text-xs text-slate-500">${__('مبلغ لكل طريقة، والباقي يُحسب تلقائيًا')}</span></span>
                    <span class="relative h-5 w-9 shrink-0 rounded-full transition ${split ? 'bg-slate-900 dark:bg-white' : 'bg-slate-300 dark:bg-slate-600'}"><span class="absolute top-0.5 size-4 rounded-full bg-white transition-all dark:bg-slate-900 ${split ? 'start-[1.125rem]' : 'start-0.5'}"></span></span></button>`
                + list.map(o => opt(i++, `data-opt="${o.k}"${qOff(o) ? ' aria-disabled="true"' : ''}`, o.k, o.n, qSub(o), sel.has(o.k))).join('')
                + (ex.length ? `<div class="mt-1 border-t border-slate-100 px-2.5 pb-1 pt-2 text-[11px] font-semibold text-slate-500 dark:border-slate-800">${__('من رصيد العميل')}</div>` + ex.map(e => opt(i++, `data-act="${e.a}"`, e.a, e.n, e.sub, null)).join('') : '');
            $('qPick').setAttribute('aria-activedescendant', 'qOpt' + qAct);
            $('qOpt' + qAct)?.scrollIntoView({block: 'nearest'});
        }
        function qListOpen(on = !qOpen) {
            qOpen = on; if (!on) qFromAdd = false;
            $('qList').classList.toggle('hidden', !on); $('qPick').setAttribute('aria-expanded', on);
            if (on) {
                const opts = qmList(), cur = split ? splitRows().map(kOf)[0] : qm;
                qAct = Math.max(0, opts.findIndex(o => o.k === cur));
                qListRender();
            } else $('qPick').removeAttribute('aria-activedescendant');
        }
        // تقسيم: كل طريقة مختارة سطر بمبلغها. الإضافة تأخذ الباقي، وحذف آخر سطر يرجع للطريقة الواحدة
        function qToggle(k) {
            const x = QMx(k);
            if (!split) { splitPay(); if (kOf(splitRows()[0] || {}) === k) return qListRender(); }
            const i = pays.findIndex(p => !PRE.includes(p.method) && kOf(p) === k);
            if (i >= 0) {
                pays.splice(i, 1);
                if (!splitRows().length) { setSplit(false); qRefresh(); qMethod(k === qm ? 'cash' : qm); return; }
                autoRest();
            } else {
                const paid = pays.reduce((t, p) => t + (+p.amount || 0), 0);
                if (qOff(x)) return window.toast?.(SCREEN_CARD.off, 'warning');
                pays.push({k, method: x.m, amount: money(Math.max(0, totals().total - paid)), payment_terminal_id: x.screen ? SCREEN_CARD.id : cardTerms[0]?.id, financial_account_id: x.accs?.[0]?.id, touched: true});
            }
            renderPays(); qPickRender();
            const first = document.querySelector('#pays input[data-f="amount"]:not([readonly])');
            if (!qOpen && first) { first.focus(); first.select(); }
        }
        // آخر سطر لم يكتب الكاشير مبلغه يأخذ باقي الإجمالي
        function autoRest(except = -1) {
            const j = pays.findLastIndex((p, idx) => idx !== except && !PRE.includes(p.method) && !p.amtSet);
            if (j < 0) return null;
            const others = pays.reduce((t, p, idx) => idx === j ? t : t + (+p.amount || 0), 0);
            pays[j].amount = money(Math.max(0, totals().total - others));
            return j;
        }
        function qChoose(el) {
            if (!el) return;
            if (el.dataset.qsplit !== undefined) { splitPay(); qPickRender(); return qListRender(); }
            if (el.dataset.act) {
                qListOpen(false);
                if (el.dataset.act === 'gift') return giftDialog();
                addPay(el.dataset.act); if (split) renderPays(); return qPickRender();
            }
            const k = el.dataset.opt;
            if (qOff(QMx(k))) return window.toast?.(SCREEN_CARD.off, 'warning'); // معطّلة: سببها للكاشير، ولا تُختار
            if (split && qFromAdd && !splitRows().some(p => kOf(p) === k)) { qListOpen(false); return qToggle(k); } // تظهر سطور التقسيم و«المتبقي» فورًا والتركيز على مبلغ السطر
            if (split) return qToggle(k);
            qListOpen(false); qMethod(k);
        }
        $('qPick').addEventListener('click', () => qListOpen());
        $('qList').addEventListener('mousedown', e => e.preventDefault()); // التركيز يبقى على الحقل
        $('qList').addEventListener('click', e => qChoose(e.target.closest('[data-opt],[data-act],[data-qsplit]')));
        document.addEventListener('pointerdown', e => { if (qOpen && !$('qPickBox').contains(e.target)) qListOpen(false); });
        $('payDlg').addEventListener('cancel', e => { if (qOpen) { e.preventDefault(); qListOpen(false); $('qPick').focus(); } }); // Esc يغلق القائمة لا النافذة
        $('qNotes').addEventListener('click', e => { const b = e.target.closest('[data-note]'); if (b) { $('qTender').value = money(+b.dataset.note); qTouched = true; qChange(); $('qTender').focus(); } });
        $('qTender').addEventListener('input', () => { qTouched = true; qChange(); });
        $('payDlg').addEventListener('close', () => cast());
        $('qPre').addEventListener('click', e => { const b = e.target.closest('[data-qdel]'); if (!b) return; pays.splice(+b.dataset.qdel, 1); renderPays(); qRefresh(); qMethod(qm); });
        $('payDlg').addEventListener('keydown', e => {
            if (qOpen) {
                const opts = [...$('qList').querySelectorAll('[role=option]')];
                if (e.key === 'ArrowDown' || e.key === 'ArrowUp') { e.preventDefault(); qAct = (qAct + (e.key === 'ArrowDown' ? 1 : -1) + opts.length) % opts.length; return qListRender(); }
                if (e.key === 'Home' || e.key === 'End') { e.preventDefault(); qAct = e.key === 'Home' ? 0 : opts.length - 1; return qListRender(); }
                if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); return qChoose(opts[qAct]); }
                if (e.key === 'Escape' || e.key === 'Tab') { if (e.key === 'Escape') e.preventDefault(); return qListOpen(false); }
                return;
            }
            if (e.target === $('qPick') && (e.key === ' ' || e.key === 'Enter' || (e.altKey && e.key === 'ArrowDown'))) { e.preventDefault(); return qListOpen(true); }
            if (e.key !== 'ArrowUp' && e.key !== 'ArrowDown') return;
            if (split || e.target.tagName === 'SELECT') return;
            e.preventDefault();
            const ok = qmList().filter(x => !qOff(x)), i = ok.findIndex(x => x.k === qm);
            qMethod(ok[(i + (e.key === 'ArrowDown' ? 1 : -1) + ok.length) % ok.length].k);
        });
        $('payForm').addEventListener('submit', e => {
            e.preventDefault();
            const noShip = DLV ? shipMissing() : null;
            if (noShip) { $('qErr').textContent = noShip; $('qErr').classList.remove('hidden'); return $('qAddrNew').focus(); }
            if (split) {
                const t = totals().total, paid = pays.reduce((s, p) => s + (+p.amount || 0), 0);
                if (paid + 0.004 < t) { $('qErr').textContent = __('المدفوع أقل من الإجمالي بـ :x — أضف دفعة أو «على الحساب».').replace(':x', money(t - paid)); $('qErr').classList.remove('hidden'); return; }
                const miss = pays.filter(p => (+p.amount || 0) > 0).map(reqMissing).find(Boolean);
                if (miss) { $('qErr').textContent = miss; $('qErr').classList.remove('hidden'); return; }
                return submit();
            }
            const due = qDue(), pre = pays.filter(isPre);
            const fail = (msg, el) => { $('qErr').textContent = msg; $('qErr').classList.remove('hidden'); el?.focus(); };
            // مبلغ أقل من المطلوب: يُسجَّل دفعة بهذه الطريقة، وتنتقل النافذة إلى طريقة أخرى للباقي
            let pay = null;
            if (due > 0) {
                const r = qRead(); if (r.err) return fail(r.err, r.el);
                pay = r.pay;
                if (+pay.amount + 0.004 < due) return qPartial(pay);
            }
            pays = [...pre, ...(pay ? [{...pay, touched: true}] : [])];
            if (!pays.length) pays = [{method: 'cash', amount: '0.00', touched: true}];
            renderPays(); submit();
        });
        // الدفعة المكتوبة بالطريقة الحالية (النقد يقبل أكثر من المطلوب ويرجع الباقي، وغيره يُقصّ إلى المطلوب)
        function qRead() {
            const due = qDue(), x = QMx(qm);
            if (x.m === 'cash') {
                const got = num($('qTender').value || 0);
                if (!(got > 0)) return {err: __('أدخل المبلغ المستلم.'), el: $('qTender')};
                const pay = {method: 'cash', amount: money(got), reference: qDraft.reference, details: {...qDraft.details}, attachments: {...qDraft.attachments}}, miss = reqMissing(pay);
                return miss ? {err: miss, el: $('qReq').querySelector('input')} : {pay};
            }
            if (x.m === 'credit') return {pay: {k: 'credit', method: 'credit', amount: money(due), due_date: $('qDueDate')?.value || dueDefault()}};
            if (x.m === 'link') {
                if (x.k === 'later' && !LATER.some(m => m.key === linkDraft.later)) return {err: __('اختر مزود «اشترِ الآن وادفع لاحقًا».'), el: $('qLinkPanel').querySelector('[data-ll]')};
                if (x.k === 'link' && !linkDraft.methods.length) return {err: __('اختر طريقة دفع واحدة على الأقل للرابط.'), el: $('qLinkPanel').querySelector('[data-lm]')};
                if (linkNeedsPhone() && String(linkDraft.phone).replace(/\D/g, '').length < 9) return {err: __('اكتب جوال العميل الذي يصله رابط الدفع.'), el: $('qLinkPhone')};
                // جوال عميل مسجل: يُختار في الشاشة أولًا لتظهر أسعاره وخصوماته في المطلوب قبل الإصدار (الخادم يستعمله كذلك)
                const tel = v => String(v || '').replace(/[٠-٩]/g, d => '٠١٢٣٤٥٦٧٨٩'.indexOf(d)).replace(/\D/g, '').replace(/^(00)?966/, '0').replace(/^5/, '05');
                const known = !$('party').value && [...$('party').options].find(o => o.value && o.dataset.phone && tel(o.dataset.phone) === tel(linkDraft.phone));
                if (known) {
                    const before = qDue();
                    $('party').value = known.value; $('party').dispatchEvent(new Event('change', {bubbles: true}));
                    qMethod(x.k);
                    if (Math.abs(qDue() - before) > 0.004) return {err: __('الجوال لعميل مسجل (:name)، فاخترناه وتغيّر المطلوب حسب أسعاره. راجع المبلغ ثم أصدر الفاتورة.').replace(':name', known.textContent.split(' · ')[0]), el: $('qBtn')};
                }
                return {pay: {k: x.k, method: 'link', amount: money(due)}};
            }
            const el = x.m === 'card' ? $('qCardAmt') : $('qTrAmt'), amt = Math.min(due, num(el.value || 0));
            if (!(amt > 0)) return {err: __('أدخل المبلغ.'), el};
            const pay = {k: qm, ...(x.m === 'card' ? {method: 'card', amount: money(amt), payment_terminal_id: +$('qTerm').value, reference: $('qCardRef').value.trim()}
                : {method: 'transfer', amount: money(amt), financial_account_id: +$('qAcc').value, reference: $('qTrRef').value.trim()}), details: {...qDraft.details}, attachments: {...qDraft.attachments}};
            // المرجع والحقول والمرفقات حسب إعداد الطريقة (والخادم يتحقق منها كذلك)
            const miss = reqMissing(pay);
            if (miss) return {err: miss, el: !pay.reference && reqOf(pay).fields.some(f => f.key === 'reference' && f.required) ? (x.m === 'card' ? $('qCardRef') : $('qTrRef')) : $('qReq').querySelector('input')};
            return {pay};
        }
        // تُسجَّل الدفعة الجزئية في الجدول، وتبقى الطريقة نفسها مختارة للشبكة (بطاقة ثانية) وإلا تنتقل إلى النقد
        function qPartial(pay) {
            pays = [...pays.filter(isPre), {...pay, fixed: true, touched: true}]; qDraft = {details: {}, attachments: {}}; qDraftKey = null; renderPays(); qRefresh();
            qMethod(QMx(qm).m === 'card' && !QMx(qm).screen ? 'card' : qm !== 'cash' ? 'cash' : (qmList().find(x => x.k !== 'cash')?.k || 'cash'));
        }
        // «+ إضافة طريقة دفع أخرى»: يفتح القائمة باختيار أكثر من طريقة (الطريقة الحالية أول سطر)
        $('qAddPay').addEventListener('click', () => { if (!split) splitPay(); qPickRender(); qListOpen(true); qFromAdd = true; $('qPick').focus(); });
        $('qNoteBtn').addEventListener('click', () => { $('qNoteRow').classList.remove('hidden'); $('qNoteBtn').classList.add('hidden'); $('qNote').focus(); });
        $('qNote').addEventListener('input', () => { $('note').value = $('qNote').value; syncNote(); });
        $('qNote').addEventListener('keydown', e => { if (e.key === 'Enter') { e.preventDefault(); $('payForm').requestSubmit(); } });
        // يرجع للوحة الدفعات مع طريقة النافذة كبداية (للدفع المقسّم)
        function splitPay() {
            if (split) { pays = pays.filter(isPre); setSplit(false); qRefresh(); return $('qTender').focus(); }
            if (QMx(qm).solo) qm = 'cash'; // رابط الدفع لا يُقسَّم
            const due = qDue(), pre = pays.filter(isPre);
            const m = QMx(qm).m, first = {k: qm, method: m, amount: money(Math.min(due, qAmt() || due)), amtSet: qAmt() + 0.004 < due, payment_terminal_id: terminals[0]?.id, financial_account_id: accounts[0]?.id, touched: true};
            if (m === 'card') first.payment_terminal_id = +$('qTerm').value;
            if (m === 'transfer') first.financial_account_id = +$('qAcc').value;
            pays = [...pre, first];
            renderPays(); setSplit(true);
            [...document.querySelectorAll('#pays input[data-f="amount"]')].pop()?.focus();
        }

        // ===== تعليق الفواتير (على هذا الجهاز لكل صندوق) =====
        const PK = 'pos.parked.' + register;
        const parkedList = () => { try { return JSON.parse(localStorage.getItem(PK) || '[]'); } catch { return []; } };
        const saveParked = list => { localStorage.setItem(PK, JSON.stringify(list)); document.querySelectorAll('[data-park-count]').forEach(b => { b.textContent = list.length; b.classList.toggle('badge-warn', list.length > 0); }); reqTotal(); };
        // مجموع شارة «المزيد»: المعلقة + طلبات الموظفين + طلبات المتجر (من أول نسخة لكل شارة)
        function reqTotal() { const t = document.querySelector('[data-req-total]'); if (!t) return; const box = t.closest('details'); const n = [...box.querySelectorAll('button .badge')].reduce((a, b) => a + (+b.textContent || 0), 0); t.textContent = n; t.classList.toggle('badge-warn', [...box.querySelectorAll('button .badge-warn')].length > 0); }
        queueMicrotask(reqTotal);
        // حالة الفاتورة الحالية (للتعليق وتابات الفواتير)
        function snapshot() {
            const party = $('party').selectedOptions[0];
            return {id: Date.now(), at: new Date().toISOString(), party: $('party').value, partyName: party?.value ? party.textContent.split(' · ')[0] : __('عميل نقدي'), type: $('type').value, pl: $('plSel')?.value || '', total: totals().total, cart: JSON.parse(JSON.stringify(cart)), freeAll: JSON.parse(JSON.stringify(freeAll)), invDisc, codePromo, approval, note: $('note').value, requestId, acceptUrl, hold, requestNo: $('reqBadge').classList.contains('hidden') ? null : $('reqBadge').textContent, rest: RST?.state(), draft, rx: $('rxNo')?.value.trim() ? {no: $('rxNo').value.trim(), doc: $('rxDoc').value.trim()} : null};
        }
        function restoreSnap(x) {
            clear(); RST?.restore(x.rest);
            $('party').value = x.party || ''; $('type').value = x.type; if ($('plSel')) $('plSel').value = x.pl;
            approval = x.approval || null; invDisc = x.invDisc || null; codePromo = x.codePromo || null; $('note').value = x.note || ''; freeAll = x.freeAll || [];
            if (x.rx && $('rxNo')) { $('rxNo').value = x.rx.no; $('rxDoc').value = x.rx.doc || ''; }
            // القطع المباعة بعد التعليق ما ترجع
            const lost = [];
            cart = x.cart.filter(l => products.some(p => p.id === l.id)).map(l => {
                if (!l.track) return l;
                const sn = products.find(p => p.id === l.id).sn, keep = l.serials.filter(s => sn.includes(s));
                lost.push(...l.serials.filter(s => !sn.includes(s)));
                return {...l, serials: keep, qty: keep.length + l.loose};
            }).filter(l => l.qty > 0);
            // طلب المتجر (w) يبقى مرتبطًا بفاتورته بعد الاستعادة، ومدفوعه المسبق دفعة ثابتة كما عند تحميله (BUG-4381)
            const web = x.requestId?.startsWith('w') ? onlineNow.find(o => o.key === x.requestId) : null;
            if (x.requestId && x.acceptUrl && (document.querySelector(`[data-req="${x.requestId}"]`) || soNow.some(o => o.key === x.requestId) || web)) { requestId = x.requestId; acceptUrl = x.acceptUrl; hold = x.hold || {}; $('reqBadge').textContent = x.requestNo; $('reqBadge').classList.remove('hidden'); }
            if (web && +web.prepaid > 0) pays = [{method: 'online', amount: money(+web.prepaid), touched: true}];
            if (x.draft && !requestId) draftBadge(x.draft);
            syncDeposit(); render(); renderHits();
            if (lost.length) flash(__('قطع بِيعت بعد التعليق وحُذفت: ') + lost.join(__('، ')));
        }
        function park(silent = false) {
            if (!cart.length) return silent || flash(__('لا يوجد أصناف لتعليقها'));
            saveParked([...parkedList(), snapshot()]);
            clear(); renderHits();
            if (!silent) flash(__('تم تعليق الفاتورة — استرجعها من «المعلقة» (F7)'));
            focusScan();
        }
        function parked() {
            const list = parkedList();
            const fmt = {format: d => { const k = Object.fromEntries(new Intl.DateTimeFormat('en-GB', {timeZone: TZ, day: '2-digit', month: '2-digit', hour: '2-digit', minute: '2-digit', hourCycle: 'h23'}).formatToParts(d).map(x => [x.type, x.value])); return `${k.day}/${k.month} ${k.hour}:${k.minute}`; }};
            $('parkList').innerHTML = list.length ? list.slice().reverse().map(x => `
                <div class="flex items-center gap-3 rounded-xl border border-slate-200 p-3 dark:border-slate-700">
                    <div class="min-w-0 flex-1">
                        <div class="truncate font-semibold">${esc(x.partyName)}${x.requestNo ? ` <span class="badge">${esc(x.requestNo)}</span>` : ''}</div>
                        <div class="truncate text-xs text-slate-500">${x.cart.length} ${__('صنف')} · ${esc(x.cart.slice(0, 3).map(l => l.name).join(__('، ')))}${x.cart.length > 3 ? '…' : ''}</div>
                        <div class="text-xs text-slate-500" dir="ltr">${fmt.format(new Date(x.at))}</div>
                    </div>
                    <b class="tabular-nums">${money(x.total)}</b>
                    <button type="button" data-restore="${x.id}" class="btn btn-primary !px-3 !py-1.5">${__('استرجاع')}</button>
                    <button type="button" data-drop="${x.id}" class="text-rose-600" title="${__('حذف')}" aria-label="${__('حذف')}">✕</button>
                </div>`).join('') : `<div class="py-8 text-center text-sm text-slate-500">${__('لا توجد فواتير معلقة')}</div>`;
            if (!$('parkDlg').open) $('parkDlg').showModal();
        }
        $('parkList').addEventListener('click', e => {
            const r = e.target.closest('[data-restore]'), d = e.target.closest('[data-drop]');
            if (d) {
                const x = parkedList().find(y => y.id === +d.dataset.drop);
                if (x && confirm(__('حذف الفاتورة المعلقة؟ يُسجَّل الحذف في سجل الرقابة.'))) {
                    audit('parked_deleted', {item: 'معلقة · ' + (x.partyName || 'عميل نقدي'), lines: x.cart.length, quantity: x.cart.reduce((s, l) => s + (+l.qty || 0), 0), amount: +x.total || 0});
                    saveParked(parkedList().filter(y => y.id !== x.id)); parked();
                }
                return;
            }
            if (!r) return;
            const x = parkedList().find(y => y.id === +r.dataset.restore);
            if (!x) return;
            saveParked(parkedList().filter(y => y.id !== x.id));
            if (cart.length) park(true);
            restoreSnap(x);
            $('parkDlg').close(); focusScan();
        });

        // ===== تابات الفواتير: كل تاب فاتورة مستقلة (العميل والأصناف والملاحظة)، والمحفوظ على هذا الجهاز لكل صندوق =====
        // التاب الحالي حي في الشاشة، والباقي snapshot. إغلاق تاب فيه أصناف يحوّله للمعلقة (ما ينحذف شي بدون أثر)
        const TK = 'pos.tabs.' + register, MAX_TABS = @json(\App\Platform\PosControls::maxTabs($est));
        const loadTabs = () => { try { const t = JSON.parse(localStorage.getItem(TK) || 'null'); return t?.list?.length ? t : null; } catch { return null; } };
        var tabs = loadTabs() || {active: 1, list: [{id: 1, n: 1, snap: null}]};
        const saveTabs = () => localStorage.setItem(TK, JSON.stringify(tabs));
        const freeN = () => { let n = 1; while (tabs.list.some(t => t.n === n)) n++; return n; };
        function renderTabs() {
            const el = $('invTabs');
            if (!el || typeof tabs === 'undefined') return;
            const partyName = () => { const o = $('party').selectedOptions[0]; return o?.value ? o.textContent.split(' · ')[0] : ''; };
            el.innerHTML = tabs.list.map((t, i) => {
                const on = t.id === tabs.active, lines = on ? cart.length : (t.snap?.cart.length || 0), total = on ? totals().total : (+t.snap?.total || 0);
                const who = on ? partyName() : (t.snap?.party ? t.snap.partyName : '');
                return `<div class="inv-tab${on ? ' inv-tab-on' : ''}">
                    <button type="button" role="tab" aria-selected="${on}" data-tab-go="${t.id}" title="Alt+${i + 1}">
                        <span class="font-semibold">${__('فاتورة')} ${t.n}</span>${who ? `<span class="max-w-28 truncate opacity-70">${esc(who)}</span>` : ''}${lines ? `<span class="inv-tab-amt tabular-nums">${money(total)}</span>` : ''}
                    </button>${tabs.list.length > 1 ? `<button type="button" data-tab-close="${t.id}" class="inv-tab-x" aria-label="${__('إغلاق فاتورة')} ${t.n}" title="${lines ? __('إغلاق (تنتقل للمعلقة)') : __('إغلاق')}">✕</button>` : ''}
                </div>`;
            }).join('') + (tabs.list.length < MAX_TABS ? `<button type="button" data-tab-new class="inv-tab-new" title="${__('فاتورة جديدة (Alt+N)')}">${__('+ فاتورة')}</button>` : '');
        }
        function switchTab(id) {
            const next = tabs.list.find(t => t.id === id);
            if (!next || id === tabs.active) return;
            const cur = tabs.list.find(t => t.id === tabs.active);
            if (cur) cur.snap = cart.length || $('party').value || $('note').value ? snapshot() : null;
            tabs.active = id;
            const snap = next.snap; next.snap = null;
            snap ? restoreSnap(snap) : clear();
            saveTabs(); renderTabs(); focusScan();
        }
        function newTab() {
            if (tabs.list.length >= MAX_TABS) return flash(__('الحد :x فواتير مفتوحة — أصدر إحداها أو علّقها').replace(':x', MAX_TABS));
            const id = Math.max(...tabs.list.map(t => t.id)) + 1;
            tabs.list.push({id, n: freeN(), snap: null});
            switchTab(id);
        }
        function closeTab(id) {
            if (tabs.list.length < 2) return;
            const t = tabs.list.find(x => x.id === id);
            if (!t) return;
            const idx = tabs.list.indexOf(t), moved = id === tabs.active ? cart.length > 0 : !!t.snap?.cart.length;
            if (id === tabs.active) {
                if (cart.length) park(true);
                tabs.list.splice(idx, 1);
                const next = tabs.list[Math.min(idx, tabs.list.length - 1)];
                tabs.active = next.id;
                const snap = next.snap; next.snap = null;
                snap ? restoreSnap(snap) : clear();
            } else {
                if (t.snap?.cart.length) saveParked([...parkedList(), t.snap]);
                tabs.list.splice(idx, 1);
            }
            if (moved) flash(__('الفاتورة المغلقة انتقلت للمعلقة (F7)'));
            saveTabs(); renderTabs(); focusScan();
        }
        $('invTabs').addEventListener('click', e => {
            const go = e.target.closest('[data-tab-go]'), x = e.target.closest('[data-tab-close]');
            if (x) return closeTab(+x.dataset.tabClose);
            if (go) return switchTab(+go.dataset.tabGo);
            if (e.target.closest('[data-tab-new]')) newTab();
        });
        // التابات من جلسة سابقة: التاب النشط يبدأ من حالته المحفوظة
        // إلا إن فُتحت الصفحة لتحصيل طلب (?online أو ?request): الطلب يُحمَّل ولا تحل محله الفاتورة المحفوظة (BUG-4381)، وهذه تنتقل للمعلقة ما لم تكن الطلب نفسه
        const AUTO_REQ = @json($autoOnline ? 'w'.(int) $autoOnline : ($autoRequest ? 'r'.(int) $autoRequest : null));
        { const a = tabs.list.find(t => t.id === tabs.active) || tabs.list[0]; tabs.active = a.id; if (a.snap) { const snap = a.snap; a.snap = null;
            if (!AUTO_REQ) queueMicrotask(() => { restoreSnap(snap); saveTabs(); });
            else if (snap.requestId !== AUTO_REQ && snap.cart?.length) queueMicrotask(() => { saveParked([...parkedList(), snap]); saveTabs(); flash(__('الفاتورة السابقة انتقلت للمعلقة (F7)')); });
        } }
        addEventListener('pagehide', () => { const cur = tabs.list.find(t => t.id === tabs.active); if (cur) { cur.snap = cart.length || $('party').value ? snapshot() : null; saveTabs(); } });

        // حركة نقدية على الدرج أثناء الوردية
        // النوع المرسل: سحب/إيداع، أو الصرف النثري حسب «على من؟» (expense | advance | custody)
        const cashKind = () => {
            const k = document.querySelector('#cashForm [name=kind]:checked')?.value || 'drop';
            const on = document.querySelector('#cashForm [name=on]:checked')?.value || 'shop';
            return k === 'expense' && on !== 'shop' ? on : k;
        };
        function cashSync() {
            const k = cashKind(), petty = ['expense', 'supplier', 'advance', 'custody'].includes(k);
            $('cashOnBox').classList.toggle('hidden', !petty);
            $('cashAccBox').classList.toggle('hidden', petty); $('cashExpBox').classList.toggle('hidden', k !== 'expense');
            $('cashEmpBox').classList.toggle('hidden', k !== 'advance'); $('cashCusBox').classList.toggle('hidden', k !== 'custody'); $('cashSupBox').classList.toggle('hidden', k !== 'supplier');
            // العهد تُسترد بالإيداع فقط
            const cg = $('cashAcc').querySelector('optgroup[data-custody]');
            if (cg) { cg.hidden = cg.disabled = k !== 'pay_in'; if (k !== 'pay_in' && $('cashAcc').selectedOptions[0]?.parentElement === cg) $('cashAcc').selectedIndex = 0; }
            $('cashAccLbl').textContent = k === 'drop' ? __('إلى') : __('من');
            $('cashHint').textContent = {drop: __('تُخرج النقدية من الدرج إلى خزنة أو بنك (تسليم فائض الدرج) — تُنقص النقد المتوقع.'), pay_in: __('تُدخل نقدية إلى الدرج (فكة أو تعزيز أو باقي عهدة) — تزيد النقد المتوقع.'),
                expense: __('مصروف أو شراء نثري للمحل (مستلزمات، ضيافة، صيانة…) يُدفع من الدرج ويُسجَّل على الوردية والقسم بنوعه.'),
                supplier: __('دفعة نقدية لمورد من الدرج بسند صرف: تُخفّض مستحقه وتُسدَّد بها أقدم فواتيره.'),
                advance: __('سلفة على الموظف تُصرف من الدرج وتُخصم من راتبه بالأقساط (تظهر في الموارد البشرية ← السلف).'),
                custody: __('عهدة نقدية في ذمة الموظف: يصرف منها ثم يُرجع الباقي بـ«إيداع في الدرج ← استرداد عهدة»، وتُسجَّل فواتيرها مصروفات من حساب عهدته.')}[k];
        }
        function cashDlg() {
            if (!OPEN || !$('cashDlg')) return;
            $('cashForm').reset(); $('cashErr').classList.add('hidden'); $('cashOk').classList.add('hidden'); cashSync();
            $('cashDlg').showModal(); $('cashAmt').focus();
        }
        $('cashForm')?.addEventListener('change', e => { if (e.target.name === 'kind' || e.target.name === 'on') cashSync(); });
        $('cashForm')?.addEventListener('submit', async e => {
            e.preventDefault();
            const k = cashKind(), btn = $('cashBtn'); btn.disabled = true; $('cashErr').classList.add('hidden'); $('cashOk').classList.add('hidden');
            try {
                const r = await post(`{{ route('pos.cash') }}`, {cash_register_id: register, kind: k, amount: $('cashAmt').value,
                    account_id: ['drop', 'pay_in'].includes(k) ? +$('cashAcc').value : null, expense_type: k === 'expense' ? $('cashExp').value : null,
                    employee_id: k === 'advance' ? +$('cashEmp').value : null, installments: k === 'advance' ? +$('cashInst').value || 1 : null,
                    custodian_id: k === 'custody' ? +$('cashCus').value : null, party_id: k === 'supplier' ? +$('cashSup').value : null, notes: $('cashNote').value});
                const d = await r.json().catch(() => ({}));
                if (!r.ok) throw new Error(d.errors ? Object.values(d.errors).flat()[0] : (d.message || __('تعذر التسجيل.')));
                $('cashOk').innerHTML = `<div class="font-semibold">✓ ${esc(d.message)}</div><div class="mt-1 text-slate-500">${__('النقد المتوقع في الدرج الآن:')} <span class="font-semibold tabular-nums text-slate-900 dark:text-white">${money(d.expected_cash)}</span></div>${d.warning ? `<div class="mt-1 text-amber-700 dark:text-amber-400">${esc(d.warning)}</div>` : ''}`;
                $('cashOk').classList.remove('hidden'); $('cashAmt').value = ''; $('cashNote').value = '';
            } catch (err) { $('cashErr').textContent = err.message; $('cashErr').classList.remove('hidden'); }
            btn.disabled = false;
        });

        function clearAsk() {
            if (!cart.length) { clear(); renderHits(); return focusScan(); }
            $('clrInfo').textContent = __(':x صنف بإجمالي :y — لن تُسجَّل الفاتورة.').replace(':x', cart.length).replace(':y', money(totals().total));
            $('clrReason').value = ''; $('clrChips').querySelectorAll('[data-r]').forEach(b => b.setAttribute('aria-pressed', 'false'));
            $('clrDlg').showModal(); $('clrReason').focus();
        }
        $('clrChips').addEventListener('click', e => {
            const b = e.target.closest('[data-r]'); if (!b) return;
            $('clrChips').querySelectorAll('[data-r]').forEach(x => x.setAttribute('aria-pressed', String(x === b)));
            $('clrReason').value = b.dataset.r;
        });
        $('clrForm').addEventListener('submit', e => {
            e.preventDefault();
            const party = $('party').selectedOptions?.[0];
            audit('sale_cleared', {item: party?.value ? party.textContent.split(' · ')[0] : 'عميل نقدي', lines: cart.length, quantity: cart.reduce((s, l) => s + (+l.qty || 0), 0), amount: totals().total, reason: $('clrReason').value.trim() || null});
            $('clrDlg').close(); clear(); renderHits(); focusScan();
        });
        const keys = () => $('keysDlg').showModal();
        // فحص السعر: سعر الصنف بوحداته والعرض الساري والمتوفر هنا وفي باقي الفروع — بدون إضافة للفاتورة
        function priceCheck() {
            $('pcScan').value = ''; $('pcHits').classList.add('hidden'); $('pcOut').innerHTML = '';
            $('priceDlg').showModal(); $('pcScan').focus();
        }
        function pcFind(q) {
            q = q.trim(); if (!q) return [];
            if (codeHit(q)) return [codeHit(q)];
            const sc = scaleHit(q); if (sc?.p) return [sc];
            const words = fold(q).split(' ');
            return products.filter(p => !FEE_SKUS.includes(p.sku) && words.every(w => hay(p).includes(w))).slice(0, 8).map(p => ({p, qty: 1}));
        }
        let pcAlts = [];
        function pcShow(hit) {
            const p = hit.p, qtyTxt = n => (+n).toLocaleString('en-US', {maximumFractionDigits: 3});
            $('pcHits').classList.add('hidden');
            const promo = promoFor({id: p.id, qty: 1, price: shownPrice(p), factor: 1});
            const unitRows = p.units.filter(u => u.factor !== 1 || u.name !== p.unit).map(u => `<div class="flex justify-between gap-3 py-1"><span>${esc(u.name)} <span class="text-xs text-slate-500">(${qtyTxt(u.factor)} ${esc(p.unit)})</span></span><span class="tabular-nums font-semibold">${money(shownPrice(p, u))}</span></div>`).join('');
            const stockTxt = !p.stocked ? __('خدمة — بدون مخزون') : `${qtyTxt(p.stock)} ${esc(p.unit)}` + (p.reserved > 0 ? ` <span class="text-xs text-slate-500">(${__('محجوز')} ${qtyTxt(p.reserved)})</span>` : '');
            $('pcOut').innerHTML = `<div class="flex gap-3">${p.img ? `<img src="${esc(p.img)}" alt="" class="size-16 shrink-0 rounded-xl object-cover">` : ''}
                <div class="min-w-0"><div class="font-bold">${esc(p.name)}${p.variant ? ` <span class="text-sm font-normal text-slate-500">${esc(p.variant)}</span>` : ''}</div>
                <div class="text-xs text-slate-500" dir="ltr">${esc(p.sku)}${p.category ? ' · ' + esc(p.category) : ''}</div></div></div>
                <div class="mt-3 flex items-end justify-between rounded-xl border border-slate-200 p-3 dark:border-slate-700"><span class="text-sm">${__('السعر')} / ${esc(p.unit)} <span class="text-xs text-slate-500">${TAX_FREE ? '' : INCL ? __('شامل الضريبة') : __('قبل الضريبة')}</span></span>
                <span class="text-2xl font-bold tabular-nums">${money(hit.price ?? shownPrice(p))}</span></div>
                ${hit.qty > 1 ? `<p class="mt-1 text-xs text-slate-500">${__('هذا الباركود =')} ${qtyTxt(hit.qty)} ${esc(p.unit)}${hit.price ? __(' بسعر ') + money(hit.price) : ''}</p>` : ''}
                ${promo ? `<p class="mt-2 rounded-lg bg-slate-100 px-3 py-2 text-sm dark:bg-slate-800">${__('عرض ساري:')} <b>${esc(promo.name)}</b>${promo.summary ? ' — ' + esc(promo.summary) : ''}</p>` : ''}
                ${unitRows ? `<div class="mt-2 divide-y divide-slate-100 text-sm dark:divide-slate-800">${unitRows}</div>` : ''}
                ${p.bundle ? `<p class="mt-2 text-xs text-slate-500">${__('الطقم:')} ${esc(p.bundle)}</p>` : ''}
                <div class="mt-3 flex justify-between text-sm"><span>${__('المتوفر في هذا الصندوق')}</span><span class="tabular-nums font-semibold">${stockTxt}</span></div>
                ${p.stocked && !p.bundle ? `<div id="pcAvail" class="mt-2 text-sm text-slate-500">${__('جارٍ تحميل بقية الفروع…')}</div>` : ''}
                ${p.ing ? `<p class="mt-2 text-sm"><span class="text-slate-500">${__('المادة الفعالة')}:</span> <span dir="auto">${esc(p.ing)}</span>${p.rx ? ` <span class="badge ms-1">${__('بوصفة طبية')}</span>` : ''}</p>` : ''}
                ${PREORD && p.stocked && !p.bundle ? `<div class="mt-3 flex items-center justify-between gap-3 rounded-xl border border-dashed border-slate-300 px-3 py-2 text-sm dark:border-slate-600"><span class="text-slate-500">${p.stock > 0 ? __('يطلبه العميل بكمية أكبر؟') : __('غير متوفر؟ سجّل طلبًا مسبقًا للعميل أو للمستودع.')}</span><button type="button" class="btn btn-ghost !py-1.5 text-sm" data-pc-pre>${__('طلب مسبق')}</button></div>` : ''}
                ${(pcAlts = altsOf(p)).length ? `<div class="mt-3"><div class="mb-1 text-xs font-semibold text-slate-500">${__('البدائل والمشابهة')}</div><div class="divide-y divide-slate-100 text-sm dark:divide-slate-800">${pcAlts.map(a => altRow(a, false)).join('')}</div></div>` : ''}`;
            $('pcOut').querySelector('[data-pc-pre]')?.addEventListener('click', () => { $('priceDlg').close(); preorder(p); });
            if (!p.stocked || p.bundle) return;
            fetch(`{{ url('/pos/availability') }}/${p.id}`, {headers: {Accept: 'application/json'}})
                .then(r => r.ok ? r.json() : Promise.reject())
                .then(d => {
                    const el = $('pcAvail'); if (!el) return;
                    el.className = 'mt-2 text-sm';
                    el.innerHTML = d.locations.length
                        ? `<div class="mb-1 text-xs font-semibold text-slate-500">${__('التوفر في الفروع')}</div><div class="divide-y divide-slate-100 dark:divide-slate-800">` + d.locations.map(l => `<div class="flex justify-between gap-3 py-1"><span class="min-w-0">${esc(l.branch)} · ${esc(l.location)}</span><span class="tabular-nums ${l.available > 0 ? 'font-semibold' : 'text-slate-400'}">${qtyTxt(l.available)}${l.reserved > 0 ? ` <span class="text-xs text-slate-500">(+${qtyTxt(l.reserved)} ${__('محجوز')})</span>` : ''}</span></div>`).join('') + `</div><div class="mt-1 flex justify-between border-t border-slate-200 pt-1 font-semibold dark:border-slate-700"><span>${__('الإجمالي المتاح')}</span><span class="tabular-nums">${qtyTxt(d.total)}</span></div>`
                        : `<span class="text-slate-500">${__('لا يوجد مخزون في أي فرع.')}</span>`;
                })
                .catch(() => { const el = $('pcAvail'); if (el) el.textContent = online ? __('تعذّر تحميل توفر الفروع.') : __('عرض توفر الفروع يحتاج إلى اتصال.'); });
        }
        $('pcScan').addEventListener('keydown', e => {
            if (e.key !== 'Enter') return;
            e.preventDefault();
            const hits = pcFind(e.target.value);
            if (!hits.length) { $('pcHits').classList.add('hidden'); $('pcOut').innerHTML = `<p class="text-sm text-slate-500">${__('لم يُعثر على صنف بهذا الرمز أو الاسم.')}</p>`; return; }
            if (hits.length === 1) { pcShow(hits[0]); e.target.select(); return; }
            $('pcOut').innerHTML = '';
            $('pcHits').innerHTML = hits.map((h, i) => `<button type="button" data-i="${i}" class="flex w-full justify-between gap-2 rounded-lg px-3 py-2 text-start text-sm hover:bg-slate-100 dark:hover:bg-slate-800"><span class="min-w-0 truncate">${esc(h.p.name)}${h.p.variant ? ' · ' + esc(h.p.variant) : ''}</span><span class="tabular-nums">${money(shownPrice(h.p))}</span></button>`).join('');
            $('pcHits').classList.remove('hidden');
            $('pcHits').querySelectorAll('button').forEach(b => b.onclick = () => { pcShow(hits[+b.dataset.i]); $('pcScan').select(); });
        });

        function loadRequest(r) {
            clear(); requestId = r.key; acceptUrl = r.accept; hold = r.hold || {};
            $('party').value = r.party_id || '';
            // طلب الأونلاين: السعر مثبّت وقت الطلب (i.price)؛ طلب الموظف بالسعر الحالي
            r.items.forEach(i => { const p = products.find(x => x.id === i.product_id); if (!p) return; if (p.track) { for (let k = 0; k < Math.round(+i.quantity * (p.units.find(u => u.id === i.unit_id)?.factor ?? 1)); k++) addSerial(p, i.serials?.[k] ?? null); const t = cart.find(l => l.id === p.id && l.track); t.discount = +i.discount || 0; if (i.price != null) Object.assign(t, {price: +i.price, base: +i.price, fixed: true, locked: true}); return; } add(p, +i.quantity, i.price ?? null, p.units.find(u => u.id === i.unit_id) ?? null, null, null); Object.assign(cart[cart.length - 1], {discount: +i.discount || 0, locked: i.price != null}, i.desc ? {desc: i.desc} : {}); });
            // المدفوع في المتجر (كاملًا أو عربونًا): دفعة ثابتة، والكاشير يحصّل الباقي فقط
            if (+r.prepaid > 0) pays = [{method: 'online', amount: money(+r.prepaid), touched: true}];
            $('reqBadge').textContent = (r.key?.startsWith('w') ? __('تسليم طلب إلكتروني ') : r.key?.startsWith('q') ? __('إقفال أمر البيع ') : __('تحصيل طلب ')) + r.number + (r.customer ? ' · ' + r.customer : ''); $('reqBadge').classList.remove('hidden');
            render();
        }

        // آخر سطر: + يزيد (والمتتبَّع يضيف القطعة التالية)، − ينقص، Delete يحذف — لما خانة البحث فاضية
        function bumpLast(d) {
            const l = cur();
            if (!l) return;
            if (d > 0 && l.track) return addSerial(products.find(p => p.id === l.id));
            const before = snap(l);
            if (l.track) { if (l.loose) l.loose--; else l.serials.pop(); l.qty = l.serials.length + l.loose; }
            else l.qty = Math.round((+l.qty + d) * 1000) / 1000;
            if (l.qty <= 0) cart.splice(cart.indexOf(l), 1);
            if (d < 0) auditLine({...l, qty: Math.max(0, l.qty)}, before);
            render();
        }
        $('scan').addEventListener('keydown', e => {
            if (!e.target.value && ['+', '-', 'Delete'].includes(e.key) && cart.length) { e.preventDefault(); return e.key === 'Delete' ? (l => { const before = snap(l); cart.splice(cart.indexOf(l), 1); auditLine({...l, qty: 0}, before); render(); })(cur()) : bumpLast(e.key === '+' ? 1 : -1); }
            const listOpen = !$('hits').classList.contains('hidden') && hitList.length;
            if (listOpen && ['ArrowDown', 'ArrowUp'].includes(e.key)) { e.preventDefault(); hi = (hi + (e.key === 'ArrowDown' ? 1 : -1) + hitList.length) % hitList.length; return renderHits(); }
            if (e.key === 'Escape' && !$('hits').classList.contains('hidden')) { e.preventDefault(); return $('hits').classList.add('hidden'); }
            // Alt+Enter = ملء الشاشة (معالج الاختصارات)، لا إدخال ولا دفع (TAS-2908)
            if (e.key !== 'Enter' || e.altKey) return;
            e.preventDefault(); e.target.placeholder = SCAN_PH;
            if (RST?.scanSeat(e.target.value.trim())) { e.target.value = ''; return renderHits(); } // رمز QR طاولة (TAS-3703)
            let v = e.target.value.trim().replace(/[٠-٩]/g, d => d.charCodeAt(0) - 1632).replace('٫', '.'), times = 1;
            // رقم بخانة أو خانتين = كمية دائمًا (حتى لو طابق رقم صنف)، والأطول كمية إذا لم يكن رمز صنف
            const isQty = x => SHORT_QTY.test(x) || (/^\d{1,5}(?:[.,]\d{1,3})?$/.test(x) && !codeHit(x));
            // «رقم البند*» يختار البند، و«رقم البند*الكمية» يضبط كميته (لو الكمية مو رمز صنف)
            const ln = v.match(/^(\d{1,3})\s*[*×xX]\s*(.*)$/), li = ln ? +ln[1] - 1 : -1;
            if (ln && !ln[2] && cart.length) { if (!cart[li]) return flash(__('لا يوجد بند رقم :x — عدد البنود :y').replace(':x', ln[1]).replace(':y', cart.length)); curLine = cart[li]; e.target.value = ''; $('err').classList.add('hidden'); render(); e.target.placeholder = `${__('البند')} ${ln[1]}: ${curLine.name} — ${__('اكتب الكمية واضغط Enter')}`; return; }
            // «رقم البند*الكمية» يزيد البند بالكمية (1*2 = البند الأول + 2)
            if (ln && cart[li] && isQty(ln[2])) return setQty(cart[li], Math.round((cart[li].qty + +ln[2].replace(',', '.')) * 1000) / 1000);
            // رقم + Enter = كمية البند الحالي
            if (cart.length && isQty(v) && !scaleHit(v)) return setQty(cur(), v);
            // «3*باركود» أو «3×باركود» = نفس الصنف بكمية 3
            const q = v.match(/^(\d+(?:[.,]\d+)?)\s*[*×xX]\s*(.+)$/);
            if (q) { times = +q[1].replace(',', '.'); v = q[2].trim(); }
            if (!v && !q && cart.length) return quickPay(); // Enter على خانة فاضية = الدفع
            if (addCode(v, times, true)) { e.target.value = ''; renderHits(); }
        });
        // الرمز (باركود، رقم صنف، ملصق ميزان، رقم تسلسلي) إلى السلة. list = خانة البحث: غير الرمز يختار من قائمة النتائج
        function addCode(v, times = 1, list = false) {
            let m = codeHit(v);
            if (!m && v) { const sc = scaleHit(v); if (sc?.miss) return flash(__('ملصق ميزان لصنف رقم :x — لا يوجد صنف موزون بهذا الرقم').replace(':x', sc.miss)); if (sc) m = sc; }
            if (!m && v) { const sn = v.toUpperCase().replace(/\s+/g, ''); const p = products.find(x => x.sn.includes(sn)); if (p) m = {p, qty: 1, serial: sn}; }
            if (!m && list && hitList.length) return pickHit(hi, times > 0 ? times : 1); // مو باركود: المحدد من القائمة
            if (!m && v && CAN_ADD) return LIB && /^\d{6,}$/.test(v) ? libScan(v, times) : newProduct(v); // البحث ما لقى شي: المكتبة ثم الإضافة السريعة
            if (!m) { if (v && SOUNDS) window.prefBeep?.('err'); return v && flash(__('لا يوجد صنف بالرمز «:x»').replace(':x', v)); }
            if (!(times > 0)) return flash(__('الكمية غير صحيحة'));
            if (m.p.track) { add(m.p, 1, null, null, m.serial); for (let k = 1; k < Math.round(times); k++) addSerial(m.p); }
            else add(m.p, Math.round(m.qty * times * 1000) / 1000, m.price, m.unit, m.serial, scanMods(m.p));
            return true;
        }
        // قارئ الباركود في أي مكان من نقطة البيع (TAS-3476): القارئ يكتب كلوحة مفاتيح بسرعة (أقل من 50 م.ث بين الحرفين) وينهي بـ Enter أو Tab.
        // يلتقط السلسلة والمؤشر خارج الحقول (على الصفحة أو زر أو السلة) ويضيف الصنف دون تركيز خانة البحث، فلا تفتح لوحة المفاتيح على الشاشة.
        // الكتابة اليدوية والحقول الأخرى والنوافذ المفتوحة لا يمسها. والحرف بـ e.code فيعمل القارئ مع تخطيط لوحة المفاتيح العربي أيضًا
        const wedge = {buf: '', at: 0};
        const editable = el => el?.isContentEditable || el?.tagName === 'TEXTAREA' || el?.tagName === 'SELECT' || (el?.tagName === 'INPUT' && !/^(button|submit|reset|checkbox|radio|range|color|file|image)$/.test(el.type));
        addEventListener('keydown', e => {
            if (e.target === $('scan') || editable(e.target) || document.querySelector('dialog[open]') || e.ctrlKey || e.altKey || e.metaKey) return void (wedge.buf = '');
            if (e.key === 'Shift') return; // القارئ يضغط Shift قبل الحرف الكبير
            const now = performance.now(), fast = now - wedge.at < 50;
            wedge.at = now;
            if (['Enter', 'Tab'].includes(e.key)) {
                const code = fast ? wedge.buf : '';
                wedge.buf = '';
                if (code.length < 4) return;
                e.preventDefault(); e.stopImmediatePropagation(); // Enter لا يضغط الزر المركّز، وTab لا ينقل التركيز
                $('err').classList.add('hidden');
                return void addCode(code.replace(/[٠-٩]/g, d => d.charCodeAt(0) - 1632));
            }
            if (e.key.length !== 1) return void (wedge.buf = '');
            const ch = /^[\x21-\x7e]$/.test(e.key) ? e.key : (e.code.match(/^(?:Digit|Numpad)(\d)$/)?.[1] ?? e.code.match(/^Key([A-Z])$/)?.[1] ?? e.key);
            wedge.buf = fast ? wedge.buf + ch : ch;
        }, true);
        function setQty(l, raw) {
            const n = Math.round(+String(raw).replace(',', '.') * 1000) / 1000;
            if (!(n > 0)) return flash(__('الكمية غير صحيحة'));
            if (l.track) { curLine = l; render(); return flash(__('«:x» برقم تسلسلي — الكمية = عدد القطع، امسح أرقامها').replace(':x', l.name)); }
            const before = snap(l);
            l.qty = n; curLine = l;
            auditLine(l, before);
            $('err').classList.add('hidden'); $('scan').placeholder = SCAN_PH;
            $('scan').value = ''; hi = 0; renderHits(); render();
        }
        $('scan').addEventListener('input', () => { hi = 0; renderHits(); });
        $('scan').addEventListener('focus', renderHits);
        $('hits').addEventListener('mousedown', e => e.preventDefault()); // الخانة تبقى مركّزة
        $('hits').addEventListener('click', e => { if (e.target.closest('[data-new]')) return newProduct($('scan').value.trim().replace(/^\d+(?:[.,]\d+)?\s*[*×xX]\s*/, '')); const r = e.target.closest('[data-hit]'); if (r) pickHit(+r.dataset.hit); });
        // صنف جديد: الأرقام الطويلة تروح للباركود والباقي للاسم، والحفظ يضيفه للفهرس وللفاتورة
        function newProduct(q) {
            const f = $('newForm'); if (!f) return;
            f.reset(); f.querySelectorAll('.pk-err').forEach(p => p.textContent = '');
            if (/^\d{6,}$/.test(q)) f.barcode.value = q; else f.name.value = q;
            $('scan').value = ''; renderHits(); newShown();
            $('newDlg').showModal(); (f.name.value ? f.price : f.name).focus();
        }
        function newShown() {
            const f = $('newForm'), pr = +f.price.value || 0, stocked = f.type.value === 'stock';
            f.querySelector('[data-n-stock]').hidden = !stocked;
            $('nShown').textContent = money(INCL ? pr : pr * (1 + VAT / 100));
        }
        $('newForm')?.addEventListener('input', newShown);
        $('newForm')?.addEventListener('submit', async e => {
            e.preventDefault();
            const f = e.target, btn = $('nSave'), err = (k, m) => { f.querySelector(`[data-err="${k}"]`).textContent = m; };
            f.querySelectorAll('.pk-err').forEach(p => p.textContent = '');
            if (!f.name.value.trim()) { err('name', __('اكتب اسم الصنف.')); return f.name.focus(); }
            if (f.price.value === '') { err('price', __('اكتب سعر البيع.')); return f.price.focus(); }
            btn.disabled = true; btn.textContent = __('جارٍ الحفظ…');
            try {
                const r = await fetch(@json(route('pos.products.quick', $register)), {method: 'POST', credentials: 'same-origin',
                    headers: {'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content},
                    body: JSON.stringify({type: f.type.value, name: f.name.value.trim(), price: f.price.value, cost: f.cost.value || null, barcode: f.barcode.value.trim() || null, unit: f.unit.value.trim() || null, opening_qty: f.type.value === 'stock' ? (f.opening_qty.value || null) : null})});
                const d = await r.json().catch(() => ({}));
                if (r.ok) {
                    products.push(d.product); indexProduct(d.product);
                    $('newDlg').close(); add(d.product); focusScan();
                    return;
                }
                Object.entries(d.errors || {}).forEach(([k, v]) => err(f.querySelector(`[data-err="${k}"]`) ? k : 'name', v[0]));
                if (!d.errors) err('name', d.message || __('لم يُحفظ — حاول مرة أخرى.'));
            } catch { err('name', __('لا يوجد اتصال بالخادم — إضافة الأصناف تحتاج إلى اتصال بالإنترنت.')); }
            finally { btn.disabled = false; btn.textContent = __('حفظ وإضافة للفاتورة'); }
        });
        document.addEventListener('click', e => { if (!e.target.closest('#hits, #scan')) $('hits').classList.add('hidden'); });
        function pickVariant(parentId) {
            const vs = products.filter(p => p.parent_id === parentId).sort((a, b) => a.vsort - b.vsort);
            // أحجام الصنف (TAS-3404): الحجم والإضافات في نافذة واحدة، والسطر بالحجم المختار نفسه
            if (vs.length && vs.every(v => v.vtitle !== undefined)) {
                const first = vs.find(v => !v.out && !(v.stocked && v.stock <= 0)) || vs.find(v => !v.out) || vs[0];
                return pickMods(first, null, (m, size) => add(size, 1, null, null, null, size.mods?.length ? m : null), vs);
            }
            $('vTitle').textContent = vs[0]?.group ?? '';
            $('vList').innerHTML = vs.map(v => `
                <button type="button" data-v="${v.id}" class="rounded-xl border border-slate-200 p-3 text-start transition hover:border-brand-500 dark:border-slate-700 ${v.stocked && v.stock <= 0 ? 'opacity-60' : ''}">
                    <div class="font-semibold">${esc(v.variant)}</div>
                    <div class="mt-1 flex items-end justify-between gap-2"><span class="font-bold text-brand-600">${money(v.price)}</span><span class="text-xs ${v.stock <= 0 ? 'text-rose-600' : 'text-slate-500'}">${v.stocked ? v.stock : ''}</span></div>
                </button>`).join('');
            $('variantDlg').showModal();
        }
        $('vList').addEventListener('click', e => { const b = e.target.closest('[data-v]'); if (b) { add(products.find(p => p.id === +b.dataset.v)); $('variantDlg').close(); } });
        $('cart').addEventListener('change', e => {
            const i = e.target.dataset.i, f = e.target.dataset.f; if (i === undefined) return;
            if (f === 'price') return setPrice(cart[i], Math.max(0, +e.target.value));
            if (f === 'discount') { const er = minErr(cart[i], cart[i].price, Math.max(0, +e.target.value)); if (er) { flash(er); return render(); } }
            const prev = cart[i][f], l = cart[i], before = snap(l);
            l[f] = Math.max(0, +e.target.value); if (!l.qty) cart.splice(i, 1);
            if (f === 'qty') auditLine(l, before);
            render();
            if (f === 'discount' && needsApproval()) askApproval(+i, prev);
        });
        $('dRel').addEventListener('click', e => { const b = e.target.closest('[data-rel]'); if (b) lfeenPrint('release_slip', b.dataset.rel); });
        $('cart').addEventListener('click', e => {
            const dd = e.target.closest('[data-disc]'); if (dd) return cart[+dd.dataset.disc] && lineDisc(cart[+dd.dataset.disc]);
            const dm = e.target.closest('[data-dmenu]'); if (dm) return cart[+dm.dataset.dmenu] && discMenu(dm, cart[+dm.dataset.dmenu]);
            const b = e.target.closest('[data-step]'); if (!b) return;
            const l = cart[+b.dataset.si]; if (!l || l.track) return;
            const before = snap(l);
            l.qty = Math.max(0, Math.round((+l.qty + +b.dataset.step) * 1000) / 1000);
            if (!l.qty) cart.splice(+b.dataset.si, 1);
            auditLine(l, before);
            render();
        });
        // وضع اللمس: لمسة على الكمية أو الخصم تفتح لوحة الأرقام
        $('cart').addEventListener('click', e => {
            const inp = e.target.closest('input[data-f]'); if (!TOUCH || !inp) return;
            const l = cart[+inp.dataset.i]; if (!l) return;
            if (inp.dataset.f === 'qty') return openPad({title: __('الكمية — ') + l.name, value: String(l.qty), unit: l.unit, validate: (t, v) => v > 0 ? null : __('اكتب الكمية'), onOk: (t, v) => setQty(l, v)});
            if (inp.dataset.f === 'price') return openPad({title: __('السعر — ') + l.name, value: money(l.price), unit: '⃁', validate: (t, v) => v < 0 ? __('قيمة غير صحيحة') : minErr(l, v, +l.discount || 0), onOk: (t, v) => setPrice(l, v)});
        });
        // الصنف داخل أحد التصنيفات أو فروعها
        function inCats(prod, ids) { return !!prod && (prod.cat_ids || [prod.category_id]).some(c => ids.includes(c)); }
        // شرائح اللمس تتنقل في شجرة التصنيفات: «الكل»، ثم مسار المختار، ثم فروعه المباشرة التي فيها أصناف، والأصناف تشمل كل ما تحته
        let tileCat = '', tileList = [];
        function renderTiles() {
            if (!TOUCH && !REST) return;
            const all = products.filter(p => !FEE_SKUS.includes(p.sku)), cur = tileCat === '' ? null : +tileCat;
            // مسارات التصنيف: الصنف في أكثر من تصنيف له مسار لكل منها (TAS-3751)
            const paths = all.flatMap(p => p.cpaths || (p.cpath ? [p.cpath] : []));
            const trail = cur === null ? [] : (paths.find(cp => cp.some(c => c[0] === cur)) || []);
            if (cur !== null && !trail.length) tileCat = '';
            const upto = trail.slice(0, trail.findIndex(c => c[0] === cur) + 1), kids = new Map();
            paths.forEach(cp => { const c = cp[upto.length]; if (c && (upto.length === 0 || cp[upto.length - 1][0] === cur)) kids.set(c[0], c[1]); });
            // الصورة أو الأيقونة قبل اسم التصنيف (TAS-2914)
            const art = id => { const a = CAT_ART[id]; return !a ? '' : a.img ? `<img src="${esc(a.img)}" alt="" class="size-6 shrink-0 rounded-full bg-white object-cover">` : a.svg; };
            const chip = (id, name, on) => `<button type="button" role="tab" aria-selected="${on}" data-cat="${id}" class="tile-cat${on ? ' tile-cat-on' : ''}${CAT_ART[id] ? ' inline-flex items-center gap-1.5 !ps-2' : ''}">${art(id)}${esc(name)}</button>`;
            if (REST) {
                // عمود الفئات: «الرئيسية» لكل الفئات، ثم مسار الفئة المختارة (للرجوع إلى الفئة الأم)، ثم فروعها أو الفئات الرئيسية
                const row = (id, name, on, depth, home) => `<button type="button" data-cat="${id}" aria-current="${on}" class="r-cat${on ? ' r-cat-on' : ''}"${depth ? ` style="padding-inline-start:${.75 + depth * .6}rem"` : ''}>${home ? '<svg class="size-4 shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M3 11.5 12 4l9 7.5M5.5 9.5V20h13V9.5"/></svg>' : art(id)}<span class="min-w-0 break-words">${esc(name)}</span></button>`;
                // الفئة بلا فروع تبقى بين أخواتها مظللة، فيتنقل الكاشير بينها دون الرجوع إلى «الرئيسية»
                let path = upto, list = [...kids];
                if (upto.length && !kids.size) {
                    path = upto.slice(0, -1); const sib = new Map(), par = path.length ? path[path.length - 1][0] : null;
                    paths.forEach(cp => { const c = cp[path.length]; if (c && (par === null || cp[path.length - 1][0] === par)) sib.set(c[0], c[1]); });
                    list = [...sib];
                }
                $('rCats').innerHTML = row('', __('الرئيسية'), tileCat === '', 0, true)
                    + path.map((c, d) => row(c[0], c[1], c[0] === cur, d)).join('')
                    + (path.length ? '<div class="my-1 border-t border-slate-100 dark:border-slate-800 max-lg:hidden"></div>' : '')
                    + list.sort((a, b) => a[1].localeCompare(b[1], 'ar')).map(([id, name]) => row(id, name, id === cur, path.length)).join('');
            }
            $('tileCats').innerHTML = chip('', __('الكل'), tileCat === '') + upto.map(c => chip(c[0], c[1], c[0] === cur)).join('<span class="text-slate-300" aria-hidden="true">›</span>')
                + [...kids].sort((a, b) => a[1].localeCompare(b[1], 'ar')).map(([id, name]) => chip(id, name, false)).join('');
            tileList = groupList(all.filter(p => tileCat === '' || p.cat_ids?.includes(+tileCat)));
            // قائمة بلا أي صورة (مثل منيو مطعم جديد): بطاقات مضغوطة بلا مساحة الصورة، فيظهر أكبر عدد من الأصناف
            const withArt = tileList.some(p => p.img);
            $('tiles').innerHTML = tileList.map((p, i) => {
                const st = tileState(p), name = tileName(p), count = p.group ? `<span class="ptile-count" dir="auto">${variantsTxt(p.count)}</span>` : '';
                // شارة التوفر (TAS-3001): فوق زاوية الصورة حين في القائمة صور، وفي سطر السعر في البطاقات المضغوطة
                // بصيغة مختصرة في سطر واحد: الكمية للمتوفر، و«قليل N»، و«نفد»، ولا شارة لما لا يُتتبّع مخزونه (النص الكامل في title وaria-label)
                const short = st[0] === 'in' ? qtyTxt(p.stock) : st[0] === 'low' ? __('قليل :n').replace(':n', qtyTxt(p.stock)) : st[1];
                const badge = st[0] === 'none' ? '' : `<span class="ptile-st" data-st="${st[0]}" title="${esc(st[1])}">${esc(short)}</span>`;
                return `<button type="button" data-tile="${i}" data-st="${st[0]}" class="ptile" aria-label="${esc(name + ' — ' + st[1])}">
                    ${withArt ? `<span class="ptile-art${p.img ? '' : ' ptile-ph'}">${p.img ? `<img src="${esc(p.img)}" alt="" loading="lazy">` : tileArt(p, name)}${count}</span>${badge.replace('ptile-st', 'ptile-st ptile-st-on')}` : ''}
                    <span class="ptile-body">
                        <span class="ptile-name" dir="auto">${esc(name)}${withArt ? '' : count.replace('ptile-count', 'ptile-count !static ms-1 inline-block whitespace-nowrap align-middle')}</span>
                        <span class="ptile-foot"><span class="ptile-price">${p.group ? (p.min === p.max ? money(p.min) : __('من :n').replace(':n', money(p.min))) : money(shownPrice(p))} <span class="text-xs font-semibold">⃁</span></span>${withArt ? '' : badge}</span>
                    </span>
                </button>`;
            }).join('') || `<p class="col-span-full py-6 text-center text-sm text-slate-500">${__('لا توجد أصناف')}</p>`;
        }
        // حالة الصنف في بطاقته: [المفتاح، النص] — نفد اليوم (المطعم)، أو نفد، أو قليل (عند حد الطلب في موقع الصندوق)، أو متوفر بالكمية، أو بلا تتبع للمخزون
        const qtyTxt = n => String(Math.round(n * 1000) / 1000);
        function tileState(p) {
            if (p.out) return ['out', __('نفد اليوم')];
            if (!p.stocked) return ['none', REST ? __('متاح') : __('بلا تتبع للمخزون')]; // أطباق المطعم بلا مخزون: «متاح»
            if (p.stock <= 0) return ['out', __('نفد')];
            if (p.low && p.stock <= p.low) return ['low', __('قليل · :n').replace(':n', qtyTxt(p.stock))];
            return ['in', __('متوفر · :n').replace(':n', qtyTxt(p.stock))];
        }
        // الاسم بلا رمز الصنف أو الباركود في أوله (أسماء مستوردة مثل «1023 - حليب»)، ويبقى البحث بهما
        function tileName(p) {
            let n = String(p.name || '');
            for (const c of [p.sku, ...(p.barcodes || []).map(b => b.code)]) {
                if (c && n.startsWith(c)) n = n.slice(c.length).replace(/^[\s\-–—·|:#/]+/, '');
            }
            return n.trim() || p.name;
        }
        // بديل الصورة: صورة التصنيف أو أيقونته (أو أقرب تصنيف أب له شكل)، وإلا الحرف الأول من الاسم
        function tileArt(p, name) {
            const id = [...(p.cpath || [])].reverse().map(c => c[0]).find(c => CAT_ART[c]), a = id && CAT_ART[id];
            if (a) return a.img ? `<img src="${esc(a.img)}" alt="" loading="lazy">` : a.svg;
            return `<span aria-hidden="true">${esc(name.trim().charAt(0))}</span>`;
        }
        $('tileCats').addEventListener('click', e => { const b = e.target.closest('[data-cat]'); if (b) { tileCat = b.dataset.cat; renderTiles(); $('tiles').scrollTop = 0; } });
        if (REST) $('rCats').addEventListener('click', e => { const b = e.target.closest('[data-cat]'); if (b) { tileCat = b.dataset.cat; renderTiles(); $('tiles').scrollTop = 0; } });
        $('tiles').addEventListener('click', e => {
            const b = e.target.closest('[data-tile]'), p = b && tileList[+b.dataset.tile]; if (!p) return;
            if (p.group) pickVariant(p.id); else if (p.weighed) askWeight(p); else add(p);
        });
        // الأكثر استخدامًا (TAS-3111): المثبتة ثم الأكثر مبيعًا، حتى 12 صنفًا
        const FAVS = (() => {
            const data = @json($favorites), byId = new Map(products.map(p => [p.id, p]));
            let list = [];
            const pick = p => { if (!p) return; if (p.weighed) askWeight(p); else add(p); focusScan(); };
            function render() {
                const ids = [...new Set([...data.pinned, ...data.top])];
                list = ids.map(id => byId.get(id)).filter(Boolean).slice(0, 12);
                $('favBox').classList.toggle('hidden', !list.length && !$('favEdit'));
                $('favBar').innerHTML = list.map((p, i) => `<button type="button" data-fav="${i}" title="${i < 9 ? 'Shift+F' + (i + 1) : ''}" class="inline-flex shrink-0 items-center gap-1.5 rounded-full border border-slate-200 px-3 py-1 text-sm hover:bg-slate-100 dark:border-slate-700 dark:hover:bg-slate-800">${data.pinned.includes(p.id) ? '<svg class="size-3.5 shrink-0" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M12 2l2.9 6.9L22 9.6l-5.5 4.8L18.2 22 12 18.3 5.8 22l1.7-7.6L2 9.6l7.1-.7z"/></svg>' : ''}<span class="max-w-40 truncate" dir="auto">${esc(tileName(p))}</span><span class="tabular-nums text-xs text-slate-500">${money(shownPrice(p))}</span>${i < 9 ? `<kbd class="kbd max-sm:hidden" dir="ltr">⇧F${i + 1}</kbd>` : ''}</button>`).join('')
                    || `<span class="py-1 text-xs text-slate-500">${__('ثبّت أصنافك الأكثر استخدامًا من «تخصيص».')}</span>`;
            }
            $('favBar').addEventListener('click', e => { const b = e.target.closest('[data-fav]'); if (b) pick(list[+b.dataset.fav]); });
            render();
            // نافذة التثبيت والترتيب (لمن له صلاحية الإعدادات)
            if ($('favEdit')) {
                let draft = [];
                const row = (id, i) => { const p = byId.get(id); return p ? `<li class="flex items-center gap-2 rounded-xl border border-slate-200 px-3 py-1.5 text-sm dark:border-slate-700"><span class="w-5 text-xs tabular-nums text-slate-400">${i + 1}</span><span class="min-w-0 flex-1 truncate" dir="auto">${esc(tileName(p))}</span>
                    <button type="button" data-mv="${i}" data-d="-1" class="px-1 text-slate-500 disabled:opacity-30" ${i ? '' : 'disabled'} aria-label="${__('أعلى')}">↑</button><button type="button" data-mv="${i}" data-d="1" class="px-1 text-slate-500 disabled:opacity-30" ${i < draft.length - 1 ? '' : 'disabled'} aria-label="${__('أسفل')}">↓</button><button type="button" data-rm="${i}" class="px-1 text-rose-600" aria-label="${__('إزالة')}">✕</button></li>` : ''; };
                const paint = () => { $('favPinned').innerHTML = draft.map(row).join('') || `<li class="py-2 text-center text-xs text-slate-500">${__('لا أصناف مثبتة.')}</li>`; };
                const hits = () => {
                    const q = $('favQ').value.trim().toLowerCase();
                    const found = q ? products.filter(p => !FEE_SKUS.includes(p.sku) && !draft.includes(p.id) && [p.name, p.en, p.sku].some(v => v && String(v).toLowerCase().includes(q))).slice(0, 8) : [];
                    $('favHits').innerHTML = found.map(p => `<button type="button" data-addfav="${p.id}" class="flex w-full items-center justify-between gap-2 rounded-lg px-3 py-1.5 text-start text-sm hover:bg-slate-100 dark:hover:bg-slate-800"><span class="truncate" dir="auto">${esc(tileName(p))}</span><span class="text-xs text-slate-500">+ ${__('تثبيت')}</span></button>`).join('');
                };
                $('favEdit').addEventListener('click', () => { draft = [...data.pinned]; $('favQ').value = ''; hits(); paint(); $('favDlg').showModal(); $('favQ').focus(); });
                $('favQ').addEventListener('input', hits);
                $('favHits').addEventListener('click', e => { const b = e.target.closest('[data-addfav]'); if (!b) return; if (draft.length >= 12) return window.toast(__('12 صنفًا على الأكثر.'), 'warning'); draft.push(+b.dataset.addfav); paint(); hits(); $('favQ').focus(); });
                $('favPinned').addEventListener('click', e => {
                    const m = e.target.closest('[data-mv]'), r = e.target.closest('[data-rm]');
                    if (m) { const i = +m.dataset.mv, j = i + +m.dataset.d; [draft[i], draft[j]] = [draft[j], draft[i]]; }
                    if (r) draft.splice(+r.dataset.rm, 1);
                    if (m || r) paint();
                });
                $('favSave').addEventListener('click', async () => {
                    const r = await fetch(@js(route('pos-favorites.update')), {method: 'PUT', credentials: 'same-origin', headers: {'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content}, body: JSON.stringify({ids: draft})}).catch(() => null);
                    if (!r?.ok) return window.toast(__('تعذّر الحفظ. حاول مرة أخرى.'), 'error');
                    data.pinned = (await r.json()).pinned; data.top = data.top.filter(id => !data.pinned.includes(id));
                    render(); $('favDlg').close(); window.toast(__('حُفظت الأصناف المثبتة.'), 'success');
                });
            }
            return {add: i => pick(list[i])};
        })();
        function setMode(m) {
            TOUCH = m === 'touch';
            document.documentElement.classList.toggle('pos-touch', TOUCH);
            $('tilesBox').classList.toggle('hidden', !TOUCH && !REST);
            if (TOUCH) { $('scan').removeAttribute('autofocus'); $('scan').blur(); }
            render(); renderTiles(); focusScan();
        }
        $('cart').addEventListener('focusin', e => pickRow(e.target));
        $('cart').addEventListener('click', e => pickRow(e.target));
        function pickRow(el) {
            const tr = el.closest('[data-row]'); if (!tr || !cart[+tr.dataset.row]) return;
            curLine = cart[+tr.dataset.row];
            $('cart').querySelectorAll('.pos-cur').forEach(r => r.classList.remove('pos-cur')); tr.classList.add('pos-cur');
        }
        $('cart').addEventListener('change', e => {
            const f = e.target.dataset.ful; if (f !== undefined && cart[+f]) { cart[+f].ful = e.target.value; return render(); }
            const i = e.target.dataset.u; if (i !== undefined) setUnit(+i, e.target.value);
        });
        $('cart').addEventListener('input', e => { const i = e.target.dataset.s; if (i !== undefined) cart[i].serial = e.target.value; });
        $('cart').addEventListener('change', e => { const i = e.target.dataset.snadd; if (i !== undefined && e.target.value) { cart[i].serials.push(e.target.value); cart[i].qty = cart[i].serials.length + cart[i].loose; render(); } });
        $('cart').addEventListener('click', e => { const i = e.target.dataset.snrm; if (i !== undefined) { const l = cart[i], before = snap(l); l.serials = l.serials.filter(s => s !== e.target.dataset.sn); l.qty = l.serials.length + l.loose; if (!l.qty) cart.splice(i, 1); auditLine({...l, item: l.name + ' · ' + e.target.dataset.sn}, before); render(); } });
        $('cart').addEventListener('click', e => { const lb = e.target.closest('[data-loc]'); if (lb) return pickLoc(+lb.dataset.loc); const i = e.target.dataset.del; if (i !== undefined) { const l = cart[i], before = snap(l); cart.splice(i, 1); auditLine({...l, qty: 0}, before); render(); } });
        // كتابة مبلغ سطر: آخر سطر لم يُكتب مبلغه يأخذ الباقي فورًا (بلا إعادة رسم حتى لا يضيع التركيز)
        $('pays').addEventListener('input', e => {
            if (e.target.dataset.f !== 'amount') return;
            const i = +e.target.dataset.p; pays[i].amount = e.target.value; pays[i].amtSet = true; pays[i].touched = true;
            const j = autoRest(i); if (j !== null) { const el = document.querySelector(`#pays input[data-f="amount"][data-p="${j}"]`); if (el) el.value = pays[j].amount; }
            payTotals();
        });
        $('pays').addEventListener('input', e => { const i = e.target.dataset.rq; if (i !== undefined && e.target.dataset.d) { reqInput(e.target, pays[+i], () => {}); pays[+i].touched = true; } });
        $('pays').addEventListener('change', e => { const r = e.target.dataset.rq; if (r !== undefined) { if (e.target.dataset.a) reqInput(e.target, pays[+r], renderPays); return; } const i = e.target.dataset.p; if (i !== undefined) { pays[i][e.target.dataset.f] = e.target.value; pays[i].touched = true; renderPays(); } });
        $('pays').addEventListener('click', e => {
            const f = e.target.closest('[data-pfill]');
            if (f) { const p = pays[+f.dataset.pfill], t = totals().total, paid = pays.reduce((s, x) => s + (+x.amount || 0), 0); p.amount = money((+p.amount || 0) + Math.max(0, t - paid)); p.touched = true; return renderPays(); }
            const i = e.target.closest('[data-pdel]')?.dataset.pdel; if (i !== undefined) { pays.splice(i, 1); if (split && !splitRows().length) { setSplit(false); qRefresh(); qMethod(qm); return; } autoRest(); renderPays(); if (split) qPickRender(); }
        });
        // نوع الفاتورة حسب العميل: الشركة ⇒ ضريبية (B2B) دائمًا، وغيرها مبسطة. ما ينقص ملف الشركة يظهر في نافذة الدفع ويرفضه الخادم برسالة واضحة
        const autoType = () => { const o = $('party').selectedOptions[0]; return !TAX_FREE && o?.value && o.dataset.kind === 'company' ? 'standard' : 'simplified'; };
        const buyerGaps = () => { const o = $('party').selectedOptions[0]; return $('type').value === 'standard' ? (o?.dataset.gaps || '') : ''; };
        function syncType() {
            $('type').value = autoType();
            const company = $('type').value === 'standard', gaps = buyerGaps();
            $('qType').classList.toggle('hidden', !company);
            $('qTypeHint').classList.toggle('hidden', !gaps);
            if (gaps) { $('qTypeGaps').textContent = __('ينقص ملف العميل لإصدار الفاتورة الضريبية: :gaps.').replace(':gaps', gaps); $('qTypeFile').href = $('party').selectedOptions[0].dataset.file; }
        }
        $('party').addEventListener('change', () => { $('type').value = autoType(); syncType(); syncDeposit(); render(); renderHits(); loadGoal(); syncPartyPay(); qParty(); });
        function qParty() {
            const o = $('party').selectedOptions[0], on = !!o?.value;
            $('qParty').textContent = on ? o.textContent.split(' · ')[0].trim() : __('عميل نقدي');
            const meta = on ? [o.dataset.phone ? `<span dir="ltr">${esc(o.dataset.phone)}</span>` : '', LOY && +o.dataset.points ? `${(+o.dataset.points).toLocaleString('en')} ${__('نقطة')}` : '', +o.dataset.cashback ? `${__('كاش باك')} ${money(+o.dataset.cashback)}` : '', +o.dataset.lfeen ? `${(+o.dataset.lfeen).toLocaleString('en')} ${__('نقطة لفين')}` : '', +o.dataset.deposit ? `${__('الرصيد')} ${money(+o.dataset.deposit)}` : ''].filter(Boolean) : [];
            const pre = on ? preNow() : null;
            if (pre) meta.push(`${__('استلام الطلب المسبق')} <span dir="ltr">${esc(pre.number)}</span>`);
            $('qPartyMeta').innerHTML = meta.join(' · '); $('qPartyMeta').classList.toggle('hidden', !meta.length);
            // استخدام النقاط والعربون من هنا مباشرة (حدود الولاء: الحد الأدنى للاستبدال ونسبته من الفاتورة)
            const chip = (act, label, val) => `<button type="button" data-quse="${act}" class="inline-flex items-center gap-1.5 rounded-full border border-slate-300 px-3 py-1 text-xs font-semibold hover:border-slate-500 dark:border-slate-600 dark:hover:border-slate-400">${ico(act, 'size-3.5')} ${label} <span class="tabular-nums text-slate-500">${money(val)}</span></button>`;
            const use = on ? [pointsMax() > 0 && !pays.some(p => p.method === 'points') ? chip('points', __('استخدام النقاط حتى'), pointsMax()) : '', cashbackMax() > 0 && !pays.some(p => p.method === 'cashback') ? chip('cashback', __('استخدام الكاش باك حتى'), cashbackMax()) : '', lfeenMax() > 0 && !pays.some(p => p.method === 'lfeen_points') ? chip('lfeen_points', __('استخدام نقاط لفين حتى'), lfeenMax()) : '', depositOf() > 0 && !pays.some(p => p.method === 'deposit') ? chip('deposit', __('استخدام رصيد العميل'), depositOf()) : '',
                ...preOf().filter(r => r.id !== pre?.id).map(r => `<button type="button" data-qpre="${r.id}" class="inline-flex items-center gap-1.5 rounded-full border border-slate-900 px-3 py-1 text-xs font-semibold dark:border-white">${__('استلام الطلب المسبق')} <span dir="ltr">${esc(r.number)}</span>${r.deposit > 0 ? ` <span class="tabular-nums text-slate-500">${__('عربون')} ${money(r.deposit)}</span>` : ''}</button>`)].filter(Boolean) : [];
            $('qPartyUse').innerHTML = use.join(''); $('qPartyUse').classList.toggle('hidden', !use.length); $('qPartyUse').classList.toggle('flex', !!use.length);
        }
        // استلام الطلب المسبق الذي وصل (TAS-3661): يُربط بالفاتورة فيصير «سُلّم» ويُخصم عربونه تلقائيًا
        function preNow() {
            const ids = new Set(cart.map(l => l.id)), list = preOf();
            return list.find(r => r.id === preLink && r.items.some(i => ids.has(i.p))) || list.find(r => r.items.length && r.items.every(i => ids.has(i.p))) || null;
        }
        function preCollect(id) {
            const r = PRE_READY.find(x => x.id === id);
            if (!r) return;
            r.items.forEach(i => { const p = products.find(x => x.id === i.p); if (p && !cart.some(l => l.id === i.p)) add(p, i.q, null, null, null, null); });
            preLink = id; render();
            if ($('payDlg').open) { $('payDlg').close(); quickPay(); }
        }
        // العميل جاء يستلم: السلة فارغة وله طلب واحد وصل ← يُضاف إليها، وإلا يُنبَّه الكاشير ويختاره من نافذة الدفع
        $('party').addEventListener('change', () => {
            preLink = null; const l = preOf();
            if (l.length === 1 && !cart.length && !requestId) { preCollect(l[0].id); return flash(__('أُضيف الطلب المسبق :n إلى السلة، ويُخصم عربونه عند الدفع.').replace(':n', l[0].number), 'success'); }
            if (l.length) flash(__('للعميل طلب مسبق وصل: :n. اختر «استلام الطلب المسبق» في نافذة الدفع.').replace(':n', l.map(r => r.number).join(__('، '))));
        });
        $('qPartyUse').addEventListener('click', e => { const pb = e.target.closest('[data-qpre]'); if (pb) return preCollect(+pb.dataset.qpre); });
        $('qPartyUse').addEventListener('click', e => { const b = e.target.closest('[data-quse]'); if (!b) return; addPay(b.dataset.quse); if (split) renderPays(); qParty(); qMethod(qm); });

        // ===== التوصيل في نافذة الدفع (TAS-2911) =====
        // حين في السلة سطر «توصيل»: عنوان من عناوين العميل (أو عنوان جديد)، والمنفذ (مندوب المحل، شركة توصيل، يُحدَّد لاحقًا)،
        // والرسوم سطر «رسوم التوصيل» في السلة نفسها فتدخل الإجمالي والضريبة. الخادم يتحقق من كل شيء (PosDelivery)
        const DLV = @json($delivery);
        const DEL_P = products.find(p => p.sku === 'DELIVERY');
        const ship = {party: null, list: null, addr: null, via: null, err: false};
        const shipOn = () => !!DLV && cart.some(l => fulOf(l) === 'delivery');
        async function shipLoad(force = false) {
            if (!DLV) return;
            const pid = $('party').value;
            if (!pid) { Object.assign(ship, {party: null, list: null, addr: null}); return shipRender(); }
            if (!force && ship.party === pid && ship.list) return shipRender();
            Object.assign(ship, {party: pid, list: null, addr: null, err: false}); shipRender();
            try {
                const res = await fetch(DLV.addresses.replace('__P__', pid), {headers: {Accept: 'application/json'}});
                if (!res.ok) throw new Error();
                const data = await res.json();
                if (ship.party !== pid) return;
                ship.list = data.addresses || [];
                ship.addr = (ship.list.find(a => a.default) || ship.list[0])?.id || null;
            } catch { if (ship.party === pid) { ship.list = []; ship.err = true; } }
            shipRender();
        }
        function shipRender() {
            if (!DLV) return;
            const on = shipOn();
            $('qShip').classList.toggle('hidden', !on);
            if (!on) return;
            const n = cart.filter(l => fulOf(l) === 'delivery').length, hasP = !!$('party').value;
            $('qShipCount').textContent = n === 1 ? __('سطر واحد للتوصيل') : __(':n سطور للتوصيل').replace(':n', n);
            $('qShipNoParty').classList.toggle('hidden', hasP); $('qShipBody').classList.toggle('hidden', !hasP);
            if (!hasP) return;
            const L = ship.list;
            $('qAddrList').innerHTML = L === null ? `<p class="py-2 text-sm text-slate-500">${__('جارٍ التحميل…')}</p>`
                : ship.err ? `<p class="rounded-lg border border-dashed border-slate-300 p-3 text-sm text-slate-500 dark:border-slate-600">${__('تعذّر تحميل العناوين — يُستخدم العنوان الافتراضي للعميل.')}</p>`
                : !L.length ? `<p class="rounded-lg border border-dashed border-slate-300 p-3 text-sm text-slate-500 dark:border-slate-600">${__('لا توجد عناوين لهذا العميل — أضف عنوانًا جديدًا.')}</p>`
                : L.map(a => { const on = a.id === ship.addr; return `<button type="button" role="radio" aria-checked="${on}" data-addr="${esc(a.id)}" class="flex w-full items-start gap-2.5 rounded-lg border px-3 py-2 text-start text-sm transition ${on ? 'border-slate-900 dark:border-white' : 'border-slate-200 hover:border-slate-400 dark:border-slate-700 dark:hover:border-slate-500'}">
                    <span class="mt-0.5 grid size-4 shrink-0 place-items-center rounded-full border ${on ? 'border-slate-900 dark:border-white' : 'border-slate-300 dark:border-slate-600'}">${on ? '<span class="size-2 rounded-full bg-slate-900 dark:bg-white"></span>' : ''}</span>
                    <span class="min-w-0 flex-1"><b class="block truncate">${esc(a.label)}${a.default ? ` <span class="ms-1 rounded-full border border-slate-300 px-1.5 text-[10px] font-medium text-slate-500 dark:border-slate-600">${__('افتراضي')}</span>` : ''}</b>
                    <span class="block text-xs text-slate-500">${naPin()} ${esc(a.line || '—')}</span>${a.contact || a.phone ? `<span class="block text-xs text-slate-500">${esc(a.contact || '')} <span dir="ltr">${esc(a.phone || '')}</span></span>` : ''}</span></button>`; }).join('');
            const can = {driver: DLV.drivers.length > 0, carrier: DLV.carriers.length > 0, pending: true};
            if (!ship.via || !can[ship.via]) ship.via = can.driver ? 'driver' : can.carrier ? 'carrier' : 'pending';
            document.querySelectorAll('#qVia [data-via]').forEach(b => { b.disabled = !can[b.dataset.via]; b.setAttribute('aria-checked', b.dataset.via === ship.via); });
            $('qDrvRow').classList.toggle('hidden', ship.via !== 'driver'); $('qCarRow').classList.toggle('hidden', ship.via !== 'carrier');
            const hint = [!can.driver ? __('لا يوجد مندوب في هذا الفرع: امنح موظفًا صلاحية «التوصيل».') : '', !can.carrier ? __('لا توجد شركة شحن مفعّلة في المتجر الإلكتروني.') : ''].filter(Boolean).join(' ');
            $('qViaHint').textContent = hint; $('qViaHint').classList.toggle('hidden', !hint);
        }
        // الرسوم سطر في السلة (صنف «رسوم التوصيل» بسعر مكتوب)، ويُحذف بالصفر
        function shipFee(v) {
            if (!DEL_P) return;
            const fee = Math.max(0, Math.round((parseFloat(String(v).replace(/[٠-٩]/g, d => '٠١٢٣٤٥٦٧٨٩'.indexOf(d))) || 0) * 100) / 100);
            const i = cart.findIndex(l => l.dfee);
            if (fee > 0 && i < 0) cart.push({id: DEL_P.id, name: DEL_P.name, unit_id: null, unit: DEL_P.unit, factor: 1, price: fee, base: fee, fixed: true, manual: true, qty: 1, discount: 0, vat: DEL_P.vat, serial: '', dfee: true});
            else if (fee > 0) Object.assign(cart[i], {price: fee, base: fee});
            else if (i >= 0) cart.splice(i, 1);
            render();
            if ($('payDlg').open && !split) { qRefresh(); qMethod(qm); }
        }
        function shipPayload() {
            if (!shipOn()) return undefined;
            return {address_id: ship.addr || null, channel: ship.via, driver_id: ship.via === 'driver' ? +$('qDrv').value || null : null, carrier_id: ship.via === 'carrier' ? +$('qCar').value || null : null,
                fee: cart.find(l => l.dfee)?.price || null, notes: $('qShipNote').value.trim() || null};
        }
        // ما يمنع الإصدار: عنوان غير مختار والعناوين محمّلة
        const shipMissing = () => shipOn() && $('party').value && !ship.err && ship.list && !ship.addr ? __('اختر عنوان التوصيل أو أضف عنوانًا جديدًا.') : null;
        if (DLV) {
            $('qAddrList').addEventListener('click', e => { const b = e.target.closest('[data-addr]'); if (!b) return; ship.addr = b.dataset.addr; shipRender(); });
            $('qVia').addEventListener('click', e => { const b = e.target.closest('[data-via]'); if (!b || b.disabled) return; ship.via = b.dataset.via; shipRender(); });
            $('qFee').addEventListener('change', () => shipFee($('qFee').value));
            $('qFee').addEventListener('keydown', e => { if (e.key === 'Enter') { e.preventDefault(); shipFee($('qFee').value); } });
            $('party').addEventListener('change', () => { if ($('payDlg').open) shipLoad(); });
            $('qAddrNew').addEventListener('click', () => {
                $('paErr').classList.add('hidden');
                if (typeof openForm === 'function') openForm('addrDlg'); else { $('addrDlg').querySelector('form').reset(); $('addrDlg').showModal(); }
                const o = $('party').selectedOptions[0];
                if (o?.dataset.phone) $('pa-phone').value = o.dataset.phone;
                if (!ship.list?.length) $('pa-label').value = __('المنزل');
                $('pa-label').focus();
            });
            $('addrDlg').querySelector('form').addEventListener('submit', async e => {
                e.preventDefault();
                const f = e.target, btn = f.querySelector('button:not([type=button])'), pid = $('party').value;
                if (!pid) return;
                const body = Object.fromEntries([...new FormData(f)].filter(([k, v]) => !k.startsWith('_') && String(v).trim() !== ''));
                btn.disabled = true;
                try {
                    const res = await post(DLV.addresses.replace('__P__', pid), body);
                    const data = await res.json();
                    if (!res.ok) throw new Error(errText(data));
                    ship.list = [...(ship.list || []).filter(a => a.id !== data.address.id), data.address]; ship.err = false; ship.addr = data.address.id;
                    $('addrDlg').close(); shipRender(); window.toast?.(__('تمت إضافة العنوان «:label».').replace(':label', data.address.label), 'success');
                } catch (err) { $('paErr').textContent = err.message || __('تعذّر حفظ العنوان.'); $('paErr').classList.remove('hidden'); }
                finally { btn.disabled = false; }
            });
        }
        // الآجل يظهر فقط مع عميل محدد
        function syncPartyPay() { document.querySelectorAll('[data-needs-party]').forEach(b => b.hidden = !$('party').value); if ($('payDlg').open && !split) qMethod(qm); }
        syncPartyPay();
        $('plSel')?.addEventListener('change', () => { render(); renderHits(); });
        $('plSelM')?.addEventListener('change', e => { $('plSel').value = e.target.value; $('plSel').dispatchEvent(new Event('change')); });
        // مشاركة الفاتورة ملف PDF (واتساب وغيره من قائمة المشاركة في الجهاز)، وإلا نسخ رابط PDF المباشر
        const canShareFiles = (() => { try { return !!navigator.canShare?.({files: [new File([''], 'x.pdf', {type: 'application/pdf'})]}); } catch { return false; } })();
        function sharePdf(data) {
            const btn = $('dLink'), link = data.share_text.split('\n').pop();
            if (!canShareFiles) {
                btn.textContent = __('نسخ رابط PDF');
                btn.onclick = () => navigator.clipboard?.writeText(link).then(() => btn.textContent = __('تم النسخ ✓'));
                return;
            }
            btn.textContent = __('مشاركة PDF');
            // يُجهَّز الملف مسبقًا حتى تبقى المشاركة ضمن ضغطة المستخدم
            const file = shareFile = fetch(data.share_pdf_url, {credentials: 'same-origin'}).then(r => r.ok ? r.blob() : Promise.reject()).then(b => new File([b], data.number + '.pdf', {type: 'application/pdf'}));
            btn.onclick = async () => {
                try { await navigator.share({files: [await file], title: data.number, text: data.share_text.split('\n').slice(0, -1).join('\n')}); }
                catch (e) { if (e?.name !== 'AbortError') window.open(link, '_blank', 'noopener'); }
            };
        }
        // واتساب بملف PDF مرفق لا برابط: الجهاز الذي يشارك الملفات يفتح قائمة المشاركة (يُختار واتساب والمحادثة)،
        // وإلا تُفتح محادثة العميل بالرسالة ويُنزَّل الملف ليُرفق فيها. الجوال 05xxxxxxxx أو 5xxxxxxxx ← 966…، وبدونه يفتح اختيار المحادثة
        let share = '', shareFile = null, sharePdfDownload = '', shareNumber = '';
        $('waForm').addEventListener('submit', async e => {
            e.preventDefault();
            let n = $('waPhone').value.replace(/[٠-٩]/g, d => '٠١٢٣٤٥٦٧٨٩'.indexOf(d)).replace(/\D/g, '').replace(/^00/, '');
            if (/^05\d{8}$/.test(n)) n = '966' + n.slice(1); else if (/^5\d{8}$/.test(n)) n = '966' + n;
            if (n && n.length < 9) { $('waPhone').setCustomValidity(__('رقم غير صحيح')); return $('waPhone').reportValidity(); }
            const msg = share.split('\n').slice(0, -1).join('\n');
            if (canShareFiles && shareFile) {
                try { await navigator.share({files: [await shareFile], title: shareNumber, text: msg}); return; }
                catch (err) { if (err?.name === 'AbortError') return; }
            }
            window.open(`https://wa.me/${n}?text=${encodeURIComponent(msg)}`, '_blank', 'noopener');
            const a = Object.assign(document.createElement('a'), {href: sharePdfDownload, download: shareNumber + '.pdf'});
            document.body.append(a); a.click(); a.remove();
            flash(__('نُزّل ملف PDF للفاتورة: أرفقه في محادثة واتساب.'), 'success');
        });
        $('waPhone').addEventListener('input', e => e.target.setCustomValidity(''));

        // وضع ملء الشاشة (TAS-2908): وضع داخلي يُحفظ لكل جهاز (يخفي القائمة والرأس) + Fullscreen API عند توفرها.
        // في ملء الشاشة نحجز مفاتيح F وEsc للصفحة (Keyboard Lock في Chrome وEdge) فلا يأخذها المتصفح
        const LOCK_KEYS = ['F1', 'F3', 'F6', 'F7', 'F10', 'F11', 'F12', 'Escape'];
        const fit = () => {
            const g = $('posGrid');
            if (g) document.documentElement.style.setProperty('--posTop', Math.round(g.getBoundingClientRect().top + scrollY) + 'px');
        };
        const isFocus = () => document.documentElement.classList.contains('pos-focus');
        const focusMode = (on = !isFocus()) => {
            document.documentElement.classList.toggle('pos-focus', on);
            try { localStorage.setItem('pos.focus', on ? '1' : '0'); } catch (e) {}
            $('focusBtn')?.setAttribute('aria-pressed', on ? 'true' : 'false');
            const fs = document.fullscreenElement;
            if (on && !fs && document.fullscreenEnabled) document.documentElement.requestFullscreen?.({navigationUI: 'hide'}).catch(() => {});
            if (!on && fs) document.exitFullscreen?.().catch(() => {});
            fit(); focusScan();
        };
        document.addEventListener('fullscreenchange', () => {
            if (document.fullscreenElement) navigator.keyboard?.lock?.(LOCK_KEYS).catch(() => {});
            else if (isFocus()) focusMode(false); // خرج من ملء الشاشة بالمتصفح (Esc مطوّلًا أو F11) فيخرج من الوضع كله
            fit();
        });
        // وضع محفوظ: الصفحة تفتح به، وأول لمسة أو نقرة تعيد ملء الشاشة (المتصفح يشترط تفاعلًا من المستخدم)
        if (isFocus()) {
            $('focusBtn')?.setAttribute('aria-pressed', 'true');
            document.addEventListener('pointerdown', () => { if (isFocus() && !document.fullscreenElement && document.fullscreenEnabled) document.documentElement.requestFullscreen?.({navigationUI: 'hide'}).catch(() => {}); }, {once: true, capture: true});
        }
        addEventListener('resize', fit);
        new ResizeObserver(fit).observe(document.querySelector('main') ?? document.body);
        fit();

        // ماك: Alt يظهر ⌥ في التلميحات ونافذة الاختصارات
        if (/Mac|iPhone|iPad/.test(navigator.platform || navigator.userAgent)) {
            document.querySelectorAll('.kbd').forEach(k => { if (k.textContent.startsWith('Alt+')) k.textContent = '⌥' + k.textContent.slice(4); });
            document.querySelectorAll('[title*="Alt+"]').forEach(el => el.title = el.title.replace(/Alt\+/g, '⌥'));
        }

        // اختصارات الكاشير (والنوافذ المفتوحة لها الأولوية). مراجعة ويندوز (TAS-2908): الحروف بـ e.code فتعمل مع لوحة المفاتيح العربية،
        // وAltGr (= Ctrl+Alt في ويندوز) لا يُحسب Alt، ومفاتيح F مع أي مُعدِّل تُترك للنظام (Alt+F4)، ولكل مفتاح F بديل بـ Alt
        // لأن بعض المتصفحات تحجز F1 وF3 وF6 وF7 وF10 وF11 وF12 خارج ملء الشاشة
        document.addEventListener('keydown', e => {
            const open = document.querySelector('dialog[open]'), typing = /INPUT|SELECT|TEXTAREA/.test(e.target.tagName);
            const alt = e.altKey && !e.ctrlKey && !e.metaKey && !e.getModifierState?.('AltGraph');
            const plainF = !e.altKey && !e.ctrlKey && !e.metaKey && /^F\d+$/.test(e.key);
            // Shift+F1…F9: صنف من «الأكثر استخدامًا» (TAS-3111) — قبل F1 لأن plainF لا يستثني Shift
            if (!open && e.shiftKey && plainF && /^F[1-9]$/.test(e.key)) { e.preventDefault(); if (!e.repeat) FAVS.add(+e.key.slice(1) - 1); return; }
            if ((plainF && e.key === 'F1') || (alt && e.code === 'Slash') || (['?', '؟'].includes(e.key) && !typing && !e.ctrlKey && !e.metaKey)) { e.preventDefault(); if (!open) keys(); return; }
            if (alt && e.code === 'Enter') { e.preventDefault(); if (!open) focusMode(); return; }
            if (open) {
                if (open.id === 'payDlg' && alt && e.code === 'KeyD') { e.preventDefault(); discountDlg(); return; }
                if (['done', 'offDone'].includes(open.id) && !typing && !e.altKey && !e.ctrlKey && !e.metaKey && e.code === 'KeyP') { e.preventDefault(); $(open.id === 'done' ? 'dPrint' : 'oPrint').click(); }
                return;
            }
            const search = () => { $('scan').focus(); $('scan').select(); };
            const pickParty = () => $('party-pk') ? $('party-pk').click() : $('party').focus();
            const byF = {F2: search, F3: pickParty, F4: quickPay, F6: () => park(), F7: parked, F8: giftDialog, F9: direct, F10: returns, F11: priceCheck, F12: cashDlg};
            const byAlt = {KeyS: search, KeyC: pickParty, KeyH: () => park(), KeyL: parked, KeyG: giftDialog, KeyR: returns, KeyQ: priceCheck, KeyM: cashDlg, KeyD: discountDlg, KeyN: newTab, KeyI: invoices, KeyP: reprintLast, ...(FREE ? {KeyA: () => freeDlg()} : {}),
                ...(RST ? {KeyK: () => RST.send(), KeyT: () => RST.tables()} : {})};
            const act = plainF ? byF[e.key] : alt ? byAlt[e.code] : null;
            if (act) { e.preventDefault(); if (!e.repeat) act(); return; }
            if (alt && /^Digit[1-8]$/.test(e.code)) { const t = tabs.list[+e.code.slice(5) - 1]; if (t) { e.preventDefault(); return switchTab(t.id); } }
            if (e.ctrlKey && !e.altKey && (e.key === 'Delete' || e.key === 'Backspace') && !typing) { e.preventDefault(); clearAsk(); }
        });
        $('done').addEventListener('close', () => focusScan());
        ['freeDlg', 'retDlg', 'offDone', 'syncDlg', 'payDlg', 'parkDlg', 'clrDlg', 'cashDlg', 'keysDlg', 'priceDlg', 'giftDlg', 'variantDlg'].forEach(id => $(id)?.addEventListener('close', () => { if (!document.querySelector('dialog[open]')) focusScan(); }));

        // تغيّر عرض السلة بين الأعمدة والصفّين يعيد رسمها (نص خانة الخصم)
        let wasCompact = null;
        new ResizeObserver(() => { const c = $('cartBox').clientWidth < 768; if (wasCompact !== null && c !== wasCompact) render(); wasCompact = c; }).observe($('cartBox'));
@if ($restaurant)
@include('pos.restaurant-js')
        // ?tables=1 من إشعار طلب المنيو أو «الطلب جاهز» (BUG-3557): نافذة الطاولات والطلبات تُفتح مباشرة، والرابط يُنظَّف
        if (new URLSearchParams(location.search).has('tables')) {
            const u = new URL(location.href); u.searchParams.delete('tables'); history.replaceState(history.state, '', u);
            queueMicrotask(() => RST.tables(true));
        }
@endif
        clear(); renderHits(); saveParked(parkedList()); renderNet(); syncNow(); flushVoids();
        // القفل التلقائي بعد الخمول (TAS-3280): المدة من «البيع والسياسات»، والقفل في الجلسة فلا يفتحه تحديث الصفحة
        (() => {
            const minutes = PAY_POL.lock_minutes || 0, dlg = $('lockDlg');
            let last = Date.now();
            const show = () => { if (!dlg.open) { $('lkErr').classList.add('hidden'); $('lkSecret').value = ''; dlg.showModal(); $('lkSecret').focus(); } };
            const lock = () => { show(); post(@json(route('pos.lock')), {}).catch(() => {}); };
            ['pointerdown', 'keydown', 'touchstart', 'wheel'].forEach(ev => addEventListener(ev, () => { if (!dlg.open) last = Date.now(); }, {capture: true, passive: true}));
            dlg.addEventListener('cancel', e => e.preventDefault()); // Esc لا يفتح القفل
            $('lkForm').addEventListener('submit', async e => {
                e.preventDefault();
                const r = await post(@json(route('pos.unlock')), {secret: $('lkSecret').value}).catch(() => null), x = r ? await r.json().catch(() => ({})) : {};
                if (r?.ok) { dlg.close(); last = Date.now(); return focusScan(); }
                $('lkErr').textContent = x.errors?.secret?.[0] || x.message || __('تعذّر الاتصال، حاول مرة أخرى.'); $('lkErr').classList.remove('hidden'); $('lkSecret').select();
            });
            if (@json((bool) session('pos_locked'))) show();
            if (minutes) setInterval(() => { if (!dlg.open && Date.now() - last >= minutes * 60000) lock(); }, 15000);
        })();

        // طلبات المتجر الإلكتروني: قائمة تتحدث مع ping، وصوت + تنبيه لما يوصل طلب جديد
        let onlineSeen = null;
        let onlineNow = [];
        function renderOnline(list) {
            const ids = list.map(o => o.id), fresh = onlineSeen ? list.filter(o => !onlineSeen.has(o.id)) : [];
            onlineSeen = new Set([...(onlineSeen || []), ...ids]); onlineNow = list;
            document.querySelectorAll('[data-online-count]').forEach(b => { b.textContent = list.length; b.classList.toggle('badge-warn', list.some(o => o.status === 'new')); }); reqTotal();
            $('onlineList').innerHTML = list.length ? list.map((o, i) => `<button type="button" data-online="${i}" class="flex w-full items-center justify-between gap-3 rounded-xl border border-slate-200 p-3 text-start hover:bg-slate-50 dark:border-slate-700 dark:hover:bg-slate-800 ${requestId === o.key ? 'ring-2 ring-brand-500' : ''}">
                <span class="min-w-0"><span class="block font-semibold" dir="ltr">${esc(o.number)}</span><span class="block text-xs text-slate-500">${esc(o.customer)} · ${esc(o.fulfilment_label)} · ${o.items_count} ${__('صنف')}</span></span>
                <span class="flex shrink-0 items-center gap-2"><span class="tabular-nums">${money(o.total)}</span><span class="${o.tone}">${esc(o.status_label)}</span></span></button>`).join('')
                : `<p class="rounded-xl border border-dashed border-slate-200 p-6 text-center text-sm text-slate-500 dark:border-slate-700">${__('لا توجد طلبات مفتوحة من المتجر الإلكتروني.')}</p>`;
            if (fresh.length) { if (SOUNDS && !document.body.dataset.orderAlarm) beep(); flash(`${__('طلب إلكتروني جديد:')} ${fresh.map(o => o.number + ' · ' + o.customer).join(__('، '))}`, 'success'); }
        }
        function onlineOrders() { $('onlineCard').classList.add('hidden'); $('onlineList').classList.remove('hidden'); $('onlineTitle').textContent = __('طلبات المتجر الإلكتروني'); $('onlineDlg').open || $('onlineDlg').showModal(); }
        // بطاقة الطلب: الأصناف والحالة، وزر الخطوة التالية (قبول ← جاهز)، والتسليم يحمّله في الفاتورة للتحصيل
        function onlineCard(o) {
            const step = {new: ['accept', __('قبول الطلب وحجز الكمية')], accepted: ['ready', __('الطلب جاهز')]}[o.status];
            $('onlineTitle').textContent = __('الطلب ') + o.number;
            $('onlineCard').innerHTML = `
                <div class="mb-3 flex flex-wrap items-center gap-2 text-sm"><span class="${o.tone}">${esc(o.status_label)}</span><span class="badge">${esc(o.fulfilment_label)}</span><span class="text-slate-500">${esc(o.customer)}${o.phone ? ' · <span dir="ltr">' + esc(o.phone) + '</span>' : ''}</span></div>
                <div class="max-h-[40vh] overflow-y-auto rounded-xl border border-slate-200 dark:border-slate-700"><table class="table text-sm"><tbody>${o.lines.map(i => `<tr><td>${esc(i.name)}</td><td class="tabular-nums">× ${+i.quantity}</td><td class="text-end tabular-nums">${money(i.total)}</td></tr>`).join('')}${o.delivery_fee ? `<tr><td>${__('رسوم التوصيل')}</td><td></td><td class="text-end tabular-nums">${money(o.delivery_fee)}</td></tr>` : ''}</tbody></table></div>
                <div class="mt-3 flex items-center justify-between font-bold"><span>${__('الإجمالي')}</span><span class="tabular-nums">${money(o.total)}</span></div>
                <p class="mt-2 text-xs text-slate-500">${o.paid ? __('مدفوع إلكترونيًا.') : __('لم يُدفع بعد: يُحصَّل عند التسليم.')} ${o.awaits_shipment ? (o.paid ? __('تصدر الفاتورة آليًا عند تسليم الشحنة للعميل.') : __('يظهر التحصيل بعد تسليم الشحنة للعميل.')) : __('لا تصدر الفاتورة إلا عند التسليم.')}</p>
                <div class="mt-4 flex flex-wrap gap-2">
                    ${step ? `<form method="POST" action="${o.action_url.replace('__A__', step[0])}"><input type="hidden" name="_token" value="${csrf}"><button class="btn btn-primary">${step[1]}</button></form>` : ''}
                    ${o.awaits_shipment ? '' : `<button type="button" class="btn ${step ? 'btn-ghost' : 'btn-primary'}" data-deliver>${__('تسليم وإصدار الفاتورة')}</button>`}
                    <a href="${o.show_url}" class="btn btn-ghost">${__('صفحة الطلب')}</a>
                    <button type="button" class="btn btn-ghost" data-back>${__('رجوع للقائمة')}</button>
                </div>`;
            $('onlineCard').querySelector('[data-deliver]')?.addEventListener('click', () => { $('onlineDlg').close(); loadRequest(o); });
            $('onlineCard').querySelector('[data-back]').addEventListener('click', onlineOrders);
            $('onlineList').classList.add('hidden'); $('onlineCard').classList.remove('hidden');
        }
        $('onlineList').addEventListener('click', e => { const b = e.target.closest('[data-online]'); if (b) onlineCard(onlineNow[+b.dataset.online]); });
        function beep() {
            try { const a = new (window.AudioContext || window.webkitAudioContext)(), o = a.createOscillator(), g = a.createGain(); o.frequency.value = 880; g.gain.setValueAtTime(0.15, a.currentTime); g.gain.exponentialRampToValueAtTime(0.001, a.currentTime + 0.5); o.connect(g).connect(a.destination); o.start(); o.stop(a.currentTime + 0.5); } catch {}
        }
        async function pollOnline() {
            if (!online || document.hidden) return;
            try { const r = await fetch(`{{ route('pos.ping') }}?register=${register}`, {headers: {Accept: 'application/json'}, cache: 'no-store'}); if (r.ok) { const d = await r.json(); csrf = d.csrf; if (d.online) renderOnline(d.online); if (d.orders) renderOrders(d.orders); if (d.build && d.build !== BUILD) stale = true; } } catch {}
            reloadIfIdle();
        }
        // نشر جديد (TAS-3278): الصفحة المفتوحة قبله تعمل بالسكربت القديم (طُبعت فاتورة مرتين بعد نشر إصلاحها لأن الصفحة لم تُحدَّث)،
        // فتُحدّث نفسها حين تكون خاملة: لا أصناف ولا عميل ولا ملاحظة في أي فاتورة مفتوحة، ولا نافذة ولا طباعة جارية، ولا لمس منذ 30 ثانية
        const BUILD = @json(\App\Http\Controllers\PosController::build());
        let stale = false, touched = Date.now();
        ['pointerdown', 'keydown'].forEach(t => addEventListener(t, () => { touched = Date.now(); }, true));
        function reloadIfIdle() {
            if (!stale || Date.now() - touched < 30000 || cart.length || requestId || $('party').value || $('note').value) return;
            if (tabs.list.some(t => t.snap) || document.querySelector('dialog[open], iframe[src*="autoprint"]') || queue().some(x => x.status === 'pending')) return;
            location.reload();
        }
        // ===== أوامر البيع: القائمة، ثم بطاقة الأمر لاختيار البنود وكمياتها، ثم السلة بأسعار الأمر المثبتة =====
        function renderOrders(list) {
            soNow = list;
            document.querySelectorAll('[data-so-count]').forEach(b => b.textContent = list.length); reqTotal();
            $('soList').innerHTML = list.length ? list.map((o, i) => `<button type="button" data-so="${i}" class="flex w-full items-center justify-between gap-3 rounded-xl border border-slate-200 p-3 text-start hover:bg-slate-50 dark:border-slate-700 dark:hover:bg-slate-800 ${requestId === o.key ? 'ring-2 ring-brand-500' : ''}">
                <span class="min-w-0"><span class="block font-semibold" dir="ltr">${esc(o.number)}</span><span class="block text-xs text-slate-500">${esc(o.customer)} · ${o.items.length} ${__('بند')}${o.delivery_on ? ' · ' + __('التسليم') + ' <span dir="ltr">' + esc(o.delivery_on) + '</span>' : ''}</span></span>
                <span class="flex shrink-0 items-center gap-2"><span class="tabular-nums">${money(o.total)}</span>${o.partial ? `<span class="badge">${__('تسليم جزئي')}</span>` : ''}</span></button>`).join('')
                : `<p class="rounded-xl border border-dashed border-slate-200 p-6 text-center text-sm text-slate-500 dark:border-slate-700">${__('لا توجد أوامر بيع مؤكدة لهذا الفرع.')}</p>`;
        }
        function salesOrders() { $('soCard').classList.add('hidden'); $('soList').classList.remove('hidden'); $('soTitle').textContent = __('أوامر البيع'); $('soDlg').open || $('soDlg').showModal(); }
        // بطاقة الأمر: كل البنود محددة بالكمية الباقية؛ يلغي الكاشير ما لن يُسلَّم الآن أو ينقص كميته
        function soCard(o) {
            $('soTitle').textContent = __('أمر البيع ') + o.number;
            $('soCard').innerHTML = `
                <p class="mb-2 text-sm text-slate-500">${esc(o.customer)}${o.delivery_on ? ' · ' + __('التسليم') + ' <span dir="ltr">' + esc(o.delivery_on) + '</span>' : ''}</p>
                <div class="max-h-[45vh] overflow-y-auto rounded-xl border border-slate-200 dark:border-slate-700"><table class="table text-sm">
                    <thead><tr><th class="w-8"><input type="checkbox" checked data-so-all class="rounded" aria-label="${__('كل البنود')}"></th><th>${__('البند')}</th><th class="text-end">${__('الباقي')}</th><th class="w-28 text-end">${__('يُسلَّم الآن')}</th></tr></thead>
                    <tbody>${o.items.map((i, k) => `<tr><td><input type="checkbox" checked data-so-on="${k}" class="rounded" aria-label="${esc(i.name)}"></td><td>${esc(i.name)}<span class="block text-xs text-slate-500 tabular-nums">${money(i.price)}</span></td><td class="text-end tabular-nums">${+i.quantity}</td>
                        <td><input type="number" min="0.001" max="${+i.quantity}" step="any" value="${+i.quantity}" data-so-q="${k}" class="input !py-1 text-end tabular-nums" aria-label="${__('الكمية')}"></td></tr>`).join('')}</tbody></table></div>
                <div class="mt-3 flex items-center justify-between font-bold"><span>${__('الإجمالي')}</span><span class="tabular-nums" data-so-total></span></div>
                <p class="mt-2 text-xs text-slate-500">${__('الأسعار والخصومات مثبتة من الأمر. البنود غير المحددة تبقى محجوزة على الأمر حتى تسليمها.')}</p>
                <div class="mt-4 flex flex-wrap gap-2">
                    <button type="button" class="btn btn-primary" data-so-load>${__('تحميل إلى الفاتورة')}</button>
                    <a href="${o.show_url}" class="btn btn-ghost">${__('صفحة الأمر')}</a>
                    <button type="button" class="btn btn-ghost" data-back>${__('رجوع للقائمة')}</button>
                </div>`;
            const box = $('soCard'), pick = () => o.items.map((i, k) => ({...i, quantity: box.querySelector(`[data-so-on="${k}"]`).checked ? Math.min(+i.quantity, Math.max(0, +box.querySelector(`[data-so-q="${k}"]`).value || 0)) : 0})).filter(i => i.quantity > 0);
            const sum = () => { box.querySelector('[data-so-total]').textContent = money(pick().reduce((s, i) => s + i.quantity * i.price - i.discount * i.quantity / (+o.items.find(x => x.qid === i.qid).quantity), 0)); box.querySelector('[data-so-load]').disabled = !pick().length; };
            box.addEventListener('input', e => { const all = box.querySelector('[data-so-all]'), on = [...box.querySelectorAll('[data-so-on]')]; if (e.target === all) on.forEach(c => c.checked = all.checked); else { all.checked = on.every(c => c.checked); all.indeterminate = !all.checked && on.some(c => c.checked); } sum(); });
            box.querySelector('[data-so-load]').addEventListener('click', () => { const items = pick(); if (!items.length) return; $('soDlg').close(); loadRequest({...o, items: items.map(i => ({...i, discount: Math.round(i.discount * i.quantity / (+o.items.find(x => x.qid === i.qid).quantity) * 100) / 100}))}); });
            box.querySelector('[data-back]').addEventListener('click', salesOrders);
            sum(); $('soList').classList.add('hidden'); box.classList.remove('hidden');
        }
        $('soList').addEventListener('click', e => { const b = e.target.closest('[data-so]'); if (b) soCard(soNow[+b.dataset.so]); });
        // سطر السلة من الأمر: سعر الأمر ونصيب الكمية من خصمه، ولا يتجاوز الباقي (يُطبَّق مع كل عرض فيصمد للتعليق والاسترجاع)
        function soApply() {
            const o = soCur(); if (!o) return;
            cart.forEach(l => {
                const m = o.items.filter(i => i.product_id === l.id && (i.unit_id ?? null) === (l.unit_id ?? null)); if (!m.length) return;
                const max = m.reduce((s, i) => s + +i.quantity, 0), d = m.reduce((s, i) => s + +i.discount, 0);
                l.so = {qid: m[0].qid, max};
                if (!l.track && l.qty > max + 0.0005) { l.qty = max; flash(__('الكمية الباقية من «:x» في أمر البيع: :n').replace(':x', l.name).replace(':n', +max)); }
                Object.assign(l, {price: +m[0].price, base: +m[0].price, fixed: true, locked: true, discount: Math.round(d * l.qty / max * 100) / 100});
            });
        }
        renderOrders({{ Illuminate\Support\Js::from($salesOrders) }});
        renderOnline({{ Illuminate\Support\Js::from($onlineOrders) }});
        setInterval(pollOnline, 20000);
        setInterval(flushVoids, 30000); window.addEventListener('online', flushVoids);

        // فتح من لوحة الطلبات: ?online=<id> يحمّل الطلب مباشرة
        @if ($autoOnline)
            (o => o && !o.awaits_shipment && loadRequest(o))(onlineNow.find(o => o.key === 'w{{ (int) $autoOnline }}'));
        @endif
        // «تحصيل» من طلبات الفواتير: ?request=<id> يحمّل أصناف طلب الموظف مباشرة
        @if ($autoRequest)
            (b => b ? loadRequest(JSON.parse(b.dataset.request)) : flash(__('هذا الطلب لم يعد بانتظار هذا الصندوق.')))(document.querySelector('#staffDlg [data-req="r{{ (int) $autoRequest }}"]'));
        @endif
        // من صفحة أمر البيع: ?order=<id> يفتح بطاقة الأمر لاختيار البنود
        @if ($autoOrder)
            (o => o && (salesOrders(), soCard(o)))(soNow.find(o => o.key === 'q{{ (int) $autoOrder }}'));
        @endif
        setMode(TOUCH ? 'touch' : 'keys');
        addEventListener('load', () => { if (TOUCH && document.activeElement === $('scan')) $('scan').blur(); }); // autofocus المتصفح
        function promoCodeDlg() {
            $('codeInput').value = ''; $('codeErr').classList.add('hidden'); $('codeDlg').showModal(); $('codeInput').focus();
        }
        $('codeForm')?.addEventListener('submit', async e => {
            e.preventDefault();
            const code = $('codeInput').value.replace(/\s+/g, '').toUpperCase(), err = m => { $('codeErr').textContent = m; $('codeErr').classList.remove('hidden'); };
            if (!code) return;
            $('codeOk').disabled = true;
            try {
                const res = await fetch(`{{ route('pos.promo-code') }}?register=${register}&code=${encodeURIComponent(code)}`, {headers: {Accept: 'application/json'}});
                const j = await res.json().catch(() => ({}));
                if (!res.ok) return err(j.message || __('تعذّر التحقق من الكود.'));
                codePromo = j.promotion; $('codeDlg').close(); render();
                const p = codePromo, inScope = l => p.scope === 'all' || (p.scope === 'categories' ? inCats(products.find(x => x.id === l.id), p.categories) : p.products.includes(l.id));
                if (String(p.type).startsWith('order_')) {
                    if (cart.some(l => l.cdisc > 0)) flash(__('تم تطبيق «:name».').replace(':name', p.name), 'success');
                    else if (p.min_total && codeBase > 0) flash(__('الكود محفوظ، ويُطبَّق على فاتورة من :min (المشمول الآن :x).').replace(':min', money(p.min_total)).replace(':x', money(codeBase)));
                    else flash(__('تم حفظ الكود، ولا يشمل أصناف السلة الحالية.'));
                } else if (cart.some(l => promoFor(l)?.name === p.name)) flash(__('تم تطبيق «:name».').replace(':name', p.name), 'success');
                else if (cart.some(inScope)) flash(__('الكود محفوظ، وعلى أصناف السلة عرض أفضل للعميل.'));
                else flash(__('تم حفظ الكود، ولا يشمل أصناف السلة الحالية.'));
            } catch { err(__('التحقق من الكود يحتاج اتصالًا بالإنترنت.')); } finally { $('codeOk').disabled = false; }
        });
        // ===== البدائل والصيدلية (TAS-2980) =====
        // المتاح من الصنف بعد ما في السلة، والبدائل: المحددة، ثم الجنيسة (المادة الفعالة والتركيز)، ثم المقترحة من التصنيف بسعر قريب
        function altsOf(p) {
            const seen = new Map();
            (p.alts || []).forEach(([id, k]) => seen.has(id) || seen.set(id, k));
            if (p.gk) products.forEach(x => x.gk === p.gk && x.id !== p.id && !seen.has(x.id) && seen.set(x.id, 'generic'));
            let list = [...seen].map(([id, k]) => ({p: products.find(x => x.id === id), k})).filter(a => a.p && a.p.id !== p.id && !a.p.out);
            if (!list.length && p.category_id) list = products.filter(x => x.id !== p.id && x.category_id === p.category_id && !x.out && !FEE_SKUS.includes(x.sku)
                && (!p.price || (x.price >= p.price * 0.5 && x.price <= p.price * 1.5)) && availOf(x) > 0).slice(0, 6).map(x => ({p: x, k: 'suggested'}));
            return list.sort((a, b) => (availOf(b.p) > 0) - (availOf(a.p) > 0) || ALT_ORDER[a.k] - ALT_ORDER[b.k] || a.p.price - b.p.price);
        }
        const altRow = (a, btn) => {
            const n = availOf(a.p), stock = !a.p.stocked ? __('خدمة') : n > 0 ? __('متوفر · :n').replace(':n', (+n).toLocaleString('en-US', {maximumFractionDigits: 3})) : __('نفد');
            return `<div class="flex items-center justify-between gap-3 py-2">
                <div class="min-w-0"><div class="font-medium">${esc(a.p.name)} <span class="badge ms-1">${ALT_LABEL[a.k]}</span></div>
                ${a.p.ing ? `<div class="text-xs text-slate-500" dir="auto">${esc(a.p.ing)}</div>` : ''}
                <div class="text-xs ${n > 0 ? 'text-slate-500' : 'text-rose-600'}">${stock}${a.p.rx ? ' · ' + __('بوصفة طبية') : ''}</div></div>
                <div class="flex shrink-0 items-center gap-2"><span class="font-semibold tabular-nums">${money(shownPrice(a.p))}</span>${btn && n > 0 ? `<button type="button" class="btn btn-primary !px-3 !py-1.5 text-sm" data-alt="${a.p.id}">${__('إضافة')}</button>` : ''}</div></div>`;
        };
        let altCtx = null;
        // «غير متوفر — البدائل المتاحة»: تُعرض البدائل المتوفرة فقط، و«أضفه على أي حال» يُكمل كما كان (ويُنبَّه بالنقص عند الدفع)
        function offerAlts(p, anyway) {
            const list = altsOf(p).filter(a => availOf(a.p) > 0);
            if (!list.length) return false;
            altCtx = {anyway, p};
            $('altTitle').textContent = __('«:x» غير متوفر — البدائل المتاحة').replace(':x', p.name);
            $('altIng').textContent = p.ing || ''; $('altIng').classList.toggle('hidden', !p.ing);
            $('altList').innerHTML = list.map(a => altRow(a, true)).join('');
            $('altAnyway').textContent = __('أضف «:x» على أي حال').replace(':x', p.name); $('altAnyway').classList.toggle('hidden', !anyway);
            $('altDlg').showModal(); $('altList').querySelector('[data-alt]')?.focus();
            return true;
        }
        $('altList').addEventListener('click', e => {
            const b = e.target.closest('[data-alt]'); if (!b) return;
            const p = products.find(x => x.id === +b.dataset.alt); altCtx = null; $('altDlg').close();
            if (p) { altSkip = true; add(p); altSkip = false; }
        });
        $('altAnyway').addEventListener('click', () => { const go = altCtx?.anyway; altCtx = null; $('altDlg').close(); go?.(); });
        $('altDlg').addEventListener('close', () => focusScan());
        // ===== الطلب المسبق لصنف غير متوفر (TAS-3661) =====
        // من «الطلبات»، أو من نافذة البدائل، أو من فحص السعر. للعميل (المختار في الفاتورة أو باسمه وجواله) أو لتغذية المستودع
        const PREORD = document.getElementById('preDlg') ? {url: @json(route('pos.preorders.store'))} : null;
        let preP = null, preHitsList = [];
        function prePick(p) {
            preP = p; $('preHits').classList.add('hidden');
            const n = availOf(p);
            $('prePick').innerHTML = `<div class="flex items-center justify-between gap-3"><div class="min-w-0"><div class="font-semibold">${esc(p.name)}${p.variant ? ` <span class="font-normal text-slate-500">${esc(p.variant)}</span>` : ''}</div><div class="text-xs text-slate-500" dir="ltr">${esc(p.sku || '')}</div></div>
                <span class="whitespace-nowrap text-xs ${n > 0 ? 'text-slate-500' : 'text-rose-600'}">${n > 0 ? __('متوفر · :n').replace(':n', (+n).toLocaleString('en-US', {maximumFractionDigits: 3})) : __('نفد')}</span></div>`;
            $('prePick').classList.remove('hidden');
            $('preUnit').innerHTML = `<option value="">${esc(p.unit)}</option>` + (p.units || []).filter(u => u.id && (u.factor !== 1 || u.name !== p.unit)).map(u => `<option value="${u.id}">${esc(u.name)}</option>`).join('');
            $('preQ').value = '';
        }
        function preReason() { return document.querySelector('input[name=preReason]:checked')?.value || 'customer'; }
        function preSync() {
            const cust = preReason() === 'customer', o = $('party').selectedOptions[0];
            $('preCust').classList.toggle('hidden', !cust);
            $('preParty').classList.toggle('hidden', !o?.value);
            if (o?.value) $('preParty').textContent = __('العميل في الفاتورة: :x').replace(':x', o.textContent.split(' · ')[0].trim());
            $('preName').closest('div').classList.toggle('hidden', !!o?.value);
        }
        function preorder(p = null) {
            if (!PREORD) return;
            preP = null; $('preForm').reset(); $('preForm').classList.remove('hidden'); $('preDone').classList.add('hidden'); $('prePick').classList.add('hidden'); $('preHits').classList.add('hidden'); $('preUnit').innerHTML = '';
            document.querySelectorAll('[data-pre-err]').forEach(e => e.textContent = '');
            const o = $('party').selectedOptions[0];
            $('prePhone').value = o?.value ? (o.dataset.phone || '') : '';
            preSync();
            if (p) prePick(p);
            $('preDlg').showModal();
            (p ? $('preQty') : $('preQ')).focus();
        }
        if (PREORD) {
            document.querySelectorAll('input[name=preReason]').forEach(r => r.addEventListener('change', preSync));
            $('preQ').addEventListener('keydown', e => {
                if (e.key !== 'Enter') return;
                e.preventDefault();
                preHitsList = pcFind(e.target.value).filter(h => h.p.stocked && !h.p.bundle);
                if (preHitsList.length === 1) return prePick(preHitsList[0].p);
                $('preHits').innerHTML = preHitsList.length ? preHitsList.map((h, i) => `<button type="button" data-i="${i}" class="flex w-full justify-between gap-2 rounded-lg px-3 py-2 text-start text-sm hover:bg-slate-100 dark:hover:bg-slate-800"><span class="min-w-0 truncate">${esc(h.p.name)}${h.p.variant ? ' · ' + esc(h.p.variant) : ''}</span><span class="text-xs ${availOf(h.p) > 0 ? 'text-slate-500' : 'text-rose-600'}">${availOf(h.p) > 0 ? __('متوفر') : __('نفد')}</span></button>`).join('')
                    : `<p class="px-3 py-2 text-sm text-slate-500">${__('لم يُعثر على صنف مخزني بهذا الرمز أو الاسم.')}</p>`;
                $('preHits').classList.remove('hidden');
            });
            $('preHits').addEventListener('click', e => { const b = e.target.closest('[data-i]'); if (b) { prePick(preHitsList[+b.dataset.i].p); $('preQty').focus(); } });
            $('preForm').addEventListener('submit', async e => {
                e.preventDefault();
                document.querySelectorAll('[data-pre-err]').forEach(x => x.textContent = '');
                if (!preP) { document.querySelector('[data-pre-err=product_id]').textContent = __('اختر الصنف المطلوب.'); return $('preQ').focus(); }
                if (!online) return flash(__('تسجيل الطلب المسبق يحتاج اتصالًا بالإنترنت.'));
                const cust = preReason() === 'customer', o = $('party').selectedOptions[0];
                const body = {register, product_id: preP.id, unit_id: +$('preUnit').value || null, quantity: +$('preQty').value, reason: preReason(),
                    needed_by: $('preBy').value || null, notes: $('preNote').value.trim() || null,
                    ...(cust ? {party_id: o?.value ? +o.value : null, customer_name: o?.value ? null : $('preName').value.trim(), customer_phone: $('prePhone').value.trim()} : {})};
                $('preSave').disabled = true;
                try {
                    const r = await fetch(PREORD.url, {method: 'POST', credentials: 'same-origin', headers: {'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf}, body: JSON.stringify(body)});
                    const j = await r.json().catch(() => ({}));
                    if (r.status === 422 && j.errors) {
                        Object.entries(j.errors).forEach(([k, v]) => { const el = document.querySelector(`[data-pre-err="${k.replace(/^items\..*$/, 'product_id')}"]`); if (el) el.textContent = v[0]; else flash(v[0], 'error'); });
                        return;
                    }
                    if (!r.ok) return flash(j.message || __('تعذّر تسجيل الطلب المسبق.'), 'error');
                    $('preForm').classList.add('hidden'); $('preDone').classList.remove('hidden');
                    $('preNum').textContent = j.number; $('preMsg').textContent = j.message;
                    $('preSlip').classList.toggle('hidden', !j.customer); $('preSlip').onclick = () => window.printDialog ? window.printDialog.open(j.slip) : window.open(j.slip);
                    (j.customer ? $('preSlip') : $('preDone').querySelector('.btn-ghost')).focus();
                } catch { flash(__('تعذّر تسجيل الطلب المسبق.'), 'error'); } finally { $('preSave').disabled = false; }
            });
            $('preDlg').addEventListener('close', () => focusScan());
            $('altPre')?.addEventListener('click', () => { const p = altCtx?.p; altCtx = null; $('altDlg').close(); if (p) preorder(p); });
        }
        // الوصفة الطبية: تظهر حين تكون في السلة أصناف تُصرف بوصفة، أو حين تُحمَّل وصفة زيارة
        function rxItems() { return [...new Set(cart.filter(l => products.find(x => x.id === l.id)?.rx).map(l => l.name))]; }
        function rxSync() {
            const box = $('rxBox'); if (!box) return;
            const names = rxItems();
            box.classList.toggle('hidden', !names.length && !$('rxNo').value.trim());
            $('rxItems').textContent = names.length ? '(' + names.join(__('، ')) + ')' : '';
        }
        function rxPayload() { return $('rxNo')?.value.trim() ? {number: $('rxNo').value.trim(), doctor: $('rxDoc').value.trim() || null} : undefined; }
        // صرف وصفة زيارة المجمع الطبي (?rx=VIS-…)
        // بعد استعادة الفاتورة المحفوظة (microtask)، وفي فاتورة جديدة إن كانت الحالية غير فارغة
        // والوصفة المفتوحة في فاتورة لا تُحمَّل مرة ثانية (العودة من إعداد الأجهزة، أو فتح الرابط مرتين)
        if (RX_LOAD && OPEN && !window.POS_LEAVING) setTimeout(() => {
            const dropRx = () => history.replaceState(null, '', location.pathname + location.search.replace(/([?&])rx=[^&]*&?/, '$1').replace(/[?&]$/, ''));
            const open = $('rxNo').value.trim() === RX_LOAD.number ? tabs.active : tabs.list.find(t => t.id !== tabs.active && t.snap?.rx?.no === RX_LOAD.number)?.id;
            if (open) { switchTab(open); dropRx(); return flash(__('الوصفة :n مفتوحة في هذه الفاتورة.').replace(':n', RX_LOAD.number), 'warning'); }
            if (cart.length || $('party').value) { const n = tabs.list.length; newTab(); if (tabs.list.length === n) return; }
            const missing = [];
            RX_LOAD.items.forEach(i => { const p = i.product_id && products.find(x => x.id === i.product_id); if (p) { altSkip = true; add(p, i.quantity, null, null, null, null); altSkip = false; } else missing.push(i.name); });
            $('rxNo').value = RX_LOAD.number; $('rxDoc').value = RX_LOAD.doctor || '';
            if (RX_LOAD.party_id && [...$('party').options].some(o => o.value == RX_LOAD.party_id)) { $('party').value = RX_LOAD.party_id; $('party').dispatchEvent(new Event('change', {bubbles: true})); }
            rxSync();
            flash(missing.length ? __('أُضيفت أدوية الوصفة :n، وليست في الصيدلية: :x').replace(':n', RX_LOAD.number).replace(':x', missing.join(__('، '))) : __('أُضيفت أدوية الوصفة :n إلى السلة.').replace(':n', RX_LOAD.number), missing.length ? 'warning' : 'success');
            dropRx();
        }, 0);
        function touristDlg() {
            $('tourN').value = tourist?.name || ''; $('tourP').value = tourist?.passport || ''; $('tourC').value = tourist?.nationality || '';
            $('tourDlg').showModal(); $('tourN').focus();
        }
        $('tourForm')?.addEventListener('submit', e => {
            e.preventDefault();
            tourist = {name: $('tourN').value.trim(), passport: $('tourP').value.trim().toUpperCase(), nationality: $('tourC').value || null};
            $('tourDlg').close(); render();
            flash(__('فاتورة سائح: السلع المعفاة بلا ضريبة.'), 'success');
        });
        return {free: freeDlg, tourist: touristDlg, touristClear: () => { tourist = null; render(); }, promoCode: promoCodeDlg, promoCodeClear: () => { codePromo = null; render(); }, invoices, reprintLast, note: editNote, discount: discountDlg, discountClear: () => { invDisc = null; render(); }, returns, dropExchange, syncDlg, syncNow, addPay, submit, clear, clearAsk, display, screens, loadRequest, onlineOrders, salesOrders, ignoreFraction, staffRequests: () => $('staffDlg').showModal(), payLinks, tables: r => RST?.tables(r), rSend: () => RST?.send(), rCancel: () => RST?.cancel(), rDetach: () => RST?.detach(), rSplit: () => RST?.split(), rBill: () => RST?.bill(), rPager: () => RST?.pager(), rLabels: () => RST?.labels(), rOut: () => RST?.outDlg(), rSplitOff: () => RST?.splitOff(), rMap: () => RST?.map(), giftDialog, qDueSet: v => { qDraft.due_date = v; }, quickPay, splitPay, direct, park: () => park(), parked, keys, priceCheck, preorder: () => preorder(), cashDlg, focusMode, dropApproval: () => { approval = null; render(); }};
    })();
    </script>
    @endif
</x-layouts.app>
