{{-- إعداد الأجهزة (TAS-3383): عند أول فتح لنقطة البيع على الجهاز، ومن قائمة نقطة البيع بعدها. الحالة تُقرأ من هذا الجهاز (السكربت أسفل الصفحة) --}}
@php
    $u = auth()->user();
    $guide = fn (string $id) => route(app()->getLocale() === 'en' ? 'devices.guide.en' : 'devices.guide').'#'.$id;
    $invoicePrinter = $printCfg ? ($printCfg['printers'][$printCfg['docs']['invoice']['printer_id'] ?? 0] ?? null) : null;
    $labelPrinter = $printCfg ? ($printCfg['printers'][$printCfg['docs']['label']['printer_id'] ?? 0] ?? null) : null;
    $card = 'card flex flex-col gap-3';
    $icon = 'grid size-11 shrink-0 place-items-center rounded-xl bg-slate-100 dark:bg-slate-800';
    $ico = fn (string $d) => '<svg class="size-6" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><path d="'.$d.'"/></svg>';
@endphp
<x-layouts.app :title="__('إعداد الأجهزة')" :subtitle="__('جهّز أجهزة نقطة البيع على هذا الجهاز وجرّب كل جهاز قبل البيع. تجاهل أي جهاز لا تستخدمه.')">
    <x-slot:actions>
        <a href="{{ $guide('printer') }}" target="_blank" rel="noopener" class="btn btn-ghost">{{ __('شرح التركيب') }}</a>
    </x-slot:actions>

    <div class="grid gap-4 lg:grid-cols-[1fr_17rem]" data-devices
         data-register="{{ $register?->public_id }}" data-next="{{ $next }}">
        <div class="min-w-0 space-y-6">
            @if ($register)
                <p class="text-sm text-slate-500">{{ __('الصندوق: :name · :branch', ['name' => $register->name, 'branch' => $register->branch->name]) }}</p>
            @endif

            <section aria-labelledby="dev-main">
                <h2 id="dev-main" class="mb-3 font-bold">{{ __('الأجهزة الأساسية') }}</h2>
                <div class="grid gap-4 sm:grid-cols-2">
                    {{-- طابعة الإيصالات: طابعة «الفاتورة» في إعداد الصندوق --}}
                    <div class="{{ $card }}" data-dev="printer">
                        <div class="flex items-start gap-3">
                            <span class="{{ $icon }}">{!! $ico('M6 9V3h12v6M6 18H4a1 1 0 01-1-1v-6a2 2 0 012-2h14a2 2 0 012 2v6a1 1 0 01-1 1h-2M6 14h12v7H6z') !!}</span>
                            <div class="min-w-0 flex-1">
                                <h3 class="font-bold">{{ __('طابعة الإيصالات') }}</h3>
                                <p class="truncate text-xs text-slate-500" dir="auto">{{ $invoicePrinter['name'] ?? __('لم تُحدد طابعة للفواتير في هذا الصندوق') }}</p>
                                <span class="badge badge-warn mt-1.5" data-state>{{ __('جارٍ الفحص') }}</span>
                            </div>
                        </div>
                        <div class="mt-auto flex flex-wrap gap-2">
                            @if ($invoicePrinter)
                                <button type="button" class="btn btn-primary !py-1.5 text-sm" data-test="{{ $invoicePrinter['id'] }}">{{ __('طباعة تجريبية') }}</button>
                                @if ($invoicePrinter['connection'] === 'device')
                                    <button type="button" class="btn btn-ghost !py-1.5 text-sm hidden" data-pair="usb">{{ __('ربط USB') }}</button>
                                    <button type="button" class="btn btn-ghost !py-1.5 text-sm hidden" data-pair="serial">{{ __('ربط منفذ تسلسلي أو بلوتوث') }}</button>
                                @endif
                            @endif
                            @can('settings')<a href="{{ route('printers.index') }}" class="btn btn-ghost !py-1.5 text-sm">{{ __('الطابعات') }}</a>@endcan
                            <a href="{{ $guide('printer') }}" target="_blank" rel="noopener" class="btn btn-ghost !py-1.5 text-sm">{{ __('طريقة التركيب') }}</a>
                        </div>
                    </div>

                    {{-- قارئ الباركود: يعمل كلوحة مفاتيح، فيُكتشف من سرعة الكتابة المنتهية بـ Enter --}}
                    <div class="{{ $card }}" data-dev="scanner">
                        <div class="flex items-start gap-3">
                            <span class="{{ $icon }}">{!! $ico('M4 6v12M7 6v12M10 6v12M13 6v12M17 6v12M20 6v12') !!}</span>
                            <div class="min-w-0 flex-1">
                                <h3 class="font-bold">{{ __('قارئ الباركود') }}</h3>
                                <p class="text-xs text-slate-500" data-scan-hint>{{ __('امسح باركود أي منتج الآن لتجربة القارئ.') }}</p>
                                <span class="badge badge-warn mt-1.5" data-state>{{ __('لم يُكتشف بعد') }}</span>
                            </div>
                        </div>
                        <label class="sr-only" for="scanTest">{{ __('تجربة القارئ') }}</label>
                        <input id="scanTest" class="input text-center tabular-nums" dir="ltr" autocomplete="off" placeholder="{{ __('امسح باركود هنا') }}">
                        <div class="mt-auto flex flex-wrap gap-2">
                            <a href="{{ $guide('scanner') }}" target="_blank" rel="noopener" class="btn btn-ghost !py-1.5 text-sm">{{ __('طريقة التركيب') }}</a>
                        </div>
                    </div>
                </div>
            </section>

            <section aria-labelledby="dev-more">
                <h2 id="dev-more" class="mb-3 font-bold">{{ __('أجهزة أخرى') }}</h2>
                <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
                    {{-- درج النقود: موصول بطابعة الإيصالات --}}
                    <div class="{{ $card }}" data-dev="drawer">
                        <div class="flex items-start gap-3">
                            <span class="{{ $icon }}">{!! $ico('M3 10h18v9H3zM5 10l2-5h10l2 5M9 14h6') !!}</span>
                            <div class="min-w-0 flex-1">
                                <h3 class="font-bold">{{ __('درج النقود') }}</h3>
                                <p class="text-xs text-slate-500" data-drawer-hint>{{ __('يتصل بطابعة الإيصالات ويُفتح منها.') }}</p>
                            </div>
                        </div>
                        <label class="flex items-center gap-2 text-sm" data-drawer-auto-wrap>
                            <input type="checkbox" class="rounded" data-drawer-auto>
                            <span>{{ __('فتح الدرج تلقائيًا في البيع النقدي على هذا الجهاز') }}</span>
                        </label>
                        <div class="mt-auto flex flex-wrap gap-2">
                            <button type="button" class="btn btn-primary !py-1.5 text-sm" data-drawer-open>{{ __('فتح الدرج') }}</button>
                            <a href="{{ $guide('drawer') }}" target="_blank" rel="noopener" class="btn btn-ghost !py-1.5 text-sm">{{ __('طريقة التركيب') }}</a>
                        </div>
                    </div>

                    {{-- طابعة الملصقات: طابعة «الملصقات» في إعداد الصندوق --}}
                    <div class="{{ $card }}" data-dev="labels">
                        <div class="flex items-start gap-3">
                            <span class="{{ $icon }}">{!! $ico('M3 5h18v14H3zM7 9v6M10 9v6M13 9v6M16 9v6') !!}</span>
                            <div class="min-w-0 flex-1">
                                <h3 class="font-bold">{{ __('طابعة ملصقات الباركود') }}</h3>
                                <p class="truncate text-xs text-slate-500" dir="auto">{{ $labelPrinter['name'] ?? __('لم تُحدد طابعة للملصقات') }}</p>
                                @if ($labelPrinter)<span class="badge badge-warn mt-1.5" data-state>{{ __('جارٍ الفحص') }}</span>@endif
                            </div>
                        </div>
                        <div class="mt-auto flex flex-wrap gap-2">
                            @if ($labelPrinter)<button type="button" class="btn btn-primary !py-1.5 text-sm" data-test="{{ $labelPrinter['id'] }}">{{ __('طباعة تجريبية') }}</button>@endif
                            <a href="{{ $guide('labels') }}" target="_blank" rel="noopener" class="btn btn-ghost !py-1.5 text-sm">{{ __('طريقة التركيب') }}</a>
                        </div>
                    </div>

                    {{-- أجهزة الشبكة في فرع الصندوق --}}
                    <div class="{{ $card }}" data-dev="terminal">
                        <div class="flex items-start gap-3">
                            <span class="{{ $icon }}">{!! $ico('M7 2h10a1 1 0 011 1v18a1 1 0 01-1 1H7a1 1 0 01-1-1V3a1 1 0 011-1zM9 6h6v4H9zM9 14h.01M12 14h.01M15 14h.01M9 17h.01M12 17h.01M15 17h.01') !!}</span>
                            <div class="min-w-0 flex-1">
                                <h3 class="font-bold">{{ __('جهاز الشبكة (مدى)') }}</h3>
                                <p class="space-y-0.5 text-xs text-slate-500">
                                    @forelse ($terminals as $t)
                                        <span class="block"><bdi>{{ $t->name }}</bdi> · {{ $t->isIntegrated() ? __('مربوط بنقطة البيع') : __('إدخال يدوي') }}</span>
                                    @empty
                                        {{ __('لا يوجد جهاز شبكة في هذا الفرع.') }}
                                    @endforelse
                                </p>
                                <span @class(['badge mt-1.5', 'badge-good' => $terminals->isNotEmpty(), 'badge-warn' => $terminals->isEmpty()])>{{ $terminals->isNotEmpty() ? __('مُعد') : __('غير مُعد') }}</span>
                            </div>
                        </div>
                        <div class="mt-auto flex flex-wrap gap-2">
                            @can('settings')<a href="{{ route('registers') }}" class="btn btn-ghost !py-1.5 text-sm">{{ __('الصناديق وأجهزة الشبكة') }}</a>@endcan
                            <a href="{{ $guide('terminal') }}" target="_blank" rel="noopener" class="btn btn-ghost !py-1.5 text-sm">{{ __('طريقة التركيب') }}</a>
                        </div>
                    </div>

                    {{-- شاشة العميل: تُربط من قائمة نقطة البيع --}}
                    <div class="{{ $card }}" data-dev="screen">
                        <div class="flex items-start gap-3">
                            <span class="{{ $icon }}">{!! $ico('M3 4h18v12H3zM8 20h8M12 16v4') !!}</span>
                            <div class="min-w-0 flex-1">
                                <h3 class="font-bold">{{ __('شاشة العميل') }}</h3>
                                <p class="text-xs text-slate-500">{{ __('تعرض للعميل أصناف السلة والإجمالي. تُربط من قائمة نقطة البيع ← «شاشة العميل».') }}</p>
                            </div>
                        </div>
                        <div class="mt-auto flex flex-wrap gap-2">
                            @can('settings')<a href="{{ route('customer-screen.edit') }}" class="btn btn-ghost !py-1.5 text-sm">{{ __('تصميم الشاشة') }}</a>@endcan
                            @can('settings')<a href="{{ route('display-screens.index') }}" class="btn btn-ghost !py-1.5 text-sm">{{ __('شاشات العرض الإعلانية') }} @if ($screens)<span class="badge">{{ $screens }}</span>@endif</a>@endcan
                            <a href="{{ $guide('screen') }}" target="_blank" rel="noopener" class="btn btn-ghost !py-1.5 text-sm">{{ __('طريقة التركيب') }}</a>
                        </div>
                    </div>

                    {{-- جهاز معاينة الأسعار --}}
                    <div class="{{ $card }}" data-dev="checker">
                        <div class="flex items-start gap-3">
                            <span class="{{ $icon }}">{!! $ico('M20 12l-8 8-9-9V3h8zM7.5 7.5h.01') !!}</span>
                            <div class="min-w-0 flex-1">
                                <h3 class="font-bold">{{ __('جهاز معاينة الأسعار') }}</h3>
                                <p class="text-xs text-slate-500">{{ $checkers ? __('عدد الأجهزة المضافة: :n', ['n' => $checkers]) : __('يمسح العميل المنتج فيرى سعره وعروضه.') }}</p>
                            </div>
                        </div>
                        <div class="mt-auto flex flex-wrap gap-2">
                            @can('settings')<a href="{{ route('price-checkers.index') }}" class="btn btn-ghost !py-1.5 text-sm">{{ __('معاينة الأسعار للعملاء') }}</a>@endcan
                            <a href="{{ $guide('checker') }}" target="_blank" rel="noopener" class="btn btn-ghost !py-1.5 text-sm">{{ __('طريقة التركيب') }}</a>
                        </div>
                    </div>

                    {{-- تطبيق سطح المكتب: للحاسب فقط، ويختفي داخل التطبيق --}}
                    @if ($desktopOs)
                        <div class="{{ $card }}" data-dev="desktop">
                            <div class="flex items-start gap-3">
                                <span class="{{ $icon }}">{!! $ico('M3 4h18v12H3zM8 20h8M12 7v6m-3-3l3 3 3-3') !!}</span>
                                <div class="min-w-0 flex-1">
                                    <h3 class="font-bold">{{ __('تطبيق سطح المكتب') }}</h3>
                                    <p class="text-xs text-slate-500">{{ __('يطبع الإيصالات مباشرة على طابعة الحاسب دون نافذة الطباعة.') }}</p>
                                </div>
                            </div>
                            <div class="mt-auto flex flex-wrap gap-2">
                                <a href="{{ route('desktop-app.download', ['platform' => $desktopOs]) }}" class="btn btn-primary !py-1.5 text-sm">{{ __('تحميل نسخة :os', ['os' => $desktopName]) }}</a>
                                <a href="{{ $guide('desktop') }}" target="_blank" rel="noopener" class="btn btn-ghost !py-1.5 text-sm">{{ __('طريقة التركيب') }}</a>
                            </div>
                        </div>
                    @endif
                </div>
            </section>
        </div>

        {{-- شرح التركيب على الجوال --}}
        <aside class="card flex items-center gap-3 self-start lg:flex-col lg:text-center">
            <div class="shrink-0 rounded-lg bg-white p-1.5 [&_svg]:size-24" aria-hidden="true">{!! $guideQr !!}</div>
            <p class="text-sm text-slate-600 dark:text-slate-300">{{ __('امسح الرمز بجوالك لتقرأ خطوات تركيب كل جهاز وأنت بجانبه.') }}</p>
        </aside>
    </div>

    <div class="mt-6 flex flex-wrap items-center justify-between gap-2 border-t border-slate-200 pt-4 dark:border-slate-800">
        <a href="{{ $next }}" class="btn btn-ghost" data-setup="later">{{ __('إكمال الإعداد لاحقًا') }}</a>
        <a href="{{ $next }}" class="btn btn-primary" data-setup="done">{{ __('إنهاء الإعداد') }}</a>
    </div>

    <script>
        window.PRINT_CFG = {{ \Illuminate\Support\Js::from($printCfg) }};
        addEventListener('DOMContentLoaded', () => {
            const root = document.querySelector('[data-devices]'), cfg = window.PRINT_CFG, P = window.lfeenPrint;
            if (window.sabeelDesktop) root.querySelector('[data-dev="desktop"]')?.remove(); // داخل التطبيق نفسه
            const TEST = @json($testUrls);
            const card = k => root.querySelector(`[data-dev="${k}"]`);
            const badge = (el, text, tone) => { if (!el) return; el.textContent = text; el.className = 'badge mt-1.5 badge-' + tone; };
            const printerOf = id => cfg?.printers?.[id] || null;
            const STATES = {
                none: [__('غير مُعد'), 'warn'], browser: [__('عبر نافذة الطباعة'), 'warn'], desktop: [__('من تطبيق سطح المكتب'), 'good'],
                unpaired: [__('غير مربوطة بهذا الجهاز'), 'bad'], online: [__('متصل'), 'good'], offline: [__('غير متصل'), 'bad'], agent: [__('وسيط الطباعة غير متصل'), 'bad'],
            };

            // حالة الطابعتين على هذا الجهاز
            const refresh = async () => {
                for (const [k, doc] of [['printer', 'invoice'], ['labels', 'label']]) {
                    const c = card(k), p = printerOf(cfg?.docs?.[doc]?.printer_id);
                    if (!c?.querySelector('[data-state]')) continue;
                    const s = (await P.status(p, cfg)).state;
                    badge(c.querySelector('[data-state]'), ...STATES[s]);
                    c.querySelectorAll('[data-pair]').forEach(b => b.classList.toggle('hidden', !['unpaired', 'offline'].includes(s) || (b.dataset.pair === 'usb' ? !P.deviceSupport().usb : !P.deviceSupport().serial)));
                }
            };
            refresh();
            navigator.usb?.addEventListener?.('connect', refresh); navigator.usb?.addEventListener?.('disconnect', refresh);
            navigator.serial?.addEventListener?.('connect', refresh); navigator.serial?.addEventListener?.('disconnect', refresh);

            root.querySelectorAll('[data-test]').forEach(b => b.addEventListener('click', async () => {
                const p = printerOf(b.dataset.test);
                b.disabled = true;
                const r = await P.test(p, TEST[p.id], cfg);
                b.disabled = false;
                window.toast?.(r.message, r.ok ? 'success' : 'error');
                refresh();
            }));
            root.querySelectorAll('[data-pair]').forEach(b => b.addEventListener('click', async () => {
                const p = printerOf(cfg.docs.invoice.printer_id);
                try { await P.pair(p.id, b.dataset.pair); window.toast?.(__('رُبطت «:p» بهذا الجهاز.').replace(':p', p.name), 'success'); }
                catch (e) { if (e?.name !== 'NotFoundError') window.toast?.(String(e.message || e), 'error'); }
                refresh();
            }));

            // درج النقود
            const dp = P.drawerPrinter(cfg), dc = card('drawer');
            const auto = dc.querySelector('[data-drawer-auto]');
            if (!P.drawerSupported(dp)) {
                dc.querySelector('[data-drawer-hint]').textContent = dp ? __('طابعة الإيصالات هنا تطبع عبر نافذة الطباعة، فيُفتح الدرج من خيار «فتح الدرج» في تعريف الطابعة.') : __('حدّد طابعة الإيصالات أولًا، فالدرج يُفتح منها.');
                dc.querySelector('[data-drawer-auto-wrap]').classList.add('hidden');
                dc.querySelector('[data-drawer-open]').classList.add('hidden');
            } else {
                dc.querySelector('[data-drawer-hint]').textContent = __('موصول بطابعة «:p» ويُفتح منها.').replace(':p', dp.name);
                auto.checked = P.drawerAuto();
                auto.addEventListener('change', () => P.drawerAuto(auto.checked));
            }
            dc.querySelector('[data-drawer-open]').addEventListener('click', async e => {
                e.currentTarget.disabled = true;
                const r = await P.drawer(cfg);
                e.currentTarget.disabled = false;
                window.toast?.(r.message, r.ok ? 'success' : 'error');
            });

            // قارئ الباركود: أحرف متتابعة بسرعة القارئ (أقل من 50 ملي ثانية بينها) تنتهي بـ Enter، في أي مكان من الصفحة
            const SC = 'lfeen.scanner.ok', sc = card('scanner'), input = sc.querySelector('#scanTest');
            const found = code => {
                localStorage.setItem(SC, String(Date.now()));
                badge(sc.querySelector('[data-state]'), __('تم اكتشاف القارئ'), 'good');
                if (code) sc.querySelector('[data-scan-hint]').textContent = __('قُرئ الرمز: :c').replace(':c', code);
            };
            if (localStorage.getItem(SC)) found(null);
            let buf = '', last = 0, gaps = [];
            addEventListener('keydown', e => {
                const now = performance.now();
                if (e.key === 'Enter') {
                    const fast = buf.length >= 4 && gaps.length && gaps.reduce((s, g) => s + g, 0) / gaps.length < 50;
                    if (fast) { e.preventDefault(); found(buf); input.value = buf; }
                    buf = ''; gaps = []; return;
                }
                if (e.key.length !== 1) return;
                if (now - last > 300) { buf = ''; gaps = []; } else if (buf) gaps.push(now - last);
                buf += e.key; last = now;
            }, true);
            input.focus();

            // الإنهاء أو التأجيل يُحفظ على هذا الجهاز، فلا تظهر الشاشة تلقائيًا بعدها
            document.querySelectorAll('[data-setup]').forEach(a => a.addEventListener('click', () => {
                localStorage.setItem('lfeen.devices.setup', JSON.stringify({state: a.dataset.setup, at: Date.now()}));
            }));
        });
    </script>
</x-layouts.app>
