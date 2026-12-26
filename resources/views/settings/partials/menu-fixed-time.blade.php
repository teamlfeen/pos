{{-- صف موعد محدد في الطلب المجدول (TAS-3639): الوقت والاسم والإقفال والسعة، والأيام والطرق (الفارغ = الكل) --}}
@php $f = "ordering[schedule][times][$i]"; @endphp
<div class="rounded-xl border border-slate-200 p-3 dark:border-slate-700" data-time-row>
    <input type="hidden" name="{{ $f }}[id]" value="{{ $t['id'] ?? '' }}">
    <div class="grid gap-3 sm:grid-cols-3">
        <div>
            <label class="label">{{ __('وقت الموعد') }}</label>
            <input type="time" name="{{ $f }}[time]" class="input" dir="ltr" value="{{ $t['time'] ?? '' }}" required>
        </div>
        <div>
            <label class="label">{{ __('الاسم (اختياري)') }}</label>
            <input name="{{ $f }}[name]" class="input" maxlength="40" value="{{ $t['name'] ?? '' }}" placeholder="{{ __('المغرب') }}">
        </div>
        <div>
            <label class="label">{{ __('الاسم بالإنجليزية') }}</label>
            <input name="{{ $f }}[name_en]" class="input" dir="ltr" maxlength="40" value="{{ $t['name_en'] ?? '' }}" placeholder="Evening">
        </div>
        <div class="sm:col-span-2">
            <label class="label">{{ __('آخر وقت للطلب عليه') }}</label>
            <div class="flex gap-2">
                <input type="time" name="{{ $f }}[cutoff]" class="input w-28 shrink-0 sm:w-36" dir="ltr" value="{{ $t['cutoff'] ?? '' }}" aria-label="{{ __('وقت الإقفال') }}">
                <select name="{{ $f }}[cutoff_day]" class="input min-w-0 flex-1" aria-label="{{ __('يوم الإقفال') }}">
                    <option value="0" @selected((int) ($t['cutoff_day'] ?? 0) === 0)>{{ __('في يوم الموعد') }}</option>
                    <option value="1" @selected((int) ($t['cutoff_day'] ?? 0) === 1)>{{ __('في اليوم السابق') }}</option>
                </select>
            </div>
        </div>
        <div>
            <label class="label">{{ __('السعة (طلبات)') }}</label>
            <div class="flex gap-2">
                <input type="number" min="0" max="500" name="{{ $f }}[capacity]" class="input min-w-0" dir="ltr" inputmode="numeric" value="{{ ($t['capacity'] ?? 0) ?: '' }}" placeholder="{{ __('السعة العامة') }}">
                <button type="button" class="btn btn-ghost shrink-0 border border-slate-300 px-3 dark:border-slate-700" data-time-del aria-label="{{ __('حذف الموعد') }}">✕</button>
            </div>
        </div>
    </div>
    <div class="mt-3 flex flex-wrap gap-x-6 gap-y-2 text-sm">
        <div class="flex flex-wrap items-center gap-x-3 gap-y-1">
            <span class="text-slate-500">{{ __('الأيام') }}:</span>
            @foreach (\App\Services\BranchMenu::DAYS as $d => $day)
                <label class="flex items-center gap-1"><input type="checkbox" name="{{ $f }}[days][]" value="{{ $d }}" @checked(in_array($d, (array) ($t['days'] ?? []), false))> {{ __($day) }}</label>
            @endforeach
        </div>
        <div class="flex flex-wrap items-center gap-x-3 gap-y-1">
            <span class="text-slate-500">{{ __('الطرق') }}:</span>
            @foreach ($methods as $m => $label)
                <label class="flex items-center gap-1"><input type="checkbox" name="{{ $f }}[methods][]" value="{{ $m }}" @checked(in_array($m, (array) ($t['methods'] ?? []), true))> {{ __($label) }}</label>
            @endforeach
        </div>
    </div>
    <p class="mt-1 text-xs text-slate-500">{{ __('بلا أيام أو طرق محددة يُطبّق الموعد على الكل.') }}</p>
</div>
