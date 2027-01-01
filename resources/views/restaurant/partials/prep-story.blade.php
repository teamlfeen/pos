{{-- طريقة التحضير (TAS-4284، طلب حسن): قصة متحركة من أربعة مشاهد لكل صنف له prep.
     الجاهز: كيس الشراء، ثم المايكرويف بعدّاد، ثم الكسر والحشوة السائحة، ثم القضمات. والمفرزن: فتح العلبة بقطعها ونكهاتها، ثم الصينية، ثم الفرن بالحرارة والعدّاد، ثم التقديم.
     تعمل وحدها داخل نافذة الصنف وتتكرر (prepStory.mount)، وتُكبَّر إلى ملء الشاشة (prepStory.open). يقلّبها العميل بالضغط على طرفيها أو بالأسهم،
     وتتوقف ما دام يضغط عليها، وبلا حركة لمن طلب تقليلها.
     الرسم واقعي (طلب حسن 01/01): كل قطعة كوكيز صورة SVG يولّدها السكربت (psArt) بإضاءة على ملمس العجين وتشققات وقطع شوكولاتة وظلال، بنكهة الصنف،
     والخامات (الكرتون، وورق الزبدة، والرخام) نقوش مولّدة، والأجهزة بطبقات معدن وزجاج وضوء في CSS --}}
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
    .ps-wrap { position: relative; background: #f7efe6; color: #3b2414 }
    .dark .ps-wrap { background: #1f1814; color: #f4e6dc }
    .ps-bars { position: absolute; inset-inline: .9rem; top: .7rem; z-index: 5; display: flex; gap: .3rem }
    .ps-bars i { flex: 1; height: .22rem; border-radius: 9999px; background: rgb(255 255 255 / .45); box-shadow: 0 1px 2px rgb(0 0 0 / .25); overflow: hidden }
    .ps-bars i::after { content: ''; display: block; height: 100%; width: 0; background: #fff }
    .ps-bars i.is-done::after { width: 100% } .ps-bars i.is-on::after { animation: ps-bar var(--d, 3.6s) linear forwards }
    #mStory .ps-wrap { max-height: 100dvh }
    .ps-wrap.is-hold .ps-bars i.is-on::after, .ps-wrap.is-hold .ps-scene * { animation-play-state: paused !important }
    @keyframes ps-bar { to { width: 100% } }
    .ps-inline { border-radius: 1.25rem; overflow: hidden } .ps-inline .ps-stage { height: 16.5rem } .ps-inline .ps-cap { padding-top: .5rem }
    .ps-inline [data-ps-close], .ps-wrap:not(.ps-inline) [data-ps-full] { display: none } .ps-inline .ps-ding { inset-inline: .4rem auto }
    .ps-x { position: absolute; inset-inline-end: .6rem; top: 1.25rem; z-index: 6; display: grid; place-items: center; width: 2.2rem; height: 2.2rem; border-radius: 9999px; background: rgb(255 255 255 / .8); color: #3b2414; box-shadow: 0 2px 6px rgb(0 0 0 / .2) }
    /* سطح الطاولة: رخام فاتح بعروق ناعمة وضوء علوي دافئ، وفي الداكن حجر داكن */
    .ps-stage { position: relative; height: 19rem; overflow: hidden; touch-action: manipulation; user-select: none; -webkit-user-select: none; background: var(--ps-marble, none) center / cover, #efe6db }
    .dark .ps-stage { background: var(--ps-stone, none) center / cover, #2a231f }
    .ps-stage::before { content: ''; position: absolute; inset: 0; z-index: 0; pointer-events: none; background: radial-gradient(80% 65% at 45% 28%, rgb(255 246 228 / .55), transparent 70%), linear-gradient(transparent 55%, rgb(70 40 15 / .16)) }
    .dark .ps-stage::before { background: radial-gradient(80% 65% at 45% 28%, rgb(255 220 170 / .12), transparent 70%), linear-gradient(transparent 50%, rgb(0 0 0 / .35)) }
    .ps-scene { position: absolute; inset: 0; z-index: 1; display: grid; place-items: center; opacity: 0; visibility: hidden; transition: opacity .35s ease }
    .ps-scene.is-on { opacity: 1; visibility: visible }
    .ps-cap { padding: .9rem 1.2rem 1.2rem; text-align: center }
    .ps-cap h4 { font-size: 1.15rem; font-weight: 800; line-height: 1.6rem } .ps-cap p { margin-top: .15rem; font-size: .85rem; opacity: .75 }
    .ps-nav { display: flex; align-items: center; justify-content: space-between; gap: .5rem; padding: 0 1rem 1rem }
    .ps-nav button { display: inline-flex; align-items: center; gap: .35rem; border-radius: 9999px; padding: .5rem .9rem; font-size: .8rem; font-weight: 700; background: rgb(0 0 0 / .06) } .dark .ps-nav button { background: rgb(255 255 255 / .1) }
    .ps-nav button[disabled] { opacity: .35 }
    /* قطعة الكوكيز: صورة مولّدة فيها ظلها، فلا تُقص ولا تُلوَّن هنا */
    .ps-dough { position: relative; display: block; width: 3.4rem; height: 3.4rem; flex: none }
    .ps-dough img, .ps-ck { display: block; width: 100%; height: 100%; pointer-events: none; -webkit-user-drag: none }
    .ps-bk img { position: absolute; inset: 0 }
    /* 1 الكيس: ورق كرافت بطيّة مسننة، وورق زبدة، والكوكيز تطل منه */
    .ps-bag { position: relative; width: 10.5rem; height: 12rem; margin-top: 2.5rem; animation: ps-in .7s cubic-bezier(.3, 1.4, .5, 1) both; filter: drop-shadow(0 14px 14px rgb(50 25 5 / .35)) }
    .ps-bag::before { content: ''; position: absolute; inset: 1.6rem .4rem auto; height: 3rem; border-radius: .3rem .3rem 0 0; background: linear-gradient(rgb(0 0 0 / .28), rgb(0 0 0 / .12)), var(--ps-kraft, #b98e5f) 0 0 / 9rem; z-index: 0 }
    .ps-bag-paper { position: absolute; left: 1.4rem; right: 1.4rem; top: .9rem; height: 3rem; z-index: 1; background: linear-gradient(100deg, #fffdf8, #f1ebdf 60%, #fbf8f1); clip-path: polygon(0 18%, 8% 0, 16% 14%, 25% 2%, 34% 16%, 43% 0, 52% 12%, 61% 1%, 70% 15%, 79% 0, 88% 13%, 100% 3%, 100% 100%, 0 100%); transform: rotate(-4deg); opacity: .96 }
    .ps-bag .ps-ck { position: absolute; left: 50%; top: -2.6rem; width: 8.2rem; height: 8.2rem; margin-left: -4.1rem; z-index: 2; animation: ps-peek 1.2s .5s cubic-bezier(.3, 1.4, .5, 1) both }
    .ps-bag-body { position: absolute; inset: 2.4rem 0 0; z-index: 3; display: grid; place-items: center; color: #4a2a10; font-weight: 900; letter-spacing: .12em; font-size: .8rem; background: linear-gradient(90deg, rgb(40 20 5 / .28), transparent 14%, rgb(255 255 255 / .1) 48%, transparent 60%, rgb(40 20 5 / .32)), linear-gradient(rgb(255 255 255 / .12), transparent 30%, rgb(40 20 5 / .12)), var(--ps-kraft, #c49a6a) 0 0 / 9rem; clip-path: polygon(0 4%, 4% 0, 8% 4%, 12% 0, 16% 4%, 20% 0, 24% 4%, 28% 0, 32% 4%, 36% 0, 40% 4%, 44% 0, 48% 4%, 52% 0, 56% 4%, 60% 0, 64% 4%, 68% 0, 72% 4%, 76% 0, 80% 4%, 84% 0, 88% 4%, 92% 0, 96% 4%, 100% 0, 98% 100%, 2% 100%); border-radius: 0 0 .5rem .5rem }
    .ps-bag-body span { mix-blend-mode: multiply; opacity: .85; font-family: Georgia, 'Times New Roman', serif; font-size: 1rem; letter-spacing: .04em }
    .ps-bag-body::after { content: ''; position: absolute; left: 22%; right: 22%; bottom: 18%; height: 1px; background: rgb(74 42 16 / .45) }
    @keyframes ps-in { from { transform: translateY(2.5rem) scale(.8); opacity: 0 } }
    @keyframes ps-peek { from { transform: translateY(3.5rem) } }
    /* معدن مصقول بخطوط فرشاة، للمايكرويف والفرن */
    .ps-steel { background: repeating-linear-gradient(90deg, rgb(255 255 255 / .07) 0 1px, rgb(0 0 0 / .035) 1px 2px, transparent 2px 3px), linear-gradient(180deg, #f0f1f3, #cfd2d6 38%, #b7bbc1 52%, #d6d9dd 80%, #c4c7cc) }
    .dark .ps-steel { background: repeating-linear-gradient(90deg, rgb(255 255 255 / .05) 0 1px, rgb(0 0 0 / .05) 1px 2px, transparent 2px 3px), linear-gradient(180deg, #c9ccd1, #a3a7ad 40%, #8d9197 55%, #aeb2b8) }
    /* 2 المايكرويف: باب زجاجي بشبكة معدنية، وطبق زجاجي يدور بمنظور، وضوء داخلي دافئ، ولوحة مفاتيح بشاشة مضيئة */
    .ps-mw { position: relative; display: flex; gap: .45rem; width: 17.5rem; height: 10.6rem; padding: .55rem; border-radius: .8rem; box-shadow: inset 0 1px 0 rgb(255 255 255 / .9), inset 0 -3px 4px rgb(0 0 0 / .22), 0 2px 2px rgb(0 0 0 / .25), 0 26px 30px -16px rgb(40 20 5 / .6) }
    .ps-mw::before, .ps-mw::after { content: ''; position: absolute; bottom: -.35rem; width: 1.6rem; height: .4rem; border-radius: 0 0 .3rem .3rem; background: #1c1c1e } .ps-mw::before { left: 1.2rem } .ps-mw::after { right: 1.2rem }
    .ps-mw-door { position: relative; flex: 1; padding: .5rem; border-radius: .5rem; background: linear-gradient(160deg, #35373c, #15161a 60%, #202226); box-shadow: inset 0 1px 0 rgb(255 255 255 / .18), 0 0 0 1px rgb(0 0 0 / .5) }
    .ps-mw-door::after { content: ''; position: absolute; top: 12%; bottom: 12%; inset-inline-end: -.32rem; width: .32rem; border-radius: .2rem; background: linear-gradient(90deg, #9a9ea4, #f4f5f6 40%, #8b8f95); box-shadow: 0 2px 4px rgb(0 0 0 / .4) }
    [dir=rtl] .ps-mw-door::after { inset-inline-end: auto; inset-inline-start: -.32rem }
    .ps-mw-win { position: relative; height: 100%; overflow: hidden; border-radius: .3rem; background: #0b0a09; box-shadow: inset 0 0 0 1px #000, inset 0 0 12px rgb(0 0 0 / .8) }
    .ps-mw-cav { position: absolute; inset: 0; background: linear-gradient(90deg, rgb(60 30 5 / .55), transparent 16%, transparent 84%, rgb(60 30 5 / .55)), linear-gradient(transparent 58%, rgb(90 50 10 / .35) 60%, rgb(40 20 5 / .5)), radial-gradient(ellipse 75% 70% at 50% 18%, #fff4d2, #f4cd7f 38%, #c48a3a 70%, #5c3810); transition: filter .5s }
    .ps-mw-cav::before { content: ''; position: absolute; inset: 0; background: radial-gradient(ellipse 60% 45% at 50% 20%, rgb(255 250 225 / .6), transparent 70%); animation: ps-glow 1.6s ease-in-out infinite alternate }
    .ps-mw-turn { position: absolute; left: 50%; bottom: .5rem; width: 9rem; height: 9rem; margin-left: -4.5rem; transform: scaleY(.46); transform-origin: 50% 100% }
    .ps-mw-plate { position: absolute; inset: 0; border-radius: 50%; background: radial-gradient(circle, rgb(255 255 255 / .35) 0 48%, rgb(255 255 255 / .12) 50% 88%, rgb(255 255 255 / .55) 90%, rgb(255 255 255 / .2) 94%, transparent 96%); box-shadow: 0 .4rem .6rem rgb(60 30 5 / .45) }
    /* الطبق يُرى مائلًا بتصغير رأسي (يعمل في كل المتصفحات)، وسُمك القطعة طبقتان أغمق تحتها */
    .ps-mw-spin { position: absolute; inset: 0; translate: 0 var(--z, 0); animation: ps-spin 4s linear infinite }
    .ps-mw-spin img { position: absolute; left: 11%; top: 11%; width: 78%; height: 78% }
    .ps-mw-spin.z2 { --z: .55rem; filter: brightness(.42) } .ps-mw-spin.z1 { --z: .3rem; filter: brightness(.62) }
    /* الشبكة المعدنية على الزجاج: ثقوب يمر منها الضوء، وانعكاس مائل */
    .ps-mw-win::after { content: ''; position: absolute; inset: 0; z-index: 3; pointer-events: none; background: linear-gradient(112deg, rgb(255 255 255 / .26) 0 14%, rgb(255 255 255 / .06) 24%, transparent 34%), radial-gradient(circle, transparent 0 1.1px, rgb(8 8 8 / .36) 1.4px) 0 0 / 3.4px 3.4px }
    .ps-mw-panel { display: flex; width: 4.1rem; flex-direction: column; gap: .4rem; padding: .45rem .4rem; border-radius: .4rem; background: linear-gradient(#24262b, #0f1013); box-shadow: inset 0 1px 0 rgb(255 255 255 / .14), 0 0 0 1px rgb(0 0 0 / .45) }
    .ps-mw-lcd { border-radius: .25rem; padding: .28rem .2rem; background: #04110c; color: #7dffd0; text-shadow: 0 0 6px rgb(62 230 168 / .9); font: 700 .95rem/1.15rem ui-monospace, Menlo, monospace; text-align: center; direction: ltr; box-shadow: inset 0 1px 3px #000 }
    .ps-mw-keys { display: grid; grid-template-columns: repeat(3, 1fr); gap: .22rem }
    .ps-mw-keys i { height: .5rem; border-radius: .14rem; background: linear-gradient(#50535a, #2b2d32); box-shadow: inset 0 1px 0 rgb(255 255 255 / .16), 0 1px 1px #000 }
    .ps-mw-go { margin-top: auto; height: 1.15rem; border-radius: .25rem; background: linear-gradient(#e8eaed, #a5a9ae); box-shadow: inset 0 1px 0 #fff, 0 1px 2px #000 }
    .ps-mw.is-ding .ps-mw-cav { filter: brightness(.55) saturate(.75) }
    .ps-mw.is-ding .ps-mw-cav::before, .ps-mw.is-ding .ps-mw-spin { animation: none }
    .ps-ding { position: absolute; top: -1.3rem; inset-inline-end: .4rem; z-index: 4; padding: .15rem .6rem; border-radius: 9999px; background: #fff; color: #b45309; font-weight: 900; font-size: .8rem; transform: scale(0); transition: transform .35s cubic-bezier(.3, 1.6, .5, 1); box-shadow: 0 4px 10px rgb(0 0 0 / .2) }
    .ps-mw.is-ding .ps-ding { transform: scale(1) rotate(-6deg) }
    @keyframes ps-glow { to { opacity: .45 } }
    @keyframes ps-spin { to { transform: rotate(360deg) } }
    /* البخار: خيوط ناعمة تتلوّى وتتلاشى */
    .ps-steam { position: absolute; z-index: 4; display: flex; gap: .35rem; pointer-events: none }
    .ps-steam i { width: .9rem; height: 3.2rem; border-radius: 50%; background: radial-gradient(ellipse 40% 50%, rgb(255 255 255 / .85), transparent 70%); filter: blur(4px); opacity: 0; animation: ps-steam 2.6s ease-in-out infinite }
    .ps-steam i:nth-child(2) { animation-delay: .7s } .ps-steam i:nth-child(3) { animation-delay: 1.4s }
    .dark .ps-steam i { background: radial-gradient(ellipse 40% 50%, rgb(255 255 255 / .5), transparent 70%) }
    @keyframes ps-steam { 0% { transform: translateY(1.2rem) scaleX(.7) skewX(0); opacity: 0 } 35% { opacity: .75 } 70% { transform: translateY(-.6rem) scaleX(1.2) skewX(12deg) } 100% { transform: translateY(-2rem) scaleX(1.6) skewX(-10deg); opacity: 0 } }
    /* 3 الكسر: نصفان بحافة مكسورة يظهر فيها لب الكوكيز، وخيوط حشوة لامعة تمتد بينهما ثم تقطر */
    .ps-break { position: relative; width: 13rem; height: 13rem }
    .ps-break .ps-ck { position: absolute; inset: 0; z-index: 1; filter: drop-shadow(0 10px 9px rgb(50 25 5 / .4)) drop-shadow(0 2px 2px rgb(40 20 5 / .45)) }
    .ps-half-a { animation: ps-split-a 1.6s .3s cubic-bezier(.4, 0, .2, 1) both } .ps-half-b { animation: ps-split-b 1.6s .3s cubic-bezier(.4, 0, .2, 1) both }
    .ps-goo { position: absolute; inset: 0; z-index: 0; pointer-events: none; overflow: visible }
    .ps-goo .s { transform-box: fill-box; transform-origin: 50% 50%; transform: scaleX(.05); animation: ps-goo 1.6s .3s cubic-bezier(.4, 0, .2, 1) both }
    .ps-goo .d { transform-box: fill-box; transform-origin: 50% 0; animation: ps-drip 2.4s 1.5s ease-in both }
    @keyframes ps-split-a { to { transform: translateX(-1.9rem) rotate(-9deg) } }
    @keyframes ps-split-b { to { transform: translateX(1.9rem) rotate(9deg) } }
    @keyframes ps-goo { 60% { transform: scaleX(1.06) } 100% { transform: scaleX(1) } }
    @keyframes ps-drip { from { transform: scaleY(0) } 70% { transform: scaleY(1) } to { transform: scaleY(1.15) translateY(2px) } }
    /* 4 القضمات: قناع بآثار أسنان، وتحته لب الكوكيز يظهر على حافة كل قضمة، وفتات يتساقط */
    .ps-bite { position: relative; width: 12rem; height: 12rem; filter: drop-shadow(0 9px 8px rgb(50 25 5 / .35)) drop-shadow(0 2px 1.5px rgb(40 20 5 / .45)) }
    .ps-bite .ps-ck { position: absolute; inset: 0; -webkit-mask: var(--m, none) 0 0 / 100% 100%; mask: var(--m, none) 0 0 / 100% 100% }
    .ps-crumbs i { position: absolute; width: .5rem; height: .4rem; border-radius: 45% 30% 50% 35%; background: radial-gradient(circle at 35% 30%, var(--cr1, #e2b36e), var(--cr2, #9a6428)); box-shadow: 0 1px 1px rgb(0 0 0 / .25); opacity: 0; animation: ps-fall 1.1s ease-in forwards }
    .ps-crumbs i:nth-child(3n) { width: .3rem; height: .28rem } .ps-crumbs i:nth-child(4n) { width: .65rem; height: .45rem }
    @keyframes ps-fall { 0% { opacity: 1; transform: translate(0, 0) rotate(0) } 100% { opacity: 0; transform: translate(var(--x), 6rem) rotate(260deg) } }
    /* المفرزن 1: علبة كرتون كرافت بنافذة شفافة عليها صقيع، وفيها القطع في أكواب ورقية، وغطاء ينفتح وتقفز منه العجينة */
    .ps-pack { position: relative; width: 13rem; height: 12.5rem; margin-top: 2.5rem; perspective: 30rem; filter: drop-shadow(0 16px 14px rgb(40 20 5 / .38)) }
    .ps-pack-lid { position: absolute; inset: .2rem .05rem auto; height: 2.2rem; z-index: 3; border-radius: .35rem .35rem .15rem .15rem; background: linear-gradient(rgb(255 255 255 / .16), rgb(40 20 5 / .22)), var(--ps-kraft, #b98e5f) 0 0 / 9rem; box-shadow: inset 0 -2px 0 rgb(40 20 5 / .25); transform-origin: 50% 0; animation: ps-lid 1.1s .7s cubic-bezier(.5, 0, .3, 1) both }
    .ps-pack-lid::after { content: ''; position: absolute; left: 42%; right: 42%; bottom: -.35rem; height: .55rem; border-radius: 0 0 .5rem .5rem; background: inherit }
    .ps-pack-body { position: absolute; inset: 2rem 0 0; z-index: 2; border-radius: .35rem; background: linear-gradient(90deg, rgb(40 20 5 / .2), transparent 10%, rgb(255 255 255 / .1) 45%, transparent 70%, rgb(40 20 5 / .24)), var(--ps-kraft, #c49a6a) 0 0 / 9rem; box-shadow: inset 0 0 0 1px rgb(60 30 5 / .25); display: flex; flex-direction: column; align-items: center; overflow: hidden }
    .ps-pack-brand { margin-top: .4rem; color: #3f230c; mix-blend-mode: multiply; font: 700 .8rem/1rem Georgia, 'Times New Roman', serif; letter-spacing: .06em; opacity: .85 }
    .ps-pack-win { position: relative; display: grid; grid-template-columns: repeat(3, 1fr); gap: .15rem; margin-top: .3rem; padding: .35rem .4rem; border-radius: .6rem; background: linear-gradient(#3a2414, #24150b); box-shadow: inset 0 3px 8px rgb(0 0 0 / .7), 0 0 0 2px rgb(60 30 5 / .35), 0 1px 0 3px rgb(255 240 215 / .25) }
    /* الكوب الورقي المضلّع تحت كل قطعة */
    .ps-pack-win .ps-dough { width: 3rem; height: 3rem; border-radius: 50%; background: radial-gradient(circle, #fffdf8 0 52%, transparent 53%), repeating-conic-gradient(#f4efe6 0 7deg, #d9d1c4 7deg 14deg); box-shadow: 0 1px 2px rgb(0 0 0 / .5) }
    .ps-pack-win .ps-dough img { transform: scale(1.2); animation: ps-shiver 2.4s ease-in-out infinite }
    .ps-pack-win .ps-dough:nth-child(even) img { animation-delay: .4s }
    /* غشاء النافذة: لمعة وصقيع وبخار بارد */
    .ps-pack-win::after { content: ''; position: absolute; inset: 0; border-radius: inherit; pointer-events: none; background: linear-gradient(118deg, rgb(255 255 255 / .42) 0 10%, rgb(255 255 255 / .08) 22%, transparent 34%, transparent 70%, rgb(255 255 255 / .14) 82%, transparent 90%), var(--ps-frost, none) 0 0 / 7rem; box-shadow: inset 0 0 14px rgb(220 238 255 / .55) }
    .ps-pack-tag { position: absolute; bottom: .5rem; inset-inline-end: .5rem; display: grid; place-items: center; min-width: 3.2rem; padding: .35rem .55rem; border-radius: 9999px; background: radial-gradient(circle at 35% 30%, #fff, #f1efe9); color: #3b2414; font-weight: 900; font-size: .78rem; direction: ltr; transform: rotate(-8deg); box-shadow: 0 2px 3px rgb(0 0 0 / .3), inset 0 0 0 2px #2a170b, inset 0 0 0 3.5px #fff }
    .ps-pack-cold { position: absolute; left: 50%; bottom: .2rem; z-index: 1; font-size: .62rem; font-weight: 800; color: #1f3b5a; letter-spacing: .05em; transform: translateX(-50%); mix-blend-mode: multiply; opacity: .75; white-space: nowrap; direction: ltr; unicode-bidi: isolate }
    .ps-pack-out { position: absolute; left: 50%; top: 1.6rem; z-index: 2; display: flex; gap: .1rem; transform: translateX(-50%) }
    .ps-pack-out .ps-dough { width: 3.4rem; height: 3.4rem; animation: ps-pop .8s cubic-bezier(.3, 1.5, .5, 1) both } .ps-pack-out .ps-dough:nth-child(1) { animation-delay: 1.6s } .ps-pack-out .ps-dough:nth-child(2) { animation-delay: 1.8s } .ps-pack-out .ps-dough:nth-child(3) { animation-delay: 2s }
    .ps-mist { position: absolute; inset: 1rem -1rem auto; height: 5rem; z-index: 4; pointer-events: none; background: radial-gradient(ellipse 40% 50% at 30% 60%, rgb(235 245 255 / .7), transparent 70%), radial-gradient(ellipse 35% 45% at 70% 50%, rgb(235 245 255 / .6), transparent 70%); filter: blur(6px); opacity: 0; animation: ps-mist 2.6s 1.2s ease-out both }
    @keyframes ps-shiver { 50% { transform: scale(1.2) translateY(-1px) rotate(-3deg) } }
    @keyframes ps-lid { to { transform: rotateX(118deg) } }
    @keyframes ps-pop { from { transform: translateY(4rem) scale(.4); opacity: 0 } 60% { opacity: 1 } to { transform: translateY(-2.6rem) } }
    @keyframes ps-mist { 0% { opacity: 0; transform: translateY(1rem) } 40% { opacity: .9 } 100% { opacity: 0; transform: translateY(-2.5rem) scale(1.3) } }
    /* المفرزن 2: صينية ألمنيوم بحافة ملفوفة، وعليها ورق زبدة مجعّد، والعجينة تنزل قطعة قطعة */
    .ps-pan { padding: .6rem; border-radius: .7rem; background: linear-gradient(135deg, #e4e6e9, #a9aeb4 28%, #eef0f2 52%, #9aa0a7 76%, #d3d6d9); box-shadow: inset 0 0 0 1px rgb(255 255 255 / .7), inset 0 0 0 .35rem rgb(255 255 255 / .12), inset 0 -2px 3px rgb(0 0 0 / .3), 0 2px 3px rgb(0 0 0 / .3), 0 22px 24px -12px rgb(40 20 5 / .55); transform: perspective(40rem) rotateX(18deg) }
    .ps-tray { display: grid; grid-template-columns: repeat(var(--cols, 3), 1fr); gap: .35rem .6rem; padding: .6rem .9rem; border-radius: .3rem; background: var(--ps-parch, none) center / cover, #f5eee1; box-shadow: inset 0 2px 6px rgb(0 0 0 / .28), inset 0 0 0 1px rgb(0 0 0 / .08) }
    .ps-tray .ps-dough { width: 3.6rem; height: 3.6rem; animation: ps-place .55s cubic-bezier(.3, 1.4, .5, 1) both }
    @for ($i = 0; $i < 12; $i++) .ps-tray .ps-dough:nth-child({{ $i + 1 }}) { animation-delay: {{ round(0.2 + $i * ($i < 6 ? 0.32 : 0.16), 2) }}s } @endfor
    @keyframes ps-place { from { transform: translateY(-5rem) scale(1.2); opacity: 0 } }
    /* المفرزن 3: فرن بلوحة تحكم بمقابض معدنية مخرّشة وشاشة، وباب زجاج أسود يظهر منه التجويف المضاء وسلك التسخين المتوهج، والعجينة تنتفخ وتحمرّ */
    .ps-oven { position: relative; width: 17.5rem; padding: .5rem .6rem .8rem; border-radius: .7rem; box-shadow: inset 0 1px 0 rgb(255 255 255 / .9), inset 0 -3px 4px rgb(0 0 0 / .25), 0 2px 2px rgb(0 0 0 / .25), 0 26px 30px -14px rgb(40 20 5 / .6) }
    .ps-oven-top { display: flex; align-items: center; justify-content: space-between; gap: .5rem; margin-bottom: .55rem; padding: .3rem .4rem; border-radius: .4rem; background: linear-gradient(#1d1e22, #0c0d0f); box-shadow: inset 0 1px 0 rgb(255 255 255 / .14) }
    .ps-oven-knob { position: relative; width: 1.5rem; height: 1.5rem; flex: none; border-radius: 9999px; background: radial-gradient(circle at 38% 32%, rgb(255 255 255 / .85), transparent 38%), repeating-conic-gradient(rgb(0 0 0 / .16) 0 4deg, rgb(255 255 255 / .12) 4deg 8deg), radial-gradient(circle, #d8dbdf 0 55%, #8d9298 80%, #5d6167); box-shadow: 0 2px 3px rgb(0 0 0 / .7) }
    .ps-oven-knob::after { content: ''; position: absolute; left: calc(50% - 1px); top: 2px; width: 2px; height: .5rem; border-radius: 1px; background: #1b1b1d; transform-origin: 50% .62rem; transform: rotate(120deg) }
    .ps-oven-lcd { flex: 1; display: flex; justify-content: space-between; border-radius: .25rem; padding: .2rem .5rem; background: #0a0402; color: #ffb066; text-shadow: 0 0 7px rgb(255 120 30 / .9); font: 700 .9rem/1.2rem ui-monospace, Menlo, monospace; direction: ltr; box-shadow: inset 0 1px 3px #000 }
    .ps-oven-handle { height: .5rem; margin: 0 1.2rem .35rem; border-radius: .3rem; background: linear-gradient(#f7f8f9, #a5aab0 55%, #7d8289); box-shadow: 0 3px 4px rgb(0 0 0 / .35) }
    .ps-oven-door { position: relative; height: 8.2rem; padding: .45rem; border-radius: .5rem; background: linear-gradient(170deg, #2a2b2f, #0b0b0d 45%, #18191c); box-shadow: inset 0 1px 0 rgb(255 255 255 / .16), 0 0 0 1px rgb(0 0 0 / .5) }
    .ps-oven-cav { position: relative; height: 100%; overflow: hidden; border-radius: .3rem; background: linear-gradient(90deg, rgb(0 0 0 / .55), transparent 14%, transparent 86%, rgb(0 0 0 / .55)), radial-gradient(ellipse 80% 70% at 50% 8%, rgb(255 180 90 / .85), rgb(200 90 30 / .45) 45%, transparent 75%), linear-gradient(#4a3024, #24140d 60%, #160c07); box-shadow: inset 0 0 14px rgb(0 0 0 / .85) }
    .ps-oven-cav::before { content: ''; position: absolute; inset: 0; background: radial-gradient(ellipse 70% 55% at 50% 10%, rgb(255 190 110 / .55), transparent 70%); animation: ps-glow 1.2s ease-in-out infinite alternate }
    .ps-oven-heat { position: absolute; left: 8%; right: 8%; top: .45rem; height: .28rem; border-radius: 9999px; background: repeating-linear-gradient(90deg, #ff7a2a 0 .5rem, #c2300b .5rem .6rem); box-shadow: 0 0 6px 1px rgb(255 100 20 / .9), 0 0 18px 4px rgb(255 80 0 / .45); animation: ps-heat 1.1s ease-in-out infinite alternate }
    .ps-oven-rack { position: absolute; left: 50%; bottom: .1rem; width: 12.5rem; margin-left: -6.25rem; display: flex; flex-wrap: wrap; justify-content: center; gap: 0 .1rem; padding: .3rem .5rem; border-radius: .3rem; background: linear-gradient(#3b3d41, #1c1d20); box-shadow: 0 0 0 2px #55585d, 0 .3rem .4rem rgb(0 0 0 / .6); transform: perspective(16rem) rotateX(48deg); transform-origin: 50% 100% }
    .ps-oven-rack::after { content: ''; position: absolute; inset: 0; border-radius: inherit; pointer-events: none; background: linear-gradient(rgb(255 170 80 / .28), transparent 70%) }
    .ps-oven-rack .ps-dough { width: 3.7rem; height: 3.7rem; margin: -.35rem 0 }
    .ps-oven-door::after { content: ''; position: absolute; inset: 0; z-index: 3; pointer-events: none; border-radius: inherit; background: linear-gradient(162deg, rgb(255 255 255 / .2) 0 12%, rgb(255 255 255 / .04) 24%, transparent 32%), linear-gradient(0deg, rgb(255 255 255 / .06), transparent 25%) }
    .ps-bk .r { animation: ps-bake-r 3.6s .3s ease-in-out both } .ps-bk .b { animation: ps-bake-b 3.6s .3s ease-in-out both }
    @keyframes ps-bake-r { 55% { opacity: 1 } to { opacity: 0; transform: scale(1.22) } }
    @keyframes ps-bake-b { from { opacity: 0; transform: scale(.82) } 40% { opacity: 0 } to { opacity: 1; transform: scale(1) } }
    @keyframes ps-heat { to { filter: brightness(1.25) } }
    /* المفرزن 4: طبق خزف أبيض بحافة لامعة، والكوكيز المخبوزة عليه والبخار */
    .ps-plate { position: relative; display: flex; flex-wrap: wrap; align-content: center; align-items: center; justify-content: center; gap: 0 .05rem; padding: 0 2.4rem; width: 16rem; height: 10rem; border-radius: 50%; background: radial-gradient(ellipse at 50% 50%, #fdfdfc 0 52%, #eceef0 56%, #fbfbfa 61%, #e4e7ea 67%, #f8f9f9 71%, #d8dce0 73%, transparent 74%); box-shadow: 0 2px 2px rgb(0 0 0 / .12), 0 20px 22px -12px rgb(40 20 5 / .5); animation: ps-in .7s cubic-bezier(.3, 1.4, .5, 1) both }
    .ps-plate::before { content: ''; position: absolute; inset: 0; border-radius: 50%; pointer-events: none; background: radial-gradient(ellipse 30% 14% at 30% 16%, rgb(255 255 255 / .95), transparent 70%), radial-gradient(ellipse 20% 10% at 74% 86%, rgb(255 255 255 / .7), transparent 70%) }
    .ps-plate .ps-dough { width: 3.6rem; height: 3.6rem; margin: -.35rem -.1rem; animation: ps-place .5s cubic-bezier(.3, 1.4, .5, 1) both }
    @for ($i = 0; $i < 6; $i++) .ps-plate .ps-dough:nth-child({{ $i + 1 }}) { animation-delay: {{ 0.3 + $i * 0.15 }}s } @endfor
    @media (prefers-reduced-motion: reduce) { .ps-scene *, .ps-scene *::before, .ps-scene *::after { animation: none !important } .ps-half-a { transform: translateX(-1.9rem) rotate(-9deg) } .ps-half-b { transform: translateX(1.9rem) rotate(9deg) } .ps-goo .s { transform: none } .ps-bk .r { opacity: 0 } .ps-pack-lid { transform: rotateX(118deg) } .ps-mist { display: none } }
</style>
<template id="psTpl">
    <div class="ps-wrap" role="region" aria-label="{{ __('طريقة التحضير') }}">
        <div class="ps-bars" aria-hidden="true"><i></i><i></i><i></i><i></i></div>
        <button type="button" class="ps-x" data-ps-close aria-label="{{ __('إغلاق') }}"><svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" aria-hidden="true"><path d="M6 6l12 12M18 6 6 18"/></svg></button>
        <button type="button" class="ps-x" data-ps-full aria-label="{{ __('شاهدها بملء الشاشة') }}"><svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 9V4h5M20 9V4h-5M4 15v5h5M20 15v5h-5"/></svg></button>
        <div class="ps-stage" data-ps-stage>
            {{-- الجاهز: الكوكيز يرسمها السكربت في كل [data-ps-ck] بنكهة الصنف --}}
            <div class="ps-scene" data-ps="ready-0"><div class="ps-bag"><span class="ps-bag-paper"></span><img class="ps-ck" data-ps-ck="baked" alt=""><div class="ps-bag-body"><span data-ps-brand></span></div></div></div>
            <div class="ps-scene" data-ps="ready-1"><div class="ps-mw ps-steel" data-ps-mw><span class="ps-ding">{{ __('دنننن!') }}</span>
                <div class="ps-mw-door"><div class="ps-mw-win"><div class="ps-mw-cav"><div class="ps-mw-turn"><span class="ps-mw-plate"></span><div class="ps-mw-spin z2"><img data-ps-ck="baked" alt=""></div><div class="ps-mw-spin z1"><img data-ps-ck="baked" alt=""></div><div class="ps-mw-spin"><img data-ps-ck="baked" alt=""></div></div></div><span class="ps-steam" style="left:34%;top:10%" hidden data-ps-steam><i></i><i></i><i></i></span></div></div>
                <div class="ps-mw-panel"><span class="ps-mw-lcd" data-ps-clock>0:00</span><span class="ps-mw-keys"><i></i><i></i><i></i><i></i><i></i><i></i><i></i><i></i><i></i></span><span class="ps-mw-go"></span></div></div></div>
            <div class="ps-scene" data-ps="ready-2"><div class="ps-break"><img class="ps-ck ps-half-a" data-ps-ck="half-a" alt=""><img class="ps-ck ps-half-b" data-ps-ck="half-b" alt="">
                <svg class="ps-goo" viewBox="0 0 100 100" aria-hidden="true"><defs><linearGradient id="psGoo" x1="0" y1="0" x2="0" y2="1"><stop offset="0" style="stop-color:var(--f1, #8a5228)"/><stop offset="1" style="stop-color:var(--f2, #3a1c0a)"/></linearGradient></defs>
                    <g fill="url(#psGoo)"><path class="s" d="M32 48 C42 56.5 58 56.5 68 48 L68 57 C58 59.5 42 59.5 32 57Z"/><path class="s" d="M33 38 C43 42.5 57 42.5 67 38 L67 40.6 C57 44.2 43 44.2 33 40.6Z" opacity=".85"/><path class="d" d="M48.6 56.5 C48.4 62 47.4 66.5 49.8 69.8 C52.2 66.5 51.4 62 51.2 56.5Z"/></g>
                    <g fill="none" stroke="#fff" stroke-linecap="round"><path class="s" stroke-width="1" opacity=".55" d="M35 50.6 C44 57.2 56 57.2 65 50.6"/><path class="s" stroke-width=".5" opacity=".5" d="M35 39.3 C44 43.2 56 43.2 65 39.3"/><path class="d" stroke-width=".6" opacity=".5" d="M49.3 58.5 C49.1 62.5 48.8 65.5 49.6 67.5"/></g></svg>
                <span class="ps-steam" style="left:38%;top:-1.5rem"><i></i><i></i><i></i></span></div></div>
            <div class="ps-scene" data-ps="ready-3"><div class="ps-bite" data-ps-bite><img class="ps-ck" data-ps-ck="crumb" alt=""><img class="ps-ck" data-ps-ck="bite" alt=""><span class="ps-crumbs" data-ps-crumbs></span></div></div>
            {{-- المفرزن: القطع بنكهاتها يرسمها السكربت في كل [data-ps-dough] --}}
            <div class="ps-scene" data-ps="frozen-0"><div class="ps-pack"><span class="ps-pack-lid"></span><div class="ps-pack-body"><span class="ps-pack-brand" data-ps-brand></span><span class="ps-pack-win" data-ps-dough="win"></span><span class="ps-pack-cold">❄ -18°C</span><span class="ps-pack-tag" data-ps-tag></span></div><span class="ps-pack-out" data-ps-dough="out"></span><span class="ps-mist"></span></div></div>
            <div class="ps-scene" data-ps="frozen-1"><div class="ps-pan"><div class="ps-tray" data-ps-dough="tray"></div></div></div>
            <div class="ps-scene" data-ps="frozen-2"><div class="ps-oven ps-steel"><div class="ps-oven-top"><span class="ps-oven-knob"></span><span class="ps-oven-lcd"><b data-ps-temp></b><b data-ps-clock>0:00</b></span><span class="ps-oven-knob"></span></div><div class="ps-oven-handle"></div><div class="ps-oven-door"><div class="ps-oven-cav"><span class="ps-oven-heat"></span><div class="ps-oven-rack" data-ps-dough="rack"></div></div></div></div></div>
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
    // رسم واقعي للكوكيز والخامات: صور SVG تُولَّد مرة وتُحفظ، فيرسمها المتصفح كصورة عادية بلا كلفة أثناء الحركة
    window.psArt = (() => {
        // لكل نكهة: ألوان السطح المخبوز من الوسط إلى الحافة، واللب، وقطعها، وحشوتها السائلة
        const DARK = ['#5b3219', '#24110a'], MILK = ['#8f5a33', '#4a2811'], WHITE = ['#fffaf0', '#e3cfa8'];
        const PAL = {
            classic: {hi: '#f2cd92', mid: '#dcaa63', edge: '#bd7f38', rim: '#8e5522', in: '#f1d7a4', chips: [DARK, DARK, MILK], fill: ['#8a5228', '#3a1c0a']},
            choco: {hi: '#7e4d30', mid: '#5c341d', edge: '#45240f', rim: '#2c160a', in: '#6d4025', chips: [WHITE, DARK, WHITE], fill: ['#5a2d14', '#1e0c04'], salt: true},
            red: {hi: '#cc4650', mid: '#a6252f', edge: '#821722', rim: '#5a0d15', in: '#bb3540', chips: [WHITE], fill: ['#e6a852', '#a8621c']},
            matcha: {hi: '#bcd37f', mid: '#97b558', edge: '#78943c', rim: '#5a7328', in: '#c2d78d', chips: [WHITE], fill: ['#fff3da', '#e6cc98']},
            marble: {hi: '#f2cd92', mid: '#dcaa63', edge: '#bd7f38', rim: '#8e5522', in: '#f1d7a4', chips: [DARK], fill: ['#7a4420', '#2e1507'], swirl: '#5a3019'},
            smores: {hi: '#f3d195', mid: '#ddac68', edge: '#bf8742', rim: '#8e5a24', in: '#f3dbab', chips: [DARK, MILK], fill: ['#fffaf0', '#e8d2ae'], mallow: true},
            lotus: {hi: '#ebbb78', mid: '#cf9149', edge: '#ab6c2a', rim: '#7d4a17', in: '#efcf98', chips: [MILK], fill: ['#cf8f40', '#8a5418'], biscoff: true},
        };
        const memo = {}, r1 = n => Math.round(n * 10) / 10;
        const rng = s => () => { s = s + 0x6D2B79F5 | 0; let t = Math.imul(s ^ s >>> 15, 1 | s); t = t + Math.imul(t ^ t >>> 7, 61 | t) ^ t; return ((t ^ t >>> 14) >>> 0) / 4294967296; };
        const mix = (a, b, t) => '#' + [1, 3, 5].map(i => Math.round(parseInt(a.substr(i, 2), 16) * (1 - t) + parseInt(b.substr(i, 2), 16) * t).toString(16).padStart(2, '0')).join('');
        const uri = s => 'data:image/svg+xml;charset=utf-8,' + encodeURIComponent(s);
        const svg = (body, vb = '-60 -60 120 120', wh = '') => `<svg xmlns="http://www.w3.org/2000/svg" viewBox="${vb}" ${wh}>${body}</svg>`;
        // منحنى مغلق ناعم يمر بالنقاط
        const smooth = p => { const n = p.length; let d = `M${r1(p[0][0])} ${r1(p[0][1])}`; for (let i = 0; i < n; i++) { const a = p[(i - 1 + n) % n], b = p[i], c = p[(i + 1) % n], e = p[(i + 2) % n]; d += `C${r1(b[0] + (c[0] - a[0]) / 6)} ${r1(b[1] + (c[1] - a[1]) / 6)} ${r1(c[0] - (e[0] - b[0]) / 6)} ${r1(c[1] - (e[1] - b[1]) / 6)} ${r1(c[0])} ${r1(c[1])}`; } return d + 'Z'; };
        const poly = p => 'M' + p.map(q => r1(q[0]) + ' ' + r1(q[1])).join('L') + 'Z';
        const blob = (r, cx, cy, R, n, jit) => Array.from({length: n}, (_, i) => { const a = i / n * 6.2832 + r() * .5, rr = R * (1 + (r() - .5) * jit); return [cx + Math.cos(a) * rr, cy + Math.sin(a) * rr]; });
        // الكوكيز: dough عجينة، وfrozen عجينة مثلجة، وbaked مخبوزة، وcrumb لبّها من الداخل، وhalf-a/half-b نصفاها بعد الكسر
        function cookie(fl, st, seed = 1) {
            const key = fl + st + seed; if (memo[key]) return memo[key];
            const P = PAL[fl] || PAL.classic, r = rng(seed * 7919 + fl.length * 131 + 7), half = st.startsWith('half');
            const baked = st === 'baked' || st === 'bite' || st === 'crumb' || half, crumb = st === 'crumb', R = crumb ? 41 : baked ? 44 : 33, sd = seed * 37 + fl.length;
            const c = crumb ? {hi: mix(P.in, '#ffffff', .1), mid: P.in, edge: mix(P.in, P.mid, .45), rim: P.mid} : baked ? P : {hi: mix(P.hi, '#ffffff', .3), mid: mix(P.mid, '#ffffff', .12), edge: mix(P.mid, P.edge, .7), rim: mix(P.edge, P.rim, .5)};
            const ph = [r() * 6.3, r() * 6.3, r() * 6.3];
            const edge = Array.from({length: 48}, (_, i) => { const a = i / 48 * 6.2832, k = 1 + .035 * Math.sin(2 * a + ph[0]) + .025 * Math.sin(3 * a + ph[1]) + (baked ? .02 : .01) * Math.sin(7 * a + ph[2]) + (r() - .5) * (baked ? .018 : .006); return [Math.cos(a) * R * k, Math.sin(a) * R * k]; });
            const body = smooth(edge);
            let defs = `<radialGradient id="g" cx="${baked ? .44 : .38}" cy="${baked ? .42 : .34}" r="${baked ? .62 : .68}"><stop offset="0" stop-color="${c.hi}"/><stop offset=".55" stop-color="${c.mid}"/><stop offset=".86" stop-color="${c.edge}"/><stop offset="1" stop-color="${c.rim}"/></radialGradient>`
                + `<filter id="t" x="-20%" y="-20%" width="140%" height="140%"><feTurbulence type="fractalNoise" baseFrequency="${crumb ? .2 : baked ? .085 : .075}" numOctaves="4" seed="${sd}"/><feDiffuseLighting surfaceScale="${crumb ? 2.6 : baked ? 3 : 2.4}" diffuseConstant="1.18" lighting-color="#fff"><feDistantLight azimuth="235" elevation="${baked ? 48 : 58}"/></feDiffuseLighting><feComposite in2="SourceGraphic" operator="arithmetic" k1="1.2"/><feComposite in2="SourceAlpha" operator="in"/></filter>`
                + '<filter id="s" x="-50%" y="-50%" width="200%" height="200%"><feGaussianBlur stdDeviation="4"/></filter><filter id="b" x="-50%" y="-50%" width="200%" height="200%"><feGaussianBlur stdDeviation=".7"/></filter>'
                + `<clipPath id="c"><path d="${body}"/></clipPath>`;
            let tex = `<path d="${body}" fill="url(#g)"/>`, top = '';
            // عروق الماربل داخل العجين
            if (P.swirl && !crumb) for (let k = 0; k < 3; k++) { let x = -R * 1.1, y = -R * .55 + k * R * .55 + (r() - .5) * 10, d = `M${r1(x)} ${r1(y)}`; while (x < R * 1.1) { const nx = x + 9 + r() * 9, ny = y + (r() - .5) * 22; d += ` Q${r1((x + nx) / 2 + (r() - .5) * 8)} ${r1(y + (r() - .5) * 26)} ${r1(nx)} ${r1(ny)}`; x = nx; y = ny; } tex += `<path d="${d}" stroke="${baked ? P.swirl : mix(P.swirl, '#ffffff', .15)}" stroke-width="${r1(2.5 + r() * 3.5)}" fill="none" stroke-linecap="round" opacity=".8" clip-path="url(#c)" filter="url(#b)"/>`; }
            // الشقوق: خطوط متعرجة غائرة، بحافة مضيئة من جهة الضوء المقابلة
            if (baked && !crumb) {
                const crack = mix(P.rim, '#000000', .35), lit = mix(P.hi, '#ffffff', .35);
                for (let k = 0, n = 6 + (r() * 4 | 0); k < n; k++) {
                    let a = r() * 6.28, d = R * (.1 + r() * .5), x = Math.cos(a) * d, y = Math.sin(a) * d, dir = a + (r() < .5 ? 0 : 1.57) + (r() - .5) * .8; const p = [[x, y]];
                    for (let j = 0, m = 4 + (r() * 4 | 0); j < m; j++) { dir += (r() - .5) * 1.1; x += Math.cos(dir) * (2.5 + r() * 3); y += Math.sin(dir) * (2.5 + r() * 3); if (Math.hypot(x, y) > R * .84) break; p.push([x, y]); }
                    const d2 = 'M' + p.map(q => r1(q[0]) + ' ' + r1(q[1])).join('L'), w = r1(1 + r() * 1.3);
                    top += `<path d="${d2}" stroke="${crack}" stroke-width="${w}" opacity=".62" fill="none" stroke-linecap="round" stroke-linejoin="round" filter="url(#b)"/><path d="${d2}" transform="translate(.8 .9)" stroke="${lit}" stroke-width=".6" opacity=".5" fill="none" stroke-linecap="round"/>`;
                }
            }
            // قطع الشوكولاتة: مضلعات غير منتظمة بظل تحتها ولمعة على حافتها، والمخبوزة ذائبة قليلًا
            const chips = [], want = crumb ? 5 : baked ? 8 + (r() * 3 | 0) : 5 + (r() * 2 | 0);
            for (let tries = 0; chips.length < want && tries < 80; tries++) { const a = r() * 6.28, d = Math.sqrt(r()) * R * (baked ? .74 : .66), x = Math.cos(a) * d, y = Math.sin(a) * d, s = (baked ? 3.6 : 3) + r() * (baked ? 3.2 : 2.4); if (chips.every(q => Math.hypot(q[0] - x, q[1] - y) > q[2] + s + 1)) chips.push([x, y, s]); }
            chips.forEach(([x, y, s], k) => {
                const col = P.chips[k % P.chips.length], id = 'k' + k, pts = blob(r, x, y, s, 5 + (r() * 3 | 0), .55), d = crumb ? smooth(pts) : poly(pts);
                defs += `<linearGradient id="${id}" x1="0" y1="0" x2="1" y2="1"><stop stop-color="${mix(col[0], '#ffffff', .12)}"/><stop offset="1" stop-color="${col[1]}"/></linearGradient>`;
                top += `<path d="${d}" transform="translate(.9 1.3)" fill="#1a0b03" opacity=".45" filter="url(#b)"/><path d="${d}" fill="url(#${id})" stroke="url(#${id})" stroke-width="${baked ? 1.4 : .7}" stroke-linejoin="round"/>`
                    + `<path d="${d}" transform="translate(${r1(x * .45 - 0.7)} ${r1(y * .45 - 0.8)}) scale(.55)" fill="#fff" opacity="${col === WHITE ? .5 : .2}" filter="url(#b)"/>`;
            });
            // إضافات النكهة: مارشملو محمّص وفتات بسكويت للسمورز، وقطع بسكويت لوتس وصوص كراميل، وملح للشوكولاتة
            if (P.mallow && !crumb) for (let k = 0; k < 2; k++) { const x = (k ? 1 : -1) * R * (.25 + r() * .15), y = (r() - .5) * R * .6, pts = blob(r, x, y, baked ? 9 : 7, 9, .25); defs += `<radialGradient id="m${k}" cx=".42" cy=".38" r=".62"><stop stop-color="#fffdf6"/><stop offset=".5" stop-color="#f7ead2"/><stop offset=".82" stop-color="${baked ? '#d9a35a' : '#efdcba'}"/><stop offset="1" stop-color="${baked ? '#8c5020' : '#d8bf98'}"/></radialGradient>`; top += `<path d="${smooth(pts)}" transform="translate(1 1.6)" fill="#2a1505" opacity=".35" filter="url(#b)"/><path d="${smooth(pts)}" fill="url(#m${k})"/>`; }
            if (P.biscoff && !crumb) { for (let k = 0; k < 3; k++) { const x = (r() - .5) * R, y = (r() - .5) * R, w = 7 + r() * 4; top += `<g transform="translate(${r1(x)} ${r1(y)}) rotate(${r1(r() * 90)})"><rect x="${r1(-w / 2 + .8)}" y="-2.2" width="${r1(w)}" height="5.4" rx="1" fill="#2a1505" opacity=".35" filter="url(#b)"/><rect x="${r1(-w / 2)}" y="-3" width="${r1(w)}" height="5.4" rx="1" fill="#c78a45"/><rect x="${r1(-w / 2 + 1)}" y="-2" width="${r1(w - 2)}" height="1.2" fill="#e6b277" opacity=".8"/></g>`; }
                if (baked) top += `<path d="M${-R * .6} ${-R * .2} q6 -9 12 0 t12 0 t12 0 t12 0 t10 0" stroke="#9a5a1c" stroke-width="2.4" fill="none" stroke-linecap="round" opacity=".9" clip-path="url(#c)"/><path d="M${-R * .6} ${-R * .2 - .6} q6 -9 12 0 t12 0 t12 0 t12 0 t10 0" stroke="#f2c27c" stroke-width=".6" fill="none" opacity=".7" clip-path="url(#c)"/>`; }
            if (P.salt && baked && !crumb) for (let k = 0; k < 7; k++) { const x = (r() - .5) * R * 1.2, y = (r() - .5) * R * 1.2; top += `<path d="${poly(blob(r, x, y, 1.1, 4, .5))}" fill="#fff" opacity=".9"/>`; }
            // الصقيع: نقاط بلورية بيضاء على العجينة المثلجة وغشاء بارد
            if (st === 'frozen') { defs += `<filter id="f" x="0" y="0" width="100%" height="100%"><feTurbulence type="fractalNoise" baseFrequency="1.3" numOctaves="1" seed="${sd}"/><feColorMatrix values="0 0 0 0 1 0 0 0 0 1 0 0 0 0 1 0 0 0 11 -6.6"/><feComposite in2="SourceAlpha" operator="in"/></filter>`; top += `<path d="${body}" fill="#e8f2ff" opacity=".22"/><path d="${body}" fill="#fff" filter="url(#f)"/>`; }
            if (!baked) top += `<ellipse cx="${-R * .3}" cy="${-R * .35}" rx="${R * .42}" ry="${R * .26}" fill="#fff" opacity="${st === 'frozen' ? .2 : .14}" filter="url(#s)"/>`;
            // الظل: ظل ناعم ممتد، وظل ملامس حاد تحت الحافة
            const shadow = half || crumb || st === 'bite' ? '' : `<ellipse cx="4" cy="7" rx="${r1(R * .98)}" ry="${r1(R * .9)}" fill="#2a1505" opacity=".36" filter="url(#s)"/><path d="${body}" transform="translate(1 2.2)" fill="#1a0b03" opacity=".5" filter="url(#b)"/>`;
            let art = `<g filter="url(#t)">${tex}</g>${top}`;
            // الكسر: خط متعرج واحد للنصفين، وعلى حافته لب الكوكيز والحشوة
            if (half) {
                const h = rng(seed * 131 + 3), line = Array.from({length: 10}, (_, i) => [r1((h() - .5) * 9), r1(-R - 6 + i * (2 * R + 12) / 9)]);
                const side = st === 'half-a' ? -70 : 70, cut = `M${side} -70L${line.map(q => q.join(' ')).join('L')}L${side} 70Z`, lip = 'M' + line.map(q => q.join(' ')).join('L');
                defs += `<clipPath id="h"><path d="${cut}"/></clipPath>`;
                art = `<g clip-path="url(#h)"><g clip-path="url(#c)">${art}<path d="${lip}" stroke="${mix(P.in, P.mid, .25)}" stroke-width="7" fill="none" filter="url(#b)"/><path d="${lip}" stroke="${P.in}" stroke-width="4.5" fill="none"/><path d="${lip}" stroke="${mix(P.in, P.edge, .55)}" stroke-width="1.6" fill="none" stroke-dasharray=".6 2.2 1.2 1.6" stroke-linecap="round" opacity=".8"/><path d="${lip}" stroke="${P.fill[0]}" stroke-width="2.4" fill="none" opacity=".9" stroke-dasharray="10 6 4 9" stroke-linecap="round"/></g></g>`;
            }
            return memo[key] = uri(svg(`<defs>${defs}</defs>${shadow}${art}`));
        }
        // قناع القضمات: آثار أسنان على الحافة، والداخلي أصغر قليلًا فيظهر اللب على حافة كل قضمة
        function bites(n, inner) {
            const key = 'bite' + n + inner; if (memo[key]) return memo[key];
            let holes = '';
            [-25, 62, 140].slice(0, n).forEach(deg => {
                const a = deg * Math.PI / 180, br = inner ? 15.5 : 18, cx = Math.cos(a) * 53, cy = Math.sin(a) * 53;
                holes += `<circle cx="${r1(cx)}" cy="${r1(cy)}" r="${br}"/>`;
                for (let t = -54; t <= 54; t += 18) { const b = a + Math.PI + t * Math.PI / 180; holes += `<circle cx="${r1(cx + Math.cos(b) * (br - .6))}" cy="${r1(cy + Math.sin(b) * (br - .6))}" r="${inner ? 2.2 : 2.8}"/>`; }
            });
            return memo[key] = uri(svg(`<defs><mask id="m"><rect x="-60" y="-60" width="120" height="120" fill="#fff"/><g fill="#000">${holes}</g></mask></defs><rect x="-60" y="-60" width="120" height="120" mask="url(#m)"/>`));
        }
        // خامات الخلفية: رخام بعروق، وكرتون كرافت بأليافه، وورق زبدة مجعّد، وصقيع
        function textures() {
            const marble = (base, vein, a) => uri(svg(`<defs><filter id="n" x="0" y="0" width="100%" height="100%"><feTurbulence type="fractalNoise" baseFrequency=".006 .016" numOctaves="5" seed="8"/><feColorMatrix values="0 0 0 0 ${vein[0]} 0 0 0 0 ${vein[1]} 0 0 0 0 ${vein[2]} 1 0 0 0 0"/><feComponentTransfer><feFuncA type="table" tableValues="0 0 0 ${a} 0 0 0 ${a * .6} 0 0 0 ${a * .8} 0 0"/></feComponentTransfer><feGaussianBlur stdDeviation=".7"/></filter><filter id="g" x="0" y="0" width="100%" height="100%"><feTurbulence type="fractalNoise" baseFrequency=".8" numOctaves="2" seed="3"/><feColorMatrix values="0 0 0 0 .5 0 0 0 0 .45 0 0 0 0 .4 0 0 0 .12 0"/></filter></defs><rect width="800" height="500" fill="${base}"/><rect width="800" height="500" filter="url(#n)"/><rect width="800" height="500" filter="url(#g)"/>`, '0 0 800 500', 'width="800" height="500" preserveAspectRatio="xMidYMid slice"'));
            const kraft = uri(svg('<defs><filter id="k" x="0" y="0" width="100%" height="100%"><feTurbulence type="fractalNoise" baseFrequency=".9 .05" numOctaves="2" seed="4"/><feColorMatrix values="0 0 0 0 .3 0 0 0 0 .17 0 0 0 0 .06 0 0 0 -1.4 .9"/></filter><filter id="p" x="0" y="0" width="100%" height="100%"><feTurbulence type="fractalNoise" baseFrequency="1.8" numOctaves="1" seed="9"/><feColorMatrix values="0 0 0 0 .25 0 0 0 0 .13 0 0 0 0 .04 0 0 0 7 -4.6"/></filter></defs><rect width="200" height="200" fill="#c39a69"/><rect width="200" height="200" filter="url(#k)" opacity=".55"/><rect width="200" height="200" filter="url(#p)"/>', '0 0 200 200', 'width="200" height="200"'));
            const parch = uri(svg('<defs><filter id="w" x="0" y="0" width="100%" height="100%"><feTurbulence type="fractalNoise" baseFrequency=".012 .02" numOctaves="4" seed="11"/><feDiffuseLighting surfaceScale="2.4" lighting-color="#fff"><feDistantLight azimuth="235" elevation="55"/></feDiffuseLighting></filter></defs><rect width="400" height="300" fill="#f7f1e6"/><rect width="400" height="300" filter="url(#w)" opacity=".3" style="mix-blend-mode:multiply"/>', '0 0 400 300', 'width="400" height="300" preserveAspectRatio="xMidYMid slice"'));
            const frost = uri(svg('<defs><filter id="f" x="0" y="0" width="100%" height="100%"><feTurbulence type="fractalNoise" baseFrequency=".9" numOctaves="2" seed="6"/><feColorMatrix values="0 0 0 0 1 0 0 0 0 1 0 0 0 0 1 0 0 0 9 -6.3"/></filter><filter id="h" x="0" y="0" width="100%" height="100%"><feTurbulence type="fractalNoise" baseFrequency=".04" numOctaves="3" seed="2"/><feColorMatrix values="0 0 0 0 .92 0 0 0 0 .96 0 0 0 0 1 0 0 0 1.2 -.52"/></filter></defs><rect width="160" height="160" filter="url(#h)"/><rect width="160" height="160" filter="url(#f)"/>', '0 0 160 160', 'width="160" height="160"'));
            const s = document.documentElement.style, u = v => `url("${v}")`;
            s.setProperty('--ps-marble', u(marble('#f1e9df', [.55, .47, .4], .32))); s.setProperty('--ps-stone', u(marble('#2b2521', [.7, .64, .58], .11)));
            s.setProperty('--ps-kraft', u(kraft)); s.setProperty('--ps-parch', u(parch)); s.setProperty('--ps-frost', u(frost));
        }
        let ready = false;
        return { PAL, cookie, bites, init() { if (!ready) { ready = true; textures(); } } };
    })();
    window.prepStory = (() => {
        const tpl = document.getElementById('psTpl'), dlg = document.getElementById('mStory'), S = @js($ps), brand = @js($brand ?? ''), A = window.psArt;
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
            let item = null, kind = 'ready', at = 0, timer = null, clock = null, hold = false, left = 0, started = 0, alive = false, down = 0, flavor = 'classic';
            const fill = s => s.replace(':n', minutes(item.prep.minutes)).replace(':temp', item.prep.temp ?? '').replace(':pcs', pcs(item.prep.pieces || 6));
            function count(el, from, ms) {
                clearInterval(clock); const t0 = performance.now();
                const fmt = v => Math.floor(v / 60) + ':' + String(Math.floor(v % 60)).padStart(2, '0');
                el.textContent = fmt(from); if (reduce) { el.textContent = fmt(0); return; }
                clock = setInterval(() => { if (hold) return; const p = Math.min(1, (performance.now() - t0) / ms); el.textContent = fmt(Math.ceil(from * (1 - p))); if (p >= 1) clearInterval(clock); }, 60);
            }
            function bites(box) {
                const [inner, topImg] = box.querySelectorAll('.ps-ck'), crumbs = box.querySelector('[data-ps-crumbs]'), u = v => `url("${v}")`;
                inner.style.setProperty('--m', 'none'); topImg.style.setProperty('--m', 'none');
                [1, 2, 3].forEach(n => setTimeout(() => {
                    if (!alive || !box.isConnected) return;
                    inner.style.setProperty('--m', u(A.bites(n, true))); topImg.style.setProperty('--m', u(A.bites(n, false)));
                    crumbs.innerHTML = Array.from({length: 9}, (_, k) => `<i style="left:${[90, 64, 20][n - 1] + Math.sin(k * 2.3) * 7}%;top:${[30, 90, 80][n - 1] + Math.cos(k * 1.7) * 6}%;--x:${Math.round(Math.sin(k * 4.1) * 40)}px;animation-delay:${k * 35}ms"></i>`).join('');
                }, reduce ? 0 : 700 + (n - 1) * 1100));
            }
            // قطع العلبة بنكهاتها: النافذة والصينية حتى 6 و12، والفرن والطبق حتى 6، والقافزة من العلبة 3. والفرن فيه العجينة والمخبوزة معًا ليتحول بينهما
            function doughs() {
                const f = item.prep.flavors?.length ? item.prep.flavors : Array(6).fill('classic'), n = f.length;
                const one = (fl, i, st) => `<img src="${A.cookie(fl, st, i + 1)}" alt="" decoding="async">`;
                const draw = (k, w) => Array.from({length: k}, (_, i) => { const fl = f[i % n]; return w === 'rack' ? `<i class="ps-dough ps-bk f-${fl}"><img class="r" src="${A.cookie(fl, 'frozen', i + 1)}" alt=""><img class="b" src="${A.cookie(fl, 'baked', i + 1)}" alt=""></i>` : `<i class="ps-dough f-${fl}">${one(fl, i, w === 'plate' ? 'baked' : 'frozen')}</i>`; }).join('');
                const max = {win: 6, out: 3, tray: 12, rack: 6, plate: 6};
                qa('[data-ps-dough]').forEach(el => { el.innerHTML = draw(Math.min(n, max[el.dataset.psDough]), el.dataset.psDough); });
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
                A.init();
                item = p; kind = p.prep.kind === 'frozen' ? 'frozen' : 'ready'; alive = true; flavor = p.prep.flavors?.[0] || 'classic';
                const pal = A.PAL[flavor] || A.PAL.classic;
                qa('[data-ps-ck]').forEach(el => { el.src = A.cookie(flavor, el.dataset.psCk, 3); });
                wrap.style.setProperty('--f1', pal.fill[0]); wrap.style.setProperty('--f2', pal.fill[1]); wrap.style.setProperty('--cr1', pal.hi); wrap.style.setProperty('--cr2', pal.edge);
                qa('[data-ps-brand]').forEach(el => { el.textContent = brand; });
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
