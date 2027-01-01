@php
    use App\Support\InvoiceTerms;
    use App\Support\PrintTemplates as PT;
    $logoPlaces = InvoiceTerms::LOGO_PLACES['a4'] + InvoiceTerms::LOGO_PLACES['thermal'];
    $printers = ['thermal80' => 'حراري 80 ملم', 'thermal58' => 'حراري 58 ملم', 'a4' => 'A4'];
    // بيانات بطاقة القالب لنافذة التعديل والنسخ
    $js = fn ($t, $f) => ['key' => $t['key'], 'name' => $t['name'], 'format' => (string) $f, 'options' => $t['options'], 'standard' => ! $t['model'],
        'url' => $t['model'] ? route('print-templates.update', $t['model']) : route('print-templates.standard', (string) $f)];
    $isInvoice = $doc === PT::INVOICE;
    $hasLh = \App\Support\Letterhead::supports($doc);
    $docName = PT::docName($doc, $est);
    $taxFree = PT::taxFree($est);
    $formats = PT::formatsOf($doc);
    $firstFormat = (string) array_key_first($formats);
    $preview = fn (string $f, string $key) => isset($sample['urls'][$f]) ? $sample['urls'][$f].(str_contains($sample['urls'][$f], '?') ? '&' : '?').'tpl='.$key : null;
    // الأجهزة ومحتوى الفاتورة للفاتورة دائمًا
    $invCatalog = $invoiceCatalog ?? $catalog;
    $footerPlaces = collect(InvoiceTerms::FOOTER_PLACES)->map(fn ($l) => $isInvoice ? __($l) : str_ireplace(__('الفاتورة'), __('المستند'), __($l)));
@endphp
<x-layouts.app :title="__('الطباعة والقوالب')">
    <x-slot:actions>@if ($isOwner)<button type="button" class="btn btn-primary" onclick="tplOpen(null, @js($firstFormat))">+ {{ __('قالب جديد') }}</button>@endif</x-slot:actions>

    <div class="card min-w-0 !pt-2" data-tabs="print">
        <div class="tabs mb-4" role="tablist" aria-label="{{ __('الطباعة والقوالب') }}">
            <button type="button" role="tab" class="tab" data-tab="templates">{{ __('القوالب') }} <span class="tab-count">{{ $counts->sum() }}</span></button>
            <button type="button" role="tab" class="tab" data-tab="devices">{{ __('الأجهزة') }} <span class="tab-count">{{ $registers->count() }}</span></button>
            <button type="button" role="tab" class="tab" data-tab="content">{{ __('محتوى الفاتورة') }} <span class="tab-count">{{ count($terms['terms']) }}</span></button>
            <button type="button" role="tab" class="tab" data-tab="receipt">{{ __('سند استلام العميل') }}</button>
        </div>

        {{-- كل المستندات المطبوعة يمينًا (مجمّعة)، وقوالب المستند المختار لكل نوع: القياسي أولًا ثم قوالب العميل، والافتراضي عليه شارة --}}
        <section data-panel="templates" role="tabpanel" hidden>
            <div class="grid gap-5 lg:grid-cols-[15rem_1fr]">
                @include('settings.print-nav')
                <div class="min-w-0 space-y-6">
                    <div>
                        <h2 class="text-lg font-bold">{{ __($docName) }}</h2>
                        <p class="mt-1 text-sm text-slate-500">{{ $isInvoice
                            ? __('القالب يحدد شكل الفاتورة المطبوعة: مكان الشعار وحجمه، ومكان رسالة التذييل، وما يظهر فيها. كل صندوق يطبع بقالبه في تبويب «الأجهزة»، وإلا بالقالب الافتراضي لنوع طابعته.')
                            : __('القالب يحدد مكان الشعار وحجمه، ومكان رسالة التذييل، وملاحظة تُطبع في آخر المستند. يُطبع المستند بالقالب الافتراضي لنوعه.') }}</p>
                    </div>
                    @unless ($terms['logo'])<p class="rounded-xl border border-amber-300 bg-amber-50 p-3 text-sm text-amber-800 dark:border-amber-800 dark:bg-amber-950 dark:text-amber-200">{{ __('لا يوجد شعار للمنشأة بعد. ارفعه من «تعديل المنشأة» في') }} <a href="{{ route('structure') }}" class="underline">{{ __('المنشأة') }}</a>.</p>@endunless
                    @foreach ($formats as $f => $label)
                        <div>
                            <div class="mb-2 flex items-center justify-between gap-2">
                                <h3 class="font-bold">{{ __($label) }}</h3>
                                @if ($isOwner)<button type="button" class="btn btn-ghost !py-1.5 text-sm" onclick="tplOpen(null, @js((string) $f))">+ {{ __('قالب :format', ['format' => __($label)]) }}</button>@endif
                            </div>
                            <div class="grid gap-3 sm:grid-cols-2 2xl:grid-cols-3">
                                @foreach ($catalog[$f] as $t)
                                    @php $o = $t['options']; @endphp
                                    <div class="flex flex-col rounded-xl border p-4 {{ $defaults[$f] === $t['key'] ? 'border-slate-900 dark:border-white' : 'border-slate-200 dark:border-slate-800' }}" data-tpl-card="{{ $t['key'] }}">
                                        <div class="flex items-start justify-between gap-2">
                                            <div class="min-w-0"><div class="truncate font-bold">{{ $t['name'] }}</div>
                                                <div class="mt-0.5 text-xs text-slate-500">{{ $t['model'] ? __('قالب خاص') : __('قالب النظام') }}@if ($t['model']?->registers_count) · {{ __(':count جهاز', ['count' => $t['model']->registers_count]) }}@endif</div></div>
                                            @if ($defaults[$f] === $t['key'])<span class="badge shrink-0">{{ __('الافتراضي') }}</span>@endif
                                        </div>
                                        <ul class="mt-3 flex-1 space-y-1 text-sm text-slate-600 dark:text-slate-300">
                                            <li>{{ __('الشعار') }}: {{ __($logoPlaces[$o['logo_place']]) }}@if ($o['logo_place'] !== 'none') · <span dir="ltr">{{ $o['logo_size'] }} mm</span>@endif</li>
                                            <li>{{ __('رسالة التذييل') }}: {{ $footerPlaces[$o['footer_place']] }}</li>
                                            @if ($isInvoice)
                                                {{-- المخفي من العناصر (الأقسام والحقول)، والخط في الحراري --}}
                                                @php
                                                    $g = PT::group((string) $f);
                                                    $off = collect(PT::BLOCKS[$g])->keys()->filter(fn ($k) => $k === 'terms' ? ! $o['show_terms'] : ! PT::shows($o, $k, $g === 'a4' ? 'a4' : '80', $taxFree))->map(fn ($k) => PT::blocks($g, $taxFree)[$k][0])
                                                        ->merge(collect(PT::FIELDS[$g])->filter(fn ($fl, $k) => isset($o[$k]) && is_bool($o[$k]) ? ! $o[$k] : in_array($k, $o['hide'], true))->map(fn ($fl) => $fl[0]));
                                                @endphp
                                                <li class="flex flex-wrap gap-1 pt-1">
                                                    @forelse ($off as $l)<span class="chip !py-0.5 text-xs line-through opacity-60">{{ __($l) }}</span>@empty<span class="text-xs text-slate-500">{{ __('كل العناصر ظاهرة') }}</span>@endforelse
                                                    @if (PT::isThermal((string) $f))<span class="chip !py-0.5 text-xs">{{ __('الخط') }}: {{ __(PT::FONTS[$o['font']]) }}</span>@endif
                                                    @if (PT::hasBanner($o))<span class="chip !py-0.5 text-xs">{{ __('لافتة الإيصال') }}: {{ Str::limit($o['banner_title'] ?? $o['banner_tagline'] ?? $o['banner_text'] ?? $o['banner_box_title'] ?? $o['banner_box_text'], 30) }}</span>@endif
                                                </li>
                                            @elseif ($o['note'])
                                                <li class="line-clamp-2 text-xs text-slate-500">{{ __('ملاحظة') }}: {{ $o['note'] }}</li>
                                            @endif
                                        </ul>
                                        <div class="mt-3 flex flex-wrap items-center gap-1 border-t border-slate-100 pt-3 dark:border-slate-800">
                                            @if ($url = $preview((string) $f, $t['key']))<a href="{{ $url }}" target="_blank" class="btn btn-ghost !px-3 !py-1 text-sm">{{ __('معاينة') }}</a>@endif
                                            @if ($isOwner)
                                                <button type="button" class="btn btn-ghost !px-3 !py-1 text-sm" onclick='tplOpen(@json($js($t, $f)))'>{{ __('تعديل') }}</button>
                                                <button type="button" class="btn btn-ghost !px-3 !py-1 text-sm" onclick='tplOpen(@json($js($t, $f)), null, true)'>{{ __('نسخ') }}</button>
                                                @if ($defaults[$f] !== $t['key'])
                                                    <form method="POST" action="{{ route('print-templates.default') }}">@csrf @method('PUT')<input type="hidden" name="document" value="{{ $doc }}"><input type="hidden" name="format" value="{{ $f }}"><input type="hidden" name="key" value="{{ $t['key'] }}"><button class="btn btn-ghost !px-3 !py-1 text-sm">{{ __('اجعله الافتراضي') }}</button></form>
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
                </div>
            </div>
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
                                @php $rf = $r->printFormat(); @endphp
                                <tr>
                                    <td class="py-2"><div class="font-medium">{{ $r->name }}</div><div class="text-xs text-slate-500">{{ $r->branch?->name }}</div></td>
                                    <td>{{ __($printers[$r->printer_type] ?? $r->printer_type) }}</td>
                                    <td class="py-2"><select name="registers[{{ $r->id }}]" class="input min-w-48" @disabled(! $isOwner)>
                                        <option value="">{{ __('الافتراضي (:name)', ['name' => collect($invCatalog[$rf])->firstWhere('key', $invoiceDefaults[$rf])['name'] ?? __('القياسي')]) }}</option>
                                        @foreach (collect($invCatalog[$rf])->filter(fn ($t) => $t['model']) as $t)<option value="{{ $t['key'] }}" @selected($r->printTemplate?->public_id === $t['key'])>{{ $t['name'] }}</option>@endforeach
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
                    {{-- نص مشاركة الفاتورة بواتساب (TAS-3280) --}}
                    <div class="md:col-span-2"><label class="label" for="inv-share">{{ __('نص مشاركة الفاتورة بواتساب') }}</label>
                        <textarea id="inv-share" name="share_text" class="input" rows="3" maxlength="500" placeholder="{{ __('مرحبًا {name}،') }}&#10;{{ __('شكرًا لتسوقك من {store}.') }}&#10;{{ __('مرفق فاتورتك رقم {number} بمبلغ {total}.') }}">{{ $est->settings['invoice']['share_text'] ?? '' }}</textarea>
                        <p class="mt-1 text-xs text-slate-500">{{ __('يُرسل مع ملف الفاتورة من نقطة البيع وصفحة الفاتورة. المتغيرات: :vars. وسطر {name} يُحذف حين لا عميل للفاتورة. فارغ = النص الافتراضي.', ['vars' => implode(' ', \App\Http\Controllers\PosController::SHARE_VARIABLES)]) }}</p>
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
                    <a href="{{ route('print-templates.sample', [PT::INVOICE, 'a4']) }}" target="_blank" class="btn btn-ghost">{{ __('معاينة على فاتورة عيّنة') }}</a>
                    @if ($isOwner)<button class="btn btn-primary">{{ __('حفظ إعدادات الفاتورة') }}</button>@endif
                </div>
            </form>
        </section>

        {{-- سند استلام العميل (TAS-2757): متى يُنشأ تلقائيًا، ونص الإقرار --}}
        <section data-panel="receipt" role="tabpanel" hidden>
            @php $dr = \App\Services\DeliveryReceipts::settings($est); $drOpts = \App\Http\Controllers\DeliveryReceiptController::options($est->id); @endphp
            <form method="POST" action="{{ route('manage.delivery-receipt') }}" class="space-y-4" id="receiptSettingsForm">
                @csrf @method('PUT')
                <fieldset @disabled(! $isOwner) class="space-y-4">
                <p class="text-sm text-slate-500">{{ __('سند يوقّعه العميل عند استلام البضاعة: الأصناف والكميات والأرقام التسلسلية والضمان، وبيانات المستلم، وإقرار بالاستلام بحالة سليمة، وتوقيعه وختم المنشأة. يُطبع مع الفاتورة أو وحده، ويُوقَّع على الشاشة أو تُرفع صورته بعد التوقيع الورقي.') }}</p>
                <label class="flex items-center gap-2 font-bold"><input type="hidden" name="enabled" value="0"><input type="checkbox" name="enabled" value="1" @checked($dr['enabled'])> {{ __('إنشاء السند تلقائيًا للفواتير التالية') }}</label>
                <div class="grid gap-4 md:grid-cols-2">
                    <div><label class="label" for="drMin">{{ __('فاتورة بمبلغ') }}</label><div class="flex items-center gap-2"><input id="drMin" name="min_total" type="number" step="0.01" min="0" class="input" dir="ltr" value="{{ $dr['min_total'] }}" placeholder="5000"><span class="shrink-0 text-sm text-slate-500">{{ __('ريال فأكثر') }}</span></div><p class="mt-1 text-xs text-slate-500">{{ __('اتركه فارغًا إن لم ترد شرط المبلغ.') }}</p></div>
                    <div>
                        <label class="flex items-center gap-2 text-sm font-bold"><input type="hidden" name="courier" value="0"><input type="checkbox" name="courier" value="1" @checked($dr['courier'])> {{ __('طلبات المتجر الإلكتروني التي يسلّمها المندوب') }}</label>
                        <p class="mt-1 text-xs text-slate-500">{{ __('يوقّع العميل للمندوب عند التسليم من تطبيق الموظف أو من صفحة الفاتورة.') }}</p>
                    </div>
                    <div>
                        <span class="label">{{ __('تصنيفات تتطلب سند استلام') }}</span>
                        <div class="max-h-56 space-y-1 overflow-y-auto rounded-xl border border-slate-200 p-2 dark:border-slate-800">
                            @forelse ($drOpts['categories'] as $c)
                                <label class="flex items-center gap-2 text-sm" style="padding-inline-start: {{ $c->depth * 1.25 }}rem"><input type="checkbox" name="category_ids[]" value="{{ $c->id }}" @checked(in_array($c->id, $dr['category_ids'], true))> {{ $c->label() }}</label>
                            @empty
                                <p class="text-sm text-slate-500">{{ __('لا توجد تصنيفات.') }}</p>
                            @endforelse
                        </div>
                        <p class="mt-1 text-xs text-slate-500">{{ __('التصنيف يشمل تصنيفاته الفرعية.') }}</p>
                    </div>
                    <div>
                        <span class="label">{{ __('أصناف تتطلب سند استلام') }} <span class="text-xs font-normal text-slate-500" data-dr-count></span></span>
                        <input type="search" class="input mb-2" placeholder="{{ __('ابحث بالاسم أو الرمز') }}" data-dr-search>
                        <div class="max-h-44 space-y-1 overflow-y-auto rounded-xl border border-slate-200 p-2 dark:border-slate-800" data-dr-products>
                            @foreach ($drOpts['products']->sortByDesc(fn ($p) => in_array($p->id, $dr['product_ids'], true))->values() as $p)
                                <label class="flex items-center gap-2 text-sm" data-dr-item="{{ mb_strtolower($p->name.' '.$p->sku) }}"><input type="checkbox" name="product_ids[]" value="{{ $p->id }}" @checked(in_array($p->id, $dr['product_ids'], true))> <span class="min-w-0 flex-1 truncate">{{ $p->name }}</span> @if ($p->sku)<bdi dir="ltr" class="text-xs text-slate-500">{{ $p->sku }}</bdi>@endif</label>
                            @endforeach
                        </div>
                    </div>
                    <div class="md:col-span-2"><label class="label" for="drAck">{{ __('نص الإقرار') }}</label><textarea id="drAck" name="ack" class="input" rows="3" maxlength="600" placeholder="{{ __(\App\Services\DeliveryReceipts::DEFAULT_ACK) }}">{{ $est->settings['delivery_receipt']['ack'] ?? '' }}</textarea></div>
                </div>
                <p class="text-xs text-slate-500">{{ __('وفي كل فاتورة بيع زر «إنشاء سند استلام» في قائمة الطباعة لأي فاتورة أخرى. وشكل السند (الشعار والتذييل والملاحظة) من قالب «سند استلام العميل» في تبويب القوالب.') }}</p>
                </fieldset>
                @if ($isOwner)<div class="flex flex-wrap justify-end gap-2"><a href="{{ route('reports.show', 'unsigned-receipts') }}" class="btn btn-ghost">{{ __('تقرير السندات غير الموقّعة') }}</a><button class="btn btn-primary">{{ __('حفظ إعداد سند الاستلام') }}</button></div>@endif
            </form>
            <script>
                (() => {
                    const box = document.querySelector('[data-dr-products]'), q = document.querySelector('[data-dr-search]'), n = document.querySelector('[data-dr-count]');
                    const count = () => { const c = box.querySelectorAll('input:checked').length; n.textContent = c ? '(' + c + ')' : ''; };
                    q.addEventListener('input', () => { const v = q.value.trim().toLowerCase(); box.querySelectorAll('[data-dr-item]').forEach(l => { l.hidden = v && !l.dataset.drItem.includes(v); }); });
                    box.addEventListener('change', count); count();
                })();
            </script>
        </section>
    </div>

    @if ($isOwner)
        {{-- نافذة القالب: الخيارات يمينًا، والمعاينة الحية على آخر مستند من نوعه يسارًا (?tpl&preview) --}}
        <x-form-dialog id="dlg-tpl" :label="__('قالب :doc', ['doc' => __($docName)])" :action="route('print-templates.store')" size="max-w-6xl">
            <div class="grid gap-5 sm:col-span-2 lg:grid-cols-[25rem_1fr]">
                <div class="space-y-3">
                    <input type="hidden" name="document" value="{{ $doc }}">
                    <div data-tpl-name><label class="label">{{ __('اسم القالب') }}</label><input name="name" class="input" maxlength="80" required placeholder="{{ __('مثل: إيصال مختصر') }}"></div>
                    <div><label class="label">{{ __('نوع الطباعة') }}</label><select name="format" class="input" data-on-open onchange="tplSync()">@foreach ($formats as $f => $l)<option value="{{ $f }}">{{ __($l) }}</option>@endforeach</select></div>
                    <div @if ($hasLh) data-lh-logo hidden @endif><label class="label">{{ __('مكان الشعار') }}</label><select name="logo_place" class="input">@foreach (InvoiceTerms::LOGO_PLACES as $g => $opts)@foreach ($opts as $v => $l)<option value="{{ $v }}" data-g="{{ $g }}">{{ __($l) }}</option>@endforeach @endforeach</select></div>
                    <label class="block"><span class="flex items-center justify-between text-sm"><span class="label !mb-0">{{ __('ارتفاع الشعار') }}</span><span class="tabular-nums text-slate-500" dir="ltr"><output data-tpl-size></output> mm</span></span>
                        <input type="range" name="logo_size" step="1" class="mt-2 w-full accent-black dark:accent-white"></label>
                    <div><label class="label">{{ __('مكان رسالة التذييل') }}</label><select name="footer_place" class="input">@foreach ($footerPlaces as $v => $l)<option value="{{ $v }}">{{ $l }}</option>@endforeach</select></div>
                    @if ($isInvoice)
                    @include('settings.print-layout')
                    <div data-only="thermal" class="grid gap-2 sm:grid-cols-2">
                        <div><label class="label">{{ __('حجم الخط') }}</label><select name="font" class="input">@foreach (PT::FONTS as $v => $l)<option value="{{ $v }}">{{ __($l) }}</option>@endforeach</select></div>
                        <div><label class="label">{{ __('حجم رمز QR') }}</label><select name="qr_size" class="input">@foreach (PT::QR_SIZES as $v => $l)<option value="{{ $v }}">{{ __($l) }}</option>@endforeach</select></div>
                    </div>
                    {{-- لافتة الإيصال (TAS-3226): رسالة بارزة فوق الشعار، ولا تُطبع إن خلت نصوصها --}}
                    <fieldset data-only="thermal" data-banner class="space-y-3 rounded-xl border border-slate-200 p-3 dark:border-slate-700">
                        <legend class="px-1 font-bold">{{ __('لافتة الإيصال') }}</legend>
                        <p class="text-xs text-slate-500">{{ __('رسالة بارزة فوق الشعار، مثل تهنئة بمناسبة أو حملة أو عرض. اترك النصوص فارغة لإخفائها.') }}</p>
                        <div><label class="label">{{ __('عنوان اللافتة') }}</label><textarea name="banner_title" class="input" rows="2" maxlength="120" placeholder="{{ __('مثل: كل عام وأنتم بخير') }}"></textarea></div>
                        <div><label class="label">{{ __('نص اللافتة') }}</label><textarea name="banner_text" class="input" rows="3" maxlength="600"></textarea></div>
                        <div><label class="label">{{ __('سطر بارز') }}</label><input name="banner_tagline" class="input" maxlength="160"></div>
                        <div><label class="label">{{ __('عنوان الصندوق') }}</label><input name="banner_box_title" class="input" maxlength="120"></div>
                        <div><label class="label">{{ __('نص الصندوق') }}</label><textarea name="banner_box_text" class="input" rows="2" maxlength="400"></textarea><p class="mt-1 text-xs text-slate-500">{{ __('يُطبع داخل إطار بزوايا مستديرة تحت السطر البارز.') }}</p></div>
                        <div class="grid gap-2 sm:grid-cols-3">
                            <div><label class="label">{{ __('حجم العنوان') }}</label><select name="banner_size" class="input">@foreach (PT::BANNER_SIZES as $v => $l)<option value="{{ $v }}">{{ __($l) }}</option>@endforeach</select></div>
                            <div><label class="label">{{ __('الإطار') }}</label><select name="banner_frame" class="input">@foreach (PT::BANNER_FRAMES as $v => $l)<option value="{{ $v }}">{{ __($l) }}</option>@endforeach</select></div>
                            <div><label class="label">{{ __('مكان اللافتة') }}</label><select name="banner_place" class="input">@foreach (PT::BANNER_PLACES as $v => $l)<option value="{{ $v }}">{{ __($l) }}</option>@endforeach</select></div>
                        </div>
                        <p class="text-xs text-slate-500">{{ __('إذا كان الشعار في مكان اللافتة نفسه، يُطبع داخل إطارها تحت الرسالة.') }}</p>
                    </fieldset>
                    {{-- الرمز الترويجي (TAS-3701): رمز QR بوجهة يختارها التاجر، منفصل عن رمز هيئة الزكاة --}}
                    <fieldset data-only="thermal" data-promo class="space-y-3 rounded-xl border border-slate-200 p-3 dark:border-slate-700">
                        <legend class="px-1 font-bold">{{ __('الرمز الترويجي') }}</legend>
                        <p class="text-xs text-slate-500">{{ __('رمز QR يروّج لمتجرك، منفصل عن رمز هيئة الزكاة. ترتيبه وظهوره من قائمة الأقسام.') }}</p>
                        <div class="grid gap-2 sm:grid-cols-2">
                            <div><label class="label">{{ __('وجهة الرمز') }}</label><select name="promo_target" class="input" onchange="this.form.querySelector('[data-promo-url]').hidden = this.value !== 'url'">@foreach (PT::PROMO_TARGETS as $v => $l)<option value="{{ $v }}">{{ __($l) }}</option>@endforeach</select></div>
                            <div><label class="label">{{ __('النص فوق الرمز') }}</label><input name="promo_text" class="input" maxlength="120" placeholder="{{ __('مثل: امسح الرمز وانضم لبطاقة الولاء') }}"></div>
                        </div>
                        <div data-promo-url hidden><label class="label">{{ __('الرابط') }}</label><input name="promo_url" type="url" class="input" dir="ltr" maxlength="300" placeholder="https://"></div>
                    </fieldset>
                    <div><label class="label">{{ __('رسالة ختامية خاصة بالقالب') }}</label><input name="closing" class="input" maxlength="300" placeholder="{{ $terms['closing'] }}"><p class="mt-1 text-xs text-slate-500">{{ __('اتركها فارغة لتُطبع الرسالة العامة.') }}</p></div>
                    @else
                    @if ($hasLh)
                    {{-- ترويسة المستند (TAS-3230): الشكل، وسطر النشاط، وما يُطبع من بيانات المنشأة والفرع --}}
                    @php $LH = \App\Support\Letterhead::class; @endphp
                    <fieldset data-lh class="space-y-3 rounded-xl border border-slate-200 p-3 dark:border-slate-700">
                        <legend class="px-1 font-bold">{{ __('الترويسة') }}</legend>
                        <input type="hidden" name="lh_form" value="1">
                        <div><label class="label" for="lh-layout">{{ __('شكل الترويسة') }}</label><select id="lh-layout" name="lh_layout" class="input">@foreach ($LH::LAYOUTS as $v => $l)<option value="{{ $v }}">{{ __($l) }}</option>@endforeach</select></div>
                        <div><label class="label" for="lh-tag">{{ __('سطر النشاط') }}</label><input id="lh-tag" name="lh_tagline" class="input" maxlength="120" placeholder="{{ __('مثل: لتأجير المعدات') }}"></div>
                        <div><label class="label" for="lh-tag-en">{{ __('سطر النشاط بالإنجليزية') }}</label><input id="lh-tag-en" name="lh_tagline_en" class="input" dir="ltr" maxlength="120" placeholder="Equipment Rental"></div>
                        <div><span class="label">{{ __('يُطبع في الترويسة') }}</span>
                            <div class="grid grid-cols-2 gap-1">@foreach ($LH::FIELDS as $v => $l)<label class="flex items-center gap-2 text-sm"><input type="checkbox" name="lh_show[]" value="{{ $v }}" checked> {{ __($l) }}</label>@endforeach</div>
                            <p class="mt-1 text-xs text-slate-500">{{ __('الجوال والهاتف والبريد والعنوان من بيانات كل فرع (الإعدادات ← الفروع)، ويُطبع في كل عقد ما يخص فرعه، والفارغ لا يظهر.') }}</p></div>
                        <div class="grid gap-2 sm:grid-cols-2">
                            <div><label class="label" for="lh-contacts">{{ __('بيانات التواصل') }}</label><select id="lh-contacts" name="lh_contacts" class="input">@foreach ($LH::CONTACTS as $v => $l)<option value="{{ $v }}">{{ __($l) }}</option>@endforeach</select></div>
                            <div><label class="label" for="lh-rule">{{ __('الخط تحت الترويسة') }}</label><select id="lh-rule" name="lh_rule" class="input">@foreach ($LH::RULES as $v => $l)<option value="{{ $v }}">{{ __($l) }}</option>@endforeach</select></div>
                        </div>
                    </fieldset>
                    @endif
                    <div><label class="label">{{ __('ملاحظة في آخر المستند') }}</label><textarea name="note" class="input" rows="3" maxlength="500" placeholder="{{ __('مثل: شروط التسليم، أو رقم الحساب البنكي، أو تعليمات للمستلم') }}"></textarea><p class="mt-1 text-xs text-slate-500">{{ __('تُطبع في هذا المستند وحده، فوق رسالة التذييل.') }}</p></div>
                    @endif
                </div>
                <div class="min-w-0">
                    <div class="sticky top-0">
                        <div class="mb-1 flex items-center justify-between text-xs text-slate-500"><span>{{ __('معاينة حية على مستند عيّنة (لا يُحفظ)') }}</span><span data-tpl-wait hidden>{{ __('جارٍ التحميل…') }}</span></div>
                        <iframe data-tpl-frame title="{{ __('معاينة') }}" class="h-[68vh] w-full rounded-xl border border-slate-200 bg-zinc-200 dark:border-slate-700"></iframe>
                    </div>
                </div>
            </div>
        </x-form-dialog>
        <script>
            const TPL = { urls: @js((object) $sample['urls']), invoice: @js($isInvoice), lh: @js($hasLh ? array_keys(\App\Support\Letterhead::options([])) : null), sizes: @js(InvoiceTerms::LOGO_SIZES), store: @js(route('print-templates.store')), copyOf: @js(__('نسخة من :name')), banner: @js(array_keys(PT::banner([], '80'))) };
            let tplKey = null, tplTimer = null;
            // t: بيانات البطاقة (التعديل أو النسخ)، وبدونها قالب جديد من القياسي للنوع
            function tplOpen(t, format = null, copy = false) {
                const dlg = document.getElementById('dlg-tpl'), std = @js(collect($catalog)->map(fn ($c) => $c[0]['options']));
                const f = t ? t.format : format, o = t ? t.options : std[f];
                const { order, hide, swap, ...rest } = o;
                const values = { ...rest, name: t ? (copy ? TPL.copyOf.replace(':name', t.name) : t.name) : '', format: f, closing: o.closing ?? '', note: o.note ?? '' };
                tplKey = t && !copy ? t.key : (t ? t.key : 'standard');
                openForm('dlg-tpl', values, t && !copy ? t.url : null);
                const form = dlg.querySelector('form'), name = form.elements.name;
                const standard = !!(t && t.standard && !copy);
                dlg.querySelector('[data-tpl-name]').hidden = standard; name.disabled = standard; name.required = !standard;
                form.elements.format.disabled = !!(t && !copy);
                if (standard) dlg.querySelector('[data-title]').textContent = @js(__('تعديل القالب القياسي')) + ' — ' + form.elements.format.selectedOptions[0].text;
                if (TPL.invoice) tplLayout(o, f);
                if (form.elements.promo_target) form.querySelector('[data-promo-url]').hidden = form.elements.promo_target.value !== 'url';
                if (TPL.lh) form.querySelectorAll('input[name="lh_show[]"]').forEach((i) => { i.checked = !(o.lh_hide || []).includes(i.value); });
                tplSync();
            }
            function tplSync() {
                const form = document.querySelector('#dlg-tpl form'), f = form.elements.format.value, g = f === 'a4' ? 'a4' : 'thermal';
                // عناصر النوع غير الظاهر لا تُرسل
                form.querySelectorAll('[data-only]').forEach((el) => { el.hidden = el.dataset.only !== g; el.querySelectorAll('input, select, textarea').forEach((i) => { i.disabled = el.hidden || i.hasAttribute('data-locked'); }); });
                const place = form.elements.logo_place;
                [...place.options].forEach((o) => { o.hidden = o.dataset.g !== g; });
                if (place.selectedOptions[0]?.dataset.g !== g) place.value = [...place.options].find((o) => o.dataset.g === g).value;
                const r = form.elements.logo_size, [, min, max] = TPL.sizes[f];
                r.min = min; r.max = max; form.querySelector('[data-tpl-size]').value = r.value;
                tplPreview();
            }
            function tplPreview() {
                const form = document.querySelector('#dlg-tpl form'), frame = document.querySelector('[data-tpl-frame]');
                const f = form.elements.format.value, base = TPL.urls[f];
                if (!frame || !base) return;
                clearTimeout(tplTimer);
                tplTimer = setTimeout(() => {
                    const q = new URLSearchParams({ tpl: tplKey || 'standard' });
                    ['logo_place', 'logo_size', 'footer_place'].concat(TPL.invoice ? ['font', 'closing'] : ['note']).forEach((k) => q.set(`preview[${k}]`, form.elements[k].value));
                    if (TPL.lh) {
                        TPL.lh.filter((k) => k !== 'lh_hide').forEach((k) => q.set(`preview[${k}]`, form.elements[k].value));
                        q.set('preview[lh_hide]', [...form.querySelectorAll('input[name="lh_show[]"]')].filter((i) => !i.checked).map((i) => i.value).join(','));
                    }
                    if (TPL.invoice) {
                        const list = form.querySelector(`[data-layout="${f === 'a4' ? 'a4' : 'thermal'}"]`), shown = [...list.querySelectorAll('input[name="show[]"]')].filter((i) => i.checked).map((i) => i.value);
                        q.set('preview[order]', [...list.children].map((li) => li.dataset.block).join(','));
                        q.set('preview[hide]', [...list.querySelectorAll('input[name="show[]"]')].filter((i) => !i.checked).map((i) => i.value).join(','));
                        q.set('preview[swap]', [...list.querySelectorAll('input[name="swap[]"]:checked')].map((i) => i.value).join(','));
                        q.set('preview[show_terms]', shown.includes('terms') ? 1 : 0);
                        ['show_sku', 'show_barcode'].forEach((k) => { if (list.querySelector(`input[value="${k}"]`)) q.set(`preview[${k}]`, shown.includes(k) ? 1 : 0); });
                        if (f === 'a4') q.set('preview[header]', form.elements.header.value);
                        else TPL.banner.concat('qr_size').forEach((k) => q.set(`preview[${k}]`, form.elements[k].value));
                    }
                    document.querySelector('[data-tpl-wait]').hidden = false;
                    frame.src = base + (base.includes('?') ? '&' : '?') + q;
                }, 250);
            }
            // ترتيب الأقسام وظهورها من خيارات القالب (order وhide وswap، والقديمة show_terms وshow_sku وshow_barcode)
            function tplLayout(o, f) {
                const list = document.querySelector(`#dlg-tpl [data-layout="${f === 'a4' ? 'a4' : 'thermal'}"]`);
                (o.order || []).forEach((k) => { const li = list.querySelector(`[data-block="${k}"]`); if (li) list.append(li); });
                list.querySelectorAll('input[name="show[]"]').forEach((i) => {
                    const k = i.value;
                    i.checked = i.hasAttribute('data-locked') || (k === 'terms' ? !!o.show_terms : (k in o && typeof o[k] === 'boolean' ? o[k] : !(o.hide || []).includes(k)));
                });
                list.querySelectorAll('input[name="swap[]"]').forEach((i) => { i.checked = (o.swap || []).includes(i.value); });
            }
            // نقل القسم: السهمان، أو السحب داخل قائمته
            let tplDrag = null;
            document.addEventListener('click', (e) => {
                const b = e.target.closest('#dlg-tpl [data-move]'); if (!b) return;
                const li = b.closest('[data-block]'), to = b.dataset.move === '1' ? li.nextElementSibling : li.previousElementSibling;
                if (!to) return;
                b.dataset.move === '1' ? to.after(li) : to.before(li);
                b.focus({ preventScroll: true }); li.scrollIntoView({ block: 'nearest' }); tplPreview();
            });
            document.addEventListener('dragstart', (e) => { tplDrag = e.target.closest?.('#dlg-tpl [data-block]'); if (tplDrag) { e.dataTransfer.effectAllowed = 'move'; tplDrag.classList.add('opacity-50'); } });
            document.addEventListener('dragover', (e) => {
                const over = e.target.closest?.('#dlg-tpl [data-block]');
                if (!tplDrag || !over || over === tplDrag || over.parentElement !== tplDrag.parentElement) return;
                e.preventDefault();
                const r = over.getBoundingClientRect();
                e.clientY > r.top + r.height / 2 ? over.after(tplDrag) : over.before(tplDrag);
            });
            document.addEventListener('dragend', () => { if (tplDrag) { tplDrag.classList.remove('opacity-50'); tplDrag = null; tplPreview(); } });
            document.addEventListener('DOMContentLoaded', () => {
                const form = document.querySelector('#dlg-tpl form'), frame = document.querySelector('[data-tpl-frame]');
                form.addEventListener('input', (e) => { if (e.target.name === 'logo_size') form.querySelector('[data-tpl-size]').value = e.target.value; tplPreview(); });
                form.addEventListener('change', tplPreview);
                // شريط صفحة الطباعة لا يلزم داخل المعاينة
                frame?.addEventListener('load', () => { try { frame.contentDocument.querySelectorAll('[data-pd-toolbar], .toolbar').forEach((el) => el.remove()); } catch {} document.querySelector('[data-tpl-wait]').hidden = true; });
            });
        </script>
    @endif
</x-layouts.app>
