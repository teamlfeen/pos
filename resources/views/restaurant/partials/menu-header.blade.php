{{-- الشريط العلوي (TAS-3166): عناصره بترتيب التاجر وشكله (ثابت، أو شفاف فوق الغلاف، أو بلون التمييز). في نمط تطبيقات الطلب (TAS-3157) فيه طريقة الطلب والنقاط والسلة --}}
@php
    $grow = false; $tail = ['points', 'cart', 'account', 'lang'];
    // العبارة في الشريط (TAS-3392): تحت الاسم، أو سطر تحت الشريط إن لم يظهر الاسم
    $tagHere = ($tagPos ?? 'off') === 'header'; $nameShown = in_array('name', $hdr, true) && ! ($ways && ! $table && in_array('ways', $hdr, true) && $app);
    $ui = $d['ui']; $acctBtn = ($acct ?? false) && ! in_array('account', $tabs, true);
    $wayBtn = $ways && ! $table && in_array('ways', $hdr, true);
    $hdrFrame = $d['header']['logo_frame'] ?? 'none';
@endphp
<header @class(['sticky top-0 z-20 border-b transition-colors', $hdrClass]) @if ($app) data-menu-app @endif @if ($hdrStyle === 'transparent') data-hdr-clear @endif data-hdr="{{ $hdrStyle }}">
    <div class="mx-auto flex {{ $wrap }} items-center gap-2 px-4 {{ $app ? 'pt-3 pb-2' : 'py-3' }}">
        @foreach ($hdr as $item)
            @if (! $grow && in_array($item, $tail, true))<span class="flex-1"></span>@php $grow = true; @endphp@endif
            @if ($item === 'logo')
                @if ($logo)
                    <img src="{{ $logo }}" alt="" data-menu-logo data-logo-frame="{{ $hdrFrame }}" @class(['size-10 shrink-0 object-contain', ['none' => '', 'card' => 'rounded-xl bg-white p-0.5', 'circle' => 'rounded-full bg-white p-1'][$hdrFrame]])>
                @else
                    <div class="grid size-10 shrink-0 place-items-center rounded-xl bg-brand-600 text-lg font-bold text-on-brand">{{ mb_substr($brand, 0, 1) }}</div>
                @endif
            @elseif ($item === 'name' && ! ($wayBtn && $app))
                @php $grow = true; @endphp
                <div class="min-w-0 flex-1">
                    <h1 class="md-h truncate text-lg font-bold leading-6">{{ $brand }}</h1>
                    @if ($tagHere)<p class="truncate text-xs leading-5 opacity-80" data-menu-tagline="header">{{ $coverLine }}</p>@endif
                    @if ($switch && ! $app)
                        {{-- تبديل الفرع (TAS-2947): لكل فرع منيوه ورابطه --}}
                        <label class="sr-only" for="mBranch">{{ __('الفرع') }}</label>
                        <select id="mBranch" class="-ms-1 max-w-full truncate rounded-md border-0 bg-transparent py-0 ps-1 pe-6 text-xs opacity-70 focus:ring-1" onchange="location.href = this.value" data-branch-switch>
                            @foreach ($switch as $b)<option value="{{ $b['url'] }}" @selected($b['current'])>{{ $b['name'] }}</option>@endforeach
                        </select>
                    @elseif ($switch)
                        <div class="truncate text-xs opacity-70">{{ __($branch->name) }}</div>
                    @elseif ($table)
                        <div class="truncate text-xs opacity-70">{{ $tableName }}@if ($table->area) · {{ __($table->area) }}@endif</div>
                    @endif
                </div>
            @elseif ($item === 'ways' && $wayBtn)
                @php $full = $app || ! in_array('name', $hdr, true); $grow = $grow || $full; @endphp
                <button type="button" onclick="M.way()" @if (! $full) title="{{ __('طريقة الطلب') }}" @endif @class(['min-w-0 text-start', 'flex-1' => $full, 'shrink-0 rounded-full border border-current/20 px-3 py-1.5' => ! $full]) data-app-way>
                    @if ($full)<span class="block truncate text-xs leading-5 opacity-75">{{ $brand }}</span>@endif
                    <span class="flex min-w-0 items-center gap-1 {{ $full ? 'font-bold leading-5' : 'text-xs font-semibold' }}">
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
                        <span id="mCount" class="tabular-nums">0</span><b id="mSum" class="hidden tabular-nums"></b>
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
            @elseif ($item === 'lang')
                {{-- زر اللغة (TAS-3392): كبسولة بأيقونة ورمز اللغة، أو باسمها، أو أيقونة فقط، أو الرمز وحده --}}
                @php $lng = $ui['lang']; $to = $en ? 'ar' : 'en'; @endphp
                <a href="{{ request()->url() }}?lang={{ $to }}" lang="{{ $to }}" hreflang="{{ $to }}" @if ($lng === 'icon') aria-label="{{ $en ? 'العربية' : 'English' }}" @endif data-lang-btn="{{ $lng }}"
                   @class(['flex h-10 shrink-0 items-center justify-center gap-1 text-sm font-bold', 'border border-current/25 px-2.5' => $lng === 'pill' || $lng === 'full', 'w-10 border border-current/25' => $lng === 'icon', 'px-2 hover:opacity-80' => $lng === 'text'])>
                    @if ($lng !== 'text')<svg class="size-[1.15rem] shrink-0" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M3 12h18M12 3c2.5 2.6 3.8 5.6 3.8 9s-1.3 6.4-3.8 9c-2.5-2.6-3.8-5.6-3.8-9S9.5 5.6 12 3z"/></svg>@endif
                    @if ($lng === 'full')<span class="max-sm:hidden">{{ $en ? 'العربية' : 'English' }}</span><span class="sm:hidden">{{ $en ? 'عربي' : 'EN' }}</span>
                    @elseif ($lng !== 'icon')<span>{{ $en ? 'عربي' : 'EN' }}</span>@endif
                </a>
                <button type="button" @class(['btn btn-ghost shrink-0 !px-3 !text-current', 'hidden' => $d['mode'] !== 'toggle']) onclick="document.documentElement.classList.toggle('dark'); localStorage.theme = document.documentElement.classList.contains('dark') ? 'dark' : 'light'" aria-label="{{ __('الوضع الداكن') }}">◐</button>
            @endif
        @endforeach
        @if (! $grow)<span class="flex-1"></span>@endif
    </div>
    @if ($tagHere && ! $nameShown)
        <p class="mx-auto {{ $wrap }} -mt-1 truncate px-4 pb-2 text-xs font-semibold opacity-80" data-menu-tagline="header">{{ $coverLine }}</p>
    @endif
    @if ($d['search'] === 'header')
        <div class="mx-auto {{ $wrap }} px-4 pb-2">
            <label class="sr-only" for="mQ">{{ __('ابحث في القائمة') }}</label>
            <div class="relative">
                <svg class="pointer-events-none absolute inset-y-0 start-3 my-auto size-4 text-slate-400" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="M20 20l-3.5-3.5"/></svg>
                <input id="mQ" type="text" inputmode="search" class="input !rounded-full !py-2 !ps-9" placeholder="{{ $app ? __('ابحث عن صنف') : __('ابحث في القائمة') }}" autocomplete="off" enterkeyhint="search">
            </div>
        </div>
    @endif
    @if (count($menu) > 1)
        <nav @class(['mx-auto flex gap-2 overflow-x-auto px-4 pb-3', $wrap, 'lg:hidden' => $side && ! $app]) aria-label="{{ __('التصنيفات') }}" id="mCats">
            @foreach ($menu as $i => $c)
                <a href="#c{{ $i }}" data-cat="{{ $i }}" class="md-chip inline-flex shrink-0 items-center gap-1.5 whitespace-nowrap border border-current/25 px-3 py-1 text-sm font-semibold">@if ($c['icon'] ?? null)<span class="size-4 shrink-0">{!! $c['icon'] !!}</span>@endif{{ $c['name'] }}</a>
            @endforeach
        </nav>
    @endif
</header>
@if ($hdrStyle === 'transparent')
    {{-- الشريط الشفاف يعلو الغلاف، ويصير ثابتًا بلون الصفحة بعد تجاوزه --}}
    <script>
        (() => {
            const h = document.querySelector('[data-hdr-clear]'), c = document.querySelector('[data-menu-cover]'); if (!h || !c) return;
            const fit = () => { h.style.marginBottom = -h.offsetHeight + 'px'; c.style.paddingTop = (h.offsetHeight + 16) + 'px'; };
            const on = () => h.classList.toggle('md-hdr-on', scrollY > c.offsetHeight - h.offsetHeight);
            fit(); on(); addEventListener('resize', fit); addEventListener('scroll', on, {passive: true});
        })();
    </script>
@endif
