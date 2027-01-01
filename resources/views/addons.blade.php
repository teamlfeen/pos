{{-- قسم الإضافات: بطاقة لكل ميزة اختيارية مع مفتاح تفعيل، وبحث وتصفية بالتصنيف (من جهة المتصفح) --}}
<x-layouts.app :title="__('الإضافات')">
    <div class="mb-4 flex flex-wrap items-center gap-3">
        <div class="relative min-w-0 flex-1 basis-64">
            <svg class="pointer-events-none absolute start-3 top-1/2 size-4 -translate-y-1/2 text-slate-400" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><circle cx="11" cy="11" r="7"/><path d="M20 20l-3.5-3.5"/></svg>
            <input id="adQ" type="search" class="input !ps-9" value="{{ $q }}" placeholder="{{ __('ابحث عن إضافة: المتجر، الضمان، الرواتب…') }}" aria-label="{{ __('بحث في الإضافات') }}" autocomplete="off">
        </div>
        <div class="flex flex-wrap gap-1.5" id="adCats" role="tablist" aria-label="{{ __('التصنيف') }}">
            <button type="button" class="chip chip-on" data-cat="">{{ __('الكل') }}</button>
            <button type="button" class="chip" data-cat="on">{{ __('المفعّلة') }} <span class="tabular-nums opacity-70">{{ count($enabled) }}</span></button>
            @foreach (collect($split['fit'])->map(fn ($k) => $addons[$k][2])->unique() as $c)<button type="button" class="chip" data-cat="{{ $c }}">{{ __($c) }}</button>@endforeach
        </div>
    </div>
    <p class="mb-4 text-sm text-slate-500">{{ \App\Platform\PosControls::words(__('الأساس يعمل دائمًا: نقطة البيع والفواتير والعملاء والأصناف والمخزون والمشتريات والصندوق والتقارير. فعّل ما تحتاجه من الإضافات لتظهر شاشاته في القائمة، وأوقف ما لا تستخدمه. الإيقاف لا يحذف البيانات.'), __('الأساس يعمل دائمًا: الفواتير والعملاء والأصناف والمخزون والمشتريات والمالية والتقارير. فعّل ما تحتاجه من الإضافات لتظهر شاشاته في القائمة، وأوقف ما لا تستخدمه. الإيقاف لا يحذف البيانات.')) }}</p>

    {{-- الإضافات المناسبة لأنشطة المنشأة والمفعّلة فقط (TAS-2951، طلب حسن 05/12): ما لا يخص أي نشاط من أنشطتها لا يظهر أبدًا،
         والمفعّل منها يبقى ظاهرًا ليمكن إيقافه. إضافة نشاط من «بيانات المنشأة» تُظهر إضافاته --}}
    @if ($kinds)
        <p class="mb-3 flex flex-wrap items-center gap-x-2 gap-y-1 text-sm" data-addons-kinds>
            <span class="font-semibold">{{ __('المناسبة لنشاطك:') }}</span><span class="text-slate-600 dark:text-slate-300">{{ implode(__('، '), $kinds) }}</span>
            @if ($split['other'])<span class="text-xs text-slate-500" data-addons-hidden="{{ count($split['other']) }}">· {{ __(match (true) { ($n = count($split['other'])) === 1 => 'أُخفيت إضافة واحدة لا تخص أنشطتك', $n === 2 => 'أُخفيت إضافتان لا تخصان أنشطتك', $n <= 10 => 'أُخفيت :count إضافات لا تخص أنشطتك', default => 'أُخفيت :count إضافة لا تخص أنشطتك' }, ['count' => $n]) }}</span>@endif
            @can('settings')<a href="{{ route('structure') }}#activities" class="text-xs underline">{{ __('تعديل الأنشطة') }}</a>@endcan
        </p>
    @endif
    <div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-3" data-addon-grid="fit">
            @foreach ($split['fit'] as $key)
                @php [$name, $desc, $cat, $icon] = $addons[$key]; @endphp
                @php
                    $paid = \App\Support\Addons::isPaid($key);
                    $asub = $paid ? \App\Support\Addons::subscription($est, $key) : null;
                    $active = $asub?->isActive();
                    $on = in_array($key, $enabled, true) && (! $paid || $active);
                    // سياسة المنصة (TAS-3074): الشارة والملاحظة، والموقوفة تظهر لمن فعّلها فقط بلا تفعيل جديد
                    $pol = \App\Support\AddonPolicy::of($key);
                    $offered = \App\Support\AddonPolicy::offered($est, $key);
                    $suspended = $on && ! \App\Support\AddonPolicy::usable($est, $key);
                    $on = $on && ! $suspended;
                    $note = \App\Support\AddonPolicy::notice($key);
                @endphp
                <div class="card flex flex-col gap-3 !p-4" data-addon data-addon-key="{{ $key }}" data-cat="{{ $cat }}" data-on="{{ $on ? 1 : 0 }}" data-hay="{{ __($name) }} {{ __($desc) }} {{ __($cat) }} {{ $name }} {{ $desc }}">
                    <div class="flex items-start gap-3">
                        <span @class(['grid size-11 shrink-0 place-items-center rounded-xl', 'bg-brand-600 text-on-brand' => $on, 'bg-slate-100 text-slate-500 dark:bg-slate-800 dark:text-slate-400' => ! $on])>
                            <svg class="size-5" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24"><path d="{{ $icon }}"/></svg>
                        </span>
                        <div class="min-w-0 flex-1">
                            <div class="flex items-center gap-2"><h3 class="font-bold">{{ __($name) }}</h3>@if ($on)<span class="badge badge-good">{{ __('مفعّلة') }}</span>@endif
                                @if ($suspended || ! $offered)<span class="badge badge-bad" data-addon-suspended>{{ __('أوقفتها المنصة') }}</span>@elseif ($pol['badge'])<span class="badge" data-addon-badge>{{ __(\App\Support\AddonPolicy::BADGES[$pol['badge']] ?? $pol['badge']) }}</span>@endif</div>
                            <div class="text-xs text-slate-500">{{ __($cat) }}</div>
                        </div>
                    </div>
                    <p class="flex-1 text-sm text-slate-600 dark:text-slate-300">{{ __($desc) }}</p>
                    @if ($note)<p class="rounded-lg bg-slate-50 px-3 py-2 text-xs leading-5 text-slate-600 dark:bg-slate-800/60 dark:text-slate-300" data-addon-notice>{{ $note }}</p>@endif
                    @if ($pol['state'] === 'off' && $on)<p class="text-xs text-slate-500">{{ __('تعمل حتى نهاية اشتراكك الحالي ولا تتجدد.') }}</p>@endif
                    @include('partials.addon-billing')
                    @if ($canEdit && (! $paid || $active) && ($on || $offered || in_array($key, $enabled, true)))
                        <form method="POST" action="{{ route('addons.update', $key) }}" class="flex justify-end">
                            @csrf @method('PUT')
                            @php $turnOff = $on || ! $offered; @endphp
                            <input type="hidden" name="on" value="{{ $turnOff ? 0 : 1 }}">
                            <button @class(['btn !py-1.5 text-sm', 'btn-ghost' => $turnOff, 'btn-primary' => ! $turnOff])>{{ $turnOff ? ($on ? __('إيقاف') : __('إزالة من إضافاتي')) : __('تفعيل') }}</button>
                        </form>
                    @endif
                </div>
            @endforeach
    </div>
    <div id="adNone" class="hidden py-16 text-center text-sm text-slate-500">{{ __('لا توجد إضافة بهذا الاسم.') }}</div>

    <script>
        (() => {
            const q = document.getElementById('adQ'), cards = [...document.querySelectorAll('[data-addon]')];
            const norm = (s) => String(s || '').toLowerCase().replace(/[أإآ]/g, 'ا').replace(/ة/g, 'ه').replace(/ى/g, 'ي').trim();
            let cat = '';
            const run = () => {
                const words = norm(q.value).split(/\s+/).filter(Boolean); let n = 0;
                cards.forEach((c) => {
                    const show = (!cat || (cat === 'on' ? c.dataset.on === '1' : c.dataset.cat === cat)) && words.every((w) => norm(c.dataset.hay).includes(w));
                    c.hidden = !show; n += show;
                });
                document.getElementById('adNone').classList.toggle('hidden', n > 0);
            };
            q.addEventListener('input', run);
            document.getElementById('adCats').addEventListener('click', (e) => {
                const b = e.target.closest('[data-cat]'); if (!b) return;
                cat = b.dataset.cat; document.querySelectorAll('#adCats [data-cat]').forEach((x) => x.classList.toggle('chip-on', x === b)); run();
            });
            run();
        })();
    </script>
</x-layouts.app>
