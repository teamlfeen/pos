@extends('store.layout')
@php
    $f = fn ($v) => number_format((float) $v, 2);
    $descRaw = trim((string) $head->descriptionLabel());
    $desc = \App\Support\RichText::plain($descRaw);
    $img = $images[$selected['id']][0] ?? null;
    $url = \App\Support\StoreDomain::route('store.product', [$store->slug, $head->public_id]);
    $sel = $selected;
    $price = $sel['offer']['price'] ?? $sel['price'];
    $buyBar = $store->designed()['buybar'];
    $pdp = $proof['design']; // عناصر الصفحة التي يختارها التاجر (TAS-2842)
    $swatches = ! empty($head->option_images['option']) && ! empty($head->option_images['values']); // صورة اللون على زر المتغير (TAS-2871)
@endphp
@section('title', $head->seo_title ?: $name.' — '.$store->title()){{-- عنوان التاجر لمحركات البحث أولًا (TAS-3778) --}}
@section('description', $head->seo_description ?: \Illuminate\Support\Str::limit($desc ?: __(':name من :store', ['name' => $name, 'store' => $store->title()]), 160))
@section('og')
    <meta property="og:type" content="product">
    <meta property="og:title" content="{{ $name }}">
    <meta property="og:description" content="{{ \Illuminate\Support\Str::limit($desc ?: $store->title(), 200) }}">
    <meta property="og:url" content="{{ $url }}">
    @if ($img)<meta property="og:image" content="{{ $img }}">@endif
    <meta property="product:price:amount" content="{{ number_format($price, 2, '.', '') }}">
    <meta property="product:price:currency" content="SAR">
    <link rel="canonical" href="{{ $url }}">
    {{-- بيانات منظمة لمحركات البحث: المنتج والسعر، والتقييم المجمّع وأحدث التقييمات (TAS-2843) --}}
    <script type="application/ld+json">{!! json_encode(array_filter([
        '@'.'context' => 'https://schema.org', '@type' => 'Product', 'name' => $name, 'url' => $url, 'image' => $img ?: null,
        'description' => $desc !== '' ? \Illuminate\Support\Str::limit($desc, 500) : null, 'sku' => $head->sku ?: null,
        'brand' => $head->brand?->name ? ['@type' => 'Brand', 'name' => $head->brand->name] : null,
        'offers' => ['@type' => 'Offer', 'price' => number_format($price, 2, '.', ''), 'priceCurrency' => $est->currency ?: 'SAR', 'url' => $url,
            'availability' => 'https://schema.org/'.($sel['stock'] === null || $sel['stock'] > 0 ? 'InStock' : 'OutOfStock')],
        'aggregateRating' => $reviews && $reviews['count'] ? ['@type' => 'AggregateRating', 'ratingValue' => $reviews['avg'], 'reviewCount' => $reviews['count'], 'bestRating' => 5, 'worstRating' => 1] : null,
        'review' => $reviews && $reviews['count'] ? $reviews['rows']->getCollection()->take(5)->map(fn ($r) => array_filter(['@type' => 'Review', 'author' => ['@type' => 'Person', 'name' => $r->maskedAuthor()],
            'datePublished' => $r->created_at->toDateString(), 'reviewBody' => $r->body, 'reviewRating' => ['@type' => 'Rating', 'ratingValue' => $r->rating, 'bestRating' => 5]]))->values()->all() : null,
    ]), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) !!}</script>
@endsection

@section('content')
@include('store.theme-blocks', ['at' => 'before']){{-- أقسام المحرر المرئي قبل محتوى الصفحة (TAS-3757) --}}
    @unless (\App\Models\OnlineStore::embedded())
    <nav class="mb-4 text-xs text-slate-500" aria-label="{{ __('مسار التنقل') }}" data-crumbs>
        <a href="{{ $store->url() }}" class="hover:underline">{{ __('الرئيسية') }}</a> /
        @forelse ($sel['crumbs'] as $c)
            <a href="{{ \App\Support\StoreDomain::route('store.products', [$store->slug, 'c' => $c['cat']]) }}" class="hover:underline">{{ $c['name'] }}</a> /
        @empty
            <a href="{{ \App\Support\StoreDomain::route('store.products', [$store->slug]) }}" class="hover:underline">{{ $sel['category'] }}</a> /
        @endforelse
        <span>{{ $name }}</span>
    </nav>
    @endunless

    @if ($vehicle['showcase'] ?? null)@include('store.vehicle-showcase', ['part' => 'top'])@endif
    <div class="grid gap-8 lg:grid-cols-2 {{ ($vehicle['showcase'] ?? null) ? 'mt-8 scroll-mt-36' : '' }}" id="veh-config" data-product="{{ $head->public_id }}">
        {{-- معرض الصور --}}
        <div>
            {{-- تكبير عند المرور، والنقر يفتح المعرض بملء الشاشة (TAS-2842) --}}
            <div class="relative overflow-hidden rounded-3xl border border-slate-200 bg-white dark:border-slate-800" id="mainBox" @if ($pdp['zoom']) data-zoom @endif>
                <img id="mainImg" src="{{ $img }}" alt="{{ $name }}" class="aspect-square w-full object-contain p-6 {{ $img ? '' : 'hidden' }} {{ $pdp['lightbox'] ? 'cursor-zoom-in' : '' }}">
                @if ($pdp['lightbox'])
                    <button type="button" id="lbOpen" class="absolute bottom-3 end-3 grid h-10 w-10 place-items-center rounded-full bg-white/90 text-slate-700 shadow ring-1 ring-slate-200 transition hover:text-slate-900 {{ $img ? '' : 'hidden' }}" aria-label="{{ __('عرض الصور بملء الشاشة') }}" title="{{ __('عرض الصور بملء الشاشة') }}">
                        <svg class="h-[18px] w-[18px]" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M15 3h6v6M9 21H3v-6M21 3l-7 7M3 21l7-7"/></svg>
                    </button>
                @endif
                <div id="noImg" class="aspect-square items-center justify-center text-8xl font-bold text-slate-200 {{ $img ? 'hidden' : 'flex' }}">{{ mb_substr(trim($name), 0, 1) }}</div>
                <span id="offerBadge" class="absolute start-4 top-4 rounded-full bg-accent-600 px-3 py-1 text-xs font-bold text-on-accent {{ $sel['offer'] || ($sel['was'] ?? null) ? '' : 'hidden' }}">{{ __('Sale') }}</span>
            </div>
            @if ($vehicle)<div id="vehTabs" class="mt-3 flex gap-1.5 overflow-x-auto" role="tablist" aria-label="{{ __('تصنيف الصور') }}"></div>@endif
            <div id="thumbs" class="mt-3 flex gap-2 overflow-x-auto"></div>
            {{-- فيديو المنتج (TAS-2970): بلا صوت افتراضيًا ومع أدوات التحكم، ويُبث بدعم Range --}}
            @if ($video = $head->videoInfo())
                <figure class="mt-4">
                    <video src="{{ $video['url'] }}" @if ($video['poster']) poster="{{ $video['poster'] }}" @endif class="aspect-video w-full rounded-3xl border border-slate-200 bg-black object-contain dark:border-slate-800" controls muted playsinline preload="metadata" data-product-video></video>
                    <figcaption class="mt-1.5 text-xs text-slate-500">{{ __('فيديو المنتج') }}</figcaption>
                </figure>
            @endif
        </div>

        {{-- البيانات والشراء: العنوان أولًا، ثم الأقسام بترتيب التاجر (order في CSS، TAS-2925)، ثم التوفر والشراء --}}
        @php $ord = array_flip($pdp['order']); $at = fn ($k) => 'order:'.($ord[$k] + 1); @endphp
        <div class="flex min-w-0 flex-col">
            @if ($head->brand?->name)<div class="text-sm uppercase tracking-wide text-slate-500">{{ $head->brand->name }}</div>@endif
            {{-- العنوان، وبجانبه المشاركة وواتساب والمفضلة (TAS-2776) --}}
            <div class="mt-1 flex items-start justify-between gap-3">
                <h1 class="text-2xl font-bold leading-9 sm:text-3xl">{{ $name }}</h1>
                @if ($rx ?? false)<p class="mt-2 inline-flex items-center gap-1.5 rounded-full border border-slate-300 px-3 py-1 text-sm dark:border-slate-600" data-rx>{{ __('يُصرف بوصفة طبية — أحضر الوصفة عند الاستلام') }}</p>@endif
                <div class="flex shrink-0 items-center gap-1.5 pt-0.5" data-product-actions>
                    <button type="button" id="shareBtn" data-share-url="{{ $url }}" class="grid h-10 w-10 shrink-0 place-items-center rounded-full border border-slate-200 text-slate-600 transition hover:border-slate-400 hover:text-slate-900 dark:border-slate-700 dark:text-slate-300 dark:hover:border-slate-500 dark:hover:text-white" aria-label="{{ __('مشاركة') }}" title="{{ __('مشاركة') }}">
                        <svg class="h-[18px] w-[18px]" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="18" cy="5" r="3"/><circle cx="6" cy="12" r="3"/><circle cx="18" cy="19" r="3"/><path d="m8.6 13.5 6.8 4M15.4 6.5l-6.8 4"/></svg>
                    </button>
                    <a href="https://wa.me/?text={{ rawurlencode($name.' '.$url) }}" id="waBtn" target="_blank" rel="noopener" class="grid h-10 w-10 shrink-0 place-items-center rounded-full border border-slate-200 text-slate-600 transition hover:border-slate-400 hover:text-slate-900 dark:border-slate-700 dark:text-slate-300 dark:hover:border-slate-500 dark:hover:text-white" aria-label="{{ __('مشاركة عبر واتساب') }}" title="{{ __('مشاركة عبر واتساب') }}">
                        <svg class="h-[18px] w-[18px]" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M17.5 14.4c-.3-.1-1.8-.9-2-1-.3-.1-.5-.1-.7.1-.2.3-.8 1-.9 1.2-.2.2-.3.2-.6.1-.3-.1-1.3-.5-2.4-1.5-.9-.8-1.5-1.8-1.7-2.1-.2-.3 0-.5.1-.6l.4-.5c.1-.2.2-.3.3-.5.1-.2 0-.4 0-.5l-.9-2.2c-.2-.6-.5-.5-.7-.5h-.6c-.2 0-.5.1-.8.4-.3.3-1 1-1 2.5s1.1 2.9 1.2 3.1c.1.2 2.1 3.2 5.1 4.5 2.5 1 3 .8 3.6.7.6-.1 1.8-.7 2-1.4.2-.7.2-1.3.2-1.4-.1-.2-.3-.3-.6-.4zM12 2a10 10 0 0 0-8.6 15.1L2 22l5-1.3A10 10 0 1 0 12 2zm0 18.2c-1.5 0-3-.4-4.2-1.2l-.3-.2-3 .8.8-2.9-.2-.3A8.2 8.2 0 1 1 12 20.2z"/></svg>
                    </a>
                    <button type="button" data-fav="{{ $head->public_id }}" aria-pressed="false" class="grid h-10 w-10 shrink-0 place-items-center rounded-full border border-slate-200 text-slate-600 transition hover:border-slate-400 hover:text-slate-900 dark:border-slate-700 dark:text-slate-300 dark:hover:border-slate-500 dark:hover:text-white" aria-label="{{ __('أضف إلى المفضلة') }}">
                        <svg class="h-[18px] w-[18px]" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M12 20s-7-4.4-9.2-8.6C1.2 8.3 3 4.5 6.6 4.5c2.1 0 3.5 1.2 5.4 3.2 1.9-2 3.3-3.2 5.4-3.2 3.6 0 5.4 3.8 3.8 6.9C19 15.6 12 20 12 20z"/></svg>
                    </button>
                </div>
            </div>
            @if ($reviews && $reviews['count'])
                <a href="#reviews" class="mt-2 inline-flex items-center gap-2 text-sm hover:underline" data-rating-link>@include('store.stars', ['v' => $reviews['avg']])<span class="font-semibold tabular-nums">{{ number_format($reviews['avg'], 1) }}</span><span class="text-slate-500">({{ __(':n تقييم', ['n' => $reviews['count']]) }})</span></a>
            @endif
            @if ($cmpG = \App\Services\StoreCompare::group($compare ?? null, $selected['cats'] ?? []))
                {{-- المقارنة (TAS-2936): للمنتجات في الأقسام التي فعّلها التاجر --}}
                <label class="mt-2 flex w-fit cursor-pointer select-none items-center gap-2 rounded-full border border-slate-200 px-3 py-1.5 text-sm transition has-[:checked]:border-slate-900 dark:border-slate-700 dark:has-[:checked]:border-white" data-cmp-pdp>
                    <input type="checkbox" class="size-4 accent-slate-900 dark:accent-white" data-cmp="{{ $head->public_id }}" data-cmp-g="{{ $cmpG }}" data-cmp-name="{{ $name }}" data-cmp-img="{{ $head->thumbUrl() }}">{{ __('أضف إلى المقارنة') }}
                </label>
            @endif
            @if ($vehicle)@include('store.vehicle-head')@endif
            {{-- الوصف مختصرًا بأسطر قليلة و«اقرأ المزيد» يفتحه كاملًا، بتنسيق التاجر (غامق، عناوين، قوائم) (TAS-2786) --}}
            @if ($descRaw !== '')
                <div class="mt-4" style="{{ $at('desc') }}" data-desc>
                    <div id="descBody" dir="auto" class="desc-clamp text-sm leading-7 text-slate-600 dark:text-slate-300 [&_h3]:mt-2 [&_h3]:font-bold [&_h3]:text-slate-900 dark:[&_h3]:text-white [&_li]:mt-0.5 [&_p+p]:mt-2 [&_p+ul]:mt-1 [&_strong]:font-bold [&_strong]:text-slate-900 dark:[&_strong]:text-white [&_ul+p]:mt-2 [&_ul]:list-disc [&_ul]:ps-5">{{ \App\Support\RichText::render($descRaw) }}</div>
                    <button type="button" id="descMore" class="mt-1 hidden text-sm font-bold underline underline-offset-4" aria-expanded="false" aria-controls="descBody">{{ __('اقرأ المزيد') }}</button>
                </div>
            @endif

            <div style="{{ $at('options') }}" data-pdp-sec="options">
            @if ($optRows->isNotEmpty())
                <div class="mt-6">@include('store.variant-options', ['rows' => $optRows, 'selVals' => $sel['vals'], 'guide' => (bool) $sizeGuide])</div>
            @elseif ($variants->count() > 1)
                <fieldset class="mt-6">
                    <legend class="mb-2 text-sm font-bold">{{ __('الخيارات') }}</legend>
                    <div class="flex flex-wrap gap-2" id="variants" role="radiogroup">
                        @foreach ($variants as $v)
                            @php $sw = $swatches ? ($images[$v['id']][0] ?? null) : null; @endphp
                            <button type="button" role="radio" data-variant="{{ $v['id'] }}" aria-checked="{{ $v['id'] === $sel['id'] ? 'true' : 'false' }}"
                                class="{{ $sw ? 'inline-flex items-center gap-2 !py-1 !ps-1' : '' }} rounded-xl border px-4 py-2 text-sm font-medium transition aria-checked:border-slate-900 aria-checked:bg-slate-900 aria-checked:text-white dark:border-slate-700 dark:aria-checked:border-white dark:aria-checked:bg-white dark:aria-checked:text-slate-900 {{ $v['stock'] !== null && $v['stock'] <= 0 ? 'text-slate-400 line-through' : 'border-slate-300' }}">@if ($sw)<img src="{{ $sw }}" alt="" loading="lazy" class="h-9 w-9 rounded-lg bg-white object-contain">@endif{{ $v['variant'] ?: $v['name'] }}</button>
                        @endforeach
                    </div>
                </fieldset>
            @endif
            @if ($sizeGuide && $optRows->isEmpty())
                <button type="button" class="mt-3 text-sm font-medium underline underline-offset-4" data-open-guide>{{ __('دليل المقاسات') }}</button>
            @endif
            @if ($sizeGuide)@include('store.size-guide', ['guide' => $sizeGuide])@endif

            {{-- خيارات المنتج وخدماته الإضافية (إضافات الصنف): اختيار واحد أو متعدد بحدوده، والزيادة تُضاف إلى السعر --}}
            <div id="mods" class="mt-6 space-y-5 empty:hidden" data-mods></div>
            </div>
            @if ($orderForm)@include('store.order-form', ['at' => $at])@endif

            <div style="order:20">
            @if ($head->store_note)
                <details class="mt-5 rounded-xl border border-slate-200 px-4 py-3 dark:border-slate-700" data-note>
                    <summary class="flex cursor-pointer list-none items-center justify-between text-sm font-bold">{{ __('إضافة ملاحظة') }} <span class="text-slate-400" aria-hidden="true">+</span></summary>
                    <label class="sr-only" for="lineNote">{{ __('ملاحظتك على المنتج') }}</label>
                    <textarea id="lineNote" rows="2" maxlength="300" class="input mt-2" placeholder="{{ __('مثال: اكتب الاسم على البطاقة') }}"></textarea>
                    <p class="mt-1 text-xs text-slate-500">{{ __('تصل ملاحظتك إلى المتجر مع الطلب.') }}</p>
                </details>
            @endif

            {{-- المبيعات وآخر شراء ونقاط الولاء والتقسيط (TAS-2842) --}}
            <div class="mt-6 empty:hidden" id="proofBox">@include('store.product-proof', ['price' => $price])</div>

            {{-- التوفر فوق أزرار الشراء: فرع الاستلام وتغييره، أو حالة المخزون للتوصيل فقط --}}
            <div class="mt-6">
                @if ($vehicle['request'] ?? false)
                    {{-- السيارة بوضع «طلب شراء» (TAS-3952): التوفر في الفروع أسفل الصفحة، فلا فرع استلام ولا «خلال دقائق» --}}
                @elseif ($branches && ! $digital && ! $remote)
                    @include('store.pickup-row', ['id' => 'pickupRow'])
                @else
                    <div id="stockMsg" class="text-sm font-medium"></div>
                @endif
                {{-- الشراء المسبق (TAS-2878): موعد الوصول وطريقة الدفع --}}
                <div id="preBox" class="mt-3 hidden rounded-xl border border-slate-200 p-3 text-sm dark:border-slate-700" data-preorder></div>
            </div>
            {{-- عروض الكمية (TAS-3959): «قطعة 89» و«قطعتان 159، وفّر 19»، واختيار البطاقة يضبط الكمية --}}
            <div id="dealBox" class="mt-4 hidden" data-qty-deals></div>
            @include('store.buy-bar')
            {{-- الهدية (TAS-3955): «اشترِ X واحصل على Y مجانًا» كما يعرضها جرير — صورتها واسمها و«مجانًا» وقيمتها مشطوبة، وتُضاف تلقائيًا في السلة --}}
            <div id="giftBox" class="mt-4 hidden rounded-2xl border border-slate-200 p-4 dark:border-slate-800" data-gift></div>
            {{-- شريط الثقة (TAS-2976) --}}
            @if ($pdp['trust']['on'])
                @php $trust = \App\Models\OnlineStore::trustItems($pdp['trust']); @endphp
                <ul class="mt-4 grid divide-x divide-slate-200 rounded-2xl border border-slate-200 text-center text-xs font-medium rtl:divide-x-reverse dark:divide-slate-800 dark:border-slate-800 sm:text-sm" style="grid-template-columns: repeat({{ count($trust) }}, minmax(0, 1fr))" data-trust>
                    @foreach ($trust as $t)<li class="flex flex-col items-center gap-1.5 px-2 py-3">@include('store.icon', ['icon' => $t['icon'], 'class' => 'h-6 w-6 text-brand-600 dark:text-brand-400'])<span class="leading-snug">{{ $t['text'] }}</span></li>@endforeach
                </ul>
            @endif
            @if ($head->store_gift)
                <button type="button" id="giftBtn" class="mt-3 flex w-full items-center justify-center gap-2 rounded-xl border border-dashed border-slate-300 py-3 text-sm font-semibold transition hover:border-slate-500 dark:border-slate-600 dark:hover:border-slate-400" data-gift-open>
                    <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 12v9H4v-9M2 7h20v5H2zM12 21V7M12 7H7.5a2.5 2.5 0 1 1 0-5C11 2 12 7 12 7zM12 7h4.5a2.5 2.5 0 1 0 0-5C13 2 12 7 12 7z"/></svg>
                    {{ __('أهدِ من تحب — أرسل كهدية') }}
                </button>
            @endif
            @unless ($vehicle['request'] ?? false)
            <ul class="mt-6 space-y-2 rounded-2xl bg-white p-4 text-sm text-slate-600 ring-1 ring-slate-200 dark:bg-slate-900 dark:text-slate-300 dark:ring-slate-800">
                @if ($digital)
                    @include('store.digital-ways', ['mark' => '✓ '])
                @elseif ($remote)
                    <li data-remote-service>✓ {{ __('تسليم عن بُعد بلا استلام ولا توصيل: يتابع المتجر طلبك بعد تأكيد الدفع') }}</li>
                @else
                @php $preInfo = \App\Services\Preorders::info($head, $store); @endphp
                {{-- الصنف المسبق (TAS-2878): الاستلام بعد وصوله لا «خلال دقائق» --}}
                @if ($store->pickup)<li>✓ {{ $preInfo ? ($preInfo['eta_label'] ? __('الاستلام من الفرع الذي تختاره بعد وصول المنتج (المتوقع :date)', ['date' => $preInfo['eta_label']]) : __('الاستلام من الفرع الذي تختاره بعد وصول المنتج')) : ($store->prep_minutes !== null ? __('الاستلام من الفرع الذي تختاره خلال :n دقيقة تقريبًا', ['n' => $store->prep_minutes]) : __('الاستلام من الفرع الذي تختاره')) }}</li>@endif
                @if ($store->delivery && ! $ownDelivery)<li>✓ {{ $carrierNames->isNotEmpty() ? __('توصيل عبر :carriers، ورسومه تظهر عند إتمام الطلب', ['carriers' => $carrierNames->join(__('، '), __(' أو '))]) : __('توصيل بشركة شحن، ورسومه تظهر عند إتمام الطلب') }}</li>@elseif ($store->delivery)<li>✓ {{ $zones->isNotEmpty() ? __('توصيل لمناطق محددة') : ((float) $store->delivery_fee ? __('توصيل برسوم :fee', ['fee' => $f($store->delivery_fee).' '.$cur]) : __('توصيل مجاني')) }}</li>@endif
                @endif
                <li>✓ {{ $cod && ! ($remote && ! $digital) ? ($digital ? __('الدفع للمتجر مباشرة، ويصلك المنتج بعد أن يؤكده') : __('الدفع عند الاستلام: نقدًا أو بالشبكة')) : __('دفع إلكتروني آمن عند إتمام الطلب') }}</li>
            </ul>
            @endunless
            </div>
        </div>
    </div>

    @if ($vehicle['showcase'] ?? null)@include('store.vehicle-showcase', ['part' => 'body'])@endif
    <div class="mt-10 max-w-none scroll-mt-36 space-y-3" id="veh-specs" data-section="details">
            @if ($vehicle)@include('store.vehicle-details')@endif
            @if ($specs)
                <details class="card group" open>
                    <summary class="flex cursor-pointer list-none items-center justify-between text-lg font-bold">{{ __('المواصفات') }} <span class="text-slate-400 transition group-open:rotate-180" aria-hidden="true">⌄</span></summary>
                    <dl class="mt-3 divide-y divide-slate-100 overflow-hidden rounded-xl border border-slate-200 text-sm dark:divide-slate-800 dark:border-slate-800" data-specs>
                        @foreach ($specs as $k => $v)<div class="grid grid-cols-3 gap-3 px-3 py-2.5"><dt class="text-slate-500">{{ $k }}</dt><dd class="col-span-2 font-medium">{{ $v }}</dd></div>@endforeach
                    </dl>
                </details>
            @endif
            {{-- مسببات الحساسية والحقائق الغذائية (TAS-3642): ما كتبه التاجر فقط، ولا يظهر القسم إن كانت فارغة --}}
            @if (($facts['allergens'] ?? null) || ($facts['nutrition'] ?? null))
                <details class="card group" open data-facts>
                    <summary class="flex cursor-pointer list-none items-center justify-between text-lg font-bold">{{ __('الحقائق الغذائية') }} <span class="text-slate-400 transition group-open:rotate-180" aria-hidden="true">⌄</span></summary>
                    @if ($facts['allergens'])
                        <p class="mt-3 text-sm font-bold">{{ __('يحتوي على مسببات الحساسية التالية') }}</p>
                        <div class="mt-2 flex flex-wrap gap-1.5">@foreach ($facts['allergens'] as $a)<span class="inline-flex items-center gap-1.5 rounded-full bg-slate-100 px-2.5 py-1 text-xs font-semibold dark:bg-slate-800"><span aria-hidden="true">{{ $a['icon'] }}</span>{{ $a['name'] }}</span>@endforeach</div>
                    @endif
                    @if ($facts['nutrition'])
                        <dl class="mt-3 grid gap-x-6 text-sm sm:grid-cols-2">
                            @foreach ($facts['nutrition'] as $n)<div class="flex items-baseline justify-between gap-2 border-b border-slate-100 py-2 dark:border-slate-800"><dt class="text-slate-500">{{ $n['name'] }} <span class="text-xs">({{ $n['unit'] }})</span></dt><dd class="font-bold tabular-nums" dir="ltr">{{ rtrim(rtrim(number_format($n['value'], 2, '.', ''), '0'), '.') }}</dd></div>@endforeach
                        </dl>
                    @endif
                </details>
            @endif
            <details class="card group" data-shipping>
                <summary class="flex cursor-pointer list-none items-center justify-between text-lg font-bold">{{ $digital ? __('التوصيل والاسترجاع') : __('الشحن والاسترجاع') }} <span class="text-slate-400 transition group-open:rotate-180" aria-hidden="true">⌄</span></summary>
                <ul class="mt-3 list-disc space-y-1.5 ps-5 text-sm leading-6 text-slate-600 dark:text-slate-300">
                    @if ($digital)
                    @include('store.digital-ways', ['full' => true])
                    <li>{{ __('بلا شحن ولا استلام من الفرع.') }}</li>
                    {{-- سياسة الاسترجاع التي ضبطها المالك للصنف (TAS-3960) --}}
                    <li data-digital-refund>{{ \App\Services\DigitalRefunds::text($head) }}@if ($store->phone) {{ __('للاستفسار:') }} <a href="tel:{{ $store->phone }}" class="underline" dir="ltr">{{ $store->phone }}</a>@endif</li>
                    @elseif ($remote)
                    <li>{{ __('خدمة تُنفَّذ عن بُعد: بلا شحن ولا استلام من الفرع، ويسلّمك المتجر العمل في صفحة الطلب.') }}</li>
                    <li>{{ __('يمكن إلغاء الطلب من صفحة تتبعه قبل أن يبدأ الفرع تجهيزه.') }}</li>
                    <li>{{ __('المنتج الرقمي لا يُسترد بعد فتح الرمز أو تحميل الملف.') }}@if ($store->phone) {{ __('للاستفسار:') }} <a href="tel:{{ $store->phone }}" class="underline" dir="ltr">{{ $store->phone }}</a>@endif</li>
                    @else
                    @if ($store->pickup)<li>{{ ($preInfo ?? null) ? __('الاستلام من الفرع الذي تختاره بعد وصول المنتج.') : ($store->prep_minutes !== null ? __('الاستلام من الفرع الذي تختاره بعد التجهيز خلال :n دقيقة تقريبًا.', ['n' => $store->prep_minutes]) : __('الاستلام من الفرع الذي تختاره بعد التجهيز.')) }}</li>@endif
                    @if ($store->delivery && ! $ownDelivery)<li>{{ $carrierNames->isNotEmpty() ? __('التوصيل عبر :carriers، ورسومه ومدته تظهر عند إتمام الطلب.', ['carriers' => $carrierNames->join(__('، '), __(' أو '))]) : __('التوصيل بشركة شحن، ورسومه ومدته تظهر عند إتمام الطلب.') }}</li>@elseif ($store->delivery)<li>{{ $zones->isNotEmpty() ? __('التوصيل لمناطق محددة تظهر رسومها ومدتها عند إتمام الطلب') : ((float) $store->delivery_fee ? __('التوصيل برسوم :fee', ['fee' => $f($store->delivery_fee).' '.$cur]) : __('التوصيل مجاني')) }}@if ($store->free_delivery_over !== null && (float) $store->delivery_fee){{ __('، ومجاني للطلبات فوق :amount', ['amount' => $f($store->free_delivery_over).' '.$cur]) }}@endif.</li>@endif
                    <li>{{ __('يمكن إلغاء الطلب من صفحة تتبعه قبل أن يبدأ الفرع تجهيزه.') }}</li>
                    {{-- قاعدة الصنف تسبق سياسة المتجر (TAS-3606) --}}
                    <li>{{ match ($head->return_rule) {
                        'none' => __('هذا المنتج لا يُسترجع ولا يُستبدل.'),
                        'days' => (int) $head->return_days === 0 ? __('ضمان الاسترجاع: إن لم يناسبك يُسترجع من الفرع بالفاتورة في يوم الشراء.') : __('ضمان الاسترجاع: إن لم يناسبك يُسترجع من الفرع بالفاتورة خلال :period من الشراء.', ['period' => \App\Support\SalesPolicy::days((int) $head->return_days)]),
                        default => __('الاسترجاع والاستبدال من الفرع بالفاتورة وفق سياسة المتجر.'),
                    } }}@if ($store->phone) {{ __('للاستفسار:') }} <a href="tel:{{ $store->phone }}" class="underline" dir="ltr">{{ $store->phone }}</a>@endif</li>
                    @endif
                </ul>
            </details>
    </div>

    @include('store.promo-banners', ['place' => 'product', 'class' => 'mt-10'.($promos->count() > 1 ? ' sm:grid-cols-2' : '')])

    @if ($reviews)
        {{-- التقييمات (TAS-2843): المتوسط وتوزيع النجوم، والقائمة بالترتيب والتصفية --}}
        <section class="mt-10 scroll-mt-24" id="reviews" data-section="reviews" data-reviews-url="{{ \App\Support\StoreDomain::route('store.reviews', [$store->slug, $head->public_id]) }}">
            <h2 class="mb-4 text-xl font-bold">{{ __('تقييمات العملاء') }}@if ($reviews['count']) <span class="text-base font-normal text-slate-500 tabular-nums">({{ $reviews['count'] }})</span>@endif</h2>
            @if (! $reviews['count'])
                <div class="card flex flex-col items-center gap-2 py-8 text-center" data-reviews-empty>
                    @include('store.stars', ['v' => 0, 'size' => 'h-6 w-6'])
                    <p class="font-semibold">{{ __('لا توجد تقييمات بعد') }}</p>
                    <p class="text-sm text-slate-500">{{ __('يقيّم المنتج من اشتراه بعد استلام طلبه.') }}</p>
                </div>
            @else
                <div class="grid gap-6 lg:grid-cols-[18rem_minmax(0,1fr)]">
                    <div class="card h-fit lg:sticky lg:top-[calc(6rem+var(--closed-h,0px))]" data-reviews-summary>
                        <div class="flex items-end gap-3">
                            <span class="text-5xl font-bold tabular-nums leading-none" data-reviews-avg>{{ number_format($reviews['avg'], 1) }}</span>
                            <div class="pb-1">@include('store.stars', ['v' => $reviews['avg'], 'size' => 'h-5 w-5'])<div class="mt-1 text-xs text-slate-500">{{ __('من :n تقييم', ['n' => $reviews['count']]) }}</div></div>
                        </div>
                        <div class="mt-5 space-y-1.5" role="group" aria-label="{{ __('تصفية بالنجوم') }}">
                            @foreach ($reviews['dist'] as $s => $n)
                                <button type="button" class="group flex w-full items-center gap-2 rounded-lg px-1 py-1 text-sm transition hover:bg-slate-100 disabled:cursor-default disabled:opacity-50 disabled:hover:bg-transparent aria-pressed:bg-slate-100 dark:hover:bg-slate-800 dark:aria-pressed:bg-slate-800" data-stars-filter="{{ $s }}" aria-pressed="false" @disabled(! $n)>
                                    <span class="w-3 tabular-nums">{{ $s }}</span><svg class="h-3.5 w-3.5 text-amber-400" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path d="M10 1.5l2.6 5.4 5.9.8-4.3 4.1 1 5.8L10 14.8l-5.2 2.8 1-5.8L1.5 7.7l5.9-.8z"/></svg>
                                    <span class="h-2 flex-1 overflow-hidden rounded-full bg-slate-100 dark:bg-slate-800"><span class="block h-full rounded-full bg-amber-400" style="width: {{ round($n / $reviews['count'] * 100) }}%"></span></span>
                                    <span class="w-8 text-end tabular-nums text-slate-500">{{ $n }}</span>
                                </button>
                            @endforeach
                        </div>
                    </div>
                    <div>
                        <div class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-200 pb-3 dark:border-slate-800">
                            <div class="flex flex-wrap items-center gap-2 text-sm">
                                <span class="hidden text-slate-500" data-stars-chip><button type="button" class="badge gap-1 !px-2.5 !py-1" data-stars-clear aria-label="{{ __('مسح الفلاتر') }}"><span class="tabular-nums" data-stars-n></span><span class="text-amber-400" aria-hidden="true">★</span> <span aria-hidden="true">×</span></button></span>
                            </div>
                            <label class="flex items-center gap-2 text-sm"><span class="text-slate-500">{{ __('ترتيب حسب:') }}</span>
                                <select class="input !w-auto !py-1.5 text-sm" data-reviews-sort>
                                    @foreach (\App\Services\ProductReviews::SORTS as $k => $label)<option value="{{ $k }}" @disabled($k === 'photos' && ! $reviews['photos'])>{{ __($label) }}</option>@endforeach
                                </select>
                            </label>
                        </div>
                        <div class="divide-y divide-slate-100 dark:divide-slate-800" data-reviews-list aria-live="polite">@include('store.review-items', ['rows' => $reviews['rows']])</div>
                        <p class="hidden py-8 text-center text-sm text-slate-500" data-reviews-none>{{ __('لا توجد تقييمات مطابقة.') }}</p>
                        <button type="button" class="btn btn-ghost mt-2 w-full @unless ($reviews['rows']->hasMorePages()) hidden @endunless" data-reviews-more data-next="{{ $reviews['rows']->hasMorePages() ? 2 : '' }}">{{ __('عرض المزيد من التقييمات') }}</button>
                    </div>
                </div>
            @endif
        </section>
    @endif

    {{-- المنتجات المرتبطة التي اختارها التاجر في نموذج الطلب (TAS-2924) --}}
    @if ($related->isNotEmpty())
        <section class="mt-10" data-section="related">
            <h2 class="mb-4 text-xl font-bold">{{ __('منتجات مرتبطة') }}</h2>
            <div class="-mx-4 flex snap-x gap-3 overflow-x-auto px-4 pb-2 sm:mx-0 sm:grid sm:grid-cols-3 sm:overflow-visible sm:px-0 lg:grid-cols-4 xl:grid-cols-5 2xl:grid-cols-6">
                @foreach ($related as $t)<div class="w-44 shrink-0 snap-start sm:w-auto">@include('store.card', ['t' => $t])</div>@endforeach
            </div>
        </section>
    @endif

    {{-- البدائل ويُشترى معه (TAS-2980) --}}
    @foreach (['alternatives' => __('البدائل'), 'complements' => __('يُشترى معه')] as $sec => $title)
        @if (($$sec ?? collect())->isNotEmpty())
            <section class="mt-10" data-section="{{ $sec }}">
                <h2 class="mb-4 text-xl font-bold">{{ $title }}</h2>
                {{-- «اشترِها معًا» (TAS-3950): هذا المنتج بخياره المختار مع حتى 3 مكملات تُضاف مباشرة ومتوفرة، بإجمالي يتحدث وزر واحد --}}
                @php $bundle = $sec === 'complements' ? $complements->filter(fn ($t) => $t['add'] && ($t['stock'] === null || $t['stock'] > 0))->take(3)->values() : collect(); @endphp
                @if ($bundle->isNotEmpty())
                    <div class="mb-5 rounded-2xl border border-slate-200 p-4 dark:border-slate-800" data-bundle>
                        <p class="text-sm font-bold">{{ __('اشترِها معًا') }}</p>
                        <ul class="mt-3 grid gap-2 sm:grid-cols-2 lg:grid-cols-4" role="list">
                            <li><label class="flex cursor-pointer items-center gap-3 rounded-xl border border-slate-200 p-2 has-[:checked]:border-slate-900 dark:border-slate-700 dark:has-[:checked]:border-white">
                                <input type="checkbox" class="h-4 w-4 shrink-0 accent-current" checked data-bundle-main>
                                @if ($img)<img src="{{ $img }}" alt="" class="size-12 shrink-0 rounded-lg bg-slate-50 object-cover dark:bg-slate-800">@endif
                                <span class="min-w-0 flex-1"><span class="block truncate text-sm font-medium">{{ __('هذا المنتج') }}</span><span class="text-xs font-semibold tabular-nums" data-bundle-main-price></span></span>
                            </label></li>
                            @foreach ($bundle as $t)
                                <li><label class="flex cursor-pointer items-center gap-3 rounded-xl border border-slate-200 p-2 has-[:checked]:border-slate-900 dark:border-slate-700 dark:has-[:checked]:border-white">
                                    <input type="checkbox" class="h-4 w-4 shrink-0 accent-current" checked data-bundle-item="{{ $t['add'] }}" data-price="{{ $t['price'] }}" data-stock="{{ $t['stock'] }}">
                                    @if ($t['img'])<img src="{{ $t['img'] }}" alt="" loading="lazy" class="size-12 shrink-0 rounded-lg bg-slate-50 object-cover dark:bg-slate-800">@endif
                                    <span class="min-w-0 flex-1"><span class="block truncate text-sm font-medium">{{ $t['name'] }}</span><span class="text-xs font-semibold tabular-nums">{{ $f($t['price']) }} {{ $cur }}</span></span>
                                </label></li>
                            @endforeach
                        </ul>
                        <div class="mt-3 flex flex-wrap items-center justify-between gap-3">
                            <p class="text-sm">{{ __('الإجمالي') }} <span class="text-lg font-extrabold tabular-nums" data-bundle-total></span> {{ $cur }}</p>
                            <button type="button" class="btn btn-primary gap-2" data-bundle-add>{{ __('أضف المحدد إلى السلة') }}<span class="grid min-w-6 place-items-center rounded-full bg-white/20 px-1.5 text-xs tabular-nums dark:bg-black/10" data-bundle-count></span></button>
                        </div>
                    </div>
                @endif
                <div class="-mx-4 flex snap-x gap-3 overflow-x-auto px-4 pb-2 sm:mx-0 sm:grid sm:grid-cols-3 sm:overflow-visible sm:px-0 lg:grid-cols-4 xl:grid-cols-5 2xl:grid-cols-6">
                    @foreach ($$sec as $t)<div class="w-44 shrink-0 snap-start sm:w-auto">@include('store.card', ['t' => $t])</div>@endforeach
                </div>
            </section>
        @endif
    @endforeach

    @if ($similar->isNotEmpty())
        <section class="mt-10" data-section="similar">
            <h2 class="mb-4 text-xl font-bold">{{ __('منتجات مشابهة') }}</h2>
            <div class="-mx-4 flex snap-x gap-3 overflow-x-auto px-4 pb-2 sm:mx-0 sm:grid sm:grid-cols-3 sm:overflow-visible sm:px-0 lg:grid-cols-4 xl:grid-cols-5 2xl:grid-cols-6">
                @foreach ($similar->take(4) as $t)<div class="w-44 shrink-0 snap-start sm:w-auto">@include('store.card', ['t' => $t])</div>@endforeach
            </div>
        </section>
    @endif

    @if ($recentOn ?? false)<div data-viewed-at="{{ $head->public_id }}"></div>@endif

 @if ($reviews && $reviews['count'] && $pdp['float_rating'])
        {{-- شارة التقييم العائمة (TAS-2842): تظهر بعد تجاوز العنوان وتختفي عند قسم التقييمات، والنقر ينقل إليه --}}
        <a href="#reviews" id="rateFloat" class="rate-float fixed start-4 z-30 inline-flex items-center gap-1.5 rounded-full bg-white px-3.5 py-2 text-sm font-semibold shadow-lg ring-1 ring-slate-200 dark:bg-slate-900 dark:ring-slate-700" aria-label="{{ __('التقييم :avg من 5، :n تقييم', ['avg' => number_format($reviews['avg'], 1), 'n' => $reviews['count']]) }}" data-rate-float>
            <svg class="h-4 w-4 text-amber-400" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path d="M10 1.5l2.6 5.4 5.9.8-4.3 4.1 1 5.8L10 14.8l-5.2 2.8 1-5.8L1.5 7.7l5.9-.8z"/></svg>
            <span class="tabular-nums">{{ number_format($reviews['avg'], 1) }}</span><span class="font-normal text-slate-500 tabular-nums">({{ $reviews['count'] }})</span>
        </a>
    @endif

    @if ($buyBar['sticky'])<div class="lg:hidden" style="height: var(--buybar-h, 0px)" aria-hidden="true"></div>@endif

    @if ($head->store_gift)
        <dialog id="giftDlg" aria-labelledby="giftTitle" class="m-auto w-[min(28rem,calc(100%-2rem))] rounded-2xl bg-white p-0 text-slate-900 shadow-2xl backdrop:bg-black/50 dark:bg-slate-900 dark:text-slate-100">
            <form method="dialog" class="p-5" id="giftForm" novalidate>
                <div class="mb-4 flex items-center justify-between gap-3"><h2 id="giftTitle" class="text-lg font-bold">🎁 {{ __('أرسل كهدية') }}</h2><button type="button" class="icon-btn text-xl" data-gift-close aria-label="{{ __('إغلاق') }}">×</button></div>
                <p class="mb-4 text-sm text-slate-500">{{ __('نجهّز المنتج هدية باسم من تحب، ونرفق رسالتك معه.') }}</p>
                <div class="space-y-3">
                    <div><label class="label" for="gf-name">{{ __('اسم المستلم') }}</label><input id="gf-name" class="input" required maxlength="120" autocomplete="off"></div>
                    <div><label class="label" for="gf-phone">{{ __('جوال المستلم') }} <span class="text-xs font-normal text-slate-400">({{ __('اختياري') }})</span></label><input id="gf-phone" class="input" inputmode="tel" dir="ltr" placeholder="05xxxxxxxx" maxlength="20" autocomplete="off"></div>
                    <div><label class="label" for="gf-msg">{{ __('رسالة الإهداء') }} <span class="text-xs font-normal text-slate-400">({{ __('اختياري') }})</span></label><textarea id="gf-msg" class="input" rows="3" maxlength="300" placeholder="{{ __('كل عام وأنت بخير') }}"></textarea></div>
                    <label class="flex items-center gap-2 text-sm"><input type="checkbox" id="gf-hide" class="rounded" checked> {{ __('إخفاء السعر عن المستلم') }}</label>
                    <p id="gf-err" class="hidden text-sm text-rose-600" role="alert"></p>
                </div>
                <button type="submit" class="btn btn-primary mt-5 w-full !py-3">{{ __('متابعة إلى إتمام الطلب') }}</button>
            </form>
        </dialog>
    @endif
    <style>
        .desc-clamp.is-clamped { max-height: 8.75rem; overflow: hidden; -webkit-mask-image: linear-gradient(#000 55%, transparent); mask-image: linear-gradient(#000 55%, transparent); }
        .opt { border-color: rgb(203 213 225); }
        .opt:has(input:checked) { border-color: currentColor; box-shadow: inset 0 0 0 1px currentColor; }
        .opt:has(input:disabled:not(:checked)) { opacity: .45; cursor: not-allowed; }
        .dark .opt { border-color: rgb(51 65 85); }
        .dark .opt:has(input:checked) { border-color: #fff; }
        .rate-float { bottom: 1.5rem; opacity: 0; translate: 0 .75rem; pointer-events: none; transition: opacity .2s, translate .2s; }
        .rate-float.is-on { opacity: 1; translate: none; pointer-events: auto; }
        @media (max-width: 1023.98px) { .rate-float { bottom: calc(var(--bnav-h, 0px) + var(--buybar-h, 0px) + 1rem); } }
        [data-group].is-invalid { outline: 2px solid rgb(225 29 72); outline-offset: 6px; border-radius: .75rem; }
    </style>
@include('store.theme-blocks', ['at' => 'after']){{-- أقسام المحرر المرئي بعد محتوى الصفحة (TAS-3757) --}}
@endsection

{{-- مشاهدة منتج لأدوات التسويق (TAS-4162) --}}
@push('scripts')<script>addEventListener('load', () => window.storeTrack?.('view_item', {items: [{{ \Illuminate\Support\Js::from(['id' => $head->public_id, 'name' => $head->label(), 'price' => collect($products)->firstWhere('id', $selected['id'] ?? null)['price'] ?? null, 'category' => $head->category?->label(), 'qty' => 1]) }}]}));</script>@endpush
@push('scripts')
@if ($vehicle['view360'] ?? null)@vite('resources/js/vehicle-360.js')@endif
<script>
// تقييمات المنتج (TAS-2843): الترتيب والتصفية بالنجوم و«المزيد» تُحمّل من الخادم
(() => {
    const box = document.querySelector('[data-section="reviews"][data-reviews-url]'), list = box?.querySelector('[data-reviews-list]');
    if (!list) return;
    const sort = box.querySelector('[data-reviews-sort]'), more = box.querySelector('[data-reviews-more]'), none = box.querySelector('[data-reviews-none]'), chip = box.querySelector('[data-stars-chip]');
    let stars = 0, busy = false;
    const load = async (page) => {
        if (busy) return; busy = true;
        const q = new URLSearchParams({sort: sort.value, page}); if (stars) q.set('stars', stars);
        try {
            const r = await fetch(box.dataset.reviewsUrl + '?' + q, {headers: {Accept: 'application/json'}});
            const d = await r.json();
            page === 1 ? list.innerHTML = d.html : list.insertAdjacentHTML('beforeend', d.html);
            more.classList.toggle('hidden', !d.next); more.dataset.next = d.next || '';
            none.classList.toggle('hidden', d.total > 0);
        } finally { busy = false; }
    };
    sort.addEventListener('change', () => load(1));
    more.addEventListener('click', () => more.dataset.next && load(+more.dataset.next));
    const setStars = (n) => {
        stars = stars === n ? 0 : n;
        box.querySelectorAll('[data-stars-filter]').forEach(b => b.setAttribute('aria-pressed', String(+b.dataset.starsFilter === stars)));
        chip.classList.toggle('hidden', !stars); chip.querySelector('[data-stars-n]').textContent = stars || '';
        load(1);
    };
    box.querySelectorAll('[data-stars-filter]').forEach(b => b.addEventListener('click', () => setStars(+b.dataset.starsFilter)));
    chip.querySelector('[data-stars-clear]').addEventListener('click', () => setStars(stars));
})();
(() => {
    const QUOTE = {{ Illuminate\Support\Js::from(route('store.quote', $store->slug, false)) }};
    const V = {{ Illuminate\Support\Js::from($variants->map(fn ($v) => ['id' => $v['id'], 'pid' => $v['pid'], 'price' => $v['price'], 'offer' => $v['offer'], 'was' => $v['was'] ?? null, 'stock' => $v['stock'], 'pre' => $v['pre'] ?? null, 'gift' => $v['gift'] ?? null, 'deals' => $v['deals'] ?? [], 'vals' => (object) $v['vals'], 'label' => $v['variant'] ?: $v['name']])) }};
    const IMG = {{ Illuminate\Support\Js::from($images) }}, BR = {{ Illuminate\Support\Js::from($branches) }};
    const PAY = {{ Illuminate\Support\Js::from(\App\Support\StoreDomain::route('store.checkout', $store->slug)) }}, GROUPS = {{ Illuminate\Support\Js::from($groups) }}, SLUG = @json($store->slug);
    // داخل لوحة المتجر أو نافذته (TAS-2925) يفتح إتمام الطلب في الصفحة الأصلية
    const goPay = () => { try { if (window.top !== window && window.top.location.host === location.host) { window.top.location.href = PAY; return; } } catch {} location.href = PAY; };
    const $ = id => document.getElementById(id), money = v => (+v).toLocaleString('en', {minimumFractionDigits: 2, maximumFractionDigits: 2});
    const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'})[c]);
    let cur = V.find(v => v.id === {{ $sel['id'] }}) || V[0], imgAt = 0;
    // نموذج الطلب (TAS-2924): زر الإضافة باسمه («إضافة الطلب إلى السلة» أو ما كتبه التاجر)
    const OFB = $('orderForm'), OFL = @json($orderForm ? ($orderForm['button'] ?: __('إضافة الطلب إلى السلة')) : null), UPLOAD = @json(\App\Support\StoreDomain::route('store.form-upload', $store->slug));
    if (OFB) { const l = $('addBtn').querySelector('span'); if (l) l.textContent = OFL; $('addBtn').setAttribute('aria-label', OFL); }
    const ADD_HTML = $('addBtn').innerHTML, ADD_ARIA = $('addBtn').getAttribute('aria-label'), STOCK = @json($pdp['stock']);

    // السيارة (TAS-2931): تبويبات تصنيف الصور (خارجية وداخلية…) للون المختار، وورقة الفئة، وسعر حاسبة التمويل
    const VEH = {{ Illuminate\Support\Js::from($vehicle ? ['photos' => (object) $vehicle['photos'], 'cats' => $vehicle['cats'], 'order' => array_map('strval', array_keys($vehicle['cats'])), 'v360' => $vehicle['view360']] : null) }};
    let vehCat = '', kill360 = null;
    const catOf = u => (VEH && VEH.photos[String(u).split('/').pop()]) || 'ext';
    // معاينة 360° (TAS-3021): مجموعة لون المتغير المختار، وإلا مجموعة «كل الألوان»
    const v3 = k => { const M = VEH?.v360; if (!M) return null; const o = M.colour, c = o && cur.vals[o] != null ? String(cur.vals[o]) : ''; return M[k][c] ?? M[k][''] ?? null; };
    const LIVE = ['spin', 'pano'];
    function vehSwitch(p) {
        if (!VEH) return;
        window.VEH_PRICE = () => p;
        window.VEH_CUR = () => cur; window.VEH_V = V;
        document.querySelectorAll('[data-veh-for]').forEach(el => el.hidden = !el.dataset.vehFor.split(',').includes(String(cur.id)));
        window.VEH_CALC?.(); window.VEH_STOCK?.();
    }
    function images() {
        const all = IMG[cur.id] || [], order = VEH ? VEH.order : [];
        const cats = VEH ? [...new Set([...all.map(catOf), ...LIVE.filter(v3)])].sort((a, b) => order.indexOf(a) - order.indexOf(b)) : [];
        if (!cats.includes(vehCat)) vehCat = cats[0] || '';
        const live = LIVE.includes(vehCat), tabs = cats.length > 1 || live;
        // في تبويب 360° تبقى الصورة الأولى تحت العارض لتحفظ مقاس الإطار، وتختفي المصغرات
        const list = live ? all.slice(0, 1) : cats.length > 1 ? all.filter(u => catOf(u) === vehCat) : all;
        if ($('vehTabs')) $('vehTabs').innerHTML = tabs ? cats.map(c => `<button type="button" role="tab" data-vcat="${c}" aria-selected="${c === vehCat}" class="inline-flex shrink-0 items-center gap-1 rounded-full border px-3 py-1.5 text-xs font-semibold ${c === vehCat ? 'border-slate-900 bg-slate-900 text-white dark:border-white dark:bg-white dark:text-slate-900' : 'border-slate-200 dark:border-slate-700'}">${LIVE.includes(c) ? '<svg class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" aria-hidden="true"><path d="M21 12a9 9 0 1 1-3-6.7"/><path d="M21 4v5h-5"/></svg>' : ''}${esc(VEH.cats[c])}${LIVE.includes(c) ? '' : ` <span class="tabular-nums opacity-70">${all.filter(u => catOf(u) === c).length}</span>`}</button>`).join('') : '';
        $('mainImg').classList.toggle('hidden', !list.length); $('noImg').classList.toggle('hidden', !!list.length); $('noImg').classList.toggle('flex', !list.length);
        if (list.length) $('mainImg').src = list[0]; imgAt = 0; $('lbOpen')?.classList.toggle('hidden', !list.length || live);
        kill360?.(); kill360 = null;
        if (live) {
            if (window.Veh360) kill360 = Veh360[vehCat]($('mainBox'), v3(vehCat));
            else addEventListener('DOMContentLoaded', images, {once: true}); // الحزمة (module) تعمل بعد هذا السكربت
        }
        $('thumbs').innerHTML = !live && list.length > 1 ? list.map((u, i) => `<button type="button" data-img="${esc(u)}" class="h-20 w-20 shrink-0 overflow-hidden rounded-xl border-2 bg-white ${i ? 'border-transparent' : 'border-slate-900 dark:border-white'}"><img src="${esc(u)}" alt="" class="h-full w-full object-contain p-1"></button>`).join('') : '';
    }
    // فرع الاستلام: التوفر للخيار المختار بالكمية المطلوبة
    const pickup = $('pickupRow') ? Pickup.bind($('pickupRow'), {list: BR, need: {}}) : null;
    function branches() {
        if (!pickup) return;
        const out = cur.stock !== null && cur.stock <= 0;
        pickup.update({need: cur.stock === null ? {} : {[cur.id]: qty()}, out: () => out ? __('نفدت الكمية') : '', hint: `${__('التوفر الآن لـ«:name»').replace(':name', document.querySelector('h1').textContent.trim())}${V.length > 1 ? ' — ' + cur.label : ''}`});
    }
    // خيارات المنتج: مجموعة الاختيار الواحد أزرار اختيار، والمتعددة مربعات بحدها الأعلى، والخيار الافتراضي مختار مسبقًا
    const groups = () => GROUPS[cur.id] || [];
    function renderMods() {
        $('mods').innerHTML = groups().map(g => {
            // التكرار بعدد (TAS-3640): − والعدد و+ لكل خيار، والعدّاد «اخترت 4 من 6»
            if (g.qty) return `<fieldset data-group="${g.id}" data-qty class="min-w-0"><legend class="mb-2 flex w-full items-center justify-between gap-2 text-sm font-bold"><span>${esc(g.name)}</span><span class="text-xs font-normal text-slate-500">${g.min > 0 ? __('إجباري') : __('اختياري')}</span></legend>
                <div data-qc class="mb-2 text-xs font-semibold tabular-nums text-slate-600 dark:text-slate-300" aria-live="polite"></div>
                <div class="grid gap-2 sm:grid-cols-2">${g.options.map(o => `<div data-mo="${o.id}" class="opt flex items-center gap-2 rounded-xl border px-3 py-2 text-sm data-[on]:border-slate-900 dark:data-[on]:border-white">${o.img ? `<img src="${esc(o.img)}" alt="" loading="lazy" class="size-10 shrink-0 rounded-lg object-cover">` : ''}<span class="min-w-0 flex-1">${esc(o.name)}${o.price > 0 ? ` <span class="whitespace-nowrap text-xs font-semibold tabular-nums">+${money(o.price)} ${CUR}</span>` : ''}</span>
                    <button type="button" data-step="-1" class="grid size-9 shrink-0 place-items-center rounded-full border text-lg font-bold disabled:opacity-30" aria-label="${__('إنقاص')} ${esc(o.name)}">−</button><output class="w-6 text-center font-bold tabular-nums">${o.default ? 1 : 0}</output><button type="button" data-step="1" class="grid size-9 shrink-0 place-items-center rounded-full border text-lg font-bold disabled:opacity-30" aria-label="${__('زيادة')} ${esc(o.name)}">+</button></div>`).join('')}</div>
                <p class="mt-1 hidden text-xs text-rose-600" data-group-err></p></fieldset>`;
            const one = g.max === 1, rule = [g.min > 0 ? (g.min > 1 ? __('إجباري (:n على الأقل)').replace(':n', g.min) : __('إجباري')) : __('اختياري'), one ? __('اختر واحدًا') : g.max ? __('حتى :n').replace(':n', g.max) : __('اختر ما يناسبك')].join(' · ');
            return `<fieldset data-group="${g.id}" class="min-w-0"><legend class="mb-2 flex w-full items-center justify-between gap-2 text-sm font-bold"><span>${esc(g.name)}</span><span class="text-xs font-normal text-slate-500">${rule}</span></legend>
                ${g.options.some(o => o.img) ? `<div class="grid grid-cols-3 gap-2 sm:grid-cols-4" data-opt-tiles>${g.options.map(o => `<label class="opt opt-tile relative flex cursor-pointer flex-col overflow-hidden rounded-xl border text-center text-sm has-[:checked]:border-slate-900 has-[:checked]:ring-1 has-[:checked]:ring-slate-900 dark:has-[:checked]:border-white dark:has-[:checked]:ring-white"><input type="${one ? 'radio' : 'checkbox'}" name="g${g.id}" value="${o.id}" class="absolute end-2 top-2 h-4 w-4 accent-current" ${o.default ? 'checked' : ''}>${o.img ? `<img src="${esc(o.img)}" alt="" loading="lazy" class="aspect-square w-full bg-slate-50 object-cover dark:bg-slate-800">` : '<span class="grid aspect-square w-full place-items-center bg-slate-50 text-2xl text-slate-300 dark:bg-slate-800">✿</span>'}<span class="px-1.5 pt-1.5 leading-tight">${esc(o.name)}</span><span class="pb-1.5 text-xs font-semibold tabular-nums ${o.price > 0 ? '' : 'text-emerald-700 dark:text-emerald-400'}">${o.price > 0 ? '+' + money(o.price) + ' ' + CUR : __('مجانًا')}</span></label>`).join('')}</div>` : `<div class="grid gap-2 sm:grid-cols-2">${g.options.map(o => `<label class="opt flex cursor-pointer items-center gap-3 rounded-xl border px-3 py-2.5 text-sm"><input type="${one ? 'radio' : 'checkbox'}" name="g${g.id}" value="${o.id}" class="h-4 w-4 shrink-0 accent-current" ${o.default ? 'checked' : ''}><span class="min-w-0 flex-1">${esc(o.name)}</span><span class="shrink-0 text-xs font-semibold tabular-nums ${o.price > 0 ? '' : 'text-emerald-700 dark:text-emerald-400'}">${o.price > 0 ? '+' + money(o.price) + ' ' + CUR : __('مجانًا')}</span></label>`).join('')}</div>`}
                <p class="mt-1 hidden text-xs text-rose-600" data-group-err></p></fieldset>`;
        }).join('');
        limits();
    }
    // الخيارات المختارة في مجموعة: المكرر بعدده
    const selIds = g => g.qty
        ? [...$('mods').querySelectorAll(`[data-group="${g.id}"] [data-mo]`)].flatMap(r => Array(+r.querySelector('output').value).fill(+r.dataset.mo))
        : [...$('mods').querySelectorAll(`[data-group="${g.id}"] input:checked`)].map(i => +i.value);
    function limits() {
        groups().forEach(g => {
            if (g.qty) {
                const box = $('mods').querySelector(`[data-group="${g.id}"]`), n = selIds(g).length;
                box.querySelectorAll('[data-mo]').forEach(r => { const o = g.options.find(x => x.id === +r.dataset.mo), v = +r.querySelector('output').value;
                    r.querySelector('[data-step="-1"]').disabled = !v; r.querySelector('[data-step="1"]').disabled = !!((g.max && n >= g.max) || (o.max && v >= o.max)); r.toggleAttribute('data-on', v > 0); });
                box.querySelector('[data-qc]').textContent = (g.max ? __('اخترت :n من :max').replace(':max', g.max) : __('اخترت :n')).replace(':n', n);
                return;
            }
            if (g.max === 1 || !g.max) return;
            const box = $('mods').querySelector(`[data-group="${g.id}"]`), n = box.querySelectorAll('input:checked').length;
            box.querySelectorAll('input').forEach(i => i.disabled = !i.checked && n >= g.max);
        });
    }
    const picked = () => groups().flatMap(g => selIds(g).map(id => ({g, o: g.options.find(o => o.id === id)})));
    // الخيار المكرر يُكتب مرة واحدة بعدده «ماربل ×3»
    const pickedNames = list => Object.values(list.reduce((a, p) => ((a[p.o.id] ??= {name: p.o.name, n: 0}).n++, a), {})).map(x => x.name + (x.n > 1 ? ' ×' + x.n : ''));
    // نموذج الطلب: الحقول بشروط إظهارها، والمرفقات تُرفع فورًا وتُرسل رموزها، والخدمات الإضافية والمستعجل. الزيادة هنا للعرض، والخادم يحسبها من جديد
    const OF = OFB && (() => {
        const fields = [...OFB.querySelectorAll('[data-field]')], files = {};
        let busy = 0;
        const shown = () => fields.filter(el => !el.classList.contains('hidden'));
        const chosen = key => { const el = OFB.querySelector(`[data-field="${key}"]`); return el && !el.classList.contains('hidden') ? [...el.querySelectorAll('input:checked')].map(i => i.value) : []; };
        const vis = () => fields.forEach(el => { const c = el.dataset.showIf && JSON.parse(el.dataset.showIf); if (c) el.classList.toggle('hidden', !chosen(c.field).some(v => c.values.includes(v))); });
        function value(el) {
            const t = el.dataset.type;
            if (t === 'select') return el.querySelector('input:checked')?.value || '';
            if (t === 'multi') return [...el.querySelectorAll('input:checked')].map(i => i.value);
            if (t === 'file') return (files[el.dataset.field] || []).map(f => f.token);
            return (el.querySelector('input,textarea')?.value || '').trim();
        }
        const empty = v => Array.isArray(v) ? !v.length : v === '';
        const qtyOf = a => a.dataset.pricing === 'unit' ? Math.max(0, Math.min(+a.dataset.max, parseInt(a.querySelector('[data-addon-qty]').value, 10) || 0)) : (a.querySelector('[data-addon-check]').checked ? 1 : 0);
        const addons = () => [...OFB.querySelectorAll('[data-addon]')].map(a => ({a, q: qtyOf(a)})).filter(x => x.q);
        const rush = () => !!$('ofRush')?.checked;
        function plus(base) {
            let s = 0;
            shown().forEach(el => el.querySelectorAll('input[data-price]:checked').forEach(i => { s += +i.dataset.price; }));
            addons().forEach(({a, q}) => { const p = +a.dataset.price; s += a.dataset.pricing === 'unit' ? p * q : a.dataset.pricing === 'percent' ? base * p / 100 : p; });
            if (rush()) s += base * +OFB.querySelector('[data-rush]').dataset.rush / 100;
            return s;
        }
        const labels = () => [...shown().flatMap(el => [...el.querySelectorAll('input[data-label]:checked')].map(i => i.dataset.label)), ...addons().map(({a, q}) => a.dataset.label + (q > 1 ? ' × ' + q : '')), ...(rush() ? [__('طلب مستعجل')] : [])];
        function collect() {
            const f = {}, a = {};
            shown().forEach(el => { const v = value(el); if (!empty(v)) f[el.dataset.field] = v; });
            addons().forEach(({a: x, q}) => { a[x.dataset.addon] = q; });
            return Object.keys(f).length || Object.keys(a).length || rush() ? {f, a, rush: rush()} : null;
        }
        function check() {
            if (busy) { Cart.toast(__('انتظر حتى يكتمل رفع الملفات.')); return false; }
            let bad = null;
            fields.forEach(el => {
                const miss = !el.classList.contains('hidden') && !!el.dataset.required && empty(value(el)), err = el.querySelector('[data-of-err]');
                el.classList.toggle('is-invalid', miss); err.textContent = miss ? __('هذا الحقل مطلوب.') : ''; err.classList.toggle('hidden', !miss);
                if (miss && !bad) bad = el;
            });
            if (bad) { bad.scrollIntoView({block: 'center', behavior: 'smooth'}); Cart.toast(__('أكمل «:field».').replace(':field', bad.dataset.label)); return false; }
            return true;
        }
        const size = n => n >= 1048576 ? (n / 1048576).toFixed(1) + ' MB' : Math.max(1, Math.round(n / 1024)) + ' KB';
        function paint(el) {
            el.querySelector('[data-of-files]').innerHTML = (files[el.dataset.field] || []).map((f, i) => `<li class="flex items-center gap-2 rounded-lg border border-slate-200 py-1.5 pe-2 ps-1.5 text-sm dark:border-slate-700">`
                + `<button type="button" class="flex min-w-0 flex-1 items-center gap-2 rounded-md text-start hover:underline" data-of-view="${i}" title="${esc(__('معاينة'))}">`
                + (f.img ? `<img src="${f.url}" alt="" class="h-10 w-10 shrink-0 rounded-md bg-slate-100 object-cover dark:bg-slate-800">` : `<span class="grid h-10 w-10 shrink-0 place-items-center rounded-md bg-slate-100 text-[10px] font-bold uppercase text-slate-500 dark:bg-slate-800" aria-hidden="true">${esc((f.name.split('.').pop() || '').slice(0, 4))}</span>`)
                + `<span class="min-w-0 flex-1 truncate" dir="auto">${esc(f.name)}</span></button>`
                + `<span class="shrink-0 text-xs text-slate-500 tabular-nums" dir="ltr">${f.token ? size(f.size) : __('جارٍ الرفع…')}</span>${f.token ? `<button type="button" class="shrink-0 rounded px-1.5 text-slate-500 hover:text-rose-600" data-of-remove="${i}" aria-label="${esc(__('حذف :name').replace(':name', f.name))}">✕</button>` : ''}</li>`).join('');
        }
        // المعاينة من الملف نفسه على جهاز العميل، بلا تنزيل من الخادم
        const pv = document.getElementById('ofPreview');
        pv?.querySelector('[data-of-preview-close]').addEventListener('click', () => pv.close());
        pv?.addEventListener('click', e => { if (e.target === pv) pv.close(); });
        pv?.addEventListener('close', () => pv.querySelector('[data-of-preview-img]').removeAttribute('src'));
        function view(f) {
            if (!f.img || !pv) { window.open(f.url, '_blank', 'noopener'); return; }
            pv.querySelector('#ofPreviewName').textContent = f.name;
            pv.querySelector('[data-of-preview-img]').src = f.url;
            pv.showModal();
        }
        async function upload(el, list) {
            const key = el.dataset.field, max = +el.dataset.max, have = files[key] ||= [];
            for (const file of [...list]) {
                if (have.length >= max) { Cart.toast(__(':n ملفات على الأكثر.').replace(':n', max)); break; }
                if (file.size > 10485760) { Cart.toast(__('«:name» أكبر من 10 ميغابايت.').replace(':name', file.name)); continue; }
                // الصور التي يعرضها المتصفح تُعاين هنا، وغيرها (PDF وغيره) يُفتح في تبويب جديد
                const row = {name: file.name, size: file.size, token: null, url: URL.createObjectURL(file), img: /^image\/(jpeg|png|webp|gif)$/.test(file.type)}; have.push(row); busy++; paint(el);
                const fd = new FormData(); fd.append('product_id', cur.id); fd.append('field', key); fd.append('file', file);
                try {
                    const r = await fetch(UPLOAD, {method: 'POST', body: fd, headers: {Accept: 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content}});
                    const d = await r.json().catch(() => ({}));
                    if (!r.ok) throw new Error(d.errors ? Object.values(d.errors)[0][0] : d.message || __('تعذّر رفع الملف.'));
                    Object.assign(row, d);
                } catch (e) { have.splice(have.indexOf(row), 1); URL.revokeObjectURL(row.url); Cart.toast(e.message || __('تعذّر رفع الملف.')); }
                busy--; paint(el);
                el.classList.remove('is-invalid'); el.querySelector('[data-of-err]').classList.add('hidden');
            }
        }
        OFB.querySelectorAll('[data-type="file"]').forEach(el => {
            const input = el.querySelector('input[type=file]'), drop = el.querySelector('[data-of-drop]');
            input.addEventListener('change', () => { upload(el, input.files); input.value = ''; });
            drop.addEventListener('dragover', e => { e.preventDefault(); drop.classList.add('border-slate-900', 'dark:border-white'); });
            drop.addEventListener('dragleave', () => drop.classList.remove('border-slate-900', 'dark:border-white'));
            drop.addEventListener('drop', e => { e.preventDefault(); drop.classList.remove('border-slate-900', 'dark:border-white'); upload(el, e.dataTransfer.files); });
            el.querySelector('[data-of-files]').addEventListener('click', e => {
                const b = e.target.closest('[data-of-remove]'), v = e.target.closest('[data-of-view]');
                if (b) { URL.revokeObjectURL(files[el.dataset.field][+b.dataset.ofRemove].url); files[el.dataset.field].splice(+b.dataset.ofRemove, 1); paint(el); }
                if (v) view(files[el.dataset.field][+v.dataset.ofView]);
            });
        });
        OFB.addEventListener('click', e => {
            const b = e.target.closest('[data-addon-step]');
            if (!b) return;
            const a = b.closest('[data-addon]'), i = a.querySelector('[data-addon-qty]');
            i.value = Math.max(0, Math.min(+a.dataset.max, (parseInt(i.value, 10) || 0) + +b.dataset.addonStep)); render();
        });
        OFB.addEventListener('input', e => { const el = e.target.closest('[data-field]'); if (el && !empty(value(el))) { el.classList.remove('is-invalid'); el.querySelector('[data-of-err]').classList.add('hidden'); } vis(); render(); });
        vis();
        return {plus, labels, collect, check};
    })();
    const plus = () => picked().reduce((s, p) => s + p.o.price, 0) + (OF ? OF.plus(cur.price) : 0);
    // يمنع الإضافة قبل اختيار المجموعات الإجبارية، ويُبرز المجموعة الناقصة
    function extra() {
        let bad = null;
        groups().forEach(g => {
            const box = $('mods').querySelector(`[data-group="${g.id}"]`), n = selIds(g).length, miss = n < g.min;
            box.classList.toggle('is-invalid', miss); const err = box.querySelector('[data-group-err]'); err.textContent = miss ? (g.qty && g.min > 1 ? __('«:g»: اختر :min (اخترت :n).').replace(':g', g.name).replace(':min', g.min).replace(':n', n) : __('اختر «:group».').replace(':group', g.name)) : ''; err.classList.toggle('hidden', !miss);
            if (miss && !bad) bad = box;
        });
        if (bad) { bad.scrollIntoView({block: 'center', behavior: 'smooth'}); Cart.toast(bad.querySelector('[data-group-err]').textContent); return false; }
        if (OF && !OF.check()) return false;
        const list = picked();
        return {mods: list.map(p => p.o.id), note: ($('lineNote')?.value || '').trim().slice(0, 300), label: [...pickedNames(list), ...(OF ? OF.labels() : [])].join(__('، ')), plus: plus(), form: OF ? OF.collect() : null};
    }
    // الهدية (TAS-3955): عدد القطع المجانية بحسب الكمية المختارة، وقيمتها بسعر الصنف قبل العرض
    function gift() {
        const g = cur.gift, box = $('giftBox');
        box.classList.toggle('hidden', !g);
        if (!g) return;
        const n = Math.max(1, Math.floor(Math.max(qty(), g.buy) / g.buy)) * g.get, val = (cur.price + plus()) * n, img = (IMG[cur.id] || [])[0];
        box.innerHTML = `<div class="flex items-center gap-2 font-bold"><svg class="h-5 w-5 shrink-0 text-accent-600" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 12v9H4v-9M2 7h20v5H2zM12 22V7M12 7H7.5a2.5 2.5 0 1 1 0-5C11 2 12 7 12 7zM12 7h4.5a2.5 2.5 0 1 0 0-5C13 2 12 7 12 7z"/></svg><span>${esc(__('يتضمن هدية بقيمة'))} <bdi class="tabular-nums">${money(val)}</bdi> ${CUR}</span></div>
            <div class="mt-1 text-sm text-slate-600 dark:text-slate-300">${esc(g.buy > 1 ? __('عند شراء :buy قطع تحصل على :get مجانًا، وتُضاف إلى سلتك تلقائيًا.').replace(':buy', g.buy).replace(':get', g.get) : __('مع كل قطعة تشتريها تحصل على :get مجانًا، وتُضاف إلى سلتك تلقائيًا.').replace(':get', g.get))}</div>
            <div class="mt-3 flex items-center gap-3 rounded-xl bg-slate-50 p-2.5 dark:bg-slate-800/60" data-gift-item>${img ? `<img src="${esc(img)}" alt="" class="h-14 w-14 shrink-0 rounded-lg bg-white object-contain p-1 ring-1 ring-slate-200 dark:ring-slate-700">` : ''}<div class="min-w-0 flex-1"><div class="line-clamp-2 text-sm font-medium">${esc(cur.label)}</div><div class="text-xs text-slate-500">${esc(__('الكمية: :n').replace(':n', n))}</div></div><div class="shrink-0 text-end"><div class="text-sm font-bold text-emerald-700 dark:text-emerald-400">${esc(__('مجانًا'))}</div><div class="text-xs text-slate-400 line-through tabular-nums">${money(val)} ${CUR}</div></div></div>
            <div class="mt-2 text-xs text-slate-500">* ${esc(g.ends ? __('العرض لفترة محدودة حتى :date، وحتى نفاد الكمية.').replace(':date', g.ends) : __('العرض حتى نفاد الكمية.'))}</div>`;
    }
    // عروض الكمية (TAS-3959): بطاقة لكل كمية بسعرها الإجمالي من الخادم (والخيارات بنسبتها)، والأوفر للقطعة عليها «الأكثر توفيرًا».
    // البطاقة المختارة هي أكبر كمية بلغها العميل، وتحتها الإجمالي والتوفير، أو «أضف 1 واحصل على العرض» قبل بلوغه
    const pieces = n => n === 1 ? __('قطعة واحدة') : n === 2 ? __('قطعتان') : (n > 10 ? __(':n قطعة') : __(':n قطع')).replace(':n', n);
    function deals() {
        const list = cur.deals || [], box = $('dealBox');
        box.classList.toggle('hidden', !list.length);
        if (!list.length) return;
        const k = (cur.price + plus()) / cur.price, q = qty(), one = unitPrice();
        const base = cur.price + plus(), opts = [{qty: 1, total: one, was: base, saving: Math.max(0, base - one)}, ...list.map(d => ({qty: d.qty, total: d.total * k, was: d.was * k, saving: d.saving * k}))];
        const best = opts.reduce((b, o) => o.saving / o.qty > b.saving / b.qty + 0.001 ? o : b), on = opts.filter(o => o.qty <= q).pop(), next = opts.find(o => o.qty > q);
        box.innerHTML = `<div class="mb-2 flex items-center justify-between gap-2"><b class="text-sm">${esc(list[0].name || __('وفّر أكثر بالكمية'))}</b>${next ? `<span class="text-xs font-semibold text-accent-600" data-deal-hint>${esc(__('أضف :n واحصل على العرض').replace(':n', next.qty - q))}</span>` : ''}</div>
            <div class="grid gap-2 pt-1 ${opts.length === 2 ? 'grid-cols-2' : 'grid-cols-2 sm:grid-cols-3'}" role="radiogroup" aria-label="${esc(__('الكمية'))}">${opts.map(o => `<button type="button" role="radio" aria-checked="${o === on}" data-deal-qty="${o.qty}" class="relative rounded-xl border-2 p-3 text-start transition ${o === on ? 'border-brand-600 bg-slate-50 dark:bg-slate-800/60' : 'border-slate-200 hover:border-slate-400 dark:border-slate-700 dark:hover:border-slate-500'}">
                ${o === best && o.saving > 0 ? `<span class="absolute -top-2.5 start-2 rounded-full bg-accent-600 px-2 py-0.5 text-[10px] font-bold text-on-accent">${esc(__('الأكثر توفيرًا'))}</span>` : ''}
                <div class="text-sm font-semibold">${esc(pieces(o.qty))}</div>
                <div class="mt-0.5 whitespace-nowrap"><span class="text-lg font-bold tabular-nums">${money(o.total)}</span> <span class="text-xs text-slate-500">${esc(CUR)}</span></div>
                ${o.saving > 0 ? `<div class="flex flex-wrap items-baseline gap-x-1.5 text-xs"><span class="text-slate-400 line-through tabular-nums">${money(o.was)}</span><span class="font-semibold text-emerald-700 dark:text-emerald-400">${esc(__('وفّر :n').replace(':n', money(o.saving)))}</span></div>
                ${o.qty > 1 ? `<div class="text-[11px] text-slate-500 tabular-nums">${esc(__(':price للقطعة').replace(':price', money(o.total / o.qty)))}</div>` : ''}` : `<div class="text-xs text-slate-500">${esc(__('السعر العادي'))}</div>`}</button>`).join('')}</div>`;
    }
    $('dealBox').addEventListener('click', e => {
        const b = e.target.closest('[data-deal-qty]');
        if (!b) return;
        $('qty').value = cur.stock !== null ? Math.max(1, Math.min(cur.stock, +b.dataset.dealQty)) : +b.dataset.dealQty;
        branches(); render();
    });
    const unitPrice = () => cur.offer ? (cur.price + plus()) * cur.offer.price / cur.price : cur.price + plus();
    // شريط الشراء (طلب حسن 26/12): السعر للكمية المختارة، الإجمالي بعد الخصم وقبله مشطوبًا ثم الخصم وسعر القطعة.
    // الكمية التي ليست شريحة عرض تُسعَّر من الخادم (store.quote) لأن الشرائح تُجمع كما في السلة
    let bbSeq = 0, bbTimer = null;
    function bbPrice() {
        const q = qty(), one = unitPrice(), base = (cur.offer ? cur.price : cur.was || cur.price) + plus(), k = (cur.price + plus()) / cur.price, seq = ++bbSeq;
        const paint = (total, was, name = cur.offer?.name) => {
            const off = was - total > 0.004, s = $('bbSum');
            $('price').textContent = money(total);
            $('was').textContent = money(was); $('was').classList.toggle('hidden', !off);
            const parts = [...(q > 1 ? [`<bdi dir="ltr">${q} × ${money(total / q)}</bdi>`] : []), ...(off ? [esc(__('الخصم :n').replace(':n', money(was - total)))] : [])];
            s.innerHTML = parts.join(' · '); s.classList.toggle('hidden', !parts.length);
            s.classList.toggle('text-emerald-700', off); s.classList.toggle('dark:text-emerald-400', off); s.classList.toggle('text-slate-500', !off);
            $('offerName').textContent = off ? name || '' : ''; $('offerName').classList.toggle('hidden', !off || !name);
        };
        const d = (cur.deals || []).find(x => x.qty === q);
        if (d) return paint(d.total * k, d.was * k, d.name);
        paint(one * q, base * q);
        clearTimeout(bbTimer);
        if (q < 2 || !(cur.deals || []).length || OF) return;
        bbTimer = setTimeout(async () => {
            try {
                const res = await fetch(QUOTE, {method: 'POST', headers: {'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content},
                    body: JSON.stringify({items: [{product_id: cur.id, quantity: q, modifiers: picked().map(p => p.o.id)}]})});
                const l = res.ok ? (await res.json()).lines.find(x => x.product_id === cur.id && !x.gift) : null;
                if (l && seq === bbSeq) paint(l.total, l.saving > 0 ? l.total + l.saving : base * q, l.promo);
            } catch (e) {}
        }, 250);
    }
    function render() {
        // العرض الترويجي يشمل زيادة الخيارات بنسبته (كما يحسبها الخادم)
        const out = cur.stock !== null && cur.stock <= 0, price = unitPrice();
        window.VEH_VAT?.(price); bbPrice();
        // السعر قبل الخصم من التاجر (TAS-3771) يُشطب حين لا يوجد عرض تلقائي
        $('offerBadge').classList.toggle('hidden', !cur.offer && !cur.was);
        const pre = cur.pre;
        if ($('stockMsg')) $('stockMsg').textContent = pre ? (out ? __('اكتملت الطلبات المسبقة') : cur.stock !== null && cur.stock <= 10 ? __('بقي :n للطلب المسبق').replace(':n', cur.stock) : '') : out ? __('نفدت الكمية') : !STOCK ? '' : cur.stock === null ? __('متوفر') : cur.stock === 1 ? __('آخر قطعة') : cur.stock <= 5 ? __('بقي :n فقط').replace(':n', cur.stock) : __('متوفر');
        $('preBox').classList.toggle('hidden', !pre);
        if (pre) {
            const pay = {full: __('تدفع قيمته كاملة عند الطلب.'), deposit: __('تدفع عربونًا :pct٪ عند الطلب، والباقي عند الاستلام.').replace(':pct', pre.pct), later: __('تدفع عند الاستلام.')}[pre.pay];
            $('preBox').innerHTML = `<div class="font-bold">${esc(__('طلب مسبق'))}</div><div class="mt-1 text-slate-600 dark:text-slate-300">${pre.eta_label ? esc(__('الوصول المتوقع :date، ونجهّز طلبك فور وصوله.').replace(':date', pre.eta_label)) : esc(__('نجهّز طلبك فور وصول المنتج.'))} ${esc(pay)}</div>`;
        }
        $('buyBar').classList.toggle('bb-pre', !!pre);
        gift(); deals();
        $('pickupRow')?.classList.toggle('hidden', !!pre); // توفر الفروع لا يعني شيئًا لمنتج لم يصل
        if ($('stockMsg')) $('stockMsg').className = 'text-sm font-medium ' + (out ? 'text-rose-600' : cur.stock !== null && cur.stock <= 5 ? 'text-amber-600' : 'text-emerald-700 dark:text-emerald-400');
        // النافد: زر «نبّهني عند التوفر» للخيار المختار بدل الإضافة (TAS-2781)
        if ($('buyBtn')) $('buyBtn').disabled = out;
        // النافد (طلب حسن 01/12): لا «اشترِ الآن» ولا Apple Pay ولا حقل الكمية، و«نبّهني عند التوفر» وحده
        $('buyBar').classList.toggle('bb-out', out);
        // النافد: «أضف» يصير «نبّهني عند التوفر» ويظهر حتى لو أخفاه التاجر من الشريط
        if (out) $('addBtn').dataset.notify = cur.pid; else { delete $('addBtn').dataset.notify; $('addBtn').removeAttribute('aria-pressed'); $('addBtn').innerHTML = ADD_HTML; }
        // المسبق: «أضف» يصير «اطلب مسبقًا» ويظهر دائمًا، ولا «اشترِ الآن» ولا Apple Pay
        if (pre && !out) { const l = $('addBtn').querySelector('span'); if (l) l.textContent = __('اطلب مسبقًا'); $('addBtn').setAttribute('aria-label', __('اطلب مسبقًا')); } else if (!out) { if (ADD_ARIA) $('addBtn').setAttribute('aria-label', ADD_ARIA); else $('addBtn').removeAttribute('aria-label'); }
        const showAdd = out || !!pre || !$('addBtn').hasAttribute('data-bb-off');
        $('addBtn').classList.toggle('hidden', !showAdd); $('addBtn').classList.toggle('flex', showAdd);
        Notify.paint();
        document.querySelectorAll('[data-variant]').forEach(b => b.setAttribute('aria-checked', +b.dataset.variant === cur.id ? 'true' : 'false'));
        const q = $('qty'); if (cur.stock !== null) q.max = Math.max(1, cur.stock); if (cur.stock !== null && +q.value > cur.stock) q.value = Math.max(1, cur.stock);
        images(); branches(); Proof.update($('proofBox'), price, qty()); vehSwitch(price);
        if ($('ofTotal')) $('ofTotal').textContent = money(price * qty());
        if ($('appleBtn')) $('appleBtn').disabled = out;
        if ($('giftBtn')) $('giftBtn').disabled = out;
    }
    document.addEventListener('click', e => {
        const v = e.target.closest('[data-variant]');
        if (v) { cur = V.find(x => x.id === +v.dataset.variant); history.replaceState(null, '', '?v=' + cur.pid); renderMods(); render(); }
        const vc = e.target.closest('[data-vcat]');
        if (vc) { vehCat = vc.dataset.vcat; images(); }
        const t = e.target.closest('[data-img]');
        if (t) { $('mainImg').src = t.dataset.img; imgAt = (IMG[cur.id] || []).indexOf(t.dataset.img); document.querySelectorAll('[data-img]').forEach(b => { b.classList.toggle('border-transparent', b !== t); b.classList.toggle('border-slate-900', b === t); b.classList.toggle('dark:border-white', b === t); }); }
    });
    // صف لكل خيار (TAS-2872): التركيبة المختارة تحدد المتغير
    const picker = document.querySelector('[data-opt-picker]') && VariantPicker.bind(document.querySelector('[data-opt-picker]'), V, v => { cur = v; history.replaceState(null, '', '?v=' + cur.pid); renderMods(); render(); });
    if (picker) picker.paint(cur);
    const qty = () => Math.max(1, parseInt($('qty').value, 10) || 1);
    if ($('qMinus')) $('qMinus').onclick = () => { $('qty').value = Math.max(1, qty() - 1); branches(); render(); };
    if ($('qPlus')) $('qPlus').onclick = () => { $('qty').value = cur.stock !== null ? Math.min(cur.stock, qty() + 1) : qty() + 1; branches(); render(); };
    $('qty').addEventListener('input', () => { deals(); bbPrice(); branches(); Proof.update($('proofBox'), unitPrice(), qty()); if ($('ofTotal')) $('ofTotal').textContent = money(unitPrice() * qty()); });
    // المعرض بملء الشاشة من الصورة الرئيسية أو زر التكبير (TAS-2842)
    if (@json($pdp['lightbox'])) {
        const lb = () => (IMG[cur.id] || []).length && Lightbox.open(IMG[cur.id], imgAt, document.querySelector('h1').textContent.trim());
        $('mainImg').addEventListener('click', lb); $('lbOpen')?.addEventListener('click', lb);
    }
    // شارة التقييم العائمة: بعد تجاوز تقييم العنوان، وقبل الوصول إلى قسم التقييمات
    const rf = $('rateFloat');
    if (rf) {
        const head = document.querySelector('[data-rating-link]') || document.querySelector('h1'), sec = $('reviews');
        const seen = {head: true, sec: false}, paint = () => rf.classList.toggle('is-on', !seen.head && !seen.sec && head.getBoundingClientRect().top < 0);
        new IntersectionObserver(es => es.forEach(e => { seen.head = e.isIntersecting; paint(); })).observe(head);
        // القسم يُعد ظاهرًا حين يدخل أعلى 60% من الشاشة، فتبقى الشارة ما دام في أسفلها فقط
        new IntersectionObserver(es => es.forEach(e => { seen.sec = e.isIntersecting; paint(); }), {rootMargin: '0px 0px -40% 0px'}).observe(sec);
    }
    $('mods').addEventListener('change', e => { const box = e.target.closest('[data-group]'); box?.classList.remove('is-invalid'); box?.querySelector('[data-group-err]')?.classList.add('hidden'); limits(); render(); });
    // زر الاختيار في مجموعة اختيارية يُلغى بالضغط عليه مرة أخرى
    $('mods').addEventListener('pointerdown', e => { const i = e.target.closest('label.opt')?.querySelector('input[type=radio]'); if (i) i.dataset.was = i.checked ? '1' : ''; });
    $('mods').addEventListener('click', e => {
        const b = e.target.closest('[data-step]');
        if (b && !b.disabled) {
            const out = b.closest('[data-mo]').querySelector('output'), box = b.closest('[data-group]');
            out.value = Math.max(0, +out.value + +b.dataset.step);
            box.classList.remove('is-invalid'); box.querySelector('[data-group-err]')?.classList.add('hidden'); limits(); render();
            return;
        }
        const i = e.target;
        if (i.type !== 'radio' || i.dataset.was !== '1') return;
        i.dataset.was = '';
        if (groups().find(x => x.id === +i.closest('[data-group]').dataset.group)?.min === 0) { i.checked = false; render(); }
    });
    const put = () => { const x = extra(); return x && Cart.add(cur.id, qty(), cur.stock, x); };
    $('addBtn').onclick = () => { if (!$('addBtn').dataset.notify) put(); };
    // «اشترِها معًا» (TAS-3950): المنتج بخياره وإضافاته كما في الصفحة (put يتحقق منها)، ثم كل مكمل محدد بقطعة واحدة
    const bundle = document.querySelector('[data-bundle]');
    if (bundle) {
        const items = () => [...bundle.querySelectorAll('[data-bundle-item]:checked')], main = bundle.querySelector('[data-bundle-main]');
        const sum = () => {
            const outMain = cur.stock !== null && cur.stock <= 0;
            main.disabled = outMain; if (outMain) main.checked = false;
            bundle.querySelector('[data-bundle-main-price]').textContent = money(unitPrice()) + ' ' + CUR;
            const n = items().length + (main.checked ? 1 : 0);
            bundle.querySelector('[data-bundle-total]').textContent = money(items().reduce((s, i) => s + +i.dataset.price, main.checked ? unitPrice() : 0));
            bundle.querySelector('[data-bundle-count]').textContent = n; bundle.querySelector('[data-bundle-add]').disabled = !n;
        };
        document.addEventListener('change', sum); document.addEventListener('click', () => setTimeout(sum)); sum();
        bundle.querySelector('[data-bundle-add]').addEventListener('click', () => {
            if (main.checked && !put()) { document.querySelector('[data-opt-picker], #buyBar')?.scrollIntoView({behavior: 'smooth', block: 'center'}); return; }
            items().forEach((i) => Cart.add(+i.dataset.bundleItem, 1, i.dataset.stock === '' ? null : +i.dataset.stock));
        });
    }
    // «اشترِ الآن» يضيف المنتج ويفتح إتمام الطلب مباشرة
    $('buyBtn')?.addEventListener('click', () => { if (put()) goPay(); });
    // «احجزها بعربون» (TAS-2931): السيارة إلى السلة ثم إتمام الطلب، والعربون يُحسب هناك ويحجز رقم الهيكل
    window.VEH_BOOK = () => { if (put()) goPay(); };
    // الشريط الثابت على الجوال: ارتفاعه يرفع زر واتساب والتنبيه ويحجز مكانه أسفل الصفحة
    const bar = $('buyBar');
    if (bar.hasAttribute('data-bottom-bar')) {
        const fit = () => document.body.style.setProperty('--buybar-h', (getComputedStyle(bar).position === 'fixed' ? bar.offsetHeight : 0) + 'px');
        new ResizeObserver(fit).observe(bar); addEventListener('resize', fit);
    }
    // زر بالأيقونة والنص لا يتسع نصه (ثلاثة أزرار على جوال ضيق): تُخفى الأيقونة ليظهر النص كاملًا
    const tight = () => bar.querySelectorAll('.bb-btn').forEach(b => { const t = b.querySelector('.truncate'); b.classList.remove('is-tight'); if (t && b.querySelector('[data-store-icon]') && t.scrollWidth > t.clientWidth) b.classList.add('is-tight'); });
    new ResizeObserver(tight).observe(bar);
    // Apple Pay: يظهر فقط في المتصفح الذي يدعمه، ويفتح إتمام الطلب مباشرة بالبطاقة وApple Pay
    if ($('appleBtn') && window.ApplePaySession?.canMakePayments?.()) { $('appleBtn').classList.remove('hidden'); $('appleBtn').classList.add('flex'); }
    $('appleBtn')?.addEventListener('click', () => { if (put()) { sessionStorage.setItem('store.applepay.' + SLUG, '1'); goPay(); } });
    // «أرسل كهدية»: بيانات المستلم تُحفظ مع السلة، ثم يُضاف المنتج ويُفتح إتمام الطلب
    const gd = $('giftDlg');
    $('giftBtn')?.addEventListener('click', () => {
        if (!extra()) return;
        const g = Cart.gift() || {}; $('gf-name').value = g.name || ''; $('gf-phone').value = g.phone || ''; $('gf-msg').value = g.message || ''; if (g.name) $('gf-hide').checked = !!g.hide_price;
        $('gf-err').classList.add('hidden'); gd.showModal();
    });
    gd?.querySelector('[data-gift-close]').addEventListener('click', () => gd.close());
    $('giftForm')?.addEventListener('submit', e => {
        e.preventDefault();
        const name = $('gf-name').value.trim(), phone = $('gf-phone').value.replace(/\s+/g, '');
        const err = !name ? __('اكتب اسم المستلم.') : phone && !/^(05\d{8}|\+?9665\d{8})$/.test(phone) ? __('يجب أن يكون جوال المستلم سعوديًا (05xxxxxxxx).') : '';
        if (err) { $('gf-err').textContent = err; $('gf-err').classList.remove('hidden'); return; }
        if (!put()) return gd.close();
        Cart.gift({name, phone: phone || null, message: $('gf-msg').value.trim() || null, hide_price: $('gf-hide').checked});
        goPay();
    });
    // الوصف: «اقرأ المزيد» يظهر فقط إن كان الوصف أطول من الأسطر المختصرة
    const db = $('descBody');
    if (db) {
        db.classList.add('is-clamped');
        if (db.scrollHeight > db.clientHeight + 4) $('descMore').classList.remove('hidden'); else db.classList.remove('is-clamped');
        $('descMore').onclick = () => { const open = db.classList.toggle('is-clamped'); $('descMore').textContent = open ? __('اقرأ المزيد') : __('عرض أقل'); $('descMore').setAttribute('aria-expanded', open ? 'false' : 'true'); };
    }
    $('shareBtn').onclick = async () => {
        const url = $('shareBtn').dataset.shareUrl + location.search;
        if (navigator.share) { try { await navigator.share({title: document.title, url}); } catch {} return; }
        try { await navigator.clipboard.writeText(url); Cart.toast(__('نُسخ رابط المنتج')); } catch { prompt(__('انسخ الرابط'), url); }
    };
    renderMods(); render();
})();
</script>
@endpush
