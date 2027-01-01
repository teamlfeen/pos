{{-- صفحات الترحيب (TAS-3838): صفحة أو أكثر يصممها التاجر تغطي المتجر عند فتحه (ترحيب بالهوية، أو إعلان عن منتج…)، تُسحب أفقيًا وتحتها نقاط،
     و«التالي» ثم زر الإغلاق في الأخيرة، و«تخطي» وEsc. تتقدم وحدها كل seconds ثانية وتُغلق بعد الأخيرة، و0 = تبقى حتى يغلقها الزائر.
     تظهر مرة في كل زيارة (sessionStorage) أو مرة في اليوم أو مرة واحدة (localStorage)، و?splash=1 يعرضها دائمًا (معاينة التاجر).
     السكربت بعدها مباشرة يزيلها قبل الرسم إن سبق أن رآها الزائر، فلا تومض. المتغيرات: $store، و$est، و$logo (شعار المتجر) --}}
@php
    $sp = $store->designed()['splash'];
    $spBg = \App\Services\StoreLook::splashColor($store->designed(), $est);
    $spFg = \App\Support\CustomTheme::onColor($spBg);
    $spStoreLogo = $logo && $logo === $est->logoUrl() ? ($est->logoFill()['url'] ?? $logo) : $logo;
    $spPx = \App\Services\StoreLook::SPLASH_PX[$sp['size']];
    $spLoc = fn ($x, $k) => \App\Models\OnlineStore::localText($x, $k);
    $spCount = count($sp['slides']);
@endphp
<div id="storeSplash" class="sp" role="dialog" aria-modal="true" aria-roledescription="carousel" aria-label="{{ $store->title() }}" style="--sp-bg:{{ $spBg }};--sp-fg:{{ $spFg }};--sp-px:{{ $spPx }}px"
     data-store-splash="{{ $store->id }}" data-every="{{ $sp['every'] }}" data-seconds="{{ $sp['seconds'] }}" @if (request()->boolean('splash')) data-force="1" @endif>
    <div class="sp-track" data-splash-track>
        @foreach ($sp['slides'] as $i => $x)
            @php
                $title = $spLoc($x, 'title');
                $text = $spLoc($x, 'text');
                $cta = $spLoc($x, 'cta');
                $href = $x['product'] ? \App\Support\StoreDomain::route('store.product', [$store->slug, $x['product']]) : $x['link'];
                $mark = $x['logo_image'] ? $store->bannerUrl($x['logo_image']) : $spStoreLogo;
                $img = $x['image'] ? $store->bannerUrl($x['image']) : null;
                $onImg = $img && $x['fit'] === 'cover';
            @endphp
            <section @class(['sp-slide', 'sp-on-img' => $onImg]) role="group" aria-roledescription="slide" aria-label="{{ $i + 1 }} / {{ $spCount }}" data-splash-slide="{{ $i }}">
                @if ($img)
                    <picture class="sp-media">
                        @if ($x['mobile_image'])<source media="(max-width: 767px)" srcset="{{ $store->bannerUrl($x['mobile_image']) }}">@endif
                        <img src="{{ $img }}" alt="{{ $title ?? '' }}" @class(['sp-img', 'sp-contain' => $x['fit'] === 'contain']) @if ($i === 0) fetchpriority="high" @else loading="lazy" @endif data-splash-img>
                    </picture>
                    @if ($onImg && $x['overlay'])<span class="sp-dim" aria-hidden="true"></span>@endif
                @endif
                <div @class(['sp-body', 'sp-bottom' => $img])>
                    @if ($x['logo'])
                        @if ($mark)<img src="{{ $mark }}" alt="{{ $store->title() }}" class="sp-logo" data-splash-logo>@else<span class="sp-name" data-splash-name>{{ $store->title() }}</span>@endif
                    @endif
                    @if ($title)<h2 class="sp-title" data-splash-title>{{ $title }}</h2>@endif
                    @if ($text)<p class="sp-text" data-splash-text>{{ $text }}</p>@endif
                    @if ($cta && $href)
                        <a href="{{ $href }}" class="sp-cta" @if (str_starts_with($href, 'http') && ! str_starts_with($href, $store->url())) target="_blank" rel="noopener" @endif data-splash-cta>{{ $cta }}</a>
                    @endif
                </div>
            </section>
        @endforeach
    </div>
    @if ($sp['skip'])<button type="button" class="sp-skip" data-splash-skip>{{ __('تخطي') }}</button>@endif
    @if ($spCount > 1 || $sp['seconds'] === 0)
        <div class="sp-nav">
            @if ($spCount > 1)
                <div class="sp-dots">@foreach ($sp['slides'] as $i => $_)<button type="button" class="sp-dot" aria-label="{{ $i + 1 }}" @if ($i === 0) aria-current="true" @endif data-splash-dot="{{ $i }}"></button>@endforeach</div>
            @endif
            <button type="button" class="sp-next" data-splash-next data-next="{{ __('التالي') }}" data-last="{{ __('ابدأ التسوق') }}">{{ $spCount > 1 ? __('التالي') : __('ابدأ التسوق') }}</button>
        </div>
    @endif
</div>
<style>
    .sp{position:fixed;inset:0;z-index:2147483001;background:var(--sp-bg);color:var(--sp-fg);transition:opacity .45s ease,visibility 0s .45s}
    .sp.sp-out{opacity:0;visibility:hidden;pointer-events:none}
    .sp-track{display:flex;height:100%;overflow-x:auto;overflow-y:hidden;scroll-snap-type:x mandatory;scroll-behavior:smooth;scrollbar-width:none;overscroll-behavior:contain}
    .sp-track::-webkit-scrollbar{display:none}
    .sp-slide{position:relative;flex:0 0 100%;height:100%;scroll-snap-align:start;display:grid;place-items:center;overflow:hidden}
    .sp-media{position:absolute;inset:0}
    .sp-img{width:100%;height:100%;object-fit:cover}
    .sp-img.sp-contain{object-fit:contain;padding:4.5rem 1rem 9rem}
    .sp-dim{position:absolute;inset:0;background:linear-gradient(to top,rgb(0 0 0/.7),rgb(0 0 0/.1) 55%,transparent)}
    .sp-on-img{color:#fff}
    .sp-body{position:relative;display:flex;flex-direction:column;align-items:center;gap:.9rem;max-width:36rem;padding:5rem 1.5rem 7rem;text-align:center;animation:sp-in .7s ease both}
    .sp-bottom{align-self:end}
    .sp-on-img .sp-body{text-shadow:0 1px 14px rgb(0 0 0/.45)}
    .sp-logo{width:min(var(--sp-px),55vw);max-height:min(var(--sp-px),30vh);object-fit:contain}
    .sp-name{font-size:clamp(1.75rem,6vw,3rem);font-weight:800;line-height:1.2}
    .sp-title{font-size:clamp(1.5rem,4.5vw,2.5rem);font-weight:800;line-height:1.25}
    .sp-text{font-size:clamp(.95rem,2.2vw,1.15rem);opacity:.9}
    .sp-cta{margin-top:.4rem;border-radius:9999px;padding:.75rem 1.75rem;font-weight:700;background:var(--sp-fg);color:var(--sp-bg);text-shadow:none}
    .sp-on-img .sp-cta{background:#fff;color:#111}
    .sp-skip,.sp-next{border-radius:9999px;padding:.5rem 1.25rem;font-size:.875rem;font-weight:600;color:inherit;background:color-mix(in srgb,currentColor 18%,transparent);backdrop-filter:blur(6px)}
    .sp-skip{position:absolute;top:max(1rem,env(safe-area-inset-top));inset-inline-end:1rem;color:var(--sp-fg)}
    .sp-skip:hover,.sp-next:hover{background:color-mix(in srgb,currentColor 28%,transparent)}
    .sp-skip:focus-visible,.sp-next:focus-visible,.sp-dot:focus-visible{outline:2px solid currentColor;outline-offset:2px}
    .sp-nav{position:absolute;inset-inline:0;bottom:max(1.25rem,env(safe-area-inset-bottom));display:flex;align-items:center;justify-content:space-between;gap:1rem;padding-inline:1.25rem;color:var(--sp-fg);pointer-events:none}
    .sp-nav>*{pointer-events:auto}
    .sp-nav.sp-light{color:#fff}
    .sp-dots{display:flex;gap:.4rem}
    .sp-dot{width:.55rem;height:.55rem;border-radius:9999px;background:currentColor;opacity:.4;transition:width .25s,opacity .25s}
    .sp-dot[aria-current]{width:1.6rem;opacity:1}
    .sp-next{margin-inline-start:auto}
    html.sp-lock,html.sp-lock body{overflow:hidden}
    @keyframes sp-in{from{opacity:0;transform:translateY(12px) scale(.97)}to{opacity:1;transform:none}}
    @media (prefers-reduced-motion:reduce){.sp-body{animation:none}.sp,.sp-track{transition:none;scroll-behavior:auto}}
</style>
<script>
    (() => {
        const el = document.getElementById('storeSplash');
        const key = 'lfeen-splash-' + el.dataset.storeSplash;
        const every = el.dataset.every;
        const today = new Date().toISOString().slice(0, 10);
        const store = every === 'visit' ? sessionStorage : localStorage;
        const mark = every === 'day' ? today : '1';
        let seen = false;
        try { seen = store.getItem(key) === mark; } catch (e) {}
        if (seen && !el.hasAttribute('data-force')) { el.remove(); return; }
        try { store.setItem(key, mark); } catch (e) {}
        document.documentElement.classList.add('sp-lock');
        const track = el.querySelector('[data-splash-track]');
        const slides = [...el.querySelectorAll('[data-splash-slide]')];
        const dots = [...el.querySelectorAll('[data-splash-dot]')];
        const next = el.querySelector('[data-splash-next]');
        const nav = el.querySelector('.sp-nav');
        const ms = Number(el.dataset.seconds) * 1000;
        let at = 0, timer = null, gone = false;
        const hide = () => {
            if (gone) return;
            gone = true;
            clearTimeout(timer);
            el.classList.add('sp-out');
            document.documentElement.classList.remove('sp-lock');
            document.removeEventListener('keydown', key2);
            setTimeout(() => el.remove(), 500);
        };
        const go = (i) => { if (i >= slides.length) return hide(); slides[i].scrollIntoView({ inline: 'start', block: 'nearest' }); show(i); };
        const show = (i) => {
            at = i;
            dots.forEach((d, n) => n === i ? d.setAttribute('aria-current', 'true') : d.removeAttribute('aria-current'));
            if (next) next.textContent = i === slides.length - 1 ? next.dataset.last : next.dataset.next;
            nav?.classList.toggle('sp-light', slides[i].classList.contains('sp-on-img'));
            clearTimeout(timer);
            if (ms) timer = setTimeout(() => go(i + 1), ms);
        };
        const key2 = (e) => {
            if (e.key === 'Escape') hide();
            else if (e.key === 'ArrowLeft' || e.key === 'ArrowRight') go(Math.max(0, at + ((e.key === 'ArrowLeft') === (document.dir === 'rtl') ? 1 : -1)));
        };
        document.addEventListener('keydown', key2);
        el.querySelector('[data-splash-skip]')?.addEventListener('click', hide);
        next?.addEventListener('click', () => go(at + 1));
        dots.forEach((d, n) => d.addEventListener('click', () => go(n)));
        el.querySelectorAll('[data-splash-cta]').forEach((a) => a.addEventListener('click', () => { if (a.target !== '_blank') document.documentElement.classList.remove('sp-lock'); }));
        // السحب: الصفحة الظاهرة تحدد النقطة ويبدأ عدّها من جديد
        const io = new IntersectionObserver((es) => es.forEach((e) => { if (e.isIntersecting && e.intersectionRatio > .6) { const i = slides.indexOf(e.target); if (i !== at) show(i); } }), { root: track, threshold: .6 });
        slides.forEach((s) => io.observe(s));
        show(0);
    })();
</script>
