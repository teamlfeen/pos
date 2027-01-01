{{-- حقول الاستلام حسب النوع (data-k): السيارة (العداد والوقود)، والجهاز (رمز القفل)، والخياطة (المقاس والتفصيلات والقماش والبروفة)، والملحقات والحالة لغير الخياطة.
     عناصر مباشرة لشبكة النافذة/النموذج، و$in بيانات الاستلام الحالية، و$order الأمر (أو null للجديد) --}}
@php
    $in = $in ?? [];
    $acc = $in['accessories'] ?? [];
    $known = collect(\App\Models\WorkOrder::ACCESSORIES)->flatten()->all();
    $other = collect($acc)->reject(fn ($a) => in_array($a, $known, true))->join('، ');
    $fuelLabels = \App\Models\WorkOrder::FUEL;
@endphp
<div><label class="label" for="{{ $p }}-item"><span data-k="vehicle">{{ __('المركبة') }}</span><span data-k="device">{{ __('الجهاز') }}</span><span data-k="tailoring">{{ __('القطعة') }}</span><span data-k="general">{{ __('الجهاز / المركبة') }}</span><span data-k="home">{{ __('الأجهزة') }}</span></label>
    <input id="{{ $p }}-item" name="item" class="input" required maxlength="150" value="{{ $order?->item }}" data-ph-vehicle="{{ __('الشركة والطراز والسنة: تويوتا كامري 2020') }}" data-ph-device="{{ __('النوع والطراز: آيفون 13 برو') }}" data-ph-tailoring="{{ __('مثال: ثوبان شتويان، عباية') }}" data-ph-general="{{ __('مثال: مكيف سبليت، غسالة') }}" data-ph-home="{{ __('مثال: مكيف سبليت، غسالة') }}"></div>
<div data-k="vehicle device general home"><label class="label" for="{{ $p }}-id"><span data-k="vehicle">{{ __('رقم اللوحة') }}</span><span data-k="device">{{ __('الرقم التسلسلي / IMEI') }}</span><span data-k="general">{{ __('الرقم المميز') }}</span><span data-k="home">{{ __('الطراز أو الرقم التسلسلي') }}</span></label>
    <input id="{{ $p }}-id" name="identifier" class="input" dir="auto" maxlength="60" value="{{ $order?->identifier }}"></div>
<div data-k="vehicle"><label class="label" for="{{ $p }}-odo">{{ __('قراءة العداد (كم)') }}</label><input id="{{ $p }}-odo" name="intake[odometer]" type="number" min="0" max="9999999" step="1" class="input tabular-nums" dir="ltr" value="{{ $in['odometer'] ?? '' }}"></div>
<div data-k="vehicle"><label class="label" for="{{ $p }}-fuel">{{ __('مستوى الوقود') }} <output class="ms-1 font-bold" data-fuel-out>{{ isset($in['fuel']) ? __($fuelLabels[$in['fuel']]) : '—' }}</output></label>
    <input id="{{ $p }}-fuel" @if (isset($in['fuel'])) name="intake[fuel]" @endif type="range" min="0" max="8" step="1" class="w-full accent-current" value="{{ $in['fuel'] ?? 4 }}"
        oninput="this.name = 'intake[fuel]'; this.previousElementSibling.querySelector('[data-fuel-out]').textContent = @js(array_map(fn ($l) => __($l), $fuelLabels))[this.value]">
    <div class="flex justify-between text-[11px] text-slate-500" dir="ltr"><span>E</span><span>¼</span><span>½</span><span>¾</span><span>F</span></div></div>
<div data-k="device"><label class="label" for="{{ $p }}-pin">{{ __('رمز القفل (اختياري)') }}</label><input id="{{ $p }}-pin" name="intake[passcode]" class="input" dir="ltr" maxlength="40" autocomplete="off" value="{{ $in['passcode'] ?? '' }}"><div class="mt-1 text-xs text-slate-500">{{ __('يُستخدم للفحص فقط، ولا يُطبع في الإيصال.') }}</div></div>
<div class="sm:col-span-2" data-k="vehicle device"><div class="label">{{ __('الملحقات المستلمة') }}</div>
    <div class="flex flex-wrap gap-1.5">
        @foreach (['vehicle', 'device'] as $k)
            @foreach (\App\Models\WorkOrder::ACCESSORIES[$k] as $a)
                <label class="chip cursor-pointer" data-k="{{ $k }}"><input type="checkbox" name="intake[accessories][]" value="{{ $a }}" class="sr-only" @checked(in_array($a, $acc, true))>{{ __($a) }}</label>
            @endforeach
        @endforeach
    </div></div>
<div class="sm:col-span-2" data-k="vehicle device general"><label class="label" for="{{ $p }}-acc">{{ __('ملحقات أخرى') }}</label><input id="{{ $p }}-acc" name="intake[accessories][]" class="input" maxlength="60" value="{{ $other }}" placeholder="{{ __('اكتب ما لم يُذكر أعلاه') }}"></div>
<div class="sm:col-span-2" data-k="vehicle device general home"><label class="label" for="{{ $p }}-cond">{{ __('الحالة عند الاستلام') }}</label><textarea id="{{ $p }}-cond" name="intake[condition]" rows="2" class="input" maxlength="1000" placeholder="{{ __('خدوش، كسر، أجزاء ناقصة، يعمل أو لا يعمل…') }}">{{ $in['condition'] ?? '' }}</textarea></div>
@if (! empty($templates))
    @include('work-orders._tailoring', ['p' => $p, 'in' => $in, 'templates' => $templates, 'party' => $party ?? null])
@endif
