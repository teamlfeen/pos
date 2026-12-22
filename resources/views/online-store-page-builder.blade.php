{{-- محرر صفحة المتجر بالأقسام (TAS-2837): الأقسام على اليمين، والمعاينة الفورية على الجوال أو سطح المكتب على اليسار --}}
@php
    $B = \App\Services\StorePageBlocks::class;
    $L = [
        'title' => __('العنوان'), 'text' => __('النص'), 'layout' => __('شكل الخط الزمني'), 'marker' => __('داخل الدائرة'), 'shape' => __('الشكل'), 'size' => __('الحجم'), 'line' => __('الخط بين الخطوات'), 'tone' => __('اللون'), 'tone_hex' => __('لون تختاره'), 'tag' => __('وسم فوق العنوان'), 'button' => __('نص الزر'), 'link' => __('رابط الزر'), 'image' => __('الصورة'), 'height' => __('الارتفاع'),
        'side' => __('مكان الصورة'), 'cols' => __('الأعمدة'), 'items' => __('العناصر'), 'icon' => __('الأيقونة'), 'q' => __('السؤال'), 'a' => __('الجواب'),
        'value' => __('الرقم'), 'label' => __('الوصف'), 'source' => __('المنتجات'), 'category' => __('القسم'), 'products' => __('اختر المنتجات'), 'limit' => __('العدد'),
        'tiers' => __('اعرض المستويات'), 'bg' => __('الخلفية'), 'bg_color' => __('لون الخلفية'), 'color' => __('لون النص'), 'align' => __('المحاذاة'), 'pad' => __('المسافات'),
        'addItem' => __('+ عنصر'), 'remove' => __('حذف'), 'up' => __('أعلى'), 'down' => __('أسفل'), 'copy' => __('نسخ'), 'edit' => __('تعديل'), 'hide' => __('إخفاء'),
        'upload' => __('اختر صورة'), 'uploading' => __('جارٍ الرفع…'), 'noImage' => __('بلا صورة'), 'cropTitle' => __('صورة القسم في الصفحة'), 'customColor' => __('لون مخصص'), 'search' => __('ابحث…'),
        'sideStart' => __('الصورة أولًا'), 'sideEnd' => __('الصورة ثانيًا'), 'none' => __('بلا'), 'empty' => __('لا أقسام بعد. أضف قسمًا لتبدأ.'),
        'richHint' => __('**نص عريض**، وسطر يبدأ بـ - قائمة، وسطر يبدأ بـ ## عنوان.'), 'linkHint' => __('اختر صفحة أو قسمًا، أو الصق رابطًا يبدأ بـ https://'),
        'loyaltyOff' => __('برنامج الولاء غير مفعّل، فلن يظهر هذا القسم لزوار المتجر.'), 'enHint' => __('تحرر الآن النصوص الإنجليزية، والفارغ منها يظهر بالعربية.'),
        'confirmRemove' => __('حذف هذا القسم؟'), 'uploadFail' => __('تعذّر رفع الصورة.'), 'unsaved' => __('لديك تعديلات لم تُحفظ.'), 'untitled' => __('بلا عنوان'),
        'chosen' => __(':n مختارة'),
        'ends_at' => __('ينتهي في (بتوقيت السعودية)'), 'after' => __('بعد الانتهاء'), 'ended' => __('رسالة الانتهاء'), 'product' => __('المنتج'), 'name' => __('الاسم'),
        'rating' => __('التقييم'), 'done' => __('رسالة بعد الاشتراك'), 'reviewsHint' => __('تظهر أحدث تقييمات المتجر المنشورة بأربع نجوم فأكثر.'),
        'stickyHint' => __('يبقى الشريط أسفل الشاشة طوال التمرير، وزره يضيف المنتج إلى السلة (أو يفتح صفحته إن كان له خيارات).'),
        'subscribeHint' => __('المشتركون يظهرون في «المشتركون» باسم هذه الصفحة.'), 'copied' => __('تم النسخ'),
    ];
    $shortUrl = \App\Services\StoreLanding::shortUrl($store, $page);
@endphp
<x-layouts.app :title="__('تصميم الصفحة').' — '.$page->title" :subtitle="__('رتّب أقسام الصفحة ولوّنها، وكل تعديل يظهر في المعاينة فورًا.')">
    <x-slot:actions>
        <a href="{{ route('online-stores.design', [$store, 'device' => 'general']) }}#h-pages" class="btn btn-ghost">{{ __('كل الصفحات') }}</a>
        @if ($page->is_active)<a href="{{ $page->url($store) }}" target="_blank" class="btn btn-ghost">{{ __('فتح الصفحة') }} ↗</a>@endif
    </x-slot:actions>

    @if ($errors->any())<div class="mb-4 rounded-xl bg-rose-50 p-3 text-sm text-rose-700 dark:bg-rose-950 dark:text-rose-300">{{ $errors->first() }}</div>@endif

    <form method="POST" action="{{ route('online-stores.pages.update', [$store, $page]) }}" id="pageForm" class="grid gap-4 xl:grid-cols-[minmax(0,30rem)_minmax(0,1fr)] 2xl:grid-cols-[minmax(0,34rem)_minmax(0,1fr)]" data-page-builder>
        @csrf @method('PUT')
        <input type="hidden" name="blocks" id="pgBlocks">
        <div class="flex min-w-0 flex-col gap-4">
            <section class="card grid gap-3 sm:grid-cols-2">
                <div><label class="label" for="pgTitle">{{ __('العنوان') }}</label><input id="pgTitle" name="title" class="input" required maxlength="120" value="{{ old('title', $page->title) }}"></div>
                <div><label class="label" for="pgTitleEn">{{ __('العنوان بالإنجليزية') }}</label><input id="pgTitleEn" name="title_en" class="input" dir="ltr" maxlength="120" value="{{ old('title_en', $page->title_en) }}"></div>
                <fieldset class="sm:col-span-2">
                    <legend class="label">{{ __('تظهر الصفحة في') }}</legend>
                    <div class="flex flex-wrap gap-2">
                        @foreach ($B::SHOW_IN as $k => $label)
                            <label class="inline-flex items-center gap-2 rounded-full border border-slate-200 px-3 py-1.5 text-sm has-[:checked]:border-slate-900 has-[:checked]:bg-slate-900 has-[:checked]:text-white dark:border-slate-700 dark:has-[:checked]:border-white dark:has-[:checked]:bg-white dark:has-[:checked]:text-slate-900"><input type="checkbox" name="show_in[]" value="{{ $k }}" class="sr-only" @checked($page->shownIn($k))>{{ __($label) }}</label>
                        @endforeach
                    </div>
                    <p class="mt-1 text-xs text-slate-500">{{ __('أو أضفها إلى مجموعات روابط التذييل من «التذييل».') }}</p>
                </fieldset>
                <div><label class="label" for="pgSort">{{ __('الترتيب') }}</label><input id="pgSort" name="sort" type="number" min="0" max="999" class="input" dir="ltr" value="{{ $page->sort }}"></div>
                <label class="flex items-center gap-2 self-end pb-2 text-sm"><input type="hidden" name="is_active" value="0"><input type="checkbox" name="is_active" value="1" @checked($page->is_active)> {{ __('منشورة') }}</label>
            </section>

            {{-- صفحة الهبوط (TAS-2977): بلا رأس وتذييل، والرابط القصير ومؤثره، وإحصاءات آخر 30 يومًا --}}
            <section class="card grid gap-3 sm:grid-cols-2" data-landing>
                <h2 class="text-base font-bold sm:col-span-2">{{ __('صفحة هبوط') }}</h2>
                <label class="flex items-start gap-2 text-sm sm:col-span-2"><input type="hidden" name="hide_chrome" value="0"><input type="checkbox" name="hide_chrome" value="1" class="mt-1" @checked($page->hide_chrome) data-hide-chrome>
                    <span>{{ __('إخفاء رأس المتجر وتذييله') }}<span class="block text-xs text-slate-500">{{ __('يبقى الزائر في الصفحة: يظهر الشعار والسلة فقط، بلا قائمة ولا روابط.') }}</span></span></label>
                <div class="sm:col-span-2">
                    <div class="label">{{ __('الرابط القصير') }}</div>
                    <div class="flex items-center gap-2">
                        <input class="input font-mono text-sm" dir="ltr" readonly value="{{ $shortUrl }}" data-short-url onclick="this.select()">
                        <button type="button" class="btn btn-ghost h-10 shrink-0 px-3 text-xs" data-copy-short>{{ __('نسخ') }}</button>
                    </div>
                    <p class="mt-1 text-xs text-slate-500">{{ __('شاركه في الإعلانات ورسائل واتساب، ويمكنك إضافة ‎?utm_source=… لتمييز الحملة.') }}</p>
                </div>
                @if ($influencers->isNotEmpty())
                    <div class="sm:col-span-2">
                        <label class="label" for="pgInfluencer">{{ __('المؤثر أو المسوّق') }}</label>
                        <select id="pgInfluencer" name="influencer_id" class="input">
                            <option value="">{{ __('بلا') }}</option>
                            @foreach ($influencers as $inf)<option value="{{ $inf->id }}" @selected($page->influencer_id === $inf->id)>{{ $inf->name }}@unless ($inf->is_active) ({{ __('موقوف') }})@endunless</option>@endforeach
                        </select>
                        <p class="mt-1 text-xs text-slate-500">{{ __('من يدخل بالرابط القصير تُحسب طلباته لهذا المؤثر كما لو دخل برابطه.') }}</p>
                    </div>
                @endif
                @if ($stats)
                    <dl class="grid grid-cols-2 gap-2 sm:col-span-2 sm:grid-cols-4" data-page-stats>
                        @foreach ([[__('الزيارات'), $stats['views']], [__('النقرات'), $stats['clicks']], [__('الطلبات'), $stats['orders']], [__('الاشتراكات'), $stats['converts']]] as [$label, $n])
                            <div class="rounded-xl bg-slate-50 p-3 dark:bg-slate-800/60"><dt class="text-xs text-slate-500">{{ $label }}</dt><dd class="mt-0.5 text-lg font-bold tabular-nums">{{ number_format($n) }}</dd></div>
                        @endforeach
                        <p class="text-xs text-slate-500 sm:col-span-4">{{ __('آخر 30 يومًا. الطلب يُحسب للصفحة إن زارها العميل خلال أسبوع قبله، والمبيعات منها :amount.', ['amount' => number_format($stats['sales'], 2)]) }}</p>
                    </dl>
                @endif
            </section>

            <section class="card">
                <div class="mb-3 flex flex-wrap items-center gap-2">
                    <h2 class="flex-1 text-base font-bold">{{ __('أقسام الصفحة') }}</h2>
                    <div class="inline-flex rounded-full border border-slate-200 p-0.5 text-xs dark:border-slate-700" role="group" aria-label="{{ __('لغة التحرير') }}" data-lang-switch>
                        <button type="button" class="rounded-full px-3 py-1 font-semibold" data-lang="ar">العربية</button>
                        <button type="button" class="rounded-full px-3 py-1 font-semibold" data-lang="en">English</button>
                    </div>
                </div>
                <p class="mb-3 hidden rounded-lg bg-slate-100 px-3 py-2 text-xs dark:bg-slate-800" data-en-hint>{{ $L['enHint'] }}</p>
                {{-- متغيرات تتحدث مع إعداد المتجر (TAS-3771): بدل كتابة طرق الدفع والشحن نصًا ثابتًا --}}
                <details class="mb-3 rounded-lg border border-slate-200 px-3 py-2 text-xs dark:border-slate-700" data-page-vars>
                    <summary class="cursor-pointer font-semibold">{{ __('متغيرات تتحدث وحدها') }}</summary>
                    <p class="mt-1.5 text-slate-500">{{ __('اكتبها في أي نص، فتُملأ عند العرض من إعداد متجرك الحالي. اضغط المتغير ليُدرج في الحقل الذي فيه المؤشر.') }}</p>
                    <div class="mt-2 flex flex-wrap gap-1.5">
                        @foreach (\App\Support\StorePageVars::editorList() as $v)
                            <button type="button" class="rounded-full border border-slate-200 px-2.5 py-1 font-mono hover:border-slate-900 dark:border-slate-700 dark:hover:border-slate-300" title="{{ $v['label'] }}" data-var-ar="{{ $v['ar'] }}" data-var-en="{{ $v['en'] }}">{{ $v['ar'] }}</button>
                        @endforeach
                    </div>
                </details>
                <ol class="flex flex-col gap-2" id="pgList" aria-live="polite"></ol>
                <button type="button" class="btn btn-ghost mt-3 w-full border border-dashed border-slate-300 dark:border-slate-700" onclick="document.getElementById('pgAdd').showModal()" data-add-block>+ {{ __('إضافة قسم') }}</button>
            </section>

            <div class="sticky bottom-0 z-10 -mx-1 flex items-center gap-2 bg-white/90 px-1 py-3 backdrop-blur dark:bg-slate-950/90">
                <button class="btn btn-primary flex-1" data-save>{{ __('حفظ الصفحة') }}</button>
                <span class="hidden text-xs text-slate-500" data-dirty>{{ __('تعديلات غير محفوظة') }}</span>
            </div>
        </div>

        <div class="min-w-0">
            <div class="card sticky top-[var(--stick,1rem)] p-3">
                <div class="mb-2 flex items-center gap-2">
                    <span class="flex-1 text-sm font-semibold">{{ __('المعاينة') }}</span>
                    <div class="inline-flex rounded-full border border-slate-200 p-0.5 text-xs dark:border-slate-700" role="group" aria-label="{{ __('الجهاز') }}" data-device-switch>
                        <button type="button" class="rounded-full px-3 py-1 font-semibold" data-device="mobile">{{ __('الجوال') }}</button>
                        <button type="button" class="rounded-full px-3 py-1 font-semibold" data-device="desktop">{{ __('سطح المكتب') }}</button>
                    </div>
                </div>
                <div class="flex justify-center overflow-hidden rounded-xl bg-slate-100 p-2 dark:bg-slate-900" data-preview-box>
                    <iframe name="pgPreview" id="pgPreview" title="{{ __('المعاينة') }}" class="h-[75vh] w-full max-w-none shrink-0 rounded-lg border-0 bg-white shadow dark:bg-slate-950"></iframe>
                </div>
            </div>
        </div>
    </form>

    {{-- المعاينة: نموذج مستقل يُرسل الأقسام قبل حفظها إلى الإطار --}}
    <form method="POST" action="{{ route('online-stores.pages.preview', $store) }}" target="pgPreview" id="pgPreviewForm" class="hidden">
        @csrf
        <input type="hidden" name="blocks"><input type="hidden" name="title"><input type="hidden" name="title_en"><input type="hidden" name="lang"><input type="hidden" name="hide_chrome">
    </form>

    <dialog id="pgAdd" class="m-auto w-[min(40rem,calc(100%-2rem))] rounded-2xl bg-white p-0 text-slate-900 shadow-2xl backdrop:bg-black/50 dark:bg-slate-900 dark:text-slate-100" aria-label="{{ __('إضافة قسم') }}">
        <div class="flex items-center justify-between border-b border-slate-200 px-5 py-3 dark:border-slate-800"><h2 class="font-bold">{{ __('إضافة قسم') }}</h2><button type="button" class="icon-btn" onclick="this.closest('dialog').close()" aria-label="{{ __('إغلاق') }}">✕</button></div>
        <div class="grid gap-2 p-4 sm:grid-cols-2">
            @foreach ($B::TYPES as $k => [$label, $hint])
                <button type="button" class="rounded-xl border border-slate-200 p-3 text-start hover:border-slate-900 dark:border-slate-700 dark:hover:border-white" data-add-type="{{ $k }}">
                    <span class="block text-sm font-semibold">{{ __($label) }}</span><span class="mt-0.5 block text-xs text-slate-500">{{ __($hint) }}</span>
                </button>
            @endforeach
        </div>
    </dialog>

    <script>
    (() => {
        const O = @json($options), L = @json($L), csrf = document.querySelector('meta[name="csrf-token"]').content;
        const uploadUrl = @json(route('online-stores.pages.image', $store));
        let blocks = @json($blocks), lang = 'ar', device = localStorage.pgDevice || 'mobile', open = blocks.length ? blocks[0].id : null, dirty = false, timer;
        const list = document.getElementById('pgList'), form = document.getElementById('pageForm'), pf = document.getElementById('pgPreviewForm'), frame = document.getElementById('pgPreview');
        const imgUrl = (p) => p ? O.base + '/pg/' + p.split('/').pop() : null;
        const rid = () => Math.random().toString(36).slice(2, 10).padEnd(8, '0');
        const T = ['text', 'textarea', 'rich']; // حقول مترجمة
        const opt = (o) => Object.entries(o);
        const F = {
            hero: [['title', 'text'], ['text', 'textarea'], ['button', 'text'], ['link', 'link'], ['image', 'image'], ['height', 'select', O.pads]],
            rich: [['title', 'text'], ['text', 'rich']],
            image_text: [['title', 'text'], ['text', 'rich'], ['button', 'text'], ['link', 'link'], ['image', 'image'], ['side', 'select', { start: L.sideStart, end: L.sideEnd }]],
            features: [['title', 'text'], ['text', 'textarea'], ['cols', 'select', { 2: '2', 3: '3', 4: '4' }], ['items', 'items', [['icon', 'icon'], ['title', 'text'], ['text', 'textarea']]]],
            steps: [['title', 'text'], ['text', 'textarea'], ['layout', 'select', O.tl.layout], ['marker', 'select', O.tl.marker], ['shape', 'select', O.tl.shape], ['size', 'select', O.tl.size],
                ['line', 'select', O.tl.line], ['tone', 'select', O.tl.tone], ['tone_hex', 'hex', null, b => b.tone === 'custom'],
                ['items', 'items', [['icon', 'icon'], ['tag', 'text'], ['title', 'text'], ['text', 'textarea'], ['link', 'link']]]],
            faq: [['title', 'text'], ['items', 'items', [['q', 'text'], ['a', 'textarea']]]],
            products: [['title', 'text'], ['source', 'select', O.sources], ['category', 'cat'], ['products', 'picked'], ['limit', 'select', { 4: '4', 8: '8', 12: '12' }], ['button', 'text'], ['link', 'link']],
            cta: [['title', 'text'], ['text', 'textarea'], ['button', 'text'], ['link', 'link']],
            stats: [['title', 'text'], ['items', 'items', [['value', 'plain'], ['label', 'text']]]],
            loyalty: [['title', 'text'], ['text', 'textarea'], ['tiers', 'check']],
            countdown: [['title', 'text'], ['text', 'textarea'], ['ends_at', 'datetime'], ['after', 'select', O.afterEnd], ['ended', 'text', null, b => b.after !== 'hide'], ['button', 'text'], ['link', 'link']],
            testimonials: [['title', 'text'], ['source', 'select', O.reviewSources], ['limit', 'select', { 3: '3', 6: '6', 9: '9' }, b => b.source === 'reviews'], ['hint', 'hint', L.reviewsHint, b => b.source === 'reviews'],
                ['items', 'items', [['text', 'textarea'], ['name', 'text'], ['rating', 'select', { 5: '★★★★★', 4: '★★★★', 3: '★★★' }]], b => b.source !== 'reviews']],
            sticky_buy: [['product', 'product'], ['text', 'text'], ['button', 'text'], ['hint', 'hint', L.stickyHint]],
            subscribe: [['title', 'text'], ['text', 'textarea'], ['button', 'text'], ['done', 'text'], ['hint', 'hint', L.subscribeHint]],
        };
        const fresh = (type) => {
            const b = { type, id: rid(), style: { bg: '', align: ['hero', 'cta'].includes(type) ? 'center' : 'start', pad: 'md' } };
            if (F[type].some(f => f[1] === 'items')) b.items = [{}];
            if (type === 'products') Object.assign(b, { source: 'best', limit: 4, products: [] });
            if (type === 'features') b.cols = 3;
            if (type === 'steps') Object.assign(b, { layout: 'auto', marker: 'icon_number', shape: 'circle', size: 'md', line: 'dashed', tone: 'brand' });
            if (type === 'hero') Object.assign(b, { height: 'md', style: { ...b.style, bg: 'soft' } });
            if (type === 'loyalty') b.tiers = true;
            if (['countdown', 'subscribe', 'testimonials'].includes(type)) b.style.align = 'center';
            if (type === 'countdown') { const d = new Date(Date.now() + 3 * 864e5); Object.assign(b, { ends_at: d.toISOString().slice(0, 10) + 'T23:59', after: 'message', style: { ...b.style, bg: 'dark' } }); }
            if (type === 'testimonials') Object.assign(b, { source: 'manual', limit: 3, items: [{ rating: 5 }] });
            return b;
        };
        const esc = (s) => String(s ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[c]);
        const key = (k, kind) => T.includes(kind) && lang === 'en' ? k + '_en' : k;
        const tx = (o, k) => (lang === 'en' && o?.[k + '_en']) || o?.[k];
        const summary = (b) => tx(b, 'title') || tx(b.items?.[0], 'title') || tx(b.items?.[0], 'q') || tx(b, 'text')?.slice(0, 40) || L.untitled;

        // حقل واحد: path = مسار القيمة داخل القسم (title، items.0.q…)
        function field(path, [k, kind, extra, when], obj) {
            if (when && ! when(obj)) return '';
            const name = key(k, kind), v = obj[name] ?? '', id = 'f' + path.replace(/\W/g, '_') + name;
            const label = `<label class="label" for="${id}">${esc(L[k] || k)}${T.includes(kind) && lang === 'en' ? ' (EN)' : ''}</label>`;
            const dir = lang === 'en' && T.includes(kind) ? 'dir="ltr"' : '';
            const data = `data-path="${path}" data-key="${name}"`;
            switch (kind) {
                case 'text': case 'plain': return `<div>${label}<input id="${id}" class="input" ${dir} ${data} value="${esc(v)}" maxlength="${k === 'button' ? 40 : 200}"></div>`;
                case 'textarea': return `<div class="sm:col-span-2">${label}<textarea id="${id}" class="input" rows="3" ${dir} ${data}>${esc(v)}</textarea></div>`;
                case 'rich': return `<div class="sm:col-span-2">${label}<textarea id="${id}" class="input font-mono text-sm" rows="7" ${dir} ${data}>${esc(v)}</textarea><p class="mt-1 text-xs text-slate-500">${esc(L.richHint)}</p></div>`;
                case 'link': return `<div>${label}<input id="${id}" class="input" dir="ltr" list="pgLinks" ${data} value="${esc(v)}" placeholder="/products"><p class="mt-1 text-xs text-slate-500">${esc(L.linkHint)}</p></div>`;
                case 'select': return `<div>${label}<select id="${id}" class="input" ${data}>${opt(extra).map(([o, t]) => `<option value="${o}" ${String(v) === String(o) ? 'selected' : ''}>${esc(t)}</option>`).join('')}</select></div>`;
                case 'hex': return `<div>${label}<input id="${id}" type="color" class="h-10 w-full cursor-pointer rounded-lg border border-slate-200 dark:border-slate-700" ${data} value="${esc(v || '#0f766e')}"></div>`;
                case 'datetime': return `<div>${label}<input id="${id}" type="datetime-local" class="input" dir="ltr" ${data} value="${esc(v)}"></div>`;
                case 'hint': return `<p class="rounded-lg bg-slate-100 px-3 py-2 text-xs text-slate-600 sm:col-span-2 dark:bg-slate-800 dark:text-slate-300">${esc(extra)}</p>`;
                case 'product': return `<div class="sm:col-span-2">${label}<select id="${id}" class="input" ${data}><option value="">—</option>${O.products.map(p => `<option value="${p.id}" ${v === p.id ? 'selected' : ''}>${esc(p.name)}</option>`).join('')}</select></div>`;
                case 'check': return `<label class="flex items-center gap-2 text-sm sm:col-span-2"><input type="checkbox" ${data} ${v ? 'checked' : ''}>${esc(L[k])}</label>`;
                case 'icon': {
                    const svg = O.icons.find(i => i.key === v)?.svg;
                    return `<div>${label}<div class="flex items-center gap-2"><span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-lg bg-slate-100 dark:bg-slate-800">${svg ? `<svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">${svg}</svg>` : ''}</span><select id="${id}" class="input" ${data}><option value="">${esc(L.none)}</option>${O.icons.map(i => `<option value="${i.key}" ${v === i.key ? 'selected' : ''}>${esc(i.label)}</option>`).join('')}</select></div></div>`;
                }
                case 'cat': return obj.source !== 'category' ? '' : `<div>${label}<select id="${id}" class="input" ${data}><option value="">—</option>${O.cats.map(c => `<option value="${c.id}" ${v === c.id ? 'selected' : ''}>${esc(c.name)}</option>`).join('')}</select></div>`;
                case 'picked': {
                    if (obj.source !== 'picked') return '';
                    const sel = obj.products || [];
                    return `<div class="sm:col-span-2">${label}<input type="search" class="input mb-1 h-9 text-sm" placeholder="${esc(L.search)}" data-filter-for="${id}"><select id="${id}" multiple size="6" class="input h-auto" ${data} data-multi>${O.products.map(p => `<option value="${p.id}" ${sel.includes(p.id) ? 'selected' : ''}>${esc(p.name)}</option>`).join('')}</select><p class="mt-1 text-xs text-slate-500">${esc(L.chosen.replace(':n', sel.length))} · Ctrl/⌘</p></div>`;
                }
                case 'image': {
                    const u = imgUrl(v);
                    return `<div class="sm:col-span-2">${label}<div class="flex items-center gap-3"><span class="flex h-16 w-24 shrink-0 items-center justify-center overflow-hidden rounded-lg bg-slate-100 text-xs text-slate-400 dark:bg-slate-800">${u ? `<img src="${u}" alt="" class="h-full w-full object-cover">` : esc(L.noImage)}</span><label class="btn btn-ghost h-9 cursor-pointer px-3 text-xs">${esc(L.upload)}<input type="file" accept="image/jpeg,image/png,image/webp" class="sr-only" ${data} data-upload data-crop="1600x900,1200x1200,1600x600,900x1200" data-crop-clear data-crop-title="${esc(L.cropTitle)}"></label>${u ? `<button type="button" class="text-xs text-rose-600 underline" data-clear="${path}" data-clear-key="${name}">${esc(L.remove)}</button>` : ''}</div></div>`;
                }
            }
            return '';
        }

        function styleFields(b, i) {
            const s = b.style, p = i + '.style';
            return `<div class="grid gap-3 rounded-xl bg-slate-50 p-3 sm:col-span-2 sm:grid-cols-2 dark:bg-slate-800/50">
                ${field(p, ['bg', 'select', O.bgs], s)}
                ${s.bg === 'custom' ? `<div><label class="label">${esc(L.bg_color)}</label><input type="color" class="h-10 w-full cursor-pointer rounded-lg border border-slate-200 dark:border-slate-700" data-path="${p}" data-key="bg_color" value="${s.bg_color || '#f1f5f9'}"></div>` : ''}
                <div><label class="label">${esc(L.color)}</label><div class="flex items-center gap-2"><label class="flex items-center gap-1.5 text-xs"><input type="checkbox" data-color-toggle="${i}" ${s.color ? 'checked' : ''}>${esc(L.customColor)}</label>${s.color ? `<input type="color" class="h-9 w-16 cursor-pointer rounded-lg border border-slate-200 dark:border-slate-700" data-path="${p}" data-key="color" value="${s.color}">` : ''}</div></div>
                ${field(p, ['align', 'select', O.aligns], s)}
                ${field(p, ['pad', 'select', O.pads], s)}
            </div>`;
        }

        function render() {
            list.innerHTML = blocks.length ? '' : `<li class="rounded-xl border border-dashed border-slate-300 p-6 text-center text-sm text-slate-500 dark:border-slate-700">${esc(L.empty)}</li>`;
            blocks.forEach((b, i) => {
                const isOpen = open === b.id, li = document.createElement('li');
                li.className = 'rounded-xl border ' + (isOpen ? 'border-slate-900 dark:border-white' : 'border-slate-200 dark:border-slate-700');
                li.dataset.blockRow = b.id;
                const items = F[b.type].find(f => f[1] === 'items' && (! f[3] || f[3](b)));
                li.innerHTML = `<div class="flex items-center gap-1 p-2">
                        <button type="button" class="flex min-w-0 flex-1 items-center gap-2 rounded-lg px-2 py-1 text-start" data-toggle="${b.id}" aria-expanded="${isOpen}">
                            <span class="flex h-6 w-6 shrink-0 items-center justify-center rounded-full bg-slate-100 text-xs font-bold tabular-nums dark:bg-slate-800">${i + 1}</span>
                            <span class="min-w-0"><span class="block text-sm font-semibold">${esc(O.types[b.type][0])}</span><span class="block truncate text-xs text-slate-500">${esc(summary(b))}</span></span>
                        </button>
                        <button type="button" class="icon-btn h-8 w-8" data-move="${i},-1" aria-label="${esc(L.up)}" ${i ? '' : 'disabled'}>↑</button>
                        <button type="button" class="icon-btn h-8 w-8" data-move="${i},1" aria-label="${esc(L.down)}" ${i < blocks.length - 1 ? '' : 'disabled'}>↓</button>
                        <button type="button" class="icon-btn h-8 w-8" data-copy="${i}" aria-label="${esc(L.copy)}" title="${esc(L.copy)}">⧉</button>
                        <button type="button" class="icon-btn h-8 w-8 text-rose-600" data-remove="${i}" aria-label="${esc(L.remove)}" title="${esc(L.remove)}">✕</button>
                    </div>` + (isOpen ? `<div class="grid gap-3 border-t border-slate-200 p-3 sm:grid-cols-2 dark:border-slate-700">
                        ${b.type === 'loyalty' && ! O.loyalty ? `<p class="rounded-lg bg-amber-50 px-3 py-2 text-xs text-amber-800 sm:col-span-2 dark:bg-amber-950 dark:text-amber-200">${esc(L.loyaltyOff)}</p>` : ''}
                        ${F[b.type].filter(f => f[1] !== 'items').map(f => field(String(i), f, b)).join('')}
                        ${items ? `<div class="sm:col-span-2"><div class="label">${esc(L.items)}</div><ol class="flex flex-col gap-2">${(b.items || []).map((it, j) => `<li class="grid gap-2 rounded-lg border border-slate-200 p-2 sm:grid-cols-2 dark:border-slate-700">${items[2].map(f => field(i + '.items.' + j, f, it)).join('')}<div class="flex gap-3 text-xs sm:col-span-2">${j ? `<button type="button" class="underline" data-item-move="${i},${j},-1">${esc(L.up)}</button>` : ''}<button type="button" class="text-rose-600 underline" data-item-remove="${i},${j}">${esc(L.remove)}</button></div></li>`).join('')}</ol>${(b.items || []).length < 12 ? `<button type="button" class="btn btn-ghost mt-2 h-8 px-3 text-xs" data-item-add="${i}">${esc(L.addItem)}</button>` : ''}</div>` : ''}
                        ${styleFields(b, i)}
                    </div>` : '');
                list.append(li);
            });
        }

        const target = (path) => path.split('.').reduce((o, k) => o[k], blocks);
        const changed = (now = false) => {
            dirty = true; document.querySelector('[data-dirty]').classList.remove('hidden');
            clearTimeout(timer); timer = setTimeout(preview, now ? 0 : 450);
        };
        function preview() {
            pf.elements.blocks.value = JSON.stringify(blocks);
            pf.elements.title.value = form.elements.title.value; pf.elements.title_en.value = form.elements.title_en.value; pf.elements.lang.value = lang; pf.elements.hide_chrome.value = form.querySelector('[data-hide-chrome]').checked ? 1 : 0;
            const y = frame.contentWindow?.scrollY || 0;
            frame.onload = () => { try { frame.contentWindow.scrollTo(0, y); } catch (e) {} };
            pf.submit();
        }

        list.addEventListener('input', (e) => {
            const el = e.target, path = el.dataset.path;
            if (el.dataset.filterFor) { const q = el.value.trim().toLowerCase(); [...document.getElementById(el.dataset.filterFor).options].forEach(o => o.hidden = q && ! o.text.toLowerCase().includes(q)); return; }
            if (path === undefined || el.dataset.upload !== undefined) return;
            const obj = target(path);
            obj[el.dataset.key] = el.dataset.multi !== undefined ? [...el.selectedOptions].map(o => o.value) : el.type === 'checkbox' ? el.checked : el.value;
            // حقول تغيّر شكل المحرر نفسه (الخلفية المخصصة، ومصدر المنتجات، والأيقونة)
            if (['bg', 'source', 'icon', 'after', 'tone'].includes(el.dataset.key) || el.dataset.multi !== undefined) { render(); }
            else if (['title', 'title_en', 'q', 'q_en'].includes(el.dataset.key)) { const s = list.querySelector(`[data-block-row="${blocks[+path.split('.')[0]].id}"] [data-toggle] span span:last-child`); if (s) s.textContent = summary(blocks[+path.split('.')[0]]); }
            changed();
        });
        // إدراج متغير في آخر حقل نص كان فيه المؤشر، وإلا نسخه (TAS-3771)
        let lastField = null;
        list.addEventListener('focusin', (e) => { if (e.target.matches('input.input:not([type]), textarea') && e.target.dataset.path !== undefined) lastField = e.target; });
        const varsBox = document.querySelector('[data-page-vars]');
        const varLabels = () => varsBox.querySelectorAll('[data-var-ar]').forEach(b => b.textContent = lang === 'en' ? b.dataset.varEn : b.dataset.varAr);
        varsBox.addEventListener('click', (e) => {
            const b = e.target.closest('[data-var-ar]'); if (! b) return;
            const token = lang === 'en' ? b.dataset.varEn : b.dataset.varAr;
            if (! lastField || ! lastField.isConnected) { navigator.clipboard?.writeText(token); window.toast?.(L.copied, 'success'); return; }
            const el = lastField, at = el.selectionStart ?? el.value.length, end = el.selectionEnd ?? at;
            el.value = el.value.slice(0, at) + token + el.value.slice(end);
            el.focus(); el.setSelectionRange(at + token.length, at + token.length);
            el.dispatchEvent(new Event('input', { bubbles: true }));
        });
        list.addEventListener('change', async (e) => {
            const el = e.target;
            if (el.dataset.colorToggle !== undefined) { const s = blocks[+el.dataset.colorToggle].style; s.color = el.checked ? (s.color || '#111827') : null; render(); changed(); return; }
            if (el.dataset.upload === undefined || ! el.files[0]) return;
            const fd = new FormData(); fd.append('image', el.files[0]);
            el.closest('label').firstChild.textContent = L.uploading;
            const r = await fetch(uploadUrl, { method: 'POST', body: fd, headers: { 'X-CSRF-TOKEN': csrf, Accept: 'application/json' } });
            if (! r.ok) { window.toast ? window.toast(L.uploadFail, 'error') : alert(L.uploadFail); render(); return; }
            target(el.dataset.path)[el.dataset.key] = (await r.json()).path;
            render(); changed(true);
        });
        list.addEventListener('click', (e) => {
            const b = e.target.closest('button');
            if (! b) return;
            const d = b.dataset;
            if (d.toggle) { open = open === d.toggle ? null : d.toggle; render(); return; }
            if (d.move) { const [i, s] = d.move.split(',').map(Number); [blocks[i], blocks[i + s]] = [blocks[i + s], blocks[i]]; }
            else if (d.copy) { const i = +d.copy, c = JSON.parse(JSON.stringify(blocks[i])); c.id = rid(); blocks.splice(i + 1, 0, c); open = c.id; }
            else if (d.remove) { if (! confirm(L.confirmRemove)) return; blocks.splice(+d.remove, 1); }
            else if (d.itemAdd) { (blocks[+d.itemAdd].items ||= []).push({}); }
            else if (d.itemRemove) { const [i, j] = d.itemRemove.split(',').map(Number); blocks[i].items.splice(j, 1); }
            else if (d.itemMove) { const [i, j, s] = d.itemMove.split(',').map(Number), it = blocks[i].items; [it[j], it[j + s]] = [it[j + s], it[j]]; }
            else if (d.clear) { target(d.clear)[d.clearKey] = null; }
            else return;
            render(); changed(true);
        });
        document.querySelectorAll('[data-add-type]').forEach(btn => btn.addEventListener('click', () => {
            const b = fresh(btn.dataset.addType); blocks.push(b); open = b.id;
            document.getElementById('pgAdd').close(); render(); changed(true);
            list.querySelector(`[data-block-row="${b.id}"]`)?.scrollIntoView({ block: 'center', behavior: 'smooth' });
        }));
        // النقر على قسم في المعاينة يفتحه في المحرر
        addEventListener('message', (e) => {
            if (e.origin !== location.origin || ! e.data?.pageBlock || ! blocks.some(b => b.id === e.data.pageBlock)) return;
            open = e.data.pageBlock; render();
            list.querySelector(`[data-block-row="${open}"]`)?.scrollIntoView({ block: 'start', behavior: 'smooth' });
        });
        const seg = (sel, attr, value) => document.querySelectorAll(`${sel} [${attr}]`).forEach(b => {
            const on = b.getAttribute(attr) === value;
            b.classList.toggle('bg-slate-900', on); b.classList.toggle('text-white', on); b.classList.toggle('dark:bg-white', on); b.classList.toggle('dark:text-slate-900', on); b.setAttribute('aria-pressed', on);
        });
        // سطح المكتب يُعرض بعرض 1280 حقيقي ثم يُصغَّر ليسع الإطار، فيظهر تخطيط الشاشة الكبيرة لا تخطيط الجوال
        const box = document.querySelector('[data-preview-box]');
        const fit = () => {
            const h = innerHeight * 0.75;
            if (device === 'mobile') { Object.assign(frame.style, { width: '390px', height: h + 'px', transform: '', marginBottom: '' }); return; }
            const k = Math.min(1, (box.clientWidth - 16) / 1280);
            Object.assign(frame.style, { width: '1280px', height: h / k + 'px', transform: `scale(${k})`, transformOrigin: document.dir === 'rtl' ? 'top right' : 'top left', marginBottom: (h - h / k) + 'px' });
            box.style.justifyContent = k < 1 ? 'flex-start' : 'center';
        };
        addEventListener('resize', fit);
        const setDevice = (d) => { device = d; localStorage.pgDevice = d; fit(); seg('[data-device-switch]', 'data-device', d); };
        const setLang = (l) => { lang = l; seg('[data-lang-switch]', 'data-lang', l); document.querySelector('[data-en-hint]').classList.toggle('hidden', l !== 'en'); varLabels(); render(); preview(); };
        document.querySelectorAll('[data-device]').forEach(b => b.addEventListener('click', () => setDevice(b.dataset.device)));
        document.querySelectorAll('[data-lang]').forEach(b => b.addEventListener('click', () => setLang(b.dataset.lang)));
        form.elements.title.addEventListener('input', () => changed()); form.elements.title_en.addEventListener('input', () => changed());
        document.querySelector('[data-copy-short]')?.addEventListener('click', () => navigator.clipboard?.writeText(document.querySelector('[data-short-url]').value).then(() => window.toast?.(L.copied, 'success')));
        form.querySelectorAll('[name="show_in[]"], [name="is_active"], [name="sort"], [name="hide_chrome"], [name="influencer_id"]').forEach(el => el.addEventListener('change', () => { dirty = true; document.querySelector('[data-dirty]').classList.remove('hidden'); el.name === 'hide_chrome' && preview(); }));
        form.addEventListener('submit', () => { document.getElementById('pgBlocks').value = JSON.stringify(blocks); dirty = false; });
        addEventListener('beforeunload', (e) => { if (dirty) { e.preventDefault(); e.returnValue = L.unsaved; } });

        const dl = document.createElement('datalist'); dl.id = 'pgLinks';
        dl.innerHTML = O.links.map(([v, t]) => `<option value="${esc(v)}">${esc(t)}</option>`).join('');
        document.body.append(dl);
        setDevice(device); seg('[data-lang-switch]', 'data-lang', lang); render(); preview();
    })();
    </script>
</x-layouts.app>
