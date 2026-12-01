@php
    $D = \App\Wallet\CardDesign::class;
    $tpl = old('template', $design['template']);
    $fields = old('fields', $design['fields']);
    $custom = [
        'bg' => old('bg', $design['bg'] ?? $colors['bg']),
        'fg' => old('fg', $design['fg'] ?? $colors['fg']),
        'label' => old('label', $design['label'] ?? $colors['label']),
    ];
    $strip = old('strip', $design['strip']);
    $money = fn ($v) => number_format((float) $v, 2);
    $qr = \App\Support\Barcode::qrSvg($sample['code'], 96);
    $dir = \App\Support\Locales::dir();
@endphp
<x-layouts.app :title="__('تصميم بطاقة العميل')">
    <x-slot:subtitle>{{ __('شكل بطاقة العميل في Apple Wallet وGoogle Wallet وفي صفحتها العامة. التصميم الجديد يصل إلى البطاقات المضافة إلى المحافظ تلقائيًا.') }}</x-slot:subtitle>
    <x-slot:actions>
        <a href="{{ route('loyalty.index') }}" class="btn btn-ghost">{{ __('برنامج الولاء') }}</a>
    </x-slot:actions>

    @unless ($enabled)
        <div class="mb-4 rounded-xl border border-amber-200 bg-amber-50 p-3 text-sm text-amber-800 dark:border-amber-900 dark:bg-amber-950/50 dark:text-amber-200">{{ __('برنامج الولاء موقوف، فلا تظهر النقاط وقيمتها على البطاقة حتى تفعّله.') }}</div>
    @endunless

    <form method="POST" action="{{ route('loyalty.card.update') }}" enctype="multipart/form-data" id="cardForm" class="grid items-start gap-6 lg:grid-cols-5">
        @csrf @method('PUT')
        <div class="space-y-6 lg:col-span-3">
            {{-- القوالب الجاهزة --}}
            <section class="card space-y-3">
                <div class="font-bold">{{ __('القالب') }}</div>
                <div class="grid grid-cols-2 gap-2 sm:grid-cols-3">
                    @foreach ($D::TEMPLATES as $key => $t)
                        @php $p = $palettes[$key] ?? $custom; @endphp
                        <label class="cursor-pointer">
                            <input type="radio" name="template" value="{{ $key }}" required class="peer sr-only" @checked($tpl === $key)>
                            <span class="flex items-center gap-2 rounded-xl border border-slate-200 p-2 text-sm peer-checked:border-brand-600 peer-checked:ring-2 peer-checked:ring-brand-100 peer-focus-visible:ring-2 dark:border-slate-700">
                                <span class="flex h-9 w-14 shrink-0 flex-col justify-end gap-0.5 rounded-lg p-1.5" data-swatch="{{ $key }}" style="background: {{ $p['bg'] }}; box-shadow: inset 0 0 0 1px rgb(0 0 0 / .08)">
                                    <span class="block h-1 w-6 rounded" style="background: {{ $p['label'] }}"></span>
                                    <span class="block h-1.5 w-9 rounded" style="background: {{ $p['fg'] }}"></span>
                                </span>
                                <span class="min-w-0 font-medium leading-tight">{{ __($t['name']) }}</span>
                            </span>
                        </label>
                    @endforeach
                </div>
                <div id="customColors" @class(['grid gap-3 border-t border-slate-200 pt-3 sm:grid-cols-3 dark:border-slate-800', 'hidden' => $tpl !== 'custom'])>
                    @foreach (['bg' => __('لون الخلفية'), 'fg' => __('لون النص'), 'label' => __('لون التسميات')] as $k => $l)
                        <label class="flex items-center gap-2 text-sm">
                            <input type="color" name="{{ $k }}" value="{{ $custom[$k] }}" class="h-9 w-12 shrink-0 cursor-pointer rounded-lg border border-slate-300 bg-white p-0.5 dark:border-slate-700 dark:bg-slate-950">
                            <span class="font-medium">{{ $l }}</span>
                        </label>
                    @endforeach
                    <p id="contrastWarn" class="hidden text-xs text-amber-700 sm:col-span-3 dark:text-amber-300">{{ __('بعض الألوان غير مقروءة على الخلفية، فسيُستخدم بدلها لون تلقائي.') }}</p>
                </div>
            </section>

            {{-- الشعار والشريط --}}
            <section class="card space-y-4">
                <div class="font-bold">{{ __('الشعار والشريط') }}</div>
                <div>
                    <label class="label" for="logo_file">{{ __('شعار البطاقة') }}</label>
                    <input type="file" id="logo_file" name="logo_file" accept="image/png,image/jpeg,image/webp" class="input">
                    <p class="mt-1 text-xs text-slate-500">{{ $design['logo'] ? __('للبطاقة شعار خاص بها.') : __('بلا شعار خاص يُستخدم شعار المنشأة.') }} {{ __('PNG بخلفية شفافة أفضل.') }}</p>
                    @if ($design['logo'])
                        <label class="mt-2 inline-flex items-center gap-2 text-sm"><input type="checkbox" name="remove_logo" value="1"> {{ __('حذف الشعار الخاص والرجوع إلى شعار المنشأة') }}</label>
                    @endif
                </div>
                <div>
                    <div class="label">{{ __('الشريط') }}</div>
                    <div class="flex flex-wrap gap-2">
                        @foreach ($D::STRIPS as $k => $l)
                            <label class="cursor-pointer"><input type="radio" name="strip" value="{{ $k }}" required class="peer sr-only" @checked($strip === $k)><span class="chip peer-checked:border-brand-600 peer-checked:bg-brand-600 peer-checked:font-semibold peer-checked:text-on-brand peer-focus-visible:ring-2 peer-focus-visible:ring-brand-100">{{ __($l) }}</span></label>
                        @endforeach
                    </div>
                    <div id="stripUpload" @class(['mt-3', 'hidden' => $strip !== 'image'])>
                        <input type="file" id="strip_file" name="strip_file" accept="image/png,image/jpeg,image/webp" class="input" aria-label="{{ __('صورة الشريط') }}">
                        <p class="mt-1 text-xs text-slate-500">{{ __('صورة عريضة بنسبة 375×144 تقريبًا (مثل 1125×432)، وتُقص من الوسط.') }}</p>
                    </div>
                </div>
            </section>

            {{-- الحقول الظاهرة --}}
            <section class="card space-y-3">
                <div class="font-bold">{{ __('الحقول الظاهرة') }}</div>
                <div class="flex flex-wrap gap-2">
                    @foreach ($D::FIELDS as $k => $l)
                        <label class="cursor-pointer"><input type="checkbox" name="fields[]" value="{{ $k }}" class="peer sr-only" @checked(in_array($k, $fields, true))><span class="chip peer-checked:border-brand-600 peer-checked:bg-brand-600 peer-checked:font-semibold peer-checked:text-on-brand peer-focus-visible:ring-2 peer-focus-visible:ring-brand-100">{{ __($l) }}</span></label>
                    @endforeach
                </div>
                <p class="text-xs text-slate-500">{{ __('رمز QR يظهر دائمًا. في Apple Wallet تظهر النقاط بخط كبير، ثم أربعة حقول على الأكثر بهذا الترتيب. والرصيد هو المستحق للعميل لدى المتجر.') }}</p>
            </section>

            {{-- النصوص --}}
            <section class="card grid gap-4">
                <div class="font-bold">{{ __('النصوص') }}</div>
                <div>
                    <label class="label" for="title">{{ __('عنوان البطاقة') }}</label>
                    <input type="text" id="title" name="title" value="{{ old('title', $design['title']) }}" maxlength="40" dir="auto" class="input" placeholder="{{ __('بطاقة العميل') }}">
                </div>
                <div>
                    <label class="label" for="footer">{{ __('نص التذييل') }}</label>
                    <textarea id="footer" name="footer" rows="2" maxlength="160" dir="auto" class="input" placeholder="{{ __('مثال: اجمع 1000 نقطة واحصل على قهوة مجانًا.') }}">{{ old('footer', $design['footer']) }}</textarea>
                    <p class="mt-1 text-xs text-slate-500">{{ __('يظهر خلف البطاقة في Apple Wallet، وأسفلها في Google Wallet والصفحة العامة.') }}</p>
                </div>
            </section>

            <div class="flex justify-end"><button class="btn btn-primary">{{ __('حفظ التصميم') }}</button></div>
        </div>

        {{-- المعاينة الحية --}}
        <aside class="space-y-5 lg:sticky lg:top-4 lg:col-span-2" id="cardPreview" style="--c-bg: {{ $colors['bg'] }}; --c-fg: {{ $colors['fg'] }}; --c-label: {{ $colors['label'] }}">
            <div class="flex gap-1 rounded-full bg-slate-100 p-1 text-sm dark:bg-slate-800" role="tablist">
                @foreach (['apple' => 'Apple Wallet', 'google' => 'Google Wallet', 'page' => __('الصفحة العامة')] as $k => $l)
                    <button type="button" data-pv-tab="{{ $k }}" @class(['flex-1 rounded-full px-3 py-1.5 font-medium', 'bg-white shadow-sm dark:bg-slate-950' => $loop->first])>{{ $l }}</button>
                @endforeach
            </div>

            {{-- Apple Wallet: الشعار يسار الرأس والعنوان واسم المتجر يمينه، ثم الشريط وعليه النقاط، ثم الحقول، ثم الرمز --}}
            <div data-pv="apple" class="mx-auto w-full max-w-[340px] overflow-hidden rounded-2xl shadow-xl ring-1 ring-black/10" style="background: var(--c-bg); color: var(--c-fg)" dir="ltr">
                <div class="flex items-center justify-between gap-3 px-3 py-2.5">
                    <span class="flex h-8 w-8 items-center justify-center overflow-hidden rounded-lg" data-logo-box>
                        <img data-logo src="{{ $logo }}" alt="" @class(['max-h-8 max-w-8 object-contain', 'hidden' => ! $logo])>
                    </span>
                    <span class="min-w-0 text-right" dir="auto">
                        <span class="block truncate text-[10px] font-semibold uppercase" style="color: var(--c-label)" data-t="title" dir="auto"></span>
                        <span class="block truncate text-sm">{{ $store }}</span>
                    </span>
                </div>
                <div class="relative aspect-[375/144] w-full" data-strip>
                    <div class="absolute inset-x-3 bottom-2 text-start" dir="{{ $dir }}" data-primary>
                        <div class="text-[10px] font-semibold" style="color: var(--c-label)" data-primary-label></div>
                        <div class="text-3xl font-light tabular-nums" data-primary-value></div>
                    </div>
                </div>
                <div class="grid grid-cols-2 gap-x-3 gap-y-2 px-3 py-3 text-start" dir="{{ $dir }}" data-apple-rest>
                    <div data-af="name"><div class="text-[10px] font-semibold" style="color: var(--c-label)">{{ __('العميل') }}</div><div class="truncate text-sm">{{ $sample['name'] }}</div></div>
                    <div data-af="tier"><div class="text-[10px] font-semibold" style="color: var(--c-label)">{{ __('المستوى') }}</div><div class="truncate text-sm">{{ $sample['tier'] }}</div></div>
                    <div data-af="value"><div class="text-[10px] font-semibold" style="color: var(--c-label)">{{ __('قيمة النقاط') }}</div><div class="text-sm tabular-nums" dir="ltr">SAR {{ $money($sample['value']) }}</div></div>
                    <div data-af="balance"><div class="text-[10px] font-semibold" style="color: var(--c-label)">{{ __('رصيدك') }}</div><div class="text-sm tabular-nums" dir="ltr">SAR {{ $money($sample['balance']) }}</div></div>
                    <div data-af="code"><div class="text-[10px] font-semibold" style="color: var(--c-label)">{{ __('رقم العميل') }}</div><div class="truncate font-mono text-sm">{{ $sample['code'] }}</div></div>
                </div>
                <div class="flex justify-center pb-4"><div class="rounded-lg bg-white p-2 text-center text-[10px] text-slate-700">{!! $qr !!}<div class="mt-0.5 font-mono">{{ $sample['code'] }}</div></div></div>
            </div>

            {{-- Google Wallet: الشعار والمتجر، ثم العنوان، ثم صفوف الحقول، ثم الرمز، والشريط صورة عريضة أسفلها --}}
            <div data-pv="google" class="mx-auto hidden w-full max-w-[340px] overflow-hidden rounded-3xl shadow-xl ring-1 ring-black/10" style="background: var(--c-bg); color: var(--c-fg)">
                <div class="flex items-center gap-2 px-4 pt-4">
                    <span class="flex h-8 w-8 items-center justify-center overflow-hidden rounded-full bg-white"><img data-logo src="{{ $logo }}" alt="" @class(['max-h-7 max-w-7 object-contain', 'hidden' => ! $logo])></span>
                    <span class="truncate text-sm">{{ $store }}</span>
                </div>
                <div class="px-4 pb-2 pt-3 text-xl font-medium" data-t="title" dir="auto"></div>
                <div class="grid grid-cols-2 gap-3 px-4 py-2 text-sm">
                    <div data-gf="points"><div class="text-xs opacity-80">{{ __('النقاط') }}</div><div class="text-lg tabular-nums">{{ number_format($sample['points']) }}</div></div>
                    <div data-gf="value"><div class="text-xs opacity-80">{{ __('قيمة النقاط') }}</div><div class="text-lg tabular-nums" dir="ltr">SAR {{ $money($sample['value']) }}</div></div>
                    <div data-gf="name"><div class="text-xs opacity-80">{{ __('العميل') }}</div><div class="truncate">{{ $sample['name'] }}</div></div>
                    <div data-gf="code"><div class="text-xs opacity-80">{{ __('رقم العميل') }}</div><div class="font-mono">{{ $sample['code'] }}</div></div>
                    <div data-gf="tier"><div class="text-xs opacity-80">{{ __('المستوى') }}</div><div class="truncate">{{ $sample['tier'] }}</div></div>
                    <div data-gf="balance"><div class="text-xs opacity-80">{{ __('رصيدك') }}</div><div class="tabular-nums">{{ $money($sample['balance']) }} {{ __('ر.س') }}</div></div>
                </div>
                <div class="flex justify-center py-3"><div class="rounded-xl bg-white p-2">{!! $qr !!}</div></div>
                <div class="px-4 pb-3 text-xs opacity-90" data-t="footer" dir="auto"></div>
                <div class="aspect-[1032/336] w-full" data-strip></div>
            </div>

            {{-- الصفحة العامة /w/{serial} --}}
            <div data-pv="page" class="mx-auto hidden w-full max-w-[340px] space-y-3 rounded-2xl bg-slate-100 p-4 dark:bg-slate-950">
                <div class="text-center text-sm font-semibold">{{ $store }}</div>
                <div class="relative aspect-[1.586] overflow-hidden rounded-2xl p-5 shadow-xl" style="background: var(--c-bg); color: var(--c-fg)">
                    <div class="pointer-events-none absolute inset-0 opacity-40" data-strip></div>
                    <div class="relative flex items-start justify-between gap-2">
                        <div class="text-lg font-bold" data-t="title" dir="auto"></div>
                        <img data-logo src="{{ $logo }}" alt="" @class(['max-h-8 max-w-16 object-contain', 'hidden' => ! $logo])>
                    </div>
                    <div class="relative mt-1 truncate text-sm opacity-80" data-pf="name">{{ $sample['name'] }}</div>
                    <div class="absolute inset-x-5 bottom-5">
                        <div data-pf="points">
                            <div class="text-xs" style="color: var(--c-label)">{{ __('رصيد النقاط') }}</div>
                            <div class="flex items-baseline justify-between gap-2">
                                <div class="text-4xl font-bold tabular-nums" dir="ltr">{{ number_format($sample['points']) }}</div>
                                <div class="text-sm tabular-nums opacity-80" dir="ltr" data-pf="value">≈ {{ $money($sample['value']) }} <span class="text-xs opacity-60">SAR</span></div>
                            </div>
                        </div>
                        <div class="mt-2 flex items-center justify-between gap-2 text-sm">
                            <span class="font-mono tracking-widest" dir="ltr" data-pf="code">{{ $sample['code'] }}</span>
                            <span data-pf="tier" class="rounded-full border border-current px-2 py-0.5 text-xs">{{ $sample['tier'] }}</span>
                        </div>
                    </div>
                </div>
                <div class="card !p-3 text-center text-sm" data-pf="balance">{{ __('رصيدك') }}: <b class="tabular-nums">{{ $money($sample['balance']) }}</b> {{ __('ر.س') }}</div>
                <p class="text-center text-xs text-slate-500" data-t="footer" dir="auto"></p>
            </div>
            <p class="text-center text-xs text-slate-500">{!! __('معاينة تقريبية ببيانات :name. الشكل النهائي يحدده تطبيق المحفظة في الجوال.', ['name' => '<bdi>'.e($sample['name']).'</bdi>']) !!}</p>
        </aside>
    </form>

    <script>
        (() => {
            const form = document.getElementById('cardForm'), pv = document.getElementById('cardPreview');
            const palettes = @json($palettes), defaultTitle = @json(__('بطاقة العميل'));
            const labels = {points: @json(__('النقاط')), code: @json(__('رقم العميل'))};
            const sample = @json($sample);
            const storeLogo = @json($storeLogo);
            let logo = @json($logo), stripImage = @json($stripImage);
            const lum = h => { const c = [1, 3, 5].map(i => parseInt(h.substr(i, 2), 16) / 255).map(v => v <= .03928 ? v / 12.92 : ((v + .055) / 1.055) ** 2.4); return .2126 * c[0] + .7152 * c[1] + .0722 * c[2]; };
            const contrast = (a, b) => { const [x, y] = [lum(a), lum(b)]; return (Math.max(x, y) + .05) / (Math.min(x, y) + .05); };
            const mix = (a, b, t) => '#' + [1, 3, 5].map(i => Math.round(parseInt(a.substr(i, 2), 16) * (1 - t) + parseInt(b.substr(i, 2), 16) * t).toString(16).padStart(2, '0')).join('');
            const rgba = (h, a) => `rgba(${[1, 3, 5].map(i => parseInt(h.substr(i, 2), 16)).join(',')},${a})`;
            const el = n => form.elements.namedItem(n);
            const val = n => form.querySelector(`[name="${n}"]:checked`)?.value;

            // ألوان القالب، والمخصص بنفس قاعدة الخادم (CardDesign::colors)
            function colors() {
                const t = val('template');
                if (t !== 'custom') return palettes[t];
                const bg = el('bg').value, best = contrast('#ffffff', bg) >= contrast('#09090b', bg) ? '#ffffff' : '#09090b';
                const fg = contrast(el('fg').value, bg) >= 4.5 ? el('fg').value : best;
                const label = contrast(el('label').value, bg) >= 3 ? el('label').value : mix(fg, bg, .35);
                document.getElementById('contrastWarn').classList.toggle('hidden', fg === el('fg').value && label === el('label').value);
                return {bg, fg, label};
            }

            function render() {
                const c = colors(), t = val('template'), strip = val('strip');
                const fields = new Set([...form.querySelectorAll('[name="fields[]"]:checked')].map(i => i.value));
                document.getElementById('customColors').classList.toggle('hidden', t !== 'custom');
                document.getElementById('stripUpload').classList.toggle('hidden', strip !== 'image');
                pv.style.setProperty('--c-bg', c.bg); pv.style.setProperty('--c-fg', c.fg); pv.style.setProperty('--c-label', c.label);
                const sw = form.querySelector('[data-swatch="custom"]');
                if (sw) { sw.style.background = c.bg; sw.children[0].style.background = c.label; sw.children[1].style.background = c.fg; }

                const title = el('title').value.trim() || defaultTitle, footer = el('footer').value.trim();
                pv.querySelectorAll('[data-t="title" dir="auto"]').forEach(e => e.textContent = title);
                pv.querySelectorAll('[data-t="footer" dir="auto"]').forEach(e => { e.textContent = footer; e.classList.toggle('hidden', !footer); });

                // الشريط: نقش من لون البطاقة (كما يُرسم في الخادم)، أو صورة التاجر، أو لا شيء
                const bgImg = strip === 'image' && stripImage ? `center/cover no-repeat url("${stripImage}")`
                    : `repeating-linear-gradient(135deg, transparent 0 24px, ${rgba(c.fg, .05)} 24px 26px), linear-gradient(180deg, ${mix(c.bg, c.fg, .12)}, ${mix(c.bg, '#000000', .18)})`;
                pv.querySelectorAll('[data-strip]').forEach(e => {
                    const isApple = e.closest('[data-pv="apple"]');
                    e.style.background = strip === 'none' ? 'none' : bgImg;
                    if (!isApple) e.classList.toggle('hidden', strip === 'none');
                });
                const apple = pv.querySelector('[data-pv="apple"] [data-strip]');
                apple.classList.toggle('aspect-[375/144]', strip !== 'none');

                // Apple: النقاط رئيسية (أو رقم العميل)، ثم أربعة حقول على الأكثر
                const pts = fields.has('points');
                pv.querySelector('[data-primary]').classList.toggle('hidden', !pts && !fields.has('code'));
                pv.querySelector('[data-primary-label]').textContent = pts ? labels.points : labels.code;
                pv.querySelector('[data-primary-value]').textContent = pts ? Number(sample.points).toLocaleString('en') : sample.code;
                let shown = 0;
                pv.querySelectorAll('[data-af]').forEach(e => {
                    const k = e.dataset.af, on = fields.has(k) && (k !== 'code' || pts) && shown < 4;
                    if (on) shown++;
                    e.classList.toggle('hidden', !on);
                });
                pv.querySelectorAll('[data-gf], [data-pf]').forEach(e => e.classList.toggle('hidden', !fields.has(e.dataset.gf || e.dataset.pf)));
                pv.querySelectorAll('[data-logo]').forEach(e => { if (logo) e.src = logo; e.classList.toggle('hidden', !logo); });
            }

            const preview = (input, set) => input?.addEventListener('change', () => {
                const f = input.files[0];
                if (f) { set(URL.createObjectURL(f)); render(); }
            });
            preview(el('logo_file'), u => logo = u);
            preview(el('strip_file'), u => { stripImage = u; form.querySelector('[name="strip"][value="image"]').checked = true; });
            el('remove_logo')?.addEventListener('change', e => { logo = e.target.checked ? storeLogo : @json($logo); render(); });
            form.addEventListener('input', render);
            form.addEventListener('change', render);
            pv.querySelectorAll('[data-pv-tab]').forEach(b => b.addEventListener('click', () => {
                pv.querySelectorAll('[data-pv-tab]').forEach(x => { x.classList.toggle('bg-white', x === b); x.classList.toggle('shadow-sm', x === b); x.classList.toggle('dark:bg-slate-950', x === b); });
                pv.querySelectorAll('[data-pv]').forEach(p => p.classList.toggle('hidden', p.dataset.pv !== b.dataset.pvTab));
            }));
            render();
        })();
    </script>
</x-layouts.app>
