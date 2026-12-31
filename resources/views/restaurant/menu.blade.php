@php
    $f = fn ($v) => number_format((float) $v, 2); $brand = $brandName ?? $est->displayBrand(); $en = app()->getLocale() === 'en';
    $tags = collect(\App\Models\Product::MENU_TAGS)->map(fn ($t) => __($t));
    // قائمة الفرع بطرق طلب مفعّلة: يختار الزبون الطريقة أولًا ثم الأصناف
    $ways = $ordering ? ($methods['methods'] ?? []) : []; $wayIcons = [
        'dine_in' => 'M4 10h16M6 10v10M18 10v10M8 6h8', 'pickup' => 'M5 8h14l-1 12H6zM9 8V6a3 3 0 016 0v2',
        'curbside' => 'M5 16h14v-4l-2-5H7l-2 5zM5 16v2M19 16v2M8 13h.01M16 13h.01', 'delivery' => 'M3 6h11v10H3zM14 10h4l3 3v3h-7M7 19a2 2 0 100-4 2 2 0 000 4zM17 19a2 2 0 100-4 2 2 0 000 4z',
    ];
    // تصميم المنيو (TAS-2963): شكل الأقسام والأصناف، وما يظهر على الصنف، والغلاف
    $d = $design; $show = $d['show']; $style = $d['items']; $cardImg = $d['art']['image'];
    $imgs = $show['images'] && $style !== 'text' && $cardImg !== 'none';
    $side = $d['cats'] === 'side' && count($menu) > 1;
    // TAS-3166: الشبكة والبطاقات الأفقية من عائلة البطاقات، والمجلة والقائمة المدمجة أشكال مستقلة
    $wrap = in_array($style, ['card', 'large', 'tile', 'carousel', 'magazine'], true) || $side ? 'max-w-5xl' : 'max-w-3xl';
    $cover = $d['cover']; $coverImg = $cover['on'] ? \App\Support\MenuDesign::mediaUrl($cover['image']) : null; $coverVid = $cover['on'] ? \App\Support\MenuDesign::mediaUrl($cover['video']) : null;
    $coverTitle = ($en ? $cover['title_en'] : null) ?: $cover['title'] ?: $brand;
    // BUG-3560: الشعار بنسبته الأصلية بلا قص، و«تلقائي» يخفي الاسم حين يظهر الشعار ولم يُكتب اسم للغلاف
    $coverLogo = $cover['logo'] && $logo; $coverName = match ($cover['name']) { 'show' => true, 'hide' => false, default => ! $coverLogo || $cover['title'] || ($en && $cover['title_en']) };
    [, $logoH, $logoHLg] = \App\Support\MenuDesign::LOGO_SIZES[$cover['logo_size']]; $coverStart = $cover['align'] === 'start';
    $logoBox = ['none' => 'object-contain drop-shadow', 'card' => 'rounded-2xl bg-white object-contain p-2 shadow-lg', 'circle' => 'aspect-square rounded-full bg-white object-contain p-2.5 shadow-lg'][$cover['logo_frame']]; $coverLine = ($en ? $cover['tagline_en'] : null) ?: ($en && preg_match('/\p{Arabic}/u', (string) $cover['tagline']) ? null : $cover['tagline']);
    $popularIds = array_flip($popularIds ?? []);
    // الشارات المسموحة في التصميم: «الأكثر طلبًا» من المبيعات، ثم وسوم الصنف
    $badgesOf = fn ($p) => array_values(array_filter([
        ...(isset($popularIds[$p['id']]) ? ['popular'] : []),
        ...array_filter($p['tags'], fn ($t) => $d['badges'][in_array($t, ['new', 'spicy'], true) ? $t : 'other']),
    ]));
    $badgeLabel = fn ($t) => $t === 'popular' ? __('الأكثر طلبًا') : ($t === 'spicy' ? '🌶 '.$tags[$t] : $tags[$t]);
    $solid = ['new', 'chef', 'popular'];
    // المنيو الإبداعي (TAS-2973): الإطار والشارة والبطاقة المفتوحة للبطاقات والصور الكبيرة
    $art = $d['art']; $cardish = in_array($style, ['card', 'large', 'tile', 'carousel'], true);
    $sideImg = $cardish && $cardImg === 'side';
    if (! $cardish || ! $imgs || $sideImg) { $art['frame'] = 'none'; $art['strokes'] = false; }
    // زر الإضافة (TAS-3166): بجانب السعر، أو على زاوية الصورة، أو زر عريض أسفل البطاقة، أو بلا زر. ويظهر في المعاينة ليرى التاجر موضعه
    $addPos = $d['art']['add_pos']; $showAdd = fn ($p) => $addPos !== 'none' && ! $p['out'] && ($ordering || ($preview ?? false));
    // «غير متاح حاليًا» (TAS-3409) بدل «نفد اليوم»، وبطاقته تفتح النافذة لزر «نبّهني عند الإتاحة»
    // ملصقات هيئة الغذاء بجانب الصنف (TAS-3958): السعرات (حسب التصميم)، والكافيين، وعلامة الملح المرتفع
    $saltIco = '<svg class="size-3.5 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round" aria-hidden="true"><path d="M8.5 9.5 9.4 5a1 1 0 0 1 1-.8h3.2a1 1 0 0 1 1 .8l.9 4.5"/><path d="M7 10.5c0-.6.4-1 1-1h8c.6 0 1 .4 1 1V19a2 2 0 0 1-2 2H9a2 2 0 0 1-2-2v-8.5Z"/><path d="M11 6.6h.01M13 6.6h.01M12 2.8v.01" stroke-linecap="round" stroke-width="2.2"/></svg>';
    $hasFacts = fn ($p) => ($show['cal'] && $p['cal']) || ! empty($p['caf']) || ! empty($p['salt']);
    $facts = fn ($p) => new \Illuminate\Support\HtmlString(collect([
        $show['cal'] && $p['cal'] ? '<span class="text-xs text-slate-500">'.e(__($p['cal'] % 100 >= 3 && $p['cal'] % 100 <= 10 ? ':n سعرات' : ':n سعرة', ['n' => $p['cal']])).'</span>' : null,
        ! empty($p['caf']) ? '<span class="text-xs text-slate-500" data-caf>'.e(__(':n ملغ كافيين', ['n' => $p['caf']])).'</span>' : null,
        ! empty($p['salt']) ? '<span class="inline-flex items-center gap-0.5 whitespace-nowrap rounded-full border border-slate-400 px-1.5 text-[11px] font-bold leading-4 text-slate-700 dark:border-slate-500 dark:text-slate-200" data-salt title="'.e(__('يحتوي على أكثر من 5 غ ملح')).'">'.$saltIco.e(__('ملح مرتفع')).'</span>' : null,
    ])->filter()->join(' ')); $nutriNote = ! ($retail ?? false) && collect($menu)->flatMap(fn ($c) => $c['items'])->contains(fn ($p) => $p['cal'] || ! empty($p['caf']) || ! empty($p['salt']));
    $outLabel = fn ($p) => ! empty($p['na']) ? __('غير متاح حاليًا') : __('نفد اليوم'); $locked = fn ($p) => $p['out'] && empty($p['na']) && $ordering;
    $plus = fn ($p, $cls = '') => $showAdd($p) ? new \Illuminate\Support\HtmlString('<span class="grid size-8 shrink-0 place-items-center rounded-full bg-brand-600 text-lg font-bold text-on-brand shadow '.$cls.'" data-add="'.$p['id'].'" aria-hidden="true">+</span>') : '';
    $wideAdd = fn ($p) => $showAdd($p) ? new \Illuminate\Support\HtmlString('<span class="mt-2 flex w-full items-center justify-center gap-1 rounded-full bg-brand-600 py-2 text-sm font-bold text-on-brand" data-add="'.$p['id'].'" aria-hidden="true">+ '.e(__('أضف')).'</span>') : '';
    $imgLarge = $imgs && ! $sideImg; $cornerAdd = $addPos === 'corner' && $imgLarge;
    $badge = $cardish && $art['price'] !== 'plain'; $open = $cardish && $art['card'] === 'open';
    // مكان السعر وحجمه وعملته (TAS-3638): زاوية الصورة للأشكال فقط (والنص فيها يبقى في سطر زر الإضافة كما كان)، أو بجانب الاسم، أو تحته، أو مقابل زر الإضافة
    $priceAt = ! $cardish ? null : (in_array($art['price_pos'], ['start', 'end'], true) ? ($badge ? ($imgs && ! $sideImg ? 'img' : 'name') : 'row') : $art['price_pos']);
    $plainPrice = fn ($p, $cls = '') => new \Illuminate\Support\HtmlString('<b class="md-accent tabular-nums '.['sm' => 'text-xs', 'md' => '', 'lg' => 'text-lg'][$art['price_size']].' '.$cls.'" data-price>'
        .e((! empty($p['from']) ? __('يبدأ من').' ' : '').number_format((float) $p['price'], 2)).' '
        .($art['price_cur'] === 'text' ? e($p['q']['weighed'] ? __('ريال/كغ') : ($en ? 'SAR' : 'ريال')) : '⃁'.($p['q']['weighed'] ? '<span class="text-xs font-normal text-slate-500">/'.e(__('كغ')).'</span>' : '')).'</b>');
    $priceEl = fn ($p, $cls = '') => $badge ? new \Illuminate\Support\HtmlString(view('restaurant.partials.price-badge', ['p' => $p, 'art' => $art, 'class' => trim($cls.' md-price-'.$art['price_size'])])->render()) : $plainPrice($p, $cls);
    $plainCover = $cover['style'] === 'plain'; $creative = $plainCover || $d['decor']['top'] !== 'none';
    // العبارة (TAS-3392): «تلقائي» في الغلاف إن كان فيه ما يحملها، وإلا شريطًا أعلى الصفحة. والغلاف بلا محتوى لا يُرسم
    $tg = $d['tagline']; $coverHas = $coverLogo || $coverName || $coverImg || $coverVid || $d['decor']['top'] !== 'none';
    $tagPos = ! $coverLine ? 'off' : match ($tg['pos']) {
        // وصف المتجر يظهر دائمًا ما دام مكتوبًا (TAS-3645): في الغلاف إن كان فيه ما يحمله، وإلا شريطًا أعلى الصفحة
        'auto' => $cover['on'] && $coverHas ? 'cover' : 'bar',
        'cover' => $cover['on'] ? 'cover' : 'off',
        default => $tg['pos'],
    };
    $showCover = $cover['on'] && ($coverHas || $tagPos === 'cover');
    // خيارات الشراء (TAS-3046): البطاقة بأقل سعر لخياراتها، و«من» قبله إن اختلفت الأسعار
    $from = fn ($p) => ! empty($p['from']) ? __('يبدأ من').' ' : '';
    // التنقل والتواصل (TAS-3046): البحث في الشريط العلوي أو في الصفحة، والأقسام بالتمرير أو قسمًا واحدًا
    $links ??= []; $contactPos = $table ? 'off' : $d['contact']['pos']; $brandIcons = ($d['contact']['style'] ?? 'brand') === 'brand';
    $wayList = $ways ?: ($previewWays ?? []);
    // نمط تطبيقات الطلب (TAS-3157): البحث في الشريط العلوي دائمًا، و«النقاط» حين يكون الولاء مفعّلًا، وحساب العميل في منيو الفرع
    $app = $d['layout'] === 'app' && ! $table;
    if ($app) { $d['search'] = 'header'; }
    $tabs = $app ? array_values(array_filter($d['tabs'], fn ($t) => $t !== 'points' || ($loyalty ?? false))) : [];
    // الشريط العلوي (TAS-3166): العناصر بترتيب التاجر، والشفاف فوق الغلاف يحتاج غلافًا بشريط
    $hdr = $d['header']['items']; $hdrStyle = $d['header']['style'];
    if ($hdrStyle === 'transparent' && ! ($showCover && ! $plainCover)) { $hdrStyle = 'solid'; }
    $hdrClass = match ($hdrStyle) {
        'accent' => 'md-hdr-accent border-transparent',
        'custom' => 'md-hdr-custom border-transparent',
        // فوق غلاف بلا صورة يأخذ الشريط لون نص الغلاف (لون العلامة) لا الأبيض (TAS-3410)
        'transparent' => 'md-hdr-clear border-transparent'.($coverImg || $coverVid ? '' : ' md-hdr-ob'),
        // معتم: شريط شبه شفاف كان يُظهر ما يمر خلفه عند التمرير، كإطار بطاقة طريقة الطلب المختارة (BUG-3993)
        default => 'border-slate-200 bg-white dark:border-slate-800 dark:bg-slate-900',
    };
    if (! in_array('search', $hdr, true) && $d['search'] === 'header') { $d['search'] = $app ? 'off' : 'page'; }
    $custMode = $ways ? ($methods['customer'] ?? 'guest') : 'guest';
    $acct = ! $table && ! ($preview ?? false) && ($app || $custMode !== 'guest');
    // الشريط السفلي لا يغطي آخر الصفحة (TAS-3412): مسافة بقدر ارتفاعه وهامشه ومنطقة الأمان، والزر البارز يعلوه
    if ($app) {
        $bn = $d['bottomnav'];
        $navPad = 'calc('.(\App\Support\MenuDesign::NAV_HEIGHT_REM[$bn['height']] + 1.5 + ($bn['raised'] && $bn['center'] !== 'none' ? 1 : 0)).'rem + '.(in_array($bn['style'], ['docked', 'notch'], true) ? 0 : $bn['inset']).'px + env(safe-area-inset-bottom))';
    }
@endphp
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" dir="{{ \App\Support\Locales::dir() }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="robots" content="noindex">
    @include('partials.domain-verify-meta', ['est' => $est])
    {{-- العنوان ومعاينة الرابط بوصف المتجر (عبارة الغلاف) إن كُتب، لا «قائمة الطعام» (TAS-3645) --}}
    <title>{{ $brand }} — {{ $coverLine ?: __('قائمة الطعام') }}</title>
    @php $shareText = $table ? __('اطلب من طاولتك مباشرة، وتابع طلبك حتى يصل.') : ($coverLine ?: __('تصفح قائمة الطعام والأسعار والإضافات.')).($address ? ' '.$address : ''); @endphp
    <meta name="description" content="{{ $shareText }}">
    <meta name="theme-color" content="#ffffff" media="(prefers-color-scheme: light)">
    <meta name="theme-color" content="#0f172a" media="(prefers-color-scheme: dark)">
    <meta property="og:type" content="website">
    <meta property="og:site_name" content="{{ $brand }}">
    <meta property="og:title" content="{{ $brand }} — {{ $coverLine ?: __('قائمة الطعام') }}">
    <meta property="og:description" content="{{ $shareText }}">
    <meta property="og:url" content="{{ url()->current() }}">
    <meta property="og:image" content="{{ $shareImage }}">
    <meta property="og:image:width" content="600">
    <meta property="og:image:height" content="600">
    <meta property="og:locale" content="{{ app()->getLocale() === 'en' ? 'en_US' : 'ar_SA' }}">
    <meta name="twitter:card" content="summary">
    <link rel="icon" href="{{ $shareImage }}">
    @include('partials.na-pin-js')
    <script>
        @if ($d['mode'] === 'toggle')
        if (localStorage.theme === 'dark') {
            document.documentElement.classList.add('dark');
        }
        @elseif ($d['mode'] === 'dark')
        document.documentElement.classList.add('dark');
        @endif
    </script>
    <link rel="preload" href="/fonts/cairo/arabic.woff2" as="font" type="font/woff2" crossorigin>
    @php $ptsMapped = collect($methods['points'] ?? [])->map(fn ($p, $i) => ['id' => $p['id'], 'n' => $i + 1, 'name' => $p['name'], 'lat' => $p['lat'], 'lng' => $p['lng']])->filter(fn ($p) => $p['lat'] !== null)->values(); @endphp
    @if (! empty($ways['delivery']['zones']) || $ptsMapped->isNotEmpty())
        @if ($mapsKey = \App\Support\GoogleMaps::key())<meta name="maps-key" content="{{ $mapsKey }}">@endif
        {{-- نصوص شريط البحث في الخريطة فقط (place-picker.js) --}}
        <script>window.I18N = {{ Js::from((object) array_intersect_key((array) \App\Support\JsLang::current(), array_flip(['الموقع من الرابط', 'تعذر تحديد هذا المكان. اختر غيره أو حرّك الخريطة.', 'جارٍ البحث…', 'لا نتائج. جرّب اسم الحي مع المدينة.', 'تعذر البحث الآن. حرّك الخريطة يدويًا.', 'المتصفح لا يدعم تحديد الموقع.', 'تعذر تحديد موقعك. اسمح للمتصفح بالوصول إلى الموقع، أو ابحث بالعنوان.']))) }}; window.__ ??= (s) => (window.I18N && window.I18N[s]) || s;</script>
    @endif
    @vite(array_merge(['resources/css/app.css'], ! empty($ways['delivery']['zones']) || $ptsMapped->isNotEmpty() ? ['resources/js/menu-map.js'] : []))
    @include('partials.surface-theme', ['surface' => 'menu'])
    @if (! empty($branchCss))<style id="branch-brand">{!! $branchCss !!}</style>@endif
    <style id="menu-design">
        .md-card{border-radius:var(--md-r);box-shadow:var(--md-sh);overflow:hidden}
        .md-img{border-radius:calc(var(--md-r) * .7)}
        .md-chip{border-radius:999px}
        .md-accent{color:var(--md-accent)}
        .md-pick{width:1.375rem;height:1.375rem;flex-shrink:0;cursor:pointer;accent-color:var(--md-accent,#0f172a)}.dark .md-pick{accent-color:var(--md-accent,#f8fafc)}
        /* علامة ✓ لكل إضافة مختارة (TAS-3645): دائرة للخيار الواحد ومربع للمتعدد، تمتلئ بلون العلامة وفيها ✓ بلون الصفحة */
        .md-tick{display:grid;place-items:center;width:1.5rem;height:1.5rem;flex-shrink:0;border:2px solid #cbd5e1;border-radius:.5rem;color:transparent;transition:background-color .15s,border-color .15s}.dark .md-tick{border-color:#475569}
        input[type=radio]+.md-tick{border-radius:9999px}
        :checked+.md-tick,[data-on]>.md-tick{background:var(--md-accent);border-color:var(--md-accent);color:var(--md-bgc,#fff)}
        :focus-visible+.md-tick{outline:2px solid var(--md-accent);outline-offset:2px}
        [data-mo]:not([data-on])>.md-tick{display:none}
        .md-cart-fab.flex{animation:mdFab .25s ease-out}.md-cart-fab:active{transform:scale(.98)}
        @keyframes mdFab{from{opacity:0;transform:translateY(1rem)}}
        /* TAS-3395: نتيجة الإضافة في البطاقة نفسها (العدّاد ينبض) وزر السلة يرتد */
        .md-pop{animation:mdPop .32s cubic-bezier(.3,1.6,.5,1)}.md-bump{animation:mdBump .45s ease-out}
        @keyframes mdPop{0%{transform:scale(.7)}100%{transform:scale(1)}}
        @keyframes mdBump{0%,100%{transform:scale(1)}35%{transform:scale(1.08)}65%{transform:scale(.97)}}
        [data-step] [data-dec],[data-step] [data-inc]{cursor:pointer;-webkit-tap-highlight-color:transparent}
        [data-step] [data-dec]:active,[data-step] [data-inc]:active{transform:scale(.88)}
        @media (prefers-reduced-motion: reduce){.md-cart-fab.flex,.md-pop,.md-bump{animation:none}}
        /* TAS-3046: أيقونات التواصل، وطريقة الطلب المختارة، والقسم المختار وحده */
        .md-social{color:var(--md-accent);border:1px solid color-mix(in srgb,var(--md-accent) 30%,transparent);background:color-mix(in srgb,var(--md-accent) 7%,transparent)}
        .md-social:hover{background:color-mix(in srgb,var(--md-accent) 16%,transparent)}
        .md-way-on{border-color:var(--md-accent)!important;color:var(--md-accent)}
        /* طرق الدفع في السلة: قائمة متصلة، وكل وسيلة صف واحد بشعارات مصغّرة متلاصقة */
        #fPayList [data-pay-icons]{gap:3px;flex-wrap:nowrap}
        #fPayList [data-pay-icons]>span{height:1.25rem;min-width:1.9rem;padding:0 .2rem;border-radius:.25rem;box-shadow:inset 0 0 0 1px rgb(15 23 42/.1)}
        #fPayList [data-pay-icons]>span img{height:.7rem}
        #fPayList [data-pay-icons]>span[aria-label=Mastercard] img{height:.95rem}
        #fPayList [data-pay-icons]>span svg{height:.6rem}
        #fPayList [data-pay-icons]>span:is([aria-label=tabby],[aria-label=tamara]){padding:0;min-width:0;box-shadow:none}
        #fPayList [data-pay-icons]>span:is([aria-label=tabby],[aria-label=tamara]) img{height:1.25rem;border-radius:.25rem}
        .md-off{display:none!important}
        .md-leader{flex:1;min-width:1.5rem;border-bottom:2px dotted currentColor;opacity:.3;transform:translateY(-.35em)}
        .md-cover video,.md-cover img.md-bg{position:absolute;inset:0;width:100%;height:100%;object-fit:cover;z-index:-2}.md-cover img.md-bg-contain{object-fit:contain}.md-cover-logo{height:var(--lh)}@media (min-width:640px){.md-cover-logo{height:var(--lh-lg)}}.md-cover-logo[data-logo-frame=circle]{width:var(--lh)}@media (min-width:640px){.md-cover-logo[data-logo-frame=circle]{width:var(--lh-lg)}}
        /* المنيو الإبداعي (TAS-2973) */
        .md-name2{opacity:.72;letter-spacing:.03em}
        .md-icon{color:var(--md-accent)}
        .md-open{background:transparent!important;box-shadow:none!important;overflow:visible!important}
        .md-frame{overflow:hidden}
        .md-frame-arch,.md-frame-circle,.md-frame-rounded{background:color-mix(in srgb,var(--md-accent) 13%,transparent)}
        .md-frame-arch{aspect-ratio:5/5.4;border-radius:50% 50% 16px 16px/46% 46% 16px 16px}
        .md-frame-circle{aspect-ratio:1;border-radius:50%;width:88%;margin-inline:auto}
        .md-frame-rounded{aspect-ratio:1;border-radius:calc(var(--md-r) + 6px)}
        .md-strokes{position:absolute;top:-.55rem;inset-inline-end:-.35rem;width:1.75rem;height:1.75rem;color:var(--md-accent);z-index:1;transform:scaleX(-1)}
        [dir=rtl] .md-strokes{transform:none}
        .md-price{display:inline-flex;flex-direction:column;align-items:center;justify-content:center;line-height:1;color:inherit;background:color-mix(in srgb,var(--md-accent) 28%,var(--md-bgc))}
        .md-price b{font-size:1.6rem;font-weight:700}
        .md-price small{font-size:.66rem;font-weight:700;margin-top:.15rem;white-space:nowrap}
        .md-price-circle{width:4.1rem;height:4.1rem;border-radius:50%}
        .md-price-flower{width:4.6rem;height:4.6rem;-webkit-mask:url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 100 100'%3E%3Ccircle cx='50' cy='50' r='38'/%3E%3Ccircle cx='86.0' cy='50.0' r='13.5'/%3E%3Ccircle cx='79.1' cy='71.2' r='13.5'/%3E%3Ccircle cx='61.1' cy='84.2' r='13.5'/%3E%3Ccircle cx='38.9' cy='84.2' r='13.5'/%3E%3Ccircle cx='20.9' cy='71.2' r='13.5'/%3E%3Ccircle cx='14.0' cy='50.0' r='13.5'/%3E%3Ccircle cx='20.9' cy='28.8' r='13.5'/%3E%3Ccircle cx='38.9' cy='15.8' r='13.5'/%3E%3Ccircle cx='61.1' cy='15.8' r='13.5'/%3E%3Ccircle cx='79.1' cy='28.8' r='13.5'/%3E%3C/svg%3E") center/contain no-repeat;mask:url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 100 100'%3E%3Ccircle cx='50' cy='50' r='38'/%3E%3Ccircle cx='86.0' cy='50.0' r='13.5'/%3E%3Ccircle cx='79.1' cy='71.2' r='13.5'/%3E%3Ccircle cx='61.1' cy='84.2' r='13.5'/%3E%3Ccircle cx='38.9' cy='84.2' r='13.5'/%3E%3Ccircle cx='20.9' cy='71.2' r='13.5'/%3E%3Ccircle cx='14.0' cy='50.0' r='13.5'/%3E%3Ccircle cx='20.9' cy='28.8' r='13.5'/%3E%3Ccircle cx='38.9' cy='15.8' r='13.5'/%3E%3Ccircle cx='61.1' cy='15.8' r='13.5'/%3E%3Ccircle cx='79.1' cy='28.8' r='13.5'/%3E%3C/svg%3E") center/contain no-repeat}
        .md-price-ribbon{flex-direction:row;align-items:baseline;gap:.3rem;padding:.4rem .8rem .4rem 1.2rem;background:var(--md-accent);color:var(--md-bgc);clip-path:polygon(0 0,100% 0,100% 100%,0 100%,.6rem 50%)}
        [dir=rtl] .md-price-ribbon{padding:.4rem 1.2rem .4rem .8rem;clip-path:polygon(0 0,100% 0,calc(100% - .6rem) 50%,100% 100%,0 100%)}
        .md-price-ribbon b{font-size:1.15rem}
        .md-price-at{position:absolute;bottom:-.7rem;z-index:2}
        .md-price-sm{zoom:.8}.md-price-lg{zoom:1.2}
        .md-price-at-start{inset-inline-start:-.4rem}
        .md-price-at-end{inset-inline-end:-.4rem}
        .md-price-ribbon.md-price-at{bottom:.75rem}
        .md-price-ribbon.md-price-at-start{inset-inline-start:0}
        .md-price-ribbon.md-price-at-end{inset-inline-end:0}
        @media (max-width:639px){.md-price-circle{width:3.5rem;height:3.5rem}.md-price-flower{width:3.9rem;height:3.9rem}.md-price b{font-size:1.3rem}.md-price-ribbon b{font-size:1rem}}
        @media (max-width:639px){[data-way-row]{flex-wrap:wrap;row-gap:.5rem}[data-way-row]>[data-menu-ways]{order:99;flex-basis:100%;max-width:none}}
        .md-features{border-radius:1.5rem;padding:.9rem .25rem;row-gap:.9rem;color:var(--ft-tx,inherit);background:color-mix(in srgb,var(--md-accent) 9%,transparent);border:1px solid color-mix(in srgb,var(--md-accent) 22%,transparent)}
        .md-features[data-bg=color]{background:var(--ft-bg);border-color:transparent}
        .md-features[data-bg=border]{background:none}
        .md-features[data-bg=none]{background:none;border-color:transparent;padding-inline:0}
        .md-features[data-div]>:not(.md-ft-first){border-inline-start:1px solid color-mix(in srgb,currentColor 20%,transparent)}
        .md-features .md-icon{color:var(--ft-ic,var(--md-accent))}
        .md-features[data-shape=rounded]{border-radius:1rem}
        .md-features[data-shape=square]{border-radius:0}
        @media (min-width:640px){.md-features{padding:1rem 1.5rem}.md-features[data-shape=pill]:not([data-rows]){border-radius:999px}}
        .md-spaced{display:flex;align-items:center;justify-content:center;gap:.9rem;font-size:.8rem;font-weight:600;text-transform:uppercase;letter-spacing:.38em}
        .md-spaced-ar{letter-spacing:0;word-spacing:.5em;font-size:.95rem}
        .md-spaced::before,.md-spaced::after{content:'';height:1.5px;width:2.5rem;flex:none;background:currentColor;opacity:.55}
        .md-decor-top{color:var(--md-accent)}
        .md-bottom{position:relative;height:7.5rem;margin-top:1.5rem;--md-wave:url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 100 20' preserveAspectRatio='none'%3E%3Cpath d='M0 10 C12 2 25 2 37 10 S62 18 75 10 S95 2 100 6 V20 H0z'/%3E%3C/svg%3E")}
        .md-bottom-gingham,.md-bottom-dots,.md-bottom-wave{-webkit-mask:var(--md-wave) top/100% 1.6rem no-repeat,linear-gradient(#000,#000) 0 1.55rem/100% 100% no-repeat;mask:var(--md-wave) top/100% 1.6rem no-repeat,linear-gradient(#000,#000) 0 1.55rem/100% 100% no-repeat}
        .md-bottom-gingham{background-color:color-mix(in srgb,var(--md-accent) 12%,var(--md-bgc));background-image:linear-gradient(90deg,color-mix(in srgb,var(--md-accent) 30%,transparent) 50%,transparent 50%),linear-gradient(color-mix(in srgb,var(--md-accent) 30%,transparent) 50%,transparent 50%);background-size:26px 26px}
        .md-bottom-gingham_bow::before{content:'';position:absolute;inset:0;-webkit-mask:var(--md-wave) top/100% 1.6rem no-repeat,linear-gradient(#000,#000) 0 1.55rem/100% 100% no-repeat;mask:var(--md-wave) top/100% 1.6rem no-repeat,linear-gradient(#000,#000) 0 1.55rem/100% 100% no-repeat}
        .md-bottom-gingham_bow::before{background-color:color-mix(in srgb,var(--md-accent) 12%,var(--md-bgc));background-image:linear-gradient(90deg,color-mix(in srgb,var(--md-accent) 30%,transparent) 50%,transparent 50%),linear-gradient(color-mix(in srgb,var(--md-accent) 30%,transparent) 50%,transparent 50%);background-size:26px 26px}
        .md-bottom-wave{background:color-mix(in srgb,var(--md-accent) 22%,var(--md-bgc))}
        .md-bottom-dots{background-color:color-mix(in srgb,var(--md-accent) 10%,var(--md-bgc));background-image:radial-gradient(color-mix(in srgb,var(--md-accent) 45%,transparent) 2.2px,transparent 2.6px);background-size:16px 16px}
        .md-bottom-scallop{background:color-mix(in srgb,var(--md-accent) 18%,var(--md-bgc));-webkit-mask:radial-gradient(circle at 50% 0,transparent 13px,#000 14px) 0 0/30px 100%;mask:radial-gradient(circle at 50% 0,transparent 13px,#000 14px) 0 0/30px 100%}
        .md-bottom-bow{position:absolute;left:50%;top:-.4rem;z-index:1;width:8rem;height:auto;transform:translateX(-50%);color:var(--md-accent)}
        .md-bottom-bow path{fill:color-mix(in srgb,var(--md-accent) 30%,var(--md-bgc))}
        /* الشريط العلوي (TAS-3166): بلون التمييز، أو شفاف فوق الغلاف ثم بلون الصفحة بعد تجاوزه */
        .md-hdr-accent{background:var(--md-accent);color:var(--md-bgc)}
        .md-hdr-accent .input{border-color:transparent}
        .md-hdr-accent .bg-brand-600{background:var(--md-bgc);color:var(--md-accent);border-color:var(--md-bgc)}
        .md-hdr-clear{background:transparent;color:#fff}
        .md-hdr-clear.md-hdr-ob:not(.md-hdr-on){color:var(--color-on-brand)}
        /* زر الدخول في السلة (TAS-3392): بطاقة بلون العلامة بدل زر شفاف */
        .md-login{border-radius:calc(var(--md-r) * .5 + 8px);border-color:color-mix(in srgb,var(--md-accent) 45%,transparent);background:color-mix(in srgb,var(--md-accent) 7%,transparent)}
        .md-login:hover{background:color-mix(in srgb,var(--md-accent) 13%,transparent)}
        .md-login-ic{background:var(--md-accent);color:var(--md-bgc)}
        .md-hdr-clear.md-hdr-on{color:inherit;box-shadow:0 1px 0 rgb(0 0 0/.08);backdrop-filter:blur(8px)}
        html:not(.dark) .md-hdr-clear.md-hdr-on{background:#fff;color:#1e293b}
        html.dark .md-hdr-clear.md-hdr-on{background:#0f172a;color:#f1f5f9}
        /* شرائح الصور والبطاقات الأفقية والمجلة (TAS-3166) */
        .md-rail{scrollbar-width:none}.md-rail::-webkit-scrollbar{display:none}
        {!! \App\Support\MenuDesign::css($d) !!}
    </style>
    @include('partials.input-clean')
</head>
<body class="md md-{{ $d['template'] }} min-h-screen bg-slate-100 {{ $app ? '' : ($table || $contact || $ordering ? 'pb-[calc(7rem+env(safe-area-inset-bottom))]' : 'pb-8') }} font-sans text-slate-800 dark:bg-slate-950 dark:text-slate-100" data-menu-design="{{ $d['template'] }}" data-items="{{ $style }}" data-cats="{{ $d['cats'] }}" data-cats-mode="{{ $d['cats_mode'] }}" @if ($app) style="padding-bottom: {{ $navPad }}" data-nav-pad @endif>
    @include('partials.brand-loader', ['est' => $est, 'logo' => $logo, 'name' => $brand, 'color' => 'var(--md-accent)'])
    @if ($tagPos === 'bar')
        {{-- العبارة شريطًا بلون العلامة أو بلون خفيف منها أو بإطار (TAS-3392) --}}
        <p @class(['md-tag', 'md-tag-'.$tg['style'], 'md-tag-inset' => $tg['shape'] === 'inset']) data-menu-tagline="bar">
            @if ($tg['icon'])<svg class="size-4 shrink-0" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M12 2.5l2.2 6.1 6.3.4-4.9 4 1.6 6.2L12 15.7l-5.2 3.5 1.6-6.2-4.9-4 6.3-.4z"/></svg>@endif
            <span>{{ $coverLine }}</span>
        </p>
    @endif
    @php
        // بطاقات الطرق تحت الاسم والشعار (TAS-3410): الرأس صف الشعار والاسم، ثم البطاقات، ثم شريط البحث والأقسام الثابت
        $wayCards = $wayList && $d['ways_pos'] === 'page' && in_array('ways', $d['order'], true);
        $hdrPart = $wayCards ? 'top' : 'all';
    @endphp
    @if ($hdrStyle === 'transparent')@include('restaurant.partials.menu-header', ['part' => $hdrPart])@endif
    @if ($showCover && $plainCover)
        {{-- الغلاف على خلفية الصفحة: زخرفة، والاسم بخطه الزخرفي، والعبارة بحروف متباعدة --}}
        <section @class(['md-cover-plain px-6 pb-4 pt-8', 'text-center' => ! $coverStart, 'text-start' => $coverStart]) data-menu-cover data-cover-style="plain" data-cover-align="{{ $cover['align'] }}">
            @if ($d['decor']['top'] !== 'none'){{ \App\Support\MenuArt::top($d['decor']['top'], 'md-decor-top mx-auto mb-1 h-12 w-auto sm:h-16') }}@endif
            @if ($coverLogo)<img src="{{ $logo }}" alt="{{ $coverName ? '' : $coverTitle }}" data-menu-logo data-logo-frame="{{ $cover['logo_frame'] }}" @class(['md-cover-logo mb-3 w-auto max-w-[min(75vw,28rem)]', 'mx-auto' => ! $coverStart, $logoBox]) style="--lh: {{ $logoH }}px; --lh-lg: {{ $logoHLg }}px">@endif
            @if ($coverName)<p class="md-t text-5xl font-bold leading-tight sm:text-6xl" data-cover-name>{{ $coverTitle }}</p>@endif
            @if ($tagPos === 'cover')<p data-menu-tagline="cover" @class(['mt-3 max-w-xl', 'mx-auto' => ! $coverStart, 'md-spaced' => $cover['spaced'], 'md-spaced-ar' => $cover['spaced'] && preg_match('/\p{Arabic}/u', $coverLine), 'text-sm opacity-80 sm:text-base' => ! $cover['spaced']])><span>{{ $coverLine }}</span></p>@endif
        </section>
    @elseif ($showCover)
        {{-- الغلاف: صورة أو فيديو قصير بتعتيم، والشعار في الوسط، والاسم والعبارة --}}
        <section class="md-cover relative isolate grid overflow-hidden px-6 py-8 {{ $coverStart ? 'place-items-center justify-items-start text-start' : 'place-items-center text-center' }} {{ $coverImg || $coverVid ? 'text-white' : 'bg-brand-600 text-on-brand' }}" style="min-height: {{ \App\Support\MenuDesign::COVER_HEIGHTS[$cover['height']][1] }}px" data-menu-cover data-cover-align="{{ $cover['align'] }}" data-cover-fit="{{ $cover['fit'] }}">
            @if ($coverVid)
                <video autoplay muted loop playsinline preload="metadata" @if ($coverImg) poster="{{ $coverImg }}" @endif aria-hidden="true" data-cover-video><source src="{{ $coverVid }}"></video>
            @elseif ($coverImg)
                <img src="{{ $coverImg }}" alt="" @class(['md-bg', 'md-bg-contain' => $cover['fit'] === 'contain']) fetchpriority="high" data-cover-image>
            @endif
            @if ($coverImg || $coverVid)<div class="absolute inset-0 -z-10 bg-black" style="opacity: {{ $cover['overlay'] / 100 }}"></div>@endif
            <div class="max-w-xl">
                @if ($d['decor']['top'] !== 'none'){{ \App\Support\MenuArt::top($d['decor']['top'], 'mx-auto mb-2 h-10 w-auto opacity-90') }}@endif
                @if ($coverLogo)<img src="{{ $logo }}" alt="{{ $coverName ? '' : $coverTitle }}" data-menu-logo data-logo-frame="{{ $cover['logo_frame'] }}" @class(['md-cover-logo mb-3 w-auto max-w-[min(75vw,28rem)]', 'mx-auto' => ! $coverStart, $logoBox]) style="--lh: {{ $logoH }}px; --lh-lg: {{ $logoHLg }}px">@endif
                @if ($coverName)<p class="md-t text-3xl font-bold leading-tight sm:text-4xl" data-cover-name>{{ $coverTitle }}</p>@endif
                @if ($tagPos === 'cover')<p data-menu-tagline="cover" @class(['mt-2', 'md-spaced' => $cover['spaced'], 'md-spaced-ar' => $cover['spaced'] && preg_match('/\p{Arabic}/u', $coverLine), 'text-sm opacity-90 sm:text-base' => ! $cover['spaced']])><span>{{ $coverLine }}</span></p>@endif
            </div>
        </section>
    @endif
    @if ($hdrStyle !== 'transparent')@include('restaurant.partials.menu-header', ['part' => $hdrPart])@endif
    @if ($wayCards)
        @include('restaurant.partials.menu-ways')
        @include('restaurant.partials.menu-header', ['part' => 'sub'])
    @endif

    <main @class(['mx-auto px-4 py-4', $wrap, 'lg:grid lg:grid-cols-[13rem_minmax(0,1fr)] lg:gap-8' => $side])>
        @if ($side)
            {{-- الأقسام في قائمة جانبية على الشاشات الواسعة، وشرائح أعلى القائمة على الجوال --}}
            <aside class="hidden lg:block">
                <nav class="sticky top-40 space-y-1" aria-label="{{ __('التصنيفات') }}" data-side-cats>
                    @foreach ($menu as $i => $c)
                        <a href="#c{{ $i }}" data-cat="{{ $i }}" class="md-h md-img flex items-center gap-2 truncate border border-transparent px-3 py-2 font-semibold hover:bg-slate-200/60 dark:hover:bg-slate-800/60">@if ($c['icon'] ?? null)<span class="size-4 shrink-0">{!! $c['icon'] !!}</span>@endif<span class="truncate">{{ $c['name'] }}</span></a>
                    @endforeach
                </nav>
            </aside>
        @endif
        <div class="min-w-0">
        @if ($preview)
            <p class="mb-4 rounded-2xl border border-dashed border-slate-400 p-3 text-center text-sm font-semibold dark:border-slate-600" data-menu-preview>{{ __('معاينة: هذا المنيو لم يُحفظ بعد، والطلب منه متوقف.') }}</p>
        @elseif ($closed)
            <p class="mb-4 rounded-2xl bg-white p-3 text-center text-sm dark:bg-slate-900" data-menu-closed>{{ __('الطلب من المنيو متاح :hours. يمكنك تصفح القائمة الآن.', ['hours' => $closed]) }}</p>
        @endif
        {{-- طلبات الزبون أعلى القائمة، تحت البحث والأقسام (TAS-3410) --}}
        <section id="mStatus" class="mb-4 hidden space-y-2" aria-live="polite"></section>
        <p id="mNone" class="mb-4 hidden rounded-2xl bg-white p-8 text-center text-slate-500 dark:bg-slate-900">{{ __('لا يوجد صنف بهذا الاسم.') }}</p>

        @foreach ($d['order'] as $block)
            @if ($block === 'ways')
                {{-- البطاقات خارج القائمة تحت الرأس (TAS-3410) --}}
            @elseif ($block === 'search')
        @if ($d['search'] === 'page')
            <div class="mb-5">
                <label class="sr-only" for="mQ">{{ __('ابحث في القائمة') }}</label>
                <input id="mQ" type="text" inputmode="search" class="input !rounded-full !py-2.5" @include('restaurant.partials.menu-search-hint', ['default' => __('ابحث في القائمة')]) autocomplete="off" enterkeyhint="search">
            </div>
        @endif
            @elseif ($block === 'contact')
        @if ($contactPos === 'page' && $links)
            @include('restaurant.partials.contact-links', ['class' => 'mb-6', 'brand' => $brandIcons])
        @endif
            @elseif ($block === 'features')
        @if ($d['features']['on'] && $d['features']['items'])
            {{-- شريط المزايا (TAS-2973) --}}
            @php
                $fst = $d['features']['style'];
                $fn = count($d['features']['items']);
                $fcols = $fst['per_row'] === 'auto' ? $fn : min($fn, (int) $fst['per_row']);
                $fsize = \App\Support\MenuDesign::FEATURE_ICON_SIZES[$fst['icon_size']][1];
                $fvars = collect(['--ft-bg' => $fst['bg'] === 'color' ? ($fst['bg_color'] ?? null) : null, '--ft-ic' => $fst['icon_color'], '--ft-tx' => $fst['text_color']])->filter()->map(fn ($v, $k) => "$k:$v")->implode(';');
            @endphp
            <section class="md-features mb-6 grid" style="grid-template-columns: repeat({{ $fcols }}, minmax(0, 1fr));{{ $fvars }}" data-bg="{{ $fst['bg'] }}" data-shape="{{ $fst['shape'] }}" @if ($fst['dividers']) data-div @endif @if ($fcols < $fn) data-rows @endif data-menu-features>
                @foreach ($d['features']['items'] as $ft)
                    <div @class(['flex flex-col items-center gap-1.5 px-2 py-1 text-center', 'md-ft-first' => $loop->index % $fcols === 0])>
                        @if ($ft['image'] && ($fimg = \App\Support\MenuDesign::mediaUrl($ft['image'])))
                            <img src="{{ $fimg }}" alt="" class="{{ $fsize }} object-contain" loading="lazy">
                        @else
                            {{ \App\Support\MenuArt::icon($ft['icon'], 'md-icon '.$fsize) }}
                        @endif
                        <span class="text-xs font-semibold leading-snug sm:text-sm">{{ ($en ? $ft['text_en'] : null) ?: $ft['text'] }}</span>
                    </div>
                @endforeach
            </section>
        @endif
            @elseif ($block === 'popular')
        @if ($popular)
            @include('restaurant.partials.menu-strip', ['id' => 'mTop', 'key' => 'popular', 'title' => ($en ? $d['popular']['title_en'] : null) ?: ($en ? null : $d['popular']['title']) ?: __('الأكثر طلبًا'), 'items' => $popular, 'look' => $d['block_style']['popular'], 'mark' => $d['badges']['popular'] ? __('الأكثر طلبًا') : null])
        @endif
            @elseif ($block === 'offers')
        @if ($offers ?? [])
            @include('restaurant.partials.menu-strip', ['id' => 'mOffers', 'key' => 'offers', 'title' => ($en ? $d['offers']['title_en'] : null) ?: ($en ? null : $d['offers']['title']) ?: __('العروض'), 'items' => $offers, 'look' => $d['block_style']['offers']])
        @endif
            @elseif ($block === 'builder')
        @if (($builder ?? collect())->isNotEmpty())
            {{-- اصنع علبتك (TAS-4283): رف المتجر نفسه بألوان المنيو، والعلبة تُضاف إلى سلة المنيو بملاحظة باسمها --}}
            @php
                $bd = $d['builder'];
                $bTitle = ($en ? $bd['title_en'] : null) ?: $bd['title'] ?: __('اصنع علبتك');
            @endphp
            <section class="md-builder mb-8 text-center" style="--color-brand-600:var(--md-accent);--color-brand-700:color-mix(in srgb,var(--md-accent) 78%,#000);--color-on-brand:var(--md-bgc,#fff)" data-menu-builder>
                @include('store.order-builder', [
                    'b' => ['id' => 'menu-'.$branch->id, 'tiles' => $builder, 'slots' => $bd['slots'], 'shape' => $bd['shape'], 'stage' => $bd['stage'], 'till' => $bd['till'], 'fill' => $bd['fill'], 'label' => $brand,
                        'text' => $bd['text'], 'text_en' => $bd['text_en'], 'title' => $bTitle],
                    'title' => $bTitle, 'T' => $bTitle, 'h' => 'h2', 'muted' => 'opacity-70', 'money' => $f, 'cur' => '⃁', 't' => fn (array $b, string $k) => \App\Services\StorePageBlocks::t($b, $k), 'preview' => $preview,
                ])
            </section>
        @endif
            @elseif ($block === 'slides')
        @if ($slideUrls = array_values(array_filter(array_map(fn ($x) => \App\Support\MenuDesign::mediaUrl($x['image']), $d['slides']['items']))))
            {{-- شرائح الصور (TAS-3166): تتبدل تلقائيًا، ويمررها الزبون بإصبعه --}}
            @php $shape = $d['slides']['shape']; @endphp
            <section class="mb-6" aria-label="{{ __('شرائح الصور') }}" data-slides="{{ $shape }}">
                <div class="md-rail -mx-4 flex snap-x snap-mandatory gap-3 overflow-x-auto px-4" data-slide-rail>
                    @foreach ($slideUrls as $u)
                        <img src="{{ $u }}" alt="" @if (! $loop->first) loading="lazy" @endif decoding="async" @class(['md-card shrink-0 snap-center object-cover', 'aspect-[16/7] w-full' => $shape === 'wide', 'aspect-[3/1] w-full' => $shape === 'banner', 'aspect-square w-3/5 sm:w-64' => $shape === 'square'])>
                    @endforeach
                </div>
                @if (count($slideUrls) > 1 && $shape !== 'square')
                    <div class="mt-2 flex justify-center gap-1.5" aria-hidden="true" data-slide-dots>@foreach ($slideUrls as $u)<span class="h-1.5 w-1.5 rounded-full bg-current opacity-30 transition-all"></span>@endforeach</div>
                @endif
                <script>
                    (() => {
                        const box = document.currentScript.parentElement, rail = box.querySelector('[data-slide-rail]'), dots = [...box.querySelectorAll('[data-slide-dots] span')];
                        const step = () => rail.children.length > 1 ? Math.abs(rail.children[1].offsetLeft - rail.children[0].offsetLeft) : rail.clientWidth, at = () => Math.round(Math.abs(rail.scrollLeft) / step());
                        const paint = () => dots.forEach((d, i) => { d.style.opacity = i === at() ? .9 : .3; d.style.width = i === at() ? '1rem' : ''; });
                        rail.addEventListener('scroll', paint, {passive: true}); rail.addEventListener('scrollend', paint); paint();
                        if (dots.length < 2 || matchMedia('(prefers-reduced-motion: reduce)').matches) return;
                        let hold = false; rail.addEventListener('pointerdown', () => { hold = true; });
                        setInterval(() => { if (hold || document.hidden) return; const n = (at() + 1) % dots.length, dir = getComputedStyle(rail).direction === 'rtl' ? -1 : 1; rail.scrollTo({left: dir * n * step(), behavior: 'smooth'}); }, 4500);
                    })();
                </script>
            </section>
        @endif
            @elseif ($block === 'cats')
        @if ($d['cats'] === 'grid' && count($menu) > 1)
            {{-- الأقسام شبكة بصور: تنقل إلى القسم --}}
            <section class="mb-6 grid grid-cols-3 gap-3 sm:grid-cols-4 lg:grid-cols-6" aria-label="{{ __('التصنيفات') }}" data-cat-grid>
                @foreach ($menu as $i => $c)
                    <a href="#c{{ $i }}" class="md-card block bg-white text-center dark:bg-slate-900">
                        @if ($c['img'] ?? null)<img src="{{ $c['img'] }}" alt="" loading="lazy" decoding="async" class="aspect-square w-full object-cover">@elseif ($c['icon'] ?? null)<div class="grid aspect-square place-items-center bg-slate-200 text-slate-700 dark:bg-slate-800 dark:text-slate-200"><span class="size-1/3">{!! $c['icon'] !!}</span></div>@else<div class="grid aspect-square place-items-center bg-slate-200 text-3xl font-bold text-slate-500 dark:bg-slate-800">{{ mb_substr($c['name'], 0, 1) }}</div>@endif
                        <span class="block truncate px-2 py-2 text-sm font-semibold">{{ $c['name'] }}</span>
                    </a>
                @endforeach
            </section>
        @endif

            @elseif ($block === 'note')
        @if ($noteText = ($en ? $d['note']['text_en'] : null) ?: ($en ? null : $d['note']['text']))
            <p class="md-h mb-6 whitespace-pre-line text-center text-base leading-relaxed sm:text-lg" data-menu-note>{{ $noteText }}</p>
        @endif
            @elseif ($block === 'menu')
        @forelse ($menu as $i => $c)
            <section id="c{{ $i }}" class="mb-8 scroll-mt-40" @if ($c['top'] ?? false) data-cat-top @endif>
                <h2 @class(['md-h mb-3 font-bold', 'text-lg' => $style !== 'text' && ! $creative, 'text-2xl' => $creative && $style !== 'text', 'text-center' => $creative, 'border-b-2 pb-2 text-center text-2xl md-accent' => $style === 'text'])>{{ $c['name'] }}</h2>
                @if ($sideImg)
                    {{-- صورة جانبية في البطاقة (TAS-3166) --}}
                    <div class="grid gap-3 sm:grid-cols-2">
                @elseif ($style === 'card')
                    {{-- البقالة (TAS-2970): شبكة أكثف لأصناف كثيرة --}}
                    <div class="grid {{ $retail && ! $badge && $art['frame'] === 'none' ? 'grid-cols-3 gap-2 sm:grid-cols-4 lg:grid-cols-5' : ($badge || $art['frame'] !== 'none' ? 'grid-cols-2 gap-x-4 gap-y-6 sm:grid-cols-3' : 'grid-cols-2 gap-3 sm:grid-cols-3') }}">
                @elseif ($style === 'large')
                    <div class="grid gap-4 sm:grid-cols-2">
                @elseif ($style === 'tile')
                    <div class="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-4">
                @elseif ($style === 'carousel')
                    <div class="md-rail -mx-4 flex snap-x gap-3 overflow-x-auto px-4 pb-2" data-rail>
                @elseif ($style === 'magazine')
                    <div class="space-y-5">
                @elseif ($style === 'text')
                    <div class="space-y-1">
                @else
                    <div class="md-card divide-y divide-slate-100 bg-white dark:divide-slate-800 dark:bg-slate-900">
                @endif
                    @foreach ($c['items'] as $p)
                        @php $bs = ($c['top'] ?? false) ? array_values(array_diff($badgesOf($p), ['popular'])) : $badgesOf($p); @endphp{{-- علامة «الأكثر طلبًا» لا تتكرر داخل قسمها --}}
                        @if ($cardish)
                            <button type="button" data-p="{{ $p['id'] }}" @disabled($locked($p)) @class(['md-card md-item flex text-start disabled:cursor-default', 'flex-col' => ! $sideImg, 'items-stretch' => $sideImg, 'w-44 shrink-0 snap-start sm:w-56' => $style === 'carousel' && ! $sideImg, 'bg-white dark:bg-slate-900' => ! $open, 'md-open' => $open, 'opacity-50' => $p['out']])>
                                @if ($imgs)
                                    <div @class(['md-media relative', 'w-28 shrink-0 sm:w-32' => $sideImg])>
                                        @if ($art['strokes'])<svg class="md-strokes" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M4 14l5-3M6 6l4 4M13 3v5"/></svg>@endif
                                        <div @class(['md-frame md-frame-'.$art['frame'], 'h-full' => $sideImg])>
                                            @php $ratio = $sideImg ? 'h-full min-h-28' : match ($style) { 'large' => 'aspect-[16/10]', 'tile' => 'aspect-square', default => 'aspect-[4/3]' }; @endphp
                                            @if ($p['img'])<img src="{{ $style === 'large' ? $p['img'] : $p['thumb'] }}" @if ($style !== 'large') srcset="{{ $p['thumb'] }} 400w, {{ $p['img'] }} 1200w" sizes="(min-width: 1024px) 16rem, 50vw" @endif alt="" loading="lazy" decoding="async" class="{{ $art['frame'] !== 'none' ? 'size-full' : $ratio.' w-full' }} object-cover">@else<div class="grid {{ $art['frame'] !== 'none' ? 'size-full' : ($sideImg ? 'h-full min-h-28' : ($style === 'tile' ? 'aspect-square' : ($style === 'large' ? 'h-24' : 'h-20'))).' w-full' }} place-items-center bg-slate-200 text-2xl font-bold text-slate-500 dark:bg-slate-800" data-no-image>{{ mb_substr($p['name'], 0, 1) }}</div>@endif
                                        </div>
                                        @if ($priceAt === 'img'){{ $priceEl($p, 'md-price-at md-price-at-'.$art['price_pos']) }}@endif
                                        @if ($cornerAdd){{ $plus($p, 'absolute bottom-2 end-2 z-[2]') }}@endif
                                    </div>
                                @endif
                                <div class="flex min-w-0 flex-1 flex-col {{ $style === 'large' ? 'p-4' : 'p-3' }} {{ $open ? '!px-1' : '' }}">
                                    <div class="flex items-start gap-2">
                                        <div class="min-w-0 flex-1">
                                            <div class="md-h {{ $style === 'large' ? 'text-lg' : 'text-sm sm:text-base' }} font-semibold leading-snug {{ $art['frame'] !== 'none' ? 'sm:text-lg' : '' }}">{{ $p['name'] }}</div>
                                            @if ($art['name2'] && ! empty($p['name2']))<div class="md-name2 mt-0.5 truncate text-xs" lang="{{ $en ? 'ar' : 'en' }}">{{ $p['name2'] }}</div>@endif
                                            @if ($priceAt === 'under')<div class="mt-1">{{ $priceEl($p) }}</div>@endif
                                        </div>
                                        @if ($art['icons'] && ! empty($p['icon'])){{ \App\Support\MenuArt::icon($p['icon'], 'md-icon size-6 shrink-0 sm:size-7') }}@endif
                                        @if ($priceAt === 'name'){{ $priceEl($p, 'shrink-0') }}@endif
                                    </div>
                                    @if (! empty($p['size']) || ! empty($p['video']))<div class="mt-0.5 flex items-center gap-1.5 text-xs text-slate-500">@if (! empty($p['size']))<span>{{ $p['size'] }}</span>@endif @if (! empty($p['video']))<span aria-label="{{ __('فيديو') }}">▶</span>@endif</div>@endif
                                    @if ($bs)<div class="mt-1 flex flex-wrap gap-1">@foreach ($bs as $t)<span @class(['md-chip px-2 py-0.5 text-[11px] font-bold leading-4', 'bg-brand-600 text-on-brand' => in_array($t, $solid, true), 'border border-slate-300 text-slate-600 dark:border-slate-600 dark:text-slate-300' => ! in_array($t, $solid, true)])>{{ $badgeLabel($t) }}</span>@endforeach</div>@endif
                                    @if ($show['desc'] && $p['desc'])<p class="mt-1 {{ $style === 'large' ? 'line-clamp-3' : 'line-clamp-2' }} text-xs text-slate-500 sm:text-sm">{{ $p['desc'] }}</p>@endif
                                    @php $rowAdd = $showAdd($p) && ($addPos === 'row' || ($addPos === 'corner' && ! $cornerAdd)); @endphp
                                    @if ($priceAt === 'row' || $hasFacts($p) || $p['out'] || $rowAdd)
                                    <div class="mt-auto flex flex-wrap items-center gap-x-2 gap-y-1 pt-2 text-sm">
                                        @if ($priceAt === 'row'){{ $priceEl($p, $style === 'large' && $art['price_size'] === 'md' ? 'text-base' : '') }}@endif
                                        {{ $facts($p) }}
                                        @if ($p['out'])<span class="badge">{{ $outLabel($p) }}</span>@endif
                                        @if ($rowAdd){{ $plus($p, 'ms-auto') }}@endif
                                    </div>
                                    @endif
                                    @if ($addPos === 'below'){{ $wideAdd($p) }}@endif
                                </div>
                            </button>
                        @elseif ($style === 'magazine')
                            {{-- المجلة (TAS-3166): صورة كبيرة بجانب الاسم والوصف، يمينًا ويسارًا بالتناوب --}}
                            <button type="button" data-p="{{ $p['id'] }}" @disabled($locked($p)) @class(['md-card md-item grid w-full items-center overflow-hidden bg-white text-start disabled:cursor-default sm:grid-cols-2 dark:bg-slate-900', 'opacity-50' => $p['out']])>
                                @if ($imgs)
                                    <div @class(['relative', 'sm:order-last' => $loop->odd === false])>
                                        @if ($p['img'])<img src="{{ $p['img'] }}" alt="" loading="lazy" decoding="async" class="aspect-[4/3] w-full object-cover">@else<div class="grid aspect-[4/3] w-full place-items-center bg-slate-200 text-4xl font-bold text-slate-500 dark:bg-slate-800" data-no-image>{{ mb_substr($p['name'], 0, 1) }}</div>@endif
                                        @if ($cornerAdd){{ $plus($p, 'absolute bottom-3 end-3') }}@endif
                                    </div>
                                @endif
                                <div class="flex flex-col gap-1.5 p-5">
                                    <div class="md-h text-xl font-bold leading-snug sm:text-2xl">{{ $p['name'] }}</div>
                                    @if ($art['name2'] && ! empty($p['name2']))<div class="md-name2 text-xs" lang="{{ $en ? 'ar' : 'en' }}">{{ $p['name2'] }}</div>@endif
                                    @if ($bs)<div class="flex flex-wrap gap-1">@foreach ($bs as $t)<span @class(['md-chip px-2 py-0.5 text-[11px] font-bold leading-4', 'bg-brand-600 text-on-brand' => in_array($t, $solid, true), 'border border-slate-300 text-slate-600 dark:border-slate-600 dark:text-slate-300' => ! in_array($t, $solid, true)])>{{ $badgeLabel($t) }}</span>@endforeach</div>@endif
                                    @if ($show['desc'] && $p['desc'])<p class="line-clamp-4 text-sm leading-relaxed text-slate-500">{{ $p['desc'] }}</p>@endif
                                    <div class="mt-1 flex flex-wrap items-center gap-x-2 gap-y-1">
                                        <b class="md-accent text-lg tabular-nums">{{ $from($p) }}{{ $f($p['price']) }} ⃁@if ($p['q']['weighed'])<span class="text-xs font-normal text-slate-500">/{{ __('كغ') }}</span>@endif</b>
                                        {{ $facts($p) }}
                                        @if ($p['out'])<span class="badge">{{ $outLabel($p) }}</span>@endif
                                        @if ($addPos === 'row' || ($addPos === 'corner' && ! $cornerAdd)){{ $plus($p, 'ms-auto') }}@endif
                                    </div>
                                    @if ($addPos === 'below'){{ $wideAdd($p) }}@endif
                                </div>
                            </button>
                        @elseif ($style === 'text')
                            <button type="button" data-p="{{ $p['id'] }}" @disabled($locked($p)) class="block w-full py-3 text-start disabled:cursor-default {{ $p['out'] ? 'opacity-50' : '' }}">
                                <span class="flex items-baseline gap-2">
                                    <span class="md-h text-lg font-semibold">{{ $p['name'] }}</span>
                                    @foreach ($bs as $t)<span class="md-accent text-[11px] font-bold uppercase tracking-wide">{{ $badgeLabel($t) }}</span>@endforeach
                                    <span class="md-leader" aria-hidden="true"></span>
                                    <b class="md-accent shrink-0 text-lg tabular-nums">{{ $from($p) }}{{ $f($p['price']) }}</b>
                                </span>
                                @if ($art['name2'] && ! empty($p['name2']))<span class="md-name2 block text-xs" lang="{{ $en ? 'ar' : 'en' }}">{{ $p['name2'] }}</span>@endif
                                @if ($show['desc'] && $p['desc'])<span class="mt-0.5 block text-sm italic text-slate-500">{{ $p['desc'] }}</span>@endif
                                @if ($hasFacts($p) || $p['out'])<span class="mt-0.5 flex flex-wrap items-center gap-x-2 text-xs text-slate-500">{{ $facts($p) }} @if ($p['out'])<span>· {{ $outLabel($p) }}</span>@endif</span>@endif
                            </button>
                        @else
                            {{-- صف بصورة صغيرة، والقائمة المدمجة (TAS-3166) أقرب وأصغر --}}
                            @php $tight = $style === 'compact'; @endphp
                            <button type="button" data-p="{{ $p['id'] }}" @disabled($locked($p)) class="flex w-full {{ $tight ? 'items-center gap-2.5 px-3 py-2' : 'items-start gap-3 p-3' }} text-start enabled:hover:bg-slate-50 disabled:cursor-default dark:enabled:hover:bg-slate-800/60 {{ $p['out'] ? 'opacity-50' : '' }}">
                                @if ($art['icons'] && ! empty($p['icon'])){{ \App\Support\MenuArt::icon($p['icon'], 'md-icon mt-0.5 size-6 shrink-0') }}@endif
                                @if ($tight && $imgs)@if ($p['img'])<img src="{{ $p['thumb'] }}" alt="" loading="lazy" decoding="async" class="md-img size-11 shrink-0 object-cover">@else<span class="md-img grid size-11 shrink-0 place-items-center bg-slate-200 text-sm font-bold text-slate-500 dark:bg-slate-800">{{ mb_substr($p['name'], 0, 1) }}</span>@endif @endif
                                <div class="min-w-0 flex-1">
                                    @if (! $tight && $art['price_pos'] === 'name')<div class="flex items-baseline gap-2"><div class="min-w-0 flex-1 font-semibold">{{ $p['name'] }}</div>{{ $plainPrice($p, 'shrink-0') }}</div>@else<div class="{{ $tight ? 'truncate text-sm' : '' }} font-semibold">{{ $p['name'] }}</div>@endif
                                    @if (! $tight && $art['name2'] && ! empty($p['name2']))<div class="md-name2 truncate text-xs" lang="{{ $en ? 'ar' : 'en' }}">{{ $p['name2'] }}</div>@endif
                                    @if ($bs && ! $tight)<div class="mt-1 flex flex-wrap gap-1">@foreach ($bs as $t)<span @class(['md-chip px-2 py-0.5 text-[11px] font-bold leading-4', 'bg-brand-600 text-on-brand' => in_array($t, $solid, true), 'border border-slate-300 text-slate-600 dark:border-slate-600 dark:text-slate-300' => ! in_array($t, $solid, true)])>{{ $badgeLabel($t) }}</span>@endforeach</div>@endif
                                    @if ($show['desc'] && $p['desc'])<p class="{{ $tight ? 'line-clamp-1 text-xs' : 'mt-0.5 line-clamp-2 text-sm' }} text-slate-500">{{ $p['desc'] }}</p>@endif
                                    @if (! $tight)
                                    <div class="mt-1.5 flex flex-wrap items-center gap-x-2 gap-y-1 text-sm">
                                        @if ($art['price_pos'] !== 'name'){{ $plainPrice($p) }}@endif
                                        @if (! empty($p['size']))<span class="text-xs text-slate-500">{{ $p['size'] }}</span>@endif
                                        @if (! empty($p['video']))<span class="text-xs text-slate-500" aria-label="{{ __('فيديو') }}">▶</span>@endif
                                        {{ $facts($p) }}
                                        @if ($p['out'])<span class="badge">{{ $outLabel($p) }}</span>@elseif (! empty($p['opts']))<span class="text-xs text-slate-500">{{ __(':n خيارات', ['n' => count($p['opts'])]) }}</span>@elseif ($p['mods'])<span class="text-xs text-slate-500">{{ __('بخيارات') }}</span>@endif
                                    </div>
                                    @endif
                                </div>
                                @if ($tight){{ $plainPrice($p, 'shrink-0'.($art['price_size'] === 'md' ? ' text-sm' : '')) }}@if ($p['out'])<span class="badge shrink-0">{{ $outLabel($p) }}</span>@endif @endif
                                @if (! $tight && $imgs && $p['img'])<img src="{{ $p['thumb'] }}" alt="" loading="lazy" decoding="async" class="md-img {{ $cardImg === 'large' ? 'size-28' : 'size-20' }} shrink-0 object-cover">@endif
                                {{ $plus($p, 'self-center') }}
                            </button>
                        @endif
                    @endforeach
                </div>
            </section>
        @empty
            <div class="md-card bg-white p-10 text-center text-slate-500 dark:bg-slate-900">{{ __('القائمة غير متاحة الآن.') }}</div>
        @endforelse
            @endif
        @endforeach
        @if ($contactPos === 'footer' && $links)
            @include('restaurant.partials.contact-links', ['class' => 'mb-4 mt-2', 'brand' => $brandIcons])
        @endif
        @if ($nutriNote)
            {{-- المعلومات الغذائية (TAS-3958): عبارات هيئة الغذاء والدواء وشرح الملصقات الظاهرة في القائمة --}}
            @php $all = collect($menu)->flatMap(fn ($c) => $c['items']); @endphp
            <section class="md-card mb-4 bg-white p-4 text-xs leading-relaxed text-slate-600 dark:bg-slate-900 dark:text-slate-300" data-nutri-note>
                <h2 class="mb-2 text-sm font-bold text-slate-900 dark:text-white">{{ __('معلومات غذائية') }}</h2>
                <ul class="space-y-1.5">
                    <li>{{ __('يحتاج البالغون في المتوسط إلى 2000 سعرة حرارية في اليوم، ويحتاج الأطفال من 4 إلى 13 عامًا إلى 1200–1500 سعرة، وتختلف الاحتياجات من شخص لآخر.') }}</li>
                    @if ($all->contains(fn ($p) => ! empty($p['caf'])))<li>{{ __('الكافيين مكتوب بالملغ لكل كوب، ولا يُنصح البالغون بتجاوز 400 ملغ في اليوم.') }}</li>@endif
                    @if ($all->contains(fn ($p) => ! empty($p['salt'])))<li class="flex items-start gap-1.5"><span class="mt-0.5 inline-flex shrink-0 items-center gap-0.5 whitespace-nowrap rounded-full border border-slate-400 px-1.5 font-bold dark:border-slate-500">{!! $saltIco !!}{{ __('ملح مرتفع') }}</span><span>{{ __('تعني أن الصنف يحتوي على أكثر من 5 غ ملح (2000 ملغ صوديوم)، وهو الحد اليومي الموصى به.') }}</span></li>@endif
                    @if ($show['cal'] && $all->contains(fn ($p) => $p['cal']))<li>{{ __('مدة حرق السعرات في نافذة الصنف تقديرية لشخص بالغ وزنه 70 كغ، مشيًا بسرعة 5 كم/س أو جريًا بسرعة 8 كم/س.') }}</li>@endif
                    <li>{{ __('قد تحتوي الأصناف على مسببات الحساسية أو آثار منها، فاسأل فريقنا قبل الطلب.') }}</li>
                </ul>
            </section>
        @endif
        @if ($d['show']['price_note'])<p class="text-center text-xs text-slate-500" data-price-note>{{ \App\Support\MenuDesign::priceNote($d, $est, $en) }}</p>@endif
        @if (! empty($contact['address']))<p class="mt-1 text-center text-xs text-slate-500">@if ($switch){{ $branch->name }} — @endif{{ $contact['address'] }}</p>@endif
        <x-made-with-lfeen :est="$est" menu type="restaurant" class="mt-2 text-slate-500" />
        </div>
    </main>
    @if ($d['decor']['bottom'] !== 'none')
        {{-- الزخرفة السفلية (TAS-2973) --}}
        <div class="md-bottom md-bottom-{{ $d['decor']['bottom'] }}" aria-hidden="true" data-decor-bottom="{{ $d['decor']['bottom'] }}">
            @if ($d['decor']['bottom'] === 'gingham_bow'){{ \App\Support\MenuArt::top('bow', 'md-bottom-bow') }}@endif
        </div>
    @endif

    {{-- الشريط السفلي: استدعاء النادل وطلب الحساب والسلة (الطاولة)، أو الاتصال والموقع والطلب أونلاين (قائمة الفرع)، أو تبويبات نمط التطبيقات --}}
    @if ($app)
        @include('restaurant.partials.menu-app-tabs')
    @elseif (! $table && $ordering)
        {{-- زر السلة العائم (طلب حسن 09/12): لا شريط والسلة فارغة، والاتصال والموقع في أيقونات التواصل --}}
        <div class="pointer-events-none fixed inset-x-0 bottom-0 z-30" style="padding-bottom: calc(env(safe-area-inset-bottom) + .75rem)" data-cart-dock>
            <div class="mx-auto {{ $wrap }} px-4">
                <button type="button" id="mCartBtn" class="md-cart-fab pointer-events-auto hidden w-full items-center gap-3 rounded-2xl bg-brand-600 px-4 py-3.5 text-on-brand shadow-2xl transition" onclick="M.cart()">
                    <span id="mCount" class="grid size-8 shrink-0 place-items-center rounded-full bg-white/20 text-sm font-bold tabular-nums">0</span>
                    <span class="flex-1 text-start font-bold">{{ __('عرض السلة') }}</span>
                    <b id="mSum" class="tabular-nums"></b>
                </button>
            </div>
        </div>
    @elseif (! $table)
        @if ($contact)
            <div class="fixed inset-x-0 bottom-0 z-30 border-t border-slate-200 bg-white dark:border-slate-800 dark:bg-slate-900" style="padding-bottom: env(safe-area-inset-bottom)">
                <div class="mx-auto flex {{ $wrap }} items-center gap-2 px-4 py-3">
                    @if (! empty($contact['phone']))<a href="tel:{{ preg_replace('/[^0-9+]/', '', $contact['phone']) }}" class="btn btn-ghost flex-1 !px-2 text-sm">{{ __('اتصل بنا') }}</a>@endif
                    @include('partials.branch-location', ['url' => $contact['map'] ?? null, 'title' => $brand.' — '.$branch->name, 'class' => 'btn btn-ghost flex-1 !px-2 text-sm'])
                    @if (! empty($contact['store']))<a href="{{ $contact['store'] }}" class="btn btn-primary flex-[1.4] !px-3 text-sm">{{ __('اطلب أونلاين') }}</a>@endif
                </div>
            </div>
        @endif
    @else
    <div class="fixed inset-x-0 bottom-0 z-30 border-t border-slate-200 bg-white dark:border-slate-800 dark:bg-slate-900" style="padding-bottom: env(safe-area-inset-bottom)">
        <div class="mx-auto flex {{ $wrap }} items-center gap-2 px-4 py-3">
            <button type="button" class="btn btn-ghost flex-1 whitespace-nowrap !px-2 text-sm" data-call="waiter">{{ __('استدعاء النادل') }}</button>
            <button type="button" class="btn btn-ghost flex-1 whitespace-nowrap !px-2 text-sm" data-call="bill">{{ __('اطلب الحساب') }}</button>
            @if ($ordering)
                <button type="button" id="mCartBtn" class="btn btn-primary hidden flex-[1.4] justify-between !px-3" onclick="M.cart()">
                    <span>{{ __('السلة') }} <span id="mCount" class="tabular-nums">0</span></span><b id="mSum" class="tabular-nums"></b>
                </button>
            @endif
        </div>
    </div>
    @endif

    {{-- الصنف: الإضافات والكمية والملاحظة --}}
    <dialog id="mItem" class="m-auto w-full max-w-md overflow-hidden sm:has-[#mNav:not(:empty)]:max-w-xl rounded-2xl bg-white p-0 shadow-xl backdrop:bg-black/50 max-sm:mb-0 max-sm:max-w-none max-sm:rounded-b-none dark:bg-slate-900 dark:text-slate-100" aria-labelledby="mItemName">
        {{-- نافذة الصنف (TAS-3642): الصورة بعرض النافذة ثم الاسم والوصف وسطر المعلومات والمجموعات، كلها تتمرر معًا، والشريط السفلي ثابت.
             الإغلاق والمشاركة دائرتان فوقها لا تتحركان مع التمرير (BUG-3296، TAS-3404) --}}
        <form method="dialog" id="mItemForm" class="relative flex max-h-[calc(100dvh-2em-6px)] flex-col">
            {{-- المشاركة في البداية والإغلاق في النهاية، وعند التمرير يثبت اسم الصنف بينهما على شريط (طلب حسن، TAS-3645) --}}
            <div id="mItemBar" class="group pointer-events-none absolute inset-x-0 top-0 z-30 flex items-center justify-between gap-3 p-3 transition-colors data-[stuck]:bg-white/95 data-[stuck]:shadow-sm data-[stuck]:backdrop-blur-sm dark:data-[stuck]:bg-slate-900/95">
                <button type="button" id="mShare" class="pointer-events-auto relative grid size-11 place-items-center rounded-full bg-white/95 text-slate-900 shadow-md ring-1 ring-black/10 backdrop-blur-sm before:absolute before:-inset-2 before:content-[''] hover:bg-white dark:bg-slate-800/95 dark:text-white dark:ring-white/15" aria-label="{{ __('مشاركة الصنف') }}" data-share><svg class="size-5" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><path d="M12 15V3m0 0L7.5 7.5M12 3l4.5 4.5"/><path d="M8 10H6a2 2 0 0 0-2 2v7a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2v-7a2 2 0 0 0-2-2h-2"/></svg></button>
                <b id="mItemBarName" aria-hidden="true" class="min-w-0 flex-1 truncate text-center text-base font-bold opacity-0 transition-opacity group-data-[stuck]:opacity-100"></b>
                <span id="mShareOk" role="status" class="absolute inset-x-16 top-full mx-auto hidden w-fit max-w-[calc(100%-8rem)] truncate rounded-full bg-slate-900 px-3 py-1.5 text-xs font-bold text-white shadow-md dark:bg-white dark:text-slate-900"></span>
                <button type="button" id="mItemX" class="pointer-events-auto relative grid size-11 place-items-center rounded-full bg-white/95 text-slate-900 shadow-md ring-1 ring-black/10 backdrop-blur-sm before:absolute before:-inset-2 before:content-[''] hover:bg-white dark:bg-slate-800/95 dark:text-white dark:ring-white/15" onclick="event.stopPropagation(); this.closest('dialog').close()" aria-label="{{ __('إغلاق') }}" data-gal-close><svg class="size-5" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" viewBox="0 0 24 24" aria-hidden="true"><path d="M6 6l12 12M18 6L6 18"/></svg></button>
            </div>
            <div id="mItemBody" class="min-h-0 flex-1 overflow-y-auto overscroll-contain">
            {{-- معرض الصنف (TAS-3125): الفيديو (TAS-2970) ثم الصور شرائح تُسحب بنقاط تحتها وأسهم على الشاشة الكبيرة، والصورة بعرض النافذة (TAS-3642)، والضغط عليها يكبّرها --}}
            <div id="mGal" class="relative hidden bg-slate-100 dark:bg-slate-800">
                <div id="mSlides" class="flex snap-x snap-mandatory items-center overflow-x-auto overscroll-x-contain [scrollbar-width:none] [&::-webkit-scrollbar]:hidden"></div>
                <button type="button" data-gs="-1" class="absolute start-2 top-1/2 grid size-9 -translate-y-1/2 place-items-center rounded-full bg-white/90 text-slate-900 shadow max-sm:hidden" aria-label="{{ __('السابقة') }}"><svg class="size-4 rtl:rotate-180" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24" aria-hidden="true"><path d="M15 18l-6-6 6-6"/></svg></button>
                <button type="button" data-gs="1" class="absolute end-2 top-1/2 grid size-9 -translate-y-1/2 place-items-center rounded-full bg-white/90 text-slate-900 shadow max-sm:hidden" aria-label="{{ __('التالية') }}"><svg class="size-4 rtl:rotate-180" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24" aria-hidden="true"><path d="M9 18l6-6-6-6"/></svg></button>
                <div id="mDots" class="pointer-events-none absolute inset-x-0 bottom-2 flex justify-center gap-1.5"></div>
            </div>
            <div id="mItemHead" class="px-5 pt-4 pb-3">
                <h3 id="mItemName" class="text-xl font-bold leading-snug"></h3><div id="mItemTags" class="mt-1.5 flex flex-wrap gap-1 empty:hidden"></div><p id="mItemDesc" class="mt-1 text-[15px] leading-relaxed text-slate-600 empty:hidden dark:text-slate-300"></p>
                {{-- طريقة التحضير (TAS-4284): قصة متحركة بالتسخين أو الخَبز --}}
                <button type="button" id="mPrepBtn" class="mt-3 inline-flex items-center gap-2 rounded-full border px-4 py-2 text-sm font-bold md-accent" style="border-color:color-mix(in srgb,var(--md-accent) 40%,transparent)" hidden><svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="m10 8.5 5 3.5-5 3.5z" fill="currentColor"/></svg><span></span></button><p id="mItemNa" class="mt-1.5 hidden text-sm font-semibold" data-item-na></p>
                {{-- سطر المعلومات (TAS-3642): السعرات، و«تنبيهات» لمسببات الحساسية، و«الحقائق الغذائية» بجدول منسق، وكل زر يفتح لوحته تحته ويغلق الأخرى --}}
                <div id="mFacts" class="mt-3 border-t border-slate-200 pt-3 empty:hidden dark:border-slate-800" data-facts></div>
            </div>
            <div id="mItemMain" class="space-y-4 px-5 pt-1 pb-4">
                <div id="mInfo" class="space-y-3 text-sm empty:hidden"></div>
                {{-- أقسام الصنف (TAS-3404): الحجم ثم مجموعات الإضافات، وشريط جانبي بها حين تكون قسمين فأكثر: ✓ للمكتمل و«إجباري» لما ينقصه،
                     والضغط ينقل إلى القسم والتمرير يحدّث النشط. وتحت 360px يصير الشريط أفقيًا ثابتًا أعلى المحتوى --}}
                <div class="has-[#mNav:not(:empty)]:grid has-[#mNav:not(:empty)]:grid-cols-[6.75rem_minmax(0,1fr)] has-[#mNav:not(:empty)]:gap-4 max-[360px]:!block">
                    <nav id="mNav" data-sec-nav class="sticky top-16 z-10 flex flex-col gap-1 self-start empty:hidden max-[360px]:-mx-5 max-[360px]:mb-3 max-[360px]:flex-row max-[360px]:overflow-x-auto max-[360px]:border-b max-[360px]:border-slate-200 max-[360px]:bg-white max-[360px]:px-5 max-[360px]:pb-2 dark:max-[360px]:border-slate-800 dark:max-[360px]:bg-slate-900" aria-label="{{ __('أقسام الصنف') }}"></nav>
                    <div class="min-w-0 space-y-4">
                        <div id="mResetBar" class="flex justify-end empty:hidden"></div>
                        <div id="mOpts" class="empty:hidden"></div>
                        <div id="mMods" class="[&>*+*]:mt-4 [&>*+*]:border-t [&>*+*]:border-slate-200 [&>*+*]:pt-4 dark:[&>*+*]:border-slate-800"></div>
                    </div>
                </div>
                <div id="mRel" class="empty:hidden"></div>
                {{-- ملاحظة الصنف (TAS-3428): صف واحد «إضافة ملاحظة» يفتح الحقل عند الضغط، ويعرض الملاحظة بعد كتابتها. لا يظهر لصنف أوقف التاجر ملاحظته --}}
                <div id="mNoteRow" @class(['hidden' => ! $ordering]) data-note-row>
                    <button type="button" id="mNoteBtn" class="flex min-h-12 w-full items-center gap-3 rounded-xl border border-slate-200 px-3.5 py-2.5 text-start text-sm dark:border-slate-700" aria-expanded="false" aria-controls="mNoteBox">
                        <svg class="size-5 shrink-0 text-slate-500" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><path d="M12 20h9"/><path d="M16.4 3.6a2.1 2.1 0 1 1 3 3L7 19l-4 1 1-4Z"/></svg>
                        <span class="min-w-0 flex-1"><b class="block" id="mNoteLbl">{{ __('إضافة ملاحظة') }}</b><span id="mNoteVal" class="hidden truncate text-xs text-slate-500" dir="auto"></span></span>
                        <svg class="size-4 shrink-0 text-slate-400 transition-transform rtl:rotate-180 [[aria-expanded=true]>&]:rotate-90" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><path d="m9 18 6-6-6-6"/></svg>
                    </button>
                    <div id="mNoteBox" class="mt-2 hidden">
                        <textarea id="mNote" class="input min-h-20" rows="2" maxlength="120" placeholder="{{ \App\Support\NoteHints::forBranch($branch)['menu'] }}" aria-label="{{ __('ملاحظة على الصنف') }}"></textarea>
                        <div class="mt-2 flex items-center justify-between gap-2"><span class="text-xs text-slate-500 tabular-nums" id="mNoteLeft" dir="ltr"></span><span class="flex gap-2"><button type="button" id="mNoteClear" class="btn btn-ghost">{{ __('حذف') }}</button><button type="button" id="mNoteDone" class="btn btn-primary">{{ __('تم') }}</button></span></div>
                    </div>
                </div>
                <p id="mItemErr" class="hidden text-sm font-semibold text-rose-600" role="alert"></p>
            </div>
            </div>
            {{-- «نبّهني عند الإتاحة» (TAS-3409): بجوال العميل الداخل، أو برقم يكتبه الزائر --}}
            <div id="mNa" class="hidden shrink-0 space-y-2 border-t border-slate-200 px-5 pt-3 pb-[max(0.75rem,env(safe-area-inset-bottom))] dark:border-slate-800" data-notify>
                <input id="mNaPhone" type="tel" inputmode="tel" dir="ltr" autocomplete="tel" maxlength="20" class="input hidden" placeholder="05xxxxxxxx" aria-label="{{ __('رقم جوالك للتنبيه') }}">
                <button type="button" id="mNaBtn" class="btn btn-primary w-full gap-2"><svg class="size-5" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><path d="M6 8a6 6 0 1 1 12 0c0 7 3 9 3 9H3s3-2 3-9M10.3 21a1.94 1.94 0 0 0 3.4 0"/></svg><span>{{ __('نبّهني عند الإتاحة') }}</span></button>
            </div>
            <div id="mBuy" class="flex shrink-0 items-center gap-2 border-t border-slate-200 px-4 pt-3 min-[380px]:gap-3 min-[380px]:px-5 pb-[max(0.75rem,env(safe-area-inset-bottom))] dark:border-slate-800">
                <div @class(['flex h-14 shrink-0 items-center rounded-2xl bg-slate-100 dark:bg-slate-800', '!hidden' => ! $ordering])>
                    <button type="button" class="h-full w-10 text-xl" data-q="-1" aria-label="{{ __('إنقاص') }}">−</button>
                    <span id="mQty" class="min-w-7 px-0.5 text-center text-lg font-bold tabular-nums">1</span>
                    <button type="button" class="h-full w-10 text-xl" data-q="1" aria-label="{{ __('زيادة') }}">+</button>
                </div>
                {{-- زر الإضافة بارتفاع 56px وخط أكبر ليكون واضحًا ومريحًا للمس (TAS-3434) --}}
                @if ($ordering)<button class="btn btn-primary h-14 min-w-0 flex-1 justify-between whitespace-nowrap rounded-2xl !px-4 text-[15px] font-bold shadow-md min-[380px]:!px-5 min-[380px]:text-base max-[339px]:!px-3 max-[339px]:text-sm"><span>{{ __('أضف إلى السلة') }}</span><b id="mItemSum" class="tabular-nums"></b></button>@else<span id="mViewHint" class="flex-1 text-sm text-slate-500"></span><b class="text-lg tabular-nums" id="mItemSum"></b>@endif
            </div>
        </form>
    </dialog>
    {{-- تكبير صور الصنف بملء الشاشة (TAS-3125): السحب بين الصور، والضغط مرتين يكبّر عند موضعه ويعيده --}}
    {{-- بطاقة الولاء عند دخول العميل (TAS-3409): نقاطه وزرّا Apple Wallet وGoogle Wallet، ولا تُعرض ثانية بعد إضافتها أو إغلاقها --}}
    @if ($acct)
        <dialog id="mOffer" class="m-auto w-full max-w-sm overflow-hidden rounded-2xl bg-white p-0 shadow-xl backdrop:bg-black/50 max-sm:mb-0 max-sm:max-w-none max-sm:rounded-b-none dark:bg-slate-900 dark:text-slate-100" aria-labelledby="mOfferT" data-card-offer>
            <div class="space-y-4 p-5 pb-[max(1.25rem,env(safe-area-inset-bottom))]">
                <div class="relative overflow-hidden rounded-2xl bg-slate-900 p-4 text-white shadow-lg dark:bg-white dark:text-slate-900">
                    <div class="flex items-center justify-between gap-3"><b class="truncate">{{ $brand }}</b><span class="text-xs opacity-70">{{ __('بطاقة الولاء') }}</span></div>
                    <div class="mt-6 flex items-end justify-between gap-3"><span class="min-w-0"><span class="block text-xs opacity-70">{{ __('نقاطك') }}</span><b id="mOfferPts" class="text-3xl tabular-nums" dir="ltr">0</b></span><span id="mOfferWorth" class="text-sm opacity-80"></span></div>
                    <span id="mOfferName" class="mt-2 block truncate text-sm opacity-80"></span>
                </div>
                <div><h3 id="mOfferT" class="text-lg font-bold">{{ __('أضف بطاقتك إلى محفظة جوالك') }}</h3><p class="mt-1 text-sm text-slate-500">{{ __('تتابع نقاطك وتصلك العروض وتنبيهات طلباتك على شاشة القفل، وتُظهرها عند الدفع.') }}</p></div>
                <div class="grid gap-2">
                    <a id="mOfferApple" href="#" class="hidden items-center justify-center gap-2 rounded-xl bg-black px-3 py-3 text-sm font-semibold text-white ring-1 ring-white/20" data-offer-wallet="apple"><svg class="size-5 shrink-0" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M16.37 12.6c-.02-2.2 1.8-3.26 1.88-3.31-1.03-1.5-2.62-1.7-3.18-1.73-1.35-.14-2.64.8-3.33.8-.69 0-1.74-.78-2.87-.76-1.47.02-2.83.86-3.6 2.18-1.53 2.66-.39 6.6 1.1 8.75.73 1.05 1.6 2.24 2.73 2.2 1.1-.05 1.51-.71 2.84-.71 1.32 0 1.7.71 2.86.69 1.18-.02 1.93-1.07 2.65-2.13.84-1.22 1.18-2.4 1.2-2.46-.03-.01-2.3-.88-2.33-3.5zM14.2 6.13c.6-.73 1.01-1.75.9-2.76-.87.04-1.92.58-2.54 1.31-.56.64-1.05 1.68-.92 2.67.97.08 1.96-.49 2.56-1.22z"/></svg><span>{{ __('أضف إلى Apple Wallet') }}</span></a>
                    <a id="mOfferGoogle" href="#" class="hidden items-center justify-center gap-2 rounded-xl bg-black px-3 py-3 text-sm font-semibold text-white ring-1 ring-white/20" data-offer-wallet="google"><svg class="size-5 shrink-0" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M21.35 11.1H12v2.98h5.38c-.24 1.38-1.65 4.04-5.38 4.04-3.24 0-5.88-2.68-5.88-5.98S8.76 6.16 12 6.16c1.84 0 3.08.79 3.78 1.46l2.58-2.48C16.7 3.6 14.56 2.67 12 2.67 6.84 2.67 2.67 6.84 2.67 12S6.84 21.33 12 21.33c5.39 0 8.96-3.79 8.96-9.12 0-.61-.07-1.08-.15-1.55z"/></svg><span>{{ __('أضف إلى Google Wallet') }}</span></a>
                    <button type="button" class="btn btn-ghost w-full" data-offer-later>{{ __('لاحقًا') }}</button>
                </div>
            </div>
        </dialog>
    @endif
    <dialog id="mZoom" class="m-0 h-dvh max-h-none w-screen max-w-none overflow-hidden bg-black p-0 text-white backdrop:bg-black" aria-label="{{ __('صور الصنف') }}">
        <div id="zSlides" class="flex h-full snap-x snap-mandatory overflow-x-auto [scrollbar-width:none] [&::-webkit-scrollbar]:hidden"></div>
        <span class="absolute start-3 top-[max(0.75rem,env(safe-area-inset-top))] rounded-full bg-black/60 px-2.5 py-1 text-sm tabular-nums"><bdi id="zCount" dir="ltr"></bdi></span>
        <button type="button" class="absolute end-3 top-[max(0.75rem,env(safe-area-inset-top))] grid size-9 place-items-center rounded-full bg-black/60" onclick="this.closest('dialog').close()" aria-label="{{ __('إغلاق') }}">✕</button>
        <button type="button" data-zs="-1" class="absolute start-2 top-1/2 grid size-9 -translate-y-1/2 place-items-center rounded-full bg-black/60 text-white shadow max-sm:hidden" aria-label="{{ __('السابقة') }}"><svg class="size-4 rtl:rotate-180" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24" aria-hidden="true"><path d="M15 18l-6-6 6-6"/></svg></button>
                <button type="button" data-zs="1" class="absolute end-2 top-1/2 grid size-9 -translate-y-1/2 place-items-center rounded-full bg-black/60 text-white shadow max-sm:hidden" aria-label="{{ __('التالية') }}"><svg class="size-4 rtl:rotate-180" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24" aria-hidden="true"><path d="M9 18l6-6-6-6"/></svg></button>
        <p class="pointer-events-none absolute inset-x-0 bottom-[max(0.75rem,env(safe-area-inset-bottom))] text-center text-xs text-white/70">{{ __('اضغط مرتين للتكبير') }}</p>
    </dialog>

    {{-- السلة والإرسال --}}
    @if ($ordering)
    <dialog id="mCart" class="m-auto w-full max-w-md rounded-2xl bg-white p-0 shadow-xl backdrop:bg-black/50 max-sm:mb-0 max-sm:max-w-none max-sm:rounded-b-none dark:bg-slate-900 dark:text-slate-100" aria-labelledby="mCartTitle">
        <form method="dialog" id="mCartForm">
            <div class="flex items-center justify-between gap-3 border-b border-slate-200 px-5 py-3 dark:border-slate-800">
                <h3 id="mCartTitle" class="text-lg font-bold">{{ $table ? __('طلبك — :t', ['t' => $tableName]) : __('طلبك') }}</h3>
                <button type="button" class="grid size-8 place-items-center rounded-full text-slate-400 hover:bg-slate-100 dark:hover:bg-slate-800" onclick="this.closest('dialog').close()" aria-label="{{ __('إغلاق') }}">✕</button>
            </div>
            <div class="max-h-[60vh] overflow-y-auto px-5 py-3">
                <ul id="mLines" class="divide-y divide-slate-100 dark:divide-slate-800"></ul>
                @if ($ways)
                    {{-- بيانات الطريقة المختارة: تظهر حقول الطريقة فقط، وتُحفظ على الجهاز للطلب التالي --}}
                    <div class="mt-3 space-y-3 border-t border-slate-100 pt-3 dark:border-slate-800" id="mFields">
                        <button type="button" onclick="M.way()" class="flex w-full items-center justify-between rounded-xl bg-slate-100 px-3 py-2 text-sm dark:bg-slate-800"><span><span class="text-slate-500">{{ __('طريقة الطلب') }}:</span> <b data-way-name></b></span><span class="font-semibold">{{ __('تغيير') }}</span></button>
                        @if ($custMode !== 'guest')<div id="mWho" class="space-y-2" data-who="{{ $custMode }}"></div>@endif
                        <div class="grid gap-3 sm:grid-cols-2" id="mGuest">
                            <div><label class="label" for="fName">{{ __('الاسم') }}</label><input id="fName" class="input" maxlength="60" autocomplete="name" required></div>
                            <div data-for="pickup curbside delivery dine_in"><label class="label" for="fPhone">{{ __('الجوال') }}</label><div class="md-tel" dir="ltr"><span class="md-tel-cc" dir="ltr" aria-hidden="true"><svg class="size-4" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24"><rect x="7" y="2.5" width="10" height="19" rx="2.5"/><path d="M11 18.5h2"/></svg><span class="md-tel-flag">🇸🇦</span></span><input id="fPhone" type="tel" class="input" dir="ltr" maxlength="16" autocomplete="tel" inputmode="tel" placeholder="05xxxxxxxx"></div></div>
                        </div>
                        @php $din = $ways['dine_in'] ?? null; $car = $ways['curbside']['fields'] ?? []; $point = $methods['point'] ?? null; @endphp
                        <div data-for="dine_in" class="grid grid-cols-3 gap-3">
                            @if ($methods['tables'] ?? [])
                                <div class="col-span-2"><label class="label" for="fTable">{{ __('الطاولة') }}</label>
                                    {{-- مجمّعة حسب الطابق والقسم، وتُقترح الطاولة التي تسع العدد وتناسب نوع الجلوس (TAS-3616) --}}
                                    <select id="fTable" class="input"><option value="">{{ __('بلا طاولة (أخبر الموظف بمكانك)') }}</option>@foreach (collect($methods['tables'])->groupBy(fn ($t) => implode(' · ', array_filter([$t['floor'], $t['section']]))) as $place => $group)<optgroup label="{{ $place }}">@foreach ($group as $t)<option value="{{ $t['id'] }}" data-seats="{{ $t['seats'] }}" data-min="{{ $t['min_seats'] ?? 1 }}" data-kind="{{ $t['kind'] }}">{{ $t['name'] }} (&#x2066;{{ $t['min_seats'] && $t['min_seats'] < $t['seats'] ? $t['min_seats'].'–'.$t['seats'] : $t['seats'] }}&#x2069;)</option>@endforeach</optgroup>@endforeach</select>
                                    <p id="fTableHint" class="mt-1 hidden text-xs text-slate-500" aria-live="polite"></p></div>
                            @endif
                            @if ($din['guests'] ?? true)
                                <div><label class="label" for="mGuests">{{ __('عدد الأشخاص') }}</label><input id="mGuests" type="number" min="1" max="{{ $din['max_guests'] ?? 50 }}" class="input" dir="ltr" inputmode="numeric"></div>
                            @endif
                            {{-- نوع الجلوس والجلسة: ما أتاحه التاجر فقط --}}
                            @foreach (['seating' => 'نوع الجلوس', 'sessions' => 'الجلسة'] as $k => $title)
                                @if ($din[$k] ?? [])
                                    <fieldset class="col-span-3">
                                        <legend class="label">{{ __($title) }}</legend>
                                        <div class="flex flex-wrap gap-2">
                                            @foreach ($din[$k] as $o)
                                                <label class="flex cursor-pointer items-center gap-2 rounded-xl border border-slate-300 px-3 py-2 text-sm has-[:checked]:border-slate-900 has-[:checked]:font-semibold dark:border-slate-700 dark:has-[:checked]:border-white"><input type="radio" name="f{{ $k === 'seating' ? 'Seating' : 'Session' }}" value="{{ $o['key'] }}" @checked(count($din[$k]) === 1)> {{ $o['label'] }}</label>
                                            @endforeach
                                        </div>
                                    </fieldset>
                                @endif
                            @endforeach
                        </div>
                        {{-- الموعد: فوري أو مجدول حسب الطريقة (يُبنى في السكربت من مواعيدها) --}}
                        <div id="fWhenBox" class="hidden">
                            <span class="label">{{ __('موعد الطلب') }}</span>
                            <div class="flex flex-wrap items-center gap-2">
                                <label class="flex flex-1 items-center gap-2 rounded-xl border border-slate-300 px-3 py-2 text-sm has-[:checked]:border-slate-900 has-[:disabled]:opacity-50 dark:border-slate-700 dark:has-[:checked]:border-white"><input type="radio" name="fWhen" value="now"> {{ __('في أقرب وقت') }}</label>
                                <label class="flex flex-1 items-center gap-2 rounded-xl border border-slate-300 px-3 py-2 text-sm has-[:checked]:border-slate-900 dark:border-slate-700 dark:has-[:checked]:border-white"><input type="radio" name="fWhen" value="scheduled"> {{ __('مجدول') }}</label>
                            </div>
                            <div id="fAtBox" class="mt-2 grid grid-cols-2 gap-2">
                                {{-- التاريخ من التقويم حتى أقصى مدة يحددها المطعم (TAS-3637)، ثم أوقات ذلك اليوم --}}
                                <div class="min-w-0"><label class="sr-only" for="fDay">{{ __('التاريخ') }}</label><input id="fDay" type="date" class="input h-11 min-w-0 appearance-none text-start" dir="ltr"></div>
                                <div class="min-w-0"><label class="sr-only" for="fAt">{{ __('الوقت') }}</label><select id="fAt" class="input h-11 min-w-0" dir="ltr"></select></div>
                                <p id="fDayNote" class="col-span-2 text-xs text-slate-500"></p>
                            </div>
                            <p id="fWhenNote" class="mt-1 hidden text-xs text-slate-500"></p>
                        </div>
                        @if ($point)
                            {{-- نقاط الاستلام بموقعها وصورتها وأوقاتها ورابط الاتجاهات (TAS-3047، TAS-3234). أكثر من نقطة أو محل: يختار الزبون، والأولى هي الافتراضية --}}
                            @php $shopPick = $methods['store_pickup'] ?? null; $pts = $methods['points'] ?: [$point]; $pick = count($pts) > 1 || $shopPick; @endphp
                            <fieldset data-for="pickup curbside" class="space-y-2" data-place-list>
                                <legend class="label flex w-full items-center justify-between gap-2">{{ __('مكان الاستلام') }}
                                    @if (count($pts) > 1)<button type="button" class="text-xs font-semibold underline" data-points-open>{{ __('عرض الكل على الخريطة') }}</button>@endif</legend>
                                @foreach ($pts as $pt)
                                    <label class="group flex cursor-pointer gap-3 rounded-xl border border-slate-300 p-3 text-sm has-[:checked]:border-slate-900 dark:border-slate-700 dark:has-[:checked]:border-white" data-place="{{ $pt['id'] }}">
                                        @if ($pick)<input type="radio" name="fPlace" value="p:{{ $pt['id'] }}" @checked($loop->first) class="mt-1 size-4 shrink-0">@endif
                                        <span class="min-w-0 flex-1">
                                            @if (count($pts) === 1)<span class="block text-xs text-slate-500">{{ __('نقطة الاستلام') }}</span>@endif
                                            <b class="block">{{ $pt['name'] }}</b>
                                            @if ($pt['address'])<span class="block">{{ $pt['address'] }}</span>@endif
                                            @if ($pt['hours'] ?? null)<span class="block text-xs text-slate-500">{{ $pt['hours'] }}</span>@endif
                                            <span @class(['mt-2 space-y-2', 'hidden group-has-[:checked]:block' => $pick, 'block' => ! $pick])>
                                                @if ($pt['note'])<span class="block text-xs text-slate-500">{{ $pt['note'] }}</span>@endif
                                                @if ($pt['photo'] ?? null)<img src="{{ $pt['photo'] }}" alt="{{ $pt['name'] }}" loading="lazy" class="block aspect-[3/2] w-full rounded-lg object-cover">@endif
                                                @if ($pt['lat'] !== null)<span class="pointer-events-none block h-32 overflow-hidden rounded-lg border border-slate-200 bg-slate-100 dark:border-slate-700 dark:bg-slate-800" data-point-map='@json([$pt['lat'], $pt['lng']])' @if ($logo) data-pin-logo="{{ $logo }}" @endif></span>@endif
                                                @if ($pt['map'])<a href="{{ $pt['map'] }}" target="_blank" rel="noopener" class="inline-flex items-center gap-1 text-xs font-semibold underline"><svg class="size-3.5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path d="M3 11l18-8-8 18-2-8z"/></svg>{{ __('الاتجاهات') }}</a>@endif
                                            </span>
                                        </span>
                                    </label>
                                @endforeach
                                @if ($shopPick)
                                    <label class="flex cursor-pointer gap-3 rounded-xl border border-slate-300 p-3 text-sm has-[:checked]:border-slate-900 dark:border-slate-700 dark:has-[:checked]:border-white">
                                        <input type="radio" name="fPlace" value="shop" class="mt-1 size-4 shrink-0">
                                        <span class="min-w-0 flex-1"><span class="block text-xs text-slate-500">{{ __('الاستلام من المحل') }}</span><b class="block">{{ $switch ? $shopPick['name'] : $brand }}</b>
                                            @if ($shopPick['map'])<a href="{{ $shopPick['map'] }}" target="_blank" rel="noopener" class="mt-1 inline-block text-xs font-semibold underline">{{ __('الاتجاهات') }}</a>@endif</span>
                                    </label>
                                @endif
                            </fieldset>
                        @endif
                        @if ($car)
                            {{-- حقول السيارة التي اختارها التاجر --}}
                            @php $carIds = ['model' => 'fCar', 'color' => 'fColor', 'plate' => 'fPlate', 'spot' => 'fSpot']; $carPh = ['model' => __('كامري'), 'color' => __('أبيض'), 'plate' => 'ABC 1234', 'spot' => __('أمام المدخل، الموقف 4…')]; @endphp
                            <div data-for="curbside" class="grid grid-cols-2 gap-3 sm:grid-cols-3">
                                @foreach ($car as $c)
                                    <div @class(['col-span-2 sm:col-span-3' => $c['key'] === 'spot'])><label class="label" for="{{ $carIds[$c['key']] }}">{{ $c['label'] }}@unless ($c['required']) <span class="text-xs font-normal text-slate-500">({{ __('اختياري') }})</span>@endunless</label>
                                        <input id="{{ $carIds[$c['key']] }}" class="input" @if ($c['key'] === 'plate') dir="ltr" @endif maxlength="{{ $c['key'] === 'model' || $c['key'] === 'spot' ? 40 : 20 }}" placeholder="{{ $carPh[$c['key']] }}" data-car="{{ $c['key'] }}" @if ($c['required']) data-required @endif></div>
                                @endforeach
                            </div>
                        @endif
                        <div data-for="delivery" class="space-y-2">
                            {{-- لمن التوصيل (طلب حسن #49): لي، أو لشخص آخر بياناته تحت --}}
                            <fieldset class="grid grid-cols-2 gap-2 text-sm" data-deliver-for><legend class="label">{{ __('لمن التوصيل؟') }}</legend>
                                <label class="flex cursor-pointer items-center gap-2 rounded-xl border border-slate-300 px-3 py-2.5 font-semibold has-[:checked]:border-slate-900 dark:border-slate-700 dark:has-[:checked]:border-white"><input type="radio" name="fFor" id="fForMe" value="me" class="size-4" checked>{{ __('التوصيل لي') }}</label>
                                <label class="flex cursor-pointer items-center gap-2 rounded-xl border border-slate-300 px-3 py-2.5 font-semibold has-[:checked]:border-slate-900 dark:border-slate-700 dark:has-[:checked]:border-white"><input type="radio" name="fFor" id="fGift" value="other" class="size-4">{{ __('لشخص آخر') }}</label>
                            </fieldset>
                            {{-- بيانات المستلم (TAS-3122): اسمه وجواله ورسالة البطاقة، والسعر مخفي عنه افتراضيًا --}}
                            <div id="fGiftBox" class="hidden space-y-2 rounded-xl border border-slate-200 p-3 dark:border-slate-700">
                                <div class="grid grid-cols-2 gap-2">
                                    <div><label class="label" for="fGiftName">{{ __('اسم المستلم') }}</label><input id="fGiftName" class="input" dir="auto" maxlength="60" autocomplete="off"></div>
                                    <div><label class="label" for="fGiftPhone">{{ __('جوال المستلم') }}</label><div class="md-tel" dir="ltr"><span class="md-tel-cc" dir="ltr" aria-hidden="true"><svg class="size-4" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24"><rect x="7" y="2.5" width="10" height="19" rx="2.5"/><path d="M11 18.5h2"/></svg><span class="md-tel-flag">🇸🇦</span></span><input id="fGiftPhone" type="tel" class="input" dir="ltr" maxlength="16" inputmode="tel" autocomplete="off" placeholder="05xxxxxxxx"></div></div>
                                </div>
                                <div><label class="label" for="fGiftCard">{{ __('رسالة البطاقة') }} <span class="text-xs font-normal text-slate-500">({{ __('اختياري') }})</span></label><textarea id="fGiftCard" rows="2" class="input" dir="auto" maxlength="200" placeholder="{{ __('تُكتب على بطاقة ترافق الطلب') }}"></textarea></div>
                                <label class="flex items-center gap-2 text-sm"><input type="checkbox" id="fGiftHide" class="size-4" checked>{{ __('أخفِ السعر عن المستلم') }}</label>
                                <p class="text-xs text-slate-500">{{ __('العنوان تحت عنوان المستلم. يتواصل معك المطعم على جوالك لتأكيد الطلب والدفع قبل التوصيل.') }}</p>
                            </div>
                            @if (! empty($ways['delivery']['zones']))
                                <button type="button" onclick="M.where()" class="flex w-full items-center justify-between gap-2 rounded-xl border border-slate-300 px-3 py-2 text-start text-sm dark:border-slate-700"><span class="min-w-0"><span class="block text-slate-500">{{ __('موقع التوصيل') }}</span><b id="fWhere" class="block"></b></span><span class="shrink-0 font-semibold">{{ __('تغيير') }}</span></button>
                            @endif
                            <div><label class="label" for="fAddress">{{ __('العنوان') }}</label><textarea id="fAddress" rows="2" class="input" dir="auto" maxlength="300" autocomplete="street-address" placeholder="{{ __('الحي، الشارع، رقم المبنى') }}"></textarea></div>
                            <div><label class="label" for="fLandmark">{{ __('ملاحظات العنوان') }} <span class="text-xs font-normal text-slate-500">({{ __('اختياري') }})</span></label><input id="fLandmark" class="input" dir="auto" maxlength="150" placeholder="{{ __('رقم الشقة أو الدور، علامة مميزة') }}"></div>
                            @if (! empty($ways['delivery']['store_zones']))
                                <div><label class="label" for="fStoreZone">{{ __('منطقة التوصيل') }}</label>
                                    <select id="fStoreZone" class="input"><option value="">{{ __('اختر المنطقة') }}</option>@foreach ($ways['delivery']['store_zones'] as $z)<option value="{{ $z['id'] }}" data-fee="{{ $z['fee'] }}" data-min="{{ $z['min'] }}">{{ $z['name'] }} — {{ $z['fee'] > 0 ? number_format($z['fee'], 2).' ⃁' : __('توصيل مجاني') }}</option>@endforeach</select></div>
                            @endif
                            @if (empty($ways['delivery']['zones']))<button type="button" id="fLoc" class="btn btn-ghost w-full text-sm">{{ __('أرسل موقعي من الجوال') }}</button>@endif
                            <fieldset class="flex flex-wrap items-center gap-x-3 gap-y-1 text-sm"><legend class="sr-only">{{ __('احفظ هذا العنوان') }}</legend>
                                <span class="text-slate-500">{{ __('احفظ العنوان باسم') }}:</span>
                                @foreach (['home' => __('البيت'), 'work' => __('مكان العمل'), 'other' => __('آخر')] as $k => $l)
                                    <label class="flex items-center gap-1"><input type="checkbox" name="fSaveAs" value="{{ $k }}" data-label="{{ $l }}" class="size-4">{{ $l }}</label>
                                @endforeach
                            </fieldset>
                            @if (! empty($ways['delivery']['area']))<p class="text-xs text-slate-500">{{ __('نوصل إلى: :a', ['a' => $ways['delivery']['area']]) }}</p>@endif
                        </div>
                        <div><label class="label" for="mNotes">{{ __('ملاحظة (اختياري)') }}</label><input id="mNotes" class="input" maxlength="300"></div>
                        {{-- طريقة الدفع (TAS-3389): المسموح لطريقة الطلب من حساب الدفع للمنشأة، ويُرسم في paintPay --}}
                        <fieldset id="fPay" class="hidden space-y-2" data-pay><legend class="label">{{ __('طريقة الدفع') }}</legend><div id="fPayList" class="divide-y divide-slate-200 overflow-hidden rounded-xl border border-slate-300 dark:divide-slate-800 dark:border-slate-700"></div></fieldset>
                        <dl class="space-y-1 text-sm" id="mTotals"></dl>
                    </div>
                    <p class="mt-3 text-xs text-slate-500">{{ $retail ? __('يصل طلبك إلى المتجر فيجهّزه، وتتابع حالته من رابط الطلب.') : __('يصل طلبك إلى المطعم ويؤكده الموظف، ثم يُحضَّر.') }} <span id="mPayNote"></span></p>
                @else
                <div class="mt-3 grid grid-cols-3 gap-3">
                    @if ($table?->open_seating)
                        {{-- رمز منطقة الجلوس بلا ترقيم (TAS-3937): مكان الزبون ليصل إليه النادل --}}
                        <div class="col-span-3"><label class="label" for="mPlace">{{ __('مكانك') }}</label><input id="mPlace" class="input" maxlength="50" required placeholder="{{ __('اسمك، أو «قرب النافذة»، أو رقم بطاقة الطلب') }}"></div>
                    @endif
                    <div><label class="label" for="mGuests">{{ __('عدد الأشخاص') }}</label><input id="mGuests" type="number" min="1" max="50" class="input" dir="ltr" inputmode="numeric"></div>
                    <div class="col-span-2"><label class="label" for="mNotes">{{ __('ملاحظة (اختياري)') }}</label><input id="mNotes" class="input" maxlength="300"></div>
                </div>
                <p class="mt-3 text-xs text-slate-500">{{ $direct ? __('يصل طلبك إلى المطبخ مباشرة ويُحضَر إلى طاولتك، والدفع عند الصندوق أو مع النادل.') : __('يصل طلبك إلى المطبخ بعد أن يؤكده الموظف، والدفع عند الصندوق أو مع النادل.') }}</p>
                @endif
                <p id="mCartErr" class="mt-2 hidden text-sm font-semibold text-rose-600" role="alert"></p>
            </div>
            <div class="border-t border-slate-200 px-5 pt-3 pb-[max(0.75rem,env(safe-area-inset-bottom))] dark:border-slate-800">
                <button id="mSend" class="btn btn-primary min-h-14 w-full justify-between px-5 text-base"><span id="mSendLabel">{{ __('إرسال الطلب') }}</span><b id="mCartSum" class="tabular-nums"></b></button>
            </div>
        </form>
    </dialog>
    @endif


    @if (! empty($ways['delivery']['zones']))
    {{-- أين نوصل طلبك؟ (TAS-3122): بحث وخريطة وعناوين محفوظة، والمنطقة ورسومها وحدها الأدنى تظهر فورًا --}}
    <dialog id="mAddr" class="m-auto w-full max-w-md rounded-2xl bg-white p-0 shadow-xl backdrop:bg-black/60 max-sm:mb-0 max-sm:max-w-none max-sm:rounded-b-none dark:bg-slate-900 dark:text-slate-100" aria-labelledby="mAddrTitle">
        <div class="flex items-start justify-between gap-3 px-5 pb-2 pt-4">
            <div><h3 id="mAddrTitle" class="text-lg font-bold">{{ __('أين نوصل طلبك؟') }}</h3><p class="text-sm text-slate-500">{{ __('حدد موقعك لتعرف رسوم التوصيل والحد الأدنى قبل أن تطلب.') }}</p></div>
            <button type="button" class="grid size-8 shrink-0 place-items-center rounded-full text-slate-400 hover:bg-slate-100 dark:hover:bg-slate-800" onclick="this.closest('dialog').close()" aria-label="{{ __('إغلاق') }}">✕</button>
        </div>
        <div class="max-h-[65dvh] space-y-2 overflow-y-auto px-5 pb-3">
            <div id="fAddrs" class="flex flex-wrap gap-2 empty:hidden" aria-label="{{ __('عناوينك المحفوظة') }}"></div>
            {{-- ابحث بالحي أو المكان أو الصق رابط خرائط Google، أو «موقعي»، ثم حرّك الدبوس إلى الباب --}}
            @include('partials.map-search', ['me' => '#fMe'])
            {{-- «موقعي» زر عائم أسفل الخريطة (طلب حسن 06/12) --}}
            <div class="relative">
                <div id="fMap" class="isolate h-64 overflow-hidden rounded-xl border border-slate-200 bg-slate-100 dark:border-slate-700 dark:bg-slate-800" aria-label="{{ __('انقر موقعك على الخريطة') }}"></div>
                <button type="button" id="fMe" class="absolute bottom-9 left-2 z-[450] flex items-center gap-1.5 rounded-full bg-white px-3 py-2 text-sm font-semibold text-slate-900 shadow-md ring-1 ring-black/10 hover:bg-slate-50 disabled:opacity-60">
                    <svg class="size-4" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="3"/><path d="M12 2v3M12 19v3M2 12h3M19 12h3"/><circle cx="12" cy="12" r="7"/></svg>
                    {{ __('موقعي') }}
                </button>
            </div>
            <p id="fZone" class="text-sm text-slate-500" aria-live="polite">{{ __('ابحث عن المكان أو انقره على الخريطة، ثم اسحب الدبوس إلى الباب.') }}</p>
        </div>
        <div class="grid gap-2 border-t border-slate-200 px-5 pt-3 pb-[max(0.75rem,env(safe-area-inset-bottom))] dark:border-slate-800">
            <button type="button" id="fAddrOk" class="btn btn-primary w-full" disabled>{{ __('التوصيل إلى هذا الموقع') }}</button>
            @if (count($ways) > 1)<button type="button" class="btn btn-ghost w-full text-sm" onclick="this.closest('dialog').close(); M.way()">{{ __('اختر طريقة أخرى') }}</button>@endif
        </div>
    </dialog>
    @endif

    @if ($ways)
    {{-- اختيار طريقة الطلب: أول ما يراه الزبون، ويُحفظ على جهازه --}}
    <dialog id="mWay" class="m-auto w-full max-w-md rounded-2xl bg-white p-0 shadow-xl backdrop:bg-black/60 max-sm:mb-0 max-sm:max-w-none max-sm:rounded-b-none dark:bg-slate-900 dark:text-slate-100" aria-labelledby="mWayTitle">
        <div class="px-5 pb-2 pt-5 text-center">
            @if ($logo)<img src="{{ $logo }}" alt="" data-menu-logo class="mx-auto mb-2 size-14 rounded-2xl bg-white object-contain p-1">@endif
            <h3 id="mWayTitle" class="text-xl font-bold">{{ __('كيف تحب أن تطلب؟') }}</h3>
            @if ($switch)<p class="text-sm text-slate-500">{{ __($branch->name) }}</p>@endif
        </div>
        <div class="grid gap-2 px-5 pb-5 pt-2">
            @foreach ($ways as $k => $w)
                <button type="button" data-way="{{ $k }}" class="flex items-center gap-3 rounded-2xl border-2 border-slate-200 p-4 text-start hover:border-slate-900 dark:border-slate-700 dark:hover:border-white">
                    <svg class="size-8 shrink-0" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><path d="{{ $wayIcons[$k] }}"/></svg>
                    <span class="min-w-0 flex-1">
                        <b class="block text-base">{{ $w['label'] }}</b>
                        <span class="block text-xs text-slate-500">
                            @if ($w['minutes']){{ $k === 'delivery' ? __('يصل خلال :n دقيقة تقريبًا', ['n' => $w['minutes']]) : __('جاهز خلال :n دقيقة تقريبًا', ['n' => $w['minutes']]) }}@endif
                            @if ($k === 'delivery') · <span data-delivery-terms>{{ implode(' · ', $w['terms']) }}</span>@endif
                            @if ($k === 'curbside') · {{ __('نوصله إلى سيارتك') }}@endif
                        </span>
                        {{-- مكان الاستلام ظاهر قبل اختيار الطريقة (طلب حسن 06/12) --}}
                        @if (in_array($k, ['pickup', 'curbside'], true) && ! empty($methods['point']))<span class="mt-1 flex items-center gap-1 text-xs font-semibold"><svg class="size-3.5 shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path d="M12 21s-7-6.2-7-11a7 7 0 0114 0c0 4.8-7 11-7 11z"/><circle cx="12" cy="10" r="2.5"/></svg><span class="min-w-0 truncate">@if (count($methods['points']) > 1){{ __('نقاط الاستلام (:n)', ['n' => count($methods['points'])]) }} — {{ collect($methods['points'])->pluck('name')->implode('، ') }}@else{{ $methods['point']['name'] }}@if ($methods['point']['address']) — {{ $methods['point']['address'] }}@endif @endif</span></span>@endif
                    </span>
                    <span class="text-xl text-slate-400" aria-hidden="true">{{ app()->getLocale() === 'en' ? '›' : '‹' }}</span>
                </button>
            @endforeach
            @if (! empty($methods['point']) && (isset($ways['pickup']) || isset($ways['curbside'])))
                {{-- يرى الزبون مواقع الاستلام على الخريطة قبل أن يطلب (طلب حسن 09/12) --}}
                <button type="button" class="flex items-center justify-center gap-2 rounded-2xl bg-slate-100 px-4 py-3 text-sm font-semibold hover:bg-slate-200 dark:bg-slate-800 dark:hover:bg-slate-700" data-points-open>
                    <svg class="size-4" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><path d="M9 4 3 6v14l6-2 6 2 6-2V4l-6 2-6-2zM9 4v14M15 6v14"/></svg>
                    {{ count($methods['points']) > 1 ? __('عرض مواقع الاستلام على الخريطة') : __('عرض موقع الاستلام على الخريطة') }}
                </button>
            @endif
            <button type="button" class="mt-1 text-sm text-slate-500 hover:underline" onclick="this.closest('dialog').close()">{{ __('تصفح القائمة فقط') }}</button>
        </div>
    </dialog>
    @endif

    @if (! empty($methods['points']))
    {{-- مواقع الاستلام (TAS-3234): كل النقاط على خريطة واحدة بأرقامها، ولكل نقطة صورتها وعنوانها وأوقاتها والاتجاهات، و«الاستلام من هنا» --}}
    <dialog id="mPoints" class="m-auto w-full max-w-lg rounded-2xl bg-white p-0 shadow-xl backdrop:bg-black/60 max-sm:mb-0 max-sm:max-w-none max-sm:rounded-b-none dark:bg-slate-900 dark:text-slate-100" aria-labelledby="mPointsTitle">
        <div class="flex items-center justify-between gap-3 border-b border-slate-200 px-5 py-3 dark:border-slate-800">
            <h3 id="mPointsTitle" class="text-lg font-bold">{{ count($methods['points']) > 1 ? __('مواقع الاستلام') : __('موقع الاستلام') }}</h3>
            <button type="button" class="grid size-8 place-items-center rounded-full text-slate-400 hover:bg-slate-100 dark:hover:bg-slate-800" onclick="this.closest('dialog').close()" aria-label="{{ __('إغلاق') }}">✕</button>
        </div>
        <div class="max-h-[78vh] overflow-y-auto pb-[max(1rem,env(safe-area-inset-bottom))]">
            @if ($ptsMapped->isNotEmpty())
                <div class="isolate h-56 bg-slate-100 dark:bg-slate-800" data-points-map='@json($ptsMapped)' @if ($logo) data-pin-logo="{{ $logo }}" @endif></div>
            @endif
            <ol class="space-y-3 px-5 pt-4">
                @foreach ($methods['points'] as $i => $p)
                    <li class="rounded-2xl border-2 border-slate-200 p-3 transition data-[on]:border-slate-900 dark:border-slate-700 dark:data-[on]:border-white" data-point-card="{{ $p['id'] }}">
                        <div class="flex gap-3">
                            <span class="grid size-7 shrink-0 place-items-center rounded-full bg-slate-900 text-xs font-bold text-white dark:bg-white dark:text-slate-900">{{ $i + 1 }}</span>
                            <div class="min-w-0 flex-1 space-y-1 text-sm">
                                <b class="block text-base">{{ $p['name'] }}</b>
                                @if ($p['address'])<span class="block">{{ $p['address'] }}</span>@endif
                                @if ($p['hours'])<span class="flex items-center gap-1 text-xs text-slate-500"><svg class="size-3.5 shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/></svg>{{ $p['hours'] }}</span>@endif
                                @if ($p['note'])<span class="block text-xs text-slate-500">{{ $p['note'] }}</span>@endif
                            </div>
                        </div>
                        @if ($p['photo'])<img src="{{ $p['photo'] }}" alt="{{ $p['name'] }}" loading="lazy" class="mt-3 aspect-[3/2] w-full rounded-xl object-cover">@endif
                        <div class="mt-3 grid grid-cols-2 gap-2">
                            @if ($p['map'])<a href="{{ $p['map'] }}" target="_blank" rel="noopener" class="btn btn-ghost justify-center border border-slate-300 dark:border-slate-700"><svg class="size-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path d="M3 11l18-8-8 18-2-8z"/></svg>{{ __('الاتجاهات') }}</a>@endif
                            <button type="button" @class(['btn btn-primary justify-center', 'col-span-2' => ! $p['map']]) data-point-pick="{{ $p['id'] }}">{{ __('الاستلام من هنا') }}</button>
                        </div>
                    </li>
                @endforeach
            </ol>
        </div>
    </dialog>
    @endif

    @if ($acct)
    {{-- حساب العميل (TAS-3157): الدخول بالجوال، وطلباتي، والنقاط، وحسابي — في نافذة واحدة بعرض يتغير --}}
    <dialog id="mAcct" class="m-auto w-full max-w-md rounded-2xl bg-white p-0 shadow-xl backdrop:bg-black/50 max-sm:mb-0 max-sm:max-w-none max-sm:rounded-b-none dark:bg-slate-900 dark:text-slate-100" aria-labelledby="mAcctTitle">
        <div class="flex items-center justify-between gap-3 border-b border-slate-200 px-5 py-3 dark:border-slate-800">
            <h3 id="mAcctTitle" class="text-lg font-bold"></h3>
            <button type="button" class="grid size-8 place-items-center rounded-full text-slate-400 hover:bg-slate-100 dark:hover:bg-slate-800" onclick="this.closest('dialog').close()" aria-label="{{ __('إغلاق') }}">✕</button>
        </div>
        <div id="mAcctBody" class="max-h-[70vh] overflow-y-auto px-5 pt-4 pb-[max(1rem,env(safe-area-inset-bottom))]"></div>
    </dialog>
    @endif
    {{-- طريقة التحضير (TAS-4284): تظهر حتى حين يكون الطلب متوقفًا --}}
    @include('restaurant.partials.prep-story')
    @if ($ways)
    {{-- طلباتي (TAS-3401): تبويبات الحالية والقادمة والسابقة، وكل طلب يفتح إيصاله --}}
    <dialog id="mOrd" class="m-auto w-full max-w-md overflow-hidden rounded-2xl bg-slate-50 p-0 shadow-xl backdrop:bg-black/50 max-sm:mb-0 max-sm:max-w-none max-sm:rounded-b-none dark:bg-slate-950 dark:text-slate-100" aria-labelledby="mOrdTitle">
        <div class="border-b border-slate-200 bg-white px-5 pt-3 pb-3 dark:border-slate-800 dark:bg-slate-900">
            <div class="flex items-center justify-between gap-3">
                <h3 id="mOrdTitle" class="text-lg font-bold">{{ __('طلباتي') }}</h3>
                <button type="button" class="grid size-8 place-items-center rounded-full text-slate-400 hover:bg-slate-100 dark:hover:bg-slate-800" onclick="this.closest('dialog').close()" aria-label="{{ __('إغلاق') }}">✕</button>
            </div>
            <div id="mOrdTabs" role="tablist" class="mt-3 grid grid-cols-3 gap-1 rounded-xl bg-slate-100 p-1 dark:bg-slate-800"></div>
        </div>
        <div class="max-h-[65dvh] overflow-y-auto px-4 pt-4 pb-[max(1rem,env(safe-area-inset-bottom))]">
            <div id="mOrdList" role="tabpanel"></div>
            @if ($acct)
            <button type="button" id="mOrdLogin" class="mt-4 hidden w-full rounded-xl border border-dashed border-slate-300 px-4 py-3 text-center text-sm text-slate-600 hover:border-slate-400 dark:border-slate-700 dark:text-slate-300" data-acc-login>{{ __('سجّل دخولك لترى طلباتك من أجهزتك الأخرى') }}</button>
            @endif
        </div>
    </dialog>
    {{-- إيصال الطلب في نافذة سفلية داخل المنيو (TAS-3399) --}}
    <dialog id="mRc" class="m-auto w-full max-w-md overflow-hidden rounded-2xl bg-white p-0 shadow-xl backdrop:bg-black/50 max-sm:mb-0 max-sm:max-w-none max-sm:rounded-b-none dark:bg-slate-900 dark:text-slate-100" aria-labelledby="mRcTitle">
        <div class="flex items-center justify-between gap-3 border-b border-slate-200 px-5 py-3 dark:border-slate-800">
            <div class="min-w-0">
                <h3 id="mRcTitle" class="truncate text-lg font-bold"></h3>
                <p id="mRcSub" class="text-xs text-slate-500 dark:text-slate-400"></p>
            </div>
            <span class="flex shrink-0 items-center gap-1">
                <a id="mRcOpen" href="#" target="_blank" rel="noopener" class="grid size-8 place-items-center rounded-full text-slate-400 hover:bg-slate-100 dark:hover:bg-slate-800" title="{{ __('فتح الإيصال في صفحة مستقلة') }}" aria-label="{{ __('فتح الإيصال في صفحة مستقلة') }}"><svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M14 4h6v6M20 4l-9 9M18 14v5a1 1 0 0 1-1 1H5a1 1 0 0 1-1-1V7a1 1 0 0 1 1-1h5"/></svg></a>
                <button type="button" class="grid size-8 place-items-center rounded-full text-slate-400 hover:bg-slate-100 dark:hover:bg-slate-800" onclick="this.closest('dialog').close()" aria-label="{{ __('إغلاق') }}">✕</button>
            </span>
        </div>
        <iframe id="mRcFrame" class="block h-[72dvh] w-full bg-white dark:bg-slate-900" title="{{ __('الإيصال') }}"></iframe>
        <div id="mRcPay" class="hidden border-t border-slate-200 px-5 pt-3 pb-[max(.75rem,env(safe-area-inset-bottom))] dark:border-slate-800"><a href="#" class="btn btn-primary w-full justify-center">{{ __('أكمل الدفع') }}</a></div>
    </dialog>
    @endif
    <div id="mToast" class="pointer-events-none fixed inset-x-4 top-4 z-50 mx-auto hidden max-w-sm rounded-xl bg-slate-900 px-4 py-3 text-center text-sm font-semibold text-white shadow-lg dark:bg-white dark:text-slate-900" role="status"></div>

    <script>
        const M = (() => {
            // خيارات الشراء (TAS-3046): كل خيار صنف في السلة باسم «الصنف — الخيار»، والبطاقة برقم أول خيار متاح
            const MENU = (m => { Object.values({...m}).forEach(p => (p.opts || []).forEach(o => { m[o.id] = {...p, ...o, name: p.name + ' — ' + o.name, card: p.name, desc: p.desc, odesc: o.desc, img: o.img || p.img, thumb: o.img ? (o.thumb || o.img) : p.thumb}; })); return m; })(@js(collect($menu)->pluck('items')->flatten(1)->keyBy('id')));
            const URL = @js($table ? ['order' => route('table.order', $table->qr_token), 'call' => route('table.call', $table->qr_token), 'status' => route('table.status', $table->qr_token)]
                : ($ways ? ['order' => route('branch.menu.order', $branch->menu_token, false), 'status' => route('branch.menu.status', $branch->menu_token, false), 'slots' => route('branch.menu.slots', $branch->menu_token, false)] : null));
            const WAYS = @js($ways ?: null), ICONS = @js($wayIcons);
            const WT = @js([
                'order_n' => __('طلب رقم :n'), 'order_ref' => __('طلب :r'), 'active_1' => __('طلبك النشط'), 'active_n' => __('طلباتك النشطة (:n)'), 'past_n' => __('طلباتك السابقة (:n)'), 'view' => __('عرض'), 'when_at' => __('الموعد :t'),
                'tab_current' => __('الحالية'), 'tab_upcoming' => __('القادمة'), 'tab_past' => __('السابقة'), 'none_current' => __('لا توجد طلبات حالية.'), 'none_upcoming' => __('لا توجد طلبات مجدولة.'), 'none_past' => __('لا توجد طلبات سابقة.'),
                'receipt' => __('الإيصال'), 'track' => __('المتابعة'), 'pay' => __('أكمل الدفع'), 'again' => __('أعد الطلب'),
                'ready_in' => __('جاهز خلال :n دقيقة تقريبًا'), 'arrive_in' => __('يصل خلال :n دقيقة تقريبًا'), 'fee' => __('رسوم التوصيل'), 'free' => __('توصيل مجاني'), 'by_loc' => __('تُحسب بعد تحديد الموقع'), 'sub' => __('الأصناف'), 'total' => __('الإجمالي'),
                'min' => __('الحد الأدنى لطلب التوصيل :m ⃁. أضف أصنافًا أخرى.'), 'loc' => __('حُدد موقعك ✓'), 'loc_err' => __('تعذّر تحديد الموقع. اكتب العنوان.'), 'pick_way' => __('اختر طريقة الطلب أولًا.'), 'choose' => __('اختر طريقة الطلب'),
                'need' => __('أكمل: :f'), 'name' => __('الاسم'), 'phone' => __('الجوال'), 'car' => __('بيانات السيارة'), 'address' => __('العنوان'),
                'day_none' => __('لا مواعيد متاحة في هذا اليوم. اختر يومًا آخر.'), 'day_upto' => __('الطلب المسبق حتى :d (:n)'), 'day_wait' => __('جارٍ تحميل المواعيد…'),
                'closed' => __('المطعم مغلق الآن. أقرب موعد :t.'), 'closed_none' => __('المطعم مغلق الآن، ولا مواعيد متاحة قريبًا.'), 'when' => __('الموعد'), 'seating' => __('نوع الجلوس'), 'session' => __('الجلسة'),
                'map' => __('موقعك على الخريطة'), 'out' => __('موقعك خارج نطاق التوصيل. اختر موقعًا آخر أو الاستلام.'), 'zone' => __('داخل نطاق التوصيل: :z'), 'sched' => __('مجدول :t'),
                'pay_send' => __('متابعة إلى الدفع'), 'pay_now' => __('تدفع الآن، ويصل طلبك بعد إتمام الدفع.'), 'pay_none' => __('لا توجد طريقة دفع متاحة لهذا المبلغ. عدّل الطلب أو تواصل مع المطعم.'), 'pay_add' => __('أضف :x لتدفع ب:m (الحد الأدنى :min)'), 'pay_add_to' => __('أضف :x لتتاح :m (الحد الأدنى :min)'), 'pay_over' => __('طلبك أعلى من الحد الأقصى للدفع ب:m (:max)'),
                'where_none' => __('حدد عنوان التوصيل لتعرف الرسوم'), 'where_zone' => __('التوصيل إلى :z'), 'out_short' => __('عنوانك خارج نطاق التوصيل'), 'min_short' => __('الحد الأدنى :m'),
                'change' => __('تغيير'), 'set' => __('تحديد'), 'gift_name' => __('اسم المستلم'), 'gift_phone' => __('جوال المستلم'), 'addr_del' => __('احذف العنوان «:a»'),
            ]);
            const SHOP = @js($methods['shop'] ?? null);
            const T = @js([
                'note_add' => __('إضافة ملاحظة'), 'note_edit' => __('ملاحظتك على الصنف'),
                'pending' => __('طلبك بانتظار تأكيد الموظف'), 'accepted' => __('وصل طلبك إلى المطبخ ويُحضَّر الآن'), 'rejected' => __('اعتذر المطعم عن طلبك. اسأل النادل.'),
                'waiter' => __('أُبلغ النادل، وسيأتيك قريبًا'), 'bill' => __('طلبت الحساب، وسيحضره النادل'), 'sent' => $direct ? __('وصل طلبك إلى المطبخ') : __('أُرسل طلبك'), 'called' => __('وصل طلبك إلى الموظفين'), 'place' => __('اكتب مكانك ليصل إليك النادل (اسمك، أو «قرب النافذة»)'),
                'opt_title' => __('اختر الخيار'), 'reset' => __('إعادة تعيين'), 'done' => __('مكتمل'), 'with' => __('يُطلب معه'), 'add_x' => __('أضف «:x»'), 'pick' => __('اختر «:g».'), 'max' => __('«:g»: :n على الأكثر.'), 'one' => __('اختر واحدًا'), 'picked_of' => __('اخترت :n من :max'), 'picked_n' => __('اخترت :n'), 'pick_n' => __('«:g»: اختر :min (اخترت :n).'), 'inc' => __('زيادة'), 'dec' => __('إنقاص'), 'upto' => __('حتى :n'), 'req' => __('إجباري'), 'opt' => __('اختياري'),
                'table' => __('طلب الطاولة رقم :n'), 'total' => __('الإجمالي حتى الآن'), 'remove' => __('حذف'), 'net' => __('تعذّر الاتصال. أعد المحاولة.'),
                'empty' => __('السلة فارغة.'), 'cal' => __(':n سعرة'), 'cal3' => __(':n سعرات'), 'out' => __('نفد اليوم'), 'na' => __('غير متاح حاليًا'), 'na_back' => __('غير متاح حاليًا · يعود :d'), 'na_phone' => __('اكتب رقم جوالك لنرسل لك التنبيه.'), 'ask' => $table ? __('اطلبه من النادل') : (empty($contact['store']) ? __('اطلبه عند الصندوق') : __('اطلبه أونلاين أو عند الصندوق')), 'held' => __('سُجّل طلبك على الطاولة، ويصل المطبخ بعد الدفع عند الصندوق.'),
            ]);
            const SALT = @js($saltIco);
            const LOGO = @js($logo), BRAND = @js($brand), TAGS = @js($tags), SHOW = @js($show), BADGES = @js($d['badges']), ALG = @js($allergens), ADD_DIRECT = @js($d['add_button'] === 'add' && $ordering);
            const F = @js(['alerts' => __('الحساسية'), 'facts' => __('الحقائق الغذائية'), 'contains' => __('يحتوي على مسببات الحساسية التالية'), 'per' => $retail ? __('لكل 100 غ أو مل') : __('لكل حصة'),
                'caf' => __(':n ملغ كافيين'), 'salt' => __('ملح مرتفع'), 'salt_tip' => __('يحتوي على أكثر من 5 غ ملح'),
                'energy' => __('الطاقة'), 'kcal' => __('سعرة'), 'copied' => __('نُسخ رابط الصنف'), 'one' => __('اختيار واحد'), 'upto' => __('حتى :n اختيارات'), 'exact' => __('اختر :n'),
                'range' => __('من :min إلى :max'), 'many' => __('اختيار متعدد'), 'need' => __('مطلوب'), 'opt' => __('اختياري')]);
            const G = @js(['allergens' => __('مسببات الحساسية'), 'nutrition' => __('القيمة الغذائية لكل 100 غ أو مل'), 'specs' => __('المواصفات'), 'kg' => __('كغ'), 'per_kg' => __('السعر للكيلو'),
                'step' => __('الكمية بخطوة :s'), 'limits' => __('من :min إلى :max'), 'from' => __(':min على الأقل'), 'track' => __('طلبك رقم :n — تابع حالته'), 'zone' => __('منطقة التوصيل')]);
            const SK = 'tq.' + @js($table?->qr_token ?? 'm'.$branch->menu_token), CK = SK + '.cart';
            const csrf = document.querySelector('meta[name=csrf-token]').content;
            const $ = id => document.getElementById(id);
            const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'})[c]);
            // الخيار المكرر بعدد يُعرض مرة واحدة «ماربل ×3»
            const modsText = (m, sep) => Object.values(m.reduce((a, o) => ((a[o.id] ??= {name: o.name, n: 0}).n++, a), {})).map(x => x.name + (x.n > 1 ? ' ×' + x.n : '')).join(sep);
            const money = v => (+v).toFixed(2) + ' ⃁';
            let cart = JSON.parse(localStorage.getItem(CK) || '[]').filter(l => MENU[l.id] && !MENU[l.id].out);
            const AREA = @js((bool) $table?->open_seating);
            if ($('mPlace')) $('mPlace').value = localStorage.getItem(SK + '.place') || '';
            let mine = JSON.parse(localStorage.getItem(SK) || '[]'); // [{id, kind, at}] طلبات هذا الجهاز
            let cur = null, qty = 1;
            // خطوة الكمية وحدّاها لكل صنف (الموزون بالكيلو بكسوره)، وعرضها بلا أصفار زائدة
            const Q = id => MENU[id]?.q || {step: 1, min: 1, max: null, weighed: false};
            const clampQ = (id, v) => { const q = Q(id), hi = q.max || 500; return Math.round(Math.min(hi, Math.max(q.min, Math.round(v / q.step) * q.step)) * 1000) / 1000; };
            const fmtQ = (id, v) => (+v).toLocaleString('en', {maximumFractionDigits: 3}) + (Q(id).weighed ? ' ' + G.kg : '');
            const WK = SK + '.way', ME = 'menu.me';
            let way = WAYS && WAYS[localStorage.getItem(WK)] ? localStorage.getItem(WK) : null, me = JSON.parse(localStorage.getItem(ME) || '{}'), loc = null, zone = null, mapUi = null, payAmt = null;
            const toast = t => { const el = $('mToast'); el.textContent = t; el.classList.remove('hidden'); clearTimeout(toast.t); toast.t = setTimeout(() => el.classList.add('hidden'), 3500); };
            const save = () => { localStorage.setItem(CK, JSON.stringify(cart)); localStorage.setItem(SK, JSON.stringify(mine.slice(-20))); };
            const lineSum = l => (MENU[l.id].price + l.mods.reduce((s, o) => s + o.price, 0)) * l.qty;

            // صورة الصنف المصغرة في السلة (TAS-3151)، وبلا صورة شعار المتجر أو أول حرف من اسمه
            const cartThumb = p => `<span class="grid size-14 shrink-0 place-items-center overflow-hidden rounded-xl bg-slate-100 dark:bg-slate-800" data-cart-thumb>${(p.thumb || p.img)
                ? `<img src="${esc(p.thumb || p.img)}" alt="" class="size-full object-cover" loading="lazy" decoding="async">`
                : LOGO ? `<img src="${esc(LOGO)}" alt="" class="size-full bg-white object-contain p-1.5 opacity-80" data-cart-logo>` : `<b class="text-lg text-slate-500">${esc(BRAND.slice(0, 1))}</b>`}</span>`;
            // عدّاد الكمية مكان زر + في كل بطاقة (TAS-3395)، بموضع الزر نفسه وشكله
            const STEP_POS = /^(absolute|bottom-|end-|z-|ms-auto|self-center|mt-2|w-full)/;
            const TRASH = '<svg class="size-4" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><path d="M4 7h16M10 11v6M14 11v6M5 7l1 12a2 2 0 0 0 2 2h8a2 2 0 0 0 2-2l1-12M9 7V4h6v3"/></svg>';
            document.querySelectorAll('[data-add]').forEach(a => {
                const s = document.createElement('span'), wide = a.classList.contains('w-full');
                s.dataset.step = a.dataset.add; s.style.display = 'none'; s.setAttribute('role', 'group');
                s.className = [...a.classList].filter(c => STEP_POS.test(c)).concat(['inline-flex shrink-0 items-center rounded-full bg-brand-600 text-on-brand shadow', wide ? 'h-9 justify-between px-1' : 'h-8']).join(' ');
                a.after(s);
            });
            function paintSteps(pop) {
                const has = {}; cart.forEach(l => { has[l.id] = (has[l.id] || 0) + l.qty; });
                document.querySelectorAll('[data-step]').forEach(s => {
                    const id = +s.dataset.step, n = has[id] || 0, add = s.previousElementSibling;
                    add.style.display = n ? 'none' : ''; s.style.display = n ? '' : 'none';
                    if (!n) return;
                    const lines = cart.filter(l => l.id === id), last = lines.at(-1), gone = lines.length === 1 && last.qty <= Q(id).min + 1e-9, maxed = Q(id).max && last.qty >= Q(id).max - 1e-9;
                    s.setAttribute('aria-label', MENU[id].name);
                    s.innerHTML = `<span data-dec class="grid size-8 place-items-center text-lg font-bold" role="button" aria-label="${esc(gone ? T.remove : '−')}">${gone ? TRASH : '−'}</span><b class="min-w-5 px-0.5 text-center text-sm tabular-nums" aria-live="polite">${fmtQ(id, n)}</b><span data-inc class="grid size-8 place-items-center text-lg font-bold ${maxed ? 'opacity-40' : ''}" role="button" aria-label="+">+</span>`;
                    if (pop === id) { s.classList.remove('md-pop'); void s.offsetWidth; s.classList.add('md-pop'); }
                });
                if (pop != null) document.querySelectorAll('#mCartBtn, [data-hdr-cart]').forEach(b => { b.classList.remove('md-bump'); void b.offsetWidth; b.classList.add('md-bump'); });
            }
            function paintCart(pop = null) {
                const n = cart.reduce((s, l) => s + l.qty, 0), sum = cart.reduce((s, l) => s + lineSum(l), 0);
                paintSteps(pop);
                const btn = $('mCartBtn'); if (!btn) return;
                if (btn.hasAttribute('data-always')) $('mSum').classList.toggle('hidden', !n); // سلة الشريط العلوي ظاهرة دائمًا، والمبلغ حين تمتلئ
                else { btn.classList.toggle('hidden', !n); btn.classList.toggle('flex', !!n); }
                $('mCount').textContent = n; $('mSum').textContent = money(sum); $('mCartSum').textContent = money(sum);
                document.querySelectorAll('[data-cart-n]').forEach(e => { e.textContent = n; e.classList.toggle('hidden', !n); });
                if (WAYS && $('mTotals')) {
                    // الرسوم بالمناطق لا تُعرف قبل تحديد الموقع (BUG-3296)
                    const zoned = (WAYS.delivery?.zones || []).length || $('fStoreZone'), sz = $('fStoreZone')?.selectedOptions[0];
                    const fee = way === 'delivery' ? (zone ? +zone.fee : sz?.value ? +sz.dataset.fee : zoned ? null : +WAYS.delivery.fee || 0) : 0;
                    $('mTotals').innerHTML = way === 'delivery' ? `<div class="flex justify-between"><dt class="text-slate-500">${esc(WT.sub)}</dt><dd class="tabular-nums">${money(sum)}</dd></div><div class="flex justify-between"><dt class="text-slate-500">${esc(WT.fee)}</dt><dd class="tabular-nums">${fee === null ? esc(WT.by_loc) : fee ? money(fee) : esc(WT.free)}</dd></div>` : '';
                    $('mCartSum').textContent = money(sum + fee);
                }
                // طرق الدفع تتبع مبلغ الطلب كاملًا (TAS-3393): ما خارج حدّي الوسيلة يظهر معطّلًا بسببه (TAS-3443)
                const amt = sum + (WAYS && way === 'delivery' ? (+(zone?.fee ?? $('fStoreZone')?.selectedOptions[0]?.dataset.fee ?? WAYS.delivery?.fee) || 0) : 0);
                if (amt !== payAmt) { payAmt = amt; paintPay(); }
                $('mLines').innerHTML = cart.map((l, i) => `<li class="flex items-start gap-3 py-2.5">${cartThumb(MENU[l.id])}
                    <div class="min-w-0 flex-1"><div class="font-semibold">${esc(MENU[l.id].name)}</div>${l.mods.length ? `<div class="text-xs text-slate-500">${esc(modsText(l.mods, @js(__('، '))))}</div>` : ''}${l.note ? `<div class="text-xs text-slate-500">${esc(l.note)}</div>` : ''}<b class="text-sm tabular-nums">${money(lineSum(l))}</b></div>
                    <div class="flex items-center rounded-lg border border-slate-300 dark:border-slate-700"><button type="button" class="size-8" data-l="${i}" data-d="-1" aria-label="${l.qty > Q(l.id).min ? '−' : T.remove}">${l.qty > Q(l.id).min ? '−' : '✕'}</button><span class="min-w-6 px-0.5 text-center text-sm font-bold tabular-nums">${fmtQ(l.id, l.qty)}</span><button type="button" class="size-8" data-l="${i}" data-d="1" aria-label="+">+</button></div>
                </li>`).join('');
            }
            $('mLines')?.addEventListener('click', e => {
                const b = e.target.closest('[data-l]'); if (!b) return;
                const l = cart[+b.dataset.l], q = Q(l.id), next = Math.round((l.qty + +b.dataset.d * q.step) * 1000) / 1000;
                if (next < q.min - 1e-9) cart.splice(+b.dataset.l, 1); else l.qty = clampQ(l.id, next);
                save(); paintCart(); if (!cart.length) $('mCart').close();
            });

            // طريقة الطلب: تظهر حقولها فقط في السلة، والشريحة أعلى القائمة تعرضها مع وقتها
            function paintWay() {
                if (!WAYS) return;
                const w = WAYS[way];
                document.querySelectorAll('[data-way-tab]').forEach(b => { const on = b.dataset.wayTab === way; b.setAttribute('aria-checked', on); b.classList.toggle('md-way-on', on); });
                // القائمة في الرأس (TAS-3442): الطريقة المختارة وأيقونتها
                document.querySelectorAll('[data-way-select]').forEach(e => { e.value = w ? way : ''; });
                document.querySelectorAll('[data-way-pick=list] [data-way-ico]').forEach(e => e.classList.toggle('hidden', e.dataset.wayIco !== (w ? way : '')));
                if ($('mWayMeta')) $('mWayMeta').textContent = w ? [w.minutes ? (way === 'delivery' ? WT.arrive_in : WT.ready_in).replace(':n', w.minutes) : '', way === 'delivery' ? w.terms.join(' · ') : ''].filter(Boolean).join(' · ') : '';
                document.querySelectorAll('[data-way-name]').forEach(e => e.textContent = w ? w.label : (e.dataset.wayEmpty || ''));
                paintWhere();
                document.querySelectorAll('#mFields [data-for]').forEach(e => e.classList.toggle('hidden', !e.dataset.for.split(' ').includes(way)));
                document.querySelectorAll('[data-way-points]').forEach(e => { e.classList.toggle('hidden', !['pickup', 'curbside'].includes(way)); e.classList.toggle('flex', ['pickup', 'curbside'].includes(way)); });
                const phoneReq = way && way !== 'dine_in';
                if ($('fPhone')) $('fPhone').required = phoneReq;
                document.querySelectorAll('[data-car]').forEach(i => { i.required = way === 'curbside' && i.hasAttribute('data-required'); });
                if ($('fAddress')) $('fAddress').required = way === 'delivery';
                paintWhen(w);
                paintPay();
                ensureMap();
                paintCart();
                if (typeof paintWho === 'function') paintWho();
            }
            // طريقة الدفع لطريقة الطلب (TAS-3389): الإلكتروني يُدفع قبل وصول الطلب، والاختيار الأخير محفوظ في الجهاز
            const PAY_ICON = {cards: '<svg class="size-5 shrink-0" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true"><rect x="2.5" y="5" width="19" height="14" rx="2"/><path d="M2.5 10h19M6 15h4"/></svg>', venue: '<svg class="size-5 shrink-0" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true"><rect x="2.5" y="6" width="19" height="12" rx="2"/><circle cx="12" cy="12" r="2.5"/></svg>'};
            // كل وسيلة صف واحد: الشعارات تغني عن الوصف، فيبقى حد المبلغ فقط (والوصف للوسيلة بلا شعار)
            const payHint = o => [o.icons ? null : o.hint, o.limit].filter(Boolean).join(' · ');
            const payFits = o => (o.min == null || payAmt + 0.005 >= o.min) && (o.max == null || payAmt - 0.005 <= o.max);
            // خارج حدود المبلغ (TAS-3443): تبقى الوسيلة ظاهرة معطّلة، وتحتها ما يضيفه العميل لتُتاح أو أن طلبه فوق حدها، وتُفعَّل وحدها حين يبلغه
            const payOff = o => payAmt === null || payFits(o) ? '' : o.min != null && payAmt + 0.005 < o.min
                ? (['tabby', 'tamara', 'mispay', 'neo', 'cards'].includes(o.key) ? WT.pay_add : WT.pay_add_to).replace(':x', money(o.min - payAmt)).replace(':m', o.label).replace(':min', money(o.min))
                : WT.pay_over.replace(':m', o.label).replace(':max', money(o.max));
            function paintPay() {
                const box = $('fPay'); if (!box) return;
                const all = WAYS?.[way]?.pay || [], opts = all.filter(o => !payOff(o)), keep = document.querySelector('[name=fPay]:checked')?.value || me.pay;
                const none = all.length > 0 && !opts.length;
                box.classList.toggle('hidden', !all.length || (all.length === 1 && all[0].key === 'venue' && !none));
                // الشعارات (icons) من الخادم كما في المتجر الإلكتروني، ونص الحد للوسيلة المحدودة
                $('fPayList').innerHTML = (none ? `<p class="bg-amber-50 px-3 py-2.5 text-sm text-amber-900 dark:bg-amber-950/40 dark:text-amber-200" data-pay-none>${esc(WT.pay_none)}</p>` : '')
                    + all.map(o => { const off = payOff(o); return `<label class="flex min-h-12 flex-wrap items-center gap-x-2.5 gap-y-1 px-3 py-2 text-sm ${off ? 'cursor-not-allowed' : 'cursor-pointer has-[:checked]:bg-slate-100 dark:has-[:checked]:bg-slate-800/70'}" data-pay-row="${esc(o.key)}"${off ? ' data-pay-off' : ''}><input type="radio" name="fPay" value="${esc(o.key)}" class="size-4 shrink-0"${off ? ' disabled' : ''}><span class="flex min-w-0 flex-1 items-center gap-2.5 ${off ? 'opacity-50' : ''}"><span class="flex min-w-0 flex-1 items-baseline gap-1.5"><b class="max-w-full shrink-0 truncate">${esc(o.label)}</b>${payHint(o) && !off ? `<span class="truncate text-xs text-slate-500">${esc(payHint(o))}</span>` : ''}</span>${o.icons ? `<span class="shrink-0">${o.icons}</span>` : PAY_ICON[o.key] || ''}</span>${off ? `<span class="basis-full ps-[1.625rem] text-xs font-semibold text-slate-700 dark:text-slate-300" data-pay-why>${esc(off)}</span>` : ''}</label>`; }).join('');
                const pick = opts.find(o => o.key === keep) || opts.find(o => o.default) || opts[0];
                if (pick) document.querySelector(`[name=fPay][value="${pick.key}"]`).checked = true;
                payNote();
            }
            const SEND = $('mSendLabel')?.textContent;
            function payNote() {
                const o = (WAYS?.[way]?.pay || []).find(x => x.key === document.querySelector('[name=fPay]:checked')?.value), online = o && o.key !== 'venue';
                if ($('mSendLabel')) $('mSendLabel').textContent = online ? WT.pay_send : SEND;
                if ($('mPayNote')) $('mPayNote').textContent = online ? WT.pay_now : o ? o.label + '.' : '';
            }
            $('fPayList')?.addEventListener('change', payNote);
            // الخريطة تُنشأ والسلة مفتوحة (في عنصر مخفي تكون بلا أبعاد)
            function ensureMap() {
                if (!$('fMap') || !window.menuMap || !$('mAddr')?.open) return;
                setTimeout(() => { mapUi ??= window.menuMap($('fMap'), {shop: SHOP, zones: WAYS.delivery.zones, start: loc ? [loc.lat, loc.lng] : null, search: $('mAddr').querySelector('[data-map-search]')}, pickLoc); mapUi.resize(); }, 60);
            }
            // العنوان أولًا (TAS-3122): نافذة الموقع عند اختيار التوصيل، والموقع يُحفظ على الجهاز، ثم يعود الزبون إلى ما كان فيه
            const LK = 'menu.loc.' + SK;
            function where(then) {
                if (!$('mAddr')) return then?.();
                $('mAddr').dataset.then = then ? '1' : ''; where.then = then;
                $('mAddr').showModal(); ensureMap();
            }
            $('fAddrOk')?.addEventListener('click', () => {
                if (!zone) return;
                localStorage.setItem(LK, JSON.stringify(loc)); $('mAddr').close();
                const t = where.then; where.then = null; t?.();
            });
            // نص الموقع المختار: في شريط الطرق أعلى القائمة وفي السلة
            function paintWhere() {
                // الشريط بالمنطقة والرسوم فقط (الحد الأدنى في السطر فوقه، فلا يُقص على الجوال)، والسلة بالحد الأدنى أيضًا
                const b = $('mWhere'), bar = !loc ? WT.where_none : zone ? WT.where_zone.replace(':z', zone.name) + ' · ' + (+zone.fee ? WT.fee + ' ' + money(zone.fee) : WT.free) : WT.out_short;
                const txt = bar + (zone && +zone.min ? ' · ' + WT.min_short.replace(':m', money(zone.min)) : '');
                if (b) { b.hidden = way !== 'delivery'; b.innerHTML = `<svg class="size-4 shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path d="M12 21s-7-6.2-7-11a7 7 0 1114 0c0 4.8-7 11-7 11z"/><circle cx="12" cy="10" r="2.5"/></svg><span class="truncate ${loc && !zone ? 'font-semibold text-rose-600' : ''}">${esc(bar)}</span><b class="shrink-0">${esc(loc ? WT.change : WT.set)}</b>`; }
                if ($('fWhere')) { $('fWhere').textContent = txt; $('fWhere').classList.toggle('text-rose-600', !!loc && !zone); }
                if ($('fAddrOk')) $('fAddrOk').disabled = !zone;
            }
            // الموعد: «في أقرب وقت» في ساعات العمل فقط، و«مجدول» من مواعيد الطريقة (يوم ثم وقت)
            function paintWhen(w) {
                const box = $('fWhenBox'); if (!box) return;
                const slots = w?.slots || [], sched = w && w.timing !== 'now' && slots.length;
                box.classList.toggle('hidden', !w || (w.timing === 'now' && w.now));
                const nowR = box.querySelector('[value=now]'), schR = box.querySelector('[value=scheduled]');
                nowR.disabled = !w?.now; schR.disabled = !sched;
                nowR.closest('label').classList.toggle('hidden', w?.timing === 'scheduled');
                schR.closest('label').classList.toggle('hidden', !w || w.timing === 'now');
                if (!w?.now && sched) schR.checked = true; else if (!schR.checked || !sched) nowR.checked = !!w?.now;
                const note = $('fWhenNote');
                note.textContent = w && !w.now && w.timing !== 'scheduled' ? (w.next ? WT.closed.replace(':t', w.next) : WT.closed_none) : '';
                note.classList.toggle('hidden', !note.textContent);
                // التقويم من أول يوم فيه موعد حتى آخر يوم يسمح به المطعم، والأيام الأولى محمّلة وما بعدها يُطلب بيومه
                const day = $('fDay'), r = w?.range;
                if (r) { day.min = r.min; day.max = r.max; }
                if (!day.value || (r && (day.value < r.min || day.value > r.max))) day.value = slots[0]?.date || r?.min || '';
                $('fDayNote').dataset.upto = r ? WT.day_upto.replace(':d', r.max.split('-').reverse().join('/')).replace(':n', r.ahead) : '';
                paintTimes(w);
            }
            const dayCache = {}, dayLoading = {};
            function dayOf(w, date) {
                return (w?.slots || []).find(x => x.date === date) || dayCache[way + '|' + date];
            }
            function paintTimes(w) {
                const date = $('fDay').value, keep = $('fAt').value, note = $('fDayNote');
                let d = dayOf(w, date);
                if (d === undefined && date && URL?.slots && w?.range && date >= w.range.min && date <= w.range.max) {
                    // يوم بعد الأيام المحمّلة: مواعيده من الخادم مرة واحدة
                    note.textContent = WT.day_wait; $('fAt').innerHTML = '';
                    const k = way + '|' + date;
                    if (dayLoading[k]) return; dayLoading[k] = 1;
                    fetch(URL.slots + '?' + new URLSearchParams({way, date}), {headers: {Accept: 'application/json'}}).then(r => r.ok ? r.json() : {day: null})
                        .then(j => { dayCache[k] = j.day || null; }).catch(() => { dayCache[k] = null; }).finally(() => { if ($('fDay').value === date) paintTimes(WAYS[way]); });
                } else {
                    d = d || null;
                    $('fAt').innerHTML = (d?.slots || []).map(x => `<option value="${esc(x.at)}">${esc(x.label || x.time)}</option>`).join('');
                    if (d?.slots.some(x => x.at === keep)) $('fAt').value = keep;
                    note.textContent = [d ? d.label : (date ? WT.day_none : ''), note.dataset.upto].filter(Boolean).join(' · ');
                    note.classList.toggle('text-rose-600', !d && !!date);
                }
                $('fAtBox').classList.toggle('hidden', !document.querySelector('[name=fWhen][value=scheduled]').checked);
            }
            $('fDay')?.addEventListener('change', () => paintTimes(WAYS[way]));
            $('fStoreZone')?.addEventListener('change', () => paintCart());
            document.querySelectorAll('[name=fWhen]').forEach(r => r.addEventListener('change', () => paintTimes(WAYS[way])));
            // موقع الزبون: المنطقة ورسومها تظهر فورًا، والخادم يتحقق مرة أخرى
            function pickLoc(lat, lng) {
                loc = {lat, lng};
                const zs = WAYS?.delivery?.zones || [];
                if (zs.length && window.menuZone) {
                    zone = window.menuZone(SHOP, zs, lat, lng);
                    $('fZone').textContent = zone ? WT.zone.replace(':z', zone.name) + ' · ' + (+zone.fee ? WT.fee + ' ' + money(zone.fee) : WT.free) : WT.out;
                    $('fZone').classList.toggle('text-rose-600', !zone); $('fZone').classList.toggle('font-semibold', !zone);
                }
                paintWhere(); paintCart();
            }
            // العناوين المحفوظة على الجهاز (TAS-3122): {key, label, address, landmark, lat, lng}، واحد لكل اسم (البيت، العمل، آخر)
            const AK = 'menu.addresses';
            let addrs = JSON.parse(localStorage.getItem(AK) || '[]');
            // العميل المسجّل (BUG-4427): العناوين في حسابه فتظهر من أي جهاز، والضيف على الجهاز. addrSeen = معرّفات آخر قائمة من الخادم لمعرفة المحذوف
            const ADDR_URL = @js($acct ? route('branch.menu.account.addresses', $branch->menuKey(), false) : null);
            let addrServer = false, addrSeen = [];
            const addrMax = () => addrServer ? 20 : 6;
            function storeAddrs() {
                if (!addrServer) return localStorage.setItem(AK, JSON.stringify(addrs));
                const ids = new Set(addrs.map(a => a.id).filter(Boolean)), removed = addrSeen.filter(id => !ids.has(id));
                post(ADDR_URL, {addresses: addrs.map(({id, key, address, landmark, lat, lng}) => ({id: id || null, key, address, landmark: landmark || null, lat: lat ?? null, lng: lng ?? null})), removed})
                    .then(d => { addrs = d.addresses || []; addrSeen = addrs.map(a => a.id); paintAddrs(); if ($('mAcct')?.open) paintAcct(); })
                    .catch(err => toast(err.message));
            }
            function acctAddrs(d) {
                if (d?.customer && Array.isArray(d.addresses) && ADDR_URL) {
                    addrServer = true; addrs = d.addresses; addrSeen = addrs.map(a => a.id);
                    // عناوين هذا الجهاز قبل الدخول تنتقل إلى الحساب مرة واحدة (بلا تكرار البيت ومكان العمل)
                    const local = JSON.parse(localStorage.getItem(AK) || '[]');
                    if (local.length) {
                        localStorage.removeItem(AK);
                        const known = new Set(addrs.map(a => a.address)), kinds = new Set(addrs.map(a => a.key).filter(k => k !== 'other'));
                        const add = local.filter(a => a.address && !known.has(a.address) && !kinds.has(a.key)).map(({key, label, address, landmark, lat, lng}) => ({key, label, address, landmark, lat, lng}));
                        if (add.length) { addrs = [...addrs, ...add].slice(0, 20); storeAddrs(); }
                    }
                } else if (addrServer) { addrServer = false; addrSeen = []; addrs = JSON.parse(localStorage.getItem(AK) || '[]'); }
                paintAddrs();
            }
            function paintAddrs() {
                const box = $('fAddrs'); if (!box) return;
                box.innerHTML = addrs.map((a, i) => `<span class="inline-flex items-center rounded-full border border-slate-300 text-sm dark:border-slate-700"><button type="button" class="max-w-56 truncate py-1.5 ps-3 pe-1 font-semibold" data-addr="${i}" title="${esc(a.address)}">${esc(a.label)} <span class="font-normal text-slate-500">· ${naPin()} <bdi>${esc(a.address)}</bdi></span></button><button type="button" class="grid size-7 place-items-center rounded-full text-slate-400 hover:text-rose-600" data-addr-del="${i}" aria-label="${esc(WT.addr_del.replace(':a', a.label))}">✕</button></span>`).join('');
            }
            $('fAddrs')?.addEventListener('click', e => {
                const del = e.target.closest('[data-addr-del]'), use = e.target.closest('[data-addr]');
                if (del) { addrs.splice(+del.dataset.addrDel, 1); storeAddrs(); return paintAddrs(); }
                if (!use) return;
                const a = addrs[+use.dataset.addr];
                $('fAddress').value = a.address || ''; $('fLandmark').value = a.landmark || '';
                document.querySelectorAll('[name=fSaveAs]').forEach(c => { c.checked = false; });
                if (a.lat != null) mapUi ? mapUi.go(a.lat, a.lng) : pickLoc(a.lat, a.lng);
            });
            // «احفظ باسم» اختيار واحد أو لا شيء
            document.querySelectorAll('[name=fSaveAs]').forEach(c => c.addEventListener('change', () => { if (c.checked) document.querySelectorAll('[name=fSaveAs]').forEach(o => { if (o !== c) o.checked = false; }); }));
            function keepAddr() {
                const c = document.querySelector('[name=fSaveAs]:checked'), address = ($('fAddress')?.value || '').trim();
                if (!c || !address) return;
                addrs = [{key: c.value, label: c.dataset.label, address, landmark: ($('fLandmark')?.value || '').trim(), lat: loc?.lat ?? null, lng: loc?.lng ?? null}, ...addrs.filter(a => a.key !== c.value || c.value === 'other' && a.address !== address)].slice(0, addrMax());
                storeAddrs(); c.checked = false; paintAddrs();
            }
            paintAddrs();
            document.querySelectorAll('[name=fFor]').forEach(r => r.addEventListener('change', () => { $('fGiftBox').classList.toggle('hidden', !$('fGift').checked); if ($('fGift').checked) $('fGiftName').focus(); }));
            window.toast ??= toast; // شريط البحث في الخريطة (place-picker) ينبّه بها

            // طرق الطلب أعلى القائمة (TAS-3046)
            document.querySelectorAll('[data-way-tab]').forEach(b => b.addEventListener('click', () => { if (!WAYS?.[b.dataset.wayTab]) return; way = b.dataset.wayTab; localStorage.setItem(WK, way); paintWay(); if (way === 'delivery' && !zone) where(); }));
            document.querySelectorAll('[data-way-select]').forEach(e => e.addEventListener('change', () => { if (!WAYS?.[e.value]) return; way = e.value; localStorage.setItem(WK, way); paintWay(); if (way === 'delivery' && !zone) where(); }));
            // مواقع الاستلام (TAS-3234): النقطة المختارة تُحفظ على الجهاز، وتُختار في السلة، ومن نافذة الطريقة تختار الاستلام أيضًا
            (() => {
                const dlg = $('mPoints'); if (!dlg) return;
                const PK = 'menu-point-' + @js($branch->id);
                const mark = id => { dlg.querySelectorAll('[data-point-card]').forEach(c => c.toggleAttribute('data-on', c.dataset.pointCard === id));
                    // دبوس النقطة المختارة أبرز على الخريطة (TAS-3396)
                    const pm = dlg.querySelector('[data-points-map]'); if (pm) { pm.dataset.selected = id; pm.dispatchEvent(new CustomEvent('points-select', { detail: id })); } const r = document.querySelector(`[name=fPlace][value="p:${id}"]`); if (r) r.checked = true; };
                const saved = localStorage.getItem(PK); if (saved && dlg.querySelector(`[data-point-card="${saved}"]`)) mark(saved);
                document.querySelectorAll('[data-points-open]').forEach(b => b.addEventListener('click', () => { mark(document.querySelector('[name=fPlace]:checked')?.value?.slice(2) || saved || ''); dlg.showModal(); }));
                dlg.addEventListener('point', e => { mark(e.detail); dlg.querySelector(`[data-point-card="${e.detail}"]`)?.scrollIntoView({ behavior: 'smooth', block: 'nearest' }); });
                document.querySelectorAll('[name=fPlace]').forEach(r => r.addEventListener('change', () => r.value.startsWith('p:') && localStorage.setItem(PK, r.value.slice(2))));
                dlg.querySelectorAll('[data-point-pick]').forEach(b => b.addEventListener('click', () => {
                    const id = b.dataset.pointPick; mark(id); localStorage.setItem(PK, id); dlg.close();
                    if ($('mWay')?.open) document.querySelector(`[data-way=${WAYS.pickup ? 'pickup' : 'curbside'}]`)?.click();
                    else if (!['pickup', 'curbside'].includes(way) && WAYS) { way = WAYS.pickup ? 'pickup' : 'curbside'; localStorage.setItem(WK, way); paintWay(); }
                    toast(@js(__('ستستلم طلبك من «:p».')).replace(':p', '\u2068' + b.closest('[data-point-card]').querySelector('b').textContent + '\u2069'));
                }));
            })();
            document.querySelectorAll('[data-way]').forEach(b => b.addEventListener('click', () => {
                way = b.dataset.way; localStorage.setItem(WK, way); $('mWay').close(); paintWay();
                const back = $('mCart')?.dataset.reopen ? () => { delete $('mCart').dataset.reopen; $('mCart').showModal(); } : null;
                way === 'delivery' && !zone && $('mAddr') ? where(back) : back?.();
            }));
            if (WAYS) {
                const fill = {fName: me.name, fPhone: me.phone, fCar: me.car, fColor: me.color, fPlate: me.plate, fAddress: addrs[0]?.address || me.address, fLandmark: addrs[0] ? addrs[0].landmark : me.landmark}; // العنوان الافتراضي أولًا (TAS-3408)
                Object.entries(fill).forEach(([id, v]) => { if ($(id) && v) $(id).value = v; });
                $('fLoc')?.addEventListener('click', () => {
                    if (!navigator.geolocation) return toast(WT.loc_err);
                    navigator.geolocation.getCurrentPosition(p => { mapUi ? mapUi.go(p.coords.latitude, p.coords.longitude) : pickLoc(p.coords.latitude, p.coords.longitude); $('fLoc').textContent = WT.loc; }, () => toast(WT.loc_err), {enableHighAccuracy: true, timeout: 10000});
                });
            }

            // نافذة الصنف: كل مجموعة إضافات بخياراتها (واحد فقط = اختيار واحد، وإلا مربعات)
            function openItem(id) {
                cur = MENU[id]; qty = Q(cur.id).min;
                $('mItemName').textContent = $('mItemBarName').textContent = cur.card || cur.name; $('mItemDesc').textContent = cur.desc || '';
                $('mPrepBtn').hidden = !cur.prep; if (cur.prep) $('mPrepBtn').lastElementChild.textContent = window.prepStory?.label(cur.prep) || '';
                $('mItemTags').innerHTML = (cur.tags || []).filter(t => BADGES[['new', 'spicy'].includes(t) ? t : 'other']).map(t => `<span class="rounded-full border border-slate-300 px-2 py-0.5 text-[11px] font-bold dark:border-slate-600">${esc(TAGS[t])}</span>`).join('');
                if ($('mViewHint')) $('mViewHint').textContent = cur.out ? T.out : T.ask;
                $('mNote').value = ''; noteShow(false); $('mItemErr').classList.add('hidden');
                $('mNav').innerHTML = '';
                paintMedia(); paintFacts(); paintInfo(); paintOpts(); paintMods(); paintRel(); paintNav();
                $('mItemMain').classList.toggle('hidden', !cur.mods.length && !cur.opts && !$('mCartBtn') && !$('mRel').innerHTML && !$('mInfo').innerHTML); // العرض فقط بلا خيارات ولا تفاصيل (الحجم والمسببات والقيمة الغذائية تظهر في العرض أيضًا)
                paintItem(); paintNa(); $('mItemBody').scrollTop = 0; if (!$('mItem').open) $('mItem').showModal(); barStick();
            }
            // صف الملاحظة (TAS-3428): يفتح الحقل ويركّز عليه، و«تم» يطويه ويعرض الملاحظة مختصرة، و«حذف» يمسحها
            function noteShow(open) {
                const v = $('mNote').value.trim();
                $('mNoteBox').classList.toggle('hidden', !open); $('mNoteBtn').setAttribute('aria-expanded', open ? 'true' : 'false');
                $('mNoteLbl').textContent = v ? T.note_edit : T.note_add; $('mNoteVal').textContent = v; $('mNoteVal').classList.toggle('hidden', !v || open);
                $('mNoteLeft').textContent = $('mNote').value.length + ' / 120';
                if (open) $('mNote').focus();
            }
            $('mNoteBtn').addEventListener('click', () => noteShow($('mNoteBox').classList.contains('hidden')));
            $('mNoteDone').addEventListener('click', () => noteShow(false));
            $('mNoteClear').addEventListener('click', () => { $('mNote').value = ''; noteShow(false); });
            $('mNote').addEventListener('input', () => { $('mNoteLeft').textContent = $('mNote').value.length + ' / 120'; });
            // «غير متاح حاليًا» (TAS-3409): موعد العودة إن حُدد، و«نبّهني عند الإتاحة» بدل الإضافة إلى السلة
            const NURL = @js(route('branch.menu.account.notify', $branch->menuKey(), false));
            function paintNa() {
                const na = cur.out && cur.na;
                $('mBuy').classList.toggle('hidden', !!na); $('mNa').classList.toggle('hidden', !na); $('mItemNa').classList.toggle('hidden', !na);
                $('mNoteRow').style.display = na || cur.note === false ? 'none' : ''; // لا ملاحظة لصنف لا يُطلب، ولا لصنف أوقف التاجر ملاحظته (TAS-3428)
                if (na && !$('mRel').innerHTML && !$('mInfo').innerHTML) $('mItemMain').classList.add('hidden');
                if (!na) return;
                $('mItemNa').textContent = cur.na.back ? T.na_back.replace(':d', cur.na.back) : T.na;
                $('mNaPhone').value = ''; $('mNaPhone').classList.toggle('hidden', !!(typeof acc !== 'undefined' && acc?.customer?.phone));
            }
            $('mNaBtn').addEventListener('click', async () => {
                const phone = $('mNaPhone').classList.contains('hidden') ? null : $('mNaPhone').value.trim();
                if (phone === '') { $('mNaPhone').focus(); return toast(T.na_phone); }
                $('mNaBtn').disabled = true;
                try { const d = await post(NURL, {product_id: cur.id, phone}); $('mItem').close(); toast(d.message); } catch (e) { toast(e.message); } finally { $('mNaBtn').disabled = false; }
            });
            // خيارات الشراء (TAS-3046): اختيار واحد إجباري، لكل خيار اسمه ووصفه وسعره، والنافد معطّل
            function paintOpts() {
                $('mOpts').innerHTML = cur.opts ? `<fieldset data-sec="opt" class="scroll-mt-16"><legend class="mb-1.5 flex w-full items-center justify-between text-sm font-bold"><span>${esc(cur.otitle || T.opt_title)}</span><span class="text-xs font-normal text-slate-500">${T.req} · ${T.one}</span></legend><div class="space-y-1.5">
                    ${cur.opts.map(o => `<label class="flex cursor-pointer items-center gap-3 rounded-xl border border-slate-200 px-3 py-2.5 has-[:checked]:border-slate-900 has-[:disabled]:cursor-default has-[:disabled]:opacity-50 dark:border-slate-700 dark:has-[:checked]:border-white"><input type="radio" name="opt" value="${o.id}" ${o.id === cur.id ? 'checked' : ''} ${o.out ? 'disabled' : ''} class="md-pick"><span class="min-w-0 flex-1"><span class="block font-semibold">${esc(o.name)}</span>${o.desc ? `<span class="block text-xs text-slate-500">${esc(o.desc)}</span>` : ''}</span><b class="shrink-0 text-sm tabular-nums">${o.out ? esc(T.out) : money(o.price)}</b></label>`).join('')}</div></fieldset>` : '';
            }
            $('mOpts').addEventListener('change', e => {
                if (e.target.name !== 'opt') return;
                const keep = cur.mods.flatMap(selIds).map(String);
                cur = MENU[+e.target.value]; qty = clampQ(cur.id, qty);
                paintMods(keep); paintMedia(); paintInfo(); paintRel(); paintItem(); paintNav();
            });
            // شريط الأقسام: قسم لكل اختيار (الحجم ثم كل مجموعة إضافات) حين تكون قسمين فأكثر
            const navSecs = () => [...(cur.opts ? [{id: 'opt', name: cur.otitle || T.opt_title, min: 1}] : []), ...cur.mods.map(g => ({id: 'g' + g.id, name: g.name, min: g.min, max: g.max}))];
            const secCount = id => id === 'opt' ? 1 : selIds(cur.mods.find(g => 'g' + g.id === id) || {id: 0}).length;
            function paintNav() {
                const secs = navSecs(), on = $('mNav').querySelector('[aria-current=true]')?.dataset.nav;
                $('mNav').innerHTML = secs.length > 1 ? secs.map((s, k) => {
                    const n = secCount(s.id), ok = n >= s.min && (!s.max || n <= s.max), full = ok && (s.min > 0 || n > 0);
                    return `<button type="button" data-nav="${s.id}" aria-current="${(on ? on === s.id : !k) ? 'true' : 'false'}" class="flex w-full shrink-0 items-start gap-1.5 rounded-lg px-2 py-1.5 text-start text-xs leading-snug text-slate-600 aria-[current=true]:bg-slate-100 aria-[current=true]:font-bold aria-[current=true]:text-slate-900 max-[360px]:w-auto dark:text-slate-300 dark:aria-[current=true]:bg-slate-800 dark:aria-[current=true]:text-white">
                        <span class="min-w-0 flex-1 break-words">${esc(s.name)}${!full && s.min ? `<span class="mt-0.5 block w-fit rounded-full border border-current px-1.5 text-[10px] font-semibold leading-4">${esc(T.req)}</span>` : ''}</span>${full ? `<span class="grid size-4 shrink-0 place-items-center rounded-full bg-slate-900 text-[10px] text-white dark:bg-white dark:text-slate-900" aria-label="${esc(T.done)}">✓</span>` : ''}</button>`;
                }).join('') : '';
                $('mResetBar').innerHTML = secs.length ? `<button type="button" id="mReset" class="text-xs font-semibold text-slate-500 underline-offset-2 hover:underline">↺ ${esc(T.reset)}</button>` : '';
            }
            $('mNav').addEventListener('click', e => {
                const b = e.target.closest('[data-nav]'), sec = b && $('mItemBody').querySelector(`[data-sec="${b.dataset.nav}"]`);
                if (!sec) return;
                $('mNav').querySelectorAll('[data-nav]').forEach(x => x.setAttribute('aria-current', x === b ? 'true' : 'false'));
                navLock = Date.now(); sec.scrollIntoView({block: 'start', behavior: 'smooth'});
            });
            // التمرير يحدّث القسم النشط (إلا لحظة الانتقال بالضغط)
            let navLock = 0;
            // الاسم يثبت في الشريط العلوي متى مرّ تحته
            const barStick = () => $('mItemBar').toggleAttribute('data-stuck', $('mItemName').getBoundingClientRect().bottom < $('mItemBar').getBoundingClientRect().bottom);
            $('mItemBody').addEventListener('scroll', barStick, {passive: true});
            $('mItemBody').addEventListener('scroll', () => {
                if (!$('mNav').children.length || Date.now() - navLock < 600) return;
                const top = $('mItemBody').getBoundingClientRect().top + 24, secs = [...$('mItemBody').querySelectorAll('[data-sec]')];
                const body = $('mItemBody'), end = body.scrollTop + body.clientHeight >= body.scrollHeight - 4;
                const act = end ? secs[secs.length - 1] : secs.filter(s => s.getBoundingClientRect().top <= top).pop() || secs[0];
                $('mNav').querySelectorAll('[data-nav]').forEach(x => { const on = x.dataset.nav === act?.dataset.sec; x.setAttribute('aria-current', on ? 'true' : 'false'); if (on) x.scrollIntoView({block: 'nearest', inline: 'nearest'}); });
            }, {passive: true});
            // «إعادة تعيين»: الحجم الأول المتاح والإضافات الافتراضية والكمية الدنيا
            $('mResetBar').addEventListener('click', e => {
                if (!e.target.closest('#mReset')) return;
                const first = (cur.opts || []).find(o => !o.out) || null;
                if (first && first.id !== cur.id) cur = MENU[first.id];
                qty = Q(cur.id).min;
                paintOpts(); paintMods(); paintMedia(); paintInfo(); paintRel(); paintItem(); paintNav();
                $('mItemErr').classList.add('hidden'); $('mItemBody').scrollTo({top: 0, behavior: 'smooth'});
            });
            // الإضافات: كل مجموعة بخياراتها، وما اختاره الزبون يبقى عند تبديل خيار الشراء إن وُجد فيه.
            // الراديو للمجموعة الإجبارية بخيار واحد فقط، والاختيارية مربعات تُلغى (BUG-4005)
            function paintMods(keep = null) {
                // رأس المجموعة (TAS-3642): الاسم ونوع الاختيار تحته، وشارة «مطلوب» أو «اختياري»، والخيارات بخطوط فاصلة
                const kind = g => g.max === 1 && !g.qty ? F.one : g.max && g.min === g.max ? F.exact.replace(':n', g.max) : g.max ? (g.min > 1 ? F.range.replace(':min', g.min).replace(':max', g.max) : F.upto.replace(':n', g.max)) : F.many;
                const head = g => `<legend class="mb-1 flex w-full items-start justify-between gap-3"><span class="min-w-0"><span class="block text-base font-bold leading-snug">${esc(g.name)}</span><span class="block text-xs text-slate-500 dark:text-slate-400">${esc(kind(g))}</span></span>${g.min
                    ? `<span class="inline-flex shrink-0 items-center gap-1 rounded-full bg-slate-100 px-2.5 py-1 text-xs font-bold dark:bg-slate-800"><svg class="size-3.5" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M12 2a10 10 0 1 0 0 20 10 10 0 0 0 0-20Zm-1 5h2v7h-2Zm0 9h2v2h-2Z"/></svg>${esc(F.need)}</span>`
                    : `<span class="shrink-0 rounded-full px-2.5 py-1 text-xs text-slate-500 dark:text-slate-400">${esc(F.opt)}</span>`}</legend>`;
                $('mMods').innerHTML = cur.mods.map(g => {
                    const single = g.max === 1 && !g.qty, radio = single && g.min > 0;
                    // التكرار بعدد (TAS-3640): − والعدد و+ لكل خيار، وعدّاد «اخترت 4 من 6» يمنع الإضافة حتى يكتمل الحد الأدنى
                    if (g.qty) return `<fieldset data-g="${g.id}" data-sec="g${g.id}" data-qty class="scroll-mt-16">${head(g)}
                        <div data-qc class="mb-1 px-2 text-xs font-semibold tabular-nums text-slate-600 dark:text-slate-300" aria-live="polite"></div>
                        ${g.options.map(o => { const n = keep ? keep.filter(k => k === String(o.id)).length : o.def ? 1 : 0; return `<div data-mo="${o.id}" class="flex min-h-12 items-center gap-3 rounded-xl px-2 py-1.5 data-[on]:bg-slate-100 dark:data-[on]:bg-slate-800/70"><span class="md-tick" aria-hidden="true"><svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"><path d="m5 12.5 4.5 4.5L19 7.5"/></svg></span>${o.img ? `<img src="${esc(o.img)}" alt="" loading="lazy" class="size-11 shrink-0 rounded-lg object-cover">` : ''}<span class="min-w-0 flex-1">${esc(o.name)}${o.price ? ` <span class="text-sm tabular-nums text-slate-500">+${money(o.price)}</span>` : ''}</span>
                            <button type="button" data-step="-1" class="grid size-9 place-items-center rounded-full border border-slate-300 text-lg font-bold disabled:hidden data-[trash]:border-red-200 data-[trash]:bg-red-50 data-[trash]:text-red-600 dark:border-slate-600 dark:data-[trash]:border-red-900 dark:data-[trash]:bg-red-950/50 dark:data-[trash]:text-red-400"><span data-minus aria-hidden="true">−</span><svg data-bin class="hidden size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 6h18M8 6V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2m3 0v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6M10 11v6M14 11v6"/></svg></button><output class="w-6 text-center font-bold tabular-nums [[data-mo]:not([data-on])_&]:hidden">${n}</output><button type="button" data-step="1" class="grid size-9 place-items-center rounded-full border border-slate-300 text-lg font-bold disabled:opacity-30 dark:border-slate-600" aria-label="${esc(T.inc)} ${esc(o.name)}">+</button></div>`; }).join('')}</fieldset>`;
                    return `<fieldset data-g="${g.id}" data-sec="g${g.id}" class="scroll-mt-16">${head(g)}
                        <div class="divide-y divide-slate-100 dark:divide-slate-800">${g.options.map(o => `<label class="flex min-h-12 cursor-pointer items-center gap-3 rounded-xl px-2 py-2 has-[:checked]:bg-slate-100 has-[:disabled]:cursor-default has-[:disabled]:opacity-50 dark:has-[:checked]:bg-slate-800/70"><input type="${radio ? 'radio' : 'checkbox'}" name="g${g.id}" value="${o.id}" ${(keep ? keep.includes(String(o.id)) : o.def) ? 'checked' : ''} class="sr-only"><span class="md-tick" aria-hidden="true"><svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"><path d="m5 12.5 4.5 4.5L19 7.5"/></svg></span>${o.img ? `<img src="${esc(o.img)}" alt="" loading="lazy" class="size-11 shrink-0 rounded-lg object-cover">` : ''}<span class="flex-1">${esc(o.name)}</span>${o.price ? `<span class="text-sm tabular-nums text-slate-500">+${money(o.price)}</span>` : ''}</label>`).join('')}</div></fieldset>`;
                }).join('');
                cur.mods.forEach(g => g.qty ? qtyMods(g) : limitMods(g));
            }
            // الخيارات المختارة في مجموعة: المكرر بعدده
            const selIds = g => g.qty
                ? [...$('mMods').querySelectorAll(`[data-g="${g.id}"] [data-mo]`)].flatMap(r => Array(+r.querySelector('output').value).fill(+r.dataset.mo))
                : [...$('mMods').querySelectorAll(`[name=g${g.id}]:checked`)].map(i => +i.value);
            // عدّاد مجموعة التكرار، و+ يتعطل عند حد المجموعة أو حد الخيار
            function qtyMods(g) {
                const fs = $('mMods').querySelector(`[data-g="${g.id}"]`), n = selIds(g).length;
                fs?.querySelectorAll('[data-mo]').forEach(r => { const o = g.options.find(x => x.id === +r.dataset.mo), v = +r.querySelector('output').value;
                    // − يختفي بلا عدد، ويصير سلة حذف حمراء عند الواحد (TAS-3645)
                    const m = r.querySelector('[data-step="-1"]'); m.disabled = !v; m.toggleAttribute('data-trash', v === 1);
                    m.querySelector('[data-minus]').classList.toggle('hidden', v === 1); m.querySelector('[data-bin]').classList.toggle('hidden', v !== 1);
                    m.setAttribute('aria-label', `${v === 1 ? T.remove : T.dec} ${o.name}`);
                    r.querySelector('[data-step="1"]').disabled = !!((g.max && n >= g.max) || (o.max && v >= o.max)); r.toggleAttribute('data-on', v > 0); });
                if (fs) fs.querySelector('[data-qc]').textContent = (g.max ? T.picked_of.replace(':max', g.max) : T.picked_n).replace(':n', n);
            }
            $('mMods').addEventListener('click', e => {
                const b = e.target.closest('[data-step]'); if (!b || b.disabled) return;
                const out = b.closest('[data-mo]').querySelector('output'), g = cur.mods.find(m => m.id === +b.closest('[data-g]').dataset.g);
                out.value = Math.max(0, +out.value + +b.dataset.step);
                qtyMods(g); $('mItemErr').classList.add('hidden'); paintItem(); paintNav();
            });
            // حد المجموعة: بخيار واحد يحل الجديد محل السابق، وبأكثر تُقفل البقية عند بلوغ الحد
            function limitMods(g, changed = null) {
                const boxes = [...$('mMods').querySelectorAll(`input[type=checkbox][name=g${g.id}]`)];
                if (!boxes.length || !g.max) return;
                if (g.max === 1) { if (changed?.checked) boxes.forEach(b => b !== changed && (b.checked = false)); return; }
                const full = boxes.filter(b => b.checked).length >= g.max;
                boxes.forEach(b => b.disabled = full && !b.checked);
            }
            // المعرض (TAS-3125): الفيديو أولًا إن وُجد ثم الصور، شرائح تُسحب والنقطة الحالية تتبع السحب، والصورة تفتح بملء الشاشة
            let media = [], gT, zTap = 0;
            const sIdx = el => Math.round(Math.abs(el.scrollLeft) / (el.clientWidth || 1));
            const sGo = (el, i, now) => el.scrollTo({left: (getComputedStyle(el).direction === 'rtl' ? -1 : 1) * i * el.clientWidth, behavior: now ? 'instant' : 'smooth'});
            const sStep = (el, d) => sGo(el, Math.max(0, Math.min(el.children.length - 1, sIdx(el) + d)));
            function paintMedia() {
                media = SHOW.images ? [...(cur.video ? [{v: cur.video.url, img: cur.video.poster || cur.img}] : []), ...(cur.gallery || (cur.img ? [cur.img] : [])).map(u => ({img: u}))] : [];
                $('mGal').classList.toggle('hidden', !media.length);
                $('mItemHead').classList.toggle('pt-[4.25rem]', !media.length); // بلا صورة: الاسم تحت دائرتي الإغلاق والمشاركة
                $('mSlides').innerHTML = media.map((m, k) => `<div class="flex w-full shrink-0 snap-center justify-center">${m.v
                    ? `<video src="${esc(m.v)}" ${m.img ? `poster="${esc(m.img)}"` : ''} class="aspect-video w-full bg-black object-contain" controls muted playsinline preload="metadata"></video>`
                    : `<img src="${esc(m.img)}" alt="" data-z="${k}" class="max-h-[55dvh] w-full cursor-zoom-in object-cover" ${k ? 'loading="lazy"' : ''}>`}</div>`).join('');
                $('mGal').querySelectorAll('[data-gs]').forEach(b => b.classList.toggle('!hidden', media.length < 2));
                sGo($('mSlides'), 0, true); paintDots(0);
            }
            function paintDots(i) {
                $('mDots').innerHTML = media.length > 1 ? media.map((m, k) => `<span class="h-2 rounded-full shadow ring-1 ring-black/10 transition-all ${k === i ? 'w-5 bg-white' : 'w-2 bg-white/60'}"></span>`).join('') : '';
                [...$('mSlides').children].forEach((s, k) => k !== i && s.querySelector('video')?.pause());
            }
            $('mSlides').addEventListener('scroll', () => { clearTimeout(gT); gT = setTimeout(() => paintDots(sIdx($('mSlides'))), 60); });
            $('mGal').addEventListener('click', e => {
                const s = e.target.closest('[data-gs]'), z = e.target.closest('[data-z]');
                if (s) sStep($('mSlides'), +s.dataset.gs); else if (z) zoom(+z.dataset.z);
            });
            // بملء الشاشة: الصور بدقتها، والضغط مرتين يكبّرها 2.5 مرة عند موضع الضغط (والسحب حينها يحرّك الصورة لا الشريحة)
            function zoom(at) {
                const imgs = media.map((m, k) => ({...m, k})).filter(m => !m.v), start = Math.max(0, imgs.findIndex(m => m.k === at));
                $('zSlides').innerHTML = imgs.map(m => `<div class="flex h-full w-full shrink-0 snap-center overflow-auto" dir="ltr"><img src="${esc(m.img)}" alt="" class="m-auto size-full object-contain" draggable="false"></div>`).join('');
                $('zSlides').style.overflowX = ''; $('mZoom').querySelectorAll('[data-zs]').forEach(b => b.classList.toggle('!hidden', imgs.length < 2));
                $('mZoom').showModal(); sGo($('zSlides'), start, true); zCount();
            }
            const zCount = () => { const n = $('zSlides').children.length; $('zCount').textContent = n > 1 ? (sIdx($('zSlides')) + 1) + ' / ' + n : ''; $('zCount').parentElement.hidden = n < 2; };
            $('zSlides').addEventListener('scroll', () => { clearTimeout(gT); gT = setTimeout(zCount, 60); });
            $('mZoom').addEventListener('click', e => { const s = e.target.closest('[data-zs]'); if (s) sStep($('zSlides'), +s.dataset.zs); });
            $('zSlides').addEventListener('click', e => {
                const img = e.target.closest('img');
                if (!img) return;
                if (Date.now() - zTap > 350) { zTap = Date.now(); return; }
                zTap = 0;
                const box = img.parentElement, r = img.getBoundingClientRect(), fx = (e.clientX - r.left) / r.width, fy = (e.clientY - r.top) / r.height, on = !img.dataset.on;
                img.dataset.on = on ? '1' : ''; img.className = on ? 'm-auto max-w-none shrink-0' : 'm-auto size-full object-contain';
                img.style.width = on ? box.clientWidth * 2.5 + 'px' : '';
                $('zSlides').style.overflowX = on ? 'hidden' : '';
                if (on) { box.scrollLeft = fx * img.offsetWidth - box.clientWidth / 2; box.scrollTop = fy * img.offsetHeight - box.clientHeight / 2; }
            });
            $('mZoom').addEventListener('close', () => { $('zSlides').innerHTML = ''; });
            // الضغط على الخلفية المعتمة فوق النافذة يغلقها (TAS-3404)، إذا بدأ الضغط وانتهى عليها لا عند سحب من داخل النافذة
            document.querySelectorAll('dialog:not(#mZoom)').forEach(d => {
                let down = false;
                d.addEventListener('pointerdown', e => { down = e.target === d; });
                d.addEventListener('click', e => { if (down && e.target === d) d.close(); down = false; });
            });
            // «يُطلب معه» (TAS-3125): المكملة المتاحة في المنيو تُضاف بضغطة، وما فيه اختيار إجباري (خيار شراء أو إضافة) يُفتح
            function paintRel() {
                const list = (cur.rel || []).map(id => MENU[id]).filter(p => p && !p.out), order = !!$('mCartBtn');
                $('mRel').innerHTML = list.length ? `<p class="mb-1.5 text-sm font-bold">${esc(T.with)}</p><div class="-mx-5 flex gap-2 overflow-x-auto px-5 pb-1 [scrollbar-width:thin]">${list.map(p => `<div class="flex w-32 shrink-0 flex-col overflow-hidden rounded-xl border border-slate-200 dark:border-slate-700">
                    <button type="button" data-ro="${p.id}" class="text-start">${SHOW.images && (p.thumb || p.img) ? `<img src="${esc(p.thumb || p.img)}" alt="" class="aspect-[4/3] w-full bg-slate-100 object-cover dark:bg-slate-800" loading="lazy">` : ''}<span class="line-clamp-2 block px-2 pt-1.5 text-sm font-semibold leading-snug">${esc(p.card || p.name)}</span></button>
                    <div class="mt-auto flex items-center justify-between gap-1 px-2 pt-1 pb-2"><b class="text-sm tabular-nums">${money(p.price)}</b>${order ? `<button type="button" data-ra="${p.id}" class="grid size-7 shrink-0 place-items-center rounded-full bg-slate-900 text-white dark:bg-white dark:text-slate-900" aria-label="${esc(T.add_x.replace(':x', p.card || p.name))}">+</button>` : ''}</div></div>`).join('')}</div>` : '';
            }
            // إضافة بضغطة بالخيارات الافتراضية، وما فيه خيار شراء أو إضافة إجبارية يُفتح ليختار الزبون
            // سلة المنيو لقسم «اصنع علبتك» (TAS-4283) بواجهة سلة المتجر نفسها: الصنف بإضافاته الافتراضية وملاحظة باسم العلبة
            window.Cart = {read: () => cart, ofProduct: (c, id) => c.filter(l => l.id === +id).reduce((s, l) => s + l.qty, 0), toast,
                add: (id, k, stock, o = {}) => { const p = MENU[+id]; if (p) addLine(p.id, clampQ(p.id, k), p.mods.flatMap(g => g.options.filter(x => x.def).map(x => ({id: x.id, name: x.name, price: x.price}))), o.note || ''); }};
            $('mPrepBtn').addEventListener('click', () => window.prepStory?.open(cur));
            function quickAdd(p) {
                if (p.opts || p.mods.some(g => g.min)) return openItem(p.id);
                addLine(p.id, Q(p.id).min, p.mods.flatMap(g => g.options.filter(x => x.def).map(x => ({id: x.id, name: x.name, price: x.price}))), '');
            }
            $('mRel').addEventListener('click', e => {
                const o = e.target.closest('[data-ro]'), a = e.target.closest('[data-ra]'), p = MENU[(o || a)?.dataset.ro ?? a?.dataset.ra];
                if (!p) return;
                o ? openItem(p.id) : quickAdd(p);
            });
            // سطر المعلومات (TAS-3642): السعرات، و«تنبيهات» بمسببات الحساسية، و«الحقائق الغذائية» بجدول. كل زر يفتح لوحته تحته ويغلق الأخرى
            const ICO_I = '<svg class="size-[1.15rem] shrink-0" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="9.25"/><path d="M12 11v5.5M12 7.6v.1"/></svg>';
            function paintFacts() {
                const cal = cur.cal && SHOW.cal, nut = [...(cal && !(cur.nutrition || []).some(n => n.code === 'energy') ? [{name: F.energy, value: cur.cal, unit: F.kcal}] : []), ...(cur.nutrition || [])];
                const btn = (k, label) => `<button type="button" data-fact="${k}" aria-expanded="false" aria-controls="mFact_${k}" class="inline-flex min-h-9 items-center gap-1.5 rounded-lg font-semibold underline-offset-4 hover:underline aria-expanded:underline">${ICO_I}${esc(label)}</button>`;
                const line = [cal ? `<span class="inline-flex min-h-9 items-center gap-1.5 font-semibold"><svg class="size-[1.15rem] shrink-0" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><path d="M12 21c-3.9 0-7-2.8-7-6.6 0-2.7 1.6-4.6 3.2-6.2.3 1.6 1.1 2.7 2.3 3.2C10.3 7.6 12 4.6 14.6 3c-.3 2.7.7 4.4 2.1 6 1.3 1.4 2.3 3 2.3 5.4C19 18.2 15.9 21 12 21Z"/></svg><span class="tabular-nums">${esc((cur.cal % 100 >= 3 && cur.cal % 100 <= 10 ? T.cal3 : T.cal).replace(':n', cur.cal))}</span></span>` : '',
                    // ملصقات هيئة الغذاء (TAS-3958): الكافيين، وعلامة الملح المرتفع، وسطر حرق السعرات تحتها
                    cur.caf ? `<span class="inline-flex min-h-9 items-center gap-1.5 font-semibold" data-caf><svg class="size-[1.15rem] shrink-0" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><path d="M5 9h11v5a5 5 0 0 1-5 5h-1a5 5 0 0 1-5-5V9Z"/><path d="M16 10.5h1.5a2.5 2.5 0 0 1 0 5H16M8 3.5c-.6.8-.6 1.7 0 2.5M11.5 3.5c-.6.8-.6 1.7 0 2.5"/></svg><span class="tabular-nums">${esc(F.caf.replace(':n', cur.caf))}</span></span>` : '',
                    cur.salt ? `<span class="inline-flex min-h-7 items-center gap-1 rounded-full border border-slate-400 px-2 text-xs font-bold dark:border-slate-500" title="${esc(F.salt_tip)}" data-salt>${SALT}${esc(F.salt)}</span>` : '',
                    cur.allergens ? btn('alg', F.alerts) : '', cur.nutrition ? btn('nut', F.facts) : ''].filter(Boolean);
                const box = 'mt-2 rounded-2xl bg-slate-100 p-4 text-sm dark:bg-slate-800';
                $('mFacts').innerHTML = line.length ? `<div class="flex flex-wrap items-center gap-x-4 gap-y-1 text-sm text-slate-700 dark:text-slate-200">${line.join('')}</div>`
                    + (cal && cur.burn ? `<p class="mt-1 flex items-center gap-1.5 text-xs text-slate-500 dark:text-slate-400" data-burn><svg class="size-4 shrink-0" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><circle cx="13" cy="4" r="1.6"/><path d="m8 21 3-6 2.5 2V21M6.5 11.5 9 8l4 1 2.5 3.5H18M11 9l-1.5 6"/></svg>${esc(cur.burn)}</p>` : '')
                    + (cur.allergens ? `<div id="mFact_alg" class="${box}" hidden><p class="mb-2 font-bold">${esc(F.contains)}</p><div class="flex flex-wrap gap-1.5">${cur.allergens.map(a => `<span class="inline-flex items-center gap-1.5 rounded-full bg-white px-2.5 py-1 text-xs font-semibold dark:bg-slate-900"><span aria-hidden="true">${ALG[a]?.[1] || ''}</span>${esc(ALG[a]?.[0] || a)}</span>`).join('')}</div></div>` : '')
                    + (cur.nutrition ? `<div id="mFact_nut" class="${box}" hidden><p class="mb-1.5 flex flex-wrap items-baseline justify-between gap-x-3 font-bold"><span>${esc(F.facts)}</span><span class="text-xs font-normal text-slate-500 dark:text-slate-400">${esc(F.per)}</span></p>
                        <dl class="grid gap-x-6 min-[340px]:grid-cols-2">${nut.map(n => `<div class="flex items-baseline justify-between gap-2 border-b border-slate-200 py-1.5 dark:border-slate-700"><dt class="text-slate-600 dark:text-slate-300">${esc(n.name)} <span class="text-xs text-slate-500 dark:text-slate-400">(${esc(n.unit)})</span></dt><dd class="font-bold tabular-nums" dir="ltr">${esc(+(+n.value).toFixed(2))}</dd></div>`).join('')}</dl></div>` : '') : '';
            }
            $('mFacts').addEventListener('click', e => {
                const b = e.target.closest('[data-fact]'); if (!b) return;
                const on = b.getAttribute('aria-expanded') !== 'true';
                $('mFacts').querySelectorAll('[data-fact]').forEach(x => { const me = x === b && on; x.setAttribute('aria-expanded', me ? 'true' : 'false'); $(x.getAttribute('aria-controls')).hidden = !me; });
            });
            // المشاركة (TAS-3642): نافذة المشاركة في الجهاز، وإلا يُنسخ رابط الصنف. والرابط ‎?item=<id> يفتح المنيو على الصنف نفسه.
            // بلا text: في iOS يُنسخ النص بدل الرابط عند وجوده (TAS-3645)، والاسم يصل في العنوان ومعاينة الرابط
            const itemUrl = id => { const u = new window.URL(location.href); u.hash = ''; u.searchParams.set('item', id); return u.href; };
            function copyText(t) {
                if (navigator.clipboard && window.isSecureContext) return navigator.clipboard.writeText(t);
                const a = Object.assign(document.createElement('textarea'), {value: t, readOnly: true}); a.style.cssText = 'position:fixed;opacity:0';
                $('mItem').append(a); a.select(); const ok = document.execCommand('copy'); a.remove();
                return ok ? Promise.resolve() : Promise.reject();
            }
            $('mShare').addEventListener('click', async e => {
                e.stopPropagation();
                const url = itemUrl(cur.id), say = t => { const el = $('mShareOk'); el.textContent = t; el.classList.remove('hidden'); clearTimeout(say.t); say.t = setTimeout(() => el.classList.add('hidden'), 2500); };
                if (navigator.share) {
                    try { return await navigator.share({title: [cur.card || cur.name, BRAND].filter(Boolean).join(' — '), url}); } catch (err) { if (err?.name === 'AbortError') return; }
                }
                copyText(url).then(() => say(F.copied), () => say(url));
            });
            $('mItem').addEventListener('close', () => { $('mShareOk').classList.add('hidden'); const u = new window.URL(location.href); if (u.searchParams.has('item')) { u.searchParams.delete('item'); history.replaceState(history.state, '', u.href); } });
            // الحجم والعلامة، والمواصفات، وقاعدة الكمية
            function paintInfo() {
                const q = Q(cur.id), out = [];
                const chips = [cur.brand, cur.size, q.weighed ? G.per_kg : null].filter(Boolean);
                if (chips.length) out.push(`<div class="flex flex-wrap gap-1.5">${chips.map(c => `<span class="rounded-full bg-slate-100 px-2.5 py-1 text-xs font-semibold dark:bg-slate-800">${esc(c)}</span>`).join('')}</div>`);
                if (cur.specs) out.push(`<details class="rounded-xl border border-slate-200 px-3 py-2 dark:border-slate-700"><summary class="cursor-pointer text-xs font-bold">${esc(G.specs)}</summary><dl class="mt-2 grid grid-cols-2 gap-x-4 gap-y-1 text-xs">${Object.entries(cur.specs).map(([k, v]) => `<dt class="text-slate-500">${esc(k)}</dt><dd class="text-end">${esc(v)}</dd>`).join('')}</dl></details>`);
                if (q.step !== 1 || q.min > 1 || q.max) out.push(`<p class="text-xs text-slate-500">${esc([q.step !== 1 ? G.step.replace(':s', fmtQ(cur.id, q.step)) : null, q.max ? G.limits.replace(':min', fmtQ(cur.id, q.min)).replace(':max', fmtQ(cur.id, q.max)) : q.min > 1 ? G.from.replace(':min', fmtQ(cur.id, q.min)) : null].filter(Boolean).join(' · '))}</p>`);
                $('mInfo').innerHTML = out.join('');
            }
            $('mItem').addEventListener('close', () => $('mSlides').querySelectorAll('video').forEach(v => v.pause()));
            const picked = () => cur.mods.flatMap(g => selIds(g).map(id => g.options.find(o => o.id === id)));
            function paintItem() {
                $('mQty').textContent = fmtQ(cur.id, qty);
                $('mItemSum').textContent = money((cur.price + picked().reduce((s, o) => s + o.price, 0)) * qty);
            }
            $('mMods').addEventListener('change', e => {
                const g = cur.mods.find(m => 'g' + m.id === e.target.name);
                if (g) limitMods(g, e.target);
                paintItem(); paintNav();
            });
            $('mItem').addEventListener('click', e => { const b = e.target.closest('[data-q]'); if (b) { qty = clampQ(cur.id, qty + +b.dataset.q * Q(cur.id).step); paintItem(); } });
            $('mItemForm').addEventListener('submit', e => {
                for (const g of cur.mods) {
                    const n = selIds(g).length;
                    const err = n < g.min ? (g.qty && g.min > 1 ? T.pick_n.replace(':g', g.name).replace(':min', g.min).replace(':n', n) : T.pick.replace(':g', g.name)) : g.max && n > g.max ? T.max.replace(':g', g.name).replace(':n', g.max) : '';
                    if (err) { e.preventDefault(); $('mItemErr').textContent = err; $('mItemErr').classList.remove('hidden'); $('mMods').querySelector(`[data-sec="g${g.id}"]`)?.scrollIntoView({block: 'start', behavior: 'smooth'}); return; }
                }
                addLine(cur.id, qty, picked().map(o => ({id: o.id, name: o.name, price: o.price})), $('mNote').value.trim());
            });
            function addLine(id, q, mods, note) {
                const key = id + '|' + mods.map(o => o.id).sort().join(',') + '|' + note;
                const same = cart.find(l => l.key === key);
                same ? same.qty = clampQ(id, same.qty + q) : cart.push({key, id, qty: q, mods, note});
                save(); paintCart(id);
            }
            // زر + على البطاقة (TAS-3156): يضيف مباشرة أو يفتح التفاصيل حسب إعداد التاجر، والبطاقة نفسها تفتح التفاصيل
            // وعدّاد الصنف المضاف (TAS-3395): + يزيد آخر سطر له، و− ينقصه، وسلة الحذف حين يبقى سطر واحد بأقل كمية
            document.querySelectorAll('[data-p]').forEach(b => b.addEventListener('click', e => {
                const add = e.target.closest('[data-add]'), d = e.target.closest('[data-dec],[data-inc]');
                if (d) return stepLine(+b.dataset.p, d.hasAttribute('data-inc') ? 1 : -1);
                if (e.target.closest('[data-step]')) return;
                add && ADD_DIRECT ? quickAdd(MENU[+add.dataset.add]) : openItem(+b.dataset.p);
            }));
            { const id = +new window.URL(location.href).searchParams.get('item'); if (id && MENU[id]) openItem(id); } // رابط الصنف المشارَك (TAS-3642)
            function stepLine(id, dir) {
                const i = cart.findLastIndex(l => l.id === id); if (i < 0) return;
                const l = cart[i], q = Q(id), next = Math.round((l.qty + dir * q.step) * 1000) / 1000;
                if (next < q.min - 1e-9) cart.splice(i, 1); else l.qty = clampQ(id, next);
                save(); paintCart(dir > 0 ? id : null);
            }

            async function post(url, body) {
                const r = await fetch(url, {method: 'POST', headers: {'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf}, body: JSON.stringify(body)});
                const d = await r.json().catch(() => ({}));
                if (!r.ok) throw new Error(d.errors ? Object.values(d.errors).flat()[0] : (d.message || T.net));
                return d;
            }
            $('mCartForm')?.addEventListener('submit', async e => {
                e.preventDefault();
                if (!cart.length) return toast(T.empty);
                if (WAYS && !way) { $('mCart').dataset.reopen = 1; $('mCart').close(); return $('mWay').showModal(); }
                if (WAYS && CMODE === 'login' && acc?.login !== false && !acc?.customer) { $('mCart').close(); return openAcct('login', () => { paintCart(); $('mCart').showModal(); }); }
                $('mSend').disabled = true; $('mCartErr').classList.add('hidden');
                try {
                    const items = cart.map(l => ({product_id: l.id, quantity: l.qty, modifiers: l.mods.map(o => o.id), note: l.note || undefined}));
                    let body = {items, guests: +$('mGuests')?.value || undefined, notes: $('mNotes').value.trim() || undefined};
                    if ($('mPlace')) { const p = $('mPlace').value.trim(); if (!p) { $('mPlace').focus(); throw new Error(T.place); } body.place = p; localStorage.setItem(SK + '.place', p); }
                    if (WAYS) {
                        const v = id => ($(id)?.value || '').trim();
                        const sub = cart.reduce((s, l) => s + lineSum(l), 0);
                        const zs = way === 'delivery' ? WAYS.delivery.zones || [] : [], min = zone && +zone.min ? +zone.min : +WAYS.delivery?.min;
                        if (way === 'delivery' && zs.length && !zone) { $('mCart').close(); return where(() => $('mCart').showModal()); }
                        if (way === 'delivery' && min && sub < min) throw new Error(WT.min.replace(':m', min.toFixed(2)));
                        const radio = n => document.querySelector(`[name=${n}]:checked`)?.value;
                        const carMiss = [...document.querySelectorAll('[data-car][data-required]')].some(i => !i.value.trim());
                        const sched = radio('fWhen') === 'scheduled' && !$('fWhenBox').classList.contains('hidden');
                        const gift = way === 'delivery' && $('fGift')?.checked;
                        const signed = !!acc?.customer;
                        const miss = [!signed && !v('fName') && WT.name, !signed && way !== 'dine_in' && !v('fPhone') && WT.phone, way === 'curbside' && carMiss && WT.car, way === 'delivery' && !v('fAddress') && WT.address, gift && !v('fGiftName') && WT.gift_name, gift && !v('fGiftPhone') && WT.gift_phone,
                            way === 'delivery' && zs.length && !loc && WT.map, way === 'delivery' && $('fStoreZone') && !v('fStoreZone') && G.zone, sched && !v('fAt') && WT.when,
                            way === 'dine_in' && document.querySelector('[name=fSeating]') && !radio('fSeating') && WT.seating, way === 'dine_in' && document.querySelector('[name=fSession]') && !radio('fSession') && WT.session].filter(Boolean);
                        if (miss.length) throw new Error(WT.need.replace(':f', miss.join(@js(__('، ')))));
                        const carVal = k => (document.querySelector(`[data-car=${k}]`)?.value || '').trim() || undefined;
                        body = {...body, method: way, name: v('fName'), phone: v('fPhone') || undefined, table_id: way === 'dine_in' && v('fTable') ? +v('fTable') : undefined,
                            guests: way === 'dine_in' ? body.guests : undefined, when: sched ? 'scheduled' : 'now', at: sched ? v('fAt') : undefined,
                            seating: way === 'dine_in' ? radio('fSeating') : undefined, session: way === 'dine_in' ? radio('fSession') : undefined,
                            car: way === 'curbside' ? {model: carVal('model'), color: carVal('color'), plate: carVal('plate')} : undefined, spot: way === 'curbside' ? carVal('spot') : undefined,
                            address: way === 'delivery' ? v('fAddress') : undefined, lat: way === 'delivery' ? loc?.lat : undefined, lng: way === 'delivery' ? loc?.lng : undefined,
                            zone_id: way === 'delivery' && v('fStoreZone') ? +v('fStoreZone') : undefined, landmark: way === 'delivery' ? v('fLandmark') || undefined : undefined,
                            gift: gift ? {name: v('fGiftName'), phone: v('fGiftPhone'), card: v('fGiftCard') || undefined, hide_price: $('fGiftHide').checked} : undefined,
                            place: ['pickup', 'curbside'].includes(way) && radio('fPlace') ? (radio('fPlace') === 'shop' ? 'shop' : 'point') : undefined,
                            point_id: ['pickup', 'curbside'].includes(way) && radio('fPlace')?.startsWith('p:') ? radio('fPlace').slice(2) : undefined,
                            pay: radio('fPay') || undefined};
                        me = {...me, pay: radio('fPay') || me.pay, name: v('fName') || me.name, phone: v('fPhone') || me.phone, ...(way === 'curbside' ? {car: v('fCar'), color: v('fColor'), plate: v('fPlate')} : {}), ...(way === 'delivery' && !gift ? {address: v('fAddress'), landmark: v('fLandmark')} : {})};
                        localStorage.setItem(ME, JSON.stringify(me));
                    }
                    const d = await post(URL.order, body);
                    if (way === 'delivery') keepAddr();
                    // السلة تُحفظ حتى يكتمل الدفع: إن أُلغي أو رُفض عاد الزبون إليها (?repay)
                    if (d.pay_url) localStorage.setItem(CK + '.pay', JSON.stringify({cart, id: d.id}));
                    mine.push(d.track ? {id: null, track: d.track, number: d.number, kind: 'order', way, at: Date.now()} : {id: d.id, receipt: d.receipt, kind: 'order', way, at: Date.now()}); cart = []; save(); paintCart();
                    // الدفع الإلكتروني (TAS-3389) ثم الإيصال، وإلا صفحة التأكيد والإيصال (TAS-3140)
                    if (d.pay_url) { location.href = d.pay_url; return; }
                    if (d.receipt) { location.href = d.receipt; return; }
                    $('mCart').close(); $('mNotes').value = ''; if ($('fGift')?.checked) { $('fForMe').checked = true; $('fGiftBox').classList.add('hidden'); ['fGiftName', 'fGiftPhone', 'fGiftCard'].forEach(id => { $(id).value = ''; }); } toast(T.sent); status();
                } catch (err) { $('mCartErr').textContent = err.message; $('mCartErr').classList.remove('hidden'); }
                finally { $('mSend').disabled = false; }
            });
            document.querySelectorAll('[data-call]').forEach(b => b.addEventListener('click', async () => {
                b.disabled = true;
                // في المنطقة بلا ترقيم يُرسل مكان الزبون مع الاستدعاء (المحفوظ من طلبه، وإلا يُسأل عنه)
                let place;
                if (AREA) { place = localStorage.getItem(SK + '.place') || (prompt(T.place) || '').trim(); if (!place) { b.disabled = false; return; } localStorage.setItem(SK + '.place', place); }
                try { const d = await post(URL.call, {kind: b.dataset.call, place}); if (!mine.some(x => x.id === d.id)) mine.push({id: d.id, kind: b.dataset.call, at: Date.now()}); save(); toast(T.called); status(); }
                catch (err) { toast(err.message); }
                finally { setTimeout(() => b.disabled = false, 4000); }
            }));

            // الحالة: طلبات هذا الجهاز في آخر 4 ساعات، وأصناف طلب الطاولة المفتوح
            async function status() {
                if (!URL) return;
                // طلبات المنيو بإيصالها تبقى 7 أيام لتظهر في «السابقة» (TAS-3401)، والنداءات وطلبات الطاولة 4 ساعات
                mine = mine.filter(x => Date.now() - x.at < (WAYS && x.kind === 'order' && x.receipt ? 7 * 86400e3 : 4 * 3600e3));
                // طلب منيو التجزئة طلب إلكتروني: رابط متابعته بدل حالة الكاشير
                const tracked = mine.filter(x => x.track).slice(-3).map(x => `<a href="${esc(x.track)}" class="flex items-center justify-between gap-2 rounded-xl border border-slate-300 bg-white px-3 py-2 text-sm font-semibold dark:border-slate-700 dark:bg-slate-900"><span>${esc(G.track.replace(':n', x.number))}</span><span aria-hidden="true">›</span></a>`);
                if (tracked.length && !mine.some(x => x.id)) { if (WAYS) paintOrders([], tracked); else { $('mStatus').innerHTML = tracked.join(''); $('mStatus').classList.remove('hidden'); } save(); return; }
                let d;
                try { const r = await fetch(URL.status + '?ids=' + mine.filter(x => x.id).slice(-20).map(x => x.id).join(','), {headers: {Accept: 'application/json'}, cache: 'no-store'}); if (!r.ok) return; d = await r.json(); } catch { return; }
                const st = Object.fromEntries(d.requests.map(x => [x.id, x]));
                // الرجوع من صفحة الدفع بزر المتصفح (طلب حسن 25/12): الطلب لم يُدفع بعد فتعود سلته كما كانت، وإن دُفع أو رُفض أو انتهى تُنسى
                try {
                    const held = JSON.parse(localStorage.getItem(CK + '.pay') || 'null');
                    if (held?.id && st[held.id] && !st[held.id].pay_url) localStorage.removeItem(CK + '.pay');
                    else if (held?.id && st[held.id] && !cart.length && held.cart?.length) { cart = held.cart.filter(l => MENU[l.id] && !MENU[l.id].out); save(); paintCart(); }
                } catch {}
                if (WAYS) { paintOrders(mine.filter(x => x.kind === 'order' && st[x.id]?.state).map(x => st[x.id]).reverse(), tracked); save(); return; }
                const rows = mine.filter(x => st[x.id] && !(x.kind !== 'order' && st[x.id].status !== 'pending') && !(x.kind === 'order' && st[x.id].status === 'accepted' && Date.now() - x.at > 1800e3)).slice(-3).map(x => {
                    const s = st[x.id].status;
                    const text = x.kind === 'order' ? (s === 'accepted' && d.order?.held ? T.held : T[s]) : T[x.kind];
                    return `<div class="flex items-center gap-2 rounded-xl border px-3 py-2 text-sm font-semibold ${s === 'rejected' ? 'border-rose-300 text-rose-700 dark:border-rose-800 dark:text-rose-300' : 'border-slate-300 bg-white dark:border-slate-700 dark:bg-slate-900'}">${s === 'pending' ? '<span class="size-2 shrink-0 animate-pulse rounded-full bg-current"></span>' : ''}<span class="flex-1">${esc(text)}</span></div>`;
                });
                const o = d.order;
                if (o?.items?.length) rows.push(`<details class="rounded-xl bg-white px-3 py-2 text-sm dark:bg-slate-900"><summary class="flex cursor-pointer items-center justify-between font-semibold"><span>${esc(T.table.replace(':n', o.number))}</span><span class="tabular-nums">${esc(T.total)}: ${money(o.total)}</span></summary>
                    <ul class="mt-2 space-y-1 text-slate-600 dark:text-slate-300">${o.items.map(i => `<li>${+i.quantity} × ${esc(i.name)}${i.mods ? ` <span class="text-xs text-slate-500">(${esc(i.mods)})</span>` : ''}</li>`).join('')}</ul></details>`);
                $('mStatus').innerHTML = rows.join(''); $('mStatus').classList.toggle('hidden', !rows.length);
                save();
            }
            // طلبات الزبون (TAS-3399، TAS-3401): شريط «طلباتك النشطة» أعلى المنيو بعددها وآخر حالة، يفتح «طلباتي» بتبويبات
            // الحالية والقادمة والسابقة. القائمة تجمع طلبات هذا الجهاز وطلبات حساب العميل الداخل، والأحدث أولًا، وكل طلب يفتح إيصاله في نافذة سفلية
            let devOrders = [], devExtra = [], ordTab = null, rcId = null;
            const TONE = {rejected: 'border-rose-300 bg-rose-50 text-rose-700 dark:border-rose-800 dark:bg-rose-950/40 dark:text-rose-300', pending: 'border-slate-300 text-slate-600 dark:border-slate-600 dark:text-slate-300',
                accepted: 'border-slate-200 bg-slate-100 text-slate-700 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-200', ready: 'border-slate-900 bg-slate-900 text-white dark:border-white dark:bg-white dark:text-slate-900'};
            Object.assign(TONE, {unpaid: TONE.pending, expired: TONE.pending, held: TONE.accepted, paid: TONE.ready, completed: TONE.ready, cancelled: TONE.rejected, new: TONE.pending});
            const hm = iso => {
                const t = new Date(iso), loc = (document.documentElement.lang || 'ar') + '-u-nu-latn';
                return (t.toDateString() === new Date().toDateString() ? '' : t.toLocaleDateString(loc, {day: 'numeric', month: 'short'}) + ' · ') + t.toLocaleTimeString(loc, {hour: 'numeric', minute: '2-digit'});
            };
            const rcName = o => o.number ? WT.order_n.replace(':n', o.number) : WT.order_ref.replace(':r', o.ref);
            const badge = o => `<span class="inline-flex max-w-full items-center gap-1 rounded-full border px-2 py-0.5 text-xs font-semibold ${TONE[o.state] || TONE.accepted}">${o.state === 'pending' || o.state === 'unpaid' ? '<span class="size-1.5 shrink-0 animate-pulse rounded-full bg-current"></span>' : ''}<span class="truncate">${esc(o.state_label)}</span></span>`;
            function allOrders() {
                const seen = new Set(), out = [];
                [...(acc?.customer ? acc.orders || [] : []), ...devOrders].forEach(o => { const k = (o.kind || 'order') + o.id; if (!seen.has(k)) { seen.add(k); out.push(o); } });
                return out.sort((x, y) => new Date(y.placed) - new Date(x.placed));
            }
            function paintOrders(list, extra) { devOrders = list; devExtra = extra; paintActive(); }
            function paintActive() {
                if (!WAYS) return;
                const all = allOrders(), act = all.filter(o => o.group !== 'past'), o = act.find(x => x.group === 'current') || act[0];
                const bar = o ? `<button type="button" data-ord-open class="flex w-full items-center gap-3 rounded-2xl border border-slate-200 bg-white px-3.5 py-3 text-start shadow-sm hover:border-slate-400 dark:border-slate-700 dark:bg-slate-900 dark:hover:border-slate-500" data-active-orders="${act.length}">
                    <span class="relative grid size-10 shrink-0 place-items-center rounded-full bg-brand-600 text-on-brand"><svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 3h12v18l-3-2-3 2-3-2-3 2z"/><path d="M9 8h6M9 12h6"/></svg>
                        <span class="absolute -top-1 -end-1 grid min-w-5 place-items-center rounded-full border-2 border-white bg-slate-900 px-1 text-[11px] font-bold leading-4 text-white tabular-nums dark:border-slate-900 dark:bg-white dark:text-slate-900">${act.length}</span></span>
                    <span class="min-w-0 flex-1"><b class="block text-sm">${esc(act.length > 1 ? WT.active_n.replace(':n', act.length) : WT.active_1)}</b>
                        <span class="mt-0.5 flex min-w-0 items-center gap-1.5 text-xs text-slate-500 dark:text-slate-400"><span class="shrink-0 font-semibold text-slate-700 dark:text-slate-200">${esc(rcName(o))}</span><span aria-hidden="true">·</span><span class="truncate">${esc(o.state_label)}</span></span></span>
                    <span class="flex shrink-0 items-center gap-1 text-xs font-semibold text-slate-600 dark:text-slate-300">${esc(WT.view)}<svg class="size-4 rtl:rotate-180" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" aria-hidden="true"><path d="M9 6l6 6-6 6"/></svg></span></button>` : '';
                // بلا طلب نشط يبقى طريق إلى «طلباتي» (السابقة و«اطلب مرة أخرى») ما لم يكن في الشريط السفلي تبويب لها (BUG-4390)
                const past = !o && all.length && !document.querySelector('[data-tab="orders"]') ? `<button type="button" data-ord-open data-past-orders="${all.length}" class="flex w-full items-center justify-between gap-3 rounded-2xl border border-slate-200 bg-white px-3.5 py-2.5 text-start text-sm font-semibold hover:border-slate-400 dark:border-slate-700 dark:bg-slate-900 dark:hover:border-slate-500">
                    <span class="truncate">${esc(WT.past_n.replace(':n', all.length))}</span><span class="flex shrink-0 items-center gap-1 text-xs text-slate-600 dark:text-slate-300">${esc(WT.view)}<svg class="size-4 rtl:rotate-180" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" aria-hidden="true"><path d="M9 6l6 6-6 6"/></svg></span></button>` : '';
                const rows = [bar || past, ...devExtra].filter(Boolean);
                $('mStatus').innerHTML = rows.join(''); $('mStatus').classList.toggle('hidden', !rows.length);
                if ($('mOrd')?.open) paintOrd();
                // نافذة الإيصال المفتوحة تتبع حالة طلبها: يظهر «أكمل الدفع» أو يختفي
                const open = $('mRc')?.open && all.find(x => x.id === rcId);
                if (open) rcPay(open);
            }
            const GROUPS = ['current', 'upcoming', 'past'];
            function paintOrd() {
                const all = allOrders(), by = Object.fromEntries(GROUPS.map(g => [g, all.filter(o => (o.group || 'current') === g)]));
                if (!ordTab) ordTab = GROUPS.find(g => by[g].length) || 'current';
                $('mOrdTabs').innerHTML = GROUPS.map(g => `<button type="button" role="tab" data-ord-tab="${g}" aria-selected="${g === ordTab}" class="flex items-center justify-center gap-1.5 rounded-lg px-2 py-2 text-sm font-semibold text-slate-500 aria-selected:bg-white aria-selected:text-slate-900 aria-selected:shadow-sm dark:text-slate-400 dark:aria-selected:bg-slate-900 dark:aria-selected:text-white">${esc(WT['tab_' + g])}${by[g].length ? `<span class="rounded-full bg-slate-200 px-1.5 text-[11px] leading-4 tabular-nums text-slate-700 dark:bg-slate-700 dark:text-slate-200">${by[g].length}</span>` : ''}</button>`).join('');
                const card = o => `<li class="rounded-2xl border border-slate-200 bg-white dark:border-slate-700 dark:bg-slate-900" data-ord-card="${esc(o.ref)}">
                    <button type="button" data-ord-rc="${esc((o.kind || 'order') + o.id)}" class="block w-full px-4 pt-3.5 pb-2 text-start">
                        <span class="flex items-baseline justify-between gap-3"><b class="truncate">${esc(rcName(o))}</b><b class="shrink-0 tabular-nums">${money(o.total)}</b></span>
                        <span class="mt-1 block truncate text-xs text-slate-500 dark:text-slate-400">${esc([o.when && o.group === 'upcoming' ? WT.when_at.replace(':t', o.when) : hm(o.placed), o.way].filter(Boolean).join(' · '))}</span>${o.change ? `<span class="mt-2 inline-flex items-center gap-1.5 rounded-full bg-slate-900 px-2.5 py-0.5 text-xs font-semibold text-white dark:bg-white dark:text-slate-900" data-ord-change><span class="size-1.5 animate-pulse rounded-full bg-current"></span>${esc(o.change)}</span>` : ''}</button>
                    <div class="flex items-center justify-between gap-2 border-t border-slate-100 px-4 py-2.5 dark:border-slate-800">${badge(o)}
                        <span class="flex shrink-0 items-center gap-2">${o.pay_url ? `<a href="${esc(o.pay_url)}" class="btn btn-primary !px-3 !py-1.5 text-xs">${esc(WT.pay)}</a>` : ''}${ordTab === 'past' && o.items?.length && $('mCartBtn') ? `<button type="button" class="btn btn-ghost !px-3 !py-1.5 text-xs" data-again="${esc((o.kind || 'order') + o.id)}">${esc(WT.again)}</button>` : ''}
                        <button type="button" data-ord-rc="${esc((o.kind || 'order') + o.id)}" class="flex items-center gap-0.5 text-xs font-semibold text-slate-600 hover:underline dark:text-slate-300">${esc(o.kind === 'store' ? WT.track : WT.receipt)}<svg class="size-3.5 rtl:rotate-180" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" aria-hidden="true"><path d="M9 6l6 6-6 6"/></svg></button></span></div></li>`;
                const list = by[ordTab];
                $('mOrdList').innerHTML = list.length ? `<ul class="space-y-2.5">${list.map(card).join('')}</ul>`
                    : `<div class="py-10 text-center"><span class="mx-auto mb-3 grid size-12 place-items-center rounded-full bg-slate-100 text-slate-400 dark:bg-slate-800"><svg class="size-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 3h12v18l-3-2-3 2-3-2-3 2z"/><path d="M9 8h6M9 12h6"/></svg></span><p class="text-sm text-slate-500 dark:text-slate-400">${esc(WT['none_' + ordTab])}</p></div>`;
                // الزائر: الدخول يُظهر طلباته من أجهزته الأخرى
                const login = $('mOrdLogin');
                if (login) login.classList.toggle('hidden', !acc?.login || !!acc?.customer);
            }
            function openOrders() {
                if (!$('mOrd')) return;
                ordTab = null; paintOrd(); if (!$('mOrd').open) $('mOrd').showModal();
                if (typeof loadAcc === 'function') loadAcc();
            }
            const rcPay = o => { $('mRcPay').classList.toggle('hidden', !o.pay_url); $('mRcPay').querySelector('a').href = o.pay_url || '#'; };
            function openRc(o) {
                if (!o?.receipt) return;
                if (o.kind === 'store' || !$('mRc')) { location.href = o.receipt; return; }
                rcId = o.id;
                $('mRcTitle').textContent = rcName(o);
                $('mRcSub').textContent = o.state_label + ' · ' + hm(o.placed);
                $('mRcOpen').href = o.receipt;
                // الإيصال بمظهر المنيو الحالي، فلا يظهر داكنًا داخل منيو فاتح
                const f = $('mRcFrame'), src = o.receipt + '?embed=1&theme=' + (document.documentElement.classList.contains('dark') ? 'dark' : 'light');
                if (f.dataset.src !== src) { f.dataset.src = src; f.src = src; }
                rcPay(o); $('mRc').showModal();
            }
            const findOrd = k => allOrders().find(o => (o.kind || 'order') + o.id === k);
            $('mStatus')?.addEventListener('click', e => { if (e.target.closest('[data-ord-open]')) openOrders(); });
            $('mOrd')?.addEventListener('click', e => {
                const t = e.target.closest('[data-ord-tab]');
                if (t) { ordTab = t.dataset.ordTab; paintOrd(); return; }
                const r = e.target.closest('[data-ord-rc]');
                if (r) openRc(findOrd(r.dataset.ordRc));
            });
            // عرض القسم المختار وحده (TAS-3046): الشريحة أو بطاقة القسم تُظهره وتخفي البقية
            const secs = [...document.querySelectorAll('main section[id^=c]')];
            const SINGLE = document.body.dataset.catsMode === 'single' && secs.length > 1;
            let curCat = secs[0]?.id;
            function showCat(id) {
                curCat = id;
                secs.forEach(x => x.classList.toggle('md-off', x.id !== id));
                document.querySelectorAll('[data-cat]').forEach(c => {
                    const on = c.getAttribute('href') === '#' + id;
                    ['bg-brand-600', 'text-on-brand', 'border-brand-600', 'dark:border-brand-600'].forEach(k => c.classList.toggle(k, on));
                    c.setAttribute('aria-current', on ? 'true' : 'false');
                    if (on && c.parentNode.scrollWidth > c.parentNode.clientWidth) c.parentNode.scrollTo({left: c.offsetLeft - c.parentNode.clientWidth / 2 + c.clientWidth / 2, behavior: 'smooth'});
                });
            }
            if (SINGLE) {
                showCat(curCat);
                document.querySelectorAll('a[href^="#c"]').forEach(a => a.addEventListener('click', e => {
                    const id = a.getAttribute('href').slice(1); if (!secs.some(x => x.id === id)) return;
                    e.preventDefault(); if ($('mQ')?.value) { $('mQ').value = ''; $('mQ').dispatchEvent(new Event('input')); }
                    showCat(id);
                    const top = document.getElementById(id).getBoundingClientRect().top + scrollY - (document.querySelector('header')?.offsetHeight || 0) - (document.querySelector('[data-hdr-sub]')?.offsetHeight || 0) - 12;
                    if (top < scrollY) scrollTo({top, behavior: 'smooth'});
                }));
            }
            // التصنيف الظاهر يُعلَّم في الشريط العلوي
            const chips = SINGLE ? [] : document.querySelectorAll('[data-cat]');
            const io = chips.length ? new IntersectionObserver(es => es.forEach(en => {
                if (!en.isIntersecting) return;
                chips.forEach(c => {
                    const on = c.getAttribute('href') === '#' + en.target.id;
                    ['bg-brand-600', 'text-on-brand', 'border-brand-600', 'dark:border-brand-600'].forEach(k => c.classList.toggle(k, on));
                    if (on) c.parentNode.scrollTo({left: c.offsetLeft - c.parentNode.clientWidth / 2 + c.clientWidth / 2, behavior: 'smooth'});
                });
            }), {rootMargin: '-140px 0px -60% 0px'}) : null;
            document.querySelectorAll('main section[id^=c]').forEach(s => io?.observe(s));
            // أول شريحة (القسم الأول data-cat-top متى وُجد) مختارة عند الفتح، قبل الوصول إلى الأقسام بالتمرير
            if (chips[0] && document.querySelector('#mCats')) ['bg-brand-600', 'text-on-brand', 'border-brand-600', 'dark:border-brand-600'].forEach(k => document.querySelector('#mCats [data-cat]')?.classList.add(k));
            // البحث: يطابق الكلمات بأي ترتيب في الاسم والوصف (بتوحيد الهمزات والتاء المربوطة والألف المقصورة)
            const norm = t => String(t || '').toLowerCase().replace(/[أإآ]/g, 'ا').replace(/ة/g, 'ه').replace(/ى/g, 'ي').replace(/[\u064B-\u0652\u0640]/g, '').replace(/\s+/g, ' ').trim();
            $('mQ')?.addEventListener('input', () => {
                const words = norm($('mQ').value).split(' ').filter(Boolean);
                let any = false;
                document.querySelectorAll('main section[id^=c]').forEach(sec => {
                    let shown = 0;
                    sec.querySelectorAll('[data-p]').forEach(b => { const p = MENU[b.dataset.p], hay = norm([p.card || p.name, p.desc, ...(p.opts || []).map(o => o.name + ' ' + (o.desc || '')), ...(p.tags || []).map(t => TAGS[t])].filter(Boolean).join(' ')), ok = words.every(w => hay.includes(w)); b.style.display = ok ? '' : 'none'; shown += ok; });
                    // القسم الأول المكرر (data-cat-top) أصنافه في أقسامها، فلا يظهر في نتائج البحث
                    if (words.length && sec.hasAttribute('data-cat-top')) shown = 0;
                    sec.classList.toggle('hidden', !shown); any ||= shown > 0;
                });
                $('mTop')?.classList.toggle('hidden', words.length > 0);
                $('mNone').classList.toggle('hidden', any);
                // القسم الواحد: البحث يشمل كل الأقسام، ومسحه يعيد القسم المختار
                if (SINGLE) words.length ? secs.forEach(x => x.classList.remove('md-off')) : showCat(curCat);
            });
            // حساب العميل (TAS-3157): الدخول بالجوال ورمز التحقق، وطلباته بإعادتها، ونقاطه
            const AURL = @js($acct ? route('branch.menu.account', $branch->menuKey(), false) : null), CMODE = @js($custMode);
            const AT = @js(! $acct ? [] : [
                'home' => __('الرئيسية'), 'orders' => __('طلباتي'), 'points' => __('النقاط'), 'account' => __('المزيد'), 'login' => __('تسجيل الدخول'),
                'as' => __('تطلب باسم :n'), 'switch' => __('حساب آخر'), 'login_need' => __('سجّل دخولك برقم جوالك لإرسال الطلب'), 'login_opt' => __('سجّل دخولك لتحفظ طلباتك ونقاطك'), 'login_sub' => __('برقم جوالك ورمز تحقق يصلك فورًا'), 'phone_hint' => __('يصلك رمز التحقق برسالة نصية على هذا الرقم.'), 'signin' => __('دخول'),
                'or_guest' => __('أو أكمل كعميل سريع بالاسم والجوال:'), 'phone' => __('رقم الجوال'), 'send' => __('أرسل رمز التحقق'), 'code' => __('رمز التحقق'),
                'sent' => __('أرسلنا رمزًا من 4 أرقام إلى :p'), 'sent_sandbox' => __('منيو تجريبي، فلا تُرسل رسالة إلى :p'), 'sandbox' => __('حساب تجربة — رمز التحقق دائمًا :code'), 'verify' => __('تحقق'), 'resend' => __('إعادة إرسال الرمز'), 'change_phone' => __('تغيير الرقم'),
                'name' => __('الاسم'), 'email' => __('البريد الإلكتروني (اختياري)'), 'finish' => __('إنشاء الحساب'), 'welcome' => __('أهلًا :n'),
                'why_orders' => __('سجّل دخولك لترى طلباتك السابقة وتعيد طلبها بضغطة.'), 'why_points' => __('سجّل دخولك لترى نقاطك وتكسب المزيد مع كل طلب.'), 'why_account' => __('سجّل دخولك برقم جوالك. لا كلمة مرور، فقط رمز تحقق.'),
                'no_orders' => __('لا توجد طلبات بعد.'), 'device' => __('طلبات هذا الجهاز'), 'receipt' => __('الإيصال'), 'track' => __('المتابعة'), 'again' => __('أعد الطلب'), 'again_done' => __('أُضيفت أصناف الطلب إلى السلة'),
                'again_some' => __('بعض الأصناف لم تعد متاحة، وأُضيف الباقي إلى السلة'), 'again_none' => __('أصناف هذا الطلب لم تعد متاحة'), 'order_n' => __('طلب رقم :n'), 'order_ref' => __('طلب :r'),
                'balance' => __('رصيد نقاطك'), 'worth' => __('قيمتها :v'), 'min_redeem' => __('تستبدلها عند الدفع ابتداءً من :n نقطة.'), 'logout' => __('تسجيل الخروج'),
                'no_points' => __('برنامج النقاط غير مفعّل في هذا المتجر.'), 'unavailable' => __('الدخول غير متاح الآن. يمكنك الطلب كعميل سريع.'),
                'lang' => __('اللغة'), 'theme' => __('الوضع الداكن'), 'call' => __('اتصل بنا'),
                // صفحة «المزيد» (TAS-3408)
                's_account' => __('الحساب'), 's_wallet' => __('المحفظة'), 's_addrs' => __('العناوين المحفوظة'), 's_prefs' => __('اللغة والعرض'), 's_contact' => __('تواصل معنا'), 's_more' => __('معلومات'),
                'w_points' => __('نقاط الولاء'), 'w_balance' => __('رصيد بطاقات الهدية'), 'w_prepaid' => __('الرصيد المدفوع مسبقًا'), 'w_cashback' => __('الكاش باك'), 'w_credit' => __('رصيد دائن'), 'w_card' => __('بطاقة العضوية في محفظة الجوال'),
                'a_none' => __('لا عناوين محفوظة. أضف عنوانًا ليُختار تلقائيًا عند التوصيل.'), 'a_add' => __('إضافة عنوان'), 'a_edit' => __('تعديل'), 'a_del' => __('حذف'), 'a_def' => __('الافتراضي'), 'a_make_def' => __('اجعله الافتراضي'),
                'a_label' => __('اسم العنوان'), 'a_address' => __('العنوان'), 'a_landmark' => __('ملاحظات العنوان'), 'a_save' => __('حفظ'), 'a_cancel' => __('إلغاء'), 'a_saved' => __('حُفظ العنوان'),
                'a_kinds' => ['home' => __('البيت'), 'work' => __('مكان العمل'), 'other' => __('آخر')], 'a_ph' => __('الحي، الشارع، رقم المبنى'), 'a_ph2' => __('رقم الشقة أو الدور، علامة مميزة'),
                'hours' => __('ساعات العمل'), 'address' => __('العنوان'), 'policies' => __('الشروط والسياسات'), 'my_orders' => __('طلباتي'), 'guest_more' => __('سجّل دخولك لتحفظ طلباتك ونقاطك'),
            ]);
            // التواصل في «المزيد»: روابط التاجر (واتساب والاتصال والحسابات والخريطة) وساعات العمل والعنوان والسياسات
            const LINKS = @js($acct ? $links : []), CONTACT = @js($acct ? ($contact ?? []) : []);
            let acc = null, aStep = 'phone', aPhone = '', aThen = null, aView = null, aLen = 4, aSandbox = false;
            async function loadAcc() {
                if (!AURL) return;
                try { const r = await fetch(AURL, {headers: {Accept: 'application/json'}, cache: 'no-store'}); if (r.ok) setAcc(await r.json()); } catch {}
            }
            function setAcc(d) { acc = d; acctAddrs(d); paintWho(); paintPts(); paintHdrAcct(); paintActive(); if ($('mAcct')?.open) paintAcct(); paintOffer(); }
            // بطاقة الولاء عند الدخول (TAS-3409): مرة واحدة بعد إغلاق أي نافذة مفتوحة، ولا تعود بعد إضافتها أو «لاحقًا»
            const OURL = @js($acct ? route('branch.menu.account.card-seen', $branch->menuKey(), false) : null);
            let offerShown = false;
            function paintOffer() {
                const o = acc?.card_offer, dlg = $('mOffer');
                if (!o || !dlg || offerShown || document.querySelector('dialog[open]')) return;
                offerShown = true;
                $('mOfferPts').textContent = (acc.points?.balance || 0).toLocaleString('en');
                $('mOfferWorth').textContent = +acc.points?.worth ? money(acc.points.worth) : '';
                $('mOfferName').textContent = acc.customer?.name || '';
                // الخادم يرسل رابط محفظة الجهاز وحدها (BUG-3855)، وiPad بوضع سطح المكتب (ماك مع لمس) لا يأخذ زر Google
                const ipad = /Macintosh/.test(navigator.userAgent) && navigator.maxTouchPoints > 0;
                const show = (el, url) => { el.href = url || '#'; el.classList.toggle('hidden', !url); el.classList.toggle('flex', !!url); };
                show($('mOfferApple'), o.apple); show($('mOfferGoogle'), ipad ? null : o.google);
                if (!o.apple && (!o.google || ipad)) { offerShown = false; return; }
                dlg.showModal();
            }
            if ($('mOffer')) {
                $('mOffer').addEventListener('close', () => { if (acc) acc.card_offer = null; fetch(OURL, {method: 'POST', keepalive: true, headers: {Accept: 'application/json', 'X-CSRF-TOKEN': csrf}}).catch(() => {}); });
                $('mOffer').addEventListener('click', e => { if (e.target === e.currentTarget) e.currentTarget.close(); });
                $('mOffer').querySelector('[data-offer-later]').addEventListener('click', () => $('mOffer').close());
                $('mOffer').querySelectorAll('[data-offer-wallet]').forEach(a => a.addEventListener('click', () => setTimeout(() => $('mOffer').close(), 300)));
                $('mAcct')?.addEventListener('close', () => setTimeout(paintOffer, 250));
            }
            // زر الحساب في الشريط العلوي (TAS-3392): «دخول» للزائر، والاسم الأول للعميل الداخل
            function paintHdrAcct() { const l = document.querySelector('[data-acct-label]'); if (l) l.textContent = acc?.customer ? acc.customer.name.split(' ')[0] : AT.signin; }
            function paintPts() {
                const b = $('mAppPts'), p = acc?.points; if (!b) return;
                b.classList.toggle('hidden', !p); b.classList.toggle('flex', !!p);
                if (p) b.querySelector('[data-pts]').textContent = p.balance.toLocaleString('en');
            }
            // في السلة: العميل الداخل يطلب باسمه، ومن يشترط التاجر دخوله يُطلب منه الدخول، و«الاثنان» يتيح العميل السريع
            function paintWho() {
                const box = $('mWho'); if (!box) return;
                const c = acc?.customer, hide = !!c || CMODE === 'login';
                $('mGuest')?.classList.toggle('hidden', hide);
                if ($('fName')) $('fName').required = !hide;
                if ($('fPhone')) $('fPhone').required = !hide && !!way && way !== 'dine_in';
                box.innerHTML = c
                    ? `<div class="flex items-center gap-3 rounded-xl bg-slate-100 px-3 py-2 text-sm dark:bg-slate-800"><span class="grid size-9 shrink-0 place-items-center rounded-full bg-brand-600 font-bold text-on-brand">${esc(c.name.slice(0, 1))}</span><span class="min-w-0 flex-1"><b class="block truncate">${esc(AT.as.replace(':n', c.name))}</b><span class="text-xs text-slate-500" dir="ltr">${esc(c.phone || '')}</span></span><button type="button" class="shrink-0 text-xs font-semibold underline" data-acc-out>${esc(AT.switch)}</button></div>`
                    : acc && !acc.login ? '' : `<button type="button" class="md-login flex w-full items-center gap-3 border-2 px-3 py-3 text-start" data-acc-login><span class="md-login-ic grid size-10 shrink-0 place-items-center rounded-full"><svg class="size-5" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="8" r="4"/><path d="M4 21a8 8 0 0116 0"/></svg></span><span class="min-w-0 flex-1"><b class="block text-sm">${esc(CMODE === 'login' ? AT.login_need : AT.login_opt)}</b><span class="block text-xs opacity-70">${esc(AT.login_sub)}</span></span><svg class="size-4 shrink-0 opacity-60 rtl:rotate-180" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24" aria-hidden="true"><path d="M9 6l6 6-6 6"/></svg></button>${CMODE === 'both' ? `<p class="text-center text-xs text-slate-500">${esc(AT.or_guest)}</p>` : ''}`;
                if (acc && !acc.login && !c) $('mGuest')?.classList.remove('hidden');
            }
            const loginForm = why => {
                if (acc && !acc.login) return `<p class="rounded-xl bg-slate-100 p-4 text-center text-sm dark:bg-slate-800">${esc(AT.unavailable)}</p>`;
                const f = aStep === 'phone' ? `<label class="label" for="aPhone">${esc(AT.phone)}</label><div class="md-tel" dir="ltr"><span class="md-tel-cc" dir="ltr" aria-hidden="true"><svg class="size-4" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24"><rect x="7" y="2.5" width="10" height="19" rx="2.5"/><path d="M11 18.5h2"/></svg><span class="md-tel-flag">🇸🇦</span></span><input id="aPhone" type="tel" class="input" dir="ltr" maxlength="16" inputmode="tel" autocomplete="tel" placeholder="05xxxxxxxx" value="${esc(aPhone || me.phone || '')}" required></div><p class="mt-1.5 text-xs text-slate-500">${esc(AT.phone_hint)}</p><button class="btn btn-primary mt-3 w-full">${esc(AT.send)}</button>`
                    : aStep === 'code' ? `<p class="mb-2 text-sm">${esc((aSandbox ? AT.sent_sandbox : AT.sent).replace(':p', aPhone))}</p><label class="label" for="aCode">${esc(AT.code)}</label><input id="aCode" class="input text-center text-2xl tracking-[.5em]" dir="ltr" maxlength="${aLen}" inputmode="numeric" autocomplete="one-time-code" pattern="[0-9]{${aLen}}" required><button class="btn btn-primary mt-3 w-full">${esc(AT.verify)}</button><div class="mt-2 flex justify-between text-sm"><button type="button" class="underline" data-a-step="phone">${esc(AT.change_phone)}</button><button type="button" class="underline" data-a-resend>${esc(AT.resend)}</button></div>`
                    : `<label class="label" for="aName">${esc(AT.name)}</label><input id="aName" class="input" maxlength="60" autocomplete="name" value="${esc(me.name || '')}" required><label class="label mt-3" for="aEmail">${esc(AT.email)}</label><input id="aEmail" type="email" class="input" dir="ltr" maxlength="190" autocomplete="email"><button class="btn btn-primary mt-3 w-full">${esc(AT.finish)}</button>`;
                return `${why ? `<p class="mb-4 text-sm text-slate-500">${esc(why)}</p>` : ''}<form id="aForm" novalidate>${f}<p id="aErr" class="mt-2 hidden text-sm font-semibold text-rose-600" role="alert"></p><p id="aDebug" class="mt-2 text-center text-xs text-slate-400" dir="ltr"></p></form>`;
            };
            const orderCard = (o, i) => `<li class="rounded-xl border border-slate-200 p-3 dark:border-slate-700" data-acc-order>
                <div class="flex items-start justify-between gap-2"><div class="min-w-0"><b class="block">${esc(o.number ? AT.order_n.replace(':n', o.number) : AT.order_ref.replace(':r', o.ref))}</b><span class="text-xs text-slate-500" dir="ltr">${esc(o.at)}</span>${o.way ? `<span class="text-xs text-slate-500"> · ${esc(o.way)}</span>` : ''}</div><b class="shrink-0 tabular-nums">${money(o.total)}</b></div>
                <div class="mt-2 flex items-center justify-between gap-2"><span class="rounded-full bg-slate-100 px-2 py-0.5 text-xs font-semibold dark:bg-slate-800">${esc(o.state_label)}</span><span class="flex gap-2">${o.receipt ? `<a href="${esc(o.receipt)}" class="btn btn-ghost !px-3 !py-1 text-xs">${esc(o.items.length ? AT.receipt : AT.track)}</a>` : ''}${o.items.length && $('mCartBtn') ? `<button type="button" class="btn btn-primary !px-3 !py-1 text-xs" data-again="${esc((o.kind || 'order') + o.id)}">${esc(AT.again)}</button>` : ''}</span></div></li>`;
            function paintAcct() {
                const v = aView, c = acc?.customer, body = $('mAcctBody');
                $('mAcctTitle').textContent = AT[v] || AT.login;
                if (!c && v !== 'login' && v !== 'account' && !(v === 'orders' && !acc?.login)) { body.innerHTML = loginForm(v === 'orders' ? AT.why_orders : AT.why_points) + deviceOrders(); return; }
                if (!c && v === 'orders') { body.innerHTML = deviceOrders() || `<p class="py-6 text-center text-sm text-slate-500">${esc(AT.no_orders)}</p>`; return; }
                if (v === 'account') { body.innerHTML = moreView(); return; }
                if (!c) { body.innerHTML = loginForm(''); return; }
                if (v === 'orders') { body.innerHTML = acc.orders.length ? `<ul class="space-y-2">${acc.orders.map(orderCard).join('')}</ul>` : `<p class="py-6 text-center text-sm text-slate-500">${esc(AT.no_orders)}</p>`; return; }
                const p = acc.points;
                const pts = p ? `<div class="rounded-2xl bg-brand-600 p-5 text-center text-on-brand" data-acc-points><p class="text-sm opacity-90">${esc(AT.balance)}</p><p class="text-4xl font-bold tabular-nums">${p.balance.toLocaleString('en')}</p><p class="text-sm opacity-90">${esc(AT.worth.replace(':v', money(p.worth)))}</p></div>${p.earn ? `<p class="mt-3 text-sm">${esc(p.earn)}</p>` : ''}${p.min_redeem ? `<p class="mt-1 text-xs text-slate-500">${esc(AT.min_redeem.replace(':n', p.min_redeem))}</p>` : ''}`
                    : `<p class="rounded-xl bg-slate-100 p-4 text-center text-sm dark:bg-slate-800">${esc(AT.no_points)}</p>`;
                body.innerHTML = pts;
            }
            const deviceOrders = () => { const d = mine.filter(x => x.receipt || x.track).slice(-5).reverse(); return d.length ? `<p class="mb-2 mt-5 text-sm font-semibold">${esc(AT.device)}</p><ul class="space-y-2">${d.map(x => `<li><a href="${esc(x.receipt || x.track)}" class="flex items-center justify-between rounded-xl border border-slate-200 px-3 py-2 text-sm dark:border-slate-700"><span>${esc(x.number ? AT.order_n.replace(':n', x.number) : WAYS?.[x.way]?.label || AT.receipt)}</span><span dir="ltr" class="text-xs text-slate-500">${new Date(x.at).toLocaleString(document.documentElement.lang, {dateStyle: 'short', timeStyle: 'short'})}</span></a></li>`).join('')}</ul>` : ''; };
            /*
             * «المزيد» (TAS-3408): أقسام تظهر حسب تفعيلها في المتجر — الحساب، والمحفظة، وطلباتي، والعناوين المحفوظة للتوصيل،
             * واللغة والوضع الداكن، والتواصل وساعات العمل، والسياسات. العناوين على الجهاز (menu.addresses) والأول هو الافتراضي.
             */
            const chev = '<svg class="size-4 shrink-0 opacity-50 rtl:rotate-180" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24" aria-hidden="true"><path d="M9 6l6 6-6 6"/></svg>';
            const box = 'divide-y divide-slate-100 overflow-hidden rounded-xl border border-slate-200 bg-white text-sm dark:divide-slate-800 dark:border-slate-700 dark:bg-slate-900';
            const sec = (k, title, inner) => inner ? `<section class="mt-5 first:mt-0" data-more="${k}"><h4 class="mb-2 px-1 text-xs font-bold text-slate-500 dark:text-slate-400">${esc(title)}</h4>${inner}</section>` : '';
            const row = (label, value, attrs = '', tag = 'button') => `<${tag} ${tag === 'button' ? 'type="button"' : ''} ${attrs} class="flex w-full items-center justify-between gap-3 px-3 py-3 text-start hover:bg-slate-50 dark:hover:bg-slate-800/60"><span class="min-w-0">${label}</span><span class="flex shrink-0 items-center gap-2 text-slate-500">${value}${tag === 'div' ? '' : chev}</span></${tag}>`;
            let aEdit = null; // رقم العنوان قيد التعديل، و-1 لعنوان جديد
            function moreView() {
                const c = acc?.customer, w = acc?.wallet, p = acc?.points, ar = document.documentElement.lang !== 'en';
                // طلباتي اختصار داخل قسم الحساب، للزائر أيضًا (طلبات هذا الجهاز)
                const ordRow = $('mOrd') ? row(`<span class="font-semibold">${esc(AT.my_orders)}</span>`, '', `onclick="M.tab('orders')" data-more-orders`) : '';
                const account = c
                    ? `<div class="${box}"><div class="flex items-center gap-3 px-3 py-3"><span class="grid size-11 shrink-0 place-items-center rounded-full bg-brand-600 text-lg font-bold text-on-brand">${esc(c.name.slice(0, 1))}</span><span class="min-w-0 flex-1"><b class="block truncate">${esc(c.name)}</b><span class="text-xs text-slate-500" dir="ltr">${esc(c.phone || '')}</span></span></div>${ordRow}<button type="button" class="flex w-full px-3 py-3 text-start font-semibold text-rose-600 hover:bg-slate-50 dark:hover:bg-slate-800/60" data-acc-out>${esc(AT.logout)}</button></div>`
                    : acc && !acc.login ? '' : `<button type="button" class="md-login flex w-full items-center gap-3 border-2 px-3 py-3 text-start" data-acc-login data-more-login><span class="md-login-ic grid size-10 shrink-0 place-items-center rounded-full"><svg class="size-5" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="8" r="4"/><path d="M4 21a8 8 0 0116 0"/></svg></span><span class="min-w-0 flex-1"><b class="block text-sm">${esc(AT.guest_more)}</b><span class="block text-xs opacity-70">${esc(AT.login_sub)}</span></span>${chev}</button>${ordRow ? `<div class="${box} mt-2">${ordRow}</div>` : ''}`;
                const wl = c ? [
                    p && row(esc(AT.w_points), `<b class="tabular-nums text-slate-800 dark:text-slate-100">${p.balance.toLocaleString('en')}</b>${+p.worth ? ` · ${money(p.worth)}` : ''}`, `onclick="M.tab('points')" data-more-points`),
                    ...['balance', 'prepaid', 'cashback', 'credit'].filter(k => w?.[k]).map(k => row(esc(AT['w_' + k]), `<b class="tabular-nums text-slate-800 dark:text-slate-100">${money(w[k])}</b>`, '', 'div')),
                    w?.card_url && row(`<span class="font-semibold">${esc(AT.w_card)}</span>`, '', `href="${esc(w.card_url)}" target="_blank" rel="noopener" data-more-card`, 'a'),
                ].filter(Boolean) : [];
                const prefs = `<div class="${box}">${row(esc(AT.lang), `<b class="text-slate-800 dark:text-slate-100">${ar ? 'English' : 'عربي'}</b>`, `href="${esc(@js(request()->url()) + '?lang=' + (ar ? 'en' : 'ar'))}" data-more-lang`, 'a')}${@js($d['mode'] === 'toggle') ? row(esc(AT.theme), '<b>◐</b>', `onclick="document.documentElement.classList.toggle('dark'); localStorage.theme = document.documentElement.classList.contains('dark') ? 'dark' : 'light'"`) : ''}</div>`;
                const cl = [
                    ...LINKS.map(l => row(esc(l.key === 'phone' ? AT.call : l.label), l.key === 'phone' || l.key === 'whatsapp' ? `<bdi dir="ltr">${esc(l.url.replace(/^(tel:|https:\/\/wa\.me\/)/, ''))}</bdi>` : '', `href="${esc(l.url)}" ${l.key === 'phone' ? '' : 'target="_blank" rel="noopener"'} data-more-link="${esc(l.key)}"`, 'a')),
                    CONTACT.hours && `<div class="px-3 py-3" data-more-hours><span class="block text-slate-500">${esc(AT.hours)}</span><b class="block font-semibold">${esc(CONTACT.hours)}</b></div>`,
                    CONTACT.address && `<div class="px-3 py-3"><span class="block text-slate-500">${esc(AT.address)}</span><b class="block font-semibold">${esc(CONTACT.address)}</b></div>`,
                ].filter(Boolean);
                return sec('account', AT.s_account, account)
                    + sec('wallet', AT.s_wallet, wl.length ? `<div class="${box}">${wl.join('')}</div>` : '')
                    + sec('addresses', AT.s_addrs, WAYS?.delivery ? addrList() : '')
                    + sec('prefs', AT.s_prefs, prefs)
                    + sec('contact', AT.s_contact, cl.length ? `<div class="${box}">${cl.join('')}</div>` : '')
                    + sec('policies', AT.s_more, CONTACT.policies ? `<div class="${box}">${row(esc(AT.policies), '', `href="${esc(CONTACT.policies)}" target="_blank" rel="noopener" data-more-policies`, 'a')}</div>` : '');
            }
            const addrForm = (a, i) => `<form class="space-y-2 p-3" data-addr-form="${i}"><div class="flex flex-wrap gap-x-3 gap-y-1 text-sm" role="radiogroup" aria-label="${esc(AT.a_label)}">${Object.entries(AT.a_kinds).map(([k, l]) => `<label class="flex items-center gap-1"><input type="radio" name="aKind" value="${k}" class="size-4" ${(a?.key || 'home') === k ? 'checked' : ''}>${esc(l)}</label>`).join('')}</div>
                <label class="label" for="aAddr">${esc(AT.a_address)}</label><textarea id="aAddr" rows="2" class="input" dir="auto" maxlength="300" placeholder="${esc(AT.a_ph)}" required>${esc(a?.address || '')}</textarea>
                <label class="label" for="aLand">${esc(AT.a_landmark)}</label><input id="aLand" class="input" dir="auto" maxlength="150" placeholder="${esc(AT.a_ph2)}" value="${esc(a?.landmark || '')}">
                <div class="flex gap-2 pt-1"><button class="btn btn-primary flex-1">${esc(AT.a_save)}</button><button type="button" class="btn btn-ghost flex-1" data-addr-cancel>${esc(AT.a_cancel)}</button></div></form>`;
            function addrList() {
                const items = addrs.map((a, i) => aEdit === i ? addrForm(a, i) : `<div class="flex items-start gap-3 px-3 py-3" data-more-addr="${i}"><span class="min-w-0 flex-1"><b class="block">${esc(AT.a_kinds[a.key] || a.label)}${i === 0 ? ` <span class="ms-1 rounded-full bg-slate-100 px-2 py-0.5 text-[11px] font-semibold text-slate-600 dark:bg-slate-800 dark:text-slate-300" data-addr-def>${esc(AT.a_def)}</span>` : ''}</b><span class="block text-slate-500">${naPin()} <bdi>${esc(a.address)}</bdi></span>${a.landmark ? `<span class="block text-xs text-slate-500"><bdi>${esc(a.landmark)}</bdi></span>` : ''}
                    <span class="mt-1.5 flex flex-wrap gap-x-3 text-xs font-semibold">${i ? `<button type="button" class="underline" data-addr-top="${i}">${esc(AT.a_make_def)}</button>` : ''}<button type="button" class="underline" data-addr-edit="${i}">${esc(AT.a_edit)}</button><button type="button" class="text-rose-600 underline" data-addr-rm="${i}">${esc(AT.a_del)}</button></span></span></div>`);
                if (aEdit === -1) items.push(addrForm(null, -1));
                return `<div class="${box}" data-more-addrs>${items.join('') || `<p class="px-3 py-3 text-slate-500">${esc(AT.a_none)}</p>`}${aEdit === null && addrs.length < addrMax() ? row(`<span class="font-semibold">+ ${esc(AT.a_add)}</span>`, '', 'data-addr-new') : ''}</div>`;
            }
            const keepAddrs = () => { storeAddrs(); paintAddrs(); paintAcct(); };
            $('mAcct')?.addEventListener('click', e => {
                const t = e.target.closest('[data-addr-new], [data-addr-edit], [data-addr-rm], [data-addr-top], [data-addr-cancel]'); if (!t) return;
                if (t.hasAttribute('data-addr-new')) aEdit = -1;
                else if (t.dataset.addrEdit) aEdit = +t.dataset.addrEdit;
                else if (t.hasAttribute('data-addr-cancel')) aEdit = null;
                else if (t.dataset.addrRm) { addrs.splice(+t.dataset.addrRm, 1); aEdit = null; return keepAddrs(); }
                else if (t.dataset.addrTop) { addrs.unshift(...addrs.splice(+t.dataset.addrTop, 1)); return keepAddrs(); }
                paintAcct(); $('aAddr')?.focus();
            });
            $('mAcct')?.addEventListener('submit', e => {
                const f = e.target.closest('[data-addr-form]'); if (!f) return;
                e.preventDefault(); e.stopImmediatePropagation();
                const address = $('aAddr').value.trim(); if (!address) return $('aAddr').reportValidity();
                const i = +f.dataset.addrForm, key = f.querySelector('[name=aKind]:checked')?.value || 'other', old = addrs[i];
                const a = {id: old?.id, key, label: AT.a_kinds[key], address, landmark: $('aLand').value.trim(), lat: old?.address === address ? old.lat ?? null : null, lng: old?.address === address ? old.lng ?? null : null};
                // البيت ومكان العمل واحد لكل منهما، و«آخر» يتعدد
                const rest = addrs.filter((x, j) => j !== i && (key === 'other' || x.key !== key));
                addrs = (i === -1 ? [...rest, a] : [...rest.slice(0, Math.min(i, rest.length)), a, ...rest.slice(Math.min(i, rest.length))]).slice(0, addrMax());
                aEdit = null; keepAddrs(); toast(AT.a_saved);
            }, true);
            function openAcct(view, then) {
                if (!$('mAcct')) return;
                aView = view; aThen = then || null; if (aStep === 'name' && acc?.customer) aStep = 'phone';
                paintAcct(); if (!$('mAcct').open) $('mAcct').showModal();
                if (!acc) loadAcc();
            }
            function tab(t) {
                document.querySelectorAll('[data-tab]').forEach(b => b.dataset.tab === t ? b.setAttribute('aria-current', 'page') : b.removeAttribute('aria-current'));
                if (t === 'home') { $('mAcct')?.close(); $('mOrd')?.close(); window.scrollTo({top: 0, behavior: 'smooth'}); return; }
                if (t === 'orders' && $('mOrd')) { $('mAcct')?.close(); openOrders(); return; }
                $('mOrd')?.close(); openAcct(t);
            }
            [$('mAcct'), $('mOrd')].forEach(d => d?.addEventListener('close', () => { if (!$('mAcct')?.open && !$('mOrd')?.open) document.querySelectorAll('[data-tab]').forEach(b => b.dataset.tab === 'home' ? b.setAttribute('aria-current', 'page') : b.removeAttribute('aria-current')); }));
            const aurl = s => AURL + '/' + s;
            $('mAcct')?.addEventListener('submit', async e => {
                if (e.target.id !== 'aForm') return;
                e.preventDefault();
                const btn = e.target.querySelector('button:not([type=button])'); btn.disabled = true; $('aErr').classList.add('hidden');
                try {
                    if (aStep === 'phone') {
                        aPhone = $('aPhone').value.trim();
                        const d = await post(aurl('code'), {phone: aPhone}); aLen = d.length || 4; aSandbox = !!d.sandbox; aStep = 'code'; paintAcct();
                        if (d.debug_code) $('aDebug').textContent = d.sandbox ? AT.sandbox.replace(':code', d.debug_code) : 'DEV: ' + d.debug_code;
                        $('aCode')?.focus(); return;
                    }
                    const d = aStep === 'code' ? await post(aurl('verify'), {phone: aPhone, code: $('aCode').value.trim()})
                        : await post(aurl('name'), {name: $('aName').value.trim(), email: $('aEmail').value.trim() || undefined});
                    if (d.need_name) { aStep = 'name'; paintAcct(); $('aName')?.focus(); return; }
                    aStep = 'phone'; setAcc(d); toast(AT.welcome.replace(':n', d.customer?.name || ''));
                    if (aThen) { const t = aThen; aThen = null; $('mAcct').close(); t(); } else if (aView === 'login') $('mAcct').close(); else paintAcct();
                } catch (err) { $('aErr').textContent = err.message; $('aErr').classList.remove('hidden'); }
                finally { btn.disabled = false; }
            });
            document.addEventListener('click', async e => {
                const t = e.target.closest('[data-acc-login], [data-acc-out], [data-a-step], [data-a-resend], [data-again]'); if (!t) return;
                if (t.hasAttribute('data-acc-login')) {
                    const back = $('mCart')?.open, ord = $('mOrd')?.open, more = $('mAcct')?.open && aView === 'account'; if (back) $('mCart').close(); if (ord) $('mOrd').close();
                    openAcct('login', back ? () => { paintCart(); $('mCart').showModal(); } : ord ? openOrders : more ? () => openAcct('account') : null);
                }
                else if (t.hasAttribute('data-acc-out')) { try { setAcc(await post(aurl('logout'), {})); } catch (err) { toast(err.message); } }
                else if (t.dataset.aStep) { aStep = t.dataset.aStep; paintAcct(); }
                else if (t.hasAttribute('data-a-resend')) { try { const d = await post(aurl('code'), {phone: aPhone}); toast(AT.sent.replace(':p', aPhone)); if (d.debug_code) $('aDebug').textContent = 'DEV: ' + d.debug_code; } catch (err) { toast(err.message); } }
                else if (t.dataset.again !== undefined) {
                    const o = (acc?.orders || []).find(x => (x.kind || 'order') + x.id === t.dataset.again); if (o) again(o.items);
                }
            });
            // أعد الطلب: الأصناف المتاحة بإضافاتها وملاحظاتها، والنافد أو المحذوف يُتجاوز
            function again(items) {
                let added = 0;
                items.forEach(i => {
                    const p = MENU[i.product_id]; if (!p || p.out) return;
                    const all = (p.mods || []).flatMap(g => g.options), mods = (i.modifiers || []).map(id => all.find(x => x.id === id)).filter(Boolean).map(x => ({id: x.id, name: x.name, price: x.price}));
                    const key = p.id + '|' + mods.map(x => x.id).sort().join(',') + '|' + (i.note || ''), same = cart.find(l => l.key === key), q = clampQ(p.id, +i.quantity);
                    same ? same.qty = clampQ(p.id, same.qty + q) : cart.push({key, id: p.id, qty: q, mods, note: i.note || ''}); added++;
                });
                save(); paintCart(); $('mAcct')?.close(); $('mOrd')?.close();
                toast(!added ? AT.again_none : added < items.length ? AT.again_some : AT.again_done);
                if (added) { paintCart(); $('mCart').showModal(); }
            }
            // من إيصال طلب لم يُقبل (?again=): أصنافه في السلة مرة واحدة، ويُحذف الرمز من الرابط فلا تتكرر عند التحديث
            const AGAIN = @js($again ?? []);
            if (AGAIN.length && $('mCartBtn')) {
                history.replaceState(null, '', location.pathname + location.search.replace(/[?&]again=[^&]*/, '').replace(/^&/, '?') + location.hash);
                document.addEventListener('DOMContentLoaded', () => again(AGAIN));
            }

            // طريقة واحدة تُختار تلقائيًا، والطرق ظاهرة أعلى القائمة فلا نافذة عند الفتح إلا إن أخفاها الترتيب
            if (WAYS && !way && Object.keys(WAYS).length === 1) way = Object.keys(WAYS)[0];
            paintCart(); paintWay(); status(); loadAcc();
            // الموقع المحفوظ: المنطقة تُحسب بعد تحميل وحدة الخريطة (menu-map.js وحدة مؤجلة)
            // الرجوع من دفع لم يكتمل (TAS-3389): تعود السلة كما كانت وتُفتح مع السبب، ويُحذف الطلب الملغى من «طلباتي»
            document.addEventListener('DOMContentLoaded', () => {
                const q = new URLSearchParams(location.search), why = q.get('repay');
                if (!why) return;
                try {
                    const held = JSON.parse(localStorage.getItem(CK + '.pay') || 'null');
                    localStorage.removeItem(CK + '.pay');
                    if (held?.cart?.length) cart = held.cart.filter(l => MENU[l.id] && !MENU[l.id].out);
                    mine = mine.filter(m => !m.id || m.id !== held?.id); save(); paintCart();
                } catch {}
                q.delete('repay'); q.delete('r'); history.replaceState(null, '', location.pathname + (q.size ? '?' + q : ''));
                if (cart.length && $('mCartBtn')) M.cart();
                const e = $('mCartErr');
                if (e) { e.textContent = why === 'cancelled' ? @js(__('أُلغي الدفع ولم يُرسل طلبك. اختر طريقة دفع أخرى أو أعد المحاولة.')) : @js(__('لم يكتمل الدفع ولم يُرسل طلبك. اختر طريقة دفع أخرى أو أعد المحاولة.')); e.classList.remove('hidden'); }
            });
            document.addEventListener('DOMContentLoaded', () => { try { const l = JSON.parse(localStorage.getItem(LK) || 'null'); if (l && WAYS?.delivery?.zones?.length) pickLoc(l.lat, l.lng); } catch {} });
            if (WAYS && !way && !document.querySelector('[data-way-tab], [data-menu-ways]') && @js($d['ways_pos'] === 'page')) $('mWay').showModal(); // «تُختار عند إتمام الطلب»: تُسأل عند الإرسال فقط
            setInterval(() => { if (!document.hidden) status(); }, 15000);
            addEventListener('pageshow', e => { if (e.persisted) status(); }); // صفحة مستعادة من ذاكرة المتصفح بعد الرجوع
            return {tab, cart: () => { paintCart(); $('mCart').showModal(); }, way: () => $('mWay').showModal(), where: () => { const c = $('mCart')?.open; if (c) $('mCart').close(); where(c ? () => $('mCart').showModal() : null); }};
        })();
        // اقتراح الطاولة في الطلب المحلي (TAS-3616): التي تسع عدد الأشخاص وتناسب نوع الجلوس (المطابقة قبل المختلطة، ثم الأصغر)،
        // ولا يُغيَّر اختيار الزبون إن اختار طاولة بنفسه
        (() => {
            const sel = document.getElementById('fTable'), hint = document.getElementById('fTableHint');
            if (!sel) return;
            const TX = @js(['pick' => __('اقترحنا «:t» لأنها تناسب عددكم. يمكنك تغييرها.'), 'none' => __('لا توجد طاولة تسع هذا العدد. سيرتّب الموظف جلوسكم.'), 'small' => __('هذه الطاولة لا تناسب عدد الأشخاص.')]);
            let mine = false;
            const fits = (o, g, k) => (!g || (g <= +o.dataset.seats && g >= +o.dataset.min)) && (!k || o.dataset.kind === 'mixed' || o.dataset.kind === k);
            const say = t => { hint.textContent = t || ''; hint.classList.toggle('hidden', !t); };
            const run = () => {
                const g = +(document.querySelector('[data-for=dine_in] #mGuests')?.value || 0), k = document.querySelector('[name=fSeating]:checked')?.value || '';
                if (mine && sel.value) return say(fits(sel.selectedOptions[0], g, k) ? '' : TX.small);
                if (!g && !k) return say('');
                const best = [...sel.querySelectorAll('option[value]:not([value=""])')].filter(o => fits(o, g, k))
                    .sort((a, b) => ((k && a.dataset.kind !== k) - (k && b.dataset.kind !== k)) || (a.dataset.seats - b.dataset.seats))[0];
                sel.value = best?.value || '';
                say(best ? TX.pick.replace(':t', best.textContent.trim()) : (g ? TX.none : ''));
            };
            sel.addEventListener('change', () => { mine = !!sel.value; run(); });
            document.addEventListener('input', e => (e.target.id === 'mGuests' || e.target.name === 'fSeating') && run());
            document.addEventListener('change', e => e.target.name === 'fSeating' && run());
        })();
    </script>
    {{-- عبارات البحث المتحركة (TAS-3682): كتابة حرفًا حرفًا في الـ placeholder، أو انزلاق في طبقة فوق الحقل.
         تتوقف عند التركيز أو الكتابة وتعود بعدهما، والعبارة الأولى ثابتة مع prefers-reduced-motion --}}
    <script>
        document.querySelectorAll('input[data-hints]').forEach(inp => {
            const list = JSON.parse(inp.dataset.hints), ms = +inp.dataset.hintMs || 3000, slide = inp.dataset.hintFx === 'slide';
            if (list.length < 2 || matchMedia('(prefers-reduced-motion: reduce)').matches) return;
            let i = 0, t = null, layer = null;
            const busy = () => document.activeElement === inp || inp.value !== '';
            if (slide) {
                const cs = getComputedStyle(inp);
                if (getComputedStyle(inp.parentElement).position === 'static') inp.parentElement.style.position = 'relative';
                layer = document.createElement('span');
                layer.setAttribute('aria-hidden', 'true'); layer.dataset.hintLayer = '';
                Object.assign(layer.style, { position: 'absolute', display: 'flex', alignItems: 'center', overflow: 'hidden', pointerEvents: 'none', whiteSpace: 'nowrap', boxSizing: 'border-box',
                    paddingInline: cs.paddingInlineStart + ' ' + cs.paddingInlineEnd, font: cs.font, color: 'color-mix(in srgb, currentColor 50%, transparent)' });
                const fit = () => Object.assign(layer.style, { top: inp.offsetTop + 'px', left: inp.offsetLeft + 'px', width: inp.offsetWidth + 'px', height: inp.offsetHeight + 'px' });
                layer.innerHTML = '<span></span>';
                addEventListener('resize', fit);
                inp.after(layer); fit();
            }
            const show = (text) => {
                if (!slide) { inp.placeholder = text; return; }
                inp.placeholder = ''; layer.hidden = false;
                const s = layer.firstChild; s.textContent = text;
                s.animate([{ transform: 'translateY(90%)', opacity: 0 }, { transform: 'none', opacity: 1 }], { duration: 380, easing: 'cubic-bezier(.2,.8,.2,1)' });
            };
            const type = (text, n = 0) => {
                inp.placeholder = text.slice(0, n) + (n < text.length ? '|' : '');
                t = n < text.length ? setTimeout(() => type(text, n + 1), 55) : setTimeout(next, ms);
            };
            const next = () => {
                clearTimeout(t);
                if (busy()) return;
                i = (i + 1) % list.length;
                if (slide) { show(list[i]); t = setTimeout(next, ms); } else type(list[i]);
            };
            const pause = () => { clearTimeout(t); inp.placeholder = list[i]; if (layer) layer.hidden = true; };
            const resume = () => { if (busy()) return; if (slide) show(list[i]); clearTimeout(t); t = setTimeout(next, ms); };
            inp.addEventListener('focus', pause); inp.addEventListener('input', () => busy() ? pause() : resume()); inp.addEventListener('blur', resume);
            if (slide) show(list[0]);
            t = setTimeout(next, ms);
        });
    </script>
</body>
</html>
