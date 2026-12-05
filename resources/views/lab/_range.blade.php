{{-- صف مدى مرجعي: الجنس، والعمر من/إلى (سنوات)، والحدان أو نص مرجعي. على الجوال لكل حقل تسميته فوقه --}}
@php $fmt = fn ($v) => $v === null ? '' : rtrim(rtrim(number_format((float) $v, 4, '.', ''), '0'), '.'); $n = "params[$i][ranges][$j]"; @endphp
<div class="grid grid-cols-3 items-end gap-2 rounded-lg border border-slate-100 p-2 md:grid-cols-[7rem_4.5rem_4.5rem_5.5rem_5.5rem_minmax(0,1fr)_1.5rem] md:border-0 md:p-0 dark:border-slate-800" data-range>
    <label class="block"><span class="text-[11px] text-slate-500 md:hidden">{{ __('الجنس') }}</span>
        <select name="{{ $n }}[sex]" class="input !py-1"><option value="">{{ __('الكل') }}</option>@foreach (\App\Models\Party::GENDERS as $k => $l)<option value="{{ $k }}" @selected(($r['sex'] ?? null) === $k)>{{ __($l) }}</option>@endforeach</select></label>
    <label class="block"><span class="text-[11px] text-slate-500 md:hidden">{{ __('من عمر') }}</span>
        <input name="{{ $n }}[age_min]" value="{{ $fmt($r['age_min'] ?? null) }}" type="number" min="0" max="150" step="any" class="input !py-1 tabular-nums" aria-label="{{ __('من عمر') }}"></label>
    <label class="block"><span class="text-[11px] text-slate-500 md:hidden">{{ __('إلى عمر') }}</span>
        <input name="{{ $n }}[age_max]" value="{{ $fmt($r['age_max'] ?? null) }}" type="number" min="0" max="200" step="any" class="input !py-1 tabular-nums" aria-label="{{ __('إلى عمر') }}"></label>
    <label class="block"><span class="text-[11px] text-slate-500 md:hidden">{{ __('الحد الأدنى') }}</span>
        <input name="{{ $n }}[low]" value="{{ $fmt($r['low'] ?? null) }}" type="number" step="any" class="input !py-1 tabular-nums" aria-label="{{ __('الحد الأدنى') }}"></label>
    <label class="block"><span class="text-[11px] text-slate-500 md:hidden">{{ __('الحد الأعلى') }}</span>
        <input name="{{ $n }}[high]" value="{{ $fmt($r['high'] ?? null) }}" type="number" step="any" class="input !py-1 tabular-nums" aria-label="{{ __('الحد الأعلى') }}"></label>
    <label class="block"><span class="text-[11px] text-slate-500 md:hidden">{{ __('نص مرجعي') }}</span>
        <input name="{{ $n }}[text]" value="{{ $r['text'] ?? '' }}" class="input !py-1" maxlength="120" placeholder="{{ __('مثل: سلبي') }}" aria-label="{{ __('نص مرجعي') }}"></label>
    <button type="button" class="col-span-3 py-1 text-sm text-rose-600 md:col-span-1" onclick="this.closest('[data-range]').remove()" aria-label="{{ __('حذف المدى') }}"><span class="md:hidden">{{ __('حذف المدى') }}</span><span class="max-md:hidden">×</span></button>
</div>
