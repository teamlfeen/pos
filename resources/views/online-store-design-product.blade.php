{{-- تصميم المتجر ← صفحة المنتج (TAS-2816): شريط الشراء — الأزرار الظاهرة وترتيبها، وشكل كل زر (ممتلئ أو بإطار) ومحتواه
     (أيقونة أو نص أو كلاهما)، واستدارة الحواف، وإظهار الكمية، وتثبيت الشريط أسفل الجوال، مع معاينة فورية --}}
@php
    $S = \App\Models\OnlineStore::class;
    $bb = $design['buybar'];
    $bbIconSvg = fn ($k) => view('store.icon', ['icon' => $k, 'class' => 'h-3.5 w-3.5 shrink-0'])->render();
@endphp
<div class="grid gap-5 lg:grid-cols-5" role="tabpanel" id="panel-product" aria-labelledby="tab-product" data-panel="product" @if ($tab !== 'product') hidden @endif>
    <input type="hidden" name="bb_form" value="1">
    <section class="card space-y-4 lg:col-span-3">
        <div>
            <h2 class="text-base font-bold">{{ __('شريط الشراء') }}</h2>
            <p class="mt-1 text-xs text-slate-500">{{ __('الكمية والسعر وأزرار الشراء في مكان واحد بصفحة المنتج. على الشاشات الواسعة يظهر داخل عمود المنتج، وعلى الجوال يثبت أسفل الشاشة فوق شريط التنقل.') }}</p>
        </div>
        <div>
            <div class="label">{{ __('الأزرار') }}</div>
            <p class="mb-2 text-xs text-slate-500">{{ __('بالترتيب الذي تظهر به من البداية. يبقى «أضف للسلة» أو «اشترِ الآن» ظاهرًا دائمًا.') }}</p>
            <ol id="bbButtons" class="divide-y divide-slate-100 rounded-xl border border-slate-200 dark:divide-slate-800 dark:border-slate-700">
                @foreach ($bb['buttons'] as $i => $b)
                    @php $apple = $b['key'] === 'applepay'; @endphp
                    <li class="flex flex-wrap items-center gap-2 p-2.5" data-bb-row="{{ $b['key'] }}">
                        <input type="hidden" data-bbf="key" name="bb[buttons][{{ $i }}][key]" value="{{ $b['key'] }}">
                        <label class="flex min-w-0 flex-1 items-center gap-2 text-sm font-medium">
                            <input type="hidden" data-bbf="on" name="bb[buttons][{{ $i }}][on]" value="0"><input type="checkbox" data-bbf="on" name="bb[buttons][{{ $i }}][on]" value="1" @checked($b['on'])>
                            <span @if ($apple) lang="en" @endif>{{ $apple ? 'Apple Pay' : __($S::BUY_BUTTONS[$b['key']]) }}</span>
                        </label>
                        <div class="order-last flex w-full gap-2 sm:order-none sm:w-auto">
                        @if ($apple)
                            <span class="text-xs text-slate-500">{{ __('أسود بشعار Apple كما تشترط Apple') }}</span>
                        @else
                            <select data-bbf="style" name="bb[buttons][{{ $i }}][style]" class="input !py-1.5 text-sm max-sm:flex-1 sm:!w-auto" aria-label="{{ __('الشكل') }}">@foreach ($S::BUY_STYLES as $k => $l)<option value="{{ $k }}" @selected($b['style'] === $k)>{{ __($l) }}</option>@endforeach</select>
                            <select data-bbf="content" name="bb[buttons][{{ $i }}][content]" class="input !py-1.5 text-sm max-sm:flex-1 sm:!w-auto" aria-label="{{ __('المحتوى') }}">@foreach ($S::BUY_CONTENTS as $k => $l)<option value="{{ $k }}" @selected($b['content'] === $k)>{{ __($l) }}</option>@endforeach</select>
                        @endif
                        </div>
                        <span class="flex shrink-0 gap-0.5">
                            <button type="button" class="icon-btn !min-w-8 !h-8" data-bb-move="-1" aria-label="{{ __('أعلى') }}">↑</button>
                            <button type="button" class="icon-btn !min-w-8 !h-8" data-bb-move="1" aria-label="{{ __('أسفل') }}">↓</button>
                        </span>
                    </li>
                @endforeach
            </ol>
            <p class="mt-2 text-xs text-slate-500">{{ __('يظهر Apple Pay فقط حين تكون البطاقات مفعّلة مع Apple Pay في الدفع الإلكتروني، ويدعمه جهاز الزائر. أما «اشترِ الآن» فيضيف المنتج ويفتح إتمام الطلب مباشرة.') }}</p>
        </div>
        <fieldset class="border-t border-slate-200 pt-4 dark:border-slate-700">
            <legend class="label">{{ __('استدارة الحواف') }}</legend>
            <div class="flex flex-wrap gap-2">@foreach ($S::BUY_RADII as $k => $l)<label class="chip"><input type="radio" name="bb[radius]" value="{{ $k }}" class="sr-only" @checked($bb['radius'] === $k) data-bb-radius>{{ __($l) }}</label>@endforeach</div>
        </fieldset>
        <div class="space-y-2 border-t border-slate-200 pt-4 dark:border-slate-700">
            <label class="flex items-center gap-2 text-sm"><input type="hidden" name="bb[qty]" value="0"><input type="checkbox" name="bb[qty]" value="1" @checked($bb['qty']) data-bb-qty> {{ __('إظهار اختيار الكمية') }}</label>
            <label class="flex items-center gap-2 text-sm"><input type="hidden" name="bb[sticky]" value="0"><input type="checkbox" name="bb[sticky]" value="1" @checked($bb['sticky']) data-bb-sticky> {{ __('تثبيت الشريط أسفل الشاشة على الجوال') }}</label>
        </div>
    </section>

    {{-- عناصر صفحة المنتج والعرض السريع (TAS-2842): المعرض، والإثبات الاجتماعي، والولاء، والتقسيط، وشارة التقييم --}}
    @php $pdp = $design['pdp']; @endphp
    <section class="card space-y-4 lg:order-last lg:col-span-3" data-pdp>
        <input type="hidden" name="pdp_form" value="1">
        <div>
            <h2 class="text-base font-bold">{{ __('عناصر صفحة المنتج') }}</h2>
            <p class="mt-1 text-xs text-slate-500">{{ __('ما يظهر للعميل في صفحة المنتج والعرض السريع ليشجعه على الشراء. يظهر كل عنصر فقط حين تتوفر بياناته.') }}</p>
        </div>
        <div class="grid gap-2 sm:grid-cols-2">
            @foreach ($S::PDP_SHOW as $k => $label)
                <label class="flex items-start gap-2 rounded-xl border border-slate-200 p-2.5 text-sm dark:border-slate-700"><input type="hidden" name="pdp[{{ $k }}]" value="0"><input type="checkbox" name="pdp[{{ $k }}]" value="1" class="mt-0.5" @checked($pdp[$k]) data-pdp-show="{{ $k }}"> <span>{{ __($label) }}</span></label>
            @endforeach
        </div>
        <div class="grid gap-3 border-t border-slate-200 pt-4 sm:grid-cols-2 dark:border-slate-700">
            <div>
                <label class="label" for="pdp-sold-min">{{ __('أقل عدد مبيعات يظهر') }}</label>
                <select id="pdp-sold-min" name="pdp[sold_min]" class="input">@foreach ($S::CARD_SOLD_MIN as $n)<option value="{{ $n }}" @selected($pdp['sold_min'] === $n)>{{ $n }}</option>@endforeach</select>
            </div>
            <div>
                <label class="label" for="pdp-last-days">{{ __('أقدم شراء يظهر في «آخر شراء»') }}</label>
                <select id="pdp-last-days" name="pdp[last_days]" class="input">@foreach ($S::PDP_LAST_DAYS as $n)<option value="{{ $n }}" @selected($pdp['last_days'] === $n)>{{ match (true) { $n === 1 => __('آخر 24 ساعة'), $n <= 10 => __('آخر :n أيام', ['n' => $n]), default => __('آخر :n يومًا', ['n' => $n]) } }}</option>@endforeach</select>
            </div>
        </div>
        <p class="text-xs text-slate-500">{{ __('آخر شراء يعرض الحرف الأول من اسم العميل فقط ووقت الشراء. نقاط الولاء تظهر حين يكون برنامج الولاء مفعّلًا، والتقسيط حين تكون تابي أو تمارا مفعّلة في الدفع الإلكتروني.') }}</p>
    </section>

    {{-- معاينة فورية: الشريط على الجوال (ثابتًا فوق شريط التنقل أو داخل الصفحة) وعلى الشاشة الواسعة داخل عمود المنتج --}}
    <section class="card lg:col-span-2">
        <div class="flex items-center justify-between gap-2">
            <h2 class="text-base font-bold">{{ __('معاينة') }}</h2>
            <div class="flex gap-1 text-xs" role="group" aria-label="{{ __('المقاس') }}">
                <button type="button" class="chip chip-on" aria-pressed="true" data-bb-screen="mobile">{{ __('جوال') }}</button>
                <button type="button" class="chip" aria-pressed="false" data-bb-screen="desktop">{{ __('شاشة واسعة') }}</button>
            </div>
        </div>
        <div class="mx-auto mt-3 overflow-hidden rounded-2xl border border-slate-200 bg-slate-50 text-[11px] dark:border-slate-700 dark:bg-slate-950" data-bb-preview aria-hidden="true">
            <div class="relative flex flex-col" data-bb-frame>
                <div class="flex gap-3 p-3" data-bb-page>
                    <div class="aspect-square shrink-0 rounded-xl bg-slate-200 dark:bg-slate-800" data-bb-img></div>
                    <div class="min-w-0 flex-1 space-y-1.5" data-bb-col>
                        <span class="block h-2.5 w-3/4 rounded bg-slate-500"></span>
                        <span class="block h-1.5 w-full rounded bg-slate-300 dark:bg-slate-700"></span>
                        <span class="block h-1.5 w-5/6 rounded bg-slate-300 dark:bg-slate-700"></span>
                        <span class="flex gap-1 pt-1"><span class="h-4 w-8 rounded bg-slate-200 dark:bg-slate-800"></span><span class="h-4 w-8 rounded bg-slate-200 dark:bg-slate-800"></span></span>
                        <div data-bb-inline></div>
                    </div>
                </div>
                <div class="px-2 pb-2" data-bb-dock></div>
                <div class="flex h-9 items-center justify-around border-t border-slate-200 bg-white text-slate-400 dark:border-slate-800 dark:bg-slate-900" data-bb-bnav>@for ($i = 0; $i < 5; $i++)<span class="size-3 rounded bg-slate-300 dark:bg-slate-700"></span>@endfor</div>
            </div>
        </div>
        <p class="mt-2 text-xs text-slate-500">{{ __('الألوان من «تخصيص المظهر»: الزر الممتلئ بلون المتجر، والزر ذو الإطار يأخذ لونه في الإطار والنص.') }}</p>
    </section>
</div>
<script>
    (() => {
        const list = document.getElementById('bbButtons'), pv = document.querySelector('[data-bb-preview]');
        const ICON = {add: @js($bbIconSvg('cart')), buy: @js($bbIconSvg('wallet'))}, LABEL = {add: @js(__('أضف للسلة')), buy: @js(__('اشترِ الآن'))};
        const R = @js($S::BUY_RADIUS_CSS), APPLE = '<svg class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="currentColor"><path d="M16.4 12.6c0-2.5 2-3.6 2.1-3.7-1.2-1.7-3-1.9-3.6-2-1.5-.2-3 .9-3.8.9-.8 0-2-.9-3.3-.9-1.7 0-3.3 1-4.1 2.5-1.8 3.1-.5 7.6 1.3 10.1.8 1.2 1.8 2.6 3.1 2.5 1.2-.1 1.7-.8 3.2-.8s1.9.8 3.2.8c1.3 0 2.2-1.2 3-2.4.9-1.4 1.3-2.7 1.3-2.8 0 0-2.4-1-2.4-4.2zM14 5.2c.7-.8 1.1-1.9 1-3-1 0-2.1.7-2.8 1.5-.6.7-1.2 1.8-1 2.9 1 .1 2.1-.6 2.8-1.4z"/></svg><b>Pay</b>';
        let screen = 'mobile';
        const rows = () => [...list.children].map((li) => ({key: li.dataset.bbRow, on: li.querySelector('input[type=checkbox]').checked, style: li.querySelector('[data-bbf=style]')?.value || 'fill', content: li.querySelector('[data-bbf=content]')?.value || 'icon'}));
        const draw = () => {
            const mobile = screen === 'mobile', r = R[document.querySelector('[data-bb-radius]:checked')?.value || 'full'];
            const qty = document.querySelector('[data-bb-qty]').checked, sticky = document.querySelector('[data-bb-sticky]').checked;
            const btns = rows().filter((b) => b.on).map((b) => {
                if (b.key === 'applepay') return `<span class="flex h-7 min-w-0 flex-1 items-center justify-center gap-0.5 bg-black text-white dark:bg-white dark:text-black" style="border-radius:${r}" lang="en">${APPLE}</span>`;
                const fill = b.style === 'fill';
                return `<span class="flex h-7 min-w-0 flex-1 items-center justify-center gap-1 overflow-hidden whitespace-nowrap px-0.5 text-[10px] font-semibold ${fill ? 'bg-slate-900 text-white dark:bg-white dark:text-slate-900' : 'border-2 border-slate-900 dark:border-white'}" style="border-radius:${r}">${b.content !== 'text' ? ICON[b.key] : ''}${b.content !== 'icon' ? `<span class="truncate">${LABEL[b.key]}</span>` : ''}</span>`;
            }).join('');
            const bar = `<div class="rounded-xl bg-white p-2 shadow-sm ring-1 ring-slate-200 dark:bg-slate-900 dark:ring-slate-800">
                <div class="flex items-center justify-between gap-2"><span><b class="text-sm">80.00</b> <s class="text-slate-400">100.00</s></span>${qty ? `<span class="flex h-6 items-center gap-2 border border-slate-300 px-2 font-bold dark:border-slate-700" style="border-radius:${r}" dir="ltr">− 1 +</span>` : ''}</div>
                <div class="mt-2 flex gap-1">${btns}</div></div>`;
            const docked = mobile && sticky;
            pv.style.maxWidth = mobile ? '16rem' : '';
            pv.querySelector('[data-bb-page]').classList.toggle('flex-col', mobile);
            pv.querySelector('[data-bb-img]').style.width = mobile ? '100%' : '45%';
            pv.querySelector('[data-bb-inline]').innerHTML = docked ? '' : `<div class="pt-1">${bar}</div>`;
            pv.querySelector('[data-bb-dock]').innerHTML = docked ? bar : '';
            pv.querySelector('[data-bb-dock]').hidden = !docked;
            pv.querySelector('[data-bb-bnav]').hidden = !mobile;
        };
        // يبقى «أضف» أو «اشترِ» ظاهرًا: إيقاف الاثنين يُرفض
        list.addEventListener('change', (e) => {
            const main = rows().filter((b) => b.key !== 'applepay' && b.on).length;
            if (e.target.matches('input[type=checkbox]') && !main) { e.target.checked = true; window.toast(@js(__('يبقى «أضف للسلة» أو «اشترِ الآن» ظاهرًا.')), 'warning'); }
        });
        list.addEventListener('click', (e) => {
            const mv = e.target.closest('[data-bb-move]');
            if (!mv) return;
            const li = mv.closest('li'), up = +mv.dataset.bbMove < 0, to = up ? li.previousElementSibling : li.nextElementSibling?.nextElementSibling;
            if (up && !to) return;
            list.insertBefore(li, to || null); draw();
        });
        document.querySelectorAll('[data-bb-screen]').forEach((b) => b.addEventListener('click', () => {
            screen = b.dataset.bbScreen;
            document.querySelectorAll('[data-bb-screen]').forEach((x) => { x.setAttribute('aria-pressed', x === b ? 'true' : 'false'); x.classList.toggle('chip-on', x === b); });
            draw();
        }));
        const form = document.getElementById('designForm');
        form.addEventListener('change', draw);
        // الأسماء تُبنى عند الإرسال بالترتيب الظاهر
        form.addEventListener('submit', () => [...list.children].forEach((li, i) => li.querySelectorAll('[data-bbf]').forEach((el) => el.name = `bb[buttons][${i}][${el.dataset.bbf}]`)));
        draw();
    })();
</script>
