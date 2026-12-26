@php
    use App\Support\LabelTemplates as LT;
    // خيارات القالب بصيغة النموذج (للمعاينة المصغّرة ورابط المعاينة)
    $query = fn (array $o) => ['size' => $o['size'], 'width' => $o['width'], 'height' => $o['height'], 'order' => $o['order'],
        'show' => array_values(array_diff($o['order'], $o['hide'])), 'brand_text' => $o['brand_text'], 'logo_style' => $o['logo_style'],
        'logo_height' => $o['logo_height'], 'font' => $o['font'], 'align' => $o['align'], 'aligns' => $o['aligns']];
    $sizeName = fn (array $o) => __(LT::SIZES[$o['size']][0]).($o['size'] === 'custom' ? ' '.$o['width'].'×'.$o['height'].' '.__('مم') : '');
    $byKey = collect($catalog)->keyBy('key');
    $doc = LT::DOCUMENT;
@endphp
<x-layouts.app :title="__('الطباعة والقوالب')">
    <x-slot:actions>@if ($isOwner)<button type="button" class="btn btn-primary" onclick="lblOpen(null)">+ {{ __('قالب ملصق') }}</button>@endif</x-slot:actions>

    <div class="card min-w-0">
        <div class="grid gap-5 lg:grid-cols-[15rem_1fr]">
            @include('settings.print-nav')
            <div class="min-w-0 space-y-6">
                <div>
                    <h2 class="text-lg font-bold">{{ __('ملصقات الباركود') }}</h2>
                    <p class="mt-1 text-sm text-slate-500">{{ __('القالب يحدد مقاس الملصق، وما يظهر عليه وترتيبه: الشعار واسم العلامة التجارية واسم الصنف والسعر والباركود والرمز والدفعة. كل جهاز يطبع بقالبه، وإلا بالقالب الافتراضي.') }}
                        <a href="{{ route('labels.index') }}" class="underline">{{ __('طباعة الملصقات') }}</a></p>
                </div>
                @unless ($hasLogo)<p class="rounded-xl border border-amber-300 bg-amber-50 p-3 text-sm text-amber-800 dark:border-amber-800 dark:bg-amber-950 dark:text-amber-200">{{ __('لا يوجد شعار للمنشأة بعد، فلن يظهر على الملصق. ارفعه من «تعديل المنشأة» في') }} <a href="{{ route('structure') }}" class="underline">{{ __('المنشأة') }}</a>.</p>@endunless

                <div class="grid gap-3 sm:grid-cols-2 2xl:grid-cols-3">
                    @foreach ($catalog as $t)
                        @php $o = $t['options']; $isDefault = $defaultKey === $t['key']; $url = route('label-templates.preview', $query($o)); @endphp
                        <div class="flex flex-col rounded-xl border p-4 {{ $isDefault ? 'border-slate-900 dark:border-white' : 'border-slate-200 dark:border-slate-800' }}" data-lbl-card="{{ $t['key'] }}">
                            <div class="flex items-start justify-between gap-2">
                                <div class="min-w-0"><div class="truncate font-bold">{{ $t['name'] }}</div>
                                    <div class="mt-0.5 text-xs text-slate-500">{{ $t['model'] ? __('قالب خاص') : __('قالب النظام') }} · {{ $sizeName($o) }}@if ($t['registers']) · {{ __(':count جهاز', ['count' => $t['registers']]) }}@endif</div></div>
                                @if ($isDefault)<span class="badge shrink-0">{{ __('الافتراضي') }}</span>@endif
                            </div>
                            {{-- معاينة مصغّرة على ملصق عيّنة --}}
                            <iframe src="{{ $url }}" loading="lazy" tabindex="-1" title="{{ __('معاينة') }}" class="pointer-events-none mt-3 h-36 w-full rounded-lg border border-slate-200 bg-zinc-200 dark:border-slate-700"></iframe>
                            <div class="mt-3 flex flex-1 flex-wrap content-start gap-1">
                                @foreach ($o['order'] as $k)<span class="chip !py-0.5 text-xs {{ in_array($k, $o['hide'], true) ? 'line-through opacity-50' : '' }}">{{ __(LT::ELEMENTS[$k]) }}</span>@endforeach
                            </div>
                            <div class="mt-3 flex flex-wrap items-center gap-1 border-t border-slate-100 pt-3 dark:border-slate-800">
                                <a href="{{ $url }}" target="_blank" class="btn btn-ghost !px-3 !py-1 text-sm">{{ __('معاينة') }}</a>
                                @if ($isOwner)
                                    @if ($t['model'])<button type="button" class="btn btn-ghost !px-3 !py-1 text-sm" onclick='lblOpen(@json($t['key']))'>{{ __('تعديل') }}</button>@endif
                                    <button type="button" class="btn btn-ghost !px-3 !py-1 text-sm" onclick='lblOpen(@json($t['key']), true)'>{{ __('نسخ') }}</button>
                                    @unless ($isDefault)
                                        <form method="POST" action="{{ route('label-templates.default') }}">@csrf @method('PUT')<input type="hidden" name="key" value="{{ $t['key'] }}"><button class="btn btn-ghost !px-3 !py-1 text-sm">{{ __('اجعله الافتراضي') }}</button></form>
                                    @endunless
                                    @if ($t['model'])
                                        <form method="POST" action="{{ route('label-templates.destroy', $t['model']) }}" class="ms-auto" onsubmit="return confirm(@js(__('حذف القالب «:name»؟ الأجهزة التي تستخدمه تطبع بالقالب الافتراضي.', ['name' => $t['name']])))">@csrf @method('DELETE')
                                            <button class="act act-danger" title="{{ __('حذف') }}" aria-label="{{ __('حذف') }}"><x-icon name="trash" class="size-4" /></button></form>
                                    @endif
                                @endif
                            </div>
                        </div>
                    @endforeach
                </div>

                {{-- القالب الافتراضي لكل جهاز: يُختار تلقائيًا في شاشة طباعة الملصقات عند اختيار الجهاز --}}
                <div>
                    <h3 class="font-bold">{{ __('قالب كل جهاز') }}</h3>
                    <p class="mb-3 mt-1 text-sm text-slate-500">{{ __('اختر قالب الملصقات لكل صندوق حسب طابعة الملصقات الموصولة به، أو اتركه على الافتراضي.') }}</p>
                    @if ($registers->isEmpty())
                        <p class="text-sm text-slate-500">{{ __('لا توجد صناديق.') }}</p>
                    @else
                        <form method="POST" action="{{ route('label-templates.registers') }}">
                            @csrf @method('PUT')
                            <div class="overflow-x-auto"><table class="w-full text-sm">
                                <thead><tr class="text-xs text-slate-500"><th class="py-2 text-start">{{ __('الصندوق') }}</th><th class="hidden text-start sm:table-cell">{{ __('الفرع') }}</th><th class="text-start">{{ __('قالب الملصقات') }}</th></tr></thead>
                                <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                                    @foreach ($registers as $r)
                                        <tr>
                                            <td class="py-2 pe-3"><div class="font-medium">{{ $r->name }}</div><div class="text-xs text-slate-500 sm:hidden">{{ $r->branch?->name }}</div></td>
                                            <td class="hidden text-slate-500 sm:table-cell">{{ $r->branch?->name }}</td>
                                            <td class="py-2"><select name="registers[{{ $r->id }}]" class="input min-w-48" @disabled(! $isOwner) aria-label="{{ __('قالب الملصقات لـ :name', ['name' => $r->name]) }}">
                                                <option value="">{{ __('الافتراضي (:name)', ['name' => $byKey[$defaultKey]['name'] ?? __('القياسي')]) }}</option>
                                                @foreach (collect($catalog)->filter(fn ($t) => $t['model']) as $t)<option value="{{ $t['key'] }}" @selected($r->labelTemplate?->public_id === $t['key'])>{{ $t['name'] }}</option>@endforeach
                                            </select></td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table></div>
                            @if ($isOwner)<div class="mt-3 flex justify-end"><button class="btn btn-primary">{{ __('حفظ قوالب الأجهزة') }}</button></div>@endif
                        </form>
                    @endif
                </div>
            </div>
        </div>
    </div>

    @if ($isOwner)
        {{-- نافذة القالب: الخيارات يمينًا، والمعاينة الحية على ملصقات عيّنة يسارًا --}}
        <x-form-dialog id="dlg-lbl" :label="__('قالب ملصق')" :action="route('label-templates.store')" size="max-w-5xl">
            <div class="grid gap-5 sm:col-span-2 lg:grid-cols-[24rem_1fr]">
                <div class="space-y-3">
                    <div><label class="label">{{ __('اسم القالب') }}</label><input name="name" class="input" maxlength="80" required placeholder="{{ __('مثل: ملصق الرفوف') }}"></div>
                    <div class="grid grid-cols-2 gap-3">
                        <div class="col-span-2"><label class="label">{{ __('المقاس') }}</label><select name="size" class="input" onchange="lblSync()">@foreach (LT::SIZES as $k => $s)<option value="{{ $k }}">{{ __($s[0]) }}</option>@endforeach</select></div>
                        <div data-custom><label class="label">{{ __('العرض (مم)') }}</label><input name="width" type="number" min="20" max="120" step="0.5" class="input tabular-nums" dir="ltr"></div>
                        <div data-custom><label class="label">{{ __('الارتفاع (مم)') }}</label><input name="height" type="number" min="15" max="100" step="0.5" class="input tabular-nums" dir="ltr"></div>
                    </div>
                    <div>
                        <div class="label">{{ __('العناصر وترتيبها') }}</div>
                        <p class="mb-2 text-xs text-slate-500">{{ __('اسحب العنصر أو استخدم السهمين. الشعار واسم العلامة المتجاوران يُطبعان في سطر واحد، وكذلك السعر والرمز.') }} {{ __('وحدد موضع كل عنصر: يسار أو وسط أو يمين.') }}</p>
                        <ol data-els class="divide-y divide-slate-100 rounded-xl border border-slate-200 dark:divide-slate-800 dark:border-slate-700">
                            @foreach (LT::ELEMENTS as $k => $l)
                                <li data-el="{{ $k }}" draggable="true" class="flex items-center gap-2 px-3 py-1.5 text-sm">
                                    <span class="cursor-grab select-none text-slate-400" aria-hidden="true">⋮⋮</span>
                                    <input type="hidden" name="order[]" value="{{ $k }}">
                                    <label class="flex flex-1 items-center gap-2"><input type="checkbox" name="show[]" value="{{ $k }}"> {{ __($l) }}</label>
                                    {{-- محاذاة العنصر (TAS-3150): يسار ووسط ويمين كما على الملصق --}}
                                    <span class="flex shrink-0 overflow-hidden rounded-lg border border-slate-200 dark:border-slate-700" dir="ltr" role="radiogroup" aria-label="{{ __('محاذاة :el', ['el' => __($l)]) }}" data-el-align>
                                        @foreach (['left', 'center', 'right'] as $a)
                                            <label class="cursor-pointer" title="{{ __(LT::ELEMENT_ALIGNS[$a]) }}"><input type="radio" name="aligns[{{ $k }}]" value="{{ $a }}" class="peer sr-only">
                                                <span class="grid size-7 place-items-center text-slate-400 peer-checked:bg-slate-900 peer-checked:text-white peer-focus-visible:ring-2 dark:peer-checked:bg-white dark:peer-checked:text-slate-900"><svg class="size-3.5" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" viewBox="0 0 16 16" aria-hidden="true">@if ($a === 'left')<path d="M2 4h12M2 8h7M2 12h10"/>@elseif ($a === 'center')<path d="M2 4h12M4.5 8h7M3 12h10"/>@else<path d="M2 4h12M7 8h7M4 12h10"/>@endif</svg></span></label>
                                        @endforeach
                                    </span>
                                    <button type="button" class="act" data-move="-1" aria-label="{{ __('أعلى') }}">↑</button>
                                    <button type="button" class="act" data-move="1" aria-label="{{ __('أسفل') }}">↓</button>
                                </li>
                            @endforeach
                        </ol>
                    </div>
                    <div><label class="label">{{ __('اسم العلامة التجارية على الملصق') }}</label><input name="brand_text" class="input" maxlength="60" placeholder="{{ $est->brand_name ?: $est->name }}"><p class="mt-1 text-xs text-slate-500">{{ __('اتركه فارغًا ليُطبع اسم العلامة التجارية للمنشأة.') }}</p></div>
                    <div class="grid grid-cols-2 gap-3">
                        <div class="col-span-2"><label class="label">{{ __('لون الشعار') }}</label><select name="logo_style" class="input">@foreach (LT::LOGO_STYLES as $k => $l)<option value="{{ $k }}">{{ __($l) }}</option>@endforeach</select></div>
                        <label class="col-span-2 block"><span class="flex items-center justify-between text-sm"><span class="label !mb-0">{{ __('ارتفاع الشعار') }}</span><span class="tabular-nums text-slate-500" dir="ltr"><output data-lbl-logo></output> mm</span></span>
                            <input type="range" name="logo_height" min="3" max="15" step="0.5" class="mt-2 w-full accent-black dark:accent-white"></label>
                        <div><label class="label">{{ __('حجم الخط') }}</label><select name="font" class="input">@foreach (LT::FONTS as $k => $l)<option value="{{ $k }}">{{ __($l) }}</option>@endforeach</select></div>
                        <div><label class="label">{{ __('المحاذاة للكل') }}</label><select name="align" class="input" data-lbl-align-all>@foreach (LT::ALIGNS as $k => $l)<option value="{{ $k }}">{{ __($l) }}</option>@endforeach</select></div>
                    </div>
                </div>
                <div class="min-w-0">
                    <div class="sticky top-0">
                        <div class="mb-1 flex items-center justify-between text-xs text-slate-500"><span>{{ __('معاينة حية على ملصقات عيّنة (لا تُحفظ)') }}</span><span data-lbl-wait hidden>{{ __('جارٍ التحميل…') }}</span></div>
                        <iframe data-lbl-frame title="{{ __('معاينة') }}" class="h-[60vh] w-full rounded-xl border border-slate-200 bg-zinc-200 dark:border-slate-700"></iframe>
                    </div>
                </div>
            </div>
        </x-form-dialog>
        <script>
            const LBLT = {
                list: @js(collect($catalog)->mapWithKeys(fn ($t) => [$t['key'] => ['name' => $t['name'], 'options' => $t['options'], 'url' => $t['model'] ? route('label-templates.update', $t['model']) : null]])),
                fresh: @js(LT::fresh()), preview: @js(route('label-templates.preview')), copyOf: @js(__('نسخة من :name')),
            };
            // محاذاة كل عنصر: اختياره، وإلا المحاذاة العامة (البداية = يمين العربية) كما في LabelTemplates::alignOf
            function lblAligns(aligns, all) {
                const rtl = document.documentElement.dir === 'rtl', base = all === 'start' ? (rtl ? 'right' : 'left') : 'center';
                document.querySelectorAll('#dlg-lbl [data-el]').forEach((li) => {
                    const k = li.dataset.el, v = (aligns || {})[k] || base;
                    li.querySelectorAll(`input[name="aligns[${k}]"]`).forEach((i) => { i.checked = i.value === v; });
                });
            }
            let lblTimer = null;
            // key: قالب للتعديل أو النسخ (copy)، وبدونه قالب جديد بالعلامة التجارية والشعار
            function lblOpen(key, copy = false) {
                const t = key ? LBLT.list[key] : null, o = t ? t.options : LBLT.fresh;
                const { order, hide, ...rest } = o;
                openForm('dlg-lbl', { ...rest, brand_text: o.brand_text ?? '', name: t ? (copy ? LBLT.copyOf.replace(':name', t.name) : t.name) : '' }, t && !copy ? t.url : null);
                const list = document.querySelector('#dlg-lbl [data-els]');
                order.forEach((k) => list.append(list.querySelector(`[data-el="${k}"]`)));
                list.querySelectorAll('input[name="show[]"]').forEach((i) => { i.checked = !hide.includes(i.value); });
                lblAligns(o.aligns, o.align);
                lblSync();
            }
            function lblSync() {
                const form = document.querySelector('#dlg-lbl form'), custom = form.elements.size.value === 'custom';
                form.querySelectorAll('[data-custom]').forEach((el) => { el.hidden = !custom; el.querySelector('input').disabled = !custom; el.querySelector('input').required = custom; });
                form.querySelector('[data-lbl-logo]').value = form.elements.logo_height.value;
                lblPreview();
            }
            function lblPreview() {
                clearTimeout(lblTimer);
                lblTimer = setTimeout(() => {
                    const form = document.querySelector('#dlg-lbl form'), q = new URLSearchParams(new FormData(form));
                    ['_token', '_method', '_fd', '_fd_action', 'name'].forEach((k) => q.delete(k));
                    document.querySelector('[data-lbl-wait]').hidden = false;
                    document.querySelector('[data-lbl-frame]').src = LBLT.preview + '?' + q;
                }, 250);
            }
            // نقل العنصر: السهمان، أو السحب داخل القائمة
            let lblDrag = null;
            document.addEventListener('click', (e) => {
                const b = e.target.closest('#dlg-lbl [data-move]'); if (!b) return;
                const li = b.closest('[data-el]'), to = b.dataset.move === '1' ? li.nextElementSibling : li.previousElementSibling;
                if (!to) return;
                b.dataset.move === '1' ? to.after(li) : to.before(li);
                b.focus({ preventScroll: true }); lblPreview();
            });
            document.addEventListener('dragstart', (e) => { lblDrag = e.target.closest?.('#dlg-lbl [data-el]'); if (lblDrag) { e.dataTransfer.effectAllowed = 'move'; lblDrag.classList.add('opacity-50'); } });
            document.addEventListener('dragover', (e) => {
                const over = e.target.closest?.('#dlg-lbl [data-el]');
                if (!lblDrag || !over || over === lblDrag) return;
                e.preventDefault();
                const r = over.getBoundingClientRect();
                e.clientY > r.top + r.height / 2 ? over.after(lblDrag) : over.before(lblDrag);
            });
            document.addEventListener('dragend', () => { if (lblDrag) { lblDrag.classList.remove('opacity-50'); lblDrag = null; lblPreview(); } });
            document.addEventListener('DOMContentLoaded', () => {
                const form = document.querySelector('#dlg-lbl form');
                form.addEventListener('input', (e) => { if (e.target.name === 'logo_height') form.querySelector('[data-lbl-logo]').value = e.target.value; lblPreview(); });
                form.addEventListener('change', (e) => { if (e.target.matches('[data-lbl-align-all]')) lblAligns({}, e.target.value); lblPreview(); });
                document.querySelector('[data-lbl-frame]').addEventListener('load', () => { document.querySelector('[data-lbl-wait]').hidden = true; });
            });
            // خطأ في الحفظ: تُفتح النافذة بما كُتب فيها مع ترتيب العناصر
            window.FD_REOPEN = { ...(window.FD_REOPEN || {}), 'dlg-lbl': (v, action) => {
                const { order, show = [], aligns = {}, ...rest } = v;
                openForm('dlg-lbl', rest, action);
                lblAligns(aligns, rest.align);
                const list = document.querySelector('#dlg-lbl [data-els]');
                (order || []).forEach((k) => { const li = list.querySelector(`[data-el="${k}"]`); if (li) list.append(li); });
                list.querySelectorAll('input[name="show[]"]').forEach((i) => { i.checked = show.includes(i.value); });
                lblSync();
            } };
        </script>
    @endif
</x-layouts.app>
