{{-- خلفية المتجر والخط والأحجام للجهازين (TAS-2923). بلا اختيار تتبع «الألوان والخط»، مع معاينة فورية --}}
@php
    $L = \App\Services\StoreLook::class;
    $st = $design['style'];
    $fonts = \App\Support\CustomTheme::FONTS;
@endphp
<div class="grid gap-5 lg:grid-cols-2" id="panel-style" data-panel="style">
    <input type="hidden" name="style_form" value="1">
    <section class="card space-y-4" data-style-card>
        <div>
            <h2 class="text-base font-bold">{{ __('خلفية المتجر') }}</h2>
            <p class="mt-1 text-xs text-slate-500">{{ __('لون خلفية صفحات المتجر خلف البطاقات والأقسام، في الوضعين الفاتح والداكن.') }}</p>
            <div class="mt-2 space-y-1">
                @include('online-store-color-field', ['base' => 'style', 'key' => 'bg', 'value' => $st['bg'], 'label' => __('الوضع الفاتح'), 'default' => '#f8fafc', 'auto' => __('من «الألوان والخط»')])
                @include('online-store-color-field', ['base' => 'style', 'key' => 'bg_dark', 'value' => $st['bg_dark'], 'label' => __('الوضع الداكن'), 'default' => '#0a0a0a', 'auto' => __('من «الألوان والخط»')])
            </div>
        </div>
        <div>
            <label class="label" for="style-font">{{ __('نوع الخط') }}</label>
            <select id="style-font" name="style[font]" class="input" data-st="font">
                <option value="">{{ __('من «الألوان والخط»') }}</option>
                @foreach ($fonts as $k => [$name, $stack])<option value="{{ $k }}" data-stack="{{ $stack }}" @selected($st['font'] === $k)>{{ __($name) }}</option>@endforeach
                <option value="custom" data-stack="'StoreFont', {{ $fonts['cairo'][1] }}" @selected($st['font'] === 'custom')>{{ __('خط خاص (ملف ترفعه)') }}{{ $st['font_name'] ? ' — '.$st['font_name'] : '' }}</option>
            </select>
            {{-- الخط الخاص (TAS-3771): ملف خط تملك حق استخدامه، والحروف التي لا يغطيها تظهر بخط Cairo --}}
            <div class="mt-2 space-y-2 rounded-lg border border-dashed border-slate-300 p-3 dark:border-slate-600" data-st-custom @if ($st['font'] !== 'custom') hidden @endif>
                @if ($st['font_file'])
                    <style>@font-face{font-family:'StoreFont';src:url('{{ $store->fontUrl($st['font_file']) }}');font-display:swap}</style>
                    <p class="text-xs text-slate-600 dark:text-slate-300" data-st-font-file>{{ __('الملف الحالي') }}: <span dir="ltr">{{ basename($st['font_file']) }}</span></p>
                @endif
                <div class="grid gap-2 sm:grid-cols-2">
                    <label class="text-xs text-slate-500">{{ $st['font_file'] ? __('استبدال ملف الخط') : __('ملف الخط') }}
                        <input type="file" name="style[font_upload]" accept=".woff2,.woff,.ttf,.otf" class="input mt-0.5 !py-1.5 text-sm" data-st-font-upload></label>
                    <label class="text-xs text-slate-500">{{ __('اسم الخط (اختياري)') }}
                        <input name="style[font_name]" value="{{ $st['font_name'] }}" maxlength="40" class="input mt-0.5 !py-1.5 text-sm" dir="auto" placeholder="PingAR LT"></label>
                </div>
                <p class="text-xs text-slate-500">{{ __('الصيغ: woff2 (الأخف) أو woff أو ttf أو otf، حتى 3 ميغابايت. ارفع خطًا تملك ترخيص استخدامه على الويب.') }}</p>
            </div>
        </div>
        @foreach (['scale' => [$L::TEXT_SCALES, __('حجم النص'), __('كل نصوص المتجر وأزراره تكبر أو تصغر معًا.')], 'heading' => [$L::HEADING_SIZES, __('حجم عناوين الأقسام'), __('عناوين أقسام الرئيسية مثل «الأكثر مبيعًا».')], 'head_align' => [$L::HEAD_ALIGN, __('محاذاة عناوين الأقسام'), __('العنوان وعنوانه الفرعي في بداية السطر أو في وسطه.')], 'more_at' => [$L::MORE_PLACES, __('رابط «عرض الكل»'), __('بجانب عنوان القسم، أو تحته، أو زر بعد منتجات القسم.')], 'mode' => [$L::THEME_MODES, __('الوضع الفاتح والداكن'), __('«زر للتبديل» يُظهر زر القمر في الرأس والقائمة. الخيارات الأخرى تخفيه: حسب إعداد جهاز العميل، أو وضع ثابت.')], 'reveal' => [\App\Support\StoreMotion::REVEALS, __('ظهور الأقسام مع التمرير'), __('تظهر الأقسام بحركة هادئة حين تصل إليها الشاشة. ومن يطلب في جهازه تقليل الحركة يراها ثابتة.')], 'cursor' => [\App\Support\StoreMotion::CURSORS, __('المؤشر على سطح المكتب'), __('دائرة تتبع مؤشر الفأرة وتكبر فوق الأزرار والمنتجات. لا تظهر على الجوال واللمس.')], 'counter' => [\App\Support\StoreMotion::COUNTERS, __('عدّاد الأقسام'), __('رقم القسم الحالي من مجموع الأقسام على جانب الشاشة الواسعة، وكل نقطة فيه تنقل إلى قسمها.')]] as $k => [$list, $label, $hint])
            <fieldset>
                <legend class="label">{{ $label }}</legend>
                <div class="flex flex-wrap gap-2">@foreach ($list as $v => $l)<label class="chip"><input type="radio" name="style[{{ $k }}]" value="{{ $v }}" class="sr-only" @checked($st[$k] === $v) data-st="{{ $k }}">{{ __($l) }}</label>@endforeach</div>
                <p class="mt-1 text-xs text-slate-500">{{ $hint }}</p>
            </fieldset>
        @endforeach
    </section>
    <section class="card">
        <h2 class="text-base font-bold">{{ __('المعاينة') }}</h2>
        <div class="mt-3 grid gap-3" aria-hidden="true">
            @foreach (['light', 'dark'] as $mode)
                <div @class(['rounded-xl border p-4', 'border-slate-200 bg-slate-50 text-slate-800' => $mode === 'light', 'border-slate-700 bg-slate-950 text-slate-100' => $mode === 'dark']) data-st-pv="{{ $mode }}">
                    <div class="flex items-end justify-between gap-2" data-st-head>
                        <div><div class="font-bold" data-st-h>{{ __('الأكثر مبيعًا') }}</div><div class="text-xs opacity-60">{{ __('عروض بأسعار مخفضة') }}</div></div>
                        <span class="text-xs opacity-60" data-st-more>{{ __('عرض الكل') }}</span>
                    </div>
                    <div class="mt-2 grid grid-cols-2 gap-2">
                        @for ($i = 0; $i < 2; $i++)
                            <div @class(['rounded-xl border p-2', 'border-slate-200 bg-white' => $mode === 'light', 'border-slate-800 bg-slate-900' => $mode === 'dark'])>
                                <div class="aspect-[4/3] rounded-lg bg-slate-200/70 dark:bg-slate-800"></div>
                                <div class="mt-1.5" data-st-t>{{ __('قميص قطني') }}</div>
                                <div class="font-bold" data-st-t>89.00</div>
                            </div>
                        @endfor
                    </div>
                    <div class="mt-2 text-center text-xs" data-st-more-bottom hidden><span class="inline-block rounded-full border border-current px-3 py-1 opacity-70">{{ __('عرض الكل') }}</span></div>
                </div>
            @endforeach
        </div>
    </section>
</div>
<script>
    (() => {
        const card = document.querySelector('[data-style-card]'); if (!card) return;
        const PX = @js($L::TEXT_PX), REM = @js($L::HEADING_REM);
        const col = k => { const on = card.querySelector(`[name="style[${k}_on]"]`); return on.checked ? card.querySelector(`[name="style[${k}]"]`).value : null; };
        const draw = () => {
            const font = card.querySelector('[data-st="font"]').selectedOptions[0].dataset.stack || '';
            const scale = PX[card.querySelector('[data-st="scale"]:checked')?.value || 'md'] / 16, h = REM[card.querySelector('[data-st="heading"]:checked')?.value || 'md'];
            [['light', 'bg'], ['dark', 'bg_dark']].forEach(([m, k]) => {
                const box = document.querySelector(`[data-st-pv="${m}"]`);
                box.style.backgroundColor = col(k) || ''; box.style.fontFamily = font;
                box.querySelector('[data-st-h]').style.fontSize = (h * scale) + 'rem';
                // محاذاة العنوان ومكان «عرض الكل»
                const mid = card.querySelector('[data-st="head_align"]:checked')?.value === 'center', at = card.querySelector('[data-st="more_at"]:checked')?.value || 'side';
                const head = box.querySelector('[data-st-head]');
                head.style.flexDirection = mid || at === 'under' ? 'column' : ''; head.style.alignItems = mid ? 'center' : (at === 'under' ? 'flex-start' : '');
                head.style.textAlign = mid ? 'center' : ''; head.style.gap = mid || at === 'under' ? '0.25rem' : '';
                box.querySelector('[data-st-more]').hidden = at === 'bottom'; box.querySelector('[data-st-more-bottom]').hidden = at !== 'bottom';
                box.querySelectorAll('[data-st-t]').forEach(t => t.style.fontSize = (0.875 * scale) + 'rem');
            });
        };
        // الخط الخاص (TAS-3771): حقوله تظهر باختياره، والملف المختار يُعاين قبل الحفظ
        const fontSel = card.querySelector('[data-st="font"]'), custom = card.querySelector('[data-st-custom]');
        fontSel.addEventListener('change', () => custom.hidden = fontSel.value !== 'custom');
        card.querySelector('[data-st-font-upload]').addEventListener('change', async e => {
            const f = e.target.files[0]; if (!f) return;
            try { const face = new FontFace('StoreFont', await f.arrayBuffer()); await face.load(); document.fonts.add(face); } catch (_) { window.toast?.(@js(__('ملف الخط غير صالح. الصيغ المقبولة: woff2، woff، ttf، otf.')), 'error'); }
            draw();
        });
        card.addEventListener('input', draw); card.addEventListener('change', draw); draw();
    })();
</script>
