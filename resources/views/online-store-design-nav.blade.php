{{-- تصميم المتجر ← شريط التنقل (TAS-2804): شريط ثابت أسفل شاشة الجوال، يرتب التاجر عناصره ويسميها ويختار أيقوناتها وشكله --}}
@php
    $S = \App\Models\OnlineStore::class;
    $nav = $design['bottomnav'];
@endphp
<div class="grid gap-5 lg:grid-cols-5" role="tabpanel" id="panel-nav" aria-labelledby="tab-nav" data-panel="nav" @if ($tab !== 'nav') hidden @endif>
    <input type="hidden" name="bnav_form" value="1">
    <section class="card space-y-4 lg:col-span-2">
        <div>
            <h2 class="text-base font-bold">{{ __('شريط التنقل السفلي') }}</h2>
            <p class="mt-1 text-xs text-slate-500">{{ __('يظهر ثابتًا أسفل الشاشة في الجوال والأجهزة اللوحية، والعنصر النشط بلون متجرك. يرتفع فوقه زر واتساب وزر الإضافة للسلة.') }}</p>
        </div>
        <label class="flex items-center gap-2 text-sm font-medium"><input type="hidden" name="bnav[on]" value="0"><input type="checkbox" name="bnav[on]" value="1" @checked($nav['on']) data-bnav-on> {{ __('إظهار الشريط') }}</label>
        <fieldset>
            <legend class="label">{{ __('الشكل') }}</legend>
            <div class="flex flex-wrap gap-2">
                @foreach ($S::NAV_STYLES as $k => $l)
                    <label class="chip"><input type="radio" name="bnav[style]" value="{{ $k }}" class="sr-only" @checked($nav['style'] === $k)>{{ __($l) }}</label>
                @endforeach
            </div>
        </fieldset>
        <label class="flex items-center gap-2 text-sm"><input type="hidden" name="bnav[labels]" value="0"><input type="checkbox" name="bnav[labels]" value="1" @checked($nav['labels'])> {{ __('الأسماء تحت الأيقونات') }}</label>
    </section>

    <section class="card lg:col-span-3">
        <div class="flex items-center justify-between gap-2"><h2 class="text-base font-bold">{{ __('العناصر') }}</h2><span class="text-xs text-slate-500"><span data-bnav-count class="tabular-nums">{{ collect($nav['items'])->where('on')->count() }}</span> / {{ $S::MAX_NAV_ITEMS }}</span></div>
        <p class="mt-1 text-xs text-slate-500">{{ __('بالترتيب الذي تظهر به من البداية. اختر حتى :n عناصر، واترك الاسم فارغًا للاسم الافتراضي.', ['n' => $S::MAX_NAV_ITEMS]) }}</p>
        <ol id="bnavItems" class="mt-3 divide-y divide-slate-100 rounded-xl border border-slate-200 dark:divide-slate-800 dark:border-slate-700">
            @foreach ($nav['items'] as $i => $it)
                <li class="flex flex-wrap items-center gap-2 p-2.5" data-bnav-row="{{ $it['key'] }}">
                    <input type="hidden" data-bn="key" name="bnav[items][{{ $i }}][key]" value="{{ $it['key'] }}">
                    <input type="hidden" data-bn="icon" name="bnav[items][{{ $i }}][icon]" value="{{ $it['icon'] }}">
                    <label class="flex items-center gap-2"><input type="hidden" data-bn="on" name="bnav[items][{{ $i }}][on]" value="0"><input type="checkbox" data-bn="on" name="bnav[items][{{ $i }}][on]" value="1" @checked($it['on']) aria-label="{{ __('إظهار :item', ['item' => __($S::NAV_ITEMS[$it['key']]['label'])]) }}"></label>
                    {{-- الأيقونة: قائمة صغيرة بكل الأيقونات --}}
                    <details class="relative" data-icon-pick>
                        <summary class="grid size-9 cursor-pointer list-none place-items-center rounded-lg border border-slate-200 hover:bg-slate-50 dark:border-slate-700 dark:hover:bg-slate-800 [&::-webkit-details-marker]:hidden" aria-label="{{ __('الأيقونة') }}" data-icon-now>@include('store.nav-icon', ['icon' => $it['icon'], 'class' => 'h-5 w-5'])</summary>
                        <div class="absolute start-0 top-full z-20 mt-1 grid w-56 grid-cols-5 gap-1 rounded-xl border border-slate-200 bg-white p-2 shadow-xl dark:border-slate-700 dark:bg-slate-900">
                            @foreach ($S::NAV_ICONS as $ic)
                                <button type="button" data-icon="{{ $ic }}" aria-pressed="{{ $ic === $it['icon'] ? 'true' : 'false' }}" aria-label="{{ $ic }}" class="grid size-9 place-items-center rounded-lg hover:bg-slate-100 aria-pressed:bg-slate-900 aria-pressed:text-white dark:hover:bg-slate-800 dark:aria-pressed:bg-white dark:aria-pressed:text-slate-900">@include('store.nav-icon', ['icon' => $ic, 'class' => 'h-5 w-5'])</button>
                            @endforeach
                        </div>
                    </details>
                    <span class="w-20 shrink-0 text-sm font-medium">{{ __($S::NAV_ITEMS[$it['key']]['label']) }}</span>
                    <input data-bn="label" name="bnav[items][{{ $i }}][label]" value="{{ $it['label'] }}" class="input min-w-0 flex-1 !py-1.5 text-sm" dir="rtl" lang="ar" maxlength="20" placeholder="{{ $S::NAV_ITEMS[$it['key']]['label'] }}" aria-label="{{ __('الاسم') }}">
                    <input data-bn="label_en" name="bnav[items][{{ $i }}][label_en]" value="{{ $it['label_en'] }}" class="input min-w-0 flex-1 !py-1.5 text-sm" dir="ltr" maxlength="20" placeholder="{{ __($S::NAV_ITEMS[$it['key']]['label'], [], 'en') }}" aria-label="{{ __('الاسم بالإنجليزية') }}">
                    <span class="flex shrink-0 gap-0.5">
                        <button type="button" class="icon-btn !min-w-8 !h-8" data-bn-move="-1" aria-label="{{ __('أعلى') }}">↑</button>
                        <button type="button" class="icon-btn !min-w-8 !h-8" data-bn-move="1" aria-label="{{ __('أسفل') }}">↓</button>
                    </span>
                </li>
            @endforeach
        </ol>
        <p class="mt-2 text-xs text-slate-500">{{ __('الأقسام تفتح قائمة الأقسام، والبحث يفتح نافذة البحث. لا يظهر عنصر لا يناسب متجرك، مثل الحساب حين يكون الدخول متوقفًا أو الفروع بلا خريطة.') }}</p>
    </section>
</div>
<script>
    (() => {
        const list = document.getElementById('bnavItems'), MAX = {{ $S::MAX_NAV_ITEMS }};
        const count = () => list.querySelectorAll('input[type=checkbox][data-bn=on]:checked').length;
        list.addEventListener('click', (e) => {
            const mv = e.target.closest('[data-bn-move]');
            if (mv) {
                const li = mv.closest('li'), up = +mv.dataset.bnMove < 0;
                const to = up ? li.previousElementSibling : li.nextElementSibling?.nextElementSibling;
                if (up && !to) return;
                list.insertBefore(li, to || null);
                return;
            }
            const ic = e.target.closest('[data-icon]');
            if (ic) {
                const li = ic.closest('li'), d = ic.closest('details');
                li.querySelector('[data-bn=icon]').value = ic.dataset.icon;
                d.querySelectorAll('[data-icon]').forEach((b) => b.setAttribute('aria-pressed', b === ic ? 'true' : 'false'));
                d.querySelector('[data-icon-now]').innerHTML = ic.innerHTML;
                d.removeAttribute('open');
            }
        });
        list.addEventListener('change', (e) => {
            if (e.target.matches('input[type=checkbox]') && e.target.checked && count() > MAX) {
                e.target.checked = false;
                window.toast(@js(__('الحد :n عناصر في الشريط.', ['n' => $S::MAX_NAV_ITEMS])), 'warning');
            }
            document.querySelector('[data-bnav-count]').textContent = count();
        });
        document.addEventListener('click', (e) => list.querySelectorAll('details[open]').forEach((d) => d.contains(e.target) || d.removeAttribute('open')));
        // الأسماء تُبنى عند الإرسال بالترتيب الظاهر
        document.getElementById('designForm').addEventListener('submit', () => {
            [...list.children].forEach((li, i) => li.querySelectorAll('[data-bn]').forEach((el) => el.name = `bnav[items][${i}][${el.dataset.bn}]`));
        });
    })();
</script>
