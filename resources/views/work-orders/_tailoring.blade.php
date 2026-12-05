{{-- أمر التفصيل (data-k="tailoring"): عدد القطع والبروفة، والمقاس من ملف العميل أو جديد بقالب القطعة (حقوله بالسنتيمتر)،
     والتفصيلات من خيارات القالب، والقماش. الحقول يرسمها woTailor من القوالب، و$in بيانات الأمر الحالية، و$party العميل (لمقاساته المحفوظة) --}}
@php
    $m = $in['measure'] ?? [];
    $fab = $in['fabric'] ?? [];
    // القيم تُحفظ بالأسماء الأصلية، والعرض بالترجمة إن وُجدت (القوالب الافتراضية)
    $tplJs = collect($templates)->map(fn ($t) => ['fields' => array_map(fn ($f) => ['k' => $f, 'l' => __($f)], $t['fields']),
        'styles' => array_map(fn ($o, $n) => ['k' => $n, 'l' => __($n), 'o' => array_map(fn ($x) => ['k' => $x, 'l' => __($x)], $o)], $t['styles'] ?? [], array_keys($t['styles'] ?? []))]);
@endphp
<div data-k="tailoring"><label class="label" for="{{ $p }}-pcs">{{ __('عدد القطع') }}</label><input id="{{ $p }}-pcs" name="intake[pieces]" type="number" min="1" max="999" step="1" class="input tabular-nums" dir="ltr" value="{{ $in['pieces'] ?? 1 }}"></div>
<div data-k="tailoring"><label class="label" for="{{ $p }}-fit">{{ __('موعد البروفة') }}</label><input id="{{ $p }}-fit" name="intake[fitting_on]" type="date" class="input" value="{{ $in['fitting_on'] ?? '' }}"></div>

<div class="sm:col-span-2 space-y-3 rounded-xl border border-slate-200 p-3 dark:border-slate-700" data-k="tailoring" data-tailor
    data-url="{{ route('work-orders.measurements', '__P__') }}" @if ($party) data-party="{{ $party->public_id }}" @endif>
    <script type="application/json" data-tl-tpl>@json($tplJs)</script>
    <script type="application/json" data-tl-init>@json(['measure' => (object) $m, 'style' => (object) ($in['style'] ?? [])])</script>
    <div class="flex flex-wrap items-center justify-between gap-2"><div class="font-semibold">{{ __('المقاس') }}</div><span class="text-xs text-slate-500">{{ __('بالسنتيمتر، والحقل الفارغ لا يُحفظ.') }}</span></div>
    <div class="grid gap-3 sm:grid-cols-3">
        <div data-tl-saved-box hidden><label class="label" for="{{ $p }}-saved">{{ __('مقاس محفوظ') }}</label><select id="{{ $p }}-saved" class="input" data-tl-saved><option value="">{{ __('— مقاس جديد —') }}</option></select></div>
        <div><label class="label" for="{{ $p }}-tpl">{{ __('القطعة') }}</label><select id="{{ $p }}-tpl" name="intake[measure][template]" class="input" data-tl-template>@foreach ($templates as $k => $t)<option value="{{ $k }}" @selected(($m['template'] ?? null) === $k)>{{ __($t['label']) }}</option>@endforeach</select></div>
        <div><label class="label" for="{{ $p }}-person">{{ __('صاحب المقاس') }}</label><input id="{{ $p }}-person" name="intake[measure][person]" class="input" maxlength="80" value="{{ $m['person'] ?? '' }}" placeholder="{{ __('العميل نفسه، أو اكتب الاسم: الابن محمد') }}" data-tl-person></div>
    </div>
    <input type="hidden" name="intake[measure][id]" value="{{ $m['id'] ?? '' }}" data-tl-id>
    <div class="grid grid-cols-2 gap-2 sm:grid-cols-4" data-tl-fields></div>
    <div><label class="label" for="{{ $p }}-mnotes">{{ __('ملاحظات المقاس') }}</label><input id="{{ $p }}-mnotes" name="intake[measure][notes]" class="input" maxlength="1000" value="{{ $m['notes'] ?? '' }}" placeholder="{{ __('مثال: الكتف الأيمن أنزل، يفضّل القصة الواسعة') }}" data-tl-notes></div>
    <label class="flex items-center gap-2 text-sm" data-tl-save-box hidden><input type="checkbox" name="intake[save_measure]" value="1" checked data-tl-save> {{ __('احفظ المقاس في ملف العميل') }}</label>
</div>

<div class="sm:col-span-2 space-y-3 rounded-xl border border-slate-200 p-3 dark:border-slate-700" data-k="tailoring">
    <div class="font-semibold">{{ __('التفصيلات') }}</div>
    <div class="grid gap-3 sm:grid-cols-2" data-tl-styles></div>
    <div><label class="label" for="{{ $p }}-snotes">{{ __('تفصيلات أخرى') }}</label><textarea id="{{ $p }}-snotes" name="intake[style_notes]" rows="2" class="input" maxlength="1000" placeholder="{{ __('التطريز، ولون الخيط، والاسم على الكبك…') }}">{{ $in['style_notes'] ?? '' }}</textarea></div>
</div>

<div class="sm:col-span-2 grid gap-3 rounded-xl border border-slate-200 p-3 sm:grid-cols-[10rem_minmax(0,1fr)_7rem] dark:border-slate-700" data-k="tailoring">
    <div class="sm:col-span-3 font-semibold">{{ __('القماش') }}</div>
    <div><label class="label" for="{{ $p }}-fsrc">{{ __('المصدر') }}</label><select id="{{ $p }}-fsrc" name="intake[fabric][source]" class="input">@foreach (\App\Models\WorkOrder::FABRIC_SOURCES as $k => $l)<option value="{{ $k }}" @selected(($fab['source'] ?? 'shop') === $k)>{{ __($l) }}</option>@endforeach</select></div>
    <div><label class="label" for="{{ $p }}-ftxt">{{ __('النوع واللون') }}</label><input id="{{ $p }}-ftxt" name="intake[fabric][text]" class="input" maxlength="150" value="{{ $fab['text'] ?? '' }}" placeholder="{{ __('مثال: ياباني أبيض، صوف رمادي') }}"></div>
    <div><label class="label" for="{{ $p }}-fm">{{ __('الأمتار') }}</label><input id="{{ $p }}-fm" name="intake[fabric][meters]" type="number" min="0" max="999" step="0.25" class="input tabular-nums" dir="ltr" value="{{ $fab['meters'] ?? '' }}"></div>
    <p class="sm:col-span-3 text-xs text-slate-500">{{ __('قماش المحل يُضاف إلى بنود الأمر صنفًا بأمتاره ليُفوتر ويُخصم من المخزون.') }}</p>
</div>
