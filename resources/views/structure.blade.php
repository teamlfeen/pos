@php
    use App\Models\Activity;
    use App\Models\Location;
    $isOwner = auth()->user()->isOwner();
    $est = $establishment;
    $branchesAll = $est->activities->flatMap->branches->merge($orphanBranches);
    $scale = \App\Support\ScaleBarcode::settings($est);
    // باركود الميزان يظهر فقط لمن فعّل إضافته
    $scaleOn = \App\Support\Addons::on($est, 'scale');
    $salesForm = ['allow_negative_stock' => $est->settings['allow_negative_stock'] ?? false, 'block_below_cost' => $est->settings['block_below_cost'] ?? false];
    // حالة التفعيل المحفوظة (لا المشروطة بالإضافة) حتى لا يُطفئها حفظ النافذة
    $scaleForm = collect($scale)->mapWithKeys(fn ($v, $k) => ["scale[$k]" => $v])->all() + ['scale[enabled]' => (bool) ($est->settings['scale']['enabled'] ?? false)];
    $yes = fn ($on) => $on ? __('مفعّل') : __('غير مفعّل');
    $invoiceTerms = \App\Support\InvoiceTerms::for($est);
    $lastInvoice = \App\Models\Invoice::where('establishment_id', $est->id)->where('status', 'issued')->where('kind', 'sale')->latest('id')->first();
@endphp
<x-layouts.app :title="__('المنشأة والفروع')">
    <div class="card mb-6">
        <div class="flex flex-wrap items-start justify-between gap-4">
            <div>
                <h2 class="text-xl font-bold">{{ $est->name }}</h2>
                <div class="text-sm text-slate-500">{{ $est->name_en }}</div>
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
            <form method="POST" action="{{ route('manage.invoice-settings') }}" class="space-y-4" id="invoiceTermsForm" enctype="multipart/form-data">
                @csrf @method('PUT')
                <fieldset @disabled(! $isOwner) class="space-y-4">
                <div class="grid gap-4 md:grid-cols-2">
                    <div><label class="label">{{ __('الرسالة الختامية') }}</label><input name="closing" class="input" maxlength="300" value="{{ $est->settings['invoice']['closing'] ?? '' }}" placeholder="{{ __(\App\Support\InvoiceTerms::DEFAULT_CLOSING) }}"><p class="mt-1 text-xs text-slate-500">{{ __('تظهر في آخر الفاتورة قبل الشروط.') }}</p></div>
                    <div><label class="label">{{ __('رسالة التذييل (اختيارية)') }}</label><textarea name="footer" class="input" rows="2" maxlength="500" placeholder="{{ __('مثل: رسالة تضامن، أو إعلان عن عرض أو فرع جديد') }}">{{ $invoiceTerms['footer'] }}</textarea><p class="mt-1 text-xs text-slate-500">{{ __('تُطبع في آخر الفاتورة الحرارية وA4 تحت الرسالة الختامية.') }}</p></div>
                    <div><label class="label">{{ __('شعار المنشأة') }}</label>
                        <div class="flex items-center gap-3">
                            @if ($invoiceTerms['logo'])<img src="{{ $invoiceTerms['logo'] }}" alt="{{ __('الشعار') }}" class="h-14 max-w-40 rounded-lg border border-slate-200 bg-white object-contain p-1 dark:border-slate-700">@endif
                            <input type="file" name="logo" accept="image/png,image/jpeg" class="input">
                        </div>
                        <p class="mt-1 text-xs text-slate-500">{{ __('PNG أو JPG حتى 1 ميجابايت. يظهر في وسط رأس فاتورة A4 وأعلى الإيصال الحراري، والأفضل خلفية بيضاء.') }}</p>
                        @if ($invoiceTerms['logo'])<label class="mt-1 flex items-center gap-2 text-sm"><input type="hidden" name="remove_logo" value="0"><input type="checkbox" name="remove_logo" value="1"> {{ __('حذف الشعار') }}</label>@endif
                    </div>
                    <div><label class="label">{{ __('مكان طباعة الشروط في فاتورة A4') }}</label>
                        <div class="flex flex-wrap gap-2">
                            @foreach (\App\Support\InvoiceTerms::POSITIONS as $k => $l)
                                <label class="chip cursor-pointer"><input type="radio" name="position" value="{{ $k }}" class="sr-only" @checked($invoiceTerms['position'] === $k)> {{ __($l) }}</label>
                            @endforeach
                        </div>
                        <label class="mt-2 flex items-center gap-2 text-sm"><input type="hidden" name="thermal" value="0"><input type="checkbox" name="thermal" value="1" @checked($invoiceTerms['thermal'])> {{ __('اطبعها أيضًا في آخر الإيصال الحراري') }}</label>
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

    <x-form-dialog id="dlg-est" :label="__('المنشأة')" :action="route('manage.establishment')" wide :tabs="true">
        <div class="fd-sec">{{ __('البيانات') }}</div>
        <div><label class="label">{{ __('الاسم') }}</label><input name="name" class="input" required></div>
        <div><label class="label">{{ __('الاسم بالإنجليزي') }}</label><input name="name_en" class="input" dir="ltr"></div>
        <div><label class="label">{{ __('اسم العلامة التجارية (اختياري)') }}</label><input name="brand_name" class="input" maxlength="120"></div>
        <div><label class="label">{{ __('الرقم الضريبي (15 رقمًا)') }}</label><input name="vat_number" class="input" dir="ltr" inputmode="numeric"></div>
        <div><label class="label">{{ __('السجل التجاري') }}</label><input name="cr_number" class="input" dir="ltr"></div>
        <div><label class="label">{{ __('النشاط بالإنجليزي (للهيئة)') }}</label><input name="address[business_category_en]" class="input" dir="ltr" placeholder="Retail"></div>
        <div class="fd-sec">{{ __('العنوان الوطني') }}</div>
        <div><label class="label">{{ __('المدينة') }}</label><input name="address[city]" class="input"></div>
        <div><label class="label">{{ __('الحي') }}</label><input name="address[district]" class="input"></div>
        <div><label class="label">{{ __('الشارع') }}</label><input name="address[street]" class="input"></div>
        <div><label class="label">{{ __('رقم المبنى') }}</label><input name="address[building_number]" class="input" dir="ltr" inputmode="numeric" maxlength="4" placeholder="2322"></div>
        <div><label class="label">{{ __('الرقم الإضافي') }}</label><input name="address[additional_number]" class="input" dir="ltr" inputmode="numeric" maxlength="4" placeholder="8228"></div>
        <div><label class="label">{{ __('الرمز البريدي') }}</label><input name="address[postal_code]" class="input" dir="ltr" inputmode="numeric" maxlength="5" placeholder="12214"></div>
        <div><label class="label">{{ __('العنوان المختصر') }}</label><input name="address[short_address]" class="input uppercase" dir="ltr" maxlength="8" placeholder="RRRD2929"></div>
        <div class="sm:col-span-2"><label class="label">{{ __('وصف العنوان (اختياري)') }}</label><input name="address[note]" class="input" maxlength="200" placeholder="{{ __('مثل: مجمع الياسمين، بجوار البنك الأهلي، الدور الأرضي') }}"><p class="mt-1 text-xs text-slate-500">{{ __('يظهر تحت العنوان في الفاتورة.') }}</p></div>
    </x-form-dialog>

    <x-form-dialog id="dlg-sales" :label="__('إعدادات البيع')" :action="route('manage.sales-settings')">
        <label class="fd-check sm:col-span-2"><input type="hidden" name="allow_negative_stock" value="0"><input type="checkbox" name="allow_negative_stock" value="1"><span><span class="block font-medium">{{ __('السماح بالبيع بدون رصيد') }}</span><span class="text-xs text-slate-500">{{ __('يمكن أن ينخفض الرصيد إلى ما دون الصفر حتى وصول المشتريات') }}</span></span></label>
        <label class="fd-check sm:col-span-2"><input type="hidden" name="block_below_cost" value="0"><input type="checkbox" name="block_below_cost" value="1"><span><span class="block font-medium">{{ __('منع البيع بأقل من التكلفة') }}</span><span class="text-xs text-slate-500">{{ __('لا يقل السعر بعد الخصم عن تكلفة الصنف إلا بموافقة مدير') }}</span></span></label>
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

    <x-form-dialog id="dlg-branch" :label="__('فرع')" :action="route('manage.store', 'branch')">
        <div><label class="label">{{ __('النشاط') }}</label><select name="activity_id" class="input">@foreach ($est->activities->where('is_active', true) as $a)<option value="{{ $a->id }}">{{ $a->name }}</option>@endforeach</select></div>
        <div><label class="label">{{ __('رمز الفرع') }}</label><input name="code" class="input" required dir="ltr" placeholder="DMM"></div>
        <div class="sm:col-span-2"><label class="label">{{ __('الاسم') }}</label><input name="name" class="input" required></div>
        <div><label class="label">{{ __('الهاتف') }}</label><input name="phone" class="input" dir="ltr"></div>
        <label class="flex items-center gap-2 text-sm"><input type="hidden" name="is_active" value="0"><input type="checkbox" name="is_active" value="1" checked> {{ __('مفعّل') }}</label>
        <div class="fd-sec">{{ __('عنوان الفرع (اختياري)') }}</div>
        <p class="-mt-1 text-xs text-slate-500 sm:col-span-2">{{ __('يظهر في فواتير الفرع ويُرسل إلى هيئة الزكاة بدل عنوان المنشأة. اتركه فارغًا ليُستخدم عنوان المنشأة.') }}</p>
        <div><label class="label">{{ __('المدينة') }}</label><input name="address[city]" class="input"></div>
        <div><label class="label">{{ __('الحي') }}</label><input name="address[district]" class="input"></div>
        <div><label class="label">{{ __('الشارع') }}</label><input name="address[street]" class="input"></div>
        <div><label class="label">{{ __('رقم المبنى') }}</label><input name="address[building_number]" class="input" dir="ltr" inputmode="numeric" maxlength="4" placeholder="2322"></div>
        <div><label class="label">{{ __('الرقم الإضافي') }}</label><input name="address[additional_number]" class="input" dir="ltr" inputmode="numeric" maxlength="4" placeholder="8228"></div>
        <div><label class="label">{{ __('الرمز البريدي') }}</label><input name="address[postal_code]" class="input" dir="ltr" inputmode="numeric" maxlength="5" placeholder="12214"></div>
        <div><label class="label">{{ __('العنوان المختصر') }}</label><input name="address[short_address]" class="input uppercase" dir="ltr" maxlength="8" placeholder="RRRD2929"></div>
        <div class="sm:col-span-2"><label class="label">{{ __('وصف العنوان (اختياري)') }}</label><input name="address[note]" class="input" maxlength="200" placeholder="{{ __('مثل: مجمع الياسمين، بجوار البنك الأهلي، الدور الأرضي') }}"><p class="mt-1 text-xs text-slate-500">{{ __('يظهر تحت العنوان في الفاتورة.') }}</p></div>
    </x-form-dialog>

    <x-form-dialog id="dlg-location" :label="__('معرض / مستودع')" :action="route('manage.store', 'location')">
        <input type="hidden" name="branch_id">
        <div><label class="label">{{ __('النوع') }}</label><select name="type" class="input">@foreach (Location::TYPES as $k => $l)<option value="{{ $k }}">{{ __($l) }}</option>@endforeach</select></div>
        <div><label class="label">{{ __('الرمز') }}</label><input name="code" class="input" required dir="ltr" placeholder="WH3"></div>
        <div class="sm:col-span-2"><label class="label">{{ __('الاسم') }}</label><input name="name" class="input" required></div>
        <label class="flex items-center gap-2 text-sm"><input type="hidden" name="is_sellable" value="0"><input type="checkbox" name="is_sellable" value="1" checked> {{ __('يُباع منه') }}</label>
        <label class="flex items-center gap-2 text-sm"><input type="hidden" name="is_active" value="0"><input type="checkbox" name="is_active" value="1" checked> {{ __('مفعّل') }}</label>
    </x-form-dialog>

    <x-form-dialog id="dlg-department" :label="__('قسم')" :action="route('manage.store', 'department')">
        <input type="hidden" name="branch_id">
        <div><label class="label">{{ __('الرمز') }}</label><input name="code" class="input" required dir="ltr" placeholder="D3"></div>
        <div><label class="label">{{ __('الاسم') }}</label><input name="name" class="input" required></div>
        <div><label class="label">{{ __('يبيع من') }}</label><select name="location_id" class="input"><option value="">—</option>@foreach ($branchesAll as $b)@foreach ($b->locations as $l)<option value="{{ $l->id }}" data-branch="{{ $b->id }}">{{ $b->code }} · {{ $l->name }}</option>@endforeach @endforeach</select></div>
        <div><label class="label">{{ __('مدير القسم') }}</label><select name="manager_id" class="input"><option value="">—</option>@foreach ($users as $u)<option value="{{ $u->id }}">{{ $u->name }}</option>@endforeach</select></div>
        <label class="flex items-center gap-2 text-sm"><input type="hidden" name="is_active" value="0"><input type="checkbox" name="is_active" value="1" checked> {{ __('مفعّل') }}</label>
    </x-form-dialog>
</x-layouts.app>
