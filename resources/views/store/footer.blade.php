{{-- تذييل المتجر يبنيه التاجر من «تصميم المتجر ← التذييل» (TAS-2785): كل عنصر يختفي إن لم يُعبّأ --}}
@php
    $fd = $store->designed()['footer'];
    $groups = $store->footerGroups($fd);
    $en = app()->isLocale('en');
    $about = $en && $fd['about_en'] ? $fd['about_en'] : ($fd['about'] ?? null);
    $about ??= $store->tagline ?: ($store->delivery ? __('تسوّق بسهولة واستلم طلبك من الفرع أو بالتوصيل.') : __('تسوّق بسهولة واستلم طلبك من الفرع.'));
    $social = array_filter($fd['social']);
    $c = $fd['contact'];
    $wa = \App\Models\OnlineStore::waLink($c['whatsapp']);
    $contacts = array_filter([
        'whatsapp' => $wa ? [$wa, $c['whatsapp'], __('واتساب')] : null,
        'phone' => $c['phone'] ? ['tel:'.preg_replace('/[^0-9+]/', '', $c['phone']), $c['phone'], __('الجوال')] : null,
        'telegram' => $c['telegram'] ? [\App\Models\OnlineStore::telegramLink($c['telegram']), $c['telegram'], __('تيليجرام')] : null,
        'email' => $c['email'] ? ['mailto:'.$c['email'], $c['email'], __('البريد')] : null,
    ]);
    $badges = array_filter(['sbc' => $fd['badges']['sbc'], 'freelance' => $fd['badges']['freelance']], fn ($b) => filled($b['number']));
    $logos = array_values(array_diff($fd['payments'], ['cod']));
    $col = 'min-w-0 sm:min-w-[10rem] sm:flex-1';
@endphp
<footer class="mt-10 border-t border-slate-200 bg-white dark:border-slate-800 dark:bg-slate-900" data-store-footer>
    <div class="mx-auto grid max-w-none grid-cols-2 gap-x-6 gap-y-8 px-4 py-10 text-sm sm:flex sm:flex-row sm:flex-wrap sm:gap-8 lg:px-8 2xl:px-12">
        <div class="col-span-2 min-w-0 sm:basis-full lg:max-w-sm lg:basis-80 lg:flex-none" data-footer-about>
            <a href="{{ $home }}" class="inline-flex items-center gap-2.5">
                @if ($fd['logo'] && $logo)<img src="{{ $logo }}" alt="" @class(['logo-img h-12 w-auto max-w-32 object-contain', 'logo-mono' => $est->logoMono()]) data-footer-logo>@endif
                <span class="text-base font-bold">{{ $store->title() }}</span>
            </a>
            <p class="mt-3 whitespace-pre-line leading-6 text-slate-500 dark:text-slate-400">{{ $about }}</p>
            @if ($social)
                <ul class="mt-4 flex flex-wrap gap-2" data-footer-social>
                    @foreach ($social as $k => $url)
                        <li><a href="{{ $url }}" target="_blank" rel="noopener" class="grid size-9 place-items-center rounded-full border border-slate-200 text-slate-600 transition hover:border-slate-900 hover:text-slate-900 dark:border-slate-700 dark:text-slate-300 dark:hover:border-white dark:hover:text-white" aria-label="{{ __(\App\Models\OnlineStore::SOCIALS[$k]) }}" title="{{ __(\App\Models\OnlineStore::SOCIALS[$k]) }}">@include('store.social-icon', ['icon' => $k, 'class' => 'h-4 w-4'])</a></li>
                    @endforeach
                </ul>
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
                <li><a class="hover:underline" href="{{ $r('favorites') }}">{{ __('المفضلة') }}</a></li>
                @if ($loginOn || $customer)<li><a class="hover:underline" href="{{ $r('orders') }}" @if (! $customer) data-login="{{ $r('orders') }}" @endif>{{ __('طلباتي') }}</a></li>@endif
            </ul>
        </nav>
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
        @if ($contacts)
            <div class="col-span-2 {{ $col }}" data-footer-contact>
                <div class="font-bold">{{ __('تواصل معنا') }}</div>
                <ul class="mt-3 space-y-2.5 text-slate-600 dark:text-slate-300">
                    @foreach ($contacts as $k => [$href, $text, $name])
                        <li><a href="{{ $href }}" @if (in_array($k, ['whatsapp', 'telegram'], true)) target="_blank" rel="noopener" @endif class="inline-flex items-center gap-2 hover:underline" data-contact="{{ $k }}">@include('store.social-icon', ['icon' => $k, 'class' => 'h-4 w-4 shrink-0'])<span class="sr-only">{{ $name }}:</span><span dir="ltr" class="break-all">{{ $text }}</span></a></li>
                    @endforeach
                </ul>
            </div>
        @endif
    </div>
    @if ($badges || $fd['payments'])
        <div class="mx-auto flex max-w-none flex-col gap-4 border-t border-slate-100 px-4 py-5 sm:flex-row sm:items-center sm:justify-between lg:px-8 2xl:px-12 dark:border-slate-800">
            @if ($badges)
                <ul class="flex flex-wrap gap-2" data-footer-badges>
                    @foreach ($badges as $k => $b)
                        @php $tag = $b['link'] ? 'a' : 'span'; @endphp
                        <li><{{ $tag }} @if ($b['link']) href="{{ $b['link'] }}" target="_blank" rel="noopener" @endif class="inline-flex items-center gap-2.5 rounded-xl border border-slate-200 px-3 py-2 text-start dark:border-slate-700" data-badge="{{ $k }}">
                            <svg class="h-7 w-7 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true"><path d="M12 2.5 4 5.5v6c0 5 3.4 8.8 8 10 4.6-1.2 8-5 8-10v-6l-8-3z"/><path d="m8.5 12 2.5 2.5 4.5-5"/></svg>
                            <span class="leading-tight"><span class="block text-xs font-bold">{{ $k === 'sbc' ? __('موثّق في المركز السعودي للأعمال') : __('وثيقة العمل الحر') }}</span><span class="block text-[11px] text-slate-500 tabular-nums" dir="ltr">{{ $b['number'] }}</span></span>
                        </{{ $tag }}></li>
                    @endforeach
                </ul>
            @endif
            @if ($fd['payments'])
                <div class="flex flex-wrap items-center gap-1.5 sm:ms-auto" data-payment-methods>
                    @if (in_array('cod', $fd['payments'], true))<span class="inline-flex h-6 items-center rounded-md border border-slate-300 px-2 text-[11px] dark:border-slate-600">{{ __('الدفع عند الاستلام') }}</span>@endif
                    @if ($logos)@include('store.pay-icons', ['only' => $logos])@endif
                </div>
            @endif
        </div>
    @endif
    <div @class(['flex flex-wrap items-center justify-center gap-x-4 gap-y-2 border-t border-slate-100 px-4 pt-4 text-center text-xs text-slate-500 lg:px-8 2xl:px-12 dark:border-slate-800', 'pb-24' => $fd['whatsapp_float'] && $wa, 'pb-4' => ! ($fd['whatsapp_float'] && $wa)]) data-footer-bottom>
        <span data-copyright>{{ $fd['copyright'] ?: '© '.now()->year.' '.$store->title().'. '.__('جميع الحقوق محفوظة.') }}@if ($est->vat_number) · {{ __('الرقم الضريبي') }} <span dir="ltr">{{ $est->vat_number }}</span>@endif</span>
        <span class="inline-flex items-center gap-3"><a href="{{ $switch }}" hreflang="{{ $other }}" lang="{{ $other }}" class="font-medium underline-offset-4 hover:underline" data-lang-switch>{{ $other === 'en' ? 'English' : 'العربية' }}</a><span data-currency>{{ __('العملة:') }} {{ \App\Support\Currency::name($curCode) }} <span class="text-sm">{{ $cur }}</span></span></span>
    </div>
</footer>
@if ($fd['whatsapp_float'] && $wa)
    <a href="{{ $wa }}" target="_blank" rel="noopener" class="fixed bottom-5 end-5 z-40 grid size-14 place-items-center rounded-full bg-[#25d366] text-white shadow-lg ring-4 ring-white/60 transition hover:scale-105 dark:ring-slate-900/60" aria-label="{{ __('تواصل معنا عبر واتساب') }}" data-wa-float>@include('store.social-icon', ['icon' => 'whatsapp', 'class' => 'h-7 w-7'])</a>
@endif
