@php
    use App\Models\Activity;
    use App\Models\Location;
    $isOwner = auth()->user()->isOwner();
    $est = $establishment;
    $branchesAll = $est->activities->flatMap->branches->merge($orphanBranches);
    // نافذة القسم: مواقع كل فرع (معارض ثم مستودعات) لبناء قائمة «المكان» حسب الفرع المختار
    $deptLocs = $branchesAll->mapWithKeys(fn ($b) => [$b->id => $b->locations->sortBy('type')->map(fn ($l) => ['id' => $l->id, 'name' => $l->name, 'type' => $l->type, 'active' => (bool) $l->is_active])->values()]);
    $locTypes = collect(Location::TYPES)->map(fn ($l) => __($l));
    $scale = \App\Support\ScaleBarcode::settings($est);
    // باركود الميزان يظهر فقط لمن فعّل إضافته
    $scaleOn = \App\Support\Addons::on($est, 'scale');
    $salesForm = ['allow_negative_stock' => $est->settings['allow_negative_stock'] ?? false, 'block_below_cost' => $est->settings['block_below_cost'] ?? false, 'cross_branch_payments' => $est->settings['cross_branch_payments'] ?? false];
    // حالة التفعيل المحفوظة (لا المشروطة بالإضافة) حتى لا يُطفئها حفظ النافذة
    $scaleForm = collect($scale)->mapWithKeys(fn ($v, $k) => ["scale[$k]" => $v])->all() + ['scale[enabled]' => (bool) ($est->settings['scale']['enabled'] ?? false)];
    $yes = fn ($on) => $on ? __('مفعّل') : __('غير مفعّل');
    $invoiceTerms = \App\Support\InvoiceTerms::for($est);
    $lastInvoice = \App\Models\Invoice::where('establishment_id', $est->id)->where('status', 'issued')->where('kind', 'sale')->latest('id')->first();
@endphp
<x-layouts.app :title="__('المنشأة والفروع')">
    <div class="card mb-6">
        <div class="flex flex-wrap items-start justify-between gap-4">
            <div class="flex items-center gap-3">
                @if ($invoiceTerms['logo'])<img src="{{ $invoiceTerms['logo'] }}" alt="{{ __('الشعار') }}" class="logo-img h-14 max-w-40 object-contain">@endif
                <div>
                    <h2 class="text-xl font-bold">{{ $est->name }}</h2>
                    <div class="text-sm text-slate-500">{{ $est->name_en }}</div>
                </div>
            </div>
            <dl class="grid grid-cols-2 gap-x-8 gap-y-1 text-sm sm:grid-cols-4">
                <dt class="text-slate-500">{{ __('الرقم الضريبي') }}</dt><dd class="tabular-nums">{{ $est->vat_number }}</dd>
                <dt class="text-slate-500">{{ __('السجل التجاري') }}</dt><dd class="tabular-nums">{{ $est->cr_number }}</dd>
                <dt class="text-slate-500">{{ __('الضريبة') }}</dt><dd><a href="{{ route('taxes.index') }}" class="hover:underline">{{ $est->vat_number ? (float) $est->vat_rate.'%' : __('غير مسجل') }} · {{ $est->prices_include_vat ? __('الأسعار شاملة') : __('الأسعار غير شاملة') }}</a></dd>
                <dt class="text-slate-500">{{ __('العنوان الوطني') }}</dt><dd>{{ collect([$est->address['short_address'] ?? null, $est->address['building_number'] ?? null, $est->address['postal_code'] ?? null])->filter()->implode(' · ') ?: '—' }}</dd>
                <dt class="text-slate-500">{{ __('العملة') }}</dt><dd>{{ $est->currency }}</dd>
            </dl>
            @if ($isOwner)
                <div class="flex gap-2">
                    <button type="button" class="btn btn-ghost" onclick='openForm("dlg-est", {{ json_encode(["name" => $est->name, "name_en" => $est->name_en, "brand_name" => $est->brand_name, "vat_number" => $est->vat_number, "cr_number" => $est->cr_number, "address[city]" => $est->address["city"] ?? "", "address[district]" => $est->address["district"] ?? "", "address[street]" => $est->address["street"] ?? ""] + collect(["building_number", "additional_number", "postal_code", "short_address", "business_category_en", "note"])->mapWithKeys(fn ($k) => ["address[$k]" => $est->address[$k] ?? ""])->all()) }}, "{{ route('manage.establishment') }}")'>{{ __('تعديل المنشأة') }}</button>
                    <button type="button" class="btn btn-primary" onclick='openForm("dlg-branch", {is_active: 1})'>+ {{ __('فرع') }}</button>
                </div>
            @endif
        </div>
    </div>

    {{-- الأنشطة ثابتة: تُفعَّل وتُوقف (لا تُضاف ولا تُحذف)، وكل فرع يتبع نشاطًا فعّالًا --}}
    <div class="mb-6 grid gap-3 sm:grid-cols-2" data-activities>
        @foreach ([
            'retail' => ['التجزئة', 'بيع الأصناف من المعرض والمستودع: الباركود والميزان والمخزون.', 'M3 9l1.5-5h15L21 9M3 9h18M3 9a3 3 0 006 0 3 3 0 006 0 3 3 0 006 0M5 12v8h14v-8M10 20v-5h4v5'],
            'restaurant' => ['المطعم والمقهى', 'الطاولات، والمحلي والسفري والتوصيل، وإرسال الطلب إلى المطبخ وشاشته.', 'M7 3v8a2 2 0 002 2v8M5 3v5a2 2 0 002 2M9 3v5a2 2 0 01-2 2M17 21V3c-2 0-4 2-4 6v5h4'],
        ] as $mode => [$label, $desc, $icon])
            @php
                $acts = $est->activities->where('mode', $mode);
                $on = $acts->contains('is_active', true);
                $branchCount = $acts->sum(fn ($a) => $a->branches->count());
            @endphp
            <div @class(['card flex items-start gap-3 !p-4', 'opacity-70' => ! $on])>
                <svg class="mt-0.5 size-6 shrink-0" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><path d="{{ $icon }}"/></svg>
                <div class="min-w-0 flex-1">
                    <div class="flex flex-wrap items-center gap-2"><span class="font-bold">{{ __($label) }}</span>
                        <span @class(['badge', 'border border-current' => $on])>{{ $on ? __('مفعّل') : __('غير مفعّل') }}</span>
                        @if ($on)<span class="text-xs text-slate-500">{{ __(':n فرع', ['n' => $branchCount]) }}</span>@endif</div>
                    <p class="mt-1 text-xs text-slate-500">{{ __($desc) }}</p>
                </div>
                @if ($isOwner)
                    <form method="POST" action="{{ route('manage.activity-mode', $mode) }}" class="shrink-0" @if ($on) onsubmit="return confirm(@js(__('إيقاف نشاط «:name»؟ بياناته محفوظة ويعود بالتفعيل.', ['name' => __($label)])))" @endif>
                        @csrf @method('PUT')
                        <input type="hidden" name="on" value="{{ $on ? 0 : 1 }}">
                        <button @class(['btn !py-1.5 text-sm', 'btn-ghost' => $on, 'btn-primary' => ! $on])>{{ $on ? __('إيقاف') : __('تفعيل') }}</button>
                    </form>
                @endif
            </div>
        @endforeach
    </div>

    <div class="card min-w-0 !pt-2" data-tabs="structure">
        <div class="tabs mb-4" role="tablist" aria-label="{{ __('أقسام المنشأة') }}">
            @foreach ($est->activities->filter(fn ($a) => $a->is_active || $a->branches->isNotEmpty()) as $activity)
                <button type="button" role="tab" class="tab" data-tab="act-{{ $activity->id }}">{{ $activity->name }} <span class="tab-count">{{ $activity->branches->count() }}</span></button>
            @endforeach
            @if ($orphanBranches->isNotEmpty())<button type="button" role="tab" class="tab" data-tab="orphans">{{ __('فروع بدون نشاط') }} <span class="tab-count">{{ $orphanBranches->count() }}</span></button>@endif
            <button type="button" role="tab" class="tab" data-tab="sales">{{ __('البيع') }}</button>
            @if ($scaleOn)<button type="button" role="tab" class="tab" data-tab="scale">{{ __('الميزان') }}</button>@endif
            <button type="button" role="tab" class="tab" data-tab="invoice">{{ __('الفاتورة المطبوعة') }} <span class="tab-count">{{ count($invoiceTerms['terms']) }}</span></button>
        </div>

        @foreach ($est->activities->filter(fn ($a) => $a->is_active || $a->branches->isNotEmpty()) as $activity)
            <section data-panel="act-{{ $activity->id }}" role="tabpanel">
                <div class="mb-3 flex flex-wrap items-center gap-2">
                    <span class="badge bg-slate-100 text-slate-600 dark:bg-slate-800 dark:text-slate-300">{{ __(Activity::MODES[$activity->mode]) }}</span>
                    @unless ($activity->is_active)<span class="badge bg-amber-100 text-amber-700 dark:bg-amber-900/40 dark:text-amber-300">{{ __('غير مفعّل') }}</span>@endunless
                    @if ($isOwner)<button type="button" class="btn btn-ghost ms-auto !py-1.5 text-sm" onclick='openForm("dlg-activity", {{ json_encode($activity->only(["name", "mode"]) + ["is_active" => $activity->is_active ? 1 : 0]) }}, "{{ route('manage.update', ['activity', $activity->id]) }}")'>{{ __('تعديل النشاط') }}</button>@endif
                </div>
                <div class="grid gap-4 xl:grid-cols-2">
                    @forelse ($activity->branches as $branch)
                        @include('partials.branch-card', ['branch' => $branch])
                    @empty
                        <div class="rounded-xl border border-dashed border-slate-300 p-6 text-center text-sm text-slate-500 dark:border-slate-700">{{ __('لا توجد فروع لهذا النشاط.') }}</div>
                    @endforelse
                </div>
            </section>
        @endforeach
        @if ($orphanBranches->isNotEmpty())
            <section data-panel="orphans" role="tabpanel" hidden><div class="grid gap-4 xl:grid-cols-2">@foreach ($orphanBranches as $branch)@include('partials.branch-card', ['branch' => $branch])@endforeach</div></section>
        @endif

        <section data-panel="sales" role="tabpanel" hidden>
            <div class="grid gap-4 md:grid-cols-2">
                <div class="rounded-xl border border-slate-200 p-4 dark:border-slate-800">
                    <div class="mb-3 font-bold">{{ __('البيع') }}</div>
                    <dl class="space-y-2 text-sm">
                        <div class="flex justify-between gap-3"><dt class="text-slate-500">{{ __('البيع بدون رصيد') }}</dt><dd class="font-medium">{{ ($est->settings['allow_negative_stock'] ?? false) ? __('مسموح') : __('ممنوع') }}</dd></div>
                        <div class="flex justify-between gap-3"><dt class="text-slate-500">{{ __('البيع بأقل من التكلفة') }}</dt><dd class="font-medium">{{ ($est->settings['block_below_cost'] ?? false) ? __('ممنوع إلا بموافقة مدير') : __('مسموح') }}</dd></div>
                        <div class="flex justify-between gap-3"><dt class="text-slate-500">{{ __('تسديد ديون الفروع من الفروع') }}</dt><dd class="font-medium">{{ ($est->settings['cross_branch_payments'] ?? false) ? __('مسموح') : __('كل فرع يسدد فواتيره') }}</dd></div>
                    </dl>
                </div>
            </div>
            @if ($isOwner)<div class="mt-4 flex justify-end"><button type="button" class="btn btn-primary" onclick='openForm("dlg-sales", {{ json_encode($salesForm) }}, "{{ route('manage.sales-settings') }}")'>{{ __('تعديل إعدادات البيع') }}</button></div>@endif
        </section>
        @if ($scaleOn)
        <section data-panel="scale" role="tabpanel" hidden>
            <div class="grid gap-4 md:grid-cols-2">
                <div class="rounded-xl border border-slate-200 p-4 dark:border-slate-800">
                    <div class="mb-3 flex items-center justify-between gap-2"><span class="font-bold">{{ __('باركود الميزان') }}</span><span @class(['badge', 'bg-slate-900 text-white dark:bg-white dark:text-slate-900' => $scale['enabled'], 'bg-slate-100 text-slate-500 dark:bg-slate-800' => ! $scale['enabled']])>{{ $yes($scale['enabled']) }}</span></div>
                    <dl class="space-y-2 text-sm">
                        <div class="flex justify-between gap-3"><dt class="text-slate-500">{{ __('البادئة') }}</dt><dd class="font-mono" dir="ltr">{{ $scale['prefix'] }}</dd></div>
                        <div class="flex justify-between gap-3"><dt class="text-slate-500">{{ __('خانات رقم الصنف') }}</dt><dd class="tabular-nums">{{ $scale['plu_digits'] }}</dd></div>
                        <div class="flex justify-between gap-3"><dt class="text-slate-500">{{ __('الملصق يحمل') }}</dt><dd>{{ __(\App\Support\ScaleBarcode::MODES[$scale['mode']] ?? $scale['mode']) }}</dd></div>
                    </dl>
                </div>
                <p class="self-center text-sm text-slate-500">{{ __('اربط الصنف الموزون برقمه في الميزان من نافذة الصنف («منتج موزون»)، فيُقرأ وزنه أو سعره من ملصق الميزان في نقطة البيع.') }}</p>
            </div>
            @if ($isOwner)<div class="mt-4 flex justify-end"><button type="button" class="btn btn-primary" onclick='openForm("dlg-scale", {{ json_encode($scaleForm) }}, "{{ route('manage.sales-settings') }}")'>{{ __('تعديل إعدادات الميزان') }}</button></div>@endif
        </section>
        @endif

        {{-- الرسالة الختامية وشروط الفاتورة: بنود متعددة، تُطبع في الوجه أو الظهر --}}
        <section data-panel="invoice" role="tabpanel" hidden>
            <form method="POST" action="{{ route('manage.invoice-settings') }}" class="space-y-4" id="invoiceTermsForm">
                @csrf @method('PUT')
                <fieldset @disabled(! $isOwner) class="space-y-4">
                <div class="grid gap-4 md:grid-cols-2">
                    <div><label class="label">{{ __('الرسالة الختامية') }}</label><input name="closing" class="input" maxlength="300" value="{{ $est->settings['invoice']['closing'] ?? '' }}" placeholder="{{ __(\App\Support\InvoiceTerms::DEFAULT_CLOSING) }}"><p class="mt-1 text-xs text-slate-500">{{ __('تظهر في آخر الفاتورة قبل الشروط.') }}</p></div>
                    <div><label class="label">{{ __('رسالة التذييل (اختيارية)') }}</label><textarea name="footer" class="input" rows="2" maxlength="500" placeholder="{{ __('مثل: رسالة تضامن، أو إعلان عن عرض أو فرع جديد') }}">{{ $invoiceTerms['footer'] }}</textarea><p class="mt-1 text-xs text-slate-500">{{ __('تُطبع أعلى الفاتورة أو أسفلها حسب اختيارك لكل نوع طباعة في «الشعار والتذييل» تحت.') }}</p></div>
                    <div><label class="label">{{ __('مكان طباعة الشروط في فاتورة A4') }}</label>
                        <div class="flex flex-wrap gap-2">
                            @foreach (\App\Support\InvoiceTerms::POSITIONS as $k => $l)
                                <label class="chip cursor-pointer"><input type="radio" name="position" value="{{ $k }}" class="sr-only" @checked($invoiceTerms['position'] === $k)> {{ __($l) }}</label>
                            @endforeach
                        </div>
                        <label class="mt-2 flex items-center gap-2 text-sm"><input type="hidden" name="thermal" value="0"><input type="checkbox" name="thermal" value="1" @checked($invoiceTerms['thermal'])> {{ __('اطبعها أيضًا في آخر الإيصال الحراري') }}</label>
                    </div>
                    {{-- لكل نوع طباعة: ارتفاع الشعار بالملم (LOGO_SIZES، والمعاينة تتغير مع السحب) ومكانه (LOGO_PLACES) ومكان رسالة التذييل (FOOTER_PLACES) --}}
                    <div class="md:col-span-2 rounded-xl border border-slate-200 p-3 dark:border-slate-800" data-logo-sizes>
                        <div class="text-sm font-bold">{{ __('الشعار والتذييل في الطباعة') }}</div>
                        <p class="mt-0.5 text-xs text-slate-500">{{ $invoiceTerms['logo'] ? __('لكل نوع طباعة: ارتفاع الشعار ومكانه، ومكان رسالة التذييل.') : __('ارفع الشعار أولًا من «تعديل المنشأة».') }}</p>
                        <div class="mt-3 grid gap-4 sm:grid-cols-3">
                            @foreach (\App\Support\InvoiceTerms::FORMATS as $k => $l)
                                @php([$def, $min, $max] = \App\Support\InvoiceTerms::LOGO_SIZES[$k])
                                <div class="space-y-2">
                                <label class="block">
                                    <span class="flex items-center justify-between text-sm"><span>{{ __($l) }}</span><span class="tabular-nums text-slate-500" dir="ltr"><output>{{ $invoiceTerms['logo_size'][$k] }}</output> mm</span></span>
                                    <input type="range" name="logo_size[{{ $k }}]" min="{{ $min }}" max="{{ $max }}" step="1" value="{{ $invoiceTerms['logo_size'][$k] }}" class="mt-2 w-full accent-black dark:accent-white"
                                           oninput="this.closest('label').querySelector('output').value = this.value; const i = this.closest('label').querySelector('img'); if (i) i.style.height = (this.value * {{ $k === 'a4' ? 1.6 : 2.2 }}) + 'px'">
                                    @if ($invoiceTerms['logo'])
                                        <span class="mt-2 grid h-24 place-items-center overflow-hidden rounded-lg border border-dashed border-slate-300 bg-white p-2 dark:border-slate-600">
                                            {{-- عرض المساحة بالمقياس نفسه: عمود الشعار في A4 نحو 48 ملم، والحراري 72 أو 48 ملم --}}
                                            <img src="{{ $invoiceTerms['logo'] }}" alt="" class="object-contain" style="max-width: {{ ['a4' => 77, '80' => 158, '58' => 106][$k] }}px; height: {{ $invoiceTerms['logo_size'][$k] * ($k === 'a4' ? 1.6 : 2.2) }}px">
                                        </span>
                                    @endif
                                </label>
                                <label class="block text-sm"><span class="text-slate-500">{{ __('مكان الشعار') }}</span>
                                    <select name="logo_place[{{ $k }}]" class="input mt-1">@foreach (\App\Support\InvoiceTerms::LOGO_PLACES[$k === 'a4' ? 'a4' : 'thermal'] as $v => $vl)<option value="{{ $v }}" @selected($invoiceTerms['logo_place'][$k] === $v)>{{ __($vl) }}</option>@endforeach</select></label>
                                <label class="block text-sm"><span class="text-slate-500">{{ __('مكان رسالة التذييل') }}</span>
                                    <select name="footer_place[{{ $k }}]" class="input mt-1">@foreach (\App\Support\InvoiceTerms::FOOTER_PLACES as $v => $vl)<option value="{{ $v }}" @selected($invoiceTerms['footer_place'][$k] === $v)>{{ __($vl) }}</option>@endforeach</select></label>
                                </div>
                            @endforeach
                        </div>
                    </div>
                    <div class="md:col-span-2 rounded-xl border border-slate-200 p-3 dark:border-slate-800">
                        <label class="flex items-center gap-2 text-sm font-bold"><input type="hidden" name="accounting_copy" value="0"><input type="checkbox" name="accounting_copy" value="1" @checked($invoiceTerms['accounting_copy'])> {{ __('نسخة المحاسبة') }}</label>
                        <p class="mt-1 text-xs text-slate-500">{{ __('نسخة ثالثة من الفاتورة تحمل علامة «نسخة المحاسبة» وفي آخرها أوامر الفسح وحالة تسليمها، تُطبع من نافذة «تم» في نقطة البيع ومن صفحة الفاتورة.') }}</p>
                    </div>
                </div>
                <div>
                    <div class="mb-2 flex items-center justify-between gap-2"><span class="font-bold">{{ __('بنود الشروط') }}</span><span class="text-xs text-slate-500">{{ __('مثل شروط الاستبدال والاسترجاع والضمان. تُرقَّم بالترتيب.') }}</span></div>
                    <ol class="space-y-2" data-terms>
                        @foreach ($invoiceTerms['terms'] ?: ($isOwner ? \App\Support\InvoiceTerms::SUGGESTED : []) as $i => $t)
                            <li class="grid gap-2 rounded-xl border border-slate-200 p-3 sm:grid-cols-[12rem_1fr_auto] dark:border-slate-800" data-term>
                                <input name="terms[{{ $i }}][title]" class="input" maxlength="80" value="{{ $t['title'] ?? '' }}" placeholder="{{ __('العنوان (اختياري)') }}">
                                <textarea name="terms[{{ $i }}][text]" class="input" rows="2" maxlength="600" placeholder="{{ __('نص البند') }}">{{ $t['text'] }}</textarea>
                                <button type="button" class="act act-danger self-start" title="{{ __('حذف البند') }}" aria-label="{{ __('حذف البند') }}" onclick="this.closest('[data-term]').remove()"><x-icon name="trash" class="size-4" /></button>
                            </li>
                        @endforeach
                    </ol>
                    @if (! $invoiceTerms['terms'] && $isOwner)<p class="mt-2 text-xs text-amber-600 dark:text-amber-400">{{ __('هذه بنود مقترحة ولم تُحفظ بعد: عدّلها أو احذفها ثم احفظ.') }}</p>@endif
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

    @include('partials.est-dialog')

    <x-form-dialog id="dlg-sales" :label="__('إعدادات البيع')" :action="route('manage.sales-settings')">
        <label class="fd-check sm:col-span-2"><input type="hidden" name="allow_negative_stock" value="0"><input type="checkbox" name="allow_negative_stock" value="1"><span><span class="block font-medium">{{ __('السماح بالبيع بدون رصيد') }}</span><span class="text-xs text-slate-500">{{ __('يمكن أن ينخفض الرصيد إلى ما دون الصفر حتى وصول المشتريات') }}</span></span></label>
        <label class="fd-check sm:col-span-2"><input type="hidden" name="block_below_cost" value="0"><input type="checkbox" name="block_below_cost" value="1"><span><span class="block font-medium">{{ __('منع البيع بأقل من التكلفة') }}</span><span class="text-xs text-slate-500">{{ __('لا يقل السعر بعد الخصم عن تكلفة الصنف إلا بموافقة مدير') }}</span></span></label>
        <label class="fd-check sm:col-span-2"><input type="hidden" name="cross_branch_payments" value="0"><input type="checkbox" name="cross_branch_payments" value="1"><span><span class="block font-medium">{{ __('السماح بتسديد ديون الفروع من الفروع') }}</span><span class="text-xs text-slate-500">{{ __('سند القبض أو الصرف في فرع يسدد فواتير الطرف في الفروع الأخرى. بدونه يسدد فواتير فرع الصندوق فقط، والباقي دفعة على الحساب.') }}</span></span></label>
    </x-form-dialog>

    @if ($scaleOn)
    <x-form-dialog id="dlg-scale" :label="__('إعدادات الميزان')" :action="route('manage.sales-settings')">
        <label class="fd-check sm:col-span-2"><input type="hidden" name="scale[enabled]" value="0"><input type="checkbox" name="scale[enabled]" value="1"><span><span class="block font-medium">{{ __('قراءة باركود الميزان') }}</span><span class="text-xs text-slate-500">{{ __('ملصق الميزان (13 رقم): البادئة + رقم الصنف + الوزن أو السعر + رقم تحقق') }}</span></span></label>
        <div><label class="label">{{ __('بادئة الباركود') }}</label><input name="scale[prefix]" class="input" dir="ltr" inputmode="numeric" maxlength="2" placeholder="2"></div>
        <div><label class="label">{{ __('خانات رقم الصنف') }}</label><select name="scale[plu_digits]" class="input"><option value="4">4</option><option value="5">5</option><option value="6">6</option></select></div>
        <div><label class="label">{{ __('الملصق يحمل') }}</label><select name="scale[mode]" class="input">@foreach (\App\Support\ScaleBarcode::MODES as $k => $l)<option value="{{ $k }}">{{ __($l) }}</option>@endforeach</select></div>
    </x-form-dialog>
    @endif

    <x-form-dialog id="dlg-activity" :label="__('نشاط')" :action="route('manage.store', 'activity')">
        {{-- الاسم فقط: النوع ثابت، والتفعيل والإيقاف من بطاقة النشاط أعلى الصفحة --}}
        <div class="sm:col-span-2"><label class="label">{{ __('الاسم') }}</label><input name="name" class="input" required placeholder="{{ __('التجزئة / المطعم') }}"></div>
        <input type="hidden" name="mode"><input type="hidden" name="is_active">
    </x-form-dialog>

    @include('partials.branch-dialog')

    <x-form-dialog id="dlg-location" :label="__('موقع')" :action="route('manage.store', 'location')" :hint="__('المعرض يُباع منه، والمستودع للتخزين، ومركز الصيانة يستقبل أوامر الشغل وتُصرف منه قطعها.')">
        <input type="hidden" name="branch_id">
        <div><label class="label">{{ __('النوع') }}</label><select name="type" class="input" data-on-open onchange="this.form.querySelectorAll('[data-svc]').forEach((d) => { d.hidden = this.value !== 'service_center'; d.querySelector('select').disabled = d.hidden; })">@foreach (Location::TYPES as $k => $l)<option value="{{ $k }}">{{ __($l) }}</option>@endforeach</select></div>
        <div data-svc hidden><label class="label">{{ __('نوع الخدمة') }}</label><select name="service_kind" class="input" disabled>@foreach (\App\Models\WorkOrder::KINDS as $k => $l)<option value="{{ $k }}">{{ __($l) }}</option>@endforeach</select></div>
        <div><label class="label">{{ __('الرمز') }}</label><input name="code" class="input" required dir="ltr" placeholder="WH3"></div>
        <div class="sm:col-span-2"><label class="label">{{ __('الاسم') }}</label><input name="name" class="input" required></div>
        <label class="flex items-center gap-2 text-sm"><input type="hidden" name="is_sellable" value="0"><input type="checkbox" name="is_sellable" value="1" checked> {{ __('يُباع منه') }}</label>
        <label class="flex items-center gap-2 text-sm"><input type="hidden" name="is_active" value="0"><input type="checkbox" name="is_active" value="1" checked> {{ __('مفعّل') }}</label>
    </x-form-dialog>

    {{-- القسم: البيانات (الفرع ثم المكان من معارض الفرع ومستودعاته، والنوع والوصف) ثم الفريق (المدير والأعضاء) --}}
    <x-form-dialog id="dlg-department" :label="__('قسم')" :action="route('manage.store', 'department')" wide :tabs="true">
        <div class="fd-sec">{{ __('البيانات') }}</div>
        <div><label class="label" for="dept-branch">{{ __('الفرع') }}</label><select id="dept-branch" name="branch_id" class="input" required data-on-open onchange="deptBranch(this.value)">@foreach ($branchesAll as $b)<option value="{{ $b->id }}">{{ $b->name }}</option>@endforeach</select></div>
        <div><label class="label">{{ __('نوع القسم') }}</label><select name="type" class="input" required>@foreach (\App\Models\Department::TYPES as $k => $l)<option value="{{ $k }}">{{ __($l) }}</option>@endforeach</select></div>
        <div><label class="label">{{ __('الرمز') }}</label><input name="code" class="input" required dir="ltr" placeholder="D3"></div>
        <div><label class="label">{{ __('الاسم') }}</label><input name="name" class="input" required></div>
        <div class="sm:col-span-2"><label class="label" for="dept-loc">{{ __('المكان') }}</label>
            <select id="dept-loc" name="location_id" class="input"><option value="">{{ __('بلا مكان محدد') }}</option>@foreach ($branchesAll as $b)@foreach ($b->locations as $l)<option value="{{ $l->id }}">{{ $l->name }}</option>@endforeach @endforeach</select>
            <p class="mt-1 text-xs text-slate-500">{{ __('المعرض أو المستودع الذي يعمل منه القسم ويبيع منه، من مواقع الفرع المختار.') }}</p></div>
        <div class="sm:col-span-2"><label class="label">{{ __('الوصف') }} <span class="text-xs font-normal text-slate-400">({{ __('اختياري') }})</span></label><textarea name="description" rows="2" maxlength="500" class="input" placeholder="{{ __('مهام القسم أو ما يبيعه') }}"></textarea></div>
        <label class="fd-check sm:col-span-2"><input type="hidden" name="is_active" value="0"><input type="checkbox" name="is_active" value="1" checked><span><span class="block font-medium">{{ __('مفعّل') }}</span><span class="text-xs text-slate-500">{{ __('القسم الموقوف لا يظهر في الصناديق والتقارير الجديدة') }}</span></span></label>
        <div class="fd-sec">{{ __('الفريق') }}</div>
        @if ($employees->isEmpty())
            <p class="rounded-xl border border-dashed border-slate-300 p-4 text-sm text-slate-500 sm:col-span-2 dark:border-slate-700">{{ __('لا يوجد موظفون بعد. أضفهم من الموارد البشرية ثم اختر مدير القسم وأعضاءه هنا.') }} @can('hr')<a href="{{ route('hr.index') }}" class="font-medium text-slate-900 underline dark:text-white">{{ __('الموظفون') }}</a>@endcan</p>
        @else
            <div class="sm:col-span-2"><label class="label" for="dept-mgr">{{ __('مدير القسم') }}</label>
                <select id="dept-mgr" name="manager_employee_id" class="input"><option value="">—</option>@foreach ($employees->groupBy(fn ($e) => $e->branch?->name ?? '') as $bn => $group)<optgroup label="{{ $bn }}">@foreach ($group as $e)<option value="{{ $e->id }}">{{ $e->name }}{{ $e->job_title ? ' · '.$e->job_title : '' }}</option>@endforeach</optgroup>@endforeach</select></div>
            <div class="sm:col-span-2">
                <div class="mb-1.5 flex items-center justify-between gap-2"><span class="label !mb-0">{{ __('أعضاء القسم') }} <span class="text-xs font-normal text-slate-500" data-dept-count></span></span>
                    <input type="search" class="input !w-48 !py-1 text-sm" placeholder="{{ __('بحث بالاسم أو الرقم') }}" oninput="deptFind(this.value)" aria-label="{{ __('بحث في الموظفين') }}"></div>
                <div class="grid max-h-64 gap-1 overflow-y-auto rounded-xl border border-slate-200 p-1.5 sm:grid-cols-2 dark:border-slate-700" onchange="deptCount()">
                    @foreach ($employees as $e)
                        <label data-emp="{{ mb_strtolower($e->name.' '.$e->code) }}" class="flex cursor-pointer items-center gap-2 rounded-lg px-2 py-1.5 text-sm hover:bg-slate-50 has-[:checked]:bg-slate-100 dark:hover:bg-slate-800 dark:has-[:checked]:bg-slate-800">
                            <input type="checkbox" name="members[]" value="{{ $e->id }}" class="rounded">
                            <span class="min-w-0"><span class="block truncate font-medium">{{ $e->name }}</span><span class="block truncate text-xs text-slate-500">{{ collect([$e->job_title, $e->branch?->name])->filter()->join(' · ') }}</span></span>
                        </label>
                    @endforeach
                </div>
                <p class="mt-1 text-xs text-slate-500">{{ __('الموظف يمكن أن يكون عضوًا أو مديرًا في أكثر من قسم.') }}</p>
            </div>
        @endif
    </x-form-dialog>
    <script>
        // المكان من مواقع الفرع المختار فقط، مجمّعة: المعارض ثم المستودعات (يُعاد بناء القائمة لأن إخفاء الخيارات لا يعمل في Safari)
        const DEPT_LOCS = {{ Illuminate\Support\Js::from($deptLocs) }};
        const LOC_TYPES = {{ Illuminate\Support\Js::from($locTypes) }};
        function deptBranch(branchId) {
            const sel = document.getElementById('dept-loc'), keep = sel.value, locs = DEPT_LOCS[branchId] || [];
            const groups = Object.entries(LOC_TYPES).map(([t, label]) => [label, locs.filter(l => l.type === t)]).filter(([, l]) => l.length);
            sel.innerHTML = `<option value="">${__('بلا مكان محدد')}</option>` + groups.map(([label, list]) => `<optgroup label="${label}">${list.map(l => `<option value="${l.id}">${l.name.replace(/</g, '&lt;')}${l.active ? '' : ' (' + __('موقوف') + ')'}</option>`).join('')}</optgroup>`).join('');
            sel.value = locs.some(l => String(l.id) === keep) ? keep : (locs.length === 1 ? String(locs[0].id) : '');
            deptCount();
        }
        function deptFind(q) { q = q.trim().toLowerCase(); document.querySelectorAll('#dlg-department [data-emp]').forEach(l => l.hidden = !!q && !l.dataset.emp.includes(q)); }
        function deptCount() { const n = document.querySelectorAll('#dlg-department [name="members[]"]:checked').length, c = document.querySelector('#dlg-department [data-dept-count]'); if (c) c.textContent = n ? '(' + n + ')' : ''; }
    </script>
</x-layouts.app>
