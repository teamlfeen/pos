{{-- الشريط العلوي (TAS-3166): عناصره بترتيب التاجر وشكله (ثابت، أو شفاف فوق الغلاف، أو بلون التمييز). في نمط تطبيقات الطلب (TAS-3157) فيه طريقة الطلب والنقاط والسلة --}}
@php
    // part (TAS-3410): all = الرأس كله، وtop = صف الشعار والاسم وحده، وsub = البحث والأقسام شريطًا ثابتًا تحته
    $part ??= 'all';
@endphp
@if ($part === 'sub')
    @php $hasQ = $d['search'] === 'header'; $hasCats = count($menu) > 1; @endphp
    @if ($hasQ || $hasCats)
        <div @class(['sticky z-[19] border-b pt-2', $hdrStyle === 'transparent' ? 'border-slate-200 bg-white dark:border-slate-800 dark:bg-slate-900' : $hdrClass]) style="top: var(--md-hdr-h, 0px)" data-hdr-sub>
            @include('restaurant.partials.menu-header-sub')
        </div>
        {{-- الشريط يثبت تحت الرأس مباشرة مهما تغير ارتفاعه (الخط، والتفاف الاسم، والعبارة) --}}
        <script>
            (() => {
                const h = document.querySelector('header'); if (!h) return;
                const set = () => document.documentElement.style.setProperty('--md-hdr-h', h.offsetHeight + 'px');
                set(); window.ResizeObserver ? new ResizeObserver(set).observe(h) : addEventListener('resize', set);
            })();
        </script>
    @endif
@else
@php
    $grow = false; $tail = ['points', 'cart', 'account', 'lang'];
    // العبارة في الشريط (TAS-3392): تحت الاسم، أو سطر تحت الشريط إن لم يظهر الاسم
    $wayBtn = $ways && ! $table && in_array('ways', $hdr, true);
    // بطاقات الطرق في الصفحة تحت الرأس مباشرة (TAS-3401): يكفي الاسم بجوار الشعار، ولا يتكرر زر الطريقة في الرأس
    $wayCards = ! empty($wayList) && $d['ways_pos'] === 'page' && in_array('ways', $d['order'], true);
    $wayHdr = $wayBtn && ! $wayCards;
    // مع البطاقات تنتقل الطريقة إلى الرأس بعد الاسم وقبل السلة (TAS-3442)، والشرح تحت الرأس.
    // وإن أزالها التاجر من الشريط العلوي بقيت بطاقات في الصفحة بأيقونتها (TAS-3402)
    $wayTop = $wayCards && in_array('ways', $hdr, true); $wayDone = false;
    $tagHere = ($tagPos ?? 'off') === 'header'; $nameShown = in_array('name', $hdr, true) && ! ($wayHdr && $app);
    $ui = $d['ui']; $acctBtn = ($acct ?? false) && ! in_array('account', $tabs, true);
    // اللغة والوضع الداكن في صفحة «المزيد» (TAS-3408)، فلا زر لهما في الرأس إلا حين لا تصل إليها (منيو بلا حساب عميل)
    $langHere = ! (($acct ?? false) && (in_array('account', $tabs, true) || in_array('account', $hdr, true)));
    $hdrFrame = $d['header']['logo_frame'] ?? 'none';
@endphp
<header @class(['sticky top-0 z-20 border-b transition-colors', $hdrClass]) @if ($app) data-menu-app @endif @if ($hdrStyle === 'transparent') data-hdr-clear @endif data-hdr="{{ $hdrStyle }}">
    {{-- الطريقة في الرأس تبقى بجوار الاسم والسلة متى اتسع لها السطر، ولا تنزل على الجوال إلى سطر خاص بعرض كامل إلا إن اقتُطع نصها أو الاسم (طلب حسن 20/12، مراجعة TAS-3392) --}}
    <div @class(["mx-auto flex {$wrap} items-center gap-2 px-4 max-[399px]:gap-1.5", $app ? 'pt-3 pb-2' : 'py-3']) @if ($wayTop) data-way-fit @endif>
        @foreach ($hdr as $item)
            @if ($wayTop && ! $wayDone && in_array($item, $tail, true))@include('restaurant.partials.menu-way-pick')@php $wayDone = true; @endphp@endif
            @if (! $grow && in_array($item, $tail, true))<span class="flex-1"></span>@php $grow = true; @endphp@endif
            @if ($item === 'logo')
                @php $logoClass = trim('size-10 shrink-0 object-contain '.['none' => '', 'card' => 'rounded-xl bg-white p-0.5', 'circle' => 'rounded-full bg-white p-1'][$hdrFrame]); @endphp
                @if ($logo)
                    <img src="{{ $logo }}" alt="" data-menu-logo data-logo-frame="{{ $hdrFrame }}" class="{{ $logoClass }}">
                @else
                    {{-- بلا شعار: الحرف الأول، ومعاينة التصميم تضع مكانه الشعار المختار قبل حفظه (مراجعة TAS-3123) --}}
                    <div class="grid size-10 shrink-0 place-items-center rounded-xl bg-brand-600 text-lg font-bold text-on-brand" data-menu-logo-initial="{{ $logoClass }}">{{ mb_substr($brand, 0, 1) }}</div>
                @endif
            @elseif ($item === 'name' && ! ($wayHdr && $app))
                @php $grow = true; @endphp
                <div @class(['min-w-0 flex-1', 'min-w-[4.5rem] max-[399px]:min-w-[2.5rem]' => $wayTop])>
                    <h1 class="md-h line-clamp-2 break-words text-lg font-bold leading-6" title="{{ $brand }}">{{ $brand }}</h1>{{-- الاسم الطويل يلتف إلى سطرين ولا يُقتطع --}}
                    @if ($tagHere)<p class="truncate text-xs leading-5 opacity-80" data-menu-tagline="header">{{ $coverLine }}</p>@endif
                    @if ($switch)
                        {{-- تبديل الفرع (TAS-2947): لكل فرع منيوه ورابطه، ويفتح نافذة الفروع بعناوينها وحالتها والأقرب (TAS-3958) --}}
                        <button type="button" onclick="document.getElementById('mBranches').showModal()" class="-ms-0.5 flex max-w-full items-center gap-0.5 rounded-md text-xs opacity-70 hover:opacity-100" aria-haspopup="dialog" data-branch-switch>
                            <span class="truncate">{{ __($branch->name) }}</span>
                            <svg class="size-3.5 shrink-0" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24" aria-hidden="true"><path d="M6 9l6 6 6-6"/></svg>
                        </button>
                    @elseif ($table)
                        <div class="truncate text-xs opacity-70">{{ $tableName }}@if ($place = $table->place()) · {{ $place }}@endif</div>
                    @endif
                </div>
                @if ($wayTop && ! $wayDone)@include('restaurant.partials.menu-way-pick')@php $wayDone = true; @endphp@endif
            @elseif ($item === 'ways' && $wayBtn && ! $wayHdr && ! in_array('name', $hdr, true))
                @php $grow = true; @endphp
                <h1 class="md-h min-w-0 flex-1 truncate text-lg font-bold leading-6">{{ $brand }}</h1>
            @elseif ($item === 'ways' && $wayHdr)
                @php $full = $app || ! in_array('name', $hdr, true); $grow = $grow || $full; @endphp
                {{-- في نمط التطبيق: الاسم بخط بارز بجوار الشعار، وتحته سطر صغير بالطريقة المختارة يفتح اختيارها --}}
                <button type="button" onclick="M.way()" @if (! $full) title="{{ __('طريقة الطلب') }}" @endif @class(['min-w-0 text-start', 'flex-1' => $full, 'shrink-0 rounded-full border border-current/20 px-3 py-1.5' => ! $full]) data-app-way>
                    @if ($full)<span class="md-h block truncate text-lg font-bold leading-6">{{ $brand }}</span>@endif
                    <span class="flex min-w-0 items-center gap-1 {{ $full ? 'text-xs font-semibold leading-5 opacity-80' : 'text-xs font-semibold' }}">
                        <svg class="size-4 shrink-0" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><path d="M12 21s-7-6.2-7-11.5a7 7 0 0114 0C19 14.8 12 21 12 21z"/><circle cx="12" cy="9.5" r="2.5"/></svg>
                        <span @class(['truncate', 'max-sm:sr-only' => ! $full]) data-way-name data-way-empty="{{ __('اختر طريقة الطلب') }}">{{ __('اختر طريقة الطلب') }}</span>
                        <svg class="size-3.5 shrink-0 opacity-60" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24" aria-hidden="true"><path d="M6 9l6 6 6-6"/></svg>
                    </span>
                </button>
            @elseif ($item === 'points' && $app && in_array('points', $tabs, true))
                <button type="button" id="mAppPts" onclick="M.tab('points')" class="hidden shrink-0 items-center gap-1 rounded-full border border-current/25 px-2.5 py-1.5 text-xs font-bold tabular-nums" aria-label="{{ __('النقاط') }}">
                    <svg class="size-4 text-amber-500" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M12 2l2.9 6.3 6.9.7-5.2 4.6 1.5 6.8L12 16.9 5.9 20.4l1.5-6.8L2.2 9l6.9-.7z"/></svg><span data-pts>0</span>
                </button>
            @elseif ($item === 'cart' && $ordering && ! $table)
                @if ($app)
                    <button type="button" id="mCartBtn" data-always onclick="M.cart()" class="relative flex shrink-0 items-center gap-1.5 rounded-full bg-brand-600 px-3 py-2 text-sm font-bold text-on-brand" aria-label="{{ __('السلة') }}">
                        <svg class="size-5" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><path d="M3 4h2l2.4 11.2a1 1 0 001 .8h9.2a1 1 0 001-.8L20 8H6.2"/><circle cx="9" cy="20" r="1.3"/><circle cx="17" cy="20" r="1.3"/></svg>
                        <span id="mCount" class="tabular-nums">0</span><b id="mSum" @class(['hidden tabular-nums', 'max-[419px]:!hidden' => $wayTop])></b>{{-- مع الطريقة في الرأس يكفي العدد على الجوال، والمبلغ في السلة --}}
                    </button>
                @else
                    {{-- في صفحة المنيو تبقى السلة في الشريط السفلي، وهذه اختصار لها بعدد الأصناف --}}
                    <button type="button" onclick="M.cart()" class="relative grid size-10 shrink-0 place-items-center rounded-full bg-brand-600 text-on-brand" aria-label="{{ __('السلة') }}" data-hdr-cart>
                        <svg class="size-5" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><path d="M3 4h2l2.4 11.2a1 1 0 001 .8h9.2a1 1 0 001-.8L20 8H6.2"/><circle cx="9" cy="20" r="1.3"/><circle cx="17" cy="20" r="1.3"/></svg>
                        <span class="absolute -end-1 -top-1 hidden min-w-5 rounded-full bg-rose-600 px-1 text-center text-[11px] font-bold leading-5 text-white tabular-nums" data-cart-n>0</span>
                    </button>
                @endif
            @elseif ($item === 'account' && $acctBtn)
                {{-- الدخول والحساب (TAS-3392): زر واضح بأيقونة، ويصير الحرف الأول من اسم العميل بعد دخوله --}}
                <button type="button" onclick="M.tab('account')" class="flex h-10 shrink-0 items-center gap-1.5 border border-current/25 px-3 text-sm font-bold" aria-label="{{ __('حسابي') }}" data-hdr-acct>
                    <svg class="size-5 shrink-0" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="8" r="4"/><path d="M4 21a8 8 0 0116 0"/></svg>
                    <span class="max-sm:sr-only" data-acct-label>{{ __('دخول') }}</span>
                </button>
            @elseif ($item === 'lang' && $langHere)
                {{-- زر اللغة (TAS-3392): أيقونة الترجمة نفسها في لوحة التحكم (TAS-3401) واسم اللغة كاملًا، أو الأيقونة وحدها، أو الاسم وحده، وتحت 400px الأيقونة وحدها حتى لا يتجاوز الرأس الشاشة (BUG-4257) --}}
                @php $lng = $ui['lang']; $to = $en ? 'ar' : 'en'; $toName = \App\Support\Locales::NAMES[$to]; @endphp
                <a href="{{ request()->url() }}?lang={{ $to }}" lang="{{ $to }}" hreflang="{{ $to }}" @if ($lng === 'icon') title="{{ $toName }}" aria-label="{{ $toName }}" @endif data-lang-btn="{{ $lng }}"
                   @class(['flex h-10 shrink-0 items-center justify-center gap-1.5 text-sm font-bold', 'border border-current/25 px-3 max-[399px]:w-10 max-[399px]:px-0' => $lng === 'pill' && ! $wayTop, 'border border-current/25 px-3 max-sm:w-10 max-sm:px-0' => $lng === 'pill' && $wayTop, 'w-10 border border-current/25' => $lng === 'icon', 'px-2 hover:opacity-80' => $lng === 'full' || $lng === 'text'])>
                    @if ($lng !== 'text')<svg class="size-5 shrink-0" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><path d="M4 5h8M8 3v2m2 0c-.6 3.6-2.8 6.6-6 8.5M6.5 9c1 1.8 2.6 3.3 4.5 4.3M12.5 21l4-9 4 9m-6.8-3h5.6"/></svg>@endif
                    @if ($lng !== 'icon')<span{!! $lng !== 'text' ? ' class="'.($wayTop ? 'max-sm:sr-only' : 'max-[399px]:sr-only').'"' : '' !!}>{{ $toName }}</span>@endif
                </a>
                <button type="button" @class(['btn btn-ghost shrink-0 !px-3 max-[399px]:!px-2 !text-current', 'hidden' => $d['mode'] !== 'toggle']) onclick="document.documentElement.classList.toggle('dark'); localStorage.theme = document.documentElement.classList.contains('dark') ? 'dark' : 'light'" aria-label="{{ __('الوضع الداكن') }}">◐</button>
            @endif
        @endforeach
        @if (! $grow)<span class="flex-1"></span>@endif
        @if ($wayTop && ! $wayDone)@include('restaurant.partials.menu-way-pick')@endif
    </div>
    @if ($wayTop)
        <script>
            (() => {
                const row = document.currentScript.parentElement.querySelector('[data-way-fit]'), way = row?.querySelector('[data-menu-ways]'); if (!way) return;
                const name = row.querySelector('h1'), text = way.querySelector('[data-way-name], [data-way-one]'), phone = matchMedia('(max-width: 639px)');
                const fit = () => {
                    row.removeAttribute('data-way-row'); if (!phone.matches) return;
                    const cut = (text && text.scrollWidth > text.clientWidth + 1) || (name && name.offsetHeight > parseFloat(getComputedStyle(name).lineHeight) * 1.5);
                    row.toggleAttribute('data-way-row', cut);
                };
                fit(); addEventListener('resize', fit); phone.addEventListener?.('change', fit); document.fonts?.ready.then(fit);
                if (text) new MutationObserver(fit).observe(text, {childList: true, characterData: true, subtree: true});
            })();
        </script>
    @endif
    @if ($tagHere && ! $nameShown)
        <p class="mx-auto {{ $wrap }} -mt-1 truncate px-4 pb-2 text-xs font-semibold opacity-80" data-menu-tagline="header">{{ $coverLine }}</p>
    @endif
    @if ($switch && ! $nameShown)
        {{-- نمط التطبيق بلا سطر الاسم: الفرع في سطر صغير تحت الرأس يفتح نافذة الفروع (TAS-3958) --}}
        <div class="mx-auto {{ $wrap }} -mt-1 px-4 pb-2">
            <button type="button" onclick="document.getElementById('mBranches').showModal()" class="flex max-w-full items-center gap-1 text-xs font-semibold opacity-80 hover:opacity-100" aria-haspopup="dialog" data-branch-switch>
                <svg class="size-4 shrink-0" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><path d="M3 21h18M5 21V8l7-5 7 5v13M9 21v-6h6v6"/></svg>
                <span class="truncate">{{ __($branch->name) }}</span>
                <svg class="size-3.5 shrink-0" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24" aria-hidden="true"><path d="M6 9l6 6 6-6"/></svg>
            </button>
        </div>
    @endif
    @if ($part === 'all')@include('restaurant.partials.menu-header-sub')@endif
</header>
@if ($switch)
    @include('restaurant.partials.menu-branches')
@endif
@if ($hdrStyle === 'transparent')
    {{-- الشريط الشفاف يعلو الغلاف، ويصير ثابتًا بلون الصفحة بعد تجاوزه. الغلاف يأتي بعد الشريط، فيُنتظر تحميل الصفحة (TAS-3410) --}}
    <script>
        (() => {
            const go = () => {
                const h = document.querySelector('[data-hdr-clear]'), c = document.querySelector('[data-menu-cover]'); if (!h || !c) return;
                const fit = () => { h.style.marginBottom = -h.offsetHeight + 'px'; c.style.paddingTop = (h.offsetHeight + 16) + 'px'; };
                const on = () => h.classList.toggle('md-hdr-on', scrollY > c.offsetHeight - h.offsetHeight);
                fit(); on(); addEventListener('resize', fit); addEventListener('scroll', on, {passive: true});
            };
            document.readyState === 'loading' ? addEventListener('DOMContentLoaded', go) : go();
        })();
    </script>
@endif
@endif
