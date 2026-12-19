{{-- صفحة الزائر في بوابة النادي (TAS-3619): الأقسام بترتيب التاجر من «تصميم البوابة» (المخفي لا يظهر)، وألوانها وزواياها من مظهره (gp-*) --}}
@php
    $gpImg = fn (?string $path) => $path ? $r('page-image', [basename($path)]) : null;
    $club = $store->title();
    $gpHead = fn (string $title, ?string $sub = null) => '<h2 class="store-h text-2xl font-black sm:text-3xl">'.e($title).'</h2>'.($sub ? '<p class="mt-1.5 max-w-2xl text-sm leading-6 text-slate-500 sm:text-base">'.e($sub).'</p>' : '');
@endphp
<div class="space-y-14 sm:space-y-20" data-gym-visitor>
    @foreach ($look['sections'] as $sec)
        @continue(in_array($sec, $look['hidden'], true))
        @switch($sec)
            @case('features')
                @if ($look['features'])
                    <section data-gym-features>
                        {!! $gpHead(__('لماذا :club؟', ['club' => $club])) !!}
                        <div class="mt-6 grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                            @foreach ($look['features'] as $f)
                                <div class="gp-card flex items-start gap-4 rounded-3xl border border-slate-200 bg-white p-5 dark:border-slate-800 dark:bg-slate-900">
                                    <span class="gp-soft grid size-12 shrink-0 place-items-center rounded-2xl" aria-hidden="true"><svg class="size-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">{!! (\App\Services\GymMemberships::FEATURE_ICONS[$f['icon'] ?? ''] ?? \App\Services\GymMemberships::FEATURE_ICONS['star'])[1] !!}</svg></span>
                                    <span class="min-w-0">
                                        <span class="block font-bold">{{ \App\Services\GymMemberships::localized($f, 'title') }}</span>
                                        @if ($t = \App\Services\GymMemberships::localized($f, 'text'))<span class="mt-1 block text-sm leading-6 text-slate-500">{{ $t }}</span>@endif
                                    </span>
                                </div>
                            @endforeach
                        </div>
                    </section>
                @endif
                @break
            @case('categories')
            @case('plans')
                @include('store.gym-showcase', ['part' => $sec])
                @break
            @case('trainers')
                @include('store.gym-showcase', ['part' => 'trainers'])
                @if (\App\Services\Bookings::publicOn($store->establishment))
                    <section class="gp-card flex flex-wrap items-center gap-4 rounded-3xl bg-slate-950 p-6 text-white ring-1 ring-slate-800 sm:p-8 dark:bg-slate-900" data-book>
                        <div class="min-w-0 flex-1">
                            <h2 class="text-xl font-extrabold">{{ __('المدربون والحصص') }}</h2>
                            <p class="mt-1 text-sm leading-6 opacity-80">{{ __('احجز جلسة مع مدرب أو مقعدًا في حصة. المشمول في عضويتك لا يُدفع، وجلسات المدرب تُخصم من رصيدك.') }}</p>
                        </div>
                        <a href="{{ $r('book') }}" class="gp-bg gp-btn btn !px-6 !py-3 font-bold">{{ __('احجز الآن') }}</a>
                    </section>
                @endif
                @break
            @case('gallery')
                @if ($look['gallery'])
                    <section data-gym-gallery>
                        {!! $gpHead(__('المرافق'), __('جولة في النادي قبل زيارتك.')) !!}
                        <div class="mt-6 grid auto-rows-[9rem] grid-cols-2 gap-3 sm:auto-rows-[12rem] lg:grid-cols-4">
                            {{-- الصورة الأولى كبيرة، والأخيرة تملأ ما بقي من صفها فلا تبقى خانة فارغة (عمودان على الجوال، وأربعة على الشاشة الكبيرة) --}}
                            @php $gn = count($look['gallery']); $lgLeft = $gn > 5 ? (4 - ($gn - 5) % 4) % 4 : 0; @endphp
                            @foreach ($look['gallery'] as $i => $g)
                                @php $last = $i > 0 && $i === $gn - 1; @endphp
                                <img src="{{ $gpImg($g) }}" alt="" @class(['gp-card h-full w-full rounded-3xl object-cover', 'col-span-2 row-span-2' => $i === 0,
                                    'col-span-2 lg:col-span-1' => $last && ($gn - 1) % 2 === 1, 'lg:!col-span-2' => $last && $lgLeft === 1, 'lg:!col-span-3' => $last && $lgLeft === 2, 'lg:!col-span-4' => $last && $lgLeft === 3])>
                            @endforeach
                        </div>
                    </section>
                @endif
                @break
            @case('branches')
                @if ($branches->isNotEmpty())
                    <section id="branches" class="scroll-mt-20" data-gym-branches>
                        <div class="flex flex-wrap items-end gap-3">
                            <div class="min-w-0 flex-1">{!! $gpHead($branches->count() > 1 ? __('فروعنا') : __('موقعنا'), __('اختر الأقرب إليك، والعضوية تعمل في الفروع التي تشملها باقتك.')) !!}</div>
                            @if ($branches->count() > 1)<span class="gp-soft rounded-full px-3 py-1 text-sm font-bold tabular-nums">{{ __('عدد الفروع: :n', ['n' => $branches->count()]) }}</span>@endif
                        </div>
                        <div class="mt-6 grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                            @foreach ($branches as $b)
                                @php $line = \App\Models\Branch::addressLine($b->sellerAddress()); $dir = $b->directionsUrl(); @endphp
                                <div class="gp-card flex flex-col rounded-3xl border border-slate-200 bg-white p-5 dark:border-slate-800 dark:bg-slate-900">
                                    <div class="flex items-start gap-3">
                                        <span class="gp-soft grid size-10 shrink-0 place-items-center rounded-xl" aria-hidden="true"><svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 21s-7-6.1-7-11a7 7 0 0 1 14 0c0 4.9-7 11-7 11z"/><circle cx="12" cy="10" r="2.5"/></svg></span>
                                        <div class="min-w-0">
                                            <div class="font-bold">{{ $b->name }}</div>
                                            @if ($tags = $b->clubLabels())<div class="mt-1.5 flex flex-wrap gap-1.5" data-branch-type>@foreach ($tags as $t)<span class="gp-soft rounded-full px-2.5 py-0.5 text-xs font-semibold">{{ $t }}</span>@endforeach</div>@endif
                                            @if ($line)<div class="mt-0.5 text-sm leading-6 text-slate-500">{{ $line }}</div>@endif
                                            @if ($b->phone)<a href="tel:{{ $b->phone }}" class="mt-1 inline-block text-sm tabular-nums text-slate-500 hover:underline" dir="ltr">{{ $b->phone }}</a>@endif
                                        </div>
                                    </div>
                                    @if ($dir)<a href="{{ $dir }}" target="_blank" rel="noopener" class="gp-btn btn btn-ghost mt-4 border border-slate-200 dark:border-slate-700">{{ __('الاتجاهات') }}</a>@endif
                                </div>
                            @endforeach
                        </div>
                    </section>
                @endif
                @break
            @case('cta')
                @if ($showcase)
                    <section class="gp-bg gp-card relative overflow-hidden rounded-3xl px-6 py-10 text-center sm:px-10 sm:py-14" data-gym-cta>
                        <h2 class="store-h text-3xl font-black sm:text-4xl">{{ __('جاهز تبدأ؟') }}</h2>
                        <p class="mx-auto mt-3 max-w-xl text-base leading-7 opacity-85">{{ __('اختر باقتك واشترك في دقيقة، وتصلك عضويتك ورمز الدخول فور الدفع.') }}</p>
                        <div class="mt-6 flex flex-wrap justify-center gap-3">
                            <a href="#plans" class="gp-btn gp-inv btn !px-7 !py-3 text-base font-bold">{{ __('اشترك الآن') }}</a>
                            <a href="{{ $r('login', ['next' => 'membership']) }}" class="gp-btn btn border border-current !px-7 !py-3 text-base font-bold">{{ __('دخول المشتركين') }}</a>
                        </div>
                    </section>
                @endif
                @break
        @endswitch
    @endforeach
</div>
