{{-- الشاشة الافتتاحية (TAS-3838): تغطي المتجر عند فتحه بلون الهوية وشعارها وعبارة اختيارية، ثم تختفي وحدها بعد مدتها أو بزر «تخطي» أو Esc.
     تظهر مرة في كل زيارة (sessionStorage) أو مرة في اليوم (localStorage)، و?splash=1 يعرضها دائمًا (معاينة التاجر).
     السكربت بعدها مباشرة يزيلها قبل الرسم إن سبق أن رآها الزائر، فلا تومض. المتغيرات: $store، و$est، و$logo (شعار المتجر) --}}
@php
    $sp = $store->designed()['splash'];
    $spBg = \App\Services\StoreLook::splashColor($store->designed(), $est);
    $spFg = \App\Support\CustomTheme::onColor($spBg);
    $spLogo = $sp['image'] ? $store->bannerUrl($sp['image']) : ($logo && $logo === $est->logoUrl() ? ($est->logoFill()['url'] ?? $logo) : $logo);
    $spText = \App\Models\OnlineStore::localText($sp, 'text');
    $spPx = \App\Services\StoreLook::SPLASH_PX[$sp['size']];
@endphp
<div id="storeSplash" class="sp" role="dialog" aria-modal="true" aria-label="{{ $store->title() }}" style="--sp-bg:{{ $spBg }};--sp-fg:{{ $spFg }};--sp-px:{{ $spPx }}px"
     data-store-splash="{{ $store->id }}" data-every="{{ $sp['every'] }}" data-seconds="{{ $sp['seconds'] }}" @if (request()->boolean('splash')) data-force="1" @endif>
    @if ($sp['skip'])<button type="button" class="sp-skip" data-splash-skip>{{ __('تخطي') }}</button>@endif
    <div class="sp-box">
        @if ($spLogo)
            <img src="{{ $spLogo }}" alt="{{ $store->title() }}" class="sp-logo" fetchpriority="high" data-splash-logo>
        @else
            <span class="sp-name" data-splash-name>{{ $store->title() }}</span>
        @endif
        @if ($spText)<p class="sp-text" data-splash-text>{{ $spText }}</p>@endif
    </div>
</div>
<style>
    .sp{position:fixed;inset:0;z-index:2147483001;display:grid;place-items:center;background:var(--sp-bg);color:var(--sp-fg);transition:opacity .45s ease,visibility 0s .45s}
    .sp.sp-out{opacity:0;visibility:hidden;pointer-events:none}
    .sp-box{display:flex;flex-direction:column;align-items:center;gap:1rem;padding:1.5rem;text-align:center;animation:sp-in .7s ease both}
    .sp-logo{width:min(var(--sp-px),60vw);max-height:min(var(--sp-px),40vh);object-fit:contain}
    .sp-name{font-size:clamp(1.75rem,6vw,3rem);font-weight:800;line-height:1.2}
    .sp-text{max-width:28rem;font-size:1rem;opacity:.85}
    .sp-skip{position:absolute;top:max(1rem,env(safe-area-inset-top));inset-inline-end:1rem;border-radius:9999px;padding:.5rem 1.25rem;font-size:.875rem;font-weight:600;color:var(--sp-fg);background:color-mix(in srgb,var(--sp-fg) 18%,transparent);backdrop-filter:blur(4px)}
    .sp-skip:hover{background:color-mix(in srgb,var(--sp-fg) 28%,transparent)}
    .sp-skip:focus-visible{outline:2px solid var(--sp-fg);outline-offset:2px}
    html.sp-lock,html.sp-lock body{overflow:hidden}
    @keyframes sp-in{from{opacity:0;transform:scale(.92)}to{opacity:1;transform:none}}
    @media (prefers-reduced-motion:reduce){.sp-box{animation:none}.sp{transition:none}}
</style>
<script>
    (() => {
        const el = document.getElementById('storeSplash');
        const key = 'lfeen-splash-' + el.dataset.storeSplash;
        const day = el.dataset.every === 'day';
        const today = new Date().toISOString().slice(0, 10);
        let seen = false;
        try { seen = day ? localStorage.getItem(key) === today : sessionStorage.getItem(key) === '1'; } catch (e) {}
        if (seen && !el.hasAttribute('data-force')) { el.remove(); return; }
        try { day ? localStorage.setItem(key, today) : sessionStorage.setItem(key, '1'); } catch (e) {}
        document.documentElement.classList.add('sp-lock');
        let gone = false;
        const hide = () => {
            if (gone) return;
            gone = true;
            el.classList.add('sp-out');
            document.documentElement.classList.remove('sp-lock');
            document.removeEventListener('keydown', esc);
            setTimeout(() => el.remove(), 500);
        };
        const esc = (e) => { if (e.key === 'Escape') hide(); };
        document.addEventListener('keydown', esc);
        el.querySelector('[data-splash-skip]')?.addEventListener('click', hide);
        setTimeout(hide, Number(el.dataset.seconds) * 1000);
    })();
</script>
