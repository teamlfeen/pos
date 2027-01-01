{{-- الواجهة الرئيسية (Hero) وعبارات الخدمات (TAS-2923): صورة وعنوان ووصف وزر بالعربية والإنجليزية، وموضع النص والتعتيم والألوان والارتفاع،
     مع معاينة فورية. الحواف والعرض من «مقاس البنر وشكله» --}}
@php
    $L = \App\Services\StoreLook::class;
    $in = $design['intro'];
    $pk = $design['perks'];
    $introImg = $in['image'] ? $store->bannerUrl($in['image']) : null;
@endphp
<section class="card" data-intro-card>
    <input type="hidden" name="intro_form" value="1">
    <h2 class="text-base font-bold">{{ __('الواجهة الرئيسية') }}</h2>
    <p class="mt-1 text-xs text-slate-500">{{ __('أول ما يراه الزائر: صورة خلفية وعنوان ووصف وزر. بلا صورة ولا لون تظهر بألوان المتجر الداكنة.') }}</p>

    {{-- معاينة فورية --}}
    <div class="mt-3 rounded-xl bg-slate-100 p-3 dark:bg-slate-800/60">
        <div class="relative flex min-h-44 overflow-hidden rounded-2xl bg-slate-900 text-white dark:bg-white dark:text-slate-900" data-ip-box>
            <img alt="" class="absolute inset-0 h-full w-full object-cover" data-ip-img @if ($introImg) src="{{ $introImg }}" @else hidden @endif>
            <span class="absolute inset-0 bg-black" data-ip-overlay></span>
            <div class="relative flex w-full flex-col p-5 sm:p-8" data-ip-inner>
                <div class="max-w-md">
                    <div class="font-extrabold leading-tight" data-ip-title></div>
                    <div class="mt-1.5 text-sm opacity-85" data-ip-text></div>
                    <span class="mt-4 inline-flex rounded-full px-5 py-2 text-sm font-bold" data-ip-cta></span>
                </div>
            </div>
        </div>
        <div class="mt-2 flex flex-wrap gap-1.5 text-[11px] text-slate-600 dark:text-slate-300" data-ip-perks></div>
    </div>

    <div class="mt-4 grid gap-3 sm:grid-cols-2">
        <div>
            <label class="label" for="intro-show">{{ __('تظهر') }}</label>
            <select id="intro-show" name="intro[show]" class="input" data-ip="show">@foreach ($L::INTRO_SHOW as $k => $v)<option value="{{ $k }}" @selected($in['show'] === $k)>{{ __($v) }}</option>@endforeach</select>
        </div>
        <div>
            <span class="label">{{ __('صورة الخلفية') }}</span>
            <div class="flex flex-wrap items-center gap-2">
                <label class="btn btn-ghost !py-1.5 text-sm">{{ $introImg ? __('تغيير الصورة') : __('اختر صورة') }}<input type="file" name="intro[file]" accept="image/jpeg,image/png,image/webp" class="sr-only" data-crop="1920x800,1600x900,1080x1350" data-crop-title="{{ __('صورة الواجهة الرئيسية') }}" data-ip="file"></label>
                @if ($introImg)<label class="flex items-center gap-1.5 text-sm"><input type="checkbox" name="intro[remove_image]" value="1" data-ip="remove"> {{ __('حذف الصورة') }}</label>@endif
            </div>
        </div>
        @foreach (['title' => [__('العنوان الرئيسي'), 80], 'text' => [__('الوصف'), 200]] as $k => [$label, $max])
            <div>
                <label class="label" for="intro-{{ $k }}">{{ $label }}</label>
                <input id="intro-{{ $k }}" name="intro[{{ $k }}]" value="{{ $in[$k] }}" maxlength="{{ $max }}" class="input" placeholder="{{ $k === 'title' ? ($store->tagline ?: __('اطلب الآن واستلم بسهولة')) : ($store->notice ?: '') }}" data-ip="{{ $k }}">
            </div>
            <div>
                <label class="label" for="intro-{{ $k }}-en">{{ $label }} ({{ __('بالإنجليزية') }})</label>
                <input id="intro-{{ $k }}-en" name="intro[{{ $k }}_en]" value="{{ $in[$k.'_en'] }}" maxlength="{{ $max }}" class="input" dir="ltr" placeholder="{{ __('اختياري') }}">
            </div>
        @endforeach
        <div class="sm:col-span-2">
            <label class="flex items-center gap-2 text-sm font-medium"><input type="hidden" name="intro[cta_on]" value="0"><input type="checkbox" name="intro[cta_on]" value="1" @checked($in['cta_on']) data-ip="cta_on"> {{ __('زر في الواجهة') }}</label>
        </div>
        <div data-ip-cta-row>
            <label class="label" for="intro-cta">{{ __('نص الزر') }}</label>
            <div class="flex gap-2">
                <input id="intro-cta" name="intro[cta]" value="{{ $in['cta'] }}" maxlength="30" class="input" placeholder="{{ __('تسوّق الآن') }}" data-ip="cta">
                <input name="intro[cta_en]" value="{{ $in['cta_en'] }}" maxlength="30" class="input" dir="ltr" placeholder="Shop now" aria-label="{{ __('نص الزر') }} ({{ __('بالإنجليزية') }})">
            </div>
        </div>
        <div data-ip-cta-row>
            <label class="label" for="intro-link">{{ __('رابط الزر') }}</label>
            <input id="intro-link" name="intro[link]" value="{{ $in['link'] }}" maxlength="300" class="input" dir="ltr" placeholder="{{ __('صفحة المنتجات') }}">
        </div>
        @foreach (['align' => [$L::INTRO_ALIGN, __('محاذاة النص')], 'valign' => [$L::INTRO_VALIGN, __('موضع النص عموديًا')], 'height' => [$L::INTRO_HEIGHTS, __('الارتفاع')], 'title_size' => [$L::INTRO_TITLE_SIZES, __('حجم العنوان')], 'anim' => [\App\Support\StoreMotion::TITLE_ANIMS, __('حركة العنوان')]] as $k => [$list, $label])
            <fieldset>
                <legend class="label">{{ $label }}</legend>
                <div class="flex flex-wrap gap-2">@foreach ($list as $v => $l)<label class="chip"><input type="radio" name="intro[{{ $k }}]" value="{{ $v }}" class="sr-only" @checked($in[$k] === $v) data-ip="{{ $k }}">{{ __($l) }}</label>@endforeach</div>
            </fieldset>
        @endforeach
        {{-- الكلمات المتبدلة بعد العنوان (TAS-4256) --}}
        <div class="sm:col-span-2" data-ip-words>
            <label class="label" for="intro-words">{{ __('الكلمات المتبدلة') }}</label>
            <div class="grid gap-2 sm:grid-cols-2">
                <input id="intro-words" name="intro[words]" value="{{ $in['words'] }}" maxlength="200" class="input" placeholder="{{ __('قهوة، حلويات، هدايا') }}">
                <input name="intro[words_en]" value="{{ $in['words_en'] }}" maxlength="200" class="input" dir="ltr" placeholder="Coffee, sweets, gifts" aria-label="{{ __('الكلمات المتبدلة') }} ({{ __('بالإنجليزية') }})">
            </div>
            <p class="mt-1 text-xs text-slate-500">{{ __('كلمة في كل سطر أو بينها فاصلة، وتتبدل بعد العنوان (حتى 6 كلمات).') }}</p>
        </div>
        <div>
            <label class="label" for="intro-overlay">{{ __('تعتيم الصورة') }}</label>
            <select id="intro-overlay" name="intro[overlay]" class="input" data-ip="overlay">@foreach ($L::INTRO_OVERLAYS as $o)<option value="{{ $o }}" @selected($in['overlay'] === $o)>{{ $o ? $o.'%' : __('بلا تعتيم') }}</option>@endforeach</select>
        </div>
        <div class="space-y-1">
            @include('online-store-color-field', ['base' => 'intro', 'key' => 'bg', 'value' => $in['bg'], 'label' => __('لون الخلفية'), 'default' => '#0f172a'])
            @include('online-store-color-field', ['base' => 'intro', 'key' => 'fg', 'value' => $in['fg'], 'label' => __('لون النص'), 'default' => '#ffffff'])
        </div>
    </div>
</section>

<section class="card" data-perks-card>
    <input type="hidden" name="perks_form" value="1">
    <div class="flex flex-wrap items-center justify-between gap-2">
        <h2 class="text-base font-bold">{{ __('عبارات الخدمات') }}</h2>
        <label class="flex items-center gap-2 text-sm"><input type="hidden" name="perks[on]" value="0"><input type="checkbox" name="perks[on]" value="1" @checked($pk['on']) data-ip="perks_on"> {{ __('تظهر تحت الواجهة') }}</label>
    </div>
    <p class="mt-1 text-xs text-slate-500">{{ __('شارات قصيرة تحت الواجهة الرئيسية. أضف عباراتك (مثل «منتجات رقمية» و«دعم ومساعدة»)، وأخفِ ما لا يناسبك من العبارات التلقائية.') }}</p>
    <div class="mt-3 grid gap-4 sm:grid-cols-2">
        <fieldset>
            <legend class="label">{{ __('العبارات التلقائية') }}</legend>
            <div class="space-y-1.5">
                @foreach ($L::PERKS as $k => $l)
                    <label class="flex items-center gap-2 text-sm"><input type="hidden" name="perks[auto][{{ $k }}]" value="0"><input type="checkbox" name="perks[auto][{{ $k }}]" value="1" @checked($pk['auto'][$k]) data-perk-auto="{{ $k }}"> {{ __($l) }}</label>
                @endforeach
            </div>
            <p class="mt-1 text-xs text-slate-500">{{ __('تظهر بحسب إعدادات المتجر: الاستلام والتوصيل وأقل طلب حين تكون مفعّلة.') }}</p>
        </fieldset>
        <div>
            <span class="label">{{ __('عباراتك') }} <span class="font-normal text-slate-400">({{ __('حتى :n', ['n' => $L::MAX_PERKS]) }})</span></span>
            <div class="space-y-2" data-perk-items>
                @for ($n = 0; $n < $L::MAX_PERKS; $n++)
                    @php $it = $pk['items'][$n] ?? ['text' => null, 'text_en' => null]; @endphp
                    <div class="flex gap-2" data-perk-row @if ($n > count($pk['items'])) hidden @endif>
                        <input name="perks[items][{{ $n }}][text]" value="{{ $it['text'] }}" maxlength="60" class="input !py-1.5 text-sm" placeholder="{{ __('منتجات رقمية') }}" aria-label="{{ __('العبارة') }}" data-perk-text>
                        <input name="perks[items][{{ $n }}][text_en]" value="{{ $it['text_en'] }}" maxlength="60" class="input !py-1.5 text-sm" dir="ltr" placeholder="Digital products" aria-label="{{ __('العبارة') }} ({{ __('بالإنجليزية') }})">
                    </div>
                @endfor
            </div>
        </div>
        @foreach (['style' => [$L::PERK_STYLES, __('الشكل')], 'align' => [$L::INTRO_ALIGN, __('المحاذاة')]] as $k => [$list, $label])
            <fieldset>
                <legend class="label">{{ $label }}</legend>
                <div class="flex flex-wrap gap-2">@foreach ($list as $v => $l)<label class="chip"><input type="radio" name="perks[{{ $k }}]" value="{{ $v }}" class="sr-only" @checked($pk[$k] === $v)>{{ __($l) }}</label>@endforeach</div>
            </fieldset>
        @endforeach
    </div>
</section>

<script>
    // معاينة الواجهة الرئيسية فورًا من الحقول (TAS-2923)
    (() => {
        const card = document.querySelector('[data-intro-card]'); if (!card) return;
        const q = s => card.querySelector(s), v = k => { const el = card.querySelector(`[data-ip="${k}"]:checked`) || card.querySelector(`[data-ip="${k}"]`); return el ? el.value : ''; };
        const color = k => { const f = card.querySelector(`[name="intro[${k}_on]"]`); return f && f.checked ? card.querySelector(`[name="intro[${k}]"]`).value : null; };
        const box = q('[data-ip-box]'), img = q('[data-ip-img]'), inner = q('[data-ip-inner]'), cta = q('[data-ip-cta]');
        const defaults = { title: q('[data-ip="title"]').placeholder, cta: q('[data-ip="cta"]').placeholder, text: q('[data-ip="text"]').placeholder };
        const perkRows = [...document.querySelectorAll('[data-perk-row]')];
        const draw = () => {
            const hasImg = !img.hidden && img.getAttribute('src') && !(q('[data-ip="remove"]')?.checked);
            const bg = color('bg'), fg = color('fg') || (hasImg || bg ? '#ffffff' : null);
            box.classList.toggle('bg-slate-900', !bg); box.classList.toggle('dark:bg-white', !bg && !hasImg);
            box.classList.toggle('text-white', !fg); box.classList.toggle('dark:text-slate-900', !fg && !hasImg && !bg);
            box.style.backgroundColor = bg || ''; box.style.color = fg || '';
            img.style.display = hasImg ? '' : 'none';
            q('[data-ip-overlay]').style.opacity = hasImg ? (+v('overlay') / 100) : 0;
            const al = v('align'), va = v('valign');
            inner.style.alignItems = { start: 'flex-start', center: 'center', end: 'flex-end' }[al]; inner.style.textAlign = al === 'center' ? 'center' : (al === 'end' ? 'end' : 'start');
            inner.style.justifyContent = { top: 'flex-start', center: 'center', bottom: 'flex-end' }[va];
            box.style.minHeight = { auto: '', sm: '11rem', md: '14rem', lg: '17rem' }[v('height')];
            const t = q('[data-ip-title]'); t.textContent = v('title') || defaults.title; t.className = 'font-extrabold leading-tight ' + { sm: 'text-lg', md: 'text-2xl', lg: 'text-3xl' }[v('title_size')];
            q('[data-ip-text]').textContent = v('text') || defaults.text;
            cta.hidden = !q('[data-ip="cta_on"]').checked; cta.textContent = v('cta') || defaults.cta;
            card.querySelectorAll('[data-ip-cta-row]').forEach(r => r.hidden = cta.hidden);
            q('[data-ip-words]').hidden = v('anim') !== 'rotate';
            cta.style.backgroundColor = bg ? fg : '#ffffff'; cta.style.color = bg || '#0f172a';
            // عبارات الخدمات: صف فارغ واحد بعد آخر عبارة مكتوبة
            const filled = perkRows.filter(r => r.querySelector('[data-perk-text]').value.trim()).length;
            perkRows.forEach((r, i) => r.hidden = i > filled);
            const perks = document.querySelector('[data-ip-perks]'); perks.innerHTML = '';
            if (document.querySelector('[data-ip="perks_on"]')?.checked) {
                perkRows.map(r => r.querySelector('[data-perk-text]').value.trim()).filter(Boolean).forEach(x => { const s = document.createElement('span'); s.className = 'rounded-full border border-slate-300 bg-white px-2 py-0.5 dark:border-slate-700 dark:bg-slate-900'; s.textContent = x; perks.append(s); });
            }
        };
        q('[data-ip="file"]').addEventListener('change', e => { const f = e.target.files[0]; if (f) { img.src = URL.createObjectURL(f); img.hidden = false; } draw(); });
        document.getElementById('designForm').addEventListener('input', draw);
        document.getElementById('designForm').addEventListener('change', draw);
        draw();
    })();
</script>
