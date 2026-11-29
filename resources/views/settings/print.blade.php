@php
    use App\Support\InvoiceTerms;
    use App\Support\PrintTemplates as PT;
    $logoPlaces = InvoiceTerms::LOGO_PLACES['a4'] + InvoiceTerms::LOGO_PLACES['thermal'];
    $printers = ['thermal80' => 'حراري 80 ملم', 'thermal58' => 'حراري 58 ملم', 'a4' => 'A4'];
    // بيانات بطاقة القالب لنافذة التعديل والنسخ
    $js = fn ($t, $f) => ['key' => $t['key'], 'name' => $t['name'], 'format' => (string) $f, 'options' => $t['options'], 'standard' => ! $t['model'],
        'url' => $t['model'] ? route('print-templates.update', $t['model']) : route('print-templates.standard', (string) $f)];
@endphp
<x-layouts.app :title="__('الطباعة والقوالب')">
    <x-slot:actions>@if ($isOwner)<button type="button" class="btn btn-primary" onclick="tplOpen(null, 'a4')">+ {{ __('قالب جديد') }}</button>@endif</x-slot:actions>

    <div class="card min-w-0 !pt-2" data-tabs="print">
        <div class="tabs mb-4" role="tablist" aria-label="{{ __('الطباعة والقوالب') }}">
            <button type="button" role="tab" class="tab" data-tab="templates">{{ __('القوالب') }} <span class="tab-count">{{ collect($catalog)->flatten(1)->count() }}</span></button>
            <button type="button" role="tab" class="tab" data-tab="devices">{{ __('الأجهزة') }} <span class="tab-count">{{ $registers->count() }}</span></button>
            <button type="button" role="tab" class="tab" data-tab="content">{{ __('محتوى الفاتورة') }} <span class="tab-count">{{ count($terms['terms']) }}</span></button>
        </div>

        {{-- القوالب لكل نوع: القياسي أولًا ثم قوالب العميل، والافتراضي عليه شارة --}}
        <section data-panel="templates" role="tabpanel" hidden class="space-y-6">
            <p class="text-sm text-slate-500">{{ __('القالب يحدد شكل الفاتورة المطبوعة: مكان الشعار وحجمه، ومكان رسالة التذييل، وما يظهر فيها. كل صندوق يطبع بقالبه في تبويب «الأجهزة»، وإلا بالقالب الافتراضي لنوع طابعته.') }}</p>
            @unless ($terms['logo'])<p class="rounded-xl border border-amber-300 bg-amber-50 p-3 text-sm text-amber-800 dark:border-amber-800 dark:bg-amber-950 dark:text-amber-200">{{ __('لا يوجد شعار للمنشأة بعد. ارفعه من «تعديل المنشأة» في') }} <a href="{{ route('structure') }}" class="underline">{{ __('المنشأة والفروع') }}</a>.</p>@endunless
            @foreach (PT::FORMATS as $f => $label)
                <div>
                    <div class="mb-2 flex items-center justify-between gap-2">
                        <h3 class="font-bold">{{ __($label) }}</h3>
                        @if ($isOwner)<button type="button" class="btn btn-ghost !py-1.5 text-sm" onclick="tplOpen(null, @js((string) $f))">+ {{ __('قالب :format', ['format' => __($label)]) }}</button>@endif
                    </div>
                    <div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
                        @foreach ($catalog[$f] as $t)
                            @php($o = $t['options'])
                            <div class="flex flex-col rounded-xl border p-4 {{ $defaults[$f] === $t['key'] ? 'border-slate-900 dark:border-white' : 'border-slate-200 dark:border-slate-800' }}" data-tpl-card="{{ $t['key'] }}">
                                <div class="flex items-start justify-between gap-2">
                                    <div class="min-w-0"><div class="truncate font-bold">{{ $t['name'] }}</div>
                                        <div class="mt-0.5 text-xs text-slate-500">{{ $t['model'] ? __('قالب خاص') : __('قالب النظام') }}@if ($t['model']?->registers_count) · {{ __(':count جهاز', ['count' => $t['model']->registers_count]) }}@endif</div></div>
                                    @if ($defaults[$f] === $t['key'])<span class="badge shrink-0">{{ __('الافتراضي') }}</span>@endif
                                </div>
                                <ul class="mt-3 flex-1 space-y-1 text-sm text-slate-600 dark:text-slate-300">
                                    <li>{{ __('الشعار') }}: {{ __($logoPlaces[$o['logo_place']]) }}@if ($o['logo_place'] !== 'none') · <span dir="ltr">{{ $o['logo_size'] }} mm</span>@endif</li>
                                    <li>{{ __('رسالة التذييل') }}: {{ __(InvoiceTerms::FOOTER_PLACES[$o['footer_place']]) }}</li>
                                    <li class="flex flex-wrap gap-1 pt-1">
                                        @foreach (PT::FLAGS as $k => $l)
                                            @continue($k === 'show_sku' && PT::isThermal((string) $f))
                                            <span class="chip !py-0.5 text-xs {{ $o[$k] ? '' : 'line-through opacity-60' }}">{{ __($l) }}</span>
                                        @endforeach
                                        @if (PT::isThermal((string) $f))<span class="chip !py-0.5 text-xs">{{ __('الخط') }}: {{ __(PT::FONTS[$o['font']]) }}</span>@endif
                                    </li>
                                </ul>
                                <div class="mt-3 flex flex-wrap items-center gap-1 border-t border-slate-100 pt-3 dark:border-slate-800">
                                    @if ($lastInvoice)<a href="{{ route('invoices.print', [$lastInvoice, 'format' => $f === 'a4' ? 'a4' : 'thermal', 'tpl' => $t['key']] + ($f === 'a4' ? [] : ['width' => (int) $f])) }}" target="_blank" class="btn btn-ghost !px-3 !py-1 text-sm">{{ __('معاينة') }}</a>@endif
                                    @if ($isOwner)
                                        <button type="button" class="btn btn-ghost !px-3 !py-1 text-sm" onclick='tplOpen(@json($js($t, $f)))'>{{ __('تعديل') }}</button>
                                        <button type="button" class="btn btn-ghost !px-3 !py-1 text-sm" onclick='tplOpen(@json($js($t, $f)), null, true)'>{{ __('نسخ') }}</button>
                                        @if ($defaults[$f] !== $t['key'])
                                            <form method="POST" action="{{ route('print-templates.default') }}">@csrf @method('PUT')<input type="hidden" name="format" value="{{ $f }}"><input type="hidden" name="key" value="{{ $t['key'] }}"><button class="btn btn-ghost !px-3 !py-1 text-sm">{{ __('اجعله الافتراضي') }}</button></form>
                                        @endif
                                        @if ($t['model'])
                                            <form method="POST" action="{{ route('print-templates.destroy', $t['model']) }}" class="ms-auto" onsubmit="return confirm(@js(__('حذف القالب «:name»؟ الأجهزة التي تستخدمه تطبع بالقالب الافتراضي.', ['name' => $t['name']])))">@csrf @method('DELETE')
                                                <button class="act act-danger" title="{{ __('حذف') }}" aria-label="{{ __('حذف') }}"><x-icon name="trash" class="size-4" /></button></form>
                                        @endif
                                    @endif
                                </div>
                            </div>
                        @endforeach
                    </div>
                </div>
            @endforeach
        </section>

        {{-- قالب كل جهاز (صندوق) حسب نوع طابعته؛ الفارغ = الافتراضي للنوع --}}
        <section data-panel="devices" role="tabpanel" hidden>
            <p class="mb-3 text-sm text-slate-500">{{ __('كل صندوق يطبع بنوع طابعته (يُضبط من الصناديق وأجهزة الشبكة). اختر له قالبًا، أو اتركه على الافتراضي.') }}</p>
            @if ($registers->isEmpty())
                <p class="text-sm text-slate-500">{{ __('لا توجد صناديق.') }}</p>
            @else
                <form method="POST" action="{{ route('print-templates.registers') }}">
                    @csrf @method('PUT')
                    <div class="overflow-x-auto"><table class="w-full text-sm">
                        <thead><tr class="text-start text-xs text-slate-500"><th class="py-2 text-start">{{ __('الصندوق') }}</th><th class="text-start">{{ __('الطابعة') }}</th><th class="text-start">{{ __('القالب') }}</th></tr></thead>
                        <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                            @foreach ($registers as $r)
                                @php($rf = $r->printFormat())
                                <tr>
                                    <td class="py-2"><div class="font-medium">{{ $r->name }}</div><div class="text-xs text-slate-500">{{ $r->branch?->name }}</div></td>
                                    <td>{{ __($printers[$r->printer_type] ?? $r->printer_type) }}</td>
                                    <td class="py-2"><select name="registers[{{ $r->id }}]" class="input min-w-48" @disabled(! $isOwner)>
                                        <option value="">{{ __('الافتراضي (:name)', ['name' => collect($catalog[$rf])->firstWhere('key', $defaults[$rf])['name'] ?? __('القياسي')]) }}</option>
                                        @foreach (collect($catalog[$rf])->filter(fn ($t) => $t['model']) as $t)<option value="{{ $t['key'] }}" @selected($r->printTemplate?->public_id === $t['key'])>{{ $t['name'] }}</option>@endforeach
                                    </select></td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table></div>
                    @if ($isOwner)<div class="mt-3 flex justify-end"><button class="btn btn-primary">{{ __('حفظ قوالب الأجهزة') }}</button></div>@endif
                </form>
            @endif
        </section>

        {{-- المحتوى المشترك بين القوالب: الرسالة الختامية والتذييل والشروط ونسخة المحاسبة --}}
        <section data-panel="content" role="tabpanel" hidden>
            <form method="POST" action="{{ route('manage.invoice-settings') }}" class="space-y-4" id="invoiceTermsForm">
                @csrf @method('PUT')
                <fieldset @disabled(! $isOwner) class="space-y-4">
                <div class="grid gap-4 md:grid-cols-2">
                    <div><label class="label">{{ __('الرسالة الختامية') }}</label><input name="closing" class="input" maxlength="300" value="{{ $est->settings['invoice']['closing'] ?? '' }}" placeholder="{{ __(\App\Support\InvoiceTerms::DEFAULT_CLOSING) }}"><p class="mt-1 text-xs text-slate-500">{{ __('تظهر في آخر الفاتورة قبل الشروط.') }}</p></div>
                    <div><label class="label">{{ __('رسالة التذييل (اختيارية)') }}</label><textarea name="footer" class="input" rows="2" maxlength="500" placeholder="{{ __('مثل: رسالة تضامن، أو إعلان عن عرض أو فرع جديد') }}">{{ $terms['footer'] }}</textarea><p class="mt-1 text-xs text-slate-500">{{ __('مكانها (أعلى الفاتورة أو أسفلها) يحدده قالب كل نوع طباعة.') }}</p></div>
                    <div><label class="label">{{ __('مكان طباعة الشروط في فاتورة A4') }}</label>
                        <div class="flex flex-wrap gap-2">
                            @foreach (\App\Support\InvoiceTerms::POSITIONS as $k => $l)
                                <label class="chip cursor-pointer"><input type="radio" name="position" value="{{ $k }}" class="sr-only" @checked($terms['position'] === $k)> {{ __($l) }}</label>
                            @endforeach
                        </div>
                    </div>
                    <div class="md:col-span-2 rounded-xl border border-slate-200 p-3 dark:border-slate-800">
                        <label class="flex items-center gap-2 text-sm font-bold"><input type="hidden" name="accounting_copy" value="0"><input type="checkbox" name="accounting_copy" value="1" @checked($terms['accounting_copy'])> {{ __('نسخة المحاسبة') }}</label>
                        <p class="mt-1 text-xs text-slate-500">{{ __('نسخة ثالثة من الفاتورة تحمل علامة «نسخة المحاسبة» وفي آخرها أوامر الفسح وحالة تسليمها، تُطبع من نافذة «تم» في نقطة البيع ومن صفحة الفاتورة.') }}</p>
                    </div>
                </div>
                <div>
                    <div class="mb-2 flex items-center justify-between gap-2"><span class="font-bold">{{ __('بنود الشروط') }}</span><span class="text-xs text-slate-500">{{ __('مثل شروط الاستبدال والاسترجاع والضمان. تُرقَّم بالترتيب.') }}</span></div>
                    <ol class="space-y-2" data-terms>
                        @foreach ($terms['terms'] ?: ($isOwner ? \App\Support\InvoiceTerms::SUGGESTED : []) as $i => $t)
                            <li class="grid gap-2 rounded-xl border border-slate-200 p-3 sm:grid-cols-[12rem_1fr_auto] dark:border-slate-800" data-term>
                                <input name="terms[{{ $i }}][title]" class="input" maxlength="80" value="{{ $t['title'] ?? '' }}" placeholder="{{ __('العنوان (اختياري)') }}">
                                <textarea name="terms[{{ $i }}][text]" class="input" rows="2" maxlength="600" placeholder="{{ __('نص البند') }}">{{ $t['text'] }}</textarea>
                                <button type="button" class="act act-danger self-start" title="{{ __('حذف البند') }}" aria-label="{{ __('حذف البند') }}" onclick="this.closest('[data-term]').remove()"><x-icon name="trash" class="size-4" /></button>
                            </li>
                        @endforeach
                    </ol>
                    @if (! $terms['terms'] && $isOwner)<p class="mt-2 text-xs text-amber-600 dark:text-amber-400">{{ __('هذه بنود مقترحة ولم تُحفظ بعد: عدّلها أو احذفها ثم احفظ.') }}</p>@endif
                    <template data-term-tpl>
                        <li class="grid gap-2 rounded-xl border border-slate-200 p-3 sm:grid-cols-[12rem_1fr_auto] dark:border-slate-800" data-term>
                            <input name="terms[__i__][title]" class="input" maxlength="80" placeholder="{{ __('العنوان (اختياري)') }}">
                            <textarea name="terms[__i__][text]" class="input" rows="2" maxlength="600" placeholder="{{ __('نص البند') }}"></textarea>
                            <button type="button" class="act act-danger self-start" title="{{ __('حذف البند') }}" aria-label="{{ __('حذف البند') }}" onclick="this.closest('[data-term]').remove()"><x-icon name="trash" class="size-4" /></button>
                        </li>
                    </template>
                    @if ($isOwner)<button type="button" class="btn btn-ghost mt-2" onclick="const f = this.closest('form'), tpl = f.querySelector('[data-term-tpl]'); f.querySelector('[data-terms]').insertAdjacentHTML('beforeend', tpl.innerHTML.replaceAll('__i__', Date.now())); f.querySelector('[data-terms] [data-term]:last-child textarea').focus()">+ {{ __('بند جديد') }}</button>@endif
                </div>
                </fieldset>
                <div class="flex flex-wrap justify-end gap-2">
                    @if ($lastInvoice)<a href="{{ route('invoices.print', [$lastInvoice, 'format' => 'a4']) }}" target="_blank" class="btn btn-ghost">{{ __('معاينة على آخر فاتورة') }}</a>@endif
                    @if ($isOwner)<button class="btn btn-primary">{{ __('حفظ إعدادات الفاتورة') }}</button>@endif
                </div>
            </form>
        </section>
    </div>

    @if ($isOwner)
        {{-- نافذة القالب: الخيارات يمينًا، والمعاينة الحية على آخر فاتورة يسارًا (invoices.print?tpl&preview) --}}
        <x-form-dialog id="dlg-tpl" :label="__('قالب طباعة')" :action="route('print-templates.store')" size="max-w-6xl">
            <div class="grid gap-5 sm:col-span-2 lg:grid-cols-[20rem_1fr]">
                <div class="space-y-3">
                    <div data-tpl-name><label class="label">{{ __('اسم القالب') }}</label><input name="name" class="input" maxlength="80" required placeholder="{{ __('مثل: إيصال مختصر') }}"></div>
                    <div><label class="label">{{ __('نوع الطباعة') }}</label><select name="format" class="input" data-on-open onchange="tplSync()">@foreach (PT::FORMATS as $f => $l)<option value="{{ $f }}">{{ __($l) }}</option>@endforeach</select></div>
                    <div><label class="label">{{ __('مكان الشعار') }}</label><select name="logo_place" class="input">@foreach (InvoiceTerms::LOGO_PLACES as $g => $opts)@foreach ($opts as $v => $l)<option value="{{ $v }}" data-g="{{ $g }}">{{ __($l) }}</option>@endforeach @endforeach</select></div>
                    <label class="block"><span class="flex items-center justify-between text-sm"><span class="label !mb-0">{{ __('ارتفاع الشعار') }}</span><span class="tabular-nums text-slate-500" dir="ltr"><output data-tpl-size></output> mm</span></span>
                        <input type="range" name="logo_size" step="1" class="mt-2 w-full accent-black dark:accent-white"></label>
                    <div><label class="label">{{ __('مكان رسالة التذييل') }}</label><select name="footer_place" class="input">@foreach (InvoiceTerms::FOOTER_PLACES as $v => $l)<option value="{{ $v }}">{{ __($l) }}</option>@endforeach</select></div>
                    <div class="space-y-2 rounded-xl border border-slate-200 p-3 dark:border-slate-800">
                        @foreach (PT::FLAGS as $k => $l)
                            <label class="flex items-center gap-2 text-sm" @if ($k === 'show_sku') data-only="a4" @endif><input type="hidden" name="{{ $k }}" value="0"><input type="checkbox" name="{{ $k }}" value="1"> {{ __($l) }}</label>
                        @endforeach
                    </div>
                    <div data-only="thermal"><label class="label">{{ __('حجم الخط') }}</label><select name="font" class="input">@foreach (PT::FONTS as $v => $l)<option value="{{ $v }}">{{ __($l) }}</option>@endforeach</select></div>
                    <div><label class="label">{{ __('رسالة ختامية خاصة بالقالب') }}</label><input name="closing" class="input" maxlength="300" placeholder="{{ $terms['closing'] }}"><p class="mt-1 text-xs text-slate-500">{{ __('اتركها فارغة لتُطبع الرسالة العامة.') }}</p></div>
                </div>
                <div class="min-w-0">
                    @if ($lastInvoice)
                        <div class="mb-1 flex items-center justify-between text-xs text-slate-500"><span>{{ __('معاينة حية على آخر فاتورة :number', ['number' => $lastInvoice->number]) }}</span><span data-tpl-wait hidden>{{ __('جارٍ التحميل…') }}</span></div>
                        <iframe data-tpl-frame title="{{ __('معاينة') }}" class="h-[68vh] w-full rounded-xl border border-slate-200 bg-zinc-200 dark:border-slate-700"></iframe>
                    @else
                        <div class="grid h-full min-h-60 place-items-center rounded-xl border border-dashed border-slate-300 p-6 text-center text-sm text-slate-500 dark:border-slate-700">{{ __('المعاينة الحية تظهر بعد إصدار أول فاتورة.') }}</div>
                    @endif
                </div>
            </div>
        </x-form-dialog>
        <script>
            const TPL = { print: @js($lastInvoice ? route('invoices.print', $lastInvoice) : null), sizes: @js(InvoiceTerms::LOGO_SIZES), store: @js(route('print-templates.store')), copyOf: @js(__('نسخة من :name')) };
            let tplKey = null, tplTimer = null;
            // t: بيانات البطاقة (التعديل أو النسخ)، وبدونها قالب جديد من القياسي للنوع
            function tplOpen(t, format = null, copy = false) {
                const dlg = document.getElementById('dlg-tpl'), std = @js(collect($catalog)->map(fn ($c) => $c[0]['options']));
                const f = t ? t.format : format, o = t ? t.options : std[f];
                const values = { ...o, name: t ? (copy ? TPL.copyOf.replace(':name', t.name) : t.name) : '', format: f, closing: o.closing ?? '' };
                tplKey = t && !copy ? t.key : (t ? t.key : 'standard');
                openForm('dlg-tpl', values, t && !copy ? t.url : null);
                const form = dlg.querySelector('form'), name = form.elements.name;
                const standard = !!(t && t.standard && !copy);
                dlg.querySelector('[data-tpl-name]').hidden = standard; name.disabled = standard; name.required = !standard;
                form.elements.format.disabled = !!(t && !copy);
                if (standard) dlg.querySelector('[data-title]').textContent = @js(__('تعديل القالب القياسي')) + ' — ' + form.elements.format.selectedOptions[0].text;
                tplSync();
            }
            function tplSync() {
                const form = document.querySelector('#dlg-tpl form'), f = form.elements.format.value, g = f === 'a4' ? 'a4' : 'thermal';
                form.querySelectorAll('[data-only]').forEach((el) => { el.hidden = el.dataset.only !== g; });
                const place = form.elements.logo_place;
                [...place.options].forEach((o) => { o.hidden = o.dataset.g !== g; });
                if (place.selectedOptions[0]?.dataset.g !== g) place.value = [...place.options].find((o) => o.dataset.g === g).value;
                const r = form.elements.logo_size, [, min, max] = TPL.sizes[f];
                r.min = min; r.max = max; form.querySelector('[data-tpl-size]').value = r.value;
                tplPreview();
            }
            function tplPreview() {
                const form = document.querySelector('#dlg-tpl form'), frame = document.querySelector('[data-tpl-frame]');
                if (!frame || !TPL.print) return;
                clearTimeout(tplTimer);
                tplTimer = setTimeout(() => {
                    const f = form.elements.format.value, q = new URLSearchParams({ format: f === 'a4' ? 'a4' : 'thermal', tpl: tplKey || 'standard' });
                    if (f !== 'a4') q.set('width', f);
                    ['logo_place', 'logo_size', 'footer_place', 'font', 'closing'].forEach((k) => q.set(`preview[${k}]`, form.elements[k].value));
                    @foreach (array_keys(PT::FLAGS) as $k) q.set('preview[{{ $k }}]', form.querySelector('input[type=checkbox][name={{ $k }}]').checked ? 1 : 0); @endforeach
                    document.querySelector('[data-tpl-wait]').hidden = false;
                    frame.src = TPL.print + '?' + q;
                }, 250);
            }
            document.addEventListener('DOMContentLoaded', () => {
                const form = document.querySelector('#dlg-tpl form'), frame = document.querySelector('[data-tpl-frame]');
                form.addEventListener('input', (e) => { if (e.target.name === 'logo_size') form.querySelector('[data-tpl-size]').value = e.target.value; tplPreview(); });
                form.addEventListener('change', tplPreview);
                // شريط صفحة الطباعة لا يلزم داخل المعاينة
                frame?.addEventListener('load', () => { try { frame.contentDocument.querySelector('[data-pd-toolbar]')?.remove(); } catch {} document.querySelector('[data-tpl-wait]').hidden = true; });
            });
        </script>
    @endif
</x-layouts.app>
