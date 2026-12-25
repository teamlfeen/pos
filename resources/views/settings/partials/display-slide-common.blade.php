{{-- حقول مشتركة لكل نوافذ الشرائح (TAS-3379): المدة والإظهار، والجدولة الاختيارية (TAS-3939) --}}
<div><label class="label" for="sl-sec-{{ $key }}">{{ __('مدة الشريحة (ثوانٍ)') }}</label><input id="sl-sec-{{ $key }}" name="seconds" type="number" class="input" min="{{ \App\Models\DisplaySlide::MIN_SECONDS }}" max="{{ \App\Models\DisplaySlide::MAX_SECONDS }}" required inputmode="numeric">@if (! empty($hint))<p class="mt-1 text-xs text-slate-500">{{ $hint }}</p>@endif</div>
<label class="fd-check self-start"><input type="hidden" name="is_active" value="0"><input type="checkbox" name="is_active" value="1"><span>{{ __('تظهر على الشاشة') }}</span></label>
<details class="sm:col-span-2 rounded-xl border border-slate-200 px-3 py-2 dark:border-slate-700" data-ds-sched>
    <summary class="cursor-pointer text-sm font-semibold">{{ __('جدولة (اختياري)') }}<span class="ms-1 text-xs font-normal text-slate-500">{{ __('تظهر الشريحة في أيام وساعات محددة فقط') }}</span></summary>
    <input type="checkbox" name="scheduled" value="1" hidden data-on-open onchange="this.closest('details').open = this.checked">
    <div class="mt-3 grid gap-3 sm:grid-cols-2">
        <fieldset class="sm:col-span-2"><legend class="label">{{ __('الأيام') }} <span class="font-normal text-slate-500">({{ __('بلا اختيار = كل الأيام') }})</span></legend>
            <div class="flex flex-wrap gap-x-4 gap-y-1">@foreach (\App\Services\DisplayScreens::DAYS as $d => $dn)<label class="flex items-center gap-1.5 text-sm"><input type="checkbox" name="days[]" value="{{ $d }}">{{ __($dn) }}</label>@endforeach</div>
        </fieldset>
        <div><label class="label" for="sl-from-{{ $key }}">{{ __('من الساعة') }}</label><input id="sl-from-{{ $key }}" name="from" type="time" class="input" dir="ltr"></div>
        <div><label class="label" for="sl-to-{{ $key }}">{{ __('إلى الساعة') }}</label><input id="sl-to-{{ $key }}" name="to" type="time" class="input" dir="ltr"></div>
        <div><label class="label" for="sl-start-{{ $key }}">{{ __('أول يوم') }}</label><input id="sl-start-{{ $key }}" name="start_date" type="date" class="input" dir="ltr"></div>
        <div><label class="label" for="sl-end-{{ $key }}">{{ __('آخر يوم') }}</label><input id="sl-end-{{ $key }}" name="end_date" type="date" class="input" dir="ltr"></div>
        <p class="text-xs text-slate-500 sm:col-span-2">{{ __('بتوقيت المتجر. وإن كانت ساعة النهاية أبكر من البداية تمتد الفترة إلى ما بعد منتصف الليل.') }}</p>
    </div>
</details>
