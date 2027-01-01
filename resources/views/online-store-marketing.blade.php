{{-- أدوات التسويق والتحليلات (TAS-4162): الأدوات المربوطة وخاناتها، والأحداث، والكتالوجات والروابط، والتقارير التسويقية --}}
@php
    use App\Marketing\Attribution;
    use App\Marketing\CatalogFeed;
    use App\Marketing\MarketingReport;
    use App\Marketing\MarketingTools;
    use App\Http\Controllers\StoreMarketingController;
    $T = MarketingTools::TOOLS;
    // المربوطة: مفعّلة أو فيها بيانات، والباقي في «أضف أداة»
    $linked = collect($T)->keys()->filter(fn ($k) => in_array($k, MarketingTools::BUILTIN, true) || ! empty($set['tools'][$k]) || ! empty($secrets[$k]));
    $tone = ['ok' => 'badge badge-good', 'ready' => 'badge', 'incomplete' => 'badge badge-warn', 'error' => 'badge badge-bad', 'off' => 'badge'];
    $copy = fn (string $value, string $label) => '<div class="flex gap-2"><input class="input font-mono text-xs" dir="ltr" readonly value="'.e($value).'" aria-label="'.e($label).'" onfocus="this.select()"><button type="button" class="btn btn-ghost shrink-0 border border-slate-300 dark:border-slate-700" onclick="navigator.clipboard.writeText(this.previousElementSibling.value).then(() => window.toast('.e(json_encode(__('نُسخ الرابط.'))).', \'success\'))">'.e(__('نسخ')).'</button></div>';
    $money = fn ($v) => number_format((float) $v, 2);
@endphp
<x-layouts.app :title="__('أدوات التسويق والتحليلات').' — '.$store->name" :subtitle="__('اربط متجرك بأدوات القياس والإعلانات، واختر الأحداث التي تصلها، واعرف من أين يأتي كل طلب وكم يعود عليك إنفاقك الإعلاني.')">
    <x-slot:actions>
        <a href="{{ route('online-stores.index') }}" class="btn btn-ghost">{{ __('المتاجر') }}</a>
    </x-slot:actions>

    <div class="mb-4 flex flex-wrap gap-2" role="tablist">
        @foreach (StoreMarketingController::TABS as $k => $label)
            <a href="{{ route('online-stores.marketing', [$store, 'tab' => $k]) }}" role="tab" aria-selected="{{ $tab === $k ? 'true' : 'false' }}" @class(['btn !py-1.5', 'btn-primary' => $tab === $k, 'btn-ghost' => $tab !== $k]) data-mk-tab="{{ $k }}">{{ __($label) }}</a>
        @endforeach
    </div>

    @if ($tab === 'tools')
        <div class="space-y-4" data-mk-tools>
            @foreach (MarketingTools::GROUPS as $g => $gLabel)
                @php $items = $linked->filter(fn ($k) => $T[$k][1] === $g); @endphp
                @continue($items->isEmpty())
                <section class="card !p-0">
                    <h2 class="border-b border-slate-200 px-4 py-3 text-base font-bold sm:px-5 dark:border-slate-800">{{ __($gLabel) }}</h2>
                    <ul class="divide-y divide-slate-200 dark:divide-slate-800">
                        @foreach ($items as $k)
                            @php [$st, $stText, $stDetail] = MarketingTools::state($store, $k, $set); $on = $set['tools'][$k]['on'] ?? false; $builtin = in_array($k, MarketingTools::BUILTIN, true); @endphp
                            <li class="flex flex-wrap items-center gap-3 px-4 py-3 sm:px-5" data-mk-tool="{{ $k }}" data-state="{{ $st }}">
                                <div class="w-full min-w-0 sm:w-auto sm:flex-1">
                                    <div class="flex flex-wrap items-center gap-2"><span class="font-semibold" dir="ltr">{{ $T[$k][0] }}</span><span class="{{ $tone[$st] }}">{{ $stText }}</span></div>
                                    <p class="mt-0.5 text-xs text-slate-500">
                                        @if ($k === 'gsc')
                                            {{ __('أضف رابط متجرك في Search Console، ثم أرسل خريطة الموقع:') }} <a href="{{ \App\Support\StoreDomain::route('store.sitemap', $store->slug) }}" target="_blank" class="font-mono underline" dir="ltr">sitemap.xml</a>.
                                            {{ __('وإثبات الملكية بوسم أو ملف من') }} <a href="{{ route('domain-ownership.index') }}" class="font-semibold underline">{{ __('إثبات ملكية النطاق') }}</a>.
                                        @elseif ($k === 'gmc')
                                            {{ __('أضف رابط الكتالوج في Merchant Center، ويتحدّث بالأسعار والمخزون تلقائيًا.') }} <a href="{{ route('online-stores.marketing', [$store, 'tab' => 'catalog']) }}" class="font-semibold underline">{{ __('روابط الكتالوج') }}</a>
                                        @else
                                            {{ $stDetail ?? __($T[$k][4]) }}
                                            @if (($v = $set['tools'][$k]['id'] ?? null))<span class="font-mono" dir="ltr">· {{ $v }}</span>@endif
                                        @endif
                                    </p>
                                </div>
                                @unless ($builtin)
                                    <div class="flex shrink-0 flex-wrap items-center gap-2">
                                        @if ($on && $st !== 'incomplete')
                                            <form method="POST" action="{{ route('online-stores.marketing.test', [$store, $k]) }}">@csrf<button class="btn btn-ghost !py-1.5 text-sm" data-mk-test="{{ $k }}">{{ __('اختبار الربط') }}</button></form>
                                        @endif
                                        <button type="button" class="btn btn-ghost !py-1.5 text-sm" onclick="openForm('dlg-mk-{{ $k }}', null, @js(route('online-stores.marketing.tool', [$store, $k])))" data-mk-edit="{{ $k }}">{{ __('تعديل') }}</button>
                                        <form method="POST" action="{{ route('online-stores.marketing.toggle', [$store, $k]) }}">@csrf @method('PUT')<input type="hidden" name="on" value="{{ $on ? 0 : 1 }}">
                                            <button class="btn !py-1.5 text-sm {{ $on ? 'btn-ghost' : 'btn-primary' }}" data-mk-toggle="{{ $k }}">{{ $on ? __('تعطيل') : __('تفعيل') }}</button></form>
                                    </div>
                                @endunless
                            </li>
                        @endforeach
                    </ul>
                </section>
            @endforeach

            @php $rest = collect($T)->keys()->diff($linked); @endphp
            @if ($rest->isNotEmpty())
                <section class="card space-y-3" data-mk-add>
                    <div>
                        <h2 class="text-base font-bold">{{ __('أضف أداة') }}</h2>
                        <p class="mt-1 text-xs text-slate-500">{{ __('اختر الأداة، وتظهر لك خاناتها فقط.') }}</p>
                    </div>
                    <div class="grid gap-2 sm:grid-cols-2 lg:grid-cols-3">
                        @foreach ($rest as $k)
                            <button type="button" class="flex items-center justify-between gap-2 rounded-xl border border-slate-200 px-3 py-2.5 text-start hover:bg-slate-50 dark:border-slate-800 dark:hover:bg-slate-800/60" onclick="openForm('dlg-mk-{{ $k }}', null, @js(route('online-stores.marketing.tool', [$store, $k])))" data-mk-new="{{ $k }}">
                                <span class="min-w-0"><span class="block truncate text-sm font-semibold" dir="ltr">{{ $T[$k][0] }}</span><span class="block truncate text-xs text-slate-500">{{ __(MarketingTools::GROUPS[$T[$k][1]]) }}</span></span>
                                <span class="shrink-0 text-lg leading-none text-slate-400" aria-hidden="true">+</span>
                            </button>
                        @endforeach
                    </div>
                </section>
            @endif
        </div>

        {{-- نافذة لكل أداة بخاناتها فقط. الرمز السري لا يُعرض بعد حفظه، والفارغ يبقيه --}}
        @foreach ($T as $k => [$name, , $fields])
            @continue(in_array($k, MarketingTools::BUILTIN, true))
            <x-form-dialog :id="'dlg-mk-'.$k" :label="$name" :title="__('ربط :tool', ['tool' => $name])" :action="route('online-stores.marketing.tool', [$store, $k])" :hint="__($T[$k][4]) ?: null">
                <label class="fd-check sm:col-span-2"><input type="hidden" name="on" value="0"><input type="checkbox" name="on" value="1" @checked($set['tools'][$k]['on'] ?? true)><span class="font-medium">{{ __('مفعّلة') }}</span></label>
                @foreach ($fields as $f => [$label, $example, , $required, $secret])
                    @if ($f === 'events')
                        <div class="fd-sec">{{ __($label) }}</div>
                        <p class="-mt-2 text-xs text-slate-500 sm:col-span-2">{{ __('معرّف كل حدث من X Ads Manager ← الأحداث. اترك الحدث فارغًا إن لم تنشئه.') }}</p>
                        @foreach (MarketingTools::eventsFor($k, array_keys(MarketingTools::EVENTS)) as $ev)
                            <div><label class="label" for="mk-{{ $k }}-ev-{{ $ev }}">{{ __(MarketingTools::EVENTS[$ev]) }}</label><input id="mk-{{ $k }}-ev-{{ $ev }}" name="events[{{ $ev }}]" value="{{ $set['tools'][$k]['events'][$ev] ?? '' }}" class="input font-mono text-sm" dir="ltr" maxlength="40" placeholder="{{ $example }}" autocomplete="off"></div>
                        @endforeach
                        @continue
                    @endif
                    <div @class(['sm:col-span-2' => $secret || count($fields) === 1])>
                        <label class="label" for="mk-{{ $k }}-{{ $f }}">{{ __($label) }}</label>
                        @if ($secret)
                            @php $saved = in_array($f, $secrets[$k] ?? [], true); @endphp
                            <input id="mk-{{ $k }}-{{ $f }}" name="{{ $f }}" type="password" class="input font-mono text-sm placeholder:font-sans" dir="ltr" maxlength="600" autocomplete="new-password" placeholder="{{ $saved ? __('محفوظ — اتركه فارغًا لإبقائه') : $example }}" @if ($required && ! $saved) required @endif>
                            @if ($saved)<label class="mt-1.5 flex items-center gap-2 text-xs text-slate-500"><input type="checkbox" name="forget_{{ $f }}" value="1" class="size-3.5"> {{ __('حذف الرمز المحفوظ') }}</label>@endif
                        @else
                            <input id="mk-{{ $k }}-{{ $f }}" name="{{ $f }}" value="{{ $set['tools'][$k][$f] ?? (in_array($k, ['meta_capi', 'tiktok_api'], true) && $f === 'id' ? ($set['tools'][$k === 'meta_capi' ? 'meta' : 'tiktok']['id'] ?? '') : '') }}" class="input font-mono text-sm" dir="ltr" maxlength="200" placeholder="{{ $example }}" autocomplete="off" @required($required)>
                        @endif
                    </div>
                @endforeach
                @if ($k === 'snap')
                    <p class="rounded-xl bg-slate-50 p-3 text-xs text-slate-600 sm:col-span-2 dark:bg-slate-800/60 dark:text-slate-300">{{ __('تجد المؤسسة والحساب الإعلاني في Snapchat Ads Manager ← Business Details، والبكسل في Events Manager. ورمز Conversions API من Events Manager ← Conversions API Token.') }}</p>
                @elseif (in_array($k, ['meta_capi', 'tiktok_api'], true))
                    <p class="rounded-xl bg-slate-50 p-3 text-xs text-slate-600 sm:col-span-2 dark:bg-slate-800/60 dark:text-slate-300">{{ __('يُرسل الشراء من الخادم بمعرّف الحدث نفسه الذي يرسله البكسل في المتصفح، فتحتسبه المنصة مرة واحدة. ورمز الاختبار يجعل الأحداث تظهر في «أحداث الاختبار» فقط.') }}</p>
                @endif
            </x-form-dialog>
        @endforeach

    @elseif ($tab === 'events')
        <form method="POST" action="{{ route('online-stores.marketing.events', $store) }}" class="grid gap-4 lg:grid-cols-[minmax(0,3fr)_minmax(0,2fr)]" data-mk-events>
            @csrf @method('PUT')
            @php $act = MarketingTools::active($store, $set); @endphp
            <section class="card !p-0">
                <div class="border-b border-slate-200 px-4 py-3 sm:px-5 dark:border-slate-800">
                    <h2 class="text-base font-bold">{{ __('الأحداث المطلوب تتبّعها') }}</h2>
                    <p class="mt-1 text-xs text-slate-500">{{ __('يرسل المتجر كل حدث تختاره إلى الأدوات المفعّلة التي تدعمه، تلقائيًا ودون أي كود.') }}</p>
                </div>
                <ul class="divide-y divide-slate-200 dark:divide-slate-800">
                    @foreach (MarketingTools::EVENTS as $ev => $label)
                        @php $to = collect($act)->keys()->filter(fn ($k) => in_array($ev, MarketingTools::eventsFor($k, [$ev]), true) && ($ev !== 'refund' || $k === 'ga4') && ($k !== 'x' || $ev === 'page_view' || ! empty($set['tools']['x']['events'][$ev])))->map(fn ($k) => $T[$k][0]); @endphp
                        <li><label class="flex cursor-pointer items-start gap-3 px-4 py-3 hover:bg-slate-50 sm:px-5 dark:hover:bg-slate-800/40">
                            <input type="checkbox" name="events[]" value="{{ $ev }}" class="mt-1 size-4 shrink-0 accent-slate-900 dark:accent-white" @checked(in_array($ev, $set['events'], true))>
                            <span class="min-w-0 flex-1">
                                <span class="flex flex-wrap items-center gap-2"><span class="font-medium">{{ __($label) }}</span><code class="rounded bg-slate-100 px-1.5 py-0.5 text-[11px] dark:bg-slate-800" dir="ltr">{{ $ev }}</code>@if ($ev === 'refund')<span class="text-[11px] text-slate-500">{{ __('من الخادم فقط') }}</span>@endif</span>
                                <span class="mt-0.5 block text-xs text-slate-500" dir="auto">{{ $to->isNotEmpty() ? $to->join('، ') : __('لا أداة مفعّلة تستقبله') }}</span>
                            </span>
                        </label></li>
                    @endforeach
                </ul>
            </section>
            <div class="space-y-4">
                <section class="card space-y-3">
                    <h2 class="text-base font-bold">{{ __('طريقة الإرسال') }}</h2>
                    <label class="fd-check"><input type="checkbox" name="server" value="1" @checked($set['server'])>
                        <span><span class="block font-medium">{{ __('الإرسال من الخادم أيضًا') }}</span><span class="text-xs text-slate-500">{{ __('الشراء والاسترداد يُرسلان من الخادم أيضًا إلى الأدوات التي حفظت رموزها (GA4، Meta، TikTok، Snapchat)، فلا تضيع التحويلات مع مانعات الإعلانات.') }}</span></span></label>
                    <ul class="list-disc space-y-1 ps-5 text-xs text-slate-600 dark:text-slate-300">
                        <li>{{ __('الشراء يُحتسب مرة واحدة لكل طلب: يحمل معرّف الحدث نفسه في المتصفح والخادم، ولا يُرسل ثانيةً إذا فتح العميل صفحة طلبه مرة أخرى.') }}</li>
                        <li>{{ __('مع Google Tag Manager تصل كل الأحداث إلى طبقة البيانات (dataLayer) بصيغة التجارة الإلكترونية في GA4.') }}</li>
                    </ul>
                </section>
                <div class="flex justify-end"><button class="btn btn-primary">{{ __('حفظ') }}</button></div>
            </div>
        </form>

    @elseif ($tab === 'catalog')
        <div class="grid gap-4 lg:grid-cols-[minmax(0,3fr)_minmax(0,2fr)]">
            <div class="space-y-4">
                <section class="card space-y-3" data-mk-feeds>
                    <div>
                        <h2 class="text-base font-bold">{{ __('روابط كتالوج المنتجات') }}</h2>
                        <p class="mt-1 text-xs text-slate-500">{{ __('رابط لكل منصة إعلانية. يتحدّث بالمنتجات والأسعار والمخزون كلما سحبته المنصة، فاضبطه على السحب اليومي.') }}</p>
                    </div>
                    @foreach (CatalogFeed::PLATFORMS as $p => [$pName, $where])
                        <div>
                            <div class="mb-1 flex flex-wrap items-baseline justify-between gap-2"><span class="text-sm font-semibold">{{ __($pName) }}</span><span class="text-[11px] text-slate-500">{{ __($where) }}</span></div>
                            {!! $copy($feeds[$p], __('رابط كتالوج :p', ['p' => __($pName)])) !!}
                        </div>
                    @endforeach
                </section>

                <section class="card !p-0" data-mk-links>
                    <div class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-200 px-4 py-3 sm:px-5 dark:border-slate-800">
                        <div>
                            <h2 class="text-base font-bold">{{ __('الروابط المختصرة وروابط الحملات') }}</h2>
                            <p class="mt-1 text-xs text-slate-500">{{ __('رابط قصير باسم تختاره لأي صفحة في متجرك، بوسوم UTM تعرّف الحملة في التقارير، وتُعدّ نقراته.') }}</p>
                        </div>
                        <button type="button" class="btn btn-primary !py-1.5 text-sm" onclick="openForm('dlg-mk-link')" data-mk-link-new>{{ __('+ رابط جديد') }}</button>
                    </div>
                    @if ($links->isEmpty())
                        <p class="px-4 py-6 text-center text-sm text-slate-500 sm:px-5">{{ __('لا روابط بعد.') }}</p>
                    @else
                        <ul class="divide-y divide-slate-200 dark:divide-slate-800">
                            @foreach ($links as $l)
                                <li class="flex flex-wrap items-center gap-x-3 gap-y-2 px-4 py-3 sm:px-5" data-mk-link="{{ $l->code }}" data-clicks="{{ $l->clicks }}">
                                    <div class="min-w-0 flex-1">
                                        <a href="{{ $l->shortUrl($store) }}" target="_blank" class="block truncate font-mono text-sm font-semibold underline" dir="ltr">{{ $l->shortUrl($store) }}</a>
                                        <p class="mt-0.5 truncate text-xs text-slate-500" dir="ltr">{{ $l->target }}@if ($l->utm_source) · {{ collect($l->only(\App\Models\StoreShortLink::UTM))->filter()->join(' / ') }}@endif</p>
                                    </div>
                                    <span class="shrink-0 text-xs tabular-nums text-slate-500">{{ trans_choice('{0} لا نقرات|{1} نقرة واحدة|{2} نقرتان|[3,10] :count نقرات|[11,*] :count نقرة', $l->clicks) }}</span>
                                    <div class="flex shrink-0 gap-1.5">
                                        <button type="button" class="btn btn-ghost !py-1 text-sm" onclick="navigator.clipboard.writeText(@js($l->shortUrl($store))).then(() => window.toast(@js(__('نُسخ الرابط.')), 'success'))">{{ __('نسخ') }}</button>
                                        <button type="button" class="btn btn-ghost !py-1 text-sm" onclick="openForm('dlg-mk-link', {{ \Illuminate\Support\Js::from($l->only(['code', 'target', ...\App\Models\StoreShortLink::UTM])) }}, @js(route('online-stores.marketing.links.update', [$store, $l->id])))">{{ __('تعديل') }}</button>
                                        <form method="POST" action="{{ route('online-stores.marketing.links.destroy', [$store, $l->id]) }}" onsubmit="return confirm(@js(__('حذف هذا الرابط؟ لن يعمل بعد الحذف.')))">@csrf @method('DELETE')<button class="btn btn-ghost !py-1 text-sm">{{ __('حذف') }}</button></form>
                                    </div>
                                </li>
                            @endforeach
                        </ul>
                    @endif
                </section>
            </div>

            <form method="POST" action="{{ route('online-stores.marketing.catalog', $store) }}" class="space-y-4 pb-20" data-mk-catalog>{{-- مسافة تحت «حفظ» كي لا يغطيه زر المساعدة العائم --}}
                @csrf @method('PUT')
                @php $base = $store->establishment->currency ?? 'SAR'; $cur = old('currency', $set['catalog']['currency'] ?? $base); @endphp
                <section class="card grid gap-3 sm:grid-cols-2">
                    <h2 class="text-base font-bold sm:col-span-2">{{ __('لغة الكتالوج وعملته') }}</h2>
                    <div><label class="label" for="mk-lang">{{ __('اللغة') }}</label><select id="mk-lang" name="lang" class="input"><option value="ar" @selected(old('lang', $set['catalog']['lang']) === 'ar')>{{ __('العربية') }}</option><option value="en" @selected(old('lang', $set['catalog']['lang']) === 'en')>English</option></select></div>
                    <div><label class="label" for="mk-cur">{{ __('العملة') }}</label><select id="mk-cur" name="currency" class="input" data-mk-cur data-base="{{ $base }}">@foreach (CatalogFeed::CURRENCIES as $c => $cName)<option value="{{ $c }}" @selected($cur === $c)>{{ __($cName) }} ({{ $c }})</option>@endforeach</select></div>
                    <div class="sm:col-span-2" data-mk-rate @if ($cur === $base) hidden @endif>
                        <label class="label" for="mk-rate">{{ __('سعر التحويل: كم يساوي 1 :base', ['base' => $base]) }}</label>
                        <input id="mk-rate" name="rate" type="number" step="any" min="0" inputmode="decimal" dir="ltr" class="input" value="{{ old('rate', $set['catalog']['rate'] ?? '') }}" @disabled($cur === $base)>
                    </div>
                    <p class="text-xs text-slate-500 sm:col-span-2">{{ __('الأسعار في الكتالوج بالضريبة كما يراها العميل في المتجر، والمنتج بلا اسم إنجليزي يظهر باسمه العربي.') }}</p>
                </section>
                <section class="card space-y-3">
                    <h2 class="text-base font-bold">{{ __('محركات البحث') }}</h2>
                    <div><span class="label">{{ __('خريطة الموقع (Sitemap)') }}</span>{!! $copy(\App\Support\StoreDomain::route('store.sitemap', $store->slug), __('خريطة الموقع')) !!}</div>
                    <div>
                        <label class="label" for="mk-robots">{{ __('قواعد الزحف (robots.txt)') }}</label>
                        <textarea id="mk-robots" name="robots" rows="6" class="input text-left font-mono text-xs placeholder:text-left" dir="ltr" maxlength="3000" placeholder="Disallow: /s/*/checkout&#10;Disallow: /s/*/account">{{ old('robots', $set['robots']) }}</textarea>
                        <p class="mt-1 text-xs text-slate-500">{{ __('تُطبّق على نطاقك الخاص (yourstore.com/robots.txt)، ويُضاف إليها سطر خريطة الموقع تلقائيًا. الأسطر المقبولة: User-agent، Allow، Disallow، Crawl-delay. اتركها فارغة للقواعد المقترحة.') }}</p>
                    </div>
                </section>
                <div class="flex justify-end"><button class="btn btn-primary">{{ __('حفظ') }}</button></div>
            </form>
        </div>

        <x-form-dialog id="dlg-mk-link" :label="__('رابط')" :action="route('online-stores.marketing.links.store', $store)" :hint="__('الرابط النهائي يظهر أسفل النافذة وأنت تكتب.')">
            <div class="sm:col-span-2"><label class="label" for="mk-l-target">{{ __('الصفحة') }}</label><input id="mk-l-target" name="target" class="input font-mono text-sm" dir="ltr" maxlength="500" required placeholder="/products" data-mk-l></div>
            <div class="sm:col-span-2"><label class="label" for="mk-l-code">{{ __('الاسم المختصر (اختياري)') }}</label><input id="mk-l-code" name="code" class="input font-mono text-sm" dir="ltr" maxlength="40" placeholder="ramadan" autocomplete="off" data-mk-l></div>
            <div class="fd-sec">{{ __('وسوم الحملة (UTM)') }}</div>
            <div><label class="label" for="mk-l-src">{{ __('المصدر') }} <span class="font-mono text-xs text-slate-400">utm_source</span></label><input id="mk-l-src" name="utm_source" class="input" dir="ltr" maxlength="100" placeholder="instagram" list="mk-sources" data-mk-l></div>
            <div><label class="label" for="mk-l-med">{{ __('الوسيط') }} <span class="font-mono text-xs text-slate-400">utm_medium</span></label><input id="mk-l-med" name="utm_medium" class="input" dir="ltr" maxlength="100" placeholder="paid_social" list="mk-mediums" data-mk-l></div>
            <div><label class="label" for="mk-l-camp">{{ __('الحملة') }} <span class="font-mono text-xs text-slate-400">utm_campaign</span></label><input id="mk-l-camp" name="utm_campaign" class="input" dir="ltr" maxlength="100" placeholder="ramadan_2027" data-mk-l></div>
            <div><label class="label" for="mk-l-term">{{ __('الكلمة') }} <span class="font-mono text-xs text-slate-400">utm_term</span></label><input id="mk-l-term" name="utm_term" class="input" dir="ltr" maxlength="100" data-mk-l></div>
            <div class="sm:col-span-2"><label class="label" for="mk-l-content">{{ __('المحتوى') }} <span class="font-mono text-xs text-slate-400">utm_content</span></label><input id="mk-l-content" name="utm_content" class="input" dir="ltr" maxlength="100" placeholder="story_1" data-mk-l></div>
            <div class="rounded-xl bg-slate-50 p-3 text-xs sm:col-span-2 dark:bg-slate-800/60"><span class="text-slate-500">{{ __('يحوّل إلى:') }}</span> <span class="break-all font-mono" dir="ltr" data-mk-l-preview></span></div>
            <datalist id="mk-sources">@foreach (['google', 'instagram', 'facebook', 'tiktok', 'snapchat', 'x', 'whatsapp', 'email', 'sms', 'influencer'] as $o)<option value="{{ $o }}"></option>@endforeach</datalist>
            <datalist id="mk-mediums">@foreach (['cpc', 'paid_social', 'social', 'email', 'sms', 'influencer', 'qr'] as $o)<option value="{{ $o }}"></option>@endforeach</datalist>
        </x-form-dialog>

    @else
        @php $r = $report; @endphp
        <form method="GET" class="card mb-4 flex flex-wrap items-center gap-2" data-mk-filter>
            <input type="hidden" name="tab" value="reports">
            <x-date-range :from="$r['from']" :to="$r['to']" class="w-full sm:w-72" :submit="true" />
            <select name="platform" class="input w-full sm:w-52" aria-label="{{ __('المنصة') }}" onchange="this.form.submit()">
                <option value="">{{ __('كل القنوات') }}</option>
                @foreach (MarketingReport::PLATFORMS as $p => $pName)<option value="{{ $p }}" @selected($r['platform'] === $p)>{{ __($pName) }}</option>@endforeach
            </select>
        </form>

        <div class="mb-4 grid grid-cols-2 gap-3 lg:grid-cols-4" data-mk-stats>
            <x-stat :label="__('الطلبات')" :value="number_format($r['totals']['orders'])" />
            <x-stat :label="__('المبيعات')" :value="$money($r['totals']['sales'])" money />
            <x-stat :label="__('الإنفاق الإعلاني')" :value="$money($r['totals']['spend'])" money />
            <x-stat :label="__('العائد على الإنفاق (ROAS)')" :value="$r['totals']['roas'] !== null ? number_format($r['totals']['roas'], 2).'×' : '—'" :hint="__('مبيعات القنوات المدفوعة ÷ الإنفاق')" />
        </div>

        <div class="grid gap-4 lg:grid-cols-[minmax(0,3fr)_minmax(0,2fr)]">
            <div class="space-y-4">
                <section class="card !p-0" data-mk-channels>
                    <h2 class="border-b border-slate-200 px-4 py-3 text-base font-bold sm:px-5 dark:border-slate-800">{{ __('المبيعات لكل قناة') }}</h2>
                    @if ($r['rows']->isEmpty())
                        <p class="px-4 py-6 text-center text-sm text-slate-500 sm:px-5">{{ __('لا طلبات ولا إنفاق في هذه الفترة.') }}</p>
                    @else
                        <div class="overflow-x-auto">
                            <table class="w-full text-sm">
                                <thead class="text-xs text-slate-500"><tr class="border-b border-slate-200 dark:border-slate-800">
                                    <th class="px-4 py-2 text-start font-medium sm:px-5">{{ __('القناة') }}</th><th class="px-3 py-2 text-end font-medium">{{ __('الطلبات') }}</th><th class="px-3 py-2 text-end font-medium">{{ __('المبيعات') }}</th>
                                    <th class="px-3 py-2 text-end font-medium">{{ __('متوسط الطلب') }}</th><th class="px-3 py-2 text-end font-medium">{{ __('الإنفاق') }}</th><th class="px-4 py-2 text-end font-medium sm:px-5">ROAS</th>
                                </tr></thead>
                                <tbody class="divide-y divide-slate-200 dark:divide-slate-800">
                                    @foreach ($r['rows'] as $row)
                                        <tr data-mk-channel="{{ $row['channel'] }}">
                                            <td class="px-4 py-2 font-medium sm:px-5">{{ $row['label'] }}</td><td class="px-3 py-2 text-end tabular-nums">{{ $row['orders'] }}</td><td class="px-3 py-2 text-end tabular-nums">{{ $money($row['sales']) }}</td>
                                            <td class="px-3 py-2 text-end tabular-nums">{{ $money($row['aov']) }}</td><td class="px-3 py-2 text-end tabular-nums">{{ $row['spend'] ? $money($row['spend']) : '—' }}</td>
                                            <td class="px-4 py-2 text-end font-semibold tabular-nums sm:px-5"><span dir="ltr">{{ $row['roas'] !== null ? number_format($row['roas'], 2).'×' : '—' }}</span></td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @endif
                </section>

                <section class="card !p-0" data-mk-recent>
                    <h2 class="border-b border-slate-200 px-4 py-3 text-base font-bold sm:px-5 dark:border-slate-800">{{ __('مصدر آخر الطلبات ورحلة العميل') }}</h2>
                    @if ($r['recent']->isEmpty())
                        <p class="px-4 py-6 text-center text-sm text-slate-500 sm:px-5">{{ __('لا طلبات في هذه الفترة.') }}</p>
                    @else
                        <ul class="divide-y divide-slate-200 dark:divide-slate-800">
                            @foreach ($r['recent'] as $o)
                                @php $journey = (array) ($o->attribution['journey'] ?? []); $clicks = array_keys((array) ($o->attribution['click'] ?? [])); @endphp
                                <li class="px-4 py-3 sm:px-5">
                                    <div class="flex flex-wrap items-center justify-between gap-2">
                                        <span class="text-sm"><a href="{{ route('online-orders.show', $o) }}" class="font-mono font-semibold underline" dir="ltr">{{ $o->number }}</a> · <span class="font-medium">{{ MarketingReport::label((string) $o->channel) }}</span></span>
                                        <span class="text-xs tabular-nums text-slate-500">{{ $money($o->total) }} · {{ $o->created_at->timezone(config('app.display_timezone'))->translatedFormat('j M، H:i') }}</span>
                                    </div>
                                    @if ($journey)
                                        <ol class="mt-1.5 flex flex-wrap items-center gap-1 text-[11px] text-slate-600 dark:text-slate-300" aria-label="{{ __('رحلة العميل') }}">
                                            @foreach ($journey as $i => $t)
                                                @if ($i)<li aria-hidden="true" class="inline-block text-slate-400 rtl:-scale-x-100">→</li>@endif
                                                <li class="rounded-full bg-slate-100 px-2 py-0.5 dark:bg-slate-800" dir="auto">{{ MarketingReport::touchText($t) }}</li>
                                            @endforeach
                                        </ol>
                                    @endif
                                    @if ($clicks)<p class="mt-1 text-[11px] text-slate-500">{{ __('معرّفات النقر:') }} <span class="font-mono" dir="ltr">{{ implode(', ', $clicks) }}</span></p>@endif
                                </li>
                            @endforeach
                        </ul>
                    @endif
                </section>
            </div>

            <div class="space-y-4">
                <section class="card !p-0" data-mk-campaigns>
                    <h2 class="border-b border-slate-200 px-4 py-3 text-base font-bold sm:px-5 dark:border-slate-800">{{ __('أعلى الحملات') }}</h2>
                    @if ($r['campaigns']->isEmpty())
                        <p class="px-4 py-6 text-center text-sm text-slate-500 sm:px-5">{{ __('لا طلبات بوسم حملة (utm_campaign) في هذه الفترة.') }}</p>
                    @else
                        <ul class="divide-y divide-slate-200 dark:divide-slate-800">
                            @foreach ($r['campaigns'] as $c)
                                <li class="flex items-center justify-between gap-2 px-4 py-2.5 text-sm sm:px-5"><span class="min-w-0"><span class="block truncate font-medium" dir="auto">{{ $c['campaign'] }}</span><span class="text-xs text-slate-500">{{ $c['channel'] }}</span></span>
                                    <span class="shrink-0 text-end text-xs tabular-nums"><span class="block font-semibold">{{ $money($c['sales']) }}</span><span class="text-slate-500">{{ trans_choice('{1} طلب واحد|{2} طلبان|[3,10] :count طلبات|[11,*] :count طلبًا', $c['orders']) }}</span></span></li>
                            @endforeach
                        </ul>
                    @endif
                </section>

                <section class="card !p-0" data-mk-spends>
                    <div class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-200 px-4 py-3 sm:px-5 dark:border-slate-800">
                        <div>
                            <h2 class="text-base font-bold">{{ __('الإنفاق الإعلاني') }}</h2>
                            <p class="mt-1 text-xs text-slate-500">{{ __('سجّل ما أنفقته على كل منصة من لوحتها، ليُحسب العائد لكل قناة.') }}</p>
                        </div>
                        <button type="button" class="btn btn-primary !py-1.5 text-sm" onclick="openForm('dlg-mk-spend', {day: @js(now(config('app.display_timezone'))->toDateString())})" data-mk-spend-new>{{ __('+ إنفاق') }}</button>
                    </div>
                    @if ($spends->isEmpty())
                        <p class="px-4 py-6 text-center text-sm text-slate-500 sm:px-5">{{ __('لا إنفاق مسجّل في هذه الفترة.') }}</p>
                    @else
                        <ul class="divide-y divide-slate-200 dark:divide-slate-800">
                            @foreach ($spends as $s)
                                <li class="flex items-center gap-2 px-4 py-2.5 text-sm sm:px-5">
                                    <span class="min-w-0 flex-1"><span class="block truncate font-medium">{{ __(MarketingReport::PLATFORMS[$s->platform] ?? $s->platform) }}@if ($s->campaign) · <span dir="auto">{{ $s->campaign }}</span>@endif</span><span class="text-xs text-slate-500">{{ \Illuminate\Support\Carbon::parse($s->day)->translatedFormat('j M Y') }}</span></span>
                                    <span class="shrink-0 font-semibold tabular-nums">{{ $money($s->amount) }}</span>
                                    <form method="POST" action="{{ route('online-stores.marketing.spends.destroy', [$store, $s->id]) }}" onsubmit="return confirm(@js(__('حذف هذا الإنفاق؟')))">@csrf @method('DELETE')<button class="grid size-7 place-items-center rounded-full text-slate-400 hover:bg-slate-100 hover:text-slate-900 dark:hover:bg-slate-800 dark:hover:text-white" aria-label="{{ __('حذف') }}">✕</button></form>
                                </li>
                            @endforeach
                        </ul>
                    @endif
                </section>
            </div>
        </div>

        <x-form-dialog id="dlg-mk-spend" :label="__('إنفاق إعلاني')" :action="route('online-stores.marketing.spends.store', $store)">
            <div><label class="label" for="mk-s-platform">{{ __('المنصة') }}</label><select id="mk-s-platform" name="platform" class="input" required>@foreach (MarketingReport::PLATFORMS as $p => $pName)<option value="{{ $p }}">{{ __($pName) }}</option>@endforeach</select></div>
            <div><label class="label" for="mk-s-day">{{ __('اليوم') }}</label><input id="mk-s-day" name="day" type="date" class="input" required max="{{ now(config('app.display_timezone'))->toDateString() }}"></div>
            <div><label class="label" for="mk-s-amount">{{ __('المبلغ') }}</label><input id="mk-s-amount" name="amount" type="number" step="0.01" min="0.01" inputmode="decimal" dir="ltr" class="input" required></div>
            <div><label class="label" for="mk-s-camp">{{ __('الحملة (اختياري)') }}</label><input id="mk-s-camp" name="campaign" class="input" maxlength="120" dir="auto"></div>
        </x-form-dialog>
    @endif

    <script>
        (() => {
            // عملة الكتالوج غير عملة المتجر: يُطلب سعر التحويل
            const cur = document.querySelector('[data-mk-cur]'), rate = document.querySelector('[data-mk-rate]');
            cur?.addEventListener('change', () => { const on = cur.value !== cur.dataset.base; rate.hidden = !on; rate.querySelector('input').disabled = !on; });
            // معاينة الرابط النهائي بوسوم UTM
            const dlg = document.getElementById('dlg-mk-link');
            if (dlg) {
                const root = @json(rtrim(\App\Support\StoreDomain::route('store.show', $store->slug), '/'));
                const show = () => {
                    const f = dlg.querySelector('form'), t = (f.elements.target.value || '/').trim();
                    const path = /^https?:\/\//i.test(t) ? t : root + (t === '/' ? '' : '/' + t.replace(/^\/+/, ''));
                    const q = ['utm_source', 'utm_medium', 'utm_campaign', 'utm_term', 'utm_content'].filter(k => f.elements[k].value.trim()).map(k => k + '=' + encodeURIComponent(f.elements[k].value.trim()));
                    dlg.querySelector('[data-mk-l-preview]').textContent = path + (q.length ? (path.includes('?') ? '&' : '?') + q.join('&') : '');
                };
                dlg.addEventListener('input', show); dlg.addEventListener('toggle', show); new MutationObserver(show).observe(dlg, {attributes: true, attributeFilter: ['open']});
            }
        })();
    </script>
</x-layouts.app>
