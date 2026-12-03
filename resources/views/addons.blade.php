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
            @foreach (collect($addons)->pluck(2)->unique() as $c)<button type="button" class="chip" data-cat="{{ $c }}">{{ __($c) }}</button>@endforeach
        </div>
    </div>
    <p class="mb-4 text-sm text-slate-500">{{ __('الأساس يعمل دائمًا: نقطة البيع والفواتير والعملاء والأصناف والمخزون والمشتريات والصندوق والتقارير. فعّل ما تحتاجه من الإضافات لتظهر شاشاته في القائمة، وأوقف ما لا تستخدمه. الإيقاف لا يحذف البيانات.') }}</p>

    {{-- المناسبة لنشاطك أولًا، والباقي تحت «إضافات أخرى» (TAS-2951). المفعّلة تظهر دائمًا في الأعلى --}}
    @if ($kinds && $split['other'])
        <p class="mb-3 flex flex-wrap items-center gap-x-2 gap-y-1 text-sm" data-addons-kinds>
            <span class="font-semibold">{{ __('المناسبة لنشاطك:') }}</span><span class="text-slate-600 dark:text-slate-300">{{ implode(__('، '), $kinds) }}</span>
            @can('settings')<a href="{{ route('structure') }}#activities" class="text-xs underline">{{ __('تعديل الأنشطة') }}</a>@endcan
        </p>
    @endif
    @foreach (['fit' => $split['fit'], 'other' => $split['other']] as $group => $keys)
        @continue(! $keys)
        @if ($group === 'other')
            <details id="adOther" class="group mt-6" data-addons-other>
                <summary class="flex cursor-pointer list-none items-center gap-2 rounded-xl border border-dashed border-slate-300 px-4 py-3 text-sm font-semibold dark:border-slate-700">
                    <svg class="size-4 shrink-0 transition group-open:rotate-90 rtl:-scale-x-100" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path d="M9 6l6 6-6 6"/></svg>
                    {{ __('إضافات أخرى') }} <span class="tabular-nums text-slate-500">{{ count($keys) }}</span>
                    <span class="ms-auto text-xs font-normal text-slate-500">{{ __('لا تخص نشاطك عادةً، ويمكنك تفعيل أي منها') }}</span>
                </summary>
        @endif
        <div @class(['grid gap-3 sm:grid-cols-2 xl:grid-cols-3', 'mt-3' => $group === 'other']) data-addon-grid="{{ $group }}">
            @foreach ($keys as $key)
                @php [$name, $desc, $cat, $icon] = $addons[$key]; @endphp
                @php
                    $paid = \App\Support\Addons::isPaid($key);
                    $asub = $paid ? \App\Support\Addons::subscription($est, $key) : null;
                    $active = $asub?->isActive();
                    $on = in_array($key, $enabled, true) && (! $paid || $active);
                @endphp
                <div class="card flex flex-col gap-3 !p-4" data-addon data-addon-key="{{ $key }}" data-cat="{{ $cat }}" data-on="{{ $on ? 1 : 0 }}" data-hay="{{ __($name) }} {{ __($desc) }} {{ __($cat) }} {{ $name }} {{ $desc }}">
                    <div class="flex items-start gap-3">
                        <span @class(['grid size-11 shrink-0 place-items-center rounded-xl', 'bg-brand-600 text-on-brand' => $on, 'bg-slate-100 text-slate-500 dark:bg-slate-800 dark:text-slate-400' => ! $on])>
                            <svg class="size-5" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24"><path d="{{ $icon }}"/></svg>
                        </span>
                        <div class="min-w-0 flex-1">
                            <div class="flex items-center gap-2"><h3 class="font-bold">{{ __($name) }}</h3>@if ($on)<span class="badge badge-good">{{ __('مفعّلة') }}</span>@endif</div>
                            <div class="text-xs text-slate-500">{{ __($cat) }}</div>
                        </div>
                    </div>
                    <p class="flex-1 text-sm text-slate-600 dark:text-slate-300">{{ __($desc) }}</p>
                    @include('partials.addon-billing')
                    @if ($canEdit && (! $paid || $active))
                        <form method="POST" action="{{ route('addons.update', $key) }}" class="flex justify-end">
                            @csrf @method('PUT')
                            <input type="hidden" name="on" value="{{ $on ? 0 : 1 }}">
                            <button @class(['btn !py-1.5 text-sm', 'btn-ghost' => $on, 'btn-primary' => ! $on])>{{ $on ? __('إيقاف') : __('تفعيل') }}</button>
                        </form>
                    @endif
                </div>
            @endforeach
        </div>
        @if ($group === 'other')</details>@endif
    @endforeach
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
                // البحث أو التصفية يشمل «إضافات أخرى»: تُفتح إن كان فيها نتيجة
                const other = document.getElementById('adOther');
                if (other && (words.length || cat)) other.open = [...other.querySelectorAll('[data-addon]')].some((c) => !c.hidden);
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
