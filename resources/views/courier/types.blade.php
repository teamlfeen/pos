{{-- أنواع الشحن (TAS-3370): لكل نوع فئته وإعداده (الوزن والأبعاد وطرق التسليم والتحقق، والحرارة للمبرد والمجمد، والشهادة والقفص للحيوانات) --}}
@php
    $money = fn ($v) => rtrim(rtrim(number_format((float) $v, 2), '0'), '.');
    $form = fn ($t) => ($c = $t->config()) ? [
        'category' => $t->category, 'code' => $t->code, 'name' => $t->name, 'name_en' => $t->name_en, 'description' => $t->description,
        'surcharge' => $t->surcharge, 'sort' => $t->sort, 'is_active' => $t->is_active ? 1 : 0, 'max_weight' => $c['max_weight'] ?? null,
        'max_dims[0]' => $c['max_dims'][0] ?? null, 'max_dims[1]' => $c['max_dims'][1] ?? null, 'max_dims[2]' => $c['max_dims'][2] ?? null,
        'methods' => $t->methods(), 'cod' => ($c['cod'] ?? false) ? 1 : 0, 'signature' => ($c['signature'] ?? false) ? 1 : 0, 'id_check' => ($c['id_check'] ?? false) ? 1 : 0,
        'photo' => ($c['photo'] ?? false) ? 1 : 0, 'insurance_percent' => $c['insurance_percent'] ?? null, 'sla_hours' => $c['sla_hours'] ?? null, 'handling' => $c['handling'] ?? null,
        'temp_min' => $c['temp_min'] ?? null, 'temp_max' => $c['temp_max'] ?? null, 'temp_log' => ($c['temp_log'] ?? false) ? 1 : 0, 'max_hours' => $c['max_hours'] ?? null,
        'vet_certificate' => ($c['vet_certificate'] ?? false) ? 1 : 0, 'cage' => ($c['cage'] ?? false) ? 1 : 0, 'species' => $c['species'] ?? null,
        'animal_hours' => $t->category === 'animal' ? ($c['max_hours'] ?? null) : null,
    ] : [];
    $defaults = collect(\App\Models\ShipmentType::DEFAULTS)->map(fn ($c) => [
        'max_weight' => $c['max_weight'], 'max_dims[0]' => $c['max_dims'][0], 'max_dims[1]' => $c['max_dims'][1], 'max_dims[2]' => $c['max_dims'][2],
        'methods' => $c['methods'], 'cod' => ($c['cod'] ?? false) ? 1 : 0, 'signature' => ($c['signature'] ?? false) ? 1 : 0, 'id_check' => ($c['id_check'] ?? false) ? 1 : 0,
        'photo' => ($c['photo'] ?? false) ? 1 : 0, 'insurance_percent' => $c['insurance_percent'] ?? null, 'temp_min' => $c['temp_min'] ?? null, 'temp_max' => $c['temp_max'] ?? null,
        'temp_log' => ($c['temp_log'] ?? false) ? 1 : 0, 'max_hours' => $c['max_hours'] ?? null, 'animal_hours' => $c['max_hours'] ?? null, 'vet_certificate' => ($c['vet_certificate'] ?? false) ? 1 : 0, 'cage' => ($c['cage'] ?? false) ? 1 : 0,
    ]);
@endphp
<x-layouts.app :title="__('أنواع الشحن')">
    <x-slot:actions>
        <button type="button" class="btn btn-primary" onclick='openForm("dlg-type", Object.assign({category: "parcel", is_active: 1, sort: 0, surcharge: 0}, TYPE_DEFAULTS.parcel))'>+ {{ __('نوع شحن') }}</button>
    </x-slot:actions>
    @include('courier._nav')

    <div class="grid gap-3 md:grid-cols-2 xl:grid-cols-3">
        @forelse ($types as $t)
            @php $c = $t->config(); @endphp
            <div @class(['card flex flex-col gap-2', 'opacity-60' => ! $t->is_active])>
                <div class="flex items-start justify-between gap-2">
                    <div class="min-w-0">
                        <div class="font-bold">{{ $t->displayName() }} @unless ($t->is_active)<span class="badge">{{ __('موقوف') }}</span>@endunless</div>
                        <div class="text-xs text-slate-500"><span dir="ltr">{{ $t->code }}</span> · {{ $t->categoryLabel() }}</div>
                    </div>
                    @if ($t->surcharge > 0)<span class="shrink-0 text-sm font-bold tabular-nums">+{{ $money($t->surcharge) }} {{ $cur }}</span>@endif
                </div>
                @if ($t->description)<p class="text-sm text-slate-500">{{ $t->description }}</p>@endif
                <dl class="grid grid-cols-2 gap-x-3 gap-y-1 text-sm">
                    <dt class="text-slate-500">{{ __('أقصى وزن') }}</dt><dd class="tabular-nums">{{ __(':n كجم', ['n' => $money($c['max_weight'] ?? 0)]) }}</dd>
                    @if (! empty($c['max_dims']))<dt class="text-slate-500">{{ __('أقصى أبعاد') }}</dt><dd class="tabular-nums" dir="ltr">{{ implode('×', array_map($money, $c['max_dims'])) }} cm</dd>@endif
                    @if ($t->isTemperatureControlled())<dt class="text-slate-500">{{ __('الحرارة') }}</dt><dd class="tabular-nums" dir="ltr">{{ $money($c['temp_min']) }}° … {{ $money($c['temp_max']) }}°</dd>@endif
                    @if (! empty($c['max_hours']))<dt class="text-slate-500">{{ __('أقصى مدة في الطريق') }}</dt><dd>{{ __(':n ساعة', ['n' => $c['max_hours']]) }}</dd>@endif
                </dl>
                <div class="flex flex-wrap gap-1">
                    @foreach ($t->methods() as $m)<span class="rounded-full bg-slate-100 px-2 py-0.5 text-xs dark:bg-slate-800">{{ __(\App\Models\ShipmentType::METHODS[$m]) }}</span>@endforeach
                    @foreach (['cod' => 'الدفع عند الاستلام', 'signature' => 'توقيع المستلم', 'id_check' => 'التحقق من الهوية', 'photo' => 'صورة عند التسليم', 'temp_log' => 'سجل الحرارة', 'vet_certificate' => 'شهادة بيطرية', 'cage' => 'قفص نقل'] as $k => $label)
                        @if (! empty($c[$k]))<span class="rounded-full border border-slate-200 px-2 py-0.5 text-xs dark:border-slate-700">{{ __($label) }}</span>@endif
                    @endforeach
                </div>
                <div class="mt-auto flex gap-1.5 pt-1">
                    <button type="button" class="btn btn-ghost !py-1.5" onclick='openForm("dlg-type", @json($form($t)), @json(route("courier.types.update", $t)))'>{{ __('تعديل') }}</button>
                    <form method="POST" action="{{ route('courier.types.destroy', $t) }}" onsubmit="return confirm(@js(__('حذف نوع الشحن؟')))">@csrf @method('DELETE')<button class="btn btn-ghost !py-1.5 !text-rose-600">{{ __('حذف') }}</button></form>
                </div>
            </div>
        @empty
            <p class="card text-center text-sm text-slate-500 md:col-span-2 xl:col-span-3">{{ __('لا أنواع شحن بعد. أضف «طرود» أولًا.') }}</p>
        @endforelse
    </div>

    <x-form-dialog id="dlg-type" :label="__('نوع شحن')" :action="route('courier.types.store')" wide :tabs="true">
        <div class="fd-sec">{{ __('البيانات') }}</div>
        <div><label class="label" for="ty-cat">{{ __('الفئة') }}</label>
            <select id="ty-cat" name="category" class="input" required data-type-category>@foreach (\App\Models\ShipmentType::CATEGORIES as $k => $label)<option value="{{ $k }}">{{ __($label) }}</option>@endforeach</select></div>
        <div><label class="label" for="ty-code">{{ __('الرمز') }}</label><input id="ty-code" name="code" class="input uppercase" dir="ltr" required maxlength="20"></div>
        <div><label class="label" for="ty-name">{{ __('الاسم') }}</label><input id="ty-name" name="name" class="input" required maxlength="80"></div>
        <div><label class="label" for="ty-en">{{ __('الاسم بالإنجليزية') }}</label><input id="ty-en" name="name_en" class="input" dir="ltr" maxlength="80"></div>
        <div><label class="label" for="ty-sur">{{ __('رسوم إضافية') }} ({{ $cur }})</label><input id="ty-sur" name="surcharge" type="number" step="0.01" min="0" class="input tabular-nums"></div>
        <div><label class="label" for="ty-sort">{{ __('الترتيب') }}</label><input id="ty-sort" name="sort" type="number" min="0" class="input tabular-nums"></div>
        <div class="sm:col-span-2"><label class="label" for="ty-desc">{{ __('الوصف') }}</label><input id="ty-desc" name="description" class="input" maxlength="300"></div>
        <label class="flex items-center gap-2 text-sm sm:col-span-2"><input type="hidden" name="is_active" value="0"><input type="checkbox" name="is_active" value="1"> {{ __('متاح للشحن') }}</label>

        <div class="fd-sec">{{ __('الحدود والتسليم') }}</div>
        <div><label class="label" for="ty-mw">{{ __('أقصى وزن (كجم)') }}</label><input id="ty-mw" name="max_weight" type="number" step="0.01" min="0.01" class="input tabular-nums" required></div>
        <div><span class="label">{{ __('أقصى أبعاد (سم): طول × عرض × ارتفاع') }}</span>
            <div class="grid grid-cols-3 gap-2" dir="ltr">@foreach ([0, 1, 2] as $i)<input name="max_dims[{{ $i }}]" type="number" min="1" class="input tabular-nums" aria-label="{{ [__('الطول'), __('العرض'), __('الارتفاع')][$i] }}">@endforeach</div></div>
        <div class="sm:col-span-2"><span class="label">{{ __('طرق التسليم المسموحة') }}</span>
            <div class="flex flex-wrap gap-3">@foreach (\App\Models\ShipmentType::METHODS as $k => $label)<label class="flex items-center gap-2 text-sm"><input type="checkbox" name="methods[]" value="{{ $k }}"> {{ __($label) }}</label>@endforeach</div>
            <p class="mt-1 text-xs text-slate-500">{{ __('الحيوانات لا تُسلَّم عبر الخزائن ولا نقاط الاستلام، والشحنات الكبيرة والثمينة لا تُسلَّم عبر الخزائن.') }}</p></div>
        <div class="sm:col-span-2 flex flex-wrap gap-x-5 gap-y-2">
            @foreach (['cod' => 'يقبل الدفع عند الاستلام', 'signature' => 'توقيع المستلم', 'id_check' => 'التحقق من هوية المستلم', 'photo' => 'صورة عند التسليم'] as $k => $label)
                <label class="flex items-center gap-2 text-sm"><input type="hidden" name="{{ $k }}" value="0"><input type="checkbox" name="{{ $k }}" value="1"> {{ __($label) }}</label>
            @endforeach
        </div>
        <div><label class="label" for="ty-ins">{{ __('التأمين (% من القيمة المعلنة)') }}</label><input id="ty-ins" name="insurance_percent" type="number" step="0.01" min="0" max="100" class="input tabular-nums"></div>
        <div><label class="label" for="ty-sla">{{ __('مدة التوصيل المستهدفة (ساعة)') }}</label><input id="ty-sla" name="sla_hours" type="number" min="1" max="720" class="input tabular-nums"></div>
        <div class="sm:col-span-2"><label class="label" for="ty-hand">{{ __('تعليمات المناولة') }}</label><input id="ty-hand" name="handling" class="input" maxlength="300" placeholder="{{ __('مثل: هذا الوجه للأعلى، لا تُكدّس') }}"></div>

        <div class="fd-sec" data-when="category=cold|frozen">{{ __('الحرارة') }}</div>
        <div><label class="label" for="ty-tmin">{{ __('أدنى حرارة (°م)') }}</label><input id="ty-tmin" name="temp_min" type="number" step="0.5" min="-80" max="40" class="input tabular-nums" required></div>
        <div><label class="label" for="ty-tmax">{{ __('أعلى حرارة (°م)') }}</label><input id="ty-tmax" name="temp_max" type="number" step="0.5" min="-80" max="40" class="input tabular-nums" required></div>
        <div><label class="label" for="ty-hrs">{{ __('أقصى مدة في الطريق (ساعة)') }}</label><input id="ty-hrs" name="max_hours" type="number" min="1" max="240" class="input tabular-nums"></div>
        <label class="flex items-center gap-2 text-sm"><input type="hidden" name="temp_log" value="0"><input type="checkbox" name="temp_log" value="1"> {{ __('تسجيل الحرارة في كل محطة') }}</label>

        <div class="fd-sec" data-when="category=animal">{{ __('الحيوانات') }}</div>
        <div class="sm:col-span-2"><label class="label" for="ty-sp">{{ __('الأنواع المقبولة') }}</label><input id="ty-sp" name="species" class="input" maxlength="200" placeholder="{{ __('مثل: قطط، كلاب صغيرة، طيور') }}"></div>
        <div><label class="label" for="ty-ahrs">{{ __('أقصى مدة في الطريق (ساعة)') }}</label><input id="ty-ahrs" name="animal_hours" type="number" min="1" max="240" class="input tabular-nums"></div>
        <label class="flex items-center gap-2 text-sm"><input type="hidden" name="vet_certificate" value="0"><input type="checkbox" name="vet_certificate" value="1"> {{ __('شهادة بيطرية إلزامية') }}</label>
        <label class="flex items-center gap-2 text-sm"><input type="hidden" name="cage" value="0"><input type="checkbox" name="cage" value="1"> {{ __('قفص نقل مناسب إلزامي') }}</label>
    </x-form-dialog>
    <script>
        const TYPE_DEFAULTS = @json($defaults);
        // تغيير الفئة في نوع جديد يملأ إعدادها الافتراضي
        document.querySelector('[data-type-category]').addEventListener('change', (e) => {
            const form = e.target.form;
            if (form.elements._method.value !== 'POST') return;
            const d = TYPE_DEFAULTS[e.target.value] || {};
            for (const [k, v] of Object.entries(d)) {
                const el = form.elements[k] ?? form.elements[k + '[]'];
                if (!el) continue;
                if (Array.isArray(v)) { [...(el.length !== undefined ? el : [el])].forEach((c) => (c.checked = v.includes(c.value))); continue; }
                const box = el instanceof RadioNodeList ? [...el].find((x) => x.type === 'checkbox') : el;
                if (box?.type === 'checkbox') box.checked = !!v; else if (box) box.value = v ?? '';
            }
        });
    </script>
</x-layouts.app>
