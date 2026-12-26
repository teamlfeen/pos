{{-- تذييل المتجر يبنيه التاجر من «تصميم المتجر ← التذييل» (TAS-2785): كل عنصر يختفي إن لم يُعبّأ --}}
@php
    $fd = $store->designed()['footer'];
    $groups = $store->footerGroups($fd);
    $en = app()->isLocale('en');
    $about = $en && $fd['about_en'] ? $fd['about_en'] : ($fd['about'] ?? null);
    $about ??= $store->tagline ?: ($store->delivery ? __('تسوّق بسهولة واستلم طلبك من الفرع أو بالتوصيل.') : __('تسوّق بسهولة واستلم طلبك من الفرع.'));
    $social = array_filter($fd['social']);
    $brandIcons = $fd['social_style'] === 'brand'; // ألوان المنصات (TAS-3059)
    $c = $fd['contact'];
    $wa = \App\Models\OnlineStore::waLink($c['whatsapp']);
    $contacts = array_filter([
        'whatsapp' => $wa ? [$wa, $c['whatsapp'], __('واتساب')] : null,
        'phone' => $c['phone'] ? ['tel:'.preg_replace('/[^0-9+]/', '', $c['phone']), $c['phone'], __('الجوال')] : null,
        'telegram' => $c['telegram'] ? [\App\Models\OnlineStore::telegramLink($c['telegram']), $c['telegram'], __('تيليجرام')] : null,
        'email' => $c['email'] ? ['mailto:'.$c['email'], $c['email'], __('البريد')] : null,
    ]);
    // «راسلنا» (TAS-2916): صندوق رسائل المتجر للعميل المسجّل، والزائر يدخل أولًا ثم يصل إليه
    $chat = \App\Services\Messaging::customersOn($est) ? \App\Support\StoreDomain::route('store.messages', $store->slug) : null;
    $booking = \App\Services\Bookings::listed($est) ? \App\Services\Bookings::publicUrl($est) : null; // حجز المواعيد (TAS-2981)
    $badges = array_values(array_filter($est->legalBadges(), fn ($b) => in_array($b['key'], $fd['badges'], true)));
    // تلقائية من طرق الدفع المفعّلة فعلًا (TAS-3067، TAS-3771): ما يُفعَّل يظهر وما يُوقف يختفي، بلا ضبط يدوي في التصميم
    $payLogos = $store->livePaymentLogos();
    $col = 'min-w-0 sm:min-w-[10rem] sm:flex-1';
    // شارات التاجر (TAS-2962) بجانب شارات التوثيق، والعلامات التجارية في الذيل
    $myBadges = \App\Support\StoreMarks::badges($store);
    $ftBrands = \App\Support\StoreMarks::showsIn($fd, 'footer') ? \App\Support\StoreMarks::brands($store) : collect();
@endphp
<footer class="mt-10 border-t border-slate-200 bg-white dark:border-slate-800 dark:bg-slate-900" data-store-footer>
    @if ($ftBrands->isNotEmpty())
        @include('store.brands', ['mkBrands' => $ftBrands, 'mkSet' => $fd['brands'], 'mkClass' => 'border-b border-slate-100 px-4 py-6 lg:px-8 2xl:px-12 dark:border-slate-800', 'mkHead' => 'text-base'])
    @endif
    <div class="mx-auto grid max-w-none grid-cols-2 gap-x-6 gap-y-8 px-4 py-10 text-sm sm:flex sm:flex-row sm:flex-wrap sm:gap-8 lg:px-8 2xl:px-12">
        <div class="col-span-2 min-w-0 sm:basis-full lg:max-w-sm lg:basis-80 lg:flex-none" data-footer-about>
            <a href="{{ $home }}" class="inline-flex items-center gap-2.5">
                @if ($fd['logo'] && $logo)<img src="{{ $logo }}" alt="" @class(['logo-img h-12 w-auto max-w-32 object-contain', ...array_filter([$est->logoTone()])]) data-footer-logo>@endif
                <span class="text-base font-bold">{{ $store->title() }}</span>
            </a>
            <p class="mt-3 whitespace-pre-line leading-6 text-slate-500 dark:text-slate-400">{{ $about }}</p>
            @if ($social)
                <ul class="mt-4 flex flex-wrap gap-2" data-footer-social>
                    @foreach ($social as $k => $url)
                        @if ($brandIcons)
                            <li><a href="{{ $url }}" target="_blank" rel="noopener" class="block rounded-full transition hover:-translate-y-0.5 hover:opacity-90 focus-visible:outline-offset-2" aria-label="{{ __(\App\Models\OnlineStore::SOCIALS[$k]) }}" title="{{ __(\App\Models\OnlineStore::SOCIALS[$k]) }}">@include('store.social-badge', ['icon' => $k, 'size' => 'size-10'])</a></li>
                        @else
                            <li><a href="{{ $url }}" target="_blank" rel="noopener" class="grid size-9 place-items-center rounded-full border border-slate-200 text-slate-600 transition hover:border-slate-900 hover:text-slate-900 dark:border-slate-700 dark:text-slate-300 dark:hover:border-white dark:hover:text-white" aria-label="{{ __(\App\Models\OnlineStore::SOCIALS[$k]) }}" title="{{ __(\App\Models\OnlineStore::SOCIALS[$k]) }}">@include('store.social-icon', ['icon' => $k, 'class' => 'h-4 w-4'])</a></li>
                        @endif
                    @endforeach
                </ul>
            @endif
            @if ($payLogos)
                <div class="mt-5" data-payment-methods>
                    <div class="mb-2 text-xs font-semibold text-slate-500 dark:text-slate-400">{{ __('طرق دفع آمنة') }}</div>
                    @include('store.pay-icons', ['only' => $payLogos])
                </div>
            @endif
            @if ($mapsOn)<div class="mt-4"><a href="{{ $r('branches') }}" class="inline-flex items-center gap-1.5 font-medium underline-offset-4 hover:underline" data-branches-link><svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M12 21s-7-6.2-7-12a7 7 0 0 1 14 0c0 5.8-7 12-7 12z"/><circle cx="12" cy="9" r="2.5"/></svg>{{ __('مواقع الفروع') }}</a></div>
            @elseif ($store->pickup)<div class="mt-4 flex flex-wrap gap-4">@include('partials.branch-location', ['url' => $store->branch->directionsUrl(), 'title' => $store->title().' — '.$store->branch->name, 'class' => 'inline-flex items-center gap-1 font-medium underline-offset-4 hover:underline'])</div>@endif
        </div>
        <nav class="{{ $col }}" aria-label="{{ __('تسوّق') }}">
            <div class="font-bold">{{ __('تسوّق') }}</div>
            <ul class="mt-3 space-y-2 text-slate-600 dark:text-slate-300">
                <li><a class="hover:underline" href="{{ $home }}">{{ __('الرئيسية') }}</a></li>
                <li><a class="hover:underline" href="{{ $r('products') }}">{{ __('كل المنتجات') }}</a></li>
                <li><a class="hover:underline" href="{{ $r('cart') }}">{{ __('السلة') }}</a></li>
                @foreach ($store->navPages('footer') as $np)<li><a class="hover:underline" href="{{ $np['href'] }}" data-footer-page="{{ $np['slug'] }}">{{ $np['label'] }}</a></li>@endforeach
                <li><a class="hover:underline" href="{{ $r('favorites') }}">{{ __('المفضلة') }}</a></li>
                @if ($loginOn || $customer)<li><a class="hover:underline" href="{{ $r('orders') }}" @if (! $customer) data-login="{{ $r('orders') }}" @endif>{{ __('طلباتي') }}</a></li>@endif
            </ul>
        </nav>
        {{-- خدمات المعرض (TAS-3952): حاسبة التمويل، وطلب الشراء، وتجربة القيادة، وموعد الصيانة --}}
        @if ($vLinks = \App\Http\Controllers\StorefrontController::vehicleLinks($store))
            <nav class="{{ $col }}" aria-label="{{ __('خدمات المعرض') }}" data-footer-cars>
                <div class="font-bold">{{ __('خدمات المعرض') }}</div>
                <ul class="mt-3 space-y-2 text-slate-600 dark:text-slate-300">@foreach ($vLinks as $k => $l)<li><a class="hover:underline" href="{{ $l['url'] }}" data-car-page="{{ $k }}">{{ $l['title'] }}</a></li>@endforeach</ul>
            </nav>
        @endif
        @foreach ($groups as $g)
            <nav class="{{ $col }}" data-footer-group aria-label="{{ $g['title'] ?: __('روابط') }}">
                @if ($g['title'])<div class="font-bold">{{ $g['title'] }}</div>@endif
                <ul @class(['space-y-2 text-slate-600 dark:text-slate-300', 'mt-3' => $g['title']])>
                    @foreach ($g['links'] as $l)
                        <li><a class="inline-flex items-center gap-1 hover:underline" href="{{ $l['href'] }}" data-footer-link="{{ $l['kind'] }}" @if ($l['kind'] === 'policies') data-store-policies @endif @if ($l['external']) target="_blank" rel="noopener" data-external @endif>{{ $l['label'] }}@if ($l['external'])<svg class="h-3 w-3 opacity-60 rtl:-scale-x-100" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M7 17 17 7M8 7h9v9"/></svg>@endif</a></li>
                    @endforeach
                </ul>
            </nav>
        @endforeach
        @if ($contacts || $chat || $booking)
            <div class="col-span-2 {{ $col }}" data-footer-contact>
                <div class="font-bold">{{ __('تواصل معنا') }}</div>
                <ul class="mt-3 space-y-2.5 text-slate-600 dark:text-slate-300">
                    @if ($booking)
                        <li><a href="{{ $booking }}" class="inline-flex items-center gap-2 font-semibold hover:underline" data-contact="booking"><svg class="h-4 w-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M8 7V3m8 4V3M4 11h16M5 5h14a1 1 0 011 1v14a1 1 0 01-1 1H5a1 1 0 01-1-1V6a1 1 0 011-1z"/><path d="M9 15l2 2 4-4"/></svg>{{ __('احجز موعدًا') }}</a></li>
                    @endif
                    @if ($chat)
                        <li><a href="{{ $chat }}" class="inline-flex items-center gap-2 font-semibold hover:underline" data-contact="chat"><svg class="h-4 w-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 12a8 8 0 0 1-11.6 7.1L4 20l1-4.6A8 8 0 1 1 21 12z"/><path d="M8 10h8M8 14h5"/></svg>{{ __('راسلنا من هنا') }}</a></li>
                    @endif
                    @foreach ($contacts as $k => [$href, $text, $name])
                        <li><a href="{{ $href }}" @if (in_array($k, ['whatsapp', 'telegram'], true)) target="_blank" rel="noopener" @endif class="inline-flex items-center gap-2 hover:underline" data-contact="{{ $k }}">@if ($brandIcons)@include('store.social-badge', ['icon' => $k, 'size' => 'size-7']) @else @include('store.social-icon', ['icon' => $k, 'class' => 'h-4 w-4 shrink-0'])@endif<span class="sr-only">{{ $name }}:</span><span dir="ltr" class="break-all">{{ $text }}</span></a></li>
                    @endforeach
                </ul>
            </div>
        @endif
    </div>
    @if ($badges || $myBadges->isNotEmpty())
        <div class="mx-auto flex max-w-none flex-col gap-4 border-t border-slate-100 px-4 py-5 sm:flex-row sm:items-center sm:justify-between lg:px-8 2xl:px-12 dark:border-slate-800" data-footer-trust>
            @if ($badges)
                <ul class="flex flex-wrap gap-2" data-footer-badges>
                    @foreach ($badges as $b)
                        @php $tag = $b['link'] ? 'a' : 'span'; @endphp
                        <li><{{ $tag }} @if ($b['link']) href="{{ $b['link'] }}" target="_blank" rel="noopener noreferrer" title="{{ __('التحقق من التوثيق في منصة الأعمال') }}" @endif @class(['inline-flex items-center gap-2.5 rounded-xl border border-slate-200 px-3 py-2 text-start dark:border-slate-700', 'transition hover:border-slate-400 dark:hover:border-slate-500' => $b['link']]) data-badge="{{ $b['key'] }}">
                            @if ($b['key'] === 'sbc')
                                <svg class="h-7 w-7 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true"><path d="M12 2.5 4 5.5v6c0 5 3.4 8.8 8 10 4.6-1.2 8-5 8-10v-6l-8-3z"/><path d="m8.5 12 2.5 2.5 4.5-5"/></svg>
                            @elseif ($b['key'] === 'cr')
                                {{-- الرقم الموحد: شعار وزارة التجارة (طلب حسن #114) --}}
                                <img src="{{ asset('images/mc-emblem.svg') }}" alt="{{ __('وزارة التجارة') }}" title="{{ __('وزارة التجارة') }}" class="h-8 w-8 shrink-0" width="32" height="32" loading="lazy">
                            @elseif ($b['key'] === 'vat')
                                <svg class="h-7 w-7 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true"><path d="M6 3h12v18l-3-2-3 2-3-2-3 2z"/><path d="m9.5 14.5 5-5"/><circle cx="9.75" cy="9.75" r=".9"/><circle cx="14.25" cy="14.25" r=".9"/></svg>
                            @else
                                <svg class="h-7 w-7 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true"><rect x="3.5" y="5" width="17" height="14" rx="2"/><circle cx="9" cy="11" r="2"/><path d="M6 16c.6-1.6 1.7-2.4 3-2.4s2.4.8 3 2.4M14.5 10h3M14.5 13h3"/></svg>
                            @endif
                            <span class="leading-tight"><span class="flex items-center gap-1 text-xs font-bold">{{ $b['label'] }}@if ($b['link'])<svg class="size-3 opacity-60" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M14 4h6v6M20 4l-9 9M18 14v5a1 1 0 0 1-1 1H5a1 1 0 0 1-1-1V7a1 1 0 0 1 1-1h5"/></svg>@endif</span>@if ($b['number'])<span class="block text-[11px] text-slate-500 tabular-nums" dir="ltr">{{ $b['number'] }}</span>@elseif ($b['hint'] ?? null)<span class="block text-[11px] text-slate-500">{{ $b['hint'] }}</span>@endif</span>
                        </{{ $tag }}></li>
                    @endforeach
                </ul>
            @endif
            @if ($myBadges->isNotEmpty())
                <ul class="flex flex-wrap gap-2" data-footer-custom-badges>
                    @foreach ($myBadges as $mb)
                        @php $tag = $mb->link ? 'a' : 'span'; @endphp
                        <li><{{ $tag }} @if ($mb->link) href="{{ $mb->link }}" target="_blank" rel="noopener noreferrer" @endif @class(['inline-flex items-center gap-2.5 rounded-xl border border-slate-200 px-3 py-2 text-start dark:border-slate-700', 'transition hover:border-slate-400 dark:hover:border-slate-500' => $mb->link]) data-custom-badge="{{ $mb->id }}">
                            {{-- الأيقونة (TAS-3776): صورة التاجر، أو شعار شركة الشحن أو نقطة الاستلام، أو أيقونة من المكتبة --}}
                            @php $mv = \App\Support\StoreMarks::visual($store, $mb); @endphp
                            @if ($mv['kind'] === 'image')<img src="{{ $mv['src'] }}" alt="" class="h-8 w-auto max-w-16 shrink-0 object-contain" loading="lazy" data-badge-icon="image">
                            @elseif ($mv['kind'] === 'logo')<img src="{{ $mv['src'] }}" alt="" @class(['shrink-0 object-contain', 'h-9 w-auto max-w-[6rem]' => isset($mv['carrier']), 'h-8 w-12 rounded-md' => ! isset($mv['carrier'])]) loading="lazy" data-badge-icon="{{ isset($mv['carrier']) ? 'carrier' : 'pickup' }}">
                            @elseif ($mv['kind'] === 'svg')<span class="shrink-0 text-slate-700 dark:text-slate-200" data-badge-icon="svg">{{ $mv['svg'] }}</span>@endif
                            <span class="leading-tight"><span class="flex items-center gap-1 text-xs font-bold">{{ $mb->label() }}@if ($mb->link)<svg class="size-3 opacity-60" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M14 4h6v6M20 4l-9 9M18 14v5a1 1 0 0 1-1 1H5a1 1 0 0 1-1-1V7a1 1 0 0 1 1-1h5"/></svg>@endif</span>@if ($mb->caption())<span class="block text-[11px] text-slate-500">{{ $mb->caption() }}</span>@endif</span>
                        </{{ $tag }}></li>
                    @endforeach
                </ul>
            @endif
        </div>
    @endif
    <div @class(['flex flex-wrap items-center justify-center gap-x-4 gap-y-2 border-t border-slate-100 px-4 pt-4 text-center text-xs text-slate-500 lg:px-8 2xl:px-12 dark:border-slate-800', 'pb-24' => $fd['whatsapp_float'] && $wa, 'pb-4' => ! ($fd['whatsapp_float'] && $wa)]) data-footer-bottom>
        <span data-copyright>{{ $fd['copyright'] ?: '© '.now()->year.' '.$store->title().'. '.__('جميع الحقوق محفوظة.') }}@if ($est->vat_number && ! collect($badges)->contains('key', 'vat')) · {{ __('الرقم الضريبي') }} <span dir="ltr">{{ $est->vat_number }}</span>@endif</span>
        {{-- اللغة والعملة تتبعان خياري الرأس والشريط (TAS-3771): إطفاؤهما معًا يخفيهما من المتجر كله --}}
        @php $ftLang = $strip['head_lang'] || $strip['lang']; $ftCur = $strip['head_currency'] || $strip['currency']; @endphp
        @if ($ftLang || $ftCur)<span class="inline-flex items-center gap-3">@if ($ftLang)<a href="{{ $switch }}" hreflang="{{ $other }}" lang="{{ $other }}" class="font-medium underline-offset-4 hover:underline" data-lang-switch>{{ $other === 'en' ? 'English' : 'العربية' }}</a>@endif @if ($ftCur)<span data-currency>{{ __('العملة:') }} {{ \App\Support\Currency::name($curCode) }} <span class="text-sm">{{ $cur }}</span></span>@endif</span>@endif
        <x-made-with-lfeen :est="$est" class="basis-full !py-1" />
    </div>
</footer>
@if ($fd['whatsapp_float'] && $wa)
    {{-- في السلة والدفع يختفي على الجوال: كان يغطي زر «متابعة الشراء» (طلب حسن 02/12) --}}
    <a href="{{ $wa }}" target="_blank" rel="noopener" @class(['store-wa-float fixed bottom-5 end-5 z-40 grid size-14 place-items-center rounded-full bg-[#25d366] text-white shadow-lg ring-4 ring-white/60 transition hover:scale-105 dark:ring-slate-900/60', 'max-lg:!hidden' => request()->routeIs('store.cart', 'store.checkout')]) aria-label="{{ __('تواصل معنا عبر واتساب') }}" data-wa-float>@include('store.social-icon', ['icon' => 'whatsapp', 'class' => 'h-7 w-7'])</a>
@endif
