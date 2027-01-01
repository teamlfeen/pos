{{-- طريقة التحضير (TAS-4284، طلب حسن): قصة متحركة من أربعة مشاهد لكل صنف له prep.
     الجاهز: كيس الشراء، ثم المايكرويف بعدّاد، ثم الكسر والحشوة السائحة، ثم القضمات. والمفرزن: فتح العلبة بقطعها ونكهاتها، ثم الصينية، ثم الفرن بالحرارة والعدّاد، ثم التقديم.
     تعمل وحدها داخل نافذة الصنف وتتكرر (prepStory.mount)، وتُكبَّر إلى ملء الشاشة (prepStory.open). يقلّبها العميل بالضغط على طرفيها أو بالأسهم،
     وتتوقف ما دام يضغط عليها، وبلا حركة لمن طلب تقليلها --}}
@php
    $ps = [
        'ready' => [
            ['t' => __('اشتريتها جاهزة'), 's' => __('طازجة من المخبز في كيسها')],
            ['t' => __('سخّنها :n في المايكرويف'), 's' => __('على طبق، حتى تلين من الداخل')],
            ['t' => __('اكسرها نصفين'), 's' => __('وشاهد الحشوة وهي تسيل')],
            ['t' => __('قطعة قطعة… بالهناء'), 's' => __('ألذ ما تكون وهي دافئة')],
        ],
        'frozen' => [
            ['t' => __('افتح العلبة'), 's' => __(':pcs من العجين جاهزة ومقسّمة'), 'mix' => __(':pcs بنكهات مختلفة، جاهزة ومقسّمة')],
            ['t' => __('صفّها على الصينية'), 's' => __('على ورق زبدة، بمسافة بين كل قطعة')],
            ['t' => __('اخبزها على :temp° لمدة :n'), 's' => __('في فرن مسخَّن مسبقًا، حتى تحمرّ أطرافها')],
            ['t' => __('اتركها دقيقتين ثم قدّمها'), 's' => __('مقرمشة من الخارج وطرية من الداخل')],
        ],
    ];
@endphp
<style>
    #mStory { margin: auto; width: min(100% - 1.5rem, 26rem); border: 0; padding: 0; border-radius: 1.5rem; overflow: hidden; background: transparent }
    #mStory::backdrop { background: rgb(0 0 0 / .65) }
    .ps-wrap { position: relative; background: radial-gradient(120% 80% at 50% 0, #fff6ec, #f1dfcc); color: #3b2414 }
    .dark .ps-wrap { background: radial-gradient(120% 80% at 50% 0, #3a2a20, #1d1411); color: #f4e6dc }
    .ps-bars { position: absolute; inset-inline: .9rem; top: .7rem; z-index: 5; display: flex; gap: .3rem }
    .ps-bars i { flex: 1; height: .22rem; border-radius: 9999px; background: rgb(0 0 0 / .14); overflow: hidden } .dark .ps-bars i { background: rgb(255 255 255 / .18) }
    .ps-bars i::after { content: ''; display: block; height: 100%; width: 0; background: currentColor }
    .ps-bars i.is-done::after { width: 100% } .ps-bars i.is-on::after { animation: ps-bar var(--d, 3.6s) linear forwards }
    #mStory .ps-wrap { max-height: 100dvh }
    .ps-wrap.is-hold .ps-bars i.is-on::after, .ps-wrap.is-hold .ps-scene * { animation-play-state: paused !important }
    @keyframes ps-bar { to { width: 100% } }
    .ps-inline { border-radius: 1.25rem; overflow: hidden } .ps-inline .ps-stage { height: 16.5rem } .ps-inline .ps-cap { padding-top: .5rem }
    .ps-inline [data-ps-close], .ps-wrap:not(.ps-inline) [data-ps-full] { display: none } .ps-inline .ps-ding { inset-inline: .4rem auto }
    .ps-x { position: absolute; inset-inline-end: .6rem; top: 1.25rem; z-index: 6; display: grid; place-items: center; width: 2.2rem; height: 2.2rem; border-radius: 9999px; background: rgb(255 255 255 / .75); color: #3b2414 }
    .ps-stage { position: relative; height: 19rem; overflow: hidden; touch-action: manipulation; user-select: none; -webkit-user-select: none }
    .ps-scene { position: absolute; inset: 0; display: grid; place-items: center; opacity: 0; visibility: hidden; transition: opacity .35s ease }
    .ps-scene.is-on { opacity: 1; visibility: visible }
    .ps-cap { padding: .9rem 1.2rem 1.2rem; text-align: center }
    .ps-cap h4 { font-size: 1.15rem; font-weight: 800; line-height: 1.6rem } .ps-cap p { margin-top: .15rem; font-size: .85rem; opacity: .75 }
    .ps-nav { display: flex; align-items: center; justify-content: space-between; gap: .5rem; padding: 0 1rem 1rem }
    .ps-nav button { display: inline-flex; align-items: center; gap: .35rem; border-radius: 9999px; padding: .5rem .9rem; font-size: .8rem; font-weight: 700; background: rgb(0 0 0 / .06) } .dark .ps-nav button { background: rgb(255 255 255 / .1) }
    .ps-nav button[disabled] { opacity: .35 }
    .ps-disc { display: block; border-radius: 9999px; overflow: hidden; background: #e9d2b3; box-shadow: inset 0 -6px 12px rgb(0 0 0 / .25), 0 10px 18px -8px rgb(0 0 0 / .45) }
    .ps-disc img { width: 100%; height: 100%; object-fit: cover; transform: scale(1.3) }
    /* عجينة الكوكيز المرسومة: كرة فاتحة بقطع شوكولاتة، تكبر وتحمرّ في الفرن */
    .ps-dough { --b1: #fbe8c8; --b2: #ecc893; --b3: #d9ab6c; --c: #4a2c17; --top: none; display: block; width: 3.4rem; height: 3.4rem; border-radius: 46% 54% 50% 50%; background: radial-gradient(circle at 30% 35%, var(--c) 0 7%, transparent 8%), radial-gradient(circle at 64% 58%, var(--c) 0 6%, transparent 7%), radial-gradient(circle at 45% 72%, var(--c) 0 5%, transparent 6%), var(--top), radial-gradient(circle at 40% 35%, var(--b1), var(--b2) 70%, var(--b3)); box-shadow: 0 6px 10px -5px rgb(0 0 0 / .45) }
    /* نكهات العجين من اسم الصنف (Product::PREP_FLAVORS)، والمخبوز أغمق وأكثر تحميرًا */
    .ps-dough.f-red { --b1: #d9545e; --b2: #ae2633; --b3: #7f1622; --c: #f6efe3 }
    .ps-dough.f-matcha { --b1: #cfe3a0; --b2: #9cbf62; --b3: #6f923b; --c: #fbf7ec }
    .ps-dough.f-marble { --c: #2f190b; --top: radial-gradient(ellipse 70% 55% at 38% 44%, transparent 0 16%, #6b3f22d9 17% 27%, transparent 28% 39%, #6b3f22d9 40% 47%, transparent 48%) }
    .ps-dough.f-smores { --b1: #f1d9ae; --b2: #d9b47a; --b3: #b98a4e; --c: #3a1f0e; --top: radial-gradient(circle at 64% 30%, #fffdf8 0 13%, transparent 14%), radial-gradient(circle at 30% 62%, #fffdf8 0 11%, transparent 12%) }
    .ps-dough.f-choco { --b1: #8a5a3b; --b2: #5e3720; --b3: #3f2414; --c: #f3e2c7 }
    .ps-dough.f-lotus { --b1: #edc187; --b2: #cf9448; --b3: #a56a2c; --c: #7a4a1c }
    .ps-baked { border-radius: 50%; filter: brightness(.86) saturate(1.25) sepia(.25) }
    /* 1 الكيس */
    .ps-bag { position: relative; width: 10rem; height: 11rem; margin-top: 3rem; animation: ps-in .7s cubic-bezier(.3, 1.4, .5, 1) both }
    .ps-bag-body { position: absolute; inset: 2.2rem 0 0; z-index: 2; border-radius: .4rem .4rem .8rem .8rem; background: repeating-linear-gradient(90deg, rgb(0 0 0 / .04) 0 .5rem, transparent .5rem 1rem), linear-gradient(#d8b07e, #c49660); clip-path: polygon(0 0, 100% 0, 96% 100%, 4% 100%); display: grid; place-items: center; color: #5a3517; font-weight: 900; letter-spacing: .12em; font-size: .78rem }
    .ps-bag .ps-disc { position: absolute; left: 50%; top: -1.8rem; width: 6.4rem; height: 6.4rem; margin-left: -3.2rem; z-index: 1; animation: ps-peek 1.2s .5s cubic-bezier(.3, 1.4, .5, 1) both }
    @keyframes ps-in { from { transform: translateY(2.5rem) scale(.8); opacity: 0 } }
    @keyframes ps-peek { from { transform: translateY(3.5rem) } }
    /* 2 المايكرويف: نافذة يدور فيها الطبق، وشاشة عدّاد، وبخار ودنّة في النهاية */
    .ps-mw { position: relative; display: flex; gap: .55rem; width: 17rem; height: 10.5rem; padding: .7rem; border-radius: 1.1rem; background: linear-gradient(#f4f4f5, #d4d4d8); box-shadow: inset 0 -6px 0 rgb(0 0 0 / .12), 0 18px 26px -14px rgb(0 0 0 / .5) }
    .ps-mw-win { position: relative; flex: 1; overflow: hidden; border-radius: .6rem; background: #1c1917; box-shadow: inset 0 0 0 3px #a1a1aa }
    .ps-mw-win::before { content: ''; position: absolute; inset: 0; background: radial-gradient(circle at 50% 60%, rgb(253 224 71 / .55), transparent 70%); animation: ps-glow 1.4s ease-in-out infinite alternate }
    .ps-mw-win::after { content: ''; position: absolute; inset: 0; background: linear-gradient(115deg, rgb(255 255 255 / .22) 0 20%, transparent 30%) }
    .ps-mw-plate { position: absolute; left: 12%; right: 12%; bottom: 1rem; height: 1.6rem; border-radius: 50%; background: radial-gradient(#fafafa, #d4d4d8); }
    .ps-mw .ps-disc { position: absolute; left: 50%; bottom: 1.5rem; width: 5rem; height: 5rem; margin-left: -2.5rem; animation: ps-spin 2.2s linear infinite }
    .ps-mw-panel { display: flex; width: 4.2rem; flex-direction: column; gap: .45rem }
    .ps-mw-lcd { border-radius: .35rem; padding: .3rem .2rem; background: #052e16; color: #86efac; font: 700 .95rem/1.2rem ui-monospace, Menlo, monospace; text-align: center; direction: ltr }
    .ps-mw-panel i { height: .8rem; border-radius: .25rem; background: #a1a1aa } .ps-mw-panel i:nth-child(4) { margin-top: auto; height: 1.6rem; border-radius: 9999px; width: 1.6rem; align-self: center; background: radial-gradient(#e4e4e7, #71717a) }
    .ps-mw.is-ding .ps-mw-win::before { animation: none; opacity: 0 }
    .ps-mw.is-ding .ps-disc { animation: none }
    .ps-ding { position: absolute; top: -1.3rem; inset-inline-end: .4rem; padding: .15rem .6rem; border-radius: 9999px; background: #fff; color: #b45309; font-weight: 900; font-size: .8rem; transform: scale(0); transition: transform .35s cubic-bezier(.3, 1.6, .5, 1); box-shadow: 0 4px 10px rgb(0 0 0 / .2) }
    .ps-mw.is-ding .ps-ding { transform: scale(1) rotate(-6deg) }
    @keyframes ps-glow { to { opacity: .55 } }
    @keyframes ps-spin { to { transform: rotate(360deg) } }
    /* البخار */
    .ps-steam { position: absolute; display: flex; gap: .6rem; pointer-events: none }
    .ps-steam i { width: .5rem; height: 2.6rem; border-radius: 9999px; background: linear-gradient(transparent, rgb(255 255 255 / .9), transparent); filter: blur(2px); opacity: 0; animation: ps-steam 2.2s ease-in-out infinite }
    .ps-steam i:nth-child(2) { animation-delay: .5s } .ps-steam i:nth-child(3) { animation-delay: 1s }
    .dark .ps-steam i { background: linear-gradient(transparent, rgb(255 255 255 / .55), transparent) }
    @keyframes ps-steam { 0% { transform: translateY(1rem) scaleX(.8); opacity: 0 } 40% { opacity: .9 } 100% { transform: translateY(-1.6rem) scaleX(1.4) rotate(8deg); opacity: 0 } }
    /* 3 الكسر: نصفان يبتعدان، وخيوط الحشوة تمتد بينهما */
    .ps-break { position: relative; width: 12rem; height: 12rem }
    .ps-break .ps-disc { position: absolute; inset: 0; width: 100%; height: 100% }
    .ps-half-a { clip-path: polygon(0 0, 52% 0, 44% 22%, 54% 41%, 45% 62%, 53% 80%, 47% 100%, 0 100%); animation: ps-split-a 1.6s .3s cubic-bezier(.4, 0, .2, 1) both }
    .ps-half-b { clip-path: polygon(52% 0, 100% 0, 100% 100%, 47% 100%, 53% 80%, 45% 62%, 54% 41%, 44% 22%); animation: ps-split-b 1.6s .3s cubic-bezier(.4, 0, .2, 1) both }
    .ps-goo { position: absolute; inset: 0; z-index: 2; pointer-events: none; overflow: visible }
    .ps-goo path { fill: none; stroke: #c4842f; stroke-linecap: round; stroke-width: 5; transform-origin: 50% 50%; transform: scaleX(.05); animation: ps-goo 1.6s .3s cubic-bezier(.4, 0, .2, 1) both }
    .ps-goo path:nth-child(2) { stroke-width: 3.5; stroke: #e0a85a } .ps-goo path:nth-child(3) { stroke-width: 2.5 }
    @keyframes ps-split-a { to { transform: translateX(-1.6rem) rotate(-10deg) } }
    @keyframes ps-split-b { to { transform: translateX(1.6rem) rotate(10deg) } }
    @keyframes ps-goo { 60% { transform: scaleX(1.05) } 100% { transform: scaleX(1) } }
    /* 4 القضمات: قناع بدوائر تقضم الحافة واحدة بعد أخرى، وفتات يتساقط */
    .ps-bite { position: relative; width: 11rem; height: 11rem }
    .ps-bite .ps-disc { width: 100%; height: 100%; -webkit-mask: var(--m, none); mask: var(--m, none); transition: -webkit-mask .2s, mask .2s }
    .ps-crumbs i { position: absolute; width: .45rem; height: .35rem; border-radius: 40%; background: #b07a3f; opacity: 0; animation: ps-fall 1.1s ease-in forwards }
    @keyframes ps-fall { 0% { opacity: 1; transform: translate(0, 0) rotate(0) } 100% { opacity: 0; transform: translate(var(--x), 6rem) rotate(260deg) } }
    /* المفرزن 1: علبة مثلجة بنافذة تظهر فيها القطع بنكهاتها وملصق عددها، يتمزق شريطها العلوي وتقفز منها العجينة */
    .ps-pack { position: relative; width: 12rem; height: 13rem; margin-top: 2rem }
    .ps-pack-body { position: absolute; inset: 1.4rem 0 0; border-radius: .9rem; background: linear-gradient(135deg, rgb(255 255 255 / .75), rgb(219 234 254 / .55) 40%, rgb(191 219 254 / .7)), #e0f2fe; box-shadow: inset 0 0 0 2px rgb(255 255 255 / .8), 0 16px 24px -14px rgb(0 0 0 / .5); display: grid; place-items: center; overflow: hidden }
    .ps-pack-body::before { content: '❄ ❄ ❄'; position: absolute; top: .5rem; inset-inline: 0; text-align: center; color: #93c5fd; letter-spacing: .4rem }
    .ps-pack-win { display: grid; grid-template-columns: repeat(3, 1fr); gap: .45rem; margin-top: .9rem; padding: .65rem; border-radius: .7rem; background: rgb(255 255 255 / .55); box-shadow: inset 0 0 0 2px rgb(255 255 255 / .9), inset 0 6px 12px rgb(147 197 253 / .35) }
    .ps-pack-win .ps-dough { width: 2.3rem; height: 2.3rem; filter: saturate(.85) brightness(1.04); animation: ps-shiver 2.4s ease-in-out infinite }
    .ps-pack-win .ps-dough:nth-child(even) { animation-delay: .4s }
    .ps-pack-tag { position: absolute; bottom: .55rem; inset-inline-end: .55rem; padding: .15rem .6rem; border-radius: 9999px; background: #1e3a8a; color: #fff; font-weight: 900; font-size: .78rem; direction: ltr; transform: rotate(-6deg); box-shadow: 0 4px 8px rgb(0 0 0 / .25) }
    .ps-pack-tear { position: absolute; inset-inline: 0; top: 0; height: 1.8rem; border-radius: .9rem .9rem 0 0; background: linear-gradient(#bfdbfe, #e0f2fe); clip-path: polygon(0 0, 100% 0, 100% 70%, 92% 100%, 84% 70%, 76% 100%, 68% 70%, 60% 100%, 52% 70%, 44% 100%, 36% 70%, 28% 100%, 20% 70%, 12% 100%, 4% 70%, 0 100%); animation: ps-tear 1s .8s cubic-bezier(.5, 0, .5, 1) both }
    .ps-pack-out { position: absolute; left: 50%; top: 1rem; display: flex; gap: .3rem; transform: translateX(-50%) }
    .ps-pack-out .ps-dough { width: 2.6rem; height: 2.6rem; animation: ps-pop .8s cubic-bezier(.3, 1.5, .5, 1) both } .ps-pack-out .ps-dough:nth-child(1) { animation-delay: 1.5s } .ps-pack-out .ps-dough:nth-child(2) { animation-delay: 1.7s } .ps-pack-out .ps-dough:nth-child(3) { animation-delay: 1.9s }
    @keyframes ps-shiver { 50% { transform: translateY(-2px) rotate(-3deg) } }
    @keyframes ps-tear { to { transform: translate(5rem, -4rem) rotate(35deg); opacity: 0 } }
    @keyframes ps-pop { from { transform: translateY(4rem) scale(.4); opacity: 0 } 60% { opacity: 1 } to { transform: translateY(-2.2rem) } }
    /* المفرزن 2: صينية بورق زبدة، والعجينة تنزل قطعة قطعة */
    .ps-tray { display: grid; grid-template-columns: repeat(var(--cols, 3), 1fr); gap: 1.1rem; padding: 1.2rem 1.5rem; border-radius: .6rem; background: linear-gradient(#f8f4ea, #efe6d4); box-shadow: 0 0 0 .55rem #3f3f46, 0 0 0 .7rem #27272a, 0 20px 26px -10px rgb(0 0 0 / .55) }
    .ps-tray .ps-dough { animation: ps-place .55s cubic-bezier(.3, 1.4, .5, 1) both }
    @for ($i = 0; $i < 12; $i++) .ps-tray .ps-dough:nth-child({{ $i + 1 }}) { animation-delay: {{ round(0.2 + $i * ($i < 6 ? 0.32 : 0.16), 2) }}s } @endfor
    @keyframes ps-place { from { transform: translateY(-5rem) scale(1.2); opacity: 0 } }
    /* المفرزن 3: الفرن: باب بنافذة يتوهج، والعجينة تكبر وتحمرّ، ومؤشر الحرارة وعدّاد */
    .ps-oven { position: relative; width: 17.5rem; padding: .7rem .8rem 1rem; border-radius: 1rem; background: linear-gradient(#52525b, #27272a); box-shadow: 0 18px 26px -12px rgb(0 0 0 / .6) }
    .ps-oven-top { display: flex; align-items: center; justify-content: space-between; gap: .5rem; margin-bottom: .6rem }
    .ps-oven-knob { width: 1.5rem; height: 1.5rem; border-radius: 9999px; background: radial-gradient(#e4e4e7, #71717a); position: relative } .ps-oven-knob::after { content: ''; position: absolute; left: calc(50% - 1px); top: 2px; width: 2px; height: .55rem; background: #18181b; transform-origin: 50% .6rem; transform: rotate(120deg) }
    .ps-oven-lcd { flex: 1; display: flex; justify-content: space-between; border-radius: .35rem; padding: .25rem .5rem; background: #1c0a00; color: #fdba74; font: 700 .9rem/1.2rem ui-monospace, Menlo, monospace; direction: ltr }
    .ps-oven-door { position: relative; height: 8rem; border-radius: .6rem; overflow: hidden; background: #0c0a09; box-shadow: inset 0 0 0 4px #71717a }
    .ps-oven-door::before { content: ''; position: absolute; inset: 0; background: radial-gradient(circle at 50% 70%, rgb(251 146 60 / .75), rgb(234 88 12 / .25) 55%, transparent 75%); animation: ps-glow 1.1s ease-in-out infinite alternate }
    .ps-oven-door::after { content: ''; position: absolute; inset: 0; background: linear-gradient(115deg, rgb(255 255 255 / .16) 0 18%, transparent 28%) }
    .ps-oven-rack { position: absolute; left: 8%; right: 8%; bottom: 1.4rem; display: flex; justify-content: space-around; padding-bottom: .4rem; border-bottom: 3px solid #a1a1aa }
    .ps-oven-rack .ps-dough { width: 1.8rem; height: 1.8rem; animation: ps-bake 3.6s .3s ease-in-out both }
    @keyframes ps-bake { to { transform: scale(1.3, 1.05); filter: saturate(1.4) brightness(.84) sepia(.3) } }
    /* المفرزن 4: طبق التقديم بالكوكيز المخبوزة والبخار */
    .ps-plate { position: relative; display: flex; flex-wrap: wrap; align-content: center; align-items: center; justify-content: center; gap: .3rem; padding: 0 2.6rem; width: 15rem; height: 9rem; border-radius: 50%; background: radial-gradient(#fff 0 55%, #f1f5f9 56% 66%, #e2e8f0 67%); box-shadow: 0 18px 26px -14px rgb(0 0 0 / .45); animation: ps-in .7s cubic-bezier(.3, 1.4, .5, 1) both }
    .dark .ps-plate { background: radial-gradient(#334155 0 55%, #1e293b 56% 66%, #0f172a 67%) }
    .ps-plate .ps-dough { width: 3rem; height: 3rem; animation: ps-place .5s cubic-bezier(.3, 1.4, .5, 1) both }
    @for ($i = 0; $i < 6; $i++) .ps-plate .ps-dough:nth-child({{ $i + 1 }}) { animation-delay: {{ 0.3 + $i * 0.15 }}s } @endfor
    @media (prefers-reduced-motion: reduce) { .ps-scene *, .ps-scene *::before, .ps-scene *::after { animation: none !important } .ps-half-a { transform: translateX(-1.6rem) rotate(-10deg) } .ps-half-b { transform: translateX(1.6rem) rotate(10deg) } .ps-goo path { transform: none } }
</style>
<template id="psTpl">
    <div class="ps-wrap" role="region" aria-label="{{ __('طريقة التحضير') }}">
        <div class="ps-bars" aria-hidden="true"><i></i><i></i><i></i><i></i></div>
        <button type="button" class="ps-x" data-ps-close aria-label="{{ __('إغلاق') }}"><svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" aria-hidden="true"><path d="M6 6l12 12M18 6 6 18"/></svg></button>
        <button type="button" class="ps-x" data-ps-full aria-label="{{ __('شاهدها بملء الشاشة') }}"><svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 9V4h5M20 9V4h-5M4 15v5h5M20 15v5h-5"/></svg></button>
        <div class="ps-stage" data-ps-stage>
            {{-- الجاهز --}}
            <div class="ps-scene" data-ps="ready-0"><div class="ps-bag"><span class="ps-disc" data-ps-img></span><div class="ps-bag-body" data-ps-brand></div></div></div>
            <div class="ps-scene" data-ps="ready-1"><div class="ps-mw" data-ps-mw><span class="ps-ding">{{ __('دنننن!') }}</span><div class="ps-mw-win"><span class="ps-mw-plate"></span><span class="ps-disc" data-ps-img></span><span class="ps-steam" style="left:38%;top:12%" hidden data-ps-steam><i></i><i></i><i></i></span></div><div class="ps-mw-panel"><span class="ps-mw-lcd" data-ps-clock>0:00</span><i></i><i></i><i></i></div></div></div>
            <div class="ps-scene" data-ps="ready-2"><div class="ps-break"><span class="ps-disc ps-half-a" data-ps-img></span><span class="ps-disc ps-half-b" data-ps-img></span>
                <svg class="ps-goo" viewBox="0 0 100 100" aria-hidden="true"><path d="M40 42 Q50 50 60 42"/><path d="M41 55 Q50 66 59 55"/><path d="M42 68 Q50 74 58 68"/></svg>
                <span class="ps-steam" style="left:40%;top:-1.5rem"><i></i><i></i><i></i></span></div></div>
            <div class="ps-scene" data-ps="ready-3"><div class="ps-bite" data-ps-bite><span class="ps-disc" data-ps-img></span><span class="ps-crumbs" data-ps-crumbs></span></div></div>
            {{-- المفرزن: القطع بنكهاتها يرسمها السكربت في كل [data-ps-dough] --}}
            <div class="ps-scene" data-ps="frozen-0"><div class="ps-pack"><div class="ps-pack-body"><span class="ps-pack-win" data-ps-dough="win"></span><span class="ps-pack-tag" data-ps-tag></span></div><span class="ps-pack-tear"></span><span class="ps-pack-out" data-ps-dough="out"></span></div></div>
            <div class="ps-scene" data-ps="frozen-1"><div class="ps-tray" data-ps-dough="tray"></div></div>
            <div class="ps-scene" data-ps="frozen-2"><div class="ps-oven"><div class="ps-oven-top"><span class="ps-oven-knob"></span><span class="ps-oven-lcd"><b data-ps-temp></b><b data-ps-clock>0:00</b></span><span class="ps-oven-knob"></span></div><div class="ps-oven-door"><div class="ps-oven-rack" data-ps-dough="rack"></div></div></div></div>
            <div class="ps-scene" data-ps="frozen-3"><div class="ps-plate"><span style="display:contents" data-ps-dough="plate"></span><span class="ps-steam" style="left:36%;top:-1rem"><i></i><i></i><i></i></span></div></div>
        </div>
        <div class="ps-cap" aria-live="polite"><h4 data-ps-title></h4><p data-ps-sub></p></div>
        <div class="ps-nav">
            <button type="button" data-ps-prev><svg class="size-4 rtl:-scale-x-100" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m15 18-6-6 6-6"/></svg>{{ __('السابق') }}</button>
            <span class="text-xs font-bold opacity-60" data-ps-name></span>
            <button type="button" data-ps-next><span data-ps-next-label>{{ __('التالي') }}</span><svg class="size-4 rtl:-scale-x-100" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m9 18 6-6-6-6"/></svg></button>
        </div>
    </div>
</template>
<dialog id="mStory" aria-label="{{ __('طريقة التحضير') }}"></dialog>
<script>
    window.prepStory = (() => {
        const tpl = document.getElementById('psTpl'), dlg = document.getElementById('mStory'), S = @js($ps), brand = @js($brand ?? '');
        const W = @js(['next' => __('التالي'), 'again' => __('أعد القصة'), 'min' => __(':n دقيقة'), 'min1' => __('دقيقة واحدة'), 'min2' => __('دقيقتين'),
            'pcs1' => __('حبة واحدة'), 'pcs2' => __('حبتان'), 'pcs3' => __(':n حبات'), 'pcs11' => __(':n حبة'), 'mix' => __('مكس')]);
        const reduce = matchMedia('(prefers-reduced-motion: reduce)').matches, DUR = [3.8, 4.6, 4.2, 4.6];
        const minutes = n => n === 1 ? W.min1 : n === 2 ? W.min2 : W.min.replace(':n', n);
        const pcs = n => (n === 1 ? W.pcs1 : n === 2 ? W.pcs2 : n % 100 >= 3 && n % 100 <= 10 ? W.pcs3 : W.pcs11).replace(':n', n);
        // مشغّل القصة داخل root: المدمج في نافذة الصنف يتكرر وحده (loop)، والكبير في نافذة ملء الشاشة يقف عند آخر مشهد
        function player(root, loop) {
            root.replaceChildren(tpl.content.cloneNode(true));
            const wrap = root.firstElementChild, q = s => wrap.querySelector(s), qa = s => wrap.querySelectorAll(s);
            if (loop) wrap.classList.add('ps-inline');
            let item = null, kind = 'ready', at = 0, timer = null, clock = null, hold = false, left = 0, started = 0, alive = false, down = 0;
            const fill = s => s.replace(':n', minutes(item.prep.minutes)).replace(':temp', item.prep.temp ?? '').replace(':pcs', pcs(item.prep.pieces || 6));
            function count(el, from, ms) {
                clearInterval(clock); const t0 = performance.now();
                const fmt = v => Math.floor(v / 60) + ':' + String(Math.floor(v % 60)).padStart(2, '0');
                el.textContent = fmt(from); if (reduce) { el.textContent = fmt(0); return; }
                clock = setInterval(() => { if (hold) return; const p = Math.min(1, (performance.now() - t0) / ms); el.textContent = fmt(Math.ceil(from * (1 - p))); if (p >= 1) clearInterval(clock); }, 60);
            }
            function bites(box) {
                const marks = ['radial-gradient(circle at 96% 30%, #0000 18%, #000 18.5%)', 'radial-gradient(circle at 80% 92%, #0000 20%, #000 20.5%)', 'radial-gradient(circle at 18% 86%, #0000 22%, #000 22.5%)'];
                const disc = box.querySelector('.ps-disc'), crumbs = box.querySelector('[data-ps-crumbs]'); disc.style.setProperty('--m', 'none');
                marks.forEach((m, i) => setTimeout(() => {
                    if (!alive || !box.isConnected) return;
                    disc.style.setProperty('--m', marks.slice(0, i + 1).join(',')); disc.style.webkitMaskComposite = 'source-in'; disc.style.maskComposite = 'intersect';
                    crumbs.innerHTML = Array.from({length: 7}, (_, k) => `<i style="left:${[88, 76, 24][i] + (k - 3) * 2}%;top:${[30, 88, 84][i]}%;--x:${(k - 3) * 10}px;animation-delay:${k * 40}ms"></i>`).join('');
                }, reduce ? 0 : 700 + i * 1100));
            }
            // قطع العلبة بنكهاتها: النافذة والصينية حتى 6 و12، والفرن والطبق حتى 6، والقافزة من العلبة 3
            function doughs() {
                const f = item.prep.flavors?.length ? item.prep.flavors : Array(6).fill('classic'), n = f.length;
                const draw = (k, cls = '') => Array.from({length: k}, (_, i) => `<i class="ps-dough f-${f[i % n]} ${cls}"></i>`).join('');
                const max = {win: 6, out: 3, tray: 12, rack: 6, plate: 6};
                qa('[data-ps-dough]').forEach(el => { const w = el.dataset.psDough; el.innerHTML = draw(Math.min(n, max[w]), w === 'plate' ? 'ps-baked' : ''); });
                q('.ps-tray').style.setProperty('--cols', Math.min(n, 12) > 6 ? 4 : Math.min(3, n));
                q('[data-ps-tag]').textContent = (item.prep.mix ? W.mix + ' ' : '') + '×' + n;
            }
            function show(i) {
                at = Math.max(0, Math.min(3, i)); clearTimeout(timer); clearInterval(clock);
                qa('.ps-scene').forEach(s => s.classList.remove('is-on'));
                const sc = q(`[data-ps="${kind}-${at}"]`);
                // إعادة تشغيل الحركة: إخراج المشهد من الشجرة وإعادته
                sc.replaceWith(sc.cloneNode(true)); const scene = q(`[data-ps="${kind}-${at}"]`); void scene.offsetWidth; scene.classList.add('is-on');
                qa('.ps-bars i').forEach((b, k) => { b.classList.toggle('is-done', k < at); b.classList.remove('is-on'); b.style.setProperty('--d', DUR[at] + 's'); });
                void wrap.offsetWidth; qa('.ps-bars i')[at].classList.add('is-on');
                const step = S[kind][at];
                q('[data-ps-title]').textContent = fill(step.t); q('[data-ps-sub]').textContent = fill(item.prep.mix && step.mix ? step.mix : step.s);
                q('[data-ps-prev]').disabled = at === 0; q('[data-ps-next-label]').textContent = at === 3 ? W.again : W.next;
                if (kind === 'ready' && at === 1) {
                    const mw = scene.querySelector('[data-ps-mw]'); count(scene.querySelector('[data-ps-clock]'), Math.min(599, item.prep.minutes * 60), 2600);
                    setTimeout(() => { mw.classList.add('is-ding'); scene.querySelector('[data-ps-steam]').hidden = false; }, reduce ? 0 : 2700);
                }
                if (kind === 'frozen' && at === 2) { scene.querySelector('[data-ps-temp]').textContent = item.prep.temp + '°C'; count(scene.querySelector('[data-ps-clock]'), item.prep.minutes * 60, 3300); }
                if (kind === 'ready' && at === 3) bites(scene.querySelector('[data-ps-bite]'));
                left = DUR[at] * 1000; started = performance.now(); if (!reduce) timer = setTimeout(next, left);
            }
            function next() {
                if (at < 3) return show(at + 1);
                clearTimeout(timer); qa('.ps-bars i')[3].classList.replace('is-on', 'is-done');
                if (loop && !reduce) timer = setTimeout(() => alive && show(0), 2600);
            }
            function start(p, from = 0) {
                item = p; kind = p.prep.kind === 'frozen' ? 'frozen' : 'ready'; alive = true;
                const img = p.img ? `<img src="${String(p.img).replace(/"/g, '&quot;')}" alt="">` : '';
                qa('[data-ps-img]').forEach(el => { el.innerHTML = img; }); qa('[data-ps-brand]').forEach(el => { el.textContent = brand; });
                q('[data-ps-name]').textContent = p.card || p.name;
                if (kind === 'frozen') doughs();
                show(from);
            }
            function stop() { alive = false; hold = false; wrap.classList.remove('is-hold'); clearTimeout(timer); clearInterval(clock); }
            q('[data-ps-close]').addEventListener('click', () => dlg.close());
            q('[data-ps-full]').addEventListener('click', () => item && full(item, at));
            q('[data-ps-prev]').addEventListener('click', () => show(at - 1));
            q('[data-ps-next]').addEventListener('click', () => at === 3 ? show(0) : show(at + 1));
            // الضغط على طرفي المشهد يقلّبه، والضغط المطوّل يوقفه، والتمرير بالإصبع فوقه لا يقلّبه
            const stage = q('[data-ps-stage]');
            stage.addEventListener('pointerdown', () => { if (!alive) return; down = performance.now(); hold = true; wrap.classList.add('is-hold'); clearTimeout(timer); left -= performance.now() - started; });
            const release = (e) => {
                if (!hold) return; hold = false; wrap.classList.remove('is-hold');
                if (e?.type === 'pointerup' && performance.now() - down < 250) { const r = stage.getBoundingClientRect(), x = (e.clientX - r.left) / r.width, rtl = getComputedStyle(stage).direction === 'rtl'; if (rtl ? x < .35 : x > .65) return next(); if (rtl ? x > .65 : x < .35) return show(at - 1); }
                started = performance.now(); if (!reduce) timer = setTimeout(next, Math.max(300, left));
            };
            stage.addEventListener('pointerup', release); stage.addEventListener('pointercancel', release); stage.addEventListener('pointerleave', release);
            return { start, stop, get at() { return at; }, get item() { return item; } };
        }
        const big = player(dlg, false); let small = null, host = null;
        function full(p, from = 0) { small?.stop(); if (!dlg.open) dlg.showModal(); big.start(p, from); }
        dlg.addEventListener('close', () => { big.stop(); if (small?.item && host?.isConnected && !host.hidden && host.closest('dialog')?.open) small.start(small.item, big.at); });
        dlg.addEventListener('click', e => { if (e.target === dlg) dlg.close(); });
        return {
            open: p => p?.prep && full(p),
            // داخل نافذة الصنف: تبدأ وحدها حين تُفتح، وتختفي للصنف الذي لا قصة له
            mount(el, p) { small?.stop(); el.hidden = !p?.prep; if (!p?.prep) return; if (host !== el) { small = player(el, true); host = el; } small.start(p); },
            stop: () => small?.stop(),
        };
    })();
</script>
