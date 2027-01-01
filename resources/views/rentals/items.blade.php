{{-- المعدات وأسعارها: كل معدة بأسعار الساعة واليوم والأسبوع والشهر والتأمين، وقطعها التسلسلية أو كميتها، وإعدادات التأخير وشروط العقد --}}
@php
    $per = \App\Models\RentalItem::PERIODS;
    $rset = ['grace_hours' => $settings['grace_hours'], 'late_multiplier' => $settings['late_multiplier'], 'contract_payment' => $settings['contract_payment'], 'terms' => implode("\n", $settings['terms'])];
@endphp
<x-layouts.app :title="__('المعدات وأسعارها')">
    <x-slot:actions>
        <a href="{{ route('rentals.index') }}" class="btn btn-ghost">{{ __('عقود الإيجار') }}</a>
        <button type="button" class="btn btn-ghost" onclick='openForm("dlg-rset", @json($rset), "{{ route('rentals.settings') }}")'>{{ __('إعدادات الإيجار') }}</button>
        <button type="button" class="btn btn-ghost" onclick='openForm("dlg-rid", {}, "{{ route('rentals.settings.identity') }}")'>{{ __('هوية المستأجر') }}</button>
        <button type="button" class="btn btn-ghost" onclick='openForm("dlg-rmenu", {}, "{{ route('rentals.settings.menu') }}")'>{{ __('منيو التأجير') }}</button>
        <button type="button" class="btn btn-primary" onclick="rentItemNew()">+ {{ __('معدة') }}</button>
    </x-slot:actions>

    <div class="card">
        <div class="overflow-x-auto">
            <table class="table" data-cols="off">
                <thead><tr><th>{{ __('المعدة') }}</th>@foreach ($per as $p => $l)<th class="text-end">{{ \App\Models\RentalItem::periodLabel($p) }}</th>@endforeach<th class="text-end">{{ __('التأمين') }}</th><th>{{ __('القطع') }}</th><th></th></tr></thead>
                <tbody>
                @forelse ($items as $i)
                    @php
                        $fleet = $i->fleet(); $rented = (int) ($out[$i->id] ?? 0);
                        $edit = $i->only(['name', 'name_en', 'category', 'tracking', 'quantity', 'rate_hour', 'rate_day', 'rate_week', 'rate_month', 'deposit', 'replacement_value', 'notes'])
                            + ['self' => $i->id, 'accessories' => $i->accessories->pluck('id')->map(fn ($id) => (string) $id)->all(), 'custom' => collect($i->custom_rates ?? [])->values(), 'is_active' => $i->is_active ? 1 : 0, 'serials' => $i->units->where('status', '!=', 'retired')->pluck('serial')->implode("\n"), 'units' => $i->units->map(fn ($u) => $u->only(['id', 'serial', 'status']))->values()];
                    @endphp
                    <tr @class(['opacity-60' => ! $i->is_active])>
                        {{-- بطاقة الصنف (TAS-3019): الصورة، ورابط البطاقة للصور والوصف والمواصفات، والملحقات --}}
                        <td><div class="flex items-start gap-3">
                            @if ($img = $i->card?->thumbUrl())<img src="{{ $img }}" alt="" loading="lazy" class="size-11 shrink-0 rounded-lg object-cover">@else<span class="grid size-11 shrink-0 place-items-center rounded-lg bg-slate-100 text-slate-400 dark:bg-slate-800"><x-icon name="box" class="size-5" /></span>@endif
                            <div class="min-w-0"><div class="font-semibold">{{ $i->displayName() }}</div><div class="text-xs text-slate-500">{{ $i->category ?: '—' }}@unless ($i->is_active) · {{ __('موقوفة') }}@endunless
                            @if ($i->card) · <a href="{{ route('products', ['q' => $i->card->sku]) }}" class="underline">{{ __('بطاقة الصنف') }}</a>@endif</div>
                            @if ($i->accessories->isNotEmpty())<div class="mt-0.5 text-xs text-slate-500">{{ __('الملحقات: :list', ['list' => $i->accessories->map->displayName()->join('، ')]) }}</div>@endif
                            </div></div>
                            @foreach (collect($i->pricing())->where('custom', true) as $cr)<span class="badge mt-1 me-1 text-[11px]">{{ $cr['label'] }} · <span class="tabular-nums">{{ number_format($cr['price'], 2) }}</span></span>@endforeach</td>
                        @foreach (array_keys($per) as $p)<td class="text-end tabular-nums">{{ $i->{'rate_'.$p} ? number_format((float) $i->{'rate_'.$p}, 2) : '—' }}</td>@endforeach
                        <td class="text-end tabular-nums">{{ number_format((float) $i->deposit, 2) }}</td>
                        <td class="text-sm">
                            <span class="tabular-nums">{{ __(':n قطعة', ['n' => $fleet]) }}</span> · <span @class(['text-emerald-700 dark:text-emerald-400' => $rented < $fleet, 'text-rose-600' => $rented >= $fleet && $fleet > 0])>{{ __('مؤجَّر الآن :n', ['n' => $rented]) }}</span>
                            @if ($i->isSerial())
                                <div class="mt-1 flex max-w-72 flex-wrap gap-1">@foreach ($i->units as $u)<span @class(['badge text-[11px]', 'badge-warn' => $u->status === 'maintenance', 'badge-bad' => $u->status === 'retired']) dir="ltr" title="{{ __(\App\Models\RentalUnit::STATUSES[$u->status]) }}">{{ $u->serial }}</span>@endforeach</div>
                            @endif
                        </td>
                        <td class="text-end"><button type="button" class="btn btn-ghost" onclick='rentItemEdit(@json($edit), "{{ route('rentals.items.update', $i) }}")'>{{ __('تعديل') }}</button></td>
                    </tr>
                @empty
                    <x-empty-row cols="8">{{ __('لا توجد معدات بعد.') }} <button type="button" class="font-semibold underline" onclick="rentItemNew()">{{ __('أضف أول معدة') }}</button></x-empty-row>
                @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <x-form-dialog id="dlg-item" :label="__('معدة')" :action="route('rentals.items.store')" :hint="__('اكتب سعرًا واحدًا على الأقل. «أوفر سعر» في العقد يجمع بين الأسعار.')" wide :tabs="true">
        <div class="fd-sec">{{ __('البيانات') }}</div>
        <div><label class="label" for="ri-name">{{ __('الاسم') }}</label><input id="ri-name" name="name" class="input" required maxlength="150" placeholder="{{ __('مثال: سقالة حديد 2م') }}"></div>
        <div><label class="label" for="ri-en">{{ __('الاسم بالإنجليزية') }}</label><input id="ri-en" name="name_en" class="input" dir="ltr" maxlength="150"></div>
        <div><label class="label" for="ri-cat">{{ __('التصنيف') }}</label><input id="ri-cat" name="category" class="input" maxlength="80" list="ri-cats">
            <datalist id="ri-cats">@foreach ($items->pluck('category')->filter()->unique() as $cat)<option value="{{ $cat }}">@endforeach</datalist></div>
        <label class="flex items-center gap-2 self-end pb-2 text-sm"><input type="hidden" name="is_active" value="0"><input type="checkbox" name="is_active" value="1" checked> {{ __('متاحة للتأجير') }}</label>

        <div class="fd-sec">{{ __('الأسعار') }}</div>
        @foreach ($per as $p => $l)
            <div><label class="label" for="ri-{{ $p }}">{{ __('سعر :period', ['period' => \App\Models\RentalItem::periodLabel($p)]) }}</label><input id="ri-{{ $p }}" name="rate_{{ $p }}" type="number" min="0" step="0.01" class="input tabular-nums" dir="ltr"></div>
        @endforeach
        {{-- وحدات مدة يعرّفها التاجر (TAS-3004): نصف يوم، نهاية أسبوع، موسم… بمدتها وسعرها، وتظهر في نقطة التأجير ويدخلها «أوفر سعر» --}}
        <div class="sm:col-span-2">
            <div class="mb-1 flex items-center justify-between gap-2"><span class="label !mb-0">{{ __('وحدات مدة أخرى') }}</span><button type="button" class="text-sm font-semibold hover:underline" onclick="riAddRate()">{{ __('+ وحدة') }}</button></div>
            <div id="ri-rates" class="space-y-2"></div>
            <p class="mt-1 text-xs text-slate-500">{{ __('مثل «نصف يوم» 12 ساعة، أو «نهاية الأسبوع» يومان، بسعر خاص.') }}</p>
        </div>
        <div><label class="label" for="ri-dep">{{ __('التأمين لكل قطعة') }}</label><input id="ri-dep" name="deposit" type="number" min="0" step="0.01" class="input tabular-nums" dir="ltr" value="0"></div>
        <div><label class="label" for="ri-rep">{{ __('قيمة الاستبدال') }}</label><input id="ri-rep" name="replacement_value" type="number" min="0" step="0.01" class="input tabular-nums" dir="ltr">
            <p class="mt-1 text-xs text-slate-500">{{ __('تُقترح رسمًا للقطعة المفقودة عند الإرجاع.') }}</p></div>

        <div class="fd-sec">{{ __('القطع') }}</div>
        <div class="sm:col-span-2 flex flex-wrap gap-1.5">@foreach (\App\Models\RentalItem::TRACKING as $k => $l)<label class="chip cursor-pointer"><input type="radio" name="tracking" value="{{ $k }}" class="sr-only" required @checked($k === 'quantity')>{{ __($l) }}</label>@endforeach</div>
        <div data-ri="quantity"><label class="label" for="ri-qty">{{ __('عدد القطع') }}</label><input id="ri-qty" name="quantity" type="number" min="0" class="input tabular-nums" dir="ltr" value="1"></div>
        <div class="sm:col-span-2" data-ri="serial"><label class="label" for="ri-ser">{{ __('الأرقام التسلسلية (رقم في كل سطر)') }}</label><textarea id="ri-ser" name="serials" rows="4" class="input" dir="ltr" placeholder="GEN-001&#10;GEN-002"></textarea></div>
        <div class="sm:col-span-2" data-ri="serial" id="ri-units"></div>
        <fieldset class="sm:col-span-2 min-w-0">
            <legend class="label">{{ __('ملحقات تُقترح مع المعدة') }}</legend>
            <input type="hidden" name="accessories_form" value="1">
            <div class="flex flex-wrap gap-1.5" data-acc-box>
                @foreach ($items as $ai)<label class="chip cursor-pointer" data-ri-acc="{{ $ai->id }}"><input type="checkbox" name="accessories[]" value="{{ $ai->id }}" class="sr-only">{{ $ai->displayName() }}</label>@endforeach
            </div>
            <p class="mt-1 text-xs text-slate-500">{{ __('مثل سلك التوصيل مع الدرل: الملحق معدة تُؤجَّر وحدها أيضًا، ويُقترح على العميل والكاشير عند اختيار هذه المعدة.') }}</p>
        </fieldset>
        <p class="sm:col-span-2 text-xs text-slate-500">{{ __('الصور والوصف والمواصفات من بطاقة الصنف في «الأصناف».') }}</p>
        <div class="sm:col-span-2"><label class="label" for="ri-notes">{{ __('ملاحظات داخلية') }}</label><textarea id="ri-notes" name="notes" rows="2" class="input" maxlength="2000"></textarea></div>
    </x-form-dialog>

    <x-form-dialog id="dlg-rset" :label="__('إعدادات الإيجار')" :action="route('rentals.settings')">
        <div><label class="label" for="rs-grace">{{ __('مهلة السماح بالتأخير (ساعة)') }}</label><input id="rs-grace" name="grace_hours" type="number" min="0" max="72" step="0.5" class="input tabular-nums" dir="ltr" required></div>
        <div><label class="label" for="rs-mult">{{ __('معامل رسوم التأخير') }}</label><input id="rs-mult" name="late_multiplier" type="number" min="0" max="10" step="0.05" class="input tabular-nums" dir="ltr" required>
            <p class="mt-1 text-xs text-slate-500">{{ __('1 = سعر الإيجار نفسه عن مدة التأخير، و1.5 = مرة ونصف.') }}</p></div>
        {{-- طلب حسن #68: العقد يصدر بدفع فقط، أو بدفع أو بدونه؛ والفاتورة تصدر عند تسليم المعدات في الحالتين --}}
        <div class="sm:col-span-2"><label class="label" for="rs-pay">{{ __('الدفع عند إصدار العقد') }}</label>
            @php $rsLock = \App\Platform\PosControls::lock(auth()->user()->establishment, 'contract_payment'); @endphp
            <select id="rs-pay" name="contract_payment" class="input" @disabled($rsLock)>@foreach (\App\Services\Rentals::CONTRACT_PAYMENT as $k => $lab)<option value="{{ $k }}">{{ __($lab) }}</option>@endforeach</select>
            <x-platform-lock :lock="$rsLock" control="contract_payment" class="mt-1" />
            <p class="mt-1 text-xs text-slate-500">{{ __('فاتورة الإيجار تصدر عند تسليم المعدات للعميل، ويُخصم منها ما دفعه عند إصدار العقد.') }}</p></div>
        <div class="sm:col-span-2"><label class="label" for="rs-terms">{{ __('شروط العقد (بند في كل سطر)') }}</label><textarea id="rs-terms" name="terms" rows="7" class="input" maxlength="5000"></textarea></div>
    </x-form-dialog>

    {{-- حقول هوية المستأجر (TAS-3005): كل حقل أساسي مخفي أو اختياري أو مطلوب، وحقول التاجر الخاصة --}}
    @php
        $idFields = \App\Services\RentalIdentity::fields(auth()->user()->establishment);
        $modes = \App\Services\RentalIdentity::MODES; $types = \App\Services\RentalIdentity::TYPES;
        $rmenu = \App\Services\RentalMenu::settings(auth()->user()->establishment);
        $rsvc = \App\Services\Rentals::services(auth()->user()->establishment);
        $rbranches = auth()->user()->establishment->branches()->whereIn('id', auth()->user()->branchIds())->where('is_active', true)->orderBy('id')->get();
    @endphp
    <x-form-dialog id="dlg-rid" :label="__('هوية المستأجر')" :title="__('بيانات هوية المستأجر في العقد')" :action="route('rentals.settings.identity')" wide
        :hint="__('تُحفظ في ملف العميل وتظهر في العقد المطبوع. المطلوب يُلزم الكاشير بإدخاله قبل إصدار العقد.')">
        <div class="fd-sec sm:col-span-2">{{ __('الحقول الأساسية') }}</div>
        @foreach (array_filter($idFields, fn ($f) => $f['builtin']) as $fd)
            <div class="flex items-center justify-between gap-3 rounded-xl border border-slate-200 px-3 py-2 dark:border-slate-700">
                <label for="rid-{{ $fd['key'] }}" class="text-sm font-medium">{{ __($fd['label']) }}</label>
                <select id="rid-{{ $fd['key'] }}" name="modes[{{ $fd['key'] }}]" class="input !w-32 !py-1.5 text-sm">@foreach ($modes as $k => $l)<option value="{{ $k }}" @selected($fd['mode'] === $k)>{{ __($l) }}</option>@endforeach</select>
            </div>
        @endforeach
        <div class="fd-sec sm:col-span-2">{{ __('حقول خاصة') }}</div>
        <div class="space-y-2 sm:col-span-2" id="rid-custom">
            @foreach (array_values(array_filter($idFields, fn ($f) => ! $f['builtin'])) as $i => $fd)
                <div class="grid grid-cols-2 gap-2 rounded-xl border border-slate-200 p-2 sm:grid-cols-[minmax(0,1.3fr)_minmax(0,1fr)_7rem_7rem_auto] dark:border-slate-700" data-cf>
                    <input type="hidden" name="custom[{{ $i }}][key]" value="{{ $fd['key'] }}">
                    <input name="custom[{{ $i }}][label]" class="input" maxlength="60" value="{{ $fd['label'] }}" aria-label="{{ __('اسم الحقل') }}">
                    <input name="custom[{{ $i }}][label_en]" class="input" dir="ltr" maxlength="60" value="{{ $fd['label_en'] }}" placeholder="English" aria-label="{{ __('الاسم بالإنجليزية') }}">
                    <select name="custom[{{ $i }}][type]" class="input" aria-label="{{ __('النوع') }}" onchange="ridOpt(this)">@foreach ($types as $k => $l)<option value="{{ $k }}" @selected($fd['type'] === $k)>{{ __($l) }}</option>@endforeach</select>
                    <select name="custom[{{ $i }}][mode]" class="input" aria-label="{{ __('الحالة') }}">@foreach ($modes as $k => $l)<option value="{{ $k }}" @selected($fd['mode'] === $k)>{{ __($l) }}</option>@endforeach</select>
                    <button type="button" class="text-slate-400 hover:text-rose-600" onclick="this.closest('[data-cf]').remove()" aria-label="{{ __('حذف') }}">✕</button>
                    <input name="custom[{{ $i }}][options]" class="input col-span-full {{ $fd['type'] === 'select' ? '' : 'hidden' }}" maxlength="1000" value="{{ implode('، ', $fd['options']) }}" placeholder="{{ __('الخيارات مفصولة بفاصلة') }}" aria-label="{{ __('الخيارات') }}">
                </div>
            @endforeach
        </div>
        <div class="sm:col-span-2"><button type="button" class="btn btn-ghost text-sm" onclick="ridAdd()">+ {{ __('حقل خاص') }}</button>
            <p class="mt-1 text-xs text-slate-500">{{ __('مثال: جهة العمل، رقم لوحة السيارة، اسم الكفيل. حتى :n حقول.', ['n' => \App\Services\RentalIdentity::MAX_CUSTOM]) }}</p></div>
    </x-form-dialog>

    {{-- منيو التأجير الإلكتروني وخدمات التجهيز (TAS-3005) --}}
    <x-form-dialog id="dlg-rmenu" :label="__('منيو التأجير')" :title="__('منيو التأجير الإلكتروني')" :action="route('rentals.settings.menu')" wide :tabs="true">
        <div class="fd-sec">{{ __('المنيو') }}</div>
        <label class="flex items-center gap-2 text-sm sm:col-span-2"><input type="hidden" name="on" value="0"><input type="checkbox" name="on" value="1" @checked($rmenu['on'])> {{ __('تفعيل منيو التأجير: يطلب العميل المعدات والمدة من رابط الفرع، ويصل الطلب إلى نقطة التأجير') }}</label>
        @if ($rmenu['on'])
            <div class="space-y-1 sm:col-span-2">
                @foreach ($rbranches as $b)
                    @php $url = \App\Services\RentalMenu::url($b); @endphp
                    <div class="flex items-center gap-2 rounded-xl bg-slate-100 px-3 py-2 text-sm dark:bg-slate-800"><span class="shrink-0 font-medium">{{ $b->name }}</span><a href="{{ $url }}" target="_blank" rel="noopener" class="min-w-0 flex-1 truncate text-slate-500 underline" dir="ltr">{{ $url }}</a>
                        <button type="button" class="btn btn-ghost !px-2 !py-1 text-xs" onclick="navigator.clipboard.writeText('{{ $url }}'); toast(__('نُسخ الرابط.'), 'success')">{{ __('نسخ') }}</button></div>
                @endforeach
            </div>
        @endif
        <label class="flex items-center gap-2 text-sm"><input type="hidden" name="pickup" value="0"><input type="checkbox" name="pickup" value="1" @checked($rmenu['pickup'])> {{ __('الاستلام من الفرع') }}</label>
        <label class="flex items-center gap-2 text-sm"><input type="hidden" name="delivery" value="0"><input type="checkbox" name="delivery" value="1" @checked($rmenu['delivery'])> {{ __('التوصيل إلى موقع العميل') }}</label>
        <div><label class="label" for="rm-fee">{{ __('رسوم التوصيل') }}</label><input id="rm-fee" name="delivery_fee" type="number" min="0" step="0.01" class="input tabular-nums" dir="ltr" value="{{ $rmenu['delivery_fee'] }}"></div>
        <div><label class="label" for="rm-lead">{{ __('أقرب موعد للاستلام بعد الطلب (ساعة)') }}</label><input id="rm-lead" name="lead_hours" type="number" min="0" max="168" class="input tabular-nums" dir="ltr" value="{{ $rmenu['lead_hours'] }}" required></div>
        <label class="flex items-center gap-2 text-sm sm:col-span-2"><input type="hidden" name="ask_identity" value="0"><input type="checkbox" name="ask_identity" value="1" @checked($rmenu['ask_identity'])> {{ __('اطلب بيانات الهوية من العميل في المنيو (الحقول الظاهرة في «هوية المستأجر»)') }}</label>
        <div class="sm:col-span-2"><label class="label" for="rm-note">{{ __('ملاحظة تظهر للعميل') }}</label><textarea id="rm-note" name="note" rows="2" class="input" maxlength="500" placeholder="{{ __('مثال: التوصيل داخل المدينة فقط، والتركيب خلال ساعتين من الاستلام.') }}">{{ $rmenu['note'] }}</textarea></div>
        <div class="fd-sec">{{ __('خدمات التجهيز') }}</div>
        <p class="text-xs text-slate-500 sm:col-span-2">{{ __('تركيب، إعداد موقع، تشغيل… بسعر ثابت للعقد. تظهر في المنيو ونافذة الدفع في نقطة التأجير، وتُفوتر سطرًا واحدًا.') }}</p>
        <div class="space-y-2 sm:col-span-2" id="rm-svcs">
            @foreach ($rsvc as $i => $x)
                <div class="grid grid-cols-[minmax(0,1.3fr)_minmax(0,1fr)_6rem_auto] gap-2" data-svc>
                    <input type="hidden" name="services[{{ $i }}][key]" value="{{ $x['key'] }}">
                    <input name="services[{{ $i }}][name]" class="input" maxlength="80" value="{{ $x['name'] }}" aria-label="{{ __('اسم الخدمة') }}">
                    <input name="services[{{ $i }}][name_en]" class="input" dir="ltr" maxlength="80" value="{{ $x['name_en'] }}" placeholder="English" aria-label="{{ __('الاسم بالإنجليزية') }}">
                    <input name="services[{{ $i }}][price]" type="number" min="0" step="0.01" class="input tabular-nums" dir="ltr" value="{{ $x['price'] }}" aria-label="{{ __('السعر') }}">
                    <button type="button" class="text-slate-400 hover:text-rose-600" onclick="this.closest('[data-svc]').remove()" aria-label="{{ __('حذف') }}">✕</button>
                </div>
            @endforeach
        </div>
        <div class="sm:col-span-2"><button type="button" class="btn btn-ghost text-sm" onclick="rmAddSvc()">+ {{ __('خدمة') }}</button></div>
    </x-form-dialog>

    <script>
        let ridN = {{ count($idFields) }}, rmN = {{ count($rsvc) }};
        function ridOpt(sel) { sel.closest('[data-cf]').querySelector('[name$="[options]"]').classList.toggle('hidden', sel.value !== 'select'); }
        function ridAdd() {
            const i = ridN++;
            document.getElementById('rid-custom').insertAdjacentHTML('beforeend', `<div class="grid grid-cols-2 gap-2 rounded-xl border border-slate-200 p-2 sm:grid-cols-[minmax(0,1.3fr)_minmax(0,1fr)_7rem_7rem_auto] dark:border-slate-700" data-cf>
                <input name="custom[${i}][label]" class="input" maxlength="60" placeholder="${__('اسم الحقل')}" aria-label="${__('اسم الحقل')}">
                <input name="custom[${i}][label_en]" class="input" dir="ltr" maxlength="60" placeholder="English" aria-label="${__('الاسم بالإنجليزية')}">
                <select name="custom[${i}][type]" class="input" aria-label="${__('النوع')}" onchange="ridOpt(this)">${Object.entries(@json(collect($types)->map(fn ($l) => __($l)))).map(([k, l]) => `<option value="${k}">${l}</option>`).join('')}</select>
                <select name="custom[${i}][mode]" class="input" aria-label="${__('الحالة')}">${Object.entries(@json(collect($modes)->map(fn ($l) => __($l)))).map(([k, l]) => `<option value="${k}" ${k === 'optional' ? 'selected' : ''}>${l}</option>`).join('')}</select>
                <button type="button" class="text-slate-400 hover:text-rose-600" onclick="this.closest('[data-cf]').remove()" aria-label="${__('حذف')}">✕</button>
                <input name="custom[${i}][options]" class="input col-span-full hidden" maxlength="1000" placeholder="${__('الخيارات مفصولة بفاصلة')}" aria-label="${__('الخيارات')}"></div>`);
        }
        function rmAddSvc() {
            const i = rmN++;
            document.getElementById('rm-svcs').insertAdjacentHTML('beforeend', `<div class="grid grid-cols-[minmax(0,1.3fr)_minmax(0,1fr)_6rem_auto] gap-2" data-svc>
                <input name="services[${i}][name]" class="input" maxlength="80" placeholder="${__('مثال: تركيب وتشغيل')}" aria-label="${__('اسم الخدمة')}">
                <input name="services[${i}][name_en]" class="input" dir="ltr" maxlength="80" placeholder="English" aria-label="${__('الاسم بالإنجليزية')}">
                <input name="services[${i}][price]" type="number" min="0" step="0.01" class="input tabular-nums" dir="ltr" placeholder="0.00" aria-label="${__('السعر')}">
                <button type="button" class="text-slate-400 hover:text-rose-600" onclick="this.closest('[data-svc]').remove()" aria-label="${__('حذف')}">✕</button></div>`);
        }
    </script>

    <script>
        const riStatuses = @json(collect(\App\Models\RentalUnit::STATUSES)->map(fn ($l) => __($l)));
        function riSync() {
            const f = document.querySelector('#dlg-item form'), t = f.elements.tracking.value;
            f.querySelectorAll('[data-ri]').forEach((d) => { d.hidden = d.dataset.ri !== t; d.querySelectorAll('input, textarea, select').forEach((x) => (x.disabled = d.hidden)); });
        }
        let riN = 0;
        function riAddRate(r = {}) {
            const i = riN++, esc = (x) => String(x ?? '').replace(/[&<>"]/g, (c) => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;'}[c]));
            const days = r.hours && r.hours % 24 === 0, count = r.hours ? (days ? r.hours / 24 : r.hours) : '';
            document.getElementById('ri-rates').insertAdjacentHTML('beforeend', `<div class="grid grid-cols-2 gap-2 rounded-xl border border-slate-200 p-2 sm:grid-cols-[minmax(0,1.4fr)_minmax(0,1fr)_4.5rem_5.5rem_6rem_auto] dark:border-slate-700" data-rate>
                ${r.key ? `<input type="hidden" name="custom_rates[${i}][key]" value="${esc(r.key)}">` : ''}
                <input name="custom_rates[${i}][name]" class="input" maxlength="40" value="${esc(r.name)}" placeholder="${__('الاسم: نصف يوم')}" aria-label="${__('اسم الوحدة')}">
                <input name="custom_rates[${i}][name_en]" class="input" dir="ltr" maxlength="40" value="${esc(r.name_en)}" placeholder="Half day" aria-label="${__('الاسم بالإنجليزية')}">
                <input name="custom_rates[${i}][count]" type="number" min="1" class="input tabular-nums" dir="ltr" value="${count}" aria-label="${__('المدة')}">
                <select name="custom_rates[${i}][per]" class="input" aria-label="${__('وحدة المدة')}"><option value="hour">${__('ساعات')}</option><option value="day" ${days ? 'selected' : ''}>${__('أيام')}</option></select>
                <input name="custom_rates[${i}][price]" type="number" min="0" step="0.01" class="input tabular-nums" dir="ltr" value="${r.price ?? ''}" placeholder="${__('السعر')}" aria-label="${__('السعر')}">
                <button type="button" class="text-slate-400 hover:text-rose-600" onclick="this.closest('[data-rate]').remove()" aria-label="${__('حذف')}">✕</button></div>`);
        }
        const riSelf = (id) => document.querySelectorAll('[data-ri-acc]').forEach((c) => c.hidden = String(id || '') === c.dataset.riAcc);
        function rentItemNew() { openForm('dlg-item'); riSelf(null); document.getElementById('ri-units').innerHTML = ''; document.getElementById('ri-rates').innerHTML = ''; riSync(); }
        function rentItemEdit(v, url) {
            openForm('dlg-item', v, url); riSelf(v.self);
            document.getElementById('ri-rates').innerHTML = ''; (v.custom || []).forEach((r) => riAddRate(r));
            const box = document.getElementById('ri-units'), esc = (x) => String(x ?? '').replace(/[&<>"]/g, (c) => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;'}[c]));
            box.innerHTML = v.units?.length ? `<div class="label">${__('حالة القطع')}</div><div class="grid gap-2 sm:grid-cols-2">` + v.units.map((u) => `<label class="flex items-center gap-2 text-sm"><span class="w-28 truncate" dir="ltr">${esc(u.serial)}</span><select name="unit_status[${u.id}]" class="input">${Object.entries(riStatuses).map(([k, l]) => `<option value="${k}" ${u.status === k ? 'selected' : ''}>${esc(l)}</option>`).join('')}</select></label>`).join('') + '</div>' : '';
            riSync();
        }
        (() => {
            const f = document.querySelector('#dlg-item form');
            f.addEventListener('change', (e) => { if (e.target.name === 'tracking') riSync(); });
            f.addEventListener('reset', () => setTimeout(riSync));
            riSync();
            // ?new=<الاسم> من بحث نقطة التأجير (TAS-3232): نافذة معدة جديدة بالاسم المكتوب
            const nq = new URLSearchParams(location.search).get('new');
            if (nq !== null) { rentItemNew(); document.getElementById('ri-name').value = nq.slice(0, 150); }
        })();
    </script>
</x-layouts.app>
