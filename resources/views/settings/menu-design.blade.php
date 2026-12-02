{{-- تصميم المنيو الإلكتروني (TAS-2963): قالب جاهز ثم تعديله، بمعاينة حية للجوال والكمبيوتر، للمنيو العام أو لفرع --}}
@php
    use App\Support\MenuDesign;
    use App\Support\CustomTheme;
    $d = $design;
    $locked = $branch && ! $custom;
    $sys = CustomTheme::DEFAULTS;
    $sysColor = ['bg' => 'background', 'card' => 'surface', 'text' => 'text', 'accent' => 'primary'];
    $seg = 'flex cursor-pointer items-center justify-center rounded-lg border border-slate-200 px-3 py-2 text-sm font-semibold has-[:checked]:border-slate-900 has-[:checked]:bg-slate-900 has-[:checked]:text-white dark:border-slate-700 dark:has-[:checked]:border-white dark:has-[:checked]:bg-white dark:has-[:checked]:text-slate-900';
    $opt = 'flex cursor-pointer items-start gap-3 rounded-xl border border-slate-200 p-3 has-[:checked]:border-slate-900 has-[:checked]:ring-1 has-[:checked]:ring-slate-900 dark:border-slate-800 dark:has-[:checked]:border-white dark:has-[:checked]:ring-white';
@endphp
<x-layouts.app :title="__('تصميم المنيو')">
    <x-slot:subtitle>{{ __('اختر قالبًا ثم عدّل الغلاف والألوان والخطوط وشكل الأقسام والأصناف، وشاهد النتيجة مباشرة على الجوال والكمبيوتر.') }}</x-slot:subtitle>
    <x-slot:actions>
        @if ($branches->isNotEmpty())
            <form method="GET" class="flex items-center gap-2">
                <label class="sr-only" for="dBranch">{{ __('المنيو') }}</label>
                <select id="dBranch" name="branch" class="input !py-1.5" onchange="this.form.submit()" data-design-target>
                    <option value="default" @selected(! $branch)>{{ __('تصميم المنيو العام') }}</option>
                    @foreach ($branches as $b)<option value="{{ $b->id }}" @selected($b->id === $branch?->id)>{{ $b->name }}</option>@endforeach
                </select>
            </form>
        @endif
        <a href="{{ route('menu-settings.index', $branch ? ['branch' => $branch->id] : []) }}" class="btn btn-ghost">{{ __('المنيو الإلكتروني') }}</a>
        @if ($preview)<a href="{{ $preview->menuUrl() }}" target="_blank" rel="noopener" class="btn btn-ghost border border-slate-300 dark:border-slate-700">{{ __('فتح المنيو') }} ↗</a>@endif
    </x-slot:actions>

    @if (! $preview)
        <div class="card text-center text-slate-500">{{ __('لا يوجد فرع نشاطه مطعم أو مقهى بعد. فعّل نشاط المطعم لفرع لتصمم منيوه.') }}</div>
    @else
    <div class="grid gap-6 xl:grid-cols-[minmax(0,1fr)_27rem]">
        <form method="POST" action="{{ route('menu-settings.design.save') }}" enctype="multipart/form-data" class="min-w-0 space-y-4" id="designForm" data-design-form>
            @csrf @method('PUT')
            <input type="hidden" name="branch" value="{{ $branch?->id ?? 'default' }}">

            @if ($branch)
                <section class="card space-y-3">
                    <h2 class="font-bold">{{ __('تصميم منيو «:b»', ['b' => $branch->name]) }}</h2>
                    <div class="grid gap-2 sm:grid-cols-2">
                        <label class="{{ $opt }}"><input type="radio" name="mode_follow" value="default" class="mt-1" @checked(! $custom) data-follow>
                            <span><b class="block">{{ __('يتبع تصميم المنيو العام') }}</b><span class="text-sm text-slate-500">{{ __('أي تعديل في التصميم العام يظهر في هذا الفرع.') }}</span></span></label>
                        <label class="{{ $opt }}"><input type="radio" name="mode_follow" value="custom" class="mt-1" @checked($custom) data-follow>
                            <span><b class="block">{{ __('تصميم خاص بالفرع') }}</b><span class="text-sm text-slate-500">{{ __('يبدأ من التصميم العام، وتعديله لا يغيّر الفروع الأخرى.') }}</span></span></label>
                    </div>
                </section>
            @elseif ($branches->count() > 1)
                <p class="rounded-xl border border-slate-200 px-4 py-3 text-sm text-slate-600 dark:border-slate-800 dark:text-slate-300">{{ __('يظهر هذا التصميم في منيو كل فرع ورموز طاولاته، إلا الفرع الذي له تصميم خاص. الفروع التي تتبعه: :b', ['b' => $following ? implode(__('، '), $following) : __('لا يوجد')]) }}</p>
            @endif

            <fieldset class="min-w-0 space-y-4 disabled:opacity-60" data-design-body @disabled($locked)>
                {{-- القوالب --}}
                <section class="card space-y-3">
                    <h2 class="font-bold">{{ __('القالب') }}</h2>
                    <p class="text-sm text-slate-500">{{ __('اختيار قالب يغيّر الألوان والخطوط والشكل، ويبقي صورة الغلاف ونصوصه. ثم عدّل ما تريد.') }}</p>
                    <div class="grid gap-3 sm:grid-cols-2 2xl:grid-cols-3" role="radiogroup">
                        @foreach (MenuDesign::TEMPLATES as $k => $name)
                            @php $pl = $presets[$k]['light']; $pd = $presets[$k]['dark']; @endphp
                            <label class="{{ $opt }}" data-template-card="{{ $k }}">
                                <input type="radio" name="template" required value="{{ $k }}" class="mt-1" @checked($d['template'] === $k) data-template>
                                <span class="min-w-0 flex-1">
                                    <span class="mb-2 flex gap-1" aria-hidden="true">
                                        @foreach (['bg', 'card', 'accent'] as $ck)<span class="size-5 rounded-full border border-slate-300 dark:border-slate-600" style="background: {{ ($presets[$k]['mode'] === 'dark' ? $pd : $pl)[$ck] ?? $sys[$presets[$k]['mode'] === 'dark' ? 'dark' : 'light'][$sysColor[$ck]] }}"></span>@endforeach
                                    </span>
                                    <b class="block">{{ __($name) }}</b>
                                    <span class="text-xs text-slate-500">{{ __(MenuDesign::TEMPLATE_HINTS[$k]) }}</span>
                                </span>
                            </label>
                        @endforeach
                    </div>
                </section>

                {{-- الغلاف --}}
                <section class="card space-y-3">
                    <div class="flex items-center gap-3">
                        <h2 class="flex-1 font-bold">{{ __('الغلاف') }}</h2>
                        <input type="hidden" name="cover[on]" value="0">
                        <label class="flex items-center gap-2 text-sm font-semibold"><input type="checkbox" name="cover[on]" value="1" @checked($d['cover']['on']) data-cover-on> {{ __('إظهار الغلاف') }}</label>
                    </div>
                    <div class="space-y-3" data-cover-fields>
                        <div class="grid gap-3 sm:grid-cols-2">
                            <div class="space-y-1.5">
                                <label class="label" for="cImage">{{ __('صورة الغلاف') }}</label>
                                @if ($media['image'])
                                    <div class="flex items-center gap-2" data-media="image"><img src="{{ $media['image'] }}" alt="" class="h-12 w-20 rounded-lg object-cover"><label class="flex items-center gap-1.5 text-sm"><input type="checkbox" name="cover_image_remove" value="1" data-remove="image"> {{ __('حذف') }}</label></div>
                                @endif
                                <input id="cImage" type="file" name="cover_image" accept="image/jpeg,image/png,image/webp" class="input" data-file="image">
                                <p class="text-xs text-slate-500">{{ __('JPG أو PNG أو WebP حتى :n ميجابايت، ويُفضَّل عرض 1600 بكسل.', ['n' => MenuDesign::IMAGE_KB / 1024]) }}</p>
                            </div>
                            <div class="space-y-1.5">
                                <label class="label" for="cVideo">{{ __('فيديو قصير (اختياري)') }}</label>
                                @if ($media['video'])
                                    <div class="flex items-center gap-2" data-media="video"><video src="{{ $media['video'] }}" muted class="h-12 w-20 rounded-lg object-cover"></video><label class="flex items-center gap-1.5 text-sm"><input type="checkbox" name="cover_video_remove" value="1" data-remove="video"> {{ __('حذف') }}</label></div>
                                @endif
                                <input id="cVideo" type="file" name="cover_video" accept="video/mp4,video/webm" class="input" data-file="video">
                                <p class="text-xs text-slate-500">{{ __('MP4 أو WebM حتى :n ميجابايت، يعمل بلا صوت ويتكرر. والصورة تظهر حتى يبدأ.', ['n' => MenuDesign::VIDEO_KB / 1024]) }}</p>
                            </div>
                        </div>
                        <input type="hidden" name="cover[logo]" value="0">
                        <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="cover[logo]" value="1" @checked($d['cover']['logo'])> {{ __('الشعار في وسط الغلاف') }}</label>
                        <div class="grid gap-3 sm:grid-cols-2">
                            <div><label class="label" for="cTitle">{{ __('الاسم على الغلاف') }}</label><input id="cTitle" name="cover[title]" class="input" maxlength="{{ MenuDesign::TEXT_MAX }}" value="{{ $d['cover']['title'] }}" placeholder="{{ auth()->user()->establishment->displayBrand() }}"></div>
                            <div><label class="label" for="cTitleEn">{{ __('الاسم بالإنجليزية') }}</label><input id="cTitleEn" name="cover[title_en]" class="input" dir="ltr" maxlength="{{ MenuDesign::TEXT_MAX }}" value="{{ $d['cover']['title_en'] }}"></div>
                            <div><label class="label" for="cLine">{{ __('العبارة') }}</label><input id="cLine" name="cover[tagline]" class="input" maxlength="{{ MenuDesign::TAGLINE_MAX }}" value="{{ $d['cover']['tagline'] }}" placeholder="{{ __('مثال: نكهات البيت منذ 1998') }}"></div>
                            <div><label class="label" for="cLineEn">{{ __('العبارة بالإنجليزية') }}</label><input id="cLineEn" name="cover[tagline_en]" class="input" dir="ltr" maxlength="{{ MenuDesign::TAGLINE_MAX }}" value="{{ $d['cover']['tagline_en'] }}"></div>
                        </div>
                        <div class="grid gap-3 sm:grid-cols-2">
                            <div><span class="label">{{ __('ارتفاع الغلاف') }}</span>
                                <div class="grid grid-cols-3 gap-2">@foreach (MenuDesign::COVER_HEIGHTS as $k => [$n])<label class="{{ $seg }}"><input type="radio" name="cover[height]" required value="{{ $k }}" class="sr-only" @checked($d['cover']['height'] === $k)>{{ __($n) }}</label>@endforeach</div></div>
                            <div><label class="label" for="cOverlay">{{ __('تعتيم الصورة') }} <span class="tabular-nums text-slate-500" data-overlay-out>{{ $d['cover']['overlay'] }}%</span></label>
                                <input id="cOverlay" type="range" name="cover[overlay]" required min="0" max="80" step="10" value="{{ $d['cover']['overlay'] }}" class="w-full" oninput="this.form.querySelector('[data-overlay-out]').textContent = this.value + '%'"></div>
                        </div>
                    </div>
                </section>

                {{-- الألوان والخطوط --}}
                <section class="card space-y-4">
                    <h2 class="font-bold">{{ __('الألوان والخطوط') }}</h2>
                    <div><span class="label">{{ __('وضع العرض') }}</span>
                        <div class="grid gap-2 sm:grid-cols-3">@foreach (MenuDesign::MODES as $k => $n)<label class="{{ $seg }}"><input type="radio" name="mode" required value="{{ $k }}" class="sr-only" @checked($d['mode'] === $k)>{{ __($n) }}</label>@endforeach</div></div>
                    <div class="grid gap-4 sm:grid-cols-2">
                        @foreach (['light' => __('الوضع الفاتح'), 'dark' => __('الوضع الداكن')] as $m => $mLabel)
                            <div class="space-y-2 rounded-xl border border-slate-200 p-3 dark:border-slate-800" data-colors="{{ $m }}">
                                <b class="block text-sm">{{ $mLabel }}</b>
                                @foreach (MenuDesign::COLORS as $k => $cLabel)
                                    <div class="flex min-h-9 items-center gap-3 text-sm" data-color-field>
                                        <span class="min-w-24 flex-1 text-slate-600 dark:text-slate-300">{{ __($cLabel) }}</span>
                                        <label class="flex items-center gap-1.5"><input type="checkbox" name="{{ $m }}[{{ $k }}_on]" value="1" @checked($d[$m][$k]) data-color-on> {{ __('مخصص') }}</label>
                                        <input type="color" name="{{ $m }}[{{ $k }}]" value="{{ $d[$m][$k] ?? $sys[$m][$sysColor[$k]] }}" class="h-8 w-12 cursor-pointer rounded-lg border border-slate-300 bg-white p-0.5 dark:border-slate-600 dark:bg-slate-900" aria-label="{{ $mLabel }}: {{ __($cLabel) }}" data-color-input @if (! $d[$m][$k]) hidden @endif>
                                        <span class="w-12 text-xs text-slate-400" data-color-auto @if ($d[$m][$k]) hidden @endif>{{ __('تلقائي') }}</span>
                                    </div>
                                @endforeach
                            </div>
                        @endforeach
                    </div>
                    <div class="grid gap-3 sm:grid-cols-2">
                        <div><label class="label" for="dFontHead">{{ __('خط العناوين') }}</label>
                            <select id="dFontHead" name="font_head" required class="input">@foreach (CustomTheme::FONTS as $k => [$n])<option value="{{ $k }}" @selected($d['font_head'] === $k)>{{ __($n) }}</option>@endforeach</select></div>
                        <div><label class="label" for="dFont">{{ __('خط النص') }}</label>
                            <select id="dFont" name="font" required class="input">@foreach (CustomTheme::FONTS as $k => [$n])<option value="{{ $k }}" @selected($d['font'] === $k)>{{ __($n) }}</option>@endforeach</select></div>
                        <div><span class="label">{{ __('زوايا البطاقات') }}</span>
                            <div class="grid grid-cols-5 gap-1.5">@foreach (MenuDesign::RADII as $k => [$n])<label class="{{ $seg }} !px-1"><input type="radio" name="radius" required value="{{ $k }}" class="sr-only" @checked($d['radius'] === $k)>{{ __($n) }}</label>@endforeach</div></div>
                        <div><span class="label">{{ __('ظل البطاقات') }}</span>
                            <div class="grid grid-cols-3 gap-1.5">@foreach (MenuDesign::SHADOWS as $k => [$n])<label class="{{ $seg }}"><input type="radio" name="shadow" required value="{{ $k }}" class="sr-only" @checked($d['shadow'] === $k)>{{ __($n) }}</label>@endforeach</div></div>
                    </div>
                </section>

                {{-- شكل الأقسام والأصناف --}}
                <section class="card space-y-4">
                    <h2 class="font-bold">{{ __('شكل الأقسام والأصناف') }}</h2>
                    <div><span class="label">{{ __('الأقسام') }}</span>
                        <div class="grid gap-2 sm:grid-cols-3">@foreach (MenuDesign::CATS as $k => $n)<label class="{{ $seg }}"><input type="radio" name="cats" required value="{{ $k }}" class="sr-only" @checked($d['cats'] === $k)>{{ __($n) }}</label>@endforeach</div>
                        <p class="mt-1 text-xs text-slate-500">{{ __('القائمة الجانبية تظهر على الشاشات الواسعة، وعلى الجوال شرائح أعلى القائمة.') }}</p></div>
                    <div><span class="label">{{ __('الصنف') }}</span>
                        <div class="grid gap-2 sm:grid-cols-2 2xl:grid-cols-4">@foreach (MenuDesign::ITEMS as $k => $n)<label class="{{ $seg }}"><input type="radio" name="items" required value="{{ $k }}" class="sr-only" @checked($d['items'] === $k)>{{ __($n) }}</label>@endforeach</div></div>
                    <div class="grid gap-4 sm:grid-cols-2">
                        <fieldset class="space-y-1.5"><legend class="label">{{ __('يظهر على الصنف') }}</legend>
                            @foreach (MenuDesign::SHOW as $k => $n)<input type="hidden" name="show[{{ $k }}]" value="0"><label class="flex items-center gap-2 text-sm"><input type="checkbox" name="show[{{ $k }}]" value="1" @checked($d['show'][$k])> {{ __($n) }}</label>@endforeach
                        </fieldset>
                        <fieldset class="space-y-1.5"><legend class="label">{{ __('الشارات') }}</legend>
                            @foreach (MenuDesign::BADGES as $k => $n)<input type="hidden" name="badges[{{ $k }}]" value="0"><label class="flex items-center gap-2 text-sm"><input type="checkbox" name="badges[{{ $k }}]" value="1" @checked($d['badges'][$k])> {{ __($n) }}</label>@endforeach
                            <p class="text-xs text-slate-500">{{ __('«جديد» و«حار» وغيرهما من وسوم الصنف في صفحته، و«الأكثر طلبًا» من مبيعات الفرع تلقائيًا.') }}</p>
                        </fieldset>
                    </div>
                </section>
            </fieldset>

            <div class="sticky bottom-0 z-10 -mx-1 flex flex-wrap items-center gap-2 border-t border-slate-200 bg-slate-50/95 px-1 py-3 backdrop-blur dark:border-slate-800 dark:bg-slate-950/95">
                <button class="btn btn-primary">{{ __('حفظ التصميم') }}</button>
                <button type="button" class="btn btn-ghost xl:hidden" onclick="document.getElementById('designPreview').scrollIntoView({behavior: 'smooth'})">{{ __('المعاينة') }}</button>
            </div>
        </form>

        {{-- المعاينة الحية: تتحدث مع كل تعديل قبل الحفظ --}}
        <aside id="designPreview" class="card space-y-3 xl:sticky xl:top-[calc(var(--stick2,0px)+1rem)] xl:self-start">
            <div class="flex flex-wrap items-center gap-2">
                <h2 class="flex-1 font-bold">{{ __('المعاينة') }}</h2>
                <div class="flex rounded-lg border border-slate-200 p-0.5 text-sm dark:border-slate-700" role="group" aria-label="{{ __('الجهاز') }}">
                    <button type="button" class="rounded-md px-2.5 py-1 font-semibold aria-pressed:bg-slate-900 aria-pressed:text-white dark:aria-pressed:bg-white dark:aria-pressed:text-slate-900" data-device="phone" aria-pressed="true">{{ __('جوال') }}</button>
                    <button type="button" class="rounded-md px-2.5 py-1 font-semibold aria-pressed:bg-slate-900 aria-pressed:text-white dark:aria-pressed:bg-white dark:aria-pressed:text-slate-900" data-device="desktop" aria-pressed="false">{{ __('كمبيوتر') }}</button>
                </div>
                <div class="flex rounded-lg border border-slate-200 p-0.5 text-sm dark:border-slate-700" role="group" aria-label="{{ __('اللغة') }}">
                    <button type="button" class="rounded-md px-2.5 py-1 font-semibold aria-pressed:bg-slate-900 aria-pressed:text-white dark:aria-pressed:bg-white dark:aria-pressed:text-slate-900" data-lang="ar" aria-pressed="{{ app()->getLocale() === 'ar' ? 'true' : 'false' }}">عربي</button>
                    <button type="button" class="rounded-md px-2.5 py-1 font-semibold aria-pressed:bg-slate-900 aria-pressed:text-white dark:aria-pressed:bg-white dark:aria-pressed:text-slate-900" data-lang="en" aria-pressed="{{ app()->getLocale() === 'en' ? 'true' : 'false' }}">EN</button>
                </div>
                <button type="button" class="rounded-lg border border-slate-200 px-2.5 py-1 text-sm dark:border-slate-700" data-preview-dark aria-pressed="false" aria-label="{{ __('معاينة الوضع الداكن') }}">◐</button>
            </div>
            <div class="relative overflow-hidden rounded-xl border border-slate-200 bg-slate-100 dark:border-slate-800 dark:bg-slate-900" data-frame-box>
                <iframe title="{{ __('معاينة المنيو') }}" class="origin-top-left bg-white rtl:origin-top-right" data-design-frame tabindex="-1"></iframe>
                <div class="pointer-events-none absolute inset-0 hidden place-items-center bg-white/50 text-sm font-semibold dark:bg-slate-900/50" data-frame-busy>{{ __('يتحدّث…') }}</div>
            </div>
            <p class="text-xs text-slate-500">{{ __('المعاينة من منيو «:b»، والطلب منها متوقف.', ['b' => $preview->name]) }}</p>
        </aside>
    </div>

    <script>
        (() => {
            const form = document.getElementById('designForm'), frame = document.querySelector('[data-design-frame]'), box = document.querySelector('[data-frame-box]');
            const PRESETS = @js($presets), URL_PREVIEW = @js(route('menu-settings.design.preview', [], false));
            const SIZES = {phone: [390, 780], desktop: [1280, 860]};
            let device = 'phone', lang = @js(app()->getLocale()), dark = false, timer = null, seq = 0;
            const files = {image: null, video: null};

            // الحجم: يُصغَّر الإطار ليملأ عرض المعاينة
            function fit() {
                const [w, h] = SIZES[device], scale = Math.min(1, box.clientWidth / w);
                Object.assign(frame.style, {width: w + 'px', height: h + 'px', transform: `scale(${scale})`});
                box.style.height = Math.round(h * scale) + 'px';
            }
            async function refresh() {
                const n = ++seq, fd = new FormData(form);
                fd.delete('cover_image'); fd.delete('cover_video'); fd.delete('_method'); fd.set('lang', lang);
                document.querySelector('[data-frame-busy]').classList.replace('hidden', 'grid');
                try {
                    const r = await fetch(URL_PREVIEW, {method: 'POST', body: fd, headers: {Accept: 'text/html'}});
                    if (n !== seq) return;
                    if (!r.ok) { const e = await r.json().catch(() => null); window.toast?.(e?.message || @js(__('تعذّرت المعاينة.')), 'error'); return; }
                    frame.srcdoc = await r.text();
                } finally { if (n === seq) document.querySelector('[data-frame-busy]').classList.replace('grid', 'hidden'); }
            }
            const later = () => { clearTimeout(timer); timer = setTimeout(refresh, 350); };
            // بعد التحميل: الوضع الداكن للمعاينة، والملف المختار قبل الحفظ يظهر في الغلاف
            frame.addEventListener('load', () => {
                const doc = frame.contentDocument; if (!doc) return;
                if (doc.body.dataset.menuDesign && form.querySelector('[name=mode]:checked')?.value === 'toggle') doc.documentElement.classList.toggle('dark', dark);
                const cover = doc.querySelector('[data-menu-cover]');
                if (cover && (files.image || files.video)) {
                    cover.querySelectorAll('video, img.md-bg').forEach(e => e.remove());
                    const el = doc.createElement(files.video ? 'video' : 'img');
                    if (files.video) Object.assign(el, {src: files.video, autoplay: true, muted: true, loop: true, playsInline: true}); else Object.assign(el, {src: files.image, className: 'md-bg'});
                    cover.prepend(el);
                    cover.classList.add('text-white'); cover.classList.remove('bg-brand-600', 'text-on-brand');
                }
                doc.querySelectorAll('a[href]').forEach(a => a.addEventListener('click', e => { if (!a.getAttribute('href').startsWith('#')) e.preventDefault(); }));
            });

            // حقول الألوان: «مخصص» يُظهر المنتقي، وإلا «تلقائي»
            const paintColor = f => { const on = f.querySelector('[data-color-on]').checked; f.querySelector('[data-color-input]').hidden = !on; f.querySelector('[data-color-auto]').hidden = on; };
            form.querySelectorAll('[data-color-field]').forEach(f => { paintColor(f); f.querySelector('[data-color-on]').addEventListener('change', () => paintColor(f)); });
            const paintCover = () => form.querySelector('[data-cover-fields]').classList.toggle('opacity-50', !form.querySelector('[data-cover-on]').checked);
            form.querySelector('[data-cover-on]').addEventListener('change', paintCover); paintCover();

            // القالب: يملأ الحقول بإعداداته، ونصوص الغلاف ووسائطه تبقى
            const set = (name, v) => form.querySelectorAll(`[name="${name}"]`).forEach(el => {
                if (el.type === 'radio') el.checked = el.value === String(v);
                else if (el.type === 'checkbox') el.checked = !!v;
                else if (el.type !== 'hidden') el.value = v;
            });
            form.querySelectorAll('[data-template]').forEach(r => r.addEventListener('change', () => {
                const p = PRESETS[r.value];
                ['mode', 'font', 'font_head', 'radius', 'shadow', 'cats', 'items'].forEach(k => set(k, p[k]));
                ['light', 'dark'].forEach(m => Object.entries(p[m]).forEach(([k, v]) => {
                    set(`${m}[${k}_on]`, v); if (v) set(`${m}[${k}]`, v);
                    paintColor(form.querySelector(`[name="${m}[${k}]"]`).closest('[data-color-field]'));
                }));
                ['on', 'logo', 'height', 'overlay'].forEach(k => set(`cover[${k}]`, p.cover[k]));
                form.querySelector('[data-overlay-out]').textContent = p.cover.overlay + '%';
                Object.entries(p.show).forEach(([k, v]) => set(`show[${k}]`, v));
                Object.entries(p.badges).forEach(([k, v]) => set(`badges[${k}]`, v));
                paintCover(); refresh();
            }));
            form.querySelectorAll('[data-file]').forEach(inp => inp.addEventListener('change', () => {
                const k = inp.dataset.file; if (files[k]) URL.revokeObjectURL(files[k]);
                files[k] = inp.files[0] ? URL.createObjectURL(inp.files[0]) : null;
                if (inp.files[0]) set('cover[on]', 1), paintCover();
                refresh();
            }));
            form.addEventListener('input', e => { if (!e.target.matches('[type=file]')) later(); });
            form.addEventListener('change', e => { if (!e.target.matches('[type=file], [data-template]')) later(); });
            form.querySelectorAll('[data-follow]').forEach(r => r.addEventListener('change', () => { form.querySelector('[data-design-body]').disabled = r.value === 'default' && r.checked; }));

            document.querySelectorAll('[data-device]').forEach(b => b.addEventListener('click', () => {
                device = b.dataset.device; document.querySelectorAll('[data-device]').forEach(x => x.setAttribute('aria-pressed', x === b)); fit();
            }));
            document.querySelectorAll('[data-lang]').forEach(b => b.addEventListener('click', () => {
                lang = b.dataset.lang; document.querySelectorAll('[data-lang]').forEach(x => x.setAttribute('aria-pressed', x === b)); refresh();
            }));
            document.querySelector('[data-preview-dark]').addEventListener('click', e => {
                dark = !dark; e.currentTarget.setAttribute('aria-pressed', dark);
                if (form.querySelector('[name=mode]:checked')?.value === 'toggle') frame.contentDocument?.documentElement.classList.toggle('dark', dark);
            });
            new ResizeObserver(fit).observe(box.parentElement); fit(); refresh();
        })();
    </script>
    @endif
</x-layouts.app>
