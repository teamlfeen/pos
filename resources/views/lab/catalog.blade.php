{{-- دليل الفحوص (TAS-2982): التحاليل (العينة والمعايير)، والأشعة (الجهاز وقالب التقرير)، والباقات (فحوصها وسعرها)، ومدة النتيجة والسعر. الدليل الجاهز يُضاف بزر --}}
@php
    $cur = \App\Support\Currency::symbol(auth()->user()->establishment->currency);
    $money = fn ($v) => rtrim(rtrim(number_format((float) $v, 2), '0'), '.');
    $singles = $all->whereIn('kind', ['lab', 'radiology']);
    $values = fn ($t) => $t->only(['code', 'name', 'name_en', 'sample', 'modality', 'tat_hours', 'price', 'instructions', 'template', 'sort']) + ['is_active' => $t->is_active ? 1 : 0, 'tests' => $t->tests->pluck('id')];
@endphp
<x-layouts.app :title="__('دليل الفحوص')">
    <x-slot:actions>
        <a href="{{ route('lab.index') }}" class="btn btn-ghost">{{ __('طلبات الفحص') }}</a>
        <form method="POST" action="{{ route('lab.catalog.starter') }}">@csrf<button class="btn btn-ghost">{{ __('إضافة الدليل الجاهز') }}</button></form>
        <button type="button" class="btn btn-primary" onclick='openForm("dlg-test", {kind: "lab", sample: "blood", tat_hours: 24, price: 0, is_active: 1})'>+ {{ __('فحص') }}</button>
    </x-slot:actions>

    <div class="mb-4 flex flex-wrap gap-1.5">
        <a href="{{ route('lab.catalog.index') }}" data-ws="same" @class(['chip', 'chip-on' => ! $kind])>{{ __('الكل') }} {{ $all->count() }}</a>
        @foreach (\App\Models\LabTest::KINDS as $k => $l)
            <a href="{{ route('lab.catalog.index', ['kind' => $k]) }}" data-ws="same" @class(['chip', 'chip-on' => $kind === $k])>{{ __($l) }} {{ $all->where('kind', $k)->count() }}</a>
        @endforeach
    </div>

    <div class="card !p-0">
        @forelse ($tests as $t)
            <div @class(['flex flex-wrap items-center gap-3 border-b border-slate-100 px-5 py-3 last:border-0 dark:border-slate-800', 'opacity-60' => ! $t->is_active])>
                <div class="min-w-0 flex-1 basis-52">
                    <div class="font-semibold">{{ $t->displayName() }} <span class="text-sm font-normal text-slate-500" dir="ltr">{{ $t->code }}</span>@unless ($t->is_active) <span class="badge">{{ __('موقوف') }}</span>@endunless</div>
                    <div class="mt-0.5 flex flex-wrap gap-x-3 text-sm text-slate-500">
                        <span class="badge">{{ __(\App\Models\LabTest::KINDS[$t->kind]) }}</span>
                        @if ($t->kind === 'lab')<span>{{ __('العينة: :s', ['s' => __(\App\Models\LabTest::SAMPLES[$t->sample] ?? 'أخرى')]) }}</span><span>{{ match (true) { $t->params_count === 0 => __('بلا معايير'), $t->params_count === 1 => __('معيار واحد'), $t->params_count === 2 => __('معياران'), $t->params_count <= 10 => __(':n معايير', ['n' => $t->params_count]), default => __(':n معيارًا', ['n' => $t->params_count]) } }}</span>@endif
                        @if ($t->kind === 'radiology')<span>{{ __(\App\Models\LabTest::MODALITIES[$t->modality] ?? 'أخرى') }}</span>@endif
                        @if ($t->kind === 'panel')<span class="min-w-0">{{ $t->tests->pluck('code')->implode(' · ') }}</span>@endif
                        <span>{{ match (true) { $t->tat_hours === 1 => __('النتيجة خلال ساعة'), $t->tat_hours === 2 => __('النتيجة خلال ساعتين'), $t->tat_hours <= 10 => __('النتيجة خلال :n ساعات', ['n' => $t->tat_hours]), default => __('النتيجة خلال :n ساعة', ['n' => $t->tat_hours]) } }}</span>
                    </div>
                </div>
                <div class="font-bold tabular-nums">{{ $money($t->price) }} {{ $cur }}</div>
                <div class="flex gap-1.5">
                    @if ($t->kind === 'lab')<a href="{{ route('lab.catalog.show', $t) }}" class="btn btn-ghost !py-1.5">{{ __('المعايير') }}</a>@endif
                    <button type="button" class="btn btn-ghost !py-1.5" onclick='openForm("dlg-test-{{ $t->kind }}", {{ json_encode($values($t)) }}, {{ json_encode(route('lab.catalog.update', $t)) }})'>{{ __('تعديل') }}</button>
                    <form method="POST" action="{{ route('lab.catalog.destroy', $t) }}" onsubmit="return confirm(@js(__('حذف الفحص؟')))">@csrf @method('DELETE')<button class="btn btn-ghost !py-1.5 !text-rose-600">{{ __('حذف') }}</button></form>
                </div>
            </div>
        @empty
            <div class="py-12 text-center">
                <div class="font-bold">{{ __('لا فحوص بعد') }}</div>
                <p class="mx-auto mt-1 max-w-md text-sm text-slate-500">{{ __('الدليل الجاهز فيه تحاليل شائعة بقيمها المرجعية للبالغين، وفحوص أشعة بقالب تقرير، وباقتان. عدّل الأسعار والقيم لتطابق أجهزتك.') }}</p>
                <form method="POST" action="{{ route('lab.catalog.starter') }}" class="mt-3">@csrf<button class="btn btn-primary">{{ __('إضافة الدليل الجاهز') }}</button></form>
            </div>
        @endforelse
    </div>

    {{-- فحص جديد: النوع يحدد الحقول (العينة للتحليل، والجهاز والقالب للأشعة، والفحوص للباقة). التعديل بنافذة لكل نوع لأن النوع لا يتغير --}}
    @foreach ([null, 'lab', 'radiology', 'panel'] as $k)
        <x-form-dialog :id="$k ? 'dlg-test-'.$k : 'dlg-test'" :label="$k ? __(\App\Models\LabTest::KINDS[$k]) : __('فحص')" :action="route('lab.catalog.store')" wide>
            @unless ($k)
                <div class="sm:col-span-2"><div class="label">{{ __('النوع') }}</div>
                    <div class="flex flex-wrap gap-1.5">@foreach (\App\Models\LabTest::KINDS as $kk => $l)<label class="chip cursor-pointer"><input type="radio" name="kind" value="{{ $kk }}" class="sr-only" required> {{ __($l) }}</label>@endforeach</div></div>
            @endunless
            <div><label class="label" for="ts-code-{{ $k }}">{{ __('الرمز') }}</label><input id="ts-code-{{ $k }}" name="code" class="input uppercase" dir="ltr" required maxlength="20" pattern="[A-Za-z0-9_\-]+" placeholder="CBC"></div>
            <div><label class="label" for="ts-price-{{ $k }}">{{ __('السعر') }}</label><input id="ts-price-{{ $k }}" name="price" type="number" step="0.01" min="0" class="input tabular-nums" required></div>
            <div><label class="label" for="ts-name-{{ $k }}">{{ __('الاسم') }}</label><input id="ts-name-{{ $k }}" name="name" class="input" required maxlength="150"></div>
            <div><label class="label" for="ts-en-{{ $k }}">{{ __('الاسم بالإنجليزية') }}</label><input id="ts-en-{{ $k }}" name="name_en" class="input" dir="ltr" maxlength="150"></div>
            @if (! $k || $k === 'lab')
                <div @if (! $k) data-when="kind=lab" @endif><label class="label" for="ts-sample-{{ $k }}">{{ __('العينة') }}</label><select id="ts-sample-{{ $k }}" name="sample" class="input">@foreach (\App\Models\LabTest::SAMPLES as $kk => $l)<option value="{{ $kk }}">{{ __($l) }}</option>@endforeach</select></div>
            @endif
            @if (! $k || $k === 'radiology')
                <div @if (! $k) data-when="kind=radiology" @endif><label class="label" for="ts-mod-{{ $k }}">{{ __('الجهاز') }}</label><select id="ts-mod-{{ $k }}" name="modality" class="input">@foreach (\App\Models\LabTest::MODALITIES as $kk => $l)<option value="{{ $kk }}">{{ __($l) }}</option>@endforeach</select></div>
            @endif
            <div><label class="label" for="ts-tat-{{ $k }}">{{ __('النتيجة خلال (ساعة)') }}</label><input id="ts-tat-{{ $k }}" name="tat_hours" type="number" min="1" max="2000" class="input tabular-nums" required></div>
            <div><label class="label" for="ts-sort-{{ $k }}">{{ __('الترتيب') }}</label><input id="ts-sort-{{ $k }}" name="sort" type="number" min="0" class="input tabular-nums"></div>
            <div class="sm:col-span-2"><label class="label" for="ts-ins-{{ $k }}">{{ __('تعليمات للمريض') }}</label><input id="ts-ins-{{ $k }}" name="instructions" class="input" maxlength="300" placeholder="{{ __('مثل: صيام 8 ساعات') }}"></div>
            @if (! $k || $k === 'radiology')
                <div class="sm:col-span-2" @if (! $k) data-when="kind=radiology" @endif><label class="label" for="ts-tpl-{{ $k }}">{{ __('قالب التقرير') }}</label><textarea id="ts-tpl-{{ $k }}" name="template" rows="6" class="input" maxlength="20000" placeholder="{{ __('الدواعي السريرية، والنتائج، والانطباع…') }}"></textarea></div>
            @endif
            @if (! $k || $k === 'panel')
                <div class="sm:col-span-2" @if (! $k) data-when="kind=panel" @endif><div class="label">{{ __('فحوص الباقة') }}</div>
                    <div class="grid max-h-64 gap-1 overflow-y-auto sm:grid-cols-2">@foreach ($singles as $s)<label class="flex items-center gap-2 text-sm"><input type="checkbox" name="tests[]" value="{{ $s->id }}"> {{ $s->name }} <span class="text-xs text-slate-500" dir="ltr">{{ $s->code }}</span></label>@endforeach</div></div>
            @endif
            <label class="flex items-center gap-2 text-sm sm:col-span-2"><input type="hidden" name="is_active" value="0"><input type="checkbox" name="is_active" value="1"> {{ __('متاح للطلب') }}</label>
            @if (! $k || $k === 'lab')<p class="text-xs text-slate-500 sm:col-span-2" @if (! $k) data-when="kind=lab" @endif>{{ __('بعد الحفظ تُضاف المعايير وقيمها المرجعية حسب الجنس والعمر.') }}</p>@endif
        </x-form-dialog>
    @endforeach
</x-layouts.app>
