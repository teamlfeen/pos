{{-- واجهة باقات النادي (TAS-3619): الفئات بطاقات بصورها وعباراتها وجمهورها و«تبدأ من»، ثم تبويب لكل فئة فيه بطاقات أسعار بالمقابل الشهري
     ونسبة التوفير والشارة والمزايا، ثم المدربون. الضغط على بطاقة الفئة يفتح تبويبها. $part يعرض جزءًا واحدًا (صفحة الزائر بترتيب التاجر)،
     والألوان والزوايا من «تصميم البوابة» (gp-*) --}}
@php
    $part ??= null;
    $want = fn ($k) => $part === null || $part === $k;
    $renew = $memberships->where('status', 'active')->isNotEmpty();
    $img = fn (?string $path) => $path ? $r('page-image', [basename($path)]) : null;
    $tabs = count($showcase) > 1;
    $catalog = \App\Services\GymMemberships::catalog($store->establishment); // مرافق النادي وخدماته المجانية (TAS-3621)
    $check = '<svg class="mt-0.5 h-4 w-4 shrink-0" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" d="M16.7 5.3a1 1 0 0 1 0 1.4l-8 8a1 1 0 0 1-1.4 0l-4-4a1 1 0 1 1 1.4-1.4l3.3 3.3 7.3-7.3a1 1 0 0 1 1.4 0Z" clip-rule="evenodd"/></svg>';
@endphp

@if ($showcase)
    {{-- الفئات --}}
    @if ($tabs && $want('categories'))
        <section data-gym-cats>
            <div class="flex items-end justify-between gap-3">
                <div>
                    <h2 class="store-h text-2xl font-black sm:text-3xl">{{ __('اختر فئتك') }}</h2>
                    <p class="mt-1 text-sm text-slate-500">{{ __('لكل فئة باقاتها ومزاياها.') }}</p>
                </div>
            </div>
            {{-- الأعمدة بعدد الفئات فتملأ عرض الصفحة بلا خانة فارغة، والبطاقات أعرض حين تقل (طلب حسن 19/12) --}}
            @php $catN = min(4, count($showcase)); @endphp
            <div @class(['-mx-4 mt-4 flex snap-x snap-mandatory gap-3 overflow-x-auto px-4 pb-2 [scrollbar-width:none] sm:mx-0 sm:grid sm:grid-cols-2 sm:overflow-visible sm:px-0', 'lg:grid-cols-3' => $catN === 3, 'lg:grid-cols-4' => $catN >= 4])>
                @foreach ($showcase as $i => $c)
                    <a href="#plans" data-cat-card="{{ $i }}" @class(['gp-card group relative block aspect-[4/5] w-[62%] shrink-0 snap-start overflow-hidden rounded-3xl bg-slate-900 text-white shadow-sm sm:w-auto', 'lg:aspect-[4/3]' => $catN <= 3])>
                        @if ($src = $img($c['image']))
                            <img src="{{ $src }}" alt="{{ $c['name'] }}" loading="lazy" class="absolute inset-0 h-full w-full object-cover transition duration-500 group-hover:scale-105">
                        @else
                            <span class="absolute inset-0 grid place-items-center text-[7rem] font-black leading-none text-white/10" aria-hidden="true">{{ mb_substr($c['name'], 0, 1) }}</span>
                        @endif
                        <span class="absolute inset-0 bg-gradient-to-t from-black/90 via-black/30 to-transparent"></span>
                        @if ($c['audience'])<span class="gp-bg absolute start-3 top-3 rounded-full px-3 py-1 text-xs font-bold" data-cat-audience>{{ __(\App\Services\GymMemberships::AUDIENCES[$c['audience']]) }}</span>@endif
                        <span class="absolute inset-x-0 bottom-0 p-4">
                            <span class="block text-xl font-extrabold">{{ $c['name'] }}</span>
                            @if ($c['tagline'])<span class="mt-1 line-clamp-2 block text-sm text-white/80">{{ $c['tagline'] }}</span>@endif
                            <span class="mt-3 inline-flex items-center gap-1 rounded-full bg-white px-3 py-1 text-xs font-bold text-slate-900">{{ __('تبدأ من') }} <span class="tabular-nums">{{ $money($c['from']) }}</span> <x-sar /></span>
                        </span>
                    </a>
                @endforeach
            </div>
        </section>
    @endif

    {{-- الباقات --}}
    @if ($want('plans'))
    <section id="plans" class="scroll-mt-20" data-gym-plans>
        <h2 class="store-h text-2xl font-black sm:text-3xl">{{ $renew ? __('التجديد والتمديد') : __('الباقات') }}</h2>
        <p class="mt-1 text-sm text-slate-500">{{ $mine->isNotEmpty() ? __('الباقة من فئة عضويتك تُضاف مدتها بعد نهاية عضويتك الحالية، فلا تخسر أي يوم.') : __('اختر باقتك واشترك من هنا، وتصلك عضويتك ورمز الدخول فور الدفع.') }}</p>

        @if ($tabs)
            <div class="-mx-4 mt-4 overflow-x-auto px-4 [scrollbar-width:none] sm:mx-0 sm:px-0">
                <div class="inline-flex gap-1 rounded-full bg-slate-100 p-1 dark:bg-slate-800" role="tablist">
                    @foreach ($showcase as $i => $c)
                        <button type="button" role="tab" data-cat-tab="{{ $i }}" aria-selected="{{ $i === 0 ? 'true' : 'false' }}"
                            class="gp-btn whitespace-nowrap rounded-full px-4 py-2 text-sm font-semibold text-slate-600 transition aria-selected:bg-[var(--gp-a)] aria-selected:text-[var(--gp-on)] dark:text-slate-300">{{ $c['name'] }}</button>
                    @endforeach
                </div>
            </div>
        @endif

        @foreach ($showcase as $i => $c)
            <div data-cat-panel="{{ $i }}" @if ($tabs && $i > 0) hidden @endif role="{{ $tabs ? 'tabpanel' : 'group' }}" aria-label="{{ $c['name'] }}"
                @class(['mt-6 grid items-stretch gap-4 sm:grid-cols-2', 'lg:grid-cols-3' => count($c['plans']) % 3 !== 1 || count($c['plans']) === 1])>
                @foreach ($c['plans'] as ['plan' => $p, 'save' => $save])
                    @php
                        $hot = $p->badge === 'popular';
                        // المدة ظاهرة بجانب السعر، فتبدأ المزايا بالزيارات
                        $perks = array_filter([
                            $p->visitsLabel(),
                            $p->freeze_days ? __('تجميد حتى :d', ['d' => \App\Models\GymPlan::countLabel($p->freeze_days, 'day')]) : null,
                            $p->pt_sessions ? \App\Models\GymPlan::countLabel($p->pt_sessions, 'pt') : null,
                            ...$p->displayFeatures(),
                        ]);
                        $href = $store->gym_portal ? $r('membership.join', [$p->public_id]) : $r('product', [$p->product->public_id]);
                    @endphp
                    <article data-plan @class(['gp-card relative flex flex-col rounded-3xl border bg-white p-6 dark:bg-slate-900',
                        'gp-border gp-ring shadow-xl' => $hot,
                        'border-slate-200 dark:border-slate-700' => ! $hot])>
                        @if ($p->badge)
                            <span @class(['absolute -top-3 start-6 rounded-full px-3 py-1 text-xs font-bold',
                                'gp-bg' => $hot,
                                'gp-border gp-text border bg-white dark:bg-slate-900' => ! $hot]) data-plan-badge>{{ __(\App\Models\GymPlan::BADGES[$p->badge]) }}</span>
                        @endif
                        <div class="flex items-start justify-between gap-3">
                            <h3 class="text-lg font-bold">{{ $p->displayName() }}</h3>
                            @if ($save)<span class="gp-soft shrink-0 rounded-full px-2.5 py-1 text-xs font-bold" data-plan-save>{{ __('وفّر :n%', ['n' => $save]) }}</span>@endif
                        </div>
                        @if ($desc = $p->displayDescription())<p class="mt-1 text-sm leading-6 text-slate-500" data-plan-desc>{{ $desc }}</p>@endif

                        <div class="mt-5 flex items-baseline gap-1.5">
                            <span class="text-4xl font-extrabold tracking-tight tabular-nums">{{ $money($p->price) }}</span>
                            <x-sar class="text-lg" />
                            <span class="text-sm text-slate-500">/ {{ $p->periodLabel() }}</span>
                        </div>
                        <p class="mt-1 h-5 text-sm text-slate-500">@if ($pm = $p->monthlyPrice()){{ __('يعادل :p شهريًا', ['p' => $money(round($pm))]) }} <x-sar />@endif</p>

                        <ul class="mb-6 mt-5 space-y-2.5 border-t border-slate-200 pt-5 text-sm dark:border-slate-700">
                            @foreach ($perks as $perk)
                                <li class="flex items-start gap-2"><span class="gp-text">{!! $check !!}</span><span>{{ $perk }}</span></li>
                            @endforeach
                        </ul>
                        {{-- العمر والمرافق المشمولة والخدمات المجانية (TAS-3621) --}}
                        @php $fac = $p->facilityNames($catalog['facilities']) ?? ($catalog['facilities'] ? [__('جميع المرافق')] : null); $free = $p->perkLines($catalog['perks']); $tier = $p->tierLabel(); @endphp
                        @if ($p->ageLabel() || $fac || $tier)
                            <div class="-mt-2 mb-5 flex flex-wrap gap-1.5" data-plan-facilities>
                                @if ($age = $p->ageLabel())<span class="gp-soft rounded-full px-2.5 py-1 text-xs font-semibold">{{ __('العمر :range', ['range' => $age]) }}</span>@endif
                                @if ($tier)<span class="gp-soft rounded-full px-2.5 py-1 text-xs font-semibold" data-plan-tiers>{{ $tier }}</span>@endif
                                @foreach ((array) $fac as $f)<span class="rounded-full border border-slate-200 px-2.5 py-1 text-xs font-medium dark:border-slate-700">{{ $f }}</span>@endforeach
                            </div>
                        @endif
                        @if ($free)
                            <div class="-mt-1 mb-6 rounded-2xl border border-dashed border-slate-300 px-4 py-3 text-sm dark:border-slate-600" data-plan-free>
                                <div class="gp-text flex items-center gap-1.5 text-xs font-bold"><svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M20 12v9H4v-9M2 7h20v5H2zM12 21V7M12 7H7.5a2.5 2.5 0 1 1 0-5C11 2 12 7 12 7Zm0 0h4.5a2.5 2.5 0 1 0 0-5C13 2 12 7 12 7Z"/></svg>{{ __('مجانًا مع الاشتراك') }}</div>
                                <ul class="mt-1.5 space-y-1">@foreach ($free as $f)<li>{{ $f }}</li>@endforeach</ul>
                            </div>
                        @endif

                        <a href="{{ $href }}" @class(['gp-btn btn mt-auto w-full !py-3 text-base font-bold', 'gp-bg' => $hot || ! $p->badge, 'btn-ghost gp-border gp-text border' => $p->badge && ! $hot])>
                            {{ $mine->contains($p->category) ? __('مدّد') : __('اشترك') }}
                        </a>
                    </article>
                @endforeach
            </div>
        @endforeach
    </section>
    @endif
@endif

{{-- المدربون والحصص --}}
@if ($trainers->isNotEmpty() && $want('trainers'))
    <section data-gym-trainers>
        <h2 class="store-h text-2xl font-black sm:text-3xl">{{ __('مدربونا') }}</h2>
        <p class="mt-1 text-sm text-slate-500">{{ __('احجز جلسة مع مدرب أو مقعدًا في حصة من البوابة.') }}</p>
        <div class="-mx-4 mt-4 flex gap-3 overflow-x-auto px-4 pb-2 [scrollbar-width:none] sm:mx-0 sm:grid sm:grid-cols-3 sm:overflow-visible sm:px-0 lg:grid-cols-4">
            @foreach ($trainers as $t)
                <div class="gp-card w-44 shrink-0 rounded-3xl border border-slate-200 bg-white p-4 text-center sm:w-auto dark:border-slate-700 dark:bg-slate-900">
                    <span class="gp-bg mx-auto grid h-16 w-16 place-items-center rounded-full text-xl font-bold" aria-hidden="true">{{ mb_substr(preg_replace('/^(الكابتنة|الكابتن|كابتن|المدربة|المدرب|Coach|Capt\.?)\s+/iu', '', $t->displayName()), 0, 1) }}</span>
                    <div class="mt-3 line-clamp-2 font-semibold leading-snug">{{ $t->displayName() }}</div>
                    @if ($t->displayTitle())<div class="mt-1 line-clamp-2 text-xs text-slate-500">{!! preg_replace('/\(([^()]+)\)/u', '<bdi class="whitespace-nowrap">($1)</bdi>', e($t->displayTitle())) !!}</div>@endif
                </div>
            @endforeach
        </div>
    </section>
@endif

@if ($tabs && $want('plans'))
    <script>
        (() => {
            const tabs = [...document.querySelectorAll('[data-cat-tab]')];
            const show = (i) => {
                tabs.forEach(t => t.setAttribute('aria-selected', t.dataset.catTab === String(i) ? 'true' : 'false'));
                document.querySelectorAll('[data-cat-panel]').forEach(p => p.hidden = p.dataset.catPanel !== String(i));
            };
            // بطاقات الفئات قد تأتي بعد الباقات في ترتيب التاجر، فالاستماع على الصفحة كلها
            document.addEventListener('click', (e) => { const el = e.target.closest('[data-cat-tab],[data-cat-card]'); if (el) show(el.dataset.catTab ?? el.dataset.catCard); });
        })();
    </script>
@endif
