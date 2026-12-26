{{-- أسباب الرفض أو الإلغاء خيارات كما في نقطة البيع، و«سبب آخر» يُظهر حقلًا يُكتب فيه (MenuOrderController::reason) --}}
<fieldset class="space-y-2 sm:col-span-2">
    <legend class="label">{{ __($label) }}</legend>
    @foreach ($reasons as $i => $r)
        <label class="flex cursor-pointer items-center gap-2 rounded-xl border border-slate-200 px-3 py-2 text-sm has-[:checked]:border-slate-900 dark:border-slate-700 dark:has-[:checked]:border-white"><input type="radio" name="reason" value="{{ __($r) }}" required> {{ __($r) }}</label>
    @endforeach
    <label class="flex cursor-pointer items-center gap-2 rounded-xl border border-slate-200 px-3 py-2 text-sm has-[:checked]:border-slate-900 dark:border-slate-700 dark:has-[:checked]:border-white"><input type="radio" name="reason" value="__other" required> {{ __('سبب آخر') }}</label>
    <div data-when="reason=__other" hidden><input id="{{ $key }}-other" name="reason_other" class="input" maxlength="200" required aria-label="{{ __('اكتب السبب') }}" placeholder="{{ __('اكتب السبب') }}"></div>
</fieldset>
