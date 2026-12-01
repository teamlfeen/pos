<x-layouts.app :title="__('تصميم المتجر').' — '.$store->name" :subtitle="__('رتّب أقسام الرئيسية وأظهرها أو أخفها، وأضف البنرات وشريط الإعلان، واختر الأصناف المميزة. الألوان والخط من «تخصيص المظهر».')">
    <x-slot:actions>
        <a href="{{ route('online-stores.index') }}" class="btn btn-ghost">{{ __('المتاجر') }}</a>
        @if (\App\Support\Addons::on(auth()->user()->establishment, 'online_store'))<a href="{{ route('appearance.index', ['surface' => 'store']) }}" class="btn btn-ghost">{{ __('الألوان والخط') }}</a>@endif
        <a href="{{ $store->url() }}" target="_blank" class="btn btn-ghost">{{ __('فتح المتجر') }} ↗</a>
    </x-slot:actions>

    @if ($errors->any())<div class="mb-4 rounded-xl bg-rose-50 p-3 text-sm text-rose-700 dark:bg-rose-950 dark:text-rose-300">{{ $errors->first() }}</div>@endif

    @php
        $tabs = ['home' => __('الرئيسية'), 'categories' => __('صف الأقسام'), 'footer' => __('التذييل'), 'nav' => __('شريط التنقل'), 'pages' => __('الصفحات')];
        $f = $design['footer'];
        $row = $design['catrow'];
    @endphp
    <div class="mb-5 flex gap-1 overflow-x-auto border-b border-slate-200 dark:border-slate-800" role="tablist" data-design-tabs>
        @foreach ($tabs as $k => $label)
            <button type="button" role="tab" id="tab-{{ $k }}" aria-controls="panel-{{ $k }}" aria-selected="{{ $tab === $k ? 'true' : 'false' }}" data-tab="{{ $k }}" class="-mb-px shrink-0 border-b-2 border-transparent px-4 py-2.5 text-sm font-medium text-slate-500 hover:text-slate-900 aria-selected:border-slate-900 aria-selected:text-slate-900 dark:hover:text-white dark:aria-selected:border-white dark:aria-selected:text-white">{{ $label }}</button>
        @endforeach
    </div>

    <form method="post" action="{{ route('online-stores.design.update', $store) }}" enctype="multipart/form-data" id="designForm">
        @csrf @method('PUT')
        <input type="hidden" name="tab" value="{{ $tab }}" data-tab-field>
        <div class="grid gap-5 lg:grid-cols-5" role="tabpanel" id="panel-home" aria-labelledby="tab-home" data-panel="home" @if ($tab !== 'home') hidden @endif>
        <div class="space-y-5 lg:col-span-3">
            <section class="card">
                <h2 class="text-base font-bold">{{ __('أقسام الرئيسية') }}</h2>
                <p class="mt-1 text-xs text-slate-500">{{ __('بالترتيب الذي تظهر به. غيّر العنوان أو اتركه فارغًا للعنوان الافتراضي.') }}</p>
                <ol id="sections" class="mt-3 divide-y divide-slate-100 rounded-xl border border-slate-200 dark:divide-slate-800 dark:border-slate-700">
                    @foreach ($design['sections'] as $i => $s)
                        <li class="flex flex-wrap items-center gap-3 p-3" data-key="{{ $s['key'] }}">
                            <input type="hidden" data-name="key" value="{{ $s['key'] }}">
                            <label class="flex min-w-36 items-center gap-2 text-sm font-medium"><input type="hidden" data-name="on" value="0"><input type="checkbox" data-name="on" value="1" @checked($s['on'])> {{ $s['default_title'] }}</label>
                            @if (! in_array($s['key'], ['announcement', 'banners'], true))
                                <input data-name="title" value="{{ $s['title'] !== $s['default_title'] ? $s['title'] : '' }}" class="input !w-auto flex-1 !py-1.5 text-sm" maxlength="60" placeholder="{{ $s['default_title'] }}" aria-label="{{ __('عنوان القسم') }}">
                            @else
                                <span class="flex-1"></span>
                            @endif
                            <span class="flex gap-1">
                                <button type="button" class="btn btn-ghost !px-2 !py-1" data-move="-1" aria-label="{{ __('أعلى') }}">↑</button>
                                <button type="button" class="btn btn-ghost !px-2 !py-1" data-move="1" aria-label="{{ __('أسفل') }}">↓</button>
                            </span>
                        </li>
                    @endforeach
                </ol>
            </section>

            <section class="card">
                <h2 class="text-base font-bold">{{ __('البنرات') }}</h2>
                <p class="mt-1 text-xs text-slate-500">{{ __('حتى :n بنرات تتبدّل تلقائيًا. المقاس المناسب 1600×600 بكسل (أو 16:9 للجوال).', ['n' => \App\Models\OnlineStore::MAX_BANNERS]) }}</p>
                <div id="banners" class="mt-3 space-y-3">
                    @foreach ($design['banners'] as $i => $b)
                        <div class="grid gap-3 rounded-xl border border-slate-200 p-3 sm:grid-cols-[10rem_1fr] dark:border-slate-700" data-banner>
                            <img src="{{ $store->bannerUrl($b['image']) }}" alt="" class="aspect-[16/9] w-full rounded-lg bg-slate-100 object-cover dark:bg-slate-800">
                            <div class="grid gap-2 sm:grid-cols-2">
                                <input type="hidden" name="banners[{{ $i }}][keep]" value="{{ basename($b['image']) }}">
                                <input name="banners[{{ $i }}][title]" value="{{ $b['title'] ?? '' }}" class="input !py-1.5 text-sm" maxlength="80" placeholder="{{ __('العنوان (اختياري)') }}" aria-label="{{ __('العنوان') }}">
                                <input name="banners[{{ $i }}][subtitle]" value="{{ $b['subtitle'] ?? '' }}" class="input !py-1.5 text-sm" maxlength="140" placeholder="{{ __('النص الفرعي (اختياري)') }}" aria-label="{{ __('النص الفرعي') }}">
                                <input name="banners[{{ $i }}][link]" value="{{ $b['link'] ?? '' }}" class="input !py-1.5 text-sm" dir="ltr" maxlength="300" placeholder="https://… {{ __('أو') }} /s/{{ $store->slug }}/products" aria-label="{{ __('الرابط') }}">
                                <label class="flex items-center gap-3 text-xs"><span class="btn btn-ghost !py-1 text-xs">{{ __('تغيير الصورة') }}<input type="file" name="banners[{{ $i }}][file]" accept="image/*" class="sr-only"></span>
                                    <span class="flex items-center gap-1"><input type="checkbox" name="banners[{{ $i }}][remove]" value="1"> {{ __('حذف') }}</span></label>
                            </div>
                        </div>
                    @endforeach
                </div>
                <button type="button" class="btn btn-ghost mt-3 !py-1.5 text-sm" id="addBanner">+ {{ __('بنر') }}</button>
            </section>

            <section class="card">
                <h2 class="text-base font-bold">{{ __('شريط الإعلان') }}</h2>
                <p class="mt-1 text-xs text-slate-500">{{ __('سطر أعلى كل صفحة بلون العلامة، مثل «توصيل مجاني فوق 200 ريال». يظهر حين يكون قسمه مفعّلًا.') }}</p>
                <div class="mt-3 grid gap-3 sm:grid-cols-2">
                    <div><label class="label" for="an-text">{{ __('النص') }}</label><input id="an-text" name="announcement_text" value="{{ old('announcement_text', $design['announcement']['text']) }}" class="input" maxlength="160"></div>
                    <div><label class="label" for="an-link">{{ __('الرابط (اختياري)') }}</label><input id="an-link" name="announcement_link" value="{{ old('announcement_link', $design['announcement']['link']) }}" class="input" dir="ltr" maxlength="300" placeholder="https://…"></div>
                </div>
            </section>
        </div>

        <div class="space-y-5 lg:col-span-2">
            <section class="card">
                <div class="flex items-center justify-between gap-2"><h2 class="text-base font-bold">{{ __('أصناف مميزة') }}</h2><span class="text-xs text-slate-500"><span id="featCount" class="tabular-nums">{{ count($design['featured']) }}</span> / {{ \App\Models\OnlineStore::MAX_FEATURED }}</span></div>
                <p class="mt-1 text-xs text-slate-500">{{ __('تظهر في قسم «أصناف مميزة» بترتيب اختيارها.') }}</p>
                <input id="featFilter" class="input mt-3 !py-1.5 text-sm" placeholder="{{ __('ابحث عن صنف…') }}" aria-label="{{ __('بحث') }}">
                <div class="mt-2 max-h-96 space-y-0.5 overflow-y-auto" id="featList">
                    @foreach ($products->sortBy(fn ($p) => ($i = array_search($p['id'], $design['featured'], true)) === false ? 999 : $i) as $p)
                        <label class="flex items-center gap-2 rounded-lg px-2 py-1.5 text-sm hover:bg-slate-50 dark:hover:bg-slate-800" data-name="{{ mb_strtolower($p['name']) }}"><input type="checkbox" name="featured[]" value="{{ $p['id'] }}" @checked(in_array($p['id'], $design['featured'], true))> {{ $p['name'] }}</label>
                    @endforeach
                </div>
            </section>
            <section class="card" data-branches-shown>
                <h2 class="text-base font-bold">{{ __('التوفر في الفروع') }}</h2>
                <p class="mt-1 text-xs text-slate-500">{{ __('الفروع التي تظهر في صفحة المنتج مع حالة توفره (متوفر، كمية محدودة، غير متوفر) دون كشف الكمية.') }}</p>
                <input type="hidden" name="branches_form" value="1">
                <div class="mt-3 space-y-1">
                    @foreach ($branches as $b)
                        <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="branches_shown[]" value="{{ $b->id }}" @checked(! in_array($b->id, $design['hidden_branches'], true))> {{ $b->name }}</label>
                    @endforeach
                </div>
            </section>
        </div>
        </div>

        @include('online-store-design-catrow')
        @include('online-store-design-footer')
        @include('online-store-design-nav')

        <div class="sticky bottom-4 mt-5 flex justify-end" data-save-bar @if ($tab === 'pages') hidden @endif><button class="btn btn-primary px-6 shadow-lg">{{ __('حفظ التصميم') }}</button></div>
    </form>

    @include('online-store-design-pages')

    <template id="bannerTpl">
        <div class="grid gap-3 rounded-xl border border-dashed border-slate-300 p-3 sm:grid-cols-[10rem_1fr] dark:border-slate-600" data-banner>
            <label class="flex aspect-[16/9] cursor-pointer items-center justify-center rounded-lg bg-slate-100 text-xs text-slate-500 dark:bg-slate-800"><img alt="" class="hidden h-full w-full rounded-lg object-cover"><span>{{ __('اختر صورة') }}</span><input type="file" data-n="file" accept="image/*" class="sr-only" required></label>
            <div class="grid gap-2 sm:grid-cols-2">
                <input data-n="title" class="input !py-1.5 text-sm" maxlength="80" placeholder="{{ __('العنوان (اختياري)') }}" aria-label="{{ __('العنوان') }}">
                <input data-n="subtitle" class="input !py-1.5 text-sm" maxlength="140" placeholder="{{ __('النص الفرعي (اختياري)') }}" aria-label="{{ __('النص الفرعي') }}">
                <input data-n="link" class="input !py-1.5 text-sm" dir="ltr" maxlength="300" placeholder="https://…" aria-label="{{ __('الرابط') }}">
                <button type="button" class="justify-self-start text-xs text-slate-500 underline" onclick="this.closest('[data-banner]').remove(); syncBanners()">{{ __('إلغاء') }}</button>
            </div>
        </div>
    </template>

    <script>
        // ترتيب الأقسام: الأسماء تُبنى عند الإرسال بالترتيب الظاهر
        const list = document.getElementById('sections');
        list.addEventListener('click', e => {
            const b = e.target.closest('[data-move]'); if (!b) return;
            const li = b.closest('li'), to = +b.dataset.move < 0 ? li.previousElementSibling : li.nextElementSibling?.nextElementSibling;
            if (+b.dataset.move < 0 && !to) return;
            list.insertBefore(li, to || null);
        });
        const MAXB = {{ \App\Models\OnlineStore::MAX_BANNERS }}, MAXF = {{ \App\Models\OnlineStore::MAX_FEATURED }};
        function syncBanners() { document.getElementById('addBanner').classList.toggle('hidden', document.querySelectorAll('[data-banner]').length >= MAXB); }
        document.getElementById('addBanner').onclick = () => {
            const el = document.getElementById('bannerTpl').content.firstElementChild.cloneNode(true);
            el.querySelector('input[type=file]').addEventListener('change', e => { const f = e.target.files[0]; if (!f) return; const img = el.querySelector('img'); img.src = URL.createObjectURL(f); img.classList.remove('hidden'); img.nextElementSibling.classList.add('hidden'); });
            document.getElementById('banners').append(el); syncBanners();
        };
        syncBanners();
        document.getElementById('featFilter').addEventListener('input', e => { const q = e.target.value.trim().toLowerCase(); document.querySelectorAll('#featList label').forEach(l => l.hidden = q && !l.dataset.name.includes(q)); });
        document.getElementById('featList').addEventListener('change', e => {
            const n = document.querySelectorAll('#featList input:checked').length;
            if (n > MAXF) { e.target.checked = false; window.toast(@js(__('الحد :n أصناف مميزة.', ['n' => \App\Models\OnlineStore::MAX_FEATURED])), 'warning'); }
            document.getElementById('featCount').textContent = document.querySelectorAll('#featList input:checked').length;
        });
        // التبويبات: الحالي في الرابط (?tab=) ليبقى بعد الحفظ
        document.querySelector('[data-design-tabs]').addEventListener('click', e => {
            const b = e.target.closest('[data-tab]'); if (!b) return;
            const k = b.dataset.tab;
            document.querySelectorAll('[data-tab]').forEach(t => t.setAttribute('aria-selected', t === b ? 'true' : 'false'));
            document.querySelectorAll('[data-panel]').forEach(p => p.hidden = p.dataset.panel !== k);
            document.querySelector('[data-save-bar]').hidden = k === 'pages';
            document.querySelector('[data-tab-field]').value = k;
            history.replaceState(null, '', '?tab=' + k);
        });
        document.getElementById('designForm').addEventListener('submit', () => {
            [...list.children].forEach((li, i) => li.querySelectorAll('[data-name]').forEach(el => el.name = `sections[${i}][${el.dataset.name}]`));
            document.querySelectorAll('#banners [data-banner]').forEach((b, i) => {
                b.querySelectorAll('[name^="banners["]').forEach(el => el.name = el.name.replace(/^banners\[\d+\]/, `banners[${i}]`));
                b.querySelectorAll('[data-n]').forEach(el => el.name = `banners[${i}][${el.dataset.n}]`);
            });
        });
    </script>
</x-layouts.app>
