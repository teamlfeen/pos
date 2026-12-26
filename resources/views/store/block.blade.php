{{-- قسم واحد من أقسام الصفحات (TAS-2837): في صفحات المتجر، وفي صفحاته الأخرى من المحرر المرئي (TAS-3757).
     المدخلات: $b القسم بعد التطبيع والتجهيز، و$h وسم العنوان (h2 افتراضيًا)، و$preview لتنبيهات الأقسام الناقصة --}}
@php
    $B = \App\Services\StorePageBlocks::class;
    $t = fn (array $b, string $k) => $B::t($b, $k);
    $base = rtrim(\App\Support\StoreDomain::route('store.show', [$store->slug]), '/');
    // الروابط الداخلية تُكتب نسبية للمتجر (/products) فتعمل على نطاقه أو على /s/{slug}
    $href = fn (?string $l) => $l === null ? null : (str_starts_with($l, '/') ? $base.($l === '/' ? '' : $l) : $l);
    $external = fn (?string $l) => $l && str_starts_with($l, 'http') && ! str_starts_with($l, $base);
    $pads = ['sm' => 'px-4 py-5 sm:px-6', 'md' => 'px-5 py-8 sm:px-8 sm:py-10', 'lg' => 'px-5 py-12 sm:px-10 sm:py-16'];
    $heights = ['sm' => 'min-h-48', 'md' => 'min-h-72 sm:min-h-80', 'lg' => 'min-h-96 sm:min-h-[28rem]'];
    $aligns = ['start' => 'text-start', 'center' => 'text-center', 'end' => 'text-end'];
    // أعمدة الشبكة بحسب عدد العناصر (أسماء كاملة كي يجدها Tailwind)
    $lgCols = [1 => 'lg:grid-cols-1', 2 => 'lg:grid-cols-2', 3 => 'lg:grid-cols-3', 4 => 'lg:grid-cols-4', 5 => 'lg:grid-cols-5', 6 => 'lg:grid-cols-6'];
    $smCols = [2 => 'sm:grid-cols-2', 3 => 'sm:grid-cols-3', 4 => 'sm:grid-cols-4'];
    $bgs = ['' => '', 'soft' => 'bg-slate-100 dark:bg-slate-800/60', 'dark' => 'bg-slate-900 text-white dark:bg-black', 'brand' => 'bg-brand-600 text-on-brand', 'accent' => 'bg-accent-600 text-on-accent', 'custom' => ''];
    $money = fn ($v) => number_format((float) $v, 2);
    $star = '<svg class="h-4 w-4" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path d="M10 1.5l2.6 5.4 5.9.8-4.3 4.1 1 5.8L10 14.8l-5.2 2.8 1-5.8L1.5 7.7l5.9-.8z"/></svg>';
@endphp
@once
<style>
    .pg-rich h1, .pg-rich h2 { font-size: 1.35rem; font-weight: 700; margin: 1.2em 0 .5em }
    .pg-rich h3, .pg-rich h4 { font-size: 1.1rem; font-weight: 700; margin: 1em 0 .4em }
    .pg-rich p { margin: .7em 0 } .pg-rich ul, .pg-rich ol { margin: .7em 0; padding-inline-start: 1.4em }
    .pg-rich ul { list-style: disc } .pg-rich ol { list-style: decimal } .pg-rich li { margin: .25em 0 }
    .pg-rich a { text-decoration: underline } .pg-rich strong { font-weight: 700 } .pg-rich > :first-child { margin-top: 0 }
    .pg-rich blockquote { border-inline-start: 3px solid currentColor; padding-inline-start: 1em; opacity: .85 }
</style>
@endonce
    @php
        $h ??= 'h2';
        $preview ??= false;
        $loyalty ??= null;
        $s = $b['style'];
        $styled = $s['bg'] !== '' || $b['type'] === 'hero';
        $inline = trim(($s['bg'] === 'custom' && $s['bg_color'] ? 'background-color:'.$s['bg_color'].';' : '').($s['color'] ? 'color:'.$s['color'].';' : ''));
        $muted = $s['bg'] === '' && ! $s['color'] ? 'text-slate-600 dark:text-slate-300' : 'opacity-85';
        // الزر عكس خلفية القسم: على لون المتجر بلون نصه (يبقى ظاهرًا حين يصير لون المتجر فاتحًا في الوضع الداكن)
        $btnClass = ['brand' => 'bg-on-brand text-brand-600 hover:opacity-90', 'accent' => 'bg-on-accent text-accent-600 hover:opacity-90', 'dark' => 'bg-white text-slate-900 hover:bg-slate-100'][$s['bg']] ?? 'bg-brand-600 text-on-brand hover:bg-brand-700';
        // بطاقات داخل قسم ملوّن: شفافة على الداكن ولون المتجر، وبيضاء شبه معتمة على الفاتح والمخصص
        $cardBg = in_array($s['bg'], ['dark', 'brand', 'accent'], true) ? 'bg-white/10' : 'bg-white/70 dark:bg-white/10';
        $title = $t($b, 'title');
    @endphp
    <section @class(['relative overflow-hidden', 'rounded-3xl' => $styled, $pads[$s['pad']] => $styled, $bgs[$s['bg']], $aligns[$s['align']]]) @if ($inline) style="{{ $inline }}" @endif data-block="{{ $b['type'] }}" id="b-{{ $b['id'] }}">
        @switch($b['type'])
            @case('hero')
                @php $img = $B::imageUrl($store, $b['image']); @endphp
                @if ($img)<img src="{{ $img }}" alt="" class="absolute inset-0 h-full w-full object-cover" loading="lazy"><div class="absolute inset-0 bg-black/45"></div>@endif
                <div @class(['relative flex flex-col gap-4', $heights[$b['height']], 'justify-center', 'items-center' => $s['align'] === 'center', 'items-end' => $s['align'] === 'end', 'text-white' => $img && ! $s['color']])>
                    @if ($title)<{{ $h }} class="max-w-3xl text-3xl font-extrabold leading-tight sm:text-5xl">{{ $title }}</{{ $h }}>@endif
                    @if ($x = $t($b, 'text'))<p class="max-w-2xl text-base leading-8 sm:text-lg {{ $img ? 'text-white/90' : $muted }}">{{ $x }}</p>@endif
                    @if (($btn = $t($b, 'button')) && $b['link'])<a href="{{ $href($b['link']) }}" @if ($external($b['link'])) target="_blank" rel="noopener" @endif class="mt-2 inline-flex h-12 items-center rounded-full px-7 text-sm font-bold shadow-sm {{ $img ? 'bg-white text-slate-900 hover:bg-slate-100' : $btnClass }}">{{ $btn }}</a>@endif
                </div>
                @break
            @case('rich')
                @if ($title)<{{ $h }} class="mb-3 text-xl font-bold sm:text-2xl">{{ $title }}</{{ $h }}>@endif
                <div @class(['pg-rich leading-8', $muted, 'mx-auto max-w-3xl' => $s['align'] === 'center'])>{!! $B::rich($t($b, 'text')) !!}</div>
                @break
            @case('image_text')
                @php $img = $B::imageUrl($store, $b['image']); @endphp
                <div class="grid items-center gap-6 md:grid-cols-2 md:gap-10">
                    <div @class(['overflow-hidden rounded-2xl', 'md:order-last' => $b['side'] === 'end'])>
                        @if ($img)<img src="{{ $img }}" alt="{{ $title }}" class="aspect-[4/3] w-full object-cover" loading="lazy">
                        @else<div class="flex aspect-[4/3] w-full items-center justify-center bg-slate-100 text-slate-400 dark:bg-slate-800"><svg class="h-12 w-12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true"><rect x="3" y="4" width="18" height="16" rx="2"/><circle cx="9" cy="10" r="2"/><path d="m21 16-5-5-9 9"/></svg></div>@endif
                    </div>
                    <div>
                        @if ($title)<{{ $h }} class="text-2xl font-bold sm:text-3xl">{{ $title }}</{{ $h }}>@endif
                        @if ($x = $t($b, 'text'))<div class="pg-rich mt-3 leading-8 {{ $muted }}">{!! $B::rich($x) !!}</div>@endif
                        @if (($btn = $t($b, 'button')) && $b['link'])<a href="{{ $href($b['link']) }}" @if ($external($b['link'])) target="_blank" rel="noopener" @endif class="mt-5 inline-flex h-11 items-center rounded-full px-6 text-sm font-bold {{ $btnClass }}">{{ $btn }}</a>@endif
                    </div>
                </div>
                @break
            @case('features')
                @if ($title)<{{ $h }} class="mb-5 text-xl font-bold sm:text-2xl">{{ $title }}</{{ $h }}>@endif
                @if ($x = $t($b, 'text'))<p class="-mt-3 mb-5 {{ $muted }}">{{ $x }}</p>@endif
                <div @class(['grid gap-3 sm:gap-4', 'sm:grid-cols-2' => true, 'lg:grid-cols-3' => $b['cols'] >= 3, 'lg:grid-cols-4' => $b['cols'] === 4])>
                    @foreach ($b['items'] as $it)
                        <div @class(['rounded-2xl p-5', 'border border-slate-200 bg-white dark:border-slate-800 dark:bg-slate-900' => ! $styled, $cardBg => $styled, $aligns[$s['align']]]) data-feature>
                            @if ($it['icon'])<span @class(['mb-3 inline-flex h-11 w-11 items-center justify-center rounded-xl', 'bg-slate-100 dark:bg-slate-800' => ! $styled, 'bg-white/15' => $styled])>@include('store.icon', ['icon' => $it['icon'], 'class' => 'h-6 w-6'])</span>@endif
                            @if ($v = $t($it, 'title'))<div class="font-bold">{{ $v }}</div>@endif
                            @if ($v = $t($it, 'text'))<p class="mt-1 text-sm leading-7 {{ $muted }}">{{ $v }}</p>@endif
                        </div>
                    @endforeach
                </div>
                @break
            @case('steps')
                {{-- خطوات مرقمة في خط زمني (TAS-3301) بالشكل الذي يختاره التاجر --}}
                @if ($title)<{{ $h }} class="mb-5 text-xl font-bold sm:text-2xl">{{ $title }}</{{ $h }}>@endif
                @if ($x = $t($b, 'text'))<p class="-mt-3 mb-5 {{ $muted }}">{{ $x }}</p>@endif
                <div @class(['text-start', 'mx-auto max-w-xl' => $b['layout'] === 'vertical', 'mx-auto max-w-4xl' => $b['layout'] === 'zigzag']) data-steps-block>
                    @include('store.timeline', ['look' => $b, 'items' => array_map(fn ($it) => ['icon' => $it['icon'] ?? 'check', 'title' => $t($it, 'title'), 'text' => $t($it, 'text'),
                        'tag' => $t($it, 'tag'), 'link' => $href($it['link'] ?? null)], $b['items'])])
                </div>
                @break
            @case('faq')
                @if ($title)<{{ $h }} class="mb-4 text-xl font-bold sm:text-2xl">{{ $title }}</{{ $h }}>@endif
                <div @class(['divide-y overflow-hidden rounded-2xl text-start', 'divide-slate-200 border border-slate-200 bg-white dark:divide-slate-800 dark:border-slate-800 dark:bg-slate-900' => ! $styled, 'divide-current/10 '.$cardBg => $styled, 'mx-auto max-w-3xl' => $s['align'] === 'center'])>
                    @foreach ($b['items'] as $it)
                        <details class="group" data-faq>
                            <summary class="flex cursor-pointer list-none items-center gap-3 px-5 py-4 font-semibold [&::-webkit-details-marker]:hidden">
                                <span class="flex-1">{{ $t($it, 'q') }}</span>
                                <svg class="h-5 w-5 shrink-0 transition group-open:rotate-45" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M12 5v14M5 12h14"/></svg>
                            </summary>
                            @if ($v = $t($it, 'a'))<div class="pg-rich px-5 pb-5 text-sm leading-7 {{ $muted }}">{!! $B::rich($v) !!}</div>@endif
                        </details>
                    @endforeach
                </div>
                @break
            @case('products')
                <div class="mb-4 flex items-end gap-3">
                    @if ($title)<{{ $h }} class="flex-1 text-xl font-bold sm:text-2xl">{{ $title }}</{{ $h }}>@else<span class="flex-1"></span>@endif
                    @if (($btn = $t($b, 'button')) && $b['link'])<a href="{{ $href($b['link']) }}" class="shrink-0 text-sm font-semibold underline-offset-4 hover:underline">{{ $btn }}</a>@endif
                </div>
                @if ($b['tiles']->isEmpty())
                    @if ($preview)<div class="rounded-2xl border border-dashed border-slate-300 p-6 text-center text-sm text-slate-500 dark:border-slate-700">{{ __('لا توجد منتجات لهذا الاختيار بعد.') }}</div>@endif
                @else
                    <div class="grid grid-cols-2 gap-3 text-start sm:gap-4 md:grid-cols-3 lg:grid-cols-4">
                        @foreach ($b['tiles'] as $tile)@include('store.card', ['t' => $tile])@endforeach
                    </div>
                @endif
                @break
            @case('cta')
                <div @class(['flex flex-col gap-4', 'items-center' => $s['align'] === 'center', 'items-end' => $s['align'] === 'end', 'sm:flex-row sm:items-center sm:justify-between' => $s['align'] === 'start'])>
                    <div>
                        @if ($title)<{{ $h }} class="text-2xl font-extrabold sm:text-3xl">{{ $title }}</{{ $h }}>@endif
                        @if ($x = $t($b, 'text'))<p class="mt-2 {{ $muted }}">{{ $x }}</p>@endif
                    </div>
                    @if (($btn = $t($b, 'button')) && $b['link'])<a href="{{ $href($b['link']) }}" @if ($external($b['link'])) target="_blank" rel="noopener" @endif class="inline-flex h-12 shrink-0 items-center rounded-full px-7 text-sm font-bold shadow-sm {{ $btnClass }}">{{ $btn }}</a>@endif
                </div>
                @break
            @case('stats')
                @if ($title)<{{ $h }} class="mb-5 text-xl font-bold sm:text-2xl">{{ $title }}</{{ $h }}>@endif
                <dl class="grid grid-cols-2 gap-6 {{ $smCols[min(4, max(2, count($b['items'])))] }}">
                    @foreach ($b['items'] as $it)
                        <div data-stat><dt class="sr-only">{{ $t($it, 'label') }}</dt><dd class="text-3xl font-extrabold tabular-nums sm:text-4xl" dir="ltr">{{ $it['value'] }}</dd><dd class="mt-1 text-sm {{ $muted }}">{{ $t($it, 'label') }}</dd></div>
                    @endforeach
                </dl>
                @break
            @case('loyalty')
                @if ($title)<{{ $h }} class="mb-5 text-xl font-bold sm:text-2xl">{{ $title }}</{{ $h }}>@endif
                @if ($x = $t($b, 'text'))<p class="-mt-3 mb-5 {{ $muted }}">{{ $x }}</p>@endif
                @if (! $loyalty)
                    @if ($preview)<div class="rounded-2xl border border-dashed border-current/30 p-6 text-center text-sm">{{ __('برنامج الولاء غير مفعّل، فلن يظهر هذا القسم لزوار المتجر. فعّله من الإعدادات ← برنامج الولاء.') }}</div>@endif
                @else
                    @php
                        $cards = array_filter([
                            [__('تكسب عن كل :amount', ['amount' => '1 '.$cur]), __(':n نقطة', ['n' => rtrim(rtrim(number_format($loyalty['earn_rate'], 2), '0'), '.')])],
                            [__('قيمة النقطة'), $money($loyalty['point_value']).' '.$cur],
                            $loyalty['back_pct'] > 0 ? [__('يعود عليك'), __(':pct% من مشترياتك', ['pct' => rtrim(rtrim(number_format($loyalty['back_pct'], 2), '0'), '.')])] : null,
                            $loyalty['min_redeem'] > 0 ? [__('تستبدل من'), __(':n نقطة', ['n' => number_format($loyalty['min_redeem'])])] : null,
                            [__('صلاحية النقاط'), $loyalty['expiry_months'] > 0 ? __(':n شهرًا', ['n' => $loyalty['expiry_months']]) : __('لا تنتهي')],
                            $loyalty['birthday_points'] > 0 ? [__('هدية عيد ميلادك'), __(':n نقطة', ['n' => number_format($loyalty['birthday_points'])])] : null,
                            ($loyalty['signup_points'] ?? 0) > 0 ? [__('هدية التسجيل'), __(':n نقطة', ['n' => number_format($loyalty['signup_points'])])] : null,
                            ! empty($loyalty['boost']) ? [$loyalty['boost']['name'].' · '.__('حتى :date', ['date' => $loyalty['boost']['to']]), __('نقاط ×:x', ['x' => rtrim(rtrim(number_format($loyalty['boost']['multiplier'], 2), '0'), '.')])] : null,
                        ]);
                    @endphp
                    <div class="grid grid-cols-2 gap-3 text-start sm:grid-cols-3 {{ $lgCols[min(6, count($cards))] }}" data-loyalty-rates>
                        @foreach ($cards as [$label, $value])
                            <div @class(['rounded-2xl p-4', 'border border-slate-200 bg-white dark:border-slate-800 dark:bg-slate-900' => ! $styled, $cardBg => $styled])><div class="text-xs {{ $muted }}">{{ $label }}</div><div class="mt-1 text-base font-extrabold sm:text-lg">{{ $value }}</div></div>
                        @endforeach
                    </div>
                    @if ($b['tiers'] && $loyalty['tiers'])
                        <div class="mt-6 grid gap-3 text-start sm:grid-cols-2 {{ $lgCols[min(5, count($loyalty['tiers']))] }}" data-loyalty-tiers>
                            @foreach ($loyalty['tiers'] as $i => $tier)
                                <div @class(['rounded-2xl p-5', 'border border-slate-200 bg-white dark:border-slate-800 dark:bg-slate-900' => ! $styled, $cardBg => $styled])>
                                    <div class="flex items-center gap-2"><span class="inline-flex h-8 w-8 items-center justify-center rounded-full bg-brand-600 text-sm font-bold text-on-brand">{{ $i + 1 }}</span><span class="text-lg font-extrabold">{{ $tier['name'] }}</span></div>
                                    <ul class="mt-3 space-y-1.5 text-sm {{ $muted }}">
                                        <li>{{ $tier['min'] > 0 ? __('عند مشتريات :amount في السنة', ['amount' => number_format($tier['min']).' '.$cur]) : __('من أول طلب') }}</li>
                                        @if ($tier['discount'] > 0)<li>{{ __('خصم :pct% على كل طلب', ['pct' => rtrim(rtrim(number_format($tier['discount'], 2), '0'), '.')]) }}</li>@endif
                                        @if ($tier['multiplier'] > 1)<li>{{ __('النقاط مضاعفة ×:n', ['n' => rtrim(rtrim(number_format($tier['multiplier'], 2), '0'), '.')]) }}</li>@endif
                                    </ul>
                                </div>
                            @endforeach
                        </div>
                    @endif
                @endif
                @break
            @case('countdown')
                @php
                    $end = $B::endsAt($b);
                    $left = $end ? max(0, $end - now()->getTimestamp()) : 0;
                    $parts = ['d' => intdiv($left, 86400), 'h' => intdiv($left % 86400, 3600), 'm' => intdiv($left % 3600, 60), 's' => $left % 60];
                @endphp
                @if ($title)<{{ $h }} class="text-xl font-bold sm:text-2xl">{{ $title }}</{{ $h }}>@endif
                @if ($x = $t($b, 'text'))<p class="mt-2 {{ $muted }}">{{ $x }}</p>@endif
                @if (! $end)
                    <div class="mt-4 rounded-2xl border border-dashed border-current/30 p-4 text-sm">{{ __('اختر موعد الانتهاء ليظهر العدّاد للزوار.') }}</div>
                @else
                    <div @class(['mt-4 flex flex-wrap gap-2 sm:gap-3', 'justify-center' => $s['align'] === 'center', 'justify-end' => $s['align'] === 'end']) data-countdown="{{ $end }}" data-after="{{ $b['after'] }}" @if (! $left) hidden @endif>
                        @foreach (['d' => __('يوم'), 'h' => __('ساعة (العدّاد)'), 'm' => __('دقيقة'), 's' => __('ثانية')] as $k => $label)
                            <div @class(['min-w-[4.25rem] rounded-2xl px-3 py-3 text-center sm:min-w-20', 'border border-slate-200 bg-white dark:border-slate-800 dark:bg-slate-900' => ! $styled, $cardBg => $styled])>
                                <div class="text-3xl font-extrabold tabular-nums sm:text-4xl" data-cd="{{ $k }}">{{ str_pad($parts[$k], 2, '0', STR_PAD_LEFT) }}</div>
                                <div class="mt-0.5 text-xs {{ $muted }}">{{ $label }}</div>
                            </div>
                        @endforeach
                    </div>
                    <p class="mt-4 text-lg font-bold" data-countdown-ended @if ($left) hidden @endif>{{ $t($b, 'ended') ?: __('انتهى العرض.') }}@if ($preview && $b['after'] === 'hide' && ! $left) <span class="text-xs font-normal opacity-75">({{ __('مخفي عن الزوار') }})</span>@endif</p>
                @endif
                @if (($btn = $t($b, 'button')) && $b['link'])<a href="{{ $href($b['link']) }}" @if ($external($b['link'])) target="_blank" rel="noopener" @endif class="mt-5 inline-flex h-12 items-center rounded-full px-7 text-sm font-bold shadow-sm {{ $btnClass }}">{{ $btn }}</a>@endif
                @break
            @case('testimonials')
                @if ($title)<{{ $h }} class="mb-5 text-xl font-bold sm:text-2xl">{{ $title }}</{{ $h }}>@endif
                @if (! $b['items'])
                    <div class="rounded-2xl border border-dashed border-current/30 p-6 text-center text-sm">{{ $b['source'] === 'reviews' ? __('لا توجد تقييمات منشورة بأربع نجوم فأكثر بعد، فلن يظهر هذا القسم للزوار.') : __('أضف رأيًا واحدًا على الأقل.') }}</div>
                @else
                    <div @class(['grid gap-3 text-start sm:gap-4', 'sm:grid-cols-2' => count($b['items']) > 1, 'lg:grid-cols-3' => count($b['items']) > 2])>
                        @foreach ($b['items'] as $it)
                            <figure @class(['flex flex-col rounded-2xl p-5', 'border border-slate-200 bg-white dark:border-slate-800 dark:bg-slate-900' => ! $styled, $cardBg => $styled]) data-testimonial>
                                <div class="flex gap-0.5 text-amber-400" role="img" aria-label="{{ __(':n من 5', ['n' => $it['rating'] ?? 5]) }}">@for ($i = 0; $i < ($it['rating'] ?? 5); $i++){!! $star !!}@endfor</div>
                                <blockquote class="mt-3 flex-1 leading-7">{{ $t($it, 'text') }}</blockquote>
                                @if ($v = $t($it, 'name'))<figcaption class="mt-3 text-sm font-semibold {{ $muted }}">{{ $v }}</figcaption>@endif
                            </figure>
                        @endforeach
                    </div>
                @endif
                @break
            @case('subscribe')
                <div @class(['mx-auto max-w-xl' => $s['align'] === 'center', 'max-w-xl' => $s['align'] !== 'center', 'ms-auto' => $s['align'] === 'end'])>
                    @if ($title)<{{ $h }} class="text-2xl font-extrabold sm:text-3xl">{{ $title }}</{{ $h }}>@endif
                    @if ($x = $t($b, 'text'))<p class="mt-2 {{ $muted }}">{{ $x }}</p>@endif
                    <form class="mt-5 flex flex-col gap-2 text-start text-slate-900 sm:flex-row dark:text-slate-100" data-page-subscribe novalidate>
                        <label class="sr-only" for="ps-{{ $b['id'] }}">{{ __('رقم الجوال') }}</label>
                        <div class="min-w-0 flex-1">@include('store.phone-input', ['id' => 'ps-'.$b['id'], 'required' => true])</div>
                        <button type="submit" class="inline-flex h-11 shrink-0 items-center justify-center rounded-xl px-6 text-sm font-bold {{ $btnClass }}">{{ $t($b, 'button') ?: __('اشترك') }}</button>
                    </form>
                    <p class="mt-2 hidden text-sm font-medium" role="alert" data-ps-error></p>
                    <p class="mt-4 hidden rounded-xl bg-white/90 p-3 text-sm font-semibold text-slate-900" role="status" data-ps-done>{{ $t($b, 'done') ?: __('تم اشتراكك — ستصلك عروضنا على واتساب.') }}</p>
                    <p class="mt-2 text-xs {{ $muted }}">{{ __('بالاشتراك توافق على تلقي العروض على واتساب، ويمكنك إلغاؤه متى شئت.') }}</p>
                </div>
                @break
            @case('gallery')
                {{-- صور بروابط (TAS-3757): مربعة أو عريضة أو طولية، بعدد أعمدة يختاره التاجر --}}
                @if ($title)<{{ $h }} class="mb-4 text-xl font-bold sm:text-2xl">{{ $title }}</{{ $h }}>@endif
                @if (! $b['items'])
                    @if ($preview)<div class="rounded-2xl border border-dashed border-current/30 p-6 text-center text-sm">{{ __('أضف صورة واحدة على الأقل.') }}</div>@endif
                @else
                    <div @class(['grid gap-3 sm:gap-4', 'grid-cols-1' => $b['cols'] === 1, 'grid-cols-2' => $b['cols'] > 1, 'lg:grid-cols-3' => $b['cols'] === 3, 'lg:grid-cols-4' => $b['cols'] === 4]) data-gallery="{{ $b['shape'] }}">
                        @foreach ($b['items'] as $it)
                            @php $ratio = ['square' => 'aspect-square', 'wide' => 'aspect-[16/9]', 'tall' => 'aspect-[3/4]'][$b['shape']]; $cap = $t($it, 'caption'); @endphp
                            <figure class="min-w-0">
                                @if ($it['link'])<a href="{{ $href($it['link']) }}" @if ($external($it['link'])) target="_blank" rel="noopener" @endif class="block overflow-hidden rounded-2xl">@else<div class="overflow-hidden rounded-2xl">@endif
                                    <img src="{{ $B::imageUrl($store, $it['image']) }}" alt="{{ $cap }}" class="{{ $ratio }} w-full object-cover transition duration-300 hover:scale-[1.03]" loading="lazy">
                                @if ($it['link'])</a>@else</div>@endif
                                @if ($cap)<figcaption class="mt-2 text-sm font-medium {{ $muted }}">{{ $cap }}</figcaption>@endif
                            </figure>
                        @endforeach
                    </div>
                @endif
                @break
            @case('divider')
                <div @class(['flex items-center', 'h-4' => $b['height'] === 'sm', 'h-10' => $b['height'] === 'md', 'h-16' => $b['height'] === 'lg']) role="separator" data-divider="{{ $b['rule'] }}">
                    @if ($b['rule'] === 'line')<hr class="w-full border-current opacity-15">@elseif ($b['rule'] === 'dots')<span class="mx-auto tracking-[.6em] opacity-40" aria-hidden="true">• • •</span>@endif
                </div>
                @break
        @endswitch
    </section>
