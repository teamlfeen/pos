{{-- نوع الطرف (فرد/شركة) كأزرار مقسّمة: الشركة تفتح تاب الضريبة والعنوان الوطني --}}
<div class="sm:col-span-2">
    <span class="label">{{ __('النوع') }}</span>
    <div class="grid grid-cols-2 gap-1 rounded-xl bg-slate-100 p-1 text-sm dark:bg-slate-800" role="radiogroup" aria-label="{{ __('النوع') }}">
        <label class="pk-seg"><input type="radio" name="kind" value="individual" class="sr-only" required @checked($default === 'individual')><span>{{ __('فرد') }}</span></label>
        <label class="pk-seg"><input type="radio" name="kind" value="company" class="sr-only" required @checked($default === 'company')><span>{{ __('شركة / مؤسسة') }}</span></label>
    </div>
</div>
