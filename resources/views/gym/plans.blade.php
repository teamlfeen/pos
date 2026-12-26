{{-- باقات النادي الرياضي وإعداداته (TAS-3615): مجمّعة بالفئة، ولكل باقة بطاقة بسعرها ومدتها ورصيدها ومزاياها وفروعها ومشتركيها (TAS-3619) --}}
@php
    $cur = \App\Support\Currency::symbol($est->currency);
    $money = fn ($v) => rtrim(rtrim(number_format((float) $v, 2), '0'), '.');
    $blank = ['period' => 1, 'period_unit' => 'month', 'gender' => 'any', 'price' => 0, 'freeze_days' => 0, 'freeze_times' => 0, 'pt_sessions' => 0, 'sort' => 0, 'is_active' => 1, 'online' => 1,
        'facilities' => array_keys($catalog['facilities']), 'tiers' => array_keys(\App\Models\Branch::CLUB_TIERS)];
    // تفاصيل الباقة في النافذة (TAS-3621): كل المرافق مختارة حين لا قيد، والخدمات المجانية حقل لكل خدمة
    $details = fn ($p) => ['min_age' => $p->min_age, 'max_age' => $p->max_age, 'facilities' => $p->facilities ?: array_keys($catalog['facilities']), 'tiers' => $p->tiers ?: array_keys(\App\Models\Branch::CLUB_TIERS)]
        + collect($catalog['perks'])->mapWithKeys(fn ($v, $k) => ["perks[$k]" => (int) ($p->perks[$k] ?? 0) ?: ''])->all();
@endphp
<x-layouts.app :title="__('الباقات والإعدادات')">
    <x-slot:actions>
        <button type="button" class="btn btn-primary" onclick='openForm("dlg-plan", @json($blank))'>+ {{ __('باقة') }}</button>
    </x-slot:actions>
    @include('gym._nav')

    <div class="grid gap-4 lg:grid-cols-[1fr_22rem]">
        <div class="space-y-6">
            {{-- ملخص النادي (TAS-3619): الباقات المتاحة والمشتركون النشطون والفئات --}}
            @if ($plans->isNotEmpty())
                <div class="grid grid-cols-3 gap-3">
                    <x-stat :label="__('الباقات المتاحة')" :value="number_format($plans->where('is_active', true)->count())" />
                    <x-stat :label="__('العضويات النشطة')" :value="number_format($plans->sum('active_count'))" :href="route('gym.index', ['state' => 'active'])" />
                    <x-stat :label="__('الفئات')" :value="number_format($plans->pluck('category')->filter()->unique()->count())" />
                </div>
            @endif
            @forelse ($plans->groupBy(fn ($p) => $p->category ?? '') as $category => $group)
                @php $meta = (array) ($look['categories'][$category] ?? []); $catImg = ! empty($meta['image']) && $portalStore ? \App\Support\StoreDomain::route('store.page-image', [$portalStore->slug, basename($meta['image'])]) : null; @endphp
                <section data-plan-cat>
                    {{-- رأس الفئة: صورتها وشارتها وعبارتها كما تظهر في البوابة --}}
                    <div class="mb-3 flex flex-wrap items-center gap-3">
                        @if ($category !== '')
                            <span class="grid size-12 shrink-0 place-items-center overflow-hidden rounded-2xl bg-slate-100 text-slate-400 dark:bg-slate-800">
                                @if ($catImg)<img src="{{ $catImg }}" alt="" class="h-full w-full object-cover">@else<svg class="size-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.6" aria-hidden="true"><rect x="3" y="5" width="18" height="14" rx="2"/><circle cx="9" cy="10" r="1.6"/><path d="m21 16-5-5-9 8"/></svg>@endif
                            </span>
                        @endif
                        <div class="min-w-0 flex-1">
                            <h2 class="flex flex-wrap items-center gap-2 text-lg font-extrabold">{{ $category !== '' ? $group->first()->displayCategory() : __('بلا فئة') }}
                                @if (! empty($meta['audience']) && isset(\App\Services\GymMemberships::AUDIENCES[$meta['audience']]))<span class="badge">{{ __(\App\Services\GymMemberships::AUDIENCES[$meta['audience']]) }}</span>@endif
                            </h2>
                            <p class="text-sm text-slate-500">{{ \App\Services\GymMemberships::localized($meta, 'tagline') ?? __('شراء باقة من الفئة نفسها يمدّد عضوية المشترك فيها') }}</p>
                        </div>
                        @if ($category !== '' && $portalStore)
                            <button type="button" class="btn btn-ghost !py-1.5" data-cat-edit onclick='openForm("dlg-cat", {{ json_encode(["category" => $category, "tagline" => $meta["tagline"] ?? "", "tagline_en" => $meta["tagline_en"] ?? "", "audience" => $meta["audience"] ?? ""]) }})'>{{ __('الصورة والعبارة') }}</button>
                        @endif
                        <button type="button" class="btn btn-ghost !py-1.5" onclick='openForm("dlg-plan", {{ json_encode($blank + ["category" => $category, "category_en" => $group->first()->category_en, "gender" => $group->first()->gender]) }})'>+ {{ __('باقة في الفئة') }}</button>
                    </div>
                    <div @class(['grid gap-3 sm:grid-cols-2', '2xl:grid-cols-3' => $group->count() % 3 !== 1])>
                        @foreach ($group as $p)
                            @php $hot = $p->badge === 'popular'; @endphp
                            <article data-plan-card @class(['card flex flex-col !p-5', 'ring-2 ring-slate-900 dark:ring-white' => $hot, 'opacity-60' => ! $p->is_active])>
                                <div class="flex items-start gap-2">
                                    <h3 class="min-w-0 flex-1 text-base font-bold">{{ $p->displayName() }}</h3>
                                    @if ($p->badge)<span @class(['badge shrink-0', '!bg-slate-900 !text-white dark:!bg-white dark:!text-slate-900' => $hot])>{{ __(\App\Models\GymPlan::BADGES[$p->badge]) }}</span>@endif
                                    @unless ($p->is_active)<span class="badge badge-bad shrink-0">{{ __('موقوفة') }}</span>@endunless
                                </div>
                                <div class="mt-3 flex items-baseline gap-1.5">
                                    <span class="text-3xl font-extrabold tabular-nums tracking-tight">{{ $money($p->price) }}</span>
                                    <span class="text-sm font-semibold">{{ $cur }}</span>
                                    <span class="text-sm text-slate-500">/ {{ $p->periodLabel() }}</span>
                                </div>
                                <p class="h-5 text-xs text-slate-500">@if ($pm = $p->monthlyPrice()){{ __('يعادل :p شهريًا', ['p' => $money(round($pm))]) }} {{ $cur }}@endif</p>
                                <ul class="mt-4 space-y-1.5 border-t border-slate-100 pt-4 text-sm dark:border-slate-800">
                                    <li class="flex gap-2"><span class="text-slate-400">•</span>{{ $p->visitsLabel() }}</li>
                                    @if ($p->freeze_days)<li class="flex gap-2"><span class="text-slate-400">•</span>{{ __('تجميد :d على :t', ['d' => \App\Models\GymPlan::countLabel($p->freeze_days, 'day'), 't' => mb_strtolower(\App\Models\GymPlan::countLabel($p->freeze_times, 'times'))]) }}</li>@endif
                                    @if ($p->pt_sessions)<li class="flex gap-2"><span class="text-slate-400">•</span>{{ \App\Models\GymPlan::countLabel($p->pt_sessions, 'pt') }}</li>@endif
                                    @foreach (array_slice($p->displayFeatures(), 0, 3) as $f)<li class="flex gap-2"><span class="text-slate-400">•</span>{{ $f }}</li>@endforeach
                                    @if ($age = $p->ageLabel())<li class="flex gap-2"><span class="text-slate-400">•</span>{{ __('العمر :range', ['range' => $age]) }}</li>@endif
                                    @if ($tier = $p->tierLabel())<li class="flex gap-2" data-plan-tiers><span class="text-slate-400">•</span>{{ $tier }}</li>@endif
                                    @if ($fac = $p->facilityNames($catalog['facilities']))<li class="flex gap-2" data-plan-facilities><span class="text-slate-400">•</span>{{ implode(__('، '), $fac) }}</li>@endif
                                    @foreach ($p->perkLines($catalog['perks']) as $f)<li class="flex gap-2" data-plan-free><span class="text-slate-400">•</span>{{ __('مجانًا: :item', ['item' => $f]) }}</li>@endforeach
                                    @if (count($p->displayFeatures()) > 3)<li class="text-xs text-slate-500">{{ __('مزايا أخرى: :n', ['n' => count($p->displayFeatures()) - 3]) }}</li>@endif
                                    <li class="flex gap-2 text-slate-500"><span class="text-slate-400">•</span>{{ $p->branch_ids ? $branches->whereIn('id', $p->branch_ids)->pluck('name')->join(__('، ')) : __('كل الفروع') }}</li>
                                </ul>
                                <div class="mt-auto flex items-center gap-2 border-t border-slate-100 pt-3 dark:border-slate-800">
                                    <a href="{{ route('gym.index', ['state' => 'active', 'plan' => $p->public_id]) }}" class="min-w-0 flex-1 truncate text-sm hover:underline"><b class="tabular-nums">{{ number_format($p->active_count) }}</b> <span class="text-slate-500">{{ __('مشترك نشط') }}</span></a>
                                    @unless ($p->online)<span class="text-xs text-slate-500">{{ __('لا تُباع في البوابة') }}</span>@endunless
                                    <button type="button" class="btn btn-ghost !py-1.5" onclick='openForm("dlg-plan", {{ json_encode($p->only(["name", "name_en", "category", "category_en", "gender", "period", "period_unit", "price", "visits", "freeze_days", "freeze_times", "pt_sessions", "description", "description_en", "sort"]) + ["features" => implode("\n", $p->features ?? []), "features_en" => implode("\n", $p->features_en ?? []), "badge" => $p->badge ?? "","branch_ids" => $p->branch_ids ?? [], "is_active" => $p->is_active ? 1 : 0, "online" => $p->online ? 1 : 0] + $details($p)) }}, {{ json_encode(route("gym.plans.update", $p)) }})'>{{ __('تعديل') }}</button>
                                    <form method="POST" action="{{ route('gym.plans.destroy', $p) }}" onsubmit="return confirm(@js(__('حذف الباقة؟')))">@csrf @method('DELETE')<button class="icon-btn !size-9 !text-rose-600" aria-label="{{ __('حذف') }}" title="{{ __('حذف') }}"><svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M4 7h16M10 11v6M14 11v6M5 7l1 13h12l1-13M9 7V4h6v3"/></svg></button></form>
                                </div>
                            </article>
                        @endforeach
                    </div>
                </section>
            @empty
                <div class="card text-center">
                    <div class="font-bold">{{ __('ابدأ بباقات النادي') }}</div>
                    <p class="mx-auto mt-1 max-w-lg text-sm text-slate-500">{{ __('مثل «رجال — شهري» و«رجال — سنوي» و«نساء — ربع سنوي». لكل باقة صنف يُباع من نقطة البيع وبوابة المشتركين، فتُنشأ العضوية أو تُمدَّد تلقائيًا.') }}</p>
                </div>
            @endforelse
        </div>

        <div class="h-fit space-y-4">
        {{-- رابط بوابة المشتركين (TAS-3617): fit.lfeen.com/{slug} --}}
        @if ($portal = \App\Services\GymMemberships::portalUrl($est))
            <div class="card">
                <div class="font-bold">{{ __('بوابة المشتركين') }}</div>
                <p class="mt-1 text-sm text-slate-500">{{ __('يدخلها المشترك برقم جواله ليرى عضويته ورمز الدخول، ويجدد ويجمّد ويحجز.') }}</p>
                <div class="mt-3 flex items-center gap-2">
                    <code class="min-w-0 flex-1 truncate rounded-lg bg-slate-100 px-3 py-2 text-xs dark:bg-slate-800" dir="ltr">{{ $portal }}</code>
                    <button type="button" class="btn btn-ghost shrink-0 !py-1.5" onclick="navigator.clipboard.writeText(this.previousElementSibling.textContent.trim()).then(() => toast(@js(__('نُسخ الرابط')), 'success'))">{{ __('نسخ') }}</button>
                    <a href="{{ $portal }}" target="_blank" rel="noopener" class="btn btn-ghost shrink-0 !py-1.5">{{ __('فتح') }}</a>
                </div>
                <a href="{{ route('gym.portal.design') }}" class="btn btn-primary mt-3 w-full" data-look-edit>{{ __('تصميم البوابة') }}</a>
                <p class="mt-1.5 text-xs text-slate-500">{{ __('الألوان والخط والغلاف والعبارة، ونقاط التميز والفئات وصور المرافق وترتيب الأقسام، بمعاينة مباشرة.') }}</p>
            </div>
        @endif
        <form method="POST" action="{{ route('gym.settings') }}" class="card space-y-3">@csrf @method('PUT')
            <div class="font-bold">{{ __('إعدادات النادي') }}</div>
            <label class="fd-check"><input type="hidden" name="static_number" value="0"><input type="checkbox" name="static_number" value="1" @checked($settings['static_number'])><span><span class="block font-medium">{{ __('قبول رقم العضوية الثابت') }}</span><span class="text-xs text-slate-500">{{ __('من بطاقة Apple Wallet وGoogle Wallet. أطفئه ليُقبل الرمز المتجدد من البوابة وحده، فلا تصلح لقطة الشاشة ولا مشاركة البطاقة.') }}</span></span></label>
            <label class="fd-check"><input type="hidden" name="member_freeze" value="0"><input type="checkbox" name="member_freeze" value="1" @checked($settings['member_freeze'])><span><span class="block font-medium">{{ __('المشترك يجمّد عضويته من البوابة') }}</span><span class="text-xs text-slate-500">{{ __('في حدود رصيد التجميد في باقته.') }}</span></span></label>
            <label class="fd-check"><input type="hidden" name="online" value="0"><input type="checkbox" name="online" value="1" @checked($settings['online'])><span><span class="block font-medium">{{ __('الاشتراك والتمديد من البوابة') }}</span><span class="text-xs text-slate-500">{{ __('الدفع الإلكتروني، والعضوية تُنشأ أو تُمدَّد فور الدفع.') }}</span></span></label>
            <button class="btn btn-primary w-full">{{ __('حفظ') }}</button>
        </form>
        {{-- خصومات جهات العمل (TAS-3620): مجموعة عملاء بقائمة أسعار تخصم من كل الباقات --}}
        <div class="card space-y-3" id="corporate">
            <div><div class="font-bold">{{ __('خصومات جهات العمل') }}</div><p class="text-xs text-slate-500">{{ __('اختر جهة العمل في ملف العضو، فيُطبّق خصمها على اشتراكاته عند البيع.') }}</p></div>
            @forelse ($corporates as $g)
                <div class="flex items-center justify-between gap-2 rounded-xl border border-slate-200 px-3 py-2 text-sm dark:border-slate-800" data-corporate>
                    <div class="min-w-0"><div class="truncate font-medium">{{ $g->name }}</div><div class="text-xs text-slate-500">{{ __('الأعضاء: :n', ['n' => number_format($g->parties_count)]) }}</div></div>
                    <div class="flex shrink-0 items-center gap-2">
                        <span class="badge">{{ $g->priceList && $g->priceList->adjust_pct < 0 ? __('خصم :pct%', ['pct' => rtrim(rtrim(number_format(abs($g->priceList->adjust_pct), 2), '0'), '.')]) : __('بلا خصم') }}</span>
                        <form method="POST" action="{{ route('gym.corporate.remove', $g) }}" onsubmit="return confirm(@js(__('حذف الجهة «:name» وإزالة خصمها من أعضائها؟', ['name' => $g->name])))">@csrf @method('DELETE')<button class="text-slate-400 hover:text-red-600" title="{{ __('حذف') }}" aria-label="{{ __('حذف') }}"><svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M4 7h16M10 11v6M14 11v6M6 7l1 13h10l1-13M9 7V4h6v3"/></svg></button></form>
                    </div>
                </div>
            @empty
                <p class="rounded-xl bg-slate-50 px-3 py-2 text-sm text-slate-500 dark:bg-slate-800/60">{{ __('لا جهات بعد. أضف جهة عمل لها اتفاق مع النادي.') }}</p>
            @endforelse
            <form method="POST" action="{{ route('gym.corporate') }}" class="grid grid-cols-[1fr_6rem] gap-2">@csrf
                <input name="name" class="input" required maxlength="100" placeholder="{{ __('اسم الجهة') }}" aria-label="{{ __('اسم الجهة') }}">
                <input name="pct" type="number" step="0.5" min="0" max="90" class="input" dir="ltr" required placeholder="%" aria-label="{{ __('نسبة الخصم') }}">
                <button class="btn btn-ghost col-span-2">+ {{ __('جهة أو تعديل خصمها') }}</button>
            </form>
        </div>
        {{-- مرافق النادي وخدماته المجانية (TAS-3621): الباقة تختار منها، والصف الفارغ يُحذف --}}
        <form method="POST" action="{{ route('gym.catalog') }}" class="card space-y-4" id="catalog">@csrf @method('PUT')
            <div><div class="font-bold">{{ __('المرافق والخدمات المجانية') }}</div><p class="text-xs text-slate-500">{{ __('تختار كل باقة مرافقها وعدد خدماتها المجانية من هذه القائمة. امسح الاسم لحذف الصف.') }}</p></div>
            @foreach (['facilities' => __('المرافق'), 'perks' => __('الخدمات المجانية')] as $kind => $title)
                <fieldset class="space-y-2" data-catalog="{{ $kind }}">
                    <legend class="mb-1 text-sm font-semibold">{{ $title }}</legend>
                    @foreach (array_merge(array_map(null, array_keys($catalog[$kind]), array_values($catalog[$kind])), [[null, []], [null, []]]) as $i => [$k, $row])
                        <div class="grid grid-cols-2 gap-2">
                            <input type="hidden" name="{{ $kind }}[{{ $i }}][key]" value="{{ $k }}">
                            <input name="{{ $kind }}[{{ $i }}][name]" value="{{ $row['name'] ?? '' }}" class="input !py-1.5 text-sm" maxlength="60" placeholder="{{ $k ? '' : '+ '.__('جديد') }}" aria-label="{{ __('الاسم') }}">
                            <input name="{{ $kind }}[{{ $i }}][name_en]" value="{{ $row['name_en'] ?? '' }}" class="input !py-1.5 text-sm" dir="ltr" maxlength="60" placeholder="English" aria-label="{{ __('الاسم بالإنجليزية') }}">
                        </div>
                    @endforeach
                </fieldset>
            @endforeach
            <button class="btn btn-primary w-full">{{ __('حفظ') }}</button>
        </form>
        {{-- إقرار التنازل وإخلاء المسؤولية (TAS-3620) --}}
        <form method="POST" action="{{ route('gym.waiver') }}" class="card space-y-3" id="waiver">@csrf @method('PUT')
            <div><div class="font-bold">{{ __('إقرار التنازل وإخلاء المسؤولية') }}</div><p class="text-xs text-slate-500">{{ __('يوافق عليه العضو عند الاشتراك من البوابة، أو يُسجَّل عند الاستقبال. يُحفظ مع وقت الموافقة ونسخة النص. اتركه فارغًا إن لم تطلبه.') }}</p></div>
            <div><label class="label" for="wv-ar">{{ __('النص بالعربية') }}</label><textarea id="wv-ar" name="body" rows="5" class="input" maxlength="6000" placeholder="{{ __('أقرّ بأنني لائق صحيًا لممارسة الرياضة، وأتحمل مسؤولية استخدامي للأجهزة…') }}">{{ $waiver['body'] }}</textarea></div>
            <div><label class="label" for="wv-en">{{ __('النص بالإنجليزية') }}</label><textarea id="wv-en" name="body_en" rows="4" class="input" dir="ltr" maxlength="6000">{{ $waiver['body_en'] }}</textarea></div>
            <p class="text-xs text-slate-500">{{ __('تعديل النص يطلب موافقة جديدة من كل عضو.') }}</p>
            <button class="btn btn-primary w-full">{{ __('حفظ') }}</button>
        </form>
        </div>
    </div>

    <x-form-dialog id="dlg-plan" :label="__('باقة')" :action="route('gym.plans.store')" wide>
        <div class="fd-sec">{{ __('الباقة') }}</div>
        <div><label class="label" for="gp-name">{{ __('الاسم') }}</label><input id="gp-name" name="name" class="input" required maxlength="120" placeholder="{{ __('شهري') }}"></div>
        <div><label class="label" for="gp-en">{{ __('الاسم بالإنجليزية') }}</label><input id="gp-en" name="name_en" class="input" dir="ltr" maxlength="120" placeholder="Monthly"></div>
        <div><label class="label" for="gp-cat">{{ __('الفئة') }}</label><input id="gp-cat" name="category" class="input" maxlength="60" list="gp-cats" placeholder="{{ __('رجال، نساء، طلاب، ذوو الإعاقة…') }}">
            <datalist id="gp-cats">@foreach (collect($categories)->merge([__('رجال'), __('نساء'), __('طلاب'), __('ذوو الإعاقة'), __('زيارات')])->unique() as $c)<option value="{{ $c }}">@endforeach</datalist></div>
        <div><label class="label" for="gp-caten">{{ __('الفئة بالإنجليزية') }}</label><input id="gp-caten" name="category_en" class="input" dir="ltr" maxlength="60"></div>
        <div><label class="label" for="gp-gender">{{ __('لمن الباقة') }}</label><select id="gp-gender" name="gender" class="input" required>@foreach (\App\Models\GymPlan::GENDERS as $k => $l)<option value="{{ $k }}">{{ __($l) }}</option>@endforeach</select></div>
        <div><label class="label" for="gp-price">{{ __('السعر') }} ({{ $cur }})</label><input id="gp-price" name="price" type="number" step="0.01" min="0" class="input tabular-nums" required></div>
        <div><label class="label" for="gp-period">{{ __('المدة') }}</label>
            <div class="flex gap-2"><input id="gp-period" name="period" type="number" min="1" max="730" class="input w-24 tabular-nums" required>
                <select name="period_unit" class="input" required aria-label="{{ __('وحدة المدة') }}">@foreach (\App\Models\GymPlan::UNITS as $k => $l)<option value="{{ $k }}">{{ __($l) }}</option>@endforeach</select></div></div>
        <div><label class="label" for="gp-sort">{{ __('الترتيب') }}</label><input id="gp-sort" name="sort" type="number" min="0" class="input tabular-nums"></div>

        <div class="fd-sec">{{ __('الرصيد') }}</div>
        <div><label class="label" for="gp-visits">{{ __('حد الزيارات') }}</label><input id="gp-visits" name="visits" type="number" min="1" class="input tabular-nums" placeholder="{{ __('بلا حد') }}"><p class="mt-1 text-xs text-slate-500">{{ __('تُحسب زيارة واحدة في اليوم مهما تكرر الدخول.') }}</p></div>
        <div><label class="label" for="gp-pt">{{ __('جلسات مع مدرب') }}</label><input id="gp-pt" name="pt_sessions" type="number" min="0" class="input tabular-nums"></div>
        <div><label class="label" for="gp-fd">{{ __('أيام التجميد') }}</label><input id="gp-fd" name="freeze_days" type="number" min="0" max="365" class="input tabular-nums"></div>
        <div><label class="label" for="gp-ft">{{ __('مرات التجميد') }}</label><input id="gp-ft" name="freeze_times" type="number" min="0" max="20" class="input tabular-nums"></div>

        <div class="fd-sec">{{ __('العمر والمرافق') }}</div>
        <div><label class="label" for="gp-amin">{{ __('أقل عمر') }}</label><input id="gp-amin" name="min_age" type="number" min="1" max="120" class="input tabular-nums" placeholder="{{ __('بلا حد') }}"></div>
        <div><label class="label" for="gp-amax">{{ __('أكبر عمر') }}</label><input id="gp-amax" name="max_age" type="number" min="1" max="120" class="input tabular-nums" placeholder="{{ __('بلا حد') }}">
            <p class="mt-1 text-xs text-slate-500">{{ __('يُتحقق منه عند البيع من نقطة البيع والبوابة بحسب تاريخ ميلاد العضو.') }}</p></div>
        <div class="sm:col-span-2"><span class="label">{{ __('المرافق المشمولة') }}</span>
            <div class="flex flex-wrap gap-x-4 gap-y-1.5">@foreach ($catalog['facilities'] as $k => $f)<label class="flex items-center gap-2 text-sm"><input type="checkbox" name="facilities[]" value="{{ $k }}"> {{ \App\Services\GymMemberships::localized($f, 'name') }}</label>@endforeach</div>
            <p class="mt-1 text-xs text-slate-500">{{ __('يتحقق الاستقبال من المرفق عند الدخول. كل المرافق مختارة = بلا قيد.') }} <a href="#catalog" class="underline">{{ __('مرافق النادي') }}</a></p></div>

        <div class="sm:col-span-2"><span class="label">{{ __('فئات الصالات') }}</span>
            <div class="flex flex-wrap gap-x-4 gap-y-1.5">@foreach (\App\Models\Branch::CLUB_TIERS as $k => $l)<label class="flex items-center gap-2 text-sm"><input type="checkbox" name="tiers[]" value="{{ $k }}"> {{ __($l) }}</label>@endforeach</div>
            <p class="mt-1 text-xs text-slate-500">{{ __('الباقة تدخل فروع هذه الفئات فقط، وفئة كل فرع من صفحة الفروع. كل الفئات مختارة = بلا قيد.') }}</p></div>

        <div class="fd-sec">{{ __('الخدمات المجانية') }}</div>
        @foreach ($catalog['perks'] as $k => $f)
            <div><label class="label" for="gp-perk-{{ $k }}">{{ \App\Services\GymMemberships::localized($f, 'name') }}</label><input id="gp-perk-{{ $k }}" name="perks[{{ $k }}]" type="number" min="0" max="100" class="input tabular-nums" placeholder="0"></div>
        @endforeach
        <p class="text-xs text-slate-500 sm:col-span-2">{{ __('عدد كل خدمة مع الاشتراك. تُضاف رصيدًا للعضو، ويُسجَّل استهلاكها من ملفه.') }}</p>

        <div class="fd-sec">{{ __('الفروع والبيع') }}</div>
        <div class="sm:col-span-2"><span class="label">{{ __('الفروع المسموحة') }}</span>
            <div class="flex flex-wrap gap-x-4 gap-y-1.5">@foreach ($branches as $b)<label class="flex items-center gap-2 text-sm"><input type="checkbox" name="branch_ids[]" value="{{ $b->id }}"> {{ $b->label() }}</label>@endforeach</div>
            <p class="mt-1 text-xs text-slate-500">{{ __('بلا اختيار = كل الفروع.') }}</p></div>
        <div><label class="label" for="gp-desc">{{ __('الوصف') }}</label><textarea id="gp-desc" name="description" rows="2" class="input" maxlength="500"></textarea></div>
        <div><label class="label" for="gp-descen">{{ __('الوصف بالإنجليزية') }}</label><textarea id="gp-descen" name="description_en" rows="2" class="input" dir="ltr" maxlength="500"></textarea></div>

        <div class="fd-sec">{{ __('البطاقة في البوابة') }}</div>
        <div><label class="label" for="gp-feat">{{ __('المزايا') }}</label><textarea id="gp-feat" name="features" rows="4" class="input" maxlength="1200" placeholder="{{ __('ميزة في كل سطر، مثل: حصة تقييم InBody مجانية') }}"></textarea>
            <p class="mt-1 text-xs text-slate-500">{{ __('تظهر بعلامة ✓ تحت المدة والزيارات والتجميد وجلسات المدرب، وحتى 8 مزايا.') }}</p></div>
        <div><label class="label" for="gp-featen">{{ __('المزايا بالإنجليزية') }}</label><textarea id="gp-featen" name="features_en" rows="4" class="input" dir="ltr" maxlength="1200" placeholder="Free InBody assessment"></textarea></div>
        <div><label class="label" for="gp-badge">{{ __('الشارة') }}</label><select id="gp-badge" name="badge" class="input"><option value="">{{ __('بلا شارة') }}</option>@foreach (\App\Models\GymPlan::BADGES as $k => $l)<option value="{{ $k }}">{{ __($l) }}</option>@endforeach</select>
            <p class="mt-1 text-xs text-slate-500">{{ __('«الأكثر طلبًا» تُبرز البطاقة في فئتها. ونسبة التوفير تُحسب تلقائيًا من المقابل الشهري.') }}</p></div>
        <div></div>
        <label class="flex items-center gap-2 text-sm"><input type="hidden" name="is_active" value="0"><input type="checkbox" name="is_active" value="1"> {{ __('متاحة للبيع') }}</label>
        <label class="flex items-center gap-2 text-sm"><input type="hidden" name="online" value="0"><input type="checkbox" name="online" value="1"> {{ __('تُباع في بوابة المشتركين') }}</label>
    </x-form-dialog>

    <x-form-dialog id="dlg-cat" :label="__('الفئة في البوابة')" :action="route('gym.portal.category')" multipart :hint="__('صورة عمودية أو مربعة تعبّر عن الفئة (900×1100 مثلًا).')">
        <input type="hidden" name="category">
        <div><label class="label" for="gc-img">{{ __('صورة الفئة') }}</label><input id="gc-img" name="image" type="file" accept="image/jpeg,image/png,image/webp" class="input">
            <label class="mt-1.5 flex items-center gap-2 text-sm"><input type="checkbox" name="remove_image" value="1"> {{ __('حذف الصورة الحالية') }}</label></div>
        <div><label class="label" for="gc-t">{{ __('العبارة') }}</label><input id="gc-t" name="tagline" class="input" maxlength="120" placeholder="{{ __('صالة كاملة وحصص جماعية') }}"></div>
        <div><label class="label" for="gc-ten">{{ __('العبارة بالإنجليزية') }}</label><input id="gc-ten" name="tagline_en" class="input" dir="ltr" maxlength="120"></div>
        <div><label class="label" for="gc-aud">{{ __('شارة الفئة') }}</label><select id="gc-aud" name="audience" class="input"><option value="">{{ __('بلا شارة') }}</option>@foreach (\App\Services\GymMemberships::AUDIENCES as $k => $v)<option value="{{ $k }}">{{ __($v) }}</option>@endforeach</select></div>
    </x-form-dialog>
</x-layouts.app>
