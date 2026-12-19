{{-- تصميم شاشة العميل (TAS-3478): قالب ولون ونصوص وشرائح وما يظهر، للمنشأة أو لفرع، بمعاينة حية لكل حالة --}}
@php
    use App\Support\CustomerScreenDesign as CSD;
    $d = $design;
    $locked = $branch && ! $custom;
    $opt = 'flex cursor-pointer items-start gap-3 rounded-xl border border-slate-200 p-3 has-[:checked]:border-slate-900 has-[:checked]:ring-1 has-[:checked]:ring-slate-900 dark:border-slate-800 dark:has-[:checked]:border-white dark:has-[:checked]:ring-white';
    $seg = 'rounded-md px-2.5 py-1 font-semibold aria-pressed:bg-slate-900 aria-pressed:text-white dark:aria-pressed:bg-white dark:aria-pressed:text-slate-900';
    // شكل مصغّر لكل قالب: لون الرأس ولون الجسم
    $swatch = ['auto' => ['bg-white', 'bg-slate-900'], 'light' => ['bg-white', 'bg-slate-50'], 'dark' => ['bg-slate-900', 'bg-slate-950'], 'brand' => ['', '']];
@endphp
<x-layouts.app :title="__('شاشة العميل')">
    <x-slot:subtitle>{{ __('صمّم الشاشة التي يراها العميل أمام الكاشير: القالب واللون، والترحيب والشرائح في وقت الانتظار، وما يظهر أثناء البيع، ورسالة الشكر بعد الدفع.') }}</x-slot:subtitle>
    <x-slot:actions>
        @if ($branches->count() > 1)
            <form method="GET" class="flex items-center gap-2">
                <label class="sr-only" for="csBranch">{{ __('الفرع') }}</label>
                <select id="csBranch" name="branch" class="input !py-1.5" onchange="this.form.submit()">
                    <option value="default" @selected(! $branch)>{{ __('التصميم العام') }}</option>
                    @foreach ($branches as $b)<option value="{{ $b->public_id }}" @selected($b->id === $branch?->id)>{{ $b->name }}</option>@endforeach
                </select>
            </form>
        @endif
        <a href="{{ route('pos.devices') }}" class="btn btn-ghost">{{ __('ربط الأجهزة') }}</a>
    </x-slot:actions>

    @if ($branches->isEmpty())
        <div class="card text-center text-slate-500">{{ __('لا يوجد فرع فعّال بعد.') }}</div>
    @else
    <div class="grid gap-6 2xl:grid-cols-[minmax(0,1fr)_minmax(0,1.15fr)]">
        <form method="POST" action="{{ route('customer-screen.save') }}" enctype="multipart/form-data" class="min-w-0 space-y-4" id="csForm">
            @csrf @method('PUT')
            <input type="hidden" name="branch" value="{{ $branch?->public_id ?? 'default' }}">

            @if ($branch)
                <section class="card space-y-3">
                    <h2 class="font-bold">{{ __('شاشة العميل في «:b»', ['b' => $branch->name]) }}</h2>
                    <div class="grid gap-2 sm:grid-cols-2">
                        <label class="{{ $opt }}"><input type="radio" name="mode_follow" value="default" class="mt-1" @checked(! $custom) data-follow>
                            <span><b class="block">{{ __('يتبع التصميم العام') }}</b><span class="text-sm text-slate-500">{{ __('أي تعديل في التصميم العام يظهر في هذا الفرع.') }}</span></span></label>
                        <label class="{{ $opt }}"><input type="radio" name="mode_follow" value="custom" class="mt-1" @checked($custom) data-follow>
                            <span><b class="block">{{ __('تصميم خاص بالفرع') }}</b><span class="text-sm text-slate-500">{{ __('يبدأ من التصميم العام، وتعديله لا يغيّر الفروع الأخرى.') }}</span></span></label>
                    </div>
                </section>
            @elseif ($branches->count() > 1)
                <p class="rounded-xl border border-slate-200 px-4 py-3 text-sm text-slate-600 dark:border-slate-800 dark:text-slate-300">{{ __('يظهر هذا التصميم على شاشات العملاء في كل فرع إلا الفرع الذي له تصميم خاص. الفروع التي تتبعه: :b', ['b' => $following ? implode(__('، '), $following) : __('لا يوجد')]) }}</p>
            @endif

            <fieldset class="min-w-0 space-y-4 disabled:opacity-60" data-body @disabled($locked)>
                <section class="card space-y-3">
                    <h2 class="font-bold">{{ __('القالب') }}</h2>
                    <div class="grid gap-3 sm:grid-cols-2" role="radiogroup">
                        @foreach (CSD::TEMPLATES as $k => $name)
                            <label class="{{ $opt }}">
                                <input type="radio" name="template" value="{{ $k }}" required class="mt-1" @checked($d['template'] === $k)>
                                <span class="min-w-0 flex-1">
                                    <span class="flex h-12 overflow-hidden rounded-lg border border-slate-200 dark:border-slate-700" aria-hidden="true">
                                        @if ($k === 'auto')
                                            <span class="flex w-1/2 flex-col"><span class="h-3 bg-white"></span><span class="flex-1 bg-slate-50"></span></span>
                                            <span class="flex w-1/2 flex-col"><span class="h-3 bg-slate-900"></span><span class="flex-1 bg-slate-950"></span></span>
                                        @else
                                            {{-- «بهوية المتجر» باللون المختار، ويتغير مع اختياره --}}
                                            <span class="flex w-full flex-col" @if ($k === 'brand') data-brand-swatch @if ($d['color']) style="background-color: {{ $d['color'] }}" @endif @endif><span class="h-3 {{ $k === 'brand' ? '' : $swatch[$k][0] }}"></span><span class="flex-1 {{ $k === 'brand' ? 'bg-black/10' : $swatch[$k][1] }}"></span></span>
                                        @endif
                                    </span>
                                    <b class="mt-2 block">{{ __($name) }}</b>
                                    <span class="text-sm text-slate-500">{{ match ($k) {
                                        'auto' => __('فاتح أو داكن حسب إعداد جهاز الشاشة.'),
                                        'light' => __('خلفية فاتحة دائمًا، وتناسب الأماكن المضاءة.'),
                                        'dark' => __('خلفية داكنة دائمًا، وتريح العين في الإضاءة الخافتة.'),
                                        'brand' => __('الرأس وشاشة الترحيب والإجمالي بلون المتجر.'),
                                    } }}</span>
                                </span>
                            </label>
                        @endforeach
                    </div>
                    <div>
                        <label class="flex items-center gap-2 text-sm"><input type="checkbox" data-color-on @checked($d['color'])> {{ __('لون خاص لشاشة العميل') }}</label>
                        <div class="mt-2 flex items-center gap-2" data-color-box @if (! $d['color']) hidden @endif>
                            <input type="color" value="{{ $d['color'] ?? '#0f766e' }}" class="h-10 w-12 shrink-0 cursor-pointer rounded-lg border border-slate-300 bg-white p-1 dark:border-slate-700 dark:bg-slate-800" aria-label="{{ __('اختيار اللون') }}" data-color-pick>
                            <input name="color" value="{{ $d['color'] }}" class="input max-w-40" dir="ltr" placeholder="#0f766e" pattern="#[0-9a-fA-F]{6}" aria-label="{{ __('اللون') }}" data-color-text @disabled(! $d['color'])>
                        </div>
                        <p class="mt-1 text-xs text-slate-500">{{ __('بلا لون خاص تأخذ الشاشة لون هوية الفرع إن وُجد، وإلا الأبيض والأسود.') }}</p>
                    </div>
                </section>

                <section class="card space-y-3">
                    <h2 class="font-bold">{{ __('الترحيب') }}</h2>
                    <div class="grid gap-3 sm:grid-cols-2">
                        <div><label class="label" for="csWelcome">{{ __('عبارة الترحيب') }}</label><input id="csWelcome" name="welcome" value="{{ $d['welcome'] }}" class="input" maxlength="{{ CSD::TEXT_MAX }}" placeholder="{{ __('أهلًا بك في') }}"></div>
                        <div><label class="label" for="csWelcomeEn">{{ __('عبارة الترحيب بالإنجليزية') }}</label><input id="csWelcomeEn" name="welcome_en" value="{{ $d['welcome_en'] }}" class="input" dir="ltr" maxlength="{{ CSD::TEXT_MAX }}" placeholder="Welcome to"></div>
                        <div><label class="label" for="csTag">{{ __('السطر التعريفي (اختياري)') }}</label><input id="csTag" name="tagline" value="{{ $d['tagline'] }}" class="input" maxlength="{{ CSD::TEXT_MAX }}" placeholder="{{ __('مثال: قهوة مختصة تُحمَّص يوميًا') }}"></div>
                        <div><label class="label" for="csTagEn">{{ __('السطر التعريفي بالإنجليزية') }}</label><input id="csTagEn" name="tagline_en" value="{{ $d['tagline_en'] }}" class="input" dir="ltr" maxlength="{{ CSD::TEXT_MAX }}"></div>
                    </div>
                </section>

                <section class="card space-y-3">
                    <h2 class="font-bold">{{ __('شرائح وقت الانتظار') }}</h2>
                    <p class="text-sm text-slate-500">{{ __('صور عروضك أو منتجاتك تتبدل على الشاشة حين لا يكون هناك بيع، بدل شاشة الترحيب. الأنسب صور أفقية بنسبة 16:9، وتظهر كاملة بلا قص. حتى :n صور.', ['n' => CSD::SLIDES_MAX]) }}</p>
                    @php $saved = collect($d['slides'])->map(fn ($p) => ['path' => $p, 'url' => \App\Support\MenuDesign::mediaUrl($p)])->filter(fn ($s) => $s['url']); @endphp
                    @if ($saved->isNotEmpty())
                        <div class="grid grid-cols-2 gap-3 sm:grid-cols-4">
                            @foreach ($saved as $s)
                                <label class="group relative block overflow-hidden rounded-xl border border-slate-200 dark:border-slate-700">
                                    <img src="{{ $s['url'] }}" alt="" class="aspect-video w-full bg-slate-100 object-contain dark:bg-slate-800">
                                    <span class="flex items-center gap-2 px-2 py-1.5 text-xs"><input type="checkbox" name="slides_keep[]" value="{{ $s['path'] }}" checked> {{ __('تبقى') }}</span>
                                </label>
                            @endforeach
                        </div>
                    @endif
                    <div><label class="label" for="csSlides">{{ __('إضافة صور') }}</label>
                        <input id="csSlides" type="file" name="slides_add[]" accept="image/jpeg,image/png,image/webp" multiple class="input" data-slides>
                        <p class="mt-1 text-xs text-slate-500">{{ __('JPG أو PNG أو WebP، وحتى 4 ميجابايت للصورة.') }}</p></div>
                    <div class="max-w-xs"><label class="label" for="csSec">{{ __('مدة كل شريحة') }}</label>
                        <select id="csSec" name="seconds" class="input" required>@foreach (CSD::SECONDS as $s)<option value="{{ $s }}" @selected($d['seconds'] === $s)>{{ __(':n ثوانٍ', ['n' => $s]) }}</option>@endforeach</select></div>
                </section>

                <section class="card space-y-3">
                    <h2 class="font-bold">{{ __('ما يظهر على الشاشة') }}</h2>
                    <div class="grid gap-2 sm:grid-cols-2">
                        @foreach (CSD::SHOW as $k => $n)
                            <input type="hidden" name="show[{{ $k }}]" value="0">
                            <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="show[{{ $k }}]" value="1" @checked($d['show'][$k])> {{ __($n) }}</label>
                        @endforeach
                    </div>
                    <p class="text-xs text-slate-500">{{ __('الأصناف والإجمالي وطريقة الدفع والمتبقي تظهر دائمًا.') }}</p>
                </section>

                <section class="card space-y-3">
                    <h2 class="font-bold">{{ __('بعد الدفع') }}</h2>
                    <div class="grid gap-3 sm:grid-cols-2">
                        <div><label class="label" for="csThanks">{{ __('عبارة الشكر') }}</label><input id="csThanks" name="thanks" value="{{ $d['thanks'] }}" class="input" maxlength="{{ CSD::TEXT_MAX }}" placeholder="{{ __('شكرًا لك') }}"></div>
                        <div><label class="label" for="csThanksEn">{{ __('عبارة الشكر بالإنجليزية') }}</label><input id="csThanksEn" name="thanks_en" value="{{ $d['thanks_en'] }}" class="input" dir="ltr" maxlength="{{ CSD::TEXT_MAX }}" placeholder="Thank you"></div>
                        <div><label class="label" for="csNote">{{ __('رسالة بعد الشكر (اختيارية)') }}</label><input id="csNote" name="thanks_note" value="{{ $d['thanks_note'] }}" class="input" maxlength="{{ CSD::NOTE_MAX }}" placeholder="{{ __('مثال: نسعد بزيارتك مرة أخرى') }}"></div>
                        <div><label class="label" for="csNoteEn">{{ __('رسالة بعد الشكر بالإنجليزية') }}</label><input id="csNoteEn" name="thanks_note_en" value="{{ $d['thanks_note_en'] }}" class="input" dir="ltr" maxlength="{{ CSD::NOTE_MAX }}"></div>
                    </div>
                    <div class="max-w-xs"><label class="label" for="csDone">{{ __('مدة ظهور الشكر') }}</label>
                        <select id="csDone" name="done_seconds" class="input" required>@foreach (CSD::DONE_SECONDS as $s)<option value="{{ $s }}" @selected($d['done_seconds'] === $s)>{{ __(':n ثانية', ['n' => $s]) }}</option>@endforeach</select>
                        <p class="mt-1 text-xs text-slate-500">{{ __('ثم تعود الشاشة إلى وقت الانتظار، أو قبل ذلك إن بدأ بيع جديد.') }}</p></div>
                </section>
            </fieldset>

            <div class="flex justify-end"><button class="btn btn-primary">{{ __('حفظ') }}</button></div>
        </form>

        <aside class="card space-y-3 2xl:sticky 2xl:top-[calc(var(--stick2,0px)+1rem)] 2xl:self-start">
            <div class="flex flex-wrap items-center gap-2">
                <h2 class="flex-1 font-bold">{{ __('المعاينة') }}</h2>
                <div class="flex rounded-lg border border-slate-200 p-0.5 text-sm dark:border-slate-700" role="group" aria-label="{{ __('الحالة') }}">
                    @foreach (['idle' => 'الانتظار', 'sale' => 'البيع', 'done' => 'الشكر'] as $k => $n)
                        <button type="button" class="{{ $seg }}" data-state="{{ $k }}" aria-pressed="{{ $k === 'idle' ? 'true' : 'false' }}">{{ __($n) }}</button>
                    @endforeach
                </div>
                <div class="flex rounded-lg border border-slate-200 p-0.5 text-sm dark:border-slate-700" role="group" aria-label="{{ __('مقاس الشاشة') }}">
                    @foreach (['1024x600' => '1024×600', '1920x1080' => '1920×1080', '800x480' => '800×480'] as $k => $n)
                        <button type="button" class="{{ $seg }} tabular-nums" data-size="{{ $k }}" aria-pressed="{{ $k === '1024x600' ? 'true' : 'false' }}" dir="ltr">{{ $n }}</button>
                    @endforeach
                </div>
                <div class="flex rounded-lg border border-slate-200 p-0.5 text-sm dark:border-slate-700" role="group" aria-label="{{ __('اللغة') }}">
                    <button type="button" class="{{ $seg }}" data-lang="ar" aria-pressed="{{ app()->getLocale() === 'ar' ? 'true' : 'false' }}">عربي</button>
                    <button type="button" class="{{ $seg }}" data-lang="en" aria-pressed="{{ app()->getLocale() === 'en' ? 'true' : 'false' }}">EN</button>
                </div>
            </div>
            <div class="relative overflow-hidden rounded-xl border border-slate-200 bg-slate-100 dark:border-slate-800 dark:bg-slate-900" data-frame-box>
                <iframe title="{{ __('معاينة شاشة العميل') }}" class="origin-top-left bg-white rtl:origin-top-right" data-frame tabindex="-1"></iframe>
                <div class="pointer-events-none absolute inset-0 hidden place-items-center bg-white/50 text-sm font-semibold dark:bg-slate-900/50" data-busy>{{ __('يتحدّث…') }}</div>
            </div>
            <p class="text-xs text-slate-500">{{ __('أصناف البيع ومبالغه في المعاينة أمثلة. قالب «يتبع الجهاز» يظهر في المعاينة بوضع لوحة التحكم.') }}</p>
        </aside>
    </div>

    <script>
        (() => {
            const form = document.getElementById('csForm'), frame = document.querySelector('[data-frame]'), box = document.querySelector('[data-frame-box]');
            const URL_PREVIEW = @js(route('customer-screen.preview', [], false));
            let state = 'idle', size = [1024, 600], lang = @js(app()->getLocale()), timer = null, seq = 0;

            function fit() {
                const [w, h] = size, scale = Math.min(1, box.clientWidth / w);
                Object.assign(frame.style, {width: w + 'px', height: h + 'px', transform: `scale(${scale})`});
                box.style.height = Math.round(h * scale) + 'px';
            }
            async function refresh() {
                const n = ++seq, fd = new FormData(form);
                fd.delete('_method'); fd.set('state', state); fd.set('lang', lang);
                // الحقول المعطلة (يتبع التصميم العام) لا تُرسل، فيُعاين التصميم العام
                document.querySelector('[data-busy]').classList.replace('hidden', 'grid');
                try {
                    const r = await fetch(URL_PREVIEW, {method: 'POST', body: fd, headers: {Accept: '*/*', 'X-Requested-With': 'XMLHttpRequest'}});
                    if (n !== seq) return;
                    if (!r.ok) { const e = await r.json().catch(() => null); window.toast?.(e?.message || @js(__('تعذّرت المعاينة.')), 'error'); return; }
                    frame.srcdoc = await r.text();
                } finally { if (n === seq) document.querySelector('[data-busy]').classList.replace('grid', 'hidden'); }
            }
            const later = () => { clearTimeout(timer); timer = setTimeout(refresh, 350); };
            form.addEventListener('input', later);
            form.addEventListener('change', later);

            const on = form.querySelector('[data-color-on]'), pick = form.querySelector('[data-color-pick]'), text = form.querySelector('[data-color-text]');
            on.addEventListener('change', () => { form.querySelector('[data-color-box]').hidden = !on.checked; text.disabled = !on.checked; if (on.checked && !text.value) text.value = pick.value; });
            const swatch = form.querySelector('[data-brand-swatch]');
            const paintSwatch = () => { swatch.style.backgroundColor = on.checked && /^#[0-9a-f]{6}$/i.test(text.value) ? text.value : ''; swatch.classList.toggle('bg-brand-600', !swatch.style.backgroundColor); };
            on.addEventListener('change', paintSwatch); text.addEventListener('input', paintSwatch); paintSwatch();
            pick.addEventListener('input', () => { text.value = pick.value; paintSwatch(); });
            text.addEventListener('change', () => { if (/^#[0-9a-f]{6}$/i.test(text.value)) pick.value = text.value; });
            form.querySelectorAll('[data-follow]').forEach(r => r.addEventListener('change', () => { form.querySelector('[data-body]').disabled = r.value === 'default' && r.checked; }));

            document.querySelectorAll('[data-state]').forEach(b => b.addEventListener('click', () => {
                state = b.dataset.state; document.querySelectorAll('[data-state]').forEach(x => x.setAttribute('aria-pressed', x === b)); refresh();
            }));
            document.querySelectorAll('[data-size]').forEach(b => b.addEventListener('click', () => {
                size = b.dataset.size.split('x').map(Number); document.querySelectorAll('[data-size]').forEach(x => x.setAttribute('aria-pressed', x === b)); fit();
            }));
            document.querySelectorAll('[data-lang]').forEach(b => b.addEventListener('click', () => {
                lang = b.dataset.lang; document.querySelectorAll('[data-lang]').forEach(x => x.setAttribute('aria-pressed', x === b)); refresh();
            }));
            new ResizeObserver(fit).observe(box.parentElement); fit(); refresh();
        })();
    </script>
    @endif
</x-layouts.app>
