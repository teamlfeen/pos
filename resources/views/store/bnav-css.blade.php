{{-- مظهر شريط التنقل السفلي (TAS-2804، TAS-2835)، مشترك بين المتجر ومعاينة «تصميم المتجر».
     المتغيرات على .store-bnav: --bn-base لون الخلفية، و--bn-op الشفافية، و--bn-fg لون العناصر، و--bn-active لون النشط، و--bn-h الارتفاع، و--bn-r الاستدارة،
     و(TAS-2870) --bn-ic حجم الأيقونة، و--bn-in المسافة من الحواف، و--bn-cx موضع الانحناء، و--bn-cell عرض عمود الكبسولة، و--bn-cw عرض عمود الزر الأوسط، و--bn-on لون الأيقونة فوق لون النشط --}}
<style>
    @layer components {
        .store-bnav { --bn-h: 4rem; --bn-r: 1.5rem; --bn-op: 96%; --bn-base: var(--color-white); --bn-fg: var(--color-slate-500); --bn-active: var(--color-brand-600); --bn-line: var(--color-slate-200); --bn-ic: 1.5rem; --bn-in: .75rem; --bn-cx: 50%; --bn-cell: 4.25rem; --bn-cw: 4.5rem; --bn-on: var(--color-on-brand); --bn-sh: 0 10px 30px -10px rgb(15 23 42 / .25); }
        .store-bnav-icons { --bn-cell: 3.25rem; }
        .dark .store-bnav { --bn-base: var(--color-slate-900); --bn-fg: var(--color-slate-400); --bn-line: var(--color-slate-700); }
        .store-bnav-bar { position: relative; background: var(--bn-base); background: color-mix(in srgb, var(--bn-base) var(--bn-op), transparent); backdrop-filter: blur(12px); }
        .store-bnav-docked .store-bnav-bar { border-top: 1px solid var(--bn-line); padding-bottom: env(safe-area-inset-bottom); }
        .store-bnav-floating, .store-bnav-glass, .store-bnav-island { padding: 0 var(--bn-in) calc(var(--bn-in) + env(safe-area-inset-bottom)); }
        .store-bnav-floating .store-bnav-bar, .store-bnav-glass .store-bnav-bar, .store-bnav-island .store-bnav-bar { border: 1px solid var(--bn-line); border-radius: var(--bn-r); box-shadow: var(--bn-sh); padding: 0 .25rem; }
        .dark .store-bnav { --bn-sh: 0 10px 30px -10px rgb(0 0 0 / .6); }
        /* الظل (TAS-2870): بلا، أو خفيف (الافتراضي للعائم)، أو واضح؛ والملاصق بالحافة ظله للأعلى */
        .store-bnav-shadow-none { --bn-sh: none !important; }
        .store-bnav-shadow-strong { --bn-sh: 0 16px 40px -8px rgb(15 23 42 / .45) !important; }
        .dark .store-bnav-shadow-strong { --bn-sh: 0 16px 40px -8px rgb(0 0 0 / .85) !important; }
        .store-bnav-docked.store-bnav-shadow-soft .store-bnav-bar { box-shadow: 0 -6px 20px -10px rgb(15 23 42 / .3); }
        .store-bnav-docked.store-bnav-shadow-strong .store-bnav-bar { box-shadow: 0 -10px 30px -8px rgb(15 23 42 / .45); }
        .store-bnav-noborder .store-bnav-bar { border-color: transparent !important; }
        /* كبسولة: بعرض عناصرها في وسط الشاشة */
        .store-bnav-island { display: flex; justify-content: center; }
        .store-bnav-island .store-bnav-bar { width: max-content; max-width: 100%; }
        /* منحنٍ: شريط ملاصق بتجويف دائري حول الزر البارز، والظل يتبع الانحناء (drop-shadow) */
        .store-bnav-notch { filter: drop-shadow(0 -2px 6px rgb(15 23 42 / .12)); }
        .dark .store-bnav-notch { filter: drop-shadow(0 -2px 8px rgb(0 0 0 / .5)); }
        .store-bnav-notch.store-bnav-shadow-none { filter: none; }
        .store-bnav-notch.store-bnav-shadow-strong { filter: drop-shadow(0 -4px 14px rgb(15 23 42 / .3)); }
        /* الخلفية في ::before لأن القناع يقص كل ما بداخله، ومنه الزر البارز */
        .store-bnav-notch .store-bnav-bar { isolation: isolate; padding-bottom: env(safe-area-inset-bottom); background: none; backdrop-filter: none; }
        .store-bnav-notch .store-bnav-bar::before { content: ''; position: absolute; inset: 0; z-index: -1; border-radius: var(--bn-r) var(--bn-r) 0 0; background: color-mix(in srgb, var(--bn-base) var(--bn-op), transparent); backdrop-filter: blur(12px);
            -webkit-mask: radial-gradient(circle 2.3rem at var(--bn-cx) .5rem, transparent 98%, #000 100%); mask: radial-gradient(circle 2.3rem at var(--bn-cx) .5rem, transparent 98%, #000 100%); }
        .store-bnav-notch.store-bnav-raised .store-bnav-logo > b { box-shadow: 0 8px 20px -6px rgb(15 23 42 / .35); }
        /* زجاجي «Liquid Glass» (TAS-3681): شفاف بتمويه وتشبّع قويين فوق المحتوى، ولمعة علوية وحافة داخلية فاتحة كالزجاج،
           وعلى المتصفحات بلا backdrop-filter تصير الخلفية شبه معتمة (92% على الأقل، أو معتمة بلا color-mix) فيبقى النص مقروءًا */
        /* العناصر أغمق من الافتراضي لأن الزجاج يمرر ألوان ما خلفه، فتبقى مقروءة فوق الصور الداكنة والفاتحة (طلب حسن، chat:59859)؛ ولون التاجر يغلبه */
        .store-bnav-glass { --bn-fg: var(--color-slate-800); }
        .dark .store-bnav-glass { --bn-fg: var(--color-slate-100); }
        .store-bnav-glass .store-bnav-item { text-shadow: 0 1px 1px rgb(255 255 255 / .35); }
        .dark .store-bnav-glass .store-bnav-item { text-shadow: 0 1px 2px rgb(0 0 0 / .45); }
        .store-bnav-glass .store-bnav-bar { backdrop-filter: blur(24px) saturate(190%); -webkit-backdrop-filter: blur(24px) saturate(190%); border-color: color-mix(in srgb, var(--color-white) 55%, transparent);
            background-image: linear-gradient(180deg, rgb(255 255 255 / .38), rgb(255 255 255 / .06) 55%, rgb(255 255 255 / .14));
            box-shadow: var(--bn-sh), inset 0 1px 0 rgb(255 255 255 / .65), inset 0 -1px 0 rgb(255 255 255 / .18); }
        .dark .store-bnav-glass .store-bnav-bar { border-color: color-mix(in srgb, var(--color-white) 14%, transparent);
            background-image: linear-gradient(180deg, rgb(255 255 255 / .10), rgb(255 255 255 / .02) 55%, rgb(255 255 255 / .05));
            box-shadow: var(--bn-sh), inset 0 1px 0 rgb(255 255 255 / .16); }
        @supports not ((backdrop-filter: blur(1px)) or (-webkit-backdrop-filter: blur(1px))) {
            .store-bnav-bar, .store-bnav-glass .store-bnav-bar { background-color: var(--bn-base); background-color: color-mix(in srgb, var(--bn-base) max(var(--bn-op), 92%), transparent); }
        }
        .store-bnav-item > span > svg, .store-bnav-item > span > img { width: var(--bn-ic) !important; height: var(--bn-ic) !important; }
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
        /* نقطة تحت الأيقونة (TAS-2870) */
        .store-bnav-ind-dot .store-bnav-item[aria-current]::before { bottom: .3rem; width: .35rem; height: .35rem; border-radius: 9999px; }
        .store-bnav-ind-dot:not(.store-bnav-icons) .store-bnav-item[aria-current]::before { bottom: .15rem; width: .25rem; height: .25rem; }
        /* يتمدد بنصه: النشط حبة فيها الأيقونة والاسم جنبًا إلى جنب، والباقي أيقونات */
        .store-bnav-ind-expand .store-bnav-bar:not(:has(.store-bnav-logo)) { display: flex !important; }
        .store-bnav-ind-expand .store-bnav-bar > li { flex: 1 1 0; transition: flex-grow .25s; }
        .store-bnav-ind-expand .store-bnav-bar > li:has([aria-current]:not(.store-bnav-logo)) { flex-grow: 2.2; }
        .store-bnav-ind-expand.store-bnav-island .store-bnav-bar > li { flex: 0 0 3.25rem; }
        .store-bnav-ind-expand.store-bnav-island .store-bnav-bar > li:has([aria-current]:not(.store-bnav-logo)) { flex: 0 0 auto; }
        .store-bnav-ind-expand.store-bnav-island .store-bnav-item[aria-current] { width: auto; padding: 0 1.1rem; }
        .store-bnav-ind-expand.store-bnav-island .store-bnav-item[aria-current] .store-bnav-label { max-width: 8rem; }
        .store-bnav-ind-expand .store-bnav-item { flex-direction: row; gap: .35rem; }
        .store-bnav-ind-expand .store-bnav-item:not([aria-current]) .store-bnav-label { display: none; }
        .store-bnav-ind-expand .store-bnav-item[aria-current] .store-bnav-label { font-size: 12px; padding: 0; flex: 0 1 auto; min-width: 0; }
        .store-bnav-ind-expand.store-bnav-island .store-bnav-item[aria-current] .store-bnav-label { flex: none; }
        .store-bnav-ind-expand .store-bnav-item[aria-current]::before { inset: .55rem .2rem; border-radius: 9999px; background: color-mix(in srgb, var(--bn-active) 14%, transparent); }
        /* الشعار: في الوسط بين العناصر، أو زر دائري بارز فوق الشريط */
        .store-bnav-logo > b > img, .store-bnav-logo > b > span:not([data-cart-count]) { width: 2rem; height: 2rem; border-radius: .6rem; object-fit: contain; }
        .store-bnav-logo > b > span:not([data-cart-count]) { display: grid; place-items: center; background: var(--bn-active); color: var(--bn-on); font-weight: 800; font-size: 1rem; }
        .store-bnav-raised .store-bnav-logo { overflow: visible; }
        .store-bnav-raised .store-bnav-logo > b { position: absolute; top: -1.25rem; display: grid; place-items: center; width: 3.5rem; height: 3.5rem; border-radius: 9999px; background: var(--color-white); box-shadow: 0 0 0 4px color-mix(in srgb, var(--bn-base) 100%, transparent), 0 8px 20px -6px rgb(15 23 42 / .35); }
        .dark .store-bnav-raised .store-bnav-logo > b { background: var(--color-slate-800); }
        .store-bnav-raised .store-bnav-logo > b > img, .store-bnav-raised .store-bnav-logo > b > span:not([data-cart-count]) { width: 2.4rem; height: 2.4rem; border-radius: 9999px; }
        /* الزر الأوسط بأيقونة عنصر (TAS-2870): دائرة بلون النشط */
        .store-bnav-center > b { position: relative; display: grid; place-items: center; width: 2.75rem; height: 2.75rem; border-radius: 9999px; background: var(--bn-active); color: var(--bn-on); }
        .store-bnav-raised .store-bnav-center > b { background: var(--bn-active); width: 3.5rem; height: 3.5rem; }
        .dark .store-bnav-raised .store-bnav-center > b { background: var(--bn-active); }
        .store-bnav-center > b > svg, .store-bnav-center > b > img { width: 1.6rem !important; height: 1.6rem !important; }
        .store-bnav-item.store-bnav-center[aria-current]::before { display: none; }
    }
</style>
