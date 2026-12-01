{{-- مظهر شريط التنقل السفلي (TAS-2804، TAS-2835)، مشترك بين المتجر ومعاينة «تصميم المتجر».
     المتغيرات على .store-bnav: --bn-base لون الخلفية، و--bn-op الشفافية، و--bn-fg لون العناصر، و--bn-active لون النشط، و--bn-h الارتفاع، و--bn-r الاستدارة --}}
<style>
    @layer components {
        .store-bnav { --bn-h: 4rem; --bn-r: 1.5rem; --bn-op: 96%; --bn-base: var(--color-white); --bn-fg: var(--color-slate-500); --bn-active: var(--color-brand-600); --bn-line: var(--color-slate-200); }
        .dark .store-bnav { --bn-base: var(--color-slate-900); --bn-fg: var(--color-slate-400); --bn-line: var(--color-slate-700); }
        .store-bnav-bar { position: relative; background: color-mix(in srgb, var(--bn-base) var(--bn-op), transparent); backdrop-filter: blur(12px); }
        .store-bnav-docked .store-bnav-bar { border-top: 1px solid var(--bn-line); padding-bottom: env(safe-area-inset-bottom); }
        .store-bnav-floating, .store-bnav-glass { padding: 0 .75rem calc(.75rem + env(safe-area-inset-bottom)); }
        .store-bnav-floating .store-bnav-bar, .store-bnav-glass .store-bnav-bar { border: 1px solid var(--bn-line); border-radius: var(--bn-r); box-shadow: 0 10px 30px -10px rgb(15 23 42 / .25); padding: 0 .25rem; }
        .dark .store-bnav-floating .store-bnav-bar, .dark .store-bnav-glass .store-bnav-bar { box-shadow: 0 10px 30px -10px rgb(0 0 0 / .6); }
        /* زجاجي: شفاف بتمويه قوي فوق المحتوى، وحافة فاتحة رقيقة */
        .store-bnav-glass .store-bnav-bar { backdrop-filter: blur(22px) saturate(180%); -webkit-backdrop-filter: blur(22px) saturate(180%); border-color: color-mix(in srgb, var(--color-white) 45%, transparent); }
        .dark .store-bnav-glass .store-bnav-bar { border-color: color-mix(in srgb, var(--color-white) 12%, transparent); }
        .store-bnav-item { position: relative; isolation: isolate; display: flex; width: 100%; height: var(--bn-h); flex-direction: column; align-items: center; justify-content: center; gap: .15rem; font-size: 11px; font-weight: 500; color: var(--bn-fg); }
        .store-bnav-label { max-width: 100%; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; padding: 0 .25rem; }
        .store-bnav-item[aria-current] { color: var(--bn-active); font-weight: 700; }
        .store-bnav-item[aria-current]::before { content: ''; position: absolute; z-index: -1; background: var(--bn-active); }
        /* خط: أعلى الشريط الملاصق، وتحت العنصر في العائم والزجاجي */
        .store-bnav-ind-line .store-bnav-item[aria-current]::before { top: 0; width: 1.75rem; height: 3px; border-radius: 0 0 3px 3px; }
        .store-bnav-ind-line:not(.store-bnav-docked) .store-bnav-item[aria-current]::before { top: auto; bottom: .35rem; width: 1.25rem; border-radius: .2rem; }
        /* حبة خلفية خلف الأيقونة والاسم */
        .store-bnav-ind-pill .store-bnav-item[aria-current]::before { inset: .4rem .3rem; border-radius: 9999px; background: color-mix(in srgb, var(--bn-active) 14%, transparent); }
        .store-bnav-ind-pill.store-bnav-icons .store-bnav-item[aria-current]::before { inset: auto; width: 3rem; height: 2.25rem; }
        .store-bnav-ind-color .store-bnav-item[aria-current]::before { display: none; }
        /* الشعار: في الوسط بين العناصر، أو زر دائري بارز فوق الشريط */
        .store-bnav-logo img, .store-bnav-logo span { width: 2rem; height: 2rem; border-radius: .6rem; object-fit: contain; }
        .store-bnav-logo span { display: grid; place-items: center; background: var(--bn-active); color: var(--color-white); font-weight: 800; font-size: 1rem; }
        .store-bnav-raised .store-bnav-logo { overflow: visible; }
        .store-bnav-raised .store-bnav-logo > b { position: absolute; top: -1.25rem; display: grid; place-items: center; width: 3.5rem; height: 3.5rem; border-radius: 9999px; background: var(--color-white); box-shadow: 0 0 0 4px color-mix(in srgb, var(--bn-base) 100%, transparent), 0 8px 20px -6px rgb(15 23 42 / .35); }
        .dark .store-bnav-raised .store-bnav-logo > b { background: var(--color-slate-800); }
        .store-bnav-raised .store-bnav-logo img, .store-bnav-raised .store-bnav-logo span { width: 2.4rem; height: 2.4rem; border-radius: 9999px; }
    }
</style>
