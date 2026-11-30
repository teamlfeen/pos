@php
    $T = \App\Support\CustomTheme::class;
    $fonts = $T::FONTS;
    $labels = $T::tokenLabels();
    $modes = ['light' => __('الوضع الفاتح'), 'dark' => __('الوضع الداكن')];
    $presets = collect($T::PRESETS)->map(fn ($p) => [
        'name' => __($p['name']),
        'light' => $T::resolve($p['light'], 'light'), 'dark' => $T::resolve($p['dark'], 'dark'),
        // القيم المحددة في القالب، والباقي تلقائي
        'set' => ['light' => $p['light'], 'dark' => $p['dark']],
    ]);
    $val = fn ($mode, $key) => old("$mode.$key", $theme[$mode][$key]);
@endphp
<x-layouts.app :title="__('تخصيص المظهر')">
    <x-slot:subtitle>{{ __('ألوان النظام وخطه في لوحة التحكم ونقطة البيع وصفحة الدخول على نطاق متجرك، ولا يتغير شيء في الفواتير المطبوعة ولا عند المنشآت الأخرى.') }}</x-slot:subtitle>
    <x-slot:actions>
        <a href="{{ route('appearance.export') }}" class="btn btn-ghost" download>{{ __('تصدير القالب') }}</a>
        <button type="button" class="btn btn-ghost" onclick="openForm('dlg-theme-import')">{{ __('استيراد قالب') }}</button>
    </x-slot:actions>

    <form method="POST" action="{{ route('appearance.update') }}" id="appearanceForm" class="grid gap-6 xl:grid-cols-[1fr_26rem]" data-preview-url="{{ route('appearance.preview') }}">
        @csrf @method('PUT')
        <div class="min-w-0 space-y-6">
            <section class="card !p-4">
                <h2 class="font-bold">{{ __('قوالب جاهزة') }}</h2>
                <p class="mt-1 text-sm text-slate-500">{{ __('اختر قالبًا ثم عدّل ما تريد من ألوانه، ولا يُحفظ شيء قبل الضغط على «حفظ».') }}</p>
                <div class="mt-4 grid grid-cols-2 gap-3 sm:grid-cols-4" role="radiogroup" aria-label="{{ __('قوالب جاهزة') }}">
                    @foreach ($presets as $key => $p)
                        <button type="button" data-preset="{{ $key }}" class="theme-preset" aria-pressed="false">
                            <span class="flex h-14 overflow-hidden rounded-lg" aria-hidden="true">
                                @foreach (['light', 'dark'] as $m)
                                    @php $c = $p[$m]; @endphp
                                    <span class="flex flex-1" style="background: {{ $c['background'] }}">
                                        <span class="w-3 shrink-0" style="background: {{ $c['sidebar'] }}; border-inline-end: 1px solid {{ $c['border'] }}"></span>
                                        <span class="m-1.5 flex flex-1 flex-col justify-between rounded p-1" style="background: {{ $c['surface'] }}; border: 1px solid {{ $c['border'] }}">
                                            <span class="h-1 w-3/4 rounded-full" style="background: {{ $c['text'] }}"></span>
                                            <span class="h-1.5 w-1/2 rounded-full" style="background: {{ $c['primary'] }}"></span>
                                        </span>
                                    </span>
                                @endforeach
                            </span>
                            <span class="mt-1.5 block text-sm font-medium">{{ $p['name'] }}</span>
                        </button>
                    @endforeach
                </div>
            </section>

            <section class="card !p-4">
                <h2 class="font-bold">{{ __('الألوان') }}</h2>
                <p class="mt-1 text-sm leading-6 text-slate-500">{{ __('الأساسي والخلفية إجباريان. والرمز «تلقائي» يحسبه النظام من الخلفية والسطح بتباين مقروء، فيكفي غالبًا اختيار الأساسي والخلفية والسطح. ولون النص فوق الأزرار يُختار تلقائيًا.') }}</p>
                <div class="mt-4 grid gap-4 lg:grid-cols-2">
                    @foreach ($modes as $mode => $modeLabel)
                        <fieldset class="rounded-xl border border-slate-200 p-3 dark:border-slate-700">
                            <legend class="px-1 text-sm font-semibold">{{ $modeLabel }}</legend>
                            <div class="divide-y divide-slate-100 dark:divide-slate-800">
                                @foreach ($labels as $key => [$keyLabel, $keyHint])
                                    @php $required = in_array($key, $T::REQUIRED, true); $auto = ! $required && $val($mode, $key) === null; @endphp
                                    <div class="flex items-center gap-3 py-2" data-token="{{ $mode }}.{{ $key }}">
                                        <input type="color" id="c-{{ $mode }}-{{ $key }}" name="{{ $mode }}[{{ $key }}]" value="{{ $val($mode, $key) ?? $resolved[$mode][$key] }}" @disabled($auto) @required($required)
                                            class="h-9 w-12 shrink-0 cursor-pointer rounded-lg border border-slate-300 bg-white p-0.5 disabled:cursor-default disabled:opacity-60 dark:border-slate-700 dark:bg-slate-950">
                                        <label for="c-{{ $mode }}-{{ $key }}" class="min-w-0 flex-1 text-sm">
                                            <span class="block font-medium">{{ $keyLabel }}</span>
                                            <span class="block truncate text-xs text-slate-500" title="{{ $keyHint }}">{{ $keyHint }}</span>
                                        </label>
                                        <span class="shrink-0 font-mono text-xs text-slate-500" dir="ltr" data-hex></span>
                                        @unless ($required)
                                            <label class="flex shrink-0 cursor-pointer items-center gap-1 text-xs text-slate-600 dark:text-slate-300">
                                                <input type="checkbox" data-auto="c-{{ $mode }}-{{ $key }}" @checked($auto)> {{ __('تلقائي') }}
                                            </label>
                                        @endunless
                                    </div>
                                @endforeach
                            </div>
                        </fieldset>
                    @endforeach
                </div>
                @foreach (['light', 'dark'] as $mode)
                    @foreach ($labels as $key => $x)
                        @error("$mode.$key")<p class="mt-2 text-sm text-rose-600 dark:text-rose-400">{{ $message }}</p>@enderror
                    @endforeach
                @endforeach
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

            <details class="card !p-4" @if ($errors->has('css') || trim($theme['css']) !== '') open @endif>
                <summary class="cursor-pointer font-bold">{{ __('CSS متقدم (اختياري)') }}</summary>
                <p class="mt-2 text-sm leading-6 text-slate-500">{{ __('لمن يعرف CSS: يُضاف بعد أنماط النظام فيغلبها. استعمل المحدد .dark لقواعد الوضع الداكن. ولا يُقبل JavaScript ولا @import ولا الروابط الخارجية في url()، والحد :n حرف.', ['n' => number_format($T::MAX_CSS)]) }}</p>
                <textarea id="a-css" name="css" rows="10" dir="ltr" spellcheck="false" maxlength="{{ $T::MAX_CSS }}" @class(['input mt-3 font-mono text-xs leading-5', '!border-rose-500' => $errors->has('css')]) placeholder=".btn-primary { border-radius: 8px; }&#10;.dark .card { border-color: #333; }">{{ old('css', $theme['css']) }}</textarea>
                @if ($errors->has('css'))
                    <ul class="mt-2 list-disc space-y-0.5 ps-5 text-sm text-rose-600 dark:text-rose-400">
                        @foreach ($errors->get('css') as $e)<li>{{ $e }}</li>@endforeach
                    </ul>
                @endif
                <p class="mt-3 text-xs text-slate-500">{{ __('متغيرات يمكن استعمالها:') }} <span class="font-mono" dir="ltr">--color-brand-600, --color-on-brand, --color-white, --color-slate-50 … 950, --font-sans</span></p>
            </details>
        </div>

        <aside class="min-w-0 space-y-4 xl:sticky xl:top-[calc(var(--stick2,0px)+1rem)] xl:self-start">
            <div class="card !p-4">
                <div class="mb-3 flex items-center justify-between gap-2">
                    <h2 class="font-bold">{{ __('معاينة حية') }}</h2>
                    <label class="flex cursor-pointer items-center gap-1.5 text-xs text-slate-600 dark:text-slate-300">
                        <input type="checkbox" id="livePage" checked> {{ __('على الصفحة كلها') }}
                    </label>
                </div>
                <div class="space-y-3">
                    @foreach ($modes as $mode => $modeLabel)
                        {{-- ألوان من متغيرات --t-* يضبطها السكربت من رموز الوضع، فتظهر المعاينتان معًا مهما كان وضع الصفحة --}}
                        <div data-preview="{{ $mode }}" class="theme-mock" role="img" aria-label="{{ __('معاينة :mode', ['mode' => $modeLabel]) }}">
                            <div class="flex h-full">
                                <div class="tm-side">
                                    <div class="mb-2 text-[11px] font-bold">{{ $modeLabel }}</div>
                                    <div class="tm-nav tm-nav-on">{{ __('الرئيسية') }}</div>
                                    <div class="tm-nav">{{ __('نقطة البيع') }}</div>
                                    <div class="tm-nav">{{ __('الأصناف') }}</div>
                                    <div class="tm-nav tm-muted-side">{{ __('التقارير') }}</div>
                                </div>
                                <div class="min-w-0 flex-1">
                                    <div class="tm-top"><span class="font-semibold">{{ __('لوحة التحكم') }}</span><span class="tm-pill">{{ __('الفرع الرئيسي') }}</span></div>
                                    <div class="space-y-2 p-2.5">
                                        <div class="tm-card">
                                            <div class="tm-muted text-[10px]">{{ __('صافي المبيعات') }}</div>
                                            <div class="font-bold tabular-nums">12,480.00</div>
                                        </div>
                                        <div class="tm-card !p-0">
                                            <div class="tm-th"><span>{{ __('الفاتورة') }}</span><span>{{ __('المبلغ') }}</span></div>
                                            <div class="tm-td"><span>INV-1024</span><span class="tabular-nums">250.00</span></div>
                                            <div class="tm-td"><span>INV-1025</span><span class="tabular-nums">97.50</span></div>
                                        </div>
                                        <div class="flex items-center gap-1.5">
                                            <span class="tm-input">{{ __('بحث عن صنف') }}</span>
                                            <span class="tm-btn">{{ __('الدفع') }}</span>
                                            <span class="tm-ghost">{{ __('تعليق') }}</span>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    @endforeach
                </div>
                <ul id="contrastWarnings" class="mt-3 hidden list-disc space-y-1 rounded-xl bg-amber-50 py-2 pe-3 ps-7 text-xs leading-5 text-amber-800 dark:bg-amber-950 dark:text-amber-200"></ul>
            </div>
            <div class="flex flex-wrap gap-2">
                <button class="btn btn-primary flex-1">{{ __('حفظ') }}</button>
                @if ($customized)
                    <button type="submit" form="appearanceReset" class="btn btn-ghost">{{ __('استعادة الافتراضي') }}</button>
                @endif
            </div>
            <details class="card !p-4 text-sm leading-6 text-slate-600 dark:text-slate-300">
                <summary class="cursor-pointer font-bold text-slate-900 dark:text-slate-100">{{ __('التعديل بالذكاء الاصطناعي') }}</summary>
                <p class="mt-2">{{ __('صدّر القالب، وأرسل الملف إلى ChatGPT أو Claude مع طلبك (مثل: «اجعله بألوان القهوة مع شريط جانبي داكن»)، ثم الصق الرد في «استيراد قالب». والملف يشرح كل رمز، والنظام يرفض أي قيمة غير صالحة.') }}</p>
            </details>
            <details class="card !p-4 text-sm leading-6 text-slate-600 dark:text-slate-300">
                <summary class="cursor-pointer font-bold text-slate-900 dark:text-slate-100">{{ __('إذا تعطلت الواجهة') }}</summary>
                <p class="mt-2">{{ __('أضف ?nocss=1 إلى أي رابط في النظام ليُعطَّل التخصيص في جلستك حتى تصلحه، ثم ?nocss=0 أو زر «إعادة التفعيل» ليعود.') }}</p>
                <a href="{{ route('appearance.index', ['nocss' => 1]) }}" class="mt-2 inline-block font-medium underline" dir="ltr">{{ route('appearance.index', ['nocss' => 1], false) }}</a>
            </details>
        </aside>
    </form>
    <form method="POST" action="{{ route('appearance.reset') }}" id="appearanceReset" class="hidden" onsubmit="return confirm(@js(__('إعادة المظهر الافتراضي وحذف التخصيص كله، ومنه كود CSS؟')))">@csrf @method('DELETE')</form>

    <x-form-dialog id="dlg-theme-import" :label="__('قالب')" :action="route('appearance.import')" multipart wide :hint="__('ملف JSON صدّرته من هذه الصفحة أو عدّله ChatGPT أو Claude. يُستبدل به التخصيص الحالي كله.')">
        <div class="sm:col-span-2">
            <label class="label" for="ti-file">{{ __('ملف القالب') }}</label>
            <input type="file" id="ti-file" name="file" accept=".json,application/json,text/plain" class="input">
        </div>
        <div class="sm:col-span-2">
            <label class="label" for="ti-json">{{ __('أو الصق نص القالب') }}</label>
            <textarea id="ti-json" name="json" rows="9" dir="ltr" spellcheck="false" class="input font-mono text-xs leading-5" placeholder='{ "theme": { "light": { "primary": "#0f766e", "background": "#f5f7f6" }, "dark": { … } } }'>{{ old('json') }}</textarea>
        </div>
        @if ($errors->has('import') || $errors->has('file') || $errors->has('json'))
            <ul class="list-disc space-y-0.5 ps-5 text-sm text-rose-600 sm:col-span-2 dark:text-rose-400">
                @foreach ([...$errors->get('import'), ...$errors->get('file'), ...$errors->get('json')] as $e)<li>{{ $e }}</li>@endforeach
            </ul>
        @endif
    </x-form-dialog>

    <script>
        (() => {
            const form = document.getElementById('appearanceForm');
            const presets = {{ \Illuminate\Support\Js::from($presets) }};
            const importDlg = document.getElementById('dlg-theme-import');
            importDlg.querySelector('[data-title]').textContent = @js(__('استيراد قالب'));
            importDlg.querySelector('.btn-primary').textContent = @js(__('استيراد'));

            const inputs = [...form.querySelectorAll('input[type=color]')];
            const autoBox = (input) => form.querySelector(`[data-auto="${input.id}"]`);
            const payload = () => {
                const data = {font: form.font.value, light: {}, dark: {}};
                inputs.forEach((i) => { const [, mode, key] = i.id.split('-'); data[mode][key] = i.disabled ? null : i.value; });
                return data;
            };

            // متغيرات المعاينة المصغرة من رموز الوضع
            const paintMock = (mode, t) => {
                const box = form.querySelector(`[data-preview="${mode}"]`);
                Object.entries({bg: t.background, surface: t.surface, side: t.sidebar, border: t.border, text: t.text, muted: t.muted, primary: t.primary, 'on-primary': t.on_primary,
                    'side-text': t.side_text, 'side-muted': t.side_muted, 'side-primary': t.side_primary, 'side-on-primary': t.side_on_primary, 'side-hover': t.side_hover})
                    .forEach(([k, v]) => box.style.setProperty(`--t-${k}`, v));
                box.style.fontFamily = `'SaudiRiyal', ${form.font.selectedOptions[0].dataset.stack}`;
            };

            let timer, seq = 0, last = null;
            const livePage = document.getElementById('livePage');
            const applyPage = () => {
                let style = document.getElementById('theme-live');
                if (!livePage.checked || last === null) { style?.remove(); document.getElementById('est-custom-css')?.removeAttribute('media'); return; }
                if (!style) { style = document.createElement('style'); style.id = 'theme-live'; document.head.append(style); }
                // أثناء المعاينة يُعطَّل التخصيص المحفوظ ويُطبَّق ما في النموذج
                document.getElementById('est-custom-css')?.setAttribute('media', 'not all');
                style.textContent = last.css;
            };
            const refresh = async () => {
                const mine = ++seq;
                try {
                    const res = await fetch(form.dataset.previewUrl, {method: 'POST', headers: {'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': form._token.value}, body: JSON.stringify(payload())});
                    if (!res.ok || mine !== seq) return;
                    last = await res.json();
                } catch { return; }
                for (const mode of ['light', 'dark']) {
                    paintMock(mode, last.modes[mode]);
                    // الرمز التلقائي يعرض قيمته المحسوبة
                    inputs.filter((i) => i.id.startsWith(`c-${mode}-`)).forEach((i) => {
                        const key = i.id.split('-')[2];
                        if (i.disabled) i.value = last.modes[mode][key];
                        i.closest('[data-token]').querySelector('[data-hex]').textContent = i.value;
                    });
                }
                const list = document.getElementById('contrastWarnings');
                list.replaceChildren(...last.warnings.map((w) => Object.assign(document.createElement('li'), {textContent: w})));
                list.classList.toggle('hidden', !last.warnings.length);
                applyPage();
            };
            const schedule = () => { clearTimeout(timer); timer = setTimeout(refresh, 120); };

            form.addEventListener('input', schedule);
            form.addEventListener('change', (e) => {
                if (e.target.dataset.auto) document.getElementById(e.target.dataset.auto).disabled = e.target.checked;
                if (e.target === livePage) return applyPage();
                markPreset(null);
                schedule();
            });

            const markPreset = (key) => form.querySelectorAll('[data-preset]').forEach((b) => b.setAttribute('aria-pressed', b.dataset.preset === key ? 'true' : 'false'));
            form.querySelectorAll('[data-preset]').forEach((b) => b.addEventListener('click', () => {
                const p = presets[b.dataset.preset];
                inputs.forEach((i) => {
                    const [, mode, key] = i.id.split('-');
                    const v = p.set[mode][key] ?? null;
                    const box = autoBox(i);
                    if (box) { box.checked = v === null; i.disabled = v === null; }
                    i.value = v ?? p[mode][key];
                });
                markPreset(b.dataset.preset);
                refresh();
            }));
            refresh();
        })();
    </script>
</x-layouts.app>
