{{-- اصنع طلبك (TAS-4258، فكرة ريل «اسحب المفضلة إلى العلبة»): رف منتجات، ووعاء بالشكل الذي اختاره التاجر (علبة بخانات، أو طبق دائري، أو كيس يمتلئ)،
     وعرض للمجموع (آلة كاشير، أو فاتورة تُطبع، أو شريط بسيط)، وزر يضيف الوعاء كله إلى السلة بملاحظة باسم القسم.
     يضع العميل المنتج بالضغط أو بالسحب (بالفأرة مباشرة، وباللمس بعد ضغطة مطوّلة كي لا يتعطل التمرير)، ويزيله بالضغط على خانته.
     المدخلات: $b القسم بعد التجهيز (tiles من الكتالوج، كلها تُضاف مباشرة)، و$title و$T و$h و$muted و$money و$cur --}}
@php
    $tiles = $b['tiles'];
    $n = $b['slots'];
    $cols = [3 => 3, 4 => 2, 6 => 3, 8 => 4, 9 => 3, 12 => 4][$n] ?? 3;
    $shapeName = __(\App\Services\StorePageBlocks::BUILDER_SHAPES[$b['shape']]);
    $note = __('ضمن «:name»', ['name' => $title ?: $shapeName]);
    // علبة الهدية وعلبة الكوكيز علبة في النصوص، ولكل وعاء آخر كلماته
    $kind = in_array($b['shape'], ['gift', 'cookie'], true) ? 'box' : $b['shape'];
    $btn = $t($b, 'button') ?: ['box' => __('أضف العلبة إلى السلة'), 'plate' => __('أضف الطبق إلى السلة'), 'jar' => __('أضف البرطمان إلى السلة'), 'bag' => __('أضف الكيس إلى السلة')][$kind];
    $words = [
        'add' => __('ضع :name في الطلب'), 'remove' => __('أزل :name'), 'empty' => __('خانة فارغة'),
        'full' => ['box' => __('امتلأت العلبة'), 'plate' => __('امتلأ الطبق'), 'jar' => __('امتلأ البرطمان'), 'bag' => __('امتلأ الكيس')][$kind],
        'left' => __('بقي :n'), 'done' => ['box' => __('أُضيفت العلبة إلى السلة'), 'plate' => __('أُضيف الطبق إلى السلة'), 'jar' => __('أُضيف البرطمان إلى السلة'), 'bag' => __('أُضيف الكيس إلى السلة')][$kind],
        'stock' => __('المتوفر :n فقط'), 'ready' => ['box' => __('العلبة جاهزة'), 'plate' => __('الطبق جاهز'), 'jar' => __('البرطمان جاهز'), 'bag' => __('الكيس جاهز')][$kind],
    ];
    $hint = ['box' => __('اسحب ما تحب إلى العلبة، أو اضغط عليه.'), 'plate' => __('اسحب ما تحب إلى الطبق، أو اضغط عليه.'), 'jar' => __('اسحب ما تحب إلى البرطمان، أو اضغط عليه.'), 'bag' => __('اسحب ما تحب إلى الكيس، أو اضغط عليه.')][$kind];
    // الفاترينة (TAS-4282): المنتجات على أطباق في واجهة عرض تنزلق ببطء فوق الوعاء
    // وسير المخبز (TAS-4283): المنتجات على سير يدور بلا توقف، وفوق كل منتج بطاقة ورقية معلقة باسمه وسعره
    $belt = ($b['stage'] ?? 'side') === 'belt';
    $counter = $belt || ($b['stage'] ?? 'side') === 'counter';
    $initial = fn (string $s) => mb_substr(trim($s), 0, 1);
@endphp
@once
<style>
    /* الرف: صف يتمرر أفقيًا في الجوال، وشبكة على الشاشات الواسعة */
    .bk-item { -webkit-touch-callout: none; user-select: none; -webkit-user-select: none; touch-action: manipulation; transition: transform .2s ease, border-color .2s ease, box-shadow .2s ease }
    .bk-item:hover:not(:disabled) { transform: translateY(-3px); box-shadow: 0 12px 24px -12px rgba(15, 23, 42, .35) }
    .bk-item:active:not(:disabled) { transform: scale(.97) }
    .bk-item img { pointer-events: none; -webkit-user-drag: none }
    .bk-item.is-lift { opacity: .45; transform: scale(.95) }
    .bk-ghost { position: fixed; z-index: 2147483001; width: 4.5rem; height: 4.5rem; margin: -2.25rem 0 0 -2.25rem; border-radius: 9999px; overflow: hidden; pointer-events: none; box-shadow: 0 18px 40px -10px rgba(0, 0, 0, .45); transform: rotate(-6deg) scale(1.08); background: #fff }
    .bk-ghost img, .bk-fly img { width: 100%; height: 100%; object-fit: cover }
    .bk-fly { position: fixed; z-index: 2147483001; border-radius: 9999px; overflow: hidden; pointer-events: none; background: #fff; box-shadow: 0 14px 30px -10px rgba(0, 0, 0, .45) }
    .bk-init { display: grid; place-items: center; width: 100%; height: 100%; font-weight: 800; font-size: 1.4em; background: var(--color-brand-600); color: var(--color-on-brand, #fff) }
    /* الوعاء: الخانة الفارغة إطار متقطع، والممتلئة صورة المنتج تقفز إليها */
    .bk-slot { position: relative; display: grid; place-items: center; border-radius: 1rem; transition: background .2s ease, box-shadow .2s ease }
    .bk-slot:empty::after { content: ''; width: 34%; aspect-ratio: 1; border-radius: 9999px; border: 2px dashed currentColor; opacity: .22 }
    .bk-slot > .bk-in { width: 82%; aspect-ratio: 1; border-radius: 9999px; overflow: hidden; background: #fff; box-shadow: 0 8px 18px -8px rgba(0, 0, 0, .5); animation: bk-pop .45s cubic-bezier(.3, 1.6, .5, 1) }
    .bk-slot > .bk-in img { width: 100%; height: 100%; object-fit: cover; pointer-events: none }
    .bk-slot.is-out > .bk-in { animation: bk-out .25s ease forwards }
    @keyframes bk-pop { 0% { transform: scale(.3) translateY(-40%); opacity: 0 } 100% { transform: none; opacity: 1 } }
    @keyframes bk-out { to { transform: scale(.2); opacity: 0 } }
    [data-builder].is-over [data-bk-box] { outline: 3px dashed var(--color-brand-600); outline-offset: 6px }
    [data-bk-box] { transition: outline-color .2s ease, transform .5s cubic-bezier(.2, .8, .2, 1), opacity .4s ease }
    [data-builder].is-ship [data-bk-box] { transform: translateY(-1.5rem) scale(.92); opacity: 0 }
    /* العلبة: جدران بلون المتجر وبطانة ورقية، ومنظور خفيف على سطح المكتب */
    .bk-box { border-radius: 1.25rem; padding: .7rem; background: var(--color-brand-600); box-shadow: inset 0 -10px 0 rgba(0, 0, 0, .18), 0 24px 40px -24px rgba(0, 0, 0, .55) }
    .bk-box .bk-slot { aspect-ratio: 1; background: #f5efe6; color: #6b5a45; box-shadow: inset 0 3px 10px rgba(0, 0, 0, .16) }
    .dark .bk-box .bk-slot { background: #2b2620; color: #d9c8b0 }
    @media (min-width: 1024px) { .bk-box { transform: perspective(1100px) rotateX(14deg) } [data-builder].is-ship .bk-box { transform: perspective(1100px) rotateX(14deg) translateY(-1.5rem) scale(.92) } }
    .bk-box.is-full { animation: bk-wiggle .6s ease }
    @keyframes bk-wiggle { 30% { transform: perspective(1100px) rotateX(14deg) rotate(-1.2deg) } 60% { transform: perspective(1100px) rotateX(14deg) rotate(1deg) } }
    /* الطبق: حافة دائرية والخانات على محيطه */
    .bk-plate { position: relative; width: min(100%, 22rem); aspect-ratio: 1; margin-inline: auto; border-radius: 9999px; background: radial-gradient(circle at 50% 45%, #fff 0 52%, #f1f5f9 53% 62%, #e2e8f0 63% 100%); box-shadow: 0 24px 40px -20px rgba(0, 0, 0, .45), inset 0 0 0 6px rgba(255, 255, 255, .6) }
    .dark .bk-plate { background: radial-gradient(circle at 50% 45%, #1e293b 0 52%, #0f172a 53% 62%, #111827 63% 100%); box-shadow: 0 24px 40px -20px rgba(0, 0, 0, .8), inset 0 0 0 6px rgba(255, 255, 255, .06) }
    .bk-plate .bk-slot { position: absolute; width: var(--s); aspect-ratio: 1; left: var(--x); top: var(--y); margin: calc(var(--s) / -2) 0 0 calc(var(--s) / -2); border-radius: 9999px; color: #64748b }
    .bk-plate .bk-slot > .bk-in { width: 100% }
    .bk-plate-mid { position: absolute; inset: 37%; display: grid; place-items: center; text-align: center; border-radius: 9999px; font-size: .75rem; font-weight: 700; color: #64748b }
    .bk-plate.is-full { animation: bk-spin .9s cubic-bezier(.2, .8, .2, 1) }
    @keyframes bk-spin { from { transform: rotate(-24deg) } to { transform: none } }
    /* الكيس: كيس ورقي بلون المتجر بمقبض، والمنتجات تسقط فيه من الأعلى وتتكدس */
    .bk-bag { position: relative; width: min(100%, 19rem); margin: 2.25rem auto 0 }
    .bk-bag::before { content: ''; position: absolute; left: 30%; right: 30%; top: -2rem; height: 3rem; border: 6px solid var(--color-brand-700, #27272a); border-bottom: 0; border-radius: 9999px 9999px 0 0 }
    .bk-bag-body { position: relative; display: grid; align-content: end; gap: .4rem; min-height: 15rem; padding: 1rem 1.1rem 1.3rem; background: var(--color-brand-600); color: var(--color-on-brand, #fff); clip-path: polygon(4% 0, 96% 0, 100% 100%, 0 100%); border-radius: .4rem; box-shadow: inset 0 14px 0 rgba(0, 0, 0, .18) }
    .bk-bag .bk-slot { aspect-ratio: 1; border-radius: 9999px } .bk-bag .bk-slot:empty::after { content: none }
    .bk-bag .bk-slot > .bk-in { width: 100%; animation: bk-drop .6s cubic-bezier(.3, 1.4, .5, 1) }
    @keyframes bk-drop { 0% { transform: translateY(-260%) rotate(-25deg); opacity: 0 } 60% { opacity: 1 } 100% { transform: none } }
    .bk-bag-tag { position: absolute; inset-inline: 0; top: 1.4rem; text-align: center; font-weight: 800; letter-spacing: .04em; opacity: .9 }
    .bk-bag.is-full .bk-bag-body { animation: bk-bounce .5s ease }
    @keyframes bk-bounce { 40% { transform: translateY(-6px) } 70% { transform: translateY(2px) } }
    /* آلة الكاشير: الشاشة تومض وتخرج الفاتورة من أعلاها، والدرج ينفتح مع كل منتج */
    .bk-reg { display: flex; flex-direction: column; width: min(100%, 19rem); margin: 1.2rem auto 0 }
    .bk-reg-paper { align-self: center; width: 56%; height: calc(.9rem + var(--lines, 0) * .95rem); max-height: 4.7rem; margin-bottom: -.6rem; overflow: hidden; padding: .3rem .5rem .6rem; background: #fff; color: #334155; border-radius: .3rem .3rem 0 0; font: 600 .62rem/1rem ui-monospace, SFMono-Regular, Menlo, monospace; box-shadow: 0 -2px 8px rgba(0, 0, 0, .12); transition: height .4s cubic-bezier(.2, .8, .2, 1); display: flex; flex-direction: column; justify-content: flex-end }
    .bk-reg-paper span { display: block; white-space: nowrap; overflow: hidden; text-overflow: ellipsis }
    .bk-reg-body { position: relative; z-index: 1; border-radius: 1.4rem 1.4rem .8rem .8rem; padding: .8rem; background: var(--color-brand-600); color: var(--color-on-brand, #fff); box-shadow: inset 0 -8px 0 rgba(0, 0, 0, .2), 0 18px 30px -18px rgba(0, 0, 0, .6) }
    .bk-reg-screen { display: flex; align-items: baseline; justify-content: space-between; gap: .5rem; border-radius: .7rem; padding: .55rem .8rem; background: #0b0f0c; color: #e5f9e7; font-family: ui-monospace, SFMono-Regular, Menlo, monospace; box-shadow: inset 0 2px 8px rgba(0, 0, 0, .8); transition: background .15s ease }
    .bk-reg.is-ring .bk-reg-screen { background: #1d3b23 }
    .bk-reg-keys { display: grid; grid-template-columns: repeat(6, 1fr); gap: .35rem; margin-top: .65rem }
    .bk-reg-keys i { height: .75rem; border-radius: .3rem; background: color-mix(in srgb, var(--color-on-brand, #fff) 85%, transparent); box-shadow: 0 2px 0 rgba(0, 0, 0, .25) }
    .bk-reg.is-ring .bk-reg-keys i:nth-child(3n+1) { transform: translateY(2px); box-shadow: none }
    .bk-reg-drawer { position: relative; height: 1.4rem; margin: 0 .6rem; border-radius: 0 0 .7rem .7rem; background: var(--color-brand-700, #27272a); box-shadow: 0 10px 18px -10px rgba(0, 0, 0, .6) }
    .bk-reg-drawer::after { content: ''; position: absolute; left: 42%; right: 42%; top: .5rem; height: .3rem; border-radius: 9999px; background: rgba(255, 255, 255, .5) }
    .bk-reg.is-ring .bk-reg-drawer { animation: bk-drawer .7s cubic-bezier(.2, .8, .2, 1) }
    @keyframes bk-drawer { 35% { transform: translateY(.7rem) } }
    /* الفاتورة: ورقة بحافة مسننة، وكل سطر جديد يُطبع من الأعلى */
    .bk-rcpt { position: relative; width: min(100%, 19rem); margin: 1rem auto 0; padding: 1rem 1.1rem 1.6rem; background: #fffdf8; color: #1e293b; font: 500 .8rem/1.4rem ui-monospace, SFMono-Regular, Menlo, monospace;
        -webkit-mask: conic-gradient(from -45deg at bottom, #0000, #000 1deg 89deg, #0000 90deg) 50% / 14px 100%; mask: conic-gradient(from -45deg at bottom, #0000, #000 1deg 89deg, #0000 90deg) 50% / 14px 100%; filter: drop-shadow(0 10px 14px rgba(0, 0, 0, .18)) }
    .bk-rcpt-line { display: flex; gap: .5rem; animation: bk-print .4s ease } .bk-rcpt-line b { margin-inline-start: auto; font-weight: 700; white-space: nowrap }
    .bk-rcpt-line span { min-width: 0; overflow: hidden; text-overflow: ellipsis; white-space: nowrap }
    @keyframes bk-print { from { transform: translateY(-.6rem); opacity: 0 } }
    .bk-rcpt hr { border: 0; border-top: 1.5px dashed #94a3b8; margin: .5rem 0 }
    /* الفاترينة (TAS-4282): واجهة زجاجية بلون المتجر، والمنتجات على أطباق وتحت كل طبق بطاقة الاسم والسعر، وحافة الرف في الأسفل */
    .bk-case { position: relative; border-radius: 1.75rem; padding-top: 1rem; overflow: hidden; background: linear-gradient(180deg, color-mix(in srgb, var(--color-brand-600) 7%, #fff), color-mix(in srgb, var(--color-brand-600) 20%, #fff)); box-shadow: inset 0 1px 0 #fff, 0 30px 50px -36px rgba(0, 0, 0, .55) }
    .dark .bk-case { background: linear-gradient(180deg, color-mix(in srgb, var(--color-brand-600) 10%, #0b1220), color-mix(in srgb, var(--color-brand-600) 24%, #0b1220)); box-shadow: inset 0 1px 0 rgba(255, 255, 255, .08), 0 30px 50px -36px rgba(0, 0, 0, .9) }
    .bk-case::before { content: ''; position: absolute; inset: 0; z-index: 2; pointer-events: none; background: linear-gradient(112deg, transparent 0 38%, rgba(255, 255, 255, .32) 44%, transparent 50%, transparent 72%, rgba(255, 255, 255, .18) 76%, transparent 80%) }
    .bk-case-track { display: flex; justify-content: safe center; gap: 1rem; overflow-x: auto; padding: .75rem 1.25rem 1.1rem; scrollbar-width: none }
    .bk-case-track::-webkit-scrollbar { display: none }
    .bk-case-ledge { position: relative; height: .9rem; background: var(--color-brand-600); box-shadow: inset 0 3px 0 rgba(255, 255, 255, .28), inset 0 -4px 0 rgba(0, 0, 0, .2) }
    .bk-case-nav { position: absolute; top: calc(50% - 1.6rem); z-index: 3; display: grid; place-items: center; width: 2.4rem; height: 2.4rem; border-radius: 9999px; background: rgba(255, 255, 255, .9); color: #0f172a; box-shadow: 0 6px 16px -6px rgba(0, 0, 0, .35); transition: opacity .2s ease, transform .2s ease }
    .bk-case-nav:hover { transform: scale(1.08) } .bk-case-nav[disabled] { opacity: 0; pointer-events: none }
    .dark .bk-case-nav { background: rgba(15, 23, 42, .9); color: #f1f5f9 }
    .bk-dish { flex: none; display: flex; width: 8.25rem; flex-direction: column; align-items: center; gap: .65rem; background: none; border: 0; padding: 0 }
    .bk-item.bk-dish:hover:not(:disabled) { transform: none; box-shadow: none }
    .bk-dish-plate { display: block; flex: none; width: 100%; height: 8.25rem; padding: 8%; border-radius: 9999px; background: radial-gradient(circle, #fff 0 61%, #f4f1ec 62% 71%, #e7e1d8 72%); box-shadow: 0 18px 22px -14px rgba(0, 0, 0, .5); transition: transform .35s cubic-bezier(.3, 1.5, .5, 1) }
    @media (min-width: 640px) { .bk-dish { width: 10rem } .bk-dish-plate { height: 10rem } }
    .dark .bk-dish-plate { background: radial-gradient(circle, #1f2937 0 61%, #111827 62% 71%, #0b1220 72%) }
    .bk-dish-plate > span { display: block; width: 100%; height: 100%; overflow: hidden; border-radius: 9999px }
    .bk-dish:hover:not(:disabled) .bk-dish-plate { transform: translateY(-6px) rotate(-6deg) }
    .bk-dish.is-lift .bk-dish-plate { transform: scale(.9) }
    .bk-dish-tag { display: inline-flex; max-width: 100%; align-items: baseline; gap: .4rem; padding: .3rem .8rem; border-radius: 9999px; background: #fff; color: #0f172a; font-size: .75rem; line-height: 1.1rem; box-shadow: 0 4px 12px -6px rgba(0, 0, 0, .3) }
    .dark .bk-dish-tag { background: #0f172a; color: #f1f5f9 }
    .bk-dish-tag > span { min-width: 0; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; font-weight: 600 }
    .bk-dish-tag > b { flex: none; font-weight: 800; font-variant-numeric: tabular-nums }
    /* علبة الهدية: قاع بمنظور وبطانة وكؤوس ورقية، والغطاء واقف خلفها بشريطه وفيونكته، وينغلق عليها حين تُضاف إلى السلة */
    .bk-gift { --bk-ribbon: color-mix(in srgb, var(--color-on-brand, #fff) 82%, transparent); position: relative; width: min(100%, 26rem); margin: 3.8rem auto 1.2rem; perspective: 900px }
    .bk-gift-lid { position: absolute; left: 6%; right: 6%; bottom: calc(100% - 1.2rem); height: 4.2rem; border-radius: 1.1rem 1.1rem .4rem .4rem; transform-origin: 50% 100%; transform: rotateX(-18deg);
        background: linear-gradient(90deg, transparent 45.5%, var(--bk-ribbon) 45.5% 54.5%, transparent 54.5%), color-mix(in srgb, var(--color-brand-600) 82%, #fff); box-shadow: inset 0 -6px 0 rgba(0, 0, 0, .12); transition: opacity .25s ease }
    .bk-gift-bow { position: absolute; left: 50%; top: .55rem; width: 3.6rem; margin-left: -1.8rem; color: var(--color-on-brand, #fff); filter: drop-shadow(0 3px 3px rgba(0, 0, 0, .18)) }
    .bk-gift-base { position: relative; z-index: 1; padding: .7rem; border-radius: 1.1rem; background: var(--color-brand-600); transform: rotateX(20deg); transform-origin: 50% 100%; box-shadow: 0 .95rem 0 var(--color-brand-700, #27272a), 0 2.6rem 2rem -1.2rem rgba(0, 0, 0, .45) }
    .bk-gift-grid { display: grid; gap: .55rem; padding: .55rem; border-radius: .7rem; background: color-mix(in srgb, var(--color-brand-600) 22%, #fff); box-shadow: inset 0 5px 12px rgba(0, 0, 0, .2) }
    .dark .bk-gift-grid { background: color-mix(in srgb, var(--color-brand-600) 30%, #111827) }
    .bk-gift .bk-slot { aspect-ratio: 1; border-radius: 9999px; color: #a8a29e; background: repeating-conic-gradient(#fff 0 7.5deg, #efe9df 7.5deg 15deg); box-shadow: inset 0 0 0 4px rgba(255, 255, 255, .75), inset 0 7px 10px rgba(0, 0, 0, .2) }
    .dark .bk-gift .bk-slot { background: repeating-conic-gradient(#334155 0 7.5deg, #273244 7.5deg 15deg); box-shadow: inset 0 0 0 4px rgba(255, 255, 255, .08), inset 0 7px 10px rgba(0, 0, 0, .4) }
    .bk-gift .bk-slot > .bk-in { width: 78%; animation: bk-drop .55s cubic-bezier(.3, 1.4, .5, 1) }
    .bk-gift-cover { position: absolute; inset: 0; z-index: 2; border-radius: 1.1rem; opacity: 0; pointer-events: none; transform: translateY(-115%) rotateX(60deg); transform-origin: 50% 0;
        background: linear-gradient(90deg, transparent 45.5%, var(--bk-ribbon) 45.5% 54.5%, transparent 54.5%), linear-gradient(0deg, transparent 43%, var(--bk-ribbon) 43% 57%, transparent 57%), color-mix(in srgb, var(--color-brand-600) 82%, #fff) }
    .bk-gift-cover .bk-gift-bow { top: 50%; margin-top: -1.3rem }
    .bk-gift.is-full .bk-gift-base { animation: bk-gift-wig .6s ease }
    .bk-gift.is-full .bk-gift-bow { animation: bk-bow .6s cubic-bezier(.3, 1.6, .5, 1) }
    @keyframes bk-gift-wig { 30% { transform: rotateX(20deg) rotate(-1.4deg) } 60% { transform: rotateX(20deg) rotate(1.1deg) } }
    @keyframes bk-bow { 40% { transform: scale(1.25) rotate(-8deg) } }
    [data-builder].is-ship .bk-gift { animation: bk-gift-ship 1s cubic-bezier(.5, 0, .3, 1) forwards }
    [data-builder].is-ship .bk-gift-lid { opacity: 0 }
    [data-builder].is-ship .bk-gift-cover { animation: bk-cover .45s cubic-bezier(.3, 1.2, .5, 1) forwards }
    @keyframes bk-gift-ship { 0%, 50% { transform: none; opacity: 1 } 62% { transform: translateY(.4rem) scale(1.02) } 100% { transform: translateY(-2.5rem) scale(.8) rotate(-4deg); opacity: 0 } }
    @keyframes bk-cover { to { opacity: 1; transform: none } }
    /* البرطمان: زجاج شفاف بلمعة وغطاء بلون المتجر، والمنتجات تسقط فيه وتتكدس من القاع */
    .bk-jar { position: relative; width: min(100%, 17rem); margin: 1.2rem auto 0 }
    .bk-jar-lid { position: relative; z-index: 1; display: block; width: 64%; height: 1.7rem; margin: 0 auto -.35rem; border-radius: .55rem .55rem .25rem .25rem; background: repeating-linear-gradient(90deg, transparent 0 .45rem, rgba(0, 0, 0, .1) .45rem .55rem), var(--color-brand-600); box-shadow: inset 0 -5px 0 rgba(0, 0, 0, .22) }
    .bk-jar-body { position: relative; display: flex; flex-wrap: wrap-reverse; justify-content: center; align-content: flex-start; gap: .35rem; min-height: 16rem; padding: 2.4rem 1rem 1rem; border: 3px solid rgba(148, 163, 184, .55); border-radius: 1.6rem 1.6rem 2.6rem 2.6rem;
        background: linear-gradient(90deg, rgba(255, 255, 255, .7), rgba(255, 255, 255, .15) 28%, rgba(255, 255, 255, .05) 70%, rgba(255, 255, 255, .5)), rgba(226, 232, 240, .35); box-shadow: inset 0 -12px 22px rgba(148, 163, 184, .3), 0 26px 30px -24px rgba(0, 0, 0, .5) }
    .dark .bk-jar-body { border-color: rgba(148, 163, 184, .35); background: linear-gradient(90deg, rgba(255, 255, 255, .14), rgba(255, 255, 255, .03) 28%, transparent 70%, rgba(255, 255, 255, .1)), rgba(30, 41, 59, .4) }
    .bk-jar-body::after { content: ''; position: absolute; left: 10%; top: 14%; bottom: 20%; width: 7%; border-radius: 9999px; background: rgba(255, 255, 255, .3); pointer-events: none }
    .bk-jar-tag { position: absolute; inset-inline: 0; top: .7rem; text-align: center; font-size: .8rem; font-weight: 800; color: #64748b }
    .bk-jar .bk-slot { flex: 0 0 calc((100% - (var(--c) - 1) * .35rem) / var(--c)); aspect-ratio: 1; border-radius: 9999px } .bk-jar .bk-slot:empty::after { content: none }
    .bk-jar .bk-slot > .bk-in { width: 100%; animation: bk-drop .6s cubic-bezier(.3, 1.4, .5, 1) }
    .bk-jar.is-full .bk-jar-lid { animation: bk-twist .6s ease }
    @keyframes bk-twist { 30% { transform: rotate(-4deg) translateY(-2px) } 65% { transform: rotate(3deg) } }
    /* سير المخبز (TAS-4283): قضيب علوي تتدلى منه بطاقات ورقية بالاسم والسعر، والمنتجات على سير يدور بلا توقف، وبكرات في الأسفل */
    .bk-belt { position: relative; border-radius: 1.75rem; overflow: hidden; padding-top: 1.1rem; background: radial-gradient(120% 90% at 50% 0, color-mix(in srgb, var(--color-brand-600) 10%, #fff), color-mix(in srgb, var(--color-brand-600) 22%, #fff)); box-shadow: inset 0 1px 0 #fff, 0 30px 50px -36px rgba(0, 0, 0, .55) }
    .dark .bk-belt { background: radial-gradient(120% 90% at 50% 0, color-mix(in srgb, var(--color-brand-600) 16%, #0b1220), color-mix(in srgb, var(--color-brand-600) 28%, #0b1220)); box-shadow: inset 0 1px 0 rgba(255, 255, 255, .08), 0 30px 50px -36px rgba(0, 0, 0, .9) }
    .bk-belt-rail { position: absolute; inset-inline: 0; top: 1.1rem; height: .45rem; z-index: 1; background: linear-gradient(180deg, #f8fafc, #94a3b8 60%, #64748b); box-shadow: 0 3px 6px -2px rgba(0, 0, 0, .35) }
    .bk-belt-win { position: relative; overflow: hidden; direction: ltr; touch-action: pan-y; cursor: grab }
    .bk-belt-run { display: flex; width: max-content; gap: 1.1rem; padding: 0 .55rem; direction: ltr; will-change: transform }
    .bk-belt.is-still .bk-belt-win { overflow-x: auto; scrollbar-width: none; touch-action: auto } .bk-belt.is-still .bk-belt-win::-webkit-scrollbar { display: none }
    .bk-cookie { flex: none; display: flex; width: 7.5rem; flex-direction: column; align-items: center; background: none; border: 0; padding: 0 }
    @media (min-width: 640px) { .bk-cookie { width: 9rem } }
    .bk-item.bk-cookie:hover:not(:disabled) { transform: none; box-shadow: none }
    .bk-cookie-tag { position: relative; display: flex; max-width: 100%; flex-direction: column; align-items: center; margin-top: 1.5rem; padding: .35rem .7rem .4rem; border-radius: .35rem; background: #f6e7cf; color: #3b2a1a; line-height: 1.05rem; box-shadow: 0 6px 10px -6px rgba(0, 0, 0, .45); transform-origin: 50% -1.5rem; animation: bk-swing 3.2s ease-in-out infinite; animation-delay: var(--d, 0s) }
    .bk-cookie-tag::before { content: ''; position: absolute; left: 50%; bottom: 100%; width: 1.5px; height: 1.55rem; background: rgba(59, 42, 26, .55) }
    .bk-cookie-tag::after { content: ''; position: absolute; left: calc(50% - .2rem); top: .2rem; width: .4rem; height: .4rem; border-radius: 9999px; background: color-mix(in srgb, #3b2a1a 25%, transparent) }
    .bk-cookie-tag > span { max-width: 6.5rem; margin-top: .35rem; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; font-size: .72rem; font-weight: 700 }
    .bk-cookie-tag > b { font-size: .85rem; font-weight: 800; font-variant-numeric: tabular-nums }
    @keyframes bk-swing { 0%, 100% { transform: rotate(-3deg) } 50% { transform: rotate(3deg) } }
    .bk-cookie-disc { position: relative; display: block; width: 100%; aspect-ratio: 1; height: 7.5rem; margin-top: .8rem; transition: transform .35s cubic-bezier(.3, 1.5, .5, 1) }
    @media (min-width: 640px) { .bk-cookie-disc { height: 9rem } }
    .bk-cookie-disc::after { content: ''; position: absolute; left: 12%; right: 12%; bottom: -.35rem; height: .9rem; border-radius: 50%; background: rgba(0, 0, 0, .38); filter: blur(5px); z-index: 0 }
    .bk-cookie-disc > span:first-child { position: relative; z-index: 1; display: block; width: 100%; height: 100%; overflow: hidden; border-radius: 9999px; box-shadow: inset 0 -6px 12px rgba(0, 0, 0, .25), 0 2px 0 rgba(255, 255, 255, .4) }
    .bk-cookie-disc img { transform: scale(1.3) }
    .bk-cookie:hover:not(:disabled) .bk-cookie-disc { transform: translateY(-8px) rotate(-8deg) }
    .bk-cookie.is-lift .bk-cookie-disc { transform: scale(.88) }
    .bk-belt-band { position: relative; height: 1.6rem; margin-top: -.45rem; background: repeating-linear-gradient(90deg, #26262b 0 1.1rem, #323238 1.1rem 2.2rem); box-shadow: inset 0 3px 0 rgba(255, 255, 255, .12), inset 0 -3px 0 rgba(0, 0, 0, .5) }
    .bk-belt-rollers { height: 1rem; background: radial-gradient(circle at 50% 30%, #cbd5e1 0 .28rem, #64748b .3rem .42rem, transparent .44rem) 0 0 / 2.2rem 1rem repeat-x, var(--color-brand-600); box-shadow: inset 0 -3px 0 rgba(0, 0, 0, .2) }
    .bk-belt .bk-case-nav { top: calc(50% - .6rem) }
    /* علبة الكوكيز (TAS-4283): علبة بلون المتجر وبطانة كرافت وفواصل، وفي كل خانة ورقة زبدة مائلة، والكوكيز تسقط وتدور وتتناثر منها الفتات،
       وحين تُضاف إلى السلة ينزل عليها غطاء شفاف وتُختم بملصق ثم تطير */
    .bk-ck { position: relative; width: min(92%, 21rem); margin: .4rem auto 1.4rem; perspective: 1000px }
    @media (min-width: 640px) { .bk-ck { width: min(100%, 27rem) } }
    .bk-ck-box { position: relative; padding: .8rem .8rem 1rem; border-radius: 1.25rem; background: var(--color-brand-600); transform: rotateX(16deg); transform-origin: 50% 100%; box-shadow: 0 .9rem 0 var(--color-brand-700, #27272a), 0 2.4rem 2rem -1.2rem rgba(0, 0, 0, .45) }
    .bk-ck-label { display: flex; justify-content: center; margin: -.2rem 0 .55rem; color: var(--color-on-brand, #fff); font-size: .78rem; font-weight: 800; letter-spacing: .18em; text-transform: uppercase; opacity: .92 }
    .bk-ck-grid { display: grid; gap: 0; overflow: hidden; border-radius: .7rem; background: #e3cba7; box-shadow: inset 0 6px 14px rgba(0, 0, 0, .28) }
    .dark .bk-ck-grid { background: #6b5238 }
    .bk-ck .bk-slot { aspect-ratio: 1; border-radius: 0; color: #8a6d4b; box-shadow: inset -1px -1px 0 rgba(120, 86, 48, .45), inset 1px 1px 0 rgba(255, 255, 255, .35) }
    .bk-ck .bk-slot::before { content: ''; position: absolute; inset: 9%; border-radius: .3rem; background: linear-gradient(135deg, #fffdf7, #f1e9da); transform: rotate(var(--r, 4deg)); box-shadow: 0 2px 4px rgba(0, 0, 0, .12) }
    .dark .bk-ck .bk-slot::before { background: linear-gradient(135deg, #e7dfcf, #cfc4b0) }
    .bk-ck .bk-slot:empty::after { position: relative; z-index: 1 }
    .bk-ck .bk-slot > .bk-in { position: relative; z-index: 1; width: 80%; box-shadow: 0 7px 12px -5px rgba(0, 0, 0, .55), inset 0 -4px 8px rgba(0, 0, 0, .25); transform: rotate(var(--t, 0deg)); animation: bk-ck-drop .7s cubic-bezier(.3, 1.3, .5, 1) }
    .bk-ck .bk-slot > .bk-in img { transform: scale(1.3) }
    @keyframes bk-ck-drop { 0% { transform: translateY(-180%) rotate(-70deg) scale(1.15); opacity: 0 } 45% { opacity: 1 } 70% { transform: translateY(4%) rotate(calc(var(--t, 0deg) + 6deg)) scale(.96) } 100% { transform: rotate(var(--t, 0deg)) } }
    .bk-crumb { position: fixed; z-index: 2147483001; width: .4rem; height: .32rem; border-radius: 40%; background: #b07a3f; pointer-events: none }
    .bk-ck-stamp { position: absolute; z-index: 3; inset-inline-end: -.6rem; top: -.9rem; display: grid; place-items: center; width: 4.6rem; height: 4.6rem; border-radius: 9999px; background: var(--color-brand-600); color: var(--color-on-brand, #fff); border: 3px dashed color-mix(in srgb, var(--color-on-brand, #fff) 70%, transparent); outline: 3px solid var(--color-brand-600); font-size: .72rem; font-weight: 900; line-height: 1rem; text-align: center; transform: rotate(-14deg) scale(0); transition: transform .45s cubic-bezier(.3, 1.6, .5, 1); box-shadow: 0 10px 18px -8px rgba(0, 0, 0, .45) }
    .bk-ck.is-done .bk-ck-stamp { transform: rotate(-14deg) scale(1) }
    .bk-ck-lid { position: absolute; inset: -.35rem; z-index: 2; border-radius: 1.4rem; opacity: 0; pointer-events: none; transform: translateY(-120%) rotateX(50deg); transform-origin: 50% 0; border: .55rem solid var(--color-brand-600);
        background: linear-gradient(115deg, rgba(255, 255, 255, .55) 0 18%, rgba(255, 255, 255, .12) 26% 58%, rgba(255, 255, 255, .4) 64%, rgba(255, 255, 255, .08) 72%); box-shadow: inset 0 0 0 1px rgba(255, 255, 255, .6), 0 8px 16px -8px rgba(0, 0, 0, .4) }
    .bk-ck-seal { position: absolute; left: 50%; bottom: -1.2rem; width: 2.6rem; height: 2.6rem; margin-left: -1.3rem; display: grid; place-items: center; border-radius: 9999px; background: var(--color-brand-700, #27272a); color: var(--color-on-brand, #fff); font-weight: 900; box-shadow: 0 4px 8px rgba(0, 0, 0, .3); transform: scale(0) }
    .bk-ck.is-full .bk-ck-box { animation: bk-ck-wig .6s ease }
    @keyframes bk-ck-wig { 30% { transform: rotateX(16deg) rotate(-1.3deg) } 60% { transform: rotateX(16deg) rotate(1deg) } }
    [data-builder].is-ship .bk-ck { animation: bk-gift-ship 1s cubic-bezier(.5, 0, .3, 1) forwards }
    [data-builder].is-ship .bk-ck-stamp { transform: rotate(-14deg) scale(0) }
    [data-builder].is-ship .bk-ck-lid { animation: bk-cover .42s cubic-bezier(.3, 1.2, .5, 1) forwards }
    [data-builder].is-ship .bk-ck-seal { animation: bk-seal .3s .38s cubic-bezier(.3, 1.6, .5, 1) forwards }
    @keyframes bk-seal { to { transform: scale(1) rotate(-10deg) } }
    .bk-go:not(:disabled) { animation: bk-glow 1.8s ease-in-out infinite }
    @keyframes bk-glow { 50% { box-shadow: 0 0 0 6px color-mix(in srgb, var(--color-brand-600) 22%, transparent) } }
    @media (prefers-reduced-motion: reduce) {
        .bk-slot > .bk-in, .bk-bag .bk-slot > .bk-in, .bk-rcpt-line, .bk-go:not(:disabled), .bk-box.is-full, .bk-plate.is-full, .bk-bag.is-full .bk-bag-body, .bk-reg.is-ring .bk-reg-drawer,
            .bk-gift .bk-slot > .bk-in, .bk-jar .bk-slot > .bk-in, .bk-gift.is-full .bk-gift-base, .bk-gift.is-full .bk-gift-bow, .bk-jar.is-full .bk-jar-lid, [data-builder].is-ship .bk-gift, [data-builder].is-ship .bk-gift-cover,
            .bk-cookie-tag, .bk-ck .bk-slot > .bk-in, .bk-ck.is-full .bk-ck-box, [data-builder].is-ship .bk-ck, [data-builder].is-ship .bk-ck-lid, [data-builder].is-ship .bk-ck-seal { animation: none }
        .bk-item, [data-bk-box], .bk-reg-paper, .bk-dish-plate, .bk-cookie-disc, .bk-ck-stamp { transition: none }
        @media (min-width: 1024px) { .bk-box, [data-builder].is-ship .bk-box { transform: none } }
    }
</style>
<script>
    window.storeBuilder ??= (() => {
        const reduce = matchMedia('(prefers-reduced-motion: reduce)').matches;
        const fmt = v => (+v).toLocaleString('en', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
        const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[c]);
        const thumb = it => it.img ? `<img src="${esc(it.img)}" alt="">` : `<span class="bk-init">${esc(it.init)}</span>`;
        const say = (box, text) => { const live = box.querySelector('[data-bk-live]'); if (live) live.textContent = text; window.Cart?.toast(text); };
        const state = new WeakMap();

        function boot(box) {
            if (state.has(box)) return state.get(box);
            const W = JSON.parse(box.dataset.bkT), n = +box.dataset.slots, full = box.dataset.fill === 'full';
            const items = {}; box.querySelectorAll('[data-bk-item]').forEach(b => { items[b.dataset.bkItem] = { id: b.dataset.bkItem, name: b.dataset.name, price: +b.dataset.price, stock: b.dataset.stock === '' ? null : +b.dataset.stock, img: b.dataset.img || '', init: b.dataset.init }; });
            const KEY = 'bk.' + box.dataset.builder;
            let slots = Array(n).fill(null), shown = 0;
            try { const saved = JSON.parse(sessionStorage.getItem(KEY) || 'null'); if (Array.isArray(saved) && saved.length === n) slots = saved.map(id => items[id] ? id : null); } catch {}
            const st = { box, W, n, full, items, get slots() { return slots; } };

            const qtyOf = id => slots.filter(s => s === id).length;
            const inCart = id => window.Cart ? window.Cart.ofProduct(window.Cart.read(), id) : 0;
            const total = () => slots.reduce((s, id) => s + (id ? items[id].price : 0), 0);
            const count = () => slots.filter(Boolean).length;
            const save = () => { try { sessionStorage.setItem(KEY, JSON.stringify(slots)); } catch {} };

            function tween(el, to) {
                const from = +el.dataset.v || 0; el.dataset.v = to;
                if (reduce || from === to) { el.textContent = fmt(to); return; }
                const t0 = performance.now(), step = now => { const p = Math.min(1, (now - t0) / 420), e = 1 - Math.pow(1 - p, 3); el.textContent = fmt(from + (to - from) * e); if (p < 1) requestAnimationFrame(step); };
                requestAnimationFrame(step);
            }
            function paint(added) {
                box.querySelectorAll('[data-bk-slot]').forEach((el, i) => {
                    const id = slots[i], has = el.firstElementChild?.dataset.id;
                    if (id === has || (! id && ! has)) return;
                    el.innerHTML = id ? `<span class="bk-in" data-id="${id}">${thumb(items[id])}</span>` : '';
                    el.setAttribute('aria-label', id ? W.remove.replace(':name', items[id].name) : W.empty);
                });
                const c = count(), sum = total();
                box.querySelectorAll('[data-bk-total]').forEach(el => tween(el, sum));
                box.querySelectorAll('[data-bk-count]').forEach(el => { el.textContent = c; });
                box.querySelectorAll('[data-bk-bar]').forEach(el => { el.style.transform = `scaleX(${c / n})`; });
                box.querySelectorAll('[data-bk-left]').forEach(el => { el.textContent = c >= n ? W.ready : W.left.replace(':n', n - c); });
                Object.values(items).forEach(it => box.querySelectorAll(`[data-bk-item="${it.id}"] [data-bk-n]`).forEach(b => { const q = qtyOf(it.id); b.textContent = '×' + q; b.hidden = ! q; }));
                // الفاتورة وورقة آلة الكاشير: سطر لكل منتج بكميته
                const lines = Object.values(items).filter(it => qtyOf(it.id)).map(it => ({ it, q: qtyOf(it.id) }));
                box.querySelectorAll('[data-bk-lines]').forEach(el => {
                    el.innerHTML = lines.map(({ it, q }) => `<div class="bk-rcpt-line" data-l="${it.id}-${q}"><span><bdi>${q}×</bdi> ${esc(it.name)}</span><b>${fmt(it.price * q)}</b></div>`).join('') || `<div class="opacity-50">${esc(W.empty)}</div>`;
                });
                box.querySelectorAll('[data-bk-paper]').forEach(el => { el.style.setProperty('--lines', Math.min(4, lines.length)); el.innerHTML = lines.slice(-4).map(({ it, q }) => `<span><bdi>${q}×</bdi> ${esc(it.name)}</span>`).join(''); });
                const go = box.querySelector('[data-bk-go]'); go.disabled = full ? c < n : c < 1;
                box.querySelectorAll('[data-bk-clear]').forEach(el => { el.hidden = ! c; });
                const vessel = box.querySelector('[data-bk-box]');
                vessel.classList.toggle('is-done', c === n);
                if (added && c === n && shown !== c) { vessel.classList.remove('is-full'); void vessel.offsetWidth; vessel.classList.add('is-full'); say(box, W.full); }
                if (added) { const reg = box.querySelector('.bk-reg'); if (reg) { reg.classList.remove('is-ring'); void reg.offsetWidth; reg.classList.add('is-ring'); } }
                shown = c; save();
            }
            // يطير المنتج من الرف إلى خانته (بلا حركة: يظهر فيها مباشرة)
            function fly(fromEl, slotEl, it, done) {
                if (reduce || ! fromEl || ! slotEl.animate) { done(); return; }
                const a = fromEl.getBoundingClientRect(), b = slotEl.getBoundingClientRect(), size = Math.max(36, Math.min(a.width, 88));
                const g = document.createElement('span'); g.className = 'bk-fly'; g.innerHTML = thumb(it);
                Object.assign(g.style, { width: size + 'px', height: size + 'px', left: a.left + a.width / 2 - size / 2 + 'px', top: a.top + a.height / 2 - size / 2 + 'px' });
                document.body.appendChild(g);
                const dx = b.left + b.width / 2 - (a.left + a.width / 2), dy = b.top + b.height / 2 - (a.top + a.height / 2), k = Math.min(1, b.width * .82 / size);
                g.animate([{ transform: 'translate(0,0) scale(1)' }, { transform: `translate(${dx * .5}px,${dy * .5 - 80}px) scale(1.1) rotate(-12deg)`, offset: .45 }, { transform: `translate(${dx}px,${dy}px) scale(${k})` }],
                    { duration: 620, easing: 'cubic-bezier(.45,.05,.3,1)' }).onfinish = () => { g.remove(); done(); };
            }
            // علبة الكوكيز: فتات يتناثر من الخانة حين تستقر فيها الكوكيز
            function crumbs(slotEl) {
                if (reduce || ! slotEl.animate) return;
                const r = slotEl.getBoundingClientRect(), cx = r.left + r.width / 2, cy = r.top + r.height * .6;
                for (let k = 0; k < 9; k++) {
                    const c = document.createElement('span'), a = Math.PI * (1.05 + Math.random() * .9), d = r.width * (.35 + Math.random() * .4);
                    c.className = 'bk-crumb'; Object.assign(c.style, { left: cx + 'px', top: cy + 'px', background: ['#b07a3f', '#8a5a2b', '#d8b07a', '#5b3a1e'][k % 4] });
                    document.body.appendChild(c);
                    c.animate([{ transform: 'translate(0,0) rotate(0)', opacity: 1 }, { transform: `translate(${Math.cos(a) * d}px,${Math.sin(a) * d}px) rotate(${180 + Math.random() * 360}deg)`, opacity: 1, offset: .55 }, { transform: `translate(${Math.cos(a) * d * 1.2}px,${Math.sin(a) * d + r.height * .5}px) rotate(400deg)`, opacity: 0 }],
                        { duration: 700 + Math.random() * 250, easing: 'cubic-bezier(.2,.7,.4,1)' }).onfinish = () => c.remove();
                }
            }
            // البرطمان والكيس بالجاذبية: المنتج يستقر في أدنى خانة فارغة أينما أُفلت، وما فوق المُزال ينزل مكانه
            const gravity = ['jar', 'bag'].includes(box.dataset.shape);
            function put(id, at = null, fromEl = null) {
                const it = items[id]; if (! it) return false;
                let i = ! gravity && at !== null && slots[at] === null ? at : slots.indexOf(null);
                if (i < 0) { say(box, W.full); return false; }
                if (it.stock !== null && inCart(id) + qtyOf(id) + 1 > it.stock) { say(box, W.stock.replace(':n', Math.max(0, it.stock - inCart(id)))); return false; }
                slots[i] = id;
                const slotEl = box.querySelectorAll('[data-bk-slot]')[i];
                fly(fromEl, slotEl, it, () => { paint(true); if (box.dataset.shape === 'cookie') crumbs(slotEl); });
                return true;
            }
            function take(i) {
                const el = box.querySelectorAll('[data-bk-slot]')[i]; if (! slots[i]) return;
                slots[i] = null;
                const settle = () => { if (gravity) slots = [...slots.filter(Boolean), ...slots.filter(s => ! s)]; paint(); };
                if (reduce) { settle(); return; }
                el.classList.add('is-out'); setTimeout(() => { el.classList.remove('is-out'); settle(); }, 230);
            }
            function send() {
                const c = count(); if ((full ? c < n : ! c) || ! window.Cart) return;
                const q = {}; slots.forEach(id => { if (id) q[id] = (q[id] || 0) + 1; });
                for (const [id, k] of Object.entries(q)) { const it = items[id]; if (it.stock !== null && inCart(id) + k > it.stock) { say(box, W.stock.replace(':n', Math.max(0, it.stock - inCart(id)))); return; } }
                Object.entries(q).forEach(([id, k]) => window.Cart.add(+id, k, items[id].stock, { note: box.dataset.note }));
                window.Cart.toast(W.done);
                box.classList.add('is-ship');
                // علبة الهدية تنغلق أولًا ثم تطير، فتنتظر أطول
                setTimeout(() => { slots = Array(n).fill(null); paint(); box.classList.remove('is-ship'); }, reduce ? 0 : (['gift', 'cookie'].includes(box.dataset.shape) ? 1050 : 520));
            }
            Object.assign(st, { put, take, send, paint });
            state.set(box, st);
            paint();
            return st;
        }

        // السحب: بالفأرة يبدأ بعد حركة قصيرة، وباللمس بعد ضغطة مطوّلة (فيبقى تمرير الرف والصفحة كما هو)
        let drag = null, press = null;
        const ghostAt = (x, y) => { drag.g.style.left = x + 'px'; drag.g.style.top = y + 'px'; const over = document.elementFromPoint(x, y)?.closest('[data-bk-box]'); drag.box.classList.toggle('is-over', !! over && drag.box.contains(over)); };
        const startDrag = (btn, x, y) => {
            const box = btn.closest('[data-builder]'), st = boot(box), it = st.items[btn.dataset.bkItem];
            const g = document.createElement('span'); g.className = 'bk-ghost'; g.innerHTML = thumb(it); document.body.appendChild(g);
            btn.classList.add('is-lift'); drag = { btn, box, st, g, id: it.id }; ghostAt(x, y);
            navigator.vibrate?.(8);
        };
        const endDrag = (x, y) => {
            if (! drag) return;
            const { btn, box, st, g, id } = drag; drag = null;
            g.remove(); btn.classList.remove('is-lift'); box.classList.remove('is-over');
            const hit = document.elementFromPoint(x, y), vessel = hit?.closest('[data-bk-box]');
            if (vessel && box.contains(vessel)) { const slot = hit.closest('[data-bk-slot]'); st.put(id, slot ? [...box.querySelectorAll('[data-bk-slot]')].indexOf(slot) : null); }
            btn.dataset.dragged = '1'; setTimeout(() => delete btn.dataset.dragged, 400);
        };
        document.addEventListener('pointerdown', e => {
            const btn = e.target.closest('[data-builder] [data-bk-item]'); if (! btn || btn.disabled || e.button > 0) return;
            if (e.pointerType === 'touch') { press = { btn, x: e.clientX, y: e.clientY, t: setTimeout(() => { startDrag(btn, press.x, press.y); }, 320) }; return; }
            press = { btn, x: e.clientX, y: e.clientY, t: null };
        });
        document.addEventListener('pointermove', e => {
            if (drag && e.pointerType !== 'touch') { ghostAt(e.clientX, e.clientY); return; }
            if (! press) return;
            const far = Math.hypot(e.clientX - press.x, e.clientY - press.y) > 8;
            if (e.pointerType === 'touch') { if (far && ! drag) { clearTimeout(press.t); press = null; } return; }
            if (far) { startDrag(press.btn, e.clientX, e.clientY); press = null; }
        });
        document.addEventListener('pointerup', e => { if (press) { clearTimeout(press.t); press = null; } if (drag && e.pointerType !== 'touch') endDrag(e.clientX, e.clientY); });
        document.addEventListener('pointercancel', () => { if (press) { clearTimeout(press.t); press = null; } });
        // اللمس بعد الضغطة المطوّلة: نمنع التمرير ما دام المنتج مسحوبًا
        document.addEventListener('touchmove', e => { if (! drag) return; e.preventDefault(); const p = e.touches[0]; ghostAt(p.clientX, p.clientY); }, { passive: false });
        document.addEventListener('touchend', e => { if (! drag) return; const p = e.changedTouches[0]; endDrag(p.clientX, p.clientY); });
        document.addEventListener('contextmenu', e => { if (e.target.closest('[data-bk-item]')) e.preventDefault(); });
        document.addEventListener('click', e => {
            const box = e.target.closest('[data-builder]'); if (! box) return;
            const st = boot(box), item = e.target.closest('[data-bk-item]'), slot = e.target.closest('[data-bk-slot]');
            if (item) { e.preventDefault(); if (! item.dataset.dragged && ! item.disabled) st.put(item.dataset.bkItem, null, item); return; }
            if (slot) { st.take([...box.querySelectorAll('[data-bk-slot]')].indexOf(slot)); return; }
            if (e.target.closest('[data-bk-go]')) { st.send(); return; }
            if (e.target.closest('[data-bk-clear]')) { st.slots.fill(null); st.paint(); }
        });
        // الفاترينة: تنزلق وحدها ذهابًا وإيابًا ببطء، وتتوقف ما دام العميل يمرّ عليها أو يلمسها أو يسحب منها، والأسهم تقلّبها
        function drift(track) {
            if (track.dataset.bkDrifting) return; track.dataset.bkDrifting = '1';
            const rtl = getComputedStyle(track).direction === 'rtl', max = () => track.scrollWidth - track.clientWidth;
            const navs = track.parentElement.querySelectorAll('[data-bk-nav]');
            const edges = () => { const x = Math.abs(track.scrollLeft); navs.forEach(b => { b.disabled = +b.dataset.bkNav < 0 ? x <= 2 : x >= max() - 2; }); };
            navs.forEach(b => b.addEventListener('click', () => { track.scrollBy({ left: +b.dataset.bkNav * track.clientWidth * .7 * (rtl ? -1 : 1), behavior: reduce ? 'auto' : 'smooth' }); hold(2600); }));
            track.addEventListener('scroll', edges, { passive: true }); addEventListener('resize', edges); edges();
            let pos = 0, dir = 1, until = 0, seen = false, hover = false;
            const hold = ms => { until = performance.now() + ms; };
            track.addEventListener('pointerenter', e => { if (e.pointerType === 'mouse') hover = true; });
            track.addEventListener('pointerleave', () => { hover = false; hold(1200); });
            ['pointerdown', 'focusin', 'wheel', 'touchstart'].forEach(t => track.addEventListener(t, () => hold(3500), { passive: true }));
            new IntersectionObserver(([en]) => { seen = en.isIntersecting; }).observe(track);
            if (reduce) return;
            const tick = now => {
                const m = max();
                if (m > 4 && seen && ! hover && ! drag && now > until && ! document.hidden) {
                    const cur = Math.abs(track.scrollLeft);
                    if (Math.abs(cur - pos) > 2) pos = cur; // حرّكها العميل بيده: نكمل من حيث تركها
                    pos += dir * .45;
                    if (pos >= m) { pos = m; dir = -1; hold(1400); } else if (pos <= 0) { pos = 0; dir = 1; hold(1400); }
                    track.scrollLeft = rtl ? -pos : pos;
                }
                requestAnimationFrame(tick);
            };
            requestAnimationFrame(tick);
        }
        // سير المخبز (TAS-4283): يدور بلا توقف بنسخ من المنتجات تكمل الحلقة، ويتوقف ما دام العميل يمرّ عليه أو يلمسه أو يسحب منه،
        // ويحرّكه العميل بإصبعه أو بالفأرة أو بالأسهم. وبلا حركة (تقليل الحركة) يصير صفًا يتمرر باليد بلا نسخ
        function belt(root) {
            if (root.dataset.bkRolling) return; root.dataset.bkRolling = '1';
            const win = root.querySelector('.bk-belt-win'), run = root.querySelector('[data-bk-run]'), band = root.querySelector('.bk-belt-band'), navs = root.querySelectorAll('[data-bk-nav]');
            const rtl = getComputedStyle(root).direction === 'rtl', base = [...run.children];
            if (reduce) { root.classList.add('is-still'); navs.forEach(b => b.addEventListener('click', () => win.scrollBy({ left: +b.dataset.bkNav * win.clientWidth * .7 * (rtl ? -1 : 1) }))); return; }
            let set = 0;
            const fill = () => {
                set = base.length > 1 ? base[base.length - 1].offsetLeft + base[base.length - 1].offsetWidth - base[0].offsetLeft + parseFloat(getComputedStyle(run).columnGap || 0) : run.scrollWidth;
                while (run.scrollWidth < win.clientWidth + set * 1.05) base.forEach(el => { const c = el.cloneNode(true); c.setAttribute('aria-hidden', 'true'); c.tabIndex = -1; c.dataset.bkClone = ''; run.appendChild(c); });
            };
            fill(); addEventListener('resize', fill);
            // الإزاحة تكبر مع الدوران، والسير يتحرك نحو بداية القراءة (يسارًا في الإنجليزية ويمينًا في العربية)
            let off = 0, push = 0, until = 0, seen = false, hover = false, pan = null, last = performance.now();
            const hold = ms => { until = Math.max(until, performance.now() + ms); };
            const place = () => { const x = ((off % set) + set) % set, tx = rtl ? x - set : -x; run.style.transform = `translate3d(${tx}px,0,0)`; band.style.backgroundPositionX = tx + 'px'; };
            win.addEventListener('pointerenter', e => { if (e.pointerType === 'mouse') hover = true; });
            win.addEventListener('pointerleave', () => { hover = false; hold(900); });
            win.addEventListener('pointerdown', e => { hold(3200); if (e.pointerType === 'touch' || ! e.target.closest('[data-bk-item]')) pan = { x: e.clientX, off, moved: false }; });
            addEventListener('pointermove', e => { if (! pan || drag) { pan = drag ? null : pan; return; } const dx = e.clientX - pan.x; if (Math.abs(dx) > 6) pan.moved = true; off = pan.off + (rtl ? dx : -dx); hold(2600); place(); }, { passive: true });
            addEventListener('pointerup', () => { if (pan?.moved) win.querySelectorAll('[data-bk-item]').forEach(b => { b.dataset.dragged = '1'; setTimeout(() => delete b.dataset.dragged, 300); }); pan = null; });
            addEventListener('pointercancel', () => { pan = null; });
            win.addEventListener('wheel', e => { if (Math.abs(e.deltaX) > Math.abs(e.deltaY)) { off += rtl ? -e.deltaX : e.deltaX; hold(2600); place(); } }, { passive: true });
            navs.forEach(b => b.addEventListener('click', () => { push += +b.dataset.bkNav * win.clientWidth * .6; hold(2800); }));
            new IntersectionObserver(([en]) => { seen = en.isIntersecting; }).observe(root);
            const tick = now => {
                const dt = Math.min(64, now - last); last = now;
                if (Math.abs(push) > .5) { const d = push * .14; off += d; push -= d; place(); }
                else if (seen && ! hover && ! drag && ! pan && now > until && ! document.hidden) { off += dt * .045; place(); }
                requestAnimationFrame(tick);
            };
            place(); requestAnimationFrame(tick);
        }
        const init = () => { document.querySelectorAll('[data-builder]').forEach(boot); document.querySelectorAll('[data-bk-drift]').forEach(drift); document.querySelectorAll('[data-bk-belt]').forEach(belt); };
        document.readyState === 'loading' ? document.addEventListener('DOMContentLoaded', init) : init();
        return { boot, init };
    })();
</script>
@endonce
@if ($title)<{{ $h }} class="mb-2 text-xl font-bold sm:text-3xl">{{ $T }}</{{ $h }}>@endif
@if ($x = $t($b, 'text'))<p class="mx-auto mb-6 max-w-2xl {{ $muted }}">{{ $x }}</p>@endif
@if ($tiles->isEmpty())
    @if ($preview || \App\Services\StoreThemes::editing())<div class="rounded-2xl border border-dashed border-slate-300 p-6 text-center text-sm text-slate-500 dark:border-slate-700">{{ __('اختر منتجات تُضاف مباشرة (بلا خيارات إجبارية) لتظهر على الرف.') }}</div>@endif
@else
    <div @class(['text-start', 'grid gap-6 lg:grid-cols-[minmax(0,1fr)_minmax(0,25rem)] lg:items-start lg:gap-10' => ! $counter]) data-builder="{{ $b['id'] }}" data-slots="{{ $n }}" data-fill="{{ $b['fill'] }}" data-shape="{{ $b['shape'] }}" data-stage="{{ $counter ? 'counter' : 'side' }}" data-note="{{ $note }}" data-bk-t="{{ json_encode($words, JSON_UNESCAPED_UNICODE) }}">
        {{-- الرف --}}
        {{-- بلا هوامش سالبة: القسم overflow-hidden، فالرف الأعرض منه يجعله قابلًا للتمرير جانبيًا ويُزيح محتواه عند التركيز على منتج --}}
        @if ($belt)
        <div class="bk-belt" data-bk-belt>
            <span class="bk-belt-rail" aria-hidden="true"></span>
            <button type="button" class="bk-case-nav start-2" data-bk-nav="-1" aria-label="{{ __('السابق') }}"><svg class="h-5 w-5 rtl:-scale-x-100" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m15 18-6-6 6-6"/></svg></button>
            <button type="button" class="bk-case-nav end-2" data-bk-nav="1" aria-label="{{ __('التالي') }}"><svg class="h-5 w-5 rtl:-scale-x-100" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m9 18 6-6-6-6"/></svg></button>
            <div class="bk-belt-win"><div class="bk-belt-run" data-bk-shelf data-bk-run>
        @elseif ($counter)
        <div class="bk-case">
            <button type="button" class="bk-case-nav start-2" data-bk-nav="-1" aria-label="{{ __('السابق') }}" disabled><svg class="h-5 w-5 rtl:-scale-x-100" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m15 18-6-6 6-6"/></svg></button>
            <button type="button" class="bk-case-nav end-2" data-bk-nav="1" aria-label="{{ __('التالي') }}"><svg class="h-5 w-5 rtl:-scale-x-100" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m9 18 6-6-6-6"/></svg></button>
            <div class="bk-case-track" data-bk-shelf data-bk-drift>
        @else
        <div class="flex min-w-0 snap-x gap-3 overflow-x-auto pb-2 lg:grid lg:grid-cols-3 lg:overflow-visible lg:pb-0" data-bk-shelf>
        @endif
            @foreach ($tiles as $tile)
                @php
                    $price = $tile['offer'] ?? $tile['price'];
                    $out = $tile['stock'] !== null && $tile['stock'] <= 0;
                @endphp
                @if ($belt)
                <button type="button" @class(['bk-item bk-cookie relative', 'cursor-grab' => ! $out, 'opacity-50' => $out])
                    data-bk-item="{{ $tile['add'] }}" data-name="{{ $tile['name'] }}" data-price="{{ $price }}" data-stock="{{ $tile['stock'] }}" data-img="{{ $tile['img'] }}" data-init="{{ $initial($tile['name']) }}"
                    aria-label="{{ str_replace(':name', $tile['name'], $words['add']) }}" style="--d:-{{ ($loop->index * 0.7) % 3.2 }}s" @disabled($out)>
                    <span class="bk-cookie-tag"><span>{{ $tile['name'] }}</span><b>{{ $out ? __('نفدت الكمية') : $money($price).' '.$cur }}</b></span>
                    <span class="bk-cookie-disc"><span>@if ($tile['img'])<img src="{{ $tile['img'] }}" alt="" class="h-full w-full object-cover" loading="lazy" draggable="false">@else<span class="bk-init">{{ $initial($tile['name']) }}</span>@endif</span><span class="absolute end-1 top-1 z-[2] rounded-full bg-brand-600 px-2 py-0.5 text-xs font-bold text-on-brand tabular-nums shadow ring-2 ring-white" data-bk-n hidden></span></span>
                </button>
                @elseif ($counter)
                <button type="button" @class(['bk-item bk-dish relative', 'cursor-grab' => ! $out, 'opacity-50' => $out])
                    data-bk-item="{{ $tile['add'] }}" data-name="{{ $tile['name'] }}" data-price="{{ $price }}" data-stock="{{ $tile['stock'] }}" data-img="{{ $tile['img'] }}" data-init="{{ $initial($tile['name']) }}"
                    aria-label="{{ str_replace(':name', $tile['name'], $words['add']) }}" @disabled($out)>
                    <span class="bk-dish-plate"><span>@if ($tile['img'])<img src="{{ $tile['img'] }}" alt="" class="h-full w-full object-cover" loading="lazy" draggable="false">@else<span class="bk-init">{{ $initial($tile['name']) }}</span>@endif</span></span>
                    <span class="bk-dish-tag"><span>{{ $tile['name'] }}</span><b>{{ $out ? __('نفدت الكمية') : $money($price).' '.$cur }}</b></span>
                    <span class="absolute end-1 top-1 rounded-full bg-brand-600 px-2 py-0.5 text-xs font-bold text-on-brand tabular-nums shadow" data-bk-n hidden></span>
                </button>
                @else
                <button type="button" @class(['bk-item relative flex w-28 shrink-0 snap-start flex-col items-center gap-2 rounded-2xl border border-slate-200 bg-white p-3 text-center text-slate-900 dark:border-slate-800 dark:bg-slate-900 dark:text-slate-100 sm:w-36 lg:w-auto', 'cursor-grab' => ! $out, 'opacity-50' => $out])
                    data-bk-item="{{ $tile['add'] }}" data-name="{{ $tile['name'] }}" data-price="{{ $price }}" data-stock="{{ $tile['stock'] }}" data-img="{{ $tile['img'] }}" data-init="{{ $initial($tile['name']) }}"
                    aria-label="{{ str_replace(':name', $tile['name'], $words['add']) }}" @disabled($out)>
                    <span class="block aspect-square w-full overflow-hidden rounded-full bg-slate-100 shadow-sm dark:bg-slate-800">@if ($tile['img'])<img src="{{ $tile['img'] }}" alt="" class="h-full w-full object-cover" loading="lazy" draggable="false">@else<span class="bk-init">{{ $initial($tile['name']) }}</span>@endif</span>
                    <span class="line-clamp-2 text-sm font-bold leading-5">{{ $tile['name'] }}</span>
                    <span class="text-sm font-extrabold tabular-nums">{{ $out ? __('نفدت الكمية') : $money($price).' '.$cur }}</span>
                    <span class="absolute end-2 top-2 rounded-full bg-brand-600 px-2 py-0.5 text-xs font-bold text-on-brand tabular-nums" data-bk-n hidden></span>
                </button>
                @endif
            @endforeach
        </div>
        @if ($belt)</div><div class="bk-belt-band" aria-hidden="true"></div><div class="bk-belt-rollers" aria-hidden="true"></div></div>@elseif ($counter)<div class="bk-case-ledge" aria-hidden="true"></div></div>@endif
        {{-- الوعاء والمجموع والزر: تحت الفاترينة عمودان على الشاشات الواسعة (الوعاء، ثم المجموع والزر) --}}
        <div @class(['mx-auto mt-6 grid max-w-4xl gap-x-12 lg:grid-cols-[minmax(0,1fr)_19rem] lg:items-center' => $counter])>
        <div>
            <p class="mb-3 text-center text-sm font-semibold {{ $muted }}">{{ $hint }}</p>
            @if ($b['shape'] === 'cookie')
                @php $tilt = [4, -5, 3, -3, 6, -4, 2, -6, 5, -2, 3, -5]; @endphp
                <div class="bk-ck" data-bk-box>
                    <div class="bk-ck-box">
                        @if ($label = $b['label'] ?? null)<div class="bk-ck-label" dir="auto">{{ $label }}</div>@endif
                        <div class="bk-ck-grid" style="grid-template-columns:repeat({{ $cols }},minmax(0,1fr))">
                            @for ($i = 0; $i < $n; $i++)<button type="button" class="bk-slot" style="--r:{{ $tilt[$i % 12] }}deg;--t:{{ $tilt[($i + 5) % 12] * 4 }}deg" data-bk-slot aria-label="{{ $words['empty'] }}"></button>@endfor
                        </div>
                        <div class="bk-ck-lid" aria-hidden="true"><span class="bk-ck-seal">{{ $label ? $initial($label) : '✓' }}</span></div>
                    </div>
                    <span class="bk-ck-stamp" aria-hidden="true">{{ $words['ready'] }}</span>
                </div>
            @elseif ($b['shape'] === 'gift')
                @php $bow = '<svg class="bk-gift-bow" viewBox="0 0 64 32" fill="currentColor" aria-hidden="true"><path d="M32 16C22 2 6 1 6 11s16 9 26 5zM32 16c10-14 26-15 26-5s-16 9-26 5z"/><path d="m30 17-9 14 6-1 4 2zm4 0 9 14-6-1-4 2z" opacity=".85"/><circle cx="32" cy="16" r="5"/></svg>'; @endphp
                <div class="bk-gift" data-bk-box>
                    <div class="bk-gift-lid" aria-hidden="true">{!! $bow !!}</div>
                    <div class="bk-gift-base">
                        <div class="bk-gift-grid" style="grid-template-columns:repeat({{ $cols }},minmax(0,1fr))">
                            @for ($i = 0; $i < $n; $i++)<button type="button" class="bk-slot" data-bk-slot aria-label="{{ $words['empty'] }}"></button>@endfor
                        </div>
                        <div class="bk-gift-cover" aria-hidden="true">{!! $bow !!}</div>
                    </div>
                </div>
            @elseif ($b['shape'] === 'jar')
                <div class="bk-jar" data-bk-box>
                    <span class="bk-jar-lid" aria-hidden="true"></span>
                    <div class="bk-jar-body" style="--c:{{ $n <= 4 ? 2 : ($n <= 9 ? 3 : 4) }};direction:ltr">
                        <span class="bk-jar-tag tabular-nums"><span data-bk-count>0</span> / {{ $n }}</span>
                        {{-- الصفوف تتراكم من القاع (wrap-reverse): المنتج الأول يستقر في القاع، والصف الناقص في الأعلى وسط البرطمان --}}
                        @for ($i = 0; $i < $n; $i++)<button type="button" class="bk-slot" data-bk-slot aria-label="{{ $words['empty'] }}"></button>@endfor
                    </div>
                </div>
            @elseif ($b['shape'] === 'box')
                <div class="bk-box grid gap-2" style="grid-template-columns:repeat({{ $cols }},minmax(0,1fr))" data-bk-box>
                    @for ($i = 0; $i < $n; $i++)<button type="button" class="bk-slot" data-bk-slot aria-label="{{ $words['empty'] }}"></button>@endfor
                </div>
            @elseif ($b['shape'] === 'plate')
                @php $size = $n <= 4 ? 30 : ($n <= 6 ? 26 : ($n <= 9 ? 21 : 17)); $r = 50 - $size / 2 - 7; @endphp
                <div class="bk-plate" data-bk-box>
                    @for ($i = 0; $i < $n; $i++)
                        @php $a = deg2rad(-90 + 360 * $i / $n); @endphp
                        <button type="button" class="bk-slot" style="--s:{{ $size }}%;--x:{{ round(50 + $r * cos($a), 2) }}%;--y:{{ round(50 + $r * sin($a), 2) }}%" data-bk-slot aria-label="{{ $words['empty'] }}"></button>
                    @endfor
                    <span class="bk-plate-mid" data-bk-left>{{ str_replace(':n', $n, $words['left']) }}</span>
                </div>
            @else
                <div class="bk-bag" data-bk-box>
                    <div class="bk-bag-body" style="grid-template-columns:repeat({{ $n <= 4 ? 2 : ($n <= 9 ? 3 : 4) }},minmax(0,1fr));direction:ltr">
                        <span class="bk-bag-tag tabular-nums"><span data-bk-count>0</span> / {{ $n }}</span>
                        {{-- الخانات من الأسفل إلى الأعلى: المنتج الأول يستقر في قاع الكيس --}}
                        @for ($i = 0; $i < $n; $i++)<button type="button" class="bk-slot" style="order:{{ $n - $i }}" data-bk-slot aria-label="{{ $words['empty'] }}"></button>@endfor
                    </div>
                </div>
            @endif
        </div>
        <div>
            @if ($b['till'] === 'register')
                <div class="bk-reg">
                    <div class="bk-reg-paper" data-bk-paper aria-hidden="true"></div>
                    <div class="bk-reg-body">
                        <div class="bk-reg-screen" dir="ltr"><span class="text-[11px] opacity-70 tabular-nums"><span data-bk-count>0</span>/{{ $n }}</span><span class="text-2xl font-bold tabular-nums"><span data-bk-total>0.00</span> <span class="text-sm">{{ $cur }}</span></span></div>
                        <div class="bk-reg-keys" aria-hidden="true">@for ($i = 0; $i < 12; $i++)<i></i>@endfor</div>
                    </div>
                    <div class="bk-reg-drawer" aria-hidden="true"></div>
                </div>
            @elseif ($b['till'] === 'receipt')
                <div class="bk-rcpt">
                    <div class="text-center text-xs font-bold uppercase tracking-[.2em] opacity-70">{{ $title ?: $shapeName }}</div>
                    <hr>
                    <div data-bk-lines></div>
                    <hr>
                    <div class="flex items-baseline justify-between text-base font-extrabold"><span>{{ __('المجموع') }}</span><span class="tabular-nums" dir="ltr"><span data-bk-total>0.00</span> {{ $cur }}</span></div>
                </div>
            @else
                <div class="mt-5 rounded-2xl border border-slate-200 bg-white p-4 text-slate-900 dark:border-slate-800 dark:bg-slate-900 dark:text-slate-100">
                    <div class="flex items-baseline justify-between gap-3 text-sm"><span class="font-semibold tabular-nums"><span data-bk-count>0</span> / {{ $n }}</span><span class="text-lg font-extrabold tabular-nums" dir="ltr"><span data-bk-total>0.00</span> {{ $cur }}</span></div>
                    <div class="mt-2 h-2 overflow-hidden rounded-full bg-slate-100 dark:bg-slate-800"><div class="h-full origin-left bg-brand-600 transition-transform duration-500 rtl:origin-right" style="transform:scaleX(0)" data-bk-bar></div></div>
                </div>
            @endif
            <button type="button" class="bk-go mt-5 inline-flex h-12 w-full items-center justify-center gap-2 rounded-full bg-brand-600 px-6 text-sm font-bold text-on-brand shadow-sm transition hover:bg-brand-700 disabled:cursor-not-allowed disabled:opacity-40" data-bk-go disabled>
                <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 6h15l-1.5 9h-12z"/><path d="M6 6 5 3H2"/><circle cx="9" cy="20" r="1.4"/><circle cx="18" cy="20" r="1.4"/></svg>{{ $btn }}
            </button>
            <p class="mt-2 text-center text-xs {{ $muted }}">@if ($b['fill'] === 'full'){{ __('املأ الخانات كلها (:n) لتضيفها إلى السلة.', ['n' => $n]) }}@else{{ __('أضف منتجًا واحدًا أو أكثر (حتى :n).', ['n' => $n]) }}@endif <button type="button" class="font-semibold underline underline-offset-4" data-bk-clear hidden>{{ __('إفراغ') }}</button></p>
            <span class="sr-only" aria-live="polite" data-bk-live></span>
        </div>
        </div>
    </div>
@endif
