{{-- مؤشر التحميل بهوية المنشأة (TAS-3123): شعارها بلا خلفية وسط حلقة دوّارة بلونها، وبلا شعار أول حرف من اسمها.
     لا يظهر إلا إن تأخر فتح الصفحة (بعد 350ms) فلا يومض في الصفحات السريعة، ويظهر كذلك عند الانتقال لصفحة أخرى إن تأخرت.
     المتغيرات: $est، و$logo (اختياري: رابط شعار الصفحة؛ شعار المنشأة نفسه يُستبدل بنسخته المقصوصة بلا خلفية)، و$name، و$color (قيمة CSS). --}}
@php
    $blLogo = $logo ?? $est?->logoUrl();
    if ($blLogo && $est && $blLogo === $est->logoUrl()) {
        $blLogo = $est->logoFill()['url'] ?? $blLogo;
    }
    $blName = $name ?? $est?->brandLabel() ?? config('app.name');
@endphp
<div id="brandLoader" class="bl" role="progressbar" aria-label="{{ __('جارٍ التحميل') }}" style="--bl-c: {{ $color ?? 'var(--color-brand-600)' }}" data-brand-loader>
    <div class="bl-box">
        <svg class="bl-ring" viewBox="0 0 100 100" aria-hidden="true"><circle cx="50" cy="50" r="46" class="bl-track"/><circle cx="50" cy="50" r="46" class="bl-arc"/></svg>
        @if ($blLogo)
            <img src="{{ $blLogo }}" alt="" class="bl-logo" data-brand-loader-logo>
        @else
            <span class="bl-letter">{{ mb_substr($blName, 0, 1) }}</span>
        @endif
    </div>
</div>
<style>
    .bl{position:fixed;inset:0;z-index:2147483000;display:grid;place-items:center;background:color-mix(in srgb,var(--bl-bg,#fff) 92%,transparent);opacity:0;visibility:hidden;pointer-events:none;animation:bl-in .2s .35s forwards}
    html.dark .bl{--bl-bg:#020617}
    .bl.bl-done{animation:none;opacity:0;visibility:hidden;transition:opacity .2s,visibility 0s .2s}
    .bl.bl-show{animation:bl-in .2s .35s forwards}
    .bl-box{position:relative;width:6.5rem;height:6.5rem;display:grid;place-items:center}
    .bl-ring{position:absolute;inset:0;width:100%;height:100%;animation:bl-spin 1s linear infinite}
    .bl-ring circle{fill:none;stroke-width:4;stroke-linecap:round}
    .bl-track{stroke:color-mix(in srgb,var(--bl-c) 15%,transparent)}
    .bl-arc{stroke:var(--bl-c);stroke-dasharray:72 217}
    .bl-logo{width:3.75rem;height:3.75rem;object-fit:contain}
    .bl-letter{font-size:2.25rem;font-weight:800;line-height:1;color:var(--bl-c)}
    @keyframes bl-in{to{opacity:1;visibility:visible;pointer-events:auto}}
    @keyframes bl-spin{to{transform:rotate(360deg)}}
    @media (prefers-reduced-motion:reduce){.bl-ring{animation-duration:2.5s}}
</style>
<script>
    (() => {
        const el = document.getElementById('brandLoader');
        const done = () => { el.classList.remove('bl-show'); el.classList.add('bl-done'); };
        if (document.readyState === 'complete') done(); else addEventListener('load', done, {once: true});
        setTimeout(done, 8000); // صورة بطيئة لا تحجب الصفحة
        addEventListener('pageshow', (e) => { if (e.persisted) done(); });
        // الانتقال لصفحة أخرى: يظهر إن تأخرت (الرابط في التبويب نفسه، أو إرسال نموذج عادي)
        let t; // رابط تنزيل ملف لا يغادر الصفحة: يختفي وحده
        const show = () => { el.classList.remove('bl-done'); void el.offsetWidth; el.classList.add('bl-show'); clearTimeout(t); t = setTimeout(done, 8000); };
        document.addEventListener('click', (e) => {
            const a = e.target.closest?.('a[href]');
            if (!a || e.defaultPrevented || e.button !== 0 || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) return;
            if (a.target && a.target !== '_self' || a.hasAttribute('download') || a.origin !== location.origin) return;
            if (a.getAttribute('href').startsWith('#') || (a.pathname === location.pathname && a.search === location.search && a.hash)) return;
            setTimeout(() => { if (!e.defaultPrevented) show(); });
        });
        document.addEventListener('submit', (e) => {
            const f = e.target;
            if (f.method === 'dialog' || f.target === '_blank' || f.hasAttribute('data-no-loader')) return;
            setTimeout(() => { if (!e.defaultPrevented) show(); });
        });
    })();
</script>
