{{-- واجهة باقات النادي (TAS-3619): الفئات بطاقات بصورها وعباراتها و«تبدأ من»، ثم تبويب لكل فئة فيه بطاقات أسعار بالمقابل الشهري
     ونسبة التوفير والشارة والمزايا، ثم المدربون والحصص. الضغط على بطاقة الفئة يفتح تبويبها --}}
@php
    $renew = $memberships->where('status', 'active')->isNotEmpty();
    $img = fn (?string $path) => $path ? $r('page-image', [basename($path)]) : null;
    $tabs = count($showcase) > 1;
    $check = '<svg class="mt-0.5 h-4 w-4 shrink-0" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" d="M16.7 5.3a1 1 0 0 1 0 1.4l-8 8a1 1 0 0 1-1.4 0l-4-4a1 1 0 1 1 1.4-1.4l3.3 3.3 7.3-7.3a1 1 0 0 1 1.4 0Z" clip-rule="evenodd"/></svg>';
@endphp

@if ($showcase)
    {{-- الفئات --}}
    @if ($tabs)
        <section data-gym-cats>
            <div class="flex items-end justify-between gap-3">
                <div>
                    <h2 class="text-xl font-extrabold sm:text-2xl">{{ __('اختر فئتك') }}</h2>
                    <p class="mt-1 text-sm text-slate-500">{{ __('لكل فئة باقاتها ومزاياها.') }}</p>
                </div>
            </div>
            <div class="-mx-4 mt-4 flex snap-x snap-mandatory gap-3 overflow-x-auto px-4 pb-2 [scrollbar-width:none] sm:mx-0 sm:grid sm:grid-cols-2 sm:overflow-visible sm:px-0 lg:grid-cols-4">
                @foreach ($showcase as $i => $c)
                    <a href="#plans" data-cat-card="{{ $i }}" class="group relative block aspect-[4/5] w-[62%] shrink-0 snap-start overflow-hidden rounded-3xl bg-slate-900 text-white shadow-sm sm:w-auto">
                        @if ($src = $img($c['image']))
                            <img src="{{ $src }}" alt="{{ $c['name'] }}" loading="lazy" class="absolute inset-0 h-full w-full object-cover transition duration-500 group-hover:scale-105">
                        @else
                            <span class="absolute inset-0 grid place-items-center text-[7rem] font-black leading-none text-white/10" aria-hidden="true">{{ mb_substr($c['name'], 0, 1) }}</span>
                        @endif
                        <span class="absolute inset-0 bg-gradient-to-t from-black/90 via-black/30 to-transparent"></span>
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
    <section id="plans" class="scroll-mt-20" data-gym-plans>
        <h2 class="text-xl font-extrabold sm:text-2xl">{{ $renew ? __('التجديد والتمديد') : __('الباقات') }}</h2>
        <p class="mt-1 text-sm text-slate-500">{{ $mine->isNotEmpty() ? __('الباقة من فئة عضويتك تُضاف مدتها بعد نهاية عضويتك الحالية، فلا تخسر أي يوم.') : __('اختر باقتك واشترك من هنا، وتصلك عضويتك ورمز الدخول فور الدفع.') }}</p>

        @if ($tabs)
            <div class="-mx-4 mt-4 overflow-x-auto px-4 [scrollbar-width:none] sm:mx-0 sm:px-0">
                <div class="inline-flex gap-1 rounded-full bg-slate-100 p-1 dark:bg-slate-800" role="tablist">
                    @foreach ($showcase as $i => $c)
                        <button type="button" role="tab" data-cat-tab="{{ $i }}" aria-selected="{{ $i === 0 ? 'true' : 'false' }}"
                            class="whitespace-nowrap rounded-full px-4 py-2 text-sm font-semibold text-slate-600 transition aria-selected:bg-slate-900 aria-selected:text-white dark:text-slate-300 dark:aria-selected:bg-white dark:aria-selected:text-slate-900">{{ $c['name'] }}</button>
                    @endforeach
                </div>
            </div>
        @endif

        @foreach ($showcase as $i => $c)
            <div data-cat-panel="{{ $i }}" @if ($tabs && $i > 0) hidden @endif role="{{ $tabs ? 'tabpanel' : 'group' }}" aria-label="{{ $c['name'] }}"
                class="mt-6 grid items-stretch gap-4 sm:grid-cols-2 lg:grid-cols-3">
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
                    <article data-plan @class(['relative flex flex-col rounded-3xl border bg-white p-6 dark:bg-slate-900',
                        'border-slate-900 shadow-xl ring-1 ring-slate-900 dark:border-white dark:ring-white' => $hot,
                        'border-slate-200 dark:border-slate-700' => ! $hot])>
                        @if ($p->badge)
                            <span @class(['absolute -top-3 start-6 rounded-full px-3 py-1 text-xs font-bold',
                                'bg-slate-900 text-white dark:bg-white dark:text-slate-900' => $hot,
                                'border border-slate-900 bg-white text-slate-900 dark:border-white dark:bg-slate-900 dark:text-white' => ! $hot]) data-plan-badge>{{ __(\App\Models\GymPlan::BADGES[$p->badge]) }}</span>
                        @endif
                        <div class="flex items-start justify-between gap-3">
                            <h3 class="text-lg font-bold">{{ $p->displayName() }}</h3>
                            @if ($save)<span class="shrink-0 rounded-full bg-slate-100 px-2.5 py-1 text-xs font-bold dark:bg-slate-800" data-plan-save>{{ __('وفّر :n%', ['n' => $save]) }}</span>@endif
                        </div>
                        @if ($desc = $p->displayDescription())<p class="mt-1 text-sm leading-6 text-slate-500" data-plan-desc>{{ $desc }}</p>@endif

                        <div class="mt-5 flex items-baseline gap-1.5">
                            <span class="text-4xl font-extrabold tracking-tight tabular-nums">{{ $money($p->price) }}</span>
                            <x-sar class="text-lg" />
                            <span class="text-sm text-slate-500">/ {{ $p->periodLabel() }}</span>
                        </div>
                        <p class="mt-1 h-5 text-sm text-slate-500">@if ($pm = $p->monthlyPrice()){{ __('يعادل :p شهريًا', ['p' => $money(round($pm))]) }} <x-sar />@endif</p>

                        <ul class="mt-5 space-y-2.5 border-t border-slate-200 pt-5 text-sm dark:border-slate-700">
                            @foreach ($perks as $perk)
                                <li class="flex items-start gap-2">{!! $check !!}<span>{{ $perk }}</span></li>
                            @endforeach
                        </ul>

                        <a href="{{ $href }}" @class(['btn mt-6 w-full !py-3 text-base', 'btn-primary' => $hot || ! $p->badge, 'btn-ghost border border-slate-900 dark:border-white' => $p->badge && ! $hot])>
                            {{ $mine->contains($p->category) ? __('مدّد') : __('اشترك') }}
                        </a>
                    </article>
                @endforeach
            </div>
        @endforeach
    </section>
@endif

{{-- المدربون والحصص --}}
@if ($trainers->isNotEmpty())
    <section data-gym-trainers>
        <h2 class="text-xl font-extrabold sm:text-2xl">{{ __('مدربونا') }}</h2>
        <p class="mt-1 text-sm text-slate-500">{{ __('احجز جلسة مع مدرب أو مقعدًا في حصة من البوابة.') }}</p>
        <div class="-mx-4 mt-4 flex gap-3 overflow-x-auto px-4 pb-2 [scrollbar-width:none] sm:mx-0 sm:grid sm:grid-cols-3 sm:overflow-visible sm:px-0 lg:grid-cols-4">
            @foreach ($trainers as $t)
                <div class="w-40 shrink-0 rounded-3xl border border-slate-200 p-4 text-center sm:w-auto dark:border-slate-700">
                    <span class="mx-auto grid h-16 w-16 place-items-center rounded-full bg-slate-900 text-xl font-bold text-white dark:bg-white dark:text-slate-900" aria-hidden="true">{{ mb_substr(preg_replace('/^(الكابتنة|الكابتن|كابتن|المدربة|المدرب|Coach|Capt\.?)\s+/iu', '', $t->displayName()), 0, 1) }}</span>
                    <div class="mt-3 truncate font-semibold">{{ $t->displayName() }}</div>
                    @if ($t->displayTitle())<div class="mt-0.5 truncate text-xs text-slate-500">{{ $t->displayTitle() }}</div>@endif
                </div>
            @endforeach
        </div>
    </section>
@endif

@if ($tabs)
    <script>
        (() => {
            const tabs = [...document.querySelectorAll('[data-cat-tab]')];
            const show = (i) => {
                tabs.forEach(t => t.setAttribute('aria-selected', t.dataset.catTab === String(i) ? 'true' : 'false'));
                document.querySelectorAll('[data-cat-panel]').forEach(p => p.hidden = p.dataset.catPanel !== String(i));
            };
            tabs.forEach(t => t.addEventListener('click', () => show(t.dataset.catTab)));
            document.querySelectorAll('[data-cat-card]').forEach(a => a.addEventListener('click', () => show(a.dataset.catCard)));
        })();
    </script>
@endif
