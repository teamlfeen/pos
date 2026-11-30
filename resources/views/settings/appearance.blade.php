@php
    $defaults = \App\Support\CustomTheme::DEFAULTS;
    $fonts = \App\Support\CustomTheme::FONTS;
    $modes = ['light' => __('الوضع الفاتح'), 'dark' => __('الوضع الداكن')];
@endphp
<x-layouts.app :title="__('تخصيص المظهر')">
    <x-slot:subtitle>{{ __('ألوان النظام وخطه في لوحة التحكم ونقطة البيع لمنشأتك فقط، ولا يتغير شيء في الفواتير المطبوعة ولا عند المنشآت الأخرى.') }}</x-slot:subtitle>

    <form method="POST" action="{{ route('appearance.update') }}" id="appearanceForm" class="grid gap-6 xl:grid-cols-[1fr_22rem]">
        @csrf @method('PUT')
        <div class="space-y-6">
            <section class="card !p-4">
                <h2 class="font-bold">{{ __('الألوان') }}</h2>
                <p class="mt-1 text-sm text-slate-500">{{ __('اللون الأساسي للأزرار الرئيسية والعناصر المختارة، ولون خلفية الصفحات. ولون النص فوق الأزرار يُختار تلقائيًا (أسود أو أبيض) ليبقى واضحًا.') }}</p>
                <div class="mt-4 grid gap-4 sm:grid-cols-2">
                    @foreach ($modes as $mode => $modeLabel)
                        <fieldset class="rounded-xl border border-slate-200 p-3 dark:border-slate-700">
                            <legend class="px-1 text-sm font-semibold">{{ $modeLabel }}</legend>
                            @foreach (['primary' => __('اللون الأساسي'), 'background' => __('لون الخلفية')] as $key => $keyLabel)
                                <div class="mt-2 flex items-center gap-3">
                                    <input type="color" id="c-{{ $mode }}-{{ $key }}" name="{{ $mode }}[{{ $key }}]" required value="{{ old("$mode.$key", $theme[$mode][$key]) }}" data-default="{{ $defaults[$mode][$key] }}" class="h-10 w-14 shrink-0 cursor-pointer rounded-lg border border-slate-300 bg-white p-1 dark:border-slate-700 dark:bg-slate-950">
                                    <label for="c-{{ $mode }}-{{ $key }}" class="min-w-0 flex-1 text-sm">
                                        <span class="block font-medium">{{ $keyLabel }}</span>
                                        <span class="font-mono text-xs text-slate-500" dir="ltr" data-hex>{{ old("$mode.$key", $theme[$mode][$key]) }}</span>
                                    </label>
                                    <button type="button" class="btn btn-ghost !px-3 !py-1 text-xs" data-reset-color="c-{{ $mode }}-{{ $key }}">{{ __('الافتراضي') }}</button>
                                </div>
                            @endforeach
                        </fieldset>
                    @endforeach
                </div>
            </section>

            <section class="card !p-4">
                <label class="font-bold" for="a-font">{{ __('الخط') }}</label>
                <p class="mt-1 text-sm text-slate-500">{{ __('خط Cairo مضمّن في النظام. والخطوط الأخرى من خطوط الجهاز، فقد يختلف شكلها قليلًا بين الأجهزة.') }}</p>
                <select id="a-font" name="font" required class="input mt-3 sm:max-w-xs">
                    @foreach ($fonts as $key => [$label, $stack])
                        <option value="{{ $key }}" data-stack="{{ $stack }}" @selected(old('font', $theme['font']) === $key)>{{ __($label) }}</option>
                    @endforeach
                </select>
            </section>

            <section class="card !p-4">
                <label class="font-bold" for="a-css">{{ __('CSS متقدم (اختياري)') }}</label>
                <p class="mt-1 text-sm leading-6 text-slate-500">{{ __('لمن يعرف CSS: يُضاف بعد أنماط النظام فيغلبها. استعمل المحدد .dark لقواعد الوضع الداكن. ولا يُقبل JavaScript ولا @import ولا الروابط الخارجية في url()، والحد :n حرف.', ['n' => number_format(\App\Support\CustomTheme::MAX_CSS)]) }}</p>
                <textarea id="a-css" name="css" rows="12" dir="ltr" spellcheck="false" maxlength="{{ \App\Support\CustomTheme::MAX_CSS }}" @class(['input mt-3 font-mono text-xs leading-5', '!border-rose-500' => $errors->has('css')]) placeholder=".btn-primary { border-radius: 8px; }&#10;.dark .card { border-color: #333; }">{{ old('css', $theme['css']) }}</textarea>
                @if ($errors->has('css'))
                    <ul class="mt-2 list-disc space-y-0.5 ps-5 text-sm text-rose-600 dark:text-rose-400">
                        @foreach ($errors->get('css') as $e)<li>{{ $e }}</li>@endforeach
                    </ul>
                @endif
                <details class="mt-3 text-sm text-slate-600 dark:text-slate-300">
                    <summary class="cursor-pointer font-medium">{{ __('متغيرات يمكن استعمالها') }}</summary>
                    <ul class="mt-2 space-y-1 font-mono text-xs" dir="ltr">
                        <li>--color-brand-600 / --color-brand-700 / --color-on-brand</li>
                        <li>--color-slate-50 … --color-slate-950</li>
                        <li>--font-sans</li>
                    </ul>
                </details>
            </section>
        </div>

        <aside class="space-y-4 xl:sticky xl:top-4 xl:self-start">
            <div class="card !p-4">
                <h2 class="mb-3 font-bold">{{ __('معاينة') }}</h2>
                <div class="space-y-3">
                    @foreach ($modes as $mode => $modeLabel)
                        {{-- ألوان ثابتة لا تتبع وضع الصفحة، لتظهر المعاينتان معًا --}}
                        <div data-preview="{{ $mode }}" class="rounded-xl p-3" style="border:1px solid {{ $mode === 'light' ? '#e4e4e7' : '#3f3f46' }}">
                            <div class="mb-2 text-xs font-semibold" style="color: {{ $mode === 'light' ? '#71717a' : '#a1a1aa' }}">{{ $modeLabel }}</div>
                            <div class="rounded-lg p-3" data-card style="background: {{ $mode === 'light' ? '#ffffff' : '#18181b' }}; color: {{ $mode === 'light' ? '#27272a' : '#f4f4f5' }}">
                                <div class="font-bold">{{ __('فاتورة مبيعات') }} <span class="tabular-nums">1,250.00</span></div>
                                <div class="mt-1 text-xs opacity-70">{{ __('نص تجريبي بالخط المختار') }}</div>
                                <div class="mt-3 flex gap-2">
                                    <span data-btn class="rounded-full px-3 py-1 text-sm font-medium">{{ __('الدفع') }}</span>
                                    <span class="rounded-full px-3 py-1 text-sm" style="border:1px solid {{ $mode === 'light' ? '#e4e4e7' : '#3f3f46' }}">{{ __('تعليق') }}</span>
                                </div>
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>
            <div class="card !p-4 text-sm leading-6 text-slate-600 dark:text-slate-300">
                <h2 class="mb-1 font-bold text-slate-900 dark:text-slate-100">{{ __('إذا تعطلت الواجهة') }}</h2>
                <p>{{ __('أضف ?nocss=1 إلى أي رابط في النظام ليُعطَّل التخصيص في جلستك حتى تصلحه، ثم ?nocss=0 أو زر «إعادة التفعيل» ليعود.') }}</p>
                <a href="{{ route('appearance.index', ['nocss' => 1]) }}" class="mt-2 inline-block font-medium underline" dir="ltr">{{ route('appearance.index', ['nocss' => 1], false) }}</a>
            </div>
            <div class="flex flex-wrap gap-2">
                <button class="btn btn-primary flex-1">{{ __('حفظ') }}</button>
                @if ($customized)
                    <button type="submit" form="appearanceReset" class="btn btn-ghost">{{ __('استعادة الافتراضي') }}</button>
                @endif
            </div>
        </aside>
    </form>
    <form method="POST" action="{{ route('appearance.reset') }}" id="appearanceReset" class="hidden" onsubmit="return confirm(@js(__('إعادة المظهر الافتراضي وحذف التخصيص كله، ومنه كود CSS؟')))">@csrf @method('DELETE')</form>

    <script>
        (() => {
            const form = document.getElementById('appearanceForm');
            const lum = (hex) => [1, 3, 5].map((i) => parseInt(hex.substr(i, 2), 16) / 255)
                .map((v) => (v <= 0.03928 ? v / 12.92 : ((v + 0.055) / 1.055) ** 2.4))
                .reduce((s, v, i) => s + v * [0.2126, 0.7152, 0.0722][i], 0);
            const paint = () => {
                const stack = form.font.selectedOptions[0].dataset.stack;
                for (const mode of ['light', 'dark']) {
                    const p = form.elements[`${mode}[primary]`].value, bg = form.elements[`${mode}[background]`].value;
                    const box = form.querySelector(`[data-preview="${mode}"]`);
                    box.style.background = bg;
                    box.style.fontFamily = `'SaudiRiyal', ${stack}`;
                    const btn = box.querySelector('[data-btn]');
                    btn.style.background = p;
                    btn.style.color = lum(p) > 0.45 ? '#09090b' : '#ffffff';
                }
                form.querySelectorAll('input[type=color]').forEach((i) => { i.closest('div').querySelector('[data-hex]').textContent = i.value; });
            };
            form.addEventListener('input', paint);
            form.addEventListener('change', paint);
            form.querySelectorAll('[data-reset-color]').forEach((b) => b.addEventListener('click', () => {
                const i = document.getElementById(b.dataset.resetColor);
                i.value = i.dataset.default;
                paint();
            }));
            paint();
        })();
    </script>
</x-layouts.app>
