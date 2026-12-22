{{-- صفحة العرض للسيارة (TAS-3021): part=top الواجهة الرئيسية وشريط الأقسام، وpart=body الأرقام البارزة والأقسام والفئات ومقارنتها --}}
@php
    $sc = $vehicle['showcase'];
    $money = fn ($v) => number_format((float) $v).' '.$cur;
    $trims = $sc['trims'];
    $top = collect($vehicle['sheets'])->first(fn ($s) => in_array($sel['id'], $s['ids'], true))['sheet']['top'] ?? [];
@endphp
@if ($part === 'top')
    <section class="relative isolate overflow-hidden rounded-3xl bg-slate-900 text-white" data-veh-hero>
        @if ($sc['hero'])<img src="{{ $sc['hero'] }}" alt="{{ $name }}" class="absolute inset-0 -z-10 h-full w-full object-cover" fetchpriority="high">@endif
        <div class="absolute inset-0 -z-10 bg-gradient-to-t from-black/80 via-black/35 to-black/5"></div>
        <div class="flex min-h-[22rem] flex-col justify-end gap-3 p-6 sm:min-h-[28rem] sm:p-10 lg:min-h-[32rem]">
            <p class="text-3xl font-extrabold leading-tight sm:text-5xl">{{ $name }}</p>
            @if ($sc['tagline'] !== '')<p class="max-w-2xl text-lg text-white/90 sm:text-xl">{{ $sc['tagline'] }}</p>@endif
            @if ($sc['from'])
                <p class="text-sm text-white/80">{{ __('يبدأ السعر من') }} <span class="text-2xl font-bold tabular-nums text-white sm:text-3xl" data-veh-from>{{ $money($sc['from']) }}</span> <span class="whitespace-nowrap">@if (filled($store->establishment->vat_number)){{ __('شامل الضريبة') }}@endif</span></p>
            @endif
            <div class="mt-2 flex flex-wrap gap-2">
                <a href="#veh-config" class="btn bg-white !text-slate-900 hover:bg-white/90">{{ __('اختر سيارتك') }}</a>
                @if ($v3 = $vehicle['view360'] ?? null)<a href="#veh-config" class="btn border border-white/60 !text-white hover:bg-white/10" data-vcat="{{ (array) $v3['spin'] ? 'spin' : 'pano' }}">{{ (array) $v3['spin'] ? __('شاهدها 360°') : __('تجوّل داخلها 360°') }}</a>@endif
                @if ($vehicle['test_drive'])<button type="button" class="btn border border-white/60 !text-white hover:bg-white/10" data-veh-lead="test_drive">{{ __('احجز تجربة قيادة') }}</button>@endif
                <button type="button" class="btn border border-white/60 !text-white hover:bg-white/10" data-veh-lead="quote">{{ __('اطلب عرض سعر') }}</button>
                @if ($sc['brochure'])<a href="{{ $vehicle['brochure_url'] }}" class="btn border border-white/60 !text-white hover:bg-white/10" target="_blank" rel="noopener" data-veh-brochure>{{ __('تنزيل الكتيّب') }}</a>@endif
            </div>
        </div>
    </section>
    @php
        $nav = array_filter([
            'veh-config' => __('اختر سيارتك'),
            'veh-design' => $sc['sections'] ? __('التصميم') : null,
            'veh-trims' => count($trims) > 1 ? __('الفئات والأسعار') : null,
            'veh-specs' => __('المواصفات'),
            'reviews' => $reviews ? __('التقييمات') : null,
        ]);
    @endphp
    <nav class="sticky top-[calc(var(--store-top-h,0px)+var(--closed-h,0px))] z-20 -mx-4 mt-4 border-b border-slate-200 bg-white/90 px-4 backdrop-blur dark:border-slate-800 dark:bg-slate-950/90" aria-label="{{ __('أقسام الصفحة') }}" data-veh-nav>
        <div class="flex items-center gap-1 overflow-x-auto py-2 text-sm">
            @foreach ($nav as $id => $l)
                <a href="#{{ $id }}" class="shrink-0 rounded-full px-3 py-1.5 font-semibold text-slate-600 transition hover:bg-slate-100 hover:text-slate-900 dark:text-slate-300 dark:hover:bg-slate-800 dark:hover:text-white" data-veh-nav-link="{{ $id }}">{{ $l }}</a>
            @endforeach
        </div>
    </nav>
    <script>(() => { const h = document.querySelector('[data-store-header]'), set = () => document.documentElement.style.setProperty('--store-top-h', (h && h.offsetHeight && getComputedStyle(h).position === 'sticky' ? h.offsetHeight : 0) + 'px'); set(); h && new ResizeObserver(set).observe(h); addEventListener('resize', set); })();</script>
@else
    @if ($sc['intro'] !== '' || $top)
        <section class="mt-12 text-center" data-veh-highlights>
            @if ($sc['intro'] !== '')<p class="mx-auto max-w-3xl text-lg leading-8 text-slate-600 dark:text-slate-300">{{ $sc['intro'] }}</p>@endif
            @if ($top)
                <dl class="mx-auto mt-8 flex max-w-5xl flex-wrap justify-center gap-3">
                    @foreach (array_slice($top, 0, 8) as $r)
                        <div class="flex w-[calc(50%-0.375rem)] flex-col items-center gap-1 rounded-2xl border border-slate-200 bg-white px-3 py-6 sm:w-[calc(25%-0.5625rem)] dark:border-slate-800 dark:bg-slate-900">
                            <dd class="order-2 text-xl font-extrabold tabular-nums sm:text-2xl">{{ $r['value'] }}</dd>
                            <dt class="order-1 flex items-center gap-1.5 text-xs text-slate-500">@include('vehicles._icon', ['i' => $r['icon'], 'class' => 'h-4 w-4']) {{ $r['label'] }}</dt>
                        </div>
                    @endforeach
                </dl>
            @endif
        </section>
    @endif

    @if ($sc['sections'])
        <section id="veh-design" class="mt-12 scroll-mt-36 space-y-10 sm:space-y-14" data-veh-sections>
            @foreach ($sc['sections'] as $i => $x)
                <article class="grid items-center gap-6 lg:grid-cols-2 lg:gap-12">
                    @if ($x['photo'])<img src="{{ $x['photo'] }}" alt="{{ $x['title'] }}" loading="lazy" class="aspect-[4/3] w-full rounded-3xl object-cover {{ $i % 2 ? 'lg:order-2' : '' }}">@endif
                    <div class="{{ $x['photo'] ? '' : 'lg:col-span-2 text-center' }}">
                        @if ($x['title'] !== '')<h2 class="text-2xl font-extrabold sm:text-3xl">{{ $x['title'] }}</h2>@endif
                        @if ($x['text'] !== '')<p class="mt-3 whitespace-pre-line leading-8 text-slate-600 dark:text-slate-300">{{ $x['text'] }}</p>@endif
                    </div>
                </article>
            @endforeach
        </section>
    @endif

    @if (count($trims) > 1)
        <section id="veh-trims" class="mt-14 scroll-mt-36" data-veh-trims>
            <div class="flex flex-wrap items-end justify-between gap-3">
                <div>
                    <h2 class="text-2xl font-extrabold sm:text-3xl">{{ __('الفئات والأسعار') }}</h2>
                    <p class="mt-1 text-sm text-slate-500">{{ count($trims) === 2 ? __('متوفرة بفئتين') : (count($trims) <= 10 ? __('متوفرة بـ :n فئات', ['n' => count($trims)]) : __('متوفرة بـ :n فئة', ['n' => count($trims)])) }}</p>
                </div>
                @if ($sc['compare']['specs'] || $sc['compare']['features'])<button type="button" class="btn btn-ghost" data-veh-compare>{{ __('قارن الفئات') }}</button>@endif
            </div>
            <div class="mt-5 grid gap-4 sm:grid-cols-2 {{ count($trims) > 2 ? 'lg:grid-cols-3' : '' }}">
                @foreach ($trims as $t)
                    <article class="card flex flex-col" data-veh-trim="{{ $t['id'] }}">
                        <h3 class="text-lg font-bold">{{ $t['label'] }}</h3>
                        @if ($t['from'])<p class="mt-1 text-sm text-slate-500">{{ __('يبدأ من') }} <span class="text-lg font-bold tabular-nums text-slate-900 dark:text-white">{{ $money($t['from']) }}</span></p>@endif
                        @if ($t['colors'])<p class="mt-1 text-xs text-slate-500">{{ match (true) { count($t['colors']) === 1 => __('لون واحد'), count($t['colors']) === 2 => __('لونان'), count($t['colors']) <= 10 => __(':n ألوان', ['n' => count($t['colors'])]), default => __(':n لونًا', ['n' => count($t['colors'])]) } }}: {{ implode('، ', array_slice($t['colors'], 0, 5)) }}</p>@endif
                        @if ($t['highlights'])
                            @if ($t['plus'])<p class="mt-4 text-xs font-semibold text-slate-500">{{ __('كل مزايا «:t»، وأيضًا:', ['t' => $t['plus']]) }}</p>@endif
                            <ul class="{{ $t['plus'] ? 'mt-2' : 'mt-4' }} space-y-2 text-sm">
                                @foreach ($t['highlights'] as $h)
                                    <li class="flex gap-2"><span class="mt-0.5 grid h-4 w-4 shrink-0 place-items-center rounded-full bg-slate-900 text-white dark:bg-white dark:text-slate-900">@include('vehicles._icon', ['i' => 'check', 'class' => 'h-2.5 w-2.5'])</span>{{ $h }}</li>
                                @endforeach
                            </ul>
                        @endif
                        <button type="button" class="btn btn-primary mt-auto w-full !mt-5" data-veh-pick="{{ $t['id'] }}">{{ __('اختر هذه الفئة') }}</button>
                    </article>
                @endforeach
            </div>
        </section>

        @if ($sc['compare']['specs'] || $sc['compare']['features'])
            <dialog id="vcDlg" class="w-[min(64rem,calc(100vw-1.5rem))] rounded-2xl bg-white p-0 text-slate-900 backdrop:bg-black/50 dark:bg-slate-900 dark:text-slate-100" aria-labelledby="vcTitle">
                <div class="flex items-center justify-between gap-2 border-b border-slate-200 p-4 dark:border-slate-800">
                    <h2 class="text-lg font-bold" id="vcTitle">{{ __('قارن الفئات') }}</h2>
                    <div class="flex items-center gap-3">
                        <label class="flex cursor-pointer items-center gap-2 text-sm"><input type="checkbox" class="size-4 accent-slate-900 dark:accent-white" id="vcDiff" checked> {{ __('الفروق فقط') }}</label>
                        <button type="button" class="btn btn-ghost !px-2" data-vc-close aria-label="{{ __('إغلاق') }}">✕</button>
                    </div>
                </div>
                <div class="max-h-[70vh] overflow-auto">
                    <table class="w-full text-sm" data-vc-table>
                        <thead class="sticky top-0 bg-white dark:bg-slate-900"><tr><th class="w-1/3 p-3 text-start font-semibold text-slate-500"></th>@foreach ($trims as $t)<th class="min-w-[8rem] p-3 text-start font-bold">{{ $t['label'] }}@if ($t['from'])<span class="block text-xs font-normal tabular-nums text-slate-500">{{ $money($t['from']) }}</span>@endif</th>@endforeach</tr></thead>
                        <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                            @foreach ($sc['compare']['specs'] as $r)
                                <tr @unless ($r['diff']) data-vc-same @endunless><th class="p-3 text-start font-normal text-slate-500">{{ $r['label'] }}</th>@foreach ($r['values'] as $v)<td class="p-3 font-medium">{{ $v ?? '—' }}</td>@endforeach</tr>
                            @endforeach
                            @foreach ($sc['compare']['features'] as $r)
                                <tr @unless ($r['diff']) data-vc-same @endunless><th class="p-3 text-start font-normal text-slate-500">{{ $r['label'] }}</th>@foreach ($r['values'] as $v)<td class="p-3">@if ($v)<span class="font-bold" aria-label="{{ __('متوفرة') }}">✓</span>@else<span class="text-slate-400" aria-label="{{ __('غير متوفرة') }}">—</span>@endif</td>@endforeach</tr>
                            @endforeach
                        </tbody>
                    </table>
                    <p class="hidden p-6 text-center text-sm text-slate-500" id="vcNone">{{ __('لا فروق بين الفئات في المواصفات المسجلة.') }}</p>
                </div>
            </dialog>
        @endif
    @endif
    <script>
    (() => {
        // «اختر هذه الفئة»: يختار أرخص متغير فيها ويصعد إلى الإعداد، والمقارنة بالفروق فقط افتراضيًا
        document.addEventListener('click', e => {
            const p = e.target.closest('[data-veh-pick]');
            if (p) {
                const v = (window.VEH_V || []).find(x => x.id === +p.dataset.vehPick);
                if (v) location.href = '?v=' + v.pid + '#veh-config';
                return;
            }
            if (e.target.closest('[data-veh-compare]')) { document.getElementById('vcDlg')?.showModal(); return; }
            if (e.target.closest('[data-vc-close]')) document.getElementById('vcDlg')?.close();
        });
        const diff = document.getElementById('vcDiff');
        const paint = () => {
            const rows = document.querySelectorAll('[data-vc-table] tbody tr');
            rows.forEach(r => r.hidden = diff.checked && r.hasAttribute('data-vc-same'));
            const none = [...rows].every(r => r.hidden);
            document.getElementById('vcNone').classList.toggle('hidden', !none);
            document.querySelector('[data-vc-table]').classList.toggle('hidden', none);
        };
        diff?.addEventListener('change', paint); if (diff) paint();
        // شريط الأقسام: يبرز القسم الظاهر
        const links = document.querySelectorAll('[data-veh-nav-link]');
        if (links.length && 'IntersectionObserver' in window) {
            const io = new IntersectionObserver(es => es.forEach(en => {
                if (!en.isIntersecting) return;
                links.forEach(a => {
                    const on = a.dataset.vehNavLink === en.target.id;
                    a.classList.toggle('bg-slate-900', on); a.classList.toggle('!text-white', on); a.classList.toggle('dark:bg-white', on); a.classList.toggle('dark:!text-slate-900', on);
                });
            }), {rootMargin: '-40% 0px -55% 0px'});
            links.forEach(a => { const el = document.getElementById(a.dataset.vehNavLink); if (el) io.observe(el); });
        }
    })();
    </script>
@endif
